<?php
/**
 * Company Documents — Bulk Tag & Download
 *
 * Pick a category, see everything (media + documents) tagged with it,
 * select any number, then either add/remove a tag across the selection
 * or download the selection as a single ZIP. Complements bulk-import.php
 * (which pulls untagged items IN); this page works on items already
 * tagged, across the whole ivy_media_category system.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function() {
    // Parent is null — hidden from the Office sidebar since 2026-09-22.
    // Reachable only via the card on the Company Documents hub
    // (features/company-documents/hub.php), same pattern as the other
    // company-documents admin pages.
    add_submenu_page(
        null,
        'Bulk Tag & Download',
        'Bulk Tag & Download',
        'edit_company_documents',
        'ivydoc-bulk-actions',
        'ivydoc_render_bulk_actions_page'
    );
}, 22 );

function ivydoc_bulk_actions_get_file_path( $post ) {
    if ( $post->post_type === 'attachment' ) {
        return get_attached_file( $post->ID );
    }
    if ( $post->post_type === 'company_document' ) {
        $file_id = (int) get_post_meta( $post->ID, '_ivydoc_file_id', true );
        return $file_id ? get_attached_file( $file_id ) : false;
    }
    return false;
}

add_action( 'admin_post_ivydoc_bulk_action', function() {
    if ( ! current_user_can( 'edit_company_documents' ) ) wp_die( 'Insufficient permissions.' );
    check_admin_referer( 'ivydoc_bulk_action' );

    $ids      = array_map( 'absint', (array) ( $_POST['ids'] ?? [] ) );
    $ids      = array_filter( $ids );
    $action   = sanitize_text_field( $_POST['bulk_action'] ?? '' );
    $category = sanitize_title( $_POST['category'] ?? '' );

    if ( empty( $ids ) || ! $action ) {
        wp_redirect( add_query_arg( [ 'page' => 'ivydoc-bulk-actions', 'category' => $category, 'ivydoc_msg' => 'nothing_selected' ], admin_url( 'admin.php' ) ) );
        exit;
    }

    if ( $action === 'add_tag' || $action === 'remove_tag' ) {
        $tag_name = sanitize_text_field( wp_unslash( $_POST['tag_name'] ?? '' ) );
        if ( ! $tag_name ) {
            wp_redirect( add_query_arg( [ 'page' => 'ivydoc-bulk-actions', 'category' => $category, 'ivydoc_msg' => 'no_tag_name' ], admin_url( 'admin.php' ) ) );
            exit;
        }
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( ! $post ) continue;
            if ( $action === 'add_tag' ) {
                wp_set_object_terms( $id, $tag_name, 'ivy_media_category', true );
            } else {
                $term = get_term_by( 'name', $tag_name, 'ivy_media_category' );
                if ( $term ) wp_remove_object_terms( $id, (int) $term->term_id, 'ivy_media_category' );
            }
        }
        wp_redirect( add_query_arg( [ 'page' => 'ivydoc-bulk-actions', 'category' => $category, 'ivydoc_msg' => 'tagged', 'count' => count( $ids ) ], admin_url( 'admin.php' ) ) );
        exit;
    }

    if ( $action === 'download_zip' ) {
        if ( ! class_exists( 'ZipArchive' ) ) wp_die( 'ZipArchive is not available on this server.' );

        $zip_path = wp_tempnam( 'ivydoc-bulk' );
        $zip      = new ZipArchive();
        $zip->open( $zip_path, ZipArchive::OVERWRITE );

        $used_names = [];
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( ! $post ) continue;
            $path = ivydoc_bulk_actions_get_file_path( $post );
            if ( ! $path || ! file_exists( $path ) ) continue;

            $name = basename( $path );
            $i    = 1;
            while ( isset( $used_names[ $name ] ) ) {
                $ext  = pathinfo( $path, PATHINFO_EXTENSION );
                $base = pathinfo( $path, PATHINFO_FILENAME );
                $name = $base . '-' . ( ++$i ) . ( $ext ? '.' . $ext : '' );
            }
            $used_names[ $name ] = true;
            $zip->addFile( $path, $name );
        }
        $zip->close();

        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="ivyweb-bulk-download-' . date( 'Y-m-d' ) . '.zip"' );
        header( 'Content-Length: ' . filesize( $zip_path ) );
        readfile( $zip_path );
        unlink( $zip_path );
        exit;
    }

    wp_redirect( admin_url( 'admin.php?page=ivydoc-bulk-actions' ) );
    exit;
} );

function ivydoc_render_bulk_actions_page() {
    if ( ! current_user_can( 'edit_company_documents' ) ) {
        wp_die( 'Insufficient permissions.' );
    }

    $terms    = get_terms( [ 'taxonomy' => 'ivy_media_category', 'hide_empty' => false ] );
    if ( is_wp_error( $terms ) ) $terms = [];
    $selected = isset( $_GET['category'] ) ? sanitize_title( wp_unslash( $_GET['category'] ) ) : '';

    echo '<div class="wrap"><h1>Bulk Tag &amp; Download</h1>';

    if ( isset( $_GET['ivydoc_msg'] ) ) {
        $msg = $_GET['ivydoc_msg'];
        if ( $msg === 'tagged' ) {
            echo '<div class="notice notice-success"><p>Updated ' . (int) ( $_GET['count'] ?? 0 ) . ' item(s).</p></div>';
        } elseif ( $msg === 'nothing_selected' ) {
            echo '<div class="notice notice-warning"><p>Select at least one item first.</p></div>';
        } elseif ( $msg === 'no_tag_name' ) {
            echo '<div class="notice notice-warning"><p>Enter a tag name.</p></div>';
        }
    }

    echo '<form method="get" style="margin:14px 0;">';
    echo '<input type="hidden" name="page" value="ivydoc-bulk-actions">';
    echo '<select name="category" onchange="this.form.submit()">';
    echo '<option value="">Choose a category&hellip;</option>';
    foreach ( $terms as $term ) {
        printf( '<option value="%s"%s>%s (%d)</option>', esc_attr( $term->slug ), selected( $selected, $term->slug, false ), esc_html( $term->name ), (int) $term->count );
    }
    echo '</select></form>';

    if ( ! $selected ) {
        echo '<p style="color:#666;">Pick a category above to see what\'s tagged with it.</p></div>';
        return;
    }

    $items = get_posts( [
        'post_type'      => [ 'attachment', 'company_document' ],
        'post_status'    => [ 'inherit', 'publish' ],
        'posts_per_page' => 200,
        'tax_query'      => [ [ 'taxonomy' => 'ivy_media_category', 'field' => 'slug', 'terms' => $selected ] ],
    ] );

    if ( empty( $items ) ) {
        echo '<p>Nothing tagged with this category.</p></div>';
        return;
    }

    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'ivydoc_bulk_action' );
    echo '<input type="hidden" name="action" value="ivydoc_bulk_action">';
    echo '<input type="hidden" name="category" value="' . esc_attr( $selected ) . '">';

    echo '<table class="widefat striped"><thead><tr><th style="width:24px;"><input type="checkbox" id="ivydoc-check-all"></th><th>Title</th><th>Type</th></tr></thead><tbody>';
    foreach ( $items as $item ) {
        echo '<tr>';
        echo '<td><input type="checkbox" name="ids[]" value="' . (int) $item->ID . '" class="ivydoc-item-check"></td>';
        echo '<td>' . esc_html( get_the_title( $item ) ?: '(no title)' ) . '</td>';
        echo '<td>' . esc_html( $item->post_type === 'attachment' ? 'Media' : 'Document' ) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';

    echo '<div style="margin-top:14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">';
    echo '<input type="text" name="tag_name" placeholder="Tag name">';
    echo '<button type="submit" name="bulk_action" value="add_tag" class="button">Add Tag to Selected</button>';
    echo '<button type="submit" name="bulk_action" value="remove_tag" class="button">Remove Tag from Selected</button>';
    echo '<button type="submit" name="bulk_action" value="download_zip" class="button button-primary">Download Selected as ZIP</button>';
    echo '</div>';
    echo '</form>';

    ?>
    <script>
    document.getElementById('ivydoc-check-all').addEventListener('change', function(){
        var checked = this.checked;
        document.querySelectorAll('.ivydoc-item-check').forEach(function(cb){ cb.checked = checked; });
    });
    </script>
    <?php
    echo '</div>';
}
