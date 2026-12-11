<?php
/**
 * Meeting Rooms — iCal subscription feeds (read-only)
 *
 * Lets people subscribe to room bookings in Outlook / Google / Apple calendars.
 *
 * Feed URL:  https://site/?mrb_ical=<user token>&feed=mine|all|room[&room=<id>]
 *   mine = meetings the user booked or is an attendee of (user or role)
 *   all  = every room booking
 *   room = one room
 * Tokens are per user (user meta mrb_ical_token). Resetting a token kills that user's old links.
 *
 * Users get their links on their WP profile page, or anywhere [mrb_ical_feeds] is placed.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MRB_ICAL_DAYS_BACK',  60 );   // how far back the feed goes
define( 'MRB_ICAL_DAYS_AHEAD', 365 );  // how far ahead

/* ------------------------------------------------------------------------
 * Tokens
 * --------------------------------------------------------------------- */

function mrb_ical_get_token( $user_id, $reset = false ) {
    $token = get_user_meta( $user_id, 'mrb_ical_token', true );
    if ( $reset || ! $token ) {
        $token = wp_generate_password( 32, false, false );
        update_user_meta( $user_id, 'mrb_ical_token', $token );
    }
    return $token;
}

function mrb_ical_user_from_token( $token ) {
    if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) return null;
    $users = get_users( [
        'meta_key'   => 'mrb_ical_token',
        'meta_value' => $token,
        'number'     => 1,
    ] );
    return $users ? $users[0] : null;
}

function mrb_ical_feed_url( $token, $feed, $room_id = 0 ) {
    $args = [ 'mrb_ical' => $token, 'feed' => $feed ];
    if ( $feed === 'room' ) $args['room'] = (int) $room_id;
    return add_query_arg( $args, home_url( '/' ) );
}

/* ------------------------------------------------------------------------
 * Feed endpoint
 * Runs early on init so login-wall plugins (which usually hook
 * template_redirect) don't bounce Outlook to a login page.
 * --------------------------------------------------------------------- */

add_action( 'init', 'mrb_ical_maybe_serve', 1 );

function mrb_ical_maybe_serve() {
    if ( empty( $_GET['mrb_ical'] ) ) return;

    $user = mrb_ical_user_from_token( sanitize_text_field( wp_unslash( $_GET['mrb_ical'] ) ) );
    if ( ! $user ) {
        status_header( 404 );
        header( 'Content-Type: text/plain; charset=utf-8' );
        echo 'Calendar feed not found. Get a new link from IvyWeb.';
        exit;
    }

    $feed    = isset( $_GET['feed'] ) ? sanitize_key( $_GET['feed'] ) : 'mine';
    $room_id = isset( $_GET['room'] ) ? absint( $_GET['room'] ) : 0;
    if ( ! in_array( $feed, [ 'mine', 'all', 'room' ], true ) ) $feed = 'mine';

    $rows = mrb_ical_fetch_rows( $user, $feed, $room_id );
    $name = mrb_ical_calendar_name( $user, $feed, $room_id );
    $ics  = mrb_ical_build( $name, $rows );

    nocache_headers();
    header( 'Content-Type: text/calendar; charset=utf-8' );
    header( 'Content-Disposition: inline; filename="ivyweb-meeting-rooms.ics"' );
    echo $ics;
    exit;
}

/* ------------------------------------------------------------------------
 * Data
 * --------------------------------------------------------------------- */

function mrb_ical_fetch_rows( $user, $feed, $room_id ) {
    global $wpdb;
    $t_res   = $wpdb->prefix . 'mrb_reservations';
    $t_rooms = $wpdb->prefix . 'mrb_rooms';
    $t_att   = $wpdb->prefix . 'mrb_attendees';

    $now   = current_time( 'timestamp' );
    $from  = date( 'Y-m-d H:i:s', $now - MRB_ICAL_DAYS_BACK * DAY_IN_SECONDS );
    $to    = date( 'Y-m-d H:i:s', $now + MRB_ICAL_DAYS_AHEAD * DAY_IN_SECONDS );

    $select = "SELECT DISTINCT r.*, rm.name AS room_name, rm.location AS room_location,
                      vr.name AS vroom_name, vr.meeting_url AS vroom_url
               FROM $t_res r
               LEFT JOIN $t_rooms rm ON r.room_id = rm.id
               LEFT JOIN $t_rooms vr ON r.virtual_room_id = vr.id";

    $where  = [ 'r.start_time BETWEEN %s AND %s' ];
    $params = [ $from, $to ];

    if ( $feed === 'room' ) {
        $where[]  = 'r.room_id = %d';
        $params[] = $room_id;
    } elseif ( $feed === 'mine' ) {
        $mine     = [ 'r.wp_user_name = %s' ];
        $params[] = $user->display_name;
        $select  .= " LEFT JOIN $t_att att ON r.id = att.reservation_id";
        $mine[]   = 'att.user_id = %d';
        $params[] = $user->ID;
        $roles    = array_values( (array) $user->roles );
        if ( $roles ) {
            $mine[] = 'att.role_slug IN (' . implode( ',', array_fill( 0, count( $roles ), '%s' ) ) . ')';
            $params = array_merge( $params, $roles );
        }
        $where[] = '(' . implode( ' OR ', $mine ) . ')';
    }

    $sql = $select . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY r.start_time ASC';
    return $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
}

function mrb_ical_calendar_name( $user, $feed, $room_id ) {
    global $wpdb;
    if ( $feed === 'all' ) return 'IvyWeb – All Meeting Rooms';
    if ( $feed === 'room' ) {
        $name = $wpdb->get_var( $wpdb->prepare( "SELECT name FROM {$wpdb->prefix}mrb_rooms WHERE id = %d", $room_id ) );
        return 'IvyWeb – ' . ( $name ?: 'Meeting Room' );
    }
    return 'IvyWeb – My Meetings';
}

/* ------------------------------------------------------------------------
 * iCal output
 * --------------------------------------------------------------------- */

function mrb_ical_esc( $text ) {
    $text = str_replace( [ "\r\n", "\r" ], "\n", (string) $text );
    $text = str_replace( [ '\\', ';', ',', "\n" ], [ '\\\\', '\;', '\,', '\n' ], $text );
    return $text;
}

/** Site-local MySQL datetime -> UTC iCal stamp. */
function mrb_ical_utc( $local ) {
    try {
        $dt = new DateTime( $local, wp_timezone() );
        $dt->setTimezone( new DateTimeZone( 'UTC' ) );
        return $dt->format( 'Ymd\THis\Z' );
    } catch ( Exception $e ) {
        return gmdate( 'Ymd\THis\Z' );
    }
}

/** Fold lines at 75 octets per RFC 5545 without splitting UTF-8 characters. */
function mrb_ical_fold( $line ) {
    $out = '';
    $max = 75; // first line 75 octets; continuation lines 74 + the leading space
    while ( strlen( $line ) > $max ) {
        $cut = $max;
        while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) $cut--;
        $out  .= substr( $line, 0, $cut ) . "\r\n ";
        $line  = substr( $line, $cut );
        $max   = 74;
    }
    return $out . $line . "\r\n";
}

function mrb_ical_build( $cal_name, $rows ) {
    $host  = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'ivyweb';
    $stamp = gmdate( 'Ymd\THis\Z' );
    $page  = get_option( 'mrb_booking_page_url', '' );

    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Ivy Computer//IvyWeb Meeting Rooms//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'X-WR-CALNAME:' . mrb_ical_esc( $cal_name ),
        'X-PUBLISHED-TTL:PT1H',
        'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
    ];

    foreach ( $rows as $r ) {
        $location = $r->room_name ? $r->room_name . ( $r->room_location ? ' – ' . $r->room_location : '' ) : 'Meeting room';
        $desc     = [];
        if ( ! empty( $r->vroom_name ) ) {
            $location .= ' / ' . $r->vroom_name;
            if ( ! empty( $r->vroom_url ) ) $desc[] = 'Join online: ' . $r->vroom_url;
        }
        if ( ! empty( $r->agenda ) ) $desc[] = "Agenda:\n" . $r->agenda;
        $desc[] = 'Booked by ' . ( $r->wp_user_name ?: 'someone' ) . ' on IvyWeb.';
        if ( $page ) $desc[] = 'Change or cancel on IvyWeb: ' . $page;

        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:mrb-' . (int) $r->id . '@' . $host;
        $lines[] = 'DTSTAMP:' . $stamp;
        $lines[] = 'DTSTART:' . mrb_ical_utc( $r->start_time );
        $lines[] = 'DTEND:' . mrb_ical_utc( $r->end_time );
        $lines[] = 'SUMMARY:' . mrb_ical_esc( $r->meeting_name ?: 'Meeting' );
        $lines[] = 'LOCATION:' . mrb_ical_esc( $location );
        $lines[] = 'DESCRIPTION:' . mrb_ical_esc( implode( "\n\n", $desc ) );
        if ( ! empty( $r->vroom_url ) ) $lines[] = 'URL:' . mrb_ical_esc( $r->vroom_url );
        $lines[] = 'TRANSP:OPAQUE';
        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'END:VEVENT';
    }

    $lines[] = 'END:VCALENDAR';
    return implode( '', array_map( 'mrb_ical_fold', $lines ) );
}

/* ------------------------------------------------------------------------
 * Reset links (GET + nonce, so it works inside the profile form too)
 * --------------------------------------------------------------------- */

add_action( 'init', 'mrb_ical_maybe_reset', 5 );

function mrb_ical_maybe_reset() {
    if ( empty( $_GET['mrb_ical_reset'] ) || ! is_user_logged_in() ) return;
    $uid = get_current_user_id();
    if ( ! wp_verify_nonce( $_GET['_wpnonce'] ?? '', 'mrb_ical_reset_' . $uid ) ) return;
    mrb_ical_get_token( $uid, true );
    wp_safe_redirect( add_query_arg( 'mrb_ical_was_reset', 1, remove_query_arg( [ 'mrb_ical_reset', '_wpnonce', 'mrb_ical_was_reset' ] ) ) );
    exit;
}

/* ------------------------------------------------------------------------
 * Links UI — shared by the profile page and [mrb_ical_feeds]
 * --------------------------------------------------------------------- */

function mrb_ical_render_links( $uid ) {
    global $wpdb;
    $token = mrb_ical_get_token( $uid );
    $rooms = $wpdb->get_results( "SELECT id, name, is_virtual FROM {$wpdb->prefix}mrb_rooms ORDER BY room_order ASC, name ASC" );

    $row = function ( $label, $url ) {
        return '<tr><td style="padding:6px 10px 6px 0;white-space:nowrap;"><strong>' . esc_html( $label ) . '</strong></td>'
             . '<td style="padding:6px 0;width:100%;"><input type="text" readonly value="' . esc_attr( $url ) . '" style="width:100%;font-size:12px;" onclick="this.select();"></td>'
             . '<td style="padding:6px 0 6px 8px;"><button type="button" class="button" onclick="var i=this.closest(\'tr\').querySelector(\'input\');i.select();navigator.clipboard&&navigator.clipboard.writeText(i.value);this.textContent=\'Copied\';">Copy</button></td></tr>';
    };

    $reset_url = wp_nonce_url( add_query_arg( 'mrb_ical_reset', 1 ), 'mrb_ical_reset_' . $uid );

    $out  = '<div class="mrb-ical-feeds">';
    if ( ! empty( $_GET['mrb_ical_was_reset'] ) ) {
        $out .= '<p class="mrb-ical-notice"><strong>Links reset.</strong> Your old links no longer work. Re-subscribe in Outlook with the new ones below.</p>';
    }
    $out .= '<p>Subscribe to these in Outlook to see room bookings on your calendar. They’re read-only — book and change meetings on IvyWeb. Outlook refreshes them every few hours, so new bookings can take a while to show up.</p>';
    $out .= '<p><strong>Outlook:</strong> Calendar → Add calendar → Subscribe from web → paste a link → Import.</p>';
    $out .= '<table style="width:100%;max-width:900px;border-collapse:collapse;">';
    $out .= $row( 'My meetings', mrb_ical_feed_url( $token, 'mine' ) );
    $out .= $row( 'All rooms', mrb_ical_feed_url( $token, 'all' ) );
    foreach ( (array) $rooms as $room ) {
        if ( ! empty( $room->is_virtual ) ) continue; // virtual rooms ride along on physical bookings
        $out .= $row( $room->name, mrb_ical_feed_url( $token, 'room', $room->id ) );
    }
    $out .= '</table>';
    $out .= '<p style="font-size:12px;color:#666;">These links are personal — don’t share them. If one gets out, '
          . '<a href="' . esc_url( $reset_url ) . '" onclick="return confirm(\'Reset your calendar links? Your current Outlook subscriptions will stop updating.\');">reset my links</a>.</p>';
    $out .= '</div>';
    return $out;
}

// Own profile only — the links are personal, so admins don't see other people's.
add_action( 'show_user_profile', 'mrb_ical_render_profile_section' );
function mrb_ical_render_profile_section( $user ) {
    if ( (int) $user->ID !== get_current_user_id() ) return;
    echo '<h2>Meeting Rooms — Calendar Feeds</h2>';
    echo mrb_ical_render_links( $user->ID );
}

add_shortcode( 'mrb_ical_feeds', function () {
    return is_user_logged_in() ? mrb_ical_render_links( get_current_user_id() ) : '';
} );
