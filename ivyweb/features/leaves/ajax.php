<?php
/**
 * Leaves — AJAX & Form Handler
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_action('wp_ajax_ivy_quick_approve', 'ivy_handle_quick_approve');
function ivy_handle_quick_approve() {
    $post_id = intval($_GET['post_id']);
    check_admin_referer('ivy_approve_' . $post_id);
    if (current_user_can('edit_post', $post_id)) wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);
    wp_redirect(admin_url('edit.php?post_type=ivy_leaf')); exit;
}

// 5. SHORTCODES & MODAL
add_action('admin_post_process_ivy_leaf', 'handle_ivy_leaf_submission');

function handle_ivy_leaf_submission() {
    check_admin_referer('submit_ivy_leaf_action', 'ivy_nonce');
    if (!is_user_logged_in()) wp_die('Access Denied');
    
    // DUPLICATE PREVENTION - Check for recent identical submission
    $user_id = get_current_user_id();

    // Recipients come from the picker as Ivy Employee user IDs
    $recipient_ids = array_values( array_intersect(
        array_map( 'intval', (array) ( $_POST['leaf_recipients'] ?? [] ) ),
        ivy_leaf_employee_ids()
    ) );
    // ...and departments as role slugs (only ones offered in the picker)
    $dept_slugs = array_values( array_intersect(
        array_map( 'strval', (array) wp_unslash( $_POST['leaf_recipients_depts'] ?? [] ) ),
        array_keys( ivy_leaf_departments() )
    ) );
    if ( empty( $recipient_ids ) && empty( $dept_slugs ) ) {
        wp_die( 'Pick at least one person or department to recognize. <a href="javascript:history.back()">Go back</a>' );
    }

    $new_title = ivy_leaf_format_names( $recipient_ids, $dept_slugs );
    $new_content = sanitize_textarea_field($_POST['leaf_content']);
    
    // Check if user submitted identical leaf in last 5 minutes
    $recent_leaves = get_posts([
        'post_type' => 'ivy_leaf',
        'author' => $user_id,
        'posts_per_page' => 5,
        'date_query' => [
            [
                'after' => '5 minutes ago'
            ]
        ]
    ]);
    
    foreach ($recent_leaves as $leaf) {
        if ($leaf->post_title === $new_title && $leaf->post_content === $new_content) {
            // Duplicate detected - redirect with success message anyway
            wp_redirect(add_query_arg('leaf_success', 'true', wp_get_referer())); 
            exit;
        }
    }
    
    // Not a duplicate, proceed with submission
    $auto_approve = get_option('ivy_auto_approve');
    $status = ($auto_approve == '1') ? 'publish' : 'pending';
    
    $post_id = wp_insert_post([
        'post_title' => $new_title,
        'post_content' => $new_content,
        'post_status' => $status,
        'post_type' => 'ivy_leaf',
        'post_author' => $user_id
    ]);
    
    if ($post_id) {
        $is_anon = isset($_POST['is_anonymous']) ? '1' : '0';
        update_post_meta($post_id, '_is_anonymous', $is_anon);
        update_post_meta($post_id, '_sender_name', ($is_anon === '1' ? 'Anonymous' : sanitize_text_field($_POST['sender_name'])));
        update_post_meta($post_id, '_display_count', 0);
        ivy_leaf_set_recipients($post_id, $recipient_ids, 'linked', '', $dept_slugs);
        
        $hr_email = get_option('ivy_hr_email');
        if (is_email($hr_email)) {
            wp_mail($hr_email, 'New Ivy Leaf', "New leaf for: " . $new_title . "\nReview: " . admin_url('edit.php?post_type=ivy_leaf'));
        }
    }
    
    wp_redirect(add_query_arg('leaf_success', 'true', wp_get_referer())); 
    exit;
}