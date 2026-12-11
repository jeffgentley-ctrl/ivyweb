<?php
/**
 * Tech Dashboard — data functions
 *
 * Every query that feeds a dashboard panel or lookup lives here. Called
 * by ajax.php (mainly itd_get_dashboard_all(), the single cached request
 * the page polls). Formerly split across tab-dashboard.php,
 * tab-bulk-email.php, tab-cloud-db.php and tab-teleroute.php — those
 * names were left over from when the dashboard had separate tabs.
 *
 * The Cloud Backup restore tool lives in cloud-backup.php.
 */
defined( 'ABSPATH' ) || exit;


// ── Dashboard panels: server status, tech board, on-call, bugs, email, RouteOpt, TR licenses ──

function itd_get_server_status(): array {
    $cache_key = 'itd_server_status';
    $cached    = get_transient( $cache_key );
    if ( $cached !== false ) return $cached;

    $response = wp_remote_get( 'https://ivycomputer.com/server_status.html', [ 'timeout' => 10 ] );
    if ( is_wp_error( $response ) ) return [ 'error' => $response->get_error_message() ];

    $body    = wp_remote_retrieve_body( $response );
    $lines   = explode( "\n", $body );
    $servers = [];
    $updated = '';
    $all_ok  = true;

    foreach ( $lines as $line ) {
        $line = trim( $line );
        if ( str_starts_with( $line, '### Current Server status' ) ) {
            if ( preg_match( '/as of (.+)$/', $line, $m ) ) $updated = trim( $m[1] );
            continue;
        }
        if ( str_starts_with( $line, '|' ) && ! str_contains( $line, '---' ) && ! str_contains( $line, 'Server' ) ) {
            $parts = array_values( array_filter( array_map( 'trim', explode( '|', $line ) ), fn($p) => $p !== '' ) );
            if ( count( $parts ) >= 2 ) {
                // Keep every server (not just problem ones) so "View Details" can list them all.
                $servers[] = [ 'name' => $parts[0], 'status' => $parts[1] ];
                if ( strtolower( $parts[1] ) !== 'ok' ) $all_ok = false;
            }
        }
    }

    $result = [ 'all_ok' => $all_ok, 'servers' => $servers, 'updated_at' => $updated ];
    set_transient( $cache_key, $result, 10 * MINUTE_IN_SECONDS );
    return $result;
}

function itd_get_tech_board(): array {
    try {
        $conn = itd_db( 'holdlist' );
        $r = $conn->query( "
            SELECT SUM(action='st') AS st_total, SUM(action='lm') AS lm_total, SUM(action='cb') AS cb_total
            FROM Hold_Records WHERE record_status IN (1,2) AND role_id IN (6,98,102)
        ");
        $t = $r ? $r->fetch_assoc() : [];
        $r = $conn->query( "
            SELECT SUM(action='st') AS st_ot, SUM(action='lm') AS lm_ot, SUM(action='cb') AS cb_ot
            FROM Hold_Records WHERE record_status IN (1,2) AND role_id IN (6,98,102)
              AND time_added <= DATE_SUB(NOW(), INTERVAL 2 HOUR)
        ");
        $o = $r ? $r->fetch_assoc() : [];
        $conn->close();
        return [
            'st' => [ 'total' => (int)($t['st_total']??0), 'overtime' => (int)($o['st_ot']??0) ],
            'lm' => [ 'total' => (int)($t['lm_total']??0), 'overtime' => (int)($o['lm_ot']??0) ],
            'cb' => [ 'total' => (int)($t['cb_total']??0), 'overtime' => (int)($o['cb_ot']??0) ],
        ];
    } catch ( RuntimeException $e ) {
        error_log( $e->getMessage() );
        return [ 'error' => 'Tech Board data unavailable.' ];
    }
}

function itd_get_phone_status(): array {
    try {
        $conn = itd_db( 'holdlist' );
        $r    = $conn->query( "SELECT current_group, max_group, temp_group, temp_till FROM On_Call LIMIT 1" );
        $oc   = $r ? $r->fetch_assoc() : null;
        if ( ! $oc ) { $conn->close(); return [ 'error' => 'On_Call table is empty.' ]; }

        $today        = date('Y-m-d');
        $is_temp      = !empty($oc['temp_group']) && $oc['temp_till'] >= $today;
        $active_group = $is_temp ? (int)$oc['temp_group'] : (int)$oc['current_group'];
        $next_group   = ($active_group % (int)$oc['max_group']) + 1;

        $stmt = $conn->prepare("SELECT u.name FROM On_Call_Rotation ocr JOIN Users u ON ocr.user_id=u.user_id WHERE ocr.group_id=? AND u.deleted=0 AND u.canOnCall=1 ORDER BY u.name");
        $stmt->bind_param('i', $active_group);
        $stmt->execute();
        $current = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'name');
        $stmt->close();

        $stmt = $conn->prepare("SELECT u.name FROM On_Call_Rotation ocr JOIN Users u ON ocr.user_id=u.user_id WHERE ocr.group_id=? AND u.deleted=0 AND u.canOnCall=1 ORDER BY u.name");
        $stmt->bind_param('i', $next_group);
        $stmt->execute();
        $next = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'name');
        $stmt->close();
        $conn->close();

        return [ 'current_users' => $current, 'next_users' => $next, 'is_temp' => $is_temp, 'temp_till' => $oc['temp_till'] ?? '' ];
    } catch ( RuntimeException $e ) {
        error_log( $e->getMessage() );
        return [ 'error' => 'Phone status unavailable.' ];
    }
}

/**
 * Known Bugs — cached 15 min, shared by everyone. The page only asks for it
 * when someone opens the (collapsed-by-default) Known Bugs panel. The query
 * holds a read lock on Workorders (MyISAM) for about a second, which users
 * of the main system notice, so it must not run on every dashboard refresh.
 * $force (the panel's Refresh button) re-runs it only if the cached copy is
 * more than 60 seconds old, so repeated clicks can't hammer the server.
 */
function itd_get_known_bugs(bool $force = false): array {
    $cache = get_transient('itd_known_bugs');
    if (is_array($cache) && isset($cache['t'], $cache['data'])) {
        $age = time() - (int)$cache['t'];
        if (!$force || $age < 60) return $cache['data'] + ['updated' => (int)$cache['t']];
    }
    $data = itd_query_known_bugs();
    $now  = time();
    if (!isset($data['error'])) set_transient('itd_known_bugs', ['t' => $now, 'data' => $data], 15 * MINUTE_IN_SECONDS);
    return $data + ['updated' => $now];
}

function itd_query_known_bugs(): array {
    try {
        $conn = itd_db( 'holdlist' );
        // Some workorders have more than one Workorder_Stages row with
        // state_flag=1 ("current stage") — confirmed via diagnostic:
        // dozens of workorders have 2-5 such rows, some as many as 5. The
        // old query joined on state_flag=1 alone and grouped by
        // workorder_id while selecting non-aggregated columns
        // (current_status, description); MySQL allows that but picks an
        // arbitrary — though consistent — row for those columns when a
        // group has more than one match. That's why this panel was
        // frozen: it was always resolving to the same stale duplicate
        // stage rather than each workorder's actual latest one.
        //
        // Fix: pin the join to each workorder's single most-recent
        // state_flag=1 row (by date_last_in, tie-broken by stage_id) via
        // a correlated subquery. That makes the join structurally return
        // at most one row per workorder, so the GROUP BY that was masking
        // the ambiguity isn't needed any more either.
        //
        // Second fix (found via diagnostic after deploying the above): the
        // "NOT IN (... status_id=68 AND state_flag=2)" exclusion was meant
        // to hide something, but state_flag=2 means "a stage this
        // workorder already completed" — not "currently sitting there."
        // Status 68 (Release) is a routine step almost every bug workorder
        // passes through on its way to wherever it is now, so that clause
        // was silently blacklisting nearly every active workorder that had
        // ever been through Release, which is most of them. Removed —
        // filtering by current status (the status_id IN (...) above) is
        // what actually determines whether something's still open.
        $r = $conn->query("
            SELECT wo.workorder_id AS id, wo.description, wo.opened_on AS date_reported,
                   wo.reported_ver, wsv.name AS current_status
            FROM Workorders wo
            JOIN Workorder_Stages ws ON wo.workorder_id = ws.wo_id
                                     AND ws.state_flag = 1
                                     AND ws.status_id IN (1,29,69,98,95,30,61,17,92,26)
                                     AND ws.stage_id = (
                                         SELECT ws2.stage_id
                                         FROM Workorder_Stages ws2
                                         WHERE ws2.wo_id = ws.wo_id AND ws2.state_flag = 1
                                         ORDER BY ws2.date_last_in DESC, ws2.stage_id DESC
                                         LIMIT 1
                                     )
            JOIN Workorder_Status_V2 wsv ON ws.status_id = wsv.status_id
            WHERE wo.type=4 AND wo.program_id=1 AND wo.deleted=0 AND wo.closed=0
              AND wo.workorder_id NOT IN (
                  SELECT wo_id FROM Workorder_customer_xref GROUP BY wo_id
                  HAVING COUNT(*)=1 AND MAX(customer_id)=3548
              )
            ORDER BY wo.opened_on ASC
        ");
        $bugs = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
        $conn->close();
        return [ 'bugs' => $bugs ];
    } catch ( RuntimeException $e ) {
        error_log( $e->getMessage() );
        return [ 'error' => 'Known bugs data unavailable.' ];
    }
}

function itd_get_email_pipeline(): array {
    try {
        $conn    = itd_db('cronus_email');
        $pending = [];
        $total   = 0;
        // tf_email_bills only — no join to holdlist2 (the two databases are
        // moving to separate servers). Shows the hauler DB ID, no name.
        $r = $conn->query("
            SELECT e.hauler_id, COUNT(*) AS num
            FROM tf_email_bills.Emails_pending_out AS e
            GROUP BY e.hauler_id ORDER BY num DESC LIMIT 10
        ");
        if ($r) while ($row=$r->fetch_assoc()) { $pending[]=['hauler_id'=>(int)$row['hauler_id'],'num'=>(int)$row['num']]; $total+=(int)$row['num']; }
        // "Sent (last 15 min)" count removed 2026-10-15 — it queried
        // Emails_ARCHIVED (~112M rows, no index on email_sent) up to once a
        // minute and was slowing the email server down.
        $conn->close();
        return ['pending'=>$pending,'total_pending'=>$total];
    } catch (RuntimeException $e) {
        error_log($e->getMessage());
        return ['error'=>'Email pipeline data unavailable.'];
    }
}

function itd_get_routeopt(): array {
    static $labels=[1=>'Awaiting Distance Matrix',2=>'Calculating Distance Matrix',3=>'Awaiting Stop Optimization',4=>'Running Stop Optimization',5=>'Awaiting Final Path Routing',6=>'Final Path Routing',7=>'Packaging for Return'];
    try {
        $conn=itd_db('cronus_holdlist');
        $batches=[];
        $r=$conn->query("SELECT hauler_id,batch_size,route_name,sent_comp,batch_in,status FROM RouteOpt_Batches WHERE status<>8 ORDER BY batch_in ASC");
        if ($r) while ($row=$r->fetch_assoc()) { $row['status_label']=$labels[(int)$row['status']]??'Unknown'; $batches[]=$row; }
        $conn->close();
        return ['batches'=>$batches];
    } catch (RuntimeException $e) {
        error_log($e->getMessage());
        return ['error'=>'RouteOpt data unavailable.'];
    }
}

function itd_get_tr_licenses(int $hauler_id): array {
    if ($hauler_id<=0) return ['error'=>'Invalid hauler ID.'];
    try {
        $conn=itd_db('teleroute');
        $stmt=$conn->prepare("SELECT h.hauler_id,h.name,h.data_to_web,h.num_licenses,COUNT(l.license_num) AS lics_in_use FROM Haulers AS h LEFT JOIN Licenses_in_use AS l ON h.hauler_id=l.hauler_id WHERE h.hauler_id=? GROUP BY h.hauler_id");
        $stmt->bind_param('i',$hauler_id);$stmt->execute();
        $row=$stmt->get_result()->fetch_assoc();$stmt->close();$conn->close();
        if (!$row) return ['error'=>"Hauler #{$hauler_id} not found."];
        $row['lics_in_use']=(int)$row['lics_in_use'];$row['num_licenses']=(int)$row['num_licenses'];
        $row['at_limit']=$row['lics_in_use']>=$row['num_licenses']&&$row['num_licenses']>0;
        return $row;
    } catch (RuntimeException $e) { error_log($e->getMessage()); return ['error'=>'TeleRoute data unavailable.']; }
}


// ── Bulk Email Jobs ─────────────────────────────────────────

/**
 * Bulk email jobs for ONE hauler DB ID (entered by the user — nothing loads
 * automatically). Kept off the full table on purpose: bulk_email_jobs is
 * MyISAM and the sender updates progress/heartbeat on it constantly, so any
 * read that scans it holds up sending. Both queries below stay on the
 * indexed batch_id column:
 *   1. newest batch_id (index lookup, instant)
 *   2. that hauler's jobs among the newest ITD_BULK_RECENT_BATCHES batches
 *      (≈ the last couple of weeks), via a batch_id range.
 * No join to holdlist2 and no reading bulk_email_data's XML.
 */
defined('ITD_BULK_RECENT_BATCHES') || define('ITD_BULK_RECENT_BATCHES', 500);

function itd_get_bulk_email(int $hauler_id): array {
    if ($hauler_id <= 0) return ['error' => 'Enter a hauler DB ID.'];

    $cache_key = 'itd_bulk_email_h' . $hauler_id;
    $cached    = get_transient($cache_key);
    if ($cached !== false) return $cached;

    try {
        $conn = itd_db('rhea_email');

        $r = $conn->query("SELECT MAX(batch_id) AS m FROM tf_email_bills.bulk_email_jobs");
        if ($r === false) {
            $err = $conn->error; $conn->close();
            error_log('itd_get_bulk_email: ' . $err);
            return ['error' => 'Bulk email query failed: ' . $err];
        }
        $max  = (int) ($r->fetch_assoc()['m'] ?? 0);
        $from = max(0, $max - ITD_BULK_RECENT_BATCHES);

        $stmt = $conn->prepare("
            SELECT batch_id, hauler_id, datetime_sent, status, progress, heartbeat
            FROM tf_email_bills.bulk_email_jobs
            WHERE batch_id > ? AND hauler_id = ?
            ORDER BY batch_id DESC
        ");
        if (!$stmt) {
            $err = $conn->error; $conn->close();
            error_log('itd_get_bulk_email: ' . $err);
            return ['error' => 'Bulk email query failed: ' . $err];
        }
        $stmt->bind_param('ii', $from, $hauler_id);
        if (!$stmt->execute()) {
            $err = $stmt->error; $stmt->close(); $conn->close();
            error_log('itd_get_bulk_email: ' . $err);
            return ['error' => 'Bulk email query failed: ' . $err];
        }
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $conn->close();

        $map  = [0=>'Not Started',1=>'In Progress',2=>'Done'];
        $jobs = [];
        foreach ($rows as $row) {
            $jobs[] = [
                'batch_id'      => (int)$row['batch_id'],
                'hauler_id'     => (int)$row['hauler_id'],
                'datetime_sent' => $row['datetime_sent'],
                'status'        => $map[(int)$row['status']] ?? 'Unknown',
                'progress'      => (int)$row['progress'],
                'heartbeat'     => $row['heartbeat'],
                'in_progress'   => (int)$row['status'] === 1,
            ];
        }
        $result = ['hauler_id' => $hauler_id, 'jobs' => $jobs];
        set_transient($cache_key, $result, 60);
        return $result;
    } catch (RuntimeException $e) {
        error_log($e->getMessage());
        return ['error'=>'Bulk email data unavailable.'];
    }
}

// One-time cleanup: the per-job email counts that used to be stored here
// (read from bulk_email_data's XML) are no longer used.
add_action('admin_init', function () {
    if (get_option('itd_bulk_email_counts', null) !== null) delete_option('itd_bulk_email_counts');
});


// ── Cloud servers: process lists + user search ──────────────

function itd_get_cloud_processes(string $server): array {
    if (!in_array($server, itd_cloud_servers(), true)) return ['error'=>'Invalid server.'];
    try {
        $conn=itd_db($server);$procs=[];
        $r=$conn->query("SELECT * FROM INFORMATION_SCHEMA.PROCESSLIST ORDER BY USER");
        if($r) while($row=$r->fetch_assoc()) $procs[]=['user'=>$row['USER'],'host'=>$row['HOST'],'db'=>$row['DB']??'','time'=>(int)$row['TIME'],'state'=>$row['STATE']??'','command'=>$row['INFO']??''];
        $conn->close();
        return ['server'=>$server,'processes'=>$procs,'count'=>count($procs)];
    } catch (RuntimeException $e) {
        error_log($e->getMessage());
        return ['server'=>$server,'error'=>'Could not connect to '.strtoupper($server).'.'];
    }
}

function itd_search_cloud_user(string $username): array {
    $results=[];$username='%'.$username.'%';
    foreach (itd_cloud_servers() as $server) {
        try {
            $conn=itd_db($server);
            $stmt=$conn->prepare("SELECT USER,HOST,DB,TIME,STATE,INFO FROM INFORMATION_SCHEMA.PROCESSLIST WHERE USER LIKE ? ORDER BY TIME DESC");
            $stmt->bind_param('s',$username);$stmt->execute();
            $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();$conn->close();
            if(!empty($rows)) $results[$server]=$rows;
        } catch (RuntimeException $e) { error_log($e->getMessage()); $results[$server]=['error'=>'Could not connect.']; }
    }
    return $results;
}


// ── TeleRoute: Clear Licenses + activity lookup ─────────────

function itd_reset_tr_licenses(int $hauler_id): array {
    if ($hauler_id<=0) return ['success'=>false,'message'=>'Invalid hauler ID.'];
    try {
        $remote_db=itd_wpdb('teleroute');
        $num_held=(int)$remote_db->get_var($remote_db->prepare("SELECT COUNT(*) FROM Licenses_in_use WHERE hauler_id=%d",$hauler_id));
        $total_lics=(int)$remote_db->get_var($remote_db->prepare("SELECT num_licenses FROM Haulers WHERE hauler_id=%d",$hauler_id));
        if ($total_lics===0) return ['success'=>false,'message'=>"Hauler #{$hauler_id} not found or has no licenses.",'total_lics'=>0,'num_held'=>0];
        if ($num_held<$total_lics) return ['success'=>false,'message'=>"Only {$num_held} of {$total_lics} in use — reset not triggered.",'total_lics'=>$total_lics,'num_held'=>$num_held];
        $deleted=$remote_db->query($remote_db->prepare("DELETE FROM Licenses_in_use WHERE hauler_id=%d",$hauler_id));
        if ($deleted===false) return ['success'=>false,'message'=>'Delete query failed.','total_lics'=>$total_lics,'num_held'=>$num_held];
        return ['success'=>true,'message'=>"All {$total_lics} licenses released.",'total_lics'=>$total_lics,'num_held'=>$num_held];
    } catch (Exception $e) { error_log($e->getMessage()); return ['success'=>false,'message'=>'Database error.']; }
}

function itd_get_tr_activity(string $hauler_id): array {
    $hauler_id=preg_replace('/[^0-9]/','', $hauler_id);
    if ($hauler_id==='') return ['error'=>'Invalid hauler ID.'];
    try {
        $conn=itd_db('trdb');
        // Last 7 days only — scanning a hauler's whole Activity history locked
        // the table long enough for DataDaemon to log "No Connection To
        // TeleRoute System Error: 10038". Nothing in 7 days = "More than 7 days ago".
        $stmt=$conn->prepare("SELECT A.hauler_id, MAX(A.tme_in) AS last_in, MAX(IF(A.sent=1,A.tme_in,NULL)) AS last_pickup, SUM(IF(A.sent=0,1,0)) AS num_pickup FROM Activity AS A WHERE A.hauler_id=? AND A.tme_in >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY A.hauler_id");
        $stmt->bind_param('s',$hauler_id);$stmt->execute();
        $row=$stmt->get_result()->fetch_assoc();$stmt->close();$conn->close();
        $old='More than 7 days ago';
        if (!$row) return ['hauler_id'=>$hauler_id,'last_in'=>$old,'last_pickup'=>$old,'num_pickup'=>0];
        return ['hauler_id'=>$row['hauler_id'],'last_in'=>$row['last_in'] ?: $old,'last_pickup'=>$row['last_pickup'] ?: $old,'num_pickup'=>(int)$row['num_pickup']];
    } catch (RuntimeException $e) { error_log($e->getMessage()); return ['error'=>'TeleRoute activity unavailable.']; }
}
