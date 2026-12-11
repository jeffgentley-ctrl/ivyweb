<?php
/**
 * Shortcode: [ivy_goals_upload]
 * Frontend PDF upload form — visible only to users with upload_goals_pdf capability.
 * Shows a success toast after a successful upload.
 * Depends on: admin.php (qgpdf_handle_upload via template_redirect hook)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_goals_upload', function() {
    if ( ! current_user_can( 'upload_goals_pdf' ) ) return '';

    $dl_btn_color = get_theme_mod( 'ivy_pdf_dl_btn', '#0073aa' );

    ob_start();

    if ( isset( $_GET['upload'] ) && $_GET['upload'] === 'success' ) : ?>
        <div id="ivy-success-msg" style="position:fixed;top:20px;right:20px;z-index:9999;background:#d4edda;color:#155724;border:1px solid #c3e6cb;padding:20px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,.15);display:flex;align-items:center;gap:10px;animation:ivySlideIn .5s ease-out;">
            <span class="dashicons dashicons-yes-alt" style="color:#28a745;"></span>
            <span><strong>Success!</strong> Goals PDF updated.</span>
        </div>
        <style>@keyframes ivySlideIn{from{transform:translateX(100%);opacity:0}to{transform:translateX(0);opacity:1}}</style>
        <script>
        if (window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.delete('upload');
            window.history.replaceState({path: url.href}, '', url.href);
        }
        setTimeout(function() {
            var msg = document.getElementById('ivy-success-msg');
            if (msg) {
                msg.style.transition = 'opacity .5s, transform .5s';
                msg.style.opacity    = '0';
                msg.style.transform  = 'translateX(20px)';
                setTimeout(function() { msg.remove(); }, 500);
            }
        }, 4000);
        </script>
    <?php endif; ?>

    <div class="qgpdf-upload-container" style="background:#fff;padding:20px;border-radius:var(--ivy-card-radius,5px);border:1px solid #ddd;box-shadow:0 2px 4px rgba(0,0,0,.05);margin-top:10px;">
        <h3 style="margin-top:0;color:#333;font-weight:bold;">Update Goals PDF</h3>
        <form method="post" enctype="multipart/form-data">
            <?php wp_nonce_field( 'qgpdf_frontend_action' ); ?>
            <input type="file" name="goals_pdf" accept="application/pdf" required style="display:block;margin-bottom:15px;">
            <input type="submit" name="qgpdf_frontend_submit" value="Upload and Set Active"
                   class="button button-primary"
                   style="background-color:<?php echo esc_attr( $dl_btn_color ); ?>;color:white;padding:10px 20px;border:none;border-radius:var(--ivy-card-radius,4px);cursor:pointer;font-weight:600;">
        </form>
    </div>
    <?php
    return ob_get_clean();
} );
