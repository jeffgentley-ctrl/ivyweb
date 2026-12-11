<?php
/**
 * Feature: Meeting Room Booking — Outlook calendar invites
 *
 * When a room is booked, changed or cancelled, the booker and every attendee
 * (individual people plus everyone in an invited role) get a calendar invite
 * by email, so the booking shows up in their Outlook calendar (or Google /
 * Apple — any client that reads standard iCalendar invites).
 *
 *   - One invite per booking. A recurring booking goes out as ONE recurring
 *     series (RRULE), not one email per occurrence. Occurrences skipped for
 *     conflicts, or deleted one at a time, are left out (EXDATE); a single
 *     occurrence edited on its own goes out as an exception inside the same
 *     series (RECURRENCE-ID).
 *   - Editing re-sends the invite with a higher SEQUENCE, so Outlook updates
 *     the existing calendar entry instead of adding a second one. Deleting
 *     sends a cancellation, which removes it. People taken off a booking
 *     get a cancellation too.
 *   - Changing a series' recurrence: the old series is cut off at the change
 *     (or cancelled if nothing is left) and the new cadence goes out as a
 *     new series.
 *   - Off until an admin turns it on (Office → Meeting Rooms → Settings).
 *     Once on, it's on for everyone; anyone can opt out from their profile, or
 *     from the link at the bottom of every invite email. Opting out stops
 *     new invites; it doesn't remove ones already in your calendar.
 *   - Only bookings made or changed after this was added get invites.
 *   - Settings (on/off, the "from" address) are on Office → Meeting Rooms →
 *     Settings, with a "Send me a test invite" button.
 *
 * Emails go out after the booking's AJAX response has been sent (shutdown
 * hook + fastcgi_finish_request where available), so booking for a big role
 * doesn't make the person wait.
 *
 * State per booking (UID, SEQUENCE, who was invited, which original date each
 * occurrence belongs to) lives in {prefix}mrb_invites, keyed by the booking's
 * series_id, or "r<reservation id>" for a one-off booking.
 *
 * Added 2026-10-24.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MRB_INVITES_DB_VERSION', '1' );

// ---------------------------------------------------------------------------
// Settings + table
// ---------------------------------------------------------------------------

function mrb_invites_enabled() {
    // Off until an admin turns it on (Office → Meeting Rooms → Settings).
    return get_option( 'mrb_invites_enabled', '0' ) === '1';
}

function mrb_invites_from_email() {
    $e = get_option( 'mrb_invites_from_email', '' );
    return is_email( $e ) ? $e : get_option( 'admin_email' );
}

function mrb_invites_from_name() {
    $n = trim( (string) get_option( 'mrb_invites_from_name', '' ) );
    return $n !== '' ? $n : 'IvyWeb Meeting Rooms';
}

function mrb_invites_maybe_create_table() {
    if ( get_option( 'mrb_invites_db_version' ) === MRB_INVITES_DB_VERSION ) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'mrb_invites';
    dbDelta( "CREATE TABLE $table (
        ikey varchar(64) NOT NULL,
        uid varchar(191) NOT NULL,
        seq int(11) NOT NULL DEFAULT 0,
        recipients longtext NULL,
        occmap longtext NULL,
        seg_start datetime NULL,
        snapshot longtext NULL,
        updated datetime NOT NULL,
        PRIMARY KEY  (ikey)
    ) " . $wpdb->get_charset_collate() . ";" );
    update_option( 'mrb_invites_db_version', MRB_INVITES_DB_VERSION );
}
add_action( 'admin_init', 'mrb_invites_maybe_create_table' );

function mrb_invites_get_state( $ikey ) {
    global $wpdb;
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mrb_invites WHERE ikey = %s", $ikey ) );
    if ( ! $row ) return null;
    $row->recipients = json_decode( (string) $row->recipients, true ) ?: [];
    $row->occmap     = json_decode( (string) $row->occmap, true ) ?: [];
    $row->snapshot   = json_decode( (string) $row->snapshot, true ) ?: [];
    return $row;
}

function mrb_invites_save_state( $ikey, $uid, $seq, $recipients, $occmap, $seg_start, $snapshot ) {
    global $wpdb;
    $wpdb->replace( $wpdb->prefix . 'mrb_invites', [
        'ikey'       => $ikey,
        'uid'        => $uid,
        'seq'        => (int) $seq,
        'recipients' => wp_json_encode( $recipients ),
        'occmap'     => wp_json_encode( $occmap ),
        'seg_start'  => $seg_start,
        'snapshot'   => wp_json_encode( $snapshot ),
        'updated'    => current_time( 'mysql' ),
    ] );
}

// ---------------------------------------------------------------------------
// Opt-out (profile checkbox + link in every invite)
// ---------------------------------------------------------------------------

function mrb_invites_user_opted_out( $user_id ) {
    return get_user_meta( $user_id, 'mrb_invites_optout', true ) === '1';
}

add_action( 'show_user_profile', 'mrb_invites_render_profile_field' );
add_action( 'edit_user_profile', 'mrb_invites_render_profile_field' );
function mrb_invites_render_profile_field( $user ) {
    ?>
    <h2>Outlook Calendar Invites</h2>
    <table class="form-table">
        <tr>
            <th><label for="mrb_invites_optin">Meeting room bookings</label></th>
            <td>
                <label>
                    <input type="checkbox" name="mrb_invites_optin" id="mrb_invites_optin" value="1" <?php checked( ! mrb_invites_user_opted_out( $user->ID ) ); ?> />
                    Email me a calendar invite when I book a meeting room or I'm added to a booking, so it shows up in my Outlook calendar.
                </label>
                <input type="hidden" name="mrb_invites_field_present" value="1" />
            </td>
        </tr>
    </table>
    <?php
}

add_action( 'personal_options_update', 'mrb_invites_save_profile_field' );
add_action( 'edit_user_profile_update', 'mrb_invites_save_profile_field' );
function mrb_invites_save_profile_field( $user_id ) {
    if ( ! current_user_can( 'edit_user', $user_id ) || empty( $_POST['mrb_invites_field_present'] ) ) return;
    update_user_meta( $user_id, 'mrb_invites_optout', empty( $_POST['mrb_invites_optin'] ) ? '1' : '0' );
}

function mrb_invites_optout_url( $user_id ) {
    return add_query_arg( [
        'action' => 'mrb_invites_optout',
        'u'      => $user_id,
        't'      => wp_hash( 'mrb_invites_optout|' . $user_id, 'auth' ),
    ], admin_url( 'admin-ajax.php' ) );
}

/**
 * GET shows a confirm button (so link scanners can't opt people out);
 * the POST from that page is what flips the setting. Same pattern as the
 * reminder unsubscribe link in reminders.php.
 */
add_action( 'wp_ajax_mrb_invites_optout', 'mrb_invites_optout_callback' );
add_action( 'wp_ajax_nopriv_mrb_invites_optout', 'mrb_invites_optout_callback' );
function mrb_invites_optout_callback() {
    $user_id = isset( $_REQUEST['u'] ) ? absint( $_REQUEST['u'] ) : 0;
    $token   = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : '';
    $user    = $user_id ? get_user_by( 'id', $user_id ) : false;
    $valid   = $user && hash_equals( wp_hash( 'mrb_invites_optout|' . $user_id, 'auth' ), $token );

    nocache_headers();
    header( 'Content-Type: text/html; charset=utf-8' );
    $wrap = function ( $title, $html ) {
        echo '<!doctype html><html><head><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
           . '<body style="font-family:sans-serif;max-width:480px;margin:60px auto;padding:0 16px;text-align:center;">' . $html . '</body></html>';
        exit;
    };

    if ( ! $valid ) {
        $wrap( 'Link not valid', '<h2>Link expired or invalid</h2><p>You can turn Outlook invites on or off from your profile page.</p>' );
    }

    if ( isset( $_POST['mrb_confirm'] ) && wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'mrb_invites_optout_' . $user_id ) ) {
        update_user_meta( $user_id, 'mrb_invites_optout', '1' );
        $wrap( 'Invites turned off', '<h2>Done</h2><p>' . esc_html( $user->display_name ) . ', you won\'t get calendar invites for meeting room bookings anymore. '
            . 'Bookings already in your calendar stay there.</p><p><a href="' . esc_url( admin_url( 'profile.php' ) ) . '">Turn them back on from your profile</a></p>' );
    }

    $wrap( 'Stop Outlook invites?',
        '<h2>Stop meeting room calendar invites?</h2>'
        . '<p>' . esc_html( $user->display_name ) . ', you won\'t get calendar invites when you book a room or are added to a booking. You can turn them back on from your profile.</p>'
        . '<form method="post" action="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '">'
        . '<input type="hidden" name="action" value="mrb_invites_optout">'
        . '<input type="hidden" name="u" value="' . esc_attr( $user_id ) . '">'
        . '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
        . '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'mrb_invites_optout_' . $user_id ) ) . '">'
        . '<button type="submit" name="mrb_confirm" value="1" style="font-size:16px;padding:10px 20px;cursor:pointer;">Stop sending invites</button>'
        . '</form>' );
}

// ---------------------------------------------------------------------------
// Queue: ajax.php fires do_action( 'mrb_booking_changed', $ikey ) after a
// create / edit / delete. We collect the keys and process them after the
// response has gone back to the browser.
// ---------------------------------------------------------------------------

function mrb_booking_invite_key( $reservation ) {
    return ! empty( $reservation->series_id ) ? (string) $reservation->series_id : 'r' . (int) $reservation->id;
}

add_action( 'mrb_booking_changed', function ( $ikey ) {
    if ( ! mrb_invites_enabled() || ! $ikey ) return;
    $GLOBALS['mrb_invite_queue'][ $ikey ] = true;
    if ( empty( $GLOBALS['mrb_invite_shutdown_added'] ) ) {
        $GLOBALS['mrb_invite_shutdown_added'] = true;
        add_action( 'shutdown', 'mrb_invites_process_queue', 1 );
    }
} );

function mrb_invites_process_queue() {
    $queue = array_keys( $GLOBALS['mrb_invite_queue'] ?? [] );
    if ( ! $queue ) return;
    if ( function_exists( 'fastcgi_finish_request' ) ) fastcgi_finish_request();
    ignore_user_abort( true );
    mrb_invites_maybe_create_table();
    foreach ( $queue as $ikey ) {
        try {
            mrb_invites_sync( $ikey );
        } catch ( \Throwable $e ) {
            if ( function_exists( 'ivy_log_error' ) ) ivy_log_error( 'MRB invite failed', [ 'key' => $ikey, 'error' => $e->getMessage() ] );
        }
    }
}

// ---------------------------------------------------------------------------
// Sync one booking: compare what's in the database now with what was last
// sent, then send REQUEST / CANCEL emails accordingly.
// ---------------------------------------------------------------------------

function mrb_invites_sync( $ikey ) {
    global $wpdb;
    $table = $wpdb->prefix . 'mrb_reservations';

    if ( strpos( $ikey, 'r' ) === 0 && ctype_digit( substr( $ikey, 1 ) ) ) {
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", (int) substr( $ikey, 1 ) ) );
    } else {
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE series_id = %s ORDER BY start_time ASC", $ikey ) );
    }

    $state = mrb_invites_get_state( $ikey );

    // Whole booking gone → cancel everything that was sent.
    if ( ! $rows ) {
        if ( $state && $state->recipients ) {
            mrb_invites_send_cancel( $state->uid, $state->seq + 1, $state->snapshot, $state->recipients );
            mrb_invites_save_state( $ikey, $state->uid, $state->seq + 1, [], [], null, $state->snapshot );
        }
        return;
    }

    // Monthly bookings on the 29th–31st drift (MRB steps "+1 month" from the
    // previous date), which a calendar recurrence rule can't express — send
    // those occurrences as separate one-off invites instead.
    $recur = $rows[0]->recurrence;
    if ( count( $rows ) > 1 && $recur === 'monthly' && (int) date( 'j', strtotime( $rows[0]->start_time ) ) > 28 ) {
        $live = [];
        foreach ( $rows as $r ) {
            $k = $ikey . '-' . $r->id;
            $live[ $k ] = true;
            mrb_invites_sync_rows( $k, [ $r ], mrb_invites_get_state( $k ) );
        }
        // Occurrences deleted since last time → cancel just those.
        global $wpdb;
        $sent = $wpdb->get_col( $wpdb->prepare(
            "SELECT ikey FROM {$wpdb->prefix}mrb_invites WHERE ikey LIKE %s",
            $wpdb->esc_like( $ikey . '-' ) . '%'
        ) );
        foreach ( (array) $sent as $k ) {
            if ( ! isset( $live[ $k ] ) ) mrb_invites_sync_rows( $k, [], mrb_invites_get_state( $k ) );
        }
        if ( $state && $state->recipients ) mrb_invites_sync_rows( $ikey, [], $state );
        return;
    }

    // A recurrence change keeps the series_id but regenerates everything from
    // the change onward with a new cadence. The "current segment" is the run
    // of rows at the end that share the newest row's cadence; anything before
    // it belongs to the old pattern.
    $last_recur = end( $rows )->recurrence;
    $seg_from   = count( $rows ) - 1;
    while ( $seg_from > 0 && $rows[ $seg_from - 1 ]->recurrence === $last_recur ) $seg_from--;
    $current = array_slice( $rows, $seg_from );
    $older   = array_slice( $rows, 0, $seg_from );
    $seg_start = $current[0]->start_time;

    if ( $state && $older && $state->seg_start && $state->seg_start !== $seg_start ) {
        // Cadence changed since we last sent: close out the old series with
        // just the occurrences that are left from it, then start fresh.
        mrb_invites_sync_rows( $ikey, $older, $state, true );
        $state = null;
        $uid_suffix = '-' . strtotime( $seg_start );
    } else {
        $uid_suffix = ( $state && $state->seg_start === $seg_start ) ? null : '';
    }

    mrb_invites_sync_rows( $ikey, $current, $state, false, $uid_suffix, $seg_start );
}

/**
 * Send the invite for one set of rows (a one-off booking, or one cadence of
 * a series) and remember what was sent.
 *
 * $final — this is the last update for an old series (after a cadence
 * change); its state is kept under "<key>~old" so a later edit doesn't
 * touch it again.
 */
function mrb_invites_sync_rows( $ikey, $rows, $state, $final = false, $uid_suffix = null, $seg_start = null ) {
    $host = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'ivyweb';

    if ( $state ) {
        $uid = $state->uid;
        $seq = $state->seq + 1;
    } else {
        $uid = 'mrb-' . $ikey . ( $uid_suffix ?: '' ) . '@' . $host;
        $seq = 0;
    }

    if ( ! $rows ) {
        if ( $state && $state->recipients ) {
            mrb_invites_send_cancel( $uid, $seq, $state->snapshot, $state->recipients );
        }
        if ( $state ) mrb_invites_save_state( $ikey, $uid, $seq, [], [], null, $state->snapshot );
        return;
    }

    $event = mrb_invites_build_event( $rows, $state ? $state->occmap : [] );

    // Recipients: booker + attendees of every occurrence in this set.
    $recipients = [];
    foreach ( $rows as $r ) {
        foreach ( mrb_invites_recipients_for( $r ) as $u ) {
            $recipients[ $u->ID ] = [ 'email' => $u->user_email, 'name' => $u->display_name ];
        }
    }

    $previous = $state ? $state->recipients : [];
    $removed  = array_diff_key( $previous, $recipients );

    // Nothing that ends up in the invite changed (same times, room, text and
    // people) — don't send everyone an identical "Updated" email.
    $hash = md5( wp_json_encode( [ $event['master'], $event['rrule'], $event['exdates'], $event['overrides'], array_keys( $recipients ) ] ) );
    $event['snapshot']['_hash'] = $hash;
    if ( $state && ! $final && ! $removed && ( $state->snapshot['_hash'] ?? '' ) === $hash && array_keys( $previous ) === array_keys( $recipients ) ) {
        return;
    }
    // Someone who opted out keeps what's already in their calendar.
    foreach ( array_keys( $removed ) as $uid_key ) {
        if ( mrb_invites_user_opted_out( (int) $uid_key ) ) unset( $removed[ $uid_key ] );
    }

    if ( $recipients ) mrb_invites_send( 'REQUEST', $uid, $seq, $event, $recipients );
    if ( $removed )    mrb_invites_send_cancel( $uid, $seq, $event['snapshot'], $removed );

    $save_key = $final ? $ikey . '~old' : $ikey;
    mrb_invites_save_state( $save_key, $uid, $seq, $recipients, $event['occmap'], $final ? null : $seg_start, $event['snapshot'] );
}

/**
 * WP_User objects for a reservation — booker plus attendees (roles expanded),
 * minus anyone who opted out of invites. Uses the same booker lookup as the
 * 1-hour reminders (bookings store the booker's display name).
 */
function mrb_invites_recipients_for( $reservation ) {
    global $wpdb;
    $users = [];

    if ( ! empty( $reservation->wp_user_name ) ) {
        $matches = get_users( [ 'search' => $reservation->wp_user_name, 'search_columns' => [ 'display_name' ], 'number' => 2 ] );
        if ( count( $matches ) === 1 ) $users[ $matches[0]->ID ] = $matches[0];
    }

    $attendees = $wpdb->get_results( $wpdb->prepare(
        "SELECT user_id, role_slug FROM {$wpdb->prefix}mrb_attendees WHERE reservation_id = %d",
        $reservation->id
    ) );
    foreach ( $attendees as $a ) {
        if ( ! empty( $a->user_id ) ) {
            $u = get_user_by( 'id', $a->user_id );
            if ( $u ) $users[ $u->ID ] = $u;
        } elseif ( ! empty( $a->role_slug ) ) {
            foreach ( ivy_audience_users( $a->role_slug, [], true ) as $u ) $users[ $u->ID ] = $u; // department + its managers
        }
    }

    return array_filter( $users, function ( $u ) {
        return is_email( $u->user_email ) && ! mrb_invites_user_opted_out( $u->ID );
    } );
}

// ---------------------------------------------------------------------------
// Turn reservation rows into an event description
// ---------------------------------------------------------------------------

function mrb_invites_room( $room_id ) {
    static $cache = [];
    global $wpdb;
    if ( ! $room_id ) return null;
    if ( ! array_key_exists( $room_id, $cache ) ) {
        $cache[ $room_id ] = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mrb_rooms WHERE id = %d", $room_id ) );
    }
    return $cache[ $room_id ];
}

/** Summary / location / description for one reservation row. */
function mrb_invites_row_fields( $r ) {
    $room  = mrb_invites_room( $r->room_id );
    $vroom = mrb_invites_room( $r->virtual_room_id );

    $location = $room ? trim( $room->name . ( ! empty( $room->location ) ? ' — ' . $room->location : '' ) ) : 'Meeting room';
    $desc     = [];
    if ( $vroom && ! empty( $vroom->meeting_url ) ) {
        $location .= ' / ' . $vroom->name;
        $desc[]    = 'Join online: ' . $vroom->meeting_url;
    }
    if ( ! empty( $r->agenda ) ) $desc[] = "Agenda:\n" . $r->agenda;
    $desc[] = 'Booked by ' . ( $r->wp_user_name ?: 'someone' ) . ' on IvyWeb.';
    $page = get_option( 'mrb_booking_page_url', '' );
    if ( $page ) $desc[] = 'Change or cancel this booking on IvyWeb: ' . $page;

    return [
        'summary'     => $r->meeting_name ?: 'Meeting',
        'location'    => $location,
        'description' => implode( "\n\n", $desc ),
        'start'       => $r->start_time,
        'end'         => $r->end_time,
    ];
}

/**
 * Builds the master event (+ RRULE / EXDATE / exceptions for a series).
 * $occmap remembers which original date each reservation row belongs to, so
 * an occurrence moved to another day on its own still replaces the right
 * instance in Outlook.
 */
function mrb_invites_build_event( $rows, $occmap ) {
    $base   = $rows[0];
    $master = mrb_invites_row_fields( $base );
    $event  = [ 'master' => $master, 'rrule' => null, 'exdates' => [], 'overrides' => [], 'occmap' => [], 'snapshot' => $master ];

    $interval = count( $rows ) > 1 ? mrb_get_recurrence_interval( $base->recurrence ) : null;
    if ( ! $interval ) {
        $event['occmap'] = [ (string) $base->id => substr( $base->start_time, 0, 10 ) ];
        return $event;
    }

    // Expected dates, stepping exactly the way MRB itself does.
    $last_date = substr( end( $rows )->start_time, 0, 10 );
    $expected  = [];
    $d         = substr( $base->start_time, 0, 10 );
    $guard     = 0;
    while ( $d <= $last_date && $guard++ < 1000 ) {
        $expected[] = $d;
        $d = date( 'Y-m-d', strtotime( $d . ' ' . $interval ) );
    }
    // Make sure the last row's own date is covered even if rows drifted.
    $until_date = end( $expected );

    $base_time_start = substr( $base->start_time, 11 );
    $base_time_end   = substr( $base->end_time, 11 );
    $same = function ( $r ) use ( $base, $base_time_start, $base_time_end ) {
        return substr( $r->start_time, 11 ) === $base_time_start
            && substr( $r->end_time, 11 ) === $base_time_end
            && (int) $r->room_id === (int) $base->room_id
            && (int) $r->virtual_room_id === (int) $base->virtual_room_id
            && (string) $r->meeting_name === (string) $base->meeting_name
            && (string) $r->agenda === (string) $base->agenda;
    };

    $taken = [];
    $by_date = [];
    foreach ( $rows as $r ) $by_date[ substr( $r->start_time, 0, 10 ) ][] = $r;

    // Rows sitting on an expected date belong to that date.
    $unplaced = [];
    foreach ( $rows as $r ) {
        $rd = substr( $r->start_time, 0, 10 );
        if ( in_array( $rd, $expected, true ) && ! isset( $taken[ $rd ] ) ) {
            $taken[ $rd ] = $r;
        } else {
            $unplaced[] = $r;
        }
    }
    // Rows moved off their date: use the date we recorded for them before.
    foreach ( $unplaced as $r ) {
        $orig = $occmap[ (string) $r->id ] ?? null;
        if ( $orig && in_array( $orig, $expected, true ) && ! isset( $taken[ $orig ] ) ) {
            $taken[ $orig ] = $r;
        }
        // Otherwise it can't be tied to an instance of this series; it's
        // left out rather than guessed.
    }

    foreach ( $expected as $date ) {
        if ( ! isset( $taken[ $date ] ) ) {
            $event['exdates'][] = $date . ' ' . $base_time_start;
            continue;
        }
        $r = $taken[ $date ];
        $event['occmap'][ (string) $r->id ] = $date;
        if ( ! $same( $r ) || substr( $r->start_time, 0, 10 ) !== $date ) {
            $event['overrides'][] = [ 'recurrence_id' => $date . ' ' . $base_time_start ] + mrb_invites_row_fields( $r );
        }
    }

    $map = [ 'weekly' => 'FREQ=WEEKLY;INTERVAL=1', 'biweekly' => 'FREQ=WEEKLY;INTERVAL=2', 'monthly' => 'FREQ=MONTHLY;INTERVAL=1' ];
    $event['rrule'] = ( $map[ $base->recurrence ] ?? 'FREQ=WEEKLY;INTERVAL=1' )
        . ';UNTIL=' . mrb_invites_utc( $until_date . ' ' . $base_time_start );

    return $event;
}

// ---------------------------------------------------------------------------
// iCalendar output
// ---------------------------------------------------------------------------

function mrb_invites_tz() {
    return wp_timezone();
}

function mrb_invites_tzid() {
    $name = wp_timezone_string();
    // Offsets like "+00:00" aren't valid TZIDs — fall back to UTC times.
    return preg_match( '/^[A-Za-z]/', $name ) ? $name : null;
}

/** Site-local "Y-m-d H:i:s" → UTC "Ymd\THis\Z". */
function mrb_invites_utc( $local ) {
    $dt = new DateTimeImmutable( $local, mrb_invites_tz() );
    return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
}

/** A DTSTART-style property for a site-local datetime. */
function mrb_invites_dtprop( $prop, $local ) {
    $tzid = mrb_invites_tzid();
    if ( ! $tzid ) return $prop . ':' . mrb_invites_utc( $local );
    return $prop . ';TZID=' . $tzid . ':' . date( 'Ymd\THis', strtotime( $local ) );
}

/**
 * VTIMEZONE block covering the given years, built from PHP's own transition
 * data so daylight-saving changes inside a recurring series are right.
 */
function mrb_invites_vtimezone( $from_ts, $to_ts ) {
    $tzid = mrb_invites_tzid();
    if ( ! $tzid ) return [];
    $tz = mrb_invites_tz();

    $start = ( new DateTimeImmutable( '@' . $from_ts ) )->modify( '-1 year' )->getTimestamp();
    $end   = ( new DateTimeImmutable( '@' . $to_ts ) )->modify( '+1 year' )->getTimestamp();
    $tr    = $tz->getTransitions( $start, $end );

    $lines = [ 'BEGIN:VTIMEZONE', 'TZID:' . $tzid ];
    $fmt_off = function ( $s ) {
        $sign = $s < 0 ? '-' : '+';
        $s    = abs( $s );
        return $sign . sprintf( '%02d%02d', intdiv( $s, 3600 ), intdiv( $s % 3600, 60 ) );
    };

    if ( count( $tr ) <= 1 ) {
        $off = $tr ? $tr[0]['offset'] : 0;
        $lines = array_merge( $lines, [ 'BEGIN:STANDARD', 'DTSTART:19700101T000000', 'TZOFFSETFROM:' . $fmt_off( $off ), 'TZOFFSETTO:' . $fmt_off( $off ), 'END:STANDARD' ] );
    } else {
        for ( $i = 1; $i < count( $tr ); $i++ ) {
            $prev  = $tr[ $i - 1 ]['offset'];
            $t     = $tr[ $i ];
            $local = ( new DateTimeImmutable( '@' . ( $t['ts'] + $prev ) ) )->format( 'Ymd\THis' );
            $kind  = $t['isdst'] ? 'DAYLIGHT' : 'STANDARD';
            $lines = array_merge( $lines, [
                'BEGIN:' . $kind,
                'DTSTART:' . $local,
                'TZOFFSETFROM:' . $fmt_off( $prev ),
                'TZOFFSETTO:' . $fmt_off( $t['offset'] ),
                'TZNAME:' . $t['abbr'],
                'END:' . $kind,
            ] );
        }
    }
    $lines[] = 'END:VTIMEZONE';
    return $lines;
}

function mrb_invites_escape( $text ) {
    $text = str_replace( [ '\\', ';', ',', "\r\n", "\r", "\n" ], [ '\\\\', '\;', '\,', '\n', '\n', '\n' ], (string) $text );
    return $text;
}

/** Fold to 75 octets per line as RFC 5545 requires, CRLF line ends. */
function mrb_invites_fold( $lines ) {
    $out = [];
    foreach ( $lines as $line ) {
        while ( strlen( $line ) > 75 ) {
            $cut = 75;
            // Don't split a multi-byte UTF-8 character.
            while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) $cut--;
            $out[] = substr( $line, 0, $cut );
            $line  = ' ' . substr( $line, $cut );
        }
        $out[] = $line;
    }
    return implode( "\r\n", $out ) . "\r\n";
}

function mrb_invites_vevent( $uid, $seq, $f, $attendees, $status, $extra = [] ) {
    $lines = [
        'BEGIN:VEVENT',
        'UID:' . $uid,
        'SEQUENCE:' . (int) $seq,
        'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
        mrb_invites_dtprop( 'DTSTART', $f['start'] ),
        mrb_invites_dtprop( 'DTEND', $f['end'] ),
    ];
    $lines = array_merge( $lines, $extra );
    $lines[] = 'SUMMARY:' . mrb_invites_escape( $f['summary'] );
    $lines[] = 'LOCATION:' . mrb_invites_escape( $f['location'] );
    if ( ! empty( $f['description'] ) ) $lines[] = 'DESCRIPTION:' . mrb_invites_escape( $f['description'] );
    $lines[] = 'ORGANIZER;CN="' . str_replace( '"', '', mrb_invites_from_name() ) . '":mailto:' . mrb_invites_from_email();
    foreach ( $attendees as $a ) {
        $lines[] = 'ATTENDEE;CN="' . str_replace( '"', '', $a['name'] ) . '";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=FALSE:mailto:' . $a['email'];
    }
    $lines[] = 'STATUS:' . $status;
    $lines[] = 'TRANSP:OPAQUE';
    $lines[] = 'END:VEVENT';
    return $lines;
}

function mrb_invites_ics( $method, $uid, $seq, $event, $attendees ) {
    $starts = [ strtotime( $event['master']['start'] ) ];
    $ends   = [ strtotime( $event['master']['end'] ) ];
    foreach ( $event['overrides'] ?? [] as $o ) { $starts[] = strtotime( $o['start'] ); $ends[] = strtotime( $o['end'] ); }
    if ( ! empty( $event['rrule'] ) && preg_match( '/UNTIL=(\d{8}T\d{6}Z)/', $event['rrule'], $m ) ) {
        $ends[] = strtotime( $m[1] );
    }

    $status = $method === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED';
    $lines  = [ 'BEGIN:VCALENDAR', 'PRODID:-//Ivy Computer//IvyWeb Meeting Rooms//EN', 'VERSION:2.0', 'CALSCALE:GREGORIAN', 'METHOD:' . $method ];
    $lines  = array_merge( $lines, mrb_invites_vtimezone( min( $starts ), max( $ends ) ) );

    $extra = [];
    if ( ! empty( $event['rrule'] ) ) {
        $extra[] = 'RRULE:' . $event['rrule'];
        foreach ( $event['exdates'] as $ex ) $extra[] = mrb_invites_dtprop( 'EXDATE', $ex );
    }
    $lines = array_merge( $lines, mrb_invites_vevent( $uid, $seq, $event['master'], $attendees, $status, $extra ) );

    if ( $method === 'REQUEST' ) {
        foreach ( $event['overrides'] ?? [] as $o ) {
            $lines = array_merge( $lines, mrb_invites_vevent( $uid, $seq, $o, $attendees, $status, [ mrb_invites_dtprop( 'RECURRENCE-ID', $o['recurrence_id'] ) ] ) );
        }
    }

    $lines[] = 'END:VCALENDAR';
    return mrb_invites_fold( $lines );
}

// ---------------------------------------------------------------------------
// Sending
// ---------------------------------------------------------------------------

/**
 * One email per person (so each gets their own opt-out link). The invite is
 * attached the way Outlook expects — as a text/calendar alternative part
 * (PHPMailer's Ical property) — so it's processed as a real meeting.
 */
function mrb_invites_send( $method, $uid, $seq, $event, $recipients ) {
    $attendees = array_values( $recipients );
    $ics       = mrb_invites_ics( $method, $uid, $seq, $event, $attendees );
    $m         = $event['master'];
    $when      = date_i18n( 'l, F j, Y \a\t g:i A', strtotime( $m['start'] ) );
    $is_series = ! empty( $event['rrule'] );

    if ( $method === 'CANCEL' ) {
        $subject = 'Canceled: ' . $m['summary'];
        $intro   = "This meeting room booking was canceled" . ( $is_series ? ' (whole series)' : '' ) . ":\n\n";
    } else {
        $subject = ( $seq > 0 ? 'Updated: ' : '' ) . $m['summary'] . ' — ' . $when;
        $intro   = ( $seq > 0 ? "This meeting room booking was updated:\n\n" : "You've been added to a meeting room booking:\n\n" );
    }

    foreach ( $recipients as $user_id => $r ) {
        $body = $intro
              . $m['summary'] . "\n"
              . $when . ( $is_series ? ' (repeats)' : '' ) . "\n"
              . $m['location'] . "\n\n"
              . ( $method === 'CANCEL' ? '' : "It's been added to your calendar.\n\n" )
              . "---\nDon't want these calendar invites? " . mrb_invites_optout_url( (int) $user_id ) . "\n";

        // PHPMailer only adds the text/calendar part to a multipart/alternative
        // message, so send it as HTML with a plain-text alternative.
        $set_ical = function ( $phpmailer ) use ( $ics, $body ) {
            $phpmailer->isHTML( true );
            $phpmailer->Body    = '<div style="font-family:Segoe UI,Arial,sans-serif;font-size:14px;">' . make_clickable( nl2br( esc_html( $body ) ) ) . '</div>';
            $phpmailer->AltBody = $body;
            $phpmailer->Ical    = $ics;
            $phpmailer->addCustomHeader( 'Content-Class', 'urn:content-classes:calendarmessage' );
        };

        // Also attach invite.ics, for mail setups that bypass PHPMailer's
        // body building (some SMTP/API plugins) — the person can still
        // open it to add the meeting.
        $tmp_dir  = trailingslashit( get_temp_dir() ) . 'ivy-invite-' . wp_generate_password( 12, false );
        $ics_path = wp_mkdir_p( $tmp_dir ) ? $tmp_dir . '/invite.ics' : '';
        if ( $ics_path && file_put_contents( $ics_path, $ics ) === false ) $ics_path = '';

        add_action( 'phpmailer_init', $set_ical );
        wp_mail(
            $r['email'],
            $subject,
            $body,
            [ 'From: ' . mrb_invites_from_name() . ' <' . mrb_invites_from_email() . '>' ],
            $ics_path ? [ $ics_path ] : []
        );
        remove_action( 'phpmailer_init', $set_ical );

        // wp_mail() reuses one PHPMailer object and doesn't clear Ical —
        // reset it so the next unrelated email isn't sent as an invite.
        if ( isset( $GLOBALS['phpmailer'] ) && is_object( $GLOBALS['phpmailer'] ) ) {
            $GLOBALS['phpmailer']->Ical = '';
        }
        if ( $ics_path && is_file( $ics_path ) ) @unlink( $ics_path );
        if ( is_dir( $tmp_dir ) ) @rmdir( $tmp_dir );
    }
}

function mrb_invites_send_cancel( $uid, $seq, $snapshot, $recipients ) {
    if ( ! $snapshot ) return;
    $event = [ 'master' => $snapshot, 'rrule' => null, 'exdates' => [], 'overrides' => [] ];
    mrb_invites_send( 'CANCEL', $uid, $seq, $event, $recipients );
}

// ---------------------------------------------------------------------------
// Test invite (Office → Meeting Rooms → Settings)
// ---------------------------------------------------------------------------

function mrb_invites_send_test( $user ) {
    $start = date( 'Y-m-d H:00:00', current_time( 'timestamp' ) + DAY_IN_SECONDS );
    $event = [
        'master'    => [
            'summary'     => 'IvyWeb test invite',
            'location'    => 'Test room',
            'description' => 'A test calendar invite from IvyWeb Meeting Rooms. You can delete it.',
            'start'       => $start,
            'end'         => date( 'Y-m-d H:i:s', strtotime( $start ) + HOUR_IN_SECONDS ),
        ],
        'rrule'     => null,
        'exdates'   => [],
        'overrides' => [],
    ];
    $host = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'ivyweb';
    mrb_invites_send( 'REQUEST', 'mrb-test-' . time() . '@' . $host, 0, $event, [ $user->ID => [ 'email' => $user->user_email, 'name' => $user->display_name ] ] );
}
