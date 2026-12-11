<?php
/**
 * Handles spotlight rotation.
 *
 * Rotation is lazy: checked on every shortcode render so it works on
 * low-traffic sites without relying solely on WP-Cron. WP-Cron fires
 * hourly as a backstop and to update the stored state even if no one
 * visits the front end.
 *
 * Option shape:
 *   ivy_hauler_current  => [ 'post_id' => int, 'start' => timestamp ]
 *   ivy_hauler_duration => int (days, default 7)
 */
if ( class_exists( 'Ivy_Hauler_Rotation' ) ) return;

class Ivy_Hauler_Rotation {

    public function __construct() {
        register_activation_hook( IVY_HAULER_FILE,   array( $this, 'on_activate' ) );
        register_deactivation_hook( IVY_HAULER_FILE, array( $this, 'on_deactivate' ) );
        add_action( 'ivy_hauler_cron_rotate', array( $this, 'cron_rotate' ) );
    }

    /* ── Cron scheduling ───────────────────────────────────────────────── */

    public function on_activate() {
        if ( ! wp_next_scheduled( 'ivy_hauler_cron_rotate' ) ) {
            wp_schedule_event( time(), 'hourly', 'ivy_hauler_cron_rotate' );
        }
    }

    public function on_deactivate() {
        wp_clear_scheduled_hook( 'ivy_hauler_cron_rotate' );
    }

    /** Called by WP-Cron hourly. */
    public function cron_rotate() {
        self::get_current_hauler(); // lazy check handles the advance
    }

    /* ── Public API ────────────────────────────────────────────────────── */

    /**
     * Returns the current spotlight post ID.
     * Advances automatically if the duration has expired or the post
     * is no longer published. Returns null when no haulers exist.
     */
    public static function get_current_hauler() {
        $current  = get_option( 'ivy_hauler_current', array() );
        $duration = max( 1, (int) get_option( 'ivy_hauler_duration', 7 ) );

        // Nothing set yet — pick first published hauler
        if ( empty( $current['post_id'] ) || empty( $current['start'] ) ) {
            return self::advance( null );
        }

        // Post no longer published?
        $post = get_post( (int) $current['post_id'] );
        if ( ! $post || 'publish' !== $post->post_status ) {
            return self::advance( (int) $current['post_id'] );
        }

        // Duration elapsed?
        $elapsed_days = ( time() - (int) $current['start'] ) / DAY_IN_SECONDS;
        if ( $elapsed_days >= $duration ) {
            return self::advance( (int) $current['post_id'] );
        }

        return (int) $current['post_id'];
    }

    /**
     * Picks the next published hauler after $after_id (wraps to first).
     * Respects the admin-set rotation order. Saves result and returns new post ID.
     */
    public static function advance( $after_id ) {
        // All published hauler IDs
        $all_ids = get_posts( array(
            'post_type'      => 'hauler',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ) );

        if ( empty( $all_ids ) ) {
            delete_option( 'ivy_hauler_current' );
            return null;
        }

        // Build ordered list: admin-saved order first, then any new haulers appended
        $saved_order = (array) get_option( 'ivy_hauler_rotation_order', array() );
        $ids = array();
        foreach ( $saved_order as $sid ) {
            $sid = (int) $sid;
            if ( in_array( $sid, array_map( 'intval', $all_ids ), true ) ) {
                $ids[] = $sid;
            }
        }
        foreach ( $all_ids as $hid ) {
            if ( ! in_array( (int) $hid, $ids, true ) ) {
                $ids[] = (int) $hid;
            }
        }

        $next_id = $ids[0]; // default: wrap to first

        if ( $after_id ) {
            $idx = array_search( (int) $after_id, $ids, true );
            if ( false !== $idx && isset( $ids[ $idx + 1 ] ) ) {
                $next_id = $ids[ $idx + 1 ];
            }
        }

        update_option( 'ivy_hauler_current', array(
            'post_id' => (int) $next_id,
            'start'   => time(),
        ) );

        return (int) $next_id;
    }

    /**
     * Admin-triggered manual advance — skips straight to next hauler.
     */
    public static function force_advance() {
        $current = get_option( 'ivy_hauler_current', array() );
        return self::advance( isset( $current['post_id'] ) ? (int) $current['post_id'] : null );
    }
}
