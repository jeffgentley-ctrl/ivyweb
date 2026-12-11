<?php
/**
 * Company Documents — Media Library integration
 *
 * WordPress does NOT automatically expose a custom taxonomy on the
 * Media Library the way it does for a normal post type's edit screen —
 * `ivy_media_category` needs to be manually wired into the attachment
 * details panel (grid view / edit-attachment modal) and the classic list
 * view (upload.php?mode=list) filter dropdown. The list view's admin
 * column comes for free from `show_admin_column` on the taxonomy.
 *
 * This is what turns ivy_media_category into a real, sitewide FileBird
 * replacement: any image or file in the Media Library — not just
 * company_document posts — can carry these tags.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Attachment details panel (grid view modal + edit-attachment screen)
// ---------------------------------------------------------------------------

add_filter( 'attachment_fields_to_edit', function( $form_fields, $post ) {
    $terms = get_the_terms( $post->ID, 'ivy_media_category' );
    $names = ( $terms && ! is_wp_error( $terms ) ) ? wp_list_pluck( $terms, 'name' ) : [];

    $form_fields['ivydoc_categories'] = [
        'label' => 'Categories',
        'input' => 'text',
        'value' => implode( ', ', $names ),
        'helps' => 'Comma-separated. New names create a new category.',
    ];
    return $form_fields;
}, 10, 2 );

add_filter( 'attachment_fields_to_save', function( $post, $attachment ) {
    if ( ! isset( $attachment['ivydoc_categories'] ) ) return $post;
    if ( ! current_user_can( 'assign_ivy_media_categories' ) && ! current_user_can( 'manage_options' ) ) return $post;

    $names = array_filter( array_map( 'trim', explode( ',', wp_unslash( $attachment['ivydoc_categories'] ) ) ) );
    wp_set_object_terms( $post['ID'], $names, 'ivy_media_category', false );
    return $post;
}, 10, 2 );

// ---------------------------------------------------------------------------
// Classic list view (upload.php?mode=list) — filter dropdown
// ---------------------------------------------------------------------------

add_action( 'restrict_manage_posts', function( $post_type ) {
    if ( $post_type !== 'attachment' ) return;

    $terms = get_terms( [ 'taxonomy' => 'ivy_media_category', 'hide_empty' => false ] );
    if ( empty( $terms ) || is_wp_error( $terms ) ) return;

    $current = isset( $_GET['ivy_media_category'] ) ? sanitize_title( wp_unslash( $_GET['ivy_media_category'] ) ) : '';
    ?>
    <select name="ivy_media_category">
        <option value="">All Categories</option>
        <?php foreach ( $terms as $term ) : ?>
            <option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $current, $term->slug ); ?>>
                <?php echo esc_html( $term->name ); ?> (<?php echo (int) $term->count; ?>)
            </option>
        <?php endforeach; ?>
    </select>
    <?php
} );

add_filter( 'parse_query', function( $query ) {
    if ( ! is_admin() || empty( $query->query['post_type'] ) || $query->query['post_type'] !== 'attachment' ) return;
    if ( empty( $_GET['ivy_media_category'] ) ) return;

    $query->query_vars['tax_query'] = [ [
        'taxonomy' => 'ivy_media_category',
        'field'    => 'slug',
        'terms'    => sanitize_title( wp_unslash( $_GET['ivy_media_category'] ) ),
    ] ];
} );

// ---------------------------------------------------------------------------
// Grid view (the default Media Library screen) — filter dropdown in the
// attachments browser toolbar, via wp.media's own extensible query vars.
// ---------------------------------------------------------------------------

add_filter( 'ajax_query_attachments_args', function( $args ) {
    if ( ! empty( $_REQUEST['query']['ivy_media_category'] ) ) {
        $args['tax_query'] = [ [
            'taxonomy' => 'ivy_media_category',
            'field'    => 'slug',
            'terms'    => sanitize_title( wp_unslash( $_REQUEST['query']['ivy_media_category'] ) ),
        ] ];
    }
    return $args;
} );

// Toolbar control for the above — grid view has no built-in filter UI,
// so we inject one via JS anywhere wp.media is loaded in admin.
add_action( 'wp_enqueue_media', function() {
    $terms = get_terms( [ 'taxonomy' => 'ivy_media_category', 'hide_empty' => false ] );
    if ( is_wp_error( $terms ) ) $terms = [];

    $data = array_map( function( $t ) {
        return [ 'slug' => $t->slug, 'name' => $t->name, 'count' => (int) $t->count ];
    }, $terms );

    wp_enqueue_script(
        'ivydoc-media-grid-filter',
        IVYWEB_URL . 'features/company-documents/assets/media-library-grid.js',
        [ 'media-views' ],
        '1.0',
        true
    );
    wp_localize_script( 'ivydoc-media-grid-filter', 'ivydocCategories', $data );
} );
