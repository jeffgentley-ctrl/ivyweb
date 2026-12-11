<?php
/**
 * Feature: Customer Experience Hero
 *
 * Daily "Customer Experience Hero" shout-outs tied to the Customer Service
 * committee's tenets — nomination form, daily dashboard card, Hero Board,
 * per-tenet reactions and submission emails.
 *
 *   [ivy_cx_hero]        — daily hero card (also a built-in Dashboard Builder card, "CX Hero")
 *   [ivy_cx_hero_board]  — Hero Board gallery, filterable by tenet
 *
 * Admin: Employee Engagement → CX Heroes / CX Hero Settings.
 *
 * Folded in 2026-10-24 from the standalone "Ivy Customer Experience Hero"
 * plugin (v1.0.0). The code under includes/ and assets/ is unchanged; only
 * the bootstrap below replaced the plugin's main file. Post type (cx_hero),
 * post meta and options (cxh_*) are the same, so existing heroes, tenets
 * and settings carry over. Deactivate the standalone plugin before
 * activating this version of IvyWeb.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// The standalone plugin is still active (it loads before IvyWeb, so its
// constant is already defined) — let it keep running and skip this copy so
// the same functions aren't declared twice.
if ( defined( 'CXH_VERSION' ) ) {
    add_action( 'admin_notices', function () {
        if ( ! current_user_can( 'activate_plugins' ) ) return;
        echo '<div class="notice notice-warning"><p><strong>IvyWeb:</strong> Customer Experience Hero is now built into IvyWeb. '
           . 'Deactivate and delete the separate "Ivy Customer Experience Hero" plugin — your heroes and settings stay.</p></div>';
    } );
    return;
}

define( 'CXH_VERSION', '1.1.1' );
define( 'CXH_PATH', IVYWEB_PATH . 'features/cx-hero/' );
define( 'CXH_URL',  IVYWEB_URL  . 'features/cx-hero/' );

require_once CXH_PATH . 'includes/data.php';
require_once CXH_PATH . 'includes/render.php';
require_once CXH_PATH . 'includes/shortcodes.php';
require_once CXH_PATH . 'includes/ajax.php';
require_once CXH_PATH . 'includes/admin.php';

// Default settings — what the standalone plugin did on activation. Every
// call is a no-op when the option already exists (it does on any site that
// ran the standalone plugin), so this only fills in a fresh install.
add_action( 'admin_init', function () {
    if ( get_option( 'cxh_tenets', null ) === null ) {
        cxh_save_tenets( cxh_default_tenets() );
    }
    add_option( 'cxh_board_url', home_url( '/hero-board/' ) );
    add_option( 'cxh_email_enabled', '0' );
    add_option( 'cxh_email_to', get_option( 'admin_email' ) );
} );

// ---------------------------------------------------------------------------
// One-time: swap the Dashboard Builder "custom widget" that used to show
// [ivy_cx_hero] for the built-in "CX Hero" card (key: cx_hero), keeping its
// spot in the live and draft layouts and any color it was given.
// ---------------------------------------------------------------------------
add_action( 'admin_init', function () {
    if ( get_option( 'ivy_cxh_dashboard_migrated' ) ) return;

    $custom = json_decode( (string) get_option( 'ivy_dashboard_custom_widgets', '' ), true );
    if ( ! is_array( $custom ) ) $custom = [];

    $old_keys = [];
    foreach ( $custom as $key => $w ) {
        $sc = trim( (string) ( $w['shortcode'] ?? '' ), "[] \t" );
        if ( preg_match( '/^ivy_cx_hero(\s|$)/', $sc ) ) {
            $old_keys[] = preg_replace( '/[^a-z0-9_]/', '', strtolower( $key ) );
            $color      = sanitize_hex_color( $w['color'] ?? '' );
            unset( $custom[ $key ] );
        }
    }

    if ( $old_keys ) {
        update_option( 'ivy_dashboard_custom_widgets', $custom ? wp_json_encode( $custom ) : '' );

        foreach ( [ 'ivy_dashboard_layout', 'ivy_dashboard_layout_draft' ] as $opt ) {
            $layout = json_decode( (string) get_option( $opt, '' ), true );
            if ( ! is_array( $layout ) ) continue;
            foreach ( $layout as $zone => $keys ) {
                if ( ! is_array( $keys ) ) continue;
                $new = [];
                foreach ( $keys as $k ) {
                    $k = in_array( $k, $old_keys, true ) ? 'cx_hero' : $k;
                    if ( ! in_array( $k, $new, true ) ) $new[] = $k;
                }
                $layout[ $zone ] = $new;
            }
            update_option( $opt, wp_json_encode( $layout ) );
        }

        foreach ( [ 'ivyweb_dashboard_colors', 'ivyweb_dashboard_bg_colors' ] as $opt ) {
            $map = get_option( $opt, [] );
            if ( ! is_array( $map ) ) continue;
            foreach ( $old_keys as $ok ) {
                if ( isset( $map[ $ok ] ) ) {
                    if ( empty( $map['cx_hero'] ) ) $map['cx_hero'] = $map[ $ok ];
                    unset( $map[ $ok ] );
                }
            }
            if ( $opt === 'ivyweb_dashboard_colors' && empty( $map['cx_hero'] ) && ! empty( $color ) ) {
                $map['cx_hero'] = $color;
            }
            update_option( $opt, $map );
        }
    }

    update_option( 'ivy_cxh_dashboard_migrated', 1 );
} );