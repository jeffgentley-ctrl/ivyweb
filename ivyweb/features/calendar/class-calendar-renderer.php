<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'Ivy_Calendar_Renderer' ) ) {
    class Ivy_Calendar_Renderer {

        public function __construct() {
            add_shortcode( 'ivy_calendar', array( $this, 'render_calendar' ) );
            add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
            add_action( 'wp_ajax_ivy_save_cal_prefs',        array( $this, 'save_prefs' ) );
            add_action( 'wp_ajax_ivy_save_cal_visible',      array( $this, 'save_visible' ) );
            add_action( 'wp_ajax_ivy_save_personal_feeds',   array( $this, 'save_personal_feeds' ) );
            add_action( 'wp_ajax_ivy_add_personal_event',    array( $this, 'add_personal_event' ) );
            add_action( 'wp_ajax_ivy_edit_personal_event',   array( $this, 'edit_personal_event' ) );
            add_action( 'wp_ajax_ivy_delete_personal_event', array( $this, 'delete_personal_event' ) );
            add_action( 'wp_ajax_ivy_save_office_event',     array( $this, 'save_office_event' ) );
            add_action( 'wp_ajax_ivy_delete_office_event',   array( $this, 'delete_office_event' ) );
            add_action( 'wp_ajax_ivy_get_event',             array( $this, 'get_event' ) );
            // User calendars ("My Calendars" in Calendar Settings) — these handlers
            // existed below but were never hooked up, so every user-calendar
            // action (create, delete, import, edit/delete event) silently failed.
            add_action( 'wp_ajax_ivy_create_user_calendar',  array( $this, 'create_user_calendar' ) );
            add_action( 'wp_ajax_ivy_delete_user_calendar',  array( $this, 'delete_user_calendar' ) );
            add_action( 'wp_ajax_ivy_add_ucal_event',        array( $this, 'add_ucal_event' ) );
            add_action( 'wp_ajax_ivy_edit_ucal_event',       array( $this, 'edit_ucal_event' ) );
            add_action( 'wp_ajax_ivy_delete_ucal_event',     array( $this, 'delete_ucal_event' ) );
            add_action( 'wp_ajax_ivy_import_ucal_ical',      array( $this, 'import_ucal_ical' ) );
            // Hide Ivy Calendar from wp-admin menu
            add_action( 'admin_menu', array( $this, 'hide_admin_menu' ), 999 );

            // Admin list table: collapse recurring series into a single "next occurrence" row
            add_action( 'pre_get_posts',                             array( $this, 'admin_list_pre_get_posts' ) );
            add_filter( 'the_posts',                                 array( $this, 'admin_list_collapse_recurring' ), 10, 2 );
            add_filter( 'manage_ivy_cal_event_posts_columns',        array( $this, 'admin_list_columns' ) );
            add_action( 'manage_ivy_cal_event_posts_custom_column',  array( $this, 'admin_list_column_content' ), 10, 2 );
            add_filter( 'manage_edit-ivy_cal_event_sortable_columns', array( $this, 'admin_list_sortable_columns' ) );

            // Since the admin list shows one row per series (see above), trashing
            // or deleting that row should take the whole series with it — not
            // just the single "next occurrence" post backing that row.
            add_action( 'wp_trash_post',      array( $this, 'cascade_trash_series' ) );
            add_action( 'before_delete_post', array( $this, 'cascade_delete_series' ) );
        }

        // Guards against the cascade re-triggering itself as it deletes/trashes
        // each sibling, and lets a single-occurrence delete (e.g. from the
        // front-end calendar's edit modal) opt out of the cascade entirely.
        private $is_cascading = false;

        /**
         * Every post sharing this one's series (via _ivy_recur_master, or by
         * exact title match for older events created before series linking
         * existed — same grouping rule used by admin_list_collapse_recurring()).
         */
        private function get_series_sibling_ids( $post_id ) {
            global $wpdb;
            $master = get_post_meta( $post_id, '_ivy_recur_master', true );

            if ( $master ) {
                return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                    "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_ivy_recur_master' AND meta_value = %s AND post_id != %d",
                    $master, $post_id
                ) ) );
            }

            $title = get_post_field( 'post_title', $post_id );
            if ( ! $title ) return array();

            return array_map( 'intval', $wpdb->get_col( $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                 WHERE p.post_type = 'ivy_cal_event' AND p.ID != %d
                 AND LOWER(TRIM(p.post_title)) = LOWER(TRIM(%s))
                 AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = p.ID AND pm.meta_key = '_ivy_recur_master' )",
                $post_id, $title
            ) ) );
        }

        public function cascade_trash_series( $post_id ) {
            if ( $this->is_cascading || get_post_type( $post_id ) !== 'ivy_cal_event' ) return;
            $siblings = $this->get_series_sibling_ids( $post_id );
            if ( empty( $siblings ) ) return;
            $this->is_cascading = true;
            foreach ( $siblings as $sid ) { wp_trash_post( $sid ); }
            $this->is_cascading = false;
        }

        public function cascade_delete_series( $post_id ) {
            if ( $this->is_cascading || get_post_type( $post_id ) !== 'ivy_cal_event' ) return;
            $siblings = $this->get_series_sibling_ids( $post_id );
            if ( empty( $siblings ) ) return;
            $this->is_cascading = true;
            foreach ( $siblings as $sid ) { wp_delete_post( $sid, true ); }
            $this->is_cascading = false;
        }

        public function hide_admin_menu() {
            remove_menu_page( 'edit.php?post_type=ivy_cal_event' );
        }

        // ── Admin list: collapse recurring series into one row ─────────────────
        // Recurring office events are stored as one WP post per occurrence
        // (see save_office_event()). That's fine for the front-end calendar,
        // but it makes edit.php?post_type=ivy_cal_event show the same event
        // dozens/hundreds of times. These hooks group those posts back into
        // a single row per series, showing only the next upcoming occurrence.

        private function is_ivy_cal_admin_list( $query ) {
            return is_admin() && $query->is_main_query()
                && ( $query->get( 'post_type' ) === 'ivy_cal_event' )
                && function_exists( 'get_current_screen' );
        }

        public function admin_list_pre_get_posts( $query ) {
            if ( ! $this->is_ivy_cal_admin_list( $query ) ) return;
            // Pull a generous window of posts so the_posts filter has every
            // occurrence of every series available to collapse in PHP.
            if ( ! $query->get( 'meta_key' ) && ! $query->get( 'orderby' ) ) {
                $query->set( 'meta_key', '_ivy_event_start' );
                $query->set( 'orderby',  'meta_value' );
                $query->set( 'order',    'ASC' );
            }
            $query->set( 'posts_per_page', 2000 );
        }

        public function admin_list_collapse_recurring( $posts, $query ) {
            if ( ! $this->is_ivy_cal_admin_list( $query ) || empty( $posts ) ) return $posts;

            $ids = wp_list_pluck( $posts, 'ID' );
            update_meta_cache( 'post', $ids );
            $today = date( 'Ymd' );

            $groups = array(); // group_key => array of posts
            foreach ( $posts as $post ) {
                $master = get_post_meta( $post->ID, '_ivy_recur_master', true );
                if ( ! $master ) {
                    // Legacy recurring duplicates created before series linking existed
                    // (or created one-by-one before a repeat option existed at all):
                    // fall back to grouping by exact title match. This post_type is
                    // only ever populated by admin/office events and synced iCal feed
                    // items (which are already de-duplicated by UID), so two posts
                    // sharing an identical title are, in practice, the same series.
                    $master = 'title:' . strtolower( trim( $post->post_title ) );
                }
                $groups[ $master ][] = $post;
            }

            $collapsed = array();
            foreach ( $groups as $group ) {
                if ( count( $group ) === 1 ) { $collapsed[] = $group[0]; continue; }

                $next = null;
                foreach ( $group as $post ) {
                    $start = get_post_meta( $post->ID, '_ivy_event_start', true );
                    if ( $start >= $today && ( ! $next || $start < get_post_meta( $next->ID, '_ivy_event_start', true ) ) ) {
                        $next = $post;
                    }
                }
                // If every occurrence is in the past, show the most recent one.
                if ( ! $next ) {
                    foreach ( $group as $post ) {
                        $start = get_post_meta( $post->ID, '_ivy_event_start', true );
                        if ( ! $next || $start > get_post_meta( $next->ID, '_ivy_event_start', true ) ) $next = $post;
                    }
                }
                $next->ivy_series_count = count( $group );
                $collapsed[] = $next;
            }

            usort( $collapsed, function( $a, $b ) {
                return strcmp( get_post_meta( $a->ID, '_ivy_event_start', true ), get_post_meta( $b->ID, '_ivy_event_start', true ) );
            } );

            $query->found_posts   = count( $collapsed );
            $query->max_num_pages = 1;
            return $collapsed;
        }

        public function admin_list_columns( $columns ) {
            $new = array();
            foreach ( $columns as $key => $label ) {
                $new[ $key ] = $label;
                if ( $key === 'title' ) {
                    $new['ivy_start']  = 'Next Occurrence';
                    $new['ivy_recurs'] = 'Recurs';
                }
            }
            unset( $new['date'] );
            return $new;
        }

        public function admin_list_column_content( $column, $post_id ) {
            if ( $column === 'ivy_start' ) {
                $start = get_post_meta( $post_id, '_ivy_event_start', true );
                echo $start ? esc_html( date( 'M j, Y g:ia', strtotime( str_replace( 'T', ' ', $start ) ) ) ) : '—';
            } elseif ( $column === 'ivy_recurs' ) {
                global $post;
                $count = isset( $post->ivy_series_count ) ? (int) $post->ivy_series_count : 0;
                echo $count > 1 ? esc_html( 'Yes (' . $count . ' occurrences)' ) : 'No';
            }
        }

        public function admin_list_sortable_columns( $columns ) {
            $columns['ivy_start'] = 'ivy_start';
            return $columns;
        }

        private function can_edit_office() {
            if ( ! is_user_logged_in() ) return false;
            $allowed = array( 'administrator', 'manager', 'finance' );
            return ivy_user_in_audience( wp_get_current_user(), $allowed );
        }

        // ── User calendar color palette ───────────────────────────────────────
        private static $ucal_colors = array(
            'ucal-rose'    => array( 'bg' => '#fce4ec', 'text' => '#880e4f', 'dot' => '#c2185b' ),
            'ucal-orange'  => array( 'bg' => '#fff3e0', 'text' => '#e65100', 'dot' => '#ef6c00' ),
            'ucal-yellow'  => array( 'bg' => '#fffde7', 'text' => '#f57f17', 'dot' => '#f9a825' ),
            'ucal-green'   => array( 'bg' => '#e8f5e9', 'text' => '#1b5e20', 'dot' => '#388e3c' ),
            'ucal-teal'    => array( 'bg' => '#e0f2f1', 'text' => '#004d40', 'dot' => '#00796b' ),
            'ucal-indigo'  => array( 'bg' => '#e8eaf6', 'text' => '#1a237e', 'dot' => '#3949ab' ),
            'ucal-purple'  => array( 'bg' => '#f3e5f5', 'text' => '#4a148c', 'dot' => '#7b1fa2' ),
            'ucal-brown'   => array( 'bg' => '#efebe9', 'text' => '#3e2723', 'dot' => '#5d4037' ),
        );

        // ── Create a new user calendar ────────────────────────────────────────
        public function create_user_calendar() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid   = get_current_user_id();
            $name  = sanitize_text_field( $_POST['name']  ?? '' );
            $color = sanitize_text_field( $_POST['color'] ?? 'ucal-teal' );
            if ( ! $name ) wp_send_json_error( 'Name required' );
            if ( ! array_key_exists( $color, self::$ucal_colors ) ) $color = 'ucal-teal';

            $raw_cals_c = get_user_meta( $uid, 'ivy_cal_user_calendars', true );
            $cals = ( is_array( $raw_cals_c ) && ! empty( $raw_cals_c ) ) ? $raw_cals_c : array();
            if ( count( $cals ) >= 4 ) wp_send_json_error( 'Maximum 4 calendars reached' );

            $cal_id = 'ucal-' . uniqid();
            $cals[] = array( 'id' => $cal_id, 'name' => $name, 'color' => $color );
            update_user_meta( $uid, 'ivy_cal_user_calendars', $cals );
            wp_send_json_success( array( 'id' => $cal_id, 'name' => $name, 'color' => $color ) );
        }

        // ── Delete a user calendar and all its events ─────────────────────────
        public function delete_user_calendar() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid    = get_current_user_id();
            $cal_id = sanitize_text_field( $_POST['cal_id'] ?? '' );
            if ( ! $cal_id ) wp_send_json_error( 'No ID' );

            $cals = array_values( array_filter(
                ( function() use ($uid) { $r = get_user_meta( $uid, 'ivy_cal_user_calendars', true ); return ( is_array($r) && !empty($r) ) ? $r : array(); } )(),
                fn( $c ) => ( $c['id'] ?? '' ) !== $cal_id
            ));
            update_user_meta( $uid, 'ivy_cal_user_calendars', $cals );
            delete_user_meta( $uid, 'ivy_cal_events_' . $cal_id );
            wp_send_json_success();
        }

        // ── Add event to a user calendar ──────────────────────────────────────
        public function add_ucal_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid    = get_current_user_id();
            $cal_id = sanitize_text_field( $_POST['cal_id'] ?? '' );
            $title  = sanitize_text_field( $_POST['title']  ?? '' );
            $date   = sanitize_text_field( $_POST['date']   ?? '' );
            $time   = sanitize_text_field( $_POST['time']   ?? '' );
            $note   = sanitize_textarea_field( $_POST['note'] ?? '' );
            $recur  = sanitize_text_field( $_POST['recur']  ?? 'none' );
            $recur_end = sanitize_text_field( $_POST['recur_end'] ?? '' );
            if ( ! $cal_id || ! $title || ! $date ) wp_send_json_error( 'Missing fields' );

            $master_id  = uniqid( 'ucev_', true );
            $events     = (array) get_user_meta( $uid, 'ivy_cal_events_' . $cal_id, true );
            $new_events = array();

            if ( $recur === 'none' ) {
                $new_events[] = array( 'id' => $master_id, 'title' => $title, 'date' => $date, 'time' => $time, 'note' => $note );
            } else {
                $start_ts  = strtotime( $date );
                $end_limit = $recur_end ? min( strtotime( $recur_end ), strtotime( '+2 years', $start_ts ) ) : strtotime( '+2 years', $start_ts );
                $cursor = $start_ts; $count = 0;
                while ( $cursor <= $end_limit && $count < 500 ) {
                    $new_events[] = array(
                        'id' => $master_id . '_' . date( 'Ymd', $cursor ), 'master_id' => $master_id,
                        'title' => $title, 'date' => date( 'Y-m-d', $cursor ),
                        'time' => $time, 'note' => $note, 'recur' => $recur, 'recur_end' => $recur_end,
                    );
                    $count++;
                    switch ( $recur ) {
                        case 'daily':    $cursor = strtotime( '+1 day',   $cursor ); break;
                        case 'weekly':   $cursor = strtotime( '+1 week',  $cursor ); break;
                        case 'biweekly': $cursor = strtotime( '+2 weeks', $cursor ); break;
                        case 'monthly':  $cursor = strtotime( '+1 month', $cursor ); break;
                        case 'yearly':  $cursor = strtotime( '+1 year',  $cursor ); break;
                        default: $cursor = $end_limit + 1;
                    }
                }
            }
            $events = array_merge( $events, $new_events );
            update_user_meta( $uid, 'ivy_cal_events_' . $cal_id, $events );
            wp_send_json_success( array( 'events' => $new_events ) );
        }

        // ── Edit event in a user calendar ─────────────────────────────────────
        public function edit_ucal_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid      = get_current_user_id();
            $cal_id   = sanitize_text_field( $_POST['cal_id']   ?? '' );
            $event_id = sanitize_text_field( $_POST['event_id'] ?? '' );
            $title    = sanitize_text_field( $_POST['title']    ?? '' );
            $date     = sanitize_text_field( $_POST['date']     ?? '' );
            $time     = sanitize_text_field( $_POST['time']     ?? '' );
            $note     = sanitize_textarea_field( $_POST['note'] ?? '' );
            $edit_mode= sanitize_text_field( $_POST['edit_mode']?? 'this' );
            if ( ! $cal_id || ! $event_id || ! $title || ! $date ) wp_send_json_error( 'Missing fields' );

            $events = (array) get_user_meta( $uid, 'ivy_cal_events_' . $cal_id, true );
            $target = null;
            foreach ( $events as $e ) { if ( ( $e['id'] ?? '' ) === $event_id ) { $target = $e; break; } }
            if ( ! $target ) wp_send_json_error( 'Not found' );

            $master_id = $target['master_id'] ?? $event_id;
            if ( $edit_mode === 'all' && isset( $target['master_id'] ) ) {
                $events = array_values( array_filter( $events, fn( $e ) => ( $e['master_id'] ?? $e['id'] ) !== $master_id ) );
                $recur     = sanitize_text_field( $_POST['recur']     ?? $target['recur']     ?? 'none' );
                $recur_end = sanitize_text_field( $_POST['recur_end'] ?? $target['recur_end'] ?? '' );
                $start_ts  = strtotime( $date );
                $end_limit = $recur_end ? min( strtotime( $recur_end ), strtotime( '+2 years', $start_ts ) ) : strtotime( '+2 years', $start_ts );
                $cursor = $start_ts; $count = 0;
                $new_events = array();
                while ( $cursor <= $end_limit && $count < 500 ) {
                    $new_events[] = array(
                        'id' => $master_id . '_' . date( 'Ymd', $cursor ), 'master_id' => $master_id,
                        'title' => $title, 'date' => date( 'Y-m-d', $cursor ),
                        'time' => $time, 'note' => $note, 'recur' => $recur, 'recur_end' => $recur_end,
                    );
                    $count++;
                    switch ( $recur ) {
                        case 'daily':    $cursor = strtotime( '+1 day',   $cursor ); break;
                        case 'weekly':   $cursor = strtotime( '+1 week',  $cursor ); break;
                        case 'biweekly': $cursor = strtotime( '+2 weeks', $cursor ); break;
                        case 'monthly':  $cursor = strtotime( '+1 month', $cursor ); break;
                        case 'yearly':  $cursor = strtotime( '+1 year',  $cursor ); break;
                        default: $cursor = $end_limit + 1;
                    }
                }
                $events = array_merge( $events, $new_events );
            } else {
                foreach ( $events as &$e ) {
                    if ( ( $e['id'] ?? '' ) === $event_id ) { $e['title'] = $title; $e['date'] = $date; $e['time'] = $time; $e['note'] = $note; break; }
                }
                unset( $e );
            }
            update_user_meta( $uid, 'ivy_cal_events_' . $cal_id, array_values( $events ) );
            wp_send_json_success();
        }

        // ── Delete event from a user calendar ─────────────────────────────────
        public function delete_ucal_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid      = get_current_user_id();
            $cal_id   = sanitize_text_field( $_POST['cal_id']   ?? '' );
            $event_id = sanitize_text_field( $_POST['event_id'] ?? '' );
            $events   = array_values( array_filter(
                (array) get_user_meta( $uid, 'ivy_cal_events_' . $cal_id, true ),
                fn( $e ) => ( $e['id'] ?? '' ) !== $event_id
            ));
            update_user_meta( $uid, 'ivy_cal_events_' . $cal_id, $events );
            wp_send_json_success();
        }

        // ── One-time import from iCal URL into a user calendar ────────────────
        public function import_ucal_ical() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid    = get_current_user_id();
            $cal_id = sanitize_text_field( $_POST['cal_id'] ?? '' );
            $url    = esc_url_raw( $_POST['ical_url'] ?? '' );
            if ( ! $cal_id || ! $url ) wp_send_json_error( 'Missing fields' );

            $events   = (array) get_user_meta( $uid, 'ivy_cal_events_' . $cal_id, true );
            $today_ts = strtotime( 'today' );
            $fetched  = $this->fetch_ical_events( $url );
            $imported = 0;

            foreach ( $fetched as $ev ) {
                $ts = strtotime( substr( $ev['start'], 0, 8 ) );
                if ( $ts < $today_ts ) continue;
                $events[] = array(
                    'id'    => uniqid( 'imp_', true ),
                    'title' => $ev['title'],
                    'date'  => date( 'Y-m-d', $ts ),
                    'time'  => '',
                    'note'  => '',
                );
                $imported++;
            }
            update_user_meta( $uid, 'ivy_cal_events_' . $cal_id, $events );
            wp_send_json_success( array( 'imported' => $imported ) );
        }


        public function enqueue_styles() {
            // All styles output inline via inline_styles() inside render_calendar().
            // No external stylesheet needed.
        }

        private function inline_styles() {
            return '
<style>
/* ── Wrapper ── */
.ivy-wrap{font-family:inherit;box-sizing:border-box;}
.ivy-wrap *{box-sizing:border-box;}

/* ── Main layout ── */
.ivy-main-layout{display:flex !important;gap:20px;align-items:flex-start;flex-wrap:nowrap;}

/* ── Sidebar ── */
.ivy-sidebar{width:180px;min-width:180px;max-width:180px;flex-shrink:0;flex-grow:0;background:#f8f9fa;border:1px solid #ddd;border-radius:8px;padding:12px;overflow:hidden;}
.ivy-sidebar-group-label{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.6px;color:#888;margin:10px 0 5px;display:block;}
.ivy-sidebar-label{display:flex;align-items:center;gap:6px;font-size:12px;margin-bottom:5px;cursor:pointer;user-select:none;overflow:hidden;}
.ivy-sidebar-legend{display:block;margin-bottom:8px;}
.ivy-hint{font-size:11px;color:#999;margin:4px 0 0;line-height:1.4;}
.ivy-locked-badge{font-size:10px;color:#aaa;margin-left:auto;}

/* ── Feed dots ── */
.ivy-feed-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0;display:inline-block;}
.ivy-feed-dot.feed-0,.ivy-feed-dot.ical-feed{background:#1976d2;}
.ivy-feed-dot.feed-1{background:#2e7d32;}
.ivy-feed-dot.feed-2{background:#e65100;}
.ivy-feed-dot.feed-3{background:#6a1b9a;}
.ivy-feed-dot.mrb-personal{background:#2e7d32;}
.ivy-feed-dot.mrb-office{background:#f57f17;}
.ivy-feed-dot.mrb-holiday{background:#b71c1c;}
.ivy-feed-dot.fools-events{background:#c2185b;}
.ivy-feed-dot.my-calendar{background:#0073aa;}
.ivy-feed-dot.personal-feed{background:#26a69a;}
.ivy-feed-dot.vine-out{background:#e53935;}
.ivy-feed-dot.vine-late{background:#fb8c00;}
.ivy-feed-dot.vine-birthday{background:#e91e63;}
.ivy-feed-dot.vine-anniversary{background:#8e24aa;}
.ivy-feed-dot.ucal-rose{background:#c2185b;}
.ivy-feed-dot.ucal-orange{background:#ef6c00;}
.ivy-feed-dot.ucal-yellow{background:#f9a825;}
.ivy-feed-dot.ucal-green{background:#388e3c;}
.ivy-feed-dot.ucal-teal{background:#00796b;}
.ivy-feed-dot.ucal-indigo{background:#3949ab;}
.ivy-feed-dot.ucal-purple{background:#7b1fa2;}
.ivy-feed-dot.ucal-brown{background:#5d4037;}

/* ── Calendar container ── */
.ivy-calendar-container{flex-grow:1;min-width:0;}

/* ── Nav ── */
.ivy-cal-nav{display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:8px;flex-wrap:wrap;}
.ivy-nav-left,.ivy-nav-right{display:flex;gap:6px;align-items:center;}
.ivy-nav-title{margin:0;font-size:1.2rem;font-weight:700;}
.ivy-nav-arrow{text-decoration:none;color:#0073aa;font-weight:700;font-size:18px;padding:2px 8px;border-radius:4px;}
.ivy-nav-arrow:hover{background:#e8f4fd;}
.ivy-view-btn,.ivy-btn-today,.ivy-settings-toggle{font-size:12px;padding:4px 10px;border:1px solid #ccc;border-radius:4px;cursor:pointer;background:#fff;color:#333;}
.ivy-view-btn:hover,.ivy-btn-today:hover,.ivy-settings-toggle:hover{background:#f0f0f0;}
.ivy-view-btn.active{background:#0073aa;color:#fff;border-color:#0073aa;}

/* ── Month grid ── */
.ivy-cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));border:1px solid #ddd;border-radius:6px;overflow:hidden;width:100%;}
.ivy-cal-day-label{font-weight:700;background:#f5f5f5;text-align:center;font-size:12px;padding:6px;border:1px solid #eee;min-width:0;overflow:hidden;}
.ivy-cal-day{padding:8px;border:1px solid #eee;min-height:90px;background:#fff;vertical-align:top;cursor:pointer;min-width:0;overflow:hidden;}
.ivy-cal-day:hover{background:#f9f9f9;}
.ivy-cal-day.empty{background:#fafafa;cursor:default;}
.ivy-cal-day.today{background:#e8f4fd;}
.day-number{font-size:13px;color:#555;display:block;margin-bottom:3px;}

/* ── Week grid ── */
.ivy-week-grid{border:1px solid #ddd;border-radius:6px;overflow:hidden;}
.ivy-week-header-row{display:grid;grid-template-columns:repeat(7,1fr);background:#f5f5f5;border-bottom:1px solid #ddd;}
.ivy-week-col-header{padding:8px;text-align:center;font-size:12px;font-weight:700;border-right:1px solid #eee;}
.ivy-week-body-row{display:grid;grid-template-columns:repeat(7,1fr);border-bottom:1px solid #eee;min-height:40px;}
.ivy-week-day{padding:6px;border-right:1px solid #eee;font-size:11px;cursor:pointer;}
.ivy-week-day:hover{background:#f9f9f9;}
.ivy-week-dayname{font-weight:700;}
.ivy-week-daynum{font-size:11px;color:#888;}
.ivy-allday-label{font-size:10px;color:#888;text-align:right;line-height:1.3;}

/* ── Event pills ── */
.ivy-event-pill{font-size:11px;padding:2px 6px;border-radius:3px;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;cursor:pointer;position:relative;display:block;}
.ivy-event-pill.feed-0,.ivy-event-pill.ical-feed{background:#e3f2fd;color:#1565c0;}
.ivy-event-pill.feed-1{background:#e8f5e9;color:#1b5e20;}
.ivy-event-pill.feed-2{background:#fff3e0;color:#bf360c;}
.ivy-event-pill.feed-3{background:#f3e5f5;color:#4a148c;}
.ivy-event-pill.mrb-personal{background:#e8f5e9;color:#2e7d32;}
.ivy-event-pill.mrb-office{background:#fff8e1;color:#e65100;}
.ivy-event-pill.mrb-holiday{background:#ffebee;color:#b71c1c;font-weight:600;}
.ivy-event-pill.fools-events{background:#fce4ec;color:#880e4f;}
.ivy-event-pill.my-calendar{background:#e1f0fa;color:#01579b;}
.ivy-event-pill.personal-feed{background:#e0f2f1;color:#004d40;}
.ivy-event-pill.vine-out{background:#ffebee;color:#c62828;}
.ivy-event-pill.vine-late{background:#fff3e0;color:#e65100;}
.ivy-event-pill.vine-birthday{background:#fce4ec;color:#880e4f;}
.ivy-event-pill.vine-anniversary{background:#f3e5f5;color:#4a148c;}
.ivy-event-pill.ucal-rose{background:#fce4ec;color:#880e4f;}
.ivy-event-pill.ucal-orange{background:#fff3e0;color:#e65100;}
.ivy-event-pill.ucal-yellow{background:#fffde7;color:#f57f17;}
.ivy-event-pill.ucal-green{background:#e8f5e9;color:#1b5e20;}
.ivy-event-pill.ucal-teal{background:#e0f2f1;color:#004d40;}
.ivy-event-pill.ucal-indigo{background:#e8eaf6;color:#1a237e;}
.ivy-event-pill.ucal-purple{background:#f3e5f5;color:#4a148c;}
.ivy-event-pill.ucal-brown{background:#efebe9;color:#3e2723;}
.ivy-ucal-pill{cursor:pointer;}
.ivy-pill-del{margin-left:4px;opacity:.5;font-size:13px;line-height:1;vertical-align:middle;}
.ivy-pill-del:hover{opacity:1;color:#c00;}

/* ── Settings popout modal ── */
.ivy-settings-modal-wrap{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;align-items:center;justify-content:center;}
.ivy-settings-modal-wrap.open{display:flex;}
.ivy-settings-modal{background:#fff;border-radius:10px;width:min(820px,95vw);max-height:88vh;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 8px 32px rgba(0,0,0,.2);}
.ivy-popout-header{display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid #eee;font-weight:700;font-size:15px;}
.ivy-popout-close{background:none;border:none;font-size:22px;cursor:pointer;color:#666;line-height:1;}
.ivy-popout-body{overflow-y:auto;padding:20px;flex:1;}
.ivy-settings-two-col{display:flex;gap:24px;}
.ivy-settings-col-left,.ivy-settings-col-right{flex:1;min-width:0;}
.ivy-settings-section{margin-bottom:20px;}
.ivy-settings-group{margin-bottom:10px;}
.ivy-settings-group-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#888;margin-bottom:6px;}
.ivy-settings-check{display:flex;align-items:center;gap:8px;font-size:13px;margin-bottom:6px;cursor:pointer;}
.ivy-pref-toggle{margin:0;cursor:pointer;}

/* ── User calendar rows ── */
.ivy-ucal-row{display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;}
.ivy-ucal-dot{width:12px;height:12px;border-radius:50%;flex-shrink:0;}
.ivy-ucal-name{flex:1;}
.ivy-ucal-import,.ivy-ucal-delete{font-size:11px;padding:2px 7px;border:1px solid #ccc;border-radius:4px;cursor:pointer;background:#fff;}
.ivy-ucal-delete:hover{background:#ffebee;border-color:#e57373;color:#c00;}
.ivy-new-cal-form{margin-top:8px;}
.ivy-color-picker{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0;}
.ivy-color-swatch input{display:none;}
.ivy-color-swatch span{display:block;width:20px;height:20px;border-radius:50%;cursor:pointer;border:2px solid transparent;}
.ivy-color-swatch input:checked + span{border-color:#333;}

/* ── Feed management ── */
.ivy-feed-row{display:flex;align-items:center;gap:6px;margin-bottom:8px;}
.ivy-feed-url{flex:2;font-size:12px;padding:4px 6px;border:1px solid #ccc;border-radius:4px;}
.ivy-feed-name{flex:1;font-size:12px;padding:4px 6px;border:1px solid #ccc;border-radius:4px;}
.ivy-feed-toggle,.ivy-remove-feed{font-size:11px;padding:2px 7px;border:1px solid #ccc;border-radius:4px;cursor:pointer;background:#fff;}
.ivy-feed-inputs{display:flex;gap:6px;flex:1;}
.ivy-btn-add{font-size:12px;padding:4px 10px;border:1px solid #0073aa;border-radius:4px;cursor:pointer;background:#fff;color:#0073aa;}
.ivy-btn-add:hover{background:#e8f4fd;}

/* ── Quick-add & edit modals ── */
.ivy-event-modal-wrap{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;align-items:center;justify-content:center;}
.ivy-event-modal-wrap.open{display:flex;}
.ivy-event-modal{background:#fff;border-radius:10px;width:min(460px,95vw);max-height:90vh;overflow-y:auto;box-shadow:0 8px 32px rgba(0,0,0,.2);}
.ivy-modal-header{display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid #eee;font-weight:600;font-size:14px;}
.ivy-modal-body{padding:16px 18px;}
.ivy-modal-tabs{display:flex;border-bottom:1px solid #e2e8f0;margin-bottom:12px;}
.ivy-text-input{width:100%;border:1px solid #ccc;border-radius:6px;padding:7px 10px;font-size:13px;margin-bottom:10px;font-family:inherit;}
.ivy-text-input:focus{outline:none;border-color:#0073aa;}
.ivy-field-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#888;display:block;margin-bottom:3px;}
.ivy-time-row{display:flex;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;}
.ivy-time-group{display:flex;flex-direction:column;}
.ivy-time-selects{display:flex;align-items:center;gap:4px;}
.ivy-time-select{border:1px solid #ccc;border-radius:4px;padding:5px 4px;font-size:13px;}
.ivy-time-colon{font-weight:700;font-size:15px;}
.ivy-time-ampm{padding:5px 2px;}
.ivy-allday-label{display:flex;align-items:center;gap:6px;font-size:13px;margin-top:16px;cursor:pointer;}
.ivy-recur-row{display:flex;gap:12px;margin-bottom:10px;flex-wrap:wrap;}
.ivy-recur-group{display:flex;flex-direction:column;}
.ivy-recur-end{display:flex;flex-direction:column;}
.ivy-modal-textarea{resize:vertical;min-height:60px;}
.ivy-modal-actions{display:flex;gap:10px;margin-top:4px;}
.ivy-btn-save{flex:1;padding:8px;background:#0073aa;color:#fff;border:none;border-radius:6px;cursor:pointer;font-size:13px;font-weight:600;}
.ivy-btn-save:hover{background:#005a87;}
.ivy-btn-cancel{flex:1;padding:8px;background:#f0f0f0;color:#333;border:none;border-radius:6px;cursor:pointer;font-size:13px;}
.ivy-btn-cancel:hover{background:#e0e0e0;}
.ivy-btn-danger{padding:8px 14px;background:#ffebee;color:#c00;border:1px solid #ffcdd2;border-radius:6px;cursor:pointer;font-size:13px;}
.ivy-btn-danger:hover{background:#ffcdd2;}
.ivy-save-msg{font-size:12px;color:#c00;display:block;margin-top:6px;}

/* ── Edit modal extras ── */
.ivy-edit-scope{margin:8px 0;font-size:13px;}
.ivy-edit-scope label{margin-right:12px;}
</style>';
        }

        // ── AJAX handlers ─────────────────────────────────────────────────────

        public function save_prefs() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $enabled = isset( $_POST['enabled'] ) ? array_map( 'sanitize_text_field', (array) $_POST['enabled'] ) : array();
            update_user_meta( get_current_user_id(), 'ivy_cal_enabled_feeds', $enabled );
            wp_send_json_success();
        }

        public function save_visible() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $visible = isset( $_POST['visible'] ) ? array_map( 'sanitize_text_field', (array) $_POST['visible'] ) : array();
            update_user_meta( get_current_user_id(), 'ivy_cal_visible_feeds', $visible );
            wp_send_json_success();
        }

        public function save_personal_feeds() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $raw   = isset( $_POST['feeds'] ) ? (array) $_POST['feeds'] : array();
            $names = isset( $_POST['names'] ) ? (array) $_POST['names'] : array();
            $feeds = array();
            foreach ( $raw as $i => $url ) {
                $url = esc_url_raw( trim( $url ) );
                if ( ! $url ) continue;
                $feeds[] = array(
                    'url'  => $url,
                    'name' => sanitize_text_field( $names[ $i ] ?? '' ),
                );
            }
            update_user_meta( get_current_user_id(), 'ivy_cal_personal_feeds', $feeds );
            // Clear all cached events for this user
            global $wpdb;
            $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                '_transient_ivy_pcal_' . get_current_user_id() . '_%'
            ) );
            wp_send_json_success( array( 'feeds' => $feeds ) );
        }

        public function add_personal_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid      = get_current_user_id();
            $title    = sanitize_text_field( $_POST['title']   ?? '' );
            $date     = sanitize_text_field( $_POST['date']    ?? '' );
            $time     = sanitize_text_field( $_POST['time']    ?? '' );
            $note     = sanitize_textarea_field( $_POST['note'] ?? '' );
            $recur    = sanitize_text_field( $_POST['recur']   ?? 'none' );
            $recur_end= sanitize_text_field( $_POST['recur_end'] ?? '' );
            if ( ! $title || ! $date ) wp_send_json_error( 'Missing fields' );

            $master_id = uniqid( 'mev_', true );
            $events    = (array) get_user_meta( $uid, 'ivy_cal_my_events', true );
            $new_events = array();

            if ( $recur === 'none' ) {
                $new_events[] = array( 'id' => $master_id, 'title' => $title, 'date' => $date, 'time' => $time, 'note' => $note );
            } else {
                // Expand recurrence up to 2 years or recur_end date
                $start_ts   = strtotime( $date );
                $end_limit  = $recur_end ? min( strtotime( $recur_end ), strtotime( '+2 years', $start_ts ) ) : strtotime( '+2 years', $start_ts );
                $cursor     = $start_ts;
                $max        = 500;
                $count      = 0;

                while ( $cursor <= $end_limit && $count < $max ) {
                    $new_events[] = array(
                        'id'        => $master_id . '_' . date( 'Ymd', $cursor ),
                        'master_id' => $master_id,
                        'title'     => $title,
                        'date'      => date( 'Y-m-d', $cursor ),
                        'time'      => $time,
                        'note'      => $note,
                        'recur'     => $recur,
                        'recur_end' => $recur_end,
                    );
                    $count++;
                    switch ( $recur ) {
                        case 'daily':    $cursor = strtotime( '+1 day',   $cursor ); break;
                        case 'weekly':   $cursor = strtotime( '+1 week',  $cursor ); break;
                        case 'biweekly': $cursor = strtotime( '+2 weeks', $cursor ); break;
                        case 'monthly':  $cursor = strtotime( '+1 month', $cursor ); break;
                        case 'yearly':  $cursor = strtotime( '+1 year',  $cursor ); break;
                        default:        $cursor = $end_limit + 1;
                    }
                }
            }

            $events = array_merge( $events, $new_events );
            update_user_meta( $uid, 'ivy_cal_my_events', $events );
            wp_send_json_success( array( 'events' => $new_events ) );
        }

        public function delete_personal_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid    = get_current_user_id();
            $del_id = sanitize_text_field( $_POST['event_id'] ?? '' );
            $events = array_filter( (array) get_user_meta( $uid, 'ivy_cal_my_events', true ),
                fn( $e ) => ( $e['id'] ?? '' ) !== $del_id );
            update_user_meta( $uid, 'ivy_cal_my_events', array_values( $events ) );
            wp_send_json_success();
        }

        // ── Edit personal event ───────────────────────────────────────────────

        public function edit_personal_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid      = get_current_user_id();
            $edit_id  = sanitize_text_field( $_POST['event_id'] ?? '' );
            $title    = sanitize_text_field( $_POST['title']    ?? '' );
            $date     = sanitize_text_field( $_POST['date']     ?? '' );
            $time     = sanitize_text_field( $_POST['time']     ?? '' );
            $note     = sanitize_textarea_field( $_POST['note'] ?? '' );
            $recur    = sanitize_text_field( $_POST['recur']    ?? 'none' );
            $recur_end= sanitize_text_field( $_POST['recur_end']?? '' );
            $edit_mode= sanitize_text_field( $_POST['edit_mode']?? 'this' ); // 'this' or 'all'

            if ( ! $title || ! $date || ! $edit_id ) wp_send_json_error( 'Missing fields' );

            $events = (array) get_user_meta( $uid, 'ivy_cal_my_events', true );

            // Find the event being edited
            $target = null;
            foreach ( $events as $e ) {
                if ( ( $e['id'] ?? '' ) === $edit_id ) { $target = $e; break; }
            }
            if ( ! $target ) wp_send_json_error( 'Event not found' );

            $master_id = $target['master_id'] ?? $edit_id;

            if ( $edit_mode === 'all' && isset( $target['master_id'] ) ) {
                // Delete all occurrences of this recurring event then re-expand
                $events = array_values( array_filter( $events, fn( $e ) => ( $e['master_id'] ?? $e['id'] ) !== $master_id ) );
                $new_events = array();
                $start_ts  = strtotime( $date );
                $end_limit = $recur_end ? min( strtotime( $recur_end ), strtotime( '+2 years', $start_ts ) ) : strtotime( '+2 years', $start_ts );
                $cursor    = $start_ts;
                $count     = 0;
                while ( $cursor <= $end_limit && $count < 500 ) {
                    $new_events[] = array(
                        'id'        => $master_id . '_' . date( 'Ymd', $cursor ),
                        'master_id' => $master_id,
                        'title'     => $title, 'date' => date( 'Y-m-d', $cursor ),
                        'time'      => $time,  'note' => $note,
                        'recur'     => $recur, 'recur_end' => $recur_end,
                    );
                    $count++;
                    switch ( $recur ) {
                        case 'daily':    $cursor = strtotime( '+1 day',   $cursor ); break;
                        case 'weekly':   $cursor = strtotime( '+1 week',  $cursor ); break;
                        case 'biweekly': $cursor = strtotime( '+2 weeks', $cursor ); break;
                        case 'monthly':  $cursor = strtotime( '+1 month', $cursor ); break;
                        case 'yearly':  $cursor = strtotime( '+1 year',  $cursor ); break;
                        default:        $cursor = $end_limit + 1;
                    }
                }
                $events = array_merge( $events, $new_events );
            } else {
                // Edit just this occurrence
                foreach ( $events as &$e ) {
                    if ( ( $e['id'] ?? '' ) === $edit_id ) {
                        $e['title'] = $title; $e['date'] = $date;
                        $e['time']  = $time;  $e['note'] = $note;
                        break;
                    }
                }
                unset( $e );
            }

            update_user_meta( $uid, 'ivy_cal_my_events', array_values( $events ) );
            wp_send_json_success();
        }

        // ── Get event data for edit modal ─────────────────────────────────────

        public function get_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            $uid     = get_current_user_id();
            $type    = sanitize_text_field( $_POST['type']     ?? '' );
            $id      = sanitize_text_field( $_POST['event_id'] ?? '' );

            if ( $type === 'personal' ) {
                $events = (array) get_user_meta( $uid, 'ivy_cal_my_events', true );
                foreach ( $events as $e ) {
                    if ( ( $e['id'] ?? '' ) === $id ) wp_send_json_success( $e );
                }
                wp_send_json_error( 'Not found' );

            } elseif ( $type === 'ucal' ) {
                $cal_id = sanitize_text_field( $_POST['cal_id'] ?? '' );
                if ( ! $cal_id ) wp_send_json_error( 'No calendar' );
                $events = (array) get_user_meta( $uid, 'ivy_cal_events_' . $cal_id, true );
                foreach ( $events as $e ) {
                    if ( is_array( $e ) && ( $e['id'] ?? '' ) === $id ) {
                        $e['cal_id'] = $cal_id;
                        wp_send_json_success( $e );
                    }
                }
                wp_send_json_error( 'Not found' );

            } elseif ( $type === 'office' ) {
                if ( ! $this->can_edit_office() ) wp_send_json_error( 'Not authorized' );
                $post = get_post( intval( $id ) );
                if ( ! $post ) wp_send_json_error( 'Not found' );
                wp_send_json_success( array(
                    'id'    => $post->ID,
                    'title' => $post->post_title,
                    'date'  => get_post_meta( $post->ID, '_ivy_event_start', true ),
                    'note'  => get_post_meta( $post->ID, '_ivy_event_desc', true ),
                    'loc'   => get_post_meta( $post->ID, '_ivy_event_location', true ),
                ) );
            }
            wp_send_json_error( 'Unknown type' );
        }

        // ── Save office calendar event ─────────────────────────────────────────

        public function save_office_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            if ( ! $this->can_edit_office() ) wp_send_json_error( 'Not authorized' );

            $post_id  = intval( $_POST['post_id'] ?? 0 );
            $title    = sanitize_text_field( $_POST['title']   ?? '' );
            $date     = sanitize_text_field( $_POST['date']    ?? '' );
            $time     = sanitize_text_field( $_POST['time']    ?? '' );
            $note     = sanitize_textarea_field( $_POST['note']?? '' );
            $loc      = sanitize_text_field( $_POST['loc']     ?? '' );
            $recur    = sanitize_text_field( $_POST['recur']   ?? 'none' );
            $recur_end= sanitize_text_field( $_POST['recur_end']?? '' );

            if ( ! $title || ! $date ) wp_send_json_error( 'Missing fields' );

            // Build start string
            $start_str = str_replace( '-', '', $date );
            if ( $time ) $start_str .= 'T' . str_replace( ':', '', $time ) . '00';

            if ( $post_id > 0 ) {
                // Update existing
                wp_update_post( array( 'ID' => $post_id, 'post_title' => $title ) );
                update_post_meta( $post_id, '_ivy_event_start', $start_str );
                if ( $note ) update_post_meta( $post_id, '_ivy_event_desc', $note );
                if ( $loc )  update_post_meta( $post_id, '_ivy_event_location', $loc );
                wp_send_json_success( array( 'post_id' => $post_id ) );
            } else {
                // Insert new — expand recurring if needed
                $today_ts = strtotime( 'today' );
                $start_ts = strtotime( $date );
                $end_limit = $recur_end ? min( strtotime( $recur_end ), strtotime( '+2 years', $start_ts ) ) : $start_ts;
                $cursor   = $start_ts;
                $first_id = 0;
                $count    = 0;
                // Shared ID linking every occurrence of this series together, so the
                // admin list can collapse them into a single "next occurrence" row.
                $recur_master = ( $recur !== 'none' ) ? uniqid( 'officeser_', true ) : '';

                while ( $cursor <= $end_limit && $count < 500 ) {
                    if ( $cursor >= $today_ts ) {
                        $cur_str = date( 'Ymd', $cursor ) . ( $time ? 'T' . str_replace( ':', '', $time ) . '00' : '' );
                        $pid = wp_insert_post( array(
                            'post_title'  => $title,
                            'post_type'   => 'ivy_cal_event',
                            'post_status' => 'publish',
                        ));
                        if ( $pid && ! is_wp_error( $pid ) ) {
                            update_post_meta( $pid, '_ivy_event_start', $cur_str );
                            update_post_meta( $pid, '_ivy_feed_id',     0 );
                            update_post_meta( $pid, '_ivy_event_uid',   'office_' . $pid );
                            if ( $recur_master ) update_post_meta( $pid, '_ivy_recur_master', $recur_master );
                            if ( $note ) update_post_meta( $pid, '_ivy_event_desc',     $note );
                            if ( $loc )  update_post_meta( $pid, '_ivy_event_location', $loc );
                            if ( ! $first_id ) $first_id = $pid;
                        }
                    }
                    $count++;
                    if ( $recur === 'none' ) break;
                    switch ( $recur ) {
                        case 'daily':    $cursor = strtotime( '+1 day',   $cursor ); break;
                        case 'weekly':   $cursor = strtotime( '+1 week',  $cursor ); break;
                        case 'biweekly': $cursor = strtotime( '+2 weeks', $cursor ); break;
                        case 'monthly':  $cursor = strtotime( '+1 month', $cursor ); break;
                        case 'yearly':  $cursor = strtotime( '+1 year',  $cursor ); break;
                        default:        break 2;
                    }
                }
                wp_send_json_success( array( 'post_id' => $first_id ) );
            }
        }

        // ── Delete office calendar event ──────────────────────────────────────

        public function delete_office_event() {
            check_ajax_referer( 'ivy_cal_nonce', 'nonce' );
            if ( ! $this->can_edit_office() ) wp_send_json_error( 'Not authorized' );
            $post_id = intval( $_POST['post_id'] ?? 0 );
            if ( ! $post_id ) wp_send_json_error( 'No ID' );
            // This deletes a single occurrence from the front-end calendar's
            // edit modal, not a whole series — opt out of the admin list's
            // cascade-delete-the-series behavior.
            $this->is_cascading = true;
            wp_delete_post( $post_id, true );
            $this->is_cascading = false;
            wp_send_json_success();
        }

        // ── iCal fetcher ──────────────────────────────────────────────────────

        private function fetch_ical_events( $url ) {
            $resp = wp_remote_get( $url, array( 'timeout' => 15, 'sslverify' => false ) );
            if ( is_wp_error( $resp ) ) return array();
            $events   = array();
            $sections = explode( 'BEGIN:VEVENT', wp_remote_retrieve_body( $resp ) );
            array_shift( $sections );

            // Expand events within a generous window so month navigation works
            $window_start = strtotime( '-1 month' );
            $window_end   = strtotime( '+13 months' );

            foreach ( $sections as $section ) {
                preg_match( '/SUMMARY[^:]*:(.*)/', $section, $s );
                preg_match( '/DTSTART[;:]?(?:[^:]*:)?([0-9T]+)/', $section, $d );
                if ( empty( $d[1] ) ) continue;

                $title    = isset( $s[1] ) ? trim( $s[1] ) : 'Event';
                $raw_dt   = trim( $d[1] );
                // Handle both date-only (20250101) and datetime (20250101T090000Z)
                $start_ts = strtotime( $raw_dt );
                $start    = date( 'Ymd', $start_ts ) . ( strlen( $raw_dt ) > 8 ? 'T' . substr( $raw_dt, 9 ) : '' );

                // Parse RRULE if present
                preg_match( '/RRULE:([^\r\n]+)/', $section, $rr );
                preg_match( '/UNTIL=([0-9TZ]+)/', $section, $until_m );
                $rrule_until = ! empty( $until_m[1] ) ? strtotime( $until_m[1] ) : $window_end;

                if ( empty( $rr[1] ) ) {
                    // Non-recurring — add once
                    if ( $start_ts >= $window_start && $start_ts <= $window_end ) {
                        $events[] = array( 'title' => $title, 'start' => $start );
                    }
                    continue;
                }

                // Parse FREQ and INTERVAL
                preg_match( '/FREQ=([A-Z]+)/', $rr[1], $freq_m );
                preg_match( '/INTERVAL=(\d+)/', $rr[1], $int_m );
                $freq     = $freq_m[1] ?? '';
                $interval = max( 1, intval( $int_m[1] ?? 1 ) );

                $limit = min( $rrule_until, $window_end );
                $cursor = $start_ts;

                while ( $cursor <= $limit ) {
                    if ( $cursor >= $window_start ) {
                        $occ_raw = date( 'Ymd', $cursor ) . ( strlen( $raw_dt ) > 8 ? 'T' . substr( $raw_dt, 9 ) : '' );
                        $events[] = array( 'title' => $title, 'start' => $occ_raw );
                    }
                    switch ( $freq ) {
                        case 'DAILY':   $cursor = strtotime( "+{$interval} day",   $cursor ); break;
                        case 'WEEKLY':  $cursor = strtotime( "+{$interval} week",  $cursor ); break;
                        case 'MONTHLY': $cursor = strtotime( "+{$interval} month", $cursor ); break;
                        case 'YEARLY':  $cursor = strtotime( "+{$interval} year",  $cursor ); break;
                        default: $cursor = $limit + 1; // unknown — stop
                    }
                }
            }
            return $events;
        }

        // ── Build events_by_day ───────────────────────────────────────────────

        private function build_events( $user_id, $month, $year, $enabled_feeds ) {
            $month_slug    = $year . str_pad( $month, 2, '0', STR_PAD_LEFT );
            $personal_feeds = (array) get_user_meta( $user_id, 'ivy_cal_personal_feeds', true );
            $my_events      = (array) get_user_meta( $user_id, 'ivy_cal_my_events', true );
            $events_by_day  = array();

            // Admin iCal CPT events
            $query = new WP_Query( array(
                'post_type' => 'ivy_cal_event', 'posts_per_page' => -1,
                'meta_key'  => '_ivy_event_start', 'orderby' => 'meta_value', 'order' => 'ASC',
            ) );
            while ( $query->have_posts() ) {
                $query->the_post();
                $date_str = get_post_meta( get_the_ID(), '_ivy_event_start', true );
                $feed_id  = 'feed-' . get_post_meta( get_the_ID(), '_ivy_feed_id', true );
                if ( strpos( $date_str, $month_slug ) === 0 ) {
                    $day = (int) date( 'j', strtotime( substr( $date_str, 0, 8 ) ) );
                    $loc = get_post_meta( get_the_ID(), '_ivy_event_location', true );
                    $tip = get_the_title() . ( $loc ? ' @ ' . $loc : '' );
                    $events_by_day[ $day ][] = array( 'title' => get_the_title(), 'feed' => $feed_id, 'tooltip' => $tip, 'time' => '', 'post_id' => get_the_ID() );
                }
            }
            wp_reset_postdata();

            // Personal WP-stored events
            foreach ( $my_events as $mev ) {
                if ( empty( $mev['date'] ) ) continue;
                if ( strpos( str_replace( '-', '', $mev['date'] ), $month_slug ) !== 0 ) continue;
                $day = (int) date( 'j', strtotime( $mev['date'] ) );
                $events_by_day[ $day ][] = array(
                    'title'    => $mev['title'],
                    'feed'     => 'my-calendar',
                    'tooltip'  => $mev['title'] . ( $mev['time'] ? ' at ' . $mev['time'] : '' ),
                    'time'     => $mev['time'] ?? '',
                    'event_id' => $mev['id'] ?? '',
                    'deletable'=> true,
                );
            }

            // User-created calendar events
            $raw_ucals2 = get_user_meta( $user_id, 'ivy_cal_user_calendars', true );
            $user_cals2 = ( is_array( $raw_ucals2 ) && ! empty( $raw_ucals2 ) ) ? $raw_ucals2 : array();
            foreach ( $user_cals2 as $ucal ) {
                if ( ! is_array( $ucal ) || empty( $ucal['id'] ) ) continue;
                $cal_id     = $ucal['id'];
                $ucal_color = $ucal['color'] ?? 'ucal-teal';
                $ucal_evs   = get_user_meta( $user_id, 'ivy_cal_events_' . $cal_id, true );
                $ucal_evs   = is_array( $ucal_evs ) ? $ucal_evs : array();
                foreach ( $ucal_evs as $uev ) {
                    if ( ! is_array( $uev ) || empty( $uev['date'] ) ) continue;
                    if ( strpos( str_replace( '-', '', $uev['date'] ), $month_slug ) !== 0 ) continue;
                    $day = (int) date( 'j', strtotime( $uev['date'] ) );
                    $events_by_day[ $day ][] = array(
                        'title'    => $uev['title'],
                        'feed'     => $cal_id,
                        'pill_class'=> $ucal_color,
                        'tooltip'  => $uev['title'] . ( !empty($uev['time']) ? ' at ' . $uev['time'] : '' ) . ( !empty($uev['note']) ? ' — ' . $uev['note'] : '' ),
                        'time'     => $uev['time'] ?? '',
                        'event_id' => $uev['id'] ?? '',
                        'cal_id'   => $cal_id,
                        'deletable'=> true,
                        'master_id'=> $uev['master_id'] ?? null,
                    );
                }
            }

            // Personal iCal feeds
            foreach ( $personal_feeds as $idx => $feed_info ) {
                $purl      = is_array( $feed_info ) ? ( $feed_info['url'] ?? '' ) : $feed_info;
                $feed_key  = 'personal-' . $idx;
                $cache_key = 'ivy_pcal_' . $user_id . '_' . md5( $purl );
                $p_events  = get_transient( $cache_key );
                if ( $p_events === false ) {
                    $p_events = $this->fetch_ical_events( $purl );
                    set_transient( $cache_key, $p_events, HOUR_IN_SECONDS );
                }
                foreach ( $p_events as $ev ) {
                    if ( strpos( $ev['start'], $month_slug ) !== 0 ) continue;
                    $day = (int) date( 'j', strtotime( substr( $ev['start'], 0, 8 ) ) );
                    $events_by_day[ $day ][] = array( 'title' => $ev['title'], 'feed' => $feed_key, 'tooltip' => $ev['title'], 'time' => '' );
                }
            }

            // Fools Events (ivy_event CPT)
            if ( post_type_exists( 'ivy_event' ) ) {
                $fools_q = new WP_Query( array(
                    'post_type'      => 'ivy_event',
                    'posts_per_page' => -1,
                    'post_status'    => 'publish',
                    'meta_query'     => array( array(
                        'key'     => '_event_date',
                        'value'   => sprintf( '%04d-%02d', $year, $month ),
                        'compare' => 'LIKE',
                    ) ),
                ) );
                while ( $fools_q->have_posts() ) {
                    $fools_q->the_post();
                    $fdate = get_post_meta( get_the_ID(), '_event_date', true );
                    if ( empty( $fdate ) ) $fdate = get_post_meta( get_the_ID(), '_event_startdate', true );
                    if ( empty( $fdate ) ) continue;
                    $fdate_clean = str_replace( '-', '', $fdate );
                    if ( strpos( $fdate_clean, $month_slug ) !== 0 ) continue;
                    $day   = (int) date( 'j', strtotime( $fdate ) );
                    $ftime = get_post_meta( get_the_ID(), '_event_time', true );
                    $events_by_day[ $day ][] = array(
                        'title'   => get_the_title(),
                        'feed'    => 'fools-events',
                        'tooltip' => get_the_title() . ( $ftime ? ' at ' . $ftime : '' ),
                        'time'    => $ftime ?: '',
                    );
                }
                wp_reset_postdata();
            }


            
            // Integrations (MRB, Vine)
            $events_by_day = apply_filters( 'ivy_events_by_day', $events_by_day, array( 'month' => $month, 'year' => $year ) );

            return $events_by_day;
        }

        // ── Build feed registry ───────────────────────────────────────────────

        private function build_feeds( $user_id, $user_name ) {
            $admin_urls      = get_option( 'ivy_office_ical_urls' );
            if ( ! is_array( $admin_urls ) ) $admin_urls = [];
            $admin_names_opt = get_option( 'ivy_office_ical_names', [] );

            // Only include personal feeds that have a non-empty URL
            $raw_personal   = (array) get_user_meta( $user_id, 'ivy_cal_personal_feeds', true );
            $personal_feeds = array_values( array_filter( $raw_personal, function( $f ) {
                return is_array( $f ) ? ! empty( $f['url'] ) : ! empty( $f );
            }));

            $extra_labels = apply_filters( 'ivy_extra_feed_labels', array() );

            // ── Build in explicit order so personal calendar is always first ────

            // 1. Personal calendar — always first, never hideable
            $all_feeds['my-calendar'] = array(
                'label'  => $user_name . "'s Calendar",
                'dot'    => 'my-calendar',
                'group'  => 'My Calendars',
                'locked' => true,
            );

            // 2. My Meetings + Open Meetings (MRB feeds) — under My Calendars
            // Open Meetings (mrb-office) is locked on, same as Office Closed —
            // always displayed, not offered as a toggle anywhere in the UI.
            $my_cal_feeds = array( 'mrb-personal', 'mrb-office' );
            foreach ( $extra_labels as $feed_id => $label ) {
                if ( in_array( $feed_id, $my_cal_feeds, true ) ) {
                    $all_feeds[ $feed_id ] = array(
                        'label'          => $label,
                        'dot'            => $feed_id,
                        'group'          => 'My Calendars',
                        'locked'         => ( $feed_id === 'mrb-office' ),
                        'hide_from_menu' => ( $feed_id === 'mrb-office' ),
                    );
                }
            }

            // 3. User-created calendars — under My Calendars
            $raw_user_cals = get_user_meta( $user_id, 'ivy_cal_user_calendars', true );
            $user_cals     = ( is_array( $raw_user_cals ) && ! empty( $raw_user_cals ) ) ? $raw_user_cals : array();
            foreach ( $user_cals as $ucal ) {
                if ( ! is_array( $ucal ) || empty( $ucal['id'] ) ) continue;
                $fid = $ucal['id'];
                $all_feeds[ $fid ] = array(
                    'label'    => $ucal['name'],
                    'dot'      => $ucal['color'],
                    'color'    => $ucal['color'],
                    'group'    => 'My Calendars',
                    'deletable'=> true,
                );
            }
            // 3b. Personal iCal subscriptions — under My Calendars
            foreach ( $personal_feeds as $idx => $feed_info ) {
                $name = is_array( $feed_info ) ? ( $feed_info['name'] ?: 'My Feed ' . ( $idx + 1 ) ) : 'My Feed ' . ( $idx + 1 );
                $all_feeds[ 'personal-' . $idx ] = array( 'label' => $name, 'dot' => 'personal-feed', 'group' => 'My Calendars' );
            }

            // 4. Office calendar — first under Shared Calendars
            $all_feeds['feed-0'] = array( 'label' => 'Office', 'dot' => 'ical-feed', 'group' => 'Shared Calendars' );

            // 4b. Fools Events — under Shared Calendars (only if CPT exists)
            if ( post_type_exists( 'ivy_event' ) ) {
                $all_feeds['fools-events'] = array( 'label' => 'Fools Events', 'dot' => 'fools-events', 'group' => 'Shared Calendars' );
            }


            // 5. Additional admin iCal feeds
            foreach ( $admin_urls as $id => $url ) {
                if ( empty( $url ) || intval( $id ) === 0 ) continue;
                $name = ! empty( $admin_names_opt[ $id ] ) ? $admin_names_opt[ $id ] : 'Office Feed ' . ( $id + 1 );
                $all_feeds[ 'feed-' . $id ] = array( 'label' => $name, 'dot' => 'ical-feed', 'group' => 'Shared Calendars' );
            }

            // 6. All remaining integration feeds (Vine etc.) — under Shared Calendars
            // Office Closed (holidays) is locked on and hidden from the menu
            // entirely — it shouldn't be something people can accidentally
            // hide, or even see as a toggle, in their view of the calendar.
            $locked_feeds = array( 'mrb-holiday' );
            foreach ( $extra_labels as $feed_id => $label ) {
                if ( in_array( $feed_id, $my_cal_feeds, true ) ) continue; // already added above
                $all_feeds[ $feed_id ] = array(
                    'label'          => $label,
                    'dot'            => $feed_id,
                    'group'          => 'Shared Calendars',
                    'locked'         => in_array( $feed_id, $locked_feeds, true ),
                    'hide_from_menu' => in_array( $feed_id, $locked_feeds, true ),
                );
            }

            return $all_feeds;
        }

        // ── Render an event pill ──────────────────────────────────────────────

        private function render_pill( $ev, $enabled_feeds ) {
            $fc      = $ev['feed'];
            $display = $ev['time'] ? $ev['time'] . ' ' . $ev['title'] : $ev['title'];
            $hidden  = ! in_array( $fc, $enabled_feeds, true ) ? ' style="display:none"' : '';
            $del     = ! empty( $ev['deletable'] )
                ? '<span class="ivy-pill-del" data-id="' . esc_attr( $ev['event_id'] ) . '" title="Remove">&times;</span>'
                : '';
            // data-editable: personal events always editable; office events only for managers/finance
            $data = '';
            if ( ! empty( $ev['deletable'] ) ) {
                $is_recurring = isset( $ev['master_id'] ) ? '1' : '0';
                $cal_id_attr  = ! empty( $ev['cal_id'] ) ? ' data-cal-id="' . esc_attr( $ev['cal_id'] ) . '"' : '';
                $ev_type      = ! empty( $ev['cal_id'] ) ? 'ucal' : 'personal';
                $data = ' data-editable="' . $ev_type . '" data-id="' . esc_attr( $ev['event_id'] ) . '" data-recurring="' . $is_recurring . '"' . $cal_id_attr;
            } elseif ( $fc === 'feed-0' && ! empty( $ev['post_id'] ) && $this->can_edit_office() ) {
                $data = ' data-editable="office" data-id="' . esc_attr( $ev['post_id'] ) . '" data-recurring="0"';
            }
            // User calendars use a color class instead of the dynamic feed ID
            $pill_css = ! empty( $ev['pill_class'] ) ? $ev['pill_class'] : $fc;
            return '<div class="ivy-event-pill ' . esc_attr( $pill_css ) . ' ivy-ucal-pill" data-feed="' . esc_attr( $fc ) . '"' . $hidden . $data
                . ' title="' . esc_attr( $ev['tooltip'] ) . '">'
                . esc_html( $display ) . $del . '</div>';
        }

        // ── Main render ───────────────────────────────────────────────────────

        public function render_calendar( $atts ) {
            $user_id   = get_current_user_id();
            $user_name = wp_get_current_user()->display_name;
            $nonce     = wp_create_nonce( 'ivy_cal_nonce' );
            $view      = isset( $_GET['cal_view'] ) && $_GET['cal_view'] === 'week' ? 'week' : 'month';

            $saved_prefs   = get_user_meta( $user_id, 'ivy_cal_enabled_feeds', true );
            $saved_visible = get_user_meta( $user_id, 'ivy_cal_visible_feeds', true );

            $all_feeds     = $this->build_feeds( $user_id, $user_name );
            $all_feed_keys = array_keys( $all_feeds );

            // enabled_feeds = which feeds appear in the sidebar list (controlled by Settings popout)
            // Default to ALL feeds on first visit. Only respect saved value if it was explicitly set.
            if ( $saved_prefs === '' || $saved_prefs === false ) {
                $enabled_feeds = $all_feed_keys;
            } else {
                $enabled_feeds = (array) $saved_prefs;
                // Auto-enable any feed that didn't exist the last time this user's
                // preferences were saved (e.g. a newly added integration like
                // Office Closed / holidays) — otherwise it's silently hidden
                // forever for every existing user instead of defaulting to visible.
                foreach ( $all_feed_keys as $fid ) {
                    if ( ! in_array( $fid, $enabled_feeds, true ) ) $enabled_feeds[] = $fid;
                }
            }
            // my-calendar is always enabled
            if ( ! in_array( 'my-calendar', $enabled_feeds, true ) ) {
                $enabled_feeds[] = 'my-calendar';
            }

            // visible_feeds = which of the enabled feeds are checked in the sidebar (show events)
            // Default to all enabled feeds. Sidebar checkboxes save to this key.
            if ( $saved_visible === '' || $saved_visible === false ) {
                $visible_feeds = $enabled_feeds;
            } else {
                // Only allow feeds that are still enabled
                $visible_feeds = array_values( array_intersect( (array) $saved_visible, $enabled_feeds ) );
                // Same reasoning as $enabled_feeds above: a feed the user has
                // never had the chance to check/uncheck (brand new integration)
                // should default to visible rather than disappear.
                foreach ( $enabled_feeds as $fid ) {
                    if ( ! in_array( $fid, (array) $saved_prefs, true ) && ! in_array( $fid, $visible_feeds, true ) ) {
                        $visible_feeds[] = $fid;
                    }
                }
            }
            if ( ! in_array( 'my-calendar', $visible_feeds, true ) ) {
                $visible_feeds[] = 'my-calendar';
            }
            // Locked feeds (e.g. Office Closed) can never be removed from the
            // sidebar list or unchecked — force them into both arrays regardless
            // of whatever was saved (the checkboxes for these are disabled
            // client-side too, but this is the actual enforcement point).
            foreach ( $all_feeds as $fid => $info ) {
                if ( empty( $info['locked'] ) ) continue;
                if ( ! in_array( $fid, $enabled_feeds, true ) ) $enabled_feeds[] = $fid;
                if ( ! in_array( $fid, $visible_feeds, true ) )  $visible_feeds[]  = $fid;
            }
            // Sidebar feeds — feeds that appear in the sidebar list (enabled by Settings)
            $sidebar_feeds = array();
            foreach ( array( 'My Calendars', 'Shared Calendars' ) as $grp ) {
                foreach ( $all_feeds as $fid => $info ) {
                    if ( $info['group'] === $grp && in_array( $fid, $enabled_feeds, true ) ) {
                        $sidebar_feeds[ $fid ] = $info;
                    }
                }
            }
            // Build groups in fixed order for Settings panel (all feeds)
            $groups = array( 'My Calendars' => array(), 'Shared Calendars' => array() );
            foreach ( $all_feeds as $fid => $info ) {
                $g = $info['group'];
                if ( ! isset( $groups[ $g ] ) ) $groups[ $g ] = array();
                $groups[ $g ][ $fid ] = $info;
            }
            $groups = array_filter( $groups, fn( $g ) => ! empty( $g ) );

            $personal_feeds = (array) get_user_meta( $user_id, 'ivy_cal_personal_feeds', true );

            // Today URL params
            $today_month_url = add_query_arg( array( 'cal_view' => 'month', 'cal_m' => date('m'), 'cal_y' => date('Y') ) );
            $today_week_url  = add_query_arg( array( 'cal_view' => 'week',  'cal_w' => date('Y-m-d') ) );

            // Assign static color palette to local var for use in template
            $ucal_color_palette = self::$ucal_colors;

            // Assign static color palette to local var for use in template

            ob_start();
            echo $this->inline_styles();
            ?>
            <div class="ivy-wrap" id="ivy-cal-wrap">

                <?php // ── Popout overlay + panel ──────────────────────────── ?>
                <div class="ivy-settings-modal-wrap ivy-cal-modal-overlay" id="ivy-popout-overlay">
                <div class="ivy-settings-modal" id="ivy-popout">
                    <div class="ivy-popout-header">
                        <span>Calendar Settings</span>
                        <button class="ivy-popout-close" id="ivy-popout-close" type="button">&times;</button>
                    </div>
                    <div class="ivy-popout-body">
                        <div class="ivy-settings-two-col">

                        <div class="ivy-settings-col-left">

                        <div class="ivy-settings-section">
                            <h4>My Calendars</h4>
                            <p class="ivy-hint">Create up to 4 personal calendars. Each gets its own color.</p>
                            <div id="ivy-ucal-list">
                                <?php
                                $raw_tmpl_cals = get_user_meta( $user_id, 'ivy_cal_user_calendars', true );
                                $user_cals = ( is_array( $raw_tmpl_cals ) && ! empty( $raw_tmpl_cals ) ) ? array_filter( $raw_tmpl_cals, fn($c) => is_array($c) && !empty($c['id']) ) : array();
                                foreach ( $user_cals as $ucal ) : ?>
                                    <div class="ivy-ucal-row" data-cal-id="<?php echo esc_attr( $ucal['id'] ); ?>">
                                        <?php $ucal_dot_color = isset( $ucal_color_palette[ $ucal['color'] ]['dot'] ) ? $ucal_color_palette[ $ucal['color'] ]['dot'] : '#888'; ?>
                                        <span class="ivy-ucal-dot" style="background:<?php echo esc_attr( $ucal_dot_color ); ?>"></span>
                                        <span class="ivy-ucal-name"><?php echo esc_html( $ucal['name'] ); ?></span>
                                        <button type="button" class="ivy-ucal-import" data-cal-id="<?php echo esc_attr( $ucal['id'] ); ?>" title="Import from iCal URL">&#8659; Import</button>
                                        <button type="button" class="ivy-ucal-delete" data-cal-id="<?php echo esc_attr( $ucal['id'] ); ?>" title="Delete calendar">&times;</button>
                                    </div>
                                <?php endforeach; ?>
                                <?php if ( count( $user_cals ) < 4 ) : ?>
                                <div id="ivy-new-cal-form" class="ivy-new-cal-form">
                                    <input type="text" id="ivy-new-cal-name" class="ivy-text-input" placeholder="Calendar name" style="margin-bottom:8px;">
                                    <div class="ivy-color-picker" id="ivy-color-picker">
                                        <?php foreach ( $ucal_color_palette as $color_key => $color_val ) : ?>
                                            <label class="ivy-color-swatch">
                                                <?php $is_default = ( $color_key === 'ucal-teal' ) ? 'checked' : ''; ?>
                                                <input type="radio" name="ivy_ucal_color" value="<?php echo esc_attr( $color_key ); ?>" <?php echo $is_default; ?>>
                                                <span style="background:<?php echo esc_attr( $color_val['dot'] ); ?>"></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <div id="ivy-ucal-import-section">
                                        <p class="ivy-hint" style="margin:6px 0 4px;">Optional: import existing events from a Google Calendar iCal URL</p>
                                        <input type="url" id="ivy-new-cal-ical" class="ivy-text-input" placeholder="https://calendar.google.com/calendar/ical/...">
                                    </div>
                                    <button class="ivy-btn-save" id="ivy-create-ucal" type="button">Create Calendar</button>
                                    <span class="ivy-save-msg" id="ivy-ucal-msg"></span>
                                </div>
                                <?php else : ?>
                                    <p class="ivy-hint">Maximum 4 calendars reached.</p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="ivy-settings-section">
                            <h4>iCal Feed Subscriptions</h4>
                            <p class="ivy-hint">Read-only feeds from Google Calendar, Outlook, etc.</p>
                            <div id="ivy-personal-feeds">
                                <?php
                                $rows = ! empty( $personal_feeds ) ? $personal_feeds : array();
                                if ( empty( $rows ) ) : ?>
                                    <p class="ivy-hint" id="ivy-no-feeds-msg">No feeds yet. Click + Add Feed to subscribe.</p>
                                <?php else : ?>
                                    <?php foreach ( $rows as $feed_info ) :
                                        $furl  = is_array( $feed_info ) ? ( $feed_info['url']  ?? '' ) : $feed_info;
                                        $fname = is_array( $feed_info ) ? ( $feed_info['name'] ?? '' ) : '';
                                    ?>
                                        <div class="ivy-feed-row">
                                            <div class="ivy-feed-inputs">
                                                <input type="text" class="ivy-feed-name" value="<?php echo esc_attr( $fname ); ?>" placeholder="Calendar name">
                                                <input type="url"  class="ivy-feed-url"  value="<?php echo esc_attr( $furl ); ?>"  placeholder="iCal URL (https://...)">
                                            </div>
                                            <button type="button" class="ivy-remove-feed">&times;</button>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <button type="button" class="ivy-btn-add" id="ivy-add-feed">+ Add Feed</button>
                            <br><br>
                            <button class="ivy-btn-save" id="ivy-save-feeds" type="button">Save Feeds</button>
                            <span class="ivy-save-msg" id="ivy-feeds-msg"></span>
                        </div>

                        </div><!-- /col-left -->

                        <div class="ivy-settings-col-right">
                        <div class="ivy-settings-section">
                            <h4>Show / Hide Calendars</h4>
                            <p class="ivy-hint">Unchecked calendars won't appear in the sidebar. Re-check here to restore them.</p>
                            <?php foreach ( $groups as $group_name => $group_feeds ) : ?>
                                <div class="ivy-settings-group">
                                    <div class="ivy-settings-group-label"><?php echo esc_html( $group_name ); ?></div>
                                    <?php foreach ( $group_feeds as $feed_id => $info ) :
                                        if ( ! empty( $info['hide_from_menu'] ) ) continue; // always-on, not offered as an option at all
                                        $checked = in_array( $feed_id, $enabled_feeds, true ) ? 'checked' : '';
                                        $locked  = ! empty( $info['locked'] );
                                    ?>
                                        <label class="ivy-settings-check<?php echo $locked ? ' ivy-locked' : ''; ?>">
                                            <?php if ( $locked ) : ?>
                                                <input type="checkbox" disabled checked>
                                            <?php else : ?>
                                                <input type="checkbox" class="ivy-pref-toggle"
                                                       data-feed="<?php echo esc_attr( $feed_id ); ?>" <?php echo $checked; ?>>
                                            <?php endif; ?>
                                            <span class="ivy-feed-dot <?php echo esc_attr( $info['dot'] ); ?>"></span>
                                            <?php echo esc_html( $info['label'] ); ?>
                                            <?php if ( $locked ) : ?><span class="ivy-locked-badge">always on</span><?php endif; ?>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                            <button class="ivy-btn-save" id="ivy-save-prefs" type="button">Save Preferences</button>
                            <span class="ivy-save-msg" id="ivy-prefs-msg"></span>
                        </div>

                    </div><!-- /col-right -->
                        </div><!-- /two-col -->
                    </div><!-- /popout-body -->
                </div><!-- /settings-modal -->
                </div><!-- /ivy-settings-modal-wrap -->

                <?php // ── Quick-add event modal ───────────────────────────── ?>
                <div class="ivy-event-modal-wrap ivy-cal-modal-overlay" id="ivy-event-modal-wrap">
                <div class="ivy-event-modal" id="ivy-event-modal">
                    <div class="ivy-modal-header">
                        <span id="ivy-modal-date-label"></span>
                        <button class="ivy-popout-close" id="ivy-modal-close" type="button">&times;</button>
                    </div>
                    <?php if ( $this->can_edit_office() ) : ?>
                    <div class="ivy-modal-tabs" id="ivy-modal-tabs" style="display:flex;border-bottom:1px solid #e2e8f0;margin-bottom:12px;">
                        <button type="button" class="ivy-modal-tab active" data-tab="personal" style="flex:1;padding:8px;background:none;border:none;border-bottom:2px solid var(--ivy-action,#0073aa);font-weight:600;cursor:pointer;font-size:.85rem;">My Event</button>
                        <button type="button" class="ivy-modal-tab" data-tab="vine" style="flex:1;padding:8px;background:none;border:none;border-bottom:2px solid transparent;font-weight:600;cursor:pointer;font-size:.85rem;color:#64748b;">Who's Out / Late / Early</button>
                    </div>
                    <?php endif; ?>
                    <div class="ivy-modal-body" id="ivy-modal-tab-personal">
                        <input type="hidden" id="ivy-modal-date">
                        <input type="text" id="ivy-modal-title" class="ivy-text-input" placeholder="Event title *">
                        <div class="ivy-time-row">
                            <div class="ivy-time-group">
                                <label class="ivy-field-label">Start time</label>
                                <div class="ivy-time-selects">
                                    <select id="ivy-modal-hour" class="ivy-time-select">
                                        <option value="">--</option>
                                        <?php for ($h = 1; $h <= 12; $h++) : ?>
                                            <option value="<?php echo $h; ?>"><?php echo $h; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <span class="ivy-time-colon">:</span>
                                    <select id="ivy-modal-min" class="ivy-time-select">
                                        <option value="00">00</option>
                                        <option value="15">15</option>
                                        <option value="30">30</option>
                                        <option value="45">45</option>
                                    </select>
                                    <select id="ivy-modal-ampm" class="ivy-time-select ivy-time-ampm">
                                        <option value="AM">AM</option>
                                        <option value="PM">PM</option>
                                    </select>
                                </div>
                            </div>
                            <label class="ivy-allday-label">
                                <input type="checkbox" id="ivy-modal-allday"> All day
                            </label>
                        </div>
                        <div class="ivy-recur-row">
                            <div class="ivy-recur-group">
                                <label class="ivy-field-label">Repeat</label>
                                <select id="ivy-modal-recur" class="ivy-time-select" style="width:auto;">
                                    <option value="none">Does not repeat</option>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="biweekly">Every 2 weeks</option>
                                    <option value="monthly">Monthly</option>
                                    <option value="yearly">Yearly</option>
                                </select>
                            </div>
                            <div class="ivy-recur-end" id="ivy-recur-end-wrap" style="display:none;">
                                <label class="ivy-field-label">End date</label>
                                <input type="date" id="ivy-modal-recur-end" class="ivy-text-input" style="margin:0;">
                            </div>
                        </div>
                        <textarea id="ivy-modal-note" class="ivy-text-input ivy-modal-textarea" placeholder="Add a note (optional)" rows="2"></textarea>
                        <div class="ivy-modal-actions">
                            <button class="ivy-btn-save" id="ivy-modal-save" type="button">Add Event</button>
                            <button class="ivy-btn-cancel" id="ivy-modal-cancel" type="button">Cancel</button>
                        </div>
                        <span class="ivy-save-msg" id="ivy-modal-msg"></span>
                    </div>
                    <?php if ( $this->can_edit_office() ) : ?>
                    <div class="ivy-modal-body" id="ivy-modal-tab-vine" style="display:none;">
                        <input type="hidden" id="ivy-vine-date">
                        <div style="margin-bottom:10px;">
                            <label class="ivy-field-label">Employee</label>
                            <select id="ivy-vine-user" class="ivy-text-input" style="margin-top:4px;">
                                <option value="">— Select employee —</option>
                            </select>
                        </div>
                        <div style="margin-bottom:10px;">
                            <label class="ivy-field-label">Type</label>
                            <select id="ivy-vine-type" class="ivy-text-input" style="margin-top:4px;">
                                <option value="out">Out all day</option>
                                <option value="late">In late</option>
                                <option value="early">Out early</option>
                                <option value="partday">Part day (time range)</option>
                            </select>
                        </div>
                        <div id="ivy-vine-time-wrap" style="display:none;margin-bottom:10px;">
                            <label class="ivy-field-label" id="ivy-vine-time-label">Time</label>
                            <input type="text" id="ivy-vine-time" class="ivy-text-input" placeholder="e.g. 9:30 AM" style="margin-top:4px;">
                        </div>
                        <div id="ivy-vine-time-end-wrap" style="display:none;margin-bottom:10px;">
                            <label class="ivy-field-label">End time</label>
                            <input type="text" id="ivy-vine-time-end" class="ivy-text-input" placeholder="e.g. 1:00 PM" style="margin-top:4px;">
                        </div>
                        <div class="ivy-modal-actions">
                            <button class="ivy-btn-save" id="ivy-vine-save" type="button">Add to Vine</button>
                            <button class="ivy-btn-cancel" id="ivy-vine-cancel" type="button">Cancel</button>
                        </div>
                        <span class="ivy-save-msg" id="ivy-vine-msg"></span>
                    </div>
                    <?php endif; ?>
                </div>
                </div><!-- /ivy-event-modal-wrap -->

                <?php // ── Edit event modal ──────────────────────────────── ?>
                <div class="ivy-event-modal-wrap ivy-cal-modal-overlay" id="ivy-edit-modal-wrap">
                <div class="ivy-event-modal" id="ivy-edit-modal">
                    <div class="ivy-modal-header">
                        <span id="ivy-edit-modal-label">Edit Event</span>
                        <button class="ivy-popout-close" id="ivy-edit-modal-close" type="button">&times;</button>
                    </div>
                    <div class="ivy-modal-body">
                        <input type="hidden" id="ivy-edit-type">
                        <input type="hidden" id="ivy-edit-id">
                        <input type="hidden" id="ivy-edit-recurring">
                        <input type="text" id="ivy-edit-title" class="ivy-text-input" placeholder="Event title *">
                        <div class="ivy-time-row">
                            <div class="ivy-time-group">
                                <label class="ivy-field-label">Date</label>
                                <input type="date" id="ivy-edit-date" class="ivy-text-input" style="margin:0;">
                            </div>
                            <div class="ivy-time-group">
                                <label class="ivy-field-label">Time (optional)</label>
                                <div class="ivy-time-selects">
                                    <select id="ivy-edit-hour" class="ivy-time-select">
                                        <option value="">--</option>
                                        <?php for ($h = 1; $h <= 12; $h++) : ?>
                                            <option value="<?php echo $h; ?>"><?php echo $h; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <span class="ivy-time-colon">:</span>
                                    <select id="ivy-edit-min" class="ivy-time-select">
                                        <option value="00">00</option><option value="15">15</option>
                                        <option value="30">30</option><option value="45">45</option>
                                    </select>
                                    <select id="ivy-edit-ampm" class="ivy-time-select ivy-time-ampm">
                                        <option value="AM">AM</option><option value="PM">PM</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div id="ivy-edit-recur-section">
                            <div class="ivy-recur-row">
                                <div class="ivy-recur-group">
                                    <label class="ivy-field-label">Repeat</label>
                                    <select id="ivy-edit-recur" class="ivy-time-select" style="width:auto;">
                                        <option value="none">Does not repeat</option>
                                        <option value="daily">Daily</option>
                                        <option value="weekly">Weekly</option>
                                    <option value="biweekly">Every 2 weeks</option>
                                        <option value="monthly">Monthly</option>
                                        <option value="yearly">Yearly</option>
                                    </select>
                                </div>
                                <div class="ivy-recur-end" id="ivy-edit-recur-end-wrap" style="display:none;">
                                    <label class="ivy-field-label">End date</label>
                                    <input type="date" id="ivy-edit-recur-end" class="ivy-text-input" style="margin:0;">
                                </div>
                            </div>
                            <div id="ivy-edit-scope-wrap" style="display:none; margin-bottom:8px;">
                                <label class="ivy-field-label">Edit</label>
                                <label style="font-size:13px; margin-right:12px;">
                                    <input type="radio" name="ivy_edit_scope" value="this" checked> This event only
                                </label>
                                <label style="font-size:13px;">
                                    <input type="radio" name="ivy_edit_scope" value="all"> All events in series
                                </label>
                            </div>
                        </div>
                        <div id="ivy-edit-office-extra" style="display:none;">
                            <input type="text" id="ivy-edit-loc" class="ivy-text-input" placeholder="Location (optional)">
                        </div>
                        <textarea id="ivy-edit-note" class="ivy-text-input ivy-modal-textarea" placeholder="Note (optional)" rows="2"></textarea>
                        <div class="ivy-modal-actions">
                            <button class="ivy-btn-save"   id="ivy-edit-save"   type="button">Save Changes</button>
                            <button class="ivy-btn-danger" id="ivy-edit-delete" type="button">Delete</button>
                            <button class="ivy-btn-cancel" id="ivy-edit-cancel" type="button">Cancel</button>
                        </div>
                        <span class="ivy-save-msg" id="ivy-edit-msg"></span>
                    </div>
                </div>
                </div><!-- /ivy-edit-modal-wrap -->

                <?php // ── Main layout ─────────────────────────────────────── ?>
                <div class="ivy-main-layout">

                    <div class="ivy-sidebar">
                        <?php
                        // Group sidebar feeds for display
                        $sidebar_groups = array( 'My Calendars' => array(), 'Shared Calendars' => array() );
                        foreach ( $sidebar_feeds as $fid => $info ) {
                            $g = $info['group'];
                            if ( ! isset( $sidebar_groups[$g] ) ) $sidebar_groups[$g] = array();
                            $sidebar_groups[$g][$fid] = $info;
                        }
                        $sidebar_groups = array_filter( $sidebar_groups, fn($g) => !empty($g) );
                        ?>

                        <?php if ( ! empty( $sidebar_feeds ) ) : ?>
                            <div class="ivy-sidebar-legend" id="ivy-sidebar-legend">
                                <?php foreach ( $sidebar_groups as $grp_name => $grp_feeds ) : ?>
                                    <div class="ivy-sidebar-group-label"><?php echo esc_html( $grp_name ); ?></div>
                                    <?php foreach ( $grp_feeds as $feed_id => $info ) :
                                        if ( ! empty( $info['hide_from_menu'] ) ) continue; // always-on, not offered as an option at all
                                        $is_visible  = in_array( $feed_id, $visible_feeds, true );
                                        $feed_locked = ! empty( $info['locked'] );
                                    ?>
                                        <label class="ivy-sidebar-label ivy-sidebar-<?php echo esc_attr( $info['dot'] ); ?>">
                                            <?php if ( $feed_locked ) : ?>
                                                <input type="checkbox" checked disabled title="Always shown">
                                            <?php else : ?>
                                                <input type="checkbox" class="ivy-feed-toggle"
                                                       data-feed="<?php echo esc_attr( $feed_id ); ?>"
                                                       <?php echo $is_visible ? 'checked' : ''; ?>>
                                            <?php endif; ?>
                                            <?php echo esc_html( $info['label'] ); ?>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php else : ?>
                            <p class="ivy-hint" id="ivy-sidebar-hint" style="margin-top:6px;">Open Settings to choose which calendars to display.</p>
                        <?php endif; ?>
                        <button class="ivy-settings-toggle" id="ivy-settings-btn" type="button">&#9881; Settings</button>
                    </div>

                    <div class="ivy-calendar-container">

                        <?php // ── Nav bar ─────────────────────────────────── ?>
                        <div class="ivy-cal-nav">
                            <div class="ivy-nav-left">
                                <?php if ( $view === 'month' ) :
                                    $month = isset( $_GET['cal_m'] ) ? intval( $_GET['cal_m'] ) : date( 'm' );
                                    $year  = isset( $_GET['cal_y'] ) ? intval( $_GET['cal_y'] ) : date( 'Y' );
                                ?>
                                    <a class="ivy-nav-arrow" href="<?php echo add_query_arg( [ 'cal_view' => 'month', 'cal_m' => ( $month == 1 ? 12 : $month - 1 ), 'cal_y' => ( $month == 1 ? $year - 1 : $year ) ] ); ?>">&laquo;</a>
                                    <a class="ivy-nav-arrow" href="<?php echo add_query_arg( [ 'cal_view' => 'month', 'cal_m' => ( $month == 12 ? 1 : $month + 1 ), 'cal_y' => ( $month == 12 ? $year + 1 : $year ) ] ); ?>">&raquo;</a>
                                <?php else :
                                    $week_start = isset( $_GET['cal_w'] ) ? sanitize_text_field( $_GET['cal_w'] ) : date( 'Y-m-d', strtotime( 'monday this week' ) );
                                    $ws_ts      = strtotime( $week_start );
                                    $prev_w     = date( 'Y-m-d', $ws_ts - 7 * 86400 );
                                    $next_w     = date( 'Y-m-d', $ws_ts + 7 * 86400 );
                                ?>
                                    <a class="ivy-nav-arrow" href="<?php echo add_query_arg( [ 'cal_view' => 'week', 'cal_w' => $prev_w ] ); ?>">&laquo;</a>
                                    <a class="ivy-nav-arrow" href="<?php echo add_query_arg( [ 'cal_view' => 'week', 'cal_w' => $next_w ] ); ?>">&raquo;</a>
                                <?php endif; ?>
                            </div>

                            <div class="ivy-nav-title">
                                <?php if ( $view === 'month' ) :
                                    echo date( 'F Y', mktime( 0, 0, 0, $month, 1, $year ) );
                                else :
                                    $we_ts = $ws_ts + 6 * 86400;
                                    echo date( 'M j', $ws_ts ) . ' – ' . date( 'M j, Y', $we_ts );
                                endif; ?>
                            </div>

                            <div class="ivy-nav-right">
                                <a class="ivy-btn-today" href="<?php echo esc_url( $view === 'week' ? $today_week_url : $today_month_url ); ?>">Today</a>
                                <a class="ivy-view-btn <?php echo $view === 'month' ? 'active' : ''; ?>"
                                   href="<?php echo add_query_arg( [ 'cal_view' => 'month', 'cal_m' => date('m'), 'cal_y' => date('Y') ] ); ?>">Month</a>
                                <a class="ivy-view-btn <?php echo $view === 'week' ? 'active' : ''; ?>"
                                   href="<?php echo add_query_arg( [ 'cal_view' => 'week', 'cal_w' => date('Y-m-d', strtotime('monday this week')) ] ); ?>">Week</a>
                            </div>
                        </div>

                        <?php // ── Month view ──────────────────────────────── ?>
                        <?php if ( $view === 'month' ) :
                            $events_by_day = $this->build_events( $user_id, $month, $year, $enabled_feeds );
                            $first_day = mktime( 0, 0, 0, $month, 1, $year );
                        ?>
                        <div class="ivy-cal-grid" id="ivy-cal-grid">
                            <?php
                            $days = [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ];
                            foreach ( $days as $d ) echo "<div class='ivy-cal-day-label'>{$d}</div>";
                            for ( $x = 0; $x < date( 'w', $first_day ); $x++ ) echo '<div class="ivy-cal-day empty"></div>';
                            for ( $day = 1; $day <= date( 't', $first_day ); $day++ ) :
                                $date_str = sprintf( '%04d-%02d-%02d', $year, $month, $day );
                                $is_today = ( $date_str === date( 'Y-m-d' ) );
                                echo '<div class="ivy-cal-day' . ( $is_today ? ' today' : '' ) . '" data-date="' . $date_str . '">';
                                echo '<span class="day-number">' . $day . '</span>';
                                if ( isset( $events_by_day[ $day ] ) ) {
                                    usort( $events_by_day[ $day ], fn( $a, $b ) => strcmp( $a['time'], $b['time'] ) );
                                    foreach ( $events_by_day[ $day ] as $ev ) echo $this->render_pill( $ev, $visible_feeds );
                                }
                                echo '</div>';
                            endfor;
                            ?>
                        </div>

                        <?php // ── Week view ────────────────────────────────── ?>
                        <?php else :
                            $week_month = (int) date( 'm', $ws_ts );
                            $week_year  = (int) date( 'Y', $ws_ts );
                            $events_by_day = $this->build_events( $user_id, $week_month, $week_year, $enabled_feeds );
                            // Also fetch next month if week spans two months
                            $we_month = (int) date( 'm', $ws_ts + 6 * 86400 );
                            $we_year  = (int) date( 'Y', $ws_ts + 6 * 86400 );
                            if ( $we_month !== $week_month || $we_year !== $week_year ) {
                                $overflow = $this->build_events( $user_id, $we_month, $we_year, $enabled_feeds );
                                foreach ( $overflow as $d => $evs ) {
                                    $full_date = sprintf( '%04d-%02d-%02d', $we_year, $we_month, $d );
                                    $day_key = (int) date( 'j', strtotime( $full_date ) );
                                    foreach ( $evs as $ev ) $events_by_day[ 'overflow_' . $full_date ][] = $ev;
                                }
                            }
                        ?>
                        <div class="ivy-week-grid" id="ivy-cal-grid">
                            <div class="ivy-week-header-row">
                                <?php for ( $i = 0; $i < 7; $i++ ) :
                                    $day_ts   = $ws_ts + $i * 86400;
                                    $is_today = ( date( 'Y-m-d', $day_ts ) === date( 'Y-m-d' ) );
                                ?>
                                    <div class="ivy-week-col-header <?php echo $is_today ? 'today' : ''; ?>">
                                        <div class="ivy-week-dayname"><?php echo date( 'D', $day_ts ); ?></div>
                                        <div class="ivy-week-daynum <?php echo $is_today ? 'today' : ''; ?>"><?php echo date( 'j', $day_ts ); ?></div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                            <div class="ivy-week-body-row">
                                <?php for ( $i = 0; $i < 7; $i++ ) :
                                    $day_ts   = $ws_ts + $i * 86400;
                                    $day_num  = (int) date( 'j', $day_ts );
                                    $date_str = date( 'Y-m-d', $day_ts );
                                    $is_today = ( $date_str === date( 'Y-m-d' ) );
                                    // Events for this specific date
                                    $day_month = (int) date( 'm', $day_ts );
                                    $day_events = isset( $events_by_day[ $day_num ] ) && $day_month === $week_month
                                        ? $events_by_day[ $day_num ]
                                        : ( $events_by_day[ 'overflow_' . $date_str ] ?? [] );
                                    usort( $day_events, fn( $a, $b ) => strcmp( $a['time'], $b['time'] ) );
                                ?>
                                    <div class="ivy-week-day <?php echo $is_today ? 'today' : ''; ?>" data-date="<?php echo $date_str; ?>">
                                        <?php foreach ( $day_events as $ev ) echo $this->render_pill( $ev, $visible_feeds ); ?>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>

            <script>
            (function() {
                var ajaxUrl       = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
                var nonce         = '<?php echo esc_js( $nonce ); ?>';
                var allFeeds      = <?php echo json_encode( $all_feeds ); ?>;
                var enabled       = <?php echo json_encode( $enabled_feeds ); ?>;
                var visible       = <?php echo json_encode( $visible_feeds ); ?>;
                <?php
                // Pass vine permission + user list via the ivy_cal_js_data filter
                // so class-mrb-integration.php can supply them without editing this file.
                $ivy_cal_js = apply_filters( 'ivy_cal_js_data', array(
                    'canManageVine' => false,
                    'vineUsers'     => array(),
                ) );
                ?>
                var canManageVine = <?php echo $ivy_cal_js['canManageVine'] ? 'true' : 'false'; ?>;
                var vineUsers     = <?php echo json_encode( $ivy_cal_js['vineUsers'] ); ?>;

                // ── Popout ────────────────────────────────────────────────────
                function openPopout()  {
                    document.getElementById('ivy-popout-overlay').classList.add('open');
                    document.body.style.overflow = 'hidden';
                }
                function closePopout() {
                    document.getElementById('ivy-popout-overlay').classList.remove('open');
                    document.body.style.overflow = '';
                }
                document.getElementById('ivy-settings-btn').addEventListener('click', openPopout);
                document.getElementById('ivy-popout-close').addEventListener('click', closePopout);
                document.getElementById('ivy-popout-overlay').addEventListener('click', function(e) {
                    if (e.target === this) closePopout();
                });
                document.getElementById('ivy-popout').addEventListener('click', function(e) {
                    e.stopPropagation();
                });

                // ── Sidebar feed toggles ───────────────────────────────────────
                document.querySelectorAll('.ivy-feed-toggle').forEach(function(cb) {
                    cb.addEventListener('change', function() {
                        var feed = this.getAttribute('data-feed'), show = this.checked;
                        // Sync settings panel twin
                        var twin = document.querySelector('.ivy-pref-toggle[data-feed="' + feed + '"]');
                        if (twin) twin.checked = show;
                        // Show/hide pills
                        document.querySelectorAll('.ivy-event-pill[data-feed="' + feed + '"]').forEach(function(el) {
                            el.style.display = show ? '' : 'none';
                        });
                        // Update visible array
                        if (show) {
                            if (visible.indexOf(feed) === -1) visible.push(feed);
                        } else {
                            visible = visible.filter(function(f) { return f !== feed; });
                        }
                        // Persist to DB
                        var fd = new FormData();
                        fd.append('action', 'ivy_save_cal_visible');
                        fd.append('nonce', nonce);
                        visible.forEach(function(f) { fd.append('visible[]', f); });
                        fetch(ajaxUrl, { method: 'POST', body: fd });
                    });
                });

                // ── Settings panel toggles sync to sidebar ─────────────────────
                document.querySelectorAll('.ivy-pref-toggle').forEach(function(cb) {
                    cb.addEventListener('change', function() {
                        var feed = this.getAttribute('data-feed'), show = this.checked;
                        var twin = document.querySelector('.ivy-feed-toggle[data-feed="' + feed + '"]');
                        if (twin) twin.checked = show;
                        document.querySelectorAll('.ivy-event-pill.' + feed).forEach(function(el) {
                            el.style.display = show ? 'block' : 'none';
                        });
                    });
                });

                // ── Save preferences then refresh sidebar ──────────────────────
                document.getElementById('ivy-save-prefs').addEventListener('click', function() {
                    var newEnabled = [];
                    document.querySelectorAll('.ivy-pref-toggle:checked').forEach(function(cb) {
                        newEnabled.push(cb.getAttribute('data-feed'));
                    });
                    // Hide pills for feeds that were just removed from enabled
                    enabled.forEach(function(fid) {
                        if (newEnabled.indexOf(fid) === -1) {
                            document.querySelectorAll('.ivy-event-pill[data-feed="' + fid + '"]').forEach(function(el) {
                                el.style.display = 'none';
                            });
                        }
                    });
                    var fd = new FormData();
                    fd.append('action', 'ivy_save_cal_prefs');
                    fd.append('nonce', nonce);
                    newEnabled.forEach(function(f) { fd.append('enabled[]', f); });
                    fetch(ajaxUrl, { method: 'POST', body: fd }).then(function() {
                        enabled = newEnabled;
                        // Reset visible to match new enabled (removed feeds can't stay visible)
                        visible = visible.filter(function(f) { return enabled.indexOf(f) !== -1; });
                        rebuildSidebar();
                        closePopout();
                    });
                });

                // Rebuild sidebar legend from current enabled list, grouped
                function rebuildSidebar() {
                    var legend = document.getElementById('ivy-sidebar-legend');
                    var hint   = document.getElementById('ivy-sidebar-hint');
                    var groupOrder = ['My Calendars', 'Shared Calendars'];
                    var grouped = {};
                    groupOrder.forEach(function(g) { grouped[g] = []; });
                    if (enabled.indexOf('my-calendar') !== -1) grouped['My Calendars'].push('my-calendar');
                    for (var fid in allFeeds) {
                        if (fid === 'my-calendar') continue;
                        if (enabled.indexOf(fid) === -1) continue;
                        var g = allFeeds[fid].group || 'Shared Calendars';
                        if (!grouped[g]) grouped[g] = [];
                        grouped[g].push(fid);
                    }
                    var html = '';
                    groupOrder.forEach(function(g) {
                        if (!grouped[g] || grouped[g].length === 0) return;
                        html += '<div class="ivy-sidebar-group-label">' + g + '</div>';
                        grouped[g].forEach(function(fid) {
                            var info = allFeeds[fid];
                            var isVisible = visible.indexOf(fid) !== -1;
                            html += '<label class="ivy-sidebar-label ivy-sidebar-' + info.dot + '">'
                                + '<input type="checkbox" class="ivy-feed-toggle" data-feed="' + fid + '"'
                                + (isVisible ? ' checked' : '') + '>'
                                + info.label + '</label>';
                        });
                    });
                    if (html) {
                        if (!legend) {
                            var newLegend = document.createElement('div');
                            newLegend.className = 'ivy-sidebar-legend';
                            newLegend.id = 'ivy-sidebar-legend';
                            document.querySelector('.ivy-sidebar').appendChild(newLegend);
                            legend = newLegend;
                        }
                        legend.innerHTML = html;
                        if (hint) hint.style.display = 'none';
                        // Re-attach toggle listeners with save-visible behaviour
                        legend.querySelectorAll('.ivy-feed-toggle').forEach(function(cb) {
                            cb.addEventListener('change', function() {
                                var feed = this.getAttribute('data-feed'), show = this.checked;
                                var twin = document.querySelector('.ivy-pref-toggle[data-feed="' + feed + '"]');
                                if (twin) twin.checked = show;
                                document.querySelectorAll('.ivy-event-pill[data-feed="' + feed + '"]').forEach(function(el) {
                                    el.style.display = show ? '' : 'none';
                                });
                                if (show) { if (visible.indexOf(feed) === -1) visible.push(feed); }
                                else { visible = visible.filter(function(f) { return f !== feed; }); }
                                var fd2 = new FormData();
                                fd2.append('action', 'ivy_save_cal_visible');
                                fd2.append('nonce', nonce);
                                visible.forEach(function(f) { fd2.append('visible[]', f); });
                                fetch(ajaxUrl, { method: 'POST', body: fd2 });
                            });
                        });
                    } else if (legend) {
                        legend.innerHTML = '';
                        if (hint) hint.style.display = '';
                    }
                }

                // ── Save personal feeds → close popout, refresh page ───────────
                document.getElementById('ivy-save-feeds').addEventListener('click', function() {
                    var feeds = [], names = [];
                    document.querySelectorAll('.ivy-feed-row').forEach(function(row) {
                        var url  = row.querySelector('.ivy-feed-url').value.trim();
                        var name = row.querySelector('.ivy-feed-name').value.trim();
                        if (url) { feeds.push(url); names.push(name); }
                    });
                    var fd = new FormData();
                    fd.append('action', 'ivy_save_personal_feeds');
                    fd.append('nonce', nonce);
                    feeds.forEach(function(u) { fd.append('feeds[]', u); });
                    names.forEach(function(n) { fd.append('names[]', n); });
                    fetch(ajaxUrl, { method: 'POST', body: fd }).then(function() {
                        closePopout();
                        location.reload();
                    });
                });

                // ── Add/remove personal feed rows ──────────────────────────────
                document.getElementById('ivy-add-feed').addEventListener('click', function() {
                    var noMsg = document.getElementById('ivy-no-feeds-msg');
                    if (noMsg) noMsg.style.display = 'none';
                    var row = document.createElement('div');
                    row.className = 'ivy-feed-row';
                    row.innerHTML = '<div class="ivy-feed-inputs">'
                        + '<input type="text" class="ivy-feed-name" placeholder="Calendar name">'
                        + '<input type="url"  class="ivy-feed-url"  placeholder="iCal URL (https://...)">'
                        + '</div><button type="button" class="ivy-remove-feed">&times;</button>';
                    document.getElementById('ivy-personal-feeds').appendChild(row);
                });
                document.getElementById('ivy-personal-feeds').addEventListener('click', function(e) {
                    if (e.target && e.target.classList.contains('ivy-remove-feed')) {
                        var rows = document.querySelectorAll('.ivy-feed-row');
                        if (rows.length > 1) e.target.parentElement.remove();
                        else {
                            e.target.parentElement.querySelector('.ivy-feed-url').value  = '';
                            e.target.parentElement.querySelector('.ivy-feed-name').value = '';
                        }
                    }
                });

                // ── Click a day to add event ───────────────────────────────────
                document.getElementById('ivy-cal-grid').addEventListener('click', function(e) {
                    // Don't trigger on pill clicks or delete buttons
                    if (e.target.closest('.ivy-event-pill') && !e.target.classList.contains('ivy-pill-del')) return;
                    if (e.target.classList.contains('ivy-pill-del')) return;
                    var cell = e.target.closest('[data-date]');
                    if (!cell) return;
                    openEventModal(cell.getAttribute('data-date'));
                });

                // All-day toggle
                document.getElementById('ivy-modal-allday').addEventListener('change', function() {
                    document.querySelector('.ivy-time-selects').style.opacity = this.checked ? '0.3' : '1';
                    document.querySelector('.ivy-time-selects').style.pointerEvents = this.checked ? 'none' : 'auto';
                });

                // Recurrence — show/hide end date
                document.getElementById('ivy-modal-recur').addEventListener('change', function() {
                    document.getElementById('ivy-recur-end-wrap').style.display = this.value !== 'none' ? 'flex' : 'none';
                });

                function openEventModal(date) {
                    var d = new Date(date + 'T00:00:00');
                    var label = d.toLocaleDateString(undefined, { weekday:'long', month:'long', day:'numeric', year:'numeric' });
                    document.getElementById('ivy-modal-date-label').textContent = label;
                    document.getElementById('ivy-modal-date').value  = date;
                    document.getElementById('ivy-modal-title').value = '';
                    document.getElementById('ivy-modal-note').value  = '';
                    document.getElementById('ivy-modal-hour').value  = '';
                    document.getElementById('ivy-modal-min').value   = '00';
                    document.getElementById('ivy-modal-ampm').value  = 'AM';
                    document.getElementById('ivy-modal-allday').checked = false;
                    document.querySelector('.ivy-time-selects').style.opacity = '1';
                    document.querySelector('.ivy-time-selects').style.pointerEvents = 'auto';
                    document.getElementById('ivy-modal-recur').value = 'none';
                    document.getElementById('ivy-modal-recur-end').value = '';
                    document.getElementById('ivy-recur-end-wrap').style.display = 'none';
                    document.getElementById('ivy-modal-msg').textContent = '';
                    // Populate vine date and user dropdown if visible
                    var vineDate = document.getElementById('ivy-vine-date');
                    if (vineDate) {
                        vineDate.value = date;
                        var sel = document.getElementById('ivy-vine-user');
                        if (sel && sel.options.length <= 1 && canManageVine && vineUsers.length) {
                            vineUsers.forEach(function(u) {
                                var opt = document.createElement('option');
                                opt.value = u.id;
                                opt.textContent = u.name;
                                sel.appendChild(opt);
                            });
                        }
                        // Reset vine fields
                        sel.value = '';
                        document.getElementById('ivy-vine-type').value = 'out';
                        document.getElementById('ivy-vine-time').value = '';
                        document.getElementById('ivy-vine-time-end').value = '';
                        document.getElementById('ivy-vine-time-wrap').style.display = 'none';
                        document.getElementById('ivy-vine-time-end-wrap').style.display = 'none';
                        document.getElementById('ivy-vine-msg').textContent = '';
                    }
                    // Always open on the personal tab
                    ivy_switchModalTab('personal');
                    document.getElementById('ivy-event-modal-wrap').classList.add('open');
                    document.getElementById('ivy-modal-title').focus();
                }

                // ── Modal tab switching ────────────────────────────────────────
                function ivy_switchModalTab(tab) {
                    var tabs = document.querySelectorAll('.ivy-modal-tab');
                    tabs.forEach(function(btn) {
                        var active = btn.getAttribute('data-tab') === tab;
                        btn.classList.toggle('active', active);
                        btn.style.borderBottomColor = active ? 'var(--ivy-action,#0073aa)' : 'transparent';
                        btn.style.color = active ? '' : '#64748b';
                    });
                    var personal = document.getElementById('ivy-modal-tab-personal');
                    var vine     = document.getElementById('ivy-modal-tab-vine');
                    if (personal) personal.style.display = tab === 'personal' ? '' : 'none';
                    if (vine)     vine.style.display     = tab === 'vine'     ? '' : 'none';
                }

                document.querySelectorAll('.ivy-modal-tab').forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        ivy_switchModalTab(this.getAttribute('data-tab'));
                    });
                });

                // ── Vine type → show/hide time fields ─────────────────────────
                var vineTypeEl = document.getElementById('ivy-vine-type');
                if (vineTypeEl) {
                    vineTypeEl.addEventListener('change', function() {
                        var t = this.value;
                        var timeWrap    = document.getElementById('ivy-vine-time-wrap');
                        var timeEndWrap = document.getElementById('ivy-vine-time-end-wrap');
                        var timeLabel   = document.getElementById('ivy-vine-time-label');
                        if (t === 'out') {
                            timeWrap.style.display    = 'none';
                            timeEndWrap.style.display = 'none';
                        } else if (t === 'partday') {
                            timeWrap.style.display    = '';
                            timeEndWrap.style.display = '';
                            if (timeLabel) timeLabel.textContent = 'Start time';
                        } else {
                            timeWrap.style.display    = '';
                            timeEndWrap.style.display = 'none';
                            if (timeLabel) timeLabel.textContent = t === 'late' ? 'Arriving at' : 'Leaving at';
                        }
                    });
                }

                // ── Save vine entry ────────────────────────────────────────────
                var vineSaveBtn = document.getElementById('ivy-vine-save');
                if (vineSaveBtn) {
                    vineSaveBtn.addEventListener('click', function() {
                        var userId  = document.getElementById('ivy-vine-user').value;
                        var type    = document.getElementById('ivy-vine-type').value;
                        var date    = document.getElementById('ivy-vine-date').value;
                        var time    = document.getElementById('ivy-vine-time').value.trim();
                        var timeEnd = document.getElementById('ivy-vine-time-end').value.trim();
                        var msg     = document.getElementById('ivy-vine-msg');

                        if (!userId) { msg.textContent = 'Please select an employee.'; return; }
                        if (type !== 'out' && !time) { msg.textContent = 'Please enter a time.'; return; }
                        if (type === 'partday' && !timeEnd) { msg.textContent = 'Please enter an end time.'; return; }

                        var fd = new FormData();
                        fd.append('action',  'ivy_cal_add_whos_out');
                        fd.append('nonce',   nonce);
                        fd.append('user_id', userId);
                        fd.append('type',    type);
                        fd.append('date',    date);
                        if (time)    fd.append('time',     time);
                        if (timeEnd) fd.append('time_end', timeEnd);

                        vineSaveBtn.disabled = true;
                        fetch(ajaxUrl, { method: 'POST', body: fd })
                            .then(function(r) { return r.json(); })
                            .then(function(data) {
                                vineSaveBtn.disabled = false;
                                if (!data.success) { msg.textContent = data.data || 'Error saving.'; return; }
                                closeEventModal();
                                location.reload();
                            })
                            .catch(function() { vineSaveBtn.disabled = false; msg.textContent = 'Request failed.'; });
                    });
                }

                document.getElementById('ivy-vine-cancel') && document.getElementById('ivy-vine-cancel').addEventListener('click', closeEventModal);
                function closeEventModal() {
                    document.getElementById('ivy-event-modal-wrap').classList.remove('open');
                }
                document.getElementById('ivy-modal-close').addEventListener('click', closeEventModal);
                document.getElementById('ivy-modal-cancel').addEventListener('click', closeEventModal);
                document.getElementById('ivy-event-modal-wrap').addEventListener('click', function(e) {
                    if (e.target === this) closeEventModal();
                });

                // Enter key submits
                document.getElementById('ivy-modal-title').addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') document.getElementById('ivy-modal-save').click();
                });

                // ── Save event from modal ──────────────────────────────────────
                document.getElementById('ivy-modal-save').addEventListener('click', function() {
                    var title  = document.getElementById('ivy-modal-title').value.trim();
                    var date   = document.getElementById('ivy-modal-date').value;
                    var note   = document.getElementById('ivy-modal-note').value.trim();
                    var allday = document.getElementById('ivy-modal-allday').checked;
                    var time   = '';
                    if (!allday) {
                        var h  = document.getElementById('ivy-modal-hour').value;
                        var m  = document.getElementById('ivy-modal-min').value;
                        var ap = document.getElementById('ivy-modal-ampm').value;
                        if (h) time = h + ':' + m + ' ' + ap;
                    }
                    if (!title) { document.getElementById('ivy-modal-msg').textContent = 'Please enter a title.'; return; }
                    var recur    = document.getElementById('ivy-modal-recur').value;
                    var recurEnd = document.getElementById('ivy-modal-recur-end').value;
                    var fd = new FormData();
                    fd.append('action', 'ivy_add_personal_event');
                    fd.append('nonce', nonce);
                    fd.append('title', title);
                    fd.append('date', date);
                    fd.append('time', time);
                    fd.append('note', note);
                    fd.append('recur', recur);
                    fd.append('recur_end', recurEnd);
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!data.success) return;
                            closeEventModal();
                            if (enabled.indexOf('my-calendar') === -1) return;
                            // Inject pill(s) into visible cells
                            data.data.events.forEach(function(ev) {
                                var cell = document.querySelector('[data-date="' + ev.date + '"]');
                                if (!cell) return;
                                var pill = document.createElement('div');
                                pill.className = 'ivy-event-pill my-calendar';
                                pill.title     = ev.title + (ev.time ? ' at ' + ev.time : '') + (ev.note ? ' — ' + ev.note : '');
                                var del = document.createElement('span');
                                del.className = 'ivy-pill-del';
                                del.setAttribute('data-id', ev.id);
                                del.title = 'Remove';
                                del.textContent = '×';
                                pill.textContent = (ev.time ? ev.time + ' ' : '') + ev.title;
                                pill.appendChild(del);
                                cell.appendChild(pill);
                            });
                        });
                });

                // ── Delete personal / user-calendar event pill (×) ─────────────
                document.getElementById('ivy-cal-grid').addEventListener('click', function(e) {
                    if (!e.target.classList.contains('ivy-pill-del')) return;
                    e.stopPropagation();
                    var id    = e.target.getAttribute('data-id');
                    var pillEl = e.target.closest('.ivy-event-pill');
                    var calId = pillEl ? (pillEl.getAttribute('data-cal-id') || '') : '';
                    var fd = new FormData();
                    if (calId) {
                        fd.append('action', 'ivy_delete_ucal_event');
                        fd.append('cal_id', calId);
                    } else {
                        fd.append('action', 'ivy_delete_personal_event');
                    }
                    fd.append('nonce', nonce);
                    fd.append('event_id', id);
                    fetch(ajaxUrl, { method: 'POST', body: fd }).then(function() {
                        e.target.closest('.ivy-event-pill').remove();
                    });
                });

                // ── Edit modal: open on pill click ────────────────────────────
                // (Edit modal logic used to be here twice — both copies bound to the
                //  same buttons, so one click opened/saved twice. Merged into one copy.)
                document.getElementById('ivy-cal-grid').addEventListener('click', function(e) {
                    var pill = e.target.closest('.ivy-event-pill[data-editable]');
                    if (!pill) return;
                    e.stopPropagation();
                    openEditModal(
                        pill.getAttribute('data-editable'),
                        pill.getAttribute('data-id'),
                        pill.getAttribute('data-recurring') === '1',
                        pill.getAttribute('data-cal-id') || ''
                    );
                });

                function openEditModal(type, id, recurring, calId) {
                    var fd = new FormData();
                    fd.append('action', 'ivy_get_event');
                    fd.append('nonce', nonce);
                    fd.append('type', type);
                    fd.append('event_id', id);
                    if (calId) fd.append('cal_id', calId);
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!data.success) return;
                            var ev = data.data;
                            document.getElementById('ivy-edit-type').value  = type;
                            document.getElementById('ivy-edit-id').value    = id;
                            document.getElementById('ivy-edit-recurring').value = recurring ? '1' : '0';
                            document.getElementById('ivy-edit-title').value = ev.title || '';
                            document.getElementById('ivy-edit-date').value  = ev.date  || '';
                            document.getElementById('ivy-edit-note').value  = ev.note  || '';
                            // Time
                            var timeParts = (ev.time || '').match(/(\d+):(\d+)\s*(AM|PM)/i);
                            document.getElementById('ivy-edit-hour').value  = timeParts ? timeParts[1] : '';
                            document.getElementById('ivy-edit-min').value   = timeParts ? timeParts[2] : '00';
                            document.getElementById('ivy-edit-ampm').value  = timeParts ? timeParts[3].toUpperCase() : 'AM';
                            // Recur
                            document.getElementById('ivy-edit-recur').value    = ev.recur    || 'none';
                            document.getElementById('ivy-edit-recur-end').value= ev.recur_end|| '';
                            document.getElementById('ivy-edit-recur-end-wrap').style.display = (ev.recur && ev.recur !== 'none') ? 'flex' : 'none';
                            // Recurring scope
                            document.getElementById('ivy-edit-scope-wrap').style.display = recurring ? 'block' : 'none';
                            document.querySelector('input[name="ivy_edit_scope"][value="this"]').checked = true;
                            // Office extras
                            var officeExtra = document.getElementById('ivy-edit-office-extra');
                            var recurSection = document.getElementById('ivy-edit-recur-section');
                            if (type === 'office') {
                                officeExtra.style.display = 'block';
                                recurSection.style.display = 'none';
                                document.getElementById('ivy-edit-loc').value = ev.loc || '';
                                document.getElementById('ivy-edit-modal-label').textContent = 'Edit Office Event';
                            } else {
                                officeExtra.style.display = 'none';
                                recurSection.style.display = 'block';
                                document.getElementById('ivy-edit-modal-label').textContent = 'Edit Event';
                            }
                            document.getElementById('ivy-edit-modal').setAttribute('data-cal-id', ev.cal_id || calId || '');
                            document.getElementById('ivy-edit-msg').textContent = '';
                            document.getElementById('ivy-edit-modal-wrap').classList.add('open');
                        });
                }

                function closeEditModal() {
                    document.getElementById('ivy-edit-modal-wrap').classList.remove('open');
                }
                document.getElementById('ivy-edit-modal-close').addEventListener('click', closeEditModal);
                document.getElementById('ivy-edit-cancel').addEventListener('click', closeEditModal);
                document.getElementById('ivy-edit-modal-wrap').addEventListener('click', function(e) {
                    if (e.target === this) closeEditModal();
                });
                document.getElementById('ivy-edit-modal').addEventListener('click', function(e) {
                    e.stopPropagation();
                });
                document.getElementById('ivy-edit-recur').addEventListener('change', function() {
                    document.getElementById('ivy-edit-recur-end-wrap').style.display = this.value !== 'none' ? 'flex' : 'none';
                });

                // ── Save edit ──────────────────────────────────────────────────
                document.getElementById('ivy-edit-save').addEventListener('click', function() {
                    var type  = document.getElementById('ivy-edit-type').value;
                    var id    = document.getElementById('ivy-edit-id').value;
                    var title = document.getElementById('ivy-edit-title').value.trim();
                    var date  = document.getElementById('ivy-edit-date').value;
                    var note  = document.getElementById('ivy-edit-note').value.trim();
                    var h     = document.getElementById('ivy-edit-hour').value;
                    var m     = document.getElementById('ivy-edit-min').value;
                    var ap    = document.getElementById('ivy-edit-ampm').value;
                    var time  = h ? (h + ':' + m + ' ' + ap) : '';
                    if (!title) { document.getElementById('ivy-edit-msg').textContent = 'Title required.'; return; }
                    var fd = new FormData();
                    fd.append('nonce', nonce);
                    fd.append('title', title);
                    fd.append('date', date);
                    fd.append('time', time);
                    fd.append('note', note);
                    var editCalId = document.getElementById('ivy-edit-modal').getAttribute('data-cal-id') || '';
                    if (type === 'ucal') {
                        var recur    = document.getElementById('ivy-edit-recur').value;
                        var recurEnd = document.getElementById('ivy-edit-recur-end').value;
                        var scopeEl  = document.querySelector('input[name="ivy_edit_scope"]:checked');
                        var scope    = scopeEl ? scopeEl.value : 'this';
                        fd.append('action',    'ivy_edit_ucal_event');
                        fd.append('cal_id',    editCalId);
                        fd.append('event_id',  id);
                        fd.append('recur',     recur);
                        fd.append('recur_end', recurEnd);
                        fd.append('edit_mode', scope);
                    } else if (type === 'personal') {
                        var recur    = document.getElementById('ivy-edit-recur').value;
                        var recurEnd = document.getElementById('ivy-edit-recur-end').value;
                        var scopeEl  = document.querySelector('input[name="ivy_edit_scope"]:checked');
                        var scope    = scopeEl ? scopeEl.value : 'this';
                        fd.append('action',    'ivy_edit_personal_event');
                        fd.append('event_id',  id);
                        fd.append('recur',     recur);
                        fd.append('recur_end', recurEnd);
                        fd.append('edit_mode', scope);
                    } else {
                        fd.append('action',  'ivy_save_office_event');
                        fd.append('post_id', id);
                        fd.append('loc', document.getElementById('ivy-edit-loc').value.trim());
                    }
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!data.success) { document.getElementById('ivy-edit-msg').textContent = 'Error saving.'; return; }
                            closeEditModal();
                            location.reload();
                        });
                });

                // ── Delete from edit modal ─────────────────────────────────────
                document.getElementById('ivy-edit-delete').addEventListener('click', function() {
                    if (!confirm('Delete this event?')) return;
                    var type = document.getElementById('ivy-edit-type').value;
                    var id   = document.getElementById('ivy-edit-id').value;
                    var fd   = new FormData();
                    fd.append('nonce', nonce);
                    var delCalId = document.getElementById('ivy-edit-modal').getAttribute('data-cal-id') || '';
                    if (type === 'ucal') {
                        fd.append('action',   'ivy_delete_ucal_event');
                        fd.append('cal_id',   delCalId);
                        fd.append('event_id', id);
                    } else if (type === 'personal') {
                        fd.append('action',   'ivy_delete_personal_event');
                        fd.append('event_id', id);
                    } else {
                        fd.append('action',  'ivy_delete_office_event');
                        fd.append('post_id', id);
                    }
                    fetch(ajaxUrl, { method: 'POST', body: fd }).then(function() {
                        closeEditModal();
                        var el = document.querySelector('.ivy-event-pill[data-id="' + id + '"]');
                        if (el) el.remove();
                    });
                });


                // ── User calendar management ───────────────────────────────────

                // Create new calendar
                document.getElementById('ivy-create-ucal').addEventListener('click', function() {
                    var name     = document.getElementById('ivy-new-cal-name').value.trim();
                    var colorEl  = document.querySelector('input[name="ivy_ucal_color"]:checked');
                    var color    = colorEl ? colorEl.value : 'ucal-teal';
                    var icalUrl  = (document.getElementById('ivy-new-cal-ical') || {}).value || '';
                    if (!name) { document.getElementById('ivy-ucal-msg').textContent = 'Name required.'; return; }
                    var fd = new FormData();
                    fd.append('action', 'ivy_create_user_calendar');
                    fd.append('nonce', nonce);
                    fd.append('name', name);
                    fd.append('color', color);
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            if (!data.success) { document.getElementById('ivy-ucal-msg').textContent = data.data || 'Error'; return; }
                            var calId = data.data.id;
                            // If iCal URL provided, import events then reload
                            if (icalUrl.trim()) {
                                var fd2 = new FormData();
                                fd2.append('action', 'ivy_import_ucal_ical');
                                fd2.append('nonce', nonce);
                                fd2.append('cal_id', calId);
                                fd2.append('ical_url', icalUrl.trim());
                                fetch(ajaxUrl, { method: 'POST', body: fd2 })
                                    .then(function(r2) { return r2.json(); })
                                    .then(function(d2) {
                                        var msg = d2.data ? d2.data.imported + ' events imported.' : '';
                                        document.getElementById('ivy-ucal-msg').textContent = 'Created! ' + msg + ' Reloading...';
                                        setTimeout(function() { closePopout(); location.reload(); }, 1200);
                                    });
                            } else {
                                document.getElementById('ivy-ucal-msg').textContent = 'Created! Reloading...';
                                setTimeout(function() { closePopout(); location.reload(); }, 800);
                            }
                        });
                });

                // Delete user calendar
                document.getElementById('ivy-ucal-list') && document.getElementById('ivy-ucal-list').addEventListener('click', function(e) {
                    if (e.target.classList.contains('ivy-ucal-delete')) {
                        var calId = e.target.getAttribute('data-cal-id');
                        if (!confirm('Delete this calendar and all its events?')) return;
                        var fd = new FormData();
                        fd.append('action', 'ivy_delete_user_calendar');
                        fd.append('nonce', nonce);
                        fd.append('cal_id', calId);
                        fetch(ajaxUrl, { method: 'POST', body: fd }).then(function() {
                            closePopout(); location.reload();
                        });
                    }
                    if (e.target.classList.contains('ivy-ucal-import')) {
                        var calId = e.target.getAttribute('data-cal-id');
                        var url   = prompt('Paste Google Calendar iCal URL to import future events:');
                        if (!url) return;
                        var fd = new FormData();
                        fd.append('action', 'ivy_import_ucal_ical');
                        fd.append('nonce', nonce);
                        fd.append('cal_id', calId);
                        fd.append('ical_url', url);
                        fetch(ajaxUrl, { method: 'POST', body: fd })
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                alert( (d.data ? d.data.imported : 0) + ' events imported. Reloading...' );
                                closePopout(); location.reload();
                            });
                    }
                });

                // ── ucal edit modal handling ───────────────────────────────────
                // Extend get_event handler for ucal type — fetch from cal_id
                // ucal pills open edit modal with type=ucal and cal_id attribute
                // (handled in openEditModal — just pass cal_id through data attrs)

            })();
            </script>
            <?php
            return ob_get_clean();
        }
    }
}