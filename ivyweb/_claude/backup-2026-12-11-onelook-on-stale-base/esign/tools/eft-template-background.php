<?php
/**
 * Builds the BoldSign "EFT Authorization" template files (run once, from the command line):
 *
 *   php eft-template-background.php <output folder>
 *
 * Writes:
 *   EFT Authorization template background.pdf   upload this when creating the BoldSign template
 *   EFT Authorization template guide.pdf        the same page with every field zone outlined + named (keep open while building)
 *   EFT Authorization template setup.md         every field, its settings and show/hide rule
 *
 * Every position comes from ivy_eft_tpl_fields() below, so the three files always agree.
 * Units: points, top-left origin (Letter = 612 x 792).
 */
if ( PHP_SAPI !== 'cli' ) exit;

require_once __DIR__ . '/../vendor/fpdf/fpdf.php';

const IVY_TPL_L = 54;   // left margin
const IVY_TPL_W = 504;  // content width

/** One payment-method block. $n = 1..3, $y = top. Bank and card share the same space (only one is ever shown). */
function ivy_eft_tpl_method( int $n, float $y ): array {
    $L = IVY_TPL_L;
    $show = $n === 1 ? '' : "add_m{$n}";
    $f = [];
    $f[] = [ 'id' => "m{$n}_heading", 'type' => 'Label', 'x' => $L, 'y' => $y, 'w' => 200, 'h' => 14, 'text' => "PAYMENT METHOD {$n}", 'printed' => $n === 1, 'show_when' => $show ];
    $f[] = [ 'id' => "m{$n}_type_ach", 'group' => "m{$n}_type", 'type' => 'Radio', 'option' => 'ACH', 'x' => $L, 'y' => $y + 18, 'w' => 12, 'h' => 12, 'required' => true, 'show_when' => $show, 'note' => 'Radio group "m' . $n . '_type", option 1 of 2, value ACH' ];
    $f[] = [ 'id' => "m{$n}_type_ach_label", 'type' => 'Label', 'x' => $L + 16, 'y' => $y + 17, 'w' => 140, 'h' => 14, 'text' => 'Bank account (ACH)', 'printed' => $n === 1, 'show_when' => $show ];
    $f[] = [ 'id' => "m{$n}_type_card", 'group' => "m{$n}_type", 'type' => 'Radio', 'option' => 'Card', 'x' => $L + 170, 'y' => $y + 18, 'w' => 12, 'h' => 12, 'required' => true, 'show_when' => $show, 'note' => 'Radio group "m' . $n . '_type", option 2 of 2, value Card' ];
    $f[] = [ 'id' => "m{$n}_type_card_label", 'type' => 'Label', 'x' => $L + 186, 'y' => $y + 17, 'w' => 140, 'h' => 14, 'text' => 'Credit/debit card', 'printed' => $n === 1, 'show_when' => $show ];

    $r1 = $y + 40; $r2 = $y + 68; $h = 20;
    $ach = "m{$n}_type = ACH"; $card = "m{$n}_type = Card";
    $f[] = [ 'id' => "m{$n}_bank_name",    'type' => 'Textbox',  'x' => $L,       'y' => $r1, 'w' => 244, 'h' => $h, 'placeholder' => 'Bank name',                  'required' => true, 'show_when' => $ach ];
    $f[] = [ 'id' => "m{$n}_routing",      'type' => 'Textbox',  'x' => $L + 260, 'y' => $r1, 'w' => 244, 'h' => $h, 'placeholder' => 'Routing number (9 digits)', 'required' => true, 'show_when' => $ach, 'validation' => 'Numbers only, 9 characters' ];
    $f[] = [ 'id' => "m{$n}_account",      'type' => 'Textbox',  'x' => $L,       'y' => $r2, 'w' => 244, 'h' => $h, 'placeholder' => 'Account number',             'required' => true, 'show_when' => $ach, 'validation' => 'Numbers only' ];
    $f[] = [ 'id' => "m{$n}_account_type", 'type' => 'Dropdown', 'x' => $L + 260, 'y' => $r2, 'w' => 244, 'h' => $h, 'options' => 'Checking, Savings',          'required' => true, 'show_when' => $ach ];

    $f[] = [ 'id' => "m{$n}_card_number",  'type' => 'Textbox',  'x' => $L,       'y' => $r1, 'w' => 244, 'h' => $h, 'placeholder' => 'Card number',                'required' => true, 'show_when' => $card, 'validation' => 'Numbers only' ];
    $f[] = [ 'id' => "m{$n}_card_exp",     'type' => 'Textbox',  'x' => $L + 260, 'y' => $r1, 'w' => 80,  'h' => $h, 'placeholder' => 'MM/YY',                      'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_card_name",    'type' => 'Textbox',  'x' => $L + 350, 'y' => $r1, 'w' => 154, 'h' => $h, 'placeholder' => 'Name on card',               'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_card_street",  'type' => 'Textbox',  'x' => $L,       'y' => $r2, 'w' => 244, 'h' => $h, 'placeholder' => 'Card billing street',        'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_card_city",    'type' => 'Textbox',  'x' => $L + 260, 'y' => $r2, 'w' => 124, 'h' => $h, 'placeholder' => 'City',                       'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_card_state",   'type' => 'Textbox',  'x' => $L + 392, 'y' => $r2, 'w' => 40,  'h' => $h, 'placeholder' => 'ST',                         'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_card_zip",     'type' => 'Textbox',  'x' => $L + 440, 'y' => $r2, 'w' => 64,  'h' => $h, 'placeholder' => 'ZIP',                        'required' => true, 'show_when' => $card ];
    return $f;
}

/** Every field on the template, top to bottom. */
function ivy_eft_tpl_fields(): array {
    $L = IVY_TPL_L;
    $f = [];
    $f[] = [ 'id' => 'receipt_email', 'type' => 'Email', 'x' => $L + 170, 'y' => 176, 'w' => 334, 'h' => 20, 'placeholder' => 'you@company.com', 'required' => true, 'show_when' => '' ];
    $f = array_merge( $f, ivy_eft_tpl_method( 1, 212 ) );
    $f[] = [ 'id' => 'add_m2', 'type' => 'Checkbox', 'x' => $L, 'y' => 312, 'w' => 12, 'h' => 12, 'required' => false, 'show_when' => '', 'label_printed' => 'I want to pay for some services with a different payment method' ];
    $f = array_merge( $f, ivy_eft_tpl_method( 2, 334 ) );
    $f[] = [ 'id' => 'add_m3', 'type' => 'Checkbox', 'x' => $L, 'y' => 434, 'w' => 12, 'h' => 12, 'required' => false, 'show_when' => 'add_m2' ];
    $f[] = [ 'id' => 'add_m3_label', 'type' => 'Label', 'x' => $L + 16, 'y' => 433, 'w' => 300, 'h' => 14, 'text' => 'Add a third payment method', 'printed' => false, 'show_when' => 'add_m2' ];
    $f = array_merge( $f, ivy_eft_tpl_method( 3, 456 ) );
    $f[] = [ 'id' => 'agree', 'type' => 'Checkbox', 'x' => $L, 'y' => 616, 'w' => 12, 'h' => 12, 'required' => true, 'show_when' => '', 'label_printed' => 'I agree to purchase the software and services in the attached Purchase Agreement.' ];
    $f[] = [ 'id' => 'sig',       'type' => 'Signature',   'x' => $L,       'y' => 640, 'w' => 260, 'h' => 36, 'required' => true, 'show_when' => '' ];
    $f[] = [ 'id' => 'sig_date',  'type' => 'Date signed', 'x' => $L + 300, 'y' => 656, 'w' => 204, 'h' => 20, 'required' => true, 'show_when' => '' ];
    $f[] = [ 'id' => 'sig_name',  'type' => 'Name',        'x' => $L,       'y' => 698, 'w' => 260, 'h' => 20, 'required' => true, 'show_when' => '' ];
    $f[] = [ 'id' => 'sig_title', 'type' => 'Title',       'x' => $L + 300, 'y' => 698, 'w' => 204, 'h' => 20, 'required' => true, 'show_when' => '' ];
    return $f;
}

/** Printed text and lines (identical in background and guide). */
function ivy_eft_tpl_print_static( FPDF $pdf, string $header ): void {
    $L = IVY_TPL_L; $W = IVY_TPL_W;
    if ( is_readable( $header ) ) $pdf->Image( $header, 66, 24, 480 );
    $pdf->SetTextColor( 17, 24, 39 );
    $pdf->SetFont( 'Helvetica', 'B', 17 );
    $pdf->SetXY( $L, 118 ); $pdf->Cell( $W, 20, 'Payment Authorization', 0, 0, 'C' );
    $pdf->SetFont( 'Helvetica', '', 9.5 ); $pdf->SetTextColor( 55, 65, 81 );
    $pdf->SetXY( $L, 142 );
    $pdf->MultiCell( $W, 12, "Each payment method is a bank account (ACH) or a credit/debit card. To split services across methods, add another method below and enter its number next to each service on the previous page.", 0, 'C' );
    $pdf->SetTextColor( 17, 24, 39 ); $pdf->SetFont( 'Helvetica', '', 10 );
    $pdf->SetXY( $L, 180 ); $pdf->Cell( 165, 14, 'Email address for receipts' );
    $pdf->SetDrawColor( 55, 65, 81 ); $pdf->SetLineWidth( .6 );
    $pdf->Line( $L + 170, 197, $L + $W, 197 );
    $pdf->SetFont( 'Helvetica', 'B', 9 ); $pdf->SetTextColor( 75, 85, 99 );
    $pdf->SetXY( $L, 212 ); $pdf->Cell( 200, 14, 'PAYMENT METHOD 1' );
    $pdf->SetFont( 'Helvetica', '', 10 ); $pdf->SetTextColor( 17, 24, 39 );
    $pdf->SetXY( $L + 16, 229 ); $pdf->Cell( 140, 14, 'Bank account (ACH)' );
    $pdf->SetXY( $L + 186, 229 ); $pdf->Cell( 140, 14, 'Credit/debit card' );
    $pdf->SetXY( $L + 16, 311 ); $pdf->Cell( 480, 14, 'I want to pay for some services with a different payment method' );
    // Terms
    $pdf->SetDrawColor( 229, 231, 235 ); $pdf->Line( $L, 562, $L + $W, 562 );
    $pdf->SetFont( 'Helvetica', 'B', 9 ); $pdf->SetTextColor( 75, 85, 99 );
    $pdf->SetXY( $L, 568 ); $pdf->Cell( 200, 12, 'AGREEMENT' );
    $pdf->SetFont( 'Helvetica', '', 9 ); $pdf->SetTextColor( 17, 24, 39 );
    $pdf->SetXY( $L, 581 );
    $pdf->MultiCell( $W, 11, "By your signature below, you attest that you are authorized to grant permission for the electronic withdrawal of funds from the above-referenced bank account(s) or credit/debit card(s) as needed for payment of future invoices or monthly services on your behalf, for the services assigned to each payment method.", 0, 'J' );
    $pdf->SetFont( 'Helvetica', '', 10 );
    $pdf->SetXY( $L + 16, 615 ); $pdf->Cell( 480, 14, 'I agree to purchase the software and services in the attached Purchase Agreement.' );
    // Signature lines + captions
    $pdf->SetDrawColor( 55, 65, 81 ); $pdf->SetLineWidth( .6 );
    foreach ( [ [ $L, 677, 260, 'Signature of authorized representative' ], [ $L + 300, 677, 204, 'Date' ], [ $L, 719, 260, 'Print name' ], [ $L + 300, 719, 204, 'Title' ] ] as [ $x, $y, $w, $cap ] ) {
        $pdf->Line( $x, $y, $x + $w, $y );
        $pdf->SetFont( 'Helvetica', '', 8 ); $pdf->SetTextColor( 75, 85, 99 );
        $pdf->SetXY( $x, $y + 1 ); $pdf->Cell( $w, 10, $cap );
    }
    $pdf->SetFont( 'Helvetica', '', 8 ); $pdf->SetTextColor( 107, 114, 128 );
    $pdf->SetXY( $L, 752 ); $pdf->Cell( $W, 10, '2933 Waterbury-Stowe Rd.  -  Waterbury Center, VT 05677-7030  -  1-800-708-8642  -  www.TrashFlow.com', 0, 0, 'C' );
}

function ivy_eft_tpl_pdf( string $header, bool $guide ): string {
    $pdf = new FPDF( 'P', 'pt', 'Letter' );
    $pdf->SetAutoPageBreak( false );
    $pdf->SetTitle( 'EFT Authorization template' . ( $guide ? ' guide' : '' ) );
    if ( ! $guide ) {
        $pdf->AddPage();
        ivy_eft_tpl_print_static( $pdf, $header );
        return $pdf->Output( 'S' );
    }
    // Guide: page 1 = every field with the bank (ACH) side showing, page 2 = with the card side showing.
    foreach ( [ 'ACH', 'Card' ] as $side ) {
        $pdf->AddPage();
        ivy_eft_tpl_print_static( $pdf, $header );
        $pdf->SetLineWidth( .5 ); $pdf->SetFont( 'Helvetica', '', 6 );
        foreach ( ivy_eft_tpl_fields() as $f ) {
            if ( $f['type'] === 'Label' && ! empty( $f['printed'] ) ) continue;            // printed text, not a field
            $other = $side === 'ACH' ? 'Card' : 'ACH';
            if ( str_ends_with( $f['show_when'], '= ' . $other ) ) continue;               // the other side lives in the same spot
            $c = $f['show_when'] === '' ? [ 37, 99, 235 ] : ( str_contains( $f['show_when'], '= ' ) ? ( $side === 'ACH' ? [ 22, 163, 74 ] : [ 217, 119, 6 ] ) : [ 147, 51, 234 ] );
            $pdf->SetDrawColor( ...$c ); $pdf->SetTextColor( ...$c );
            $pdf->Rect( $f['x'], $f['y'], $f['w'], $f['h'] );
            if ( $f['w'] < 40 ) { $pdf->SetXY( $f['x'] - 2, $f['y'] - 7 ); $pdf->Cell( 60, 7, $f['id'] ); }   // tiny boxes: name above
            else { $pdf->SetXY( $f['x'] + 1, $f['y'] + 1 ); $pdf->Cell( $f['w'] - 2, 7, $f['id'] ); }
        }
        $pdf->SetFont( 'Helvetica', 'B', 8 ); $pdf->SetTextColor( 17, 24, 39 );
        $pdf->SetXY( IVY_TPL_L, 6 ); $pdf->Cell( IVY_TPL_W, 10, 'GUIDE ' . ( $side === 'ACH' ? '1 of 2: fields with Bank account (ACH) picked' : '2 of 2: fields with Credit/debit card picked (same spots as page 1)' ), 0, 0, 'C' );
        $pdf->SetFont( 'Helvetica', '', 7 );
        $pdf->SetXY( IVY_TPL_L, 765 ); $pdf->SetTextColor( 37, 99, 235 ); $pdf->Cell( 120, 9, 'blue = always shown' );
        if ( $side === 'ACH' ) { $pdf->SetTextColor( 22, 163, 74 ); $pdf->Cell( 120, 9, 'green = shown for ACH' ); }
        else { $pdf->SetTextColor( 217, 119, 6 ); $pdf->Cell( 120, 9, 'orange = shown for Card' ); }
        $pdf->SetTextColor( 147, 51, 234 ); $pdf->Cell( 200, 9, 'purple = shown when its checkbox is checked' );
    }
    return $pdf->Output( 'S' );
}

/** The setup sheet (Markdown). */
function ivy_eft_tpl_sheet(): string {
    $rows = [];
    foreach ( ivy_eft_tpl_fields() as $i => $f ) {
        if ( $f['type'] === 'Label' && ! empty( $f['printed'] ) ) continue; // already printed on the background
        $settings = [];
        if ( isset( $f['group'] ) )       $settings[] = 'radio group: ' . $f['group'];
        if ( isset( $f['option'] ) )      $settings[] = 'option value: ' . $f['option'];
        if ( isset( $f['placeholder'] ) ) $settings[] = 'placeholder: ' . $f['placeholder'];
        if ( isset( $f['options'] ) )     $settings[] = 'options: ' . $f['options'];
        if ( isset( $f['text'] ) )        $settings[] = 'text: "' . $f['text'] . '"';
        if ( isset( $f['validation'] ) )  $settings[] = 'validation: ' . $f['validation'];
        $rows[] = sprintf( '| %d | %s | `%s` | %d, %d | %d x %d | %s | %s | %s |',
            count( $rows ) + 1, $f['type'], $f['id'], $f['x'], $f['y'], $f['w'], $f['h'],
            $f['type'] === 'Label' ? '—' : ( ! empty( $f['required'] ) ? 'Yes' : 'No' ),
            $f['show_when'] === '' ? 'always' : 'when ' . $f['show_when'] . ( str_starts_with( $f['show_when'], 'add_' ) ? ' is checked' : '' ),
            implode( '; ', $settings ) );
    }
    $table = implode( "\n", $rows );
    return <<<MD
# BoldSign "EFT Authorization" template — setup sheet

Build this once. After that, every purchase agreement uses it.

## 1. Create the template
1. BoldSign → **Templates → Create Template**.
2. Title: **EFT Authorization**. Upload **EFT Authorization template background.pdf**.
3. Roles: one role, **Customer** (signer, order 1). The `svc_` text tags on the agreement go to signer 1, so this must be the first role.
4. Make sure **senders can add/replace files** when using the template (on by default; don't turn on "restrict file changes").
5. Next → you're on the field editor. Keep **EFT Authorization template guide.pdf** open beside it — it shows every box below, outlined and named.

## 2. Add the fields
Positions are in points from the top-left of the page (Letter = 612 x 792) — the guide PDF shows the same boxes, so you can just drag each field onto its outline. "Required" only applies while a field is shown; BoldSign skips hidden fields.

Use the field ID as the field's **name/ID** in BoldSign. Radio buttons: each button has its own field ID, but both buttons of a method go in the **same radio group** (`m1_type`, `m2_type`, `m3_type`), values **ACH** and **Card**. The rules below are set on that group.

If your field list has no **Label** field, use a **Textbox** set to read-only with the text as its default value.

| # | Type | Field ID | x, y | w x h | Required | Shown | Settings |
|---|------|----------|------|-------|----------|-------|----------|
{$table}

## 3. Show/hide rules
Select the trigger field → **Conditional Logic → Create Logic**, then pick the fields to show.

| Trigger | When | Show |
|---------|------|------|
| `m1_type` | ACH | `m1_bank_name`, `m1_routing`, `m1_account`, `m1_account_type` |
| `m1_type` | Card | `m1_card_number`, `m1_card_exp`, `m1_card_name`, `m1_card_street`, `m1_card_city`, `m1_card_state`, `m1_card_zip` |
| `add_m2` | checked | `m2_heading`, `m2_type_ach`, `m2_type_card` + their labels, `add_m3`, `add_m3_label` |
| `m2_type` | ACH | the four `m2_` bank fields |
| `m2_type` | Card | the seven `m2_card_` fields |
| `add_m3` | checked | `m3_heading`, `m3_type_ach`, `m3_type_card` + their labels |
| `m3_type` | ACH | the four `m3_` bank fields |
| `m3_type` | Card | the seven `m3_card_` fields |

## 4. Check it
Click **Preview** and try: ACH ↔ Card on Method 1 (only one side's boxes should show); check `add_m2`, pick ACH on Method 2, check `add_m3`; then uncheck `add_m2` — Method 2, `add_m3` and Method 3 should all disappear, and you should still be able to finish without filling them. If hidden Method 3 boxes still block finishing, tell me and we'll restructure. Then **Save**.

## 5. Sending an agreement (every time)
1. IvyWeb → E-Sign → Agreements → **Download PDF**.
2. BoldSign → **Templates → EFT Authorization → Use template**.
3. **Add file** → the agreement PDF. Drag it **above** the template file so the agreement comes first.
4. Customer role → the signer's name and email → **Next**.
5. BoldSign says text tags were found → **Convert** (these are the "Paid by payment method #" boxes) → check → **Send**. (No monthly services on the agreement? No tags — just Send.)
6. Back in IvyWeb, mark it **Sent**.
MD;
}

$out = rtrim( $argv[1] ?? getcwd(), '/\\' );
$header = __DIR__ . '/../assets/eft-header.jpg';
$ids = [];
foreach ( ivy_eft_tpl_fields() as $f ) { if ( isset( $ids[ $f['id'] ] ) ) { fwrite( STDERR, "Duplicate field ID {$f['id']}\n" ); exit( 1 ); } $ids[ $f['id'] ] = true; if ( isset( $f['group'] ) ) $ids[ $f['group'] ] = true; }
foreach ( ivy_eft_tpl_fields() as $f ) {
    $t = trim( preg_replace( '/\s*=.*$/', '', $f['show_when'] ) );
    if ( $t !== '' && ! isset( $ids[ $t ] ) ) { fwrite( STDERR, "Rule on {$f['id']} names unknown field {$t}\n" ); exit( 1 ); }
}
file_put_contents( "$out/EFT Authorization template background.pdf", ivy_eft_tpl_pdf( $header, false ) );
file_put_contents( "$out/EFT Authorization template guide.pdf", ivy_eft_tpl_pdf( $header, true ) );
file_put_contents( "$out/EFT Authorization template setup.md", ivy_eft_tpl_sheet() );
echo "Wrote 3 files to $out\n";
