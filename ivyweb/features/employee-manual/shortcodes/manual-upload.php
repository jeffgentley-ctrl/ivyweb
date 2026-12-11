<?php
/**
 * Shortcode: [ivy_manual_upload]
 * Frontend PDF upload form — visible only to users with upload_employee_manual capability.
 * Shows a success toast after a successful upload.
 * Depends on: admin.php (ivman_handle_upload via template_redirect hook)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_manual_upload', function() {
    if ( ! current_user_can( 'upload_employee_manual' ) ) return '';

    $dl_btn_color = get_theme_mod( 'ivy_pdf_dl_btn', '#0073aa' );

    ob_start();

    if ( isset( $_GET['upload'] ) && $_GET['upload'] === 'success' ) : ?>
        <div id="ivman-success-msg" style="position:fixed;top:20px;right:20px;z-index:9999;background:#d4edda;color:#155724;border:1px solid #c3e6cb;padding:20px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,.15);display:flex;align-items:center;gap:10px;animation:ivmanSlideIn .5s ease-out;">
            <span class="dashicons dashicons-yes-alt" style="color:#28a745;"></span>
            <span><strong>Success!</strong> Employee manual updated.</span>
        </div>
        <style>@keyframes ivmanSlideIn{from{transform:translateX(100%);opacity:0}to{transform:translateX(0);opacity:1}}</style>
        <script>
        if (window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.delete('upload');
            window.history.replaceState({path: url.href}, '', url.href);
        }
        setTimeout(function() {
            var msg = document.getElementById('ivman-success-msg');
            if (msg) {
                msg.style.transition = 'opacity .5s, transform .5s';
                msg.style.opacity    = '0';
                msg.style.transform  = 'translateX(20px)';
                setTimeout(function() { msg.remove(); }, 500);
            }
        }, 4000);
        </script>
    <?php endif; ?>

    <div class="ivman-upload-container" style="background:#fff;padding:15px;border-radius:var(--ivy-card-radius,8px);border:1px solid #ddd;box-shadow:0 1px 3px rgba(0,0,0,0.08);margin-top:10px;max-width:260px;">
        <h4 style="margin:0 0 10px;color:#333;font-weight:600;font-size:14px;">Update Employee Manual</h4>
        <form method="post" enctype="multipart/form-data">
            <?php wp_nonce_field( 'ivman_frontend_action' ); ?>
            <input type="file" name="manual_pdf" accept="application/pdf" required style="display:block;margin-bottom:10px;font-size:12px;width:100%;">
            <input type="submit" name="ivman_frontend_submit" value="Upload"
                   class="button button-primary"
                   style="background-color:<?php echo esc_attr( $dl_btn_color ); ?>;color:white;padding:6px 14px;border:none;border-radius:var(--ivy-card-radius,4px);cursor:pointer;font-weight:600;font-size:13px;">
        </form>
    </div>
    <?php
    return ob_get_clean();
} );
