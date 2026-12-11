<?php
/**
 * Login Protection
 *
 * Hides wp-login.php and wp-admin (for non-logged-in users) behind a custom
 * login slug. Replicates the core functionality of WPS Hide Login natively.
 *
 * The login slug is stored in WordPress options so it can be changed via
 * Settings → General without editing this file.
 *
 * Default slug: ivylogin  (matches the existing force-login redirect in wp-tweaks.php)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Helper: get the configured login slug
// ---------------------------------------------------------------------------

function ivyweb_login_slug() {
    return sanitize_title( get_option( 'ivyweb_login_slug', 'ivylogin' ) );
}

function ivyweb_login_url() {
    return home_url( '/' . ivyweb_login_slug() );
}

// ---------------------------------------------------------------------------
// Register the option in Settings → General
// ---------------------------------------------------------------------------

add_action( 'admin_init', function() {
    register_setting( 'general', 'ivyweb_login_slug', [
        'type'              => 'string',
        'sanitize_callback' => 'sanitize_title',
        'default'           => 'ivylogin',
    ] );

    add_settings_field(
        'ivyweb_login_slug',
        'Custom Login URL',
        function() {
            $slug = ivyweb_login_slug();
            echo '<code>' . esc_url( home_url( '/' ) ) . '</code> ';
            echo '<input type="text" name="ivyweb_login_slug" value="' . esc_attr( $slug ) . '" class="regular-text">';
            echo '<p class="description">The URL staff use to log in. Default: <code>ivylogin</code>. '
               . 'After changing this, update any bookmarks and the force-login redirect in wp-tweaks.php.</p>';
        },
        'general',
        'default'
    );
} );

// ---------------------------------------------------------------------------
// Flush rewrite rules when the slug changes
// ---------------------------------------------------------------------------

add_action( 'update_option_ivyweb_login_slug', function() {
    flush_rewrite_rules();
} );

// ---------------------------------------------------------------------------
// Add rewrite rule so the custom slug serves the login page
// ---------------------------------------------------------------------------

add_action( 'init', function() {
    $slug = ivyweb_login_slug();
    add_rewrite_rule( '^' . preg_quote( $slug, '/' ) . '/?$', 'index.php?ivyweb_login=1', 'top' );
}, 1 );

add_filter( 'query_vars', function( $vars ) {
    $vars[] = 'ivyweb_login';
    return $vars;
} );

// ---------------------------------------------------------------------------
// Intercept the custom slug and serve wp-login.php
// ---------------------------------------------------------------------------

add_action( 'template_redirect', function() {
    if ( ! get_query_var( 'ivyweb_login' ) ) return;

    $args = $_GET;
    unset( $args[ ivyweb_login_slug() ] );

    $_SERVER['REQUEST_URI'] = '/wp-login.php' . ( $args ? '?' . http_build_query( $args ) : '' );

    require_once ABSPATH . 'wp-login.php';
    exit;
}, 0 );

// ---------------------------------------------------------------------------
// Block direct access to wp-login.php — redirect to 404
// ---------------------------------------------------------------------------

add_action( 'init', function() {
    if ( ! isset( $GLOBALS['pagenow'] ) ) return;

    $is_login_page   = ( $GLOBALS['pagenow'] === 'wp-login.php' );
    $via_custom_slug = isset( $_SERVER['REQUEST_URI'] ) &&
                       strpos( $_SERVER['REQUEST_URI'], ivyweb_login_slug() ) !== false;

    if ( $is_login_page && ! $via_custom_slug ) {
        $allowed_actions = [
            'postpass', 'logout', 'lostpassword', 'retrievepassword',
            'resetpass', 'rp', 'register', 'confirm_admin_email',
        ];
        $action = isset( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';

        if ( in_array( $action, $allowed_actions, true ) ) return;

        wp_safe_redirect( home_url( '/404' ) );
        exit;
    }
}, 1 );

// ---------------------------------------------------------------------------
// Serve WordPress login page at the custom slug
// Works even before the rewrite rule flushes by intercepting early
// ---------------------------------------------------------------------------

add_action( 'template_redirect', function() {
    $slug        = ivyweb_login_slug();
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
    $path        = strtok( ltrim( $request_uri, '/' ), '?' );

    if ( $path === $slug ) {
        // Prevent the force-login hook from looping back here
        remove_action( 'template_redirect', 'ivyweb_force_login_redirect', 0 );

        $_SERVER['REQUEST_URI'] = '/wp-login.php' . ( isset( $_SERVER['QUERY_STRING'] ) && $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '' );
        require_once ABSPATH . 'wp-login.php';
        exit;
    }
}, 1 );

// ---------------------------------------------------------------------------
// Block wp-admin for non-logged-in users
// ---------------------------------------------------------------------------

add_action( 'init', function() {
    if ( ! isset( $GLOBALS['pagenow'] ) ) return;

    if ( is_admin() && ! is_user_logged_in() && ! defined( 'DOING_AJAX' ) ) {
        wp_safe_redirect( ivyweb_login_url() );
        exit;
    }
}, 1 );

// ---------------------------------------------------------------------------
// Filter login_url so all WordPress-generated login links use the custom slug
// ---------------------------------------------------------------------------

add_filter( 'login_url', function( $login_url, $redirect, $force_reauth ) {
    $custom = ivyweb_login_url();
    if ( $redirect ) {
        $custom = add_query_arg( 'redirect_to', urlencode( $redirect ), $custom );
    }
    if ( $force_reauth ) {
        $custom = add_query_arg( 'reauth', '1', $custom );
    }
    return $custom;
}, 10, 3 );

// ---------------------------------------------------------------------------
// Point the login form's POST at the custom slug
// Core builds the form action with site_url( 'wp-login.php', 'login_post' ).
// Without this, the form posts to bare /wp-login.php, which the block above
// redirects to /404, so nobody can log in. Only the bare path is rewritten;
// ?action=... URLs (lost password, reset, logout) are left alone because
// they're already on the allowed list and the reset cookie depends on them.
// ---------------------------------------------------------------------------

add_filter( 'site_url', function( $url, $path, $scheme ) {
    if ( 'login_post' === $scheme && 'wp-login.php' === ltrim( (string) $path, '/' ) ) {
        return ivyweb_login_url();
    }
    return $url;
}, 10, 3 );

// ---------------------------------------------------------------------------
// Filter logout_url to redirect back to custom login after logout
// ---------------------------------------------------------------------------

add_filter( 'logout_url', function( $logout_url, $redirect ) {
    return $redirect
        ? $logout_url
        : add_query_arg( 'redirect_to', urlencode( ivyweb_login_url() ), $logout_url );
}, 10, 2 );

// ---------------------------------------------------------------------------
// Rewrite any stray wp-login.php references in redirects
// ---------------------------------------------------------------------------

add_filter( 'wp_redirect', function( $location, $status ) {
    $login_page = home_url( '/wp-login.php' );
    if ( strpos( $location, $login_page ) !== false ) {
        $location = str_replace( $login_page, ivyweb_login_url(), $location );
    }
    return $location;
}, 10, 2 );