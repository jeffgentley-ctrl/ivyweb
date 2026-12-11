<?php
/**
 * [ivy_tr_licenses]
 * TeleRoute license table — all haulers, licenses owned vs. in use.
 * Note: connects to tr.teleroute.co ('teleroute_co' preset), distinct from
 * the tr.trashbilling.com 'teleroute' preset.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_tr_licenses', function (): string {
    // Credentials: 'teleroute_co' preset in wp-config.php (via itd_db()).
    if ( ! function_exists( 'itd_db' ) ) {
        return '<div class="notice notice-error">Connection failed: Tech Dashboard database helper not loaded.</div>';
    }
    try {
        $conn = itd_db( 'teleroute_co' );
    } catch ( RuntimeException $e ) {
        return '<div class="notice notice-error">Connection failed: ' . esc_html( $e->getMessage() ) . '</div>';
    }

    ob_start(); ?>
    <table cellpadding="5">
        <tr>
            <th>Hauler</th>
            <th>Data to Web</th>
            <th>Num Licenses</th>
            <th>Licenses in Use</th>
        </tr>
    <?php
    $r = $conn->query(
        "SELECT h.hauler_id, h.name, h.data_to_web, h.num_licenses,
                COUNT(l.license_num) AS lics_in_use
         FROM Haulers AS h
         LEFT JOIN Licenses_in_use AS l ON h.hauler_id = l.hauler_id
         GROUP BY h.hauler_id"
    );
    if ( $r && $r->num_rows > 0 ) {
        while ( $row = $r->fetch_assoc() ) {
            echo '<tr>';
            echo '<td>' . esc_html( $row['hauler_id'] ) . ' — ' . esc_html( $row['name'] ) . '</td>';
            echo '<td>' . esc_html( $row['data_to_web'] ) . '</td>';
            echo '<td>' . esc_html( $row['num_licenses'] ) . '</td>';
            echo '<td>' . esc_html( $row['lics_in_use'] ) . '</td>';
            echo '</tr>';
        }
    }
    $conn->close();
    ?>
    </table>
    <?php
    return ob_get_clean();
} );
