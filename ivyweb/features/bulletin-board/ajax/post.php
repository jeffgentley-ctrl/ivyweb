<?php
/**
 * Bulletin Board — AJAX: Submit New Post
 * Action: ivy_bulletin_post
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_ivy_bulletin_post', function() {
    check_ajax_referer('ivy_bulletin_nonce', 'nonce');
    if (!is_user_logged_in()) wp_send_json_error('Please log in.');

    $title    = sanitize_text_field($_POST['title'] ?? '');
    $content  = sanitize_textarea_field($_POST['content'] ?? '');
    $category = sanitize_text_field($_POST['category'] ?? '');

    if (!$title)   wp_send_json_error('Please enter a title.');
    if (!$content) wp_send_json_error('Please enter some content.');
    if (!$category) wp_send_json_error('Please select a category.');

    $cats = (array) get_option('ivy_bulletin_categories', []);
    if (!in_array($category, $cats)) wp_send_json_error('Invalid category.');

    $post_id = wp_insert_post([
        'post_type'    => 'bulletin_post',
        'post_title'   => $title,
        'post_content' => $content,
        'post_status'  => 'publish',
        'post_author'  => get_current_user_id(),
        'comment_status' => 'open',
    ]);

    if (is_wp_error($post_id)) wp_send_json_error('Could not create post.');

    update_post_meta($post_id, '_bulletin_category', $category);
    update_post_meta($post_id, '_bulletin_status', 'open');

    // Handle image upload
    if (!empty($_FILES['image']['name'])) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        if (in_array($_FILES['image']['type'], $allowed)) {
            $attachment_id = media_handle_upload('image', $post_id);
            if (!is_wp_error($attachment_id)) {
                update_post_meta($post_id, '_bulletin_image', $attachment_id);
            }
        }
    }

    wp_send_json_success(['post_id' => $post_id, 'html' => ivy_bulletin_render_post($post_id)]);
});
