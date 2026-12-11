<?php
/**
 * Office Photo Gallery Manager
 */

if (!defined('ABSPATH')) exit;

// 1. Media Isolation: Fools only see their own uploads
add_filter('ajax_query_attachments_args', function($query) {
    if (in_array('fools', (array) wp_get_current_user()->roles) && !current_user_can('manage_options')) {
        $query['author'] = get_current_user_id();
    }
    return $query;
});

// 2. Add Gallery Metabox
add_action('add_meta_boxes', function() {
    $master_id = get_option('ivy_master_gallery_id');
    
    add_meta_box(
        'ivy_gallery_manager',
        'Gallery Photos',
        'ivy_render_gallery_metabox',
        'fools_gallery',
        'normal',
        'high'
    );
});

// 2b. Enqueue Media Scripts
add_action('admin_enqueue_scripts', function($hook) {
    global $post;
    
    // Only load on gallery edit pages
    if (($hook === 'post.php' || $hook === 'post-new.php') && isset($post) && $post->post_type === 'fools_gallery') {
        wp_enqueue_media();
        wp_enqueue_script('jquery-ui-sortable');
    }
});

// 3. Render Gallery Metabox
function ivy_render_gallery_metabox($post) {
    wp_nonce_field('ivy_save_gallery', 'ivy_gallery_nonce');
    
    // Get attached images
    $images = get_posts([
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_parent'    => $post->ID,
        'posts_per_page' => -1,
        'orderby'        => 'menu_order',
        'order'          => 'ASC'
    ]);
    
    ?>
    <div style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 15px; margin-bottom: 20px;">
        <p style="margin: 0;"><strong>📸 Instructions:</strong></p>
        <ol style="margin: 10px 0 0 20px; padding: 0;">
            <li>Click "Add/View Gallery Photos" to upload or manage photos</li>
            <li>Drag photos to reorder them</li>
            <li>Add captions to photos (optional)</li>
            <li>Click the red × to remove a photo</li>
            <li>Click "Update" button below to save changes</li>
        </ol>
    </div>
    
    <div style="margin-bottom: 20px;">
        <button type="button" class="button button-primary button-large" id="ivy-manage-gallery-photos">
            📷 Add/View Gallery Photos
        </button>
    </div>
    
    <div id="ivy-gallery-container" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px;">
        <?php if (!empty($images)) : 
            foreach ($images as $image) : 
                $img_url = wp_get_attachment_image_url($image->ID, 'thumbnail');
                $caption = get_post_meta($image->ID, '_ivy_gallery_caption', true);
        ?>
            <div class="ivy-gallery-item" data-id="<?php echo $image->ID; ?>" style="position: relative; border: 2px solid #ddd; border-radius: 8px; overflow: hidden; cursor: move; background: #fff;">
                <img src="<?php echo esc_url($img_url); ?>" style="width: 100%; height: 150px; object-fit: cover; display: block;">
                <div style="padding: 10px;">
                    <input type="text" 
                           class="ivy-image-caption" 
                           data-id="<?php echo $image->ID; ?>" 
                           placeholder="Add caption..." 
                           value="<?php echo esc_attr($caption); ?>"
                           style="width: 100%; padding: 5px; font-size: 0.9rem; border: 1px solid #ddd; border-radius: 3px;">
                </div>
                <button type="button" class="ivy-remove-image" data-id="<?php echo $image->ID; ?>" style="position: absolute; top: 5px; right: 5px; background: #dc3232; color: #fff; border: none; border-radius: 4px; padding: 5px 10px; cursor: pointer; font-weight: bold;">×</button>
            </div>
        <?php 
            endforeach; 
        else: ?>
            <p style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #666;">No photos yet. Click "Add/View Gallery Photos" to get started!</p>
        <?php endif; ?>
    </div>
    
    <input type="hidden" name="ivy_gallery_images" id="ivy-gallery-images-input" value="<?php echo esc_attr(implode(',', wp_list_pluck($images, 'ID'))); ?>">
    <input type="hidden" name="ivy_removed_images" id="ivy-removed-images-input" value="">
    <input type="hidden" name="ivy_image_captions" id="ivy-image-captions-input" value="">
    
    <script>
    jQuery(document).ready(function($) {
        var galleryFrame;
        var postId = <?php echo $post->ID; ?>;
        var removedImages = [];
        
        // Track caption changes
        $(document).on('change', '.ivy-image-caption', function() {
            updateCaptionsInput();
        });
        
        function updateCaptionsInput() {
            var captions = {};
            $('.ivy-image-caption').each(function() {
                var id = $(this).data('id');
                var caption = $(this).val();
                if (caption) {
                    captions[id] = caption;
                }
            });
            $('#ivy-image-captions-input').val(JSON.stringify(captions));
        }
        
        // Open Media Library
        $('#ivy-manage-gallery-photos').on('click', function(e) {
            e.preventDefault();
            
            if (galleryFrame) {
                galleryFrame.open();
                return;
            }
            
            galleryFrame = wp.media({
                title: 'Office Photo Gallery',
                button: { text: 'Add to Gallery' },
                multiple: true,
                library: { type: 'image' }
            });
            
            // Filter library to show only images attached to this gallery
            galleryFrame.on('open', function() {
                var library = galleryFrame.state().get('library');
                library.props.set({
                    post_parent: postId,
                    type: 'image'
                });
            });
            
            galleryFrame.on('select', function() {
                var selection = galleryFrame.state().get('selection');
                var container = $('#ivy-gallery-container');
                
                // Remove "no photos" message if it exists
                container.find('p').remove();
                
                selection.map(function(attachment) {
                    attachment = attachment.toJSON();
                    
                    // Check if already in gallery
                    if ($('.ivy-gallery-item[data-id="' + attachment.id + '"]').length > 0) {
                        return;
                    }
                    
                    var imgHtml = '<div class="ivy-gallery-item" data-id="' + attachment.id + '" style="position: relative; border: 2px solid #ddd; border-radius: 8px; overflow: hidden; cursor: move; background: #fff;">' +
                        '<img src="' + (attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url) + '" style="width: 100%; height: 150px; object-fit: cover; display: block;">' +
                        '<div style="padding: 10px;"><input type="text" class="ivy-image-caption" data-id="' + attachment.id + '" placeholder="Add caption..." style="width: 100%; padding: 5px; font-size: 0.9rem; border: 1px solid #ddd; border-radius: 3px;"></div>' +
                        '<button type="button" class="ivy-remove-image" data-id="' + attachment.id + '" style="position: absolute; top: 5px; right: 5px; background: #dc3232; color: #fff; border: none; border-radius: 4px; padding: 5px 10px; cursor: pointer; font-weight: bold;">×</button>' +
                        '</div>';
                    
                    container.append(imgHtml);
                });
                
                updateGalleryInput();
            });
            
            galleryFrame.open();
        });
        
        // Remove Image
        $(document).on('click', '.ivy-remove-image', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            var imageId = $(this).data('id');
            
            if (confirm('Remove this photo from the gallery?')) {
                // Track removed image
                removedImages.push(imageId);
                $('#ivy-removed-images-input').val(removedImages.join(','));
                
                $(this).closest('.ivy-gallery-item').fadeOut(300, function() {
                    $(this).remove();
                    updateGalleryInput();
                    updateCaptionsInput();
                    
                    // Show "no photos" message if gallery is empty
                    if ($('.ivy-gallery-item').length === 0) {
                        $('#ivy-gallery-container').html('<p style="grid-column: 1 / -1; text-align: center; padding: 40px; color: #666;">No photos yet. Click "Add/View Gallery Photos" to get started!</p>');
                    }
                });
            }
        });
        
        // Make gallery sortable
        $('#ivy-gallery-container').sortable({
            items: '.ivy-gallery-item',
            cursor: 'move',
            opacity: 0.7,
            update: function() {
                updateGalleryInput();
            }
        });
        
        function updateGalleryInput() {
            var ids = [];
            $('.ivy-gallery-item').each(function() {
                ids.push($(this).data('id'));
            });
            $('#ivy-gallery-images-input').val(ids.join(','));
        }
    });
    </script>
    <?php
}

// 4. Save Gallery
add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_gallery_nonce']) || !wp_verify_nonce($_POST['ivy_gallery_nonce'], 'ivy_save_gallery')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (get_post_type($post_id) !== 'fools_gallery') return;
    
    // Handle removed images - detach them from this gallery
    if (isset($_POST['ivy_removed_images']) && !empty($_POST['ivy_removed_images'])) {
        $removed_ids = array_filter(array_map('intval', explode(',', $_POST['ivy_removed_images'])));
        foreach ($removed_ids as $image_id) {
            // Set post_parent to 0 to detach from gallery
            wp_update_post([
                'ID' => $image_id,
                'post_parent' => 0
            ]);
            // Remove caption
            delete_post_meta($image_id, '_ivy_gallery_caption');
        }
    }
    
    // Handle gallery images - attach them and set order
    if (isset($_POST['ivy_gallery_images'])) {
        $image_ids = array_filter(array_map('intval', explode(',', $_POST['ivy_gallery_images'])));
        
        // Update post parent and order for all images in gallery
        foreach ($image_ids as $order => $image_id) {
            wp_update_post([
                'ID' => $image_id,
                'post_parent' => $post_id,
                'menu_order' => $order
            ]);
        }
    }
    
    // Handle captions
    if (isset($_POST['ivy_image_captions']) && !empty($_POST['ivy_image_captions'])) {
        $captions = json_decode(stripslashes($_POST['ivy_image_captions']), true);
        if (is_array($captions)) {
            foreach ($captions as $image_id => $caption) {
                update_post_meta(intval($image_id), '_ivy_gallery_caption', sanitize_text_field($caption));
            }
        }
    }
});

// 5. Interface Cleanup
add_action('admin_head', function() {
    $screen = get_current_screen();
    $master_id = get_option('ivy_master_gallery_id');
    
    if (isset($_GET['post']) && $_GET['post'] == $master_id && $screen->id === 'fools_gallery') {
        ?>
        <style>
            #titlediv, #edit-slug-box, .page-title-action { display: none !important; }
            #poststuff { padding-top: 0; }
            #post-body-content { margin-bottom: 20px; }
        </style>
        <script>
            jQuery(document).ready(function($) {
                $('.wrap h1').first().text('Office Photo Gallery Manager');
            });
        </script>
        <?php
    }
});

// 6. Remove editor support
add_action('init', function() {
    remove_post_type_support('fools_gallery', 'editor');
}, 30);

// =============================================================================
// 7. EMPLOYEE PHOTO SUBMISSION
//    Any logged-in employee can submit a photo of the day. Submissions land
//    detached (post_parent = 0) with a pending flag — they never enter the
//    live "Office Photo" random draw (which only ever queries children of
//    ivy_master_gallery_id) until someone with photo-management rights
//    approves them below.
// =============================================================================

add_action('wp_ajax_ivy_photo_submit', 'ivy_photo_submit_handler');
function ivy_photo_submit_handler() {
    check_ajax_referer('ivy_photo_submit', 'nonce');
    if (!is_user_logged_in()) wp_send_json_error('Please log in to submit a photo.');
    if (empty($_FILES['photo']) || empty($_FILES['photo']['name'])) wp_send_json_error('Please choose a photo.');

    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    if (!in_array($_FILES['photo']['type'], $allowed_types)) {
        wp_send_json_error('That file doesn\'t look like an image. JPG, PNG, GIF, or WEBP only.');
    }

    require_once ABSPATH . 'wp-admin/includes/image.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';

    $attachment_id = media_handle_upload('photo', 0);
    if (is_wp_error($attachment_id)) {
        wp_send_json_error($attachment_id->get_error_message());
    }

    $caption = sanitize_text_field($_POST['caption'] ?? '');
    $user    = wp_get_current_user();

    if ($caption) update_post_meta($attachment_id, '_ivy_gallery_caption', $caption);
    update_post_meta($attachment_id, '_ivy_gallery_pending', 1);
    update_post_meta($attachment_id, '_ivy_gallery_submitted_by', $user->ID);
    update_post_meta($attachment_id, '_ivy_gallery_submitted_at', current_time('mysql'));

    wp_send_json_success(['message' => 'Thanks! Your photo has been submitted and is waiting for approval.']);
}

// 8. Admin: Pending Photo Submissions
// Moved from Office to the Ivy Fools hub, 2026-09-22 — this moderates
// submissions to the Office Photo Gallery (features/fools/admin/menus.php),
// which already lives there, so it now sits right next to it as a card.
// Parent 'ivy-fools-settings' (not a real top-level menu — it's the Ivy
// Fools hub's own slug) is the same hidden-submenu technique already used
// for that hub's other cards (Directory Settings, Events Configuration,
// etc.) — no separate sidebar row, reachable only via the hub's cards.
add_action('admin_menu', function() {
    add_submenu_page(
        'ivy-fools-settings',
        'Pending Photo Submissions',
        'Pending Photos',
        IVY_FOOLS_PHOTO_CAP,
        'ivy-pending-photos',
        'ivy_render_pending_photos_page'
    );
}, 21);

function ivy_render_pending_photos_page() {
    if (!current_user_can(IVY_FOOLS_PHOTO_CAP)) wp_die('Insufficient permissions.');

    $pending = get_posts([
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'post_mime_type' => 'image',
        'posts_per_page' => -1,
        'post_parent'    => 0,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'meta_key'       => '_ivy_gallery_pending',
        'meta_value'     => 1,
    ]);

    $nonce = wp_create_nonce('ivy_pending_photos_nonce');

    echo '<div class="wrap"><h1>Pending Photo Submissions</h1>';
    echo '<p style="color:#555;max-width:700px;">Employee-submitted photos land here first. Approve to add a photo to the Office Photo rotation, or reject to discard it.</p>';

    if (empty($pending)) {
        echo '<p style="color:#2e7d32;font-weight:600;">Nothing waiting for review.</p></div>';
        return;
    }

    echo '<div id="ivy-pp-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:18px;margin-top:20px;">';
    foreach ($pending as $img) {
        $thumb     = wp_get_attachment_image_url($img->ID, 'medium');
        $caption   = get_post_meta($img->ID, '_ivy_gallery_caption', true);
        $sub_id    = (int) get_post_meta($img->ID, '_ivy_gallery_submitted_by', true);
        $sub_user  = $sub_id ? get_userdata($sub_id) : null;
        $sub_at    = get_post_meta($img->ID, '_ivy_gallery_submitted_at', true);

        echo '<div class="ivy-pp-item" id="ivy-pp-' . (int) $img->ID . '" style="background:#fff;border:1px solid #ddd;border-radius:8px;overflow:hidden;">';
        echo '<img src="' . esc_url($thumb) . '" style="width:100%;height:160px;object-fit:cover;display:block;">';
        echo '<div style="padding:12px;">';
        if ($caption) echo '<p style="margin:0 0 8px;font-weight:600;">' . esc_html($caption) . '</p>';
        echo '<p style="margin:0 0 10px;font-size:12px;color:#888;">';
        echo 'Submitted by ' . ($sub_user ? esc_html($sub_user->display_name) : 'Unknown');
        if ($sub_at) echo ' · ' . esc_html(date('M j, Y g:ia', strtotime($sub_at)));
        echo '</p>';
        echo '<div style="display:flex;gap:8px;">';
        echo '<button type="button" class="button button-primary ivy-pp-approve" data-id="' . (int) $img->ID . '">Approve</button>';
        echo '<button type="button" class="button ivy-pp-reject" data-id="' . (int) $img->ID . '">Reject</button>';
        echo '</div></div></div>';
    }
    echo '</div></div>';
    ?>
    <script>
    (function() {
        var ajaxUrl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
        var nonce   = '<?php echo esc_js($nonce); ?>';

        function act(id, action, btn) {
            btn.disabled = true;
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', nonce);
            fd.append('attachment_id', id);
            fetch(ajaxUrl, { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success) {
                        var el = document.getElementById('ivy-pp-' + id);
                        if (el) el.remove();
                    } else {
                        alert(resp.data || 'Something went wrong.');
                        btn.disabled = false;
                    }
                })
                .catch(function() { alert('Network error.'); btn.disabled = false; });
        }

        document.querySelectorAll('.ivy-pp-approve').forEach(function(b) {
            b.addEventListener('click', function() { act(this.dataset.id, 'ivy_pending_photo_approve', this); });
        });
        document.querySelectorAll('.ivy-pp-reject').forEach(function(b) {
            b.addEventListener('click', function() {
                if (!confirm('Discard this submission?')) return;
                act(this.dataset.id, 'ivy_pending_photo_reject', this);
            });
        });
    })();
    </script>
    <?php
}

add_action('wp_ajax_ivy_pending_photo_approve', function() {
    check_ajax_referer('ivy_pending_photos_nonce', 'nonce');
    if (!current_user_can(IVY_FOOLS_PHOTO_CAP)) wp_send_json_error('Permission denied.');

    $id = absint($_POST['attachment_id'] ?? 0);
    if (!$id || get_post_type($id) !== 'attachment') wp_send_json_error('Invalid photo.');

    $master_id = get_option('ivy_master_gallery_id');
    if (!$master_id) wp_send_json_error('No Office Photo gallery is set up yet.');

    wp_update_post(['ID' => $id, 'post_parent' => $master_id]);
    delete_post_meta($id, '_ivy_gallery_pending');

    wp_send_json_success();
});

add_action('wp_ajax_ivy_pending_photo_reject', function() {
    check_ajax_referer('ivy_pending_photos_nonce', 'nonce');
    if (!current_user_can(IVY_FOOLS_PHOTO_CAP)) wp_send_json_error('Permission denied.');

    $id = absint($_POST['attachment_id'] ?? 0);
    if (!$id || get_post_type($id) !== 'attachment') wp_send_json_error('Invalid photo.');
    if (!get_post_meta($id, '_ivy_gallery_pending', true)) wp_send_json_error('Invalid photo.');

    wp_delete_attachment($id, true);

    wp_send_json_success();
});
