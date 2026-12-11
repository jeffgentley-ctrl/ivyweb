<?php
/**
 * BambooHR — User Sync
 *
 * Fetches the BambooHR employee directory and:
 *   - Creates WP users for new employees (username = email prefix)
 *   - Updates name, display_name, job_title, bamboohr_id meta on every run
 *   - Deletes WP users (reassigning content to ivycomputer) who no longer
 *     appear in BambooHR, skipping administrators and the service account
 *
 * Also provides a dry-run preview and schedules a daily cron sync.
 *
 * Each successful pull is also saved as the Employee Directory's copy
 * (ivy_directory_store_snapshot in features/employee-directory/store.php);
 * a failed pull is recorded with ivy_directory_sync_failed so the directory
 * keeps the last good copy, retries hourly and emails on repeated failure.
 * The 6:00 AM schedule is set in store.php.
 * Adds a BambooHR ID column to the WP Admin → Users table.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// XML/JSON response parser
// ---------------------------------------------------------------------------

function ivy_parse_bamboo_directory_response( $raw_body ) {
    if ( empty( $raw_body ) ) return [];

    $json = json_decode( $raw_body, true );
    if ( ! empty( $json['employees'] ) ) return $json['employees'];

    libxml_use_internal_errors( true );
    $xml = simplexml_load_string( $raw_body );
    if ( ! $xml || ! isset( $xml->employees->employee ) ) return [];

    $employees = [];
    foreach ( $xml->employees->employee as $emp ) {
        $id     = (string) $emp['id'];
        $fields = [];
        foreach ( $emp->field as $field ) {
            $fields[ (string) $field['id'] ] = (string) $field;
        }
        $employees[] = [
            'id'            => $id,
            'firstName'     => $fields['firstName']     ?? '',
            'lastName'      => $fields['lastName']      ?? '',
            'displayName'   => $fields['displayName']   ?? '',
            'preferredName' => $fields['preferredName'] ?? '',
            'workEmail'     => $fields['workEmail']     ?? '',
            'jobTitle'      => $fields['jobTitle']      ?? '',
            'department'    => $fields['department']    ?? '',
            'location'           => $fields['location']           ?? '',
            'workPhone'          => $fields['workPhone']          ?? '',
            'workPhoneExtension' => $fields['workPhoneExtension'] ?? '',
            'mobilePhone'        => $fields['mobilePhone']        ?? '',
            'photoUploaded'      => ( $fields['photoUploaded'] ?? '' ) === 'true',
            'photoUrl'           => $fields['photoUrl']           ?? '',
        ];
    }
    return $employees;
}

// ---------------------------------------------------------------------------
// Live sync
// ---------------------------------------------------------------------------

function ivy_sync_bamboohr_users() {
    $api_key   = ivy_get_bamboo_setting( 'bamboo_api_key' );
    $subdomain = ivy_get_bamboo_setting( 'bamboo_subdomain' );

    if ( empty( $api_key ) || empty( $subdomain ) ) {
        ivy_log_error( 'BambooHR sync skipped — API key or subdomain not configured.' );
        if ( function_exists( 'ivy_directory_sync_failed' ) ) ivy_directory_sync_failed( 'BambooHR API key or subdomain not configured.' );
        return;
    }

    $url      = "https://api.bamboohr.com/api/gateway.php/{$subdomain}/v1/employees/directory";
    $response = wp_remote_get( $url, [
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode( $api_key . ':x' ),
            'Accept'        => 'application/json',
        ],
        'timeout' => 60,
    ] );

    if ( is_wp_error( $response ) ) {
        ivy_log_error( 'BambooHR sync request failed', [ 'error' => $response->get_error_message() ] );
        if ( function_exists( 'ivy_directory_sync_failed' ) ) ivy_directory_sync_failed( 'Could not reach BambooHR: ' . $response->get_error_message() );
        return;
    }

    $employees = ivy_parse_bamboo_directory_response( wp_remote_retrieve_body( $response ) );
    if ( empty( $employees ) ) {
        ivy_log_error( 'BambooHR sync — no employees returned or could not parse response.' );
        if ( function_exists( 'ivy_directory_sync_failed' ) ) {
            ivy_directory_sync_failed( 'BambooHR returned no employees (HTTP ' . wp_remote_retrieve_response_code( $response ) . ').' );
        }
        return;
    }

    // Save the Employee Directory's copy before touching WordPress users.
    if ( function_exists( 'ivy_directory_store_snapshot' ) ) ivy_directory_store_snapshot( $employees );

    $service_account = get_user_by( 'login', 'ivycomputer' );
    $reassign_to     = $service_account ? $service_account->ID : 1;
    $current_bamboo_ids = [];

    // Phase 1: Create / Update
    if ( function_exists( 'ivy_dept_bamboo_begin' ) ) ivy_dept_bamboo_begin();
    foreach ( $employees as $emp ) {
        $email = strtolower( trim( $emp['workEmail'] ?? '' ) );
        if ( empty( $email ) ) continue;

        $current_bamboo_ids[] = (string) $emp['id'];
        $email_prefix = explode( '@', $email )[0];
        $username     = sanitize_user( $email_prefix, true );
        $user         = null;

        // Match order: bamboohr_id → exact email → email prefix → login
        $by_bamboo = get_users( [ 'meta_key' => 'bamboohr_id', 'meta_value' => (string) $emp['id'], 'number' => 1 ] );
        if ( ! empty( $by_bamboo ) ) $user = $by_bamboo[0];

        if ( ! $user ) $user = get_user_by( 'email', $email );

        if ( ! $user ) {
            global $wpdb;
            $like     = $wpdb->esc_like( $email_prefix . '@' ) . '%';
            $found_id = $wpdb->get_var( $wpdb->prepare(
                "SELECT ID FROM {$wpdb->users} WHERE LOWER(user_email) LIKE %s LIMIT 1", $like
            ) );
            if ( $found_id ) $user = get_user_by( 'id', $found_id );
        }

        if ( ! $user ) $user = get_user_by( 'login', $username );

        $is_new_user = ! $user;
        $user_id     = $user ? $user->ID : wp_create_user( $username, wp_generate_password( 16, true ), $email );

        if ( ! $user_id || is_wp_error( $user_id ) ) {
            ivy_log_error( 'BambooHR sync — could not create/find user', [ 'email' => $email ] );
            continue;
        }

        if ( $is_new_user ) {
            add_filter( 'wp_new_user_notification_email', '__return_empty_array' );
            add_filter( 'wp_send_new_user_notifications', '__return_false' );
            wp_update_user( [
                'ID'           => $user_id,
                'first_name'   => $emp['firstName']   ?? '',
                'last_name'    => $emp['lastName']    ?? '',
                'display_name' => $emp['displayName'] ?? $username,
            ] );
        }

        update_user_meta( $user_id, 'bamboohr_id', (string) $emp['id'] );
        update_user_meta( $user_id, 'job_title',   $emp['jobTitle'] ?? '' );
        // Department comes from BambooHR (see core/departments.php)
        if ( function_exists( 'ivy_dept_from_bamboo' ) ) ivy_dept_from_bamboo( $user_id, $emp['department'] ?? '' );
    }
    if ( function_exists( 'ivy_dept_bamboo_end' ) ) ivy_dept_bamboo_end();

    // Phase 2: Remove departed employees
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $all_wp_users = get_users( [ 'role__not_in' => [ 'administrator' ] ] );

    foreach ( $all_wp_users as $wp_user ) {
        if ( $wp_user->user_login === 'ivycomputer' ) continue;
        if ( get_current_user_id() === $wp_user->ID ) continue;

        $stored_bamboo_id = (string) get_user_meta( $wp_user->ID, 'bamboohr_id', true );
        if ( empty( $stored_bamboo_id ) ) continue;

        if ( ! in_array( $stored_bamboo_id, $current_bamboo_ids, true ) ) {
            wp_delete_user( $wp_user->ID, $reassign_to );
            ivy_log_error( 'BambooHR sync — deleted user', [
                'login'       => $wp_user->user_login,
                'bamboohr_id' => $stored_bamboo_id,
            ] );
        }
    }
}

// ---------------------------------------------------------------------------
// Dry run
// ---------------------------------------------------------------------------

function ivy_sync_bamboohr_users_dry_run() {
    $api_key   = ivy_get_bamboo_setting( 'bamboo_api_key' );
    $subdomain = ivy_get_bamboo_setting( 'bamboo_subdomain' );

    if ( empty( $api_key ) || empty( $subdomain ) ) {
        return [ 'error' => 'BambooHR API key or subdomain not configured.', 'create' => [], 'update' => [], 'delete' => [], 'skip' => [] ];
    }

    $url      = "https://api.bamboohr.com/api/gateway.php/{$subdomain}/v1/employees/directory";
    $response = wp_remote_get( $url, [
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode( $api_key . ':x' ),
            'Accept'        => 'application/json',
        ],
        'timeout' => 60,
    ] );

    if ( is_wp_error( $response ) ) {
        return [ 'error' => $response->get_error_message(), 'create' => [], 'update' => [], 'delete' => [], 'skip' => [] ];
    }

    $employees = ivy_parse_bamboo_directory_response( wp_remote_retrieve_body( $response ) );
    if ( empty( $employees ) ) {
        return [ 'error' => 'No employees returned from BambooHR.', 'create' => [], 'update' => [], 'delete' => [], 'skip' => [] ];
    }

    $results            = [ 'create' => [], 'update' => [], 'delete' => [], 'skip' => [], 'error' => null ];
    $current_bamboo_ids = [];

    foreach ( $employees as $emp ) {
        $email = strtolower( trim( $emp['workEmail'] ?? '' ) );
        if ( empty( $email ) ) continue;

        $current_bamboo_ids[] = (string) $emp['id'];
        $email_prefix = explode( '@', $email )[0];
        $username     = sanitize_user( $email_prefix, true );
        $bamboo_name  = trim( ( $emp['firstName'] ?? '' ) . ' ' . ( $emp['lastName'] ?? '' ) );
        $user         = null;
        $match_method = '';

        $by_bamboo = get_users( [ 'meta_key' => 'bamboohr_id', 'meta_value' => (string) $emp['id'], 'number' => 1 ] );
        if ( ! empty( $by_bamboo ) ) { $user = $by_bamboo[0]; $match_method = 'BambooHR ID already linked'; }

        if ( ! $user && ( $found = get_user_by( 'email', $email ) ) ) { $user = $found; $match_method = 'Exact email match'; }

        if ( ! $user ) {
            global $wpdb;
            $like     = $wpdb->esc_like( $email_prefix . '@' ) . '%';
            $found_id = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE LOWER(user_email) LIKE %s LIMIT 1", $like ) );
            if ( $found_id ) { $user = get_user_by( 'id', $found_id ); $match_method = 'Email prefix match'; }
        }

        if ( ! $user && ( $found = get_user_by( 'login', $username ) ) ) { $user = $found; $match_method = 'Username match'; }

        if ( $user ) {
            $results['update'][] = [
                'wp_user'      => $user->display_name ?: $user->user_login,
                'wp_email'     => $user->user_email,
                'match_method' => $match_method,
                'bamboo_name'  => $bamboo_name,
                'bamboo_id'    => (string) $emp['id'],
            ];
        } else {
            $results['create'][] = [ 'name' => $bamboo_name, 'email' => $email, 'username' => $username ];
        }
    }

    $all_wp_users = get_users( [ 'role__not_in' => [ 'administrator' ] ] );
    foreach ( $all_wp_users as $wp_user ) {
        if ( $wp_user->user_login === 'ivycomputer' ) {
            $results['skip'][] = [ 'login' => $wp_user->user_login, 'reason' => 'Service account — never deleted' ];
            continue;
        }
        if ( get_current_user_id() === $wp_user->ID ) {
            $results['skip'][] = [ 'login' => $wp_user->user_login, 'reason' => 'Currently logged-in user — skipped for safety' ];
            continue;
        }
        $stored_bamboo_id = (string) get_user_meta( $wp_user->ID, 'bamboohr_id', true );
        if ( empty( $stored_bamboo_id ) ) {
            $results['skip'][] = [ 'login' => $wp_user->user_login, 'reason' => 'No BambooHR ID — manually created account' ];
            continue;
        }
        if ( ! in_array( $stored_bamboo_id, $current_bamboo_ids, true ) ) {
            $results['delete'][] = [
                'login'       => $wp_user->user_login,
                'email'       => $wp_user->user_email,
                'bamboohr_id' => $stored_bamboo_id,
            ];
        }
    }

    return $results;
}

// ---------------------------------------------------------------------------
// Cron schedule
// ---------------------------------------------------------------------------

add_action( 'init', function() {
    if ( ! wp_next_scheduled( 'ivy_bamboohr_cron_sync' ) ) {
        wp_schedule_event( time(), 'daily', 'ivy_bamboohr_cron_sync' );
    }
} );
add_action( 'ivy_bamboohr_cron_sync', 'ivy_sync_bamboohr_users' );

// ---------------------------------------------------------------------------
// Admin Users table — BambooHR ID column
// ---------------------------------------------------------------------------

add_filter( 'manage_users_columns', function( $columns ) {
    $columns['bamboohr_id'] = 'BambooHR ID';
    return $columns;
} );

add_filter( 'manage_users_custom_column', function( $value, $column, $user_id ) {
    return ( $column === 'bamboohr_id' ) ? esc_html( get_user_meta( $user_id, 'bamboohr_id', true ) ) : $value;
}, 10, 3 );
