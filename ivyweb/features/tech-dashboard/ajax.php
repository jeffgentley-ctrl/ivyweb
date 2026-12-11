<?php
/**
 * ITD — AJAX handlers
 */
defined( 'ABSPATH' ) || exit;

// Logged-in only. These used to also be registered as wp_ajax_nopriv_*,
// which let logged-out visitors (bots included) hit every endpoint and
// open connections to cronus/rhea/cloud01-04. The site forces login
// (core/wp-tweaks.php), so no legitimate viewer of this page is logged out.
$itd_ajax_actions = [
    'itd_dashboard_all','itd_known_bugs',
    'itd_bulk_email','itd_cloud_search',
    'itd_tr_licenses','itd_reset_licenses','itd_tr_activity',
];

foreach ($itd_ajax_actions as $action) {
    add_action('wp_ajax_'.$action, "itd_ajax_{$action}");
}

// ── Combined, cached dashboard payload ────────────────────────
// The page used to fire 11 separate admin-ajax requests every refresh
// (each one a full WordPress boot + its own DB connection), per open tab.
// Now it makes one request, and the result is cached server-side for
// ITD_DASH_CACHE_TTL seconds and shared by every viewer — so 1 or 20 open
// tabs cost the same: one set of queries per minute at most.
//
// A lock keeps two requests from rebuilding at the same time; whoever
// loses the race gets the previous (slightly stale) copy instead of
// running the queries again.
defined('ITD_DASH_CACHE_TTL') || define('ITD_DASH_CACHE_TTL', 60);

function itd_get_dashboard_all(): array {
    $cache = get_transient('itd_dash_cache');
    $fresh = is_array($cache) && (time() - (int)$cache['t']) < ITD_DASH_CACHE_TTL;
    if ($fresh) return $cache['data'];

    if (is_array($cache) && get_transient('itd_dash_lock')) {
        return $cache['data']; // someone else is rebuilding — serve stale
    }
    set_transient('itd_dash_lock', 1, 60);

    $cloud = [];
    foreach (itd_cloud_servers() as $server) {
        $cloud[$server] = itd_get_cloud_processes($server);
    }
    $data = [
        'server_status'  => itd_get_server_status(),
        'tech_board'     => itd_get_tech_board(),
        'phone_status'   => itd_get_phone_status(),
        'email_pipeline' => itd_get_email_pipeline(),
        'routeopt'       => itd_get_routeopt(),
        'cloud'          => $cloud,
        'generated_at'   => time(),
    ];

    // Kept for 10 min so there's always a stale copy to fall back on;
    // "fresh" is decided by the timestamp above, not by expiry.
    set_transient('itd_dash_cache', ['t' => time(), 'data' => $data], 10 * MINUTE_IN_SECONDS);
    delete_transient('itd_dash_lock');
    return $data;
}
function itd_ajax_itd_dashboard_all(): void { itd_verify_nonce(); itd_json(itd_get_dashboard_all()); }

// Known Bugs is loaded on its own, only when the panel is opened (see
// itd_get_known_bugs() in data.php for the caching).
function itd_ajax_itd_known_bugs(): void { itd_verify_nonce(); itd_json(itd_get_known_bugs(!empty($_POST['force']))); }

// Cloud backup restore — options/start/status are called by the logged-in
// browser (gated below by itd_user_can_cloud_backup()). "run" is the actual
// background worker: itd_cloud_backup_start() in cloud-backup.php fires it
// as a non-blocking self-request with no session/cookies attached, so it
// can't be gated with current_user_can() — its own gate is "does this
// job_id exist and is it still in 'starting' status" (see itd_cloud_backup_run()).
// It's registered for both logged-in and nopriv since it's not certain this
// host forwards auth cookies on that self-request.
add_action('wp_ajax_itd_cloud_backup_options', 'itd_ajax_itd_cloud_backup_options');
add_action('wp_ajax_itd_cloud_backup_start',   'itd_ajax_itd_cloud_backup_start');
add_action('wp_ajax_itd_cloud_backup_status',  'itd_ajax_itd_cloud_backup_status');
add_action('wp_ajax_itd_cloud_backup_run',        'itd_ajax_itd_cloud_backup_run');
add_action('wp_ajax_nopriv_itd_cloud_backup_run', 'itd_ajax_itd_cloud_backup_run');

function itd_verify_nonce(): void {
    if (!check_ajax_referer('itd_nonce','nonce',false)) wp_send_json_error(['message'=>'Invalid nonce.'],403);
}
function itd_json(mixed $data): void { wp_send_json_success($data); }

// Cloud Backup Loader gate — was hardcoded to manage_options (full site
// admin), which meant the only way to hand it to a non-admin role (e.g.
// Tech) was through the full User Role Editor screen, and doing so also
// granted that role every other admin-only capability. tech_cloud_backup
// is a dedicated cap for just this feature; it shows up under "Tech Tools"
// in Access Control (see core/roles.php for the one-time migration that
// seeds it onto whichever role currently relies on manage_options here).
function itd_user_can_cloud_backup(): bool {
    return current_user_can('manage_options') || current_user_can('tech_cloud_backup');
}


function itd_ajax_itd_bulk_email(): void {
    itd_verify_nonce();
    itd_json(itd_get_bulk_email(absint($_POST['hauler_id'] ?? 0)));
}

function itd_ajax_itd_cloud_search(): void {
    itd_verify_nonce();
    $u = sanitize_text_field($_POST['username'] ?? '');
    if ($u==='') wp_send_json_error(['message'=>'No username provided.'],400);
    itd_json(itd_search_cloud_user($u));
}
function itd_ajax_itd_tr_licenses(): void {
    itd_verify_nonce();
    itd_json(itd_get_tr_licenses(absint($_POST['hauler_id']??0)));
}
function itd_ajax_itd_reset_licenses(): void {
    itd_verify_nonce();
    itd_json(itd_reset_tr_licenses(absint($_POST['hauler_id']??0)));
}
function itd_ajax_itd_tr_activity(): void {
    itd_verify_nonce();
    itd_json(itd_get_tr_activity(sanitize_text_field($_POST['hauler_id']??'')));
}

function itd_ajax_itd_cloud_backup_options(): void {
    itd_verify_nonce();
    if (!itd_user_can_cloud_backup()) wp_send_json_error(['message'=>'Not allowed.'],403);
    itd_json(itd_get_cloud_backup_options());
}
function itd_ajax_itd_cloud_backup_start(): void {
    itd_verify_nonce();
    if (!itd_user_can_cloud_backup()) wp_send_json_error(['message'=>'Not allowed.'],403);
    $hauler = absint($_POST['hauler'] ?? 0);
    $user   = absint($_POST['user']   ?? 0);
    $skip   = ($_POST['skip_images'] ?? '') === 'Y';
    itd_json(itd_cloud_backup_start($hauler, $user, $skip));
}
function itd_ajax_itd_cloud_backup_status(): void {
    itd_verify_nonce();
    if (!itd_user_can_cloud_backup()) wp_send_json_error(['message'=>'Not allowed.'],403);
    $job_id = sanitize_text_field($_POST['job_id'] ?? '');
    if ($job_id === '') wp_send_json_error(['message'=>'No job specified.'],400);
    itd_json(itd_cloud_backup_status($job_id));
}
// No itd_verify_nonce()/itd_user_can_cloud_backup() here on purpose — this
// is the fire-and-forget worker request itd_cloud_backup_start() sends to
// itself server-side, with no nonce and (likely) no session cookies. Its
// only gate is that the job_id must already exist in 'starting' status
// (enforced inside itd_cloud_backup_run() itself), which only a prior,
// already-authenticated call to itd_cloud_backup_start() could have created.
function itd_ajax_itd_cloud_backup_run(): void {
    $job_id = sanitize_text_field($_POST['job_id'] ?? '');
    if ($job_id !== '') itd_cloud_backup_run($job_id);
    wp_die();
}
