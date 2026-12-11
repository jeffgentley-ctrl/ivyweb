<?php
/**
 * Core Loader
 *
 * Boot order:
 *   1. Core systems  — post types, taxonomies, roles, metaboxes, settings, tweaks, login protection
 *   2. Features      — each features/[name]/init.php is loaded in order,
 *                      then each vendor/[name]/init.php (third-party plugins)
 *   3. Global assets — shared CSS/JS enqueued once for the whole plugin
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// ---------------------------------------------------------------------------
// 1. Core systems
// ---------------------------------------------------------------------------
require_once IVYWEB_PATH . 'core/post-types.php';
require_once IVYWEB_PATH . 'core/taxonomies.php';
require_once IVYWEB_PATH . 'core/roles.php';
require_once IVYWEB_PATH . 'core/metaboxes.php';
require_once IVYWEB_PATH . 'core/settings.php';
require_once IVYWEB_PATH . 'core/dashboard-colors.php';
require_once IVYWEB_PATH . 'core/wp-tweaks.php';
require_once IVYWEB_PATH . 'core/login-protection.php';
require_once IVYWEB_PATH . 'core/user-role-editor.php';
require_once IVYWEB_PATH . 'core/departments.php';
require_once IVYWEB_PATH . 'core/menu-access.php';
require_once IVYWEB_PATH . 'core/access-control-page.php';
require_once IVYWEB_PATH . 'core/performance.php';
// ---------------------------------------------------------------------------
// 2. Features
// Each folder must contain an init.php. Missing init files are skipped
// silently so a single broken feature cannot take down the whole plugin.
// ---------------------------------------------------------------------------
$ivyweb_features = [
    'bamboo',
    'bulletin-board',
    'company-documents',
    'calculators',
    'calendar',
    'cx-hero',
    'dashboard',
    'employee-directory',
    'fools',
    'games',
    'landing-pages',
    'leaves',
    'manager-directory',
    'manager-notes',
    'marketing-feedback',
    'meeting-rooms',
    'newsletter',
    'pushfeedback-integration',
    'sales-goals',
	'sales-summary',
    'signature-generator',
    'site-tools',
    'post-switch',
    'quote-builder',
    'esign',
    'tech-dashboard',
    'tech-tools',
    'fix-doc-links',
    'employee-manual',
    'hauler-map',
    'ivy-hauler-spotlight',
    'office-map-directory',
];
foreach ( $ivyweb_features as $feature ) {
    $init = IVYWEB_PATH . "features/{$feature}/init.php";
    if ( file_exists( $init ) ) {
        require_once $init;
    }
}

// ---------------------------------------------------------------------------
// 2b. Vendored third-party plugins (merged into IvyWeb 2026-08-31)
// Unmodified copies of WordPress.org plugins, kept in vendor/ so they're
// separate from Ivy's own code and easy to update. Each vendor/[name]/init.php
// is a small IvyWeb-written bootstrap that loads the plugin's own main file.
// User Role Editor is loaded from core/user-role-editor.php instead.
// ---------------------------------------------------------------------------
$ivyweb_vendor = [
    'classic-editor',
    'font-awesome',
    'advanced-editor',
    'hide-login',
];
foreach ( $ivyweb_vendor as $plugin ) {
    $init = IVYWEB_PATH . "vendor/{$plugin}/init.php";
    if ( file_exists( $init ) ) {
        require_once $init;
    }
}
// ---------------------------------------------------------------------------
// 3. Global asset enqueue
// Only CSS/JS that is truly site-wide lives here.
// Feature-specific assets are enqueued inside each feature's init.php.
// ---------------------------------------------------------------------------
add_action( 'wp_enqueue_scripts', function() {
    wp_enqueue_style( 'dashicons' );
    $v = IVYWEB_VERSION;
    $styles = [
        'ivyweb-dashboard'     => 'assets/css/dashboard.css',
    ];
    foreach ( $styles as $handle => $path ) {
        if ( file_exists( IVYWEB_PATH . $path ) ) {
            wp_enqueue_style( $handle, IVYWEB_URL . $path, [], $v );
        }
    }
    $scripts = [
        'ivyweb-main'      => [ 'path' => 'assets/js/main-logic.js',  'deps' => [ 'jquery' ] ],
    ];
    foreach ( $scripts as $handle => $cfg ) {
        if ( file_exists( IVYWEB_PATH . $cfg['path'] ) ) {
            wp_enqueue_script( $handle, IVYWEB_URL . $cfg['path'], $cfg['deps'], $v, true );
        }
    }
}, 20 );
// Block editor wp-dom-ready shim (needed by post metaboxes)
add_action( 'admin_enqueue_scripts', function( $hook ) {
    if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ] ) ) return;
    wp_enqueue_script( 'wp-dom-ready' );
    wp_add_inline_script(
        'wp-dom-ready',
        'window.wp = window.wp || {}; window.wp.domReady = window.wp.domReady || function(f){f();};',
        'after'
    );
} );
// ---------------------------------------------------------------------------
// BetterDocs dark mode overrides
// ---------------------------------------------------------------------------
add_action( 'wp_head', function() {
    if ( ! class_exists( 'BetterDocs' ) && ! defined( 'BETTERDOCS_VERSION' ) ) return;
    ?>
    <style id="ivyweb-betterdocs-dark">
    html[data-neve-theme="dark"] .betterdocs-wrapper,
    html[data-neve-theme="dark"] .betterdocs-content-wrapper,
    html[data-neve-theme="dark"] .betterdocs-content-inner-area,
    html[data-neve-theme="dark"] .betterdocs-single-main-content,
    html[data-neve-theme="dark"] #betterdocs-single-content,
    html[data-neve-theme="dark"] .betterdocs-category-box-inner-wrapper,
    html[data-neve-theme="dark"] .betterdocs-single-category-wrapper,
    html[data-neve-theme="dark"] .betterdocs-title-excerpt-lists,
    html[data-neve-theme="dark"] .betterdocs-title-excerpt-list,
    html[data-neve-theme="dark"] .betterdocs-main-category-folder,
    html[data-neve-theme="dark"] .betterdocs-category-grid-wrapper,
    html[data-neve-theme="dark"] .betterdocs-category-header,
    html[data-neve-theme="dark"] .betterdocs-category-header-inner {
        background-color: #1a1a1a !important;
        background: #1a1a1a !important;
        border-color: #333 !important;
        box-shadow: none !important;
    }
    html[data-neve-theme="dark"] .betterdocs-searchform,
    html[data-neve-theme="dark"] .betterdocs-searchform-input-wrap,
    html[data-neve-theme="dark"] .betterdocs-advance-searchform .betterdocs-searchform-input-wrap,
    html[data-neve-theme="dark"] form.betterdocs-searchform .betterdocs-searchform-input-wrap {
        background-color: #2a2a2a !important;
        background: #2a2a2a !important;
        border: 1px solid #444 !important;
        box-shadow: none !important;
    }
    html[data-neve-theme="dark"] .betterdocs-search-field,
    html[data-neve-theme="dark"] .betterdocs-searchform input[type="search"],
    html[data-neve-theme="dark"] .betterdocs-searchform input[type="text"],
    html[data-neve-theme="dark"] .betterdocs-search input[type="search"],
    html[data-neve-theme="dark"] .betterdocs-search input[type="text"],
    html[data-neve-theme="dark"] #betterdocs-search-input {
        background-color: transparent !important;
        color: #eeeeee !important;
        border-color: transparent !important;
    }
    html[data-neve-theme="dark"] .betterdocs-search-field::placeholder,
    html[data-neve-theme="dark"] .betterdocs-searchform input::placeholder,
    html[data-neve-theme="dark"] #betterdocs-search-input::placeholder { color: #999 !important; }
    html[data-neve-theme="dark"] .docs-search-icon path,
    html[data-neve-theme="dark"] .docs-search-close path { fill: #cccccc !important; }
    html[data-neve-theme="dark"] .docs-search-loader { stroke: #cccccc !important; filter: invert(80%) !important; }
    html[data-neve-theme="dark"] .betterdocs-sidebar,
    html[data-neve-theme="dark"] #betterdocs-full-sidebar-left,
    html[data-neve-theme="dark"] .betterdocs-sidebar-content { background-color: #1a1a1a !important; border-right: 1px solid #333 !important; }
    html[data-neve-theme="dark"] .betterdocs-sidebar-search { background-color: #2a2a2a !important; border: 1px solid #444 !important; }
    html[data-neve-theme="dark"] .betterdocs-search-command { color: #ffffff !important; }
    html[data-neve-theme="dark"] .command-key { background: #444 !important; color: #ccc !important; border: 1px solid #555 !important; }
    html[data-neve-theme="dark"] h1#betterdocs-entry-title,
    html[data-neve-theme="dark"] .betterdocs-entry-title,
    html[data-neve-theme="dark"] .betterdocs-category-title,
    html[data-neve-theme="dark"] .betterdocs-toc .toc-title { color: #ffffff !important; }
    html[data-neve-theme="dark"] .betterdocs-entry-content p,
    html[data-neve-theme="dark"] .betterdocs-entry-content li,
    html[data-neve-theme="dark"] .betterdocs-entry-content h2,
    html[data-neve-theme="dark"] .betterdocs-entry-content h3,
    html[data-neve-theme="dark"] .betterdocs-entry-content h4,
    html[data-neve-theme="dark"] .betterdocs-entry-content span { color: #eeeeee !important; }
    html[data-neve-theme="dark"] .betterdocs-entry-content a { color: #4db2ff !important; }
    html[data-neve-theme="dark"] .betterdocs-breadcrumb-item a,
    html[data-neve-theme="dark"] .betterdocs-breadcrumb-item span { color: #ffffff !important; }
    html[data-neve-theme="dark"] .betterdocs-articles-list li a,
    html[data-neve-theme="dark"] .betterdocs-articles-list li a span,
    html[data-neve-theme="dark"] .betterdocs-nested-category-title a { color: #cccccc !important; }
    html[data-neve-theme="dark"] .betterdocs-articles-list li a:hover span { color: #4db2ff !important; }
    html[data-neve-theme="dark"] .betterdocs-toc { background-color: #242424 !important; border: 1px solid #333 !important; }
    html[data-neve-theme="dark"] .betterdocs-toc .toc-list li a { color: #cccccc !important; }
    html[data-neve-theme="dark"] .betterdocs-toc .toc-list li a.active { color: #4db2ff !important; }
    html[data-neve-theme="dark"] .betterdocs-search-result-wrap,
    html[data-neve-theme="dark"] .betterdocs-live-search-result,
    html[data-neve-theme="dark"] .betterdocs-search-result-container { background-color: #1e1e1e !important; border-color: #444 !important; color: #eeeeee !important; }
    html[data-neve-theme="dark"] .betterdocs-live-search .betterdocs-search-result-wrap,
    html[data-neve-theme="dark"] .betterdocs-live-search .docs-search-result,
    html[data-neve-theme="dark"] .betterdocs-live-search .docs-search-result li,
    html[data-neve-theme="dark"] .betterdocs-live-search .docs-search-result li a,
    html[data-neve-theme="dark"] .betterdocs-live-search .docs-search-result li span { color: #1a1a1a !important; }
    html[data-neve-theme="dark"] .betterdocs-live-search-result a { color: #7ab8f5 !important; }
    html[data-neve-theme="dark"] .betterdocs-live-search-result a:hover { background-color: #333 !important; color: #fff !important; }
    html[data-neve-theme="light"] .betterdocs-searchform-input-wrap { background-color: #ffffff !important; }
    html[data-neve-theme="light"] .betterdocs-search-field,
    html[data-neve-theme="light"] #betterdocs-search-input { background-color: transparent !important; color: #444b54 !important; }
    html[data-neve-theme="dark"] .betterdocs-breadcrumb.layout-2 ul.betterdocs-breadcrumb-list,
    html[data-neve-theme="dark"] .betterdocs-breadcrumb ul.betterdocs-breadcrumb-list { background: #2a2a2a !important; background-color: #2a2a2a !important; }
    html[data-neve-theme="dark"] .betterdocs-articles-list li svg .st0,
    html[data-neve-theme="dark"] .betterdocs-articles-list li svg path { fill: #cccccc !important; }
    html[data-neve-theme="dark"] .betterdocs-search-form-wrapper { background-color: #1a1a1a !important; }
    /* ── BetterDocs content list restoration ──────────────────────────────────
       Neve sets ul { list-style: var(--liststyle, none) } — fallback is none.
       Override the variable and set explicit values on the actual content class. */
    .betterdocs-content {
        --liststyle: disc;
    }
    .betterdocs-content ul {
        list-style: disc !important;
        padding-left: 2em !important;
        margin: 0.5em 0 !important;
    }
    .betterdocs-content ol {
        list-style: decimal !important;
        padding-left: 2em !important;
        margin: 0.5em 0 !important;
    }
    .betterdocs-content ul li,
    .betterdocs-content ol li {
        display: list-item !important;
        list-style: inherit !important;
        padding: 0 !important;
    }
    </style>
    <?php
}, 999 );
