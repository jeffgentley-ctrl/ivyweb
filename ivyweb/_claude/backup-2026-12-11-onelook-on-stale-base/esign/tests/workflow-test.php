<?php
/**
 * Plain-PHP checks for the quote → agreement workflow screens (no WordPress needed).
 * Run: php features/esign/tests/workflow-test.php
 */
define( 'ABSPATH', __DIR__ );
define( 'IVY_ESIGN_URL', 'https://ivyweb.test/esign/' );
define( 'TFQB_CPT', 'tfqb_quote' );
define( 'MINUTE_IN_SECONDS', 60 );

class Redirected extends Exception {}

$GLOBALS['ACTIONS'] = [];
$GLOBALS['META']    = [];
$GLOBALS['CAPS']    = [ 'ivy_esign_agreements' => true, 'ivy_esign_send' => true, 'manage_options' => true ];
$GLOBALS['API_KEY'] = '';

function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s ) { return (string) $s; }
function esc_textarea( $s ) { return esc_html( $s ); }
function wp_unslash( $s ) { return $s; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function apply_filters( $t, $v ) { return $v; }
function add_action( $tag, $cb, $prio = 10 ) { $GLOBALS['ACTIONS'][ $tag ][] = $cb; }
function add_filter() {}
function current_user_can( $c ) { return ! empty( $GLOBALS['CAPS'][ $c ] ); }
function get_current_user_id() { return 7; }
function get_option( $k, $d = '' ) { return $k === 'ivy_esign_settings' ? [ 'api_key' => $GLOBALS['API_KEY'] ] : $d; }
function admin_url( $p = '' ) { return 'https://ivyweb.test/wp-admin/' . $p; }
function add_query_arg( $a, $b = null, $c = null ) {
    if ( is_array( $a ) ) { $url = (string) $b; $args = $a; } else { $url = (string) $c; $args = [ $a => $b ]; }
    $args = array_filter( $args, fn( $v ) => $v !== null );
    return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $args );
}
function remove_query_arg( $keys, $url ) { return preg_replace( '/[?&](' . implode( '|', (array) $keys ) . ')=[^&]*/', '', (string) $url ); }
function wp_validate_redirect( $u, $d = '' ) { return str_starts_with( (string) $u, 'https://ivyweb.test/' ) ? $u : $d; }
function wp_safe_redirect( $u ) { throw new Redirected( $u ); }
function check_admin_referer() { return true; }
function wp_nonce_field() { echo '<input type="hidden" name="_wpnonce" value="x">'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function mysql2date( $f, $d ) { return date( $f, strtotime( $d ) ); }
function wp_die( $m ) { throw new RuntimeException( (string) $m ); }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['META'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['META'][ $id ][ $k ] = $v; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['META'][ $id ][ $k ] ); }
function get_userdata() { return (object) [ 'display_name' => 'Jeff' ]; }
function esc_js( $s ) { return addslashes( (string) $s ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
$GLOBALS['QUOTE_STATUS'] = 'accepted';
function tfqb_get_quote( $id ) { return [ 'status' => $GLOBALS['QUOTE_STATUS'], 'meta' => [ 'business_name' => "Jeff's Junk", 'quote_no' => 'Q-1' ], 'quote' => [ 'lines' => [] ], 'inputs' => [] ]; }
function tfqb_user_can_view_quote() { return true; }
function tfqb_money( int $c ): string { return '$' . number_format( $c / 100, 2 ); }
function current_time() { return '2026-12-09 16:00:00'; }
function tfqb_render_quote_html() { return ''; }
function get_transient() { return false; }
function wp_nonce_url( $u ) { return $u . '&_wpnonce=x'; }
function set_transient() {}
function get_posts( $args ) { return isset( $GLOBALS['META'][5] ) ? [ (object) [ 'ID' => 5 ] ] : []; }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }

require __DIR__ . '/../includes/api.php';
function ivy_esign_now(): string { return current_time( 'mysql' ); }
function ivy_esign_user_label( int $id ): string { return 'Jeff'; }
require __DIR__ . '/../includes/ui.php';
require __DIR__ . '/../includes/holdlist.php';
require __DIR__ . '/../includes/agreement.php';
require __DIR__ . '/../views/agreements.php';

$fails = 0;
function check( string $name, bool $ok, string $why = '' ): void {
    global $fails;
    echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . ( $ok || $why === '' ? '' : " — $why" ) . "\n";
    if ( ! $ok ) $fails++;
}
function agreement( string $status ): void {
    $GLOBALS['META'][5][ IVY_ESIGN_AGREEMENT_META ] = [ 'status' => $status, 'signer_name' => 'Pat Hauler', 'signer_email' => 'pat@junk.test', 'signer_title' => 'Owner',
        'note' => '', 'customer_message' => '', 'accepted_by' => 7, 'accepted_at' => '2026-12-08 10:00:00', 'sent_by' => 0, 'sent_at' => '', 'signed_at' => '', 'notified' => [] ];
}
function quote_actions_html(): string {
    $_SERVER['REQUEST_URI'] = 'https://ivyweb.test/quotes/?tfqb_quote=5';
    ob_start();
    foreach ( $GLOBALS['ACTIONS']['tfqb_quote_view_actions'] as $cb ) $cb( 5, tfqb_get_quote( 5 ) );
    return (string) ob_get_clean();
}

// 1. API-only screens hidden without a key
$views = ivy_esign_views();
check( 'test_api_screens_hidden_without_key', ! $views['eft'][1]() && ! $views['send'][1]() && ! $views['history'][1]() && ! $views['templates'][1]() && $views['agreements'][1]() );
$GLOBALS['API_KEY'] = 'k';
check( 'test_api_screens_shown_with_key', ivy_esign_enabled() === ( $views['eft'][1]() ) );
$GLOBALS['API_KEY'] = '';

// 2. Agreement card on the saved quote (one look: tf-ui.css)
agreement( 'ready' );
$html = quote_actions_html();
check( 'test_panel_shows_status', str_contains( $html, 'Send for signature' ) && str_contains( $html, 'tf-pill-ready">Ready to send<' ), substr( strip_tags( $html ), 0, 120 ) );
check( 'test_panel_has_download_and_preview', str_contains( $html, '>Download PDF<' ) && str_contains( $html, '>Preview<' ) );
check( 'test_panel_has_copy_buttons', str_contains( $html, 'data-copy="Pat Hauler"' ) && str_contains( $html, 'data-copy="pat@junk.test"' ) );
check( 'test_panel_has_steps_and_i_sent_it', str_contains( $html, 'Use template' ) && str_contains( $html, 'I sent it in BoldSign' ) );
check( 'test_panel_buttons_return_to_quote', substr_count( $html, 'name="ive_return" value="https://ivyweb.test/quotes/?tfqb_quote=5"' ) >= 2 );
check( 'test_panel_message_label_says_services_page', str_contains( $html, 'Printed on the services page' ) && ! str_contains( $html, 'EFT page' ) );
check( 'test_panel_one_teal_button', substr_count( $html, 'tf-btn-primary' ) === 1, (string) substr_count( $html, 'tf-btn-primary' ) );
check( 'test_panel_no_popups_left', ! str_contains( $html, 'ive-qa' ) && ! str_contains( $html, 'button-primary' ) && ! str_contains( $html, 'tfqb-btn' ) );
check( 'test_panel_undo_and_cancel_in_more', preg_match( '/tf-menu-list.*Undo last step.*Cancel agreement/s', $html ) === 1 );
check( 'test_panel_strip_marks_sent_as_our_move', str_contains( $html, 'is-now is-ours">Sent' ) );

// 3. Mark sent from the quote goes back to the quote with a message
$_POST = [ 'quote' => 5, 'do' => 'sent', 'ive_return' => 'https://ivyweb.test/quotes/?tfqb_quote=5' ];
try { $GLOBALS['ACTIONS']['admin_post_ivy_esign_agreement'][0](); $to = ''; } catch ( Redirected $r ) { $to = $r->getMessage(); }
check( 'test_mark_sent_returns_to_quote', str_starts_with( $to, 'https://ivyweb.test/quotes/?tfqb_quote=5' ) && str_contains( $to, 'ive_agmsg=' ), $to );
check( 'test_mark_sent_saved', ( $GLOBALS['META'][5][ IVY_ESIGN_AGREEMENT_META ]['status'] ?? '' ) === 'sent' );
check( 'test_mark_sent_message', str_contains( urldecode( urldecode( $to ) ), 'is now waiting for signature' ), $to ); // stub add_query_arg encodes twice
$_GET['ive_agmsg'] = 'Done. Jeff\'s Junk is now waiting for signature.';
$html = quote_actions_html();
check( 'test_quote_shows_result_and_sent_panel', str_contains( $html, 'tf-notice-success' ) && str_contains( $html, 'Done. Jeff&#039;s Junk is now waiting' ) && str_contains( $html, 'tf-pill-waiting">Waiting for signature<' ) && str_contains( $html, 'Customer signed it' ) );
unset( $_GET['ive_agmsg'] );

// 3b. Sales (not the admin team) sees status only: no teal button, no BoldSign steps
$GLOBALS['CAPS']['ivy_esign_agreements'] = false;
$html = quote_actions_html();
check( 'test_sales_sees_no_status_buttons', ! str_contains( $html, 'tf-btn-primary' ) && ! str_contains( $html, 'Use template' ) && str_contains( $html, 'Waiting for' ) );
$GLOBALS['CAPS']['ivy_esign_agreements'] = true;

// 4. From the Agreements list (no return) it still goes to the list
$_POST = [ 'quote' => 5, 'do' => 'signed' ];
try { $GLOBALS['ACTIONS']['admin_post_ivy_esign_agreement'][0](); $to = ''; } catch ( Redirected $r ) { $to = $r->getMessage(); }
check( 'test_list_actions_still_go_to_list', ! str_contains( $to, 'tfqb_quote' ) && str_contains( $to, 'ive_msg' ), $to );

// 5. A return URL to another site is ignored
agreement( 'ready' );
$_POST = [ 'quote' => 5, 'do' => 'sent', 'ive_return' => 'https://evil.test/' ];
try { $GLOBALS['ACTIONS']['admin_post_ivy_esign_agreement'][0](); $to = ''; } catch ( Redirected $r ) { $to = $r->getMessage(); }
check( 'test_foreign_return_ignored', ! str_contains( $to, 'evil.test' ), $to );

// 6. No agreement yet on an open quote: "Customer said yes" opens a form in the page
unset( $GLOBALS['META'][5] );
$GLOBALS['QUOTE_STATUS'] = 'active';
$html = quote_actions_html();
check( 'test_open_quote_shows_customer_said_yes', str_contains( $html, '>Customer said yes<' ) && preg_match( '/<form[^>]*id="ive-yes-5"[^>]*hidden/', $html ) === 1 );
check( 'test_open_quote_no_popup', ! str_contains( $html, '<details class="ive-qa' ) && str_contains( $html, 'tf-card' ) );

// 7. A bad email goes back to the quote with a message, not a white error page
$_POST = [ 'quote' => 5, 'signer_name' => 'Pat', 'signer_email' => 'not-an-email', 'ive_return' => 'https://ivyweb.test/quotes/?tfqb_quote=5' ];
try { $GLOBALS['ACTIONS']['admin_post_ivy_esign_quote_accept'][0](); $to = ''; } catch ( Redirected $r ) { $to = $r->getMessage(); } catch ( RuntimeException $e ) { $to = 'wp_die: ' . $e->getMessage(); }
check( 'test_bad_email_returns_with_error', str_starts_with( $to, 'https://ivyweb.test/quotes/?tfqb_quote=5' ) && str_contains( $to, 'ive_err=' ) && empty( $GLOBALS['META'][5] ), $to );
$_GET['ive_err'] = 'Enter who signs and a valid email address. Nothing was created.';
$html = quote_actions_html();
check( 'test_error_shows_in_one_message_style', str_contains( $html, 'tf-notice tf-notice-error' ) );
unset( $_GET['ive_err'] );
$GLOBALS['QUOTE_STATUS'] = 'accepted';

// 8. Cancelled: grey, no teal button, the way back is More › Undo last step
agreement( 'cancelled' );
$html = quote_actions_html();
check( 'test_cancelled_is_grey_with_undo', str_contains( $html, 'tf-pill-off' ) && ! str_contains( $html, 'tf-btn-primary' ) && str_contains( $html, 'Undo last step (reopen)' ) );

// 9. Agreements list = a queue: tabs, one button per row, the rest under ⋯
function list_html(): string {
    ob_start();
    ivy_esign_view_agreements();
    return (string) ob_get_clean();
}
agreement( 'ready' );
$GLOBALS['META'][5][ IVY_ESIGN_AGREEMENT_META ]['note'] = 'send by Friday';
$html = list_html();
check( 'test_list_tabs_with_count', str_contains( $html, 'tf-tabs' ) && preg_match( '/To send <span class="tf-count tf-count-ours">1</', $html ) === 1 );
check( 'test_list_one_button_send_in_boldsign', substr_count( $html, 'tf-btn-primary' ) === 1 && preg_match( '/tf-btn-primary" href="[^"]*#ive-card">Send in BoldSign/', $html ) === 1 );
check( 'test_list_row_is_calm', ! str_contains( $html, 'ive-btn' ) && ! str_contains( $html, 'data-copy' ) && ! str_contains( $html, 'Edit message' ) && ! str_contains( $html, 'Use template' ) );
check( 'test_list_rare_actions_in_menu', preg_match( '/tf-menu-list.*Download agreement PDF.*Preview.*Undo last step.*Cancel agreement/s', $html ) === 1 );
check( 'test_list_shows_note', str_contains( $html, 'Note: send by Friday' ) );
agreement( 'sent' );
$_GET['ive_status'] = 'sent';
$html = list_html();
check( 'test_list_waiting_row_customer_signed', str_contains( $html, '>Customer signed it<' ) && str_contains( $html, 'tf-pill-waiting' ) );
$GLOBALS['CAPS']['ivy_esign_agreements'] = false;
$html = list_html();
check( 'test_list_sales_no_teal_button', ! str_contains( $html, 'tf-btn-primary' ) && str_contains( $html, '>Open<' ) );
$GLOBALS['CAPS']['ivy_esign_agreements'] = true;
unset( $_GET['ive_status'] );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
