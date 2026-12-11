<?php
/**
 * History. Sales reps see their own sends; ivy_esign_view_all sees everyone's.
 * Signed payment docs (every EFT authorization) download only for
 * ivy_esign_view_payment.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_esign_view_history(): void {
    ivy_esign_light_sweep();

    $status = sanitize_key( $_GET['ive_status'] ?? '' );
    $search = sanitize_text_field( wp_unslash( $_GET['ive_s'] ?? '' ) );
    $mine   = ! empty( $_GET['ive_mine'] );
    $paged  = max( 1, (int) ( $_GET['ive_pg'] ?? 1 ) );
    $per    = 50;
    $q      = ivy_esign_query( [ 'status' => $status, 'search' => $search, 'mine' => $mine, 'page' => $paged, 'per_page' => $per ] );
    $pages  = (int) ceil( $q['total'] / $per );
    $seeAll = current_user_can( 'ivy_esign_view_all' );
    ?>
    <h2>History</h2>
    <form method="get" action="<?php echo esc_url( strtok( ivy_esign_url( 'history' ), '?' ) ); ?>" class="ive-inline" style="margin:0 0 12px">
        <?php echo ivy_esign_get_form_fields( 'history' ); // phpcs:ignore ?>
        <select name="ive_status">
            <option value="">All statuses</option>
            <?php foreach ( [ 'pending' => 'Waiting to sign', 'completed' => 'Signed', 'declined' => 'Declined', 'revoked' => 'Revoked', 'expired' => 'Expired' ] as $k => $l ) : ?>
                <option value="<?php echo esc_attr( $k ); ?>" <?php selected( $status, $k ); ?>><?php echo esc_html( $l ); ?></option>
            <?php endforeach; ?>
        </select>
        <input type="search" name="ive_s" value="<?php echo esc_attr( $search ); ?>" placeholder="Business, name, email or Hold List ID" style="width:280px">
        <?php if ( $seeAll ) : ?>
            <label class="ive-check" style="margin:0"><input type="checkbox" name="ive_mine" value="1" <?php checked( $mine ); ?>> Only mine</label>
        <?php endif; ?>
        <button class="ive-btn">Filter</button>
        <span class="ive-hint">Statuses update from BoldSign every 10 minutes.</span>
    </form>

    <div class="ive-tablewrap">
    <table class="ive-table">
        <thead><tr>
            <th>Sent</th><th>Document</th><th>Signer</th>
            <?php if ( $seeAll ) : ?><th>Sent by</th><?php endif; ?>
            <th>Status</th><th></th>
        </tr></thead>
        <tbody>
        <?php if ( ! $q['rows'] ) : ?>
            <tr><td colspan="6" class="ive-empty">Nothing here yet.</td></tr>
        <?php endif; ?>
        <?php foreach ( $q['rows'] as $row ) : ?>
            <tr>
                <td><?php echo esc_html( mysql2date( 'M j, Y g:i a', $row['sent_at'] ) ); ?></td>
                <td>
                    <strong><?php echo esc_html( $row['title'] ); ?></strong>
                    <?php if ( $row['doc_type'] === 'eft' ) : ?><span class="ive-tag">EFT</span><?php endif; ?>
                    <?php if ( $row['contains_payment'] ) : ?><span class="ive-lock dashicons dashicons-lock" title="Contains payment information"></span><?php endif; ?>
                    <?php if ( $row['hl_id'] ) : ?><div class="ive-hint">Hold List <?php echo esc_html( $row['hl_id'] ); ?></div><?php endif; ?>
                    <?php if ( $row['note'] ) : ?><div class="ive-hint"><?php echo esc_html( $row['note'] ); ?></div><?php endif; ?>
                    <?php if ( $row['cc_emails'] ) : ?><div class="ive-hint">CC: <?php echo esc_html( $row['cc_emails'] ); ?></div><?php endif; ?>
                </td>
                <td><?php echo esc_html( $row['recipient_name'] ); ?><div class="ive-hint"><?php echo esc_html( $row['recipient_email'] ); ?></div></td>
                <?php if ( $seeAll ) : ?><td><?php echo esc_html( ivy_esign_user_label( (int) $row['sent_by'] ) ); ?></td><?php endif; ?>
                <td>
                    <?php echo ivy_esign_status_badge( $row['status'] ); // phpcs:ignore ?>
                    <?php if ( $row['completed_at'] ) : ?><div class="ive-hint"><?php echo esc_html( mysql2date( 'M j, g:i a', $row['completed_at'] ) ); ?></div><?php endif; ?>
                </td>
                <td class="ive-actions"><?php ivy_esign_row_actions( $row ); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ( $pages > 1 ) : ?>
        <div class="ive-pages">
            <?php echo paginate_links( [ // phpcs:ignore -- core escapes
                'base'    => ivy_esign_url( 'history', array_filter( [ 'ive_status' => $status, 'ive_s' => $search, 'ive_mine' => $mine ? '1' : '' ] ) ) . '&ive_pg=%#%',
                'format'  => '',
                'current' => $paged,
                'total'   => $pages,
            ] ); ?>
        </div>
    <?php endif;
}

function ivy_esign_row_actions( array $row ): void {
    $btn = function ( string $act, string $label, string $confirm = '', bool $askReason = false ) use ( $row ) {
        $onsubmit = '';
        if ( $askReason ) {
            $onsubmit = "var r=prompt('Reason (shown to the signer):','');if(r===null)return false;this.reason.value=r;";
        } elseif ( $confirm !== '' ) {
            $onsubmit = 'return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');';
        }
        echo '<form method="post" action="' . esc_url( ivy_esign_post_url() ) . '"' . ( $onsubmit ? ' onsubmit="' . $onsubmit . '"' : '' ) . '>'
           . '<input type="hidden" name="action" value="ivy_esign_row">'
           . '<input type="hidden" name="do" value="' . esc_attr( $act ) . '">'
           . '<input type="hidden" name="id" value="' . (int) $row['id'] . '">'
           . '<input type="hidden" name="reason" value="">'
           . ivy_esign_base_field()
           . wp_nonce_field( 'ivy_esign_row_' . $row['id'], '_wpnonce', false, false )
           . '<button class="ive-btn ive-btn-sm">' . esc_html( $label ) . '</button></form>';
    };

    if ( $row['status'] === 'completed' ) {
        if ( ivy_esign_can_download( $row ) ) {
            $url = ivy_esign_action_url( 'ivy_esign_download', [ 'id' => (int) $row['id'] ], 'ivy_esign_dl_' . $row['id'] );
            echo '<a class="ive-btn ive-btn-sm ive-btn-primary" href="' . esc_url( $url ) . '">Download signed PDF</a>';
        } elseif ( $row['contains_payment'] ) {
            echo '<span class="ive-hint"><span class="dashicons dashicons-lock"></span> Billing only</span>';
        }
        return;
    }
    if ( ivy_esign_can_act( $row ) ) {
        $btn( 'refresh', 'Check status' );
        $btn( 'remind', 'Send reminder', 'Email the signer a reminder now?' );
        $btn( 'revoke', 'Revoke', '', true );
    }
}

add_action( 'admin_post_ivy_esign_row', function () {
    $id = (int) ( $_POST['id'] ?? 0 );
    check_admin_referer( 'ivy_esign_row_' . $id );
    $row = ivy_esign_get( $id );
    if ( ! $row || ! ivy_esign_can_see( $row ) ) wp_die( 'Not allowed.', 403 );

    $do = sanitize_key( $_POST['do'] ?? '' );
    if ( ! ivy_esign_can_act( $row ) ) ivy_esign_go( 'history', [], '', 'That document is no longer waiting for a signature.' );

    if ( $do === 'refresh' ) {
        $s = ivy_esign_refresh_row( $row );
        $s === ''
            ? ivy_esign_go( 'history', [], '', 'Could not reach BoldSign.' )
            : ivy_esign_go( 'history', [], '"' . $row['title'] . '": ' . wp_strip_all_tags( ivy_esign_status_badge( $s ) ) );
    }
    if ( $do === 'remind' ) {
        $r = ivy_esign_remind( $row['document_id'] );
        $r['ok']
            ? ivy_esign_go( 'history', [], 'Reminder sent to ' . $row['recipient_email'] . '.' )
            : ivy_esign_go( 'history', [], '', $r['error'] );
    }
    if ( $do === 'revoke' ) {
        $r = ivy_esign_revoke( $row['document_id'], sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ) );
        if ( ! $r['ok'] ) ivy_esign_go( 'history', [], '', $r['error'] );
        ivy_esign_update( $id, [ 'status' => 'revoked' ] );
        ivy_esign_go( 'history', [], 'Revoked "' . $row['title'] . '".' );
    }
    ivy_esign_go( 'history' );
} );

/** Stream the signed PDF from BoldSign (nothing is stored on ivyweb). */
add_action( 'admin_post_ivy_esign_download', function () {
    $id = (int) ( $_GET['id'] ?? 0 );
    check_admin_referer( 'ivy_esign_dl_' . $id );
    $row = ivy_esign_get( $id );
    if ( ! $row || ! ivy_esign_can_download( $row ) ) wp_die( 'You don\'t have access to this signed document.', 403 );

    $dl = ivy_esign_download( $row['document_id'] );
    if ( ! $dl['ok'] ) wp_die( esc_html( $dl['error'] ) );

    $name = ( sanitize_file_name( $row['title'] ) ?: 'document' ) . '_signed.pdf';
    nocache_headers();
    header( 'Content-Type: application/pdf' );
    header( 'Content-Disposition: attachment; filename="' . $name . '"' );
    header( 'Content-Length: ' . strlen( $dl['bytes'] ) );
    echo $dl['bytes']; // phpcs:ignore
    exit;
} );
