<?php
/**
 * Feature: Landing Pages
 */
if (!defined('ABSPATH')) exit;
require_once IVYWEB_PATH . 'features/landing-pages/taxonomy-ui.php';
require_once IVYWEB_PATH . 'features/landing-pages/shortcodes/dynamic-content.php';
require_once IVYWEB_PATH . 'features/landing-pages/shortcodes/group-reorder.php';
require_once IVYWEB_PATH . 'features/landing-pages/shortcodes/reorder.php';
require_once IVYWEB_PATH . 'features/landing-pages/shortcodes/mission.php';

// Site-wide: landing-cards.css has generic rules (e.g. .card) that pages may rely on,
// so it loads on every page rather than only where the shortcode is used.
add_action('wp_enqueue_scripts', function() {
    wp_enqueue_style('ivyweb-landing-cards', IVYWEB_URL . 'features/landing-pages/assets/landing-cards.css', [], IVYWEB_VERSION);
}, 20);
