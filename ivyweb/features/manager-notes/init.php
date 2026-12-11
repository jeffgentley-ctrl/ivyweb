<?php
/**
 * Feature: Manager Notes
 *
 * Load order:
 *   1. roles.php    — role/cap creation (called on activation too)
 *   2. helpers.php  — all shared utility functions
 *   3. admin.php    — admin menu + form action handler + admin_head styles
 *   4. cron.php     — Tuesday reminder, Wednesday publish/archive hooks
 *   5. ajax/        — all AJAX handlers
 *   6. shortcodes/  — [ivy_mgr_notes], [ivy_leadership_note], [ivy_meeting_archive]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/manager-notes/roles.php';
require_once IVYWEB_PATH . 'features/manager-notes/helpers.php';
require_once IVYWEB_PATH . 'features/manager-notes/admin.php';
require_once IVYWEB_PATH . 'features/manager-notes/cron.php';
require_once IVYWEB_PATH . 'features/manager-notes/ajax/toggle.php';
require_once IVYWEB_PATH . 'features/manager-notes/ajax/toggle-completed.php';
require_once IVYWEB_PATH . 'features/manager-notes/ajax/modal.php';
require_once IVYWEB_PATH . 'features/manager-notes/ajax/leadership-save.php';
require_once IVYWEB_PATH . 'features/manager-notes/shortcodes/mgr-notes.php';
require_once IVYWEB_PATH . 'features/manager-notes/shortcodes/leadership-note.php';
require_once IVYWEB_PATH . 'features/manager-notes/shortcodes/meeting-archive.php';
