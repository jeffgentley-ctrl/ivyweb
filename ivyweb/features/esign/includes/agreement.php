<?php
/**
 * Purchase agreements built from accepted quotes.
 *
 * Flow (works with BoldSign's web app — no API needed):
 *   - Sales clicks "Mark accepted" on a saved quote, says who signs, and can
 *     add a message for the customer (printed on the services page).
 *   - The quote's status becomes "accepted", an agreement record is stored on
 *     the quote (post meta _tfqb_agreement), and the admin team is emailed
 *     with the agreement PDF attached.
 *   - The quotes list's "Accepted · ready to send" filter is the admin team's queue.
 *     "Download agreement PDF" on the quote saves the agreement:
 *       page 1  the quote, titled Purchase Agreement, with an "Accepted and
 *               agreed" note at the bottom (no fields; the customer signs on the template page)
 *       page 2  "Services and payment": the software (one-time, due at signing,
 *               Payment Method 1) and each monthly service with its amount and start.
 *               No fields: nothing to Convert in BoldSign.
 *       The payment form itself (Payment Method 1 for the software, and the monthly
 *       services unless the customer ticks "different payment method" for them:
 *       Method 2, optionally Method 3 with "which services"; "I agree"; the one
 *       signature) is the BoldSign template "EFT Authorization", built once from
 *       tools/eft-template-background.php. It's added at send time.
 *
 * Web-app text tags only support text, signature, initials, date signed,
 * editable date, title and company fields. No checkboxes, radio buttons or
 * show/hide rules — those need the API. That's why the payment form lives in
 * the BoldSign template instead.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_ESIGN_AGREEMENT_META = '_tfqb_agreement';

/** Longest customer message on the services page. Keeps it to one page. */
const IVY_ESIGN_AGREEMENT_MSG_MAX = 600;

function ivy_esign_agreement_statuses(): array {
    return [
        'ready'     => 'Ready to send',
        'sent'      => 'Sent',
        'signed'    => 'Signed',
        'cancelled' => 'Cancelled',
    ];
}

function ivy_esign_agreement_badge( string $status ): string {
    $map = [ 'ready' => 'pending', 'sent' => 'sent', 'signed' => 'completed', 'cancelled' => 'revoked' ];
    $labels = ivy_esign_agreement_statuses();
    return '<span class="ive-badge ive-b-' . esc_attr( $map[ $status ] ?? $status ) . '">' . esc_html( $labels[ $status ] ?? ucfirst( $status ) ) . '</span>';
}

/** Admin team: sees every agreement and marks them sent/signed. */
function ivy_esign_can_manage_agreements(): bool {
    return current_user_can( 'ivy_esign_agreements' );
}

/** Anyone who builds quotes (sales) can see their own agreements. */
function ivy_esign_can_use_agreements(): bool {
    if ( ivy_esign_can_manage_agreements() || current_user_can( 'ivy_esign_send' ) ) return true;
    return function_exists( 'tfqb_cap' ) && current_user_can( tfqb_cap() );
}

function ivy_esign_quote_builder_ready(): bool {
    return function_exists( 'tfqb_get_quote' ) && function_exists( 'tfqb_render_quote_html' ) && defined( 'TFQB_CPT' );
}

function ivy_esign_agreement_get( int $quoteId ): ?array {
    $a = get_post_meta( $quoteId, IVY_ESIGN_AGREEMENT_META, true );
    if ( ! is_array( $a ) || empty( $a['status'] ) ) return null;
    return $a + [ 'customer_message' => '', 'note' => '', 'signer_title' => '', 'notified' => [] ];
}

function ivy_esign_agreement_save( int $quoteId, array $a ): void {
    update_post_meta( $quoteId, IVY_ESIGN_AGREEMENT_META, $a );
}

/** Can the current user open this quote's agreement? */
function ivy_esign_agreement_can_view( int $quoteId ): bool {
    if ( ! ivy_esign_quote_builder_ready() ) return false;
    if ( ivy_esign_can_manage_agreements() ) return true;
    return tfqb_user_can_view_quote( $quoteId );
}

/** Clean a customer message: plain text, at most IVY_ESIGN_AGREEMENT_MSG_MAX characters. */
function ivy_esign_agreement_clean_message( $raw ): string {
    $m = trim( sanitize_textarea_field( wp_unslash( (string) $raw ) ) );
    $m = preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', $m ) );
    // At most 5 line breaks, so a message of short lines can't push the form onto another page.
    $parts = explode( "\n", (string) $m );
    if ( count( $parts ) > 6 ) $m = implode( "\n", array_slice( $parts, 0, 5 ) ) . ' ' . implode( ' ', array_slice( $parts, 5 ) );
    return mb_substr( trim( (string) $m ), 0, IVY_ESIGN_AGREEMENT_MSG_MAX );
}

/** How many agreements are waiting for the admin team to send (for menu counts). */
function ivy_esign_agreements_ready_count(): int {
    static $n = null;
    if ( $n !== null ) return $n;
    $n = 0;
    if ( ! ivy_esign_quote_builder_ready() ) return $n;
    $ids = get_posts( [
        'post_type'      => TFQB_CPT,
        'post_status'    => 'publish',
        'posts_per_page' => 300,
        'fields'         => 'ids',
        'meta_query'     => [ [ 'key' => IVY_ESIGN_AGREEMENT_META, 'compare' => 'EXISTS' ] ],
    ] );
    foreach ( $ids as $id ) {
        $a = ivy_esign_agreement_get( (int) $id );
        if ( $a && $a['status'] === 'ready' ) $n++;
    }
    return $n;
}

/** The admin team's queue: Office → Agreements (views/agreements.php). */
function ivy_esign_agreements_url( array $args = [] ): string {
    if ( function_exists( 'ivy_esign_queue_url' ) ) return ivy_esign_queue_url( (string) ( $args['tab'] ?? '' ) );
    if ( function_exists( 'tfqb_deals_url' ) ) return tfqb_deals_url( 'accepted' );
    $front = (string) get_option( 'ivy_esign_front_url', '' );
    return $front !== ''
        ? add_query_arg( array_merge( [ 'ive_view' => 'agreements' ], $args ), $front )
        : add_query_arg( array_merge( [ 'page' => 'ivy-esign-agreements' ], $args ), admin_url( 'admin.php' ) );
}

/** Download the agreement PDF (admin-post). */
function ivy_esign_agreement_pdf_url( int $quoteId ): string {
    return wp_nonce_url( add_query_arg( [ 'action' => 'ivy_esign_agreement_pdf', 'quote' => $quoteId ], admin_url( 'admin-post.php' ) ), 'ivy_esign_agreement_pdf_' . $quoteId );
}

/** On-screen preview with the BoldSign steps and a "show hidden tags" switch. */
function ivy_esign_agreement_preview_url( int $quoteId ): string {
    return wp_nonce_url( add_query_arg( [ 'action' => 'ivy_esign_agreement_view', 'quote' => $quoteId ], admin_url( 'admin-post.php' ) ), 'ivy_esign_agreement_pdf_' . $quoteId );
}

/** Agreement number shown on the document: quote number with an A-. */
function ivy_esign_agreement_number( array $rec ): string {
    $q = (string) ( $rec['meta']['quote_no'] ?? '' );
    return $q !== '' ? preg_replace( '/^TF-/', 'TF-A-', $q ) : 'TF-A-' . (int) $rec['post']->ID;
}

function ivy_esign_agreement_filename( array $rec ): string {
    return tfqb_pdf_filename( (string) ( $rec['meta']['business_name'] ?? '' ), 'Purchase Agreement', ivy_esign_agreement_number( $rec ) );
}

/** Due-at-purchase and monthly totals, the same way the quote sheet works them out. */
function ivy_esign_agreement_totals( array $quote ): array {
    $isSaas = ! empty( $quote['is_saas'] );
    $once   = $isSaas ? 0 : (int) ( $quote['once_cents'] ?? 0 );
    $tax    = $isSaas ? 0 : (int) ( $quote['tax_cents'] ?? 0 );
    if ( ! empty( $quote['is_addon'] ) || $isSaas ) {
        $monthly = (int) ( $quote['monthly_total_cents'] ?? 0 );
    } else {
        $monthly = (int) ( $quote['monthly_with_service_cents'] ?? $quote['monthly_total_cents'] ?? 0 );
    }
    return [ 'once' => $once, 'tax' => $tax, 'monthly' => $monthly ];
}

/**
 * This quote's monthly services, in catalog order, with the MONTHLY amount and
 * the same names the quote prints (lines for the same service are added
 * together; zero/negative lines skipped). The service contract line carries an
 * annual amount, so its monthly figure (line_monthly_cents) is used.
 * 'note' = when billing starts or how long it's free, from the quote.
 * @return list<array{key:string,label:string,monthly_cents:int,note:string}>
 */
function ivy_esign_agreement_service_lines( int $quoteId ): array {
    $rec = function_exists( 'tfqb_get_quote' ) ? tfqb_get_quote( $quoteId ) : null;
    if ( ! $rec ) return [];
    $map   = ivy_esign_quote_column_map();
    $cents = [];
    $names = [];
    foreach ( (array) ( $rec['quote']['lines'] ?? [] ) as $line ) {
        $col = (string) ( $line['column'] ?? '' );
        $c   = (int) ( $line['line_monthly_cents'] ?? $line['line_cents'] ?? 0 );
        if ( ! isset( $map[ $col ] ) || $c <= 0 ) continue;
        $cents[ $map[ $col ] ] = ( $cents[ $map[ $col ] ] ?? 0 ) + $c;
        if ( ! empty( $line['name'] ) ) $names[ $map[ $col ] ] = (string) $line['name'];
    }
    // The quote's own wording for each service.
    $quoteNames = [ 'saas' => 'Trash Flow subscription', 'service' => 'Service & support' ] + $names;
    $meta    = (array) ( $rec['meta'] ?? [] );
    $free    = (array) ( $meta['free_months'] ?? [] );
    $freeCol = [ 'teleroute' => 'alic_tr', 'avs' => 'alic_avs', 'cloud' => 'alic_cloud', 'route_op' => 'alic_route_op' ];
    $out = [];
    foreach ( ivy_esign_service_catalog() as $key => $label ) {
        if ( ! isset( $cents[ $key ] ) ) continue;
        $note = '';
        if ( $key === 'service' && ( $sm = (int) ( $meta['support_months'] ?? 0 ) ) > 0 ) {
            $note = 'starts month ' . ( $sm + 1 );
        } elseif ( isset( $freeCol[ $key ] ) && ( $n = (int) ( $free[ $freeCol[ $key ] ] ?? 0 ) ) > 0 ) {
            $note = $key === 'route_op' ? $n . '-month trial' : 'first ' . $n . ( $n === 1 ? ' month' : ' months' ) . ' free';
        }
        $out[] = [ 'key' => (string) $key, 'label' => (string) ( $quoteNames[ $key ] ?? $label ), 'monthly_cents' => (int) $cents[ $key ], 'note' => $note ];
    }
    return $out;
}

/** Monthly services as printed labels (kept for older callers). */
function ivy_esign_agreement_services( int $quoteId ): array {
    $labels = array_column( ivy_esign_agreement_service_lines( $quoteId ), 'label' );
    return $labels ?: [ 'All monthly services' ];
}

/**
 * A BoldSign text tag, printed in white so the customer never sees it.
 *
 * The tag's printed size becomes the field's size in BoldSign: width from
 * its length, height from its font size. Tags are set in Courier (every
 * character the same width). To make a field wider, the field ID (last slot,
 * never shown to the signer) is padded with underscores — not spaces, which
 * can split the tag when BoldSign reads the PDF.
 *
 *   type: text | sign | init | date (date signed) | title | company
 *   $id:  letters, digits, _ and - only; unique within the document
 */
function ivy_esign_tag( string $type, string $id, int $widthPx, int $fontPx = 10, bool $required = true, string $label = '' ): string {
    $label = str_replace( [ '|', '{', '}', ' ' ], '', $label ); // one word: a space could split the tag
    $id    = preg_replace( '/[^A-Za-z0-9_\-]/', '', $id );
    $head  = '{{' . $type . '|1|' . ( $required ? '*' : '' ) . '|' . $label . '|' . $id;
    // Never let a tag run wider than its box (BoldSign would make the field
    // overlap the next one): shrink the tag's font until it fits.
    while ( $fontPx > 7 && ( strlen( $head ) + 2 ) * $fontPx * 0.6 > $widthPx ) $fontPx--;
    $chars = (int) floor( $widthPx / ( $fontPx * 0.6 ) );
    $pad   = max( 0, $chars - strlen( $head ) - 2 ); // a tag can't be shorter than its text: keep boxes wide enough (≈ 6px per character at 10px)
    return '<span class="ag-tag" style="font-size:' . (int) $fontPx . 'px">' . esc_html( $head . str_repeat( '_', $pad ) . '}}' ) . '</span>';
}

/** One fill-in box: an underline with the hidden tag on it and a caption under it. */
function ivy_esign_tag_box( string $caption, string $type, string $id, int $widthPx, bool $required = true, string $label = '', int $fontPx = 10, int $heightPx = 22 ): string {
    return '<div class="ag-field" style="width:' . (int) $widthPx . 'px">'
        . '<div class="ag-line" style="height:' . (int) $heightPx . 'px">' . ivy_esign_tag( $type, $id, $widthPx - 4, $fontPx, $required, $label ) . '</div>'
        . '<div class="ag-cap">' . esc_html( $caption ) . '</div>'
        . '</div>';
}

/** A row of boxes side by side (a table, so the PDF lays it out exactly like the browser). */
function ivy_esign_tag_row( array $boxes, int $gapPx = 22 ): string {
    $cells = [];
    foreach ( $boxes as $i => $b ) {
        $cells[] = '<td' . ( $i > 0 ? ' style="padding-left:' . (int) $gapPx . 'px"' : '' ) . '>' . $b . '</td>';
    }
    return '<table class="ag-row"><tr>' . implode( '', $cells ) . '</tr></table>';
}

/** Signature block: signature + date on one row, print name + title on the next. $p prefixes the field IDs. */
function ivy_esign_signature_block( string $heading, string $p ): string {
    return '<div class="ag-sign">'
        . '<div class="ag-sign-h">' . esc_html( $heading ) . '</div>'
        . ivy_esign_tag_row( [
            ivy_esign_tag_box( 'Signature of authorized representative', 'sign', $p . '_sig', 330, true, '', 22, 44 ),
            ivy_esign_tag_box( 'Date', 'date', $p . '_date', 180 ),
        ] )
        . ivy_esign_tag_row( [
            ivy_esign_tag_box( 'Print name', 'text', $p . '_name', 330, true, 'Name' ),
            ivy_esign_tag_box( 'Title', 'text', $p . '_title', 180, true, 'Title' ),
        ] )
        . '</div>';
}

/**
 * Bottom of page 1. No fields here: the customer checks "I agree to purchase"
 * and signs once, on the Payment Authorization page (the BoldSign template).
 */
function ivy_esign_accept_block( string $business ): string {
    return '<div class="ag-accept">'
        . '<div class="ag-accept-h">Accepted and agreed by ' . esc_html( $business ) . '</div>'
        . '<div class="ag-accept-sub">To accept this agreement, check &ldquo;I agree to purchase&rdquo; and sign on the Payment Authorization page that follows. Your signature there covers this Purchase Agreement.</div>'
        . '</div>';
}

/**
 * The agreement document: page 1 the quote (retitled, with the acceptance
 * note), page 2 the services + "Paid by payment method #" boxes. Used for both
 * the PDF and the on-screen preview. The payment form is the BoldSign template.
 */
function ivy_esign_agreement_document_html( int $quoteId ): string {
    $rec = tfqb_get_quote( $quoteId );
    if ( ! $rec ) return '<p>Quote not found.</p>';
    $a        = ivy_esign_agreement_get( $quoteId ) ?: [];
    $meta     = $rec['meta'];
    $quote    = $rec['quote'];
    $e        = static fn( $s ): string => esc_html( (string) $s );
    $business = (string) ( $meta['business_name'] ?? 'Customer' );
    $address  = array_filter( array_map( 'trim', preg_split( "/\r\n|\n|\r/", (string) ( $meta['address'] ?? '' ) ) ) );
    $hlId     = (string) ( $rec['inputs']['customer_id'] ?? '' );
    $agNo     = ivy_esign_agreement_number( $rec );
    $quoteNo  = (string) ( $meta['quote_no'] ?? '' );
    $accepted = ! empty( $a['accepted_at'] ) ? date( 'F j, Y', strtotime( $a['accepted_at'] ) ) : date( 'F j, Y' );
    $services = ivy_esign_agreement_service_lines( $quoteId );
    // Software due at signing (with tax), paid with Payment Method 1. SaaS quotes have none.
    $totals   = ivy_esign_agreement_totals( $quote );
    $once     = (int) $totals['once'] + (int) $totals['tax'];
    $tax      = (int) $totals['tax'];
    // One message per deal: the quote's (an older agreement may still carry its own).
    $message  = trim( (string) ( $a['customer_message'] ?? '' ) );
    if ( $message === '' ) $message = ivy_esign_agreement_clean_message( (string) ( $meta['message'] ?? '' ) );
    $rep      = trim( (string) ( $meta['salesperson'] ?? '' ) );

    // Page 1: the quote, retitled, with the acceptance note. No cover message, no "valid until".
    $sheetMeta            = $meta;
    $sheetMeta['message'] = '';
    $sheet = tfqb_render_quote_html( $sheetMeta, $quote, 'active', [
        'doc_title'  => ! empty( $quote['is_addon'] ) ? 'Add-on Purchase Agreement' : 'Purchase Agreement',
        'subline'    => $agNo . ' · from quote ' . $quoteNo . ' · ' . $accepted,
        'after_html' => ivy_esign_accept_block( $business ),
    ] );

    ob_start();
    echo '<div class="ag-doc">' . $sheet; // phpcs:ignore -- escaped inside
    ?>
<div class="ag-page">
<div class="tfqb-sheet tq ag-sheet">
  <div class="tq-bar"></div>
  <div class="tq-page">
  <table class="tq-head"><tr>
    <td class="tq-logo"><img src="<?php echo esc_url( function_exists( 'tfqb_sheet_logo_url' ) ? tfqb_sheet_logo_url() : '' ); ?>" alt="Trash Flow"></td>
    <td class="tq-title">
      <div class="tq-h-quote">Services and payment</div>
      <div class="tq-small"><?php echo $e( $agNo ); ?> &middot; <?php echo $e( $accepted ); ?></div>
    </td>
  </tr></table>

  <table class="tq-parties"><tr>
    <td>
      <div class="tq-label">Customer</div>
      <div class="tq-strong"><?php echo $e( $business ); ?></div>
      <?php foreach ( $address as $line ) : ?><div class="tq-muted"><?php echo $e( $line ); ?></div><?php endforeach; ?>
    </td>
    <td>
      <div class="tq-label">Customer #</div>
      <div><?php echo $e( $hlId !== '' ? $hlId : '—' ); ?></div>
      <div class="tq-label" style="margin-top:8px">Purchase agreement</div>
      <div><?php echo $e( $agNo ); ?> &middot; from quote <?php echo $e( $quoteNo ); ?></div>
    </td>
  </tr></table>

  <?php if ( $message !== '' ) : ?>
  <div class="tq-message"><strong><?php echo $e( $rep !== '' ? 'A note from ' . $rep : 'A note from Trash Flow' ); ?></strong><br><?php echo nl2br( $e( $message ) ); ?></div>
  <?php endif; ?>

  <table class="tq-section-head"><tr>
    <td><h3>What you're paying for</h3></td>
    <td class="tq-right tq-muted">Paid with the methods on the Payment Authorization page</td>
  </tr></table>
  <?php if ( $once > 0 || $services ) : ?>
  <table class="tq-table ag-svc">
    <thead><tr><th>Item</th><th class="tq-num">Amount</th></tr></thead>
    <tbody>
    <?php if ( $once > 0 ) : ?>
      <tr>
        <td><strong>Software (one-time)</strong> <span class="tq-muted">&middot; due at signing &middot; Payment Method 1</span></td>
        <td class="tq-num"><strong><?php echo $e( tfqb_money( $once ) ); ?></strong><?php if ( $tax > 0 ) : ?><br><span class="tq-muted">incl. <?php echo $e( tfqb_money( $tax ) ); ?> tax</span><?php endif; ?></td>
      </tr>
    <?php endif; ?>
    <?php foreach ( $services as $s ) : ?>
      <tr>
        <td><?php echo $e( $s['label'] ); ?><?php if ( $s['note'] !== '' ) : ?> <span class="tq-muted">&middot; <?php echo $e( $s['note'] ); ?></span><?php endif; ?></td>
        <td class="tq-num"><?php echo $e( tfqb_money( (int) $s['monthly_cents'] ) ); ?>/mo</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="tq-included ag-pay-note">
    <?php if ( $once > 0 ) : ?><strong>Payment Method 1</strong> pays for the software.<?php if ( $services ) : ?> Your monthly services go on Payment Method 1 too, unless you choose a different payment method for them on the next page.<?php endif; ?>
    <?php else : ?>Your monthly services go on <strong>Payment Method 1</strong>, unless you choose to split them across more than one payment method on the next page.<?php endif; ?>
  </div>
  <?php else : ?>
  <p class="tq-muted">Nothing to pay on this agreement.</p>
  <?php endif; ?>
  </div>
</div>
</div>
</div>
    <?php
    return (string) ob_get_clean();
}

/** Styles for the agreement parts (acceptance note, services page). Shared by the PDF and the preview. */
function ivy_esign_agreement_css(): string {
    return '
  .ag-page { background: #fff; font-family: "TQ Inter", "Segoe UI", Arial, sans-serif; font-size: 12.5px; line-height: 1.45; color: #111827; page-break-before: always; }
  /* Page 2 is a quote-style sheet (same bar, logo, title and tables as page 1). */
  .ag-sheet .ag-svc th.ag-svc-m, .ag-sheet .ag-svc td.ag-svc-m { width: 190px; padding-left: 24px; }
  .ag-sheet .ag-svc td { vertical-align: bottom; }
  .ag-sheet .ag-pay-note { margin-top: 12px; font-size: 11px; }
  .ag-title { font-family: "TQ Outfit", "Segoe UI", Arial, sans-serif; font-weight: 600; font-size: 22px; line-height: 1.2; }
  .ag-center { text-align: center; margin: 4px 0 8px; font-size: 19px; }
  .ag-strong { font-weight: 600; }
  .ag-row { border-collapse: collapse; }
  .ag-row td { padding: 0; vertical-align: bottom; }
  .ag-field { margin: 5px 0 0; }
  .ag-line { position: relative; border-bottom: 1px solid #374151; }
  .ag-cap { font-size: 10.5px; color: #4b5563; margin-top: 2px; line-height: 1.3; }
  /* The BoldSign tag: real text, but white. Courier so its width is predictable. */
  .ag-tag { position: absolute; left: 2px; bottom: 3px; font-family: "Courier New", Courier, monospace; font-weight: normal; line-height: 1; white-space: pre; color: #fff; }
  body.ag-show-tags .ag-tag { color: #dc2626; }
  .ag-kv { border-collapse: collapse; }
  .ag-kv th { text-align: left; width: 110px; padding: 1px 0; font-size: 12px; color: #374151; vertical-align: top; font-weight: 600; }
  .ag-kv td { padding: 1px 0; }
  .ag-kv-k { font-weight: 600; font-size: 12px; color: #374151; }
  .ag-kv-sep { color: #9ca3af; padding: 0 4px; }
  .ag-eft-banner { text-align: center; }
  .ag-eft-banner img { width: 88%; display: inline-block; }
  .ag-msg { margin: 10px 0 0; padding: 7px 12px; background: #f8faf5; border-left: 3px solid #8cc63f; font-size: 11.5px; line-height: 1.4; }
  .ag-msg-h { font-weight: 600; margin-bottom: 2px; }
  .ag-pay-note { margin: 10px 0 0; padding: 5px 10px; background: #f6f8ef; border-left: 3px solid #82a71a; }
  .ag-svc-h { font-family: "TQ Inter", "Segoe UI", Arial, sans-serif; font-size: 12px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; margin: 16px 0 4px; }
  .ag-svc { width: 100%; border-collapse: collapse; }
  .ag-svc th { text-align: left; font-size: 11px; color: #4b5563; font-weight: 600; border-bottom: 1px solid #d1d5db; padding: 3px 0; }
  .ag-svc td { padding: 6px 0 4px; border-bottom: 1px solid #f1f5f9; vertical-align: bottom; }
  .ag-svc .ag-svc-amt { width: 120px; text-align: right; padding-right: 30px; }
  .ag-svc .ag-svc-m { width: 170px; }
  .ag-svc .ag-field { margin: 0; }
  .ag-svc-none { color: #4b5563; }
  .ag-pay { width: 100%; border-collapse: collapse; }
  .ag-pay td { vertical-align: top; padding: 2px 0; }
  .ag-pay .ag-or { width: 50px; text-align: center; vertical-align: middle; color: #82a71a; font-weight: 600; font-size: 16px; }
  .ag-pay-h { font-weight: 600; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; margin-top: 6px; }
  .ag-terms h3 { font-family: "TQ Inter", "Segoe UI", Arial, sans-serif; font-size: 12px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; margin: 12px 0 3px; }
  .ag-terms p { margin: 0 0 6px; text-align: justify; }
  .ag-sign { margin-top: 6px; page-break-inside: avoid; }
  .ag-sign-h { font-weight: 600; margin-bottom: 2px; }
  .ag-foot { margin-top: 14px; text-align: center; font-size: 10.5px; color: #6b7280; }
  /* Page 1 "Accepted and agreed" note (inside the quote sheet) */
  .tfqb-sheet.tq .ag-accept { margin-top: 8px; padding-top: 7px; border-top: 1px solid #e5e7eb; page-break-inside: avoid; }
  .tfqb-sheet.tq .ag-accept-h { font-family: "TQ Outfit", "Segoe UI", Arial, sans-serif; font-weight: 600; font-size: 14px; line-height: 1.3; }
  .tfqb-sheet.tq .ag-accept-sub { font-size: 10px; color: #6b7280; }
  .tfqb-sheet.tq .ag-accept .ag-field { margin-top: 8px; }
  .tfqb-sheet.tq .ag-row, .tfqb-sheet.tq .ag-row td { width: auto; }
  /* Page 1 is a little tighter than a quote so the acceptance note fits on it. */
  .ag-doc .tfqb-sheet.tq .tq-page { padding-top: .24in; }
  .ag-doc .tfqb-sheet.tq .tq-head { margin-bottom: 10px !important; }
  .ag-doc .tfqb-sheet.tq .tq-head td { padding-bottom: 10px; }
  .ag-doc .tfqb-sheet.tq .tq-parties td { padding-bottom: 10px; }
  .ag-doc .tfqb-sheet.tq .tq-summary { margin-bottom: 12px !important; }
  .ag-doc .tfqb-sheet.tq .tq-summary td { padding: 9px 14px; }
  .ag-doc .tfqb-sheet.tq .tq-table { margin-bottom: 12px !important; }
  .ag-doc .tfqb-sheet.tq .tq-table tbody td { padding: 3px 0; }
  .ag-doc .tfqb-sheet.tq .tq-section-head td { padding-bottom: 4px; }
  .ag-doc .tfqb-sheet.tq .tq-bottom h3 { margin-bottom: 4px; }
  .ag-doc .tfqb-sheet.tq .tq-included { margin-bottom: 12px; padding: 9px 14px 7px; }
';
}

/** PDF bytes for an agreement. @throws \Throwable */
function ivy_esign_agreement_pdf( int $quoteId ): string {
    $rec   = tfqb_get_quote( $quoteId );
    if ( ! $rec ) throw new \RuntimeException( 'Quote not found.' );
    $css   = tfqb_pdf_line_heights( ivy_esign_agreement_css() ) . '
  .ag-page { padding: 0; }
  .tfqb-sheet.tq .tq-page { padding-bottom: 0; }
  /* Each page starts with the lime bar at the very top, like the Payment Authorization page. */
  @page { margin: 0 0 .3in; }
  .ag-sheet .tq-page { padding-top: .24in; }';
    $title = substr( ivy_esign_agreement_filename( $rec ), 0, -4 );
    return tfqb_pdf_render( tfqb_pdf_document( ivy_esign_agreement_document_html( $quoteId ), $title, $css ) );
}

/**
 * How to send an agreement through BoldSign (the "EFT Authorization" template + this PDF).
 * $html = true for the preview page (bold), false for the plain-text email.
 * @return string[]
 */
function ivy_esign_agreement_send_steps( bool $html = true ): array {
    $first = $html ? 'Click ' . '<strong>Download agreement PDF</strong>' . '. It saves to your Downloads folder.' : 'Save the attached agreement PDF.';
    $b = static fn( string $t ): string => $html ? '<strong>' . $t . '</strong>' : $t;
    return [
        $first,
        'In BoldSign: ' . $b( 'Templates → EFT Authorization → Use template' ) . '.',
        $b( 'Add file' ) . ' → the agreement PDF, and drag it ' . $b( 'above' ) . ' the template page so the agreement comes first.',
        'Enter the signer for the ' . $b( 'Customer' ) . ' role, then ' . $b( 'Next' ) . '.',
        'Look it over, then ' . $b( 'Send' ) . '.',
        'Back in IvyWeb, click ' . $b( 'Mark sent' ) . ' on the quote.',
    ];
}

/** On-screen preview: the BoldSign steps on top, the document below. */
function ivy_esign_agreement_page_html( int $quoteId, string $notice = '' ): string {
    $rec      = tfqb_get_quote( $quoteId );
    $a        = ivy_esign_agreement_get( $quoteId ) ?: [];
    $title    = substr( ivy_esign_agreement_filename( $rec ), 0, -4 );
    $css      = add_query_arg( 'ver', TFQB_VERSION, TFQB_URL . 'assets/quote-sheet.css' );
    $signer   = trim( ( $a['signer_name'] ?? '' ) . ( ! empty( $a['signer_email'] ) ? ' <' . $a['signer_email'] . '>' : '' ) );
    $canPdf   = function_exists( 'tfqb_pdf_available' ) && tfqb_pdf_available();
    ob_start();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( $title ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( $css ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( 'ver', TFQB_VERSION . '.' . (int) @filemtime( TFQB_DIR . 'assets/tf-ui.css' ), TFQB_URL . 'assets/tf-ui.css' ) ); ?>">
<style>
  html, body { margin: 0; background: #e5e7eb; }
  * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  /* Toolbar = the quote's next-step card (tf-ui.css): lime bar, Inter text, one teal button. */
  .ag-toolbar { max-width: 816px; margin: 16px auto 12px; box-sizing: border-box; background: #fff; border: 1px solid #d9e7b0; border-radius: 4px; font: 14px/1.5 "TQ Inter", "Segoe UI", Arial, sans-serif; color: #1f2937; }
  .ag-toolbar *, .ag-toolbar *::before, .ag-toolbar *::after { box-sizing: border-box; }
  .ag-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 10px 20px; background: #b5d334; border-radius: 3px 3px 0 0; }
  .ag-bar h1 { margin: 0; font: 700 15px/1.3 "TQ Outfit", "Segoe UI", Arial, sans-serif; letter-spacing: .1em; text-transform: uppercase; color: #1f2937; }
  .ag-bar a { color: #1f2937; font-weight: 600; font-size: 13px; }
  .ag-bar a:focus-visible, .ag-toolbar .ag-btn:focus-visible { outline: 3px solid #3d685c; outline-offset: 2px; }
  .ag-body { padding: 16px 20px 18px; display: grid; gap: 12px; }
  .ag-who { display: grid; grid-template-columns: 70px minmax(0, 1fr); gap: 4px 12px; margin: 0; }
  .ag-who dt { font-size: 13px; font-weight: 600; color: #4b5563; padding-top: 1px; }
  .ag-who dd { margin: 0; overflow-wrap: anywhere; }
  .ag-who .ag-note { color: #854d0e; font-weight: 600; }
  .ag-tb-h { font: 600 11px/1.4 "TQ Inter", "Segoe UI", Arial, sans-serif; letter-spacing: .08em; text-transform: uppercase; color: #3d685c; margin: 0; }
  .ag-toolbar ol { margin: 4px 0 0; padding: 0 0 0 22px; }
  .ag-toolbar ol li { margin: 6px 0; }
  .ag-toolbar ol li::marker { color: #3d685c; font-weight: 700; }
  .ag-tb-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding-top: 14px; border-top: 1px solid #e5edd0; }
  .ag-toolbar .ag-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px; font: 600 14px/1.2 "TQ Inter", "Segoe UI", Arial, sans-serif; border: 1px solid #3d685c; border-radius: 8px; background: #3d685c; color: #fff; cursor: pointer; text-decoration: none; white-space: nowrap; }
  .ag-toolbar .ag-btn:hover { background: #24443b; border-color: #24443b; }
  .ag-check { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 8px 14px; border-radius: 4px; background: #eef5dc; font-size: 14px; color: #1f2937; cursor: pointer; }
  .ag-check input { width: 18px; height: 18px; margin: 0; accent-color: #3d685c; }
  .ag-notice { padding: 12px 16px; border: 1px solid #fde68a; border-radius: 4px; background: #fffbeb; color: #854d0e; }
  .ag-wrap { max-width: 816px; margin: 0 auto 30px; }
  .ag-wrap .tfqb-sheet.tq { margin: 0; }
  .ag-wrap .ag-page { margin-top: 16px; padding: .45in .55in .4in; }
<?php echo ivy_esign_agreement_css(); // phpcs:ignore -- static CSS ?>
  @page { size: letter; margin: .45in 0 .4in; }
  @page :first { margin-top: 0; }
  @media print {
    html, body { background: #fff; }
    .ag-toolbar { display: none; }
    .ag-wrap { max-width: none; margin: 0; }
    .ag-wrap .tfqb-sheet.tq .tq-page { padding: .4in .55in 0; }
    .ag-wrap .ag-page { margin: 0; padding: 0 .55in; }
    body.ag-show-tags .ag-tag { color: #fff; }
  }
</style>
</head>
<body>
  <div class="ag-toolbar">
    <div class="ag-bar">
      <h1>Agreement preview</h1>
      <a href="<?php echo esc_url( function_exists( 'tfqb_quote_url' ) ? tfqb_quote_url( $quoteId ) : ivy_esign_agreements_url() ); ?>">&larr; Back to the quote</a>
    </div>
    <div class="ag-body">
      <?php if ( $notice !== '' ) : ?><div class="ag-notice" role="alert"><?php echo esc_html( $notice ); ?></div><?php endif; ?>
      <?php if ( $signer !== '' || ! empty( $a['note'] ) ) : ?>
      <dl class="ag-who">
        <?php if ( $signer !== '' ) : ?><dt>Send to</dt><dd><?php echo esc_html( $signer ); ?><?php echo ! empty( $a['signer_title'] ) ? ' &middot; ' . esc_html( $a['signer_title'] ) : ''; ?></dd><?php endif; ?>
        <?php if ( ! empty( $a['note'] ) ) : ?><dt>Note</dt><dd class="ag-note"><?php echo esc_html( $a['note'] ); ?></dd><?php endif; ?>
      </dl>
      <?php endif; ?>
      <div>
        <p class="ag-tb-h">To send this in BoldSign</p>
        <ol>
          <?php foreach ( ivy_esign_agreement_send_steps() as $step ) : ?><li><?php echo $step; // phpcs:ignore -- static text ?></li><?php endforeach; ?>
        </ol>
      </div>
      <div class="ag-tb-foot">
        <?php if ( $canPdf ) : ?>
          <a class="ag-btn" href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ); ?>">Download agreement PDF</a>
        <?php else : ?>
          <button type="button" class="ag-btn" onclick="window.print()">Save as PDF</button>
        <?php endif; ?>
        <label class="ag-check"><input type="checkbox" onchange="document.body.classList.toggle('ag-show-tags', this.checked)"> Show the hidden BoldSign tags</label>
      </div>
    </div>
  </div>
  <div class="ag-wrap">
    <?php echo ivy_esign_agreement_document_html( $quoteId ); // phpcs:ignore -- escaped inside ?>
  </div>
</body>
</html>
    <?php
    return (string) ob_get_clean();
}

/** Download the agreement as a PDF file. Falls back to the preview page if the PDF can't be built. */
add_action( 'admin_post_ivy_esign_agreement_pdf', function () {
    $id = (int) ( $_GET['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_agreement_pdf_' . $id );
    if ( ! ivy_esign_agreement_can_view( $id ) || ! ivy_esign_agreement_get( $id ) ) wp_die( 'Agreement not found.', 404 );
    try {
        tfqb_pdf_send_download( ivy_esign_agreement_pdf( $id ), ivy_esign_agreement_filename( tfqb_get_quote( $id ) ) );
    } catch ( \Throwable $e ) {
        nocache_headers();
        echo ivy_esign_agreement_page_html( $id, 'The PDF file could not be created (' . $e->getMessage() . '). Use Save as PDF instead, with Background graphics turned on.' ); // phpcs:ignore -- escaped inside
        exit;
    }
} );

add_action( 'admin_post_ivy_esign_agreement_view', function () {
    $id = (int) ( $_GET['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_agreement_pdf_' . $id );
    if ( ! ivy_esign_agreement_can_view( $id ) || ! ivy_esign_agreement_get( $id ) ) wp_die( 'Agreement not found.', 404 );
    nocache_headers();
    echo ivy_esign_agreement_page_html( $id ); // phpcs:ignore -- escaped inside
    exit;
} );

/**
 * Who hears about a newly accepted quote: exactly the people picked under
 * E-Sign → Settings → Purchase agreement, plus any extra addresses there.
 * (Not "everyone with the capability" — WordPress admins have that too.)
 * Returns [email => name].
 */
function ivy_esign_agreement_recipients(): array {
    $out = [];
    $ids = array_filter( array_map( 'intval', (array) ivy_esign_setting( 'agreement_notify_users' ) ) );
    if ( $ids ) {
        foreach ( get_users( [ 'include' => $ids, 'fields' => [ 'display_name', 'user_email' ] ] ) as $u ) {
            if ( is_email( $u->user_email ) ) $out[ strtolower( $u->user_email ) ] = $u->display_name;
        }
    }
    foreach ( preg_split( '/[,;\s]+/', (string) ivy_esign_setting( 'agreement_notify' ) ) as $e ) {
        $e = sanitize_email( $e );
        if ( is_email( $e ) && ! isset( $out[ strtolower( $e ) ] ) ) $out[ strtolower( $e ) ] = $e;
    }
    return $out;
}

/**
 * Email the admin team that an agreement is ready, with the PDF attached.
 * @return array{sent: string[], error: string}
 */
function ivy_esign_agreement_notify( int $quoteId ): array {
    $to  = ivy_esign_agreement_recipients();
    $rec = tfqb_get_quote( $quoteId );
    $a   = ivy_esign_agreement_get( $quoteId );
    if ( ! $to || ! $rec || ! $a ) return [ 'sent' => [], 'error' => $to ? 'Agreement not found.' : 'Nobody is picked to get agreement emails (E-Sign → Settings → Purchase agreement).' ];

    $by   = ivy_esign_user_label( (int) $a['accepted_by'] );
    $biz  = (string) ( $rec['meta']['business_name'] ?? 'Customer' );
    $t    = ivy_esign_agreement_totals( $rec['quote'] );
    $body = $by . ' marked quote ' . ( $rec['meta']['quote_no'] ?? '' ) . ' for ' . $biz . " as accepted. The purchase agreement is attached and ready to send through BoldSign.\n\n"
        . 'Send to: ' . $a['signer_name'] . ' <' . $a['signer_email'] . '>' . ( $a['signer_title'] !== '' ? ', ' . $a['signer_title'] : '' ) . "\n"
        . ( $t['once'] ? 'Due at purchase: ' . tfqb_money( $t['once'] ) . "\n" : '' )
        . ( $t['monthly'] ? 'Monthly: ' . tfqb_money( $t['monthly'] ) . "\n" : '' )
        . ( $a['note'] !== '' ? 'Note from sales: ' . $a['note'] . "\n" : '' )
        . "\nTo send it:\n"
        . implode( "\n", array_map( static fn( $n, $t ) => ( $n + 1 ) . '. ' . $t, array_keys( ivy_esign_agreement_send_steps( false ) ), ivy_esign_agreement_send_steps( false ) ) ) . "\n"
        . "\nOpen it: " . ( function_exists( 'tfqb_quote_url' ) ? tfqb_quote_url( $quoteId ) : ivy_esign_agreements_url() ) . "\n"
        . 'Everything ready to send: ' . ivy_esign_agreements_url() . "\n";

    $file = '';
    $why  = '';
    $catch = static function ( $err ) use ( &$why ) { if ( is_wp_error( $err ) ) $why = $err->get_error_message(); };
    try {
        $file = tfqb_pdf_temp_file( ivy_esign_agreement_pdf( $quoteId ), ivy_esign_agreement_filename( $rec ) );
    } catch ( \Throwable $e ) {
        $file = ''; // still send the heads-up, just without the attachment
    }
    add_action( 'wp_mail_failed', $catch );
    $ok = wp_mail( array_keys( $to ), 'Agreement ready to send: ' . $biz, $body, [ 'Content-Type: text/plain; charset=UTF-8' ], $file !== '' ? [ $file ] : [] );
    remove_action( 'wp_mail_failed', $catch );
    tfqb_pdf_temp_cleanup( $file );
    return $ok ? [ 'sent' => array_values( $to ), 'error' => '' ] : [ 'sent' => [], 'error' => $why !== '' ? $why : 'The email did not go out.' ];
}
