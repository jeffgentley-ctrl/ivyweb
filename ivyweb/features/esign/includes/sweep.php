<?php
/**
 * E-Sign — status polling and completion notices.
 *
 * ivyweb is internal (HTTP, not reachable from the internet), so BoldSign's
 * webhooks can't reach it. Instead WP-Cron checks pending documents every
 * 10 minutes, and History refreshes a few on page load. When a document
 * completes:
 *   - the sender gets a "signed" email (link to History; no PDF attached
 *     when it's a payment doc)
 *   - payment docs: if a secure billing address is set in Settings, the
 *     signed PDF is emailed there — the only place it goes automatically.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'cron_schedules', function ( $s ) {
    if ( ! isset( $s['ivy_esign_10min'] ) ) {
        $s['ivy_esign_10min'] = [ 'interval' => 600, 'display' => 'Every 10 minutes (E-Sign)' ];
    }
    return $s;
} );

add_action( 'init', function () {
    if ( ! wp_next_scheduled( 'ivy_esign_sweep' ) ) {
        wp_schedule_event( time() + 60, 'ivy_esign_10min', 'ivy_esign_sweep' );
    }
} );

add_action( 'ivy_esign_sweep', function () {
    ivy_esign_sweep( 15 );
} );

/**
 * Check the least-recently-checked pending documents.
 *
 * @return int number newly completed
 */
function ivy_esign_sweep( int $max = 15 ): int {
    if ( ! ivy_esign_enabled() ) return 0;
    global $wpdb;
    $t    = ivy_esign_table();
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM $t
         WHERE status = 'pending' AND sent_at > %s
         ORDER BY COALESCE(checked_at, '1970-01-01') ASC
         LIMIT %d",
        gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 200 * DAY_IN_SECONDS ),
        $max
    ), ARRAY_A );

    $done = 0;
    foreach ( $rows ?: [] as $row ) {
        if ( ivy_esign_refresh_row( $row ) === 'completed' ) $done++;
    }
    return $done;
}

/** Throttled sweep for page loads (at most once a minute, a few docs). */
function ivy_esign_light_sweep(): void {
    if ( get_transient( 'ivy_esign_light_sweep' ) ) return;
    set_transient( 'ivy_esign_light_sweep', 1, MINUTE_IN_SECONDS );
    ivy_esign_sweep( 5 );
}

/**
 * Ask BoldSign for one document's status and apply it.
 * Returns the new status, or '' if BoldSign couldn't be reached.
 */
function ivy_esign_refresh_row( array $row ): string {
    $p = ivy_esign_document_properties( $row['document_id'] );
    ivy_esign_update( (int) $row['id'], [ 'checked_at' => ivy_esign_now() ] );
    if ( ! $p['ok'] || $p['status'] === '' ) return '';

    $status = $p['status'];
    if ( $status === 'completed' ) {
        ivy_esign_mark_completed( $row );
    } elseif ( $status !== $row['status'] && $status !== 'draft' ) {
        ivy_esign_update( (int) $row['id'], [ 'status' => $status ] );
    }
    return $status;
}

/**
 * Mark complete and send notices exactly once (notified_at is claimed with a
 * conditional UPDATE so cron + a manual refresh can't both send them).
 */
function ivy_esign_mark_completed( array $row ): void {
    global $wpdb;
    $t = ivy_esign_table();
    $wpdb->query( $wpdb->prepare(
        "UPDATE $t SET status = 'completed', completed_at = COALESCE(completed_at, %s) WHERE id = %d",
        ivy_esign_now(), (int) $row['id']
    ) );
    $claimed = $wpdb->query( $wpdb->prepare(
        "UPDATE $t SET notified_at = %s WHERE id = %d AND notified_at IS NULL",
        ivy_esign_now(), (int) $row['id']
    ) );
    if ( $claimed !== 1 ) return;

    $row['status'] = 'completed';
    if ( ! empty( $row['contains_payment'] ) ) {
        ivy_esign_mail_payment_copy( $row );
    }
    if ( ivy_esign_setting( 'notify_sender' ) ) {
        ivy_esign_mail_sender( $row );
    }
}

/** History link for emails: the front-end E-Sign page if there is one, else wp-admin. */
function ivy_esign_history_url( array $args = [] ): string {
    $front = (string) get_option( 'ivy_esign_front_url', '' );
    foreach ( $args as $k => $v ) $args[ $k ] = rawurlencode( (string) $v );
    if ( $front !== '' ) {
        return add_query_arg( array_merge( [ 'ive_view' => 'history' ], isset( $args['s'] ) ? [ 'ive_s' => $args['s'] ] : [] ), $front );
    }
    return add_query_arg( array_merge( [ 'page' => 'ivy-esign-history' ], isset( $args['s'] ) ? [ 'ive_s' => $args['s'] ] : [] ), admin_url( 'admin.php' ) );
}

/** "Signed" notice to whoever sent it. Never carries the PDF for payment docs. */
function ivy_esign_mail_sender( array $row ): void {
    $u = get_userdata( (int) $row['sent_by'] );
    if ( ! $u || ! is_email( $u->user_email ) ) return;

    $lines = [
        $row['recipient_name'] . ' <' . $row['recipient_email'] . '> signed "' . $row['title'] . '".',
        '',
    ];
    if ( ! empty( $row['contains_payment'] ) ) {
        $lines[] = 'This document contains payment information, so the signed copy went to billing only.';
    } else {
        $lines[] = 'Download the signed copy from E-Sign History:';
        $lines[] = ivy_esign_history_url( [ 's' => $row['recipient_email'] ] );
    }
    wp_mail( $u->user_email, 'Signed: ' . $row['title'], implode( "\n", $lines ) );
}

/** Signed payment doc → the secure billing address from Settings (if set). */
function ivy_esign_mail_payment_copy( array $row ): bool {
    $to = trim( (string) ivy_esign_setting( 'payment_email' ) );
    if ( $to === '' || ! is_email( $to ) ) return false;

    $dl = ivy_esign_download( $row['document_id'] );
    if ( ! $dl['ok'] ) return false;

    $dir  = trailingslashit( get_temp_dir() ) . 'ivy-esign-' . wp_generate_password( 8, false );
    wp_mkdir_p( $dir );
    $file = $dir . '/' . ( sanitize_file_name( $row['title'] ) ?: 'signed' ) . '_signed.pdf';
    file_put_contents( $file, $dl['bytes'] );

    $body = "Signed document with payment information attached.\n\n"
          . 'Document: ' . $row['title'] . "\n"
          . 'Signer: ' . $row['recipient_name'] . ' <' . $row['recipient_email'] . ">\n"
          . 'Sent by: ' . ivy_esign_user_label( (int) $row['sent_by'] ) . "\n"
          . 'BoldSign document ID: ' . $row['document_id'] . "\n";
    $ok = wp_mail( $to, 'Signed (payment info): ' . $row['title'], $body, '', [ $file ] );

    @unlink( $file );
    @rmdir( $dir );
    return $ok;
}
