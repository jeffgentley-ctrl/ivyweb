<?php
/**
 * Feature: Marketing Feedback
 *
 * Adds a floating "Feedback" button + modal form for marketing pages.
 * Submissions are emailed to campaigns@trashflow.com.
 *
 * Load order:
 *   1. ajax.php       — AJAX handler: ivy_marketing_feedback
 *   2. shortcodes/    — [ivy_marketing_feedback]
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/marketing-feedback/ajax.php';
require_once IVYWEB_PATH . 'features/marketing-feedback/shortcodes/feedback-button.php';
