<?php
/**
 * Feature: E-Sign (BoldSign)
 *
 * Send documents for signature through BoldSign, plus the quote → purchase
 * agreement flow:
 *   1. Sales saves a quote in the quote builder and emails it as usual.
 *   2. When the customer says yes, sales clicks "Mark accepted" on the quote.
 *   3. IvyWeb builds a purchase agreement (the quote, the agreement terms and
 *      the EFT payment form) with BoldSign text tags already in place, and
 *      lists it under E-Sign → Agreements.
 *   4. The admin team opens it, saves it as a PDF, uploads it to BoldSign's
 *      web app, clicks Convert (the boxes appear by themselves) and sends it.
 *
 * Folded in 2026-12-08 from the standalone "Ivy E-Sign (BoldSign)" plugin
 * (v1.1.0). The code under includes/, views/, admin/, assets/ and vendor/ is
 * the plugin's, with the Agreements screen added. Table (wp_ivy_esign_sends),
 * options (ivy_esign_settings) and capabilities are the same, so history and
 * settings carry over. Deactivate and delete the standalone plugin once this
 * version of IvyWeb is live.
 *
 * Needs PHP 8.0+ with cURL (cURL only for the API-based screens).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// The standalone plugin (ivy-esign) loads BEFORE IvyWeb (plugins load
// alphabetically), so wait until every plugin has loaded, then step aside
// if it's still active instead of declaring the same functions twice.
add_action( 'plugins_loaded', 'ivy_esign_feature_boot', 0 );

function ivy_esign_feature_boot() {
    if ( defined( 'IVY_ESIGN_VERSION' ) ) {
        add_action( 'admin_notices', function () {
            if ( ! current_user_can( 'activate_plugins' ) ) return;
            echo '<div class="notice notice-warning"><p><strong>IvyWeb:</strong> E-Sign is now built into IvyWeb. '
               . 'Deactivate and delete the separate "Ivy E-Sign (BoldSign)" plugin — your history and settings stay. '
               . 'The new Agreements screen appears once it\'s gone.</p></div>';
        } );
        return;
    }

    define( 'IVY_ESIGN_VERSION', '1.2.0' );
    define( 'IVY_ESIGN_DIR', IVYWEB_PATH . 'features/esign/' );
    define( 'IVY_ESIGN_URL', IVYWEB_URL . 'features/esign/' );

    require_once IVY_ESIGN_DIR . 'includes/api.php';
    require_once IVY_ESIGN_DIR . 'includes/store.php';
    require_once IVY_ESIGN_DIR . 'includes/sweep.php';
    require_once IVY_ESIGN_DIR . 'includes/holdlist.php';
    require_once IVY_ESIGN_DIR . 'includes/eft.php';
    require_once IVY_ESIGN_DIR . 'includes/agreement.php';
    require_once IVY_ESIGN_DIR . 'includes/ui.php';
    require_once IVY_ESIGN_DIR . 'includes/frontend.php';
    require_once IVY_ESIGN_DIR . 'views/agreements.php';
    require_once IVY_ESIGN_DIR . 'views/eft.php';
    require_once IVY_ESIGN_DIR . 'views/send.php';
    require_once IVY_ESIGN_DIR . 'views/history.php';
    require_once IVY_ESIGN_DIR . 'views/templates.php';
    require_once IVY_ESIGN_DIR . 'views/settings.php';

    if ( is_admin() ) {
        require_once IVY_ESIGN_DIR . 'admin/menu.php';
    }
}
