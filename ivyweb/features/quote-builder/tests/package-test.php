<?php
/**
 * Plain-PHP checks for the proposal package (no WordPress needed).
 * Run: php features/quote-builder/tests/package-test.php
 */
define('ABSPATH', __DIR__);

// --- minimal WordPress stand-ins -------------------------------------------
$GLOBALS['TEST_OPTIONS'] = [];
function get_option($k, $d = false) { return $GLOBALS['TEST_OPTIONS'][$k] ?? $d; }
function apply_filters($tag, $v) { return $v; }
function add_action() {}
function add_filter() {}
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function tfqb_get_option($k, $d = null) { return $d; }

require __DIR__ . '/../includes/quote-engine.php';
require __DIR__ . '/../includes/quote-settings.php';
require __DIR__ . '/../includes/quote-html.php';
require __DIR__ . '/../includes/package-content.php';
require __DIR__ . '/../includes/package-rules.php';
require __DIR__ . '/../includes/package-settings.php';

$fails = 0;
function check(string $name, bool $ok, string $why = ''): void {
    global $fails;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $why === '' ? '' : " — $why") . "\n";
    if (!$ok) $fails++;
}

/** A saved-quote record for a new quote. $mods = [col => qty]. */
function new_rec(array $mods, bool $saas = false, array $free = []): array {
    $lic = $mods + ['alic_stations' => 1, 'is_saas' => $saas ? 1 : 0];
    $quote = tfqb_lines_from_license($lic);
    return [
        'meta'   => ['business_name' => "Jeff's Junk & Co", 'free_months' => $free + tfqb_free_month_defaults($saas), 'support_months' => $saas ? 0 : 3, 'message' => ''],
        'quote'  => $quote,
        'inputs' => ['owned' => [], 'modules' => $mods, 'is_saas' => $saas ? 1 : 0],
        'status' => 'active',
    ];
}
/** An add-on quote record. */
function addon_rec(array $owned, array $added, bool $saas = false): array {
    $quote = tfqb_addon_quote($owned, 1, $added, 0, $saas, true);
    return [
        'meta'   => ['business_name' => 'Owner Co', 'free_months' => tfqb_free_month_defaults($saas), 'support_months' => 0, 'message' => ''],
        'quote'  => $quote,
        'inputs' => ['owned' => $owned, 'modules' => $added, 'is_saas' => $saas ? 1 : 0],
        'status' => 'active',
    ];
}
function keys_in(array $plan, string $group): array {
    return array_values(array_map(fn($s) => $s['key'], array_filter($plan, fn($s) => $s['group'] === $group)));
}
function item(array $plan, string $key): ?array {
    foreach ($plan as $s) if ($s['key'] === $key) return $s;
    return null;
}
function all_text(array $s): string {
    $t = implode(' ', $s['extra']) . ' ' . implode(' ', $s['notes']);
    foreach ($s['section']['groups'] as $g) $t .= ' ' . implode(' ', $g['items']);
    return $t;
}

// --- content ---------------------------------------------------------------
$sec = tfqb_package_default_sections();
foreach (['cover', 'overview', 'trashflow', 'advanced_billing', 'payment_processing', 'routing', 'container_tracking', 'material_tracking', 'tipticket', 'offsite_backup', 'cloud', 'avs', 'teleroute', 'route_optimization', 'support'] as $k) {
    check("test_content_has_$k", isset($sec[$k]));
}
check('test_payment_processing_no_ubc', $sec['payment_processing']['title'] === 'Trash Billing Payment Processing' && stripos(json_encode($sec['payment_processing']), 'UBC') === false);
check('test_no_cheaper_language', !preg_match('/cheaper|competitor/i', json_encode($sec)));
check('test_support_has_no_pricing_block', stripos(json_encode($sec['support']), '12% of system') === false);

// --- new quote: Lite only -------------------------------------------------
$p = tfqb_package_plan(new_rec(['alic_billing_sm' => 1, 'alic_cloud' => 1]));
check('test_order_cover_quote_then_about', array_slice(array_column($p, 'key'), 0, 4) === ['cover', 'quote', 'overview', 'trashflow'], json_encode(array_column($p, 'key')));
check('test_trashflow_in_about', item($p, 'trashflow')['group'] === 'about' && item($p, 'overview')['group'] === 'about');
$tf = item($p, 'trashflow');
check('test_lite_line', $tf && stripos(all_text($tf), 'Manage up to 600 customers') !== false && $tf['extra'] === [], json_encode($tf['extra'] ?? null));
check('test_lite_drops_no_limit_bullet', $tf && stripos(all_text($tf), 'as many customers') === false);
check('test_included_set_full_price', keys_in($p, 'included') === ['support', 'offsite_backup'], json_encode(keys_in($p, 'included')));
check('test_included_tag', item($p, 'access_control') === null);
check('test_offsite_tag', item($p, 'offsite_backup')['tag'] === 'Included with your Service Contract');
check('test_no_addons_without_routing', keys_in($p, 'addon') === []);
check('test_cloud_free_line', in_array('Free for the first 3 months (90 days), then $40.00/month. You can choose not to continue after that.', item($p, 'cloud')['extra'], true), json_encode(item($p, 'cloud')['extra']));
check('test_payment_processing_own_section', item($p, 'payment_processing')['group'] === 'payments' && item($p, 'payment_processing')['tag'] === 'Add-on service');
check('test_cloud_quoted_is_getting', item($p, 'cloud')['group'] === 'getting' && item($p, 'cloud')['tag'] === 'In your quote');
check('test_support_full_price_months', str_contains(implode(' ', item($p, 'support')['extra']), 'first 3 months'));

// --- Base + Routing: add-ons ----------------------------------------------
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_routing' => 1, 'alic_cloud' => 1]));
check('test_base_keeps_no_limit', stripos(all_text(item($p, 'trashflow')), 'as many customers') !== false && stripos(all_text(item($p, 'trashflow')), 'up to 600') === false);
check('test_base_no_lite_line', !in_array('Trash Flow Lite: up to 600 customers', item($p, 'trashflow')['extra'], true));
check('test_getting_order', keys_in($p, 'getting') === ['routing', 'cloud'], json_encode(keys_in($p, 'getting')));
check('test_routing_addons', keys_in($p, 'addon') === ['avs', 'teleroute', 'route_optimization'], json_encode(keys_in($p, 'addon')));
check('test_addon_tag', item($p, 'avs')['tag'] === 'Suggested add-on · not included');
check('test_routing_no_notes', item($p, 'routing')['notes'] === []);
check('test_route_trial_zero_no_trial_text', stripos(all_text(item($p, 'route_optimization')), 'free for') === false);
check('test_requires_note_on_addon', in_array('Routing and AVS required for TeleRoute.', item($p, 'teleroute')['notes'], true));
check('test_tag_text_exact_no_marker', stripos(all_text(item($p, 'trashflow')), '{not lite}') === false);

// --- AVS quoted, route trial months --------------------------------------
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_routing' => 1, 'alic_avs' => 1, 'alic_cloud' => 1], false, ['alic_route_op' => 2]));
check('test_avs_quoted_in_getting', in_array('avs', keys_in($p, 'getting'), true) && !in_array('avs', keys_in($p, 'addon'), true));
check('test_avs_free_months', in_array('First 2 months included.', item($p, 'avs')['extra'], true), json_encode(item($p, 'avs')['extra']));
check('test_routing_no_notes_quoted', item($p, 'routing')['notes'] === []);
check('test_route_trial_text', in_array('Try it free for 2 months.', item($p, 'route_optimization')['extra'], true), json_encode(item($p, 'route_optimization')['extra']));

$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_routing' => 1, 'alic_avs' => 1, 'alic_tr' => 1]));
check('test_requires_hidden_when_met', !in_array('Routing and AVS required for TeleRoute.', item($p, 'teleroute')['notes'], true));

// --- pair notes both ways -------------------------------------------------
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_com_billing' => 1, 'alic_con_tracking' => 1]));
check('test_pair_works_with', in_array('Works with your Container Tracking for comprehensive container operations management. Both are on this quote.', item($p, 'advanced_billing')['notes'], true));
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_com_billing' => 1]));
check('test_pair_pitch', in_array('Pair Advanced Billing with Container Tracking for comprehensive container operations management.', item($p, 'advanced_billing')['notes'], true));

// --- scales, specialized lines -------------------------------------------
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_scales' => 2, 'alic_accounting' => 1, 'alic_nyreport' => 1]));
check('test_scales_show_tipticket_once', keys_in($p, 'getting') === ['tipticket'], json_encode(keys_in($p, 'getting')));

// --- Cloud not on quote / 0 free months ----------------------------------
$p = tfqb_package_plan(new_rec(['alic_base' => 1]));
check('test_cloud_unticked_is_addon', in_array('cloud', keys_in($p, 'addon'), true) && !in_array('cloud', keys_in($p, 'included'), true));
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_cloud' => 1], false, ['alic_cloud' => 0]));
check('test_cloud_zero_free_no_free_text', stripos(implode(' ', item($p, 'cloud')['extra']), 'free') === false, json_encode(item($p, 'cloud')['extra']));

// --- SaaS -----------------------------------------------------------------
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_cloud' => 1], true));
check('test_saas_offsite_included', in_array('offsite_backup', keys_in($p, 'included'), true));
check('test_saas_support_tag', item($p, 'support')['tag'] === 'Included with your subscription');
check('test_saas_cloud_free', in_array('Free for the first 2 months (60 days), then $40.00/month. You can choose not to continue after that.', item($p, 'cloud')['extra'], true), json_encode(item($p, 'cloud')['extra']));

// --- add-on quotes --------------------------------------------------------
$p = tfqb_package_plan(addon_rec(['alic_base' => 1, 'alic_avs' => 1], ['alic_routing' => 1]));
check('test_addon_quote_groups', array_column($p, 'key') === ['cover', 'quote', 'routing', 'teleroute', 'route_optimization'], json_encode(array_column($p, 'key')));
check('test_addon_owned_avs_not_offered', item($p, 'avs') === null);
check('test_addon_routing_no_notes', item($p, 'routing')['notes'] === []);
$p = tfqb_package_plan(addon_rec(['alic_base' => 1, 'alic_routing' => 1], ['alic_tr' => 2]));
check('test_addon_owned_routing_offers_rest', keys_in($p, 'getting') === ['teleroute'] && keys_in($p, 'addon') === ['avs', 'route_optimization'], json_encode([keys_in($p, 'getting'), keys_in($p, 'addon')]));
$p = tfqb_package_plan(addon_rec(['alic_billing_sm' => 1], ['alic_base' => 1]));
check('test_lite_upgrade_shows_trashflow_without_lite_line', ($tf = item($p, 'trashflow')) && $tf['extra'] === [] && stripos(all_text($tf), 'as many customers') !== false);

// --- admin switches -------------------------------------------------------
$GLOBALS['TEST_OPTIONS']['tfqb_package_text'] = ['tipticket' => ['enabled' => false], 'cloud' => ['intro' => '', 'groups' => []]];
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_cloud' => 1]));
check('test_disabled_section_omitted', item($p, 'tipticket') === null);
check('test_empty_section_omitted', item($p, 'cloud') === null);
$GLOBALS['TEST_OPTIONS']['tfqb_package_text'] = ['avs' => ['title' => 'AVS (edited)']];
$p = tfqb_package_plan(new_rec(['alic_base' => 1, 'alic_routing' => 1]));
check('test_admin_edit_used', item($p, 'avs')['section']['title'] === 'AVS (edited)');
$GLOBALS['TEST_OPTIONS'] = [];

// --- settings text round trip ----------------------------------------------
foreach (tfqb_package_default_sections() as $k => $sx) {
    if ($sx['groups']) {
        check("test_groups_round_trip_$k", tfqb_package_text_to_groups(tfqb_package_groups_to_text($sx['groups'])) === $sx['groups']);
    }
}
check('test_groups_parse_loose', tfqb_package_text_to_groups("- a\n\n## H\n• b\n* c") === [['head' => '', 'items' => ['a']], ['head' => 'H', 'items' => ['b', 'c']]]);

echo $fails ? "\n$fails FAILED\n" : "\nALL PASS\n";
exit($fails ? 1 : 0);
