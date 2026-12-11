<?php
/**
 * Plugin Name: IvyWeb
 * Description: All-in-one intranet platform for Ivy Computer — dashboard, meeting rooms,
 *              calendar, manager notes, bulletin board, newsletter, leaves, fools, signature generator,
 *              calculators, and more.
 * Version:     2.1.1
 * Author:      Ivy Computer
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

define( 'IVYWEB_VERSION', '2.1.1' );
define( 'IVYWEB_PATH',    plugin_dir_path( __FILE__ ) );
define( 'IVYWEB_URL',     plugin_dir_url( __FILE__ ) );

// ---------------------------------------------------------------------------
// Activation error display
// ---------------------------------------------------------------------------

add_action( 'admin_notices', function() {
    $error = get_option( 'ivyweb_last_activation_error' );
    if ( $error ) {
        delete_option( 'ivyweb_last_activation_error' );
        echo '<div class="notice notice-error"><p>'
           . '<strong>IvyWeb — Activation Error:</strong><br>'
           . esc_html( $error['message'] ) . '<br>'
           . 'File: ' . esc_html( $error['file'] ) . '<br>'
           . 'Line: ' . intval( $error['line'] )
           . '</p></div>';
    }
} );

// ---------------------------------------------------------------------------
// Activation hook
// ---------------------------------------------------------------------------

register_activation_hook( __FILE__, function() {

    // Define MRB_CAPABILITY before loading meeting-rooms.php
    if ( ! defined( 'MRB_CAPABILITY' ) ) {
        define( 'MRB_CAPABILITY', 'manage_meeting_rooms' );
    }

    // Load only what activation needs
    require_once IVYWEB_PATH . 'core/roles.php';
    require_once IVYWEB_PATH . 'features/signature-generator/activation.php';
    require_once IVYWEB_PATH . 'features/meeting-rooms/meeting-rooms.php';

    // Roles
    if ( function_exists( 'ivyweb_create_all_roles' ) ) {
        ivyweb_create_all_roles();
    }

    // User Role Editor capabilities — grant the administrator role access
    // to the vendored role/capability editor (mirrors what URE's own
    // activation hook does when it runs as a standalone plugin).
    require_once IVYWEB_PATH . 'vendor/user-role-editor/includes/classes/base-lib.php';
    require_once IVYWEB_PATH . 'vendor/user-role-editor/includes/classes/lib.php';
    require_once IVYWEB_PATH . 'vendor/user-role-editor/includes/classes/own-capabilities.php';
    if ( class_exists( 'URE_Own_Capabilities' ) ) {
        URE_Own_Capabilities::init_caps();
    }

    // WPS Hide Login — vendored 2026-08-31. Its own register_activation_hook()
    // never fires here (see vendor/hide-login/init.php), so we call its
    // activate() explicitly. In this version that just fires the
    // 'wps_hide_login_activate' action; the custom login URL itself works as
    // soon as the feature is loaded, with no activation step required — this
    // call exists for parity with how the plugin behaves standalone.
    require_once IVYWEB_PATH . 'vendor/hide-login/init.php';
    if ( class_exists( '\WPS\WPS_Hide_Login\Plugin' ) ) {
        \WPS\WPS_Hide_Login\Plugin::activate();
    }

    // Font Awesome — vendored 2026-08-31. Its own register_activation_hook()
    // never fires here either, same reason as URE and Hide Login above: that
    // hook only fires for the literal main plugin file WordPress activates.
    // Without this, Font Awesome boots with no options ever initialized and
    // throws a caught "configuration was invalid" ConfigCorruptionException
    // notice on every page load. activate() only fills in defaults when the
    // options are empty — safe to call even if they're already set.
    require_once IVYWEB_PATH . 'vendor/font-awesome/includes/class-fontawesome-activator.php';
    if ( class_exists( '\FortAwesome\FontAwesome_Activator' ) ) {
        \FortAwesome\FontAwesome_Activator::activate();
    }

    // Meeting rooms DB tables
    if ( function_exists( 'mrb_create_database_tables' ) ) {
        mrb_create_database_tables();
    }

    // Signature generator capabilities
    if ( function_exists( 'isg_add_admin_capabilities' ) ) {
        isg_add_admin_capabilities();
    }

    // Newsletter capabilities
    foreach ( [ 'administrator', 'sysadmin' ] as $role_name ) {
        $role = get_role( $role_name );
        if ( $role ) {
            $role->add_cap( 'manage_newsletters' );
            $role->add_cap( 'edit_newsletters' );
        }
    }

    // Manager notes scheduled events
    $tz = new DateTimeZone( wp_timezone_string() );

    if ( ! wp_next_scheduled( 'imn_tuesday_reminder' ) ) {
        $dt = new DateTime( 'next tuesday 9:00am', $tz );
        wp_schedule_event( $dt->getTimestamp(), 'weekly', 'imn_tuesday_reminder' );
    }
    if ( ! wp_next_scheduled( 'imn_wednesday_publish' ) ) {
        $dt = new DateTime( 'next wednesday 7:00am', $tz );
        wp_schedule_event( $dt->getTimestamp(), 'weekly', 'imn_wednesday_publish' );
    }
    if ( ! wp_next_scheduled( 'imn_wednesday_archive' ) ) {
        $dt = new DateTime( 'next wednesday 7:05am', $tz );
        wp_schedule_event( $dt->getTimestamp(), 'weekly', 'imn_wednesday_archive' );
    }

    // Meeting room booking reminders — runs every 5 minutes, checking for
    // reservations starting in about an hour (see features/meeting-rooms/reminders.php).
    if ( ! wp_next_scheduled( 'mrb_send_reminders' ) ) {
        wp_schedule_event( time(), 'mrb_five_minutes', 'mrb_send_reminders' );
    }

    flush_rewrite_rules();
} );

// ---------------------------------------------------------------------------
// Deactivation hook
// ---------------------------------------------------------------------------

register_deactivation_hook( __FILE__, function() {
    if ( function_exists( 'mrb_remove_capability' ) ) {
        mrb_remove_capability();
    }
    wp_clear_scheduled_hook( 'imn_tuesday_reminder' );
    wp_clear_scheduled_hook( 'imn_wednesday_publish' );
    wp_clear_scheduled_hook( 'imn_wednesday_archive' );
    wp_clear_scheduled_hook( 'mrb_send_reminders' );
    flush_rewrite_rules();
} );

// ---------------------------------------------------------------------------
// Boot
// ---------------------------------------------------------------------------

require_once IVYWEB_PATH . 'core/loader.php';
