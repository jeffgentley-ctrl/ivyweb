<?php
/**
 * Shortcode: [ivy_sales_goals]
 * Displays the current sales goals PDF with archive toggle.
 * Reads from qgpdf_latest_goal and qgpdf_archive options.
 * Depends on: admin.php (qgpdf_handle_upload, options)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_sales_goals', function() {
    $curr         = get_option( 'qgpdf_latest_goal' );
    $arc          = get_option( 'qgpdf_archive', [] );
    $pdf_height   = get_theme_mod( 'ivy_pdf_height', 800 );
    $dl_btn_color = get_theme_mod( 'ivy_pdf_dl_btn', '#0073aa' );
    $archive_bg   = get_theme_mod( 'ivy_pdf_archive_bg', '#f9f9f9' );

    if ( ! $curr ) return '<p>No goals currently available.</p>';

    ob_start(); ?>
    <div class="qgpdf-container">
        <iframe src="<?php echo esc_url( $curr['url'] ); ?>#toolbar=0&navpanes=0&view=FitH"
                class="qgpdf-standalone-viewer"
                style="height:<?php echo esc_attr( $pdf_height ); ?>px;border-radius:var(--ivy-card-radius,8px);"></iframe>

        <div class="qgpdf-footer-controls">
            <a href="<?php echo esc_url( $curr['url'] ); ?>"
               download
               class="qgpdf-download-btn"
               style="background:<?php echo esc_attr( $dl_btn_color ); ?>;border-radius:var(--ivy-card-radius,4px);">
               Download Current Goals PDF
            </a>
            <button class="qgpdf-archives-button" style="border-radius:var(--ivy-card-radius,4px);">Show Archived PDFs</button>
        </div>

        <div class="qgpdf-archives-list" style="display:none;background:<?php echo esc_attr( $archive_bg ); ?>;border-radius:var(--ivy-card-radius,4px);">
            <ul>
                <?php foreach ( array_reverse( $arc ) as $a ) : ?>
                    <li><a href="<?php echo esc_url( $a['url'] ); ?>" target="_blank">Goals — <?php echo esc_html( $a['date'] ?? 'Previous' ); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php
    return ob_get_clean();
} );
