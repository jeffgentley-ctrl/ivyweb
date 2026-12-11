<?php
/**
 * Purchase agreements built from accepted quotes.
 *
 * Flow (works with BoldSign's web app — no API needed):
 *   - Sales clicks "Mark accepted" on a saved quote, says who signs, and can
 *     add a message for the customer (printed on the EFT page).
 *   - The quote's status becomes "accepted", an agreement record is stored on
 *     the quote (post meta _tfqb_agreement), and the admin team is emailed
 *     with the agreement PDF attached.
 *   - E-Sign → Agreements lists it. "Download PDF" saves the agreement:
 *       page 1  the quote, titled Purchase Agreement, with an "Accepted and
 *               agreed" signature line at the bottom
 *       page 2  the EFT payment form (bank OR card, signature)
 *   - Every box the customer fills in carries a hidden BoldSign text tag
 *     (white text). After uploading the PDF in BoldSign, "Convert" turns the
 *     tags into fields wherever they landed, so nobody draws boxes by hand —
 *     even when a long customer message pushes the form down.
 *
 * Web-app text tags only support text, signature, initials, date signed,
 * editable date, title and company fields. No checkboxes, radio buttons,
 * show/hide rules or number checks — those need the API. So the payment form
 * here uses plain boxes and asks the customer to fill in the bank OR card side.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_ESIGN_AGREEMENT_META = '_tfqb_agreement';

/** Longest customer message on the EFT page. Keeps the whole form on one page. */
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

/** Where the Agreements screen lives for links from quotes and emails. */
function ivy_esign_agreements_url( array $args = [] ): string {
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

/** Monthly services the EFT form covers, as printed labels. */
function ivy_esign_agreement_services( int $quoteId ): array {
    $pre     = function_exists( 'ivy_esign_quote_prefill' ) ? ivy_esign_quote_prefill( $quoteId ) : null;
    $catalog = ivy_esign_service_catalog();
    $labels  = [];
    foreach ( (array) ( $pre['services'] ?? [] ) as $k ) {
        if ( isset( $catalog[ $k ] ) ) $labels[] = $catalog[ $k ];
    }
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

/** Compact one-row "Accepted and agreed" line for the bottom of page 1. */
function ivy_esign_accept_block( string $business ): string {
    return '<div class="ag-accept">'
        . '<div class="ag-accept-h">Accepted and agreed by ' . esc_html( $business ) . '</div>'
        . '<div class="ag-accept-sub">By signing, you agree to purchase the software and services above at the prices shown, under the terms on this page.</div>'
        . ivy_esign_tag_row( [
            ivy_esign_tag_box( 'Signature of authorized representative', 'sign', 'agr_sig', 230, true, '', 16, 32 ),
            ivy_esign_tag_box( 'Print name', 'text', 'agr_name', 165, true, 'Name' ),
            ivy_esign_tag_box( 'Title', 'text', 'agr_title', 145, true ),
            ivy_esign_tag_box( 'Date', 'date', 'agr_d', 120 ),
        ], 16 )
        . '</div>';
}

/**
 * The agreement document: page 1 the quote (retitled, with the signature
 * line), page 2 the EFT form. Used for both the PDF and the on-screen preview.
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
    $services = ivy_esign_agreement_services( $quoteId );
    $message  = trim( (string) ( $a['customer_message'] ?? '' ) );
    $rep      = trim( (string) ( $meta['salesperson'] ?? '' ) );

    // Page 1: the quote, retitled, with the acceptance signature. No cover message, no "valid until".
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
  <div class="ag-eft-banner"><img src="<?php echo esc_url( IVY_ESIGN_URL . 'assets/eft-header.jpg' ); ?>" alt="Trash Flow"></div>
  <div class="ag-title ag-center">Authorization to pay by Electronic Funds Transfer</div>

  <table class="ag-kv">
    <tr><th>Business</th><td><?php echo $e( $business ); ?></td></tr>
    <?php if ( $address ) : ?><tr><th>Address</th><td><?php echo $e( implode( ', ', $address ) ); ?></td></tr><?php endif; ?>
    <tr><th>Customer #</th><td><?php echo $e( $hlId !== '' ? $hlId : '—' ); ?> <span class="ag-kv-sep">&middot;</span> <span class="ag-kv-k">Agreement</span> <?php echo $e( $agNo ); ?></td></tr>
    <tr><th>Pays for</th><td><?php echo $e( implode( ' · ', $services ) ); ?></td></tr>
  </table>

  <?php if ( $message !== '' ) : ?>
  <div class="ag-msg">
    <div class="ag-msg-h"><?php echo $e( $rep !== '' ? 'A note from ' . $rep : 'A note from Trash Flow' ); ?></div>
    <div><?php echo nl2br( $e( $message ) ); ?></div>
  </div>
  <?php endif; ?>

  <?php echo ivy_esign_tag_row( [ ivy_esign_tag_box( 'Email address for receiving receipts', 'text', 'eft_receipt_email', 360, true, 'Email' ) ] ); // phpcs:ignore ?>

  <div class="ag-pay-note">Fill in <strong>one</strong> payment method: a bank account <strong>or</strong> a credit/debit card. Leave the other side blank.</div>
  <table class="ag-pay"><tr>
    <td class="ag-pay-col">
      <div class="ag-pay-h">Bank account (EFT)</div>
      <?php
      echo ivy_esign_tag_box( 'Bank name', 'text', 'eft_bank_name', 290, false, 'Bank' );
      echo ivy_esign_tag_box( 'Routing number (9 digits)', 'text', 'eft_routing', 290, false, 'Routing' );
      echo ivy_esign_tag_box( 'Account number', 'text', 'eft_account', 290, false, 'Account' );
      echo ivy_esign_tag_box( 'Account type: checking or savings', 'text', 'eft_account_type', 290, false, 'Checking/savings' );
      // phpcs:ignore
      ?>
    </td>
    <td class="ag-or">OR</td>
    <td class="ag-pay-col">
      <div class="ag-pay-h">Credit/debit card</div>
      <?php
      echo ivy_esign_tag_box( 'Card number', 'text', 'cc_number', 290, false, 'Card' );
      echo ivy_esign_tag_row( [ ivy_esign_tag_box( 'Expires (MM/YY)', 'text', 'cc_exp', 120, false ), ivy_esign_tag_box( 'Name on card', 'text', 'cc_name', 160, false, 'Name' ) ], 10 );
      echo ivy_esign_tag_box( 'Card billing address', 'text', 'cc_address', 290, false, 'Street' );
      echo ivy_esign_tag_box( 'City', 'text', 'cc_city', 290, false, 'City' );
      echo ivy_esign_tag_row( [ ivy_esign_tag_box( 'State', 'text', 'cc_st', 130, false ), ivy_esign_tag_box( 'ZIP', 'text', 'cc_zip', 150, false ) ], 10 );
      // phpcs:ignore
      ?>
    </td>
  </tr></table>

  <div class="ag-terms">
    <h3>Agreement</h3>
    <p>By your signature below, you attest that you are authorized to grant permission for the electronic withdrawal of funds
       from the above-referenced bank account or credit/debit card as needed for payment of future invoices or monthly services
       on your behalf.</p>
  </div>
  <?php echo ivy_esign_signature_block( 'Authorized by', 'eft' ); // phpcs:ignore -- escaped inside ?>
  <div class="ag-foot">2933 Waterbury-Stowe Rd. &bull; Waterbury Center, VT 05677-7030 &bull; 1-800-708-8642 &bull; www.TrashFlow.com</div>
</div>
</div>
    <?php
    return (string) ob_get_clean();
}

/** Styles for the agreement parts (signature lines, EFT page). Shared by the PDF and the preview. */
function ivy_esign_agreement_css(): string {
    return '
  .ag-page { background: #fff; padding: 0 .55in; font-family: "TQ Inter", "Segoe UI", Arial, sans-serif; font-size: 12.5px; line-height: 1.45; color: #111827; page-break-before: always; }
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
  .ag-pay { width: 100%; border-collapse: collapse; }
  .ag-pay td { vertical-align: top; padding: 2px 0; }
  .ag-pay .ag-or { width: 50px; text-align: center; vertical-align: middle; color: #82a71a; font-weight: 600; font-size: 16px; }
  .ag-pay-h { font-weight: 600; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; margin-top: 6px; }
  .ag-terms h3 { font-family: "TQ Inter", "Segoe UI", Arial, sans-serif; font-size: 12px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; margin: 12px 0 3px; }
  .ag-terms p { margin: 0 0 6px; text-align: justify; }
  .ag-sign { margin-top: 6px; page-break-inside: avoid; }
  .ag-sign-h { font-weight: 600; margin-bottom: 2px; }
  .ag-foot { margin-top: 14px; text-align: center; font-size: 10.5px; color: #6b7280; }
  /* Page 1 signature line (inside the quote sheet) */
  .tfqb-sheet.tq .ag-accept { margin-top: 8px; padding-top: 7px; border-top: 1px solid #e5e7eb; page-break-inside: avoid; }
  .tfqb-sheet.tq .ag-accept-h { font-family: "TQ Outfit", "Segoe UI", Arial, sans-serif; font-weight: 600; font-size: 14px; line-height: 1.3; }
  .tfqb-sheet.tq .ag-accept-sub { font-size: 10px; color: #6b7280; }
  .tfqb-sheet.tq .ag-accept .ag-field { margin-top: 8px; }
  .tfqb-sheet.tq .ag-row, .tfqb-sheet.tq .ag-row td { width: auto; }
  /* Page 1 is a little tighter than a quote so the signature line fits on it. */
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
  .ag-page { padding: 0 .55in; }
  .tfqb-sheet.tq .tq-page { padding-bottom: 0; }';
    $title = substr( ivy_esign_agreement_filename( $rec ), 0, -4 );
    return tfqb_pdf_render( tfqb_pdf_document( ivy_esign_agreement_document_html( $quoteId ), $title, $css ) );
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
<style>
  html, body { margin: 0; background: #e5e7eb; }
  * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .ag-toolbar { max-width: 816px; margin: 16px auto 10px; padding: 14px 18px; background: #fff; border-radius: 10px; font: 14px/1.5 "Segoe UI", Arial, sans-serif; color: #1f2937; }
  .ag-toolbar ol { margin: 6px 0 10px 18px; padding: 0; }
  .ag-toolbar .ag-btn { display: inline-block; font: inherit; font-weight: 600; padding: 8px 16px; border: 0; border-radius: 6px; background: #82a71a; color: #fff; cursor: pointer; text-decoration: none; }
  .ag-toolbar label { margin-left: 14px; font-size: 13px; color: #6b7280; }
  .ag-toolbar .ag-who { margin: 0 0 6px; }
  .ag-notice { margin: 0 0 10px; padding: 8px 12px; border-radius: 6px; background: #fef3c7; color: #92400e; }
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
    <?php if ( $notice !== '' ) : ?><div class="ag-notice"><?php echo esc_html( $notice ); ?></div><?php endif; ?>
    <?php if ( $signer !== '' ) : ?><p class="ag-who"><strong>Send to:</strong> <?php echo esc_html( $signer ); ?><?php echo ! empty( $a['signer_title'] ) ? ' &middot; ' . esc_html( $a['signer_title'] ) : ''; ?></p><?php endif; ?>
    <?php if ( ! empty( $a['note'] ) ) : ?><p class="ag-who"><strong>Note from sales:</strong> <?php echo esc_html( $a['note'] ); ?></p><?php endif; ?>
    <strong>To send this in BoldSign:</strong>
    <ol>
      <li>Click <strong>Download PDF</strong>. It saves to your Downloads folder.</li>
      <li>In BoldSign: <strong>Create New → Create New Document</strong>, upload the PDF, add the signer above, then <strong>Next</strong>.</li>
      <li>On <strong>Configure Fields</strong>, BoldSign says it found text tags. Click <strong>Convert</strong>, look the boxes over, then <strong>Send</strong>.</li>
      <li>Back in IvyWeb, mark it <strong>Sent</strong> on the Agreements screen.</li>
    </ol>
    <?php if ( $canPdf ) : ?>
      <a class="ag-btn" href="<?php echo esc_url( ivy_esign_agreement_pdf_url( $quoteId ) ); ?>">Download PDF</a>
    <?php else : ?>
      <button type="button" class="ag-btn" onclick="window.print()">Save as PDF</button>
    <?php endif; ?>
    <label><input type="checkbox" onchange="document.body.classList.toggle('ag-show-tags', this.checked)"> Show the hidden BoldSign tags</label>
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
        . "\nIn BoldSign: Create New → Create New Document, upload the attached PDF, add the signer, Next, then Convert the text tags and Send.\n"
        . 'Then mark it Sent in IvyWeb: ' . ivy_esign_agreements_url() . "\n";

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
