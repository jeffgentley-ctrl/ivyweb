<?php
/**
 * Handles view tracking, reactions, and the leaderboard.
 *
 * DB table: {prefix}hauler_views
 *   id         bigint  PK auto-increment
 *   post_id    bigint  hauler post ID
 *   user_id    bigint  WP user ID
 *   viewed_at  datetime
 *   UNIQUE KEY (post_id, user_id) — one row per user per hauler
 *
 * Post meta:
 *   ivy_hauler_reactions  array of user IDs who reacted
 */
class Ivy_Hauler_Engagement {

    const DB_VERSION     = '1';
    const DB_VERSION_KEY = 'ivy_hauler_db_version';

    public function __construct() {
        if ( ! ivy_hauler_feature_enabled( 'engagement' ) ) return;
        add_action( 'wp_ajax_ivy_log_view',        array( $this, 'ajax_log_view' ) );
        add_action( 'wp_ajax_ivy_toggle_reaction', array( $this, 'ajax_toggle_reaction' ) );
        add_action( 'wp_enqueue_scripts',          array( $this, 'enqueue_frontend' ) );
    }

    /* ── Table management ───────────────────────────────────────────────── */

    public static function create_table() {
        global $wpdb;
        $table           = self::table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            post_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            viewed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_hauler (post_id,user_id),
            KEY user_id (user_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( self::DB_VERSION_KEY, self::DB_VERSION );
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'hauler_views';
    }

    /* ── Enqueue ────────────────────────────────────────────────────────── */

    public function enqueue_frontend() {
        if ( ! is_user_logged_in() ) return;
        wp_enqueue_script(
            'ivy-engagement',
            IVY_HAULER_URL . 'assets/js/engagement.js',
            array( 'jquery' ),
            '2.0.0',
            true
        );
        wp_localize_script( 'ivy-engagement', 'ivyHauler', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'ivy_hauler_engagement' ),
            'userId'  => get_current_user_id(),
        ) );
    }

    /* ── AJAX: log view ─────────────────────────────────────────────────── */

    public function ajax_log_view() {
        check_ajax_referer( 'ivy_hauler_engagement', 'nonce' );
        if ( ! is_user_logged_in() ) wp_send_json_error( 'Not logged in.' );

        $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
        $user_id = get_current_user_id();

        if ( ! $post_id || 'hauler' !== get_post_type( $post_id ) ) {
            wp_send_json_error( 'Invalid post.' );
        }

        self::log_view( $post_id, $user_id );

        wp_send_json_success( array(
            'views'        => self::get_view_count( $post_id ),
            'userViews'    => self::get_user_view_count( $user_id ),
            'totalHaulers' => self::get_total_published(),
        ) );
    }

    /* ── AJAX: toggle reaction ──────────────────────────────────────────── */

    public function ajax_toggle_reaction() {
        check_ajax_referer( 'ivy_hauler_engagement', 'nonce' );
        if ( ! is_user_logged_in() ) wp_send_json_error( 'Not logged in.' );

        $post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
        $user_id = get_current_user_id();

        if ( ! $post_id || 'hauler' !== get_post_type( $post_id ) ) {
            wp_send_json_error( 'Invalid post.' );
        }

        $reacted = self::toggle_reaction( $post_id, $user_id );

        wp_send_json_success( array(
            'reacted'       => $reacted,
            'reactionCount' => self::get_reaction_count( $post_id ),
        ) );
    }

    /* ── Data: views ────────────────────────────────────────────────────── */

    public static function log_view( $post_id, $user_id ) {
        global $wpdb;
        $wpdb->query( $wpdb->prepare(
            'INSERT IGNORE INTO ' . self::table() . ' (post_id, user_id) VALUES (%d, %d)',
            $post_id, $user_id
        ) );
    }

    public static function get_view_count( $post_id ) {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE post_id = %d',
            $post_id
        ) );
    }

    public static function get_user_view_count( $user_id ) {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE user_id = %d',
            $user_id
        ) );
    }

    public static function has_user_viewed( $post_id, $user_id ) {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            'SELECT COUNT(*) FROM ' . self::table() . ' WHERE post_id = %d AND user_id = %d',
            $post_id, $user_id
        ) );
    }

    public static function get_total_published() {
        $counts = wp_count_posts( 'hauler' );
        return isset( $counts->publish ) ? (int) $counts->publish : 0;
    }

    /* ── Data: reactions ────────────────────────────────────────────────── */

    public static function toggle_reaction( $post_id, $user_id ) {
        $reactions = get_post_meta( $post_id, 'ivy_hauler_reactions', true );
        if ( ! is_array( $reactions ) ) $reactions = array();

        $idx = array_search( (int) $user_id, $reactions, true );
        if ( false !== $idx ) {
            array_splice( $reactions, $idx, 1 );
            $reacted = false;
        } else {
            $reactions[] = (int) $user_id;
            $reacted     = true;
        }

        update_post_meta( $post_id, 'ivy_hauler_reactions', $reactions );
        return $reacted;
    }

    public static function get_reaction_count( $post_id ) {
        $r = get_post_meta( $post_id, 'ivy_hauler_reactions', true );
        return is_array( $r ) ? count( $r ) : 0;
    }

    public static function user_has_reacted( $post_id, $user_id ) {
        $r = get_post_meta( $post_id, 'ivy_hauler_reactions', true );
        return is_array( $r ) && in_array( (int) $user_id, $r, true );
    }

    /* ── Data: leaderboard ──────────────────────────────────────────────── */

    /**
     * Returns top $limit users by unique haulers viewed.
     * Each row: [ 'user_id' => int, 'view_count' => int ]
     */
    public static function get_leaderboard( $limit = 10 ) {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            'SELECT user_id, COUNT(*) AS view_count
             FROM ' . self::table() . '
             GROUP BY user_id
             ORDER BY view_count DESC, MIN(viewed_at) ASC
             LIMIT %d',
            (int) $limit
        ), ARRAY_A );
    }

}
