<?php
/**
 * Hauler Map — init.php
 *
 * Leaflet map of active customers from the holdlist2 database (cronus).
 * DB login: the 'holdlist' entry of IVYWEB_DB_CREDENTIALS in wp-config.php
 * (same login the Tech Dashboard / Sales Summary use).
 * Shortcode: [hauler_map]
 * Admin settings: Settings → Ivy Hauler Map
 */
defined( 'ABSPATH' ) || exit;

// ─────────────────────────────────────────────
// Enqueue scripts & styles (shortcode pages only)
// ─────────────────────────────────────────────
add_action( 'wp_enqueue_scripts', function () {
    global $post;
    if ( ! is_a( $post, 'WP_Post' ) || ! has_shortcode( $post->post_content, 'hauler_map' ) ) return;

    $url = IVYWEB_URL . 'features/hauler-map/assets/';
    $v   = IVYWEB_VERSION;

    wp_enqueue_style(  'leaflet-css',      'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4' );
    wp_enqueue_script( 'leaflet-js',       'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',  [], '1.9.4', true );
    wp_enqueue_style(  'customer-map-css', $url . 'map-style.css', [], $v );
    wp_enqueue_script( 'customer-map-js',  $url . 'map-init.js', [ 'leaflet-js' ], $v, true );

    wp_localize_script( 'customer-map-js', 'CustomerMapConfig', [
        'apiUrl'       => rest_url( 'custom/v1/customers' ),
        'nonce'        => wp_create_nonce( 'wp_rest' ),
        'statusColors' => ihmap_status_colors(),
    ] );
} );

// ─────────────────────────────────────────────
// REST API endpoint
// ─────────────────────────────────────────────
add_action( 'rest_api_init', function () {
    register_rest_route( 'custom/v1', '/customers', [
        'methods'             => 'GET',
        'callback'            => 'ihmap_get_data',
        // Logged-in users only. Was __return_true, which let anyone (no login)
        // pull the customer list — the site's forced login doesn't cover the
        // REST API. map-init.js already sends the X-WP-Nonce header, so
        // logged-in viewers are recognised.
        'permission_callback' => 'is_user_logged_in',
    ] );
} );

function ihmap_get_data() {
    $opts = get_option( 'customer_map_settings', [] );

    $creds    = ( defined( 'IVYWEB_DB_CREDENTIALS' ) && is_array( IVYWEB_DB_CREDENTIALS ) )
        ? ( IVYWEB_DB_CREDENTIALS['holdlist'] ?? [] )
        : [];
    $db_host  = $creds['host'] ?? '';
    $db_name  = $creds['db']   ?? '';
    $db_user  = $creds['user'] ?? '';
    $db_pass  = $creds['pass'] ?? '';
    $db_table = sanitize_text_field( $opts['db_table'] ?? 'Customers' );

    if ( ! $db_host || ! $db_name || ! $db_user || ! $db_table ) {
        return new WP_Error(
            'missing_config',
            "Ivy Hauler Map: database not configured — add the 'holdlist' entry to IVYWEB_DB_CREDENTIALS in wp-config.php.",
            [ 'status' => 500 ]
        );
    }

    $external_db = new wpdb( $db_user, $db_pass, $db_name, $db_host );
    $external_db->suppress_errors( true );

    $rows = $external_db->get_results(
        "SELECT lat_coord, lng_coord, name,
                ship_addr_city, ship_addr_state, live_date
         FROM `{$db_table}`
         WHERE active = 1
           AND deleted = 0
           AND type = 2
           AND NULLIF(saledate, '1980-12-31') IS NOT NULL
           AND customerstatus = 'OK'
           AND productstatus NOT IN ('Returned', 'Switched')",
        ARRAY_A
    );

    if ( $external_db->last_error ) {
        return new WP_Error( 'db_error', 'Could not query customer data.', [ 'status' => 500 ] );
    }

    $sentinel = '1980-12-31';
    $results  = [];

    foreach ( $rows as $row ) {
        if ( empty( $row['lat_coord'] ) || empty( $row['lng_coord'] ) ) continue;

        $is_live = ! empty( $row['live_date'] ) && strpos( $row['live_date'], $sentinel ) === false;

        $results[] = [
            'lat'    => $row['lat_coord'],
            'lng'    => $row['lng_coord'],
            'name'   => $row['name'],
            'city'   => $row['ship_addr_city'],
            'state'  => $row['ship_addr_state'],
            'status' => $is_live ? 'live' : 'active',
        ];
    }

    return rest_ensure_response( $results );
}

// ─────────────────────────────────────────────
// Helper: status → color map
// ─────────────────────────────────────────────
function ihmap_status_colors(): array {
    $opts   = get_option( 'customer_map_settings', [] );
    $raw    = $opts['status_colors'] ?? '';
    $colors = [];

    foreach ( explode( "\n", $raw ) as $line ) {
        $line = trim( $line );
        if ( ! $line ) continue;
        $parts = array_map( 'trim', explode( '=', $line, 2 ) );
        if ( count( $parts ) === 2 && $parts[0] && $parts[1] ) {
            $colors[ strtolower( $parts[0] ) ] = $parts[1];
        }
    }

    if ( empty( $colors ) ) {
        $colors = [
            'live'   => '#22c55e',
            'active' => '#3b82f6',
        ];
    }

    return $colors;
}

// ─────────────────────────────────────────────
// Shortcode [hauler_map]
// ─────────────────────────────────────────────
add_shortcode( 'hauler_map', function () {
    ob_start(); ?>
    <div id="customer-map-wrap">
        <div id="customer-map-title">Hauler Map</div>
        <div id="customer-map-controls"></div>
        <div id="map"></div>
    </div>
    <?php
    return ob_get_clean();
} );

// ─────────────────────────────────────────────
// Admin settings page
// ─────────────────────────────────────────────
// Priority 20 — same fix as signature-generator/admin.php (see comment
// there): 'ivyweb-office' registers at priority 11, so this must run after
// it. Found 2026-09-22 while auditing Office for 404s.
add_action( 'admin_menu', function () {
    add_submenu_page(
        'ivyweb-office',
        'Ivy Hauler Map Settings',
        'Ivy Hauler Map',
        'ivy_admin_access',
        'ivy-hauler-map-settings-v2',
        'ihmap_settings_page'
    );
}, 20 );

add_action( 'admin_init', function () {
    register_setting( 'customer_map_group', 'customer_map_settings', [
        'sanitize_callback' => 'ihmap_sanitize_settings',
    ] );

    // One-time cleanup: the DB login used to be saved here (password in
    // plain text). It now comes from wp-config.php, so strip the old fields.
    $opts = get_option( 'customer_map_settings', [] );
    if ( is_array( $opts ) && array_intersect_key( $opts, array_flip( [ 'db_host', 'db_name', 'db_user', 'db_pass' ] ) ) ) {
        unset( $opts['db_host'], $opts['db_name'], $opts['db_user'], $opts['db_pass'] );
        update_option( 'customer_map_settings', $opts );
    }
} );

function ihmap_sanitize_settings( array $input ): array {
    return [
        'db_table'      => sanitize_text_field( $input['db_table']      ?? 'Customers' ),
        'status_colors' => sanitize_textarea_field( $input['status_colors'] ?? '' ),
    ];
}

function ihmap_settings_page(): void {
    $opts = get_option( 'customer_map_settings', [] );
    ?>
    <div class="wrap">
        <h1>Ivy Hauler Map Settings</h1>
        <form method="post" action="options.php">
            <?php settings_fields( 'customer_map_group' ); ?>

            <h2>Database</h2>
            <p class="description">Connects to holdlist2 on cronus using the <code>holdlist</code> login in <code>wp-config.php</code>.</p>
            <table class="form-table">
                <tr>
                    <th><label for="cm_db_table">Table Name</label></th>
                    <td><input type="text" id="cm_db_table" name="customer_map_settings[db_table]"
                               value="<?php echo esc_attr( $opts['db_table'] ?? 'Customers' ); ?>" class="regular-text" /></td>
                </tr>
            </table>

            <h2>Pin Colors</h2>
            <p>One entry per line: <code>status = #hexcolor</code></p>
            <textarea name="customer_map_settings[status_colors]" rows="4" class="large-text code"><?php
                echo esc_textarea( $opts['status_colors'] ?? "live = #22c55e\nactive = #3b82f6" );
            ?></textarea>
            <p class="description">
                <strong>live</strong> = active customer with a real live_date (green).<br>
                <strong>active</strong> = active customer, live_date not yet set (blue).
            </p>

            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
