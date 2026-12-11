<?php
/**
 * Bulletin Board — AJAX: Toggle Post Status (approve/hide)
 * Action: ivy_bulletin_toggle_status
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_ivy_bulletin_toggle_status', function() {
    check_ajax_referer('ivy_bulletin_nonce', 'nonce');
    if (!is_user_logged_in()) wp_send_json_error('Not authorized.');

    $post_id = (int) ($_POST['post_id'] ?? 0);
    $post    = get_post($post_id);
    if (!$post) wp_send_json_error('Post not found.');

    $is_author = (int)$post->post_author === get_current_user_id();
    $is_admin  = current_user_can('manage_options');
    if (!$is_author && !$is_admin) wp_send_json_error('Not authorized.');

    $current = get_post_meta($post_id, '_bulletin_status', true);
    $new     = ($current === 'closed') ? 'open' : 'closed';
    update_post_meta($post_id, '_bulletin_status', $new);

    wp_send_json_success(['status' => $new]);
});
