<?php
/**
 * Feature: Site Tools
 *
 * General-purpose shortcodes used across the site (not tied to the dashboard
 * or any one feature). Moved out of features/dashboard/ 2026-10-22.
 *
 *   [ivy_search]      — site search box (shortcodes/search.php)
 *   [ivy_toc]         — table of contents for long pages (shortcodes/toc.php)
 *   [secure_content]  — show content only to logged-in users / roles (shortcodes/secure-content.php)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/site-tools/shortcodes/search.php';
require_once IVYWEB_PATH . 'features/site-tools/shortcodes/toc.php';
require_once IVYWEB_PATH . 'features/site-tools/shortcodes/secure-content.php';
