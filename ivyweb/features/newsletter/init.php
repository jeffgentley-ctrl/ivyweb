<?php
/**
 * Feature: Newsletter Manager
 *
 * Load order:
 *   1. caps.php    — constants, capability management, CPT registration
 *   2. admin.php   — block editor assets, save_post hook, column filters, customizer, wp_head styles
 *   3. ajax.php    — wp_ajax_set_nl_current
 *   4. patterns.php — starter block patterns scoped to the newsletter CPT
 *   5. shortcodes/ — [ivy_current_newsletter]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/newsletter/caps.php';
require_once IVYWEB_PATH . 'features/newsletter/admin.php';
require_once IVYWEB_PATH . 'features/newsletter/ajax.php';
require_once IVYWEB_PATH . 'features/newsletter/patterns.php';
require_once IVYWEB_PATH . 'features/newsletter/shortcodes/current-newsletter.php';
