<?php
/**
 * Purchase agreements, as steps of a deal on the saved quote.
 *
 * The quote page (quote-builder/includes/deal.php) shows a step bar and one
 * "next step" box; this file fills that box through hooks:
 *   tfqb_deal_next     Mark accepted (rep) · Send for signature / Mark sent /
 *                      Mark signed (admin team) · status for everyone else
 *   tfqb_deal_more     agreement PDF / preview, Undo accepted, Cancel
 *   tfqb_quote_notices one-line results after a button
 *
 * The admin team (ivy_esign_agreements) sends through BoldSign because the
 * signed copy comes back to the sender with payment details. Reps never get
 * it: they see the status and an email when it's signed.
 *
 * The admin team's queue is the Agreements list (Office → Agreements, below):
 * tabs To send / Waiting for signature / Signed / All, one button per row.
 * Looks: quote-builder/assets/tf-ui.css plus the small .ive-q block here.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* ------------------------------------------------------------------ */
/* Agreements list: the admin team's queue                             */
/* ------------------------------------------------------------------ */

const IVY_ESIGN_QUEUE_PAGE = 'ivy-esign-queue';

/** Queue tabs: key => [label, agreement statuses shown]. */
function ivy_esign_queue_tabs(): array {
    return [
        'send'    => [ 'To send', [ 'ready' ] ],
        'waiting' => [ 'Waiting for signature', [ 'sent' ] ],
        'signed'  => [ 'Signed', [ 'signed' ] ],
        'all'     => [ 'All', [ 'ready', 'sent', 'signed', 'cancelled' ] ],
    ];
}

function ivy_esign_queue_url( string $tab = '' ): string {
    $args = [ 'page' => IVY_ESIGN_QUEUE_PAGE ];
    if ( $tab !== '' && $tab !== 'send' ) $args['ive_tab'] = $tab;
    return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/** Office → Agreements, in place of the old "Ready to send" link to the filtered quotes list. */
add_action( 'admin_menu', function () {
    if ( ! ivy_esign_can_manage_agreements() || ! ivy_esign_quote_builder_ready() ) return;
    remove_submenu_page( 'ivyweb-office', 'admin.php?page=tfqb-quotes&tfqb_stage=accepted' );
    $n      = ivy_esign_agreements_ready_count();
    $bubble = $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . $n . '</span></span>' : '';
    add_submenu_page( 'ivyweb-office', 'Purchase agreements', 'Agreements' . $bubble, 'ivy_esign_agreements', IVY_ESIGN_QUEUE_PAGE, function () {
        echo '<div class="wrap">' . ivy_esign_queue_html() . '</div>'; // phpcs:ignore -- escaped inside
    } );
}, 13 );

/** "today", "1 day", "5 days" since a date. */
function ivy_esign_queue_age( string $date ): array {
    $t = strtotime( $date );
    if ( ! $t ) return [ '', 0 ];
    $now  = strtotime( substr( ivy_esign_now(), 0, 10 ) );
    $days = max( 0, (int) round( ( $now - strtotime( date( 'Y-m-d', $t ) ) ) / DAY_IN_SECONDS ) );
    return [ $days === 0 ? 'today' : ( $days === 1 ? '1 day' : $days . ' days' ), $days ];
}

/** Stage pill in tf-ui.css colours: amber = our move, blue = customer's, green = done. */
function ivy_esign_queue_pill( string $status ): string {
    $map = [
        'ready'     => [ 'accepted', 'Ready to send' ],
        'sent'      => [ 'signing', 'Out for signature' ],
        'signed'    => [ 'signed', 'Signed' ],
        'cancelled' => [ 'cancelled', 'Cancelled' ],
    ];
    [ $cls, $label ] = $map[ $status ] ?? [ 'quoted', ucfirst( $status ) ];
    return '<span class="tfqb-status ive-q-pill tfqb-status-' . esc_attr( $cls ) . '"><span class="ive-q-dot" aria-hidden="true"></span>' . esc_html( $label ) . '</span>';
}

function ivy_esign_queue_css(): string {
    return '<style id="ivy-esign-queue-css">
.ive-q{max-width:1152px}
.ive-q-bar{height:6px;background:#b5d334;border-radius:2px;margin:0 0 18px}
.ive-q-cap{font:600 11px/1.4 "TQ Inter","Segoe UI",Arial,sans-serif;letter-spacing:.08em;text-transform:uppercase;color:#6b7280}
.ive-q-head .ive-q-cap{color:#3d685c}
.ive-q-head h2{font:700 32px/1.15 "TQ Outfit","Segoe UI",Arial,sans-serif;margin:2px 0 4px;color:#1f2937}
.ive-q-head p{margin:0 0 16px;color:#4b5563;max-width:720px}
.ive-q .ive-tabs a{display:inline-flex;align-items:center;gap:8px}
.ive-q-n{font-weight:600;color:#6b7280}
.ive-q-n.is-due{padding:1px 8px;border-radius:999px;background:#fef3c7;color:#854d0e;font-size:12px}
.ive-q-list{background:#fff;border:1px solid #e5e7eb;border-radius:4px}
.ive-q-row{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1.6fr) minmax(0,1.3fr) 250px;gap:16px;align-items:center;padding:16px 20px;border-top:1px solid #e5e7eb}
.ive-q-row:first-child{border-top:0}
.ive-q-row.is-head{background:#f3f3f1;padding:10px 20px}
.ive-q-row.is-cancelled{opacity:.7}
.ive-q-biz{font:600 17px/1.3 "TQ Outfit","Segoe UI",Arial,sans-serif;color:#1f2937;text-decoration:none}
.ive-q-biz:hover{color:#3d685c;text-decoration:underline}
.ive-q-sub{font-size:13px;color:#6b7280;overflow-wrap:anywhere}
.ive-q-sub.is-late{color:#b45309;font-weight:600}
.ive-q .tfqb-status{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font:600 12px/1.4 "TQ Inter","Segoe UI",Arial,sans-serif}
.ive-q-dot{width:7px;height:7px;border-radius:50%;background:currentColor}
.ive-q-act{display:flex;gap:4px;justify-content:flex-end;align-items:center}
.ive-q-act form{margin:0}
.ive-q-more{position:relative}
.ive-q-more>summary{list-style:none;cursor:pointer;min-width:44px;min-height:44px;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;color:#374151;font-size:20px;line-height:1}
.ive-q-more>summary::-webkit-details-marker{display:none}
.ive-q-more>summary:hover{background:#f3f4f6}
.ive-q-more>summary:focus-visible{outline:3px solid #b5d334;outline-offset:2px}
.ive-q-pop{position:absolute;right:0;top:calc(100% + 4px);z-index:60;min-width:220px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:6px}
.ive-q-pop a{display:block;padding:9px 12px;border-radius:6px;color:#1f2937;text-decoration:none;font:500 14px "TQ Inter","Segoe UI",Arial,sans-serif}
.ive-q-pop a:hover{background:#eef5dc}
.ive-q-empty{padding:28px 20px;color:#4b5563}
.ive-q-sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
@media(max-width:900px){.ive-q-row{grid-template-columns:1fr 1fr}.ive-q-row.is-head{display:none}.ive-q-act{grid-column:1/-1;justify-content:flex-start}}
@media(max-width:560px){.ive-q-row{grid-template-columns:1fr}}
</style>';
}

/** The queue page. */
function ivy_esign_queue_html(): string {
    if ( ! ivy_esign_can_manage_agreements() ) return '<p>Your account doesn\'t have access to purchase agreements.</p>';
    if ( ! ivy_esign_quote_builder_ready() ) return '<p>The quote builder isn\'t active, so there are no agreements to show.</p>';
    $tabs = ivy_esign_queue_tabs();
    $tab  = sanitize_key( $_GET['ive_tab'] ?? 'send' );
    if ( ! isset( $tabs[ $tab ] ) ) $tab = 'send';

    // Every quote with an agreement: counts for the tabs, then this tab's rows.
    $ids = get_posts( [
        'post_type'      => TFQB_CPT,
        'post_status'    => 'publish',
        'posts_per_page' => 500,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'meta_query'     => [ [ 'key' => IVY_ESIGN_AGREEMENT_META, 'compare' => 'EXISTS' ] ],
    ] );
    $counts = array_fill_keys( array_keys( $tabs ), 0 );
    $rows   = [];
    foreach ( $ids as $id ) {
        $a = ivy_esign_agreement_get( (int) $id );
        if ( ! $a ) continue;
        foreach ( $tabs as $k => [ , $statuses ] ) {
            if ( in_array( $a['status'], $statuses, true ) ) $counts[ $k ]++;
        }
        if ( in_array( $a['status'], $tabs[ $tab ][1], true ) ) $rows[ (int) $id ] = $a;
    }
    // A queue: oldest first while it's our move or theirs; newest first once done.
    $when = static fn( array $a ): string => (string) ( [ 'ready' => $a['accepted_at'] ?? '', 'sent' => $a['sent_at'] ?? '' ][ $a['status'] ] ?? ( ( $a['signed_at'] ?? '' ) ?: ( $a['accepted_at'] ?? '' ) ) );
    uasort( $rows, static fn( $x, $y ) => in_array( $tab, [ 'send', 'waiting' ], true ) ? strcmp( $when( $x ), $when( $y ) ) : strcmp( $when( $y ), $when( $x ) ) );

    $return = ivy_esign_queue_url( $tab );
    $e      = static fn( $s ): string => esc_html( (string) $s );
    ob_start();
    echo ivy_esign_styles(); // phpcs:ignore -- static CSS
    echo ivy_esign_tf_ui_css(); // phpcs:ignore -- WordPress builds the tag
    echo ivy_esign_queue_css(); // phpcs:ignore -- static CSS
    ?>
    <div class="ive-app ive-admin ive-q">
      <div class="ive-q-bar"></div>
      <div class="ive-q-head">
        <div class="ive-q-cap">E-Sign</div>
        <h2>Purchase agreements</h2>
        <p>Quotes the customer said yes to. Open one to send it in BoldSign: the steps are on its card.</p>
      </div>
      <?php if ( ! empty( $_GET['ive_agmsg'] ) ) : ?>
        <div class="ive-notice ive-notice-success" role="status"><?php echo esc_html( wp_unslash( $_GET['ive_agmsg'] ) ); ?></div>
        <?php ivy_esign_clear_notice_params(); ?>
      <?php endif; ?>
      <nav class="ive-tabs" aria-label="Agreements">
        <?php foreach ( $tabs as $k => [ $label ] ) :
            $n = $counts[ $k ];
            $num = $k === 'all' ? '' : ( $k === 'send' && $n > 0 ? '<span class="ive-q-n is-due">' . $n . '</span>' : '<span class="ive-q-n">' . $n . '</span>' ); ?>
          <a href="<?php echo esc_url( ivy_esign_queue_url( $k ) ); ?>" class="<?php echo $k === $tab ? 'is-active' : ''; ?>"<?php echo $k === $tab ? ' aria-current="page"' : ''; ?>><?php echo $e( $label ); ?> <?php echo $num; // phpcs:ignore -- int ?></a>
        <?php endforeach; ?>
      </nav>

      <div class="ive-q-list"<?php echo $rows ? ' role="table" aria-label="' . esc_attr( $tabs[ $tab ][0] ) . '"' : ''; ?>>
        <?php if ( ! $rows ) : ?>
          <div class="ive-q-empty"><?php echo $e( [
              'send'    => 'Nothing to send. When a rep marks a quote accepted, it shows up here.',
              'waiting' => 'Nothing out for signature.',
              'signed'  => 'No signed agreements yet.',
              'all'     => 'No purchase agreements yet.',
          ][ $tab ] ); ?></div>
        <?php else : ?>
          <div class="ive-q-row is-head" role="row">
            <span class="ive-q-cap" role="columnheader">Customer</span>
            <span class="ive-q-cap" role="columnheader">Signs</span>
            <span class="ive-q-cap" role="columnheader"><?php echo $tab === 'signed' ? 'Signed' : 'Waiting'; ?></span>
            <span role="columnheader"><span class="ive-q-sr">Actions</span></span>
          </div>
          <?php foreach ( $rows as $id => $a ) :
              $rec = tfqb_get_quote( $id );
              if ( ! $rec ) continue;
              $biz    = (string) ( $rec['meta']['business_name'] ?? '' ) ?: 'Quote #' . $id;
              $quote  = (array) ( $rec['quote'] ?? [] );
              $t      = ivy_esign_agreement_totals( $quote );
              $money  = [];
              if ( ! empty( $quote['is_saas'] ) ) $money[] = 'SaaS';
              elseif ( $t['once'] + $t['tax'] > 0 ) $money[] = tfqb_money( $t['once'] + $t['tax'] ) . ' now';
              if ( $t['monthly'] > 0 ) $money[] = tfqb_money( $t['monthly'] ) . '/mo';
              $sub    = implode( ' · ', array_filter( array_merge( [ (string) ( $rec['meta']['quote_no'] ?? '' ) ], $money ) ) );
              $open   = tfqb_quote_url( $id );
              $status = (string) $a['status'];
              // Under the pill: how long it's waited, and who handed it over.
              $late = false;
              if ( $status === 'ready' ) {
                  [ $age, $days ] = ivy_esign_queue_age( (string) ( $a['accepted_at'] ?? '' ) );
                  $by   = ! empty( $a['accepted_by'] ) ? get_userdata( (int) $a['accepted_by'] ) : null;
                  $info = $age . ( $by ? ' · from ' . $by->display_name : '' );
                  $late = $days >= 2;
              } elseif ( $status === 'sent' ) {
                  [ $age, $days ] = ivy_esign_queue_age( (string) ( $a['sent_at'] ?? '' ) );
                  $info = 'sent ' . ( $age === 'today' ? 'today' : $age . ' ago' );
              } elseif ( $status === 'signed' ) {
                  $info = ( $ts = strtotime( (string) ( $a['signed_at'] ?? '' ) ) ) ? 'signed ' . date( 'M j', $ts ) : '';
              } else {
                  $info = '';
              }
              ?>
            <div class="ive-q-row<?php echo $status === 'cancelled' ? ' is-cancelled' : ''; ?>" role="row">
              <div role="cell"><a class="ive-q-biz" href="<?php echo esc_url( $open ); ?>"><?php echo $e( $biz ); ?></a><div class="ive-q-sub"><?php echo $e( $sub ); ?></div></div>
              <div role="cell"><?php echo $e( $a['signer_name'] . ( $a['signer_title'] !== '' ? ', ' . $a['signer_title'] : '' ) ); ?><div class="ive-q-sub"><?php echo $e( $a['signer_email'] ); ?></div></div>
              <div role="cell"><?php echo ivy_esign_queue_pill( $status ); // phpcs:ignore -- escaped inside ?>
                <?php if ( $info !== '' ) : ?><div class="ive-q-sub<?php echo $late ? ' is-late' : ''; ?>"><?php echo $e( $info ); ?></div><?php endif; ?>
                <?php if ( $status === 'ready' && $a['note'] !== '' ) : ?><div class="ive-q-sub is-late">Note: <?php echo $e( $a['note'] ); ?></div><?php endif; ?>
              </div>
              <div role="cell" class="ive-q-act">
                <?php
                if ( $status === 'ready' ) {
                    echo '<a class="ive-btn ive-btn-primary" href="' . esc_url( $open ) . '">Send in BoldSign</a>';
                } elseif ( $status === 'sent' ) {
                    echo ivy_esign_agreement_btn( $id, 'signed', 'Customer signed it', $return, 'Mark ' . $biz . ' signed? The salesperson gets an email.', 'ive-btn ive-btn-primary' ); // phpcs:ignore -- escaped inside
                } else {
                    echo '<a class="ive-btn" href="' . esc_url( $open ) . '">Open quote</a>';
                }
                ?>
                <details class="ive-q-more">
                  <summary><span aria-hidden="true">&#8943;</span><span class="ive-q-sr">More actions for <?php echo $e( $biz ); ?></span></summary>
                  <div class="ive-q-pop">
                    <?php if ( $status !== 'signed' && $status !== 'cancelled' ) : ?><a href="<?php echo esc_url( $open ); ?>">Open quote</a><?php endif; ?>
                    <a href="<?php echo esc_url( ivy_esign_agreement_preview_url( $id ) ); ?>" target="_blank" rel="noopener">Agreement preview</a>
                    <a href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $id ) ); ?>">Download agreement PDF</a>
                  </div>
                </details>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
    <script>document.addEventListener('click',function(e){document.querySelectorAll('.ive-q-more[open]').forEach(function(d){if(!d.contains(e.target))d.removeAttribute('open');});});</script>
    <?php
    return (string) ob_get_clean();
}

/** Buttons that change the agreement (admin team), or undo acceptance (rep). */
function ivy_esign_agreement_btn( int $quoteId, string $do, string $label, string $return, string $confirm = '', string $class = '' ): string {
    ob_start();
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm !== '' ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
    echo '<input type="hidden" name="action" value="ivy_esign_agreement">';
    echo '<input type="hidden" name="quote" value="' . (int) $quoteId . '">';
    echo '<input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
    echo '<input type="hidden" name="ive_return" value="' . esc_attr( $return ) . '">';
    wp_nonce_field( 'ivy_esign_agreement_' . $quoteId );
    echo '<button class="' . esc_attr( $class !== '' ? $class : 'button tfqb-btn' ) . '">' . esc_html( $label ) . '</button></form>';
    return (string) ob_get_clean();
}

/** Current page without one-time notice args: where buttons come back to. */
function ivy_esign_return_url(): string {
    return remove_query_arg( [ 'ive_agmsg', 'ive_accepted', 'ive_notified', 'ive_err', 'tfqb_msg', 'tfqb_err', 'tfqb_to' ], wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
}

add_action( 'admin_post_ivy_esign_agreement', function () {
    $id = (int) ( $_POST['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_agreement_' . $id );
    $a  = ivy_esign_quote_builder_ready() ? ivy_esign_agreement_get( $id ) : null;
    if ( ! $a ) wp_die( 'Agreement not found.', 404 );
    $do     = sanitize_key( $_POST['do'] ?? '' );
    $manage = ivy_esign_can_manage_agreements();
    $now    = ivy_esign_now();
    $biz    = (string) ( ( tfqb_get_quote( $id )['meta']['business_name'] ) ?? 'the customer' );
    $return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ive_return'] ?? '' ) ), tfqb_quote_url( $id ) );
    $go = static function ( string $msg ) use ( $return ) {
        wp_safe_redirect( add_query_arg( 'ive_agmsg', rawurlencode( $msg ), remove_query_arg( [ 'ive_agmsg', 'ive_accepted', 'ive_notified' ], $return ) ) );
        exit;
    };

    if ( $do === 'unaccept' ) {
        if ( $a['status'] !== 'ready' || ! tfqb_user_can_view_quote( $id ) ) wp_die( 'Not allowed.', 403 );
        delete_post_meta( $id, IVY_ESIGN_AGREEMENT_META );
        update_post_meta( $id, '_tfqb_status', 'active' );
        $go( 'Quote for ' . $biz . ' is back to not accepted.' );
    }
    if ( ! $manage ) wp_die( 'Not allowed.', 403 );

    switch ( $do ) {
        case 'sent':
            $a['status']    = 'sent';
            $a['sent_at']   = $a['sent_at'] ?: $now;
            $a['sent_by']   = $a['sent_by'] ?: get_current_user_id();
            $a['signed_at'] = '';
            $msg = 'Marked out for signature: ' . $biz . '.';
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
            $msg = 'Agreement cancelled: ' . $biz . '.';
            break;
        default:
            wp_die( 'Unknown action.', 400 );
    }
    ivy_esign_agreement_save( $id, $a );
    if ( $do === 'signed' && function_exists( 'tfqb_deal_notify_signed' ) && tfqb_deal_notify_signed( $id ) ) {
        $msg .= ' The salesperson was emailed.';
    }
    $go( $msg );
} );

/** Styles for the small pop-up forms and the copy buttons. */
function ivy_esign_qa_css(): string {
    static $done = false;
    if ( $done ) return '';
    $done = true;
    return '<style>.ive-qa{position:relative;display:inline-block}.ive-qa>summary{list-style:none;cursor:pointer}.ive-qa>summary::-webkit-details-marker{display:none}'
        . '.ive-qa-pop{position:absolute;z-index:50;top:calc(100% + 6px);left:0;width:380px;background:#fff;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:14px;font-size:13px;color:#111827}'
        . '.ive-qa-pop label{display:block;font-weight:600;font-size:12px;margin:8px 0 3px}.ive-qa-pop input{width:100%;box-sizing:border-box;padding:6px 8px;border:1px solid #cbd5e1;border-radius:5px}'
        . '.ive-qa-pop p{margin:0 0 6px;color:#4b5563}.ive-qa-done{display:inline-block;margin:0 0 10px;padding:6px 12px;border-radius:6px;background:#eef6dd;color:#3f5a0a;font-weight:600;font-size:13px}'
        . '.ive-copy{font:inherit;font-size:11px;padding:1px 7px;margin-left:4px;border:1px solid #cbd5e1;border-radius:4px;background:#fff;color:#374151;cursor:pointer;vertical-align:1px}.ive-copy:hover{border-color:#6b7280}'
        . '.ive-agp-row{display:flex;gap:10px;margin:4px 0}.ive-agp-row>strong{width:62px;flex:none;font-size:12px;color:#374151}'
        . '.tfqb-deal-next ol.ive-agp-steps{margin:8px 0 10px!important;padding:0 0 0 22px!important;list-style:decimal outside!important;font-size:13px}.tfqb-deal-next ol.ive-agp-steps li{margin:3px 0!important;padding:0!important}'
        . '</style>';
}

/* ------------------------------------------------------------------ */
/* The deal's next step                                               */
/* ------------------------------------------------------------------ */

add_action( 'tfqb_deal_next', function ( $quoteId, $rec, $stage ) {
    $quoteId = (int) $quoteId;
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $quoteId ) ) return;
    echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS
    $a      = ivy_esign_agreement_get( $quoteId );
    $manage = ivy_esign_can_manage_agreements();
    $return = ivy_esign_return_url();
    $e      = static fn( $s ): string => esc_html( (string) $s );
    $day    = static fn( $d ): string => ( $t = strtotime( (string) $d ) ) ? date( 'M j', $t ) : '';

    if ( ! $a ) return; // before acceptance the button sits next to Email (tfqb_deal_buttons)
    $who = $e( $a['signer_name'] ) . ( $a['signer_title'] !== '' ? ', ' . $e( $a['signer_title'] ) : '' ) . ' &lt;' . $e( $a['signer_email'] ) . '&gt;';

    switch ( $stage ) {
        case 'accepted':
            if ( ! $manage ) {
                echo '<h3>With the admin team</h3>';
                echo '<p>They\'ll send the purchase agreement to ' . $who . ' for signature. You\'ll see it move to <strong>Out for signature</strong> here, and get an email when it\'s signed.</p>'; // phpcs:ignore -- escaped above
                return;
            }
            echo '<h3>Send it for signature</h3>';
            echo '<div class="ive-agp-row"><strong>Send to</strong><span>' . $e( $a['signer_name'] ) . ( $a['signer_title'] !== '' ? ', ' . $e( $a['signer_title'] ) : '' ) . ' ' . ivy_esign_copy_btn( $a['signer_name'], 'Copy name' ) . '<br>' . $e( $a['signer_email'] ) . ' ' . ivy_esign_copy_btn( $a['signer_email'], 'Copy email' ) . '</span></div>'; // phpcs:ignore -- escaped
            if ( $a['note'] !== '' ) echo '<div class="ive-agp-row"><strong>Note</strong><span><em>' . $e( $a['note'] ) . '</em></span></div>'; // phpcs:ignore -- escaped
            echo '<div class="tfqb-deal-row" style="margin:8px 0">'
                . '<a class="button tfqb-btn" href="' . esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ) . '">Download agreement PDF</a>'
                . '<a class="button tfqb-btn" href="' . esc_url( ivy_esign_agreement_preview_url( $quoteId ) ) . '" target="_blank" rel="noopener">Preview</a></div>';
            echo '<ol class="ive-agp-steps">';
            foreach ( ivy_esign_agreement_send_steps() as $step ) echo '<li>' . $step . '</li>'; // phpcs:ignore -- static text
            echo '</ol>';
            echo '<div class="tfqb-deal-row">' . ivy_esign_agreement_btn( $quoteId, 'sent', 'Mark sent', $return, '', 'button button-primary tfqb-btn tfqb-btn-primary' ) . '</div>'; // phpcs:ignore -- escaped inside
            return;

        case 'signing':
            echo '<h3>Out for signature</h3>';
            echo '<p>Sent ' . $e( $day( $a['sent_at'] ) ) . ' to ' . $who . '.' . ( $manage ? ' When BoldSign says it\'s complete, mark it signed.' : ' You\'ll get an email when it\'s signed.' ) . '</p>'; // phpcs:ignore -- escaped above
            if ( $manage ) {
                echo '<div class="tfqb-deal-row">' . ivy_esign_agreement_btn( $quoteId, 'signed', 'Mark signed', $return, '', 'button button-primary tfqb-btn tfqb-btn-primary' ) . '</div>'; // phpcs:ignore -- escaped inside
            }
            return;

        case 'signed':
            echo '<h3>Signed ' . $e( $day( $a['signed_at'] ) ) . '</h3>';
            echo '<p>Onboarding is next. The signed copy has payment details, so it stays with the admin team in BoldSign.</p>';
            return;

        case 'cancelled':
            echo '<h3>Agreement cancelled</h3>';
            if ( $manage ) echo '<div class="tfqb-deal-row">' . ivy_esign_agreement_btn( $quoteId, 'ready', 'Reopen', $return ) . '</div>'; // phpcs:ignore -- escaped inside
            return;
    }
}, 10, 3 );

/** "Mark accepted" next to "Email to customer", before the customer says yes. */
add_action( 'tfqb_deal_buttons', function ( $quoteId, $rec, $stage ) {
    $quoteId = (int) $quoteId;
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $quoteId ) || ivy_esign_agreement_get( $quoteId ) ) return;
    echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS
    echo ivy_esign_accept_form_html( $quoteId, (array) $rec, $stage === 'sent' ); // phpcs:ignore -- escaped inside
}, 10, 3 );

/** Less-used agreement actions, in the quote's More menu. */
add_action( 'tfqb_deal_more', function ( $quoteId, $rec, $stage ) {
    $quoteId = (int) $quoteId;
    $a = ivy_esign_quote_builder_ready() ? ivy_esign_agreement_get( $quoteId ) : null;
    if ( ! $a ) return;
    $manage = ivy_esign_can_manage_agreements();
    $return = ivy_esign_return_url();
    $cls    = 'tfqb-more-item';
    if ( $manage && $a['status'] !== 'cancelled' ) {
        echo '<hr><a href="' . esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ) . '">Agreement PDF</a>';
        echo '<a href="' . esc_url( ivy_esign_agreement_preview_url( $quoteId ) ) . '" target="_blank" rel="noopener">Agreement preview</a>';
    }
    if ( $a['status'] === 'ready' && tfqb_user_can_view_quote( $quoteId ) ) {
        echo ivy_esign_agreement_btn( $quoteId, 'unaccept', 'Undo accepted', $return, 'Take this quote back to not accepted? The admin team\'s queue drops it.', $cls ); // phpcs:ignore -- escaped inside
    }
    if ( $manage ) {
        if ( $a['status'] === 'sent' ) echo ivy_esign_agreement_btn( $quoteId, 'ready', 'Back to ready to send', $return, '', $cls ); // phpcs:ignore
        if ( $a['status'] === 'signed' ) echo ivy_esign_agreement_btn( $quoteId, 'sent', 'Not signed yet', $return, '', $cls ); // phpcs:ignore
        if ( in_array( $a['status'], [ 'ready', 'sent' ], true ) ) echo ivy_esign_agreement_btn( $quoteId, 'cancel', 'Cancel agreement', $return, 'Cancel this agreement? You can reopen it later.', $cls . ' tfqb-more-danger' ); // phpcs:ignore
    }
}, 10, 3 );

/** "Mark accepted": who signs, a note for the admin team, and who gets told. */
function ivy_esign_accept_form_html( int $quoteId, array $rec, bool $primary ): string {
    if ( $rec['status'] !== 'active' ) return '';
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
    $msg  = trim( (string) ( $rec['meta']['message'] ?? '' ) );
    $team = ivy_esign_agreement_recipients();
    ob_start();
    ?>
    <details class="ive-qa">
      <summary class="button tfqb-btn<?php echo $primary ? ' button-primary tfqb-btn-primary' : ''; ?>">Mark accepted</summary>
      <div class="ive-qa-pop">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <input type="hidden" name="action" value="ivy_esign_quote_accept">
          <input type="hidden" name="quote" value="<?php echo (int) $quoteId; ?>">
          <input type="hidden" name="ive_return" value="<?php echo esc_attr( ivy_esign_return_url() ); ?>">
          <?php wp_nonce_field( 'ivy_esign_quote_accept_' . $quoteId ); ?>
          <p>The customer said yes? The admin team gets the purchase agreement to send through BoldSign.</p>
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
          <label>Note for the admin team <span style="font-weight:400;color:#6b7280">(optional, not printed)</span></label>
          <input type="text" name="note" placeholder="e.g. send by Friday">
          <p style="margin-top:8px;font-size:12px"><?php echo $msg !== '' ? 'The agreement prints the quote\'s message: &ldquo;' . esc_html( wp_trim_words( $msg, 14 ) ) . '&rdquo;' : 'No message to the customer on this quote. Add one under the buttons if you want it on the agreement.'; ?></p>
          <?php if ( $team ) : ?>
          <label style="font-weight:400;display:flex;gap:6px;align-items:flex-start;margin-top:10px"><input type="checkbox" name="notify" value="1" checked style="width:auto;margin-top:2px">
            <span>Email the admin team (<?php echo esc_html( implode( ', ', array_values( $team ) ) ); ?>)</span></label>
          <?php else : ?>
          <p style="margin-top:10px;color:#b45309">Nobody is set up to get agreement emails yet. Pick the admin team in E-Sign → Settings → Purchase agreement.</p>
          <?php endif; ?>
          <p style="margin-top:12px"><button class="button button-primary tfqb-btn tfqb-btn-primary">Mark accepted</button></p>
        </form>
      </div>
    </details>
    <?php
    return (string) ob_get_clean();
}

/** One-line result after a button (shown under the step bar). */
add_action( 'tfqb_quote_notices', function () {
    if ( ! empty( $_GET['ive_err'] ) ) {
        echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS
        echo '<div class="ive-qa-done is-error" role="alert">' . esc_html( wp_unslash( $_GET['ive_err'] ) ) . '</div>';
        ivy_esign_clear_notice_params();
        return;
    }
    if ( ! empty( $_GET['ive_agmsg'] ) ) {
        echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS
        echo '<div class="ive-qa-done">' . esc_html( wp_unslash( $_GET['ive_agmsg'] ) ) . '</div>';
        ivy_esign_clear_notice_params();
        return;
    }
    if ( empty( $_GET['ive_accepted'] ) ) return;
    echo ivy_esign_qa_css(); // phpcs:ignore -- static CSS
    $n = sanitize_key( $_GET['ive_notified'] ?? '' );
    if ( $n === 'yes' ) {
        $who = get_transient( 'ivy_esign_notified_' . get_current_user_id() );
        $msg = 'Marked accepted. ' . ( $who ? $who : 'The admin team' ) . ' got an email to send the agreement.';
        $style = '';
    } elseif ( $n === 'off' ) {
        $msg = 'Marked accepted. Nobody was emailed, so let the admin team know it\'s ready to send.';
        $style = ' style="background:#fef3c7;color:#92400e"';
    } else {
        $err = get_transient( 'ivy_esign_notify_err_' . get_current_user_id() );
        $msg = 'Marked accepted, but the email to the admin team failed' . ( $err ? ' (' . $err . ')' : '' ) . '. Let them know it\'s ready to send.';
        $style = ' style="background:#fee2e2;color:#991b1b"';
    }
    echo '<div class="ive-qa-done"' . $style . '>' . esc_html( $msg ) . '</div>'; // phpcs:ignore -- $style is static
    ivy_esign_clear_notice_params();
} );

/** One-time notices ride on the address; drop them so a refresh doesn't show them again. */
function ivy_esign_clear_notice_params(): void {
    echo '<script>(function(){try{var u=new URL(location.href),k=["ive_accepted","ive_notified","ive_agmsg","ive_err"],c=false;k.forEach(function(n){if(u.searchParams.has(n)){u.searchParams.delete(n);c=true;}});if(c)history.replaceState(null,"",u.toString());}catch(e){}})();</script>';
}

add_action( 'admin_post_ivy_esign_quote_accept', function () {
    $id = (int) ( $_POST['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_quote_accept_' . $id );
    if ( ! ivy_esign_quote_builder_ready() || ! tfqb_user_can_view_quote( $id ) ) wp_die( 'Not allowed.', 403 );
    $rec    = tfqb_get_quote( $id );
    if ( ! $rec ) wp_die( 'Quote not found.', 404 );
    $return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['ive_return'] ?? '' ) ), tfqb_quote_url( $id ) );
    if ( ivy_esign_agreement_get( $id ) ) {
        wp_safe_redirect( $return );
        exit;
    }
    // Problems go back to the quote as a message, never a white error page.
    $fail = static function ( string $err ) use ( $return ): void {
        wp_safe_redirect( add_query_arg( 'ive_err', rawurlencode( $err ), remove_query_arg( [ 'ive_err', 'ive_agmsg', 'ive_accepted', 'ive_notified' ], $return ) ) );
        exit;
    };
    if ( $rec['status'] !== 'active' ) {
        $fail( 'Only an open quote can be accepted. This one is ' . $rec['status'] . ', so copy it to a new quote first.' );
    }
    $email = sanitize_email( wp_unslash( $_POST['signer_email'] ?? '' ) );
    $name  = sanitize_text_field( wp_unslash( $_POST['signer_name'] ?? '' ) );
    if ( $name === '' || ! is_email( $email ) ) {
        $fail( 'Enter who signs and a valid email address. Nothing was marked accepted.' );
    }
    ivy_esign_agreement_save( $id, [
        'status'           => 'ready',
        'signer_name'      => $name,
        'signer_email'     => $email,
        'signer_title'     => sanitize_text_field( wp_unslash( $_POST['signer_title'] ?? '' ) ),
        'note'             => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ),
        'customer_message' => '', // the agreement prints the quote's message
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

/** Small "Copy" button that puts $text on the clipboard (for pasting into BoldSign). */
function ivy_esign_copy_btn( string $text, string $label = 'Copy' ): string {
    if ( $text === '' ) return '';
    return '<button type="button" class="ive-copy" data-copy="' . esc_attr( $text ) . '" title="' . esc_attr( $label . ': ' . $text ) . '"'
        . ' onclick="var b=this;navigator.clipboard.writeText(b.dataset.copy).then(function(){var t=b.textContent;b.textContent=\'Copied\';setTimeout(function(){b.textContent=t;},1200);});">'
        . esc_html( $label ) . '</button>';
}
