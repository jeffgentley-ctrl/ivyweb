<?php
/**
 * Core Post Types
 * Each CPT has its own unique capability_type so roles can be controlled
 * independently via User Role Editor or similar plugins.
 */

if (!defined('ABSPATH')) exit;

add_action('init', function() {

    // ── External Links ───────────────────────────────────────────────────────
    register_post_type('external_link', [
        'labels' => [
            'name'               => 'External Links',
            'singular_name'      => 'External Link',
            'add_new'            => 'Add New Link',
            'add_new_item'       => 'Add New Link',
            'edit_item'          => 'Edit Link',
            'new_item'           => 'New Link',
            'view_item'          => 'View Link',
            'search_items'       => 'Search Links',
            'not_found'          => 'No links found',
            'not_found_in_trash' => 'No links found in trash',
            'all_items'          => 'External Links',
            'menu_name'          => 'External Links',
        ],
        'public'          => true,
        'show_ui'         => true,
        'show_in_rest'    => true,
        'show_in_menu'    => 'edit.php',
        'menu_icon'       => 'dashicons-admin-links',
        'supports'        => ['title', 'editor'],
        'taxonomies'      => ['landing_page_groups'],
        'capability_type' => 'external_link',
        'map_meta_cap'    => true,
    ]);

    // ── Leadership Notes ─────────────────────────────────────────────────────
    register_post_type('leadership_note', [
        'labels' => [
            'name'          => 'Leadership Notes',
            'singular_name' => 'Leadership Note',
            'add_new'       => 'Add New Note',
            'add_new_item'  => 'Add New Leadership Note',
            'edit_item'     => 'Edit Note',
            'new_item'      => 'New Note',
            'view_item'     => 'View Note',
            'search_items'  => 'Search Notes',
            'not_found'     => 'No notes found',
            'all_items'     => 'All Leadership Notes',
            'menu_name'     => 'Leadership Notes',
        ],
        'public'          => true,
        'show_ui'         => true,
        'show_in_menu'    => false,
        'hierarchical'    => false,
        'rewrite'         => ['slug' => 'leadership-note'],
        'query_var'       => true,
        'menu_icon'       => 'dashicons-welcome-write-blog',
        'supports'        => ['title', 'editor', 'author', 'revisions'],
        'show_in_rest'    => true,
        'capability_type' => 'leadership_note',
        'map_meta_cap'    => true,
    ]);

    // ── Manager Notes ────────────────────────────────────────────────────────
    register_post_type('manager_note', [
        'labels'          => ['name' => 'Manager Notes', 'singular_name' => 'Manager Note'],
        'public'          => false,
        'show_ui'         => false,
        'show_in_menu'    => false,
        'supports'        => ['title'],
        'capability_type' => 'manager_note',
        'map_meta_cap'    => true,
    ]);

    // ── Newsletter ───────────────────────────────────────────────────────────
    register_post_type('newsletter', [
        'labels' => [
            'name'          => 'Newsletters',
            'singular_name' => 'Newsletter',
            'add_new'       => 'Add New Newsletter',
            'add_new_item'  => 'Add New Newsletter',
            'edit_item'     => 'Edit Newsletter',
            'menu_name'     => 'Newsletters',
        ],
        'public'          => true,  // matches the old features/newsletter/caps.php duplicate registration (removed 2026-09-22) — the newsletter archive link (get_post_type_archive_link()) depends on this
        'show_ui'         => true,
        'show_in_menu'    => 'ivy-manager-hub', // moved from Office to Manager Menu, 2026-09-22
        'menu_icon'       => 'dashicons-email-alt',
        'supports'        => ['title', 'editor', 'thumbnail', 'revisions'],
        'has_archive'     => true,  // matches the old duplicate registration — needed by features/newsletter/shortcodes/current-newsletter.php's "view all" link
        'show_in_rest'    => true,
        'capability_type' => 'newsletter',
        'map_meta_cap'    => true,
    ]);

    // ── Ivy Leaf ─────────────────────────────────────────────────────────────
    register_post_type('ivy_leaf', [
        'labels' => [
            'name'          => 'Ivy Leaves',
            'singular_name' => 'Ivy Leaf',
            'menu_name'     => 'Ivy Leaves',
            'all_items'     => 'Recognition Board',
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => false,
        'menu_icon'       => 'dashicons-heart',
        'supports'        => ['title', 'editor', 'author'],
        'show_in_rest'    => false,
        'capability_type' => ['ivy_leaf', 'ivy_leaves'],
        'map_meta_cap'    => true,
    ]);

    // ── Bulletin Post ────────────────────────────────────────────────────────
    register_post_type('bulletin_post', [
        'labels' => [
            'name'          => 'Bulletin Posts',
            'singular_name' => 'Bulletin Post',
            'menu_name'     => 'Bulletin Board',
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => 'ivy-bulletin-board',
        'menu_icon'       => 'dashicons-megaphone',
        'supports'        => ['title', 'editor', 'author'],
        'show_in_rest'    => false,
        'capability_type' => 'bulletin_post',
        'map_meta_cap'    => true,
    ]);

    // ── Team Member ──────────────────────────────────────────────────────────
    register_post_type('team_member', [
        'labels' => [
            'name'          => 'Managers Directory',
            'singular_name' => 'Team Member',
            'menu_name'     => 'Managers Directory',
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => 'ivy-manager-hub', // moved from Office to Manager Menu, 2026-09-22
        'menu_icon'       => 'dashicons-id',
        'supports'        => ['title', 'thumbnail'],
        'show_in_rest'    => false,
        'capability_type' => 'team_member',
        'map_meta_cap'    => true,
    ]);

    // Fools post types (Bios, Gallery Albums, Committees, Clubs, Idea
    // Submissions) are registered only in features/fools/post-types-fools.php.
    // They used to be registered here too; that copy ran first and was then
    // overwritten, so it never took effect — removed 2026-10-24 along with
    // the unused 'fools_event' post type (Fools events use 'ivy_event').

    // ── Calendar Event ───────────────────────────────────────────────────────
    register_post_type('ivy_cal_event', [
        'labels'          => ['name' => 'Calendar Events', 'singular_name' => 'Calendar Event'],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => false,
        'supports'        => ['title'],
        'capability_type' => 'ivy_cal_event',
        'map_meta_cap'    => true,
    ]);

});