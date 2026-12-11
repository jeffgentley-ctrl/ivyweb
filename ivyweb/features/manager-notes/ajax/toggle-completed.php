<?php
/**
 * Manager Notes — AJAX: Toggle Note Completed
 * Action: ivy_notes_toggle_completed
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_ivy_notes_toggle_completed', function() {
    check_ajax_referer('ivy_notes_toggle_nonce', 'nonce');
    if (!current_user_can(IVY_NOTES_CAP)) wp_send_json_error('Permission denied.');

    $note_id   = intval($_POST['note_id'] ?? 0);
    $completed = ($_POST['completed'] ?? '0') === '1' ? '1' : '0';

    if (!$note_id || get_post_type($note_id) !== 'manager_note') {
        wp_send_json_error('Invalid note.');
    }

    update_post_meta($note_id, '_note_completed', $completed);
    wp_send_json_success(['completed' => $completed]);
});

