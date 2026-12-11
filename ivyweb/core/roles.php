<?php
/**
 * Core Roles & Capabilities
 * Creates custom roles on activation. All capability assignments
 * are managed via User Role Editor in the WordPress admin.
 */

if (!defined('ABSPATH')) exit;

function ivyweb_create_all_roles() {
    // Only create roles if they don't exist — preserves any caps set in Access Control.
    // Departments (Employee Engagement, Marketing, Sales …) are not roles any more —
    // see core/departments.php — so only real permission roles are created here.
    if (!get_role('fools')) {
        add_role('fools', 'Fools', [
            'read'         => true,
            'upload_files' => true,
            'edit_posts'   => true,  // Required for bio editing
        ]);
    }

    if (!get_role('manager')) {
        add_role('manager', 'Manager', [
            'read'       => true,
            'edit_posts' => true,
        ]);
    }
}

/**
 * One-time migration: seed the tech_cloud_backup capability.
 *
 * The Cloud Backup Loader on the Tech Dashboard (features/tech-dashboard/ajax.php)
 * used to gate on the raw manage_options capability, so any role that could
 * already see it (e.g. Doc Editor) got there by being granted manage_options
 * directly — full site-administrator rights, not just backup access. Now that
 * ajax.php checks tech_cloud_backup as well, this migration grants the new,
 * narrower capability to every non-admin role that currently has
 * manage_options, so:
 *   - nothing anyone can already do changes (manage_options still works), and
 *   - tech_cloud_backup becomes visible in Access Control's Capabilities tab
 *     (grouped under "Tech Tools") so it can be granted to Tech — or removed
 *     from Doc Editor's old manage_options grant — without touching any other
 *     admin-only capability.
 * Runs once, guarded by ivy_tech_cloud_backup_cap_migrated, so a role that's
 * later un-granted the capability on purpose doesn't get it re-added.
 */
add_action( 'admin_init', function () {
    if ( get_option( 'ivy_tech_cloud_backup_cap_migrated' ) ) {
        return;
    }
    foreach ( wp_roles()->roles as $slug => $data ) {
        if ( $slug === 'administrator' ) {
            continue;
        }
        if ( ! empty( $data['capabilities']['manage_options'] ) ) {
            $role = get_role( $slug );
            if ( $role ) {
                $role->add_cap( 'tech_cloud_backup' );
            }
        }
    }
    update_option( 'ivy_tech_cloud_backup_cap_migrated', 'v1' );
} );
