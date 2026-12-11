<?php
/**
 * Shortcode: [ivy_mission]
 * Displays the department mission/vision statement set via the
 * Mission Statement metabox on department pages.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_mission', function() {
    if ( is_admin() ) return '';

    $post_id = get_the_ID();
    if ( ! $post_id ) return '';

    $mission = get_post_meta( $post_id, '_ivy_mission_statement', true );
    if ( empty( $mission ) ) return '';

    return '<div class="ivy-mission-statement" style="background:var(--blue-bg,#b3d9e8);border-left:4px solid var(--ivy-action,#0073aa);border-radius:var(--ivy-card-radius,8px);padding:18px 22px;margin:0 0 24px;font-size:1.05rem;line-height:1.7;color:#1e293b;font-style:italic;">'
        . wp_kses_post( nl2br( $mission ) ) . '</div>';
} );