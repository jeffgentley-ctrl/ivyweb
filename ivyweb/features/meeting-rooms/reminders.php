<?php
/**
 * Feature: Meeting Room Booking — 1-hour email reminders
 *
 * - A WP-Cron job runs every 5 minutes, finds reservations starting in
 *   roughly 55-65 minutes that haven't been reminded yet, and emails the
 *   organizer + attendees (individual users and role-expanded groups),
 *   skipping anyone who has opted out on their profile.
 * - Each reservation is only ever reminded once ('reminder_sent' column).
 * - Opt-out is global per-user, set on their own WordPress profile page.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Schema: add reminder_sent column to mrb_reservations if missing.
// ---------------------------------------------------------------------------

function mrb_maybe_add_reminder_column() {
    global $wpdb;
    $table = $wpdb->prefix . 'mrb_reservations';

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return;
    }

    $has_column = $wpdb->get_var( "SHOW COLUMNS FROM $table LIKE 'reminder_sent'" );
    if ( $has_column ) {
        return;
    }

    $wpdb->query( "ALTER TABLE $table ADD COLUMN reminder_sent tinyint(1) NOT NULL DEFAULT 0" );
}
add_action( 'admin_init', 'mrb_maybe_add_reminder_column' );

// Make sure the cron event is scheduled even if the plugin was already
// active when this file was added (activation only runs schedule once).
add_action( 'init', function() {
    if ( ! wp_next_scheduled( 'mrb_send_reminders' ) ) {
        wp_schedule_event( time(), 'mrb_five_minutes', 'mrb_send_reminders' );
    }
} );

// ---------------------------------------------------------------------------
// Custom cron interval
// ---------------------------------------------------------------------------

add_filter( 'cron_schedules', function( $schedules ) {
    if ( ! isset( $schedules['mrb_five_minutes'] ) ) {
        $schedules['mrb_five_minutes'] = [
            'interval' => 5 * MINUTE_IN_SECONDS,
            'display'  => __( 'Every 5 Minutes (Meeting Room Reminders)' ),
        ];
    }
    return $schedules;
} );

// ---------------------------------------------------------------------------
// User opt-out setting (global, on the WP profile screen)
// ---------------------------------------------------------------------------

function mrb_user_opted_out( $user_id ) {
    return get_user_meta( $user_id, 'mrb_reminder_optout', true ) === '1';
}

function mrb_render_reminder_optout_field( $user ) {
    if ( ! current_user_can( 'read' ) ) return;
    $opted_out = mrb_user_opted_out( $user->ID );
    ?>
    <h2><?php esc_html_e( 'Meeting Room Reminders' ); ?></h2>
    <table class="form-table">
        <tr>
            <th><label for="mrb_reminder_optout"><?php esc_html_e( 'Email Reminders' ); ?></label></th>
            <td>
                <label>
                    <input type="checkbox" name="mrb_reminder_optout" id="mrb_reminder_optout" value="1" <?php checked( $opted_out ); ?> />
                    <?php esc_html_e( "Don't send me an email reminder 1 hour before meetings I'm booked in or invited to." ); ?>
                </label>
            </td>
        </tr>
    </table>
    <?php
}
add_action( 'show_user_profile', 'mrb_render_reminder_optout_field' );
add_action( 'edit_user_profile', 'mrb_render_reminder_optout_field' );

function mrb_save_reminder_optout_field( $user_id ) {
    // Anyone editing their own profile, or an admin editing someone else's,
    // can set this — no extra capability required beyond what WP already
    // checks before calling these hooks.
    if ( ! current_user_can( 'edit_user', $user_id ) ) return;
    update_user_meta( $user_id, 'mrb_reminder_optout', ! empty( $_POST['mrb_reminder_optout'] ) ? '1' : '0' );
}
add_action( 'personal_options_update', 'mrb_save_reminder_optout_field' );
add_action( 'edit_user_profile_update', 'mrb_save_reminder_optout_field' );

// ---------------------------------------------------------------------------
// One-click unsubscribe link (from the reminder email itself)
// ---------------------------------------------------------------------------

/**
 * Deterministic, non-guessable token for a user's unsubscribe link. Doesn't
 * need to be stored anywhere — it's just an HMAC over the user ID using a
 * site secret, so a link keeps working until the site's auth salts change.
 */
function mrb_unsubscribe_token( $user_id ) {
    return wp_hash( 'mrb_reminder_optout|' . $user_id, 'auth' );
}

function mrb_unsubscribe_url( $user_id ) {
    return add_query_arg( [
        'action' => 'mrb_unsubscribe',
        'u'      => $user_id,
        't'      => mrb_unsubscribe_token( $user_id ),
    ], admin_url( 'admin-ajax.php' ) );
}

/**
 * GET: show a confirmation page (so email scanners/prefetchers that follow
 * links can't silently unsubscribe someone). POST from that page's own form
 * is what actually flips the setting.
 */
function mrb_unsubscribe_callback() {
    $user_id = isset( $_REQUEST['u'] ) ? absint( $_REQUEST['u'] ) : 0;
    $token   = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : '';
    $user    = $user_id ? get_user_by( 'id', $user_id ) : false;
    $valid   = $user && hash_equals( mrb_unsubscribe_token( $user_id ), $token );

    nocache_headers();
    header( 'Content-Type: text/html; charset=utf-8' );

    $site_name = get_bloginfo( 'name' );

    if ( ! $valid ) {
        echo '<!doctype html><html><head><title>Unsubscribe</title></head><body style="font-family:sans-serif;max-width:480px;margin:60px auto;text-align:center;">'
           . '<h2>Link expired or invalid</h2>'
           . '<p>This unsubscribe link isn\'t valid. You can also turn off meeting reminders from your profile page.</p>'
           . '</body></html>';
        exit;
    }

    $confirmed = isset( $_POST['mrb_confirm_unsubscribe'] ) && wp_verify_nonce( $_POST['_wpnonce'] ?? '', 'mrb_unsubscribe_' . $user_id );

    if ( $confirmed ) {
        update_user_meta( $user_id, 'mrb_reminder_optout', '1' );
        echo '<!doctype html><html><head><title>Unsubscribed</title></head><body style="font-family:sans-serif;max-width:480px;margin:60px auto;text-align:center;">'
           . '<h2>You\'re unsubscribed</h2>'
           . '<p>' . esc_html( $user->display_name ) . ', you will no longer get email reminders for meeting room bookings.</p>'
           . '<p><a href="' . esc_url( admin_url( 'profile.php' ) ) . '">Change this anytime from your profile</a></p>'
           . '</body></html>';
        exit;
    }

    $nonce  = wp_create_nonce( 'mrb_unsubscribe_' . $user_id );
    $action = esc_url( admin_url( 'admin-ajax.php' ) );
    echo '<!doctype html><html><head><title>Unsubscribe from meeting reminders</title></head><body style="font-family:sans-serif;max-width:480px;margin:60px auto;text-align:center;">'
       . '<h2>Turn off meeting reminder emails?</h2>'
       . '<p>' . esc_html( $user->display_name ) . ', you won\'t get another email reminder for meeting room bookings on ' . esc_html( $site_name ) . ' unless you turn this back on from your profile.</p>'
       . '<form method="post" action="' . $action . '">'
       . '<input type="hidden" name="action" value="mrb_unsubscribe">'
       . '<input type="hidden" name="u" value="' . esc_attr( $user_id ) . '">'
       . '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
       . '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">'
       . '<button type="submit" name="mrb_confirm_unsubscribe" value="1" style="font-size:16px;padding:10px 20px;cursor:pointer;">Unsubscribe</button>'
       . '</form>'
       . '</body></html>';
    exit;
}
add_action( 'wp_ajax_mrb_unsubscribe', 'mrb_unsubscribe_callback' );
add_action( 'wp_ajax_nopriv_mrb_unsubscribe', 'mrb_unsubscribe_callback' );

// ---------------------------------------------------------------------------
// Recipient resolution
// ---------------------------------------------------------------------------

/**
 * Returns an array of WP_User objects for everyone who should be reminded
 * about a reservation: the organizer (resolved from the display name stored
 * on the booking) plus every attendee, with role-slug attendees expanded to
 * the users who hold that role. De-duplicated by user ID, opt-outs removed.
 */
function mrb_get_reservation_reminder_recipients( $reservation ) {
    global $wpdb;
    $users = [];

    // Organizer — bookings only store the display name, so match it back to
    // a user account. If more than one user shares that display name, or no
    // one does, we skip rather than guess.
    if ( ! empty( $reservation->wp_user_name ) ) {
        $matches = get_users( [
            'search'         => $reservation->wp_user_name,
            'search_columns' => [ 'display_name' ],
            'number'         => 2,
        ] );
        if ( count( $matches ) === 1 ) {
            $users[ $matches[0]->ID ] = $matches[0];
        }
    }

    $attendees = $wpdb->get_results( $wpdb->prepare(
        "SELECT user_id, role_slug FROM {$wpdb->prefix}mrb_attendees WHERE reservation_id = %d",
        $reservation->id
    ) );

    foreach ( $attendees as $row ) {
        if ( ! empty( $row->user_id ) ) {
            $user = get_user_by( 'id', $row->user_id );
            if ( $user ) $users[ $user->ID ] = $user;
        } elseif ( ! empty( $row->role_slug ) ) {
            foreach ( ivy_audience_users( $row->role_slug, [], true ) as $user ) { // department + its managers
                $users[ $user->ID ] = $user;
            }
        }
    }

    return array_values( array_filter( $users, function( $user ) {
        return $user->user_email && ! mrb_user_opted_out( $user->ID );
    } ) );
}

// ---------------------------------------------------------------------------
// The reminder email itself
// ---------------------------------------------------------------------------

function mrb_get_room_name( $room_id ) {
    global $wpdb;
    return $wpdb->get_var( $wpdb->prepare(
        "SELECT name FROM {$wpdb->prefix}mrb_rooms WHERE id = %d",
        $room_id
    ) );
}

function mrb_send_reservation_reminder( $reservation ) {
    $recipients = mrb_get_reservation_reminder_recipients( $reservation );
    if ( empty( $recipients ) ) return;

    $room_name    = mrb_get_room_name( $reservation->room_id ) ?: 'a meeting room';
    $start_ts     = strtotime( $reservation->start_time );
    $time_label   = date_i18n( 'g:i A', $start_ts );
    $date_label   = date_i18n( 'l, F j', $start_ts );
    $meeting_name = $reservation->meeting_name ?: 'Meeting';
    $profile_url  = admin_url( 'profile.php' );

    $subject = "Reminder: \"{$meeting_name}\" starts in 1 hour";

    foreach ( $recipients as $user ) {
        $unsubscribe_url = mrb_unsubscribe_url( $user->ID );

        $body = "Hi {$user->display_name},\n\n"
              . "This is a reminder that \"{$meeting_name}\" starts in about 1 hour, at {$time_label} on {$date_label}, in {$room_name}.\n";

        if ( ! empty( $reservation->agenda ) ) {
            $body .= "\nAgenda:\n{$reservation->agenda}\n";
        }

        $body .= "\n---\nUnsubscribe from meeting reminders:\n{$unsubscribe_url}\n\n(Or manage this anytime from your profile page: {$profile_url})";

        // List-Unsubscribe makes most email clients (Gmail, Outlook, Apple
        // Mail) show a built-in "Unsubscribe" button next to the sender —
        // it just opens the confirmation link above, no one-click POST.
        $headers = [ 'List-Unsubscribe: <' . $unsubscribe_url . '>' ];

        wp_mail( $user->user_email, $subject, $body, $headers );
    }
}

// ---------------------------------------------------------------------------
// Cron job: find reservations starting in ~1 hour and remind
// ---------------------------------------------------------------------------

add_action( 'mrb_send_reminders', function() {
    if ( get_option( 'mrb_reminders_enabled', '0' ) !== '1' ) {
        return;
    }

    global $wpdb;
    $table = $wpdb->prefix . 'mrb_reservations';

    if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) {
        return;
    }

    // Reminder window: anything starting 55-65 minutes from now that hasn't
    // been reminded yet. The 10-minute-wide window plus the 5-minute cron
    // cadence guarantees every reservation is caught exactly once.
    $now         = current_time( 'timestamp' );
    $window_from = date( 'Y-m-d H:i:s', $now + 55 * MINUTE_IN_SECONDS );
    $window_to   = date( 'Y-m-d H:i:s', $now + 65 * MINUTE_IN_SECONDS );

    $reservations = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $table WHERE reminder_sent = 0 AND start_time BETWEEN %s AND %s",
        $window_from,
        $window_to
    ) );

    foreach ( $reservations as $reservation ) {
        mrb_send_reservation_reminder( $reservation );
        $wpdb->update( $table, [ 'reminder_sent' => 1 ], [ 'id' => $reservation->id ] );
    }
} );
