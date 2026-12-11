<?php
/**
 * Employee Manual — Admin
 *
 * Contains:
 *   - Admin submenu registration (IvyWeb Settings → Employee Manual)
 *   - ivman_handle_upload()   — upload processing logic
 *   - admin_init handler      — upload submit, set_active, delete actions
 *   - ivman_admin_page()      — admin UI render
 *   - template_redirect hook  — handles frontend upload form submission
 *
 * Note: Grant the 'upload_employee_manual' capability to whichever HR/admin
 * role should manage this, via User Role Editor.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Admin menu
// ---------------------------------------------------------------------------

add_action( 'admin_menu', function() {
    // Moved from Office to the Manager Menu (2026-09-22, Jeff's menu
    // reorg — see features/manager-notes/admin.php for the parent).
    add_submenu_page(
        'ivy-manager-hub',
        'Employee Manual',
        'Employee Manual',
        'upload_employee_manual',
        'employee-manual-manager',
        'ivman_admin_page'
    );
}, 12 );

// ---------------------------------------------------------------------------
// Upload processing
// ---------------------------------------------------------------------------

function ivman_handle_upload( $file_array ) {
    if ( ! current_user_can( 'upload_employee_manual' ) ) return false;

    require_once ABSPATH . 'wp-admin/includes/file.php';
    $overrides = [ 'test_form' => false, 'mimes' => [ 'pdf' => 'application/pdf' ] ];
    $file      = wp_handle_upload( $file_array, $overrides );

    if ( $file && ! isset( $file['error'] ) ) {
        $data = [
            'url'  => $file['url'],
            'path' => $file['file'],
            'date' => current_time( 'M j, Y' ),
        ];
        update_option( 'ivman_latest_manual', $data );
        $arc   = get_option( 'ivman_archive', [] );
        $arc[] = $data;
        update_option( 'ivman_archive', $arc );
        return true;
    }
    return false;
}

// ---------------------------------------------------------------------------
// Admin action handlers
// ---------------------------------------------------------------------------

add_action( 'admin_init', function() {
    if ( ! current_user_can( 'upload_employee_manual' ) ) return;

    if ( isset( $_POST['ivman_submit'] ) ) {
        check_admin_referer( 'ivman_action' );
        if ( ivman_handle_upload( $_FILES['manual_pdf'] ) ) {
            add_settings_error( 'ivman_messages', 'ivman_msg', 'Manual Uploaded.', 'updated' );
        }
    }

    if ( isset( $_GET['action'] ) && $_GET['action'] === 'set_active' && isset( $_GET['index'] ) ) {
        check_admin_referer( 'ivman_manage' );
        $arc   = get_option( 'ivman_archive', [] );
        $index = absint( $_GET['index'] );
        if ( $index >= 0 && $index < count( $arc ) && isset( $arc[ $index ] ) ) {
            update_option( 'ivman_latest_manual', $arc[ $index ] );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=employee-manual-manager' ) );
        exit;
    }

    if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && isset( $_GET['index'] ) ) {
        check_admin_referer( 'ivman_manage' );
        $arc   = get_option( 'ivman_archive', [] );
        $index = absint( $_GET['index'] );
        if ( $index >= 0 && $index < count( $arc ) && isset( $arc[ $index ] ) ) {
            if ( file_exists( $arc[ $index ]['path'] ) ) {
                wp_delete_file( $arc[ $index ]['path'] );
            }
            $curr = get_option( 'ivman_latest_manual' );
            if ( $curr && $curr['url'] === $arc[ $index ]['url'] ) {
                delete_option( 'ivman_latest_manual' );
            }
            unset( $arc[ $index ] );
            update_option( 'ivman_archive', array_values( $arc ) );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=employee-manual-manager' ) );
        exit;
    }
} );

// ---------------------------------------------------------------------------
// Admin page UI
// ---------------------------------------------------------------------------

function ivman_admin_page() {
    $curr = get_option( 'ivman_latest_manual' );
    $arc  = get_option( 'ivman_archive', [] );
    ?>
    <div class="wrap">
        <h1>Employee Manual Manager</h1>
        <p style="background:#f0f6fc;border-left:4px solid #2271b1;padding:10px 16px;border-radius:4px;max-width:600px;">
            Upload a PDF and it becomes the active manual automatically. The archive table below keeps every past upload &mdash; use &quot;Set Active&quot; to roll back to an older one, or &quot;Delete&quot; to remove one permanently. The active manual displays wherever the <code>[ivy_employee_manual]</code> shortcode is placed.
        </p>
        <?php settings_errors( 'ivman_messages' ); ?>
        <div style="margin:20px 0;background:#fff;padding:20px;border:1px solid #ccd0d4;max-width:600px;border-radius:var(--ivy-card-radius,4px);">
            <h3>Upload New Manual</h3>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field( 'ivman_action' ); ?>
                <input type="file" name="manual_pdf" accept="application/pdf" required>
                <?php submit_button( 'Upload and Set as Active', 'primary', 'ivman_submit', false ); ?>
            </form>
        </div>
        <div style="max-width:600px;">
            <h3>Manage Archive</h3>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr><th style="width:80px;">Status</th><th>Upload Date</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php if ( ! empty( $arc ) ) : foreach ( array_reverse( $arc, true ) as $index => $a ) :
                        $is_active = ( $curr && $curr['url'] === $a['url'] ); ?>
                        <tr>
                            <td><?php echo $is_active ? '<strong>[LIVE]</strong>' : ''; ?></td>
                            <td><a href="<?php echo esc_url( $a['url'] ); ?>" target="_blank"><?php echo esc_html( $a['date'] ?? 'Legacy' ); ?></a></td>
                            <td>
                                <?php if ( ! $is_active ) : ?>
                                    <a href="<?php echo wp_nonce_url( admin_url( "admin.php?page=employee-manual-manager&action=set_active&index={$index}" ), 'ivman_manage' ); ?>">Set Active</a> |
                                <?php endif; ?>
                                <a href="<?php echo wp_nonce_url( admin_url( "admin.php?page=employee-manual-manager&action=delete&index={$index}" ), 'ivman_manage' ); ?>"
                                   style="color:#a00;"
                                   onclick="return confirm('Delete permanently?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; else : ?>
                        <tr><td colspan="3">No manuals found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}

// ---------------------------------------------------------------------------
// Frontend upload redirect handler
// ---------------------------------------------------------------------------

add_action( 'template_redirect', function() {
    if ( ! isset( $_POST['ivman_frontend_submit'] ) ) return;
    check_admin_referer( 'ivman_frontend_action' );
    if ( ivman_handle_upload( $_FILES['manual_pdf'] ) ) {
        $redirect_url = wp_get_referer() ? wp_get_referer() : home_url();
        wp_safe_redirect( add_query_arg( 'upload', 'success', $redirect_url ) );
        exit;
    }
} );
