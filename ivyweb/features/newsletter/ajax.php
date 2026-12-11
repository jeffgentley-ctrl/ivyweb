<?php
/**
 * Newsletter — AJAX: Set Current Newsletter
 * Action: set_nl_current
 * Marks a newsletter post as the current issue, unsetting all others.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_set_nl_current', function() {
    check_admin_referer('nl_ajax_nonce');
    
    // Security: Check user capability
    if (!current_user_can('edit_newsletters')) {
        wp_die('Unauthorized', 403);
    }
    
    $post_id = intval($_GET['post_id']);
    
    // Verify it's a valid newsletter
    $post = get_post($post_id);
    if (!$post || $post->post_type !== NL_POST_TYPE) {
        wp_die('Invalid newsletter', 400);
    }
    
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        "UPDATE $wpdb->postmeta SET meta_value = '0' WHERE meta_key = %s", 
        NL_CURRENT_META_KEY
    ));
    update_post_meta($post_id, NL_CURRENT_META_KEY, '1');
    
    wp_safe_redirect(wp_get_referer());
    exit;
});

