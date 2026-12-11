<?php
/**
 * Feature: Trash Flow Quote Builder
 *
 * Build Trash Flow customer quotes (Full Price or SaaS) using the Hauler
 * Portal pricing logic. Admin screens (Office → TF Quotes, New Quote, Quote
 * Settings) plus the [tf_quote_builder] shortcode, saved quote history and
 * PDF download. See README.txt for the pricing rules.
 *
 * Folded in 2026-10-24 from the standalone "Trash Flow Quote Builder"
 * plugin (v1.2.3). The code under includes/, admin/ and assets/ is unchanged
 * apart from the admin menu now sitting under Office (admin/admin.php);
 * this file replaces the plugin's main file. Post type, options
 * (tfqb_settings) and the tfqb_build_quotes capability are the same, so
 * saved quotes and settings carry over. Deactivate the standalone plugin
 * before activating this version of IvyWeb.
 *
 * Needs PHP 8.0+ (str_starts_with, typed signatures).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// The standalone plugin loads AFTER IvyWeb (plugins load alphabetically),
// so wait until every plugin has loaded before deciding which copy runs.
// If the standalone one is still active it keeps running and this copy
// stays out of the way, instead of both declaring the same functions.
add_action( 'plugins_loaded', 'ivy_tfqb_boot', 0 );

function ivy_tfqb_boot() {
    if ( defined( 'TFQB_VERSION' ) ) {
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) return;
            echo '<div class="notice notice-warning"><p><strong>IvyWeb:</strong> the Trash Flow Quote Builder is now built into IvyWeb. '
               . 'Deactivate and delete the separate "Trash Flow Quote Builder" plugin — your saved quotes and settings stay.</p></div>';
        } );
        return;
    }

    define( 'TFQB_VERSION', '1.8.1' );
    define( 'TFQB_FILE', __FILE__ );
    define( 'TFQB_DIR', IVYWEB_PATH . 'features/quote-builder/' );
    define( 'TFQB_URL', IVYWEB_URL  . 'features/quote-builder/' );

    require_once TFQB_DIR . 'includes/functions.php';
    require_once TFQB_DIR . 'includes/quote-engine.php';
    require_once TFQB_DIR . 'includes/quote-settings.php';
    require_once TFQB_DIR . 'includes/quote-html.php';
    require_once TFQB_DIR . 'includes/quote-pdf.php';
    require_once TFQB_DIR . 'includes/quote-store.php';
    require_once TFQB_DIR . 'includes/builder-form.php';
    require_once TFQB_DIR . 'includes/quote-email.php';
    require_once TFQB_DIR . 'includes/deal.php';
    require_once TFQB_DIR . 'includes/shortcode.php';
    require_once TFQB_DIR . 'includes/package-content.php';
    require_once TFQB_DIR . 'includes/package-rules.php';
    require_once TFQB_DIR . 'includes/package-html.php';

    if ( is_admin() ) {
        require_once TFQB_DIR . 'admin/admin.php';
        require_once TFQB_DIR . 'includes/package-settings.php';
    }

    // Default settings — what the standalone plugin did on activation.
    // A no-op on any site that already has them.
    add_action( 'admin_init', function () {
        if ( get_option( 'tfqb_settings' ) === false ) {
            add_option( 'tfqb_settings', [ 'validity_days' => 90, 'logo_id' => 0 ], '', false );
        }
    } );
}