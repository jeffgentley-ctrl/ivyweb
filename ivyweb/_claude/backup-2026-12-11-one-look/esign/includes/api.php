<?php
/**
 * BoldSign REST API client for IvyWeb.
 *
 * Ported from the Hauler Portal (includes/boldsign.php). Differences:
 *   - Settings come from the WordPress option ivy_esign_settings (or the
 *     IVY_BOLDSIGN_API_KEY constant in wp-config.php, which wins if set).
 *   - BoldSign sends its own emails. The portal disabled them and mailed a
 *     trashflow.com/esign link instead, but ivyweb is internal-only, so a
 *     recipient could never reach an ivyweb signing page. Set a Brand in
 *     BoldSign (logo, colors, sender name) and put its ID in E-Sign Settings
 *     so those emails and the signing page look like Ivy.
 *   - No webhook: BoldSign can't reach ivyweb. Status is polled instead
 *     (see includes/sweep.php).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const IVY_ESIGN_API_BASE = 'https://api.boldsign.com';

/** All feature settings, with defaults filled in. */
function ivy_esign_settings(): array {
    $s = get_option( 'ivy_esign_settings', [] );
    if ( ! is_array( $s ) ) $s = [];
    return array_merge( [
        'api_key'           => '',
        'brand_id'          => '',
        'payment_email'     => '',
        'notify_sender'     => 1,
        'expiry_days'       => 30,
        'auto_reminder'     => 1,
        'reminder_days'     => 3,
        'payment_templates' => [],
        'max_methods'       => 3,
        'enforce_services'  => 1,
        'agreement_notify'  => '',          // extra addresses, comma-separated
        'agreement_notify_users' => [],     // user IDs picked in Settings
    ], $s );
}

function ivy_esign_setting( string $key ) {
    $s = ivy_esign_settings();
    return $s[ $key ] ?? null;
}

function ivy_esign_api_key(): string {
    if ( defined( 'IVY_BOLDSIGN_API_KEY' ) && IVY_BOLDSIGN_API_KEY ) {
        return trim( (string) IVY_BOLDSIGN_API_KEY );
    }
    return trim( (string) ivy_esign_setting( 'api_key' ) );
}

function ivy_esign_enabled(): bool {
    return ivy_esign_api_key() !== '';
}

/**
 * Low-level request. Pass $multipart (array, may contain CURLFile) OR $json (array).
 *
 * @return array{ok:bool, raw?:mixed, code?:int, error?:string}
 */
function ivy_esign_request( string $method, string $path, ?array $multipart = null, ?array $json = null, bool $binary = false ): array {
    $key = ivy_esign_api_key();
    if ( $key === '' ) {
        return [ 'ok' => false, 'error' => 'BoldSign API key is not set (E-Sign → Settings).' ];
    }
    if ( ! function_exists( 'curl_init' ) ) {
        return [ 'ok' => false, 'error' => 'PHP cURL extension is not enabled on this server.' ];
    }
    $url = IVY_ESIGN_API_BASE . '/' . ltrim( $path, '/' );
    $ch  = curl_init( $url );
    $headers = [ 'X-API-KEY: ' . $key ];
    if ( ! $binary ) $headers[] = 'Accept: application/json';
    curl_setopt_array( $ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper( $method ),
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_CONNECTTIMEOUT => 20,
    ] );
    if ( $multipart !== null ) {
        curl_setopt( $ch, CURLOPT_POSTFIELDS, $multipart );
    } elseif ( $json !== null ) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt( $ch, CURLOPT_POSTFIELDS, wp_json_encode( $json ) );
    } elseif ( in_array( strtoupper( $method ), [ 'POST', 'PUT', 'PATCH' ], true ) ) {
        curl_setopt( $ch, CURLOPT_POSTFIELDS, '' );
    }
    curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
    $body = curl_exec( $ch );
    $code = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    $err  = curl_error( $ch );
    curl_close( $ch );

    if ( $body === false ) {
        return [ 'ok' => false, 'error' => 'Could not reach BoldSign: ' . $err ];
    }
    if ( $binary && $code >= 200 && $code < 300 ) {
        return [ 'ok' => true, 'raw' => $body, 'code' => $code ];
    }
    $decoded = json_decode( (string) $body, true );
    if ( $code >= 200 && $code < 300 ) {
        return [ 'ok' => true, 'raw' => $decoded ?? $body, 'code' => $code ];
    }
    $msg = is_array( $decoded )
        ? ( $decoded['error'] ?? $decoded['message'] ?? $decoded['title'] ?? wp_json_encode( $decoded ) )
        : (string) $body;
    if ( is_array( $msg ) ) $msg = wp_json_encode( $msg );
    return [ 'ok' => false, 'code' => $code, 'error' => 'BoldSign HTTP ' . $code . ': ' . $msg, 'raw' => $decoded ];
}

/** Shared send options (brand, expiry, reminders) in BoldSign's JSON shape. */
function ivy_esign_send_options_json(): array {
    $s   = ivy_esign_settings();
    $out = [
        'disableEmails' => false,
        'expiryDays'    => max( 1, min( 180, (int) $s['expiry_days'] ) ),
    ];
    if ( $s['brand_id'] !== '' ) $out['brandId'] = $s['brand_id'];
    if ( ! empty( $s['auto_reminder'] ) ) {
        $out['reminderSettings'] = [
            'enableAutoReminder' => true,
            'reminderDays'       => max( 1, (int) $s['reminder_days'] ),
            'reminderCount'      => 3,
        ];
    }
    return $out;
}

/** CC list in JSON shape, emails validated. */
function ivy_esign_cc_json( array $emails ): array {
    $out = [];
    foreach ( $emails as $e ) {
        $e = sanitize_email( $e );
        if ( $e !== '' && is_email( $e ) ) $out[] = [ 'emailAddress' => $e ];
    }
    return $out;
}

// ─── Documents ───────────────────────────────────────────────────────────────

/**
 * Embedded "prepare and send": loads BoldSign's editor in an iframe so the
 * sender can place fields on an uploaded PDF, then clicks Send inside it.
 *
 * @return array{ok:bool, documentId?:string, sendUrl?:string, error?:string}
 */
function ivy_esign_create_embedded_request( string $title, string $message, string $name, string $email, string $pdfPath, array $cc = [] ): array {
    $s = ivy_esign_settings();
    $fields = [
        'Title'                    => $title !== '' ? $title : 'Document',
        'Message'                  => $message,
        'ShowToolbar'              => 'true',
        'ShowNavigationButtons'    => 'true',
        'ShowPreviewButton'        => 'true',
        'ShowSendButton'           => 'true',
        'ShowSaveButton'           => 'false',
        'ShowTooltip'              => 'true',
        'SendViewOption'           => 'PreparePage',
        'SendLinkValidTill'        => gmdate( 'Y-m-d\TH:i:s.000\Z', time() + 8 * HOUR_IN_SECONDS ),
        'DisableEmails'            => 'false',
        'ExpiryDays'               => (string) max( 1, min( 180, (int) $s['expiry_days'] ) ),
        'Signers[0][Name]'         => $name,
        'Signers[0][EmailAddress]' => $email,
        'Signers[0][SignerType]'   => 'Signer',
        'Files'                    => new CURLFile( $pdfPath, 'application/pdf', basename( $pdfPath ) ),
    ];
    if ( $s['brand_id'] !== '' ) $fields['BrandId'] = $s['brand_id'];
    if ( ! empty( $s['auto_reminder'] ) ) {
        $fields['ReminderSettings[EnableAutoReminder]'] = 'true';
        $fields['ReminderSettings[ReminderDays]']       = (string) max( 1, (int) $s['reminder_days'] );
        $fields['ReminderSettings[ReminderCount]']      = '3';
    }
    foreach ( array_values( ivy_esign_cc_json( $cc ) ) as $i => $c ) {
        $fields[ "CC[$i][EmailAddress]" ] = $c['emailAddress'];
    }

    $res = ivy_esign_request( 'POST', '/v1/document/createEmbeddedRequestUrl', $fields );
    if ( ! $res['ok'] ) return $res;
    $raw = is_array( $res['raw'] ) ? $res['raw'] : [];
    if ( empty( $raw['documentId'] ) || empty( $raw['sendUrl'] ) ) {
        return [ 'ok' => false, 'error' => 'BoldSign did not return an editor URL.' ];
    }
    return [ 'ok' => true, 'documentId' => $raw['documentId'], 'sendUrl' => $raw['sendUrl'] ];
}

/** @return array{ok:bool, status?:string, raw?:array, error?:string} */
function ivy_esign_document_properties( string $documentId ): array {
    $res = ivy_esign_request( 'GET', '/v1/document/properties?documentId=' . rawurlencode( $documentId ) );
    if ( ! $res['ok'] ) return $res;
    $raw = is_array( $res['raw'] ) ? $res['raw'] : [];
    return [ 'ok' => true, 'status' => ivy_esign_normalize_status( (string) ( $raw['status'] ?? '' ) ), 'raw' => $raw ];
}

/** Map BoldSign's status strings to the handful we track. */
function ivy_esign_normalize_status( string $s ): string {
    $s = strtolower( trim( $s ) );
    if ( $s === '' ) return '';
    if ( str_contains( $s, 'complet' ) ) return 'completed';
    if ( str_contains( $s, 'declin' ) )  return 'declined';
    if ( str_contains( $s, 'revok' ) )   return 'revoked';
    if ( str_contains( $s, 'expir' ) )   return 'expired';
    if ( str_contains( $s, 'draft' ) )   return 'draft';
    return 'pending'; // InProgress, WaitingForOthers, NeedsAttention, etc.
}

/** @return array{ok:bool, bytes?:string, error?:string} */
function ivy_esign_download( string $documentId ): array {
    $res = ivy_esign_request( 'GET', '/v1/document/download?documentId=' . rawurlencode( $documentId ), null, null, true );
    if ( ! $res['ok'] ) return $res;
    $bytes = (string) $res['raw'];
    if ( $bytes === '' || strncmp( $bytes, '%PDF', 4 ) !== 0 ) {
        return [ 'ok' => false, 'error' => 'BoldSign did not return a PDF.' ];
    }
    return [ 'ok' => true, 'bytes' => $bytes ];
}

function ivy_esign_remind( string $documentId, string $message = '' ): array {
    return ivy_esign_request( 'POST', '/v1/document/remind?documentId=' . rawurlencode( $documentId ), null,
        [ 'message' => $message !== '' ? $message : 'Friendly reminder: this document is waiting for your signature.' ] );
}

function ivy_esign_revoke( string $documentId, string $reason ): array {
    return ivy_esign_request( 'POST', '/v1/document/revoke?documentId=' . rawurlencode( $documentId ), null,
        [ 'message' => $reason !== '' ? $reason : 'Revoked by sender.' ] );
}

// ─── Templates ───────────────────────────────────────────────────────────────

/** @return array{ok:bool, templates?:array, error?:string} */
function ivy_esign_list_templates( int $page = 1, int $pageSize = 100 ): array {
    $res = ivy_esign_request( 'GET', '/v1/template/list?' . http_build_query( [ 'page' => $page, 'pageSize' => $pageSize ] ) );
    if ( ! $res['ok'] ) return $res;
    $raw = is_array( $res['raw'] ) ? $res['raw'] : [];
    $out = [];
    foreach ( $raw['result'] ?? [] as $t ) {
        $id = ivy_esign_template_row_id( $t );
        if ( $id === '' ) continue;
        $roles = [];
        foreach ( $t['roles'] ?? $t['signerDetails'] ?? [] as $r ) {
            $n = $r['roleName'] ?? $r['name'] ?? $r['signerRole'] ?? '';
            if ( $n !== '' ) $roles[] = $n;
        }
        $out[] = [
            'id'          => $id,
            'name'        => (string) ( $t['templateName'] ?? $t['title'] ?? $t['messageTitle'] ?? '(untitled)' ),
            'description' => (string) ( $t['templateDescription'] ?? $t['description'] ?? '' ),
            'roles'       => $roles,
            'created'     => $t['createdDate'] ?? null,
        ];
    }
    usort( $out, fn( $a, $b ) => strcasecmp( $a['name'], $b['name'] ) );
    return [ 'ok' => true, 'templates' => $out ];
}

/** Template ID from a /v1/template/list row (BoldSign returns it as documentId). */
function ivy_esign_template_row_id( array $t ): string {
    foreach ( [ 'templateId', 'documentId', 'id', 'TemplateId', 'DocumentId' ] as $k ) {
        if ( ! empty( $t[ $k ] ) && is_string( $t[ $k ] ) ) return $t[ $k ];
    }
    return '';
}

/** @return array{ok:bool, title?:string, roles?:array, error?:string} */
function ivy_esign_get_template( string $templateId ): array {
    $res = ivy_esign_request( 'GET', '/v1/template/properties?templateId=' . rawurlencode( $templateId ) );
    if ( ! $res['ok'] ) return $res;
    $raw   = is_array( $res['raw'] ) ? $res['raw'] : [];
    $roles = [];
    foreach ( $raw['roles'] ?? $raw['signers'] ?? [] as $i => $r ) {
        $roles[] = [
            'name'  => (string) ( $r['roleName'] ?? $r['name'] ?? '' ),
            'index' => (int) ( $r['index'] ?? $r['roleIndex'] ?? ( $i + 1 ) ),
        ];
    }
    return [ 'ok' => true, 'title' => (string) ( $raw['title'] ?? $raw['templateName'] ?? '' ), 'roles' => $roles, 'raw' => $raw ];
}

/**
 * Send from a saved template. $recipients: list of ['name','email','roleIndex'].
 *
 * @return array{ok:bool, documentId?:string, error?:string}
 */
function ivy_esign_send_template( string $templateId, array $recipients, string $title, string $message, array $cc = [] ): array {
    $roles = [];
    foreach ( $recipients as $r ) {
        $roles[] = [
            'roleIndex'   => (int) $r['roleIndex'],
            'signerName'  => $r['name'],
            'signerEmail' => $r['email'],
        ];
    }
    $payload = array_merge( ivy_esign_send_options_json(), [
        'title'   => $title !== '' ? $title : 'Document',
        'message' => $message,
        'roles'   => $roles,
    ] );
    $ccJson = ivy_esign_cc_json( $cc );
    if ( $ccJson ) $payload['cc'] = $ccJson;

    $res = ivy_esign_request( 'POST', '/v1/template/send?templateId=' . rawurlencode( $templateId ), null, $payload );
    if ( ! $res['ok'] ) return $res;
    $docId = is_array( $res['raw'] ) ? ( $res['raw']['documentId'] ?? '' ) : '';
    if ( $docId === '' ) return [ 'ok' => false, 'error' => 'BoldSign did not return a document ID.' ];
    return [ 'ok' => true, 'documentId' => $docId ];
}

/** Embedded template creator (place fields + roles in BoldSign's editor). */
function ivy_esign_create_embedded_template( string $title, string $pdfPath ): array {
    $fields = [
        'Title'                 => $title,
        'DocumentTitle'         => $title,
        'ShowToolbar'           => 'true',
        'ShowSaveButton'        => 'true',
        'ShowPreviewButton'     => 'true',
        'ShowNavigationButtons' => 'true',
        'AllowModifyFiles'      => 'true',
        'ViewOption'            => 'PreparePage',
        'Roles[0][name]'        => 'Signer',
        'Roles[0][index]'       => '1',
        'Files'                 => new CURLFile( $pdfPath, 'application/pdf', basename( $pdfPath ) ),
    ];
    $res = ivy_esign_request( 'POST', '/v1/template/createEmbeddedTemplateUrl', $fields );
    if ( ! $res['ok'] ) return $res;
    $raw = is_array( $res['raw'] ) ? $res['raw'] : [];
    if ( empty( $raw['templateId'] ) || empty( $raw['createUrl'] ) ) {
        return [ 'ok' => false, 'error' => 'BoldSign did not return a template editor URL.' ];
    }
    return [ 'ok' => true, 'templateId' => $raw['templateId'], 'url' => $raw['createUrl'] ];
}

/** Embedded editor for an existing template. */
function ivy_esign_edit_template_url( string $templateId ): array {
    $res = ivy_esign_request( 'POST', '/v1/template/getEmbeddedTemplateEditUrl?templateId=' . rawurlencode( $templateId ), [
        'ShowToolbar'       => 'true',
        'ShowSaveButton'    => 'true',
        'ShowPreviewButton' => 'true',
        'ViewOption'        => 'PreparePage',
    ] );
    if ( ! $res['ok'] ) return $res;
    $raw = is_array( $res['raw'] ) ? $res['raw'] : [];
    $url = $raw['editUrl'] ?? $raw['createUrl'] ?? '';
    if ( $url === '' ) return [ 'ok' => false, 'error' => 'BoldSign did not return an editor URL.' ];
    return [ 'ok' => true, 'url' => $url ];
}

function ivy_esign_delete_template( string $templateId ): array {
    return ivy_esign_request( 'DELETE', '/v1/template/delete?templateId=' . rawurlencode( $templateId ) );
}

/** Brands set up in BoldSign (for the Settings dropdown). */
function ivy_esign_list_brands(): array {
    $res = ivy_esign_request( 'GET', '/v1/brand/list' );
    if ( ! $res['ok'] ) return $res;
    $raw  = is_array( $res['raw'] ) ? $res['raw'] : [];
    $rows = isset( $raw['result'] ) && is_array( $raw['result'] ) ? $raw['result'] : ( array_is_list( $raw ) ? $raw : [] );
    $out  = [];
    foreach ( $rows as $b ) {
        $id = $b['brandId'] ?? $b['id'] ?? '';
        if ( $id !== '' ) $out[] = [ 'id' => $id, 'name' => $b['brandName'] ?? $b['name'] ?? $id ];
    }
    return [ 'ok' => true, 'brands' => $out ];
}

/** Basic upload check: a real PDF under 25 MB. Returns '' when fine. */
function ivy_esign_validate_pdf( $file ): string {
    if ( ! is_array( $file ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) === UPLOAD_ERR_NO_FILE ) return 'Please choose a PDF.';
    if ( $file['error'] !== UPLOAD_ERR_OK ) return 'The upload failed (error ' . (int) $file['error'] . ').';
    if ( (int) $file['size'] > 25 * MB_IN_BYTES ) return 'PDF is larger than 25 MB.';
    $fh   = @fopen( $file['tmp_name'], 'rb' );
    $head = $fh ? fread( $fh, 5 ) : '';
    if ( $fh ) fclose( $fh );
    if ( $head !== '%PDF-' ) return 'That file is not a PDF.';
    return '';
}

/** Copy an upload to a temp path with a readable name (BoldSign shows the filename). */
function ivy_esign_stash_upload( array $file ): string {
    $safe = preg_replace( '/[^a-zA-Z0-9._-]/', '_', basename( (string) $file['name'] ) ) ?: 'document.pdf';
    if ( ! str_ends_with( strtolower( $safe ), '.pdf' ) ) $safe .= '.pdf';
    $dir = trailingslashit( get_temp_dir() ) . 'ivy-esign-' . wp_generate_password( 8, false );
    wp_mkdir_p( $dir );
    $path = $dir . '/' . $safe;
    move_uploaded_file( $file['tmp_name'], $path );
    return $path;
}

function ivy_esign_unstash( string $path ): void {
    if ( $path !== '' && is_file( $path ) ) {
        @unlink( $path );
        @rmdir( dirname( $path ) );
    }
}
