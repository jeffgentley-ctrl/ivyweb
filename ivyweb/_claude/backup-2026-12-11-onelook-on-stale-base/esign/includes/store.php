<?php
/**
 * E-Sign — database table, capabilities and record helpers.
 *
 * Capabilities (assign to roles in Users → Access Control):
 *   ivy_esign_send          Send documents, see your own sends.            (sales)
 *   ivy_esign_view_all      See everyone's sends; download non-payment PDFs. (managers)
 *   ivy_esign_view_payment  Download signed docs flagged "payment info".   (billing/accounting)
 *   ivy_esign_manage        Create, edit, flag and delete templates.        (whoever owns templates)
 *   ivy_esign_agreements    See every purchase agreement, mark sent/signed. (admin team)
 * Settings (API key etc.) need manage_options.
 *
 * Administrator and sysadmin get all five automatically.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_ESIGN_DB_VERSION = '3'; // 3: adds the ivy_esign_agreements capability

function ivy_esign_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'ivy_esign_sends';
}

/** Create/upgrade the table and seed admin caps. Runs once per version. */
add_action( 'admin_init', 'ivy_esign_install' );
function ivy_esign_install(): void {
    if ( get_option( 'ivy_esign_db_version' ) === IVY_ESIGN_DB_VERSION ) return;

    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $t       = ivy_esign_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta( "CREATE TABLE $t (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        document_id varchar(100) NOT NULL,
        template_id varchar(100) DEFAULT NULL,
        doc_type varchar(20) NOT NULL DEFAULT 'document',
        hl_id varchar(20) DEFAULT NULL,
        title varchar(255) NOT NULL,
        recipient_name varchar(200) NOT NULL,
        recipient_email varchar(200) NOT NULL,
        cc_emails text,
        message text,
        note text,
        contains_payment tinyint(1) NOT NULL DEFAULT 0,
        status varchar(20) NOT NULL DEFAULT 'pending',
        sent_by bigint(20) unsigned NOT NULL DEFAULT 0,
        sent_at datetime NOT NULL,
        completed_at datetime DEFAULT NULL,
        checked_at datetime DEFAULT NULL,
        notified_at datetime DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY document_id (document_id),
        KEY status (status),
        KEY sent_by (sent_by),
        KEY sent_at (sent_at),
        KEY hl_id (hl_id)
    ) $charset;" );

    foreach ( [ 'administrator', 'sysadmin' ] as $r ) {
        $role = get_role( $r );
        if ( ! $role ) continue;
        foreach ( [ 'ivy_esign_send', 'ivy_esign_view_all', 'ivy_esign_view_payment', 'ivy_esign_manage', 'ivy_esign_agreements' ] as $cap ) {
            $role->add_cap( $cap );
        }
    }
    update_option( 'ivy_esign_db_version', IVY_ESIGN_DB_VERSION );
}

function ivy_esign_now(): string {
    return current_time( 'mysql' );
}

function ivy_esign_insert( array $row ): int {
    global $wpdb;
    $row = array_merge( [
        'sent_by' => get_current_user_id(),
        'sent_at' => ivy_esign_now(),
        'status'  => 'pending',
    ], $row );
    $wpdb->insert( ivy_esign_table(), $row );
    return (int) $wpdb->insert_id;
}

function ivy_esign_update( int $id, array $fields ): void {
    global $wpdb;
    $wpdb->update( ivy_esign_table(), $fields, [ 'id' => $id ] );
}

function ivy_esign_get( int $id ): ?array {
    global $wpdb;
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ivy_esign_table() . ' WHERE id = %d', $id ), ARRAY_A );
    return $row ?: null;
}

function ivy_esign_get_by_document( string $documentId ): ?array {
    global $wpdb;
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ivy_esign_table() . ' WHERE document_id = %s LIMIT 1', $documentId ), ARRAY_A );
    return $row ?: null;
}

/**
 * History rows the current user may see.
 * $args: status, search, mine (bool), page, per_page
 *
 * @return array{rows:array, total:int}
 */
function ivy_esign_query( array $args ): array {
    global $wpdb;
    $t     = ivy_esign_table();
    $where = [ "status <> 'draft'" ];
    $vals  = [];

    if ( ! current_user_can( 'ivy_esign_view_all' ) || ! empty( $args['mine'] ) ) {
        $where[] = 'sent_by = %d';
        $vals[]  = get_current_user_id();
    }
    if ( ! empty( $args['status'] ) ) {
        $where[] = 'status = %s';
        $vals[]  = $args['status'];
    }
    if ( ! empty( $args['search'] ) ) {
        $like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
        $where[] = '(title LIKE %s OR recipient_name LIKE %s OR recipient_email LIKE %s OR hl_id = %s)';
        array_push( $vals, $like, $like, $like, $args['search'] );
    }
    $per   = max( 1, (int) ( $args['per_page'] ?? 50 ) );
    $page  = max( 1, (int) ( $args['page'] ?? 1 ) );
    $sqlW  = implode( ' AND ', $where );
    $total = (int) $wpdb->get_var( $vals ? $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $sqlW", $vals ) : "SELECT COUNT(*) FROM $t WHERE $sqlW" );
    $q     = "SELECT * FROM $t WHERE $sqlW ORDER BY sent_at DESC LIMIT %d OFFSET %d";
    $rows  = $wpdb->get_results( $wpdb->prepare( $q, array_merge( $vals, [ $per, ( $page - 1 ) * $per ] ) ), ARRAY_A );
    return [ 'rows' => $rows ?: [], 'total' => $total ];
}

// ─── Permissions ────────────────────────────────────────────────────────────

/** Can the current user see this row at all? */
function ivy_esign_can_see( array $row ): bool {
    if ( current_user_can( 'ivy_esign_view_all' ) ) return true;
    return current_user_can( 'ivy_esign_send' ) && (int) $row['sent_by'] === get_current_user_id();
}

/**
 * Can the current user download the signed PDF?
 * Payment docs: only ivy_esign_view_payment — not the sales rep who sent it,
 * and not managers who can merely see everyone's sends.
 */
function ivy_esign_can_download( array $row ): bool {
    if ( $row['status'] !== 'completed' ) return false;
    if ( ! empty( $row['contains_payment'] ) ) return current_user_can( 'ivy_esign_view_payment' );
    return ivy_esign_can_see( $row );
}

/** Remind / revoke: the sender, or anyone with view_all. */
function ivy_esign_can_act( array $row ): bool {
    return ivy_esign_can_see( $row ) && in_array( $row['status'], [ 'pending' ], true );
}

/** Template IDs flagged as collecting payment info. */
function ivy_esign_payment_templates(): array {
    $ids = ivy_esign_setting( 'payment_templates' );
    return is_array( $ids ) ? $ids : [];
}

function ivy_esign_template_is_payment( string $templateId ): bool {
    return in_array( $templateId, ivy_esign_payment_templates(), true );
}

function ivy_esign_set_template_payment( string $templateId, bool $flag ): void {
    $s   = ivy_esign_settings();
    $ids = array_values( array_diff( is_array( $s['payment_templates'] ) ? $s['payment_templates'] : [], [ $templateId ] ) );
    if ( $flag ) $ids[] = $templateId;
    $s['payment_templates'] = $ids;
    update_option( 'ivy_esign_settings', $s, false );
}

function ivy_esign_user_label( int $userId ): string {
    $u = $userId ? get_userdata( $userId ) : null;
    return $u ? ( $u->display_name ?: $u->user_login ) : '—';
}
