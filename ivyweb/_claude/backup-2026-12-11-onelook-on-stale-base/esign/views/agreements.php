<?php
/**
 * Agreements: the list (a queue) + the "next step" card on saved quotes.
 *
 * Sales: on a saved quote, "Customer said yes" (who signs + optional note).
 *        Agreements shows their own agreements and where each one is.
 * Admin team (ivy_esign_agreements): sees every agreement. Each row has ONE
 *        button for the next step; it opens the quote's card, which has the
 *        BoldSign steps. Rare actions sit under the row's ⋯ menu.
 * Looks: quote-builder/assets/tf-ui.css (loaded by ivy_esign_render()).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Where an agreement's quote (and its card) opens, in the same place as this screen. */
function ivy_esign_quote_card_url( int $quoteId ): string {
    $url = function_exists( 'tfqb_quote_view_url' )
        ? tfqb_quote_view_url( $quoteId, ivy_esign_is_front() )
        : add_query_arg( [ 'page' => 'tfqb-view', 'id' => $quoteId ], admin_url( 'admin.php' ) );
    return $url . '#ive-card';
}

/** "today", "1 day", "5 days" since a MySQL date. */
function ivy_esign_age( string $mysql ): string {
    $t = strtotime( $mysql );
    if ( ! $t ) return '';
    $days = (int) floor( ( strtotime( ivy_esign_now() ) - $t ) / 86400 );
    return $days <= 0 ? 'today' : ( $days === 1 ? '1 day' : $days . ' days' );
}

function ivy_esign_view_agreements(): void {
    if ( ! ivy_esign_quote_builder_ready() ) {
        echo '<div class="tf-page"><div class="tf-notice tf-notice-error">The quote builder isn\'t loaded, so there are no agreements to show.</div></div>';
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
    // To send: oldest first (it's a queue). Everything else: newest first.
    usort( $rows, fn( $x, $y ) => $filter === 'ready'
        ? strcmp( (string) $x[1]['accepted_at'], (string) $y[1]['accepted_at'] )
        : strcmp( (string) $y[1]['accepted_at'], (string) $x[1]['accepted_at'] ) );

    $tabs = [
        'ready'     => $manage ? 'To send' : 'Ready to send',
        'sent'      => 'Waiting for signature',
        'signed'    => 'Signed',
        'cancelled' => 'Cancelled',
        'all'       => 'All',
    ];
    ?>
    <div class="tf-page tf-agreements">
      <div>
        <div class="tf-cap tf-cap-teal">E-Sign</div>
        <h2 class="tf-h1">Purchase agreements</h2>
        <p class="tf-muted" style="margin:0;max-width:720px">
          <?php if ( $manage ) : ?>
            Quotes the customer said yes to. Open one to send it in BoldSign: the steps are on its card.
          <?php else : ?>
            Quotes you said yes to. The admin team sends them in BoldSign; you'll see where each one is here.
            To start one, open a saved quote and click <strong>Customer said yes</strong>.
          <?php endif; ?>
        </p>
      </div>

      <nav class="tf-tabs" aria-label="Agreement status">
        <?php foreach ( $tabs as $key => $label ) :
            $n = $key === 'all' ? array_sum( $counts ) : (int) ( $counts[ $key ] ?? 0 );
            if ( $key === 'cancelled' && ! $n && $filter !== 'cancelled' ) continue; // only when there are some
            $active = ( $key === 'all' && $filter === '' ) || $key === $filter;
            $count  = $n && $key !== 'all' ? ' <span class="tf-count' . ( $key === 'ready' && $manage ? ' tf-count-ours' : '' ) . '">' . $n . '</span>' : '';
            printf( '<a href="%s"%s>%s%s</a>', esc_url( ivy_esign_url( 'agreements', [ 'ive_status' => $key ] ) ), $active ? ' class="is-active" aria-current="page"' : '', esc_html( $label ), $count ); // phpcs:ignore -- $count is built from ints
        endforeach; ?>
      </nav>

      <div class="tf-queue" role="table" aria-label="Purchase agreements">
        <div class="tf-qrow tf-qhead" role="row">
          <span class="tf-cap" role="columnheader">Customer</span>
          <span class="tf-cap" role="columnheader">Signs</span>
          <span class="tf-cap" role="columnheader">Status</span>
          <span role="columnheader"><span class="tf-sr">Actions</span></span>
        </div>
        <?php if ( ! $rows ) : ?>
          <div class="tf-empty" role="row"><span role="cell"><?php echo $filter === 'ready' && $manage ? 'Nothing to send. Nice.' : 'Nothing here.'; ?></span></div>
        <?php endif; ?>
        <?php foreach ( $rows as [ $p, $a ] ) :
            $rec = tfqb_get_quote( $p->ID );
            if ( ! $rec ) continue;
            $t    = ivy_esign_agreement_totals( $rec['quote'] );
            $bits = array_filter( [
                (string) ( $rec['meta']['quote_no'] ?? '' ),
                ! empty( $rec['inputs']['customer_id'] ) ? 'HL ' . $rec['inputs']['customer_id'] : '',
                $t['once'] ? tfqb_money( $t['once'] ) . ' now' : '',
                $t['monthly'] ? tfqb_money( $t['monthly'] ) . '/mo' : '',
            ] );
            $card = ivy_esign_quote_card_url( (int) $p->ID );
            ?>
          <div class="tf-qrow" role="row">
            <div role="cell">
              <a class="tf-qname" href="<?php echo esc_url( $card ); ?>"><?php echo esc_html( $rec['meta']['business_name'] ?? '' ); ?></a>
              <div class="tf-small"><?php echo esc_html( implode( ' · ', $bits ) ); ?></div>
            </div>
            <div role="cell">
              <?php echo esc_html( $a['signer_name'] ); ?><?php echo $a['signer_title'] !== '' ? ', ' . esc_html( $a['signer_title'] ) : ''; ?>
              <div class="tf-small"><?php echo esc_html( $a['signer_email'] ); ?></div>
            </div>
            <div role="cell">
              <?php echo ivy_esign_agreement_pill( $a['status'] ); // phpcs:ignore -- escaped inside ?>
              <div class="tf-small">
                <?php if ( $a['status'] === 'ready' ) : ?>
                  <?php echo esc_html( ivy_esign_age( (string) $a['accepted_at'] ) . ' · from ' . ivy_esign_user_label( (int) $a['accepted_by'] ) ); ?>
                  <?php if ( $a['note'] !== '' ) : ?><br><strong style="color:#854d0e">Note: <?php echo esc_html( $a['note'] ); ?></strong><?php endif; ?>
                <?php elseif ( $a['status'] === 'sent' ) : ?>
                  Sent <?php echo esc_html( mysql2date( 'M j', (string) $a['sent_at'] ) ); ?><?php echo ! empty( $a['sent_by'] ) ? ' by ' . esc_html( ivy_esign_user_label( (int) $a['sent_by'] ) ) : ''; ?> &middot; <?php echo esc_html( ivy_esign_age( (string) $a['sent_at'] ) ); ?>
                <?php elseif ( $a['status'] === 'signed' ) : ?>
                  Signed <?php echo esc_html( mysql2date( 'M j, Y', (string) $a['signed_at'] ) ); ?>
                <?php else : ?>
                  Said yes <?php echo esc_html( mysql2date( 'M j', (string) $a['accepted_at'] ) ); ?>
                <?php endif; ?>
              </div>
            </div>
            <div class="tf-qact" role="cell"><?php ivy_esign_agreement_actions( (int) $p->ID, $a, $manage ); ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}

/**
 * One row's actions: ONE button for the next step (admin team), the rest under ⋯.
 * "Send in BoldSign" opens the quote's card, where the steps are.
 */
function ivy_esign_agreement_actions( int $quoteId, array $a, bool $manage ): void {
    $st   = (string) $a['status'];
    $form = static function ( string $do, string $label, string $class = '', string $confirm = '' ) use ( $quoteId ): string {
        ob_start();
        wp_nonce_field( 'ivy_esign_agreement_' . $quoteId );
        $nonce = (string) ob_get_clean();
        return '<form method="post" action="' . esc_url( ivy_esign_post_url() ) . '"' . ( $confirm !== '' ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>'
            . '<input type="hidden" name="action" value="ivy_esign_agreement">'
            . '<input type="hidden" name="quote" value="' . (int) $quoteId . '">'
            . '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
            . ivy_esign_base_field() . $nonce
            . '<button type="submit"' . ( $class !== '' ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
    };
    $card = ivy_esign_quote_card_url( $quoteId );

    // The one button.
    if ( $manage && $st === 'ready' ) {
        echo '<a class="tf-btn tf-btn-primary" href="' . esc_url( $card ) . '">Send in BoldSign</a>';
    } elseif ( $manage && $st === 'sent' ) {
        echo $form( 'signed', 'Customer signed it', 'tf-btn tf-btn-primary' ); // phpcs:ignore -- escaped inside
    } else {
        echo '<a class="tf-btn" href="' . esc_url( $card ) . '">Open</a>';
    }

    // Everything else.
    $more = [ '<a href="' . esc_url( $card ) . '">Open the quote</a>' ];
    if ( $st !== 'cancelled' ) {
        $more[] = '<a href="' . esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ) . '">Download agreement PDF</a>';
        $more[] = '<a href="' . esc_url( ivy_esign_agreement_preview_url( $quoteId ) ) . '" target="_blank" rel="noopener">Preview</a>';
    }
    $undo = '';
    if ( $st === 'ready' && tfqb_user_can_view_quote( $quoteId ) ) {
        $undo = $form( 'unaccept', 'Undo last step ("customer said yes")', '', 'Undo "customer said yes"? The agreement is removed and the quote is open again.' );
    } elseif ( $manage && $st === 'sent' ) {
        $undo = $form( 'ready', 'Undo last step (back to ready to send)', '', 'Move this back to ready to send?' );
    } elseif ( $manage && $st === 'signed' ) {
        $undo = $form( 'sent', 'Undo last step (not signed yet)', '', 'Move this back to waiting for signature?' );
    } elseif ( $manage && $st === 'cancelled' ) {
        $undo = $form( 'ready', 'Undo last step (reopen)' );
    }
    if ( $undo !== '' ) $more[] = '<hr>' . $undo;
    if ( $manage && ( $st === 'ready' || $st === 'sent' ) ) {
        $more[] = $form( 'cancel', 'Cancel agreement', 'tf-danger', 'Cancel this agreement? You can undo it from the ⋯ menu later.' );
    }
    echo '<details class="tf-menu"><summary class="tf-btn tf-btn-quiet" aria-label="More actions" title="More actions">&#8943;</summary>'
        . '<div class="tf-menu-list">' . implode( '', $more ) . '</div></details>'; // phpcs:ignore -- built above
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
        $go( [], 'Undone. The quote for ' . $biz . ' is open again.' );
    }
    if ( $do === 'message' ) {
        if ( $a['status'] !== 'ready' || ( ! $manage && ! tfqb_user_can_view_quote( $id ) ) ) wp_die( 'Not allowed.', 403 );
        $a['customer_message'] = ivy_esign_agreement_clean_message( $_POST['customer_message'] ?? '' );
        ivy_esign_agreement_save( $id, $a );
        $go( [ 'ive_status' => 'ready' ], 'Message saved for ' . $biz . '. Download the PDF again to get the new version.' );
    }
    if ( ! $manage ) wp_die( 'Not allowed.', 403 );

    switch ( $do ) {
        case 'sent':
            $a['status']    = 'sent';
            $a['sent_at']   = $a['sent_at'] ?: $now;
            $a['sent_by']   = $a['sent_by'] ?: get_current_user_id();
            $a['signed_at'] = '';
            $msg = 'Done. ' . $biz . ' is now waiting for signature.';
            break;
        case 'signed':
            $a['status'] = 'signed';
            $a['signed_at'] = $now;
            $msg = 'Done. ' . $biz . ' signed the agreement.';
            break;
        case 'ready':
            $a['status']  = 'ready';
            $a['sent_at'] = '';
            $a['sent_by'] = 0;
            $a['signed_at'] = '';
            $msg = 'Undone. ' . $biz . ' is back to ready to send.';
            break;
        case 'cancel':
            $a['status'] = 'cancelled';
            $msg = 'Cancelled the agreement for ' . $biz . '.';
            break;
        default:
            ivy_esign_go( 'agreements', [], '', 'Unknown action.' );
    }
    ivy_esign_agreement_save( $id, $a );
    $go( [ 'ive_status' => $a['status'] ], $msg );
} );

/* ------------------------------------------------------------------ */
/* On a saved quote: the "next step" card (assets/tf-ui.css)           */
/*   no agreement -> "Customer said yes" form, in the page             */
/*   agreement    -> status strip, BoldSign steps, one teal button     */
/* ------------------------------------------------------------------ */

/** Status pill in the shared look: amber = our move, blue = customer's, green = done, grey = nothing to do. */
function ivy_esign_agreement_pill( string $status ): string {
    $map    = [ 'ready' => 'tf-pill-ready', 'sent' => 'tf-pill-waiting', 'signed' => 'tf-pill-done', 'cancelled' => 'tf-pill-off' ];
    $labels = ivy_esign_agreement_statuses();
    return '<span class="tf-pill ' . esc_attr( $map[ $status ] ?? '' ) . '">' . esc_html( $labels[ $status ] ?? ucfirst( $status ) ) . '</span>';
}

/** Quote → Customer said yes → Sent → Signed. $stage: open | ready | sent | signed | cancelled. */
function ivy_esign_strip_html( string $stage ): string {
    $steps = [ 'Quote', 'Customer said yes', 'Sent', 'Signed' ];
    $done  = [ 'open' => 1, 'ready' => 2, 'sent' => 3, 'signed' => 4, 'cancelled' => 2 ][ $stage ] ?? 1;
    $out   = '<ol class="tf-strip">';
    foreach ( $steps as $i => $label ) {
        if ( $i > 0 ) $out .= '<li class="tf-strip-line' . ( $i < $done ? ' is-done' : '' ) . '" aria-hidden="true"></li>';
        if ( $stage === 'cancelled' && $i >= $done ) {
            $cls = 'is-off';
            $sr  = ' (cancelled)';
        } elseif ( $i < $done ) {
            $cls = 'is-done';
            $sr  = ' (done)';
        } elseif ( $i === $done ) {
            $cls = 'is-now' . ( $stage === 'ready' ? ' is-ours' : ( $stage === 'sent' ? ' is-theirs' : '' ) );
            $sr  = ' (next)';
        } else {
            $cls = '';
            $sr  = '';
        }
        $out .= '<li class="' . esc_attr( $cls ) . '">' . esc_html( $label ) . ( $sr !== '' ? '<span class="tf-sr">' . esc_html( $sr ) . '</span>' : '' ) . '</li>';
    }
    return $out . '</ol>';
}

/** One status button as a small form (posts to the same handler as the Agreements list). */
function ivy_esign_tf_action( int $quoteId, string $do, string $label, string $class, string $return, string $confirm = '' ): string {
    $out  = '<form method="post" action="' . esc_url( ivy_esign_post_url() ) . '"' . ( $confirm !== '' ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
    $out .= '<input type="hidden" name="action" value="ivy_esign_agreement">';
    $out .= '<input type="hidden" name="quote" value="' . (int) $quoteId . '">';
    $out .= '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
    $out .= '<input type="hidden" name="ive_return" value="' . esc_attr( $return ) . '">';
    ob_start();
    wp_nonce_field( 'ivy_esign_agreement_' . $quoteId );
    $out .= (string) ob_get_clean();
    return $out . '<button type="submit"' . ( $class !== '' ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
}

/** The customer message box, in the shared look, with a live character count. */
function ivy_esign_tf_message_field( string $value ): string {
    $max = IVY_ESIGN_AGREEMENT_MSG_MAX;
    ob_start();
    ?>
    <label class="tf-field">Message to the customer
      <textarea name="customer_message" rows="3" maxlength="<?php echo (int) $max; ?>"
        oninput="var c=this.parentNode.querySelector('.ive-agmsg-n');if(c)c.textContent=(<?php echo (int) $max; ?>-this.value.length)+' characters left';"
        placeholder="e.g. Thanks for choosing Trash Flow! We'll call to schedule onboarding once this is signed."><?php echo esc_textarea( $value ); ?></textarea>
      <span class="tf-hint">Printed on the services page &middot; <span class="ive-agmsg-n"><?php echo (int) ( $max - mb_strlen( $value ) ); ?> characters left</span></span>
    </label>
    <?php
    return (string) ob_get_clean();
}

/** Show/hide helper for the in-page forms (printed once per page). */
function ivy_esign_tf_script(): string {
    static $done = false;
    if ( $done ) return '';
    $done = true;
    return '<script>window.ivyTfShow=window.ivyTfShow||function(id,show,swapId){var p=document.getElementById(id);if(!p)return false;p.hidden=!show;'
        . 'var s=swapId?document.getElementById(swapId):null;if(s)s.hidden=show;'
        . 'document.querySelectorAll(\'[aria-controls="\'+id+\'"]\').forEach(function(b){b.setAttribute("aria-expanded",show?"true":"false");});'
        . 'if(show){var f=p.querySelector("input[type=radio]:checked,textarea,input[type=text],input[type=email]");if(f)f.focus();}'
        . 'else{var b=document.querySelector(\'[aria-controls="\'+id+\'"]\');if(b&&b.offsetParent)b.focus();}return false;};</script>';
}

/** The page the card's forms send people back to (the quote, without old messages). */
function ivy_esign_quote_return_url(): string {
    return remove_query_arg( [ 'ive_agmsg', 'ive_accepted', 'ive_notified', 'ive_err', 'tfqb_msg', 'tfqb_err', 'tfqb_to' ], wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
}

add_action( 'tfqb_quote_view_actions', function ( $quoteId, $rec = null ) {
    $quoteId = (int) $quoteId;
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $quoteId ) ) return;
    $rec = is_array( $rec ) ? $rec : tfqb_get_quote( $quoteId );
    if ( ! $rec ) return;
    $a = ivy_esign_agreement_get( $quoteId );

    echo ivy_esign_tf_script(); // phpcs:ignore -- static JS
    if ( $a ) {
        ivy_esign_quote_agreement_panel( $quoteId, $a );
        return;
    }
    if ( $rec['status'] !== 'active' ) return; // expired or superseded quotes can't be accepted
    ivy_esign_quote_accept_card( $quoteId, $rec );
}, 10, 2 );

/** No agreement yet: "Customer said yes" opens the form in the card. */
function ivy_esign_quote_accept_card( int $quoteId, array $rec ): void {
    $biz = (string) ( $rec['meta']['business_name'] ?? '' );

    // Who signs: Hold List contacts with an email, the quote's contact picked first.
    $contacts = [];
    $hlId     = (int) preg_replace( '/\D/', '', (string) ( $rec['inputs']['customer_id'] ?? '' ) );
    if ( $hlId > 0 && function_exists( 'ivy_esign_hl_fetch' ) ) {
        $hl = ivy_esign_hl_fetch( $hlId );
        if ( ! empty( $hl['ok'] ) ) {
            foreach ( (array) $hl['contacts'] as $c ) {
                if ( is_email( (string) ( $c['email'] ?? '' ) ) ) $contacts[] = $c + [ 'name' => '', 'title' => '' ];
            }
        }
    }
    $want   = trim( (string) ( $rec['meta']['contact_name'] ?? '' ) );
    $picked = $contacts ? 0 : -1;
    foreach ( $contacts as $i => $c ) {
        if ( $want !== '' && strcasecmp( trim( (string) $c['name'] ), $want ) === 0 ) {
            $picked = $i;
            break;
        }
    }
    $pre  = $picked >= 0 ? $contacts[ $picked ] : [ 'name' => $want, 'email' => '', 'title' => '' ];
    $id   = 'ive-yes-' . $quoteId;
    $team = ivy_esign_agreement_recipients();
    ?>
    <section class="tf-card" id="ive-card" aria-label="Next step" style="scroll-margin-top:48px">
      <div class="tf-bar"><span>Next step</span><span class="tf-pill">Quote open</span></div>
      <div class="tf-card-body">
        <?php echo ivy_esign_strip_html( 'open' ); // phpcs:ignore -- escaped inside ?>
        <div class="tf-row tf-row-split" id="<?php echo esc_attr( $id ); ?>-intro">
          <span class="tf-muted">When the customer says yes, this makes the purchase agreement for the admin team to send in BoldSign.</span>
          <button type="button" class="tf-btn tf-btn-primary tf-btn-lg" aria-expanded="false" aria-controls="<?php echo esc_attr( $id ); ?>"
            onclick="return ivyTfShow('<?php echo esc_js( $id ); ?>',true,'<?php echo esc_js( $id ); ?>-intro');">Customer said yes</button>
        </div>
        <form method="post" action="<?php echo esc_url( ivy_esign_post_url() ); ?>" class="tf-stack" id="<?php echo esc_attr( $id ); ?>" hidden>
          <input type="hidden" name="action" value="ivy_esign_quote_accept">
          <input type="hidden" name="quote" value="<?php echo (int) $quoteId; ?>">
          <input type="hidden" name="ive_return" value="<?php echo esc_attr( ivy_esign_quote_return_url() ); ?>">
          <?php wp_nonce_field( 'ivy_esign_quote_accept_' . $quoteId ); ?>
          <div class="tf-cols">
            <fieldset class="tf-stack">
              <legend class="tf-h2">Who signs<?php echo $biz !== '' ? ' for ' . esc_html( $biz ) : ''; ?>?</legend>
              <?php if ( $contacts ) : ?>
              <span class="tf-muted">Pick a contact from the Hold List. They get the agreement from BoldSign.</span>
              <?php foreach ( $contacts as $i => $c ) : ?>
              <label class="tf-opt"><input type="radio" name="ive_signer" value="<?php echo (int) $i; ?>" <?php echo $i === $picked ? 'checked' : ''; ?>
                data-name="<?php echo esc_attr( $c['name'] ); ?>" data-email="<?php echo esc_attr( $c['email'] ); ?>" data-title="<?php echo esc_attr( $c['title'] ); ?>">
                <span><strong><?php echo esc_html( $c['name'] ); ?></strong><?php echo $c['title'] !== '' ? ', ' . esc_html( $c['title'] ) : ''; ?><br><span class="tf-muted"><?php echo esc_html( $c['email'] ); ?></span></span></label>
              <?php endforeach; ?>
              <label class="tf-opt"><input type="radio" name="ive_signer" value="other">
                <span><strong>Someone else</strong><br><span class="tf-muted">Type a name and email</span></span></label>
              <?php endif; ?>
              <div class="tf-stack" data-ive-signer-fields <?php echo $picked >= 0 ? 'hidden' : ''; ?>>
                <label class="tf-field">Who signs
                  <input type="text" name="signer_name" required autocomplete="off" value="<?php echo esc_attr( $pre['name'] ); ?>"></label>
                <label class="tf-field">Their email
                  <input type="email" name="signer_email" required autocomplete="off" value="<?php echo esc_attr( $pre['email'] ); ?>"></label>
                <label class="tf-field">Their title <span class="tf-hint">Optional</span>
                  <input type="text" name="signer_title" autocomplete="off" value="<?php echo esc_attr( $pre['title'] ); ?>"></label>
              </div>
            </fieldset>
            <div class="tf-stack">
              <h3 class="tf-h2">Anything to add? <span class="tf-hint" style="font-family:inherit">Optional</span></h3>
              <?php echo ivy_esign_tf_message_field( '' ); // phpcs:ignore ?>
              <label class="tf-field">Note for the admin team
                <input type="text" name="note" placeholder="e.g. send by Friday">
                <span class="tf-hint">Not printed</span></label>
              <?php if ( $team ) : ?>
              <label class="tf-check"><input type="checkbox" name="notify" value="1" checked>
                <span>Email the agreement to the admin team (<?php echo esc_html( implode( ', ', array_values( $team ) ) ); ?>)</span></label>
              <?php else : ?>
              <div class="tf-notice tf-notice-warn">Nobody is set up to get agreement emails yet. Pick the admin team in E-Sign &rsaquo; Settings &rsaquo; Purchase agreement.</div>
              <?php endif; ?>
            </div>
          </div>
          <div class="tf-card-foot">
            <button type="submit" class="tf-btn tf-btn-primary tf-btn-lg">Customer said yes: create agreement</button>
            <button type="button" class="tf-btn tf-btn-quiet" aria-controls="<?php echo esc_attr( $id ); ?>"
              onclick="return ivyTfShow('<?php echo esc_js( $id ); ?>',false,'<?php echo esc_js( $id ); ?>-intro');">Not yet</button>
            <span class="tf-small">The quote becomes a purchase agreement for the admin team to send in BoldSign.</span>
          </div>
        </form>
      </div>
    </section>
    <script>
    (function () {
      var f = document.getElementById(<?php echo wp_json_encode( $id ); ?>);
      if (!f) return;
      var box = f.querySelector('[data-ive-signer-fields]');
      f.querySelectorAll('input[name=ive_signer]').forEach(function (r) {
        r.addEventListener('change', function () {
          var other = r.value === 'other';
          box.hidden = !other;
          f.signer_name.value = other ? '' : (r.dataset.name || '');
          f.signer_email.value = other ? '' : (r.dataset.email || '');
          f.signer_title.value = other ? '' : (r.dataset.title || '');
          if (other) f.signer_name.focus();
        });
      });
      f.addEventListener('submit', function () {
        var b = f.querySelector('button[type=submit]');
        setTimeout(function () { b.disabled = true; b.textContent = 'Creating agreement…'; }, 0);
      });
    })();
    </script>
    <?php
}

/** Messages after a step, in the one message style, above the card. */
add_action( 'tfqb_quote_view_actions', function () {
    $note = static function ( string $type, string $msg ): void {
        echo '<div class="tf-notice tf-notice-' . esc_attr( $type ) . '" role="' . ( $type === 'error' ? 'alert' : 'status' ) . '">' . esc_html( $msg ) . '</div>';
    };
    if ( ! empty( $_GET['ive_err'] ) ) {
        $note( 'error', (string) wp_unslash( $_GET['ive_err'] ) );
        return;
    }
    if ( ! empty( $_GET['ive_agmsg'] ) ) {
        $note( 'success', (string) wp_unslash( $_GET['ive_agmsg'] ) );
        return;
    }
    if ( empty( $_GET['ive_accepted'] ) ) return;
    $n = sanitize_key( $_GET['ive_notified'] ?? '' );
    if ( $n === 'yes' ) {
        $who = get_transient( 'ivy_esign_notified_' . get_current_user_id() );
        $note( 'success', 'Done. Agreement created and emailed to ' . ( $who ? $who : 'the admin team' ) . '.' );
    } elseif ( $n === 'off' ) {
        $note( 'warn', 'Agreement created. Nobody was emailed, so let the admin team know it\'s on the Agreements list.' );
    } else {
        $err = get_transient( 'ivy_esign_notify_err_' . get_current_user_id() );
        $note( 'error', 'Agreement created, but the email to the admin team failed' . ( $err ? ' (' . $err . ')' : '' ) . '. Let them know it\'s on the Agreements list.' );
    }
}, 5 );

add_action( 'admin_post_ivy_esign_quote_accept', function () {
    $id = (int) ( $_POST['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_quote_accept_' . $id );
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $id ) ) wp_die( 'Not allowed.', 403 );
    $rec    = tfqb_get_quote( $id );
    $return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ive_return'] ?? '' ) ), ivy_esign_agreements_url() );
    if ( ! $rec ) wp_die( 'Quote not found.', 404 );
    // Problems go back to the quote as a message, never a white error page.
    $fail = static function ( string $err ) use ( $return ): void {
        wp_safe_redirect( add_query_arg( 'ive_err', rawurlencode( $err ), $return ) );
        exit;
    };
    if ( ivy_esign_agreement_get( $id ) ) {
        wp_safe_redirect( $return );
        exit;
    }
    if ( $rec['status'] !== 'active' ) {
        $fail( 'Only an open quote can become an agreement. This one is ' . $rec['status'] . ', so copy it to a new quote first.' );
    }
    $email = sanitize_email( wp_unslash( $_POST['signer_email'] ?? '' ) );
    $name  = sanitize_text_field( wp_unslash( $_POST['signer_name'] ?? '' ) );
    if ( $name === '' || ! is_email( $email ) ) {
        $fail( 'Enter who signs and a valid email address. Nothing was created.' );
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
/* Agreement card on the saved quote + copy buttons                   */
/* ------------------------------------------------------------------ */

/** "Copy" button that puts $text on the clipboard (for pasting into BoldSign). */
function ivy_esign_copy_btn( string $text, string $label = 'Copy', string $class = 'tf-btn tf-btn-sm' ): string {
    if ( $text === '' ) return '';
    return '<button type="button" class="' . esc_attr( $class ) . '" data-copy="' . esc_attr( $text ) . '" title="' . esc_attr( $label . ': ' . $text ) . '"'
        . ' onclick="var b=this;navigator.clipboard.writeText(b.dataset.copy).then(function(){var t=b.textContent;b.textContent=\'Copied\';setTimeout(function(){b.textContent=t;},1200);});">'
        . esc_html( $label ) . '</button>';
}

/**
 * Everything about the agreement, right on the saved quote, as one card:
 * the status strip, who signs, the PDF, the BoldSign steps (admin team, while
 * it's ready), the message, and ONE teal button for the next step. Rare
 * actions (undo, cancel) sit in More. Same handler as the Agreements list.
 */
function ivy_esign_quote_agreement_panel( int $quoteId, array $a ): void {
    $manage = ivy_esign_can_manage_agreements();
    $st     = (string) $a['status'];
    $return = ivy_esign_quote_return_url();
    $ready  = $st === 'ready';
    $title  = [ 'ready' => $manage ? 'Send for signature' : 'With the admin team', 'sent' => 'Waiting for signature', 'signed' => 'Signed', 'cancelled' => 'Cancelled' ][ $st ] ?? 'Agreement';
    $date   = static fn( $d ) => $d ? mysql2date( 'M j', (string) $d ) : '';
    $signer = $a['signer_name'] . ( $a['signer_title'] !== '' ? ', ' . $a['signer_title'] : '' );
    $msgId  = 'ive-msg-' . $quoteId;
    $canMsg = $ready && ( $manage || tfqb_user_can_view_quote( $quoteId ) );

    // The one next step, and the rare ones for More.
    $primary = '';
    $more    = [];
    if ( $manage && $ready ) {
        $primary = ivy_esign_tf_action( $quoteId, 'sent', 'I sent it in BoldSign', 'tf-btn tf-btn-primary tf-btn-lg', $return );
    } elseif ( $manage && $st === 'sent' ) {
        $primary = ivy_esign_tf_action( $quoteId, 'signed', 'Customer signed it', 'tf-btn tf-btn-primary tf-btn-lg', $return );
    }
    if ( $ready && tfqb_user_can_view_quote( $quoteId ) ) {
        $more[] = ivy_esign_tf_action( $quoteId, 'unaccept', 'Undo last step ("customer said yes")', '', $return, 'Undo "customer said yes"? The agreement is removed and the quote is open again.' );
    } elseif ( $manage && $st === 'sent' ) {
        $more[] = ivy_esign_tf_action( $quoteId, 'ready', 'Undo last step (back to ready to send)', '', $return, 'Move this back to ready to send?' );
    } elseif ( $manage && $st === 'signed' ) {
        $more[] = ivy_esign_tf_action( $quoteId, 'sent', 'Undo last step (not signed yet)', '', $return, 'Move this back to waiting for signature?' );
    } elseif ( $manage && $st === 'cancelled' ) {
        $more[] = ivy_esign_tf_action( $quoteId, 'ready', 'Undo last step (reopen)', '', $return );
    }
    if ( $manage && ( $ready || $st === 'sent' ) ) {
        $more[] = '<hr>' . ivy_esign_tf_action( $quoteId, 'cancel', 'Cancel agreement', 'tf-danger', $return, 'Cancel this agreement? You can undo it from More later.' );
    }
    $more[] = ( count( $more ) ? '<hr>' : '' ) . '<a href="' . esc_url( ivy_esign_agreements_url() ) . '">All agreements</a>';
    ?>
    <section class="tf-card" id="ive-card" aria-label="Agreement" style="scroll-margin-top:48px">
      <div class="tf-bar"><span><?php echo esc_html( $title ); ?></span><?php echo ivy_esign_agreement_pill( $st ); // phpcs:ignore -- escaped inside ?></div>
      <div class="tf-card-body">
        <?php echo ivy_esign_strip_html( $st ); // phpcs:ignore -- escaped inside ?>

        <div class="tf-cols<?php echo $manage && $ready ? ' tf-cols-wide' : ''; ?>">
          <div>
          <?php if ( $manage && $ready ) : ?>
            <h3 class="tf-h2">Send it in BoldSign: 4 steps</h3>
            <p class="tf-muted" style="margin:4px 0 6px">Everything you need is on this card. Keep BoldSign open in another tab.</p>
            <ol class="tf-steps">
              <li><div class="tf-row tf-row-split"><span><strong>Download the agreement.</strong> It saves to Downloads.</span>
                <span class="tf-row"><a class="tf-btn tf-btn-sm tf-btn-tint" href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ); ?>">Download PDF</a>
                <a class="tf-btn tf-btn-sm tf-btn-quiet" href="<?php echo esc_url( ivy_esign_agreement_preview_url( $quoteId ) ); ?>" target="_blank" rel="noopener">Preview</a></span></div></li>
              <li><div><strong>In BoldSign:</strong> Templates &rsaquo; <strong>EFT Authorization</strong> &rsaquo; Use template. <strong>Add file</strong>, pick the PDF, and drag it <strong>above</strong> the template page.</div></li>
              <li><div class="tf-stack" style="gap:8px"><span><strong>Customer role:</strong> paste the signer, then Next.</span>
                <span class="tf-row"><?php echo ivy_esign_copy_btn( $a['signer_name'], $a['signer_name'] . ' · Copy name', 'tf-btn tf-btn-sm' ); // phpcs:ignore ?>
                <?php echo ivy_esign_copy_btn( $a['signer_email'], $a['signer_email'] . ' · Copy email', 'tf-btn tf-btn-sm' ); // phpcs:ignore ?></span></div></li>
              <li><div>BoldSign says it found text tags. Click <strong>Convert</strong>, check the &ldquo;Paid by payment method #&rdquo; boxes, then <strong>Send</strong>. <span class="tf-muted">(No monthly services on the agreement? There are no tags, just Send.)</span></div></li>
            </ol>
          <?php else : ?>
            <div class="tf-stack">
              <div>
                <?php if ( $ready ) : ?>
                  With the admin team to send in BoldSign. You'll see it change to <strong>Waiting for signature</strong>.
                <?php elseif ( $st === 'sent' ) : ?>
                  Sent <?php echo esc_html( $date( $a['sent_at'] ) ); ?><?php echo ! empty( $a['sent_by'] ) ? ' by ' . esc_html( ivy_esign_user_label( (int) $a['sent_by'] ) ) : ''; ?>. Waiting for <?php echo esc_html( $a['signer_name'] ); ?> to sign in BoldSign.
                  <?php if ( $manage ) : ?>When BoldSign says it's signed, click <strong>Customer signed it</strong>.<?php endif; ?>
                <?php elseif ( $st === 'signed' ) : ?>
                  Signed <?php echo esc_html( $date( $a['signed_at'] ) ); ?>. Nothing left to do here.
                <?php else : ?>
                  Cancelled. Nothing goes to the customer.<?php echo $manage ? ' To pick it up again: More &rsaquo; Undo last step.' : ''; // phpcs:ignore -- static ?>
                <?php endif; ?>
              </div>
              <div class="tf-small"><strong>Signs:</strong> <?php echo esc_html( $signer ); ?> &middot; <?php echo esc_html( $a['signer_email'] ); ?></div>
              <?php if ( $st !== 'cancelled' ) : ?>
              <div class="tf-row">
                <a class="tf-btn tf-btn-sm" href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ); ?>">Download agreement PDF</a>
                <a class="tf-btn tf-btn-sm tf-btn-quiet" href="<?php echo esc_url( ivy_esign_agreement_preview_url( $quoteId ) ); ?>" target="_blank" rel="noopener">Preview</a>
              </div>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          </div>

          <div class="tf-stack">
            <?php if ( $a['note'] !== '' ) : ?>
            <div class="tf-box">
              <div class="tf-cap">Note from <?php echo esc_html( ivy_esign_user_label( (int) $a['accepted_by'] ) ); ?></div>
              <div><?php echo esc_html( $a['note'] ); ?></div>
            </div>
            <?php endif; ?>
            <?php if ( $canMsg || $a['customer_message'] !== '' ) : ?>
            <div class="tf-box tf-box-tint">
              <div class="tf-row tf-row-split"><span class="tf-cap tf-cap-teal">Message to the customer</span>
                <?php if ( $canMsg ) : ?><button type="button" class="tf-link" aria-expanded="false" aria-controls="<?php echo esc_attr( $msgId ); ?>"
                  onclick="return ivyTfShow('<?php echo esc_js( $msgId ); ?>',true,'<?php echo esc_js( $msgId ); ?>-text');"><?php echo $a['customer_message'] !== '' ? 'Edit' : 'Add'; ?></button><?php endif; ?></div>
              <div id="<?php echo esc_attr( $msgId ); ?>-text">
                <div style="color:#24443b;white-space:pre-line"><?php echo $a['customer_message'] !== '' ? esc_html( $a['customer_message'] ) : '<span class="tf-muted">None yet.</span>'; // phpcs:ignore -- escaped ?></div>
                <div class="tf-small" style="margin-top:6px">Printed on the services page.<?php echo $canMsg ? ' After editing, download the PDF again.' : ''; ?></div>
              </div>
              <?php if ( $canMsg ) : ?>
              <form method="post" action="<?php echo esc_url( ivy_esign_post_url() ); ?>" class="tf-stack" id="<?php echo esc_attr( $msgId ); ?>" hidden>
                <input type="hidden" name="action" value="ivy_esign_agreement">
                <input type="hidden" name="quote" value="<?php echo (int) $quoteId; ?>">
                <input type="hidden" name="do" value="message">
                <input type="hidden" name="ive_return" value="<?php echo esc_attr( $return ); ?>">
                <?php wp_nonce_field( 'ivy_esign_agreement_' . $quoteId ); ?>
                <?php echo ivy_esign_tf_message_field( (string) $a['customer_message'] ); // phpcs:ignore ?>
                <div class="tf-row">
                  <button type="submit" class="tf-btn tf-btn-sm">Save message</button>
                  <button type="button" class="tf-btn tf-btn-sm tf-btn-quiet" aria-controls="<?php echo esc_attr( $msgId ); ?>"
                    onclick="return ivyTfShow('<?php echo esc_js( $msgId ); ?>',false,'<?php echo esc_js( $msgId ); ?>-text');">Cancel</button>
                </div>
              </form>
              <?php endif; ?>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="tf-card-foot">
          <?php echo $primary; // phpcs:ignore -- built above ?>
          <details class="tf-menu">
            <summary class="tf-btn tf-btn-quiet">More &#9662;</summary>
            <div class="tf-menu-list"><?php echo implode( '', $more ); // phpcs:ignore -- built above ?></div>
          </details>
        </div>
      </div>
    </section>
    <?php
}
