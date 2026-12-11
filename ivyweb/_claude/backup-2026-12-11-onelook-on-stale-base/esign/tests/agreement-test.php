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
    [ 'key' => 'saas', 'label' => 'Trash Flow SaaS subscription', 'monthly_cents' => 10400 ],
    [ 'key' => 'cloud', 'label' => 'Cloud Access', 'monthly_cents' => 1500 ],
], json_encode( $lines ) );
check( 'test_services_labels_still_work', ivy_esign_agreement_services( 1 ) === [ 'Trash Flow SaaS subscription', 'Cloud Access' ] );

// Task 2
$html = ivy_esign_agreement_document_html( 1 );
check( 'test_page1_has_no_tags', strpos( page1( $html ), '{{' ) === false );
check( 'test_page1_points_to_payment_page', strpos( page1( $html ), 'I agree to purchase' ) !== false );

// Task 3
$p2 = page2( $html );
check( 'test_page2_one_required_tag_per_service',
    substr_count( $p2, '{{text|1|*|Method|svc_1_' ) === 1 && substr_count( $p2, '{{text|1|*|Method|svc_2_' ) === 1 && substr_count( $p2, '{{' ) === 2 );
check( 'test_page2_no_payment_or_signature_tags', ! preg_match( '/\{\{(sign|date|init)\||eft_|cc_/', $p2 ) );
check( 'test_page2_shows_amounts', strpos( $p2, '$104.00' ) !== false && strpos( $p2, '$15.00' ) !== false );

quote( [ [ 'column' => 'one_time_setup', 'line_cents' => 50000 ] ] );
$p2 = page2( ivy_esign_agreement_document_html( 1 ) );
check( 'test_page2_no_services', strpos( $p2, 'No monthly services on this agreement.' ) !== false && strpos( $p2, 'svc_' ) === false );

quote( $std, 'A & B "Hauling"' );
$p2 = page2( ivy_esign_agreement_document_html( 1 ) );
check( 'test_page2_escapes_business', strpos( $p2, 'A &amp; B &quot;Hauling&quot;' ) !== false && strpos( $p2, 'A & B "' ) === false );

// Task 6
$steps = ivy_esign_agreement_send_steps();
check( 'test_send_steps_use_template', count( $steps ) >= 4 && strpos( implode( ' ', $steps ), 'Use template' ) !== false && strpos( implode( ' ', $steps ), 'Convert' ) !== false );
check( 'test_send_steps_plain_text_has_no_html', strpos( implode( ' ', ivy_esign_agreement_send_steps( false ) ), '<' ) === false );
check( 'test_email_steps_say_attached', strpos( ivy_esign_agreement_send_steps( false )[0], 'attached' ) !== false );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
