<?php
/**
 * Bulletin Board — AJAX: Submit Reply
 * Action: ivy_bulletin_reply
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_ivy_bulletin_reply', function() {
    check_ajax_referer('ivy_bulletin_nonce', 'nonce');
    if (!is_user_logged_in()) wp_send_json_error('Please log in.');

    $post_id   = (int) ($_POST['post_id'] ?? 0);
    $parent_id = (int) ($_POST['parent_id'] ?? 0);
    $content   = sanitize_textarea_field($_POST['content'] ?? '');

    if (!$post_id || !$content) wp_send_json_error('Missing required fields.');

    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'bulletin_post') wp_send_json_error('Invalid post.');
    if (get_post_meta($post_id, '_bulletin_status', true) === 'closed') wp_send_json_error('This post is closed.');

    $user   = wp_get_current_user();
    $com_id = wp_insert_comment([
        'comment_post_ID'  => $post_id,
        'comment_content'  => $content,
        'comment_author'   => $user->display_name,
        'comment_author_email' => $user->user_email,
        'user_id'          => $user->ID,
        'comment_parent'   => $parent_id,
        'comment_approved' => 1,
    ]);

    if (!$com_id) wp_send_json_error('Could not save reply.');

    wp_send_json_success(['html' => ivy_bulletin_render_comment(get_comment($com_id))]);
});
