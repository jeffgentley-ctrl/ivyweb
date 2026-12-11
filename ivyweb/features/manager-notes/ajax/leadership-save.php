<?php
/**
 * Manager Notes — AJAX: Leadership Note Save
 * Action: ivy_ln_save
 * Saves the manually-edited leadership note content.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================================================
// AJAX: Save inline edit of a leadership_note from the frontend card
// =============================================================================

add_action('wp_ajax_ivy_ln_save', function() {
    check_ajax_referer('ivy_ln_edit_nonce', 'nonce');

    if (!current_user_can('administrator') && !current_user_can('manage_ivy_fools') && !current_user_can(IVY_NOTES_CAP)) {
        wp_send_json_error('Permission denied.');
    }

    $post_id = intval($_POST['post_id'] ?? 0);
    $content = wp_kses_post($_POST['content'] ?? '');

    if (!$post_id || get_post_type($post_id) !== 'leadership_note') {
        wp_send_json_error('Invalid post.');
    }

    $result = wp_update_post([
        'ID'           => $post_id,
        'post_content' => $content,
    ], true);

    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }

    $rendered = apply_filters('the_content', $content);
    wp_send_json_success(['rendered' => $rendered]);
});

// =============================================================================
// AJAX: Save structured department/note edits from the frontend card
// =============================================================================

add_action('wp_ajax_ivy_ln_save_structured', function() {
    check_ajax_referer('ivy_ln_edit_nonce', 'nonce');

    if (!current_user_can('administrator') && !current_user_can('manage_ivy_fools') && !current_user_can(IVY_NOTES_CAP)) {
        wp_send_json_error('Permission denied.');
    }

    $post_id = intval($_POST['post_id'] ?? 0);
    if (!$post_id || get_post_type($post_id) !== 'leadership_note') {
        wp_send_json_error('Invalid post.');
    }

    $raw = json_decode(wp_unslash($_POST['departments'] ?? '[]'), true);
    if (!is_array($raw)) {
        wp_send_json_error('Invalid data.');
    }

    $departments   = [];
    $content_parts = [];

    foreach (IVY_NOTES_DEPARTMENTS as $key => $label) {
        if ($key === 'agenda') continue;
        if (empty($raw[$key]) || !is_array($raw[$key])) continue;

        $note_rows = [];
        foreach ($raw[$key] as $n) {
            $text = sanitize_text_field($n['text'] ?? '');
            if ($text === '') continue;
            $note_rows[] = [
                'text'    => $text,
                'addnote' => sanitize_text_field($n['addnote'] ?? ''),
                'notable' => sanitize_text_field($n['notable'] ?? ''),
                'keydate' => sanitize_text_field($n['keydate'] ?? ''),
            ];
            $content_parts[] = '<li>' . esc_html($text) . '</li>';
        }

        if (empty($note_rows)) continue;

        $departments[$key] = [
            'label' => $label,
            'notes' => $note_rows,
        ];
    }

    $content = '<ul>' . implode('', $content_parts) . '</ul>';

    $result = wp_update_post([
        'ID'           => $post_id,
        'post_content' => $content,
    ], true);

    if (is_wp_error($result)) {
        wp_send_json_error($result->get_error_message());
    }

    update_post_meta($post_id, '_ln_departments', $departments);

    $rendered = ivy_notes_render_leadership_departments_html($post_id, $departments, apply_filters('the_content', $content));
    wp_send_json_success(['rendered' => $rendered]);
});
