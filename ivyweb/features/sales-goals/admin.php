<?php
/**
 * Sales Goals — Admin
 *
 * Contains:
 *   - Admin submenu registration (IvyWeb Settings → Sales Goal PDF)
 *   - qgpdf_handle_upload()   — upload processing logic
 *   - admin_init handler      — upload submit, set_active, delete actions
 *   - qgpdf_admin_page()      — admin UI render
 *   - template_redirect hook  — handles frontend upload form submission
 *
 * Note: The activation capability grant for 'finance' role is handled
 * in ivyweb.php activation hook.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Admin menu
// ---------------------------------------------------------------------------

add_action( 'admin_menu', function() {
    add_submenu_page(
        'ivyweb-office',
        'Sales Goal PDF',
        'Sales Goal PDF',
        'upload_goals_pdf',
        'goals-pdf-manager',
        'qgpdf_admin_page'
    );
}, 12 );

// ---------------------------------------------------------------------------
// Upload processing
// ---------------------------------------------------------------------------

function qgpdf_handle_upload( $file_array ) {
    if ( ! current_user_can( 'upload_goals_pdf' ) ) return false;

    require_once ABSPATH . 'wp-admin/includes/file.php';
    $overrides = [ 'test_form' => false, 'mimes' => [ 'pdf' => 'application/pdf' ] ];
    $file      = wp_handle_upload( $file_array, $overrides );

    if ( $file && ! isset( $file['error'] ) ) {
        $data = [
            'url'  => $file['url'],
            'path' => $file['file'],
            'date' => current_time( 'M j, Y' ),
        ];
        update_option( 'qgpdf_latest_goal', $data );
        $arc   = get_option( 'qgpdf_archive', [] );
        $arc[] = $data;
        update_option( 'qgpdf_archive', $arc );
        return true;
    }
    return false;
}

// ---------------------------------------------------------------------------
// Admin action handlers
// ---------------------------------------------------------------------------

add_action( 'admin_init', function() {
    if ( ! current_user_can( 'upload_goals_pdf' ) ) return;

    if ( isset( $_POST['qgpdf_submit'] ) ) {
        check_admin_referer( 'qgpdf_action' );
        if ( qgpdf_handle_upload( $_FILES['goals_pdf'] ) ) {
            add_settings_error( 'qgpdf_messages', 'qgpdf_msg', 'PDF Uploaded.', 'updated' );
        }
    }

    if ( isset( $_GET['action'] ) && $_GET['action'] === 'set_active' && isset( $_GET['index'] ) ) {
        check_admin_referer( 'qgpdf_manage' );
        $arc   = get_option( 'qgpdf_archive', [] );
        $index = absint( $_GET['index'] );
        if ( $index >= 0 && $index < count( $arc ) && isset( $arc[ $index ] ) ) {
            update_option( 'qgpdf_latest_goal', $arc[ $index ] );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=goals-pdf-manager' ) );
        exit;
    }

    if ( isset( $_GET['action'] ) && $_GET['action'] === 'delete' && isset( $_GET['index'] ) ) {
        check_admin_referer( 'qgpdf_manage' );
        $arc   = get_option( 'qgpdf_archive', [] );
        $index = absint( $_GET['index'] );
        if ( $index >= 0 && $index < count( $arc ) && isset( $arc[ $index ] ) ) {
            if ( file_exists( $arc[ $index ]['path'] ) ) {
                wp_delete_file( $arc[ $index ]['path'] );
            }
            $curr = get_option( 'qgpdf_latest_goal' );
            if ( $curr && $curr['url'] === $arc[ $index ]['url'] ) {
                delete_option( 'qgpdf_latest_goal' );
            }
            unset( $arc[ $index ] );
            update_option( 'qgpdf_archive', array_values( $arc ) );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=goals-pdf-manager' ) );
        exit;
    }
} );

// ---------------------------------------------------------------------------
// Admin page UI
// ---------------------------------------------------------------------------

function qgpdf_admin_page() {
    $curr = get_option( 'qgpdf_latest_goal' );
    $arc  = get_option( 'qgpdf_archive', [] );
    ?>
    <div class="wrap">
        <h1>Goals PDF Manager</h1>
        <?php settings_errors( 'qgpdf_messages' ); ?>
        <div style="margin:20px 0;background:#fff;padding:20px;border:1px solid #ccd0d4;max-width:600px;border-radius:var(--ivy-card-radius,4px);">
            <h3>Upload New PDF</h3>
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field( 'qgpdf_action' ); ?>
                <input type="file" name="goals_pdf" accept="application/pdf" required>
                <?php submit_button( 'Upload and Set as Active', 'primary', 'qgpdf_submit', false ); ?>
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
                                    <a href="<?php echo wp_nonce_url( admin_url( "admin.php?page=goals-pdf-manager&action=set_active&index={$index}" ), 'qgpdf_manage' ); ?>">Set Active</a> |
                                <?php endif; ?>
                                <a href="<?php echo wp_nonce_url( admin_url( "admin.php?page=goals-pdf-manager&action=delete&index={$index}" ), 'qgpdf_manage' ); ?>"
                                   style="color:#a00;"
                                   onclick="return confirm('Delete permanently?')">Delete</a>
                            </td>
                        </tr>
                    <?php endforeach; else : ?>
                        <tr><td colspan="3">No PDFs found.</td></tr>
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
    if ( ! isset( $_POST['qgpdf_frontend_submit'] ) ) return;
    check_admin_referer( 'qgpdf_frontend_action' );
    if ( qgpdf_handle_upload( $_FILES['goals_pdf'] ) ) {
        $redirect_url = wp_get_referer() ? wp_get_referer() : home_url();
        wp_safe_redirect( add_query_arg( 'upload', 'success', $redirect_url ) );
        exit;
    }
} );
