<?php
/**
 * Feature: Sales Summary
 *
 * Registers [ivy_sales_summary] — a manager-facing report showing new
 * haulers, module/service revenue, and returns for the current month,
 * the prior 3 months, and YTD. Data is pulled live from the holdlist2
 * database via the itd_db() connection factory (features/tech-dashboard/db.php).
 *
 * The font-size admin page (IvyWeb Office → Sales Summary) is registered
 * at the bottom of shortcodes/sales-summary.php.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/sales-summary/shortcodes/sales-summary.php';
