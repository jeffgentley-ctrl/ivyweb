<?php
/**
 * Plain-PHP checks for deal stages (no WordPress needed).
 * Run: php features/quote-builder/tests/deal-test.php
 */
define('ABSPATH', __DIR__);
function add_action() {}
function add_filter() {}
require __DIR__ . '/../includes/deal.php';

$fails = 0;
function check(string $name, bool $ok, string $why = ''): void {
    global $fails;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $why === '' ? '' : " — $why") . "\n";
    if (!$ok) $fails++;
}
check('test_new_quote_is_quoted', tfqb_deal_stage_from('active', null, 0) === 'quoted');
check('test_emailed_is_sent', tfqb_deal_stage_from('active', null, 2) === 'sent');
check('test_expired', tfqb_deal_stage_from('expired', null, 1) === 'expired');
check('test_superseded', tfqb_deal_stage_from('superseded', null, 0) === 'superseded');
check('test_ready_is_accepted', tfqb_deal_stage_from('accepted', ['status' => 'ready'], 1) === 'accepted');
check('test_sent_is_signing', tfqb_deal_stage_from('accepted', ['status' => 'sent'], 1) === 'signing');
check('test_signed', tfqb_deal_stage_from('accepted', ['status' => 'signed'], 0) === 'signed');
check('test_cancelled', tfqb_deal_stage_from('accepted', ['status' => 'cancelled'], 0) === 'cancelled');
check('test_agreement_beats_expiry', tfqb_deal_stage_from('expired', ['status' => 'sent'], 0) === 'signing');
check('test_filter_closed', tfqb_deal_in_filter('expired', 'closed') && tfqb_deal_in_filter('cancelled', 'closed') && !tfqb_deal_in_filter('signed', 'closed'));
check('test_filter_all', tfqb_deal_in_filter('signing', ''));
check('test_label_ready', tfqb_deal_stage_label('accepted') === 'Accepted · ready to send');
echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
