<?php
/**
 * Feature: BambooHR Integrations
 *
 * Load order matters:
 *   1. helpers.php    — shared parsers and utilities used by all shortcodes
 *   2. user-sync      — cron, profile field (no shortcode dependency)
 *   3. shortcodes     — each shortcode file is self-contained
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/bamboo/helpers.php';
require_once IVYWEB_PATH . 'features/bamboo/user-sync/sync.php';
require_once IVYWEB_PATH . 'features/bamboo/user-sync/profile-field.php';
require_once IVYWEB_PATH . 'features/bamboo/shortcodes/whos-out.php';
require_once IVYWEB_PATH . 'features/bamboo/shortcodes/celebrations.php';
require_once IVYWEB_PATH . 'features/bamboo/shortcodes/late-early.php';
require_once IVYWEB_PATH . 'features/bamboo/shortcodes/today-summary.php';
require_once IVYWEB_PATH . 'features/bamboo/shortcodes/pto-request.php';
