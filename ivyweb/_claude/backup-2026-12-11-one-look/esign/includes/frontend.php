<?php
/**
 * Front-end page: [ivy_esign]
 *   [ivy_esign]              all screens the user can use, with tabs
 *   [ivy_esign view="eft"]   just one screen (agreements, eft, send, history, templates), no tabs
 * Logged-in staff only; same capabilities as wp-admin.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_esign', function ( $atts ) {
    $atts = shortcode_atts( [ 'view' => '' ], $atts, 'ivy_esign' );
    if ( ! is_user_logged_in() ) {
        return '<p>Please <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">log in</a> to use E-Sign.</p>';
    }
    if ( ! current_user_can( 'ivy_esign_send' ) && ! current_user_can( 'ivy_esign_view_all' ) && ! current_user_can( 'ivy_esign_manage' ) && ! ivy_esign_can_use_agreements() ) {
        return '<p>Your account doesn\'t have access to E-Sign.</p>';
    }
    wp_enqueue_style( 'dashicons' );

    $permalink = get_permalink() ?: home_url( '/' );
    $base      = remove_query_arg( [ 'ive_view', 'ive_msg', 'ive_err', 'ive_hl', 'ive_quote', 'ive_draft', 'ive_mode', 'ive_template', 'ive_prepare', 'ive_editor', 'ive_refresh', 'ive_status', 'ive_s', 'ive_mine', 'ive_pg' ], $permalink );
    if ( get_option( 'ivy_esign_front_url' ) !== $base ) update_option( 'ivy_esign_front_url', $base, false );

    $fixed = sanitize_key( $atts['view'] );
    if ( $fixed !== '' && $fixed !== 'settings' ) {
        return ivy_esign_render( $fixed, $base, false );
    }
    $view = sanitize_key( $_GET['ive_view'] ?? '' );
    if ( $view === '' || $view === 'settings' ) {
        // Without the API, Agreements is the screen that works, so start there.
        if ( ! ivy_esign_enabled() || ( ivy_esign_can_use_agreements() && ivy_esign_can_manage_agreements() ) ) $view = 'agreements';
        else $view = current_user_can( 'ivy_esign_send' ) ? 'eft' : ( current_user_can( 'ivy_esign_view_all' ) ? 'history' : 'templates' );
    }
    return ivy_esign_render( $view, $base, true );
} );
