<?php
/**
 * Plugin Name: Office Map Directory
 * Description: Interactive office floor plan directory. Place numbered seat markers on your floor plans, assign people to them in the admin, and display a searchable, hoverable map on the front end via shortcode.
 * Version: 1.3.2
 * Author: Ivy Computer, Inc.
 * Text Domain: office-map-directory
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'OMD_VERSION', '1.3.2' );
define( 'OMD_PLUGIN_FILE', __FILE__ );
define( 'OMD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OMD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Capability required to view/use the Office Map admin screens (Seat Editor,
 * Directory, Bulk Assign, Departments, Floors & Shortcodes) and their AJAX
 * endpoints. Granted to Administrators automatically on activation/upgrade
 * below. Assign it to other roles (Editor, custom roles, etc.) with a role
 * editor plugin such as "User Role Editor" to let non-admins manage the map
 * without giving them full manage_options access.
 */
if ( ! defined( 'OMD_CAPABILITY' ) ) {
	define( 'OMD_CAPABILITY', 'edit_office_map' );
}

/**
 * Make sure the administrator role (and any role that already has
 * manage_options) holds OMD_CAPABILITY, so existing admins never lose
 * access and the capability shows up as "in use" for role-editor plugins.
 */
function omd_grant_default_capability() {
	foreach ( wp_roles()->roles as $role_name => $role_info ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		if ( $role->has_cap( 'manage_options' ) && ! $role->has_cap( OMD_CAPABILITY ) ) {
			$role->add_cap( OMD_CAPABILITY );
		}
	}
}

require_once OMD_PLUGIN_DIR . 'includes/class-omd-db.php';
require_once OMD_PLUGIN_DIR . 'includes/class-omd-admin.php';
require_once OMD_PLUGIN_DIR . 'includes/class-omd-frontend.php';

/**
 * Default department list (label + map color).
 * Defined here so upgrades work even if includes/class-omd-db.php is not yet updated.
 */
function omd_default_departments() {
	return array(
		'engineering' => array(
			'label' => 'Engineering',
			'color' => '#2271b1',
		),
		'sales'       => array(
			'label' => 'Sales',
			'color' => '#00a32a',
		),
		'marketing'   => array(
			'label' => 'Marketing',
			'color' => '#9b51e0',
		),
		'operations'  => array(
			'label' => 'Operations',
			'color' => '#e0741a',
		),
		'admin'       => array(
			'label' => 'Admin',
			'color' => '#46525c',
		),
		'executive'   => array(
			'label' => 'Executive',
			'color' => '#c2437a',
		),
	);
}

/**
 * Seed departments option on first install / upgrade.
 */
function omd_seed_default_departments() {
	if ( false !== get_option( 'omd_departments', false ) ) {
		return;
	}
	update_option( 'omd_departments', omd_default_departments() );
}

/**
 * Activation: create/upgrade DB table.
 */
function omd_activate() {
	OMD_DB::create_table();
	update_option( 'omd_db_version', OMD_VERSION );
	omd_seed_default_departments();
	omd_grant_default_capability();
	// Seed default floors only if none exist yet.
	if ( false === get_option( 'omd_floors' ) ) {
		$floors = array(
			'first'  => array(
				'label' => 'First Floor',
				'image' => OMD_PLUGIN_URL . 'assets/images/first-floor.png',
			),
			'second' => array(
				'label' => 'Second Floor',
				'image' => OMD_PLUGIN_URL . 'assets/images/second-floor.png',
			),
		);
		update_option( 'omd_floors', $floors );
	}
}
register_activation_hook( __FILE__, 'omd_activate' );

/**
 * Init plugin pieces.
 */
function omd_maybe_upgrade() {
	OMD_DB::maybe_upgrade_columns();

	$installed = get_option( 'omd_db_version', '0' );
	if ( version_compare( $installed, OMD_VERSION, '<' ) ) {
		OMD_DB::create_table();
		OMD_DB::maybe_upgrade_columns();
		omd_seed_default_departments();
		omd_grant_default_capability();
		$cleared = OMD_DB::clear_all_department_assignments();
		if ( $cleared > 0 ) {
			set_transient( 'omd_dept_cleanup_count', $cleared, DAY_IN_SECONDS );
		}
		update_option( 'omd_db_version', OMD_VERSION );
	}
}
add_action( 'plugins_loaded', 'omd_maybe_upgrade', 5 );

function omd_init() {
	OMD_Admin::init();
	OMD_Frontend::init();
}
add_action( 'plugins_loaded', 'omd_init' );
