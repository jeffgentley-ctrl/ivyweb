<?php
/**
 * Site Performance
 *
 *   1. Scheduled database cleanup — expired transients + old post revisions,
 *      plus a Tools page to see counts and run it on demand.
 *   2. Image quality tuning on upload — slightly smaller JPEGs with no
 *      visible difference (WP already scales down oversized uploads via
 *      big_image_size_threshold; we're not touching that here, just the
 *      compression level used when generating sizes).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// 1a. Scheduled cleanup
// ---------------------------------------------------------------------------

define( 'IVY_PERF_REVISION_DAYS', 60 ); // revisions older than this are pruned, newest revision per post is always kept

register_activation_hook( IVYWEB_PATH . 'ivyweb.php', 'ivy_perf_schedule_cleanup' );
function ivy_perf_schedule_cleanup() {
    if ( ! wp_next_scheduled( 'ivy_perf_daily_cleanup' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ivy_perf_daily_cleanup' );
    }
}
add_action( 'admin_init', 'ivy_perf_schedule_cleanup' ); // in case activation hook was missed on a previous install
add_action( 'ivy_perf_daily_cleanup', 'ivy_perf_run_cleanup' );

/**
 * Runs the actual cleanup. Returns a summary array so both the cron job and
 * the manual "Run Now" button can report what happened.
 */
function ivy_perf_run_cleanup() {
    global $wpdb;

    // Expired transients (site + regular). WordPress normally lazy-deletes
    // these the next time they're read, but on a site with lots of one-off
    // transient keys (the BambooHR feed cache, saved-filter caches, etc.)
    // plenty accumulate and just sit in wp_options unread.
    $now = time();

    $expired_transients = $wpdb->get_col( $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options}
         WHERE option_name LIKE %s AND option_value < %d",
        $wpdb->esc_like( '_transient_timeout_' ) . '%',
        $now
    ) );
    $transient_count = 0;
    foreach ( $expired_transients as $timeout_key ) {
        $key = str_replace( '_transient_timeout_', '', $timeout_key );
        if ( delete_transient( $key ) ) $transient_count++;
    }

    $expired_site_transients = $wpdb->get_col( $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options}
         WHERE option_name LIKE %s AND option_value < %d",
        $wpdb->esc_like( '_site_transient_timeout_' ) . '%',
        $now
    ) );
    $site_transient_count = 0;
    foreach ( $expired_site_transients as $timeout_key ) {
        $key = str_replace( '_site_transient_timeout_', '', $timeout_key );
        if ( delete_site_transient( $key ) ) $site_transient_count++;
    }

    // Old revisions — keep every post's single newest revision no matter
    // how old, only prune additional older ones past the retention window.
    $cutoff = gmdate( 'Y-m-d H:i:s', $now - ( IVY_PERF_REVISION_DAYS * DAY_IN_SECONDS ) );
    $old_revision_ids = $wpdb->get_col( $wpdb->prepare(
        "SELECT r.ID FROM {$wpdb->posts} r
         WHERE r.post_type = 'revision' AND r.post_date < %s
         AND r.ID NOT IN (
             SELECT MAX(r2.ID) FROM {$wpdb->posts} r2
             WHERE r2.post_type = 'revision' AND r2.post_parent = r.post_parent
         )",
        $cutoff
    ) );
    $revision_count = 0;
    foreach ( $old_revision_ids as $rev_id ) {
        if ( wp_delete_post_revision( $rev_id ) ) $revision_count++;
    }

    $summary = [
        'transients'      => $transient_count,
        'site_transients' => $site_transient_count,
        'revisions'       => $revision_count,
        'ran_at'          => current_time( 'mysql' ),
    ];
    update_option( 'ivy_perf_last_cleanup', $summary, false );
    return $summary;
}

register_deactivation_hook( IVYWEB_PATH . 'ivyweb.php', function() {
    wp_clear_scheduled_hook( 'ivy_perf_daily_cleanup' );
} );

// ---------------------------------------------------------------------------
// 1b. Tools page — counts + manual run
// ---------------------------------------------------------------------------

add_action( 'admin_menu', function() {
    add_management_page(
        'Database Cleanup',
        'Database Cleanup',
        'manage_options',
        'ivy-db-cleanup',
        'ivy_perf_render_cleanup_page'
    );
} );

function ivy_perf_render_cleanup_page() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Insufficient permissions.' );

    if ( isset( $_POST['ivy_perf_run_now'] ) && check_admin_referer( 'ivy_perf_cleanup' ) ) {
        $result = ivy_perf_run_cleanup();
        echo '<div class="notice notice-success"><p>Cleanup finished — removed ' . (int) $result['transients'] . ' expired transient(s), '
           . (int) $result['site_transients'] . ' expired site transient(s), and ' . (int) $result['revisions'] . ' old revision(s).</p></div>';
    }

    global $wpdb;
    $transient_est = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_timeout\_%'"
    );
    $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( IVY_PERF_REVISION_DAYS * DAY_IN_SECONDS ) );
    $revision_est = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->posts} r
         WHERE r.post_type = 'revision' AND r.post_date < %s
         AND r.ID NOT IN (
             SELECT MAX(r2.ID) FROM {$wpdb->posts} r2
             WHERE r2.post_type = 'revision' AND r2.post_parent = r.post_parent
         )",
        $cutoff
    ) );

    $last = get_option( 'ivy_perf_last_cleanup' );

    echo '<div class="wrap"><h1>Database Cleanup</h1>';
    echo '<p style="color:#555;max-width:700px;">Runs automatically once a day. Clears expired transients (cached data that\'s past its own expiration but hasn\'t been read since) and prunes post revisions older than ' . IVY_PERF_REVISION_DAYS . ' days — the newest revision of every post is always kept.</p>';

    echo '<table class="widefat" style="max-width:500px;margin:16px 0;"><tbody>';
    echo '<tr><td>Transient rows currently on the books (some may not be expired yet)</td><td><strong>' . number_format_i18n( $transient_est ) . '</strong></td></tr>';
    echo '<tr><td>Revisions eligible for cleanup right now</td><td><strong>' . number_format_i18n( $revision_est ) . '</strong></td></tr>';
    echo '</tbody></table>';

    if ( $last ) {
        echo '<p style="color:#666;">Last ran ' . esc_html( $last['ran_at'] ) . ' — removed ' . (int) $last['transients'] . ' transient(s), '
           . (int) $last['site_transients'] . ' site transient(s), ' . (int) $last['revisions'] . ' revision(s).</p>';
    } else {
        echo '<p style="color:#666;">Hasn\'t run yet — first automatic run is within the hour, or click below to run it now.</p>';
    }

    echo '<form method="post">';
    wp_nonce_field( 'ivy_perf_cleanup' );
    echo '<button type="submit" name="ivy_perf_run_now" value="1" class="button button-primary">Run Cleanup Now</button>';
    echo '</form></div>';
}

// ---------------------------------------------------------------------------
// 2. Lazy-loading for widget images rendered outside the normal content flow
// ---------------------------------------------------------------------------
// WordPress core already adds loading="lazy" to images inside post content
// (the_content), because that's run through wp_filter_content_tags() after
// shortcodes execute. But several dashboard widgets call do_shortcode()
// directly and echo the result outside of the_content — those images never
// pass through that filter, so they load eagerly no matter how far down
// the page they are. This adds the same attributes WP core would have,
// only to <img> tags that don't already declare a loading attribute.

function ivy_perf_lazy_load_images( $html ) {
    if ( ! is_string( $html ) || $html === '' || is_admin() ) return $html;
    return preg_replace_callback( '/<img\s+[^>]*>/i', function( $m ) {
        $tag = $m[0];
        if ( stripos( $tag, 'loading=' ) !== false ) return $tag; // already declared — leave it alone
        $attrs = ' loading="lazy" decoding="async"';
        return preg_replace( '/^<img\s/i', '<img' . $attrs . ' ', $tag, 1 );
    }, $html );
}

// ---------------------------------------------------------------------------
// 3. Image quality tuning
// ---------------------------------------------------------------------------

add_filter( 'jpeg_quality', function( $quality ) {
    return 78; // WP core default is 82 — a slightly smaller file with no visible difference for photos/screenshots
} );
add_filter( 'wp_editor_set_quality', function( $quality, $mime_type ) {
    return ( $mime_type === 'image/jpeg' ) ? 78 : $quality;
}, 10, 2 );
