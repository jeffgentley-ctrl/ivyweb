<?php
/**
 * Bulletin Board — Capabilities
 *
 * Grants bulletin-board caps to all roles on activation.
 * Called from plugin activation hook in ivyweb.php.
 * Note: The register_activation_hook() call in the original file is removed here —
 * activation is handled centrally in ivyweb.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_bulletin_grant_caps() {
    // All roles get basic posting ability
    foreach (get_editable_roles() as $role_name => $role_info) {
        $role = get_role($role_name);
        if ($role) {
            $role->add_cap('edit_bulletins');
            $role->add_cap('edit_bulletin');
            $role->add_cap('publish_bulletins');
            $role->add_cap('read_bulletins');
        }
    }
    // Admins get moderation powers
    foreach (['administrator', 'sysadmin', 'employee_engagement'] as $r) {
        $role = get_role($r);
        if ($role) {
            $role->add_cap('edit_others_bulletins');
            $role->add_cap('delete_bulletins');
            $role->add_cap('delete_bulletin');
            $role->add_cap('delete_others_bulletins');
            $role->add_cap('moderate_bulletins');
        }
    }
}
