<?php
/**
 * Purchase agreements built from accepted quotes.
 *
 * Flow (works with BoldSign's web app — no API needed):
 *   - Sales clicks "Mark accepted" on a saved quote and says who signs.
 *   - The quote's status becomes "accepted" and an agreement record is stored
 *     on the quote (post meta _tfqb_agreement).
 *   - E-Sign → Agreements lists it for the admin team. "Open agreement" shows a
 *     print-ready page: the quote (titled Purchase Agreement), the agreement
 *     terms with a signature block, then the EFT payment form.
 *   - Every box the customer fills in carries a hidden BoldSign text tag
 *     (white text). After uploading the PDF in BoldSign, "Convert" turns the
 *     tags into fields, so nobody places boxes by hand.
 *
 * Web-app text tags only support text, signature, initials, date signed,
 * editable date, title and company fields. No checkboxes, radio buttons,
 * show/hide rules or number checks — those need the API. So the payment form
 * here uses plain boxes and asks the customer to fill in the bank OR card side.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_ESIGN_AGREEMENT_META = '_tfqb_agreement';

/** Default agreement wording, shown until someone fills it in under Settings. */
const IVY_ESIGN_AGREEMENT_TERMS_PLACEHOLDER = "[PURCHASE AGREEMENT TERMS GO HERE]\n\nReplace this text in E-Sign → Settings → Purchase agreement. Blank lines start new paragraphs.";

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
    return is_array( $a ) && ! empty( $a['status'] ) ? $a : null;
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

/** Where the Agreements screen lives for links from quotes and emails. */
function ivy_esign_agreements_url( array $args = [] ): string {
    $front = (string) get_option( 'ivy_esign_front_url', '' );
    return $front !== ''
        ? add_query_arg( array_merge( [ 'ive_view' => 'agreements' ], $args ), $front )
        : add_query_arg( array_merge( [ 'page' => 'ivy-esign-agreements' ], $args ), admin_url( 'admin.php' ) );
}

/** Print-ready agreement page (admin-post, opens in a new tab). */
function ivy_esign_agreement_pdf_url( int $quoteId ): string {
    return wp_nonce_url( add_query_arg( [ 'action' => 'ivy_esign_agreement_pdf', 'quote' => $quoteId ], admin_url( 'admin-post.php' ) ), 'ivy_esign_agreement_pdf_' . $quoteId );
}

/** Agreement number shown on the document: quote number with an A-. */
function ivy_esign_agreement_number( array $rec ): string {
    $q = (string) ( $rec['meta']['quote_no'] ?? '' );
    return $q !== '' ? preg_replace( '/^TF-/', 'TF-A-', $q ) : 'TF-A-' . (int) $rec['post']->ID;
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
 * browsers turn into gaps that can split the tag when BoldSign reads the PDF.
 *
 *   type: text | sign | init | date (date signed) | title | company
 *   $id:  letters, digits, _ and - only; unique within the document
 */
function ivy_esign_tag( string $type, string $id, int $widthPx, int $fontPx = 10, bool $required = true, string $label = '' ): string {
    $label = trim( str_replace( [ '|', '{', '}' ], '', $label ) );
    $id    = preg_replace( '/[^A-Za-z0-9_\-]/', '', $id );
    $head  = '{{' . $type . '|1|' . ( $required ? '*' : '' ) . '|' . $label . '|' . $id;
    $chars = (int) floor( $widthPx / ( $fontPx * 0.6 ) );
    $pad   = max( 0, $chars - strlen( $head ) - 2 ); // a tag can't be shorter than its text: keep boxes wide enough (≈ 6px per character at 10px)
    return '<span class="ag-tag" style="font-size:' . (int) $fontPx . 'px">' . esc_html( $head . str_repeat( '_', $pad ) . '}}' ) . '</span>';
}

/** One fill-in box: an underline with the hidden tag on it and a caption under it. */
function ivy_esign_tag_box( string $caption, string $type, string $id, int $widthPx, bool $required = true, string $label = '', int $fontPx = 10, int $heightPx = 24 ): string {
    return '<div class="ag-field" style="width:' . (int) $widthPx . 'px">'
        . '<div class="ag-line" style="height:' . (int) $heightPx . 'px">' . ivy_esign_tag( $type, $id, $widthPx - 4, $fontPx, $required, $label ) . '</div>'
        . '<div class="ag-cap">' . esc_html( $caption ) . '</div>'
        . '</div>';
}

/** Signature block: signature + date on one row, print name + title on the next. $p prefixes the field IDs. */
function ivy_esign_signature_block( string $heading, string $p ): string {
    return '<div class="ag-sign">'
        . '<div class="ag-sign-h">' . esc_html( $heading ) . '</div>'
        . '<div class="ag-row">'
        . ivy_esign_tag_box( 'Signature of authorized representative', 'sign', $p . '_sig', 330, true, '', 22, 44 )
        . ivy_esign_tag_box( 'Date', 'date', $p . '_date', 180 )
        . '</div><div class="ag-row">'
        . ivy_esign_tag_box( 'Print name', 'text', $p . '_name', 330, true, 'Full name' )
        . ivy_esign_tag_box( 'Title', 'text', $p . '_title', 180, true, 'Title' )
        . '</div></div>';
}

/** Terms from Settings → Purchase agreement, as paragraphs. */
function ivy_esign_agreement_terms_html(): string {
    $raw = trim( (string) ivy_esign_setting( 'agreement_terms' ) );
    if ( $raw === '' ) $raw = IVY_ESIGN_AGREEMENT_TERMS_PLACEHOLDER;
    $out = '';
    foreach ( preg_split( "/\r?\n\s*\r?\n/", $raw ) as $p ) {
        $p = trim( $p );
        if ( $p === '' ) continue;
        $cls = str_starts_with( $p, '[' ) ? ' class="ag-placeholder"' : '';
        $out .= '<p' . $cls . '>' . nl2br( esc_html( $p ) ) . '</p>';
    }
    return $out;
}

/**
 * The agreement document (quote + agreement + EFT form), ready to print.
 * Everything is HTML so it matches the quote sheet; the browser's
 * "Save as PDF" keeps the tags as real text, which BoldSign needs.
 */
function ivy_esign_agreement_document_html( int $quoteId ): string {
    $rec = tfqb_get_quote( $quoteId );
    if ( ! $rec ) return '<p>Quote not found.</p>';
    $a        = ivy_esign_agreement_get( $quoteId ) ?: [];
    $meta     = $rec['meta'];
    $quote    = $rec['quote'];
    $e        = static fn( $s ): string => esc_html( (string) $s );
    $money    = static fn( int $c ): string => esc_html( tfqb_money( $c ) );
    $business = (string) ( $meta['business_name'] ?? 'Customer' );
    $address  = array_filter( array_map( 'trim', preg_split( "/\r\n|\n|\r/", (string) ( $meta['address'] ?? '' ) ) ) );
    $hlId     = (string) ( $rec['inputs']['customer_id'] ?? '' );
    $agNo     = ivy_esign_agreement_number( $rec );
    $quoteNo  = (string) ( $meta['quote_no'] ?? '' );
    $accepted = ! empty( $a['accepted_at'] ) ? date( 'F j, Y', strtotime( $a['accepted_at'] ) ) : date( 'F j, Y' );
    $totals   = ivy_esign_agreement_totals( $quote );
    $services = ivy_esign_agreement_services( $quoteId );
    $isSaas   = ! empty( $quote['is_saas'] );

    // Page 1: the quote, retitled. No cover message, no "valid until".
    $sheetMeta            = $meta;
    $sheetMeta['message'] = '';
    $sheet = tfqb_render_quote_html( $sheetMeta, $quote, 'active', [
        'doc_title' => ! empty( $quote['is_addon'] ) ? 'Add-on Purchase Agreement' : 'Purchase Agreement',
        'subline'   => $agNo . ' · from quote ' . $quoteNo . ' · ' . $accepted,
    ] );

    ob_start();
    echo $sheet; // phpcs:ignore -- escaped inside
    ?>
<div class="ag-page">
  <div class="ag-head">
    <div class="ag-title">Purchase Agreement</div>
    <div class="ag-sub"><?php echo $e( $agNo ); ?> &middot; <?php echo $e( $accepted ); ?></div>
  </div>

  <table class="ag-parties"><tr>
    <td>
      <div class="ag-label">Seller</div>
      <div class="ag-strong">Ivy Computer, Inc. (Trash Flow)</div>
      <div>2933 Waterbury-Stowe Rd.</div>
      <div>Waterbury Center, VT 05677</div>
    </td>
    <td>
      <div class="ag-label">Customer</div>
      <div class="ag-strong"><?php echo $e( $business ); ?></div>
      <?php foreach ( $address as $line ) : ?><div><?php echo $e( $line ); ?></div><?php endforeach; ?>
      <?php if ( $hlId !== '' ) : ?><div class="ag-muted">Customer # <?php echo $e( $hlId ); ?></div><?php endif; ?>
    </td>
  </tr></table>

  <table class="ag-totals"><tr>
    <?php if ( ! $isSaas && $totals['once'] > 0 ) : ?>
    <td><div class="ag-label">Due at purchase</div><div class="ag-big"><?php echo $money( $totals['once'] ); ?></div>
      <?php if ( $totals['tax'] > 0 ) : ?><div class="ag-muted">+ <?php echo $money( $totals['tax'] ); ?> estimated sales tax</div><?php endif; ?></td>
    <?php endif; ?>
    <?php if ( $totals['monthly'] > 0 ) : ?>
    <td><div class="ag-label">Monthly, ongoing</div><div class="ag-big"><?php echo $money( $totals['monthly'] ); ?></div></td>
    <?php endif; ?>
  </tr></table>
  <p class="ag-muted">The products, services and prices are as listed on page 1, from quote <?php echo $e( $quoteNo ); ?>.</p>

  <div class="ag-terms">
    <h3>Terms</h3>
    <?php echo ivy_esign_agreement_terms_html(); // phpcs:ignore -- escaped inside ?>
  </div>

  <?php echo ivy_esign_signature_block( 'Accepted and agreed by ' . $business, 'agr' ); // phpcs:ignore -- escaped inside ?>
</div>

<div class="ag-page">
  <div class="ag-eft-banner"><img src="<?php echo esc_url( IVY_ESIGN_URL . 'assets/eft-header.jpg' ); ?>" alt="Trash Flow"></div>
  <div class="ag-title ag-center">Authorization to pay by Electronic Funds Transfer</div>

  <table class="ag-kv">
    <tr><th>Business</th><td><?php echo $e( $business ); ?></td></tr>
    <tr><th>Address</th><td><?php echo $e( implode( ', ', $address ) ); ?></td></tr>
    <?php if ( $hlId !== '' ) : ?><tr><th>Customer #</th><td><?php echo $e( $hlId ); ?></td></tr><?php endif; ?>
    <tr><th>Pays for</th><td><?php echo $e( implode( ' · ', $services ) ); ?></td></tr>
  </table>

  <div class="ag-row"><?php echo ivy_esign_tag_box( 'Email address for receiving receipts', 'text', 'eft_receipt_email', 360, true, 'Email' ); // phpcs:ignore ?></div>

  <div class="ag-pay-note">Fill in <strong>one</strong> payment method: a bank account <strong>or</strong> a credit/debit card. Leave the other side blank.</div>
  <table class="ag-pay"><tr>
    <td>
      <div class="ag-pay-h">Bank account (EFT)</div>
      <?php
      echo ivy_esign_tag_box( 'Bank name', 'text', 'eft_bank_name', 290, false, 'Bank name' );
      echo ivy_esign_tag_box( 'Routing number (9 digits)', 'text', 'eft_routing', 290, false, 'Routing' );
      echo ivy_esign_tag_box( 'Account number', 'text', 'eft_account', 290, false, 'Account' );
      echo ivy_esign_tag_box( 'Account type: checking or savings', 'text', 'eft_account_type', 290, false, 'Checking/savings' );
      // phpcs:ignore
      ?>
    </td>
    <td class="ag-or">OR</td>
    <td>
      <div class="ag-pay-h">Credit/debit card</div>
      <?php
      echo ivy_esign_tag_box( 'Card number', 'text', 'cc_number', 290, false, 'Card number' );
      echo '<div class="ag-row">' . ivy_esign_tag_box( 'Expires (MM/YY)', 'text', 'cc_exp', 120, false ) . ivy_esign_tag_box( 'Name on card', 'text', 'cc_name', 160, false, 'Name' ) . '</div>';
      echo ivy_esign_tag_box( 'Card billing address', 'text', 'cc_address', 290, false, 'Street' );
      echo ivy_esign_tag_box( 'City', 'text', 'cc_city', 290, false, 'City' );
      echo '<div class="ag-row">' . ivy_esign_tag_box( 'State', 'text', 'cc_st', 130, false ) . ivy_esign_tag_box( 'ZIP', 'text', 'cc_zip', 150, false ) . '</div>';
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
    <?php
    return (string) ob_get_clean();
}

/** Full print page with the admin's instructions on top (hidden when printing). */
function ivy_esign_agreement_page_html( int $quoteId ): string {
    $rec      = tfqb_get_quote( $quoteId );
    $a        = ivy_esign_agreement_get( $quoteId ) ?: [];
    $business = (string) ( $rec['meta']['business_name'] ?? 'Customer' );
    $title    = trim( $business . ' - Trash Flow Purchase Agreement ' . ivy_esign_agreement_number( $rec ) );
    $css      = add_query_arg( 'ver', TFQB_VERSION, TFQB_URL . 'assets/quote-sheet.css' );
    $signer   = trim( ( $a['signer_name'] ?? '' ) . ( ! empty( $a['signer_email'] ) ? ' <' . $a['signer_email'] . '>' : '' ) );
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
  .ag-toolbar button { font: inherit; font-weight: 600; padding: 8px 16px; border: 0; border-radius: 6px; background: #82a71a; color: #fff; cursor: pointer; }
  .ag-toolbar label { margin-left: 14px; font-size: 13px; color: #6b7280; }
  .ag-toolbar .ag-who { margin: 0 0 6px; }
  .ag-wrap { max-width: 816px; margin: 0 auto 30px; }
  .ag-wrap .tfqb-sheet.tq { margin: 0; }

  .ag-page { background: #fff; padding: .45in .55in .4in; margin-top: 16px; font: 13px/1.45 "TQ Inter", "Segoe UI", Arial, sans-serif; color: #111827; position: relative; }
  .ag-head { border-bottom: 3px solid #82a71a; padding-bottom: 8px; margin-bottom: 16px; }
  .ag-title { font-family: "TQ Outfit", "Segoe UI", Arial, sans-serif; font-weight: 600; font-size: 22px; line-height: 1.2; }
  .ag-center { text-align: center; margin: 8px 0 14px; font-size: 19px; }
  .ag-sub, .ag-muted { color: #6b7280; font-size: 12px; }
  .ag-label { font-size: 10px; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; font-weight: 600; margin-bottom: 2px; }
  .ag-strong { font-weight: 600; }
  .ag-big { font-family: "TQ Outfit", "Segoe UI", Arial, sans-serif; font-size: 20px; font-weight: 600; }
  .ag-parties, .ag-totals, .ag-pay, .ag-kv { width: 100%; border-collapse: collapse; }
  .ag-parties td { width: 50%; vertical-align: top; padding: 0 0 14px; }
  .ag-totals td { vertical-align: top; padding: 10px 12px; background: #f6f8ef; border: 1px solid #e5ead6; }
  .ag-terms h3 { font-size: 12px; letter-spacing: .05em; text-transform: uppercase; margin: 18px 0 6px; }
  .ag-terms p { margin: 0 0 8px; text-align: justify; }
  .ag-placeholder { background: #fff7d6; border: 1px dashed #d6b648; padding: 8px 10px; }
  .ag-sign { margin-top: 18px; page-break-inside: avoid; break-inside: avoid; }
  .ag-sign-h { font-weight: 600; margin-bottom: 4px; }
  .ag-row { display: flex; gap: 22px; flex-wrap: nowrap; align-items: flex-start; }
  .ag-pay .ag-row { gap: 10px; }
  .ag-field { margin: 10px 0 0; flex: 0 0 auto; }
  .ag-line { position: relative; border-bottom: 1px solid #374151; }
  .ag-cap { font-size: 10.5px; color: #4b5563; margin-top: 2px; }
  /* The BoldSign tag: real text, but white. Courier so its width is predictable. */
  .ag-tag { position: absolute; left: 2px; bottom: 3px; font-family: "Courier New", Courier, monospace; line-height: 1; white-space: pre; color: #fff; }
  body.ag-show-tags .ag-tag { color: #dc2626; }
  .ag-kv th { text-align: left; width: 110px; padding: 3px 0; font-size: 12px; color: #374151; vertical-align: top; }
  .ag-kv td { padding: 3px 0; }
  .ag-eft-banner img { width: 100%; display: block; margin-bottom: 4px; }
  .ag-pay-note { margin: 16px 0 4px; padding: 6px 10px; background: #f6f8ef; border-left: 3px solid #82a71a; }
  .ag-pay td { vertical-align: top; padding: 6px 0; }
  .ag-pay .ag-or { width: 50px; text-align: center; vertical-align: middle; color: #82a71a; font-weight: 700; font-size: 16px; }
  .ag-pay-h { font-weight: 700; font-size: 12px; letter-spacing: .04em; text-transform: uppercase; margin-top: 6px; }
  .ag-foot { margin-top: 26px; text-align: center; font-size: 10.5px; color: #6b7280; }

  @page { size: letter; margin: .45in 0 .4in; }
  @page :first { margin-top: 0; }
  @media print {
    html, body { background: #fff; }
    .ag-toolbar { display: none; }
    .ag-wrap { max-width: none; margin: 0; }
    .ag-wrap .tfqb-sheet.tq .tq-page { padding: .4in .55in 0; }
    .ag-page { margin: 0; padding: 0 .55in; page-break-before: always; break-before: page; }
    body.ag-show-tags .ag-tag { color: #fff; }
  }
</style>
</head>
<body>
  <div class="ag-toolbar">
    <?php if ( $signer !== '' ) : ?><p class="ag-who"><strong>Send to:</strong> <?php echo esc_html( $signer ); ?><?php echo ! empty( $a['signer_title'] ) ? ' &middot; ' . esc_html( $a['signer_title'] ) : ''; ?></p><?php endif; ?>
    <?php if ( ! empty( $a['note'] ) ) : ?><p class="ag-who"><strong>Note from sales:</strong> <?php echo esc_html( $a['note'] ); ?></p><?php endif; ?>
    <strong>To send this in BoldSign:</strong>
    <ol>
      <li>Click <strong>Save as PDF</strong>. In the print window choose <strong>Save as PDF</strong>, and turn on <strong>Background graphics</strong> under More settings.</li>
      <li>In BoldSign: <strong>Create New → Create New Document</strong>, upload the PDF, add the signer above, then <strong>Next</strong>.</li>
      <li>On <strong>Configure Fields</strong>, BoldSign says it found text tags. Click <strong>Convert</strong>, look the boxes over, then <strong>Send</strong>.</li>
      <li>Back in IvyWeb, mark it <strong>Sent</strong> on the Agreements screen.</li>
    </ol>
    <button type="button" onclick="window.print()">Save as PDF</button>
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

add_action( 'admin_post_ivy_esign_agreement_pdf', function () {
    $id = (int) ( $_GET['quote'] ?? 0 );
    check_admin_referer( 'ivy_esign_agreement_pdf_' . $id );
    if ( ! ivy_esign_agreement_can_view( $id ) || ! ivy_esign_agreement_get( $id ) ) wp_die( 'Agreement not found.', 404 );
    nocache_headers();
    echo ivy_esign_agreement_page_html( $id ); // phpcs:ignore -- escaped inside
    exit;
} );

/** Optional heads-up email to the admin team when a quote is accepted. */
function ivy_esign_agreement_notify( int $quoteId ): void {
    $to = (string) ivy_esign_setting( 'agreement_notify' );
    if ( ! is_email( $to ) ) return;
    $rec = tfqb_get_quote( $quoteId );
    $a   = ivy_esign_agreement_get( $quoteId );
    if ( ! $rec || ! $a ) return;
    $by  = ivy_esign_user_label( (int) $a['accepted_by'] );
    $biz = (string) ( $rec['meta']['business_name'] ?? 'Customer' );
    wp_mail(
        $to,
        'Agreement ready to send: ' . $biz,
        $by . ' marked quote ' . ( $rec['meta']['quote_no'] ?? '' ) . " as accepted.\n\n"
        . 'Send to: ' . $a['signer_name'] . ' <' . $a['signer_email'] . ">\n"
        . ( $a['note'] !== '' ? 'Note: ' . $a['note'] . "\n" : '' )
        . "\nOpen the Agreements list: " . ivy_esign_agreements_url() . "\n"
    );
}
