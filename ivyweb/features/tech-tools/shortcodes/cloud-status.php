<?php
/**
 * [ivy_cloud_status]
 * Cloud server process list — form to select cloud01–cloud04.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_cloud_status', function (): string {
    $server_keys = itd_cloud_servers(); // ['cloud01','cloud02','cloud03','cloud04']

    $selected    = '';
    $result_html = '';

    if (
        isset( $_POST['ivy_cloud_server'] )
        && in_array( $_POST['ivy_cloud_server'], $server_keys, true )
        && isset( $_POST['ivy_cloud_nonce'] )
        && wp_verify_nonce( $_POST['ivy_cloud_nonce'], 'ivy_cloud_status' )
    ) {
        $selected = sanitize_key( $_POST['ivy_cloud_server'] );

        try {
            $conn  = itd_db( $selected );
            $r     = $conn->query( 'SELECT * FROM INFORMATION_SCHEMA.PROCESSLIST ORDER BY USER' );
            $count = 0;
            $rows  = '';

            if ( $r ) {
                while ( $row = $r->fetch_assoc() ) {
                    $rows .= '<tr>'
                        . '<td>' . esc_html( $row['USER'] ) . '</td>'
                        . '<td>' . esc_html( $row['HOST'] ) . '</td>'
                        . '<td>' . esc_html( $row['DB'] ?? '' ) . '</td>'
                        . '<td>' . (int) $row['TIME'] . '</td>'
                        . '<td>' . esc_html( $row['STATE'] ?? '' ) . '</td>'
                        . '<td>' . esc_html( $row['INFO'] ?? '' ) . '</td>'
                        . "</tr>\n";
                    $count++;
                }
            }
            $rows .= '<tr><td colspan="6">Total connections: ' . $count . '</td></tr>';
            $conn->close();

            $result_html = "<div align='center'><table cellspacing='0' cellpadding='5'>
                <tr><th>User</th><th>Logged in from</th><th>Database</th><th>Time</th><th>State</th><th>Command</th></tr>
                {$rows}
                </table></div>";

        } catch ( RuntimeException $e ) {
            $result_html = '<p class="notice notice-error">Connection failed to ' . esc_html( strtoupper( $selected ) ) . ': ' . esc_html( $e->getMessage() ) . '</p>';
        }
    }

    ob_start(); ?>
    <form method="post">
        <?php wp_nonce_field( 'ivy_cloud_status', 'ivy_cloud_nonce' ); ?>
        <label for="ivy_cloud_server">Select a Cloud Server:</label>
        <select name="ivy_cloud_server" id="ivy_cloud_server">
            <option value="">— Choose a Server —</option>
            <?php foreach ( $server_keys as $key ) : ?>
                <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $selected, $key ); ?>>
                    <?php echo esc_html( strtoupper( $key ) ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="submit" value="View Status">
    </form>

    <?php if ( $selected ) : ?>
        <h3>Status for <?php echo esc_html( strtoupper( $selected ) ); ?></h3>
        <?php echo $result_html; ?>
        <hr>
        <p>This is a list of all current connections to <?php echo esc_html( strtoupper( $selected ) ); ?>, ordered by username.</p>
        <ul>
            <li><b>User</b> — Username</li>
            <li><b>Logged in from</b> — Hostname/IP the user connected from</li>
            <li><b>Database</b> — The database they're connected to</li>
            <li><b>Time</b> — How long their current query has been running, or time since last command if Command is blank</li>
            <li><b>State</b> — Internal state of the database thread executing the current query</li>
            <li><b>Command</b> — The current SQL query being executed</li>
        </ul>
    <?php endif; ?>
    <?php
    return ob_get_clean();
} );
