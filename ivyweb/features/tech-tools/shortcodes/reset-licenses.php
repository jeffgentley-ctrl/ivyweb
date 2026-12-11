<?php
/**
 * [ivy_reset_licenses]
 * TeleRoute license reset form — only resets when all licenses are in use.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_reset_licenses', function (): string {
    $lics_reset = false;
    $total_lics = 0;
    $num_held   = 0;
    $hauler_id  = 0;
    $submitted  = false;

    if (
        isset( $_POST['ivy_reset_lics_nonce'] )
        && wp_verify_nonce( $_POST['ivy_reset_lics_nonce'], 'ivy_reset_licenses' )
        && isset( $_POST['reset-lics'] )
    ) {
        $submitted = true;
        $hauler_id = absint( $_POST['hauler_id'] ?? 0 );

        if ( $hauler_id > 0 ) {
            // Credentials: 'teleroute' preset in wp-config.php (via itd_wpdb()).
            $remote_db = null;
            if ( function_exists( 'itd_wpdb' ) ) {
                try {
                    $remote_db = itd_wpdb( 'teleroute' );
                } catch ( RuntimeException $e ) {
                    error_log( $e->getMessage() );
                }
            }

            if ( $remote_db ) {
                $num_held   = absint( $remote_db->get_var( $remote_db->prepare( 'SELECT COUNT(*) FROM Licenses_in_use WHERE hauler_id = %d', $hauler_id ) ) );
                $total_lics = absint( $remote_db->get_var( $remote_db->prepare( 'SELECT num_licenses FROM Haulers WHERE hauler_id = %d', $hauler_id ) ) );

                if ( $num_held === $total_lics && $total_lics > 0 ) {
                    $deleted    = $remote_db->query( $remote_db->prepare( 'DELETE FROM Licenses_in_use WHERE hauler_id = %d', $hauler_id ) );
                    $lics_reset = ( $deleted !== false );
                }
            }
        }
    }

    ob_start(); ?>
    <div style="padding:20px;border:1px solid #ccc;margin-top:20px;max-width:480px">
        <h2>Release TeleRoute Licenses</h2>

        <?php if ( $submitted && $hauler_id > 0 ) : ?>
            <?php if ( $lics_reset ) : ?>
                <p style="color:green;font-weight:bold">All licenses released!</p>
                <p>Total licenses owned: <?php echo $total_lics; ?><br>
                   Total that were in use: <?php echo $num_held; ?></p>
            <?php else : ?>
                <p style="color:red;font-weight:bold">
                    Hauler has <?php echo $total_lics; ?> licenses but only <?php echo $num_held; ?> are in use. Licenses not reset.
                </p>
                <p>Hauler DB#: <?php echo $hauler_id; ?></p>
            <?php endif; ?>
        <?php elseif ( $submitted && $hauler_id === 0 ) : ?>
            <p style="color:red">Please enter a valid Hauler DB number.</p>
        <?php endif; ?>

        <p>Enter the Hauler's DB number and click <em>Clear Licenses</em>. This only works when all licenses are currently in use.</p>
        <form method="post">
            <?php wp_nonce_field( 'ivy_reset_licenses', 'ivy_reset_lics_nonce' ); ?>
            <label>Hauler DB#: <input type="number" name="hauler_id" min="1" required></label><br><br>
            <input type="submit" name="reset-lics" value="Clear Licenses">
        </form>
    </div>
    <?php
    return ob_get_clean();
} );
