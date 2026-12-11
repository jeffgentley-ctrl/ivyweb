<?php
/**
 * Tech Tools — init.php
 *
 * Standalone shortcodes converted from WPCode snippets.
 *
 * Shortcodes registered:
 *   [ivy_db_dashboard]      — grouped database listing (wizard server)
 *   [ivy_bulk_email_status] — bulk email jobs (Rhea, last 3 days)
 *   [ivy_email_pipeline]    — email pending/sent stats (Cronus)
 *   [ivy_dragoon_status]    — Send Data to Web file queue (SSH to Dragoon)
 *   [ivy_tr_licenses]       — TeleRoute license table (all haulers)
 *   [ivy_cloud_status]      — Cloud server process list (form, select server)
 *   [ivy_routeopt_queue]    — RouteOpt batch queue
 *   [ivy_tr_activity]       — TeleRoute activity lookup by hauler ID
 *   [ivy_reset_licenses]    — TeleRoute license reset form
 */
defined( 'ABSPATH' ) || exit;

$itd_shortcodes = [
    'db-dashboard',
    'bulk-email-status',
    'email-pipeline',
    'dragoon-status',
    'tr-licenses',
    'cloud-status',
    'routeopt-queue',
    'tr-activity',
    'reset-licenses',
];

foreach ( $itd_shortcodes as $sc ) {
    require_once __DIR__ . "/shortcodes/{$sc}.php";
}
