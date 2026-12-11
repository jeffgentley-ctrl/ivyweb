<?php
/**
 * User Role Editor — vendored bootstrap
 *
 * Loads a vendored copy of the free "User Role Editor" plugin (v4.65,
 * Vladimir Garagulya) from vendor/user-role-editor/ as part of
 * IvyWeb Complete instead of requiring it as a separate plugin.
 *
 * The vendored copy's own plugin-header file
 * (vendor/user-role-editor/user-role-editor.php) is intentionally
 * NOT required here — we only pull in includes/loader.php onward, so
 * its PHP/WP version guards and register_uninstall_hook() call (which
 * assume it's a standalone plugin file) never run. That header file is
 * kept in the vendor folder purely so future upstream updates can be
 * diffed against it.
 *
 * To update URE in the future: download the new version, replace the
 * contents of vendor/user-role-editor/ wholesale, then re-check
 * this file still matches includes/loader.php's dependency chain.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Guard: if a standalone copy of User Role Editor is ALSO active as its own
// plugin, back off instead of fataling on redeclared classes/constants.
// ---------------------------------------------------------------------------
if ( defined( 'URE_VERSION' ) ) {
    add_action( 'admin_notices', function() {
        echo '<div class="notice notice-warning"><p>'
           . '<strong>IvyWeb:</strong> a separate copy of the "User Role Editor" plugin is active. '
           . 'IvyWeb already includes User Role Editor internally — please deactivate the standalone '
           . '"User Role Editor" plugin to avoid conflicts.'
           . '</p></div>';
    } );
    return;
}

define( 'URE_VERSION',          '4.65' );
define( 'URE_PLUGIN_DIR',       IVYWEB_PATH . 'vendor/user-role-editor/' );
define( 'URE_PLUGIN_URL',       IVYWEB_URL  . 'vendor/user-role-editor/' );
define( 'URE_PLUGIN_BASE_NAME', 'ivyweb/vendor/user-role-editor/user-role-editor.php' );
define( 'URE_PLUGIN_FILE',      'user-role-editor.php' );
define( 'URE_PLUGIN_FULL_PATH', URE_PLUGIN_DIR . 'user-role-editor.php' );

require_once URE_PLUGIN_DIR . 'includes/classes/admin-notice.php';
require_once URE_PLUGIN_DIR . 'includes/classes/base-lib.php';
require_once URE_PLUGIN_DIR . 'includes/classes/lib.php';
require_once URE_PLUGIN_DIR . 'includes/loader.php';

// Load translations from the vendored lang/ folder.
add_action( 'init', function() {
    load_plugin_textdomain(
        'user-role-editor',
        false,
        dirname( plugin_basename( IVYWEB_PATH . 'vendor/user-role-editor/user-role-editor.php' ) ) . '/lang'
    );
} );

// Boot URE's main singleton. No register_uninstall_hook() here — IvyWeb's
// own uninstall handling covers cleanup (see ivyweb.php).
$GLOBALS['user_role_editor'] = User_Role_Editor::get_instance();
