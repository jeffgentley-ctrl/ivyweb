<?php
/**
 * AJAX handlers for Meeting Rooms Booking - IvyWeb Complete
 * Based on Ivy Edition 6.2.0 — adds room/date editing with availability check.
 * 6.7.0 — supports editing recurrence: past occurrences are kept, all
 * upcoming occurrences are regenerated on the new cadence (conflict-skipped
 * the same way new recurring bookings are).
 * 6.8.0 — one delete path. Edit and delete both read a single "scope" field
 * (mrb_get_scope), and every delete — calendar, admin Bookings page,
 * recurrence regeneration — goes through mrb_delete_reservations(), which
 * removes attendees, removes the rows and notifies Outlook. "Entire series"
 * deletes upcoming occurrences only; past ones are kept.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Shared helpers: scope + delete. Keep ALL delete logic here so the calendar,
// the admin page and the recurrence-change path can't drift apart.
// ---------------------------------------------------------------------------

/**
 * The "Just this one" / "Entire series" choice. The edit modal's radio
 * buttons are named "scope"; the JS sends the same name for update and
 * delete. Anything other than "series" is treated as a single occurrence.
 */
function mrb_get_scope() {
    $raw = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
    return $raw === 'series' ? 'series' : 'single';
}

/**
 * Which reservation IDs a delete should remove.
 *   single → just this booking
 *   series → every UPCOMING occurrence in the booking's series (past kept)
 * The server decides from series_id — not from anything the browser says
 * about recurrence.
 */
function mrb_ids_to_delete( $booking, $scope ) {
    global $wpdb;
    if ( $scope === 'series' && ! empty( $booking->series_id ) ) {
        return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}mrb_reservations WHERE series_id = %s AND start_time >= %s",
            $booking->series_id,
            current_time( 'mysql' )
        ) ) );
    }
    return [ (int) $booking->id ];
}

/**
 * Delete reservations by ID: attendees first, then the rows, then tell the
 * Outlook invite queue so cancellations go out. Returns how many bookings
 * were actually deleted.
 */
function mrb_delete_reservations( $ids ) {
    global $wpdb;
    $ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
    if ( ! $ids ) return 0;

    $table = $wpdb->prefix . 'mrb_reservations';
    $in    = implode( ',', $ids ); // all ints — safe to inline

    // Grab invite keys before the rows disappear.
    $rows = $wpdb->get_results( "SELECT id, series_id FROM $table WHERE id IN ($in)" );

    $wpdb->query( "DELETE FROM {$wpdb->prefix}mrb_attendees WHERE reservation_id IN ($in)" );
    $deleted = (int) $wpdb->query( "DELETE FROM $table WHERE id IN ($in)" );

    // Queue is keyed, so a series only gets synced once however many rows went.
    foreach ( (array) $rows as $row ) {
        do_action( 'mrb_booking_changed', ! empty( $row->series_id ) ? (string) $row->series_id : 'r' . (int) $row->id );
    }

    return $deleted;
}

// ---------------------------------------------------------------------------
// Registration hooks
// ---------------------------------------------------------------------------

add_action( 'wp_ajax_mrb_save_booking',                 'mrb_save_booking_callback' );
add_action( 'wp_ajax_nopriv_mrb_save_booking',          'mrb_save_booking_callback' );
// Alias used by booking-modal.php form
add_action( 'wp_ajax_mrb_submit_booking',               'mrb_save_booking_callback' );
add_action( 'wp_ajax_nopriv_mrb_submit_booking',        'mrb_save_booking_callback' );
add_action( 'wp_ajax_mrb_update_booking',               'mrb_update_booking_callback' );
add_action( 'wp_ajax_mrb_delete_booking',               'mrb_delete_booking_callback' );
add_action( 'wp_ajax_mrb_get_reservation_attendees',    'mrb_get_reservation_attendees_callback' );
add_action( 'wp_ajax_mrb_check_availability',           'mrb_check_availability_callback' );
add_action( 'wp_ajax_nopriv_mrb_check_availability',    'mrb_check_availability_callback' );

// ---------------------------------------------------------------------------
// 1. Template helper
// ---------------------------------------------------------------------------

if ( ! function_exists( 'mrb_get_attendees_string' ) ) {
    function mrb_get_attendees_string( $reservation_id ) {
        global $wpdb;
        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT a.role_slug, u.display_name
             FROM {$wpdb->prefix}mrb_attendees a
             LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
             WHERE a.reservation_id = %d",
            $reservation_id
        ) );
        if ( empty( $results ) ) return 'No attendees assigned';
        $list = [];
        foreach ( $results as $row ) {
            if ( $row->display_name ) {
                $list[] = $row->display_name;
            } elseif ( $row->role_slug ) {
                $role_name = ivy_audience_label( $row->role_slug );
                $list[]    = 'Dept: ' . $role_name;
            }
        }
        return implode( ', ', $list );
    }
}

// ---------------------------------------------------------------------------
// 2. Availability check helper (also exposed as its own AJAX action)
// ---------------------------------------------------------------------------

/**
 * Returns true if the room is available for the given time slot.
 * Excludes $exclude_id so editing an existing booking doesn't conflict with itself.
 */
function mrb_is_room_available( $room_id, $date, $start, $end, $exclude_id = 0 ) {
    global $wpdb;

    $start_dt = $date . ' ' . mrb_decimal_to_time( $start );
    $end_dt   = $date . ' ' . mrb_decimal_to_time( $end );

    $sql = $wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}mrb_reservations
         WHERE room_id   = %d
           AND id       != %d
           AND start_time < %s
           AND end_time  > %s
         LIMIT 1",
        $room_id,
        $exclude_id,
        $end_dt,
        $start_dt
    );

    return ! $wpdb->get_var( $sql );
}

function mrb_decimal_to_time( $decimal ) {
    $hours   = (int) $decimal;
    // Snap to the nearest 15-minute increment (0, 15, 30, 45).
    $minutes = (int) round( ( $decimal - $hours ) * 4 ) * 15;
    if ( $minutes >= 60 ) { $hours++; $minutes = 0; }
    return sprintf( '%02d:%02d:00', $hours, $minutes );
}

/**
 * Maps a recurrence value to the strtotime() interval used to step
 * from one occurrence's date to the next. Shared by the create and
 * update handlers so the two stay in sync.
 */
if ( ! function_exists( 'mrb_get_recurrence_interval' ) ) {
    function mrb_get_recurrence_interval( $recur ) {
        $map = [
            'weekly'   => '+1 week',
            'biweekly' => '+2 weeks',
            'monthly'  => '+1 month',
        ];
        return $map[ $recur ] ?? null;
    }
}

function mrb_check_availability_callback() {
    check_ajax_referer( 'mrb_booking_nonce', 'nonce' );
    $room_id    = intval( $_POST['room_id'] );
    $date       = sanitize_text_field( $_POST['date'] );
    $start      = floatval( $_POST['start_time'] );
    $end        = floatval( $_POST['end_time'] );
    $exclude_id = intval( $_POST['exclude_id'] ?? 0 );

    if ( mrb_is_room_available( $room_id, $date, $start, $end, $exclude_id ) ) {
        wp_send_json_success( [ 'available' => true ] );
    } else {
        wp_send_json_error( [ 'message' => 'That room is already booked for this time slot.' ] );
    }
}

// ---------------------------------------------------------------------------
// 3. Save new booking
// ---------------------------------------------------------------------------

function mrb_save_booking_callback() {
    check_ajax_referer( 'mrb_booking_nonce', 'nonce' );
    global $wpdb;

    $room_id   = intval( $_POST['room_id'] );
    $date      = sanitize_text_field( wp_unslash( $_POST['booking_date'] ?? $_POST['date'] ?? '' ) );
    $start     = floatval( $_POST['start_time'] );
    $end       = floatval( $_POST['end_time'] );
    $name      = sanitize_text_field( wp_unslash( $_POST['meeting_name'] ) );
    $recur     = sanitize_text_field( wp_unslash( $_POST['recurrence'] ) );
    $count     = max( 1, intval( $_POST['recurrence_count'] ?? 1 ) );
    $user_name = sanitize_text_field( wp_unslash( $_POST['wp_user_name'] ) );
    $agenda    = sanitize_textarea_field( wp_unslash( $_POST['agenda'] ?? '' ) );
    $is_open   = isset( $_POST['is_open'] ) ? 1 : 0;
    $vroom_id  = intval( $_POST['virtual_room_id'] ?? 0 ) ?: null;

    // Guests are mandatory unless this is an Open Meeting
    if ( ! $is_open ) {
        $has_users = ! empty( array_filter( array_map( 'intval', (array) ( $_POST['attendee_users'] ?? [] ) ) ) );
        $has_roles = ! empty( array_filter( (array) ( $_POST['attendee_roles'] ?? [] ) ) );
        if ( ! $has_users && ! $has_roles ) {
            wp_send_json_error( [ 'message' => 'Please add at least one guest, or mark this as an Open Meeting.' ] );
        }
    }

    // Availability check for the first occurrence
    if ( ! mrb_is_room_available( $room_id, $date, $start, $end ) ) {
        wp_send_json_error( [ 'message' => 'That room is already booked for this time slot.' ] );
    }

    $is_recurring = ( $recur !== 'non-recurring' && $recur !== 'none' );
    $series_id    = $is_recurring ? uniqid( 'ser_' ) : null;

    // Build list of dates to insert
    $dates = [ $date ];

    if ( $is_recurring ) {
        $interval = mrb_get_recurrence_interval( $recur );

        if ( $interval ) {
            $current = $date;
            for ( $i = 1; $i < $count; $i++ ) {
                $current  = date( 'Y-m-d', strtotime( $current . ' ' . $interval ) );
                $dates[]  = $current;
            }
        }
    }

    $attendee_users = array_map( 'intval', (array) ( $_POST['attendee_users'] ?? [] ) );
    $attendee_roles = array_map( 'sanitize_key', (array) ( $_POST['attendee_roles'] ?? [] ) );

    $first_id      = null;
    $skipped       = 0;

    foreach ( $dates as $occurrence_date ) {
        // Skip occurrences where the room is already booked
        if ( $occurrence_date !== $date && ! mrb_is_room_available( $room_id, $occurrence_date, $start, $end ) ) {
            $skipped++;
            continue;
        }

        $start_dt = $occurrence_date . ' ' . mrb_decimal_to_time( $start );
        $end_dt   = $occurrence_date . ' ' . mrb_decimal_to_time( $end );

        $result = $wpdb->insert(
            $wpdb->prefix . 'mrb_reservations',
            [
                'room_id'         => $room_id,
                'start_time'      => $start_dt,
                'end_time'        => $end_dt,
                'meeting_name'    => $name,
                'agenda'          => $agenda,
                'is_open'         => $is_open,
                'virtual_room_id' => $vroom_id,
                'recurrence'      => $recur,
                'wp_user_name'    => $user_name,
                'series_id'       => $series_id,
            ]
        );

        if ( $result === false ) continue;

        $reservation_id = $wpdb->insert_id;
        if ( $first_id === null ) $first_id = $reservation_id;

        foreach ( $attendee_users as $uid ) {
            if ( $uid ) {
                $wpdb->insert( $wpdb->prefix . 'mrb_attendees', [
                    'reservation_id' => $reservation_id,
                    'user_id'        => $uid,
                ] );
            }
        }

        foreach ( $attendee_roles as $role ) {
            if ( $role ) {
                $wpdb->insert( $wpdb->prefix . 'mrb_attendees', [
                    'reservation_id' => $reservation_id,
                    'role_slug'      => $role,
                ] );
            }
        }
    }

    if ( $first_id === null ) {
        wp_send_json_error( [ 'message' => 'No occurrences could be booked — the room may already be reserved.' ] );
    }

    // Outlook calendar invites (features/meeting-rooms/outlook-invites.php)
    do_action( 'mrb_booking_changed', $series_id ? $series_id : 'r' . $first_id );

    $booked  = count( $dates ) - $skipped;
    $message = $is_recurring
        ? "Booking saved! {$booked} occurrence" . ( $booked !== 1 ? 's' : '' ) . ' created' . ( $skipped ? " ({$skipped} skipped due to conflicts)" : '' ) . '.'
        : 'Booking saved!';

    wp_send_json_success( [ 'message' => $message ] );
}

// ---------------------------------------------------------------------------
// 4. Update existing booking (supports changing room, date, and recurrence)
// ---------------------------------------------------------------------------

function mrb_update_booking_callback() {
    check_ajax_referer( 'mrb_booking_nonce', 'nonce' );

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'You must be logged in.' ] );
    }

    global $wpdb;

    $reservation_id   = intval( $_POST['reservation_id'] );
    $table            = $wpdb->prefix . 'mrb_reservations';
    $attendees_table  = $wpdb->prefix . 'mrb_attendees';

    $booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $reservation_id ) );
    if ( ! $booking ) {
        wp_send_json_error( [ 'message' => 'Reservation not found.' ] );
    }

    // Permission check
    if ( ! mrb_current_user_can_edit_booking( $booking->wp_user_name ) ) {
        wp_send_json_error( [ 'message' => 'You do not have permission to edit this booking.' ] );
    }

    // Fields
    $new_room_id  = intval( $_POST['room_id'] ?? $booking->room_id );
    $new_date     = sanitize_text_field( wp_unslash( $_POST['booking_date'] ?? '' ) );
    $start        = floatval( $_POST['start_time'] );
    $end          = floatval( $_POST['end_time'] );
    $name         = sanitize_text_field( wp_unslash( $_POST['meeting_name'] ) );
    $agenda       = sanitize_textarea_field( wp_unslash( $_POST['agenda'] ?? '' ) );
    $is_open      = isset( $_POST['is_open'] ) ? 1 : 0;
    $vroom_id     = intval( $_POST['virtual_room_id'] ?? 0 ) ?: null;
    $scope        = mrb_get_scope();
    $new_recur    = sanitize_text_field( wp_unslash( $_POST['recurrence'] ?? $booking->recurrence ) );
    $recur_count  = max( 1, intval( $_POST['recurrence_count'] ?? 10 ) );

    $recur_changed = ( $new_recur !== $booking->recurrence );

    // Guests are mandatory unless this is an Open Meeting
    if ( ! $is_open ) {
        $has_users = ! empty( array_filter( array_map( 'intval', (array) ( $_POST['attendee_users'] ?? [] ) ) ) );
        $has_roles = ! empty( array_filter( (array) ( $_POST['attendee_roles'] ?? [] ) ) );
        if ( ! $has_users && ! $has_roles ) {
            wp_send_json_error( [ 'message' => 'Please add at least one guest, or mark this as an Open Meeting.' ] );
        }
    }

    // If no new date provided, extract from existing start_time
    if ( empty( $new_date ) ) {
        $new_date = date( 'Y-m-d', strtotime( $booking->start_time ) );
    }

    $now = current_time( 'mysql' );

    // Recurrence can only be changed on an upcoming occurrence — a past
    // occurrence's pattern is history and shouldn't be rewritten.
    if ( $recur_changed && strtotime( $booking->start_time ) < strtotime( $now ) ) {
        wp_send_json_error( [ 'message' => 'This occurrence has already passed — recurrence can only be changed on an upcoming booking.' ] );
    }

    $start_dt = $new_date . ' ' . mrb_decimal_to_time( $start );
    $end_dt   = $new_date . ' ' . mrb_decimal_to_time( $end );

    // Availability check — exclude the current booking so it doesn't conflict with itself
    if ( ! mrb_is_room_available( $new_room_id, $new_date, $start, $end, $reservation_id ) ) {
        wp_send_json_error( [ 'message' => 'That room is already booked for this time slot. Please choose a different room, date, or time.' ] );
    }

    $attendee_users = array_map( 'intval', (array) ( $_POST['attendee_users'] ?? [] ) );
    $attendee_roles = array_map( 'sanitize_key', (array) ( $_POST['attendee_roles'] ?? [] ) );

    // -------------------------------------------------------------------
    // Recurrence pattern changed: past occurrences are left untouched,
    // every occurrence from now forward (including this one) is dropped
    // and regenerated on the new cadence, using the same skip-on-conflict
    // logic as creating a brand-new recurring booking.
    // -------------------------------------------------------------------
    if ( $recur_changed ) {
        $series_id = $booking->series_id ?: uniqid( 'ser_' );

        $future_ids = $booking->series_id
            ? $wpdb->get_col( $wpdb->prepare(
                "SELECT id FROM $table WHERE series_id = %s AND start_time >= %s",
                $booking->series_id,
                $now
            ) )
            : [ $reservation_id ];

        mrb_delete_reservations( $future_ids );

        $is_still_recurring = ( $new_recur !== 'non-recurring' && $new_recur !== 'none' );

        // Build the list of occurrence dates, starting with this booking's date.
        $dates = [ $new_date ];
        if ( $is_still_recurring ) {
            $interval = mrb_get_recurrence_interval( $new_recur );
            if ( $interval ) {
                $current = $new_date;
                for ( $i = 1; $i < $recur_count; $i++ ) {
                    $current  = date( 'Y-m-d', strtotime( $current . ' ' . $interval ) );
                    $dates[]  = $current;
                }
            }
        }

        $created      = 0;
        $skipped      = 0;
        $new_first_id = null;

        foreach ( $dates as $occurrence_date ) {
            if ( ! mrb_is_room_available( $new_room_id, $occurrence_date, $start, $end, $reservation_id ) ) {
                $skipped++;
                continue;
            }

            $o_start_dt = $occurrence_date . ' ' . mrb_decimal_to_time( $start );
            $o_end_dt   = $occurrence_date . ' ' . mrb_decimal_to_time( $end );

            $result = $wpdb->insert( $table, [
                'room_id'         => $new_room_id,
                'start_time'      => $o_start_dt,
                'end_time'        => $o_end_dt,
                'meeting_name'    => $name,
                'agenda'          => $agenda,
                'is_open'         => $is_open,
                'virtual_room_id' => $vroom_id,
                'recurrence'      => $is_still_recurring ? $new_recur : 'non-recurring',
                'wp_user_name'    => $booking->wp_user_name,
                'series_id'       => $is_still_recurring ? $series_id : null,
            ] );

            if ( $result === false ) continue;

            $occurrence_id = $wpdb->insert_id;
            if ( $new_first_id === null ) $new_first_id = $occurrence_id;
            $created++;

            foreach ( $attendee_users as $uid ) {
                if ( $uid ) {
                    $wpdb->insert( $attendees_table, [
                        'reservation_id' => $occurrence_id,
                        'user_id'        => $uid,
                    ] );
                }
            }
            foreach ( $attendee_roles as $role ) {
                if ( $role ) {
                    $wpdb->insert( $attendees_table, [
                        'reservation_id' => $occurrence_id,
                        'role_slug'      => $role,
                    ] );
                }
            }
        }

        if ( $new_first_id === null ) {
            wp_send_json_error( [ 'message' => 'No occurrences could be booked — the room may already be reserved.' ] );
        }

        // Outlook invites: the old booking/series and the regenerated one.
        do_action( 'mrb_booking_changed', $booking->series_id ? $booking->series_id : 'r' . $reservation_id );
        do_action( 'mrb_booking_changed', $is_still_recurring ? $series_id : 'r' . $new_first_id );

        $message = 'Booking updated!';
        if ( $is_still_recurring ) {
            $message .= " {$created} occurrence" . ( $created !== 1 ? 's' : '' ) . ' regenerated' . ( $skipped ? " ({$skipped} skipped due to conflicts)" : '' ) . '.';
        }

        wp_send_json_success( [ 'message' => $message ] );
    }

    // -------------------------------------------------------------------
    // Recurrence unchanged: existing room/date/time/details update path.
    // -------------------------------------------------------------------

    $update_data = [
        'room_id'         => $new_room_id,
        'start_time'      => $start_dt,
        'end_time'        => $end_dt,
        'meeting_name'    => $name,
        'agenda'          => $agenda,
        'is_open'         => $is_open,
        'virtual_room_id' => $vroom_id,
    ];

    if ( $scope === 'series' && $booking->series_id ) {
        // Update all bookings in the series — preserve individual dates, just update room/name/times offset
        $series_bookings = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM $table WHERE series_id = %s ORDER BY start_time ASC",
            $booking->series_id
        ) );

        // Calculate date offset between original and new date
        $original_date = date( 'Y-m-d', strtotime( $booking->start_time ) );
        $date_offset   = ( strtotime( $new_date ) - strtotime( $original_date ) ) / 86400;

        foreach ( $series_bookings as $sb ) {
            $sb_date      = date( 'Y-m-d', strtotime( $sb->start_time ) );
            $sb_new_date  = date( 'Y-m-d', strtotime( $sb_date . ' +' . $date_offset . ' days' ) );
            $sb_start_dt  = $sb_new_date . ' ' . mrb_decimal_to_time( $start );
            $sb_end_dt    = $sb_new_date . ' ' . mrb_decimal_to_time( $end );

            // Skip if room not available for this occurrence (don't block entire update)
            if ( ! mrb_is_room_available( $new_room_id, $sb_new_date, $start, $end, $sb->id ) ) continue;

            $wpdb->update( $table, array_merge( $update_data, [
                'start_time' => $sb_start_dt,
                'end_time'   => $sb_end_dt,
            ] ), [ 'id' => $sb->id ] );
        }
    } else {
        $wpdb->update( $table, $update_data, [ 'id' => $reservation_id ] );
    }

    // Update attendees
    $wpdb->delete( $attendees_table, [ 'reservation_id' => $reservation_id ] );

    if ( ! empty( $_POST['attendee_users'] ) ) {
        foreach ( $_POST['attendee_users'] as $uid ) {
            $wpdb->insert( $attendees_table, [
                'reservation_id' => $reservation_id,
                'user_id'        => intval( $uid ),
            ] );
        }
    }

    if ( ! empty( $_POST['attendee_roles'] ) ) {
        foreach ( $_POST['attendee_roles'] as $role ) {
            $wpdb->insert( $attendees_table, [
                'reservation_id' => $reservation_id,
                'role_slug'      => sanitize_key( $role ),
            ] );
        }
    }

    do_action( 'mrb_booking_changed', $booking->series_id ? $booking->series_id : 'r' . $reservation_id );

    wp_send_json_success( [ 'message' => 'Booking updated!' ] );
}

// ---------------------------------------------------------------------------
// 5. Delete booking
// ---------------------------------------------------------------------------

function mrb_delete_booking_callback() {
    check_ajax_referer( 'mrb_booking_nonce', 'nonce' );

    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'You must be logged in.' ] );
    }

    global $wpdb;

    $reservation_id = intval( $_POST['reservation_id'] ?? 0 );
    $scope          = mrb_get_scope();
    $table          = $wpdb->prefix . 'mrb_reservations';

    $booking = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $reservation_id ) );
    if ( ! $booking ) {
        wp_send_json_error( [ 'message' => 'Reservation not found.' ] );
    }

    if ( ! mrb_current_user_can_edit_booking( $booking->wp_user_name ) ) {
        wp_send_json_error( [ 'message' => 'You do not have permission to delete this booking.' ] );
    }

    $ids = mrb_ids_to_delete( $booking, $scope );
    if ( ! $ids ) {
        wp_send_json_error( [ 'message' => 'Every occurrence in this series has already happened, so there are no upcoming ones to delete. Choose "Just this one" to remove this occurrence.' ] );
    }

    $deleted = mrb_delete_reservations( $ids );
    if ( ! $deleted ) {
        wp_send_json_error( [ 'message' => 'Nothing was deleted. Please refresh and try again.' ] );
    }

    wp_send_json_success( [
        'message' => $deleted === 1 ? 'Deleted 1 booking.' : "Deleted {$deleted} bookings.",
        'deleted' => $deleted,
        'scope'   => $scope,
    ] );
}

// ---------------------------------------------------------------------------
// 6. Get reservation data (for populating the edit modal)
// ---------------------------------------------------------------------------

function mrb_get_reservation_attendees_callback() {
    global $wpdb;

    $res_id      = intval( $_GET['reservation_id'] );
    $reservation = $wpdb->get_row( $wpdb->prepare(
        "SELECT r.*, rm.name as room_name
         FROM {$wpdb->prefix}mrb_reservations r
         LEFT JOIN {$wpdb->prefix}mrb_rooms rm ON r.room_id = rm.id
         WHERE r.id = %d",
        $res_id
    ) );

    if ( ! $reservation ) wp_send_json_error();

    $attendees = $wpdb->get_results( $wpdb->prepare(
        "SELECT user_id, role_slug FROM {$wpdb->prefix}mrb_attendees WHERE reservation_id = %d",
        $res_id
    ) );

    // Parse start/end times back to decimal for the form selects
    $start_decimal = date( 'G', strtotime( $reservation->start_time ) )
                   + floor( (int) date( 'i', strtotime( $reservation->start_time ) ) / 15 ) * 0.25;
    $end_decimal   = date( 'G', strtotime( $reservation->end_time ) )
                   + floor( (int) date( 'i', strtotime( $reservation->end_time ) ) / 15 ) * 0.25;

    wp_send_json_success( [
        'users'           => array_values( array_filter( wp_list_pluck( $attendees, 'user_id' ) ) ),
        'roles'           => array_values( array_filter( wp_list_pluck( $attendees, 'role_slug' ) ) ),
        'meeting_name'    => $reservation->meeting_name,
        'agenda'          => $reservation->agenda,
        'is_open'         => $reservation->is_open,
        'virtual_room_id' => $reservation->virtual_room_id,
        'room_id'         => $reservation->room_id,
        'room_name'       => $reservation->room_name,
        'start_time'      => $start_decimal,
        'end_time'        => $end_decimal,
        'booking_date'    => date( 'Y-m-d', strtotime( $reservation->start_time ) ),
        'display_date'    => date( 'D, M j, Y', strtotime( $reservation->start_time ) ),
        'recurrence'      => $reservation->recurrence,
        'series_id'       => $reservation->series_id,
        'wp_user_name'    => $reservation->wp_user_name,
    ] );
}