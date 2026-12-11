<?php
/**
 * Feature: Bulletin Board
 *
 * Load order:
 *   1. caps.php       — capability definitions (also called on activation)
 *   2. admin.php      — admin menu: categories page, flagged posts page
 *   3. ajax/          — all AJAX handlers
 *   4. renderer.php   — ivy_bulletin_render_post(), ivy_bulletin_render_comment()
 *   5. shortcodes/    — [ivy_bulletin_board]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/bulletin-board/caps.php';
require_once IVYWEB_PATH . 'features/bulletin-board/admin.php';
require_once IVYWEB_PATH . 'features/bulletin-board/ajax/post.php';
require_once IVYWEB_PATH . 'features/bulletin-board/ajax/reply.php';
require_once IVYWEB_PATH . 'features/bulletin-board/ajax/toggle-status.php';
require_once IVYWEB_PATH . 'features/bulletin-board/ajax/flag.php';
require_once IVYWEB_PATH . 'features/bulletin-board/ajax/delete.php';
require_once IVYWEB_PATH . 'features/bulletin-board/renderer.php';
require_once IVYWEB_PATH . 'features/bulletin-board/shortcodes/bulletin-board.php';
