<?php
/**
 * Core Taxonomies
 */

if (!defined('ABSPATH')) exit;

add_action('init', function() {

    // ── Landing Page Groups (used by landing-pages feature) ──────────────────
    register_taxonomy('landing_page_groups', ['post', 'page', 'external_link', 'attachment'], [
        'hierarchical'      => true,
        'public'            => true,
        'show_ui'           => true,
        'show_admin_column' => true,
        'show_in_rest'      => true,
        'labels' => [
            'name'          => 'Department Page Groups',
            'singular_name' => 'Department Page Group',
            'menu_name'     => 'Department Page Groups',
            'all_items'     => 'All Groups',
            'edit_item'     => 'Edit Group',
            'update_item'   => 'Update Group',
            'add_new_item'  => 'Add New Group',
            'new_item_name' => 'New Group Name',
        ],
    ]);

});

/**
 * Allow duplicate landing_page_groups names when parent is 0 (none).
 * WordPress blocks this by default — we bypass by making the slug unique
 * while leaving the display name unchanged.
 */
add_filter('pre_insert_term', function($term, $taxonomy) {
    if ($taxonomy !== 'landing_page_groups') return $term;

    // Only act if a term with this name already exists at parent 0
    $existing = get_term_by('name', $term, $taxonomy);
    if (!$existing) return $term;

    // Append a unique suffix to make it pass WordPress's dupe check
    // The name still displays normally — only the slug will differ
    return $term . ' ' . uniqid('', false);
}, 10, 2);

/**
 * After insertion, strip the unique suffix from the name so it 
 * displays cleanly, keeping only the slug unique.
 */
add_action('created_landing_page_groups', function($term_id) {
    $term = get_term($term_id, 'landing_page_groups');
    if (!$term || is_wp_error($term)) return;

    // If name contains our uniqid suffix (a space + 13 hex chars), strip it
    if (preg_match('/^(.+) [0-9a-f]{13}$/', $term->name, $m)) {
        wp_update_term($term_id, 'landing_page_groups', ['name' => trim($m[1])]);
    }
});