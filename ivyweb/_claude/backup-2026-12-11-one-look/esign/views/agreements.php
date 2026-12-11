<?php
/**
 * Agreements screen + "Mark accepted" on saved quotes.
 *
 * Sales: on a saved quote, "Mark accepted" (who signs + optional note).
 *        Agreements shows their own accepted quotes and where each one is.
 * Admin team (ivy_esign_agreements): sees every agreement, opens it to save
 *        as PDF for BoldSign, then marks it Sent and later Signed.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_esign_view_agreements(): void {
    if ( ! ivy_esign_quote_builder_ready() ) {
        echo '<div class="ive-notice ive-notice-error">The quote builder isn\'t loaded, so there are no agreements to show.</div>';
        return;
    }
    $manage   = ivy_esign_can_manage_agreements();
    $statuses = ivy_esign_agreement_statuses();
    $filter   = sanitize_key( $_GET['ive_status'] ?? ( $manage ? 'ready' : '' ) );
    if ( $filter !== '' && $filter !== 'all' && ! isset( $statuses[ $filter ] ) ) $filter = '';
    if ( $filter === 'all' ) $filter = '';

    $args = [
        'post_type'      => TFQB_CPT,
        'post_status'    => 'publish',
        'posts_per_page' => 300,
        'meta_query'     => [ [ 'key' => IVY_ESIGN_AGREEMENT_META, 'compare' => 'EXISTS' ] ],
    ];
    if ( ! $manage && ! current_user_can( 'manage_options' ) ) $args['author'] = get_current_user_id();
    $rows   = [];
    $counts = [];
    foreach ( get_posts( $args ) as $p ) {
        $a = ivy_esign_agreement_get( $p->ID );
        if ( ! $a ) continue;
        $counts[ $a['status'] ] = ( $counts[ $a['status'] ] ?? 0 ) + 1;
        if ( $filter !== '' && $a['status'] !== $filter ) continue;
        $rows[] = [ $p, $a ];
    }
    usort( $rows, fn( $x, $y ) => strcmp( (string) $y[1]['accepted_at'], (string) $x[1]['accepted_at'] ) );
    echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS
    ?>
    <h2>Purchase agreements</h2>
    <p class="ive-intro">
        <?php if ( $manage ) : ?>
            When sales marks a quote accepted, its purchase agreement (the quote, then a page of monthly services with a &ldquo;Paid by payment method #&rdquo; box for each) shows up here, and you get an email with the PDF.
            Click <strong>Download PDF</strong>, then in BoldSign use the <strong>EFT Authorization</strong> template, add this PDF in front of it, add the signer, and click <strong>Convert</strong> so the &ldquo;Paid by payment method #&rdquo; boxes appear.
        <?php else : ?>
            Quotes you've marked accepted. The admin team sends the purchase agreement through BoldSign; you'll see its status here.
            To start one, open a saved quote and click <strong>Mark accepted</strong>.
        <?php endif; ?>
    </p>

    <nav class="ive-inline" style="margin:0 0 12px">
        <?php
        $link = function ( string $key, string $label, int $n ) use ( $filter ) {
            $active = ( $key === 'all' && $filter === '' ) || $key === $filter;
            printf( '<a class="ive-btn ive-btn-sm%s" href="%s">%s%s</a>', $active ? ' ive-btn-primary' : '', esc_url( ivy_esign_url( 'agreements', [ 'ive_status' => $key ] ) ), esc_html( $label ), $n ? ' (' . $n . ')' : '' );
        };
        foreach ( $statuses as $k => $label ) $link( $k, $label, (int) ( $counts[ $k ] ?? 0 ) );
        $link( 'all', 'All', array_sum( $counts ) );
        ?>
    </nav>

    <div class="ive-tablewrap">
    <table class="ive-table">
        <thead><tr><th>Customer</th><th>Send to</th><th>Accepted</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php if ( ! $rows ) : ?>
            <tr><td colspan="5" class="ive-empty">Nothing here.</td></tr>
        <?php endif; ?>
        <?php foreach ( $rows as [ $p, $a ] ) :
            $rec = tfqb_get_quote( $p->ID );
            if ( ! $rec ) continue;
            $t   = ivy_esign_agreement_totals( $rec['quote'] );
            ?>
            <tr>
                <td>
                    <strong><?php echo esc_html( $rec['meta']['business_name'] ?? '' ); ?></strong><br>
                    <span class="ive-hint"><?php echo esc_html( $rec['meta']['quote_no'] ?? '' ); ?>
                        <?php if ( ! empty( $rec['inputs']['customer_id'] ) ) echo ' · HL ' . esc_html( $rec['inputs']['customer_id'] ); ?>
                        <?php if ( $t['once'] ) echo ' · ' . esc_html( tfqb_money( $t['once'] ) ) . ' now'; ?>
                        <?php if ( $t['monthly'] ) echo ' · ' . esc_html( tfqb_money( $t['monthly'] ) ) . '/mo'; ?></span>
                </td>
                <td>
                    <?php echo esc_html( $a['signer_name'] ); ?><?php echo $a['signer_title'] !== '' ? ', ' . esc_html( $a['signer_title'] ) : ''; ?> <?php echo ivy_esign_copy_btn( $a['signer_name'], 'Copy name' ); // phpcs:ignore ?><br>
                    <span class="ive-hint"><?php echo esc_html( $a['signer_email'] ); ?></span> <?php echo ivy_esign_copy_btn( $a['signer_email'], 'Copy email' ); // phpcs:ignore ?>
                    <?php if ( $a['note'] !== '' ) : ?><div class="ive-hint" style="margin-top:4px">Note: <em><?php echo esc_html( $a['note'] ); ?></em></div><?php endif; ?>
                    <?php if ( $a['customer_message'] !== '' ) : ?><div class="ive-hint" style="margin-top:4px">Message on the services page: <em><?php echo esc_html( wp_trim_words( $a['customer_message'], 14 ) ); ?></em></div><?php endif; ?>
                </td>
                <td>
                    <?php echo esc_html( mysql2date( 'M j, Y', $a['accepted_at'] ) ); ?><br>
                    <span class="ive-hint"><?php echo esc_html( ivy_esign_user_label( (int) $a['accepted_by'] ) ); ?></span>
                </td>
                <td>
                    <?php echo ivy_esign_agreement_badge( $a['status'] ); // phpcs:ignore ?>
                    <?php if ( ! empty( $a['sent_at'] ) && $a['status'] !== 'ready' ) : ?>
                        <div class="ive-hint">Sent <?php echo esc_html( mysql2date( 'M j', $a['sent_at'] ) ); ?> by <?php echo esc_html( ivy_esign_user_label( (int) $a['sent_by'] ) ); ?></div>
                    <?php endif; ?>
                    <?php if ( ! empty( $a['signed_at'] ) && $a['status'] === 'signed' ) : ?>
                        <div class="ive-hint">Signed <?php echo esc_html( mysql2date( 'M j', $a['signed_at'] ) ); ?></div>
                    <?php endif; ?>
                </td>
                <td class="ive-actions">
                    <?php if ( $a['status'] !== 'cancelled' ) : ?>
                        <a class="ive-btn ive-btn-sm<?php echo $manage && $a['status'] === 'ready' ? ' ive-btn-primary' : ''; ?>" href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $p->ID ) ); ?>">Download PDF</a>
                        <a class="ive-btn ive-btn-sm" href="<?php echo esc_url( ivy_esign_agreement_preview_url( $p->ID ) ); ?>" target="_blank" rel="noopener">Preview</a>
                    <?php endif; ?>
                    <?php if ( $a['status'] === 'ready' && ( $manage || tfqb_user_can_view_quote( $p->ID ) ) ) ivy_esign_agreement_message_form( $p->ID, $a ); ?>
                    <?php ivy_esign_agreement_actions( $p->ID, $a, $manage ); ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php
}

/** Status buttons for one agreement row. */
function ivy_esign_agreement_actions( int $quoteId, array $a, bool $manage, string $return = '' ): void {
    $btn = function ( string $do, string $label, string $confirm = '', bool $primary = false ) use ( $quoteId, $return ) {
        echo '<form method="post" action="' . esc_url( ivy_esign_post_url() ) . '"' . ( $confirm !== '' ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
        echo '<input type="hidden" name="action" value="ivy_esign_agreement">';
        echo '<input type="hidden" name="quote" value="' . (int) $quoteId . '">';
        echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
        if ( $return !== '' ) echo '<input type="hidden" name="ive_return" value="' . esc_attr( $return ) . '">';
        echo ivy_esign_base_field(); // phpcs:ignore
        wp_nonce_field( 'ivy_esign_agreement_' . $quoteId );
        // On the saved quote, use the quote builder's button look; on the Agreements screen, E-Sign's.
        $cls = $return !== '' ? 'button tfqb-btn' . ( $primary ? ' button-primary tfqb-btn-primary' : '' ) : 'ive-btn ive-btn-sm' . ( $primary ? ' ive-btn-primary' : '' );
        echo '<button class="' . $cls . '">' . esc_html( $label ) . '</button></form>';
    };
    if ( $manage ) {
        switch ( $a['status'] ) {
            case 'ready':
                $btn( 'sent', 'Mark sent', '', true );
                $btn( 'cancel', 'Cancel', 'Cancel this agreement? You can reopen it later.' );
                break;
            case 'sent':
                $btn( 'signed', 'Mark signed', '', true );
                $btn( 'ready', 'Back to ready' );
                $btn( 'cancel', 'Cancel', 'Cancel this agreement? You can reopen it later.' );
                break;
            case 'signed':
                $btn( 'sent', 'Not signed yet' );
                break;
            case 'cancelled':
                $btn( 'ready', 'Reopen' );
                break;
        }
    }
    if ( $a['status'] === 'ready' && tfqb_user_can_view_quote( $quoteId ) ) {
        $btn( 'unaccept', 'Undo accepted', 'Take this quote back to not accepted? The agreement is removed from this list.' );
    }
}

/** Textarea + live character count for the customer message. */
function ivy_esign_agreement_message_field( string $value ): string {
    $max = IVY_ESIGN_AGREEMENT_MSG_MAX;
    ob_start();
    ?>
    <textarea name="customer_message" rows="4" maxlength="<?php echo (int) $max; ?>" class="ive-agmsg" style="width:100%;box-sizing:border-box"
        oninput="var c=this.parentNode.querySelector('.ive-agmsg-n');if(c)c.textContent=(<?php echo (int) $max; ?>-this.value.length)+' characters left';"
        placeholder="e.g. Thanks for choosing Trash Flow! Joshua will call to schedule your onboarding once this is signed."><?php echo esc_textarea( $value ); ?></textarea>
    <div class="ive-hint"><span class="ive-agmsg-n"><?php echo (int) ( $max - mb_strlen( $value ) ); ?> characters left</span> &middot; printed on the services page. Leave blank for none.</div>
    <?php
    return (string) ob_get_clean();
}

/** "Edit message" on a ready agreement (sales or the admin team). */
function ivy_esign_agreement_message_form( int $quoteId, array $a, string $return = '' ): void {
    ?>
    <details class="ive-qa ive-agmsg-edit">
      <summary class="ive-btn ive-btn-sm"><?php echo $a['customer_message'] !== '' ? 'Edit message' : 'Add message'; ?></summary>
      <div class="ive-qa-pop" style="right:0;left:auto">
        <form method="post" action="<?php echo esc_url( ivy_esign_post_url() ); ?>">
          <input type="hidden" name="action" value="ivy_esign_agreement">
          <input type="hidden" name="quote" value="<?php echo (int) $quoteId; ?>">
          <input type="hidden" name="do" value="message">
          <?php if ( $return !== '' ) : ?><input type="hidden" name="ive_return" value="<?php echo esc_attr( $return ); ?>"><?php endif; ?>
          <?php echo ivy_esign_base_field(); // phpcs:ignore ?>
          <?php wp_nonce_field( 'ivy_esign_agreement_' . $quoteId ); ?>
          <label style="display:block;font-weight:600;font-size:12px;margin:0 0 4px">Message to the customer</label>
          <?php echo ivy_esign_agreement_message_field( (string) $a['customer_message'] ); // phpcs:ignore ?>
          <p style="margin-top:10px"><button class="ive-btn ive-btn-sm ive-btn-primary">Save message</button></p>
        </form>
      </div>
    </details>
    <?php
}

add_action( 'admin_post_ivy_esign_agreement', function () {
    $id = (int) ( $_POST['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_agreement_' . $id );
    $a  = ivy_esign_quote_builder_ready() ? ivy_esign_agreement_get( $id ) : null;
    if ( ! $a ) ivy_esign_go( 'agreements', [], '', 'Agreement not found.' );
    $do     = sanitize_key( $_POST['do'] ?? '' );
    $manage = ivy_esign_can_manage_agreements();
    $now    = ivy_esign_now();
    $biz    = (string) ( ( tfqb_get_quote( $id )['meta']['business_name'] ) ?? 'the customer' );
    // Buttons on the saved quote send people back to the quote instead of the Agreements list.
    $return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ive_return'] ?? '' ) ), '' );
    $go = static function ( array $args, string $msg ) use ( $return ) {
        if ( $return !== '' ) {
            wp_safe_redirect( add_query_arg( 'ive_agmsg', rawurlencode( $msg ), remove_query_arg( [ 'ive_agmsg', 'ive_accepted', 'ive_notified' ], $return ) ) );
            exit;
        }
        ivy_esign_go( 'agreements', $args, $msg );
    };

    if ( $do === 'unaccept' ) {
        if ( $a['status'] !== 'ready' || ! tfqb_user_can_view_quote( $id ) ) wp_die( 'Not allowed.', 403 );
        delete_post_meta( $id, IVY_ESIGN_AGREEMENT_META );
        update_post_meta( $id, '_tfqb_status', 'active' );
        $go( [], 'Quote for ' . $biz . ' is back to not accepted.' );
    }
    if ( $do === 'message' ) {
        if ( $a['status'] !== 'ready' || ( ! $manage && ! tfqb_user_can_view_quote( $id ) ) ) wp_die( 'Not allowed.', 403 );
        $a['customer_message'] = ivy_esign_agreement_clean_message( $_POST['customer_message'] ?? '' );
        ivy_esign_agreement_save( $id, $a );
        $go( [ 'ive_status' => 'ready' ], 'Message updated for ' . $biz . '. Download the PDF again to get the new version.' );
    }
    if ( ! $manage ) wp_die( 'Not allowed.', 403 );

    switch ( $do ) {
        case 'sent':
            $a['status']    = 'sent';
            $a['sent_at']   = $a['sent_at'] ?: $now;
            $a['sent_by']   = $a['sent_by'] ?: get_current_user_id();
            $a['signed_at'] = '';
            $msg = 'Marked sent: ' . $biz . '.';
            break;
        case 'signed':
            $a['status'] = 'signed';
            $a['signed_at'] = $now;
            $msg = 'Marked signed: ' . $biz . '.';
            break;
        case 'ready':
            $a['status']  = 'ready';
            $a['sent_at'] = '';
            $a['sent_by'] = 0;
            $a['signed_at'] = '';
            $msg = $biz . ' is back to ready to send.';
            break;
        case 'cancel':
            $a['status'] = 'cancelled';
            $msg = 'Cancelled: ' . $biz . '.';
            break;
        default:
            ivy_esign_go( 'agreements', [], '', 'Unknown action.' );
    }
    ivy_esign_agreement_save( $id, $a );
    $go( [ 'ive_status' => $a['status'] ], $msg );
} );

/** Styles for the small pop-up forms (Mark accepted, Edit message). */
function ivy_esign_qa_css(): string {
    static $done = false;
    if ( $done ) return '';
    $done = true;
    return '<style>.ive-qa{position:relative;display:inline-block}.ive-qa>summary{list-style:none;cursor:pointer}.ive-qa>summary::-webkit-details-marker{display:none}'
        . '.ive-qa-pop{position:absolute;z-index:50;top:calc(100% + 6px);left:0;width:380px;background:#fff;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:14px;font-size:13px;color:#111827}'
        . '.ive-qa-pop label{display:block;font-weight:600;font-size:12px;margin:8px 0 3px}.ive-qa-pop textarea{font:inherit;padding:6px 8px;border:1px solid #cbd5e1;border-radius:5px}.ive-qa-pop input{width:100%;box-sizing:border-box;padding:6px 8px;border:1px solid #cbd5e1;border-radius:5px}'
        . '.ive-qa-pop p{margin:0 0 6px;color:#4b5563}.ive-qa-done{display:inline-flex;align-items:center;gap:8px;padding:4px 10px;border-radius:6px;background:#eef6dd;color:#3f5a0a;font-weight:600;font-size:13px}'
        . '.ive-qa-done a{font-weight:400}'
        . '.ive-copy{font:inherit;font-size:11px;padding:1px 7px;margin-left:4px;border:1px solid #cbd5e1;border-radius:4px;background:#fff;color:#374151;cursor:pointer;vertical-align:1px}.ive-copy:hover{border-color:#6b7280}'
        . '.ive-agp-row{display:flex;gap:10px;margin:4px 0}.ive-agp-row>strong{width:62px;flex:none;font-size:12px;color:#374151}.ive-agp-steps{margin:6px 0 8px 18px;padding:0;font-size:12.5px}.ive-agp-steps li{margin:2px 0}'
        . '.ive-agp-actions{display:flex;flex-wrap:wrap;gap:6px}.ive-agp-actions form{margin:0}.ive-agpanel .ive-qa-pop .button{margin-right:4px}</style>';
}

/* ------------------------------------------------------------------ */
/* On a saved quote: "Mark accepted" / agreement status               */
/* ------------------------------------------------------------------ */

add_action( 'tfqb_quote_view_actions', function ( $quoteId, $rec = null ) {
    $quoteId = (int) $quoteId;
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $quoteId ) ) return;
    $rec = is_array( $rec ) ? $rec : tfqb_get_quote( $quoteId );
    if ( ! $rec ) return;
    $a = ivy_esign_agreement_get( $quoteId );

    echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS

    if ( $a ) {
        ivy_esign_quote_agreement_panel( $quoteId, $a );
        return;
    }
    if ( $rec['status'] !== 'active' ) return; // expired or superseded quotes can't be accepted

    // Who signs: the quote's contact, with Hold List contacts to pick from.
    $contacts = [];
    $hlId     = (int) preg_replace( '/\D/', '', (string) ( $rec['inputs']['customer_id'] ?? '' ) );
    if ( $hlId > 0 && function_exists( 'ivy_esign_hl_fetch' ) ) {
        $hl = ivy_esign_hl_fetch( $hlId );
        if ( ! empty( $hl['ok'] ) ) $contacts = $hl['contacts'];
    }
    $name  = (string) ( $rec['meta']['contact_name'] ?? '' );
    $email = '';
    $title = '';
    foreach ( $contacts as $c ) {
        if ( $name === '' || strcasecmp( trim( $c['name'] ), trim( $name ) ) === 0 ) {
            $name  = $c['name'];
            $email = $c['email'];
            $title = $c['title'];
            break;
        }
    }
    ?>
    <details class="ive-qa">
      <summary class="button tfqb-btn">Mark accepted</summary>
      <div class="ive-qa-pop">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <input type="hidden" name="action" value="ivy_esign_quote_accept">
          <input type="hidden" name="quote" value="<?php echo (int) $quoteId; ?>">
          <input type="hidden" name="ive_return" value="<?php echo esc_attr( remove_query_arg( [ 'ive_accepted', 'ive_notified', 'tfqb_msg', 'tfqb_err', 'tfqb_to' ], wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) ); ?>">
          <?php wp_nonce_field( 'ivy_esign_quote_accept_' . $quoteId ); ?>
          <p>The customer said yes? This makes the purchase agreement (quote + services page; the payment form is the BoldSign template) for the admin team to send through BoldSign.</p>
          <?php if ( $contacts ) : ?>
            <label>Hold List contact</label>
            <select onchange="var o=this.options[this.selectedIndex],f=this.form;f.signer_name.value=o.dataset.name||'';f.signer_email.value=o.dataset.email||'';f.signer_title.value=o.dataset.title||'';" style="width:100%">
              <option value="">Pick a contact…</option>
              <?php foreach ( $contacts as $c ) : ?>
                <option data-name="<?php echo esc_attr( $c['name'] ); ?>" data-email="<?php echo esc_attr( $c['email'] ); ?>" data-title="<?php echo esc_attr( $c['title'] ); ?>"><?php echo esc_html( $c['name'] . ( $c['email'] ? ' (' . $c['email'] . ')' : '' ) ); ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
          <label>Who signs</label>
          <input type="text" name="signer_name" required value="<?php echo esc_attr( $name ); ?>">
          <label>Their email</label>
          <input type="email" name="signer_email" required value="<?php echo esc_attr( $email ); ?>">
          <label>Their title <span style="font-weight:400;color:#6b7280">(optional)</span></label>
          <input type="text" name="signer_title" value="<?php echo esc_attr( $title ); ?>">
          <label>Message to the customer <span style="font-weight:400;color:#6b7280">(optional, printed on the services page)</span></label>
          <?php echo ivy_esign_agreement_message_field( '' ); // phpcs:ignore ?>
          <label>Note for the admin team <span style="font-weight:400;color:#6b7280">(optional, not printed)</span></label>
          <input type="text" name="note" placeholder="e.g. send by Friday">
          <?php $team = ivy_esign_agreement_recipients(); ?>
          <?php if ( $team ) : ?>
          <label style="font-weight:400;display:flex;gap:6px;align-items:flex-start;margin-top:10px"><input type="checkbox" name="notify" value="1" checked style="width:auto;margin-top:2px">
            <span>Email the admin team the agreement PDF (<?php echo esc_html( implode( ', ', array_values( $team ) ) ); ?>)</span></label>
          <?php else : ?>
          <p style="margin-top:10px;color:#b45309">Nobody is set up to get agreement emails yet. Pick the admin team in E-Sign → Settings → Purchase agreement.</p>
          <?php endif; ?>
          <p style="margin-top:12px"><button class="button button-primary tfqb-btn tfqb-btn-primary">Mark accepted</button></p>
        </form>
      </div>
    </details>
    <?php
}, 10, 2 );

/** Notice after accepting (shown above the quote via the same hook's page). */
add_action( 'tfqb_quote_view_actions', function () {
    if ( ! empty( $_GET['ive_agmsg'] ) ) {
        echo '<span class="ive-qa-done">' . esc_html( wp_unslash( $_GET['ive_agmsg'] ) ) . '</span>';
        return;
    }
    if ( empty( $_GET['ive_accepted'] ) ) return;
    $n = sanitize_key( $_GET['ive_notified'] ?? '' );
    if ( $n === 'yes' ) {
        $who = get_transient( 'ivy_esign_notified_' . get_current_user_id() );
        $msg = 'Marked accepted. Emailed the agreement to ' . ( $who ? $who : 'the admin team' ) . '.';
        $style = '';
    } elseif ( $n === 'off' ) {
        $msg = 'Marked accepted. Nobody was emailed — let the admin team know it\'s on the Agreements list.';
        $style = ' style="background:#fef3c7;color:#92400e"';
    } else {
        $err = get_transient( 'ivy_esign_notify_err_' . get_current_user_id() );
        $msg = 'Marked accepted, but the email to the admin team failed' . ( $err ? ' (' . $err . ')' : '' ) . '. Let them know it\'s on the Agreements list.';
        $style = ' style="background:#fee2e2;color:#991b1b"';
    }
    echo '<span class="ive-qa-done"' . $style . '>' . esc_html( $msg ) . '</span>'; // phpcs:ignore -- $style is static
}, 5 );

add_action( 'admin_post_ivy_esign_quote_accept', function () {
    $id = (int) ( $_POST['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_quote_accept_' . $id );
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $id ) ) wp_die( 'Not allowed.', 403 );
    $rec    = tfqb_get_quote( $id );
    $return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ive_return'] ?? '' ) ), ivy_esign_agreements_url() );
    if ( ! $rec ) wp_die( 'Quote not found.', 404 );
    if ( ivy_esign_agreement_get( $id ) ) {
        wp_safe_redirect( $return );
        exit;
    }
    if ( $rec['status'] !== 'active' ) {
        wp_die( 'Only an active quote can be accepted. This one is ' . esc_html( $rec['status'] ) . ' — copy it to a new quote first.', 400 );
    }
    $email = sanitize_email( wp_unslash( $_POST['signer_email'] ?? '' ) );
    $name  = sanitize_text_field( wp_unslash( $_POST['signer_name'] ?? '' ) );
    if ( $name === '' || ! is_email( $email ) ) {
        wp_die( 'Enter who signs and a valid email address, then try again. <a href="javascript:history.back()">Go back</a>', 400 );
    }
    ivy_esign_agreement_save( $id, [
        'status'           => 'ready',
        'signer_name'      => $name,
        'signer_email'     => $email,
        'signer_title'     => sanitize_text_field( wp_unslash( $_POST['signer_title'] ?? '' ) ),
        'note'             => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ),
        'customer_message' => ivy_esign_agreement_clean_message( $_POST['customer_message'] ?? '' ),
        'accepted_by'      => get_current_user_id(),
        'accepted_at'      => ivy_esign_now(),
        'sent_by'          => 0,
        'sent_at'          => '',
        'signed_at'        => '',
        'notified'         => [],
    ] );
    update_post_meta( $id, '_tfqb_status', 'accepted' );

    // Tell the admin team (unless the box was unticked), and say who was told.
    $notified = 'off';
    if ( ! empty( $_POST['notify'] ) ) {
        $r = ivy_esign_agreement_notify( $id );
        if ( $r['sent'] ) {
            $notified = 'yes';
            $a = ivy_esign_agreement_get( $id );
            $a['notified'] = $r['sent'];
            ivy_esign_agreement_save( $id, $a );
            set_transient( 'ivy_esign_notified_' . get_current_user_id(), implode( ', ', $r['sent'] ), 5 * MINUTE_IN_SECONDS );
        } else {
            $notified = 'failed';
            set_transient( 'ivy_esign_notify_err_' . get_current_user_id(), $r['error'], 5 * MINUTE_IN_SECONDS );
        }
    }
    wp_safe_redirect( add_query_arg( [ 'ive_accepted' => '1', 'ive_notified' => $notified ], $return ) );
    exit;
} );

/* ------------------------------------------------------------------ */
/* Agreement panel on the saved quote + copy buttons                  */
/* ------------------------------------------------------------------ */

/** Small "Copy" button that puts $text on the clipboard (for pasting into BoldSign). */
function ivy_esign_copy_btn( string $text, string $label = 'Copy' ): string {
    if ( $text === '' ) return '';
    return '<button type="button" class="ive-copy" data-copy="' . esc_attr( $text ) . '" title="' . esc_attr( $label . ': ' . $text ) . '"'
        . ' onclick="var b=this;navigator.clipboard.writeText(b.dataset.copy).then(function(){var t=b.textContent;b.textContent=\'Copied\';setTimeout(function(){b.textContent=t;},1200);});">'
        . esc_html( $label ) . '</button>';
}

/**
 * Everything about the agreement, right on the saved quote: status, who signs
 * (with copy buttons for BoldSign), Download PDF / Preview, the BoldSign steps,
 * the customer message, and Mark sent / Mark signed. Same actions as the
 * Agreements list, so nobody has to switch screens.
 */
function ivy_esign_quote_agreement_panel( int $quoteId, array $a ): void {
    $manage = ivy_esign_can_manage_agreements();
    $labels = ivy_esign_agreement_statuses();
    $status = (string) ( $labels[ $a['status'] ] ?? $a['status'] );
    $return = remove_query_arg( [ 'ive_agmsg', 'ive_accepted', 'ive_notified', 'tfqb_msg', 'tfqb_err', 'tfqb_to' ], wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
    $open   = ! empty( $_GET['ive_agmsg'] ) || ! empty( $_GET['ive_accepted'] );
    ?>
    <details class="ive-qa ive-agpanel"<?php echo $open ? ' open' : ''; ?>>
      <summary class="button tfqb-btn">Agreement: <?php echo esc_html( $status ); ?> &#9662;</summary>
      <div class="ive-qa-pop" style="width:430px">
        <p style="margin:0 0 8px"><?php echo ivy_esign_agreement_badge( $a['status'] ); // phpcs:ignore ?>
          <?php if ( ! empty( $a['sent_at'] ) && $a['status'] !== 'ready' ) : ?> <span class="ive-hint">sent <?php echo esc_html( mysql2date( 'M j', $a['sent_at'] ) ); ?></span><?php endif; ?>
          <?php if ( ! empty( $a['signed_at'] ) && $a['status'] === 'signed' ) : ?> <span class="ive-hint">&middot; signed <?php echo esc_html( mysql2date( 'M j', $a['signed_at'] ) ); ?></span><?php endif; ?>
        </p>
        <div class="ive-agp-row"><strong>Send to</strong>
          <span><?php echo esc_html( $a['signer_name'] ); ?><?php echo $a['signer_title'] !== '' ? ', ' . esc_html( $a['signer_title'] ) : ''; ?> <?php echo ivy_esign_copy_btn( $a['signer_name'], 'Copy name' ); // phpcs:ignore ?><br>
          <?php echo esc_html( $a['signer_email'] ); ?> <?php echo ivy_esign_copy_btn( $a['signer_email'], 'Copy email' ); // phpcs:ignore ?></span></div>
        <?php if ( $a['note'] !== '' ) : ?><div class="ive-agp-row"><strong>Note</strong><span><em><?php echo esc_html( $a['note'] ); ?></em></span></div><?php endif; ?>

        <?php if ( $a['status'] !== 'cancelled' ) : ?>
        <p style="margin:10px 0">
          <a class="button<?php echo $a['status'] === 'ready' ? ' button-primary' : ''; ?>" href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ); ?>">Download PDF</a>
          <a class="button" href="<?php echo esc_url( ivy_esign_agreement_preview_url( $quoteId ) ); ?>" target="_blank" rel="noopener">Preview</a>
        </p>
        <?php endif; ?>

        <?php if ( $a['status'] === 'ready' && $manage ) : ?>
        <ol class="ive-agp-steps"><?php foreach ( ivy_esign_agreement_send_steps() as $step ) : ?><li><?php echo $step; // phpcs:ignore -- static text ?></li><?php endforeach; ?></ol>
        <?php endif; ?>

        <?php if ( $a['status'] === 'ready' ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:8px 0">
          <input type="hidden" name="action" value="ivy_esign_agreement">
          <input type="hidden" name="quote" value="<?php echo (int) $quoteId; ?>">
          <input type="hidden" name="do" value="message">
          <input type="hidden" name="ive_return" value="<?php echo esc_attr( $return ); ?>">
          <?php wp_nonce_field( 'ivy_esign_agreement_' . $quoteId ); ?>
          <label style="margin-top:0">Message to the customer</label>
          <?php echo ivy_esign_agreement_message_field( (string) $a['customer_message'] ); // phpcs:ignore ?>
          <p style="margin-top:6px"><button class="button">Save message</button></p>
        </form>
        <?php endif; ?>

        <div class="ive-agp-actions"><?php ivy_esign_agreement_actions( $quoteId, $a, $manage, $return ); ?></div>
        <?php if ( ! $manage && $a['status'] === 'ready' ) : ?><p class="ive-hint" style="margin-top:6px">The admin team sends it through BoldSign; its status shows here.</p><?php endif; ?>
        <p style="margin:8px 0 0"><a href="<?php echo esc_url( ivy_esign_agreements_url() ); ?>">All agreements &rarr;</a></p>
      </div>
    </details>
    <?php
}
