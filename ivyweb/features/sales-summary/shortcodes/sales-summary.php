<?php
/**
 * Shortcode: [ivy_sales_summary]
 *
 * Manager sales report: new haulers, module/station-adjusted product
 * revenue, service revenue, and the count of distinct customers who
 * returned something — current month, the prior 3 months, and YTD.
 * Runs the report SQL (multi-statement, temp tables + dynamic pivot)
 * against the holdlist2 database in one shot via mysqli::multi_query().
 *
 * Depends on: itd_db() in features/tech-dashboard/db.php.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_sales_summary', function () {

    if ( ! is_user_logged_in() ) {
        return '<p>You must be logged in to view this report.</p>';
    }

    // Bump the version suffix whenever the shape of ivysales_run_report()'s
    // return value changes, so a stale cached transient from before the
    // change can't be misread by the new render code.
    $cache_key = 'ivy_sales_summary_report_v17';
    $report    = get_transient( $cache_key );

    if ( $report === false ) {
        $report = ivysales_run_report();
        if ( empty( $report['error'] ) ) {
            set_transient( $cache_key, $report, 15 * MINUTE_IN_SECONDS );
        }
    }

    ob_start();
    ivysales_render_report( $report );
    return ob_get_clean();
} );

/**
 * Runs the full sales-report script against the 'holdlist' preset and
 * returns its result sets (new haulers / products / services / returns /
 * ivybucks), plus the license-adoption lookups run separately afterward.
 */
function ivysales_run_report(): array {
    try {
        $conn = itd_db( 'holdlist' );
    } catch ( RuntimeException $e ) {
        error_log( 'ivy_sales_summary: ' . $e->getMessage() );
        return [ 'error' => 'Could not connect to the reporting database.' ];
    }

    $sql = <<<'SQL'
SET @cur_start = DATE_FORMAT(CURDATE(), '%Y-%m-01');
SET @cur_end   = LAST_DAY(CURDATE());
SET @m1_start  = DATE_SUB(@cur_start, INTERVAL 1 MONTH);
SET @m1_end    = LAST_DAY(@m1_start);
SET @m2_start  = DATE_SUB(@cur_start, INTERVAL 2 MONTH);
SET @m2_end    = LAST_DAY(@m2_start);
SET @m3_start  = DATE_SUB(@cur_start, INTERVAL 3 MONTH);
SET @m3_end    = LAST_DAY(@m3_start);
SET @ytd_start = DATE_FORMAT(CURDATE(), '%Y-01-01');
SET @ytd_end   = CURDATE();
SET @cur_label = DATE_FORMAT(@cur_start, '%b %Y');
SET @m1_label  = DATE_FORMAT(@m1_start, '%b %Y');
SET @m2_label  = DATE_FORMAT(@m2_start, '%b %Y');
SET @m3_label  = DATE_FORMAT(@m3_start, '%b %Y');
DROP TEMPORARY TABLE IF EXISTS tmp_base;
DROP TEMPORARY TABLE IF EXISTS tmp_charges;
CREATE TEMPORARY TABLE tmp_base AS
WITH return_flags AS (
    SELECT
        ch_all.charge_id,
        CASE
            WHEN ch_all.type != 12
            AND ch_all.product_id != 0
            AND EXISTS (
                SELECT 1 FROM Charges ret
                WHERE ret.cust_id = ch_all.cust_id
                AND ret.product_id = ch_all.product_id
                AND ret.product_id != 0
                AND ret.amount < 0
                AND ret.deleted = 0
                AND ret.charge_date > ch_all.charge_date
                AND ret.charge_date <= DATE_ADD(ch_all.charge_date, INTERVAL 60 DAY)
            ) THEN 1 ELSE 0
        END AS is_returned,
        CASE
            WHEN ch_all.type = 12 AND NOT EXISTS (
                SELECT 1 FROM Charges ch_check
                WHERE ch_check.invoice_id = ch_all.invoice_id
                AND ch_check.cust_id = ch_all.cust_id
                AND ch_check.type != 12
                AND ch_check.product_id != 0
                AND ch_check.amount > 0
                AND ch_check.deleted = 0
                AND NOT EXISTS (
                    SELECT 1 FROM Charges ret
                    WHERE ret.cust_id = ch_check.cust_id
                    AND ret.product_id = ch_check.product_id
                    AND ret.product_id != 0
                    AND ret.amount < 0
                    AND ret.deleted = 0
                    AND ret.charge_date > ch_check.charge_date
                    AND ret.charge_date <= DATE_ADD(ch_check.charge_date, INTERVAL 60 DAY)
                )
            ) THEN 1 ELSE 0
        END AS all_returned
    FROM Charges ch_all
    WHERE ch_all.deleted = 0
    AND ch_all.amount != 0
)
SELECT
    c.customer_id,
    c.saledate,
    ch_all.type,
    ch_all.quantity,
    ch_all.amount,
    ch_all.charge_date,
    p.name AS product_name,
    rf.is_returned,
    rf.all_returned
FROM Customers c
INNER JOIN (
    SELECT DISTINCT cust_id, invoice_id
    FROM Charges
    WHERE product_id IN (275, 196) AND deleted = 0
) ch ON ch.cust_id = c.customer_id
    AND CAST((SELECT MIN(charge_date) FROM Charges
              WHERE invoice_id = ch.invoice_id AND cust_id = ch.cust_id) AS DATE)
        BETWEEN DATE_SUB(CAST(c.saledate AS DATE), INTERVAL 20 DAY)
        AND DATE_ADD(CAST(c.saledate AS DATE), INTERVAL 20 DAY)
INNER JOIN Charges ch_all
    ON ch_all.cust_id = c.customer_id
    AND ch_all.invoice_id = ch.invoice_id
    AND ch_all.deleted = 0
    AND ch_all.amount != 0
INNER JOIN return_flags rf ON rf.charge_id = ch_all.charge_id
LEFT JOIN Products p ON p.product_id = ch_all.product_id
INNER JOIN Customer_licenses cl
    ON cl.hl_id = c.customer_id
    AND cl.db_id != 0
    AND cl.program_id != 11
WHERE c.saledate BETWEEN LEAST(@ytd_start, @m3_start) AND @ytd_end
UNION ALL
SELECT
    c.customer_id,
    c.saledate,
    ch_all.type,
    ch_all.quantity,
    ch_all.amount,
    ch_all.charge_date,
    p.name AS product_name,
    rf.is_returned,
    rf.all_returned
FROM Customers c
INNER JOIN (
    SELECT DISTINCT cust_id, invoice_id
    FROM Charges
    WHERE product_id = 15 AND deleted = 0
) ch ON ch.cust_id = c.customer_id
INNER JOIN Charges ch_all
    ON ch_all.cust_id = c.customer_id
    AND ch_all.invoice_id = ch.invoice_id
    AND ch_all.deleted = 0
    AND ch_all.amount != 0
INNER JOIN return_flags rf ON rf.charge_id = ch_all.charge_id
LEFT JOIN Products p ON p.product_id = ch_all.product_id
INNER JOIN Customer_licenses cl
    ON cl.hl_id = c.customer_id
    AND cl.db_id != 0
    AND cl.program_id = 11
WHERE c.saledate BETWEEN LEAST(@ytd_start, @m3_start) AND @ytd_end;
CREATE TEMPORARY TABLE tmp_charges AS
SELECT
    b.customer_id,
    pm.display_name,
    pm.kind,
    pm.ord,
    b.quantity,
    DATE(b.saledate) AS charge_date_only,
    CAST(b.charge_date AS DATE) AS real_charge_date,
    CASE WHEN b.is_returned = 1 OR b.all_returned = 1 THEN 1 ELSE 0 END AS returned_flag
FROM tmp_base b
INNER JOIN (
    SELECT 'AVS Address Verif Serv' AS current_name, 'AVS' AS display_name, 'service' AS kind, 2 AS ord
    UNION ALL SELECT 'Route Optimization Monthly', 'Route Opt', 'service', 3
    UNION ALL SELECT 'Teleroute Truck', 'Teleroute Truck', 'service', 1
    UNION ALL SELECT 'TFW Advanced Billing', 'Advanced Billing', 'product', 3
    UNION ALL SELECT 'TFW Base', 'TF Base', 'product', 1
    UNION ALL SELECT 'TFW Container Tracking', 'Container Tracking', 'product', 5
    UNION ALL SELECT 'TFW LANDFILL', 'TipTick', 'product', 6
    UNION ALL SELECT 'TFW LIte', 'TF LIte', 'product', 2
    UNION ALL SELECT 'TFW NETWORK STATION', 'Stations', 'station', 0
    UNION ALL SELECT 'TFW Routing', 'Routing', 'product', 4
) pm ON pm.current_name = b.product_name
WHERE b.type != 12;
SET @sql = CONCAT(
    'SELECT ',
    'COUNT(DISTINCT CASE WHEN saledate BETWEEN ''', @cur_start, ''' AND ''', @cur_end, ''' THEN customer_id END) AS `', @cur_label, '`, ',
    'COUNT(DISTINCT CASE WHEN saledate BETWEEN ''', @m1_start,  ''' AND ''', @m1_end,  ''' THEN customer_id END) AS `', @m1_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN saledate BETWEEN ''', @m2_start,  ''' AND ''', @m2_end,  ''' THEN customer_id END) AS `', @m2_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN saledate BETWEEN ''', @m3_start,  ''' AND ''', @m3_end,  ''' THEN customer_id END) AS `', @m3_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN saledate BETWEEN ''', @ytd_start, ''' AND ''', @ytd_end, ''' THEN customer_id END) AS `YTD` ',
    'FROM tmp_base'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SELECT DISTINCT
    b.customer_id AS `customer_id`,
    c.name        AS `name`
FROM tmp_base b
INNER JOIN Customers c ON c.customer_id = b.customer_id
WHERE b.saledate BETWEEN @cur_start AND @cur_end
ORDER BY c.name;
SET @sql = CONCAT(
    'SELECT display_name AS `Product`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @cur_start, ''' AND ''', @cur_end, ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @cur_label, '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @m1_start,  ''' AND ''', @m1_end,  ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @m1_label,  '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @m2_start,  ''' AND ''', @m2_end,  ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @m2_label,  '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @m3_start,  ''' AND ''', @m3_end,  ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @m3_label,  '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @ytd_start, ''' AND ''', @ytd_end, ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `YTD` ',
    'FROM tmp_charges WHERE kind = ''product'' GROUP BY display_name, ord ORDER BY ord'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @sql = CONCAT(
    'SELECT display_name AS `Service`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @cur_start, ''' AND ''', @cur_end, ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @cur_label, '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @m1_start,  ''' AND ''', @m1_end,  ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @m1_label,  '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @m2_start,  ''' AND ''', @m2_end,  ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @m2_label,  '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @m3_start,  ''' AND ''', @m3_end,  ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `', @m3_label,  '`, ',
    'SUM(CASE WHEN charge_date_only BETWEEN ''', @ytd_start, ''' AND ''', @ytd_end, ''' AND returned_flag = 0 THEN quantity / 100 ELSE 0 END) AS `YTD` ',
    'FROM tmp_charges WHERE kind = ''service'' GROUP BY display_name, ord ORDER BY ord'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @sql = CONCAT(
    'SELECT ',
    'COUNT(DISTINCT CASE WHEN charge_date_only BETWEEN ''', @cur_start, ''' AND ''', @cur_end, ''' AND returned_flag = 1 THEN customer_id END) AS `', @cur_label, '`, ',
    'COUNT(DISTINCT CASE WHEN charge_date_only BETWEEN ''', @m1_start,  ''' AND ''', @m1_end,  ''' AND returned_flag = 1 THEN customer_id END) AS `', @m1_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN charge_date_only BETWEEN ''', @m2_start,  ''' AND ''', @m2_end,  ''' AND returned_flag = 1 THEN customer_id END) AS `', @m2_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN charge_date_only BETWEEN ''', @m3_start,  ''' AND ''', @m3_end,  ''' AND returned_flag = 1 THEN customer_id END) AS `', @m3_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN charge_date_only BETWEEN ''', @ytd_start, ''' AND ''', @ytd_end, ''' AND returned_flag = 1 THEN customer_id END) AS `YTD` ',
    'FROM tmp_charges WHERE kind IN (''product'', ''service'')'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SET @sql = CONCAT(
    'SELECT ',
    'COUNT(DISTINCT CASE WHEN c.saledate BETWEEN ''', @cur_start, ''' AND ''', @cur_end, ''' THEN c.customer_id END) AS `', @cur_label, '`, ',
    'COUNT(DISTINCT CASE WHEN c.saledate BETWEEN ''', @m1_start,  ''' AND ''', @m1_end,  ''' THEN c.customer_id END) AS `', @m1_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN c.saledate BETWEEN ''', @m2_start,  ''' AND ''', @m2_end,  ''' THEN c.customer_id END) AS `', @m2_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN c.saledate BETWEEN ''', @m3_start,  ''' AND ''', @m3_end,  ''' THEN c.customer_id END) AS `', @m3_label,  '`, ',
    'COUNT(DISTINCT CASE WHEN c.saledate BETWEEN ''', @ytd_start, ''' AND ''', @ytd_end, ''' THEN c.customer_id END) AS `YTD` ',
    'FROM Customers c ',
    'INNER JOIN Customer_licenses cl ON cl.hl_id = c.customer_id AND cl.program_id = 11 ',
    'WHERE c.saledate BETWEEN ''', LEAST( @ytd_start, @m3_start ), ''' AND ''', @ytd_end, ''''
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
SELECT
    COUNT(DISTINCT CASE WHEN cl.lic_tr <> 0 THEN b.customer_id END) AS teleroute_truck,
    COUNT(DISTINCT CASE WHEN cl.lic_avs <> 0 THEN b.customer_id END) AS avs,
    COUNT(DISTINCT CASE WHEN cl.lic_route_op <> 0 THEN b.customer_id END) AS route_opt
FROM tmp_charges b
INNER JOIN Customer_licenses cl ON cl.hl_id = b.customer_id
WHERE b.kind = 'product'
AND b.charge_date_only BETWEEN @cur_start AND @cur_end
AND b.returned_flag = 0
AND b.real_charge_date BETWEEN b.charge_date_only AND DATE_ADD(b.charge_date_only, INTERVAL 5 DAY);
SET @sql = CONCAT(
    'SELECT ',
    'SUM(CASE WHEN saledate BETWEEN ''', @cur_start, ''' AND ''', @cur_end, ''' THEN amount ELSE 0 END) AS `', @cur_label, '`, ',
    'SUM(CASE WHEN saledate BETWEEN ''', @m1_start,  ''' AND ''', @m1_end,  ''' THEN amount ELSE 0 END) AS `', @m1_label,  '`, ',
    'SUM(CASE WHEN saledate BETWEEN ''', @m2_start,  ''' AND ''', @m2_end,  ''' THEN amount ELSE 0 END) AS `', @m2_label,  '`, ',
    'SUM(CASE WHEN saledate BETWEEN ''', @m3_start,  ''' AND ''', @m3_end,  ''' THEN amount ELSE 0 END) AS `', @m3_label,  '`, ',
    'SUM(CASE WHEN saledate BETWEEN ''', @ytd_start, ''' AND ''', @ytd_end, ''' THEN amount ELSE 0 END) AS `YTD` ',
    'FROM tmp_base ',
    'WHERE type != 12 AND product_name IS NOT NULL AND is_returned = 0 AND all_returned = 0'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
DROP TEMPORARY TABLE IF EXISTS tmp_base;
DROP TEMPORARY TABLE IF EXISTS tmp_charges;
SQL;

    $sets = [];

    if ( ! $conn->multi_query( $sql ) ) {
        $err = $conn->error;
        $conn->close();
        error_log( 'ivy_sales_summary query failed: ' . $err );
        return [ 'error' => 'The sales report query failed.' ];
    }

    do {
        if ( $result = $conn->store_result() ) {
            $sets[] = $result->fetch_all( MYSQLI_ASSOC );
            $result->free();
        }
    } while ( $conn->more_results() && $conn->next_result() );

    if ( $conn->error ) {
        error_log( 'ivy_sales_summary query error mid-script: ' . $conn->error );
    }

    if ( count( $sets ) < 8 ) {
        $conn->close();
        return [ 'error' => 'The sales report did not return the expected number of result sets.' ];
    }

    // Shared "active customer" filter reused by the license lookups below:
    // real (non-zero db_id) license rows, on customers who aren't the
    // 1980-12-13 placeholder sale date, and whose financial/customer/product
    // status all read OK and who aren't deleted.
    $active_customer_where = "
         cl.db_id != 0
         AND c.saledate != '1980-12-13'
         AND c.financialstatus = 'OK'
         AND c.customerstatus = 'OK'
         AND c.productstatus = 'OK'
         AND c.deleted = 0
    ";

    // Top 5 customers by lic_tr value in Customer_licenses
    // (hl_id -> Customers.customer_id for the name).
    $top_licenses = [];
    $r = $conn->query(
        "SELECT c.name AS customer_name, cl.lic_tr
         FROM Customer_licenses cl
         INNER JOIN Customers c ON c.customer_id = cl.hl_id
         WHERE cl.lic_tr IS NOT NULL
         AND {$active_customer_where}
         ORDER BY cl.lic_tr DESC
         LIMIT 5"
    );
    if ( $r ) {
        while ( $row = $r->fetch_assoc() ) {
            $top_licenses[] = [
                'customer_name' => $row['customer_name'],
                'lic_tr'        => (int) $row['lic_tr'],
            ];
        }
    } elseif ( $conn->error ) {
        error_log( 'ivy_sales_summary top-license query failed: ' . $conn->error );
    }

    // Count of distinct active customers using each product — not total
    // license/seat counts, just how many customers have a non-zero value.
    // Service Contract is a different definition (no license join): a
    // Customers row is "on contract" if it's paying by EFT, or has a real
    // (non-placeholder) service-contract date that hasn't expired yet.
    // Active Customers is a distinct definition again (no license join,
    // no service-contract logic): live TrashFlow customers sitting in
    // pipeline stage 5 ("Active"), matching every filter the customer
    // list report itself uses.
    $active_users = [ 'teleroute' => 0, 'cloud' => 0, 'routeopt' => 0, 'avs' => 0, 'servicecontract' => 0, 'activecustomers' => 0, 'saas' => 0 ];
    $r = $conn->query(
        "SELECT
            COUNT(DISTINCT CASE WHEN cl.lic_tr <> 0 THEN cl.hl_id END) AS teleroute,
            COUNT(DISTINCT CASE WHEN cl.lic_cloud <> 0 THEN cl.hl_id END) AS cloud,
            COUNT(DISTINCT CASE WHEN cl.lic_route_op <> 0 THEN cl.hl_id END) AS routeopt,
            COUNT(DISTINCT CASE WHEN cl.lic_avs <> 0 THEN cl.hl_id END) AS avs,
            (
                SELECT COUNT(DISTINCT sl.hl_id)
                FROM Customer_licenses sl
                WHERE sl.is_saas = 1
            ) AS saas,
            (
                SELECT COUNT(DISTINCT sc.customer_id)
                FROM Customers sc
                WHERE sc.customerstatus = 'OK'
                AND sc.productstatus = 'OK'
                AND sc.saledate <> '1980-12-31'
                AND (
                    sc.isEFT = 1
                    OR ( sc.scdate <> '1980-12-31' AND sc.scdate >= CURRENT_DATE )
                )
            ) AS servicecontract,
            (
                SELECT COUNT(*)
                FROM Customers ac
                LEFT JOIN Cust_Types act ON act.type_id = ac.type
                WHERE ac.deleted = 0
                AND act.cust_type = 'TrashFlow'
                AND ( ac.name != '' OR ac.salesperson > 0 )
                AND ac.active = 1
                AND NULLIF(ac.saledate, '1980-12-31') IS NOT NULL
                AND IFNULL(ac.productstatus, '') NOT IN ('Returned', 'Switched')
                AND IFNULL(ac.customerstatus, '') = 'OK'
                AND IFNULL(ac.financialstatus, '') = 'OK'
                AND ac.pipeline = 5
            ) AS activecustomers
         FROM Customer_licenses cl
         INNER JOIN Customers c ON c.customer_id = cl.hl_id
         WHERE {$active_customer_where}"
    );
    if ( $r && ( $row = $r->fetch_assoc() ) ) {
        $active_users = [
            'teleroute'        => (int) $row['teleroute'],
            'cloud'            => (int) $row['cloud'],
            'routeopt'         => (int) $row['routeopt'],
            'avs'              => (int) $row['avs'],
            'servicecontract'  => (int) $row['servicecontract'],
            'activecustomers'  => (int) $row['activecustomers'],
            'saas'             => (int) $row['saas'],
        ];
    } elseif ( $conn->error ) {
        error_log( 'ivy_sales_summary active-users query failed: ' . $conn->error );
    }

    $conn->close();

    return [
        'new_haulers'         => $sets[0][0] ?? [],
        'new_hauler_ids'      => $sets[1] ?? [],
        'products'            => $sets[2],
        'services'            => $sets[3],
        'returns'             => $sets[4][0] ?? [],
        'ivybucks'            => $sets[5][0] ?? [],
        'service_projection'  => $sets[6][0] ?? [],
        'new_hauler_dollars'  => $sets[7][0] ?? [],
        'top_licenses'        => $top_licenses,
        'active_users'        => $active_users,
    ];
}

/** Formats a numeric string/float as a plain number, 2 decimals, trailing zeros trimmed. */
function ivysales_fmt( $val ): string {
    $n = (float) $val;
    return rtrim( rtrim( number_format( $n, 2, '.', ',' ), '0' ), '.' ) ?: '0';
}

/** Formats a dollar amount as $1,234 (whole dollars; negatives as -$1,234). */
function ivysales_usd( $val ): string {
    $n = round( (float) $val );
    return ( $n < 0 ? '-$' : '$' ) . number_format( abs( $n ) );
}

/** Truncates a label to $len chars with an ellipsis, multibyte-safe. */
function ivysales_truncate( string $s, int $len ): string {
    return mb_strlen( $s ) > $len ? mb_substr( $s, 0, $len - 1 ) . '…' : $s;
}

/**
 * Layout, top to bottom: Active Product Users (with Top 5 TeleRoute
 * Users folded in as rank badges), New TrashFlow Sales / New IvyBucks
 * Sales side by side, Modules Purchased / New Services side by side,
 * and Returns at the very bottom.
 */
function ivysales_render_report( array $report ): void {

    if ( ! empty( $report['error'] ) ) {
        echo '<p class="notice notice-error">' . esc_html( $report['error'] ) . '</p>';
        return;
    }

    $new_haulers    = $report['new_haulers'];
    $new_hauler_ids = $report['new_hauler_ids'] ?? [];
    $new_hauler_usd = $report['new_hauler_dollars'] ?? [];
    $products     = $report['products'];
    $services     = $report['services'];
    $returns      = $report['returns'];
    $ivybucks     = $report['ivybucks'] ?? [];
    $svc_proj_raw = $report['service_projection'] ?? [];
    $top_licenses = $report['top_licenses'] ?? [];
    $active_users = $report['active_users'] ?? [ 'teleroute' => 0, 'cloud' => 0, 'routeopt' => 0, 'avs' => 0, 'servicecontract' => 0, 'activecustomers' => 0, 'saas' => 0 ];

    // Period labels from the query itself, already in the order we want
    // to display: current month on the left, going backwards to the
    // right (m-1, m-2, m-3), with YTD tacked on at the end.
    $periods = array_keys( $new_haulers );
    $chrono  = $periods;

    // Services bill a month behind — a customer who bought software this
    // month won't have a Teleroute/AVS/Route Opt charge post until next
    // cycle even though it's already on their license. Project it into
    // this month's New Services bar using the license flags instead of
    // waiting for the charge, keyed by the same display_name used in $services.
    $service_projection = [
        'Teleroute Truck' => (int) ( $svc_proj_raw['teleroute_truck'] ?? 0 ),
        'AVS'             => (int) ( $svc_proj_raw['avs'] ?? 0 ),
        'Route Opt'       => (int) ( $svc_proj_raw['route_opt'] ?? 0 ),
    ];

    ivysales_print_styles();

    echo '<div class="ivysales-wrap">';

    // ── 1. Active Product Users ──────────────────────────────
    // % Service Contract is derived here (not queried) — Service Contract
    // count divided by Active Customers count — since the report already
    // has both numbers.
    $active_customers_ct = (int) ( $active_users['activecustomers'] ?? 0 );
    $service_contract_ct = (int) ( $active_users['servicecontract'] ?? 0 );
    $service_contract_pct = $active_customers_ct > 0
        ? round( ( $service_contract_ct / $active_customers_ct ) * 100, 1 ) . '%'
        : 'N/A';

    echo '<div class="ivysales-section"><h3 style="text-align:center;">Active Product Users</h3>';

    echo '<div class="ivysales-ticker">';
    $active_tiles = [
        [ 'Act. Cust.', (string) $active_customers_ct ],
        [ 'Svc Ctr.',    $service_contract_ct . ' (' . $service_contract_pct . ')' ],
        [ 'Cloud',       (string) ( $active_users['cloud'] ?? 0 ) ],
        [ 'TeleRoute',   (string) ( $active_users['teleroute'] ?? 0 ) ],
        [ 'AVS',         (string) ( $active_users['avs'] ?? 0 ) ],
        [ 'Route Opt',   (string) ( $active_users['routeopt'] ?? 0 ) ],
        [ 'SaaS',        (string) ( $active_users['saas'] ?? 0 ) ],
    ];
    foreach ( $active_tiles as [ $label, $value ] ) {
        printf(
            '<div class="ivysales-ticker__cell"><div class="ivysales-ticker__val">%s</div><div class="ivysales-ticker__lbl">%s</div></div>',
            esc_html( $value ),
            esc_html( $label )
        );
    }
    echo '</div>';

    ivysales_render_top_licenses_badges( $top_licenses );

    echo '</div>';

    echo '<hr class="ivysales-hr">';

    // ── 2. New Haulers  |  IvyBucks Users (side by side) ─────
    echo '<div class="ivysales-section"><h3 style="text-align:center;">New Sales</h3><div class="ivysales-cols-2">';

    echo '<div><h4>New TrashFlow Sales</h4>';
    ivysales_render_period_bar_chart( $new_haulers, $chrono, $periods[4], 'var(--ivy-c1)', false, $new_hauler_usd );
    ivysales_render_id_crossref( $new_hauler_ids, $periods[0] );
    echo '</div>';

    echo '<div><h4>New IvyBucks Sales</h4>';
    ivysales_render_period_bar_chart( $ivybucks, $chrono, $periods[4], 'var(--ivy-c3)' );
    echo '</div>';

    echo '</div></div>';

    // ── 3. New Software  |  New Services (side by side, graph only) ──
    echo '<div class="ivysales-section">';
    echo '<div class="ivysales-cols-2">';

    echo '<div><h4>Modules Purchased</h4>';
    ivysales_render_item_section( $products, 'Product', 'var(--ivy-c1)', $periods );
    echo '</div>';

    echo '<div><h4>New Services</h4>';
    ivysales_render_item_section( $services, 'Service', 'var(--ivy-c2)', $periods, $service_projection );
    echo '</div>';

    echo '</div></div>';

    echo '<hr class="ivysales-hr">';

    // ── 4. Returns ────────────────────────────────────────────
    echo '<div class="ivysales-section"><h3 style="text-align:center;">Returns</h3>';
    ivysales_render_period_bar_chart( $returns, $chrono, $periods[4], 'var(--ivy-critical)', true );
    echo '</div>';

    echo '</div>'; // .ivysales-wrap
}

/**
 * Font-size settings for the report (px). Keys, labels and defaults live
 * here so the admin page (features/sales-summary/admin.php) and the
 * front-end CSS read the same list. Saved values are in the
 * 'ivy_sales_summary_fonts' option; anything missing falls back to the
 * default.
 */
function ivysales_font_fields(): array {
    return [
        'section_title' => [ 'Section titles (Active Product Users, New Sales, Returns)', 27 ],
        'subtitle'      => [ 'Chart titles (New TrashFlow Sales, Modules Purchased…)', 18 ],
        'tile_value'    => [ 'Top boxes — numbers', 18 ],
        'tile_label'    => [ 'Top boxes — labels', 11 ],
        'badge_title'   => [ '"Top 5 TeleRoute Users" heading', 12 ],
        'badge'         => [ 'Top 5 TeleRoute badges', 14 ],
        'bar_value'     => [ 'Bar charts — count above each bar', 14 ],
        'bar_label'     => [ 'Bar charts — month labels', 14 ],
        'bar_dollars'   => [ 'New TrashFlow Sales — dollar amounts', 14 ],
        'item_name'     => [ 'Modules / Services — item names', 14 ],
        'item_value'    => [ 'Modules / Services — item counts', 14 ],
        'crossref'      => [ 'New customer list (dropdown)', 13 ],
        'small'         => [ 'Small text (legend, month caption, "no activity")', 13 ],
    ];
}

/** Saved font sizes merged over the defaults, as key => int px. */
function ivysales_font_sizes(): array {
    $saved = get_option( 'ivy_sales_summary_fonts', [] );
    $saved = is_array( $saved ) ? $saved : [];
    $out   = [];
    foreach ( ivysales_font_fields() as $key => [ , $default ] ) {
        $v = isset( $saved[ $key ] ) ? (int) $saved[ $key ] : 0;
        $out[ $key ] = ( $v >= 6 && $v <= 72 ) ? $v : $default;
    }
    return $out;
}

function ivysales_print_styles(): void {
    static $printed = false;
    if ( $printed ) return;
    $printed = true;

    $fs   = ivysales_font_sizes();
    $vars = '';
    foreach ( $fs as $key => $px ) {
        $vars .= '--ivy-fs-' . str_replace( '_', '-', $key ) . ':' . (int) $px . 'px;';
    }
    ?>
    <style>
    .ivysales-wrap {
        font-family: 'Roboto', sans-serif;
        margin: 1.5em 0;
        <?php echo $vars; // ints only, built above ?>
        --ivy-ink: #0b0b0b;
        --ivy-ink-2: #52514e;
        --ivy-muted: #898781;
        --ivy-grid: #e1e0d9;
        --ivy-c1: #2a78d6;
        --ivy-c2: #eb6834;
        --ivy-c3: #1baf7a;
        --ivy-critical: #d03b3b;
    }
    html[data-neve-theme="dark"] .ivysales-wrap {
        --ivy-ink: #ffffff;
        --ivy-ink-2: #c3c2b7;
        --ivy-muted: #898781;
        --ivy-grid: #2c2c2a;
        --ivy-c1: #3987e5;
        --ivy-c2: #d95926;
        --ivy-c3: #199e70;
        --ivy-critical: #d03b3b;
    }
    .ivysales-wrap h3 { margin: 0 0 4px; font-size: var(--ivy-fs-section-title); line-height: 1.2; text-transform: uppercase; letter-spacing: 1px; color: var(--ivy-ink); }
    .ivysales-wrap h4 { margin: 0 0 6px; font-size: var(--ivy-fs-subtitle); line-height: 1.25; text-transform: uppercase; letter-spacing: 1px; color: var(--ivy-ink); }
    .ivysales-section { margin-bottom: 1.1em; }
    .ivysales-hr { border: none; border-top: 1px solid var(--ivy-grid); margin: 0 0 1.1em; }
    .ivysales-cols-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; align-items: start; }
    .ivysales-small { font-size: var(--ivy-fs-small); color: var(--ivy-ink-2); margin: 2px 0 0; }

    .ivysales-ticker { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 10px; }
    .ivysales-ticker__cell {
        flex: 1 1 80px; min-width: 72px; text-align: center;
        background: rgba(42,120,214,0.07);
        border-radius: 5px;
        padding: 5px 2px 4px;
    }
    .ivysales-ticker__val { font-size: var(--ivy-fs-tile-value); font-weight: 800; color: var(--ivy-ink); }
    .ivysales-ticker__lbl { font-size: var(--ivy-fs-tile-label); text-transform: uppercase; letter-spacing: 0.02em; color: var(--ivy-ink-2); margin-top: 1px; }
    html[data-neve-theme="dark"] .ivysales-ticker__cell { background: rgba(57,135,229,0.14); }

    .ivysales-badges__title { margin: 0 0 5px; font-size: var(--ivy-fs-badge-title); text-transform: uppercase; letter-spacing: 0.05em; color: var(--ivy-muted); }
    .ivysales-badges { display: flex; flex-wrap: wrap; gap: 6px; }
    .ivysales-badge {
        display: inline-flex; align-items: center; gap: 5px;
        background: rgba(42,120,214,0.13);
        border-radius: 999px;
        padding: 3px 10px 3px 4px;
        font-size: var(--ivy-fs-badge);
        max-width: 100%;
    }
    html[data-neve-theme="dark"] .ivysales-badge { background: rgba(57,135,229,0.22); }
    .ivysales-badge__rank {
        display: inline-flex; align-items: center; justify-content: center; flex: none;
        width: 1.4em; height: 1.4em; border-radius: 50%;
        background: var(--ivy-c1); color: #fff; font-size: 0.85em; font-weight: 700;
    }
    .ivysales-badge__name { min-width: 0; max-width: 12em; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--ivy-ink); }
    .ivysales-badge__val { color: var(--ivy-ink-2); font-weight: 700; }

    /* Charts are plain HTML/CSS (not SVG) so text stays at the size set
       in the admin no matter how narrow the block is. */
    .ivysales-bars { display: flex; gap: 6px; max-width: 460px; margin: 2px 0 14px; }
    .ivysales-bars__col { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; align-items: center; text-align: center; }
    .ivysales-bars__plot {
        width: 100%; height: 110px;
        display: flex; flex-direction: column; justify-content: flex-end; align-items: center;
        border-bottom: 1px solid var(--ivy-grid);
    }
    .ivysales-bars__val { font-size: var(--ivy-fs-bar-value); font-weight: 600; color: var(--ivy-ink); line-height: 1.2; margin-bottom: 3px; }
    .ivysales-bars__bar { width: min(38px, 60%); border-radius: 3px 3px 0 0; }
    .ivysales-bars__lbl { font-size: var(--ivy-fs-bar-label); color: var(--ivy-ink-2); line-height: 1.2; margin-top: 4px; }
    .ivysales-bars__usd { font-size: var(--ivy-fs-bar-dollars); color: var(--ivy-c3); font-weight: 700; line-height: 1.2; margin-top: 2px; white-space: nowrap; }

    .ivysales-items { display: flex; flex-direction: column; gap: 5px; max-width: 460px; margin: 2px 0 4px; }
    .ivysales-items__row { display: grid; grid-template-columns: minmax(0, 40%) 1fr auto; align-items: center; gap: 8px; }
    .ivysales-items__name { font-size: var(--ivy-fs-item-name); color: var(--ivy-ink-2); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ivysales-items__track { display: flex; align-items: center; gap: 6px; min-width: 0; }
    .ivysales-items__bar { height: 0.8em; min-width: 2px; border-radius: 3px; font-size: var(--ivy-fs-item-value); }
    .ivysales-items__val { font-size: var(--ivy-fs-item-value); font-weight: 600; color: var(--ivy-ink); white-space: nowrap; }
    .ivysales-spark { display: inline-flex; align-items: flex-end; gap: 2px; height: 1.1em; font-size: var(--ivy-fs-item-name); }
    .ivysales-spark span { width: 5px; border-radius: 1px; min-height: 1px; }

    .ivysales-legend { display: flex; gap: 16px; flex-wrap: wrap; font-size: var(--ivy-fs-small); color: var(--ivy-ink-2); margin: 2px 0 0; }
    .ivysales-legend__swatch { display: inline-block; width: 0.75em; height: 0.75em; border-radius: 2px; margin-right: 4px; vertical-align: middle; }

    .ivysales-crossref { font-size: var(--ivy-fs-crossref); color: var(--ivy-ink-2); margin: 0 0 4px; }
    .ivysales-crossref summary { cursor: pointer; }
    .ivysales-crossref ul { margin: 4px 0 0; padding-left: 18px; }
    .ivysales-crossref li { margin-bottom: 2px; }
    </style>
    <?php
}

/**
 * Small cross-reference list under New TrashFlow Sales: the actual
 * customer_id + name of every customer counted in this month's bar, so
 * a mismatch between this count and another report can be tracked down
 * to a specific customer instead of guessing at the query logic.
 */
/**
 * Top 5 TeleRoute Users as small wrapping rank badges under the ticker,
 * in the same minimal-footprint spirit as the ticker cells above them —
 * this is the only place this data appears now (the separate ranked
 * bar chart section was removed).
 */
function ivysales_render_top_licenses_badges( array $top_licenses ): void {
    if ( empty( $top_licenses ) ) {
        return;
    }
    echo '<p class="ivysales-badges__title">Top 5 TeleRoute Users</p><div class="ivysales-badges">';
    foreach ( $top_licenses as $i => $entry ) {
        printf(
            '<span class="ivysales-badge"><span class="ivysales-badge__rank">%d</span><span class="ivysales-badge__name">%s</span><span class="ivysales-badge__val">%s</span></span>',
            $i + 1,
            esc_html( $entry['customer_name'] ),
            esc_html( (string) $entry['lic_tr'] )
        );
    }
    echo '</div>';
}

function ivysales_render_id_crossref( array $rows, string $current_label ): void {
    // Always shown for the current month — even at 0 — so it's obvious
    // at a glance whether the count is genuinely zero or something
    // failed to load, rather than the block just disappearing.
    if ( empty( $rows ) ) {
        echo '<p class="ivysales-crossref">' . esc_html( $current_label ) . ' — 0 customers</p>';
        return;
    }
    echo '<details class="ivysales-crossref"><summary>' . esc_html( $current_label ) . ' — ' . count( $rows ) . ' customer(s)</summary><ul>';
    foreach ( $rows as $row ) {
        printf(
            '<li>#%s — %s</li>',
            esc_html( (string) $row['customer_id'] ),
            esc_html( $row['name'] )
        );
    }
    echo '</ul></details>';
}

/**
 * Vertical bar chart for a single metric across the 5 report periods
 * (chronological monthly bars + a visually distinct YTD summary bar).
 * $red_nonzero flips each bar between --ivy-critical (value != 0) and
 * a neutral gray (value == 0) — used for Returns. $dollars (period
 * label => amount) adds a dollar line under each month label.
 *
 * Built in HTML/CSS rather than SVG so the text doesn't shrink when the
 * chart sits in a narrow block.
 */
function ivysales_render_period_bar_chart( array $values, array $chrono_labels, string $ytd_label, string $color_var, bool $red_nonzero = false, array $dollars = [] ): void {
    $show_usd = ! empty( $dollars );

    $max = 1;
    foreach ( $chrono_labels as $lbl ) {
        $max = max( $max, (int) ( $values[ $lbl ] ?? 0 ) );
    }
    $scale_max = $max * 1.3;

    echo '<div class="ivysales-bars" role="img" aria-label="Bar chart by period">';
    foreach ( $chrono_labels as $lbl ) {
        $val    = (int) ( $values[ $lbl ] ?? 0 );
        $is_ytd = ( $lbl === $ytd_label );
        $pct    = $val > 0 ? max( ( $val / $scale_max ) * 100, 2 ) : 0;

        if ( $red_nonzero ) {
            $fill    = $val !== 0 ? $color_var : 'var(--ivy-grid)';
            $opacity = '1';
        } else {
            $fill    = $color_var;
            $opacity = $is_ytd ? '0.5' : '1';
        }

        $title = $lbl . ': ' . $val;
        if ( $show_usd ) {
            $title .= ' — ' . ivysales_usd( $dollars[ $lbl ] ?? 0 );
        }

        echo '<div class="ivysales-bars__col" title="' . esc_attr( $title ) . '">';
        echo '<div class="ivysales-bars__plot">';
        echo '<span class="ivysales-bars__val">' . esc_html( (string) $val ) . '</span>';
        printf(
            '<span class="ivysales-bars__bar" style="height:%.1f%%;background:%s;opacity:%s"></span>',
            $pct, esc_attr( $fill ), esc_attr( $opacity )
        );
        echo '</div>';
        echo '<div class="ivysales-bars__lbl">' . esc_html( $is_ytd ? 'YTD' : $lbl ) . '</div>';
        if ( $show_usd ) {
            echo '<div class="ivysales-bars__usd">' . esc_html( ivysales_usd( $dollars[ $lbl ] ?? 0 ) ) . '</div>';
        }
        echo '</div>';
    }
    echo '</div>';

    if ( $red_nonzero ) {
        echo '<div class="ivysales-legend">'
           . '<span><span class="ivysales-legend__swatch" style="background:var(--ivy-critical)"></span>Customers with returns</span>'
           . '<span><span class="ivysales-legend__swatch" style="background:var(--ivy-grid)"></span>None</span>'
           . '</div>';
    }
}

/**
 * Renders one side of the New Software / New Services pair as a graph
 * only (no detail table): a horizontal bar chart of the current
 * month's top items, each with a small 4-bar trend sparkline
 * (current + prior 3 months) so the history isn't lost.
 */
function ivysales_render_item_section( array $rows, string $name_col, string $color_var, array $periods, array $projection = [] ): void {
    $current_label = $periods[0];
    $trend_labels  = array_slice( $periods, 0, 4 ); // current, m-1, m-2, m-3

    // Services bill a month behind, so a brand-new customer's Teleroute
    // Truck/AVS/Route Opt won't have a charge yet this month even though
    // it's already on their license. $projection (display_name => count)
    // folds that projected count into this month's value so it doesn't
    // look like zero activity.
    $items = [];
    foreach ( $rows as $row ) {
        $name  = $row[ $name_col ];
        $extra = (int) ( $projection[ $name ] ?? 0 );
        if ( $extra > 0 ) {
            $row[ $current_label ] = (float) ( $row[ $current_label ] ?? 0 ) + $extra;
        }
        $items[] = [
            'name'  => $name,
            'value' => (float) ( $row[ $current_label ] ?? 0 ),
            'row'   => $row,
        ];
    }
    usort( $items, fn( $a, $b ) => $b['value'] <=> $a['value'] );
    $top = array_slice( array_filter( $items, fn( $i ) => $i['value'] > 0 ), 0, 6 );

    if ( empty( $top ) ) {
        echo '<p class="ivysales-small">No new activity in ' . esc_html( $current_label ) . '.</p>';
        return;
    }

    $max = max( array_column( $top, 'value' ) ) ?: 1;

    echo '<div class="ivysales-items" role="img" aria-label="' . esc_attr( $current_label ) . '">';
    foreach ( $top as $item ) {
        // Longest bar tops out at 80% of the track so the count beside it fits.
        $pct = max( ( $item['value'] / $max ) * 80, 1 );
        $val = ivysales_fmt( $item['value'] );

        echo '<div class="ivysales-items__row" title="' . esc_attr( $item['name'] . ': ' . $val . ' (' . $current_label . ')' ) . '">';
        echo '<span class="ivysales-items__name">' . esc_html( $item['name'] ) . '</span>';
        printf(
            '<span class="ivysales-items__track"><span class="ivysales-items__bar" style="width:%.1f%%;background:%s"></span><span class="ivysales-items__val">%s</span></span>',
            $pct, esc_attr( $color_var ), esc_html( $val )
        );
        echo ivysales_render_mini_sparkline( $item['row'], $trend_labels, $color_var );
        echo '</div>';
    }
    echo '</div>';
    echo '<p class="ivysales-small">' . esc_html( $current_label ) . '</p>';
}

/**
 * Tiny 4-bar sparkline (current month + prior 3, left to right) at the
 * right edge of an item's row. The current-month bar is full color; the
 * trailing 3 are the same hue at low opacity, so the history reads at a
 * glance without competing with the main bar.
 */
function ivysales_render_mini_sparkline( array $row, array $trend_labels, string $color_var ): string {
    $vals = array_map( fn( $l ) => (float) ( $row[ $l ] ?? 0 ), $trend_labels );
    $max  = max( $vals ) ?: 1;

    $out = '<span class="ivysales-spark">';
    foreach ( $vals as $i => $v ) {
        $pct     = max( ( $v / $max ) * 100, 6 );
        $opacity = $i === 0 ? '1' : '0.35';
        $out .= sprintf(
            '<span style="height:%.1f%%;background:%s;opacity:%s" title="%s"></span>',
            $pct, esc_attr( $color_var ), $opacity,
            esc_attr( $trend_labels[ $i ] . ': ' . ivysales_fmt( $v ) )
        );
    }
    return $out . '</span>';
}

// ---------------------------------------------------------------------------
// Admin: IvyWeb Office → Sales Summary (slug: ivy-sales-summary-settings).
// Lets an admin set the px font size of each text element in the report.
// Field list and defaults come from ivysales_font_fields(); values are
// saved to the 'ivy_sales_summary_fonts' option.
// ---------------------------------------------------------------------------

add_action( 'admin_menu', function () {
    add_submenu_page(
        'ivyweb-office',
        'Sales Summary',
        'Sales Summary',
        'manage_options',
        'ivy-sales-summary-settings',
        'ivysales_admin_page'
    );
}, 12 );

add_action( 'admin_init', function () {
    register_setting( 'ivy_sales_summary_fonts_group', 'ivy_sales_summary_fonts', [
        'type'              => 'array',
        'default'           => [],
        'sanitize_callback' => function ( $input ) {
            // "Reset to defaults" button: clear everything so the
            // defaults in ivysales_font_fields() apply again.
            if ( isset( $_POST['ivysales_reset'] ) ) {
                return [];
            }
            $out = [];
            foreach ( array_keys( ivysales_font_fields() ) as $key ) {
                if ( isset( $input[ $key ] ) && $input[ $key ] !== '' ) {
                    $out[ $key ] = max( 6, min( 72, (int) $input[ $key ] ) );
                }
            }
            return $out;
        },
    ] );
} );

function ivysales_admin_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $fields = ivysales_font_fields();
    $sizes  = ivysales_font_sizes();
    ?>
    <div class="wrap">
        <h1>Sales Summary</h1>
        <p>Font sizes for the <code>[ivy_sales_summary]</code> report, in pixels (6–72). Sizes stay the same however narrow the block is.</p>

        <form method="post" action="options.php">
            <?php settings_fields( 'ivy_sales_summary_fonts_group' ); ?>
            <h2>Font sizes</h2>
            <table class="form-table" role="presentation">
                <?php foreach ( $fields as $key => [ $label, $default ] ) : ?>
                <tr>
                    <th scope="row"><label for="ivysales-fs-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
                    <td>
                        <input type="number" min="6" max="72" step="1" class="small-text"
                               id="ivysales-fs-<?php echo esc_attr( $key ); ?>"
                               name="ivy_sales_summary_fonts[<?php echo esc_attr( $key ); ?>]"
                               value="<?php echo esc_attr( (string) $sizes[ $key ] ); ?>"> px
                        <span class="description" style="margin-left:8px;">Default <?php echo (int) $default; ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            <p class="submit">
                <?php submit_button( 'Save Font Sizes', 'primary', 'submit', false ); ?>
                <?php submit_button( 'Reset to Defaults', 'secondary', 'ivysales_reset', false, [ 'style' => 'margin-left:8px;', 'onclick' => "return confirm('Reset all Sales Summary font sizes to their defaults?');" ] ); ?>
            </p>
        </form>
    </div>
    <?php
}
