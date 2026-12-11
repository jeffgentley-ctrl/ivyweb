<?php
/**
 * [ivy_tr_activity]
 * TeleRoute activity lookup by hauler ID — last 7 days only (a hauler's full
 * Activity history locked the table; see tech-dashboard/data.php).
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_tr_activity', function (): string {
    $hauler_id = '';
    $rows_html = '';

    if ( isset( $_GET['hauler_id'] ) && $_GET['hauler_id'] !== '' ) {
        try {
            $conn      = itd_db( 'trdb' );
            $hauler_id = preg_replace( '/[^0-9]/', '', $_GET['hauler_id'] );

            $stmt = $conn->prepare(
                "SELECT A.hauler_id,
                        MAX(A.tme_in) AS last_in,
                        MAX(IF(A.sent=1,A.tme_in,NULL)) AS last_pickup,
                        SUM(IF(A.sent=0,1,0)) AS num_pickup
                 FROM Activity AS A
                 WHERE A.hauler_id = ?
                   AND A.tme_in >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                 GROUP BY A.hauler_id"
            );
            $stmt->bind_param( 's', $hauler_id );
            $stmt->execute();
            $r = $stmt->get_result();

            if ( $r && $r->num_rows > 0 ) {
                while ( $row = $r->fetch_assoc() ) {
                    $rows_html .= '<tr>'
                        . '<td>' . esc_html( $row['hauler_id'] ) . '</td>'
                        . '<td>' . esc_html( $row['last_in'] ?: 'More than 7 days ago' ) . '</td>'
                        . '<td>' . esc_html( $row['last_pickup'] ?: 'More than 7 days ago' ) . '</td>'
                        . '<td>' . esc_html( $row['num_pickup'] ) . '</td>'
                        . "</tr>\n";
                }
            } else {
                $rows_html = '<tr><td>' . esc_html( $hauler_id ) . '</td><td>More than 7 days ago</td><td>More than 7 days ago</td><td>0</td></tr>';
            }
            $stmt->close();
            $conn->close();
        } catch ( RuntimeException $e ) {
            error_log( 'IvyWeb TR Activity: ' . $e->getMessage() );
            $rows_html = '<tr><td colspan="4" class="notice notice-error">Database error. Please try again.</td></tr>';
        }
    }

    ob_start(); ?>
    <h2>TeleRoute Activity Status</h2>
    <form method="get">
        <label for="ivy_tr_hauler_id">Enter Hauler ID:</label>
        <input type="text" id="ivy_tr_hauler_id" name="hauler_id" value="<?php echo esc_attr( $hauler_id ); ?>">
        <input type="submit" value="Search">
    </form>
    <p style="font-size:12px;color:#666">Checks the last 7 days only — older activity shows as "More than 7 days ago".</p>

    <?php if ( $hauler_id !== '' ) : ?>
        <table cellpadding="5">
            <tr>
                <th>Hauler</th>
                <th>Last Activity In</th>
                <th>Last Picked Up</th>
                <th>Num Activities to Pick Up</th>
            </tr>
            <?php echo $rows_html; ?>
        </table>
    <?php endif; ?>

    <script>
    // Remove hauler_id from URL after page load to avoid stale search on refresh
    window.addEventListener('load', function () {
        const url = new URL(window.location.href);
        url.searchParams.delete('hauler_id');
        window.history.replaceState({}, document.title, url.href);
    });
    </script>
    <?php
    return ob_get_clean();
} );
