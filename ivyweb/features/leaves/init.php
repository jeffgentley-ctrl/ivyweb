<?php
/**
 * Feature: Ivy Leaves
 *
 * Load order:
 *   0. recipients.php — leaf recipients (WP users), picker, auto-match + Leaf Recipients admin page
 *   1. admin.php      — hub menu, settings, column filters
 *   2. ajax.php       — quick approve AJAX + admin_post form handler
 *   3. shortcodes/    — [ivy_leaf_actions], [ivy_leaf_daily], [ivy_leaf_gallery],
 *                       [ivy_leaf] (leaf.php, moved from features/dashboard/ 2026-10-22)
 *
 * Note: The ivy_leaf CPT is registered in core/post-types.php.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/leaves/recipients.php';
require_once IVYWEB_PATH . 'features/leaves/admin.php';
require_once IVYWEB_PATH . 'features/leaves/ajax.php';
require_once IVYWEB_PATH . 'features/leaves/shortcodes/leaf-actions.php';
require_once IVYWEB_PATH . 'features/leaves/shortcodes/leaf-daily.php';
require_once IVYWEB_PATH . 'features/leaves/shortcodes/leaf-gallery.php';
require_once IVYWEB_PATH . 'features/leaves/shortcodes/leaf.php';
