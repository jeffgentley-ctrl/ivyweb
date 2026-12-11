<?php
/**
 * EFT authorization: builds the PDF and the matching BoldSign form fields in
 * one pass, so the fields always line up with what's printed.
 *
 * Layout (Letter, points, top-left origin — same coordinates BoldSign uses):
 *   Customer details from Hold List, email for receipts
 *   Payment Method 1 (required) — services it pays for, EFT or card, details
 *   [ ] Add another payment method  → reveals Payment Method 2, and so on
 *   Agreement, signature, title, print name, date
 *
 * Signing-page behaviour (BoldSign conditional logic):
 *   - Choosing "Bank account" / "Credit/Debit card" shows only that side's fields.
 *   - Extra payment methods stay hidden until the box above them is ticked.
 *   - Each service has one checkbox per payment method; a BoldSign checkbox
 *     group requires exactly one of them ticked, so every service is paid by
 *     exactly one method. Method 1 starts with every service ticked.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_ESIGN_EFT_TITLE = 'Authorization to pay by Electronic Funds Transfer';

/** UTF-8 → FPDF's Windows-1252. */
function ivy_esign_pdf_text( string $s ): string {
    $s = str_replace( [ '—', '–' ], [ '-', '-' ], $s );
    $out = @iconv( 'UTF-8', 'windows-1252//TRANSLIT', $s );
    return $out === false ? preg_replace( '/[^\x20-\x7E]/', '?', $s ) : $out;
}

/**
 * Build the document.
 *
 * $d keys: business, address, hl_id, contact_name, contact_title, receipt_email,
 *          services (list of labels), methods (total payment-method blocks, 1–4),
 *          enforce (bool: exactly-one rule per service)
 *
 * @return array{pdf:string, fields:array, groups:array}
 */
function ivy_esign_eft_build( array $d ): array {
    if ( ! class_exists( 'FPDF' ) ) {
        if ( ! defined( 'FPDF_FONTPATH' ) ) define( 'FPDF_FONTPATH', IVY_ESIGN_DIR . 'vendor/fpdf/font/' );
        require_once IVY_ESIGN_DIR . 'vendor/fpdf/fpdf.php';
    }
    $L = 40; $R = 572; $W = $R - $L; $BOTTOM = 742;
    $services = array_values( array_filter( array_map( 'trim', (array) ( $d['services'] ?? [] ) ) ) );
    if ( ! $services ) $services = [ 'All monthly services' ];
    $methods = max( 1, min( 4, (int) ( $d['methods'] ?? 3 ) ) );
    $enforce = ! empty( $d['enforce'] ) && $methods > 1;
    $t       = 'ivy_esign_pdf_text';

    $pdf = new FPDF( 'P', 'pt', 'Letter' );
    $pdf->SetAutoPageBreak( false );
    $pdf->SetCreator( 'IvyWeb E-Sign' );
    $pdf->SetTitle( $t( IVY_ESIGN_EFT_TITLE ) );
    $page   = 0;
    $fields = [];
    $groups = [];
    $green  = [ 130, 167, 26 ];

    $field = function ( array $f ) use ( &$fields, &$page ) {
        $f['pageNumber'] = $page;
        $f['name']       = $f['name'] ?? $f['id'];
        foreach ( [ 'x', 'y', 'width', 'height' ] as $k ) $f['bounds'][ $k ] = round( $f['bounds'][ $k ], 2 );
        $fields[ $f['id'] ] = $f;
    };
    $box = function ( float $x, float $y, float $w, float $h ) use ( $pdf ) {
        $pdf->SetDrawColor( 170, 170, 170 );
        $pdf->SetLineWidth( .6 );
        $pdf->Rect( $x, $y, $w, $h );
    };
    $label = function ( float $x, float $y, string $s, float $size = 7.5, string $style = '', array $rgb = [ 90, 90, 90 ] ) use ( $pdf, $t ) {
        $pdf->SetFont( 'Helvetica', $style, $size );
        $pdf->SetTextColor( ...$rgb );
        $pdf->Text( $x, $y, $t( $s ) );
    };
    $fit = function ( string $s, float $maxW, float $size ) use ( $pdf, $t ) {
        $pdf->SetFont( 'Helvetica', '', $size );
        $s = $t( $s );
        while ( strlen( $s ) > 1 && $pdf->GetStringWidth( $s ) > $maxW ) $s = substr( $s, 0, -2 ) . chr( 133 );
        return $s;
    };
    $textbox = function ( string $id, float $x, float $y, float $w, string $caption, array $extra = [] ) use ( $box, $label, $field ) {
        $label( $x, $y, $caption );
        $box( $x, $y + 3, $w, 17 );
        $field( array_merge( [
            'id' => $id, 'fieldType' => 'TextBox', 'isRequired' => true, 'fontSize' => 9,
            'bounds' => [ 'x' => $x + 1, 'y' => $y + 4, 'width' => $w - 2, 'height' => 15 ],
        ], $extra ) );
    };
    $tick = function ( string $id, string $type, float $x, float $y, string $caption, array $extra = [] ) use ( $box, $label, $field ) {
        $box( $x, $y, 10, 10 );
        $label( $x + 14, $y + 8, $caption, 8.5, '', [ 30, 30, 30 ] );
        $field( array_merge( [
            'id' => $id, 'fieldType' => $type, 'isRequired' => false, 'value' => 'off',
            'bounds' => [ 'x' => $x, 'y' => $y, 'width' => 10, 'height' => 10 ],
        ], $extra ) );
    };
    $footer = function () use ( $pdf, $t ) {
        $pdf->SetFont( 'Helvetica', '', 7.5 );
        $pdf->SetTextColor( 90, 90, 90 );
        $pdf->SetXY( 40, 760 );
        $pdf->Cell( 532, 10, $t( '2933 Waterbury-Stowe Rd. • Waterbury Center, VT 05677-7030 • 1-800-708-8642' ), 0, 2, 'C' );
        $pdf->Cell( 532, 10, 'www.TrashFlow.com', 0, 0, 'C' );
    };
    $newPage = function ( bool $first = false ) use ( $pdf, &$page, $footer, $t, $d, $L, $W ) {
        if ( $page > 0 ) $footer();
        $pdf->AddPage();
        $page++;
        if ( $first ) {
            $pdf->Image( IVY_ESIGN_DIR . 'assets/eft-header.jpg', $L, 24, $W );
            return 132;
        }
        $pdf->SetFont( 'Helvetica', 'B', 9 );
        $pdf->SetTextColor( 60, 60, 60 );
        $pdf->Text( $L, 40, $t( IVY_ESIGN_EFT_TITLE . ' — ' . ( $d['business'] ?: 'Customer' ) . ' (continued)' ) );
        return 58;
    };

    // ── Page 1: title + customer ─────────────────────────────────────────
    $y = $newPage( true );
    $pdf->SetFont( 'Helvetica', 'B', 15 );
    $pdf->SetTextColor( 20, 20, 20 );
    $pdf->SetXY( $L, $y );
    $pdf->Cell( $W, 18, $t( IVY_ESIGN_EFT_TITLE ), 0, 1, 'C' );
    $y += 34;

    $rows = [ [ 'Business', (string) ( $d['business'] ?? '' ) ] ];
    $rows[] = [ 'Address', (string) ( $d['address'] ?? '' ) ];
    if ( ! empty( $d['hl_id'] ) ) $rows[] = [ 'Customer #', (string) $d['hl_id'] ];
    foreach ( $rows as [ $k, $v ] ) {
        $label( $L, $y + 9, $k . ':', 9, 'B', [ 20, 20, 20 ] );
        $lines = array_slice( preg_split( '/\r?\n/', trim( $v ) ) ?: [ '' ], 0, 3 );
        foreach ( $lines as $i => $line ) {
            $pdf->SetFont( 'Helvetica', '', 10 );
            $pdf->SetTextColor( 20, 20, 20 );
            $pdf->Text( $L + 70, $y + 9 + $i * 12, $fit( $line, $W - 70, 10 ) );
        }
        $y += 12 * max( 1, count( $lines ) ) + 4;
    }
    $y += 6;
    $textbox( 'receipt_email', $L, $y + 8, 300, 'Email address (for receiving receipts)', [
        'value' => (string) ( $d['receipt_email'] ?? '' ),
        'validationType' => 'CustomRegex',
        'validationCustomRegex' => '^[^@\s]+@[^@\s]+\.[^@\s]+$',
        'validationCustomRegexMessage' => 'Enter a valid email address',
    ] );
    $y += 40;

    // ── Payment method blocks ────────────────────────────────────────────
    $svcRows   = (int) ceil( count( $services ) / 3 );
    $blockH    = 20 + 18 + $svcRows * 15 + 24 + 22 + 5 * 30 + 6;
    $revealIds = []; // block number => ids shown when "add another" above it is ticked

    $renderBlock = function ( int $m ) use ( &$y, &$revealIds, &$fields, $newPage, $pdf, $label, $tick, $textbox, $fit, $t, $services, $svcRows, $blockH, $methods, $enforce, $green, $L, $R, $W, $BOTTOM ) {
        if ( $y + $blockH > $BOTTOM ) $y = $newPage();
        $revealIds[ $m ] = [];
        $top = $y;

        // Header band
        $pdf->SetFillColor( 241, 245, 233 );
        $pdf->SetDrawColor( 170, 170, 170 );
        $pdf->Rect( $L, $top, $W, 20, 'DF' );
        $label( $L + 8, $top + 13.5, 'PAYMENT METHOD ' . $m, 10, 'B', [ 20, 20, 20 ] );
        $note = $m === 1 ? '(required)' : '(optional — only if added above)';
        $pdf->SetFont( 'Helvetica', 'I', 8 );
        $label( $R - 8 - $pdf->GetStringWidth( $t( $note ) ), $top + 13.5, $note, 8, 'I', [ 90, 90, 90 ] );
        $y = $top + 20;

        // Services
        if ( $methods === 1 ) {
            $label( $L + 8, $y + 13, 'This payment method pays for:', 8, 'B', [ 40, 40, 40 ] );
            $pdf->SetFont( 'Helvetica', '', 8.5 );
            $pdf->SetTextColor( 30, 30, 30 );
            $pdf->SetXY( $L + 8, $y + 17 );
            $pdf->MultiCell( $W - 16, 11, $t( implode( '   •   ', $services ) ) );
            $y = max( $y + 20 + $svcRows * 15 + 8, $pdf->GetY() + 8 );
        } else {
            $label( $L + 8, $y + 13, $m === 1
                ? 'Use this payment method for (untick any service you want to pay a different way):'
                : 'Use this payment method for:', 8, 'B', [ 40, 40, 40 ] );
            $y += 20;
            foreach ( $services as $k => $svc ) {
                $cx  = $L + 10 + ( $k % 3 ) * 172;
                $cy  = $y + intdiv( $k, 3 ) * 15;
                $id  = "pm{$m}_svc{$k}";
                $ext = [ 'value' => $m === 1 ? 'on' : 'off' ];
                if ( $enforce ) $ext['groupName'] = "service_{$k}";
                $tick( $id, 'CheckBox', $cx, $cy, $fit( $svc, 150, 8.5 ), $ext );
                if ( $m > 1 ) $revealIds[ $m ][] = $id;
            }
            $y += $svcRows * 15 + 8;
        }

        // Pay by
        $label( $L + 8, $y + 9, 'Pay by:', 8.5, 'B', [ 40, 40, 40 ] );
        $bankIds = $cardIds = [];
        $tick( "pm{$m}_eft", 'RadioButton', $L + 52, $y + 1, 'Bank account (EFT)', [ 'groupName' => "pm{$m}_type", 'isRequired' => true ] );
        $tick( "pm{$m}_card", 'RadioButton', $L + 190, $y + 1, 'Credit/Debit card', [ 'groupName' => "pm{$m}_type", 'isRequired' => true ] );
        if ( $m > 1 ) array_push( $revealIds[ $m ], "pm{$m}_eft", "pm{$m}_card" );
        $y += 22;

        // Column headings
        $colW = 240; $bx = $L + 8; $cx = $R - 8 - $colW;
        $label( $bx, $y + 9, 'BANK ACCOUNT (EFT)', 8.5, 'B', [ 20, 20, 20 ] );
        $label( $cx, $y + 9, 'CREDIT/DEBIT CARD', 8.5, 'B', [ 20, 20, 20 ] );
        $label( $L + $W / 2 - 7, $y + 10, 'OR', 11, 'B', $green );
        $y += 14;

        // Bank side
        $textbox( "pm{$m}_bank_name", $bx, $y + 8, $colW, 'Bank name' );                       $bankIds[] = "pm{$m}_bank_name";
        $textbox( "pm{$m}_bank_phone", $bx, $y + 38, $colW, 'Bank phone', [ 'isRequired' => false ] ); $bankIds[] = "pm{$m}_bank_phone";
        $textbox( "pm{$m}_routing", $bx, $y + 68, $colW, 'Routing #', [ 'validationType' => 'NumbersOnly', 'characterLimit' => 9 ] ); $bankIds[] = "pm{$m}_routing";
        $textbox( "pm{$m}_account", $bx, $y + 98, $colW, 'Account #', [ 'validationType' => 'NumbersOnly', 'characterLimit' => 17 ] ); $bankIds[] = "pm{$m}_account";
        $label( $bx, $y + 137, 'Account type:', 8, 'B', [ 40, 40, 40 ] );
        $tick( "pm{$m}_checking", 'RadioButton', $bx + 62, $y + 129, 'Checking', [ 'groupName' => "pm{$m}_acct", 'isRequired' => true ] ); $bankIds[] = "pm{$m}_checking";
        $tick( "pm{$m}_savings", 'RadioButton', $bx + 132, $y + 129, 'Savings', [ 'groupName' => "pm{$m}_acct", 'isRequired' => true ] );  $bankIds[] = "pm{$m}_savings";

        // Card side
        $textbox( "pm{$m}_cc_number", $cx, $y + 8, $colW, 'Card number', [ 'validationType' => 'NumbersOnly', 'characterLimit' => 19 ] ); $cardIds[] = "pm{$m}_cc_number";
        $textbox( "pm{$m}_cc_exp", $cx, $y + 38, 70, 'Expiration (MM/YY)', [ 'characterLimit' => 5,
            'validationType' => 'CustomRegex', 'validationCustomRegex' => '^(0[1-9]|1[0-2])\/?\d{2}$', 'validationCustomRegexMessage' => 'Use MM/YY' ] ); $cardIds[] = "pm{$m}_cc_exp";
        $textbox( "pm{$m}_cc_name", $cx + 80, $y + 38, $colW - 80, 'Name on card' );          $cardIds[] = "pm{$m}_cc_name";
        $textbox( "pm{$m}_cc_addr", $cx, $y + 68, $colW, 'Billing address' );                $cardIds[] = "pm{$m}_cc_addr";
        $textbox( "pm{$m}_cc_city", $cx, $y + 98, 120, 'City' );                             $cardIds[] = "pm{$m}_cc_city";
        $textbox( "pm{$m}_cc_state", $cx + 128, $y + 98, 40, 'State', [ 'characterLimit' => 2 ] ); $cardIds[] = "pm{$m}_cc_state";
        $textbox( "pm{$m}_cc_zip", $cx + 176, $y + 98, $colW - 176, 'ZIP', [ 'validationType' => 'NumbersOnly', 'characterLimit' => 5 ] ); $cardIds[] = "pm{$m}_cc_zip";
        $y += 5 * 30 + 6;

        // Frame around the block
        $pdf->SetDrawColor( 170, 170, 170 );
        $pdf->Rect( $L, $top, $W, $y - $top );

        // EFT / card radios reveal their side's fields
        $fields[ "pm{$m}_eft" ]['conditionalRules']  = array_map( fn( $id ) => [ 'fieldId' => $id, 'isChecked' => true ], $bankIds );
        $fields[ "pm{$m}_card" ]['conditionalRules'] = array_map( fn( $id ) => [ 'fieldId' => $id, 'isChecked' => true ], $cardIds );

    };
    $renderMore = function ( int $m, string $where ) use ( &$y, &$revealIds, $tick, $L ) {
        $y += 8;
        $tick( "pm{$m}_more", 'CheckBox', $L + 4, $y, 'Add another payment method (Payment Method ' . ( $m + 1 ) . ' ' . $where . ')' );
        if ( $m > 1 ) $revealIds[ $m ][] = "pm{$m}_more";
        $y += 18;
    };

    // ── Method 1, agreement + signature on page 1, extra methods after ──
    $renderBlock( 1 );
    if ( $methods > 1 ) {
        $renderMore( 1, 'is on the next page' );
    }

    // ── Agreement + signature ────────────────────────────────────────────
    if ( $y + 165 > $BOTTOM ) $y = $newPage();
    $y += 6;
    $label( $L, $y + 10, 'Agreement:', 11, 'B', [ 20, 20, 20 ] );
    $y += 16;
    $pdf->SetFont( 'Helvetica', '', 9 );
    $pdf->SetTextColor( 20, 20, 20 );
    $pdf->SetXY( $L, $y );
    $pdf->MultiCell( $W, 11.5, $t(
        'By your signature below, you attest that you are authorized to grant permission for the electronic withdrawal '
        . ( $methods > 1
            ? 'of funds from the bank account(s) or credit/debit card(s) given in this authorization, including any additional '
              . 'payment methods on the following page(s), as needed for payment of future invoices or monthly services on your '
              . 'behalf, for the services selected under each payment method.'
            : 'of funds from the above-referenced bank account or credit/debit card as needed for payment of future invoices '
              . 'or monthly services on your behalf.' )
    ) );
    $y = $pdf->GetY() + 14;

    $label( $L, $y + 8, 'BY:', 9, 'B', [ 20, 20, 20 ] );
    $sigY = $y + 14;
    $field( [ 'id' => 'signature', 'fieldType' => 'Signature', 'isRequired' => true,
        'bounds' => [ 'x' => $L, 'y' => $sigY, 'width' => 230, 'height' => 34 ] ] );
    $pdf->SetDrawColor( 60, 60, 60 );
    $pdf->Line( $L, $sigY + 36, $L + 230, $sigY + 36 );
    $label( $L, $sigY + 46, 'Signature of Authorized Representative', 8 );
    $field( [ 'id' => 'signer_title', 'fieldType' => 'TextBox', 'isRequired' => true, 'fontSize' => 10,
        'value' => (string) ( $d['contact_title'] ?? '' ),
        'bounds' => [ 'x' => $L + 270, 'y' => $sigY + 16, 'width' => 200, 'height' => 18 ] ] );
    $pdf->Line( $L + 270, $sigY + 36, $L + 470, $sigY + 36 );
    $label( $L + 270, $sigY + 46, 'Title', 8 );

    $y2 = $sigY + 60;
    $field( [ 'id' => 'print_name', 'fieldType' => 'TextBox', 'isRequired' => true, 'fontSize' => 10,
        'value' => (string) ( $d['contact_name'] ?? '' ),
        'bounds' => [ 'x' => $L, 'y' => $y2 + 6, 'width' => 230, 'height' => 18 ] ] );
    $pdf->Line( $L, $y2 + 26, $L + 230, $y2 + 26 );
    $label( $L, $y2 + 36, 'Print Name', 8 );
    $field( [ 'id' => 'date_signed', 'fieldType' => 'DateSigned', 'isRequired' => true, 'fontSize' => 10,
        'bounds' => [ 'x' => $L + 270, 'y' => $y2 + 6, 'width' => 120, 'height' => 18 ] ] );
    $pdf->Line( $L + 270, $y2 + 26, $L + 470, $y2 + 26 );
    $label( $L + 270, $y2 + 36, 'Date', 8 );
    $y = $y2 + 44;

    // ── Additional payment methods ──────────────────────────────────────
    if ( $methods > 1 ) {
        $y = $newPage();
        $pdf->SetFont( 'Helvetica', 'B', 12 );
        $pdf->SetTextColor( 20, 20, 20 );
        $pdf->Text( $L, $y + 6, $t( 'Additional payment methods' ) );
        $label( $L, $y + 20, 'Only complete these if you ticked "Add another payment method". Each service must be selected under exactly one payment method.', 8 );
        $y += 32;
        for ( $m = 2; $m <= $methods; $m++ ) {
            $renderBlock( $m );
            if ( $m < $methods ) {
                $renderMore( $m, $y + 26 + $blockH > $BOTTOM ? 'is on the next page' : 'is below' );
            }
        }
        // "Add another" reveals the next block's top-level fields.
        for ( $m = 1; $m < $methods; $m++ ) {
            $fields[ "pm{$m}_more" ]['conditionalRules'] = array_map( fn( $id ) => [ 'fieldId' => $id, 'isChecked' => true ], $revealIds[ $m + 1 ] );
        }
    }

    $footer();

    if ( $enforce ) {
        foreach ( $services as $k => $_ ) {
            $groups[] = [ 'groupNames' => [ "service_{$k}" ], 'groupValidation' => 'Absolute', 'minimumCount' => 1, 'maximumCount' => 1 ];
        }
    }

    return [ 'pdf' => $pdf->Output( 'S' ), 'fields' => array_values( $fields ), 'groups' => $groups ];
}

/**
 * Send a built EFT document to BoldSign.
 *
 * @return array{ok:bool, documentId?:string, error?:string}
 */
function ivy_esign_send_built( string $title, string $message, string $signerName, string $signerEmail, array $built, array $cc = [] ): array {
    $payload = array_merge( ivy_esign_send_options_json(), [
        'title'          => $title,
        'message'        => $message,
        'hideDocumentId' => true,
        'files'          => [ 'data:application/pdf;base64,' . base64_encode( $built['pdf'] ) ],
        'signers'        => [ [
            'name'         => $signerName,
            'emailAddress' => $signerEmail,
            'signerType'   => 'Signer',
            'locale'       => 'EN',
            'formFields'   => $built['fields'],
        ] ],
    ] );
    if ( ! empty( $built['groups'] ) ) $payload['formGroups'] = $built['groups'];
    $ccJson = ivy_esign_cc_json( $cc );
    if ( $ccJson ) $payload['cc'] = $ccJson;

    $res = ivy_esign_request( 'POST', '/v1/document/send', null, $payload );
    if ( ! $res['ok'] ) return $res;
    $docId = is_array( $res['raw'] ) ? (string) ( $res['raw']['documentId'] ?? '' ) : '';
    return $docId !== '' ? [ 'ok' => true, 'documentId' => $docId ] : [ 'ok' => false, 'error' => 'BoldSign did not return a document ID.' ];
}
