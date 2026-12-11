<?php
/**
 * Shortcode: [ivy_download_gallery]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_download_gallery', function($atts) {
    wp_enqueue_style('ivyweb-gallery', IVYWEB_URL . 'features/company-documents/assets/gallery.css', [], IVYWEB_VERSION);
    global $wpdb;
    $default_cols = get_theme_mod('ivy_gallery_cols', 5);
    $a   = shortcode_atts(['folder_id' => 0, 'category' => '', 'columns' => $default_cols], $atts);
    $fid = absint($a['folder_id']);
    $cat = sanitize_title($a['category']);

    $ids = [];

    if ($cat !== '') {
        // Preferred path — ivy_media_category, same tagging system as the
        // rest of the Media Library / Company Documents.
        $term = get_term_by('slug', $cat, 'ivy_media_category');
        if (!$term) return '';
        $ids = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'tax_query'      => [['taxonomy' => 'ivy_media_category', 'field' => 'term_id', 'terms' => $term->term_id]],
        ]);
    } elseif ($fid !== 0) {
        // Legacy path — existing [ivy_download_gallery folder_id=".."] usages
        // keep working against FileBird's own table until each is migrated
        // to a category attribute instead.
        $table = $wpdb->prefix . 'fbv_attachment_folder';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") != $table) return '';
        $ids = $wpdb->get_col($wpdb->prepare("SELECT attachment_id FROM $table WHERE folder_id = %d", $fid));
    } else {
        return '';
    }

    if (!$ids) return '';
    $q = new WP_Query(['post_type' => 'attachment', 'post_status' => 'inherit', 'post__in' => $ids, 'post_mime_type' => 'image']);
    ob_start();
    if ($q->have_posts()) {
        echo '<div class="ivy-download-grid" style="--ivy-grid-cols:' . absint($a['columns']) . ';">';
        while ($q->have_posts()) {
            $q->the_post();
            $url = wp_get_attachment_url(get_the_ID()); ?>
            <div class="ivy-download-item">
                <div class="ivy-download-thumb-wrapper">
                    <?php echo wp_get_attachment_image(get_the_ID(), 'medium', false, ['class' => 'ivy-download-thumb', 'style' => 'max-height:120px;max-width:100%;width:auto;height:auto;object-fit:contain;display:block;']); ?>
                </div>
                <a href="<?php echo esc_url($url); ?>" download class="ivy-download-button">Download</a>
            </div>
        <?php }
        echo '</div>';
        wp_reset_postdata();
    }
    return ob_get_clean();
});
