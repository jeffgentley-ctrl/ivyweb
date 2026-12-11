<?php
/**
 * CX Hero — AJAX: nomination submit + reactions.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Submit a nomination — goes live immediately (no approval).
// ---------------------------------------------------------------------------
add_action( 'wp_ajax_cxh_submit', 'cxh_ajax_submit' );
function cxh_ajax_submit() {
    check_ajax_referer( 'cxh_submit', 'nonce' );
    if ( ! is_user_logged_in() ) wp_send_json_error( [ 'message' => 'Please log in.' ], 403 );

    $me       = wp_get_current_user();
    $to       = absint( $_POST['recipient'] ?? 0 );
    $tenet_id = sanitize_title( wp_unslash( $_POST['tenet'] ?? '' ) );
    $fields   = [];
    foreach ( [ 'what_happened', 'what_did', 'why_heroic' ] as $f ) {
        $fields[ $f ] = trim( sanitize_textarea_field( wp_unslash( $_POST[ $f ] ?? '' ) ) );
        if ( function_exists( 'mb_substr' ) ) $fields[ $f ] = mb_substr( $fields[ $f ], 0, 2000 );
    }

    if ( ! $to )                          wp_send_json_error( [ 'message' => 'Pick who you are nominating.' ] );
    if ( $to === (int) $me->ID )          wp_send_json_error( [ 'message' => "You can't nominate yourself." ] );
    $employees = cxh_employee_list( $me->ID );
    if ( ! isset( $employees[ $to ] ) )   wp_send_json_error( [ 'message' => 'That person is not in the employee list.' ] );

    $tenet = cxh_get_tenet( $tenet_id );
    if ( ! $tenet || empty( $tenet['active'] ) ) wp_send_json_error( [ 'message' => 'Pick a tenet.' ] );

    foreach ( $fields as $v ) {
        if ( $v === '' ) wp_send_json_error( [ 'message' => 'Please answer all three questions.' ] );
    }

    // Duplicate guard: same submitter + recipient + "what happened" within 5 minutes.
    $recent = get_posts( [
        'post_type'      => 'cx_hero',
        'post_status'    => 'any',
        'author'         => $me->ID,
        'posts_per_page' => 5,
        'fields'         => 'ids',
        'date_query'     => [ [ 'after' => '5 minutes ago' ] ],
    ] );
    foreach ( $recent as $rid ) {
        if ( (int) get_post_meta( $rid, '_cxh_recipient_id', true ) === $to
            && get_post_meta( $rid, '_cxh_what_happened', true ) === $fields['what_happened'] ) {
            wp_send_json_success( [ 'message' => 'Thanks! Your hero nomination is in.' ] );
        }
    }

    $recipient_name = $employees[ $to ];
    $post_id = wp_insert_post( [
        'post_type'   => 'cx_hero',
        'post_status' => 'publish',
        'post_title'  => $recipient_name . ' — ' . $tenet['title'],
        'post_author' => $me->ID,
    ], true );

    if ( is_wp_error( $post_id ) ) wp_send_json_error( [ 'message' => 'Could not save — please try again.' ] );

    update_post_meta( $post_id, '_cxh_recipient_id', $to );
    update_post_meta( $post_id, '_cxh_recipient_name', $recipient_name );
    update_post_meta( $post_id, '_cxh_from_name', $me->display_name );
    update_post_meta( $post_id, '_cxh_tenet_id', $tenet['id'] );
    update_post_meta( $post_id, '_cxh_what_happened', $fields['what_happened'] );
    update_post_meta( $post_id, '_cxh_what_did', $fields['what_did'] );
    update_post_meta( $post_id, '_cxh_why_heroic', $fields['why_heroic'] );
    update_post_meta( $post_id, '_cxh_display_count', 0 );

    cxh_send_notification( $post_id );

    wp_send_json_success( [ 'message' => 'Thanks! Your hero nomination is in.' ] );
}

function cxh_send_notification( $post_id ) {
    if ( get_option( 'cxh_email_enabled' ) !== '1' ) return;

    $to = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'cxh_email_to', '' ) ) ), 'is_email' );
    if ( ! $to ) return;

    $d     = cxh_hero_data( $post_id );
    $tenet = $d['tenet'] ? $d['tenet']['title'] : '';

    $body  = "New Customer Experience Hero nomination\n\n";
    $body .= "To: {$d['recipient_name']}\n";
    $body .= "Tenet: {$tenet}\n";
    $body .= "From: {$d['from_name']}\n\n";
    $body .= "What happened:\n{$d['what_happened']}\n\n";
    $body .= "What did they do:\n{$d['what_did']}\n\n";
    $body .= "Why was this heroic:\n{$d['why_heroic']}\n\n";
    $body .= 'View / edit: ' . admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ) . "\n";
    $body .= 'Hero Board: ' . cxh_board_url() . "\n";

    wp_mail( $to, 'New Customer Experience Hero: ' . $d['recipient_name'], $body );
}

// ---------------------------------------------------------------------------
// Reactions — one per person per hero; clicking another emoji switches,
// clicking the same one removes it. Emojis come from the hero's tenet.
// ---------------------------------------------------------------------------
add_action( 'wp_ajax_cxh_react', 'cxh_ajax_react' );
function cxh_ajax_react() {
    check_ajax_referer( 'cxh_react', 'nonce' );
    if ( ! is_user_logged_in() ) wp_send_json_error( 'Not logged in.', 403 );

    $post_id = absint( $_POST['post_id'] ?? 0 );
    $idx     = intval( $_POST['idx'] ?? -1 );
    $uid     = get_current_user_id();

    if ( ! $post_id || get_post_type( $post_id ) !== 'cx_hero' || get_post_status( $post_id ) !== 'publish' ) {
        wp_send_json_error( 'Invalid hero.' );
    }
    $tenet = cxh_get_tenet( get_post_meta( $post_id, '_cxh_tenet_id', true ) );
    $max   = $tenet ? count( $tenet['emojis'] ) : 0;
    if ( $idx < 0 || $idx >= $max ) wp_send_json_error( 'Invalid reaction.' );

    $reactions = cxh_get_reactions( $post_id );
    $prev      = -1;
    foreach ( $reactions as $i => $users ) {
        if ( in_array( $uid, $users, true ) ) { $prev = $i; break; }
    }

    if ( $prev !== -1 ) {
        $reactions[ $prev ] = array_values( array_diff( $reactions[ $prev ], [ $uid ] ) );
        if ( ! $reactions[ $prev ] ) unset( $reactions[ $prev ] );
    }
    if ( $prev !== $idx ) {
        $reactions[ $idx ]   = $reactions[ $idx ] ?? [];
        $reactions[ $idx ][] = $uid;
    }

    update_post_meta( $post_id, '_cxh_reactions', wp_json_encode( $reactions ) );
    wp_send_json_success( cxh_reaction_summary( $post_id, $uid ) );
}
