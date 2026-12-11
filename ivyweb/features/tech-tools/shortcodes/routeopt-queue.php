<?php
/**
 * [ivy_routeopt_queue]
 * RouteOpt batch queue and processing time estimates.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_routeopt_queue', function (): string {
    try {
        $conn = itd_db( 'holdlist' );
    } catch ( RuntimeException $e ) {
        error_log( 'IvyWeb RouteOpt Queue: ' . $e->getMessage() );
        return '<div class="notice notice-error">Error: Cannot connect to the RouteOpt database.</div>';
    }

    ob_start(); ?>
    <table border="1" cellpadding="4" cellspacing="0">
        <tr><th colspan="6">Current Queue</th></tr>
        <tr>
            <td>Hauler ID</td><td>Batch Size</td><td>Name Prefix</td>
            <td>Sent Computer</td><td>Batch In</td><td>Status</td>
        </tr>
    <?php
    $status_labels = [
        1 => 'Awaiting Distance Matrix Calculation',
        2 => 'Distance Matrix being Calculated',
        3 => 'Awaiting Stop Optimization',
        4 => 'Stop Optimization being run',
        5 => 'Awaiting Final Path Routing',
        6 => 'Final Path Routing',
        7 => 'Waiting to be packaged up for return',
    ];

    $r = $conn->query( "SELECT * FROM RouteOpt_Batches WHERE status <> 8" );
    if ( $r && $r->num_rows > 0 ) {
        while ( $row = $r->fetch_assoc() ) {
            $status_text = $status_labels[ (int) $row['status'] ] ?? 'Unknown (' . (int) $row['status'] . ')';
            echo '<tr>';
            echo '<td>' . esc_html( $row['hauler_id'] ) . '</td>';
            echo '<td>' . esc_html( $row['batch_size'] ) . '</td>';
            echo '<td>' . esc_html( $row['route_name'] ) . '</td>';
            echo '<td>' . esc_html( $row['sent_comp'] ) . '</td>';
            echo '<td>' . esc_html( $row['batch_in'] ) . '</td>';
            echo '<td><b>' . esc_html( $status_text ) . '</b></td>';
            echo '</tr>';
        }
    } else {
        echo '<tr><td colspan="6">No active batches in the queue.</td></tr>';
    }
    $conn->close();
    ?>
    </table>
    <br>
    <table border="1" cellpadding="4" cellspacing="0">
        <tr><th colspan="2">Status Definitions</th></tr>
        <?php foreach ( $status_labels as $num => $label ) : ?>
            <tr><td><?php echo $num; ?></td><td><?php echo esc_html( $label ); ?></td></tr>
        <?php endforeach; ?>
    </table>
    <br>
    <table border="1" cellpadding="4" cellspacing="0">
        <tr><th colspan="2">RouteOpt Batch Processing Time Estimates</th></tr>
        <tr><td># of stops in batch</td><td>Time to process</td></tr>
        <tr><td>250</td><td>10 minutes</td></tr>
        <tr><td>500</td><td>45 minutes</td></tr>
        <tr><td>750</td><td>2 hours</td></tr>
        <tr><td>1,000</td><td>3½ hours</td></tr>
        <tr><td>1,500</td><td>6 hours</td></tr>
        <tr><td>2,000</td><td>14 hours</td></tr>
    </table>
    <p>* Batches are processed one at a time in the order they come in.</p>
    <?php
    return ob_get_clean();
} );
