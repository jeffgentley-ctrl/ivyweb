<?php
/**
 * Tech Dashboard — In-House Cloud Backup (restore tool)
 *
 * Dropdown data, the background restore job, and its status polling.
 * Endpoints are in ajax.php (itd_cloud_backup_options / _start / _status /
 * _run). Formerly the bottom half of tab-cloud-db.php.
 */
defined( 'ABSPATH' ) || exit;

/**
 * In-house cloud backup — dropdown data.
 * Haulers: cloud-licensed customers from holdlist2 (cronus).
 * Users:   local techs who already have a cloud_<name> database on wizard.
 * Both lists are 1-indexed so the index doubles as the <option value>.
 */
function itd_get_cloud_backup_options(): array {
    $haulers = [];
    try {
        $conn = itd_db('cronus_holdlist');
        $r = $conn->query(
            "SELECT DISTINCT cl.cloud_db_dbname, cl.cloud_db_hostname, cl.hl_id, cl.db_id, c.name
               FROM Customer_licenses AS cl
               JOIN Customers AS c ON cl.hl_id = c.customer_id
              WHERE cl.lic_cloud > 0
                AND cl.cloud_db_dbname <> ''
                AND cl.program_id = '1'
           ORDER BY c.name, c.customer_id"
        );
        if ( $r ) {
            $i = 0;
            while ( $row = $r->fetch_assoc() ) {
                $i++;
                $haulers[ $i ] = [
                    'label' => sprintf( '%s - %d/%d - %s', $row['name'], $row['hl_id'], $row['db_id'], $row['cloud_db_dbname'] ),
                    'db'    => $row['cloud_db_dbname'],
                    'host'  => $row['cloud_db_hostname'],
                ];
            }
        }
        $conn->close();
    } catch ( RuntimeException $e ) {
        error_log( $e->getMessage() );
        return [ 'error' => 'Could not reach the licensing database (cronus).' ];
    }

    $users = [];
    try {
        $conn = itd_db( 'wizard_backup' );
        $r = $conn->query( "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME LIKE 'cloud\\_%' ORDER BY SCHEMA_NAME" );
        if ( $r ) {
            $i = 0;
            while ( $row = $r->fetch_assoc() ) {
                $i++;
                $users[ $i ] = substr( $row['SCHEMA_NAME'], 6 );
            }
        }
        $conn->close();
    } catch ( RuntimeException $e ) {
        error_log( $e->getMessage() );
        return [ 'error' => 'Could not reach the wizard server.' ];
    }

    return [ 'haulers' => $haulers, 'users' => $users ];
}

/**
 * Connects to the hauler's live source database on its Fluffy0X server.
 * Centralized here so prepare() and copy_table() share the same
 * server-selection logic.
 */
function itd_cloud_backup_source_conn( array $hauler ): mysqli {
    $backup_svr = match ( strtolower( $hauler['host'] ) ) {
        'cloud02.trashflow.com' => 'Fluffy02',
        'cloud03.trashflow.com' => 'Fluffy03',
        'cloud04.trashflow.com' => 'Fluffy04',
        default                 => 'Fluffy01',
    };
    // Compressed connection — mirrors the -C flag the original mysqldump
    // command used when reading from this same source server. Only this
    // leg is compressed, matching what the original shell pipe did (the
    // mysql client writing into wizard was never given -C either).
    $creds = itd_db_creds( 'fluffy' ); // user/pass from wp-config.php
    $conn  = mysqli_init();
    if ( ! @$conn->real_connect( $backup_svr, $creds['user'], $creds['pass'], $hauler['db'], 3306, null, MYSQLI_CLIENT_COMPRESS ) ) {
        throw new RuntimeException( "Could not connect to {$backup_svr}: " . mysqli_connect_error() );
    }
    $conn->set_charset( 'utf8mb4' );
    return $conn;
}

/** Primary-key ORDER BY clause for $table (empty string if it has none) —
 * keeps LIMIT/OFFSET pagination stable across separate chunk calls. */
function itd_cloud_backup_order_by( mysqli $src, string $table ): string {
    $orderBy = '';
    $pk = $src->query( "SHOW KEYS FROM `{$table}` WHERE Key_name='PRIMARY'" );
    if ( $pk && $pk->num_rows > 0 ) {
        $cols = [];
        while ( $row = $pk->fetch_assoc() ) $cols[] = '`' . $row['Column_name'] . '`';
        if ( $cols ) $orderBy = ' ORDER BY ' . implode( ',', $cols );
    }
    return $orderBy;
}

/**
 * Streams rows of $table from $src into $dest (already select_db()'d to
 * the target), batching multi-row INSERTs. Used by itd_cloud_backup_run()
 * both for "small table, copy it all right now" (no offset/limit) and
 * "one chunk of a large table" (offset + limit). Pass $limit === null to
 * copy every row with no LIMIT clause at all. Assumes the table structure
 * already exists on $dest.
 */
function itd_cloud_backup_stream_rows( mysqli $src, mysqli $dest, string $table, string $orderBy, ?int $offset = null, ?int $limit = null ): array {
    $limitSql = $limit !== null ? ' LIMIT ' . (int) ( $offset ?? 0 ) . ',' . (int) $limit : '';

    $result = $src->query( "SELECT * FROM `{$table}`{$orderBy}{$limitSql}" );
    if ( $result === false ) {
        return [ 'success' => false, 'message' => "Could not read data from `{$table}`: " . $src->error ];
    }

    $fields = [];
    while ( $f = $result->fetch_field() ) $fields[] = $f->name;
    $colList = $fields ? '`' . implode( '`,`', $fields ) . '`' : '';

    // Rows per multi-row INSERT statement. Bumped from 500 — fewer,
    // bigger statements means fewer round trips to the target for the
    // same amount of data. If this ever throws a "packet too large" (or
    // similar) insert error, the target's max_allowed_packet is smaller
    // than this batch's statement size — lower this number back down.
    $BATCH       = 2000;
    $batch       = [];
    $rows        = 0;
    $insertError = '';

    $flush = function () use ( $dest, $table, $colList, &$batch, &$insertError ) {
        if ( empty( $batch ) ) return true;
        $sql = "INSERT INTO `{$table}` ({$colList}) VALUES " . implode( ',', $batch );
        $ok  = $dest->query( $sql );
        if ( ! $ok ) $insertError = $dest->error;
        $batch = [];
        return $ok;
    };

    while ( $row = $result->fetch_row() ) {
        $vals = array_map( function ( $v ) use ( $dest ) {
            return $v === null ? 'NULL' : "'" . $dest->real_escape_string( $v ) . "'";
        }, $row );
        $batch[] = '(' . implode( ',', $vals ) . ')';
        $rows++;

        if ( count( $batch ) >= $BATCH ) {
            if ( ! $flush() ) break;
        }
    }
    if ( $insertError === '' ) $flush();
    $result->close();

    if ( $insertError !== '' ) {
        return [ 'success' => false, 'message' => "Insert failed on `{$table}`: {$insertError}" ];
    }
    return [ 'success' => true, 'rows' => $rows ];
}

// ── Background restore job ──────────────────────────────────────────
//
// The restore used to be driven by the browser: one AJAX call per step,
// one AJAX call per table chunk, each opening its own fresh connections
// to both the source and target servers. That meant every single call
// paid for a full WordPress boot (core + every active plugin) plus new
// TCP + MySQL auth handshakes on top of the actual row-copying work —
// and it meant the whole restore died the moment the page reloaded (this
// site refreshes the tab after it's been backgrounded 20+ seconds).
//
// This section moves everything server-side: itd_cloud_backup_start()
// kicks off a background job and returns immediately; a separate,
// non-blocking request runs itd_cloud_backup_run(), which opens ONE
// connection to the source and ONE to the target and reuses them for the
// entire job — every table, every chunk, cleanup at the end — instead of
// reconnecting over and over. Progress is written to a transient as it
// goes; the browser just polls itd_cloud_backup_status() to read it,
// which means the restore now keeps running even if the page reloads or
// the tab is closed entirely.
//
// Caveat, stated plainly: this relies on the server actually executing
// that non-blocking self-request in the background, and on PHP being
// allowed to keep running past whatever timeout originally caused the
// "Unexpected token '<'" failures. Both are standard, common patterns —
// but neither can be verified without trying it on this specific host.
// If the job's status never leaves "starting", the self-request likely
// isn't reaching the server (see itd_cloud_backup_start()'s comment).

/** Transient key for a given job id. */
function itd_cloud_backup_job_key( string $job_id ): string {
    return 'itd_cbjob_' . $job_id;
}
function itd_cloud_backup_job_get( string $job_id ) {
    return get_transient( itd_cloud_backup_job_key( $job_id ) );
}
function itd_cloud_backup_job_set( string $job_id, array $job ): void {
    set_transient( itd_cloud_backup_job_key( $job_id ), $job, 2 * HOUR_IN_SECONDS );
}
function itd_cloud_backup_job_progress( string $job_id, int $pct, string $label ): void {
    $job = itd_cloud_backup_job_get( $job_id );
    if ( ! $job ) return;
    $job['percent'] = $pct;
    $job['label']   = $label;
    itd_cloud_backup_job_set( $job_id, $job );
}
function itd_cloud_backup_job_finish( string $job_id, bool $success, string $message, array $extra = [] ): void {
    $job = itd_cloud_backup_job_get( $job_id ) ?: [];
    $job['status']  = 'done';
    $job['success'] = $success;
    $job['message'] = $message;
    $job['percent'] = 100;
    $job['label']   = $success ? 'Done' : 'Failed';
    $job['result']  = $extra;
    itd_cloud_backup_job_set( $job_id, $job );
}

/**
 * Validates inputs, creates a job record, and fires a non-blocking
 * request back to admin-ajax.php to actually run it. Returns immediately
 * with a job_id for the browser to poll — it does NOT wait for the
 * restore to happen.
 */
function itd_cloud_backup_start( int $haulerIdx, int $userIdx, bool $skipImages ): array {
    $options = itd_get_cloud_backup_options();
    if ( isset( $options['error'] ) ) return [ 'success' => false, 'message' => $options['error'] ];
    if ( ! isset( $options['haulers'][ $haulerIdx ] ) ) return [ 'success' => false, 'message' => 'Please select a hauler.' ];
    if ( ! isset( $options['users'][ $userIdx ] ) )     return [ 'success' => false, 'message' => 'Please select a user.' ];

    // Random, unguessable — this doubles as the access token for the
    // unauthenticated itd_cloud_backup_run action below (that request has
    // no logged-in user, so it can't be gated with current_user_can();
    // it's gated by "do you know a job_id that's still in 'starting'
    // status" instead, and it only ever acts on the hauler/user this
    // authenticated call already validated, never on anything the run
    // request itself supplies).
    $job_id = bin2hex( random_bytes( 24 ) );

    itd_cloud_backup_job_set( $job_id, [
        'status'      => 'starting',
        'hauler'      => $haulerIdx,
        'user'        => $userIdx,
        'skip_images' => $skipImages,
        'percent'     => 2,
        'label'       => 'Starting…',
    ] );

    // Fire-and-forget: a 0.01s timeout with blocking=false means this
    // function doesn't wait for a response — WordPress dispatches the
    // request and moves on. The actual work happens in whatever PHP
    // worker process picks up that second request, entirely independent
    // of this one and of the browser.
    wp_remote_post( admin_url( 'admin-ajax.php' ), [
        'timeout'   => 0.01,
        'blocking'  => false,
        'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
        'body'      => [
            'action' => 'itd_cloud_backup_run',
            'job_id' => $job_id,
        ],
    ] );

    return [ 'success' => true, 'job_id' => $job_id ];
}

/**
 * The actual restore, run entirely within one PHP execution. Triggered
 * only by the non-blocking request itd_cloud_backup_start() fires — never
 * called directly by the browser.
 *
 * Opens exactly one connection to the source (Fluffy0X) and one to the
 * target (wizard) and reuses both for everything — listing tables,
 * classifying empty/small/large, every chunk of every large table, and
 * cleanup — closing only when the whole job is done or has failed. The
 * earlier version reconnected on every single chunk; once the per-request
 * HTTP/WordPress-boot overhead was already eliminated, that reconnect
 * churn (a fresh TCP + MySQL auth handshake to each server, repeated
 * dozens of times for one large table alone) became the next biggest cost.
 */
function itd_cloud_backup_run( string $job_id ): void {
    $job = itd_cloud_backup_job_get( $job_id );
    // Unknown job, or one that's already running/finished — a duplicate
    // or stray call to this action is a no-op rather than a re-run.
    if ( ! $job || ( $job['status'] ?? '' ) !== 'starting' ) return;

    $job['status'] = 'running';
    itd_cloud_backup_job_set( $job_id, $job );

    // No browser is waiting on this request's response, so let it run
    // past PHP's normal execution-time limit and keep going even once
    // the (fire-and-forget) caller has stopped listening.
    ignore_user_abort( true );
    @set_time_limit( 0 );

    $haulerIdx  = (int) $job['hauler'];
    $userIdx    = (int) $job['user'];
    $skipImages = (bool) $job['skip_images'];

    $options = itd_get_cloud_backup_options();
    if ( isset( $options['error'] ) ) { itd_cloud_backup_job_finish( $job_id, false, $options['error'] ); return; }
    if ( ! isset( $options['haulers'][ $haulerIdx ] ) ) { itd_cloud_backup_job_finish( $job_id, false, 'Please select a hauler.' ); return; }
    if ( ! isset( $options['users'][ $userIdx ] ) )     { itd_cloud_backup_job_finish( $job_id, false, 'Please select a user.' ); return; }

    $hauler    = $options['haulers'][ $haulerIdx ];
    $username  = $options['users'][ $userIdx ];
    $target_db = 'cloud_' . $username;

    itd_cloud_backup_job_progress( $job_id, 3, 'Connecting…' );

    try {
        $dest = itd_db( 'wizard_backup' );
    } catch ( RuntimeException $e ) {
        error_log( $e->getMessage() );
        itd_cloud_backup_job_finish( $job_id, false, 'Could not reach the wizard server.' );
        return;
    }
    try {
        $src = itd_cloud_backup_source_conn( $hauler );
    } catch ( RuntimeException $e ) {
        $dest->close();
        error_log( $e->getMessage() );
        itd_cloud_backup_job_finish( $job_id, false, $e->getMessage() );
        return;
    }

    itd_cloud_backup_job_progress( $job_id, 5, 'Preparing target database…' );

    $dest->query( "DROP DATABASE IF EXISTS `{$target_db}`" );
    if ( ! $dest->query( "CREATE DATABASE `{$target_db}`" ) ) {
        $err = $dest->error;
        $src->close(); $dest->close();
        itd_cloud_backup_job_finish( $job_id, false, "Could not (re)create {$target_db}: {$err}" );
        return;
    }
    $dest->select_db( $target_db );
    $dest->query( 'SET FOREIGN_KEY_CHECKS=0' );

    $allTables = [];
    $r = $src->query( 'SHOW TABLES' );
    if ( $r ) while ( $row = $r->fetch_row() ) $allTables[] = $row[0];

    if ( $skipImages ) {
        $allTables = array_values( array_filter( $allTables, fn( $t ) => strcasecmp( $t, 'Images' ) !== 0 ) );
    }

    if ( empty( $allTables ) ) {
        $src->close(); $dest->close();
        itd_cloud_backup_job_finish( $job_id, false, 'Source database has no tables to copy.' );
        return;
    }

    // Blank tables and small non-empty ones (≤ SMALL_LIMIT, the same as
    // one chunk's worth below) are copied right here — there's no reason
    // to route anything through the chunk loop that would only ever take
    // one pass anyway. $tables ends up holding only the genuinely large
    // ones, each as [name, rowCount-or-null] — rowCount is already known
    // from the classification COUNT(*) here, so the chunk loop below
    // doesn't need to re-count it.
    $SMALL_LIMIT = 50000;
    $tables      = [];
    $emptyN      = 0;
    $smallN      = 0;

    foreach ( $allTables as $table ) {
        $chk    = $src->query( "SELECT 1 FROM `{$table}` LIMIT 1" );
        $hasRow = $chk && $chk->num_rows > 0;

        if ( ! $hasRow ) {
            $createRow = $src->query( "SHOW CREATE TABLE `{$table}`" )->fetch_row();
            $createSql = $createRow[1] ?? null;
            if ( $createSql ) {
                $dest->query( "DROP TABLE IF EXISTS `{$table}`" );
                if ( $dest->query( $createSql ) ) {
                    $emptyN++;
                    continue;
                }
            }
            // Couldn't read/create structure here — fall back to the
            // chunk loop so the error surfaces properly instead of being
            // silently swallowed.
            $tables[] = [ $table, null ];
            continue;
        }

        $cr       = $src->query( "SELECT COUNT(*) FROM `{$table}`" );
        $rowCount = ( $cr && ( $row = $cr->fetch_row() ) ) ? (int) $row[0] : null;

        if ( $rowCount !== null && $rowCount <= $SMALL_LIMIT ) {
            $createRow = $src->query( "SHOW CREATE TABLE `{$table}`" )->fetch_row();
            $createSql = $createRow[1] ?? null;
            if ( $createSql ) {
                $dest->query( "DROP TABLE IF EXISTS `{$table}`" );
                if ( $dest->query( $createSql ) ) {
                    $orderBy = itd_cloud_backup_order_by( $src, $table );
                    $copied  = itd_cloud_backup_stream_rows( $src, $dest, $table, $orderBy );
                    if ( $copied['success'] ) {
                        $smallN++;
                        continue;
                    }
                }
            }
        }

        $tables[] = [ $table, $rowCount ];
    }

    if ( $emptyN || $smallN ) {
        $bits = [];
        if ( $emptyN ) $bits[] = "{$emptyN} empty";
        if ( $smallN ) $bits[] = "{$smallN} small";
        itd_cloud_backup_job_progress( $job_id, 8, implode( ', ', $bits ) . ' tables already copied during prep…' );
    }

    $CHUNK = 50000;
    $n     = max( count( $tables ), 1 );

    foreach ( $tables as $i => [ $table, $knownTotal ] ) {
        $offset        = 0;
        $done          = false;
        $totalRows     = $knownTotal;
        $rowsSoFar     = 0;
        $cachedOrderBy = null;
        $firstChunk    = true;
        $tableBasePct  = 8 + (int) round( ( $i / $n ) * 82 );
        $tableSpanPct  = (int) round( ( 1 / $n ) * 82 );

        while ( ! $done ) {
            if ( $firstChunk ) {
                $createRow = $src->query( "SHOW CREATE TABLE `{$table}`" )->fetch_row();
                $createSql = $createRow[1] ?? null;
                if ( ! $createSql ) {
                    $src->close(); $dest->close();
                    itd_cloud_backup_job_finish( $job_id, false, "Could not read structure for `{$table}`." );
                    return;
                }
                $dest->query( "DROP TABLE IF EXISTS `{$table}`" );
                if ( ! $dest->query( $createSql ) ) {
                    $err = $dest->error;
                    $src->close(); $dest->close();
                    itd_cloud_backup_job_finish( $job_id, false, "Could not create `{$table}` on target: {$err}" );
                    return;
                }
                if ( $totalRows === null ) {
                    $cr = $src->query( "SELECT COUNT(*) FROM `{$table}`" );
                    if ( $cr && ( $row = $cr->fetch_row() ) && $row[0] !== null ) $totalRows = (int) $row[0];
                }
                $cachedOrderBy = itd_cloud_backup_order_by( $src, $table );
                $firstChunk    = false;
            }

            $copied = itd_cloud_backup_stream_rows( $src, $dest, $table, $cachedOrderBy, $offset, $CHUNK );
            if ( ! $copied['success'] ) {
                $src->close(); $dest->close();
                itd_cloud_backup_job_finish( $job_id, false, $copied['message'] ?? "Failed copying table \"{$table}\"." );
                return;
            }

            $rowsThisChunk = $copied['rows'];
            $rowsSoFar    += $rowsThisChunk;
            $offset       += $rowsThisChunk;
            $done          = $rowsThisChunk < $CHUNK;

            $pct = $tableBasePct + ( $totalRows ? (int) round( ( $rowsSoFar / max( $totalRows, 1 ) ) * $tableSpanPct ) : 0 );
            $label = $totalRows
                ? sprintf( 'Copying table %d of %d: %s (%s of %s rows)…', $i + 1, count( $tables ), $table, number_format( $rowsSoFar ), number_format( $totalRows ) )
                : sprintf( 'Copying table %d of %d: %s…', $i + 1, count( $tables ), $table );
            itd_cloud_backup_job_progress( $job_id, min( 90, $pct ), $label );
        }
    }

    itd_cloud_backup_job_progress( $job_id, 92, 'Cleaning up…' );
    $dest->query( "DELETE FROM `{$target_db}`.Licenses_in_use" );
    $dest->query( "DELETE FROM `{$target_db}`.File_lock" );

    $src->close();
    $dest->close();

    $message = "Restored to cloud_{$username}.";
    itd_cloud_backup_job_finish( $job_id, true, $message, [
        'success'  => true,
        'message'  => $message,
        'hostname' => 'wizard',
        'username' => $username,
        'password' => $username,
    ] );
}

/** Browser polls this for progress — just reads the job transient. */
function itd_cloud_backup_status( string $job_id ): array {
    $job = itd_cloud_backup_job_get( $job_id );
    if ( ! $job ) return [ 'success' => false, 'message' => 'Unknown or expired restore job.' ];
    return [ 'success' => true, 'job' => $job ];
}
