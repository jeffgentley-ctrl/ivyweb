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
function get_userdata() { return (object) [ 'display_name' => 'Jeff', 'user_email' => 'rep@trashflow.test' ]; }
$GLOBALS['QUOTE_STATUS'] = 'accepted';
function tfqb_get_quote( $id ) { return [ 'post' => (object) [ 'post_author' => 9 ], 'status' => $GLOBALS['QUOTE_STATUS'], 'meta' => [ 'business_name' => "Jeff's Junk", 'quote_no' => 'Q-1' ], 'quote' => [ 'lines' => [] ], 'inputs' => [] ]; }
function tfqb_user_can_view_quote() { return true; }
function tfqb_money( int $c ): string { return '$' . number_format( $c / 100, 2 ); }
function current_time() { return '2026-12-09 16:00:00'; }
function tfqb_render_quote_html() { return ''; }
function get_transient() { return false; }
function wp_nonce_url( $u ) { return $u . '&_wpnonce=x'; }
function set_transient() {}
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function get_users() { return []; }
function sanitize_email( $e ) { return trim( (string) $e ); }
function wp_trim_words( $t ) { return $t; }
function tfqb_quote_url( $id ) { return 'https://ivyweb.test/quotes/?tfqb_quote=' . $id; }
function tfqb_deals_url( $stage = '' ) { return 'https://ivyweb.test/quotes/?tfqb_tab=quotes&tfqb_stage=' . $stage; }
$GLOBALS['MAIL'] = [];
function wp_mail( $to, $subj, $body, $h = [], $att = [] ) { $GLOBALS['MAIL'][] = [ 'to' => $to, 'subject' => $subj, 'attach' => $att ]; return true; }
function tfqb_deal_notify_signed( int $id ): bool { return wp_mail( 'rep@trashflow.test', 'Signed: x', 'body' ); }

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
function deal_html( string $stage ): string {
    $_SERVER['REQUEST_URI'] = 'https://ivyweb.test/quotes/?tfqb_quote=5';
    ob_start();
    foreach ( [ 'tfqb_quote_notices', 'tfqb_deal_buttons', 'tfqb_deal_next', 'tfqb_deal_more' ] as $hook ) {
        foreach ( $GLOBALS['ACTIONS'][ $hook ] ?? [] as $cb ) $cb( 5, tfqb_get_quote( 5 ), $stage );
    }
    return (string) ob_get_clean();
}
function post( array $p ): string {
    $_POST = $p;
    try { $GLOBALS['ACTIONS']['admin_post_ivy_esign_agreement'][0](); return ''; } catch ( Redirected $r ) { return $r->getMessage(); }
}

// 1. API-only screens hidden without a key
$views = ivy_esign_views();
check( 'test_api_screens_hidden_without_key', ! $views['eft'][1]() && ! $views['send'][1]() && ! $views['history'][1]() && ! $views['templates'][1]() && ! isset( $views['agreements'] ) && ivy_esign_first_view() === 'settings' );
$GLOBALS['API_KEY'] = 'k';
check( 'test_api_screens_shown_with_key', ivy_esign_enabled() === ( $views['eft'][1]() ) );
$GLOBALS['API_KEY'] = '';

// 2. Before acceptance: Mark accepted, primary once emailed; no message field (one message per deal)
$GLOBALS['QUOTE_STATUS'] = 'active';
$html = deal_html( 'quoted' );
check( 'test_quoted_offers_mark_accepted', str_contains( $html, '<summary class="button tfqb-btn">Mark accepted</summary>' ) );
check( 'test_accept_form_has_no_message_box', ! str_contains( $html, 'name="customer_message"' ) );
$html = deal_html( 'sent' );
check( 'test_sent_mark_accepted_is_primary', str_contains( $html, '<summary class="button tfqb-btn button-primary tfqb-btn-primary">Mark accepted</summary>' ) );
$GLOBALS['QUOTE_STATUS'] = 'accepted';

// 3. Ready to send: the admin team gets the send steps; the rep only sees status
agreement( 'ready' );
$html = deal_html( 'accepted' );
check( 'test_admin_sees_send_steps', str_contains( $html, 'Send it for signature' ) && str_contains( $html, '>Download agreement PDF<' ) && str_contains( $html, 'Use template' ) && str_contains( $html, '>Mark sent<' ) );
check( 'test_admin_copy_buttons', str_contains( $html, 'data-copy="Pat Hauler"' ) && str_contains( $html, 'data-copy="pat@junk.test"' ) );
check( 'test_buttons_return_to_quote', substr_count( $html, 'name="ive_return" value="https://ivyweb.test/quotes/?tfqb_quote=5"' ) >= 2 );
check( 'test_more_has_undo_and_cancel', str_contains( $html, '>Undo accepted<' ) && str_contains( $html, '>Cancel agreement<' ) );
$GLOBALS['CAPS']['ivy_esign_agreements'] = false;
$html = deal_html( 'accepted' );
check( 'test_rep_sees_status_not_steps', str_contains( $html, 'With the admin team' ) && ! str_contains( $html, 'Download agreement PDF' ) && ! str_contains( $html, 'Mark sent' ) );
try { post( [ 'quote' => 5, 'do' => 'sent' ] ); $blocked = false; } catch ( RuntimeException $e ) { $blocked = true; }
check( 'test_rep_blocked_from_mark_sent', $blocked );
$GLOBALS['CAPS']['ivy_esign_agreements'] = true;

// 4. Mark sent goes back to the quote with a message; stage text follows
agreement( 'ready' );
$to = post( [ 'quote' => 5, 'do' => 'sent', 'ive_return' => 'https://ivyweb.test/quotes/?tfqb_quote=5' ] );
check( 'test_mark_sent_returns_to_quote', str_starts_with( $to, 'https://ivyweb.test/quotes/?tfqb_quote=5' ) && str_contains( $to, 'ive_agmsg=' ), $to );
check( 'test_mark_sent_saved', ( $GLOBALS['META'][5][ IVY_ESIGN_AGREEMENT_META ]['status'] ?? '' ) === 'sent' );
$_GET['ive_agmsg'] = 'Marked out for signature: Jeff\'s Junk.';
$html = deal_html( 'signing' );
check( 'test_signing_shows_result_and_mark_signed', str_contains( $html, 'Marked out for signature: Jeff&#039;s Junk.' ) && str_contains( $html, 'Out for signature' ) && str_contains( $html, '>Mark signed<' ) );
unset( $_GET['ive_agmsg'] );

// 5. Mark signed emails the rep (no attachment)
$GLOBALS['MAIL'] = [];
$to = post( [ 'quote' => 5, 'do' => 'signed', 'ive_return' => 'https://ivyweb.test/quotes/?tfqb_quote=5' ] );
check( 'test_signed_saved', ( $GLOBALS['META'][5][ IVY_ESIGN_AGREEMENT_META ]['status'] ?? '' ) === 'signed' );
check( 'test_signed_emails_rep_without_attachment', count( $GLOBALS['MAIL'] ) === 1 && $GLOBALS['MAIL'][0]['to'] === 'rep@trashflow.test' && empty( $GLOBALS['MAIL'][0]['attach'] ) && str_contains( $to, 'salesperson' ), json_encode( $GLOBALS['MAIL'] ) );
$html = deal_html( 'signed' );
check( 'test_signed_text', str_contains( $html, 'Signed' ) && str_contains( $html, 'stays with the admin team' ) );

// 6. A return URL to another site is ignored
agreement( 'ready' );
$to = post( [ 'quote' => 5, 'do' => 'sent', 'ive_return' => 'https://evil.test/' ] );
check( 'test_foreign_return_ignored', ! str_contains( $to, 'evil.test' ), $to );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
