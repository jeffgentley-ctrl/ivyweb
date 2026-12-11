<?php
/**
 * Company Documents — Admin
 *
 * Meta box for attaching the actual file (via the standard WP media
 * picker — the attachment ID is stored in `_ivydoc_file_id`, so file size,
 * mime type and the download URL all come straight from the Media Library
 * rather than a hand-rolled upload handler).
 *
 * Categorization (department, audience, anything else) is NOT handled
 * here — `ivy_media_category` is a normal non-hierarchical taxonomy on
 * this post type, so WordPress automatically renders its own tag-style
 * meta box on the Add/Edit Document screen. Nothing custom needed.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Meta box
// ---------------------------------------------------------------------------

add_action( 'add_meta_boxes', function() {
    add_meta_box(
        'ivydoc_file_box',
        'Document File',
        'ivydoc_render_file_box',
        'company_document',
        'normal',
        'high'
    );
} );

function ivydoc_render_file_box( $post ) {
    wp_nonce_field( 'ivydoc_save_meta', 'ivydoc_meta_nonce' );

    $file_id  = (int) get_post_meta( $post->ID, '_ivydoc_file_id', true );
    $filename = $file_id ? basename( get_attached_file( $file_id ) ) : '';
    $review   = get_post_meta( $post->ID, '_ivydoc_review_date', true );
    ?>
    <p>
        <button type="button" class="button" id="ivydoc-pick-file">
            <?php echo $file_id ? 'Replace File' : 'Choose File'; ?>
        </button>
        <span id="ivydoc-file-name" style="margin-left:8px; font-style:<?php echo $filename ? 'normal' : 'italic'; ?>; color:<?php echo $filename ? '#1e293b' : '#888'; ?>;">
            <?php echo $filename ? esc_html( $filename ) : 'No file selected'; ?>
        </span>
        <input type="hidden" name="ivydoc_file_id" id="ivydoc_file_id" value="<?php echo esc_attr( $file_id ); ?>">
    </p>

    <?php if ( $file_id && wp_get_attachment_url( $file_id ) ) : ?>
        <p><a href="<?php echo esc_url( wp_get_attachment_url( $file_id ) ); ?>" target="_blank">Preview current file &rarr;</a></p>
    <?php endif; ?>

    <p style="color:#666;font-size:12px;">Categories (department, audience, or anything else) are set in the Categories box &rarr;</p>

    <p style="margin-top:14px;">
        <label for="ivydoc_review_date"><strong>Review by (optional)</strong></label><br>
        <input type="date" name="ivydoc_review_date" id="ivydoc_review_date" value="<?php echo esc_attr( $review ); ?>">
        <span style="color:#666;font-size:12px;"> — flags this document on the "Documents Needing Review" report as that date approaches/passes.</span>
    </p>

    <?php
    $versions = get_post_meta( $post->ID, '_ivydoc_versions', true );
    if ( is_array( $versions ) && $versions ) : ?>
        <div style="margin-top:16px;border-top:1px solid #ddd;padding-top:12px;">
            <strong>Previous versions</strong>
            <ul style="margin:8px 0 0;">
                <?php foreach ( array_reverse( $versions ) as $v ) :
                    $v_url = wp_get_attachment_url( $v['file_id'] );
                    if ( ! $v_url ) continue;
                    $v_user = get_userdata( $v['replaced_by'] );
                    ?>
                    <li>
                        <a href="<?php echo esc_url( $v_url ); ?>" target="_blank"><?php echo esc_html( basename( get_attached_file( $v['file_id'] ) ) ); ?></a>
                        — replaced <?php echo esc_html( human_time_diff( strtotime( $v['replaced_at'] ) ) . ' ago' ); ?>
                        <?php if ( $v_user ) : ?>by <?php echo esc_html( $v_user->display_name ); ?><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <script>
    (function($){
        var frame;
        $('#ivydoc-pick-file').on('click', function(e){
            e.preventDefault();
            if (frame) { frame.open(); return; }
            frame = wp.media({ title: 'Select Document File', button: { text: 'Use this file' }, multiple: false });
            frame.on('select', function(){
                var att = frame.state().get('selection').first().toJSON();
                $('#ivydoc_file_id').val(att.id);
                $('#ivydoc-file-name').text(att.filename).css({fontStyle:'normal', color:'#1e293b'});
            });
            frame.open();
        });
    })(jQuery);
    </script>
    <?php
}

add_action( 'admin_enqueue_scripts', function( $hook ) {
    global $post_type;
    if ( $post_type === 'company_document' && in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
        wp_enqueue_media();
    }
} );

add_action( 'save_post_company_document', function( $post_id ) {
    if ( ! isset( $_POST['ivydoc_meta_nonce'] ) || ! wp_verify_nonce( $_POST['ivydoc_meta_nonce'], 'ivydoc_save_meta' ) ) return;
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;

    $is_new = ! (bool) get_post_meta( $post_id, '_ivydoc_file_id', true );

    if ( isset( $_POST['ivydoc_file_id'] ) ) {
        $new_file_id = absint( $_POST['ivydoc_file_id'] );
        $old_file_id = (int) get_post_meta( $post_id, '_ivydoc_file_id', true );

        // Keep the old file as a version instead of just losing it.
        if ( $old_file_id && $new_file_id && $old_file_id !== $new_file_id ) {
            $versions = get_post_meta( $post_id, '_ivydoc_versions', true );
            if ( ! is_array( $versions ) ) $versions = [];
            $versions[] = [
                'file_id'     => $old_file_id,
                'replaced_at' => current_time( 'mysql' ),
                'replaced_by' => get_current_user_id(),
            ];
            $versions = array_slice( $versions, -20 ); // cap history length
            update_post_meta( $post_id, '_ivydoc_versions', $versions );
        }

        update_post_meta( $post_id, '_ivydoc_file_id', $new_file_id );
    }

    if ( isset( $_POST['ivydoc_review_date'] ) ) {
        $review = sanitize_text_field( wp_unslash( $_POST['ivydoc_review_date'] ) );
        if ( $review ) {
            update_post_meta( $post_id, '_ivydoc_review_date', $review );
        } else {
            delete_post_meta( $post_id, '_ivydoc_review_date' );
        }
    }

    update_post_meta( $post_id, '_ivydoc_updated_by', get_current_user_id() );

    // Tag-subscriber notification — deferred to `shutdown`. WordPress
    // applies the tag-style category meta box's terms AFTER save_post
    // fires (in edit_post(), following wp_insert_post()), so reading
    // wp_get_post_terms() right here would still see the PREVIOUS tags.
    // By shutdown, term assignment for this request has definitely
    // finished, so the notification reflects the tags actually saved.
    global $ivydoc_pending_notifications;
    if ( ! is_array( $ivydoc_pending_notifications ) ) $ivydoc_pending_notifications = [];
    $ivydoc_pending_notifications[] = [ 'post_id' => $post_id, 'is_new' => $is_new ];

    if ( ! has_action( 'shutdown', 'ivydoc_flush_pending_notifications' ) ) {
        add_action( 'shutdown', 'ivydoc_flush_pending_notifications' );
    }
} );

function ivydoc_flush_pending_notifications() {
    global $ivydoc_pending_notifications;
    if ( empty( $ivydoc_pending_notifications ) ) return;
    foreach ( $ivydoc_pending_notifications as $item ) {
        ivydoc_notify_tag_subscribers( $item['post_id'], $item['is_new'] );
    }
    $ivydoc_pending_notifications = [];
}

// ---------------------------------------------------------------------------
// Admin list column — file link (Category column comes free from
// show_admin_column on the taxonomy)
// ---------------------------------------------------------------------------

add_filter( 'manage_company_document_posts_columns', function( $cols ) {
    $new = [];
    foreach ( $cols as $key => $label ) {
        $new[ $key ] = $label;
        if ( $key === 'title' ) {
            $new['ivydoc_file'] = 'File';
        }
    }
    $new['ivydoc_updated_by'] = 'Updated By';
    $new['ivydoc_downloads']  = 'Downloads';
    $new['ivydoc_review']    = 'Review Due';
    return $new;
} );

add_action( 'manage_company_document_posts_custom_column', function( $column, $post_id ) {
    if ( $column === 'ivydoc_file' ) {
        $file_id = (int) get_post_meta( $post_id, '_ivydoc_file_id', true );
        if ( $file_id && ( $url = wp_get_attachment_url( $file_id ) ) ) {
            echo '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( basename( get_attached_file( $file_id ) ) ) . '</a>';
        } else {
            echo '<em style="color:#b91c1c;">No file attached</em>';
        }
    } elseif ( $column === 'ivydoc_updated_by' ) {
        $user_id = (int) get_post_meta( $post_id, '_ivydoc_updated_by', true );
        if ( $user_id && ( $user = get_userdata( $user_id ) ) ) {
            echo esc_html( $user->display_name );
        } else {
            echo '&#8212;';
        }
    } elseif ( $column === 'ivydoc_downloads' ) {
        echo (int) get_post_meta( $post_id, '_ivydoc_downloads', true );
    } elseif ( $column === 'ivydoc_review' ) {
        $review = get_post_meta( $post_id, '_ivydoc_review_date', true );
        if ( ! $review ) { echo '&#8212;'; return; }
        $days = (int) floor( ( strtotime( $review ) - current_time( 'timestamp' ) ) / DAY_IN_SECONDS );
        $color = $days < 0 ? '#b91c1c' : ( $days <= 30 ? '#b45309' : '#1e293b' );
        echo '<span style="color:' . esc_attr( $color ) . ';font-weight:600;">' . esc_html( $review ) . '</span>';
        if ( $days < 0 ) {
            echo ' <em>(' . esc_html( abs( $days ) ) . ' days overdue)</em>';
        } elseif ( $days <= 30 ) {
            echo ' <em>(' . esc_html( $days ) . ' days left)</em>';
        }
    }
}, 10, 2 );

// ---------------------------------------------------------------------------
// Download tracking — every front-end download link routes through here so
// we can count it, then redirects straight to the real file. No file is
// duplicated or proxied through PHP; this just bumps a counter and 302s.
// ---------------------------------------------------------------------------

add_action( 'wp_ajax_ivydoc_download', function() {
    if ( ! is_user_logged_in() ) wp_die( 'Please log in.' );

    $post_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
    $post    = $post_id ? get_post( $post_id ) : null;

    if ( ! $post || $post->post_type !== 'company_document' ) wp_die( 'Document not found.' );

    if ( ! current_user_can( 'manage_options' ) && ! ivydoc_user_can_view_document( $post_id ) ) {
        wp_die( 'You do not have access to this document.' );
    }

    $file_id = (int) get_post_meta( $post_id, '_ivydoc_file_id', true );
    $url     = $file_id ? wp_get_attachment_url( $file_id ) : '';

    if ( ! $url ) wp_die( 'No file attached to this document.' );

    $count = (int) get_post_meta( $post_id, '_ivydoc_downloads', true );
    update_post_meta( $post_id, '_ivydoc_downloads', $count + 1 );

    ivydoc_track_recently_viewed( get_current_user_id(), $post_id );

    wp_redirect( $url );
    exit;
} );

/**
 * Per-user "recently viewed" list — most recent first, capped at 10, no
 * duplicates. Stored as a plain array in user meta; small enough that a
 * dedicated table isn't warranted.
 */
function ivydoc_track_recently_viewed( $user_id, $post_id ) {
    if ( ! $user_id ) return;
    $recent = get_user_meta( $user_id, 'ivydoc_recently_viewed', true );
    if ( ! is_array( $recent ) ) $recent = [];
    $recent = array_values( array_diff( $recent, [ $post_id ] ) ); // drop any existing occurrence
    array_unshift( $recent, $post_id );
    $recent = array_slice( $recent, 0, 10 );
    update_user_meta( $user_id, 'ivydoc_recently_viewed', $recent );
}

// ---------------------------------------------------------------------------
// Saved filters — a user names their current set of active category tags
// and can reload it later. Stored per-user, capped at 20 saved filters.
// ---------------------------------------------------------------------------

add_action( 'wp_ajax_ivydoc_save_filter', function() {
    if ( ! is_user_logged_in() ) wp_send_json_error( 'Not logged in.' );
    check_ajax_referer( 'ivydoc-filters', '_ajax_nonce' );

    $name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
    $cats = isset( $_POST['categories'] ) ? array_map( 'sanitize_title', (array) $_POST['categories'] ) : [];

    if ( ! $name || empty( $cats ) ) wp_send_json_error( 'Name and at least one category are required.' );

    $user_id = get_current_user_id();
    $saved   = get_user_meta( $user_id, 'ivydoc_saved_filters', true );
    if ( ! is_array( $saved ) ) $saved = [];

    $saved[ $name ] = array_values( $cats );
    if ( count( $saved ) > 20 ) $saved = array_slice( $saved, -20, null, true );

    update_user_meta( $user_id, 'ivydoc_saved_filters', $saved );
    wp_send_json_success( [ 'saved' => $saved ] );
} );

add_action( 'wp_ajax_ivydoc_delete_filter', function() {
    if ( ! is_user_logged_in() ) wp_send_json_error( 'Not logged in.' );
    check_ajax_referer( 'ivydoc-filters', '_ajax_nonce' );

    $name    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
    $user_id = get_current_user_id();
    $saved   = get_user_meta( $user_id, 'ivydoc_saved_filters', true );
    if ( ! is_array( $saved ) ) $saved = [];

    unset( $saved[ $name ] );
    update_user_meta( $user_id, 'ivydoc_saved_filters', $saved );
    wp_send_json_success( [ 'saved' => $saved ] );
} );
