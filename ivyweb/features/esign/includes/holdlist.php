<?php
/**
 * Hold List lookups for the EFT authorization.
 *
 * Uses the same login as the quote builder: the 'holdlist' entry of
 * IVYWEB_DB_CREDENTIALS in wp-config.php. Read-only.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'IVY_ESIGN_HL_PROGRAM_ID' ) )     define( 'IVY_ESIGN_HL_PROGRAM_ID', 1 );         // Customer_licenses.program_id for Trash Flow
if ( ! defined( 'IVY_ESIGN_HL_CONTACTS_TABLE' ) ) define( 'IVY_ESIGN_HL_CONTACTS_TABLE', 'Contacts' );

/** @return mysqli|string connection, or an error message */
function ivy_esign_hl_connect() {
    $creds = ( defined( 'IVYWEB_DB_CREDENTIALS' ) && is_array( IVYWEB_DB_CREDENTIALS ) ) ? ( IVYWEB_DB_CREDENTIALS['holdlist'] ?? [] ) : [];
    $host  = (string) ( $creds['host'] ?? '' );
    $name  = (string) ( $creds['db'] ?? '' );
    $user  = (string) ( $creds['user'] ?? '' );
    $pass  = (string) ( $creds['pass'] ?? '' );
    if ( $host === '' || $name === '' || $user === '' ) {
        return 'Hold List login not set in wp-config.php — enter the details by hand.';
    }
    if ( ! class_exists( 'mysqli' ) ) return 'PHP mysqli extension is missing — enter the details by hand.';
    $port = null;
    if ( preg_match( '/^(.+):(\d+)$/', $host, $m ) ) {
        [ $host, $port ] = [ $m[1], (int) $m[2] ];
    }
    mysqli_report( MYSQLI_REPORT_OFF );
    $db = mysqli_init();
    if ( ! $db ) return 'Can\'t reach Hold List — enter the details by hand.';
    $db->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 );
    if ( ! @$db->real_connect( $host, $user, $pass, $name, $port ) ) {
        return 'Can\'t reach Hold List — enter the details by hand.';
    }
    $db->set_charset( 'utf8mb4' );
    return $db;
}

/** Rows for a query built only from integers. Null on failure. */
function ivy_esign_hl_rows( mysqli $db, string $sql ): ?array {
    $res = $db->query( $sql );
    if ( ! $res ) return null;
    $rows = [];
    while ( $r = $res->fetch_assoc() ) $rows[] = $r;
    $res->free();
    return $rows;
}

/** First non-empty value from a row whose column name matches $pattern. */
function ivy_esign_hl_pick( array $row, string $pattern ): string {
    foreach ( $row as $k => $v ) {
        if ( preg_match( $pattern, (string) $k ) && trim( (string) $v ) !== '' ) return trim( (string) $v );
    }
    return '';
}

/**
 * Everything the EFT form needs for one customer.
 *
 * @return array{ok:bool, error?:string, business?:string, address?:string,
 *               email?:string, contacts?:array, services?:array, notes?:array}
 */
function ivy_esign_hl_fetch( int $hlId ): array {
    if ( $hlId <= 0 ) return [ 'ok' => false, 'error' => 'Enter a Hold List ID.' ];
    $db = ivy_esign_hl_connect();
    if ( is_string( $db ) ) return [ 'ok' => false, 'error' => $db ];

    $customers = ivy_esign_hl_rows( $db, 'SELECT * FROM Customers WHERE customer_id = ' . $hlId . ' LIMIT 1' );
    $contacts  = ivy_esign_hl_rows( $db, 'SELECT * FROM `' . IVY_ESIGN_HL_CONTACTS_TABLE . '` WHERE customer_id = ' . $hlId );
    $licenses  = ivy_esign_hl_rows( $db, 'SELECT * FROM Customer_licenses WHERE hl_id = ' . $hlId
        . ' AND program_id = ' . (int) IVY_ESIGN_HL_PROGRAM_ID
        . ' ORDER BY (CASE WHEN deleted = 0 OR deleted IS NULL THEN 0 ELSE 1 END), lic_id DESC LIMIT 1' );
    $db->close();

    if ( $customers === null ) return [ 'ok' => false, 'error' => 'Hold List lookup failed — enter the details by hand.' ];
    if ( ! $customers )        return [ 'ok' => false, 'error' => 'No Hold List customer #' . $hlId . '.' ];
    $c = $customers[0];

    $street  = trim( trim( (string) ( $c['bill_addr_street'] ?? '' ) ) . ' ' . trim( (string) ( $c['bill_addr_street2'] ?? '' ) ) );
    $state   = trim( (string) ( $c['bill_addr_state'] ?? '' ) );
    $city    = trim( trim( (string) ( $c['bill_addr_city'] ?? '' ) ) . ( $state !== '' ? ', ' . $state : '' ) . ' ' . trim( (string) ( $c['bill_addr_zip'] ?? '' ) ) );
    $address = implode( "\n", array_filter( [ $street, trim( $city, ', ' ) ] ) );

    $people = [];
    foreach ( $contacts ?? [] as $p ) {
        if ( ! empty( $p['deleted'] ) ) continue;
        if ( strcasecmp( trim( (string) ( $p['status'] ?? '' ) ), 'Left Company' ) === 0 ) continue;
        $name = trim( (string) ( $p['name'] ?? '' ) );
        if ( $name === '' ) continue;
        $people[] = [
            'name'    => $name,
            'title'   => trim( (string) ( $p['title'] ?? '' ) ),
            'email'   => ivy_esign_hl_pick( $p, '/e-?mail/i' ),
            'primary' => ! empty( $p['isPrimaryUser'] ) || ! empty( $p['isOwner'] ),
        ];
    }
    usort( $people, fn( $a, $b ) => ( $b['primary'] <=> $a['primary'] ) ?: strcasecmp( $a['name'], $b['name'] ) );

    $notes = [];
    if ( $licenses === null )   $notes[] = 'License lookup failed — pick the services by hand.';
    elseif ( ! $licenses )      $notes[] = 'No Trash Flow license found — pick the services by hand.';

    $sc         = substr( (string) ( $c['scdate'] ?? '' ), 0, 10 );
    $onContract = (int) ( $c['isEFT'] ?? 0 ) === 1 || ( $sc !== '' && ! in_array( $sc, [ '1980-12-31', '0000-00-00' ], true ) );

    return [
        'ok'       => true,
        'business' => trim( (string) ( $c['name'] ?? '' ) ),
        'address'  => $address,
        'email'    => ivy_esign_hl_pick( $c, '/e-?mail/i' ),
        'contacts' => $people,
        'services' => ivy_esign_services_from_license( $licenses[0] ?? null, $onContract ),
        'notes'    => $notes,
    ];
}

/** Quote-builder line columns that are monthly services, mapped to catalog keys. */
function ivy_esign_quote_column_map(): array {
    return [
        'saas_package'     => 'saas',
        'service_contract' => 'service',
        'alic_tr'          => 'teleroute',
        'alic_avs'         => 'avs',
        'alic_route_op'    => 'route_op',
        'alic_cloud'       => 'cloud',
    ];
}

/**
 * Monthly services the customer can pay for.
 * Keys are stable slugs; labels are what prints on the form.
 */
function ivy_esign_service_catalog(): array {
    return apply_filters( 'ivy_esign_service_catalog', [
        'saas'         => 'Trash Flow SaaS subscription',
        'service'      => 'Service contract',
        'teleroute'    => 'TeleRoute',
        'avs'          => 'Address Verification (AVS)',
        'route_op'     => 'Route Optimization',
        'cloud'        => 'Cloud Access',
        'trashbilling' => 'TrashBilling.com',
    ] );
}

/** Which catalog services this license has. Returns list of slugs. */
function ivy_esign_services_from_license( ?array $lic, bool $onContract ): array {
    if ( ! $lic ) return [];
    $has = function ( string $col ) use ( $lic ): bool {
        $v = (int) ( $lic[ str_replace( 'alic_', 'lic_', $col ) ] ?? 0 ) + (int) ( $lic[ $col ] ?? 0 );
        return $v > 0;
    };
    $out = [];
    if ( (int) ( $lic['is_saas'] ?? 0 ) === 1 ) $out[] = 'saas';
    elseif ( $onContract )                     $out[] = 'service';
    if ( $has( 'alic_tr' ) )       $out[] = 'teleroute';
    if ( $has( 'alic_avs' ) )      $out[] = 'avs';
    if ( $has( 'alic_route_op' ) ) $out[] = 'route_op';
    if ( $has( 'alic_cloud' ) )    $out[] = 'cloud';
    return $out;
}
