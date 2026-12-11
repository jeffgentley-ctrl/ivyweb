<?php
/**
 * BambooHR — Shared Helpers
 *
 * Contains all shared utility functions used across bamboo shortcodes:
 *   - ivy_log_error()
 *   - ivy_get_bamboo_setting()
 *   - ivy_parse_bamboo()
 *   - ivy_parse_celebrations()
 *   - ivy_parse_late_early()
 *   - ivy_resolve_display_name()
 *   - ivy_bamboo_is_excluded()
 *
 * No hooks are registered here — this file is pure functions.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Log an error message when WP_DEBUG is enabled.
 */
function ivy_log_error( $message, $context = [] ) {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( sprintf(
            '[Ivy Dashboard] %s | Context: %s',
            $message,
            json_encode( $context )
        ) );
    }
}

/**
 * BambooHR names that must never appear on the site (test accounts, etc.).
 * Lowercase. Matched against the cleaned name from every BambooHR / late-early
 * feed, so they drop out of Today at Ivy, Who's Out and Celebrations.
 */
function ivy_bamboo_excluded_names() {
    return [ 'frank test' ];
}

/**
 * Letters-only, lowercase comparison so odd spacing (non-breaking spaces,
 * double spaces) or stray punctuation in the feed can't defeat the match.
 */
function ivy_bamboo_is_excluded( $name ) {
    $key = preg_replace( '/[^a-z]/', '', strtolower( (string) $name ) );
    if ( $key === '' ) return false;
    foreach ( ivy_bamboo_excluded_names() as $ex ) {
        if ( $key === preg_replace( '/[^a-z]/', '', strtolower( $ex ) ) ) return true;
    }
    return false;
}

/**
 * Remove excluded names from a list of parsed entries (each with a 'name').
 * Applied to cached results too, so changes take effect without waiting
 * for the 15-minute transient to expire.
 */
function ivy_bamboo_filter_excluded( $list ) {
    if ( ! is_array( $list ) ) return $list;
    return array_values( array_filter( $list, fn( $e ) => ! ivy_bamboo_is_excluded( $e['name'] ?? '' ) ) );
}

/**
 * Get a value from the ivy_bamboo_settings option array.
 */
function ivy_get_bamboo_setting( $key ) {
    // The API key lives in wp-config.php (IVY_BAMBOO_API_KEY), not the DB.
    // Until that's added, fall back to the copy still in the database so
    // PTO requests / user sync / the directory keep working.
    if ( $key === 'bamboo_api_key' && defined( 'IVY_BAMBOO_API_KEY' ) && IVY_BAMBOO_API_KEY ) {
        return IVY_BAMBOO_API_KEY;
    }
    $opt = get_option( 'ivy_bamboo_settings' );
    return is_array( $opt ) ? ( $opt[ $key ] ?? '' ) : '';
}

/**
 * Parse a BambooHR iCal feed and return events within $days from today.
 * When $strict_8 is true, only full-day (8-hour) time-off events are returned.
 * Supports multi-day absences by checking DTEND, not just DTSTART.
 */
function ivy_parse_bamboo( $url, $days = 14, $strict_8 = false ) {
    if ( ! $url ) return [];

    $cache_key = 'ivy_bamboo_v6_' . md5( $url . $days . ( $strict_8 ? '1' : '0' ) );
    $cached    = get_transient( $cache_key );
    if ( $cached !== false ) return ivy_bamboo_filter_excluded( $cached );

    $resp = wp_remote_get( $url );
    if ( is_wp_error( $resp ) ) {
        ivy_log_error( 'BambooHR API request failed', [
            'url'   => $url,
            'error' => $resp->get_error_message(),
        ] );
        return [];
    }

    $body  = wp_remote_retrieve_body( $resp );
    // Unfold iCal continuation lines (long lines are split with CRLF + space)
    $body  = preg_replace( '/\r?\n[ \t]/', '', $body );
    // "Today" anchored to the WP timezone (not server/UTC), parsed the same way
    // the feed's DTSTART dates are parsed so comparisons line up.
    $today = strtotime( wp_date( 'Y-m-d' ) );
    $end   = strtotime( "+$days days", $today );
    $out   = [];

    foreach ( explode( 'BEGIN:VEVENT', $body ) as $ev ) {
        // Match DTSTART regardless of parameters (VALUE=DATE, TZID, etc.)
        if ( ! preg_match( '/DTSTART[^:]*:(\d{8})/', $ev, $ms ) ) continue;
        if ( ! preg_match( '/SUMMARY:(.+)/', $ev, $mr ) ) continue;
        $raw = trim( $mr[1] );
        $s   = strtotime( $ms[1] );

        // Hour total from the summary (e.g. "Jane Doe - 24 hr Vacation"), if present.
        $hrs = null;
        if ( preg_match( '/\b(\d+(?:\.\d+)?)\s*(?:hr|hour)/i', $raw, $hm ) ) {
            $hrs = floatval( $hm[1] );
        }

        // End of the absence. DTEND on all-day events is exclusive (the day
        // AFTER the last day out). Fallbacks when DTEND is missing/unusable:
        //   1. RRULE recurrence (DTSTART + RRULE:FREQ=DAILY;COUNT=n or UNTIL=date)
        //   2. Hour total from the summary (8 hrs = 1 day)
        //   3. Single day
        $e = 0;
        if ( preg_match( '/DTEND[^:]*:(\d{8})/', $ev, $me ) ) {
            $e = strtotime( $me[1] );
        }
        if ( $e <= $s && preg_match( '/RRULE:[^\r\n]+/i', $ev, $rr ) ) {
            if ( preg_match( '/COUNT=(\d+)/i', $rr[0], $cm ) ) {
                $e = $s + ( (int) $cm[1] * 86400 );
            } elseif ( preg_match( '/UNTIL=(\d{8})/i', $rr[0], $um ) ) {
                $e = strtotime( $um[1] ) + 86400; // UNTIL is inclusive of the last day
            }
        }
        if ( $e <= $s ) {
            $span_days = ( $hrs !== null && $hrs > 8 ) ? (int) ceil( $hrs / 8 ) : 1;
            $e = $s + ( $span_days * 86400 );
        }

        $spans_today   = ( $s <= $today && $today < $e );
        $starts_in_win = ( $s > $today && $s <= $end );
        if ( ! $spans_today && ! $starts_in_win ) continue;

        if ( $strict_8 ) {
            if ( stripos( $raw, 'birthday' ) !== false || stripos( $raw, 'anniversary' ) !== false ) continue;
            // Only exclude true partial-day absences: a SINGLE-day event with
            // fewer than 8 hours. Multi-day absences always count as out.
            $multi_day = ( $e - $s ) > 86400;
            if ( ! $multi_day && $hrs !== null && $hrs < 8 ) continue;
        }

        $remove = [
            ' - birthday', ' – birthday', ' - anniversary', ' – anniversary',
            'birthday', 'anniversary', 'vacation', 'sick', 'holiday', '8 hr', '8hour', '8.0 hr',
        ];
        $name = trim( str_ireplace( $remove, '', preg_replace( '/\s*\(.*?\)/', '', $raw ) ) );
        $name = preg_replace( '/\s{2,}/', ' ', $name );

        if ( $name === '' ) {
            if ( preg_match( '/^(.+?)\s+[-–]\s+/u', $raw, $nm ) ) {
                $name = trim( $nm[1] );
            }
        }

        if ( ivy_bamboo_is_excluded( $name ) ) continue;

        $icon       = ( stripos( $raw, 'birthday' ) !== false ) ? '🎂' : '🎉';
        if ( $strict_8 ) $icon = '';

        $is_today   = $spans_today;
        $display_ts = $spans_today ? $today : $s;

        $out[] = [
            'name'     => $name,
            'icon'     => $icon,
            'date'     => date( 'M j', $display_ts ),
            'is_today' => $is_today,
            'ts'       => $display_ts,
            'start'    => $s, // real start of the absence
            'end'      => $e, // exclusive end (day after the last day out)
        ];
    }

    usort( $out, fn( $a, $b ) => $a['ts'] - $b['ts'] );
    set_transient( $cache_key, $out, 15 * MINUTE_IN_SECONDS );

    return $out;
}

/**
 * Dedicated parser for birthdays and anniversaries.
 */
function ivy_parse_celebrations( $url, $days = 14, $force_type = '' ) {
    if ( ! $url ) return [];

    $cache_key = 'ivy_celebrations_' . md5( $url . $days . $force_type );
    $cached    = get_transient( $cache_key );
    if ( $cached !== false ) return ivy_bamboo_filter_excluded( $cached );

    $resp = wp_remote_get( $url );
    if ( is_wp_error( $resp ) ) {
        ivy_log_error( 'BambooHR celebrations feed failed', [
            'url'   => $url,
            'error' => $resp->get_error_message(),
        ] );
        return [];
    }

    $body  = wp_remote_retrieve_body( $resp );
    $today = strtotime( 'today' );
    $end   = strtotime( "+$days days", $today );
    $out   = [];

    foreach ( explode( 'BEGIN:VEVENT', $body ) as $ev ) {
        if ( ! preg_match( '/DTSTART(;VALUE=DATE)?:(\d{8})/', $ev, $m ) ) continue;
        $s = strtotime( $m[2] );
        if ( $s < $today || $s > $end ) continue;
        if ( ! preg_match( '/SUMMARY:(.*)/', $ev, $ms ) ) continue;

        $raw = trim( $ms[1] );

        if ( $force_type === 'birthday' ) {
            $is_birthday    = true;
            $is_anniversary = false;
        } elseif ( $force_type === 'anniversary' ) {
            $is_birthday    = false;
            $is_anniversary = true;
        } else {
            $is_birthday    = stripos( $raw, 'birthday' )    !== false;
            $is_anniversary = stripos( $raw, 'anniversary' ) !== false;
            if ( ! $is_birthday && ! $is_anniversary ) continue;
        }

        $years = '';
        if ( $is_anniversary && preg_match( '/\((\d+)\s+yrs?\)/i', $raw, $ym ) ) {
            $n      = (int) $ym[1];
            $suffix = match ( true ) {
                ( $n % 100 >= 11 && $n % 100 <= 13 ) => 'th',
                ( $n % 10 === 1 )                    => 'st',
                ( $n % 10 === 2 )                    => 'nd',
                ( $n % 10 === 3 )                    => 'rd',
                default                              => 'th',
            };
            $years = $n . $suffix . ' anniversary';
        }

        $name = $raw;
        $name = preg_replace( '/\s*\(\d+\s+yrs?\)/i', '', $name );
        $name = preg_replace( '/\s*[-–]\s*birthday/i', '', $name );
        $name = preg_replace( '/\s*[-–]\s*anniversary/i', '', $name );
        $name = preg_replace( '/\s{2,}/', ' ', $name );
        $name = trim( $name );

        if ( ivy_bamboo_is_excluded( $name ) ) continue;

        $out[] = [
            'name'     => $name,
            'icon'     => $is_birthday ? '🎂' : '🎉',
            'type'     => $is_birthday ? 'birthday' : 'anniversary',
            'years'    => $years,
            'date'     => date( 'M j', $s ),
            'is_today' => ( date( 'Ymd', $s ) === date( 'Ymd' ) ),
            'ts'       => $s,
        ];
    }

    usort( $out, fn( $a, $b ) => $a['ts'] - $b['ts'] );
    set_transient( $cache_key, $out, 15 * MINUTE_IN_SECONDS );

    return $out;
}

/**
 * Parse a Google Calendar / BambooHR iCal feed for today's late/early entries.
 * Returns [ 'late' => [...], 'early' => [...] ]
 */
function ivy_parse_late_early( $url ) {
    if ( ! $url ) return [ 'late' => [], 'early' => [] ];

    $cache_key = 'ivy_late_early_' . md5( $url );
    $cached    = get_transient( $cache_key );
    if ( $cached !== false ) {
        if ( is_array( $cached ) ) {
            $cached['late']  = ivy_bamboo_filter_excluded( $cached['late']  ?? [] );
            $cached['early'] = ivy_bamboo_filter_excluded( $cached['early'] ?? [] );
        }
        return $cached;
    }

    $resp = wp_remote_get( $url );
    if ( is_wp_error( $resp ) ) {
        ivy_log_error( 'Late/Early feed request failed', [
            'url'   => $url,
            'error' => $resp->get_error_message(),
        ] );
        return [ 'late' => [], 'early' => [] ];
    }

    $body      = wp_remote_retrieve_body( $resp );
    // "Today" anchored to the WP timezone (not server/UTC) — matches the
    // fix in ivy_parse_bamboo() above. Using plain date() here caused
    // calendar-added late/early entries to drop off Today at Ivy whenever
    // the server's default timezone (UTC) had already rolled to a
    // different day than the site's local time.
    $today_str = wp_date( 'Ymd' );
    $results   = [ 'late' => [], 'early' => [] ];

    foreach ( explode( 'BEGIN:VEVENT', $body ) as $ev ) {
        if ( ! preg_match( '/DTSTART(;VALUE=DATE)?:(\d{8})/', $ev, $m ) ) continue;
        if ( $m[2] !== $today_str ) continue;
        if ( ! preg_match( '/SUMMARY:(.*)/', $ev, $ms ) ) continue;

        $raw = trim( $ms[1] );

        if ( stripos( $raw, ' in ' ) !== false ) {
            $parts = preg_split( '/ in /i', $raw );
            $name  = trim( $parts[0] );
            if ( ivy_bamboo_is_excluded( $name ) ) continue;
            preg_match( '/(\d{1,2})/', $parts[1] ?? '', $time_match );
            $time  = isset( $time_match[1] ) ? $time_match[1] . ':00' : '';
            $results['late'][] = [ 'display' => "{$name} in at {$time}", 'name' => $name ];
        } elseif ( stripos( $raw, ' out ' ) !== false ) {
            $parts = preg_split( '/ out /i', $raw );
            $name  = trim( $parts[0] );
            if ( ivy_bamboo_is_excluded( $name ) ) continue;
            preg_match( '/(\d{1,2}(:\d{2})?)/', $parts[1] ?? '', $time_match );
            $time  = isset( $time_match[1] ) ? $time_match[1] : '';
            if ( $time && strpos( $time, ':' ) === false ) { $time .= ':00'; }
            $results['early'][] = [ 'display' => "{$name} out at {$time}", 'name' => $name ];
        }
    }

    set_transient( $cache_key, $results, 15 * MINUTE_IN_SECONDS );
    return $results;
}

/**
 * Resolve a WordPress display name from a BambooHR name string.
 * Falls back to the BambooHR name if no WP user is found.
 * Used by [ivy_celebrations] and [ivy-late-early].
 */
function ivy_resolve_display_name( $bamboo_name ) {
    $bamboo_name = trim( $bamboo_name );
    if ( ! $bamboo_name ) return '';

    // Try matching by display name first
    $users = get_users( [
        'search'         => $bamboo_name,
        'search_columns' => [ 'display_name' ],
        'number'         => 1,
        'fields'         => [ 'ID', 'display_name' ],
    ] );

    if ( ! empty( $users ) ) {
        return $users[0]->display_name;
    }

    // Try splitting into first/last and matching
    $parts = explode( ' ', $bamboo_name, 2 );
    if ( count( $parts ) === 2 ) {
        global $wpdb;
        $found = $wpdb->get_row( $wpdb->prepare(
            "SELECT ID, display_name FROM {$wpdb->users}
             WHERE display_name LIKE %s
             LIMIT 1",
            '%' . $wpdb->esc_like( $parts[0] ) . '%'
        ) );
        if ( $found ) return $found->display_name;
    }

    return $bamboo_name;
}

/**
 * One-time cleanup: once IVY_BAMBOO_API_KEY is in wp-config.php, remove the
 * API key copies still stored in the database (the plain-text one in
 * ivy_bamboo_settings and the unused encrypted 'bamboohr_api_key' option).
 */
add_action( 'admin_init', function () {
    if ( ! defined( 'IVY_BAMBOO_API_KEY' ) || ! IVY_BAMBOO_API_KEY ) return;
    $opt = get_option( 'ivy_bamboo_settings' );
    if ( is_array( $opt ) && array_key_exists( 'bamboo_api_key', $opt ) ) {
        unset( $opt['bamboo_api_key'] );
        update_option( 'ivy_bamboo_settings', $opt );
    }
    if ( get_option( 'bamboohr_api_key', null ) !== null ) delete_option( 'bamboohr_api_key' );
} );
