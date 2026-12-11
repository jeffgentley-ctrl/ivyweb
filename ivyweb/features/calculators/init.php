<?php
/**
 * Feature: Calculators
 * Loads all calculator shortcodes.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/calculators/shortcodes/billing-calculator.php';
require_once IVYWEB_PATH . 'features/calculators/shortcodes/cash-discount-calculator.php';
require_once IVYWEB_PATH . 'features/calculators/shortcodes/postage-calculator.php';
require_once IVYWEB_PATH . 'features/calculators/shortcodes/tf-pricing-calculator.php';
