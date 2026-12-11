<?php
/**
 * WordPress Tweaks
 * Stay-logged-in, force login, disable comments, security hardening, CSS bridge.
 * Consolidated from ivyweb-dashboard.php sections 4–8.
 */

if (!defined('ABSPATH')) exit;

// =============================================================================
// 1. STAY LOGGED IN
// =============================================================================

add_action('login_form', function() {
    $days   = get_theme_mod('ivy_stay_logged_in', 90);
    $months = round($days / 30, 1);
    ?>
    <style type="text/css">.forgetmenot { display:none !important; }</style>
    <p><label for="rememberme"><input name="rememberme" type="checkbox" id="rememberme" value="forever" checked/> Stay logged in for <?php echo esc_html($months); ?> months</label></p>
    <?php
});

add_filter('auth_cookie_expiration', function($expiration, $user_id, $remember) {
    $days = get_theme_mod('ivy_stay_logged_in', 90);
    return $remember ? $days * DAY_IN_SECONDS : $expiration;
}, 99, 3);

// =============================================================================
// 2. DISABLE COMMENTS
// =============================================================================

add_action('admin_menu', function() {
    remove_menu_page('edit-comments.php');
}, 999);

add_action('admin_init', function() {
    global $pagenow;
    if ($pagenow === 'edit-comments.php') {
        wp_safe_redirect(admin_url());
        exit;
    }
    remove_meta_box('dashboard_recent_comments', 'dashboard', 'normal');
    foreach (get_post_types() as $post_type) {
        if ($post_type === 'docs') continue;
        if (post_type_supports($post_type, 'comments')) {
            remove_post_type_support($post_type, 'comments');
            remove_post_type_support($post_type, 'trackbacks');
        }
    }
});

// =============================================================================
// 3. GLOBAL CSS BRIDGE (customizer → CSS variables)
// =============================================================================

add_action('wp_head', function() {
    ?>
    <style id="ivy-customizer-variables">
        :root {
            --ivy-action:         <?php echo get_theme_mod('ivy_action_color',    '#0073aa'); ?>;
            --ivy-hover:          <?php echo get_theme_mod('ivy_hover_color',     '#005177'); ?>;
            --ivy-header-overlay: <?php echo get_theme_mod('ivy_header_overlay',  'rgba(0,0,0,0.15)'); ?>;
            --ivy-link-icon:      <?php echo get_theme_mod('ivy_link_icon_color', '#cc3333'); ?>;
            --ivy-video-icon:     <?php echo get_theme_mod('ivy_video_icon_color','#ff0000'); ?>;
            --ivy-doc-icon:       <?php echo get_theme_mod('ivy_doc_icon_color',  '#666666'); ?>;
            --ivy-card-radius:    <?php echo get_theme_mod('ivy_card_radius',     12); ?>px;
            --ivy-header-padding: <?php echo get_theme_mod('ivy_header_padding',  70); ?>px;
            --ivy-grid-gap:       <?php echo get_theme_mod('ivy_grid_gap',        20); ?>px;
            --ivy-grid-cols:      <?php echo get_theme_mod('ivy_gallery_cols',    5); ?>;
            --meeting-bg:         <?php echo get_theme_mod('ivy_meeting-bg',      '#cae5b3'); ?>;
            --out-bg:             <?php echo get_theme_mod('ivy_out-bg',          '#e5b3b3'); ?>;
            --events-bg:          <?php echo get_theme_mod('ivy_events-bg',       '#eac39b'); ?>;
            --blue-bg:            <?php echo get_theme_mod('ivy_blue-bg',         '#b3d9e8'); ?>;
        }
        .ivy-dash-card, .ivy-main-btn, .show-more-button, .ivy-search-submit, .ivy-download-button {
            border-radius: var(--ivy-card-radius) !important;
        }
    </style>
    <?php
});

// =============================================================================
// 4. FORCE LOGIN
// =============================================================================

add_action('template_redirect', 'ivyweb_force_login_redirect', 0);
function ivyweb_force_login_redirect() {
    if ( is_user_logged_in() || is_admin() || is_404() ) return;

    // Get the login slug - use ivyweb_login_slug() if available, fallback to 'ivylogin'
    $login_slug  = function_exists( 'ivyweb_login_slug' ) ? ivyweb_login_slug() : 'ivylogin';
    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';

    // Don't redirect if already on the login page
    if ( strpos( $request_uri, '/' . $login_slug ) !== false ) return;

    // Don't redirect if this is the login page rewrite match
    if ( get_query_var( 'ivyweb_login' ) ) return;

    $login_url = home_url( '/' . $login_slug );

    // Only add redirect_to if it doesn't point back to the login page
    if ( strpos( $request_uri, $login_slug ) === false ) {
        $login_url = add_query_arg( 'redirect_to', urlencode( $request_uri ), $login_url );
    }

    wp_redirect( $login_url );
    exit;
}

add_action('init', function() {
    if (isset($_GET['reauth'])) {
        wp_clear_auth_cookie();
        if (is_user_logged_in()) {
            wp_safe_redirect(home_url('/'));
            exit;
        }
    }
}, 1);

add_filter('login_redirect', function($redirect_to, $request, $user) {
    if ( is_wp_error($user) ) return $redirect_to;
    // Use the redirect_to param if set and valid, otherwise go home
    $login_slug = function_exists('ivyweb_login_slug') ? ivyweb_login_slug() : 'ivylogin';
    if ( ! empty($request) && strpos($request, $login_slug) === false ) {
        return $request;
    }
    return home_url('/');
}, 100, 3);

add_action('template_redirect', function() {
    if (strpos($_SERVER['REQUEST_URI'], '/docs/docs/') !== false) {
        global $wp_query;
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
    remove_action('template_redirect', 'v_forcelogin_redirect', 99);
    if (!is_user_logged_in() && is_404()) {
        add_filter('status_header', function($status_header, $code) {
            return ($code == 302) ? 'HTTP/1.1 404 Not Found' : $status_header;
        }, 10, 2);
    }
}, 1);

// =============================================================================
// 5. SECURITY HARDENING
// =============================================================================

add_action('admin_init', function() {
    global $pagenow;
    remove_submenu_page('themes.php', 'theme-editor.php');
    if ($pagenow === 'theme-editor.php') {
        wp_safe_redirect(admin_url());
        exit;
    }
    if ($pagenow === 'plugin-editor.php') {
        $user       = wp_get_current_user();
        $login_time = get_user_meta($user->ID, 'last_login_time', true);
        if (!$login_time || (time() - $login_time) > 3600) {
            $login_redirect = home_url('/ivylogin') . '?redirect_to=' . urlencode(admin_url('plugin-editor.php'));
            wp_die(
                '<h1>Security Check Required</h1><p>For security, please <a href="' . wp_logout_url($login_redirect) . '">log in again</a> to access the plugin editor.</p>',
                'Security Verification',
                ['response' => 403]
            );
        }
    }
});

add_action('wp_login', function($user_login, $user) {
    update_user_meta($user->ID, 'last_login_time', time());
    $ip = $_SERVER['REMOTE_ADDR'];
    delete_transient('login_attempts_' . md5($ip));
}, 10, 2);

add_action('init', function() {
    if (!is_user_logged_in()) return;
    $user_id = get_current_user_id();
    $last    = (int) get_user_meta($user_id, 'last_login_time', true);
    if ((time() - $last) > HOUR_IN_SECONDS) {
        update_user_meta($user_id, 'last_login_time', time());
    }
}, 20);

add_action('wp_login_failed', function($username) {
    $ip       = $_SERVER['REMOTE_ADDR'];
    $attempts = get_transient('login_attempts_' . md5($ip)) ?: 0;
    $attempts++;
    set_transient('login_attempts_' . md5($ip), $attempts, 15 * MINUTE_IN_SECONDS);
    if ($attempts >= 5) {
        wp_die('<h1>Too Many Login Attempts</h1><p>Please try again in 15 minutes.</p>', 'Login Locked', ['response' => 403]);
    }
});

remove_action('wp_head', 'wp_generator');
add_filter('the_generator', '__return_empty_string');
add_filter('xmlrpc_enabled', '__return_false');
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'wp_shortlink_wp_head');
add_filter('admin_email_check_interval', '__return_false');

add_action('init', function() {
    if (!is_admin() && isset($_REQUEST['author'])) {
        wp_die('Forbidden', 'Forbidden', ['response' => 403]);
    }
});

add_action('send_headers', function() {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
});

// ---------------------------------------------------------------------------
// Fix: Block Neve + TADV from breaking WP 7.0 block editor iframe
// ---------------------------------------------------------------------------
add_action('after_setup_theme', function() {
    // Remove known Neve gutenberg hooks
    remove_action('enqueue_block_editor_assets', 'neve_gutenberg_styles');
    remove_action('enqueue_block_editor_assets', 'neve_block_editor_styles');
    remove_action('enqueue_block_assets',        'neve_gutenberg_styles');
    remove_action('enqueue_block_assets',        'neve_block_editor_styles');
}, 999);

// Catch-all: dequeue by handle at every possible hook
foreach (['enqueue_block_editor_assets', 'enqueue_block_assets', 'admin_enqueue_scripts', 'wp_enqueue_scripts'] as $hook) {
    add_action($hook, function() {
        foreach ([
            'neve-gutenberg-style',
            'neve-gutenberg-style-css',
            'neve-gutenberg-style-inline',
            'neve-gutenberg-style-inline-css',
            'tadv-block-editor-styles',
            'tadv-block-editor-styles-css',
        ] as $handle) {
            wp_dequeue_style($handle);
            wp_deregister_style($handle);
        }
    }, 999);
}

// =============================================================================
// 8. HIDE POST TAGS (categories only, 2026-09-22)
// =============================================================================
// Jeff only uses Categories on Posts, not Tags. This hides the Tags submenu
// under Posts and the Tags box in the post editor. Existing tag data, if any,
// stays in the database — it's just not exposed in the admin UI anymore.

add_action('init', function() {
    unregister_taxonomy_for_object_type('post_tag', 'post');
}, 999);

add_action('admin_menu', function() {
    remove_submenu_page('edit.php', 'edit-tags.php?taxonomy=post_tag&post_type=post');
}, 999);

add_filter('manage_edit-post_columns', function($columns) {
    unset($columns['tags']);
    return $columns;
}, 999);