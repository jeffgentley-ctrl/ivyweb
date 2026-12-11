<?php
/**
 * Manager Notes — Roles & Capabilities
 *
 * Creates the manager and marketing roles on activation.
 * Also grants IVY_NOTES_CAP to administrator and sysadmin.
 * Called from the plugin activation hook in ivyweb.php.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'IVY_NOTES_DEPARTMENTS', [
    'agenda'       => '📌 Agenda Items',
    'admin'        => 'Admin/Operations',
    'data'         => 'Data/Doc',
    'eas'          => 'EAs',
    'finance'      => 'Finance',
    'hr'           => 'HR',
    'marketing'    => 'Marketing',
    'programming'  => 'Programming',
    'pres'         => 'Ron',
    'sales'        => 'Sales',
    'tech'         => 'Tech/Testing',
    'train'        => 'Training',
    'trashbilling' => 'Trash Billing',
] );

define( 'IVY_NOTES_CAP', 'manage_ivy_notes' );

function ivy_notes_create_roles() {
    if ( ! get_role( 'manager' ) ) {
        add_role( 'manager', 'Manager', [
            'read'        => true,
            IVY_NOTES_CAP => true,
        ] );
    }
    if ( ! get_role( 'marketing' ) ) {
        add_role( 'marketing', 'Marketing', [
            'read'        => true,
            IVY_NOTES_CAP => true,
        ] );
    }

    foreach ( [ 'administrator', 'sysadmin' ] as $role_name ) {
        $role = get_role( $role_name );
        if ( $role ) $role->add_cap( IVY_NOTES_CAP );
    }
}
