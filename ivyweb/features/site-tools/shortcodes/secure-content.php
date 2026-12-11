<?php
/**
 * Shortcode: [secure_content]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('secure_content', function($atts, $content = null) {
    if (is_admin()) return '';
    $a = shortcode_atts(['capability' => 'read'], $atts);
    return current_user_can($a['capability']) ? do_shortcode($content) : '';
});
