<?php
/**
 * Builds the BoldSign "EFT Authorization" template files (run once, from the command line):
 *
 *   php eft-template-background.php <output folder>
 *
 * Writes:
 *   EFT Authorization template background.pdf   upload this when creating the BoldSign template
 *   EFT Authorization template guide.pdf        the same page with every field outlined + named (keep open while building)
 *   EFT Authorization template setup.md         what to add by hand, and the show/hide rules
 *
 * Layout: each payment method has two columns, side by side and never on top
 * of each other: Bank account (ACH) on the left, Credit/debit card on the right.
 * Picking a radio shows only that column's boxes.
 *
 * The background carries hidden (white) BoldSign text tags for every text,
 * signature, date and title box, so BoldSign places those itself. Only the
 * radios, checkboxes and the Method 2/3 labels are added by hand.
 *
 * Every position comes from ivy_eft_tpl_fields() below, so the three files always agree.
 * Units: points, top-left origin (Letter = 612 x 792).
 */
if ( PHP_SAPI !== 'cli' ) exit;

const IVY_TPL_L  = 54;   // left margin
const IVY_TPL_W  = 504;  // content width
const IVY_TPL_B  = 318;  // left edge of the card column
const IVY_TPL_CW = 240;  // column width
const IVY_TPL_AG = 288;  // top of the agreement + signature block (right after Method 1)
const IVY_TPL_OPT = 446; // top of the optional "other payment methods" section

/** Field types BoldSign makes from a text tag, and the tag word for each. */
const IVY_TPL_TAG_TYPES = [ 'Textbox' => 'text', 'Email' => 'text', 'Name' => 'text', 'Signature' => 'sign', 'Date signed' => 'date', 'Title' => 'title' ];

/** One payment method. $n = 1..3, $y = top. Bank column left, card column right. Ends at $y + 126. */
function ivy_eft_tpl_method( int $n, float $y ): array {
    $A = IVY_TPL_L; $B = IVY_TPL_B; $CW = IVY_TPL_CW;
    $show = $n === 1 ? '' : "add_m{$n}";
    $f = [];
    $headings = [ 1 => 'PAYMENT METHOD 1 · SOFTWARE PURCHASE', 2 => 'PAYMENT METHOD 2 · MONTHLY SERVICES', 3 => 'PAYMENT METHOD 3' ];
    $f[] = [ 'id' => "m{$n}_heading", 'type' => 'Label', 'x' => $A, 'y' => $y, 'w' => $n === 3 ? 120 : 300, 'h' => 14, 'text' => $headings[ $n ], 'printed' => $n === 1, 'show_when' => $show, 'style' => 'label' ];
    if ( $n === 3 ) {
        // Which monthly services go on Method 3 (the rest stay on Method 2).
        $f[] = [ 'id' => 'm3_services', 'type' => 'Textbox', 'x' => $A + 130, 'y' => $y - 2, 'w' => 374, 'h' => 16, 'label' => 'WhichMonthlyServicesGoOnMethod3', 'required' => true, 'show_when' => $show ];
    }
    $f[] = [ 'id' => "m{$n}_type_ach",        'group' => "m{$n}_type", 'type' => 'Radio', 'option' => 'ACH',  'x' => $A, 'y' => $y + 18, 'w' => 11, 'h' => 11, 'required' => true, 'show_when' => $show ];
    $f[] = [ 'id' => "m{$n}_type_ach_label",  'type' => 'Label', 'x' => $A + 16, 'y' => $y + 16, 'w' => 200, 'h' => 14, 'text' => 'Bank account (ACH)', 'printed' => $n === 1, 'show_when' => $show, 'style' => 'colh' ];
    $f[] = [ 'id' => "m{$n}_type_card",       'group' => "m{$n}_type", 'type' => 'Radio', 'option' => 'Card', 'x' => $B, 'y' => $y + 18, 'w' => 11, 'h' => 11, 'required' => true, 'show_when' => $show ];
    $f[] = [ 'id' => "m{$n}_type_card_label", 'type' => 'Label', 'x' => $B + 16, 'y' => $y + 16, 'w' => 200, 'h' => 14, 'text' => 'Credit/debit card', 'printed' => $n === 1, 'show_when' => $show, 'style' => 'colh' ];

    $r = static fn( int $k ): float => $y + 38 + $k * 24;
    $h = 16;
    $ach = "m{$n}_type = ACH"; $card = "m{$n}_type = Card";
    // Bank column (left)
    $f[] = [ 'id' => "m{$n}_bank",    'type' => 'Textbox', 'x' => $A, 'y' => $r( 0 ), 'w' => $CW, 'h' => $h, 'label' => 'BankName',          'required' => true, 'show_when' => $ach ];
    $f[] = [ 'id' => "m{$n}_routing", 'type' => 'Textbox', 'x' => $A, 'y' => $r( 1 ), 'w' => $CW, 'h' => $h, 'label' => 'RoutingNumber',     'required' => true, 'show_when' => $ach, 'validation' => 'Numbers only, 9 characters' ];
    $f[] = [ 'id' => "m{$n}_account", 'type' => 'Textbox', 'x' => $A, 'y' => $r( 2 ), 'w' => $CW, 'h' => $h, 'label' => 'AccountNumber',     'required' => true, 'show_when' => $ach, 'validation' => 'Numbers only' ];
    $f[] = [ 'id' => "m{$n}_acctype", 'type' => 'Textbox', 'x' => $A, 'y' => $r( 3 ), 'w' => $CW, 'h' => $h, 'label' => 'CheckingOrSavings', 'required' => true, 'show_when' => $ach ];
    // Card column (right)
    $f[] = [ 'id' => "m{$n}_cardno",  'type' => 'Textbox', 'x' => $B,       'y' => $r( 0 ), 'w' => 150, 'h' => $h, 'label' => 'CardNumber',    'required' => true, 'show_when' => $card, 'validation' => 'Numbers only' ];
    $f[] = [ 'id' => "m{$n}_exp",     'type' => 'Textbox', 'x' => $B + 158, 'y' => $r( 0 ), 'w' => 82,  'h' => $h, 'label' => 'MMYY',          'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_cname",   'type' => 'Textbox', 'x' => $B,       'y' => $r( 1 ), 'w' => $CW, 'h' => $h, 'label' => 'NameOnCard',    'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_street",  'type' => 'Textbox', 'x' => $B,       'y' => $r( 2 ), 'w' => $CW, 'h' => $h, 'label' => 'BillingStreet', 'required' => true, 'show_when' => $card ];
    $f[] = [ 'id' => "m{$n}_csz",     'type' => 'Textbox', 'x' => $B,       'y' => $r( 3 ), 'w' => $CW, 'h' => $h, 'label' => 'CityStateZip',  'required' => true, 'show_when' => $card ];
    return $f;
}

/** Every field on the template, top to bottom. */
function ivy_eft_tpl_fields(): array {
    $L = IVY_TPL_L;
    $f = [];
    $f[] = [ 'id' => 'receipt_email', 'type' => 'Email', 'x' => $L + 170, 'y' => 123, 'w' => 334, 'h' => 16, 'label' => 'Email', 'required' => true, 'show_when' => '' ];
    $f = array_merge( $f, ivy_eft_tpl_method( 1, 150 ) );
    // Agreement + signature right after Method 1, so a one-method page has no gap above it.
    $a = IVY_TPL_AG;
    $f[] = [ 'id' => 'agree', 'type' => 'Checkbox', 'x' => $L, 'y' => $a + 55, 'w' => 11, 'h' => 11, 'required' => true, 'show_when' => '', 'label_printed' => 'I agree to purchase the software and services in the attached Purchase Agreement.' ];
    $f[] = [ 'id' => 'sig',       'type' => 'Signature',   'x' => $L,       'y' => $a + 72,  'w' => 260, 'h' => 32, 'required' => true, 'show_when' => '' ];
    $f[] = [ 'id' => 'sig_date',  'type' => 'Date signed', 'x' => $L + 300, 'y' => $a + 88,  'w' => 204, 'h' => 16, 'required' => true, 'show_when' => '' ];
    $f[] = [ 'id' => 'sig_name',  'type' => 'Name',        'x' => $L,       'y' => $a + 124, 'w' => 260, 'h' => 16, 'label' => 'Name', 'required' => true, 'show_when' => '' ];
    $f[] = [ 'id' => 'sig_title', 'type' => 'Title',       'x' => $L + 300, 'y' => $a + 124, 'w' => 204, 'h' => 16, 'required' => true, 'show_when' => '' ];
    // Optional extra methods at the bottom: when unused, the space is simply the end of the page.
    $o = IVY_TPL_OPT;
    $f[] = [ 'id' => 'add_m2', 'type' => 'Checkbox', 'x' => $L, 'y' => $o + 18, 'w' => 11, 'h' => 11, 'required' => false, 'show_when' => '', 'label_printed' => 'Pay my monthly services with a different payment method (Payment Method 2)' ];
    $f = array_merge( $f, ivy_eft_tpl_method( 2, $o + 38 ) );
    $f[] = [ 'id' => 'add_m3', 'type' => 'Checkbox', 'x' => $L, 'y' => $o + 176, 'w' => 11, 'h' => 11, 'required' => false, 'show_when' => 'add_m2' ];
    $f[] = [ 'id' => 'add_m3_label', 'type' => 'Label', 'x' => $L + 16, 'y' => $o + 174, 'w' => 400, 'h' => 14, 'text' => 'Put some monthly services on a third payment method (list which ones next to its heading)', 'printed' => false, 'show_when' => 'add_m2' ];
    $f = array_merge( $f, ivy_eft_tpl_method( 3, $o + 196 ) );
    return $f;
}

/** Does BoldSign make this field from a hidden tag? (Everything else is added by hand.) */
function ivy_eft_tpl_is_tag( array $f ): bool {
    return isset( IVY_TPL_TAG_TYPES[ $f['type'] ] );
}

/**
 * The hidden BoldSign text tag for a field: white Courier text sitting in the
 * field's box. BoldSign makes the field the size of the tag text, so the field
 * ID is padded with underscores to the box's width, and the font is as large
 * as the box allows (smaller when the tag text is long).
 */
function ivy_eft_tpl_tag_html( array $f ): string {
    // Conditional fields are required too: BoldSign skips them while hidden.
    $req  = ! empty( $f['required'] );
    $head = '{{' . IVY_TPL_TAG_TYPES[ $f['type'] ] . '|1|' . ( $req ? '*' : '' ) . '|' . ( $f['label'] ?? '' ) . '|' . $f['id'];
    $max  = $f['type'] === 'Signature' ? 22 : 9;
    $fs   = min( $max, $f['h'] * .8 );
    while ( $fs > 4 && ( strlen( $head ) + 2 ) * $fs * .6 > $f['w'] ) $fs -= .25;
    $chars = (int) floor( $f['w'] / ( $fs * .6 ) );
    $text  = $head . str_repeat( '_', max( 0, $chars - strlen( $head ) - 2 ) ) . '}}';
    $top   = $f['y'] + $f['h'] - $fs - 1;
    return '<div class="tag" style="left:' . $f['x'] . 'pt;top:' . round( $top, 2 ) . 'pt;font-size:' . $fs . 'pt;line-height:' . $fs . 'pt">' . htmlspecialchars( $text, ENT_QUOTES ) . '</div>';
}

/**
 * Printed text and lines, as absolutely positioned HTML in points (identical in
 * background and guide). Same look as the quote and the agreement: lime bar,
 * Trash Flow logo left, title right in Outfit, Inter text, small grey labels.
 * Only Method 1's heading and column titles are printed; Methods 2 and 3 are
 * fields, so they appear only when their checkbox is ticked.
 */
function ivy_eft_tpl_static_html(): string {
    $L = IVY_TPL_L; $W = IVY_TPL_W;
    $logo = __DIR__ . '/../../quote-builder/assets/pdf-logo.jpg';
    $logo = is_readable( $logo ) ? 'data:image/jpeg;base64,' . base64_encode( (string) file_get_contents( $logo ) ) : '';
    $t = static fn( float $x, float $y, float $w, float $h, string $text, string $cls = '' ): string =>
        // dompdf stretches line-height by the font's own spacing (~1.3x for Inter), so divide it back.
        '<div class="t ' . $cls . '" style="left:' . $x . 'pt;top:' . $y . 'pt;width:' . $w . 'pt;height:' . $h . 'pt;line-height:' . round( $h / 1.3, 2 ) . 'pt">' . htmlspecialchars( $text, ENT_QUOTES ) . '</div>';
    $line = static fn( float $x, float $y, float $w, string $color = '#374151' ): string =>
        '<div class="ln" style="left:' . $x . 'pt;top:' . $y . 'pt;width:' . $w . 'pt;border-top:.6pt solid ' . $color . '"></div>';
    $h  = '<div class="bar"></div>';
    if ( $logo !== '' ) $h .= '<img class="logo" src="' . $logo . '" style="left:' . $L . 'pt;top:24pt;height:46pt">';
    $h .= $t( $L, 26, $W, 22, 'Payment Authorization', 'title r' );
    $h .= $t( $L, 52, $W, 12, 'Part of your Trash Flow purchase agreement', 'muted r small' );
    $h .= $line( $L, 80, $W, '#e5e7eb' );
    $h .= '<div class="t muted para" style="left:' . $L . 'pt;top:88pt;width:' . $W . 'pt">Payment Method 1 pays for the software purchase and, unless you choose otherwise below, your monthly services. Pick bank account (ACH) or credit/debit card, then fill in the boxes under it. To pay your monthly services another way, use the optional section at the bottom.</div>';
    $h .= $t( $L, 125, 165, 14, 'Email address for receipts' );
    $h .= $line( $L + 170, 140, $W - 170 );
    // Printed labels (Method 1's heading and column titles)
    foreach ( ivy_eft_tpl_fields() as $f ) {
        if ( $f['type'] === 'Label' && ! empty( $f['printed'] ) ) $h .= $t( $f['x'], $f['y'], $f['w'], $f['h'], $f['text'], $f['style'] ?? '' );
        if ( ! empty( $f['label_printed'] ) ) $h .= $t( $f['x'] + 16, $f['y'] - 2, 480, 14, $f['label_printed'] );
    }
    $a = IVY_TPL_AG;
    $h .= $line( $L, $a, $W, '#e5e7eb' );
    $h .= $t( $L, $a + 6, 200, 12, 'AGREEMENT', 'label' );
    $h .= '<div class="t para just" style="left:' . $L . 'pt;top:' . ( $a + 19 ) . 'pt;width:' . $W . 'pt">By your signature below, you attest that you are authorized to grant permission for the electronic withdrawal of funds from the bank account(s) or credit/debit card(s) on this page as needed for payment of the software purchase, future invoices and monthly services on your behalf, as assigned on this page, including any additional payment methods below.</div>';
    foreach ( [ [ $L, $a + 105, 260, 'Signature of authorized representative' ], [ $L + 300, $a + 105, 204, 'Date' ], [ $L, $a + 141, 260, 'Print name' ], [ $L + 300, $a + 141, 204, 'Title' ] ] as [ $x, $y, $w, $cap ] ) {
        $h .= $line( $x, $y, $w );
        $h .= $t( $x, $y + 2, $w, 10, $cap, 'cap' );
    }
    $o = IVY_TPL_OPT;
    $h .= $line( $L, $o, $W, '#e5e7eb' );
    $h .= $t( $L, $o + 4, 400, 12, 'OPTIONAL · ONLY IF YOU WANT TO SPLIT YOUR PAYMENTS', 'label' );
    $h .= $t( $L, 778, $W, 10, '2933 Waterbury-Stowe Rd.  ·  Waterbury Center, VT 05677-7030  ·  1-800-708-8642  ·  www.TrashFlow.com', 'foot c' );
    return $h;
}

/** Fonts and styles (the quote sheet's Inter/Outfit, from the quote builder). */
function ivy_eft_tpl_css(): string {
    $fonts = __DIR__ . '/../../quote-builder/assets/fonts/';
    $css = '';
    foreach ( [ [ 'TQ Inter', 400, 'Inter-Regular.ttf' ], [ 'TQ Inter', 600, 'Inter-SemiBold.ttf' ], [ 'TQ Inter', 700, 'Inter-SemiBold.ttf' ], [ 'TQ Outfit', 600, 'Outfit-SemiBold.ttf' ], [ 'TQ Outfit', 700, 'Outfit-SemiBold.ttf' ] ] as [ $fam, $w, $file ] ) {
        $css .= '@font-face{font-family:"' . $fam . '";font-weight:' . $w . ';font-style:normal;src:url("' . $fonts . $file . '") format("truetype");}';
    }
    return $css . '
@page { size: 612pt 792pt; margin: 0; }
body { margin: 0; font-family: "TQ Inter", helvetica, sans-serif; font-size: 9.5pt; color: #111827; }
.page { position: relative; width: 612pt; height: 791pt; overflow: hidden; page-break-after: always; }
.page:last-child { page-break-after: auto; }
.bar { position: absolute; left: 0; top: 0; width: 612pt; height: 4pt; background: #8cc63f; }
.logo { position: absolute; }
.t { position: absolute; white-space: nowrap; }
.r { text-align: right; } .c { text-align: center; }
.title { font-family: "TQ Outfit", helvetica, sans-serif; font-weight: 600; font-size: 18pt; }
.small { font-size: 8pt; }
.muted { color: #6b7280; }
.para { white-space: normal; line-height: 7.6pt; height: auto; font-size: 8.5pt; } /* renders ~10pt (dompdf adds the font\'s spacing) */
.just { text-align: justify; }
.label { font-size: 7.5pt; font-weight: 600; letter-spacing: .08em; color: #6b7280; }
.colh { font-weight: 600; }
.cap { font-size: 7pt; color: #6b7280; }
.foot { font-size: 7pt; color: #9ca3af; }
.ln { position: absolute; height: 0; }
.tag { position: absolute; white-space: nowrap; font-family: courier, monospace; color: #fff; }
.box { position: absolute; border: .6pt solid; font-size: 5.5pt; line-height: 6pt; padding: 0 1pt; box-sizing: border-box; overflow: hidden; white-space: nowrap; }
.box.hand { border-style: dashed; border-width: .9pt; }
.blab { position: absolute; font-size: 5pt; line-height: 6pt; white-space: nowrap; }
.gh { position: absolute; left: 54pt; top: 7pt; width: 504pt; text-align: center; font-size: 7.5pt; font-weight: 700; }
.legend { position: absolute; left: 54pt; top: 15pt; width: 504pt; text-align: center; font-size: 6pt; }
';
}

/** Background (hidden tags) or guide (every field outlined and named), built with the bundled dompdf. */
function ivy_eft_tpl_pdf( bool $guide ): string {
    require_once __DIR__ . '/../../../vendor/dompdf/autoload.inc.php';
    $h = ivy_eft_tpl_static_html();
    foreach ( ivy_eft_tpl_fields() as $f ) {
        if ( $f['type'] === 'Label' && ! empty( $f['printed'] ) ) continue; // printed text, not a field
        if ( ! $guide ) {
            if ( ivy_eft_tpl_is_tag( $f ) ) $h .= ivy_eft_tpl_tag_html( $f );
            continue;
        }
        $sw = $f['show_when'];
        $c  = $sw === '' ? '#2563eb' : ( str_ends_with( $sw, '= ACH' ) ? '#16a34a' : ( str_ends_with( $sw, '= Card' ) ? '#d97706' : '#9333ea' ) );
        $hand = ivy_eft_tpl_is_tag( $f ) ? '' : ' hand';
        $name = htmlspecialchars( $f['id'] . ( $f['type'] === 'Label' ? ' (label)' : '' ) );
        if ( $f['w'] < 40 ) {
            $h .= '<div class="box' . $hand . '" style="left:' . $f['x'] . 'pt;top:' . $f['y'] . 'pt;width:' . $f['w'] . 'pt;height:' . $f['h'] . 'pt;border-color:' . $c . '"></div>'
                . '<div class="blab" style="left:' . ( $f['x'] - 1 ) . 'pt;top:' . ( $f['y'] - 7 ) . 'pt;color:' . $c . '">' . $name . '</div>';
        } else {
            $inner = $f['type'] === 'Label' ? htmlspecialchars( $f['text'] ) . ' &nbsp;[' . $name . ']' : $name;
            $h .= '<div class="box' . $hand . '" style="left:' . $f['x'] . 'pt;top:' . $f['y'] . 'pt;width:' . $f['w'] . 'pt;height:' . $f['h'] . 'pt;border-color:' . $c . ';color:' . $c . '">' . $inner . '</div>';
        }
    }
    if ( $guide ) {
        $h .= '<div class="gh">GUIDE: every field on the EFT Authorization template</div>';
        $h .= '<div class="legend">solid = made from the hidden tags &nbsp; <b>dashed = add by hand</b> &nbsp;|&nbsp; '
            . '<span style="color:#2563eb">blue = always</span> &nbsp; <span style="color:#16a34a">green = ACH picked</span> &nbsp; '
            . '<span style="color:#d97706">orange = Card picked</span> &nbsp; <span style="color:#9333ea">purple = its checkbox ticked</span></div>';
    }
    $html = '<!doctype html><html><head><meta charset="utf-8"><style>' . ivy_eft_tpl_css() . '</style></head><body><div class="page">' . $h . '</div></body></html>';
    $tmp = sys_get_temp_dir() . '/ivy-eft-tpl-fonts';
    if ( ! is_dir( $tmp ) ) mkdir( $tmp, 0777, true );
    $o = new \Dompdf\Options();
    $o->setIsRemoteEnabled( false );
    $o->setFontDir( $tmp ); $o->setFontCache( $tmp ); $o->setTempDir( $tmp );
    $o->setChroot( [ realpath( __DIR__ . '/../../..' ), $tmp ] );
    $d = new \Dompdf\Dompdf( $o );
    $d->loadHtml( $html, 'UTF-8' );
    $d->setPaper( 'letter', 'portrait' );
    $d->render();
    return (string) $d->output();
}

/** The show/hide rules, worked out from each field's show_when: trigger => [ when => [ids] ]. */
function ivy_eft_tpl_rules(): array {
    $rules = [];
    foreach ( ivy_eft_tpl_fields() as $f ) {
        if ( $f['show_when'] === '' || ( $f['type'] === 'Label' && ! empty( $f['printed'] ) ) ) continue;
        if ( str_contains( $f['show_when'], '=' ) ) {
            [ $trig, $when ] = array_map( 'trim', explode( '=', $f['show_when'] ) );
        } else {
            [ $trig, $when ] = [ $f['show_when'], 'checked' ];
        }
        $rules[ $trig ][ $when ][] = $f['id'];
    }
    return $rules;
}

/** The setup sheet (Markdown). */
function ivy_eft_tpl_sheet(): string {
    $hand = []; $auto = [];
    foreach ( ivy_eft_tpl_fields() as $f ) {
        if ( $f['type'] === 'Label' && ! empty( $f['printed'] ) ) continue; // printed on the background
        $shown = $f['show_when'] === '' ? 'always' : ( str_contains( $f['show_when'], '=' ) ? 'when ' . $f['show_when'] : 'when ' . $f['show_when'] . ' is checked' );
        if ( ivy_eft_tpl_is_tag( $f ) ) {
            $auto[] = sprintf( '| `%s` | %s | %s |', $f['id'], $f['type'], $shown );
            continue;
        }
        $settings = [];
        if ( isset( $f['group'] ) )  $settings[] = 'radio group **' . $f['group'] . '**, value **' . $f['option'] . '**';
        if ( isset( $f['text'] ) )   $settings[] = 'text: "' . $f['text'] . '"';
        if ( $f['type'] !== 'Label' ) $settings[] = ! empty( $f['required'] ) ? 'required' : 'not required';
        $hand[] = sprintf( '| %d | %s | `%s` | %s | %s |', count( $hand ) + 1, $f['type'], $f['id'], $shown, implode( '; ', $settings ) );
    }
    $ruleRows = [];
    $n = 0;
    foreach ( ivy_eft_tpl_rules() as $trig => $byWhen ) {
        foreach ( $byWhen as $when => $ids ) {
            $what = str_contains( $trig, '_type' ) ? 'the **' . $when . '** radio of ' . $trig : '**' . $trig . '** checkbox';
            $ruleRows[] = sprintf( '| %d | %s | %s | %s |', ++$n, $what, $when === 'checked' ? 'checked' : 'selected', implode( ', ', array_map( static fn( $i ) => '`' . $i . '`', $ids ) ) );
        }
    }
    $handT  = implode( "\n", $hand );
    $autoT  = implode( "\n", $auto );
    $rulesT = implode( "\n", $ruleRows );
    $nHand  = count( $hand );
    $nAuto  = count( $auto );
    return <<<MD
# BoldSign "EFT Authorization" template — setup sheet (Dec 11, 2026)

New layout: bank boxes in a column under **Bank account (ACH)**, card boxes in a column under **Credit/debit card**, side by side, never on top of each other. Methods 2 and 3 (headings and radio labels too) appear only when their checkbox is ticked.

Build it as a **new** template. Your old one was made from an older background, so it can't be fixed by moving fields. Once the new one passes the test in step 5, delete the old one.

## 1. Create the template
1. BoldSign → **Templates → Create Template**.
2. Title: **EFT Authorization**. Upload **EFT Authorization template background.pdf**.
3. Roles: one role, **Customer** (signer, order 1).
4. Leave **senders can add/replace files** on (don't turn on "restrict file changes"): every send adds the agreement PDF.
5. Next. If BoldSign asks about **text tags**, choose to **convert/use them**.

You should now see **{$nAuto} fields already placed** (every text box, the email, signature, date, name and title). They're the solid boxes on **EFT Authorization template guide.pdf**. Keep the guide open beside the editor.

## 2. Add {$nHand} fields by hand
These are the dashed boxes on the guide. Drag each one from the field list onto its dashed outline. For the Method 2 and 3 headings and radio labels, use the **Label** field (scroll down the field list). If there's no Label field, use a **Textbox** set to **read only** with the text as its value.

Radio buttons: both radios of a method go in the **same radio group** so picking one unpicks the other.

| # | Type | Field ID | Shown | Settings |
|---|------|----------|-------|----------|
{$handT}

## 3. Add the show/hide rules
Click the trigger field → **Conditional Logic → Edit Rule**, pick when (selected/checked), then tick the fields to show. A field in a rule stays hidden until its rule fires, and BoldSign doesn't make anyone fill in a hidden field.

| # | Click | When | Show |
|---|-------|------|------|
{$rulesT}

## 4. Tidy up (optional)
The tag fields come in the size of the hidden tag. If any box looks short, drag its bottom edge down to the line on the guide.

## 5. Test it
Click **Preview**:
1. Nothing under Method 1 shows until you pick. Pick **Bank account (ACH)**: only the 4 bank boxes. Switch to **Card**: only the 5 card boxes.
2. Tick **Pay my monthly services with a different payment method**: the Method 2 heading, its two radios and their labels, and the "third method" checkbox appear. Pick ACH / Card on Method 2: same as Method 1.
3. Tick the third-method checkbox: Method 3 appears, with the "which services" box.
4. Untick the first checkbox: Method 2, the third-method checkbox and Method 3 all disappear, and you can finish without filling them.

Then **Save template**. Send yourself one real test (step 6) before deleting the old template.

## 6. Sending an agreement (every time)
1. IvyWeb → the saved quote → **Download agreement PDF**.
2. BoldSign → **Templates → EFT Authorization → Use template**.
3. **Add file** → the agreement PDF. Drag it **above** the template page so the agreement comes first.
4. Customer role → the signer's name and email → **Next** → **Send**.
5. Back in IvyWeb, click **Mark sent** on the quote.

## For reference: the {$nAuto} fields made from the tags
| Field ID | Type | Shown |
|----------|------|-------|
{$autoT}
MD;
}

$out = rtrim( $argv[1] ?? getcwd(), '/\\' );
$ids = [];
foreach ( ivy_eft_tpl_fields() as $f ) { if ( isset( $ids[ $f['id'] ] ) ) { fwrite( STDERR, "Duplicate field ID {$f['id']}\n" ); exit( 1 ); } $ids[ $f['id'] ] = true; if ( isset( $f['group'] ) ) $ids[ $f['group'] ] = true; }
foreach ( ivy_eft_tpl_fields() as $f ) {
    $t = trim( preg_replace( '/\s*=.*$/', '', $f['show_when'] ) );
    if ( $t !== '' && ! isset( $ids[ $t ] ) ) { fwrite( STDERR, "Rule on {$f['id']} names unknown field {$t}\n" ); exit( 1 ); }
}
file_put_contents( "$out/EFT Authorization template background.pdf", ivy_eft_tpl_pdf( false ) );
file_put_contents( "$out/EFT Authorization template guide.pdf", ivy_eft_tpl_pdf( true ) );
file_put_contents( "$out/EFT Authorization template setup.md", ivy_eft_tpl_sheet() );
echo "Wrote 3 files to $out\n";
