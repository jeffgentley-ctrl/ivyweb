<?php
/**
 * Ivy Fools Post Type Registrations
 */

if (!defined('ABSPATH')) exit;

add_action('init', function() {

    // A. BIO RECORDS
    register_post_type('fools_data', [
        'labels'      => ['name' => 'Bios', 'singular_name' => 'Bio'],
        'public'      => true,
        'show_ui'     => true,
        'show_in_menu' => false, // Hidden - accessed via Ivy Fools submenu
        'menu_icon'   => 'dashicons-id',
        'menu_position' => 30,
        'supports'    => ['title', 'editor', 'thumbnail'],
        'show_in_rest' => true,
        'capability_type' => 'fools_data',
        'map_meta_cap' => true,
    ]);

    // C. EVENTS
    register_post_type('ivy_event', [
        'labels'      => ['name' => 'Events', 'singular_name' => 'Event'],
        'public'      => true,
        'show_ui'     => true,
        'show_in_menu' => false,
        'supports'    => ['title'],
        'show_in_rest' => true,
        'capability_type' => 'ivy_event',
        'map_meta_cap' => true,
    ]);

    // D. CLUBS
    register_post_type('club', [
        'labels'      => [
            'name'          => 'Clubs',
            'singular_name' => 'Club',
            'add_new'       => 'Add New Club',
            'add_new_item'  => 'Add New Club',
            'edit_item'     => 'Edit Club',
            'new_item'      => 'New Club',
            'view_item'     => 'View Club',
            'search_items'  => 'Search Clubs',
            'not_found'     => 'No clubs found',
        ],
        'public'      => true,
        'show_ui'     => true,
        'show_in_menu' => false,
        'supports'    => ['title'],
        'show_in_rest' => true,
        'capability_type' => 'club',
        'map_meta_cap' => true,
    ]);

    // E. COMMITTEES
    register_post_type('involved_item', [
        'labels'      => [
            'name'          => 'Committees',
            'singular_name' => 'Committee',
            'add_new'       => 'Add New Committee',
            'add_new_item'  => 'Add New Committee',
            'edit_item'     => 'Edit Committee',
            'new_item'      => 'New Committee',
            'view_item'     => 'View Committee',
            'search_items'  => 'Search Committees',
            'not_found'     => 'No committees found',
        ],
        'public'      => true,
        'show_ui'     => true,
        'show_in_menu' => false,
        'supports'    => ['title'],
        'show_in_rest' => true,
        'capability_type' => 'involved_item',
        'map_meta_cap' => true,
    ]);

    // F. PHOTO GALLERIES
    register_post_type('fools_gallery', [
        'labels'      => ['name' => 'Galleries', 'singular_name' => 'Gallery'],
        'public'      => true,
        'show_ui'     => true,
        'show_in_menu' => false,
        'supports'    => ['title'],
        'show_in_rest' => true,
        'capability_type' => 'fools_gallery',
        'map_meta_cap' => true,
    ]);

    // G. EVENT CATEGORIES (Taxonomy)
    register_taxonomy('ivy_event_cat', 'ivy_event', [
        'label'        => 'Event Categories',
        'hierarchical' => true,
        'show_in_rest' => true,
    ]);

    // H. IDEA SUBMISSIONS
    register_post_type('idea_submission', [
        'labels'      => [
            'name'          => 'Idea Submissions',
            'singular_name' => 'Idea Submission',
            'add_new'       => 'Add New Idea',
            'add_new_item'  => 'Add New Idea',
            'edit_item'     => 'View Idea',
            'view_item'     => 'View Idea',
        ],
        'public'      => true,
        'show_ui'     => true,
        'show_in_menu' => false,
        'supports'    => ['title'],
        'show_in_rest' => true,
        'capability_type' => 'idea_submission',
        'map_meta_cap' => true,
    ]);
});