<?php
/**
 * [ivy_dashboard_v2] shortcode + Dashboard Builder admin UI
 */
if ( ! defined( 'ABSPATH' ) ) exit;
// ── Widget registry ──────────────────────────────────────────────────────────
function ivy_dashboard_widgets() {
    $builtin = [
        'schedule'  => [ 'label' => 'My Schedule',          'shortcode' => 'mrb_dashboard',                           'color' => '#cae5b3', 'zone' => 'strip',  'css_class' => 'ivd2-col-schedule'  ],
        // 'featured' cards (CX Hero, Daily Leaf) get the bold full-color
        // treatment with fixed colors; every other card is white with a
        // colored accent stripe on top (the 'color' below, editable under
        // IvyWeb Settings → Card Colors).
        'cx_hero'   => [ 'label' => 'Customer Experience Hero', 'shortcode' => 'ivy_cx_hero',                             'color' => '#0a6b7d', 'zone' => 'any',    'css_class' => 'ivd2-card-cx-hero', 'featured' => 'cx' ],
        'leaf'      => [ 'label' => 'Daily Leaf',           'shortcode' => 'ivy_leaf_hub',                            'color' => '#22662f', 'zone' => 'strip',  'css_class' => 'ivd2-col-leaf', 'featured' => 'leaf' ],
        'whos_out'  => [ 'label' => "Who's Out",            'shortcode' => 'ivy_whos_out',                            'color' => '#dea9a9', 'zone' => 'strip',  'css_class' => 'ivd2-col-out'       ],
        'celebrate' => [ 'label' => 'Celebrations',         'shortcode' => 'ivy_celebrations',                        'color' => '#f4c0d1', 'zone' => 'strip',  'css_class' => 'ivd2-col-celebrate' ],
        'events'    => [ 'label' => 'Upcoming Events',      'shortcode' => 'ivy_upcoming_events',                     'color' => '#b8c8e0', 'zone' => 'body',   'css_class' => 'ivd2-card-events'   ],
        'notes'     => [ 'label' => 'Leadership Notes',     'shortcode' => 'ivy_leadership_note',                     'color' => '#b3d9e8', 'zone' => 'body',   'css_class' => 'ivd2-card-notes'    ],
        'photo'     => [ 'label' => 'Office Photo',         'shortcode' => 'ivy_fools_photo',                         'color' => '#e8c4a0', 'zone' => 'body',   'css_class' => 'ivd2-card-photo'    ],
        'resources' => [ 'label' => 'Resources & Links',    'shortcode' => 'ivy_resources_card',                      'color' => '#d4c4b0', 'zone' => 'body',   'css_class' => 'ivd2-card-resources'],
        'involved'  => [ 'label' => 'Get Involved',         'shortcode' => 'ivy_get_involved',                        'color' => '#f0d9a8', 'zone' => 'body',   'css_class' => 'ivd2-card-involved' ],
        'feedback'  => [ 'label' => 'Site Feedback',        'shortcode' => 'ivy_feedback_form',                       'color' => '#e2e8f0', 'zone' => 'bottom', 'css_class' => 'ivd2-bottom-feedback'],
        'wordle'    => [ 'label' => 'Ivy Wordle',           'shortcode' => 'ivy_wordle_widget',                       'color' => '#dcfce7', 'zone' => 'any',    'css_class' => 'ivd2-card-wordle'   ],
        'nerdle'    => [ 'label' => 'Ivy Nerdle',           'shortcode' => 'ivy_nerdle_widget',                       'color' => '#ede9fe', 'zone' => 'any',    'css_class' => 'ivd2-card-nerdle'   ],
        'games'     => [ 'label' => 'Games',                'shortcode' => 'ivy_games_card',                          'color' => '#5b84c9', 'zone' => 'any',    'css_class' => 'ivd2-card-games'    ],
        'today'     => [ 'label' => 'Today at Ivy', 'shortcode' => 'ivy_today_summary',                     'color' => '#f2e3e1', 'zone' => 'any',    'css_class' => 'ivd2-card-today-summary' ],
        'todo'          => [ 'label' => 'To-Do List',      'shortcode' => 'ivy_todo_list',                       'color' => '#d6e4f0', 'zone' => 'body',   'css_class' => 'ivd2-card-todo'     ],
        'sales_summary' => [ 'label' => 'Sales Summary',   'shortcode' => 'ivy_sales_summary',                   'color' => '#ffe7c2', 'zone' => 'body',   'css_class' => 'ivd2-card-sales'    ],
    ];
    $custom_raw = get_option( 'ivy_dashboard_custom_widgets', '' );
    if ( $custom_raw ) {
        $custom = json_decode( $custom_raw, true );
        if ( is_array( $custom ) ) {
            foreach ( $custom as $key => $w ) {
                $safe_key = preg_replace( '/[^a-z0-9_]/', '', strtolower( $key ) );
                if ( ! $safe_key || isset( $builtin[$safe_key] ) ) continue;
                $builtin[$safe_key] = [
                    'label'     => sanitize_text_field( $w['label']     ?? '' ),
                    'shortcode' => sanitize_text_field( $w['shortcode'] ?? '' ),
                    'color'     => sanitize_hex_color(  $w['color']     ?? '#b3d9e8' ) ?: '#b3d9e8',
                    'zone'      => in_array( $w['zone'] ?? '', ['strip','body','bottom'] ) ? $w['zone'] : 'body',
                    'css_class' => 'ivd2-card-custom-' . $safe_key,
                    'custom'    => true,
                ];
            }
        }
    }
    $ivydc_overrides = get_option( 'ivyweb_dashboard_colors', [] );
    if ( is_array( $ivydc_overrides ) ) {
        foreach ( $ivydc_overrides as $ivydc_key => $ivydc_hex ) {
            if ( isset( $builtin[ $ivydc_key ] ) && $ivydc_hex ) {
                $sanitized = sanitize_hex_color( $ivydc_hex );
                if ( $sanitized ) $builtin[ $ivydc_key ]['color'] = $sanitized;
            }
        }
    }
    foreach ( $builtin as $ivydc_k => &$ivydc_w ) {
        if ( ! isset( $ivydc_w['bg'] ) ) {
            // Top-strip widgets (except Daily Leaf, which keeps its own custom
            // dark styling) default their background to their current header
            // color, so turning on the white-card treatment is opt-in and the
            // strip looks exactly as it does today until you change it.
            $ivydc_w['bg'] = ( ( $ivydc_w['zone'] ?? '' ) === 'strip' && $ivydc_k !== 'leaf' )
                ? ( $ivydc_w['color'] ?? '#ffffff' )
                : '#ffffff';
        }
    }
    unset( $ivydc_w );
    $ivydc_bg_overrides = get_option( 'ivyweb_dashboard_bg_colors', [] );
    if ( is_array( $ivydc_bg_overrides ) ) {
        foreach ( $ivydc_bg_overrides as $ivydc_key => $ivydc_hex ) {
            if ( isset( $builtin[ $ivydc_key ] ) && $ivydc_hex ) {
                $sanitized_bg = sanitize_hex_color( $ivydc_hex );
                if ( $sanitized_bg ) $builtin[ $ivydc_key ]['bg'] = $sanitized_bg;
            }
        }
    }
    return $builtin;
}
// Picks readable text color (black or white) for a given hex background,
// so custom header colors chosen via the Card Colors picker stay legible.
function ivy_dashboard_contrast_text( $hex ) {
    $hex = ltrim( (string) $hex, '#' );
    if ( strlen( $hex ) !== 6 ) return '#000000';
    $r = hexdec( substr( $hex, 0, 2 ) );
    $g = hexdec( substr( $hex, 2, 2 ) );
    $b = hexdec( substr( $hex, 4, 2 ) );
    $luminance = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255;
    return $luminance > 0.6 ? '#000000' : '#ffffff';
}
// Layout (2026-11-16): a top row of 4 cards ('top'), three columns under
// it that each stack on their own ('col1'–'col3', so a short card never
// leaves a gap), and the full-width bottom strip. Older saved layouts —
// the original 'strip' + 3 columns, and the brief 4-column version — are
// converted on read by ivy_dashboard_normalize_layout().
function ivy_dashboard_layout_zones() {
    return [ 'top', 'col1', 'col2', 'col3', 'bottom' ];
}
function ivy_dashboard_default_layout() {
    return [
        'top'    => [ 'schedule', 'cx_hero', 'leaf', 'today' ],
        'col1'   => [ 'events', 'games' ],
        'col2'   => [ 'notes' ],
        'col3'   => [ 'involved', 'resources', 'photo' ],
        'bottom' => [ 'feedback' ],
    ];
}
// Converts older layouts to the top-row + 3-column one and makes sure every
// zone exists, with no unknown zones or duplicate cards.
function ivy_dashboard_normalize_layout( $layout ) {
    if ( ! is_array( $layout ) ) return ivy_dashboard_default_layout();
    if ( ! isset( $layout['top'] ) ) {
        $new = [ 'top' => [], 'col1' => [], 'col2' => [], 'col3' => [], 'bottom' => (array) ( $layout['bottom'] ?? [] ) ];
        if ( isset( $layout['col4'] ) ) {
            // 4-column version: first card of each column → top row; the rest
            // stay in their column, column 4's leftovers go under column 3.
            for ( $i = 1; $i <= 4; $i++ ) {
                $keys = array_values( (array) ( $layout[ 'col' . $i ] ?? [] ) );
                if ( $keys ) $new['top'][] = array_shift( $keys );
                $target = $i <= 3 ? 'col' . $i : 'col3';
                $new[ $target ] = array_merge( $new[ $target ], $keys );
            }
        } else {
            // Original 'strip' + col1–col3.
            $new['top'] = array_values( (array) ( $layout['strip'] ?? [] ) );
            for ( $i = 1; $i <= 3; $i++ ) $new[ 'col' . $i ] = array_values( (array) ( $layout[ 'col' . $i ] ?? [] ) );
        }
        // The separate Ivy Wordle / Ivy Nerdle cards become the one Games
        // card (in the first one's spot) — a game can only be on the page once.
        $swapped = false;
        foreach ( $new as $zone => $keys ) {
            $kept = [];
            foreach ( $keys as $k ) {
                if ( $k === 'wordle' || $k === 'nerdle' ) {
                    if ( ! $swapped ) { $kept[] = 'games'; $swapped = true; }
                    continue;
                }
                $kept[] = $k;
            }
            $new[ $zone ] = $kept;
        }
        $layout = $new;
    }
    $out  = [];
    $seen = [];
    foreach ( ivy_dashboard_layout_zones() as $zone ) {
        $out[ $zone ] = [];
        foreach ( (array) ( $layout[ $zone ] ?? [] ) as $key ) {
            $key = (string) $key;
            if ( $key === '' || isset( $seen[ $key ] ) ) continue;
            $seen[ $key ]   = true;
            $out[ $zone ][] = $key;
        }
    }
    return $out;
}
function ivy_dashboard_get_layout( $use_draft = false ) {
    if ( $use_draft ) {
        $draft = get_option( 'ivy_dashboard_layout_draft', '' );
        if ( $draft ) {
            $decoded = json_decode( $draft, true );
            if ( is_array( $decoded ) ) return ivy_dashboard_normalize_layout( $decoded );
        }
        // No draft saved yet — fall through to the live layout so the
        // builder shows what's actually published until someone edits it.
    }
    $saved = get_option( 'ivy_dashboard_layout', '' );
    if ( $saved ) {
        $decoded = json_decode( $saved, true );
        if ( is_array( $decoded ) ) return ivy_dashboard_normalize_layout( $decoded );
    }
    return ivy_dashboard_default_layout();
}
// ── Banner ────────────────────────────────────────────────────────────────
function ivy_dashboard_get_banner( $use_draft = false ) {
    $defaults = [ 'title' => '', 'message' => '', 'link_text' => '', 'link_url' => '', 'end_date' => '' ];
    if ( $use_draft ) {
        $draft = get_option( 'ivy_dashboard_banner_draft', '' );
        if ( $draft ) {
            $decoded = json_decode( $draft, true );
            if ( is_array( $decoded ) ) return array_merge( $defaults, $decoded );
        }
        // No draft saved yet — fall through to the live banner so the
        // builder shows what's actually published until someone edits it.
    }
    $saved = get_option( 'ivy_dashboard_banner', '' );
    if ( $saved ) {
        $decoded = json_decode( $saved, true );
        if ( is_array( $decoded ) ) return array_merge( $defaults, $decoded );
    }
    return $defaults;
}
function ivy_dashboard_banner_is_live( $banner ) {
    if ( empty( $banner['message'] ) ) return false;
    if ( ! empty( $banner['end_date'] ) && current_time( 'Y-m-d' ) > $banner['end_date'] ) return false;
    return true;
}
// ── AJAX: save banner ────────────────────────────────────────────────────────
// Same draft/push pattern as the layout: always writes the draft, only
// touches the live option (what the homepage actually renders) when the
// "push" flag is sent.
add_action( 'wp_ajax_ivy_save_dashboard_banner', function() {
    check_ajax_referer( 'ivy_dashboard_builder_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    $title     = sanitize_text_field( wp_unslash( $_POST['title']     ?? '' ) );
    // wp_kses_post (not sanitize_text_field) so bold/italic/links and line
    // breaks the admin types actually survive — sanitize_text_field was
    // stripping all tags and collapsing every newline into a single space.
    $message   = wp_kses_post( wp_unslash( $_POST['message']   ?? '' ) );
    $link_text = sanitize_text_field( wp_unslash( $_POST['link_text'] ?? '' ) );
    $link_url  = esc_url_raw( wp_unslash( $_POST['link_url'] ?? '' ) );
    $end_date  = sanitize_text_field( wp_unslash( $_POST['end_date']  ?? '' ) );
    if ( $end_date && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) $end_date = '';
    $banner  = compact( 'title', 'message', 'link_text', 'link_url', 'end_date' );
    $encoded = json_encode( $banner );
    update_option( 'ivy_dashboard_banner_draft', $encoded );
    $push = ! empty( $_POST['push'] );
    if ( $push ) {
        update_option( 'ivy_dashboard_banner', $encoded );
        wp_send_json_success( array_merge( $banner, [ 'pushed' => true ] ) );
    }
    wp_send_json_success( $banner );
} );
// ── AJAX: add custom widget ──────────────────────────────────────────────────
add_action( 'wp_ajax_ivy_add_custom_widget', function() {
    check_ajax_referer( 'ivy_dashboard_builder_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    $label     = sanitize_text_field( $_POST['label']     ?? '' );
    $shortcode = sanitize_text_field( $_POST['shortcode'] ?? '' );
    $color     = sanitize_hex_color(  $_POST['color']     ?? '#5b84c9' ) ?: '#5b84c9';
    $zone      = 'body'; // zones are gone (any card goes in any column); kept in the record for older code
    if ( ! $label || ! $shortcode ) wp_send_json_error( 'Label and shortcode are required.' );
    $key = preg_replace( '/[^a-z0-9_]/', '', strtolower( str_replace( ' ', '_', $label ) ) );
    if ( ! $key ) $key = 'custom_' . time();
    $custom_raw = get_option( 'ivy_dashboard_custom_widgets', '' );
    $custom     = $custom_raw ? ( json_decode( $custom_raw, true ) ?: [] ) : [];
    $base = $key; $i = 2;
    while ( isset( $custom[$key] ) ) { $key = $base . '_' . $i++; }
    $custom[$key] = compact( 'label', 'shortcode', 'color', 'zone' );
    update_option( 'ivy_dashboard_custom_widgets', json_encode( $custom ) );
    wp_send_json_success( [ 'key' => $key, 'label' => $label, 'shortcode' => $shortcode, 'color' => $color, 'zone' => $zone, 'css_class' => 'ivd2-card-custom-' . $key ] );
} );
// ── AJAX: delete custom widget ───────────────────────────────────────────────
add_action( 'wp_ajax_ivy_delete_custom_widget', function() {
    check_ajax_referer( 'ivy_dashboard_builder_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    $key = preg_replace( '/[^a-z0-9_]/', '', strtolower( $_POST['key'] ?? '' ) );
    if ( ! $key ) wp_send_json_error( 'Invalid key.' );
    $custom_raw = get_option( 'ivy_dashboard_custom_widgets', '' );
    $custom     = $custom_raw ? ( json_decode( $custom_raw, true ) ?: [] ) : [];
    unset( $custom[$key] );
    update_option( 'ivy_dashboard_custom_widgets', json_encode( $custom ) );
    foreach ( [ 'ivy_dashboard_layout', 'ivy_dashboard_layout_draft' ] as $opt ) {
        $layout_raw = get_option( $opt, '' );
        if ( ! $layout_raw ) continue;
        $layout = json_decode( $layout_raw, true );
        if ( ! is_array( $layout ) ) continue;
        $layout = ivy_dashboard_normalize_layout( $layout );
        foreach ( $layout as &$zone_items ) {
            $zone_items = array_values( array_filter( $zone_items, fn($k) => $k !== $key ) );
        }
        unset( $zone_items );
        update_option( $opt, json_encode( $layout ) );
    }
    wp_send_json_success();
} );
// ── AJAX: save layout ────────────────────────────────────────────────────────
// "Save Draft" and "Push Live" both hit this action. It always writes the
// draft option; it only touches the live option (what the homepage actually
// renders) when the "push" flag is sent — that's what "Push Live" sets.
add_action( 'wp_ajax_ivy_save_dashboard_layout', function() {
    check_ajax_referer( 'ivy_dashboard_builder_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    $layout = json_decode( stripslashes( $_POST['layout'] ?? '' ), true );
    if ( ! is_array( $layout ) ) wp_send_json_error( 'Invalid layout data.' );
    $known = array_keys( ivy_dashboard_widgets() );
    $clean = [];
    foreach ( ivy_dashboard_layout_zones() as $zone ) {
        $items = isset( $layout[ $zone ] ) && is_array( $layout[ $zone ] ) ? $layout[ $zone ] : [];
        $clean[ $zone ] = array_values( array_filter( $items, fn($k) => in_array($k, $known, true) ) );
    }
    $encoded = json_encode( ivy_dashboard_normalize_layout( $clean ) );
    update_option( 'ivy_dashboard_layout_draft', $encoded );
    $push = ! empty( $_POST['push'] );
    if ( $push ) {
        update_option( 'ivy_dashboard_layout', $encoded );
        wp_send_json_success( 'Layout pushed live.' );
    }
    wp_send_json_success( 'Draft saved.' );
} );
// ── AJAX: reset layout ───────────────────────────────────────────────────────
// Only resets the draft the builder is editing — the live homepage is
// untouched until the admin explicitly pushes the reset draft live.
add_action( 'wp_ajax_ivy_reset_dashboard_layout', function() {
    check_ajax_referer( 'ivy_dashboard_builder_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( 'Unauthorized.' );
    update_option( 'ivy_dashboard_layout_draft', json_encode( ivy_dashboard_default_layout() ) );
    wp_send_json_success( ivy_dashboard_default_layout() );
} );
// ── Enqueue SortableJS on builder page ──────────────────────────────────────
add_action( 'admin_enqueue_scripts', function( $hook ) {
    // Own slug now matches the 'ivyweb-settings' parent's (see below), so
    // this is now IvyWeb Settings' own default-landing-page hook —
    // 'toplevel_page_ivyweb-settings' — not an 'ivy-dashboard-builder'
    // hook. Changed 2026-09-22 when this became the menu's default page.
    if ( $hook !== 'toplevel_page_ivyweb-settings' ) return;
    wp_enqueue_script( 'sortablejs', 'https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js', [], '1.15.2', true );
} );
// ── Admin menu ───────────────────────────────────────────────────────────────
add_action( 'admin_menu', function() {
    // Slug matches the 'ivyweb-settings' parent's — the standard WP
    // technique (already used elsewhere in this plugin) to override that
    // menu's auto-generated default row with a properly labeled one. This
    // is now IvyWeb Settings' default landing page (2026-09-22, took over
    // from Import from Media Library — see core/settings.php and
    // features/company-documents/hub.php).
    add_submenu_page( 'ivyweb-settings', 'Dashboard Builder', 'Dashboard Builder', 'ivy_admin_access', 'ivyweb-settings', 'ivy_render_dashboard_builder' );
}, 20 );
// ── Admin page render ────────────────────────────────────────────────────────
// One draggable card chip in the builder (columns, bottom strip and tray).
function ivy_dashboard_builder_chip( $key, $w ) {
    $featured = $w['featured'] ?? '';
    $html  = '<div class="ivydb-widget" data-key="' . esc_attr( $key ) . '" style="--w-color:' . esc_attr( $w['color'] ?? '#cccccc' ) . '">';
    $html .= '<span class="ivydb-widget-drag">⠿</span>';
    $html .= '<span class="ivydb-widget-label">' . esc_html( $w['label'] ) . '</span>';
    if ( $featured ) $html .= '<span class="ivydb-widget-tag ivydb-widget-tag-' . esc_attr( $featured ) . '">featured</span>';
    if ( ! empty( $w['custom'] ) ) $html .= '<button class="ivydb-delete-widget" data-key="' . esc_attr( $key ) . '" title="Remove widget">✕</button>';
    return $html . '</div>';
}
function ivy_render_dashboard_builder() {
    $widgets  = ivy_dashboard_widgets();
    $layout   = ivy_dashboard_get_layout( true );
    $banner   = ivy_dashboard_get_banner( true );
    $nonce    = wp_create_nonce( 'ivy_dashboard_builder_nonce' );
    $ajax_url = admin_url( 'admin-ajax.php' );
    $placed   = array_merge( ...array_values( $layout ) );
    $tray     = array_filter( array_keys( $widgets ), fn($k) => !in_array($k, $placed, true) );
    // Resolve the actual permalink for the Preview Page link — don't guess
    // at home_url('/test/'), since custom permalink structures (e.g. this
    // site's "/index.php/%postname%/") make that guess wrong.
    $test_url = get_option( 'ivy_dashboard_test_url' );
    if ( ! $test_url ) {
        $test_pages = get_posts( [
            'name'        => 'test',
            'post_type'   => 'page',
            'post_status' => 'any',
            'numberposts' => 1,
        ] );
        $test_url = $test_pages ? get_permalink( $test_pages[0] ) : home_url( '/test/' );
    }
    ?>
    <div class="wrap ivydb-wrap">
        <h1 style="display:flex;align-items:center;gap:12px;">
            🏗️ Dashboard Builder
            <span style="font-size:13px;font-weight:400;color:#666;margin-left:4px;">Drag cards into the top row and columns · changes are saved as a draft until you push live</span>
        </h1>
        <div class="ivydb-toolbar">
            <button id="ivydb-save" class="button button-primary">💾 Save Draft</button>
            <button id="ivydb-push" class="button button-primary" style="background:#1e5f2b;border-color:#1e5f2b;">🚀 Push Live</button>
            <button id="ivydb-reset" class="button">↩ Reset to Default</button>
            <a href="<?php echo esc_url( add_query_arg( 'ivy_preview_draft', '1', $test_url ) ); ?>" target="_blank" class="button">👁 Preview Page (shows your draft)</a>
            <span id="ivydb-status" style="color:#666;font-size:13px;margin-left:8px;"></span>
        </div>
        <div class="ivydb-panel" id="ivydb-banner-panel">
            <div class="ivydb-panel-head">📢 Announcement Banner <span class="ivydb-hint">(full width, above the cards — auto-hides once the end date passes or the message is blank)</span></div>
            <div style="padding:14px;display:flex;flex-direction:column;gap:10px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Title <span style="font-weight:400;color:#888;">(shown as a bold header inside the banner — optional)</span></label>
                    <input type="text" id="ivydb-banner-title" value="<?php echo esc_attr( $banner['title'] ); ?>" placeholder="e.g. Board Elections Now Open" style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-size:13px;">
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Message <span style="font-weight:400;color:#888;">(line breaks are kept; <code>&lt;b&gt;bold&lt;/b&gt;</code> and <code>&lt;a href="..."&gt;</code> are allowed)</span></label>
                    <textarea id="ivydb-banner-message" rows="3" placeholder="e.g. Board member elections are coming up — nominate a candidate by Sept 5." style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-size:13px;font-family:inherit;"><?php echo esc_textarea( $banner['message'] ); ?></textarea>
                </div>
                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    <div style="flex:1;min-width:140px;">
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Link text</label>
                        <input type="text" id="ivydb-banner-link-text" value="<?php echo esc_attr( $banner['link_text'] ); ?>" placeholder="More info" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:4px;font-size:13px;">
                    </div>
                    <div style="flex:2;min-width:220px;">
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Link URL</label>
                        <input type="text" id="ivydb-banner-link-url" value="<?php echo esc_attr( $banner['link_url'] ); ?>" placeholder="https://…" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:4px;font-size:13px;">
                    </div>
                    <div style="flex:1;min-width:160px;">
                        <label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">End date <span style="font-weight:400;color:#888;">(auto-hides after)</span></label>
                        <input type="date" id="ivydb-banner-end-date" value="<?php echo esc_attr( $banner['end_date'] ); ?>" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:4px;font-size:13px;">
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <button id="ivydb-banner-save" class="button button-primary">💾 Save Draft</button>
                    <button id="ivydb-banner-push" class="button button-primary" style="background:#1e5f2b;border-color:#1e5f2b;">🚀 Push Live</button>
                    <button id="ivydb-banner-clear" class="button">Clear (draft)</button>
                    <span id="ivydb-banner-status" style="color:#666;font-size:13px;"></span>
                </div>
                <p style="font-size:11px;color:#888;margin:0;">Save Draft, then use the "Preview Page" link above to see it before it's public — Push Live to publish. Leave the message blank to hide the banner entirely once live; it disappears automatically the day after the end date (leave blank for no expiration).</p>
            </div>
        </div>
        <div class="ivydb-canvas">
            <div class="ivydb-panel">
                <div class="ivydb-panel-head">Top Row <span class="ivydb-hint">(4 cards side by side, all the same height)</span></div>
                <div style="padding:14px 14px 4px;">
                    <div class="ivydb-sortable ivydb-top-zone" id="ivydb-top" data-zone="top">
                        <?php foreach ( ($layout['top'] ?? []) as $key ):
                            if ( !isset($widgets[$key]) ) continue; echo ivy_dashboard_builder_chip( $key, $widgets[$key] );
                        endforeach; ?>
                    </div>
                </div>
                <p class="ivydb-note">Without room for 4 across, the top row goes 2 × 2: the 1st and 4th cards on top, the 2nd and 3rd under them. On a phone it's one column in that same order.</p>
            </div>
            <div class="ivydb-panel">
                <div class="ivydb-panel-head">Columns <span class="ivydb-hint">(3 columns under the top row — each stacks on its own, so there are no gaps)</span></div>
                <div class="ivydb-cols">
                    <?php foreach ( ['col1','col2','col3'] as $col ): ?>
                    <div class="ivydb-col-wrap">
                        <div class="ivydb-col-label">Column <?php echo substr($col,-1); ?></div>
                        <div class="ivydb-sortable ivydb-col-zone" id="ivydb-<?php echo $col; ?>" data-zone="<?php echo $col; ?>">
                            <?php foreach ( ($layout[$col] ?? []) as $key ):
                                if ( !isset($widgets[$key]) ) continue; echo ivy_dashboard_builder_chip( $key, $widgets[$key] );
                            endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="ivydb-note">On smaller screens the columns regroup themselves into 2, then 1. Nothing to set up.</p>
            </div>
            <div class="ivydb-panel">
                <div class="ivydb-panel-head">Bottom Strip <span class="ivydb-hint">(full width — below the columns)</span></div>
                <div style="padding:12px;">
                    <div class="ivydb-sortable ivydb-bottom-zone" id="ivydb-bottom" data-zone="bottom">
                        <?php foreach ( ($layout['bottom'] ?? []) as $key ):
                            if ( !isset($widgets[$key]) ) continue; echo ivy_dashboard_builder_chip( $key, $widgets[$key] );
                        endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="ivydb-bottom-row">
            <div class="ivydb-panel" style="flex:1">
                <div class="ivydb-panel-head">Available Widgets <span class="ivydb-hint">(drag into the layout above)</span></div>
                <div class="ivydb-tray ivydb-sortable" id="ivydb-tray" data-zone="tray">
                    <?php foreach ( $tray as $key ) echo ivy_dashboard_builder_chip( $key, $widgets[$key] ); ?>
                    <?php if (empty($tray)): ?><div style="color:#aaa;font-size:13px;padding:6px 0;font-style:italic;">All widgets are placed in the layout.</div><?php endif; ?>
                </div>
            </div>
            <div class="ivydb-panel" id="ivydb-add-panel" style="width:300px;flex-shrink:0;">
                <div class="ivydb-panel-head" id="ivydb-add-toggle" style="cursor:pointer;display:flex;align-items:center;justify-content:space-between;">
                    <span>➕ Add New Widget</span>
                    <span id="ivydb-add-arrow" style="font-size:11px;color:#aaa;">▼ expand</span>
                </div>
                <div id="ivydb-add-form" style="display:none;padding:14px;flex-direction:column;gap:10px;">
                    <div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Label</label><input type="text" id="ivydb-new-label" placeholder="e.g. Sales Goals" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:4px;font-size:13px;"></div>
                    <div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Shortcode tag</label><input type="text" id="ivydb-new-sc" placeholder="e.g. ivy_sales_goals" style="width:100%;padding:6px 8px;border:1px solid #ccc;border-radius:4px;font-size:13px;"><p style="font-size:11px;color:#888;margin:3px 0 0;">Without brackets — e.g. <code>ivy_sales_goals</code></p></div>
                    <div><label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;">Accent color</label><input type="color" id="ivydb-new-color" value="#5b84c9" style="width:100%;height:34px;border:1px solid #ccc;border-radius:4px;padding:2px;cursor:pointer;"></div>
                    <div id="ivydb-add-error" style="display:none;color:#c62828;font-size:12px;"></div>
                    <button id="ivydb-add-btn" class="button button-primary" style="width:100%;">Add Widget</button>
                </div>
            </div>
        </div>
    </div>
    <style>
    .ivydb-wrap { max-width: 1400px; }
    .ivydb-toolbar { display:flex; align-items:center; gap:8px; margin: 16px 0; padding: 14px 18px; background:#fff; border:1px solid #ddd; border-radius:8px; flex-wrap:wrap; }
    .ivydb-canvas { margin-bottom: 16px; }
    .ivydb-bottom-row { display:flex; gap:16px; align-items:flex-start; }
    .ivydb-panel { background:#fff; border:1px solid #ddd; border-radius:8px; overflow:hidden; margin-bottom:16px; }
    .ivydb-panel-head { padding:10px 16px; background:#f6f7f7; border-bottom:1px solid #ddd; font-weight:600; font-size:13px; }
    .ivydb-hint { font-weight:400; color:#888; font-size:12px; margin-left:6px; }
    .ivydb-tray { padding:10px; display:flex; flex-direction:row; flex-wrap:wrap; gap:8px; min-height:50px; align-content:flex-start; }
    .ivydb-widget { display:flex; align-items:center; gap:8px; padding:8px 10px; border-radius:6px; background: color-mix(in srgb, var(--w-color) 40%, #fff); border: 1.5px solid var(--w-color); cursor:grab; user-select:none; font-size:13px; transition: box-shadow .15s, transform .15s; }
    .ivydb-widget:active { cursor:grabbing; }
    .ivydb-widget.sortable-ghost { opacity:0.35; }
    .ivydb-widget.sortable-chosen { box-shadow:0 4px 16px rgba(0,0,0,.15); transform:scale(1.02); }
    .ivydb-widget-drag { color:#aaa; font-size:16px; flex-shrink:0; cursor:grab; }
    .ivydb-widget-label { flex:1; font-weight:500; }
    .ivydb-widget-tag { font-size:10px; font-weight:600; color:#fff; padding:1px 7px; border-radius:10px; flex-shrink:0; }
    .ivydb-widget-tag-cx   { background:#0a6b7d; }
    .ivydb-widget-tag-leaf { background:#22662f; }
    .ivydb-top-zone { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; min-height:60px; padding:10px; border:2px dashed #ccc; border-radius:8px; background:#fafafa; }
    .ivydb-top-zone > .ivydb-widget:nth-child(n+5) { box-shadow: 0 0 0 2px #d63638; }
    .ivydb-top-zone > .ivydb-widget:nth-child(n+5)::after { content:'5th+ wraps to a new row'; font-size:10px; font-weight:600; color:#d63638; margin-left:auto; flex-shrink:0; }
    .ivydb-cols { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; padding:14px 14px 4px; }
    .ivydb-col-zone { display:flex; flex-direction:column; gap:8px; min-height:140px; padding:10px; border:2px dashed #ccc; border-radius:8px; background:#fafafa; }
    .ivydb-bottom-zone { display:flex; flex-wrap:wrap; gap:8px; min-height:50px; padding:10px; border:2px dashed #ccc; border-radius:8px; background:#fafafa; }
    .ivydb-note { margin:6px 14px 14px; font-size:12px; color:#777; }
    @media (max-width: 1100px) { .ivydb-cols, .ivydb-top-zone { grid-template-columns:1fr 1fr; } }
    .ivydb-col-wrap { display:flex; flex-direction:column; gap:6px; }
    .ivydb-col-label { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:1px; color:#999; margin-bottom:2px; }
    .ivydb-delete-widget { background: none; border: none; color: #aaa; cursor: pointer; font-size: 13px; padding: 0 2px; line-height: 1; flex-shrink: 0; transition: color .15s; }
    .ivydb-delete-widget:hover { color: #e74c3c; }
    .ivydb-ghost    { opacity:0.3; background:#e8f0fe !important; border:2px dashed #2271b1 !important; }
    .ivydb-chosen   { box-shadow:0 4px 16px rgba(0,0,0,.2); transform:scale(1.02); }
    .ivydb-dragging { opacity:0.8; cursor:grabbing !important; }
    </style>
    <script>
    jQuery(document).ready(function($) {
        var nonce   = '<?php echo esc_js($nonce); ?>';
        var ajaxUrl = '<?php echo esc_js($ajax_url); ?>';
        var widgets = <?php echo json_encode($widgets); ?>;
        var sortableInstances = {};
        function initSortable(id) {
            var el = document.getElementById(id);
            if (!el) return;
            if (sortableInstances[id]) sortableInstances[id].destroy();
            sortableInstances[id] = new Sortable(el, {
                group: 'ivydb', animation: 150,
                ghostClass: 'ivydb-ghost', chosenClass: 'ivydb-chosen', dragClass: 'ivydb-dragging',
                onEnd: function(evt) {
                    // Any card can go in any column — there are no zones anymore.
                    setStatus('Unsaved changes — click Save Draft');
                }
            });
        }
        var zones = ['top','col1','col2','col3','bottom'];
        ['ivydb-tray'].concat(zones.map(function(z) { return 'ivydb-' + z; })).forEach(initSortable);
        function collectLayout() {
            var layout = {};
            zones.forEach(function(z) {
                layout[z] = [];
                $('#ivydb-' + z + ' .ivydb-widget').each(function() { layout[z].push($(this).data('key')); });
            });
            return layout;
        }
        function setStatus(msg, color) { $('#ivydb-status').text(msg).css('color', color || '#666'); }
        $('#ivydb-add-toggle').on('click', function() {
            var $form = $('#ivydb-add-form');
            var open = $form.is(':visible');
            $form.slideToggle(200);
            $('#ivydb-add-arrow').text(open ? '▼ expand' : '▲ collapse');
        });
        $('#ivydb-add-btn').on('click', function() {
            var label = $.trim($('#ivydb-new-label').val());
            var sc    = $.trim($('#ivydb-new-sc').val());
            var color = $('#ivydb-new-color').val();
            var $err  = $('#ivydb-add-error').hide();
            if (!label) { $err.text('Please enter a label.').show(); return; }
            if (!sc)    { $err.text('Please enter a shortcode tag.').show(); return; }
            var $btn = $(this).prop('disabled', true).text('Adding…');
            $.post(ajaxUrl, { action: 'ivy_add_custom_widget', nonce: nonce, label: label, shortcode: sc, color: color }, function(r) {
                $btn.prop('disabled', false).text('Add Widget');
                if (!r.success) { $err.text(r.data || 'Failed.').show(); return; }
                var w = r.data;
                var html = '<div class="ivydb-widget" data-key="' + w.key + '" style="--w-color:' + w.color + '">'
                    + '<span class="ivydb-widget-drag">⠿</span>'
                    + '<span class="ivydb-widget-label">' + $('<div>').text(w.label).html() + '</span>'
                    + '<button class="ivydb-delete-widget" data-key="' + w.key + '" title="Remove widget">✕</button>'
                    + '</div>';
                $('#ivydb-tray').append(html);
                initSortable('ivydb-tray');
                $('#ivydb-new-label, #ivydb-new-sc').val('');
                $('#ivydb-new-color').val('#5b84c9');
                widgets[w.key] = w;
                setStatus('Widget added — drag it into position and Save Draft');
            });
        });
        $(document).on('click', '.ivydb-delete-widget', function(e) {
            e.stopPropagation();
            var key   = $(this).data('key');
            var label = $(this).closest('.ivydb-widget').find('.ivydb-widget-label').text();
            if (!confirm('Remove "' + label + '" from the builder? This cannot be undone.')) return;
            var $item = $(this).closest('.ivydb-widget');
            $.post(ajaxUrl, { action: 'ivy_delete_custom_widget', nonce: nonce, key: key }, function(r) {
                if (r.success) { $item.remove(); delete widgets[key]; setStatus('Widget removed.'); }
                else { setStatus('❌ Could not remove widget.', '#c62828'); }
            });
        });
        $('#ivydb-save').on('click', function() {
            var $btn = $(this).prop('disabled', true).text('Saving…');
            $.post(ajaxUrl, { action: 'ivy_save_dashboard_layout', nonce: nonce, layout: JSON.stringify(collectLayout()) }, function(r) {
                $btn.prop('disabled', false).text('💾 Save Draft');
                if (r.success) setStatus('✅ Draft saved — click Push Live to update the dashboard', '#2e7d32');
                else setStatus('❌ ' + (r.data || 'Save failed'), '#c62828');
            });
        });
        $('#ivydb-push').on('click', function() {
            var $btn = $(this).prop('disabled', true).text('Pushing…');
            $.post(ajaxUrl, { action: 'ivy_save_dashboard_layout', nonce: nonce, layout: JSON.stringify(collectLayout()), push: '1' }, function(r) {
                $btn.prop('disabled', false).text('🚀 Push Live');
                if (r.success) setStatus('🚀 Live! The dashboard has been updated.', '#2e7d32');
                else setStatus('❌ ' + (r.data || 'Push failed'), '#c62828');
            });
        });
        function bannerStatus(msg, color) { $('#ivydb-banner-status').text(msg).css('color', color || '#666'); }
        function collectBanner() {
            return {
                title: $('#ivydb-banner-title').val(),
                message: $('#ivydb-banner-message').val(),
                link_text: $('#ivydb-banner-link-text').val(),
                link_url: $('#ivydb-banner-link-url').val(),
                end_date: $('#ivydb-banner-end-date').val()
            };
        }
        $('#ivydb-banner-save').on('click', function() {
            var $btn = $(this).prop('disabled', true).text('Saving…');
            $.post(ajaxUrl, $.extend({ action: 'ivy_save_dashboard_banner', nonce: nonce }, collectBanner()), function(r) {
                $btn.prop('disabled', false).text('💾 Save Draft');
                if (r.success) bannerStatus('✅ Draft saved — use Preview Page to check it, then Push Live to publish.', '#2e7d32');
                else bannerStatus('❌ ' + (r.data || 'Save failed'), '#c62828');
            });
        });
        $('#ivydb-banner-push').on('click', function() {
            var $btn = $(this).prop('disabled', true).text('Pushing…');
            $.post(ajaxUrl, $.extend({ action: 'ivy_save_dashboard_banner', nonce: nonce, push: '1' }, collectBanner()), function(r) {
                $btn.prop('disabled', false).text('🚀 Push Live');
                if (r.success) bannerStatus('🚀 Live! The banner has been updated.', '#2e7d32');
                else bannerStatus('❌ ' + (r.data || 'Push failed'), '#c62828');
            });
        });
        $('#ivydb-banner-clear').on('click', function() {
            if (!confirm('Clear the banner draft? You still need to Push Live to remove it from the live dashboard.')) return;
            $('#ivydb-banner-title, #ivydb-banner-message, #ivydb-banner-link-text, #ivydb-banner-link-url, #ivydb-banner-end-date').val('');
            var $btn = $(this).prop('disabled', true);
            $.post(ajaxUrl, { action: 'ivy_save_dashboard_banner', nonce: nonce, title: '', message: '', link_text: '', link_url: '', end_date: '' }, function(r) {
                $btn.prop('disabled', false);
                if (r.success) bannerStatus('Draft cleared — Push Live to remove the banner from the live dashboard.', '#666');
                else bannerStatus('❌ Could not clear banner.', '#c62828');
            });
        });
        $('#ivydb-reset').on('click', function() {
            if (!confirm('Reset to default layout? This will discard any unsaved changes.')) return;
            var $btn = $(this).prop('disabled', true).text('Resetting…');
            $.post(ajaxUrl, { action: 'ivy_reset_dashboard_layout', nonce: nonce }, function(r) {
                $btn.prop('disabled', false).text('↩ Reset to Default');
                if (r.success) location.reload();
                else setStatus('❌ Reset failed', '#c62828');
            });
        });
    });
    </script>
    <?php
}
// ── [ivy_dashboard_v2] shortcode — full CSS from original extra-shortcodes.php
add_shortcode('ivy_dashboard_v2', function() {
    if (is_admin()) return '<div style="padding:10px;border:1px dashed #ccc;border-radius:6px;">Dashboard V2 — frontend only</div>';
    $user_id = get_current_user_id();
    $name    = '';
    if ($user_id) {
        $u    = wp_get_current_user();
        $name = $u->display_name;
    }
    $hour = (int) current_time('G');
    if ($hour < 12)      $gword = 'Good morning';
    elseif ($hour < 17)  $gword = 'Good afternoon';
    else                 $gword = 'Good evening';
    // Admins hitting the preview link (Dashboard Builder's "Preview Page"
    // button) see the unpublished draft layout; everyone else always gets
    // the live layout, same as before.
    $ivd2_show_draft = ! empty( $_GET['ivy_preview_draft'] ) && current_user_can( 'manage_options' );
    $ivd2_layout  = ivy_dashboard_get_layout( $ivd2_show_draft );
    $ivd2_widgets = ivy_dashboard_widgets();
    $ivd2_banner  = ivy_dashboard_get_banner( $ivd2_show_draft );
    $ivd2_banner_live = ivy_dashboard_banner_is_live( $ivd2_banner );
    // Every widget renders as the same card: a header bar + body. Featured
    // widgets (CX Hero, Daily Leaf) get the bold full-color look; all
    // others are white with the widget's color as an accent stripe.
    $ivd2_icons = [
        'cx'   => '<svg class="ivd2-head-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 3l7 3v5c0 5-3 8.5-7 10-4-1.5-7-5-7-10V6z"/></svg>',
        'leaf' => '<svg class="ivd2-head-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 19c0-8 6-14 15-14 0 9-6 15-14 15"/><path d="M5 19c3-4 6-7 10-9"/></svg>',
    ];
    $ivd2_render = function($key) use ($ivd2_widgets, $ivd2_icons) {
        if (!isset($ivd2_widgets[$key])) return;
        $w        = $ivd2_widgets[$key];
        $sc       = $w['shortcode'];
        $css      = $w['css_class'] ?? '';
        $label    = esc_html($w['label']);
        $featured = $w['featured'] ?? '';
        $classes  = 'ivd2-card ' . $css . ( $featured ? ' ivd2-featured ivd2-featured-' . $featured : '' );
        $style    = $featured ? '' : ' style="--ivd2-accent:' . esc_attr($w['color'] ?? '#94a3b8') . '"';
        echo '<div class="' . esc_attr($classes) . '" data-widget-key="' . esc_attr($key) . '"' . $style . '>';
        // Today at Ivy gets a ↻ refresh button in its header (see today-summary.php)
        $head_extra = ($key === 'today' && function_exists('ivy_today_refresh_button')) ? ivy_today_refresh_button('head') : '';
        $icon       = $featured ? ( $ivd2_icons[ $featured ] ?? '' ) : '';
        echo '<div class="ivd2-card-head"><span class="ivd2-card-title">' . $icon . $label . '</span>' . $head_extra . '</div>';
        if ($key === 'photo') {
            add_filter('posts_orderby', function($orderby, $query) {
                if ($query->get('orderby') === 'rand') $orderby = 'RAND(' . wp_rand(1,99999) . ')';
                return $orderby;
            }, 10, 2);
        }
        $body_class = 'ivd2-card-body' . ($key === 'whos_out' ? ' ivd2-out-body' : '');
        echo '<div class="' . $body_class . '">' . do_shortcode('[' . $sc . ']') . '</div>';
        echo '</div>';
    };
    ob_start(); ?>
    <style>
    .ivd2-wrap *, .ivd2-wrap *::before, .ivd2-wrap *::after { box-sizing: border-box; }
    .ivd2-wrap {
        width: 100%;
        font-family: 'Inter', 'Roboto', system-ui, sans-serif;
        background: #f1f5f9;
        padding: 16px;
        border-radius: var(--ivy-card-radius, 12px);
    }
    /* ── Announcement banner ───────────────────────────── */
    .ivd2-banner-wrap { margin-bottom: 14px; }
    /* Static "Announcement:" label — always shown above the box, regardless
       of whether this particular announcement has its own title. */
    .ivd2-banner-label { display: none; }
    .ivd2-banner { position: relative; display: flex; flex-direction: column; align-items: center; gap: 8px; width: 100%; border-radius: 14px; padding: 13px 40px; background: #ffffff; border: 2px solid #1e5f2b; box-shadow: 0 2px 10px rgba(0,0,0,.06); text-align: center; }
    .ivd2-banner-dismiss { position: absolute; top: 8px; right: 10px; background: none; border: none; font-size: 18px; line-height: 1; color: rgba(0,0,0,.35); cursor: pointer; padding: 4px 6px; border-radius: 6px; transition: background .15s, color .15s; }
    .ivd2-banner-dismiss:hover { background: rgba(0,0,0,.06); color: rgba(0,0,0,.65); }
    .ivd2-banner-collapsed { display: block; width: 100%; background: rgba(30,95,43,.08); border: 1px dashed #1e5f2b; border-radius: 10px; padding: 7px 14px; font-size: 13px; font-weight: 600; color: #1e5f2b; cursor: pointer; text-align: center; transition: background .15s; }
    .ivd2-banner-collapsed:hover { background: rgba(30,95,43,.16); }
    /* Per-announcement title, set via the "Title" field in the builder —
       optional, bold, sits inside the box above the message. */
    .ivd2-banner-title-bar { font-size: 16px; font-weight: 700; color: #1e5f2b; }
    .ivd2-banner-row { display: flex; align-items: flex-start; justify-content: flex-start; flex-wrap: wrap; gap: 10px 16px; width: 100%; }
    .ivd2-banner-msg { color: #1e1e1e; font-size: 15px; font-weight: 400; line-height: 1.5; text-align: left; flex: 1 1 100%; }
    .ivd2-banner-msg b, .ivd2-banner-msg strong { font-weight: 700; }
    /* Rich content (tables/lists) pasted into the Message field survives
       wp_kses_post, but needs its own styling to look intentional inside
       the banner rather than like unstyled pasted HTML. */
    .ivd2-banner-msg p { margin: 0 0 10px; }
    .ivd2-banner-msg p:last-child { margin-bottom: 0; }
    .ivd2-banner-msg table { width: 100%; border-collapse: collapse; margin: 8px 0; border: 1px solid rgba(30,95,43,.3); }
    .ivd2-banner-msg table td, .ivd2-banner-msg table th { border: 1px solid rgba(30,95,43,.25); padding: 10px 14px; vertical-align: top; font-size: 14px; text-align: left; }
    .ivd2-banner-msg table th { background: rgba(30,95,43,.06); font-weight: 700; }
    .ivd2-banner-msg ul, .ivd2-banner-msg ol { margin: 6px 0 10px 22px; padding: 0; }
    .ivd2-banner-msg li { margin-bottom: 4px; }
    .ivd2-banner-link { flex-shrink: 0; color: #fff; background: #1e5f2b; font-size: 13px; font-weight: 700; padding: 7px 16px; border-radius: 20px; text-decoration: none; white-space: nowrap; transition: background .15s, transform .15s, box-shadow .15s; }
    .ivd2-banner-link:hover { background: #164a21; transform: translateY(-1px); box-shadow: 0 3px 10px rgba(0,0,0,.15); color: #fff; }
    @media (max-width: 640px) {
        .ivd2-banner { padding: 12px 16px; }
        .ivd2-banner-msg table, .ivd2-banner-msg tbody, .ivd2-banner-msg tr, .ivd2-banner-msg td, .ivd2-banner-msg th { display: block; width: 100% !important; }
        .ivd2-banner-msg td, .ivd2-banner-msg th { border-bottom: none; margin-bottom: 6px; }
    }
    /* ── Greeting ─────────────────────────────────────── */
    .ivd2-greeting-bar { border-radius: 20px; padding: 4px 0; margin-bottom: 14px; }
    .ivd2-greeting-bar .ivy-greeting-wrapper,
    .ivd2-greeting-bar .ivy-greeting-container { background: none !important; }
    .ivd2-greeting-bar .ivy-greeting-container { gap: 12px; }
    .ivd2-greeting-bar .ivy-greeting { font-size: 1.5rem !important; font-weight: 300 !important; margin: 0 !important; line-height: 1.3 !important; }
    .ivd2-greeting-bar .ivy-greeting-hidden { min-height: 0 !important; }
    /* ── 4-col strip ──────────────────────────────────── */
    .ivd2-wrap, .ivd2-wrap * { font-size: max(14px, 1em); }
    .ivd2-strip-label { display: block; font-size: 14px; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px; color: #000000; text-align: center; padding: 10px 16px 9px; background: rgba(0,0,0,.06); border-bottom: 1px solid rgba(0,0,0,.07); }
    .ivd2-strip-body { padding: 12px 16px; }
    .ivd2-strip-row { display: flex; justify-content: space-between; align-items: center; padding: 5px 0; border-bottom: 1px solid rgba(0,0,0,.07); font-size: 14px; color: #1e293b; font-weight: 500; }
    .ivd2-strip-row:last-child { border-bottom: none; }
    .ivd2-spill { font-size: 14px; font-weight: 700; padding: 2px 8px; border-radius: 20px; background: rgba(0,0,0,.1); color: rgba(0,0,0,.55); white-space: nowrap; flex-shrink: 0; }
    .ivd2-book-btn { margin-top: 10px; width: 100%; padding: 8px; border-radius: 12px; background: #2c3e50; color: #fff; border: none; font-size: 14px; font-weight: 600; cursor: pointer; transition: background .2s; }
    .ivd2-book-btn:hover { background: #1a252f; }
    /* ── My Schedule strip col ─────────────────────────── */
    /* 2026-09-22: two lines per meeting instead of one crammed line —
       line 1 is the time (the IN-PERSON/VIRTUAL/EVENT badge is dropped
       entirely, per request), line 2 is the title + location together.
       div:nth-child(1) forced to flex-basis:100% breaks the row after it,
       so nth-child(2) and nth-child(3) wrap onto the same second line. */
    .ivd2-col-schedule .mrb-booking-item { padding: 6px 0 !important; border-bottom: 1px solid rgba(0,0,0,.1) !important; display: flex !important; align-items: baseline !important; gap: 6px !important; flex-wrap: wrap !important; }
    .ivd2-col-schedule .mrb-booking-item:last-child { border-bottom: none !important; }
    .ivd2-col-schedule .mrb-booking-item > div:nth-child(1) { flex: 0 0 100% !important; font-size: 14px !important; font-weight: 700 !important; color: rgba(0,0,0,.5) !important; white-space: nowrap !important; margin-bottom: 2px !important; }
    .ivd2-col-schedule .mrb-booking-item > div:nth-child(1) span { display: none !important; }
    .ivd2-col-schedule .mrb-booking-item > div:nth-child(2) { font-size: 14px !important; font-weight: 600 !important; color: #1e293b !important; line-height: 1.2 !important; flex: 1 1 auto !important; min-width: 0 !important; white-space: nowrap !important; overflow: hidden !important; text-overflow: ellipsis !important; }
    .ivd2-col-schedule .mrb-booking-item > div:nth-child(3) { font-size: 14px !important; font-style: normal !important; color: rgba(0,0,0,.45) !important; white-space: nowrap !important; flex-shrink: 0 !important; margin-top: 0 !important; }
    .ivd2-col-schedule .mrb-dash-agenda { display: none !important; }
    .ivd2-col-schedule .dash-card-content > div:first-child { margin-bottom: 8px !important; }
    .ivd2-col-schedule .dash-card-content > div:first-child > div:first-child { font-size: 14px !important; margin-bottom: 6px !important; }
    .ivd2-col-schedule .mrb-nav-btn, .ivd2-col-schedule .mrb-today-link { font-size: 14px !important; padding: 3px 10px !important; }
    .ivd2-col-schedule .ivy-main-btn { padding: 8px 12px !important; font-size: 14px !important; border-radius: 10px !important; margin-top: 10px !important; }
    .ivd2-col-schedule [style*="margin-top: 25px"] { margin-top: 10px !important; }
    .ivd2-mrb-open-toggle { width: 100%; background: rgba(0,0,0,.07); border: none; border-radius: 8px; padding: 7px 10px; font-size: 14px; font-weight: 600; color: rgba(0,0,0,.55); cursor: pointer; text-align: left; margin-top: 8px; display: flex; align-items: center; justify-content: space-between; transition: background .15s; }
    .ivd2-mrb-open-toggle:hover { background: rgba(0,0,0,.12); }
    .ivd2-mrb-open-badge { background: #2c3e50; color: #fff; font-size: 12px; font-weight: 700; padding: 1px 7px; border-radius: 10px; margin-left: 6px; }
    .ivd2-col-schedule p[style*="padding: 30px"] { padding: 10px 0 !important; font-size: 14px !important; }
    .ivd2-col-leaf .ilh-wrap { display: block !important; }
    .ivd2-col-leaf .ilh-card { background: transparent !important; border-radius: 0 !important; padding: 0 !important; max-width: 100% !important; text-align: left !important; color: #fff !important; box-shadow: none !important; }
    .ivd2-col-leaf .ilh-label        { display: none !important; }
    .ivd2-col-leaf .ilh-title        { font-size: 14px !important; margin-bottom: 6px !important; color: #fff !important; font-weight: 600 !important; }
    .ivd2-col-leaf .ilh-quote        { font-size: 14px !important; line-height: 1.55 !important; color: rgba(255,255,255,.92) !important; margin-bottom: 6px !important; }
    .ivd2-col-leaf .ilh-sender       { font-size: 14px !important; color: rgba(255,255,255,.65) !important; margin-bottom: 10px !important; }
    .ivd2-col-leaf .ilh-reactions    { justify-content: flex-start !important; margin-bottom: 10px !important; }
    .ivd2-col-leaf .ilh-reaction-btn { font-size: 14px !important; padding: 4px 10px !important; }
    .ivd2-col-leaf .ilh-add-btn      { font-size: 14px !important; height: 30px !important; padding: 0 10px !important; }
    .ivd2-col-leaf .ilh-actions      { justify-content: flex-start !important; padding-top: 10px !important; margin-top: 6px !important; }
    .ivd2-col-leaf .ilh-btn          { font-size: 14px !important; padding: 6px 14px !important; }
    /* ── Layout + card look (2026-11-16) ─────────────────────────────
       Top row: 4 cards side by side, all the same height. When there
       isn't room for 4, it goes 2 × 2 with the 1st and 4th cards (My
       Schedule, Today at Ivy) on top and the middle two (the featured
       cards) under them; on a phone, one column in that same order.
       Below: 3 columns that each stack on their own (no row alignment,
       so a short card never leaves a gap). initColumnReflow() regroups
       them into 2 or 1 columns on narrower screens. Sizes go by the
       dashboard's own width (container queries), not the window's. */
    .ivd2-wrap { container: ivd2 / inline-size; }
    .ivd2-top { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; align-items: stretch; margin-bottom: 16px; }
    .ivd2-top > .ivd2-card { height: 100%; }
    .ivd2-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; align-items: start; }
    .ivd2-col { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    .ivd2-grid[data-cols="2"] { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .ivd2-grid[data-cols="1"] { grid-template-columns: minmax(0, 1fr); }
    .ivd2-grid[data-cols="2"] > .ivd2-col:nth-child(n+3),
    .ivd2-grid[data-cols="1"] > .ivd2-col:nth-child(n+2) { display: none; }
    @container ivd2 (max-width: 900px) {
        .ivd2-top { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .ivd2-top > .ivd2-card:nth-child(1) { order: 1; }
        .ivd2-top > .ivd2-card:nth-child(4) { order: 2; }
        .ivd2-top > .ivd2-card:nth-child(2) { order: 3; }
        .ivd2-top > .ivd2-card:nth-child(3) { order: 4; }
        .ivd2-top > .ivd2-card:nth-child(n+5) { order: 5; }
        .ivd2-grid:not([data-cols]) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @container ivd2 (max-width: 600px) {
        .ivd2-top { grid-template-columns: minmax(0, 1fr); }
        .ivd2-top > .ivd2-card { height: auto; }
        .ivd2-grid:not([data-cols]) { grid-template-columns: minmax(0, 1fr); }
    }

    /* Standard card: white, thin border, colored accent stripe on top. */
    .ivd2-wrap .ivd2-card { background: #ffffff; border: 1px solid #dde4ec; border-radius: 16px; box-shadow: 0 1px 3px rgba(15,23,42,.05); color: #1c2430; }
    .ivd2-wrap .ivd2-card:hover { transform: none; box-shadow: 0 4px 14px rgba(15,23,42,.08); }
    .ivd2-wrap .ivd2-card-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left; padding: 11px 16px 10px; font-size: 13px; font-weight: 700; letter-spacing: 1.2px; text-transform: uppercase; color: #2b3a4a; background: #ffffff; border-top: 4px solid var(--ivd2-accent, #94a3b8); border-bottom: 1px solid #eef1f4; }
    .ivd2-card-title { display: inline-flex; align-items: center; gap: 8px; }
    .ivd2-wrap .ivd2-card-body { padding: 14px 16px; }
    .ivd2-card-involved.ivd2-card > .ivd2-card-head { border-radius: 16px 16px 0 0; }
    .ivd2-card-involved.ivd2-card > .ivd2-card-body { border-radius: 0 0 16px 16px; }

    /* Featured cards: CX Hero (teal + gold) and Daily Leaf (green). */
    .ivd2-wrap .ivd2-featured { position: relative; border: none; color: #ffffff; overflow: hidden; }
    .ivd2-wrap .ivd2-featured-cx   { background: #0a6b7d; box-shadow: 0 10px 28px rgba(8,83,98,.28); }
    .ivd2-wrap .ivd2-featured-leaf { background: #22662f; box-shadow: 0 10px 28px rgba(23,79,34,.26); }
    .ivd2-wrap .ivd2-featured:hover { box-shadow: 0 12px 32px rgba(15,23,42,.24); }
    .ivd2-wrap .ivd2-featured > .ivd2-card-head { justify-content: center; color: #ffffff; border: none; font-size: 14px; font-weight: 800; letter-spacing: 1.6px; }
    .ivd2-wrap .ivd2-featured-cx   > .ivd2-card-head { background: #08525f; }
    .ivd2-wrap .ivd2-featured-leaf > .ivd2-card-head { background: #174f22; }
    .ivd2-featured-cx   .ivd2-head-icon { color: #f6d98f; }
    .ivd2-featured-leaf .ivd2-head-icon { color: #b9e4a8; }
    .ivd2-wrap .ivd2-featured > .ivd2-card-body { position: relative; z-index: 1; padding: 16px 18px 18px; color: #ffffff; }
    /* Faint watermark in the corner */
    .ivd2-featured::after { content: ''; position: absolute; right: -34px; bottom: -44px; width: 190px; height: 190px; opacity: .08; pointer-events: none; background-repeat: no-repeat; background-size: contain; }
    .ivd2-featured-cx::after   { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='1'%3E%3Cpath d='M12 3l7 3v5c0 5-3 8.5-7 10-4-1.5-7-5-7-10V6z'/%3E%3Cpath d='M12 8l1.3 2.7 3 .4-2.2 2.1.5 3-2.6-1.4-2.6 1.4.5-3-2.2-2.1 3-.4z'/%3E%3C/svg%3E"); }
    .ivd2-featured-leaf::after { background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='1'%3E%3Cpath d='M5 19c0-8 6-14 15-14 0 9-6 15-14 15'/%3E%3Cpath d='M5 19c3-4 6-7 10-9'/%3E%3C/svg%3E"); }

    /* Daily Leaf contents, restyled to match the CX Hero card. */
    .ivd2-col-leaf .ilh-wrap { display: block !important; }
    .ivd2-col-leaf .ilh-card { background: transparent !important; border-radius: 0 !important; padding: 0 !important; max-width: 100% !important; text-align: left !important; color: #fff !important; box-shadow: none !important; border: none !important; }
    .ivd2-col-leaf .ilh-label        { display: none !important; }
    .ivd2-col-leaf .ilh-title        { font-size: 21px !important; line-height: 1.2 !important; margin: 0 0 10px !important; color: #fff !important; font-weight: 800 !important; }
    .ivd2-col-leaf .ilh-quote        { font-size: 15px !important; line-height: 1.5 !important; font-style: italic !important; color: #f1faf2 !important; background: rgba(0,0,0,.18) !important; border: none !important; border-radius: 12px !important; padding: 12px 14px !important; margin: 0 0 8px !important; }
    .ivd2-col-leaf .ilh-sender       { font-size: 13px !important; color: #cfe7d3 !important; margin: 0 0 12px !important; }
    .ivd2-col-leaf .ilh-reactions    { justify-content: flex-start !important; flex-wrap: wrap !important; gap: 6px !important; margin: 0 !important; padding-top: 12px !important; border-top: 1px solid rgba(255,255,255,.16) !important; }
    .ivd2-col-leaf .ilh-reaction-btn { font-size: 13px !important; font-weight: 600 !important; padding: 4px 10px !important; color: #fff !important; background: rgba(255,255,255,.14) !important; border: 1px solid rgba(255,255,255,.22) !important; border-radius: 999px !important; }
    .ivd2-col-leaf .ilh-reaction-btn.reacted { background: rgba(255,255,255,.26) !important; border-color: #b9e4a8 !important; }
    .ivd2-col-leaf .ilh-add-btn      { font-size: 13px !important; font-weight: 600 !important; height: auto !important; padding: 4px 10px !important; color: #fff !important; background: transparent !important; border: 1px dashed rgba(255,255,255,.45) !important; border-radius: 999px !important; }
    .ivd2-col-leaf .ilh-actions      { display: flex !important; justify-content: flex-end !important; align-items: center !important; gap: 12px !important; padding-top: 12px !important; margin-top: 0 !important; border: none !important; }
    .ivd2-col-leaf .ilh-btn          { font-size: 13px !important; padding: 8px 14px !important; border-radius: 8px !important; }
    .ivd2-col-leaf .ilh-btn-submit   { order: 2; background: #b9e4a8 !important; color: #1c3d22 !important; border: none !important; font-weight: 700 !important; }
    .ivd2-col-leaf .ilh-btn-board    { order: 1; background: transparent !important; color: #fff !important; border: none !important; padding-left: 0 !important; padding-right: 0 !important; font-weight: 600 !important; }

    /* CX Hero contents sit straight on the teal card (no box-in-a-box). */
    .ivd2-card-cx-hero .cxh-card { background: transparent; padding: 0; border-radius: 0; box-shadow: none; max-width: none; }
    /* .ivd2-wrap * forces a 14px minimum font size; give the CX Hero card
       its own sizes back. */
    .ivd2-wrap .cxh-card .cxh-avatar { font-size: 20px; }
    .ivd2-wrap .cxh-card .cxh-clamp, .ivd2-wrap .cxh-card .cxh-emoji { font-size: 15px; }
    .ivd2-wrap .cxh-card .cxh-tag, .ivd2-wrap .cxh-card .cxh-date, .ivd2-wrap .cxh-card .cxh-count { font-size: 12px; }
    .ivd2-wrap .cxh-card .cxh-by, .ivd2-wrap .cxh-card .cxh-more, .ivd2-wrap .cxh-card .cxh-link,
    .ivd2-wrap .cxh-card .cxh-btn, .ivd2-wrap .cxh-card .cxh-react-btn, .ivd2-wrap .cxh-card .cxh-react-add { font-size: 13px; }
    .ivd2-wrap .cxh-card .cxh-picker .cxh-picker-emoji { font-size: 20px; }
    /* ── Cards ────────────────────────────────────────── */
    .ivd2-card { border-radius: 18px; box-shadow: 0 2px 10px rgba(0,0,0,.08); overflow: hidden; transition: transform .2s, box-shadow .2s; display: flex; flex-direction: column; }
    /* overflow:visible so the club/committee modals aren't clipped by the
       card — but that also removes the corner-clipping that normally
       makes border-radius show, so round the head/body directly instead. */
    .ivd2-card-involved { overflow: visible !important; }
    .ivd2-card-involved.ivd2-card > .ivd2-card-head { border-radius: 18px 18px 0 0; }
    .ivd2-card-involved.ivd2-card > .ivd2-card-body { border-radius: 0 0 18px 18px; }
    .ivd2-card:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,.12); }
    /* Today at Ivy's Add Entry modal is position:fixed — but a CSS
       transform on an ancestor (like the hover-lift above) makes that
       ancestor the containing block for fixed descendants instead of the
       viewport, so the modal was getting trapped inside this card and
       popping in/out as the mouse crossed the hover boundary. No other
       card holds a fixed-position modal, so only this one needs the lift
       effect turned off. */
    .ivd2-card-today-summary:hover { transform: none; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
    .ivd2-card-head { padding: 10px 16px 9px; font-size: 14px; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px; color: #000; text-align: center; background: rgba(0,0,0,.06); border-bottom: 1px solid rgba(0,0,0,.07); display: block; }
    .ivd2-card-body { padding: 14px 18px; flex: 1; }
    .ivd2-card-head, .ivd2-strip-label { position: relative; }
    .ivd2-card-eyebrow { display: none; }
    /* 2026-09-22: the Submit Your Own Photo modal (#ivyps-modal,
       position:fixed) lives inside this card. .ivd2-card:hover applies a
       transform to the card, and a transformed ancestor becomes the
       containing block for position:fixed descendants — so while
       hovering the card (which is exactly when someone clicks the
       button), the "fixed" modal gets pinned to/clipped by the card's own
       small box (this card also has overflow:hidden) instead of the
       viewport, breaking it. Same fix already used for
       .ivd2-card-today-summary above. */
    .ivd2-card-photo:hover { transform: none !important; }
    .ivd2-item-row { display: flex; justify-content: space-between; align-items: center; padding: 5px 0; border-bottom: 1px solid rgba(0,0,0,.07); font-size: 14px; color: #1e293b; font-weight: 500; }
    .ivd2-item-row:last-child { border-bottom: none; }
    .ivd2-res-tag { display: inline-block; font-size: 14px; padding: 6px 14px; border-radius: 20px; background: rgba(255,255,255,.6); color: #1e293b; margin: 3px; font-weight: 500; text-decoration: none; border: 1px solid rgba(0,0,0,.08); transition: background .15s; cursor: pointer; }
    .ivd2-res-tag:hover { background: rgba(255,255,255,.9); }
    /* Get Involved — the [ivy_get_involved] shortcode renders its own full
       card (.ivy-dash-card.involved-theme, its own colored background, its
       own absolutely-positioned title with 70px of padding reserved for
       it) on top of the white ivd2-card body this card already has, same
       double-card problem the Today card had. Flatten the inner card down
       to plain content, same pattern used for the Resources card below,
       and restyle the committee/club buttons as solid, high-contrast
       chips — the old style was a semi-transparent white pill meant to
       sit on a solid tan card background; on today's white card body that
       made them nearly invisible, which is why they didn't read as
       clickable. */
    .ivd2-card-involved .ivy-section-title { display: none !important; height: 0 !important; }
    .ivd2-card-involved .ivy-dash-card.involved-theme { background: transparent !important; border: none !important; box-shadow: none !important; border-radius: 0 !important; }
    .ivd2-card-involved .dash-card-content { padding: 0 !important; }
    .ivd2-card-involved .ivy-committee-btn, .ivd2-card-involved .ivy-club-btn,
    .ivd2-card-involved .committee-link, .ivd2-card-involved .club-link { font-size: 14px !important; padding: 7px 14px !important; border-radius: 20px !important; background: #2271b1 !important; color: #ffffff !important; margin: 3px 3px 3px 0 !important; font-weight: 600 !important; border: 1px solid rgba(0,0,0,.1) !important; cursor: pointer !important; display: inline-block !important; transition: background .15s, transform .15s !important; }
    .ivd2-card-involved .ivy-committee-btn:hover, .ivd2-card-involved .ivy-club-btn:hover,
    .ivd2-card-involved .committee-link:hover, .ivd2-card-involved .club-link:hover { background: #6591d2 !important; transform: translateY(-1px); color: #000000 !important;  }
    .ivd2-card-involved .ivy-committee-buttons, .ivd2-card-involved .ivy-club-buttons { display: flex !important; flex-wrap: wrap !important; gap: 6px !important; }
    .ivd2-card-involved .ivy-involved-section > h3 { font-size: 13px !important; font-weight: 700 !important; text-transform: uppercase !important; letter-spacing: 1.2px !important; color: rgba(0,0,0,.45) !important; margin-bottom: 8px !important; margin-top: 14px !important; }
    .ivd2-card-involved .ivy-involved-section:first-child > h3 { margin-top: 0 !important; }
    .ivd2-card-involved .ivy-suggest-toggle { font-size: 14px !important; padding: 8px 16px !important; border-radius: 20px !important; background: #6591d2 !important; color: #fff !important; font-weight: 600 !important; border: none !important; cursor: pointer !important; width: auto !important; display: inline-block !important; }
    .ivd2-card-involved .ivy-suggest-toggle:hover { background: #2271b1 !important; color: #000000 !important;}
    .ivd2-card-involved .ivy-suggest-section { margin-top: 8px !important; }
    .ivd2-card-involved .ivy-modal { z-index: 10001 !important; }
    /* Resources card */
    .ivd2-card-notes .ivy-notes-content-area { padding-top: 0 !important; }
    .ivd2-card-resources .ivy-dash-card { background: transparent !important; border: none !important; box-shadow: none !important; }
    .ivd2-card-resources .ivy-section-title { display: none !important; height: 0 !important; }
    .ivd2-card-resources .dash-card-content, .ivd2-card-resources .ivy-sidebar-container { padding-top: 0 !important; padding: 0 !important; }
    .ivd2-card-resources .ivy-menu-wrap, .card-resources.ivy-dash-card .ivy-menu-wrap { padding: 0 !important; padding-top: 0 !important; }
    .ivd2-card-resources ul { list-style: none !important; padding: 0 !important; margin: 0 !important; display: grid !important; grid-template-columns: 1fr 1fr !important; gap: 5px !important; }
    .ivd2-card-resources ul li { margin: 0 !important; }
    .ivd2-card-resources ul li a { display: block !important; font-size: 14px !important; padding: 8px 12px !important; border-radius: 10px !important; background: rgba(255,255,255,.65) !important; color: #1e293b !important; font-weight: 500 !important; border: 1px solid rgba(0,0,0,.08) !important; transition: background .15s !important; text-decoration: none !important; white-space: nowrap !important; overflow: hidden !important; text-overflow: ellipsis !important; }
    .ivd2-card-resources ul li a:hover { background: rgba(255,255,255,.95) !important; }
    /* ── Strip inner shortcode overrides ──────────────── */
    .ivd2-strip-col .ivy-dash-card, .ivd2-card .ivy-dash-card { margin: 0 !important; padding: 0 !important; border-radius: 0 !important; box-shadow: none !important; background: transparent !important; border: none !important; }
    .ivd2-strip-col .ivy-dash-card:hover, .ivd2-card .ivy-dash-card:hover { transform: none !important; }
    .ivd2-strip-col .ivy-section-title, .ivd2-card .ivy-section-title { display: none !important; height: 0 !important; overflow: hidden !important; position: static !important; padding: 0 !important; margin: 0 !important; border: none !important; background: none !important; }
    .ivd2-strip-col .card-celebrate.ivy-dash-card .ivy-sidebar-container,
    .ivd2-strip-col .card-out.ivy-dash-card .ivy-sidebar-container,
    .ivd2-strip-col .card-mrb.ivy-dash-card .ivy-sidebar-container,
    .ivd2-strip-col .card-notes.ivy-dash-card .ivy-sidebar-container,
    .ivd2-strip-col .card-events.ivy-dash-card .ivy-sidebar-container,
    .ivd2-card .card-celebrate.ivy-dash-card .ivy-sidebar-container,
    .ivd2-card .card-out.ivy-dash-card .ivy-sidebar-container,
    .ivd2-card .card-mrb.ivy-dash-card .ivy-sidebar-container,
    .ivd2-card .card-notes.ivy-dash-card .ivy-sidebar-container,
    .ivd2-card .card-events.ivy-dash-card .ivy-sidebar-container { padding-top: 0 !important; }
    .ivd2-strip-col .ivy-sidebar-container, .ivd2-strip-col .dash-card-content,
    .ivd2-card .ivy-sidebar-container, .ivd2-card .dash-card-content { padding-top: 0 !important; }
    /* Today at Ivy — [ivy_today_summary] reserves its own top padding
       (.ivy-today-body) for its inner .ivy-section-title, same reason the
       cards above reserve padding on .ivy-sidebar-container/.dash-card-content.
       That title gets hidden here in favor of the ivd2-card-head bar, but
       .ivy-today-body isn't covered by the reset above (different class),
       so the reserved space was left behind as a gap under the header. */
    .ivd2-card-today-summary .ivy-today-body { padding-top: 0 !important; }
    .ivd2-card-involved .involved-theme { background: transparent !important; }
    /* Office Photo */
    .ivd2-card-photo .ivd2-card-body { display: flex; align-items: center; justify-content: center; }
    .ivd2-card-photo [style*="inline-block"] { display: inline-block !important; width: auto !important; max-width: 100% !important; margin: 8px auto !important; box-sizing: content-box !important; padding: 14px 14px 56px 14px !important; background: #fff !important; box-shadow: 0 4px 12px rgba(0,0,0,.15), 0 8px 24px rgba(0,0,0,.08) !important; border-radius: 2px !important; transform: rotate(-1deg) !important; }
    .ivd2-card-photo img { display: block !important; max-width: 100% !important; max-height: 360px !important; width: auto !important; height: auto !important; border: 1px solid #e5e5e5 !important; border-radius: 0 !important; }
    .ivd2-card-resources .ivy-resource-link, .ivd2-card-resources .ivy-resource-item { color: #1e293b !important; }
    /* ── Who's Out ─────────────────────────────────────── */
    .ivd2-out-body .ivy-dash-card, .ivd2-out-body .card-out.ivy-dash-card { background: transparent !important; border: none !important; box-shadow: none !important; }
    .ivd2-out-body .ivy-sidebar-container { padding-top: 0 !important; }
    .ivd2-out-body .ivy-section-title { display: none !important; height: 0 !important; }
    .ivd2-col-out .ivy-le-remove { background: none !important; border: none !important; cursor: pointer !important; color: rgba(0,0,0,.2) !important; font-size: 11px !important; padding: 0 2px !important; line-height: 1 !important; flex-shrink: 0 !important; display: inline !important; }
    .ivd2-col-out .ivy-le-remove:hover { color: #e74c3c !important; }
    .ivd2-out-names-wrap { display: grid; grid-template-columns: repeat(3, 1fr); gap: 2px 8px; margin-bottom: 10px; }
    .ivd2-out-name { font-size: 14px; color: #000; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 1px 0; }
    .ivd2-out-allin { font-size: 14px; color: rgba(0,0,0,.5); padding: 4px 0; }
    .ivd2-late-early-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0 10px; margin-bottom: 6px; }
    .ivd2-late-col, .ivd2-early-col { min-width: 0; }
    .ivd2-partday-row { margin-bottom: 6px; }
    .ivd2-sub-label { font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.2px; color: rgba(0,0,0,.5); margin-bottom: 4px; }
    .ivd2-late-col .sidebar-list-item, .ivd2-early-col .sidebar-list-item, .ivd2-partday-row .sidebar-list-item { font-size: 14px !important; color: #000 !important; padding: 2px 0 !important; border-bottom: none !important; line-height: 1.4 !important; display: flex !important; align-items: center !important; justify-content: space-between !important; gap: 6px !important; }
    .ivd2-late-col .sidebar-list-item span, .ivd2-early-col .sidebar-list-item span, .ivd2-partday-row .sidebar-list-item span { font-size: 14px !important; color: #000 !important; }
    .ivd2-out-body .ivy-le-add-btn { font-size: 14px !important; padding: 4px 12px !important; border-radius: 20px !important; margin-top: 8px !important; background: rgba(0,0,0,.1) !important; border: none !important; cursor: pointer !important; font-weight: 600 !important; color: #000 !important; }
    .ivd2-out-pills { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 8px; min-height: 24px; }
    .ivd2-out-pill { font-size: 14px; font-weight: 700; padding: 3px 10px; border-radius: 20px; background: rgba(0,0,0,.12); color: rgba(0,0,0,.65); white-space: nowrap; }
    .ivd2-out-pill.type-out   { background: rgba(174,56,56,.15); color: #7a2020; }
    .ivd2-out-pill.type-late  { background: rgba(200,120,0,.15); color: #7a4a00; }
    .ivd2-out-pill.type-early { background: rgba(200,120,0,.15); color: #7a4a00; }
    .ivd2-out-toggle { font-size: 14px; padding: 5px 14px; border-radius: 20px; background: rgba(0,0,0,.1); color: rgba(0,0,0,.6); border: none; cursor: pointer; font-weight: 600; transition: background .2s; width: 100%; }
    .ivd2-out-toggle:hover { background: rgba(0,0,0,.18); }
    .ivd2-out-popover { position: absolute; top: 0; left: 0; right: 0; background: #fff; border-radius: 18px; box-shadow: 0 8px 32px rgba(0,0,0,.18); z-index: 200; overflow: hidden; }
    .ivd2-out-popover-inner { padding: 14px 16px; max-height: 380px; overflow-y: auto; }
    .ivd2-out-popover-inner .ivy-dash-card { margin: 0 !important; padding: 0 !important; border-radius: 0 !important; box-shadow: none !important; background: transparent !important; border: none !important; }
    .ivd2-out-popover-inner .ivy-section-title { display: none !important; }
    .ivd2-out-popover-inner .ivy-sidebar-container,
    .ivd2-out-popover-inner .card-out.ivy-dash-card .ivy-sidebar-container { padding-top: 0 !important; }
    .ivd2-out-close { display: block; width: 100%; padding: 10px; background: rgba(0,0,0,.05); border: none; border-top: 1px solid rgba(0,0,0,.07); font-size: 14px; font-weight: 600; color: rgba(0,0,0,.5); cursor: pointer; transition: background .2s; }
    .ivd2-out-close:hover { background: rgba(0,0,0,.1); }
    /* ── Celebrations ──────────────────────────────────── */
    .ivy-celebrate-v2 { padding-top: 0 !important; }
    .card-celebrate.ivy-dash-card .ivy-celebrate-v2 .ivy-sidebar-container,
    .ivd2-col-celebrate .card-celebrate.ivy-dash-card .ivy-sidebar-container { padding-top: 0 !important; }
    .ivy-celebrate-section { margin-bottom: 10px; }
    .ivy-celebrate-section:last-child { margin-bottom: 0; }
    .ivy-celebrate-section .bamboo-styled-label { font-size: 14px !important; font-weight: 700 !important; color: rgba(0,0,0,.5) !important; margin-bottom: 5px !important; text-transform: none !important; letter-spacing: 0 !important; padding: 0 !important; background: none !important; display: block !important; }
    .ivy-celebrate-row { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding: 4px 0; border-bottom: 1px solid rgba(0,0,0,.06); line-height: 1.3; }
    .ivy-celebrate-row:last-child { border-bottom: none; }
    .ivy-celebrate-row .ivy-celebrate-name { font-size: 14px !important; font-weight: 600; color: #1e293b; flex-shrink: 0; }
    .ivy-celebrate-row .ivy-celebrate-meta { font-size: 14px !important; color: rgba(0,0,0,.45); text-align: right; flex-shrink: 0; }
    .ivy-celebrate-row .ivy-celebrate-meta.today { color: #c62828 !important; font-weight: 700; }
    .ivy-celebrate-today .ivy-celebrate-name { color: #c62828 !important; }
    .ivy-celebrate-divider { border: none; border-top: 1px dashed rgba(0,0,0,.15); margin: 5px 0; }
    .ivy-celebrate-none { font-size: 14px; color: rgba(0,0,0,.4); font-style: italic; padding: 2px 0; }
    .ivy-le-list.ivd2-partday-empty { display: none !important; }
    /* ── Bottom strip ──────────────────────────────────── */
    .ivd2-bottom-strip { margin-top: 12px; display: flex; flex-direction: column; gap: 10px; }
    .ivd2-bottom-widget { border-radius: 14px; overflow: hidden; }
    .ivd2-bottom-feedback .ivy-dash-card { background: rgba(0,0,0,.04) !important; border: none !important; box-shadow: none !important; border-radius: 14px !important; }
    .ivd2-bottom-feedback .ivy-section-title { display: none !important; height: 0 !important; }
    .ivd2-bottom-feedback [style*="padding:var(--ivy-header-padding"] { padding: 14px 18px !important; }
    .ivd2-bottom-feedback p { font-size: 14px; color: rgba(0,0,0,.4); }
    .ivd2-bottom-wordle { background: #dcfce7; padding: 14px 18px; border-radius: 14px; }
    .ivd2-bottom-nerdle { background: #ede9fe; padding: 14px 18px; border-radius: 14px; }
    .ivd2-feedback-strip { margin-top: 12px; background: rgba(0,0,0,.04); border-radius: 14px; padding: 10px 18px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .ivd2-feedback-strip-text { font-size: 14px; color: rgba(0,0,0,.4); flex: 1; min-width: 160px; }
    .ivd2-feedback-strip-btn { font-size: 14px; padding: 6px 16px; border-radius: 20px; background: rgba(0,0,0,.1); color: #1e293b; border: none; cursor: pointer; font-weight: 600; }
    .ivd2-feedback-strip-btn:hover { background: rgba(0,0,0,.16); }
    /* ── Dark mode ───────────────────────────────────── */
    html[data-neve-theme="dark"] .ivd2-wrap { background: transparent; }
    /* .ivd2-strip-label color/background now set inline per-widget (see render fn, except Daily Leaf) so dark mode leaves it alone. */
    html[data-neve-theme="dark"] .ivd2-strip-row      { color: #111 !important; font-weight: 500; }
    html[data-neve-theme="dark"] .ivd2-out-name       { color: #111 !important; }
    html[data-neve-theme="dark"] .ivd2-sub-label      { color: rgba(0,0,0,.55) !important; }
    html[data-neve-theme="dark"] .ivd2-late-col .sidebar-list-item,
    html[data-neve-theme="dark"] .ivd2-early-col .sidebar-list-item,
    html[data-neve-theme="dark"] .ivd2-partday-row .sidebar-list-item { color: #111 !important; }
    html[data-neve-theme="dark"] .ivd2-late-col .sidebar-list-item span,
    html[data-neve-theme="dark"] .ivd2-early-col .sidebar-list-item span { color: #111 !important; }
    html[data-neve-theme="dark"] .ivy-celebrate-row .ivy-celebrate-name { color: #111 !important; }
    html[data-neve-theme="dark"] .ivy-celebrate-row .ivy-celebrate-meta { color: rgba(0,0,0,.55) !important; }
    html[data-neve-theme="dark"] .ivy-celebrate-section .bamboo-styled-label { color: rgba(0,0,0,.55) !important; }
    /* .ivd2-card-head color/background now set inline per-widget (see render fn) so dark mode leaves it alone. */
    html[data-neve-theme="dark"] .ivd2-card-body { color: #111 !important; }
    html[data-neve-theme="dark"] .ivd2-wrap .ivd2-featured > .ivd2-card-body { color: #ffffff !important; }
    html[data-neve-theme="dark"] .ivd2-wrap .ivd2-card-head { color: #2b3a4a; }
    html[data-neve-theme="dark"] .ivd2-wrap .ivd2-featured > .ivd2-card-head { color: #ffffff; }
    html[data-neve-theme="dark"] .ivd2-item-row { color: #111 !important; }
    html[data-neve-theme="dark"] .ivd2-feedback-strip { background: rgba(255,255,255,.06); }
    html[data-neve-theme="dark"] .ivd2-feedback-strip-text { color: rgba(255,255,255,.5); }
    html[data-neve-theme="dark"] .ivd2-feedback-strip-btn { background: rgba(255,255,255,.12); color: #fff; }
    html[data-neve-theme="dark"] .ivd2-mrb-open-toggle { background: rgba(0,0,0,.15); color: rgba(0,0,0,.6); }
    html[data-neve-theme="dark"] .ivd2-greeting-bar .ivy-greeting { color: var(--color-text-primary) !important; }
    /* ── Responsive ───────────────────────────────────── */
    /* Was 1024px — too narrow. Typical laptop screens report a CSS width
       of ~1280-1440px (13"-15" displays, and any Mac at its default
       "scaled" resolution), so the old breakpoint let them keep the
       3-col body / 4-col strip, squeezing each card down to ~300px and
       making everything look narrow and tall. Bumped to 1400px so those
       laptops drop to 2 columns like a tablet would; wide external
       monitors (1920px+) are unaffected and still get the full layout. */
    </style>
    <div class="ivd2-wrap">
        <?php if ( $ivd2_banner_live ): ?>
        <div class="ivd2-banner-wrap">
            <div class="ivd2-banner-label">📢 Announcement:</div>
            <div class="ivd2-banner" data-banner-id="<?php echo esc_attr( md5( wp_json_encode( $ivd2_banner ) ) ); ?>">
                <button type="button" class="ivd2-banner-dismiss" aria-label="Dismiss announcement">✕</button>
                <?php if ( ! empty( $ivd2_banner['title'] ) ): ?>
                    <div class="ivd2-banner-title-bar"><?php echo esc_html( $ivd2_banner['title'] ); ?></div>
                <?php endif; ?>
                <div class="ivd2-banner-row">
                    <?php
                    // wp_kses_post so <b>/<a>/<table>/<ul> etc the admin typed
                    // render as real markup instead of literal text. nl2br turns
                    // every remaining "\n" into a visible <br> — which is right
                    // for a plain-text banner, but wrong once the message is
                    // pasted-in HTML formatted one tag per line (a table, a
                    // list): nl2br doesn't know those newlines are just source
                    // indentation, so it added a <br> after nearly every tag,
                    // which is what was stacking up as the huge gaps between
                    // the paragraph/table and between list items. Strip a
                    // newline that sits directly next to a tag (formatting
                    // whitespace) before nl2br runs, so only a genuine
                    // plain-text line break — no tag in sight — still becomes
                    // a <br>.
                    $ivd2_banner_msg = $ivd2_banner['message'];
                    $ivd2_banner_msg = preg_replace( '/\n[ \t]*(?=<)/', '', $ivd2_banner_msg );  // newline right before a tag
                    $ivd2_banner_msg = preg_replace( '/(?<=>)[ \t]*\n/', '', $ivd2_banner_msg );  // newline right after a tag
                    ?>
                    <div class="ivd2-banner-msg"><?php echo wp_kses_post( nl2br( $ivd2_banner_msg ) ); ?></div>
                    <?php if ( ! empty( $ivd2_banner['link_url'] ) ): ?>
                        <a class="ivd2-banner-link" href="<?php echo esc_url( $ivd2_banner['link_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $ivd2_banner['link_text'] ?: 'More info' ); ?> →</a>
                    <?php endif; ?>
                </div>
            </div>
            <button type="button" class="ivd2-banner-collapsed" style="display:none;">📢 Announcement — click to view</button>
        </div>
        <?php endif; ?>
        <div class="ivd2-greeting-bar"><?php echo do_shortcode('[ivy_greeting]'); ?></div>
        <?php // Top row: 4 cards side by side. Below: 3 columns that each stack on their own (the script below regroups them into 2 or 1 on narrower screens). ?>
        <?php if ( ! empty( $ivd2_layout['top'] ) ): ?>
        <div class="ivd2-top"><?php foreach ( $ivd2_layout['top'] as $key ) $ivd2_render( $key ); ?></div>
        <?php endif; ?>
        <div class="ivd2-grid">
            <?php foreach ( [ 'col1', 'col2', 'col3' ] as $ivd2_col ): ?>
            <div class="ivd2-col" data-col="<?php echo esc_attr( substr( $ivd2_col, -1 ) ); ?>"><?php foreach ( ( $ivd2_layout[ $ivd2_col ] ?? [] ) as $key ) $ivd2_render( $key ); ?></div>
            <?php endforeach; ?>
        </div>
        <?php if (!empty($ivd2_layout['bottom'])): ?>
        <div class="ivd2-bottom-strip">
            <?php foreach ($ivd2_layout['bottom'] as $key):
                if (!isset($ivd2_widgets[$key])) continue;
                $w = $ivd2_widgets[$key];
                echo '<div class="ivd2-bottom-widget ' . esc_attr($w['css_class']) . '">';
                echo do_shortcode('[' . $w['shortcode'] . ']');
                echo '</div>';
            endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <script>
    (function($) {
        // Announcement banner dismiss — "dismissing" collapses the full
        // banner down to a small pill (rather than hiding it completely)
        // so people still know an announcement exists and can click it to
        // read the full thing again any time. Collapsed state is
        // remembered per-browser via localStorage, keyed to a hash of the
        // banner's own content, so editing the banner (new message/title/
        // link) changes the hash and it opens back up for everyone —
        // even people who'd collapsed the old one.
        (function initBannerDismiss() {
            var banner = document.querySelector('.ivd2-banner[data-banner-id]');
            if (!banner) return;
            var wrap      = banner.closest('.ivd2-banner-wrap');
            var collapsed = wrap ? wrap.querySelector('.ivd2-banner-collapsed') : null;
            if (!wrap || !collapsed) return;
            var key = 'ivd2_banner_collapsed_' + banner.dataset.bannerId;
            function collapse() {
                banner.style.display = 'none';
                collapsed.style.display = 'block';
            }
            function expand() {
                banner.style.display = '';
                collapsed.style.display = 'none';
            }
            try {
                if (localStorage.getItem(key)) collapse();
            } catch (e) { /* localStorage unavailable — leave banner open */ }
            var closeBtn = banner.querySelector('.ivd2-banner-dismiss');
            if (closeBtn) {
                closeBtn.addEventListener('click', function() {
                    try { localStorage.setItem(key, '1'); } catch (e) {}
                    collapse();
                });
            }
            collapsed.addEventListener('click', function() {
                try { localStorage.removeItem(key); } catch (e) {}
                expand();
            });
        })();
        // Column reflow for the 3 columns under the top row. Wide: as set
        // in the builder. Narrower: 2 columns — column 1 on the left,
        // column 2 on the right, and column 3's cards each go to whichever
        // side is shorter. Phone: one column, 1 then 2 then 3. Cards are
        // moved (not copied), so anything open or typed in them stays.
        (function initColumnReflow() {
            var grid = document.querySelector('.ivd2-grid');
            if (!grid) return;
            var cols = Array.prototype.slice.call(grid.children).filter(function(c) { return c.classList.contains('ivd2-col'); });
            if (cols.length !== 3) return;
            var orig = cols.map(function(c) { return Array.prototype.slice.call(c.children); });
            var current = 0;
            function arrange() {
                var w = grid.clientWidth;
                var n = w >= 900 ? 3 : (w >= 600 ? 2 : 1);
                if (n === current) return;
                current = n;
                grid.setAttribute('data-cols', n);
                if (n === 3) {
                    cols.forEach(function(col, i) { orig[i].forEach(function(card) { col.appendChild(card); }); });
                } else if (n === 2) {
                    orig[0].forEach(function(card) { cols[0].appendChild(card); });
                    orig[1].forEach(function(card) { cols[1].appendChild(card); });
                    orig[2].forEach(function(card) {
                        var left = cols[0].offsetHeight <= cols[1].offsetHeight ? cols[0] : cols[1];
                        left.appendChild(card);
                    });
                } else {
                    orig[0].concat(orig[1], orig[2]).forEach(function(card) { cols[0].appendChild(card); });
                }
            }
            arrange();
            if (window.ResizeObserver) new ResizeObserver(arrange).observe(grid);
            else window.addEventListener('resize', arrange);
        })();
        // Open meetings — replace toggle switch with collapsible button
        (function initOpenMeetings() {
            function setup() {
                var schedCol = document.querySelector('.ivd2-col-schedule');
                if (!schedCol) return;
                var openDiv = schedCol.querySelector('#mrb-open-meetings');
                if (!openDiv || schedCol.dataset.mrbSetup) return;
                schedCol.dataset.mrbSetup = '1';
                var cb = schedCol.querySelector('input[type="checkbox"]');
                if (cb) {
                    cb.onchange = null;
                    cb.removeAttribute('onchange');
                    var el = cb;
                    for (var i = 0; i < 6; i++) {
                        el = el.parentNode;
                        if (!el || el === schedCol) break;
                        var cs = window.getComputedStyle(el);
                        if (cs.display === 'flex' || cs.display === 'inline-flex' || el.style.display === 'flex') {
                            el.style.setProperty('display', 'none', 'important'); break;
                        }
                        if (el.textContent && el.textContent.indexOf('Open Meetings') !== -1) {
                            el.style.setProperty('display', 'none', 'important'); break;
                        }
                    }
                }
                var count = openDiv.querySelectorAll('.mrb-booking-item').length;
                var btn = document.createElement('button');
                btn.className = 'ivd2-mrb-open-toggle';
                var badge = count > 0 ? ' <span class="ivd2-mrb-open-badge">' + count + '</span>' : '';
                btn.innerHTML = '<span>Open Meetings' + badge + '</span><span>▼</span>';
                openDiv.parentNode.insertBefore(btn, openDiv);
                openDiv.setAttribute('style', 'display:none!important');
                var expanded = false;
                btn.addEventListener('click', function() {
                    expanded = !expanded;
                    openDiv.setAttribute('style', expanded ? 'display:block!important' : 'display:none!important');
                    btn.querySelector('span:last-child').textContent = expanded ? '▲' : '▼';
                });
            }
            setup(); setTimeout(setup, 500); setTimeout(setup, 1500);
        })();
        // Strip padding cleanup
        $('.ivd2-card, .ivd2-bottom-widget').find('[style*="padding-top"], [style*="padding:var"], [style*="padding: var"]').each(function() {
            var s = $(this).attr('style') || '';
            if (s.indexOf('ivy-header-padding') !== -1 || /padding-top:\s*(56|70|45|80|90)px/.test(s) || /padding:\s*var\(--ivy-header-padding/.test(s)) {
                var cleaned = s.replace(/padding-top\s*:[^;]+;?/gi, '').replace(/padding\s*:\s*var\(--ivy-header-padding[^)]*\)[^;]*;?/gi, '').trim();
                $(this).attr('style', cleaned);
            }
        });
        // Old per-widget minimize (−/+) buttons were removed; clear any
        // collapsed state they left in people's browsers.
        try {
            Object.keys(localStorage).forEach(function(k) {
                if (k.indexOf('ivd2_widget_collapsed_') === 0) localStorage.removeItem(k);
            });
        } catch (e) {}
    })(jQuery);
    </script>
    <?php
    $ivd2_html = ob_get_clean();
    return function_exists('ivy_perf_lazy_load_images') ? ivy_perf_lazy_load_images($ivd2_html) : $ivd2_html;
});