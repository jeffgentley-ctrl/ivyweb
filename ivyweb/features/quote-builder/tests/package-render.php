<?php
/**
 * Render sample proposal packages to PDF without WordPress.
 * Run: php features/quote-builder/tests/package-render.php <out-dir>
 * Writes one PDF per scenario, for checking the layout by eye.
 */
define('ABSPATH', __DIR__);
define('TFQB_DIR', dirname(__DIR__) . '/');
define('TFQB_URL', 'https://ivyweb.test/features/quote-builder/');
define('IVYWEB_PATH', dirname(__DIR__, 3) . '/');
define('DAY_IN_SECONDS', 86400);
$OUT = rtrim($argv[1] ?? sys_get_temp_dir() . '/pkg', '/');
@mkdir($OUT, 0777, true);
@mkdir($OUT . '/cache', 0777, true);

// --- minimal WordPress stand-ins -------------------------------------------
function get_option($k, $d = false) { return $d; }
function apply_filters($tag, $v) { return $v; }
function add_action() {}
function add_filter() {}
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function esc_url($s) { return (string)$s; }
function wp_unslash($s) { return $s; }
function sanitize_text_field($s) { return trim((string)$s); }
function sanitize_textarea_field($s) { return trim((string)$s); }
function get_user_meta() { return ''; }
function get_current_user_id() { return 1; }
function wp_get_attachment_url() { return ''; }
function trailingslashit($s) { return rtrim($s, '/\\') . '/'; }
function wp_upload_dir() { global $OUT; return ['basedir' => $OUT . '/cache', 'baseurl' => 'https://ivyweb.test/uploads']; }
function wp_mkdir_p($d) { return is_dir($d) || mkdir($d, 0777, true); }
function set_url_scheme($u) { return $u; }
function wp_check_filetype($p) { return ['type' => str_ends_with($p, '.png') ? 'image/png' : 'image/jpeg']; }
function wp_get_current_user() { return null; }

require TFQB_DIR . 'includes/functions.php';
require TFQB_DIR . 'includes/quote-engine.php';
require TFQB_DIR . 'includes/quote-settings.php';
require TFQB_DIR . 'includes/quote-html.php';
require TFQB_DIR . 'includes/quote-pdf.php';
require TFQB_DIR . 'includes/package-content.php';
require TFQB_DIR . 'includes/package-rules.php';
require TFQB_DIR . 'includes/package-html.php';

function sample_rec(array $mods, bool $saas, string $business, string $message, array $owned = []): array {
    $isAddon = tfqb_has_owned($owned);
    $quote = $isAddon
        ? tfqb_addon_quote($owned, 1, $mods, 0, $saas, true)
        : tfqb_lines_from_license($mods + ['alic_stations' => 2, 'is_saas' => $saas ? 1 : 0]);
    $ts = strtotime('2026-12-10 10:00');
    return [
        'meta' => [
            'business_name' => $business, 'contact_name' => 'Pat', 'address' => "12 Depot St\nBarre, VT 05641",
            'message' => $message, 'salesperson' => 'Jeff G', 'sales_title' => 'Sales Consultant',
            'sales_phone' => '802-555-5199', 'sales_email' => 'jeff@trashflow.com',
            'generated_at' => date('M j, Y g:ia', $ts), 'created_ts' => $ts, 'expires_ts' => $ts + 90 * 86400,
            'expires_label' => date('M j, Y', $ts + 90 * 86400), 'quote_no' => 'TF-261210-67705',
            'free_months' => tfqb_free_month_defaults($saas), 'sheet' => tfqb_sheet_defaults($saas),
            'support_months' => ($saas || $isAddon) ? 0 : 3,
        ],
        'quote' => $quote,
        'inputs' => ['owned' => $owned, 'modules' => $mods, 'is_saas' => $saas ? 1 : 0],
        'status' => 'active',
    ];
}

$scenarios = [
    'base-routing' => sample_rec(['alic_base' => 1, 'alic_com_billing' => 1, 'alic_routing' => 1, 'alic_con_tracking' => 1, 'alic_cloud' => 1], false, "Jeff's Junk & Hauling", ''),
    'lite' => sample_rec(['alic_billing_sm' => 1, 'alic_cloud' => 1], false, 'Green Mountain Disposal', ''),
    'saas-everything' => sample_rec(['alic_base' => 1, 'alic_com_billing' => 1, 'alic_routing' => 1, 'alic_con_tracking' => 1, 'alic_mattrack' => 1, 'alic_landfill' => 1, 'alic_scales' => 1, 'alic_tr' => 3, 'alic_avs' => 1, 'alic_route_op' => 1, 'alic_cloud' => 1], true, 'Northeast Waste Systems', ''),
    'addon-routing' => sample_rec(['alic_routing' => 1], false, 'Owner Co', '', ['alic_base' => 1, 'alic_cloud' => 1]),
];
$only = $argv[2] ?? '';
foreach ($scenarios as $name => $rec) {
    if ($only !== '' && $name !== $only) continue;
    $t = microtime(true);
    $pdf = tfqb_package_pdf($rec);
    file_put_contents("$OUT/$name.pdf", $pdf);
    file_put_contents("$OUT/$name.html", tfqb_pdf_document(tfqb_package_html($rec), $name, tfqb_package_css()));
    printf("%-16s %6d bytes  %.1fs\n", $name, strlen($pdf), microtime(true) - $t);
}
