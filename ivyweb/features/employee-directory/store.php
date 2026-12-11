<?php
/**
 * Employee Directory — saved copy of the BambooHR directory
 *
 * The directory page no longer calls BambooHR on every page load. Instead the
 * daily BambooHR sync (features/bamboo/user-sync/sync.php) hands the employee
 * list to ivy_directory_store_snapshot(), which saves it here. If BambooHR is
 * down, the sync fails without touching the saved copy, so the directory keeps
 * showing the last good list.
 *
 *   ivy_directory_snapshot     (option, not autoloaded)
 *       [ 'synced_at' => int, 'employees' => [ ...normalised employees ] ]
 *   ivy_directory_sync_status  (option, not autoloaded)
 *       [ 'last_success', 'last_attempt', 'last_error', 'retries', 'count' ]
 *   ivy_directory_alert_email  (option) — who gets the "sync failed" email;
 *       empty = the site admin email.
 *
 * Photos are downloaded to uploads/ivy-directory/ so they still show while
 * BambooHR is unreachable.
 *
 * Schedule: the existing ivy_bamboohr_cron_sync event is pinned to 6:00 AM
 * site time. A failed scheduled run retries hourly up to 3 times; if the last
 * retry also fails, one alert email goes out.
 *
 * Hooks for other features:
 *   do_action( 'ivy_directory_employee_departed', $employee ) — fired once for
 *       each person in the old copy who is missing from the new one.
 *   apply_filters( 'ivy_directory_card_extra', '', $employee ) — extra HTML
 *       added to the bottom of a directory card.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_DIRECTORY_SYNC_HOUR    = 6;
const IVY_DIRECTORY_MAX_RETRIES  = 3;

// ---------------------------------------------------------------------------
// Reading
// ---------------------------------------------------------------------------

function ivy_directory_get_snapshot() {
    $snap = get_option( 'ivy_directory_snapshot', [] );
    if ( ! is_array( $snap ) ) $snap = [];
    $snap += [ 'synced_at' => 0, 'employees' => [] ];

    // Apply the hide list on read too, so a name added to
    // ivy_bamboo_excluded_names() disappears without waiting for a sync.
    if ( function_exists( 'ivy_bamboo_is_excluded' ) ) {
        $snap['employees'] = array_values( array_filter(
            (array) $snap['employees'],
            fn( $e ) => ! ivy_bamboo_is_excluded( $e['displayName'] ?? '' )
        ) );
    }
    return $snap;
}

function ivy_directory_get_status() {
    $s = get_option( 'ivy_directory_sync_status', [] );
    if ( ! is_array( $s ) ) $s = [];
    return $s + [ 'last_success' => 0, 'last_attempt' => 0, 'last_error' => '', 'retries' => 0, 'count' => 0 ];
}

function ivy_directory_alert_email() {
    $to = get_option( 'ivy_directory_alert_email', '' );
    return is_email( $to ) ? $to : get_option( 'admin_email' );
}

// ---------------------------------------------------------------------------
// Writing (called by ivy_sync_bamboohr_users)
// ---------------------------------------------------------------------------

/**
 * Save a fresh employee list from BambooHR. Only called after a successful,
 * non-empty pull.
 */
function ivy_directory_store_snapshot( array $employees ) {
    $old     = get_option( 'ivy_directory_snapshot', [] );
    $old_emp = [];
    foreach ( (array) ( $old['employees'] ?? [] ) as $e ) {
        if ( ! empty( $e['id'] ) ) $old_emp[ (string) $e['id'] ] = $e;
    }

    $new = [];
    $photo_stats = [ 'saved' => 0, 'failed' => 0 ];
    foreach ( $employees as $emp ) {
        $id = (string) ( $emp['id'] ?? '' );
        if ( $id === '' ) continue;

        $display = trim( (string) ( $emp['displayName'] ?? '' ) );
        if ( $display === '' ) $display = trim( ( $emp['firstName'] ?? '' ) . ' ' . ( $emp['lastName'] ?? '' ) );
        if ( function_exists( 'ivy_bamboo_is_excluded' ) && ivy_bamboo_is_excluded( $display ) ) continue;

        $row = [
            'id'                 => $id,
            'displayName'        => $display,
            'firstName'          => (string) ( $emp['firstName'] ?? '' ),
            'lastName'           => (string) ( $emp['lastName'] ?? '' ),
            'preferredName'      => (string) ( $emp['preferredName'] ?? '' ),
            'jobTitle'           => (string) ( $emp['jobTitle'] ?? '' ),
            'department'         => (string) ( $emp['department'] ?? '' ),
            'location'           => (string) ( $emp['location'] ?? '' ),
            'workEmail'          => (string) ( $emp['workEmail'] ?? '' ),
            'workPhone'          => (string) ( $emp['workPhone'] ?? '' ),
            'workPhoneExtension' => (string) ( $emp['workPhoneExtension'] ?? '' ),
            'mobilePhone'        => (string) ( $emp['mobilePhone'] ?? '' ),
            'photo'              => '',
            'photo_src'          => '',
        ];

        $prev = $old_emp[ $id ] ?? [];
        // BambooHR sends a generic silhouette URL for people with no photo —
        // photoUploaded says whether there's a real one. Only fall back to
        // "has a URL" when the field isn't in the response at all.
        $has_photo = array_key_exists( 'photoUploaded', $emp )
            ? filter_var( $emp['photoUploaded'], FILTER_VALIDATE_BOOLEAN )
            : ! empty( $emp['photoUrl'] );
        $row  = ivy_directory_attach_photo( $row, (string) ( $emp['photoUrl'] ?? '' ), $has_photo, $prev );
        if ( $has_photo ) {
            $photo_stats[ $row['photo'] ? 'saved' : 'failed' ]++;
        }

        $new[ $id ] = $row;
    }

    uasort( $new, fn( $a, $b ) => strcasecmp( $a['displayName'], $b['displayName'] ) );

    update_option( 'ivy_directory_snapshot', [
        'synced_at' => time(),
        'employees' => array_values( $new ),
    ], false );

    // People who were in the old copy but not the new one have left.
    foreach ( $old_emp as $id => $e ) {
        if ( isset( $new[ $id ] ) ) continue;
        ivy_directory_delete_photo( $e );
        do_action( 'ivy_directory_employee_departed', $e );
    }

    $status = ivy_directory_get_status();
    $status['last_success'] = time();
    $status['last_attempt'] = time();
    $status['last_error']   = '';
    $status['retries']      = 0;
    $status['count']        = count( $new );
    $status['photos']       = $photo_stats;
    update_option( 'ivy_directory_sync_status', $status, false );
}

/**
 * Record a failed pull. The saved copy is left alone. A failed scheduled run
 * retries hourly; when the retries run out, email the alert address.
 */
function ivy_directory_sync_failed( $reason ) {
    $status = ivy_directory_get_status();
    $status['last_attempt'] = time();
    $status['last_error']   = (string) $reason;

    if ( wp_doing_cron() ) {
        if ( $status['retries'] < IVY_DIRECTORY_MAX_RETRIES ) {
            $status['retries']++;
            wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'ivy_bamboohr_cron_sync' );
        } else {
            $status['retries'] = 0;
            ivy_directory_send_failure_email( $reason, $status );
        }
    }

    update_option( 'ivy_directory_sync_status', $status, false );
}

function ivy_directory_send_failure_email( $reason, $status ) {
    $last = $status['last_success']
        ? wp_date( 'D M j, g:i A', $status['last_success'] )
        : 'never';

    $body  = "The daily BambooHR sync failed, including " . IVY_DIRECTORY_MAX_RETRIES . " hourly retries.\n\n";
    $body .= "Error: {$reason}\n\n";
    $body .= "The Employee Directory is still showing the copy saved {$last}.\n";
    $body .= "It will try again tomorrow at " . IVY_DIRECTORY_SYNC_HOUR . ":00 AM, or you can run it now:\n";
    $body .= admin_url( 'tools.php?page=ivyweb-bamboo-sync' ) . "\n";

    wp_mail( ivy_directory_alert_email(), 'IvyWeb: BambooHR directory sync failed', $body );
}

// ---------------------------------------------------------------------------
// Photos
// ---------------------------------------------------------------------------

function ivy_directory_photo_dir() {
    $up = wp_upload_dir( null, false );
    return [
        'path' => trailingslashit( $up['basedir'] ) . 'ivy-directory/',
        'url'  => trailingslashit( $up['baseurl'] ) . 'ivy-directory/',
    ];
}

/**
 * Keep a local copy of the employee's photo. Re-downloads only when BambooHR's
 * photo URL changed or the file is missing. If a download fails, the previous
 * local photo is kept.
 */
function ivy_directory_attach_photo( array $row, $src, $has_photo, array $prev ) {
    $dir = ivy_directory_photo_dir();

    if ( ! $has_photo || $src === '' ) {
        ivy_directory_delete_photo( $prev );
        return $row;
    }

    // Unchanged and still on disk — reuse it.
    if ( ! empty( $prev['photo'] ) && ( $prev['photo_src'] ?? '' ) === $src ) {
        $file = $dir['path'] . basename( wp_parse_url( $prev['photo'], PHP_URL_PATH ) );
        if ( file_exists( $file ) ) {
            $row['photo']     = $prev['photo'];
            $row['photo_src'] = $src;
            return $row;
        }
    }

    // BambooHR photo URLs are usually pre-signed CDN links that must be
    // fetched WITHOUT an Authorization header (the CDN rejects a request
    // that carries two kinds of auth). Try plain first; only if that's
    // refused, retry with the API key — and only ever to BambooHR's own hosts.
    $fetch = function ( $with_key ) use ( $src ) {
        $args = [ 'timeout' => 20 ];
        if ( $with_key ) {
            $key = ivy_get_bamboo_setting( 'bamboo_api_key' );
            if ( ! $key ) return null;
            $args['headers'] = [ 'Authorization' => 'Basic ' . base64_encode( $key . ':x' ) ];
        }
        $res = wp_remote_get( $src, $args );
        if ( is_wp_error( $res ) ) return [ 'ok' => false, 'why' => $res->get_error_message() ];
        $code = (int) wp_remote_retrieve_response_code( $res );
        $type = (string) wp_remote_retrieve_header( $res, 'content-type' );
        $body = wp_remote_retrieve_body( $res );
        $is_image = $body !== '' && ( stripos( $type, 'image/' ) === 0 || @getimagesizefromstring( $body ) );
        return [ 'ok' => $code === 200 && $is_image, 'why' => "HTTP $code $type", 'type' => $type, 'body' => $body ];
    };

    $got  = $fetch( false );
    $host = (string) wp_parse_url( $src, PHP_URL_HOST );
    if ( ! $got['ok'] && preg_match( '/(^|\.)bamboohr\.com$/i', $host ) ) {
        $retry = $fetch( true );
        if ( $retry ) $got = $retry;
    }
    $type = $got['type'] ?? '';
    $body = $got['body'] ?? '';

    if ( ! $got['ok'] ) {
        if ( function_exists( 'ivy_log_error' ) ) ivy_log_error( 'Directory photo download failed', [ 'id' => $row['id'], 'why' => $got['why'] ] );
        // Keep whatever we had before.
        if ( ! empty( $prev['photo'] ) ) {
            $row['photo']     = $prev['photo'];
            $row['photo_src'] = $prev['photo_src'] ?? '';
        }
        return $row;
    }

    $ext = [ 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp' ][ strtolower( (string) strtok( $type, ';' ) ) ] ?? 'jpg';
    if ( ! wp_mkdir_p( $dir['path'] ) ) return $row;

    ivy_directory_delete_photo( $prev );
    $name = sanitize_file_name( $row['id'] . '-' . substr( md5( $src ), 0, 8 ) . '.' . $ext );
    if ( file_put_contents( $dir['path'] . $name, $body ) === false ) return $row;

    $row['photo']     = $dir['url'] . $name;
    $row['photo_src'] = $src;
    return $row;
}

function ivy_directory_delete_photo( $emp ) {
    if ( empty( $emp['photo'] ) ) return;
    $file = ivy_directory_photo_dir()['path'] . basename( (string) wp_parse_url( $emp['photo'], PHP_URL_PATH ) );
    if ( is_file( $file ) ) @unlink( $file );
}

// ---------------------------------------------------------------------------
// 6:00 AM schedule
// ---------------------------------------------------------------------------

/** Next 6:00 AM in the site's timezone, as a Unix timestamp. */
function ivy_directory_next_sync_time() {
    $tz   = wp_timezone();
    $now  = new DateTimeImmutable( 'now', $tz );
    $next = $now->setTime( IVY_DIRECTORY_SYNC_HOUR, 0 );
    if ( $next <= $now ) $next = $next->modify( '+1 day' );
    return $next->getTimestamp();
}

/**
 * Pin the daily sync to 6:00 AM. The event was originally scheduled at
 * whatever time the plugin was activated, and a fixed 24-hour interval drifts
 * an hour at each DST change, so re-pin it whenever it isn't on 6:00.
 * Runs after sync.php's own init hook (priority 10) has registered the event.
 */
add_action( 'init', function () {
    // First run after this update: there's no saved copy yet, so pull one
    // right away instead of waiting for tomorrow at 6:00.
    if ( get_option( 'ivy_directory_snapshot', null ) === null && ! get_transient( 'ivy_directory_bootstrap' ) ) {
        set_transient( 'ivy_directory_bootstrap', 1, HOUR_IN_SECONDS );
        wp_schedule_single_event( time() + 30, 'ivy_bamboohr_cron_sync' );
        return;
    }

    $ts = wp_next_scheduled( 'ivy_bamboohr_cron_sync' );
    if ( $ts && wp_date( 'G:i', $ts ) === IVY_DIRECTORY_SYNC_HOUR . ':00' ) return;

    // Something runs within the hour (a retry or the first pull) — leave it,
    // and re-check once it has fired.
    if ( $ts && $ts - time() <= HOUR_IN_SECONDS ) return;

    wp_clear_scheduled_hook( 'ivy_bamboohr_cron_sync' );
    wp_schedule_event( ivy_directory_next_sync_time(), 'daily', 'ivy_bamboohr_cron_sync' );
}, 20 );
