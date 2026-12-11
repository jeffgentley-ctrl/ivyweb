<?php
/**
 * Feature: Dashboard
 *
 * Moved out 2026-10-22: [ivy_leaf] → features/leaves/, [ivy_search],
 * [ivy_toc] and [secure_content] → features/site-tools/.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/dashboard/widgets.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/greeting.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/greetings-admin.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/resources-card.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/feedback.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/pto-form.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/todo-list.php';
require_once IVYWEB_PATH . 'features/dashboard/shortcodes/dashboard-editor.php';
