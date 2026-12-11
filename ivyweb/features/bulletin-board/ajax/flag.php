<?php
/**
 * Bulletin Board — AJAX: Flag Post
 * Action: ivy_bulletin_flag
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_ivy_bulletin_flag', function() {
    check_ajax_referer('ivy_bulletin_nonce', 'nonce');
    if (!is_user_logged_in()) wp_send_json_error('Not authorized.');

    $post_id = (int) ($_POST['post_id'] ?? 0);
    $post    = get_post($post_id);
    if (!$post) wp_send_json_error('Post not found.');

    // Prevent double-flagging from same user via user meta
    $flagged_by = (array) get_post_meta($post_id, '_bulletin_flagged_by', true);
    $uid = get_current_user_id();
    if (in_array($uid, $flagged_by)) wp_send_json_error('You have already flagged this post.');

    $flagged_by[] = $uid;
    update_post_meta($post_id, '_bulletin_flagged_by', $flagged_by);
    update_post_meta($post_id, '_bulletin_flagged', '1');
    $count = count($flagged_by);
    update_post_meta($post_id, '_bulletin_flag_count', $count);

    // Email admins
    $admins = get_users(['role__in' => ['administrator', 'sysadmin'], 'fields' => ['user_email']]);
    $emails = array_column($admins, 'user_email');
    if (!empty($emails)) {
        $reporter = wp_get_current_user()->display_name;
        wp_mail(
            $emails,
            'Bulletin Post Flagged: ' . get_the_title($post_id),
            "A bulletin post has been flagged as inappropriate.\n\nPost: " . get_the_title($post_id) .
            "\nFlagged by: $reporter\nTotal flags: $count\n\nReview flagged posts: " .
            admin_url('edit.php?post_type=bulletin_post&page=ivy-bulletin-flagged')
        );
    }

    wp_send_json_success(['count' => $count]);
});
