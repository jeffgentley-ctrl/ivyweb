<?php
/**
 * Feature: Employee Manual PDF Manager
 *
 * Load order:
 *   1. admin.php      — menu, upload handler, admin_init actions, admin page UI,
 *                       template_redirect for frontend upload
 *   2. shortcodes/    — [ivy_employee_manual], [ivy_manual_upload]
 *
 * Note: The capability grant (upload_employee_manual) for whichever HR/admin
 * role should manage this must be granted via User Role Editor, same as
 * upload_goals_pdf is for the sales-goals feature.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/employee-manual/admin.php';
require_once IVYWEB_PATH . 'features/employee-manual/shortcodes/employee-manual.php';
require_once IVYWEB_PATH . 'features/employee-manual/shortcodes/manual-upload.php';
