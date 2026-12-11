<?php
/**
 * [ivy_bulk_email_status]
 * Bulk email jobs from the Rhea server (last 3 days), cached 60 seconds.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_bulk_email_status', function (): string {
    $cache_key = 'ivyweb_bulk_email_status_rhea';
    $cached    = get_transient( $cache_key );
    if ( $cached !== false ) return $cached;

    try {
        $conn = itd_db( 'rhea_email' );

        ob_start(); ?>
        <div class="ivyweb-bulk-email-dashboard">
            <div class="table-wrap">
                <table class="ivyweb-data-table" cellspacing="0" cellpadding="5">
                    <tr>
                        <th>Batch Id</th>
                        <th>Hauler ID &amp; Name</th>
                        <th>Time Received</th>
                        <th>Status</th>
                        <th>Progress</th>
                        <th>Heartbeat</th>
                    </tr>
        <?php
        $r = $conn->query(
            "SELECT bj.batch_id, bj.hauler_id, bj.datetime_sent, bj.status, bj.progress, bj.heartbeat,
                    (length(bd.xml_data) - length(replace(bd.xml_data,'<email>','')))/7 AS num_email,
                    c.name
             FROM tf_email_bills.bulk_email_jobs AS bj,
                  tf_email_bills.bulk_email_data AS bd,
                  holdlist2.Customer_licenses AS cl,
                  holdlist2.Customers AS c
             WHERE bj.batch_id = bd.batch_id
               AND cl.db_id = bj.hauler_id
               AND c.customer_id = cl.hl_id
               AND bj.datetime_sent > DATE(DATE_SUB(NOW(), INTERVAL 3 DAY))
             ORDER BY bj.batch_id DESC"
        );

        if ( $r && $r->num_rows > 0 ) {
            while ( $row = $r->fetch_assoc() ) {
                $status = match ( (int) $row['status'] ) {
                    0 => 'Not Started Yet',
                    1 => 'In Progress',
                    2 => 'Done',
                    default => 'Unknown status: ' . (int) $row['status'],
                };
                echo '<tr>';
                echo '<td>' . absint( $row['batch_id'] ) . '</td>';
                echo '<td>' . absint( $row['hauler_id'] ) . ' — ' . esc_html( $row['name'] ) . '</td>';
                echo '<td>' . esc_html( $row['datetime_sent'] ) . '</td>';
                echo '<td>' . esc_html( $status ) . '</td>';
                echo '<td>' . absint( $row['progress'] ) . ' of ' . (int) $row['num_email'] . '</td>';
                echo '<td>' . esc_html( $row['heartbeat'] ) . '</td>';
                echo "</tr>\n";
            }
        } else {
            echo '<tr><td colspan="6">No bulk email jobs found in the last 3 days.</td></tr>';
        }
        $conn->close();
        ?>
                </table>
            </div>
            <hr>
            <p>This is a list of the Bulk Email jobs that have run in the past several days (today or up to 3 days back) or are running currently.</p>
            <p>The way the Bulk Email sender works is to send 100 emails from a batch and then move onto the next batch and keep looping through all the batches until everything has been sent. This is to prevent one hauler with a big batch from holding up everybody else.</p>
            <p>Watch the heartbeat times. If the Progress values and Heartbeat don't change for 20+ minutes, then the Bulk Email sender has likely crashed. Please notify someone in Programming.</p>
        </div>
        <?php
        $html = ob_get_clean();
        set_transient( $cache_key, $html, 60 );
        return $html;

    } catch ( RuntimeException $e ) {
        error_log( 'IvyWeb Bulk Email Status (Rhea): ' . $e->getMessage() );
        return '<div class="notice notice-error">Error: Bulk Email Status data is unavailable.</div>';
    }
} );
