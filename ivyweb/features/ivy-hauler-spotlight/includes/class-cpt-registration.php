<?php
/**
 * Registers the 'hauler' custom post type.
 */
class Ivy_Hauler_CPT {

    public function __construct() {
        add_action( 'init', array( $this, 'register' ) );
    }

    public function register() {
        register_post_type( 'hauler', array(
            'labels'       => array(
                'name'          => 'Haulers',
                'menu_name'     => 'Hauler Spotlight',
                'singular_name' => 'Hauler',
                'add_new_item'  => 'Add New Hauler',
                'edit_item'     => 'Edit Hauler',
                'view_item'     => 'View Hauler',
                'all_items'     => 'All Haulers',
                'search_items'  => 'Search Haulers',
                'not_found'     => 'No haulers found.',
            ),
            'public'       => true,
            'has_archive'  => true,
            'supports'     => array( 'title' ),
            'menu_icon'    => 'dashicons-admin-users',
            'menu_position' => 23,
            'show_in_rest' => false,
        ) );
    }
}
