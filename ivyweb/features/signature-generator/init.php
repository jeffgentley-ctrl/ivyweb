<?php
/**
 * Feature: Email Signature Generator
 * Shortcode: [ivy_signature_generator]
 */
if (!defined('ABSPATH')) exit;

define('ISG_URL',  IVYWEB_URL  . 'features/signature-generator/');
define('ISG_PATH', IVYWEB_PATH . 'features/signature-generator/');

require_once ISG_PATH . 'activation.php';
require_once ISG_PATH . 'admin.php';
require_once ISG_PATH . 'ajax.php';
require_once ISG_PATH . 'shortcode.php';
