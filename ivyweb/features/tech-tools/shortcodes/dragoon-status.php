<?php
/**
 * [ivy_dragoon_status]
 * Lists files pending on Dragoon (Send Data to Web queue) via SSH.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_dragoon_status', function (): string {
    ob_start();

    $output = [];
    $result = 0;
    exec( 'ssh -i ~/.ssh/dragoon -o BatchMode=yes -o ConnectTimeout=8 TBData@dragoon ls -lt 2>&1', $output, $result );

    echo '<div align="center"><table cellpadding="5" cellspacing="0">';
    echo '<tr><th colspan="3">Pending Data to be Processed</th></tr>';
    echo '<tr><th>Hauler</th><th>Data Uploaded At</th><th>Filename</th></tr>';

    if ( $result !== 0 ) {
        // $output already holds SSH's stderr (2>&1 above) — surface it instead of a generic message.
        $detail = trim( implode( ' | ', array_filter( array_map( 'trim', $output ) ) ) );
        error_log( 'ivy_dragoon_status: ssh exit ' . $result . ( $detail !== '' ? ' — ' . $detail : ' (no output captured)' ) );
        echo '<tr><td colspan="3"><strong>Error:</strong> SSH to Dragoon failed (exit ' . esc_html( (string) $result ) . '): '
            . esc_html( $detail !== '' ? $detail : 'no output from ssh — check connectivity/DNS to host "dragoon"' )
            . '</td></tr>';
    } else {
        array_shift( $output ); // skip total line
        $count = 0;
        foreach ( $output as $line ) {
            $line = preg_replace( '/\s+/', ' ', trim( $line ) );
            $tmp  = explode( ' ', $line );
            if ( count( $tmp ) < 9 ) continue;
            $filename = end( $tmp );
            if ( in_array( $filename, [ 'cron', 'download' ], true ) ) continue;
            $filedate = $tmp[5] . ' ' . $tmp[6] . ' ' . $tmp[7];
            $hauler   = substr( $filename, 1, 5 );
            echo '<tr><td>' . esc_html( $hauler ) . '</td><td>' . esc_html( $filedate ) . '</td><td>' . esc_html( $filename ) . "</td></tr>\n";
            $count++;
        }
        echo '<tr><th>Total:</th><th>&nbsp;</th><th>' . $count . "</th></tr>\n";
    }

    echo '</table></div>';
    ?>
    <p>It's normal for there to be 2–10 .ziz files listed under "Pending Data" — maybe more in the morning when many haulers are uploading at once. WDPoster works through them. If you see .zip files, those are the uncompressed files WD Poster is currently processing.</p>
    <p>The first 5 digits of the filename are the hauler's database ID. e.g. <code>F401770009513.ziz</code> is data from hauler 40177.</p>
    <p>If you see 50+ files, notify Programming that WDPoster is lagging behind.</p>
    <p>Overall process: TrashFlow collects customer data, compresses it, sends via FTP to Kansas, pulled to Dragoon, then Swampy runs WD Poster and uploads to TrashBilling.com. Even smoothly, it takes a couple of minutes.</p>
    <?php
    return ob_get_clean();
} );
