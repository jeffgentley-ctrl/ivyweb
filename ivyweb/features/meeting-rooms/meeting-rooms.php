<?php
/**
 * Plugin Name: Ivy Meeting Room Booking
 * Description: A plugin to manage and book Ivy meeting rooms.
 * Version: 6.0.0
 * Author: Ivy Computer
 */

if (!defined('ABSPATH')) exit;

/**
 * Refreshes holidays only if the table exists.
 */
function mrb_refresh_standard_holidays() {
    global $wpdb;
    $table_name_holidays = $wpdb->prefix . 'mrb_holidays';

    if ($wpdb->get_var("SHOW TABLES LIKE '$table_name_holidays'") !== $table_name_holidays) {
        return;
    }

    $current_year = (int)date('Y');
    $years_to_check = [$current_year, $current_year + 1, $current_year + 2];
    
    $standard_holidays = [
        "New Year's Day"   => "-01-01",
        "Memorial Day"     => " last monday of may ",
        "Independence Day" => "-07-04",
        "Labor Day"        => " first monday of september ",
        "Thanksgiving"     => " fourth thursday of november ",
        "Christmas Eve"    => "-12-24",
        "Christmas Day"    => "-12-25"
    ];

    foreach ($years_to_check as $year) {
        foreach ($standard_holidays as $name => $date_string) {
            $date_string = trim($date_string);
            if (strpos($date_string, '-') === 0) {
                $final_date = $year . $date_string;
            } else {
                $final_date = date('Y-m-d', strtotime($date_string . $year));
            }

            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $table_name_holidays WHERE holiday_date = %s", $final_date));
            if (!$exists) {
                $wpdb->insert($table_name_holidays, [
                    'holiday_date' => $final_date,
                    'holiday_name' => $name,
                    'is_standard'  => 1
                ]);
            }
        }
    }
}
add_action('admin_init', 'mrb_refresh_standard_holidays');

/**
 * DATABASE UPDATES
 * Uses dbDelta to add new columns for Virtual Rooms, Open Meetings, and Agendas.
 */
function mrb_create_database_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );

    $table_rooms = $wpdb->prefix . 'mrb_rooms';
    $sql_rooms = "CREATE TABLE $table_rooms (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        name varchar(255) NOT NULL,
        location varchar(255) NOT NULL,
        capacity int(11) DEFAULT 0 NOT NULL,
        room_order int(11) DEFAULT 0 NOT NULL,
        is_virtual tinyint(1) DEFAULT 0 NOT NULL,
        meeting_url varchar(500) DEFAULT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";
    dbDelta( $sql_rooms );

    $table_reservations = $wpdb->prefix . 'mrb_reservations';
    $sql_reservations = "CREATE TABLE $table_reservations (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        room_id bigint(20) NOT NULL,
        virtual_room_id bigint(20) DEFAULT NULL,
        meeting_name varchar(255) NOT NULL,
        agenda text DEFAULT NULL,
        is_open tinyint(1) DEFAULT 0 NOT NULL,
        start_time datetime NOT NULL,
        end_time datetime NOT NULL,
        recurrence varchar(50) DEFAULT 'non-recurring' NOT NULL,
        series_id varchar(50) DEFAULT NULL,
        wp_user_name varchar(255) NOT NULL, 
        PRIMARY KEY  (id),
        KEY series_id (series_id)
    ) $charset_collate;";
    dbDelta( $sql_reservations );
    
    $table_holidays = $wpdb->prefix . 'mrb_holidays';
    $sql_holidays = "CREATE TABLE $table_holidays (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        holiday_date date NOT NULL,
        holiday_name varchar(255) NOT NULL,
        is_standard tinyint(1) DEFAULT 0 NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY holiday_date (holiday_date)
    ) $charset_collate;";
    dbDelta( $sql_holidays );

    $table_attendees = $wpdb->prefix . 'mrb_attendees';
    $sql_attendees = "CREATE TABLE $table_attendees (
        id bigint(20) NOT NULL AUTO_INCREMENT,
        reservation_id bigint(20) NOT NULL,
        user_id bigint(20) DEFAULT NULL,
        role_slug varchar(50) DEFAULT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";
    dbDelta( $sql_attendees );

    $roles = ['administrator', 'editor'];
    foreach ($roles as $role_name) {
        $role = get_role($role_name);
        if ($role && !$role->has_cap(MRB_CAPABILITY)) {
            $role->add_cap(MRB_CAPABILITY);
        }
    }
}
// Activation is handled centrally in ivyweb.php.
// mrb_create_database_tables() is called from there on activation.

function mrb_remove_capability() {
    $roles = ['administrator', 'editor'];
    foreach ($roles as $role_name) {
        $role = get_role($role_name);
        if ($role && $role->has_cap(MRB_CAPABILITY)) {
            $role->remove_cap(MRB_CAPABILITY);
        }
    }
}
// Deactivation is handled centrally in ivyweb.php.

function mrb_enqueue_styles() {
    wp_enqueue_style( 'mrb-style', plugins_url('css/style.css', __FILE__) );
    wp_enqueue_style( 'mrb-weekly-style', plugins_url('css/weekly-view.css', __FILE__) );
    wp_enqueue_style( 'mrb-monthly-style', plugins_url('css/monthly-view.css', __FILE__) );
    wp_enqueue_style( 'mrb-availability-style', plugins_url('css/availability-view.css', __FILE__) );
}
add_action( 'wp_enqueue_scripts', 'mrb_enqueue_styles' );
add_action( 'admin_enqueue_scripts', 'mrb_enqueue_styles' );

function mrb_enqueue_scripts() {
    wp_enqueue_script('mrb-script', plugins_url('js/script.js', __FILE__), ['jquery'], '1.2.1', true);
    $wp_user = is_user_logged_in() ? wp_get_current_user() : null;
    wp_localize_script('mrb-script', 'mrb_ajax', [
        'ajax_url'     => admin_url('admin-ajax.php'),
        'nonce'        => wp_create_nonce('mrb_booking_nonce'),
        'wp_user_name' => $wp_user ? $wp_user->display_name : '',
        // is_admin controls whether edit/delete buttons show for ALL bookings in JS.
        // Uses mrb_current_user_can_edit_booking() from permission-helper.php so it
        // respects the "Restrict editing to booking owner" setting in IvyWeb Settings.
        'is_admin'     => mrb_current_user_can_edit_booking(),
    ]);
}
add_action( 'wp_enqueue_scripts', 'mrb_enqueue_scripts' );
add_action( 'admin_enqueue_scripts', 'mrb_enqueue_scripts' );

add_shortcode('mrb_calendar', 'mrb_display_calendar');
add_shortcode('mrb_dashboard', 'mrb_display_user_dashboard');

function mrb_add_row_meta_links( $links, $file ) {
    if ( strpos( $file, 'meeting-rooms-booking-plugin.php' ) !== false ) {
        $url = site_url('/ivy-meeting-rooms-user-guide/');
        $links['instructions'] = '<a href="' . esc_url($url) . '" target="_blank">Instructions</a>';
    }
    return $links;
}
add_filter( 'plugin_row_meta', 'mrb_add_row_meta_links', 10, 2 );