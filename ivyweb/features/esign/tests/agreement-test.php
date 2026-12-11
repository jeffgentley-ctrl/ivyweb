<?php
/**
 * Plain-PHP checks for the purchase agreement (no WordPress needed).
 * Run: php features/esign/tests/agreement-test.php
 */
define( 'ABSPATH', __DIR__ );
define( 'IVY_ESIGN_URL', 'https://ivyweb.test/esign/' );

// --- minimal WordPress stand-ins -------------------------------------------
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return (string) $s; }
function esc_attr( $s ) { return esc_html( $s ); }
function apply_filters( $tag, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function get_post_meta( $id = 0, $k = '', $single = false ) { return $GLOBALS['TEST_AGREEMENT'] ?? ''; }
function current_user_can() { return true; }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function wp_unslash( $s ) { return $s; }

// --- quote-builder stand-ins ------------------------------------------------
$GLOBALS['TEST_QUOTE'] = null;
function tfqb_get_quote( $id ) { return $GLOBALS['TEST_QUOTE']; }
function tfqb_render_quote_html( $meta, $quote, $status, $opts ) {
    return '<div class="tfqb-sheet tq"><h1>' . esc_html( $opts['doc_title'] ) . '</h1>' . $opts['after_html'] . '</div>';
}
function tfqb_money( int $c ): string { return '$' . number_format( $c / 100, 2 ); }

require __DIR__ . '/../includes/holdlist.php';
require __DIR__ . '/../includes/agreement.php';

function quote( array $lines, string $business = 'Jeff\'s Junk', string $message = '' ): void {
    $GLOBALS['TEST_QUOTE'] = [
        'meta'   => [ 'business_name' => $business, 'address' => "1 Main St\nBarre, VT", 'quote_no' => 'Q-1', 'salesperson' => 'Jeff' ],
        'quote'  => [ 'lines' => $lines ],
        'inputs' => [ 'customer_id' => '67699' ],
    ];
    $GLOBALS['TEST_AGREEMENT'] = [ 'status' => 'accepted', 'customer_message' => $message, 'accepted_at' => '2026-12-08 10:00:00' ];
}
function page1( string $html ): string { $i = strpos( $html, 'class="ag-page"' ); return $i === false ? $html : substr( $html, 0, $i ); }
function page2( string $html ): string { $i = strpos( $html, 'class="ag-page"' ); return $i === false ? '' : substr( $html, $i ); }

$fails = 0;
function check( string $name, bool $ok, string $why = '' ): void {
    global $fails;
    echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok || $why === '' ? '' : " — $why" ) . "\n";
    if ( ! $ok ) $fails++;
}
$std = [
    [ 'column' => 'alic_cloud', 'line_cents' => 1500 ],
    [ 'column' => 'saas_package', 'line_cents' => 9900 ],
    [ 'column' => 'saas_package', 'line_cents' => 500 ],
    [ 'column' => 'alic_tr', 'line_cents' => 0 ],
    [ 'column' => 'alic_avs', 'line_cents' => -200 ],
    [ 'column' => 'one_time_setup', 'line_cents' => 50000 ],
];

// Task 1
quote( $std );
$lines = ivy_esign_agreement_service_lines( 1 );
check( 'test_service_lines_sum_and_order', $lines === [
    [ 'key' => 'saas', 'label' => 'Trash Flow subscription', 'monthly_cents' => 10400, 'note' => '' ],
    [ 'key' => 'cloud', 'label' => 'Cloud Access', 'monthly_cents' => 1500, 'note' => '' ],
], json_encode( $lines ) );
check( 'test_services_labels_still_work', ivy_esign_agreement_services( 1 ) === [ 'Trash Flow subscription', 'Cloud Access' ] );

// Task 2
$html = ivy_esign_agreement_document_html( 1 );
check( 'test_page1_has_no_tags', strpos( page1( $html ), '{{' ) === false );
check( 'test_page1_points_to_payment_page', strpos( page1( $html ), 'I agree to purchase' ) !== false );

// Task 3
$p2 = page2( $html );
check( 'test_page2_has_no_tags', substr_count( $p2, '{{' ) === 0 );
check( 'test_page2_no_payment_or_signature_tags', ! preg_match( '/\{\{(sign|date|init)\||eft_|cc_/', $p2 ) );
check( 'test_page2_shows_amounts', strpos( $p2, '$104.00' ) !== false && strpos( $p2, '$15.00' ) !== false );

quote( [ [ 'column' => 'one_time_setup', 'line_cents' => 50000 ] ] );
$p2 = page2( ivy_esign_agreement_document_html( 1 ) );
check( 'test_page2_no_services', strpos( $p2, 'svc_' ) === false && strpos( $p2, '/mo' ) === false );

quote( $std, 'A & B "Hauling"' );
$p2 = page2( ivy_esign_agreement_document_html( 1 ) );
check( 'test_page2_escapes_business', strpos( $p2, 'A &amp; B &quot;Hauling&quot;' ) !== false && strpos( $p2, 'A & B "' ) === false );

// Task 6
$steps = ivy_esign_agreement_send_steps();
check( 'test_send_steps_use_template', count( $steps ) >= 4 && strpos( implode( ' ', $steps ), 'Use template' ) !== false && strpos( implode( ' ', $steps ), 'Convert' ) === false );
check( 'test_send_steps_plain_text_has_no_html', strpos( implode( ' ', ivy_esign_agreement_send_steps( false ) ), '<' ) === false );
check( 'test_email_steps_say_attached', strpos( ivy_esign_agreement_send_steps( false )[0], 'attached' ) !== false );

// The service contract prints its MONTHLY amount (the quote line holds the annual one), with the quote's names and notes.
$GLOBALS['TEST_QUOTE'] = [
    'meta'   => [ 'business_name' => 'X', 'quote_no' => 'Q-2', 'support_months' => 3, 'free_months' => [ 'alic_tr' => 2, 'alic_avs' => 0 ] ],
    'quote'  => [ 'lines' => [
        [ 'column' => 'service_contract', 'name' => 'Service Contract', 'line_cents' => 49800, 'line_monthly_cents' => 4150 ],
        [ 'column' => 'alic_tr', 'name' => 'TeleRoute in-truck app', 'line_cents' => 7000 ],
        [ 'column' => 'alic_avs', 'name' => 'Address Verification', 'line_cents' => 2500 ],
    ] ],
    'inputs' => [],
];
$lines = ivy_esign_agreement_service_lines( 1 );
check( 'test_service_contract_monthly_not_annual', $lines[0]['monthly_cents'] === 4150 && $lines[0]['label'] === 'Service & support' && $lines[0]['note'] === 'starts month 4', json_encode( $lines ) );
check( 'test_service_names_match_quote', $lines[1]['label'] === 'TeleRoute in-truck app' && $lines[1]['note'] === 'first 2 months free' && $lines[2]['label'] === 'Address Verification' && $lines[2]['note'] === '', json_encode( $lines ) );

// The software is on page 2, due at signing, on Payment Method 1 (with tax when the quote has it).
$GLOBALS['TEST_QUOTE'] = [ 'meta' => [ 'business_name' => 'X', 'quote_no' => 'Q-3' ], 'quote' => [ 'once_cents' => 415000, 'tax_cents' => 0, 'lines' => [ [ 'column' => 'alic_tr', 'name' => 'TeleRoute in-truck app', 'line_cents' => 7000 ] ] ], 'inputs' => [] ];
$p2 = page2( ivy_esign_agreement_document_html( 1 ) );
check( 'test_software_on_method_1', strpos( $p2, 'Software (one-time)' ) !== false && strpos( $p2, '$4,150.00' ) !== false && strpos( $p2, 'Payment Method 1' ) !== false && strpos( $p2, '$70.00/mo' ) !== false );
$GLOBALS['TEST_QUOTE']['quote']['is_saas'] = 1;
$p2 = page2( ivy_esign_agreement_document_html( 1 ) );
check( 'test_saas_has_no_software_row', strpos( $p2, 'Software (one-time)' ) === false && strpos( $p2, '$70.00/mo' ) !== false );

// One message per deal: with no agreement message, the quote's message prints.
quote( [ [ 'column' => 'one_time_setup', 'line_cents' => 50000 ] ] );
$GLOBALS['TEST_QUOTE']['meta']['message'] = 'Joshua will call to schedule onboarding.';
check( 'test_agreement_uses_quote_message', strpos( ivy_esign_agreement_document_html( 1 ), 'Joshua will call to schedule onboarding.' ) !== false );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
