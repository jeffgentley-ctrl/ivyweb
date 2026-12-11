<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Ivy_MRB_Integration
 *
 * Handles all calendar event injection for Ivy Office Calendar:
 *   — Meeting room bookings (mrb_reservations)
 *   — Vine: Who's Out, In Late / Out Early, Birthdays, Anniversaries
 */
if ( ! class_exists( 'Ivy_MRB_Integration' ) ) {
    class Ivy_MRB_Integration {

        // Meeting room feeds
        const FEED_PERSONAL    = 'mrb-personal';
        const FEED_OFFICE      = 'mrb-office';
        const FEED_HOLIDAY     = 'mrb-holiday';

        // Vine feeds
        const FEED_OUT         = 'vine-out';
        const FEED_LATE        = 'vine-late';
        const FEED_BIRTHDAY    = 'vine-birthday';
        const FEED_ANNIVERSARY = 'vine-anniversary';

        public function __construct() {
            add_filter( 'ivy_extra_feed_labels',           array( $this, 'register_feed_labels' ) );
            add_filter( 'ivy_events_by_day',               array( $this, 'inject_bookings' ),   10, 2 );
            add_filter( 'ivy_events_by_day',               array( $this, 'inject_vine_data' ),  20, 2 );
            add_filter( 'ivy_events_by_day',               array( $this, 'inject_holidays' ),   5,  2 );
            add_filter( 'ivy_cal_js_data',                 array( $this, 'pass_vine_perms' ) );
            add_action( 'wp_ajax_ivy_cal_add_whos_out',    array( $this, 'ajax_add_whos_out' ) );
            add_action( 'wp_ajax_ivy_cal_remove_whos_out', array( $this, 'ajax_remove_whos_out' ) );
        }

        // ── Feed labels ───────────────────────────────────────────────────────

        public function register_feed_labels( $labels ) {
            $labels[ self::FEED_PERSONAL ]    = 'My Meetings';
            $labels[ self::FEED_OFFICE ]      = 'Open Meetings';
            $labels[ self::FEED_OUT ]         = "Who's Out";
            $labels[ self::FEED_LATE ]        = 'In Late / Out Early';
            $labels[ self::FEED_BIRTHDAY ]    = 'Birthdays';
            $labels[ self::FEED_ANNIVERSARY ] = 'Anniversaries';
            $labels[ self::FEED_HOLIDAY ]     = 'Office Closed';
            return $labels;
        }

        // ── Office holidays (from Meeting Rooms → Holidays tab) ────────────────
        // Source of truth is the wp_mrb_holidays table managed at
        // /wp-admin/admin.php?page=ivy-meeting-rooms&tab=holidays

        public function inject_holidays( $events_by_day, $context ) {
            global $wpdb;
            $table = $wpdb->prefix . 'mrb_holidays';
            if ( $wpdb->get_var( "SHOW TABLES LIKE '$table'" ) !== $table ) return $events_by_day;

            $month = intval( $context['month'] );
            $year  = intval( $context['year'] );
            $month_str = sprintf( '%04d-%02d', $year, $month );

            $holidays = $wpdb->get_results( $wpdb->prepare(
                "SELECT holiday_date, holiday_name FROM {$table} WHERE holiday_date LIKE %s ORDER BY holiday_date ASC",
                $month_str . '%'
            ) );

            foreach ( $holidays as $h ) {
                $day = (int) date( 'j', strtotime( $h->holiday_date ) );
                $events_by_day[ $day ][] = array(
                    'title'   => 'Closed — ' . $h->holiday_name,
                    'feed'    => self::FEED_HOLIDAY,
                    'tooltip' => 'Office closed: ' . $h->holiday_name,
                    'time'    => '',
                );
            }

            return $events_by_day;
        }

        // ── Meeting room bookings ─────────────────────────────────────────────

        public function inject_bookings( $events_by_day, $context ) {
            global $wpdb;

            $month = intval( $context['month'] );
            $year  = intval( $context['year'] );

            $month_start = sprintf( '%04d-%02d-01 00:00:00', $year, $month );
            $month_end   = date( 'Y-m-t 23:59:59', mktime( 0, 0, 0, $month, 1, $year ) );

            $table_res   = $wpdb->prefix . 'mrb_reservations';
            $table_rooms = $wpdb->prefix . 'mrb_rooms';

            $reservations = $wpdb->get_results( $wpdb->prepare(
                "SELECT r.id, r.meeting_name, r.start_time, r.end_time,
                        r.is_open, r.wp_user_name, r.agenda,
                        rm.name AS room_name
                 FROM {$table_res} r
                 LEFT JOIN {$table_rooms} rm ON r.room_id = rm.id
                 WHERE r.start_time BETWEEN %s AND %s
                 ORDER BY r.start_time ASC",
                $month_start,
                $month_end
            ) );

            if ( empty( $reservations ) ) return $events_by_day;

            $current_user    = wp_get_current_user();
            $current_display = $current_user->display_name;
            $current_user_id = $current_user->ID;
            $current_roles   = ivy_user_meeting_tokens( $current_user ); // roles + departments + departments they manage

            foreach ( $reservations as $res ) {
                $day     = (int) date( 'j', strtotime( $res->start_time ) );
                $t_start = date( 'g:i A', strtotime( $res->start_time ) );
                $t_end   = date( 'g:i A', strtotime( $res->end_time ) );
                $room    = $res->room_name ? ' · ' . $res->room_name : '';
                $title   = $res->meeting_name . $room;
                $tooltip = $t_start . '–' . $t_end . $room;

                if ( $res->is_open ) {
                    $events_by_day[ $day ][] = array(
                        'title'   => $title,
                        'feed'    => self::FEED_OFFICE,
                        'tooltip' => $tooltip,
                        'time'    => $t_start,
                    );
                } else {
                    if ( $this->user_is_involved( $res->id, $res->wp_user_name, $current_display, $current_user_id, $current_roles ) ) {
                        $events_by_day[ $day ][] = array(
                            'title'   => $title,
                            'feed'    => self::FEED_PERSONAL,
                            'tooltip' => $tooltip,
                            'time'    => $t_start,
                        );
                    }
                }
            }

            return $events_by_day;
        }

        private function user_is_involved( $reservation_id, $booker_display_name, $current_display, $current_user_id, $current_roles ) {
            global $wpdb;

            if ( $booker_display_name === $current_display ) return true;

            $table_att = $wpdb->prefix . 'mrb_attendees';

            $named = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_att} WHERE reservation_id = %d AND user_id = %d",
                $reservation_id, $current_user_id
            ) );
            if ( $named > 0 ) return true;

            if ( ! empty( $current_roles ) ) {
                $placeholders = implode( ',', array_fill( 0, count( $current_roles ), '%s' ) );
                $query_args   = array_merge( array( $reservation_id ), $current_roles );
                $role_match   = $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$table_att} WHERE reservation_id = %d AND role_slug IN ($placeholders)",
                    $query_args
                ) );
                if ( $role_match > 0 ) return true;
            }

            return false;
        }

        // ── Vine data ─────────────────────────────────────────────────────────

        public function inject_vine_data( $events_by_day, $context ) {
            if ( ! function_exists( 'ivy_get_bamboo_setting' ) ) return $events_by_day;

            $month = intval( $context['month'] );
            $year  = intval( $context['year'] );

            $events_by_day = $this->inject_whos_out( $events_by_day, $month, $year );
            $events_by_day = $this->inject_late_early( $events_by_day, $month, $year );
            $events_by_day = $this->inject_celebrations( $events_by_day, $month, $year );

            return $events_by_day;
        }

        private function inject_whos_out( $events_by_day, $month, $year ) {
            $url = ivy_get_bamboo_setting( 'bamboo_out_feed' );
            if ( ! $url ) return $events_by_day;

            // Window must reach the end of the month being VIEWED — a fixed 60
            // days missed absences when browsing further ahead (e.g. August).
            $month_end = strtotime( sprintf( '%04d-%02d-01', $year, $month ) . ' +1 month' );
            $today_ts  = strtotime( wp_date( 'Y-m-d' ) );
            $win_days  = max( 60, (int) ceil( ( $month_end - $today_ts ) / 86400 ) );

            // Use false for strict_8 so ALL out entries are returned, matching [ivy_whos_out]
            $entries   = ivy_parse_bamboo( $url, $win_days, false );
            $month_str = sprintf( '%04d-%02d', $year, $month );
            $seen      = array(); // track name+day to avoid duplicates

            foreach ( $entries as $e ) {
                if ( empty( $e['name'] ) ) continue;

                // Expand multi-day absences across every day they cover.
                // 'end' is exclusive (the day after the last day out).
                $start = $e['start'] ?? $e['ts'];
                $end   = $e['end']   ?? ( $e['ts'] + 86400 );

                for ( $d = $start; $d < $end; $d += 86400 ) {
                    if ( date( 'Y-m', $d ) !== $month_str ) continue;
                    $day = (int) date( 'j', $d );
                    $key = $day . '|' . strtolower( $e['name'] );
                    if ( isset( $seen[ $key ] ) ) continue;
                    $seen[ $key ] = true;
                    $events_by_day[ $day ][] = array(
                        'title'   => $e['name'] . ' — Out',
                        'feed'    => self::FEED_OUT,
                        'tooltip' => $e['name'] . ' is out on ' . date( 'M j', $d ),
                        'time'    => '',
                    );
                }
            }

            return $events_by_day;
        }

        private function inject_late_early( $events_by_day, $month, $year ) {
            // Late/early is today-only — skip other months
            if ( $month !== (int) date( 'm' ) || $year !== (int) date( 'Y' ) ) {
                return $events_by_day;
            }

            $today_day = (int) date( 'j' );

            // BambooHR feed entries
            $gcal_url = get_option( 'bamboohr_late_early_feed' );
            if ( $gcal_url ) {
                $gcal = ivy_parse_late_early( $gcal_url );
                foreach ( array_merge( $gcal['late'] ?? [], $gcal['early'] ?? [] ) as $item ) {
                    $events_by_day[ $today_day ][] = array(
                        'title'   => $item['display'],
                        'feed'    => self::FEED_LATE,
                        'tooltip' => $item['display'],
                        'time'    => '',
                    );
                }
            }

            // Manual WP entries
            if ( function_exists( 'ivy_get_late_early_entries' ) && function_exists( 'ivy_le_entry_label' ) ) {
                foreach ( ivy_get_late_early_entries() as $entry ) {
                    $label = ivy_le_entry_label( $entry );
                    $events_by_day[ $today_day ][] = array(
                        'title'   => $label,
                        'feed'    => self::FEED_LATE,
                        'tooltip' => $label,
                        'time'    => $entry['time'] ?? '',
                    );
                }
            }

            return $events_by_day;
        }

        private function inject_celebrations( $events_by_day, $month, $year ) {
            if ( ! function_exists( 'ivy_parse_celebrations' ) ) return $events_by_day;

            $month_str = sprintf( '%04d-%02d', $year, $month );

            $feeds = array(
                'birthday'    => array( 'key' => 'bamboo_birthday_feed',    'feed' => self::FEED_BIRTHDAY,    'suffix' => ' Birthday' ),
                'anniversary' => array( 'key' => 'bamboo_anniversary_feed', 'feed' => self::FEED_ANNIVERSARY, 'suffix' => '' ),
            );

            foreach ( $feeds as $type => $cfg ) {
                $url = ivy_get_bamboo_setting( $cfg['key'] );
                if ( ! $url ) continue;

                foreach ( ivy_parse_celebrations( $url, 60, $type ) as $e ) {
                    if ( date( 'Y-m', $e['ts'] ) !== $month_str ) continue;
                    $day   = (int) date( 'j', $e['ts'] );
                    $label = $type === 'anniversary' && $e['years']
                        ? $e['name'] . ' — ' . $e['years']
                        : $e['name'] . $cfg['suffix'];

                    $events_by_day[ $day ][] = array(
                        'title'   => $label,
                        'feed'    => $cfg['feed'],
                        'tooltip' => $label,
                        'time'    => '',
                    );
                }
            }

            return $events_by_day;
        }

        // ── Vine permission flag for calendar JS ──────────────────────────────

        /**
         * Pass can_manage_vine and the user list into the calendar's JS data
         * object so the add-modal can show/hide the Who's Out section.
         */
        public function pass_vine_perms( $data ) {
            $can = function_exists( 'ivy_le_can_manage' ) && ivy_le_can_manage();
            $data['canManageVine'] = $can;

            if ( $can ) {
                $users = get_users( array(
                    'orderby' => 'display_name',
                    'order'   => 'ASC',
                    'fields'  => array( 'ID', 'display_name' ),
                ) );
                $data['vineUsers'] = array_map( fn( $u ) => array(
                    'id'   => $u->ID,
                    'name' => $u->display_name,
                ), $users );
            }

            return $data;
        }

        // ── Calendar → Who's Out write ────────────────────────────────────────

        /**
         * AJAX: Add a Who's Out / Late / Early entry from the calendar.
         * Mirrors ivy_add_late_early in bamboo.php — same store, same permission check.
         */
        public function ajax_add_whos_out() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );

            if ( ! function_exists( 'ivy_le_can_manage' ) || ! ivy_le_can_manage() ) {
                wp_send_json_error( 'Not authorized' );
            }

            $user_id  = intval( $_POST['user_id']  ?? 0 );
            $type     = sanitize_text_field( $_POST['type']     ?? 'out' );
            $date     = sanitize_text_field( $_POST['date']     ?? current_time( 'Y-m-d' ) );
            $time     = sanitize_text_field( $_POST['time']     ?? '' );
            $time_end = sanitize_text_field( $_POST['time_end'] ?? '' );

            if ( ! $user_id ) wp_send_json_error( 'No user selected' );
            if ( ! in_array( $type, array( 'out', 'late', 'early', 'partday' ), true ) ) {
                wp_send_json_error( 'Invalid type' );
            }

            $user = get_userdata( $user_id );
            if ( ! $user ) wp_send_json_error( 'User not found' );

            $name = $user->display_name;

            // Normalise time using existing helper if available
            if ( $time && function_exists( 'ivy_le_parse_time' ) ) {
                $time = ivy_le_parse_time( $time );
            }
            if ( $time_end && function_exists( 'ivy_le_parse_time' ) ) {
                $time_end = ivy_le_parse_time( $time_end );
            }

            // Build the entry in the same format bamboo.php uses
            $entry = array(
                'id'      => uniqid( 'cal_', true ),
                'user_id' => $user_id,
                'name'    => $name,
                'type'    => $type,
                'time'    => $time,
                'date'    => $date,
            );
            if ( $type === 'partday' && $time_end ) {
                $entry['time_end'] = $time_end;
            }

            // Write into the same daily option [ivy_whos_out] reads
            $option_key = 'ivy_late_early_' . $date;
            $entries    = get_option( $option_key, array() );
            if ( ! is_array( $entries ) ) $entries = array();
            $entries[]  = $entry;
            update_option( $option_key, $entries, false );

            // Build the display label
            $label = $name;
            if ( $type === 'out' )     $label = $name . ' — Out all day';
            if ( $type === 'late' )    $label = $name . ' in at ' . $time;
            if ( $type === 'early' )   $label = $name . ' out at ' . $time;
            if ( $type === 'partday' ) $label = $name . ' out ' . $time . ( $time_end ? '–' . $time_end : '' );

            wp_send_json_success( array(
                'entry_id' => $entry['id'],
                'label'    => $label,
                'date'     => $date,
                'type'     => $type,
                'is_today' => ( $date === current_time( 'Y-m-d' ) ),
            ) );
        }

        /**
         * AJAX: Remove a Who's Out entry that was added from the calendar.
         */
        public function ajax_remove_whos_out() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );

            if ( ! function_exists( 'ivy_le_can_manage' ) || ! ivy_le_can_manage() ) {
                wp_send_json_error( 'Not authorized' );
            }

            $entry_id = sanitize_text_field( $_POST['entry_id'] ?? '' );
            $date     = sanitize_text_field( $_POST['date']     ?? '' );

            if ( ! $entry_id || ! $date ) wp_send_json_error( 'Missing params' );

            $option_key = 'ivy_late_early_' . $date;
            $entries    = get_option( $option_key, array() );
            if ( ! is_array( $entries ) ) wp_send_json_success(); // nothing to remove

            $entries = array_values( array_filter( $entries, fn( $e ) => ( $e['id'] ?? '' ) !== $entry_id ) );
            update_option( $option_key, $entries, false );

            wp_send_json_success();
        }
    }
}