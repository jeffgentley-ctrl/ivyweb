<?php
/**
 * Feature: Manager Directory
 */
if (!defined('ABSPATH')) exit;
require_once IVYWEB_PATH . 'features/manager-directory/directory.php';
add_action('admin_enqueue_scripts', function($hook) {
    if (strpos($hook, 'manager-directory') === false) return;
    wp_enqueue_script('ivy-media-uploader', IVYWEB_URL . 'features/manager-directory/assets/media-uploader.js', ['jquery'], IVYWEB_VERSION, true);
});
