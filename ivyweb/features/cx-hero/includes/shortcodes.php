<?php
/**
 * CX Hero — shortcodes + asset loading.
 *   [ivy_cx_hero]        daily card
 *   [ivy_cx_hero_board]  Hero Board
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// CSS loads for every logged-in front-end page (it's small) so the card is
// styled even when it's rendered inside another shortcode like the dashboard.
// JS + the nomination modal only load on pages that actually use a shortcode.
add_action( 'wp_enqueue_scripts', 'cxh_register_assets' );
function cxh_register_assets() {
    wp_register_style( 'cxh', CXH_URL . 'assets/cxh.css', [], CXH_VERSION );
    wp_register_script( 'cxh', CXH_URL . 'assets/cxh.js', [], CXH_VERSION, true );
    wp_localize_script( 'cxh', 'CXH', [
        'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
        'submitNonce' => wp_create_nonce( 'cxh_submit' ),
        'reactNonce'  => wp_create_nonce( 'cxh_react' ),
    ] );
    if ( is_user_logged_in() ) wp_enqueue_style( 'cxh' );
}

function cxh_use_assets() {
    wp_enqueue_style( 'cxh' );
    wp_enqueue_script( 'cxh' );
    $GLOBALS['cxh_need_modal'] = true;
}

// Popups print once each in the footer — outside the dashboard card, so
// nothing on the card can clip them, and a hero that's on both the daily
// card and the board on one page only gets one "full story" popup.
function cxh_queue_story( $post_id ) {
    $GLOBALS['cxh_stories'][ (int) $post_id ] = true;
}

add_action( 'wp_footer', 'cxh_print_modal' );
function cxh_print_modal() {
    if ( ! is_user_logged_in() ) return;
    foreach ( array_keys( $GLOBALS['cxh_stories'] ?? [] ) as $sid ) {
        echo cxh_render_story_modal( $sid ); // phpcs:ignore — escaped inside
    }
    if ( empty( $GLOBALS['cxh_need_modal'] ) ) return;
    echo cxh_render_nominate_modal(); // phpcs:ignore — escaped inside
}

// ---------------------------------------------------------------------------
// Launch switch. Until CX Hero is launched, the card and the board show a
// "Coming soon" placeholder on the dashboard card (the Hero Board and
// nominations stay open). Launch it from CX Hero Settings (one click, or
// a scheduled date/time). Admins can preview the real card by adding
// ?cxh_preview=1 to the page URL.
// ---------------------------------------------------------------------------
function cxh_is_launched() {
    if ( get_option( 'cxh_launched', '0' ) === '1' ) return true;
    $at = (int) get_option( 'cxh_launch_at', 0 );
    if ( $at && time() >= $at ) {
        update_option( 'cxh_launched', '1' );
        delete_option( 'cxh_launch_at' );
        return true;
    }
    return false;
}

function cxh_is_preview() {
    return ! empty( $_GET['cxh_preview'] ) && current_user_can( cxh_admin_cap() );
}

function cxh_coming_soon_message() {
    $msg = (string) get_option( 'cxh_soon_message', '' );
    return $msg !== '' ? $msg : 'A new way to recognize coworkers who go above and beyond for our customers.';
}

function cxh_render_coming_soon( $with_title = false ) {
    return '<div class="cxh-card cxh-card-soon">'
        . '<div class="cxh-soon">'
        . '<span class="cxh-soon-icon" aria-hidden="true">🦸</span>'
        . '<span class="cxh-tag">Coming soon</span>'
        . ( $with_title ? '<strong class="cxh-soon-title">Customer Experience Hero</strong>' : '' )
        . '<p class="cxh-soon-msg">' . esc_html( cxh_coming_soon_message() ) . '</p>'
        . '</div></div>';
}

/** Small strip shown to admins on top of a previewed card. */
function cxh_preview_note() {
    return '<p class="cxh-preview-note">Preview — everyone else still sees “Coming soon”.</p>';
}

// ---------------------------------------------------------------------------
// [ivy_cx_hero] — daily card
// ---------------------------------------------------------------------------
add_shortcode( 'ivy_cx_hero', 'cxh_card_shortcode' );
function cxh_card_shortcode() {
    if ( ! is_user_logged_in() ) return '<p>Please log in to see the Customer Experience Hero.</p>';
    if ( ! cxh_is_launched() && ! cxh_is_preview() ) {
        wp_enqueue_style( 'cxh' );
        return cxh_render_coming_soon();
    }
    $note = cxh_is_launched() ? '' : cxh_preview_note();
    return $note . cxh_card_live();
}

function cxh_card_live() {
    cxh_use_assets();

    $active = cxh_active_tenets();
    $first  = $active ? $active[0] : null;
    $tag    = $first ? '<div class="cxh-top"><span class="cxh-tag">' . esc_html( $first['title'] ) . '</span></div>' : '';

    if ( cxh_is_weekend() ) {
        return '<div class="cxh-card cxh-card-empty">' . $tag
            . '<p class="cxh-empty-msg"><strong>Taking a weekend break!</strong><br>Check back Monday for the next Customer Experience Hero.</p>'
            . '<div class="cxh-foot">' . cxh_render_actions() . '</div></div>';
    }

    $id = cxh_today_hero_id();
    if ( ! $id ) {
        return '<div class="cxh-card cxh-card-empty">' . $tag
            . '<p class="cxh-empty-msg"><strong>No heroes nominated yet.</strong><br>Be the first to recognize a coworker!</p>'
            . '<div class="cxh-foot">' . cxh_render_actions() . '</div></div>';
    }

    cxh_queue_story( $id );
    return '<div class="cxh-card">' . cxh_render_daily( $id ) . '</div>';
}

// ---------------------------------------------------------------------------
// [ivy_cx_hero_board] — gallery of every hero, newest first, tenet filter
// ---------------------------------------------------------------------------
add_shortcode( 'ivy_cx_hero_board', 'cxh_board_shortcode' );
function cxh_board_shortcode() {
    if ( ! is_user_logged_in() ) return '<p>Please log in to see the Hero Board.</p>';
    // The board (and its Nominate button) stays open before launch, so
    // people can start nominating — only the dashboard card says "Coming soon".
    cxh_use_assets();

    $ids = get_posts( [
        'post_type'      => 'cx_hero',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'fields'         => 'ids',
    ] );

    $me     = get_current_user_id();
    $tiles  = '';
    $used   = [];

    foreach ( $ids as $id ) {
        $d        = cxh_hero_data( $id );
        $tenet_id = $d['tenet'] ? $d['tenet']['id'] : '';
        $icon     = ( $d['tenet'] && ! empty( $d['tenet']['emojis'] ) ) ? $d['tenet']['emojis'][0] : '🦸';
        $mine     = $d['recipient_id'] && $d['recipient_id'] === $me;
        if ( $tenet_id ) $used[ $tenet_id ] = true;

        $tiles .= '<button type="button" class="cxh-tile' . ( $mine ? ' cxh-tile-mine' : '' ) . '" data-modal="cxh-story-' . $id . '" data-tenet="' . esc_attr( $tenet_id ) . '">'
            . ( $mine ? '<span class="cxh-tile-star" title="This one\'s about you!">⭐</span>' : '' )
            . '<span class="cxh-tile-icon">' . esc_html( $icon ) . '</span>'
            . '<span class="cxh-tile-name">' . esc_html( $d['recipient_name'] ) . '</span>'
            . ( $d['tenet'] ? '<span class="cxh-tile-tenet">' . esc_html( $d['tenet']['title'] ) . '</span>' : '' )
            . '<span class="cxh-tile-meta">From ' . esc_html( $d['from_name'] ) . ' &middot; ' . esc_html( $d['date'] ) . '</span>'
            . '</button>';

        cxh_queue_story( $id );
    }

    // Filter chips: every tenet that's active or already has heroes.
    $chips = '';
    $chip_tenets = array_filter( cxh_get_tenets(), function ( $t ) use ( $used ) {
        return ! empty( $t['active'] ) || isset( $used[ $t['id'] ] );
    } );
    if ( count( $chip_tenets ) > 1 ) {
        $chips .= '<div class="cxh-filters"><button type="button" class="cxh-chip is-active" data-filter="">All</button>';
        foreach ( $chip_tenets as $t ) {
            $chips .= '<button type="button" class="cxh-chip" data-filter="' . esc_attr( $t['id'] ) . '">' . esc_html( $t['title'] ) . '</button>';
        }
        $chips .= '</div>';
    }

    // No title here — the page's own title already says Hero Board. The
    // Nominate button sits on the right.
    $head = '<div class="cxh-board-head" style="justify-content:flex-end">';
    if ( cxh_active_tenets() ) {
        $head .= '<button type="button" class="cxh-btn cxh-btn-primary" data-cxh-open="nominate">Nominate a Hero</button>';
    }
    $head .= '</div>';

    $grid = $tiles
        ? '<div class="cxh-grid">' . $tiles . '</div>'
        : '<p class="cxh-empty-msg">No heroes nominated yet. Be the first!</p>';

    return '<div class="cxh-board">' . $head . $chips . $grid . '</div>';
}