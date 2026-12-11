<?php
/**
 * WPS Hide Login — vendored feature.
 *
 * Original standalone plugin: https://wordpress.org/plugins/wps-hide-login/
 * Changes the site's login URL and blocks direct access to wp-login.php /
 * wp-admin while logged out.
 * Merged into IvyWeb Complete on 2026-08-31 at Jeff's request.
 *
 * IMPORTANT: this plugin's own register_activation_hook() (in
 * wps-hide-login.php) only fires when THAT file is the one WordPress
 * activates as a plugin — since IvyWeb Complete's main file is what actually
 * gets activated, that inner hook is a no-op here (same situation as this
 * codebase's other vendored plugins, e.g. ivy-hauler-spotlight). It mainly
 * sets a default login-slug option and flushes rewrite rules on first
 * activation, which is safe to trigger manually once instead — see
 * ivyweb.php's own activation hook, where we call
 * \WPS\WPS_Hide_Login\Plugin::activate() explicitly so the custom login URL
 * takes effect immediately after IvyWeb is (re)activated.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/wps-hide-login.php';
