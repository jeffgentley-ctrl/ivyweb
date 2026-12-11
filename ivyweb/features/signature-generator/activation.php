<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Add Capabilities
 */
function isg_add_admin_capabilities() {
    $role = get_role( 'administrator' );
    if ( $role ) {
        $role->add_cap( 'manage_ivy_signatures' );
    }
}
// Links hook to the main Signature Generator plugin file

/**
 * Remove Capabilities
 */
function isg_remove_admin_capabilities() {
    $role = get_role( 'administrator' );
    if ( $role ) {
        $role->remove_cap( 'manage_ivy_signatures' );
    }
}
