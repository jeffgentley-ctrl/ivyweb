<?php
/**
 * Manager Notes — AJAX: Toggle Note Selected
 * Action: ivy_notes_toggle
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('wp_ajax_ivy_notes_toggle', function() {
    check_ajax_referer('ivy_notes_toggle_nonce', 'nonce');
    if (!current_user_can(IVY_NOTES_CAP)) wp_send_json_error('Permission denied.');

    $note_id  = intval($_POST['note_id'] ?? 0);
    $selected = $_POST['selected'] === '1' ? '1' : '0';

    if (!$note_id || get_post_type($note_id) !== 'manager_note') {
        wp_send_json_error('Invalid note.');
    }

    update_post_meta($note_id, '_note_selected', $selected);

    // Return updated selected count for the whole week so the header badge stays accurate
    $week_key = get_post_meta($note_id, '_note_week', true);
    $all_notes = get_posts([
        'post_type'      => 'manager_note',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'meta_query'     => [['key' => '_note_week', 'value' => $week_key]],
    ]);
    $total_selected = 0;
    foreach ($all_notes as $n) {
        if (get_post_meta($n->ID, '_note_selected', true) === '1') $total_selected++;
    }

    wp_send_json_success(['selected' => $selected, 'total_selected' => $total_selected]);
});

