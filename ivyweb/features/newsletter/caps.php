<?php
/**
 * Newsletter — Capabilities & CPT Registration
 *
 * Defines constants, ensures roles have correct newsletter capabilities,
 * and registers the newsletter CPT with custom capability mapping.
 *
 * NL_POST_TYPE and NL_CURRENT_META_KEY are defined here so all other
 * newsletter files can reference them after caps.php loads.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// Constants — define only once in case another file already set them
if ( ! defined( 'NL_POST_TYPE' ) ) {
    define( 'NL_POST_TYPE',        'newsletter' );
}
if ( ! defined( 'NL_CURRENT_META_KEY' ) ) {
    define( 'NL_CURRENT_META_KEY', 'nl_is_current' );
}

/**
 * CAPABILITY MANAGEMENT - Ensures Manager and Administrator always have access
 * Checks on every admin page load and re-grants if missing
 */
function inm_ensure_capabilities() {
    $caps = [
        'edit_newsletter',
        'read_newsletter',
        'delete_newsletter',
        'edit_newsletters',
        'edit_others_newsletters',
        'publish_newsletters',
        'read_private_newsletters',
        'delete_newsletters',
    ];
    
    $needs_update = false;
    
    // Check Administrator
    $admin = get_role('administrator');
    if ($admin && !isset($admin->capabilities['edit_newsletters'])) {
        foreach ($caps as $cap) {
            $admin->add_cap($cap);
        }
        $needs_update = true;
    }
    
    // Check Manager
    $manager = get_role('manager');
    if ($manager && !isset($manager->capabilities['edit_newsletters'])) {
        foreach ($caps as $cap) {
            $manager->add_cap($cap);
        }
        $needs_update = true;
    }
    
    // Log when we had to re-grant (for debugging)
    if ($needs_update) {
        error_log('Newsletter Manager: Capabilities were missing and have been restored.');
    }
}

// Run on plugin activation

// Also check on every admin page load (lightweight check)
add_action('admin_init', 'inm_ensure_capabilities');

/**
 * DEACTIVATION HOOK - Clean up capabilities
 */

function inm_remove_newsletter_caps() {
    $caps = [
        'edit_newsletter',
        'read_newsletter',
        'delete_newsletter',
        'edit_newsletters',
        'edit_others_newsletters',
        'publish_newsletters',
        'read_private_newsletters',
        'delete_newsletters',
    ];
    
    $roles = ['administrator', 'manager'];
    foreach ($roles as $role_name) {
        $role = get_role($role_name);
        if ($role) {
            foreach ($caps as $cap) {
                $role->remove_cap($cap);
            }
        }
    }
}

/**
 * 1. NEWSLETTER POST META
 *
 * The CPT registration itself lives in core/post-types.php now (2026-09-22
 * — this file used to have its own duplicate register_post_type() call,
 * hardcoded to the old 'ivyweb-office' menu location, which silently won
 * out over core/post-types.php's registration because this one loads
 * later. Removed the duplicate; core/post-types.php's 'public' and
 * 'has_archive' were updated to match what this one used to set, so
 * nothing about the CPT's actual behavior changed, just where it lives in
 * the menu and the fact that there's now only one registration to edit.
 */
add_action('init', function() {
    register_post_meta(NL_POST_TYPE, NL_CURRENT_META_KEY, array(
        'show_in_rest' => true,
        'single'       => true,
        'type'         => 'string',
    ));
});
