<?php
/**
 * Feature: Sales Goals PDF Manager
 *
 * Load order:
 *   1. admin.php      — menu, upload handler, admin_init actions, admin page UI,
 *                       template_redirect for frontend upload
 *   2. shortcodes/    — [ivy_sales_goals], [ivy_goals_upload]
 *
 * Note: The 'finance' role capability grant (upload_goals_pdf) is handled
 * centrally in the plugin activation hook in ivyweb.php.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/sales-goals/admin.php';
require_once IVYWEB_PATH . 'features/sales-goals/shortcodes/sales-goals.php';
require_once IVYWEB_PATH . 'features/sales-goals/shortcodes/goals-upload.php';

// Site-wide: sales-goals.css has generic rules (e.g. .card) that pages may rely on,
// so it loads on every page rather than only where the shortcode is used.
add_action('wp_enqueue_scripts', function() {
    wp_enqueue_style('ivyweb-sales', IVYWEB_URL . 'features/sales-goals/assets/sales-goals.css', [], IVYWEB_VERSION);
}, 20);
