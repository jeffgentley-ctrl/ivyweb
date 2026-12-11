<?php
/**
 * Feature: Ivy Fools
 *
 * Load order:
 *   1. post-types-fools.php  — CPT registrations for all fools post types
 *   2. permissions.php       — capability definitions
 *   3. admin/menus.php       — admin menus and all hub page render functions
 *   4. admin/metaboxes.php   — all metabox registrations, renders, and save hooks
 *   5. events-manager.php    — events admin management
 *   6. gallery-manager.php   — office photo gallery admin management
 *   7. photo-upload.php      — frontend photo upload handling
 *   8. shortcodes/           — all frontend shortcodes
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/fools/post-types-fools.php';
require_once IVYWEB_PATH . 'features/fools/permissions.php';
require_once IVYWEB_PATH . 'features/fools/admin/menus.php';
require_once IVYWEB_PATH . 'features/fools/admin/metaboxes.php';
require_once IVYWEB_PATH . 'features/fools/events-manager.php';
require_once IVYWEB_PATH . 'features/fools/gallery-manager.php';
require_once IVYWEB_PATH . 'features/fools/photo-upload.php';
require_once IVYWEB_PATH . 'features/fools/shortcodes/bios.php';
require_once IVYWEB_PATH . 'features/fools/shortcodes/submit-idea.php';
require_once IVYWEB_PATH . 'features/fools/shortcodes/events.php';
require_once IVYWEB_PATH . 'features/fools/shortcodes/gallery.php';
require_once IVYWEB_PATH . 'features/fools/shortcodes/get-involved.php';
