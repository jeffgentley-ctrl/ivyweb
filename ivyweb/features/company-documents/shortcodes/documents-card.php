<?php
/**
 * Shortcode: [ivy_documents_card]
 *
 * Dashboard teaser for the document library — shows the most recently
 * updated documents and links out to the full [ivy_document_library] page.
 * Pass the library page's URL via the `library_url` attribute.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_documents_card', function( $atts ) {
    if ( is_admin() || ! is_user_logged_in() ) return '';

    $a = shortcode_atts( [ 'library_url' => '', 'count' => 4 ], $atts );

    $docs = get_posts( [
        'post_type'      => 'company_document',
        'post_status'    => 'publish',
        'posts_per_page' => absint( $a['count'] ) * 3, // over-fetch since some may be filtered out below
        'orderby'        => 'modified',
        'order'          => 'DESC',
    ] );
    $docs = array_slice( array_values( array_filter( $docs, function( $d ) {
        return ivydoc_user_can_view_document( $d->ID );
    } ) ), 0, absint( $a['count'] ) );

    ob_start(); ?>
    <div class="ivy-dash-card card-documents" style="border-radius:var(--ivy-card-radius,12px);background-color:var(--blue-bg,#b3d9e8);">
        <div class="ivy-section-title">Documents &amp; Forms</div>
        <div style="padding:var(--ivy-header-padding,70px) 15px 15px 15px;">
            <?php if ( empty( $docs ) ) : ?>
                <p style="font-size:13px;color:#555;font-style:italic;margin:0;">No documents yet.</p>
            <?php else : ?>
                <ul style="list-style:none;margin:0 0 10px;padding:0;background:#fff;border-radius:8px;overflow:hidden;">
                    <?php foreach ( $docs as $doc ) :
                        $file_id = (int) get_post_meta( $doc->ID, '_ivydoc_file_id', true );
                        $url     = $file_id ? wp_get_attachment_url( $file_id ) : '';
                        if ( ! $url ) continue;
                        $dl_url  = admin_url( 'admin-ajax.php?action=ivydoc_download&id=' . $doc->ID );
                        ?>
                        <li style="display:flex;align-items:center;gap:8px;padding:9px 12px;border-bottom:1px solid rgba(0,0,0,.06);font-size:13px;">
                            <span class="dashicons dashicons-media-document" style="color:#666;font-size:16px;width:16px;height:16px;"></span>
                            <span style="flex:1;font-weight:600;color:#1e293b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo esc_html( $doc->post_title ); ?></span>
                            <a href="<?php echo esc_url( $dl_url ); ?>" style="font-size:12px;font-weight:600;color:#0073aa;">Get</a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ( $a['library_url'] ) : ?>
                <a href="<?php echo esc_url( $a['library_url'] ); ?>" style="display:block;text-align:center;padding:8px;border-radius:20px;background:#0073aa;color:#fff;font-size:12.5px;font-weight:600;">
                    View All Documents
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php return ob_get_clean();
} );
