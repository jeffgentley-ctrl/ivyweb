<?php
/**
 * ITD — Database connection factory
 *
 * Credentials live in wp-config.php (IVYWEB_DB_CREDENTIALS), not here.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns a mysqli connection or throws on failure.
 *
 * @param string $preset  One of the keys in itd_db_configs()
 * @return mysqli
 * @throws RuntimeException
 */
function itd_db( string $preset ): mysqli {
    $c    = itd_db_creds( $preset );
    $port = $c['port'] ?? 3306;

    // Timeouts so a slow/unreachable server can't tie up a PHP worker for
    // a minute or more (the old `new mysqli()` had no timeout at all).
    // Connect: 5s for every preset. Read: 20s for everything except
    // wizard_backup, which the cloud backup restore uses for long-running
    // writes that legitimately take longer.
    $conn = mysqli_init();
    $conn->options( MYSQLI_OPT_CONNECT_TIMEOUT, 5 );
    if ( $preset !== 'wizard_backup' && defined( 'MYSQLI_OPT_READ_TIMEOUT' ) ) {
        $conn->options( MYSQLI_OPT_READ_TIMEOUT, 20 );
    }

    try {
        $ok = @$conn->real_connect( $c['host'], $c['user'], $c['pass'], $c['db'], $port );
    } catch ( mysqli_sql_exception $e ) {
        throw new RuntimeException( "ITD DB connect failed ({$preset}): " . $e->getMessage() );
    }
    if ( ! $ok || $conn->connect_errno ) {
        throw new RuntimeException( "ITD DB connect failed ({$preset}): " . $conn->connect_error );
    }

    $conn->set_charset( 'utf8mb4' );
    return $conn;
}

/**
 * Credential store — lives in wp-config.php as the IVYWEB_DB_CREDENTIALS
 * constant (an array of presets: host / user / pass / db / optional port),
 * so no passwords are kept in the plugin. Add / update servers there.
 */
function itd_db_configs(): array {
    return ( defined( 'IVYWEB_DB_CREDENTIALS' ) && is_array( IVYWEB_DB_CREDENTIALS ) )
        ? IVYWEB_DB_CREDENTIALS
        : [];
}

/**
 * Returns one preset's credentials, or throws a clear error if it isn't
 * in wp-config.php. Callers already catch RuntimeException and show a
 * "data unavailable" message, so a missing entry never takes a page down.
 *
 * @throws RuntimeException
 */
function itd_db_creds( string $preset ): array {
    $configs = itd_db_configs();
    if ( ! isset( $configs[ $preset ] ) ) {
        throw new RuntimeException( "ITD: DB credentials for '{$preset}' are not configured — add it to IVYWEB_DB_CREDENTIALS in wp-config.php." );
    }
    return $configs[ $preset ] + [ 'host' => '', 'user' => '', 'pass' => '', 'db' => '' ];
}

/**
 * wpdb connection for a preset (used by the TeleRoute license reset).
 *
 * @throws RuntimeException
 */
function itd_wpdb( string $preset ): wpdb {
    $c = itd_db_creds( $preset );
    return new wpdb( $c['user'], $c['pass'], $c['db'], $c['host'] );
}

/** Returns just the cloud server preset keys, in display order. */
function itd_cloud_servers(): array {
    return [ 'cloud01', 'cloud02', 'cloud03', 'cloud04' ];
}
