<?php
/**
 * CX Hero — data layer: post type, tenets, employee list, daily rotation, reactions.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Capability used for everything admin-side (settings + managing heroes).
// ---------------------------------------------------------------------------
function cxh_admin_cap() {
    return apply_filters( 'cxh_admin_capability', 'manage_options' );
}

// ---------------------------------------------------------------------------
// Post type: one cx_hero post per nomination. Everything lives in meta:
//   _cxh_recipient_id / _cxh_recipient_name
//   _cxh_from_name
//   _cxh_tenet_id
//   _cxh_what_happened / _cxh_what_did / _cxh_why_heroic
//   _cxh_last_shown (unix ts) / _cxh_display_count
//   _cxh_reactions  (JSON: emoji index => [user ids])
// ---------------------------------------------------------------------------
add_action( 'init', 'cxh_register_post_type' );
function cxh_register_post_type() {
    $cap = cxh_admin_cap();
    register_post_type( 'cx_hero', [
        'labels' => [
            'name'               => 'Customer Experience Heroes',
            'singular_name'      => 'Customer Experience Hero',
            'menu_name'          => 'CX Heroes',
            'all_items'          => 'All Heroes',
            'add_new_item'       => 'Add Hero',
            'edit_item'          => 'Edit Hero',
            'search_items'       => 'Search Heroes',
            'not_found'          => 'No heroes yet.',
            'not_found_in_trash' => 'No heroes in trash.',
        ],
        'public'          => false,
        'show_ui'         => true,
        'show_in_menu'    => false, // added manually in admin.php
        'show_in_rest'    => false,
        'supports'        => [ 'author' ],
        'map_meta_cap'    => false,
        'capabilities'    => [
            'edit_post'              => $cap,
            'read_post'              => 'read',
            'delete_post'            => $cap,
            'edit_posts'             => $cap,
            'edit_others_posts'      => $cap,
            'edit_published_posts'   => $cap,
            'publish_posts'          => $cap,
            'read_private_posts'     => $cap,
            'delete_posts'           => $cap,
            'delete_others_posts'    => $cap,
            'delete_published_posts' => $cap,
            'create_posts'           => $cap,
        ],
    ] );
}

// ---------------------------------------------------------------------------
// Tenets — stored as a JSON string (unicode-escaped) so emojis survive even
// if the options table isn't utf8mb4.
// Each: [ id, title, tagline, emojis[], active ]
// ---------------------------------------------------------------------------
function cxh_default_tenets() {
    return [
        [
            'id'      => 'we-run-toward-problems',
            'title'   => 'We Run Toward Problems',
            'tagline' => 'We view customer frustrations as opportunities to build trust and relationships.',
            'emojis'  => [ '🦸', '🏃', '⭐', '🏆' ],
            'active'  => 1,
        ],
    ];
}

function cxh_get_tenets() {
    $raw = get_option( 'cxh_tenets', null );
    if ( $raw === null || $raw === '' || $raw === false ) return cxh_default_tenets();
    $list = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    return is_array( $list ) ? array_values( $list ) : [];
}

function cxh_save_tenets( array $tenets ) {
    update_option( 'cxh_tenets', wp_json_encode( array_values( $tenets ) ) );
}

function cxh_get_tenet( $id ) {
    foreach ( cxh_get_tenets() as $t ) {
        if ( (string) $t['id'] === (string) $id ) return $t;
    }
    return null;
}

function cxh_active_tenets() {
    return array_values( array_filter( cxh_get_tenets(), function ( $t ) { return ! empty( $t['active'] ); } ) );
}

// ---------------------------------------------------------------------------
// Employee list — WordPress users synced from BambooHR (have bamboohr_id).
// Falls back to all users if no one has been synced (e.g. a fresh site).
// ---------------------------------------------------------------------------
function cxh_employee_list( $exclude_id = 0 ) {
    $fields = [ 'ID', 'display_name', 'user_login' ];
    $users  = get_users( [
        'meta_query' => [ [ 'key' => 'bamboohr_id', 'value' => '', 'compare' => '!=' ] ],
        'orderby'    => 'display_name',
        'order'      => 'ASC',
        'fields'     => $fields,
    ] );
    if ( empty( $users ) ) {
        $users = get_users( [ 'orderby' => 'display_name', 'order' => 'ASC', 'fields' => $fields ] );
    }
    $out = [];
    foreach ( $users as $u ) {
        if ( $u->user_login === 'ivycomputer' ) continue;
        if ( $exclude_id && (int) $u->ID === (int) $exclude_id ) continue;
        $out[ (int) $u->ID ] = $u->display_name;
    }
    return $out;
}

// ---------------------------------------------------------------------------
// Daily rotation — one hero per weekday.
//   1. Heroes never shown yet, oldest submitted first.
//   2. Once all have been shown: the one shown longest ago.
// Weekends don't advance (card shows a weekend message instead).
// ---------------------------------------------------------------------------
function cxh_is_weekend() {
    return (int) current_time( 'N' ) > 5;
}

function cxh_today_hero_id() {
    $today = current_time( 'Y-m-d' );
    $state = get_option( 'cxh_daily' );

    if ( is_array( $state ) && ( $state['date'] ?? '' ) === $today ) {
        $p = get_post( (int) $state['post_id'] );
        if ( $p && $p->post_type === 'cx_hero' && $p->post_status === 'publish' ) return (int) $p->ID;
    }

    $ids = get_posts( [
        'post_type'      => 'cx_hero',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'ASC',
        'fields'         => 'ids',
        'meta_query'     => [ [ 'key' => '_cxh_last_shown', 'compare' => 'NOT EXISTS' ] ],
    ] );

    if ( empty( $ids ) ) {
        $ids = get_posts( [
            'post_type'      => 'cx_hero',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'meta_key'       => '_cxh_last_shown',
            'orderby'        => [ 'meta_value_num' => 'ASC', 'date' => 'ASC' ],
            'fields'         => 'ids',
        ] );
    }

    if ( empty( $ids ) ) return 0;

    $id = (int) $ids[0];
    update_post_meta( $id, '_cxh_last_shown', time() );
    update_post_meta( $id, '_cxh_display_count', (int) get_post_meta( $id, '_cxh_display_count', true ) + 1 );
    update_option( 'cxh_daily', [ 'date' => $today, 'post_id' => $id ], false );
    return $id;
}

// ---------------------------------------------------------------------------
// Reactions
// ---------------------------------------------------------------------------
function cxh_get_reactions( $post_id ) {
    $raw = get_post_meta( $post_id, '_cxh_reactions', true );
    $dec = $raw ? json_decode( $raw, true ) : [];
    $out = [];
    if ( is_array( $dec ) ) {
        foreach ( $dec as $k => $v ) {
            if ( is_array( $v ) ) $out[ (int) $k ] = array_values( array_map( 'intval', $v ) );
        }
    }
    return $out;
}

/** Counts per emoji index + which index the given user picked (or -1). */
function cxh_reaction_summary( $post_id, $user_id ) {
    $counts = [];
    $mine   = -1;
    foreach ( cxh_get_reactions( $post_id ) as $idx => $users ) {
        $counts[ $idx ] = count( $users );
        if ( in_array( (int) $user_id, $users, true ) ) $mine = $idx;
    }
    return [ 'counts' => $counts, 'mine' => $mine ];
}

// ---------------------------------------------------------------------------
// Small helpers
// ---------------------------------------------------------------------------
function cxh_hero_data( $post_id ) {
    $tenet = cxh_get_tenet( get_post_meta( $post_id, '_cxh_tenet_id', true ) );
    $rid   = (int) get_post_meta( $post_id, '_cxh_recipient_id', true );
    $ru    = $rid ? get_userdata( $rid ) : false;
    return [
        'id'             => (int) $post_id,
        'recipient_id'   => $rid,
        'recipient_name' => $ru ? $ru->display_name : (string) get_post_meta( $post_id, '_cxh_recipient_name', true ),
        'from_name'      => (string) get_post_meta( $post_id, '_cxh_from_name', true ),
        'tenet'          => $tenet,
        'what_happened'  => (string) get_post_meta( $post_id, '_cxh_what_happened', true ),
        'what_did'       => (string) get_post_meta( $post_id, '_cxh_what_did', true ),
        'why_heroic'     => (string) get_post_meta( $post_id, '_cxh_why_heroic', true ),
        'date'           => get_the_date( 'M j, Y', $post_id ),
    ];
}

function cxh_board_url() {
    $url = get_option( 'cxh_board_url' );
    return $url ? $url : home_url( '/hero-board/' );
}
