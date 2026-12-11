<?php
/**
 * [ivy_email_pipeline]
 * Pending email counts and recent send rate (Cronus server).
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_email_pipeline', function (): string {
    try {
        $conn = itd_db( 'cronus_email' );
    } catch ( RuntimeException $e ) {
        error_log( 'IvyWeb Email Pipeline: ' . $e->getMessage() );
        return '<div class="notice notice-error">Error: Cannot connect to the Email Status database.</div>';
    }

    ob_start(); ?>
    <div class="ivyweb-status-dashboard">
        <div class="table-wrap">
            <table class="ivyweb-data-table" cellspacing="0" cellpadding="5">
                <tr>
                    <th>DB Id</th>
                    <th>Hauler Name</th>
                    <th>Pending Emails</th>
                </tr>
    <?php
    $r             = $conn->query(
        "SELECT e.hauler_id, c.name, COUNT(*) AS num
         FROM tf_email_bills.Emails_pending_out AS e,
              holdlist2.Customer_licenses AS cl,
              holdlist2.Customers AS c
         WHERE e.hauler_id = cl.db_id
           AND cl.hl_id = c.customer_id
         GROUP BY e.hauler_id
         ORDER BY e.hauler_id"
    );
    $total_pending = 0;

    if ( $r && $r->num_rows > 0 ) {
        while ( $row = $r->fetch_assoc() ) {
            echo '<tr><td>' . absint( $row['hauler_id'] ) . '</td><td>' . esc_html( $row['name'] ) . '</td><td>' . absint( $row['num'] ) . "</td></tr>\n";
            $total_pending += absint( $row['num'] );
        }
    } else {
        echo '<tr><td colspan="3">No pending emails found.</td></tr>';
    }
    echo '<tr><td colspan="2" class="total-label">Total Pending:</td><td class="total-value">' . $total_pending . '</td></tr>';

    $r_sent  = $conn->query(
        "SELECT COUNT(*) AS num
         FROM tf_email_bills.Emails_ARCHIVED
         WHERE email_sent > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
           AND email_rec > DATE_SUB(NOW(), INTERVAL 7 DAY)"
    );
    $num_sent = ( $r_sent && $row_sent = $r_sent->fetch_assoc() ) ? absint( $row_sent['num'] ) : 0;
    echo '<tr><td colspan="2" class="total-label">Sent (Last 15 min):</td><td class="total-value">' . $num_sent . '</td></tr>';
    $conn->close();
    ?>
            </table>
        </div>
        <hr>
        <p>This is a count of the email bills &amp; receipts waiting to have PDF attachments generated and be sent out. If a hauler says their customers haven't received emails, check this list. If the emails have already been sent, you can find them in Holdlist → TBilling → TB Emails.</p>
        <p>If the number of pending emails is huge (more than 50k) or the number sent in the past 15 minutes is zero, please notify Programming.</p>
        <p>Most of the time there should be only a handful of pending emails. Around the first of the month you'll see many haulers blasting out email bills and the server can get backed up for several hours. Also around 2:30pm on business days when auto-pay batches run.</p>
        <p>Current performance of the email system is ~10,000 emails/hour.</p>
    </div>
    <?php
    return ob_get_clean();
} );
