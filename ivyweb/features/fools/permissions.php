<?php
/**
 * Fools Permissions
 * Role creation only — all cap assignments managed via User Role Editor.
 * Logic uses capabilities (not role names) so URE stays in control.
 */

if (!defined('ABSPATH')) exit;

/**
 * Create roles on activation if they don't exist.
 * Does NOT assign caps — that is done via User Role Editor.
 */
function ivy_fools_create_roles() {
    if (!get_role('employee_engagement')) {
        add_role('employee_engagement', 'Employee Engagement', [
            'read'         => true,
            'upload_files' => true,
            'edit_posts'   => true,
        ]);
    }

    if (!get_role('fools')) {
        add_role('fools', 'Fools', [
            'read'         => true,
            'upload_files' => true,
            'edit_posts'   => true,
        ]);
    }
}

/**
 * Restrict fools_data list to own posts for users who can edit bios
 * but cannot manage the full fools menu.
 */
add_filter('pre_get_posts', function($query) {
    if (!is_admin()) return $query;
    if ($query->get('post_type') !== 'fools_data') return $query;

    if (!current_user_can('manage_ivy_fools') && current_user_can('edit_fools_data')) {
        $query->set('author', get_current_user_id());
    }

    return $query;
});

/**
 * Prevent bio-only users from editing others' bios via direct URL.
 */
add_filter('user_has_cap', function($allcaps, $caps, $args) {
    if (!isset($args[0]) || !in_array($args[0], ['edit_post', 'delete_post'])) return $allcaps;
    if (!isset($args[2]) || get_post_type($args[2]) !== 'fools_data') return $allcaps;

    // Only restrict users who can edit bios but not manage the full menu
    if (current_user_can('manage_ivy_fools')) return $allcaps;
    if (!current_user_can('edit_fools_data')) return $allcaps;

    $post = get_post($args[2]);
    if ($post && $post->post_author != get_current_user_id()) {
        return ['do_not_allow' => true];
    }

    return $allcaps;
}, 10, 3);