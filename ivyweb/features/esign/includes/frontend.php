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
    if ( $fixed === 'agreements' || ( $fixed === '' && ivy_esign_first_view( true ) === '' ) ) {
        // Agreements are sent from the saved quote now; point there instead of an empty page.
        return '<p>Purchase agreements are sent from the saved quote. <a href="' . esc_url( ivy_esign_agreements_url() ) . '">See what\'s ready to send</a>.</p>';
    }
    if ( $fixed !== '' && $fixed !== 'settings' ) {
        return ivy_esign_render( $fixed, $base, false );
    }
    $view = sanitize_key( $_GET['ive_view'] ?? '' );
    if ( $view === '' || $view === 'settings' || $view === 'agreements' ) $view = ivy_esign_first_view( true );
    return ivy_esign_render( $view, $base, true );
} );
