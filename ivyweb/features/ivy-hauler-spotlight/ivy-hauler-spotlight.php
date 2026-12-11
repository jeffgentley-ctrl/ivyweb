<?php
/*
 * Plugin Name: Ivy Hauler Spotlight
 * Plugin URI:  https://ivyhauler.com
 * Description: Rotating customer spotlight with configurable duration, WYSIWYG form builder, view tracking, reactions, and leaderboard.
 * Version:     2.3.0
 * Author:      Ivy Hauler
 * Author URI:  https://ivyhauler.com
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: ivy-hauler-spotlight
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'IVY_HAULER_FILE', __FILE__ );
define( 'IVY_HAULER_PATH', plugin_dir_path( __FILE__ ) );
define( 'IVY_HAULER_URL',  plugin_dir_url( __FILE__ ) );

/**
 * Returns the default feature flags (all on).
 * Keys: engagement, leaderboard, mini_card
 */
function ivy_hauler_default_features() {
    return array(
        'engagement'  => 1,
        'leaderboard' => 1,
        'mini_card'   => 1,
    );
}

/**
 * Check if a named feature is enabled.
 * Reads from the ivy_hauler_features option, falls back to defaults (all on).
 *
 * @param string $feature  One of: engagement, leaderboard, mini_card
 * @return bool
 */
function ivy_hauler_feature_enabled( $feature ) {
    $features = get_option( 'ivy_hauler_features', ivy_hauler_default_features() );
    // If option doesn't exist yet, default everything to ON
    if ( ! is_array( $features ) ) {
        return true;
    }
    // A key not present in the saved option also defaults to ON
    return ! isset( $features[ $feature ] ) || ! empty( $features[ $feature ] );
}

/**
 * Default card appearance (CSS custom properties).
 */
function ivy_hauler_default_styles() {
    return array(
        'logo_max_width' => 120,
        'name_font_size' => 26,
        'accent'         => '#2271b1',
        'card_bg'        => '#ffffff',
        'radius'         => 10,
        'label_color'    => '#555555',
    );
}

/**
 * Core fields are now hard-coded in class-meta-fields.php.
 * This function returns an empty array so the form builder
 * starts blank — admins add custom extra fields there.
 */
function ivy_hauler_default_fields() {
    return array();
}

require_once IVY_HAULER_PATH . 'includes/class-cpt-registration.php';
require_once IVY_HAULER_PATH . 'includes/class-rotation.php';
require_once IVY_HAULER_PATH . 'includes/class-engagement.php';
require_once IVY_HAULER_PATH . 'includes/class-meta-fields.php';
require_once IVY_HAULER_PATH . 'includes/class-display-logic.php';
require_once IVY_HAULER_PATH . 'includes/class-settings.php';

// Create the views table on activation (also runs on re-activation / update)
register_activation_hook( __FILE__, 'ivy_hauler_activate' );
function ivy_hauler_activate() {
    Ivy_Hauler_Engagement::create_table();
    // Seed default fields on first activation only
    if ( ! get_option( 'ivy_hauler_fields' ) ) {
        update_option( 'ivy_hauler_fields', ivy_hauler_default_fields() );
    }
    // Make sure the 'hauler' post type's rewrite rules exist immediately,
    // otherwise single hauler URLs 404 until permalinks are re-saved.
    $cpt = new Ivy_Hauler_CPT();
    $cpt->register();
    flush_rewrite_rules();
}

// Safety net: create table if it's missing (e.g. after a database restore)
add_action( 'plugins_loaded', function () {
    if ( get_option( Ivy_Hauler_Engagement::DB_VERSION_KEY ) !== Ivy_Hauler_Engagement::DB_VERSION ) {
        Ivy_Hauler_Engagement::create_table();
    }
} );

// Safety net: flush rewrite rules once whenever the registered 'hauler' CPT
// rewrite rules are out of sync (e.g. plugin files updated directly without
// a deactivate/reactivate cycle, so single hauler permalinks 404 as
// /index.php/hauler/{slug}/ until this runs).
define( 'IVY_HAULER_REWRITE_VERSION', '1' );
add_action( 'init', function () {
    if ( get_option( 'ivy_hauler_rewrite_version' ) !== IVY_HAULER_REWRITE_VERSION ) {
        update_option( 'ivy_hauler_rewrite_version', IVY_HAULER_REWRITE_VERSION );
        add_action( 'wp_loaded', 'flush_rewrite_rules' );
    }
}, 20 );

// One-time cleanup: the weekly quiz feature (questions, scores table, and
// the quiz/quiz_leaderboard feature flags) has been removed as of 2.3.0.
// This drops its table and saved question data so nothing orphaned is left
// behind. Runs once per site, tracked the same way as the rewrite-flush
// safety net above.
define( 'IVY_HAULER_QUIZ_REMOVED_VERSION', '1' );
add_action( 'init', function () {
    if ( get_option( 'ivy_hauler_quiz_removed' ) === IVY_HAULER_QUIZ_REMOVED_VERSION ) {
        return;
    }
    global $wpdb;
    $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hauler_quiz_scores" );
    delete_post_meta_by_key( 'ivy_hauler_quiz' );
    delete_option( 'ivy_hauler_quiz_db_version' );
    update_option( 'ivy_hauler_quiz_removed', IVY_HAULER_QUIZ_REMOVED_VERSION );
}, 5 );

new Ivy_Hauler_CPT();
new Ivy_Hauler_Rotation();
new Ivy_Hauler_Engagement();
new Ivy_Hauler_Meta_Fields();
new Ivy_Hauler_Display();
new Ivy_Hauler_Settings();
