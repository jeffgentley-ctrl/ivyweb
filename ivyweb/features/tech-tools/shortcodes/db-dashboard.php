<?php
/**
 * [ivy_db_dashboard]
 * Grouped database listing from the wizard server.
 */
defined( 'ABSPATH' ) || exit;

add_shortcode( 'ivy_db_dashboard', function (): string {
    // Credentials: 'wizard_backup' preset in wp-config.php (via itd_db()).
    if ( ! function_exists( 'itd_db' ) ) {
        return '<div style="color:red;">Connection failed: Tech Dashboard database helper not loaded.</div>';
    }
    try {
        $conn = itd_db( 'wizard_backup' );
    } catch ( RuntimeException $e ) {
        return '<div style="color:red;">Connection failed: ' . esc_html( $e->getMessage() ) . '</div>';
    }

    $skip_prefixes = [
        'amanda', 'trashflow', 'bianca', 'loona', 'randombobber',
        'videodb', 'wo', 'ci', 'dt', 'holdlist', 'knowledgebase',
        'repl', 'tfmergeb', 'trevortf',
        'mysql', 'information_schema', 'performance_schema', 'sys', 'phpmyadmin',
    ];

    $all_dbs     = $conn->query( 'SHOW DATABASES' );
    $grouped_dbs = [];

    if ( $all_dbs ) {
        while ( $row = $all_dbs->fetch_row() ) {
            $db_name     = $row[0];
            $should_skip = false;
            $is_cloud    = ( stripos( $db_name, 'cloud_' ) === 0 );

            if ( strpos( $db_name, '_' ) !== false && ! $is_cloud ) $should_skip = true;
            if ( stripos( $db_name, 'test' ) !== false ) $should_skip = true;
            foreach ( $skip_prefixes as $prefix ) {
                if ( stripos( trim( $db_name ), trim( $prefix ) ) === 0 ) { $should_skip = true; break; }
            }
            if ( ! $is_cloud && ! preg_match( '/[0-9]$/', $db_name ) ) $should_skip = true;

            if ( ! $should_skip && $conn->select_db( $db_name ) ) {
                $res      = $conn->query( 'SELECT nme FROM Businesses ORDER BY business_id LIMIT 1' );
                $biz_name = ( $res && $biz = $res->fetch_row() ) ? trim( $biz[0] ) : '';
                if ( ! empty( $biz_name ) && strtoupper( $biz_name ) !== 'UNKNOWN' ) {
                    $group_key                    = $is_cloud ? 'Cloud Environments' : strtolower( preg_replace( '/[0-9]+$/', '', $db_name ) );
                    $grouped_dbs[ $group_key ][] = [ 'db' => $db_name, 'biz' => $biz_name ];
                }
            }
        }
    }
    $conn->close();
    ksort( $grouped_dbs );

    ob_start(); ?>
    <style>
        .db-grid { display:flex; flex-wrap:wrap; gap:20px; background:#f6f7f7; padding:20px; align-items:stretch; }
        .db-card { flex:1 1 calc(33.333% - 20px); min-width:300px; background:#fff; border:1px solid #c3c4c7; padding:15px; border-radius:4px; box-shadow:0 1px 1px rgba(0,0,0,.04); display:flex; flex-direction:column; }
        .db-card h3 { margin:0 0 12px; color:#2271b1; border-bottom:3px solid #2271b1; padding-bottom:4px; text-transform:capitalize; font-size:1.2em; }
        .db-list-container { min-height:186px; flex-grow:1; }
        .db-item { font-family:monospace; font-size:12px; height:31px; padding:6px 0; border-bottom:1px solid #f0f0f1; display:flex; justify-content:space-between; align-items:center; }
        .db-name-label { color:#646970; font-weight:bold; }
        .biz-nme { color:#1d2327; text-align:right; font-weight:600; }
        .extra-items { display:none; }
        .button-spacer { min-height:40px; margin-top:10px; }
        .view-more-btn { display:block; width:100%; padding:8px; background:#f0f0f1; border:1px solid #c3c4c7; color:#2271b1; text-align:center; cursor:pointer; font-size:12px; font-weight:600; border-radius:3px; }
        .view-more-btn:hover { background:#e0e0e1; }
        @media (max-width:800px) { .db-card { flex:1 1 100%; } }
    </style>
    <div class="db-grid">
        <?php foreach ( $grouped_dbs as $owner => $entries ) :
            $count         = count( $entries );
            $visible_items = array_slice( $entries, 0, 6 );
            $hidden_items  = array_slice( $entries, 6 );
            $has_more      = count( $hidden_items ) > 0;
        ?>
            <div class="db-card">
                <h3><?php echo esc_html( $owner ); ?> (<?php echo $count; ?>)</h3>
                <div class="db-list-container">
                    <?php foreach ( $visible_items as $data ) : ?>
                        <div class="db-item">
                            <span class="db-name-label"><?php echo esc_html( $data['db'] ); ?></span>
                            <span class="biz-nme"><?php echo esc_html( $data['biz'] ); ?></span>
                        </div>
                    <?php endforeach; ?>
                    <?php if ( $has_more ) : ?>
                        <div class="extra-items">
                            <?php foreach ( $hidden_items as $data ) : ?>
                                <div class="db-item">
                                    <span class="db-name-label"><?php echo esc_html( $data['db'] ); ?></span>
                                    <span class="biz-nme"><?php echo esc_html( $data['biz'] ); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="button-spacer">
                    <?php if ( $has_more ) : ?>
                        <div class="view-more-btn" onclick="toggleViewMore(this)">View More (+<?php echo count( $hidden_items ); ?>)</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <script>
    function toggleViewMore(btn) {
        const container = btn.parentElement.previousElementSibling.querySelector('.extra-items');
        if (container.style.display === 'block') {
            container.style.display = 'none';
            btn.innerText = 'View More';
        } else {
            container.style.display = 'block';
            btn.innerText = 'View Less';
        }
    }
    </script>
    <?php
    return ob_get_clean();
} );
