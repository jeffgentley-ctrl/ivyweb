<?php
/**
 * Plugin Name: Ivy Fools Photo Gallery
 * Description: Photo gallery for the Fools intranet. Upload, manage folders, and browse photos via [ivy_fools_photo_gallery].
 * Version: 2.0
 * Author: IvyWeb
 */

if (!defined('ABSPATH')) exit;

// =============================================================================
// 1. CONSTANTS
// =============================================================================

define('IVY_FOOLS_PHOTO_BASE', 'G:\\Fools Photos\\');
define('IVY_FOOLS_PHOTO_CAP', 'upload_fools_photos');

// =============================================================================
// 2. CAPABILITIES
// =============================================================================

function ivy_fools_photo_grant_caps() {
    foreach (['fools', 'administrator', 'employee_engagement', 'engagement_admin'] as $role_name) {
        $role = get_role($role_name);
        if ($role) $role->add_cap(IVY_FOOLS_PHOTO_CAP);
    }
}
register_activation_hook(__FILE__, 'ivy_fools_photo_grant_caps');
add_action('admin_init', 'ivy_fools_photo_grant_caps');

// =============================================================================
// 3. HELPERS
// =============================================================================

function ivy_fools_photo_url($folder, $file) {
    return add_query_arg([
        'ivy_fools_photo' => '1',
        'folder'          => rawurlencode($folder),
        'file'            => rawurlencode($file),
    ], home_url('/'));
}

function ivy_fools_photo_meta($folder, $file) {
    $json_path = IVY_FOOLS_PHOTO_BASE . $folder . '\\' . pathinfo($file, PATHINFO_FILENAME) . '.json';
    if (!file_exists($json_path)) return [];
    $data = json_decode(file_get_contents($json_path), true);
    return is_array($data) ? $data : [];
}

function ivy_fools_get_folder_photos($folder) {
    $dir     = IVY_FOOLS_PHOTO_BASE . $folder . '\\';
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $photos  = [];
    if (!is_dir($dir)) return [];
    foreach (scandir($dir) as $file) {
        if ($file === '.' || $file === '..') continue;
        if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $allowed)) {
            $photos[] = $file;
        }
    }
    return $photos;
}

function ivy_fools_get_folders() {
    return (array) get_option('ivy_fools_photo_folders', []);
}

// =============================================================================
// 4. PHOTO SERVING ENDPOINT
//    Streams photos from G:\Fools through WordPress (off-webroot).
//    URL: /?ivy_fools_photo=1&folder=X&file=Y
// =============================================================================

add_action('init', function() {
    if (!isset($_GET['ivy_fools_photo'])) return;
    if (!is_user_logged_in()) { status_header(403); exit('Not authorized.'); }

    $folder = sanitize_text_field($_GET['folder'] ?? '');
    $file   = sanitize_file_name($_GET['file'] ?? '');
    if (!$folder || !$file) { status_header(400); exit('Bad request.'); }

    $approved = ivy_fools_get_folders();
    if (!in_array($folder, $approved)) { status_header(403); exit('Forbidden.'); }

    $path = IVY_FOOLS_PHOTO_BASE . $folder . '\\' . $file;
    if (!file_exists($path)) { status_header(404); exit('Not found.'); }

    $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!isset($mime_map[$ext])) { status_header(403); exit('Forbidden file type.'); }

    header('Content-Type: ' . $mime_map[$ext]);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    readfile($path);
    exit;
});

// =============================================================================
// 5. AJAX: Upload photos
// =============================================================================

add_action('wp_ajax_ivy_fools_upload', function() {
    check_ajax_referer('ivy_fools_nonce', 'nonce');
    if (!current_user_can(IVY_FOOLS_PHOTO_CAP)) wp_send_json_error('Permission denied.');

    $folder     = sanitize_text_field($_POST['folder'] ?? '');
    $batch_note = sanitize_textarea_field($_POST['batch_note'] ?? '');
    $captions   = $_POST['captions'] ?? [];

    if (!$folder) wp_send_json_error('Please select a folder.');

    $approved = ivy_fools_get_folders();
    if (!in_array($folder, $approved)) wp_send_json_error('Invalid folder.');

    $dest_dir = IVY_FOOLS_PHOTO_BASE . $folder . '\\';
    if (!is_dir($dest_dir) && !wp_mkdir_p($dest_dir)) {
        wp_send_json_error('Could not access destination folder. Check server permissions.');
    }

    if (empty($_FILES['photos']['name'][0])) wp_send_json_error('No files uploaded.');

    $uploader    = wp_get_current_user()->display_name;
    $uploaded_at = current_time('Y-m-d H:i:s');
    $saved = $errors = [];
    $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];

    for ($i = 0; $i < count($_FILES['photos']['name']); $i++) {
        if ($_FILES['photos']['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = $_FILES['photos']['name'][$i] . ' (upload error)'; continue; }
        if (!in_array($_FILES['photos']['type'][$i], $allowed_types)) { $errors[] = $_FILES['photos']['name'][$i] . ' (not an image)'; continue; }

        $ext      = strtolower(pathinfo($_FILES['photos']['name'][$i], PATHINFO_EXTENSION));
        $basename = sanitize_file_name(pathinfo($_FILES['photos']['name'][$i], PATHINFO_FILENAME));
        $filename = $basename . '.' . $ext;
        $dest     = $dest_dir . $filename;
        $counter  = 1;
        while (file_exists($dest)) { $filename = $basename . '-' . $counter . '.' . $ext; $dest = $dest_dir . $filename; $counter++; }

        if (!move_uploaded_file($_FILES['photos']['tmp_name'][$i], $dest)) { $errors[] = $_FILES['photos']['name'][$i] . ' (could not save)'; continue; }

        file_put_contents($dest_dir . pathinfo($filename, PATHINFO_FILENAME) . '.json', json_encode([
            'filename'    => $filename,
            'caption'     => sanitize_text_field($captions[$i] ?? ''),
            'batch_note'  => $batch_note,
            'folder'      => $folder,
            'uploaded_by' => $uploader,
            'uploaded_at' => $uploaded_at,
        ], JSON_PRETTY_PRINT));

        $saved[] = $filename;
    }

    if (empty($saved)) wp_send_json_error('No photos saved. ' . implode('; ', $errors));

    $msg = count($saved) . ' photo' . (count($saved) !== 1 ? 's' : '') . ' uploaded to <strong>' . esc_html($folder) . '</strong>.';
    if ($errors) $msg .= ' Some errors: ' . implode('; ', array_map('esc_html', $errors));
    wp_send_json_success(['message' => $msg]);
});

// =============================================================================
// 6. AJAX: Add folder
// =============================================================================

add_action('wp_ajax_ivy_fools_add_folder', function() {
    check_ajax_referer('ivy_fools_nonce', 'nonce');
    if (!current_user_can(IVY_FOOLS_PHOTO_CAP)) wp_send_json_error('Permission denied.');

    $name = sanitize_text_field($_POST['folder_name'] ?? '');
    if (!$name) wp_send_json_error('Please enter a folder name.');

    $name = trim(preg_replace('/[\\\\\/:\*\?"<>\|]/', '', $name));
    if (!$name) wp_send_json_error('Invalid folder name.');

    $folders = ivy_fools_get_folders();
    if (in_array($name, $folders)) wp_send_json_error('A folder with that name already exists.');

    $path = IVY_FOOLS_PHOTO_BASE . $name . '\\';
    if (!is_dir($path) && !wp_mkdir_p($path)) {
        wp_send_json_error('Could not create folder on disk. Check server permissions.');
    }

    $folders[] = $name;
    sort($folders);
    update_option('ivy_fools_photo_folders', $folders);

    wp_send_json_success(['folder' => $name, 'folders' => $folders]);
});

// =============================================================================
// 7. AJAX: Delete folder (only if empty)
// =============================================================================

add_action('wp_ajax_ivy_fools_delete_folder', function() {
    check_ajax_referer('ivy_fools_nonce', 'nonce');
    if (!current_user_can(IVY_FOOLS_PHOTO_CAP)) wp_send_json_error('Permission denied.');

    $name = sanitize_text_field($_POST['folder_name'] ?? '');
    if (!$name) wp_send_json_error('No folder specified.');

    $folders = ivy_fools_get_folders();
    if (!in_array($name, $folders)) wp_send_json_error('Folder not found in list.');

    $photos = ivy_fools_get_folder_photos($name);
    if (!empty($photos)) wp_send_json_error('This folder still has photos in it and cannot be deleted.');

    $folders = array_values(array_filter($folders, fn($f) => $f !== $name));
    update_option('ivy_fools_photo_folders', $folders);

    $path = IVY_FOOLS_PHOTO_BASE . $name . '\\';
    if (is_dir($path)) {
        foreach (scandir($path) as $f) {
            if ($f === '.' || $f === '..') continue;
            @unlink($path . $f);
        }
        @rmdir($path);
    }

    wp_send_json_success(['folders' => $folders]);
});

// =============================================================================
// 8. SHORTCODE: [ivy_fools_photo_gallery title="..."]
// =============================================================================

add_shortcode('ivy_fools_photo_gallery', function($atts) {
    if (is_admin()) return '';
    if (!is_user_logged_in()) return '<p style="color:#888;font-style:italic;">Please log in to view the photo gallery.</p>';

    $atts     = shortcode_atts(['title' => ''], $atts);
    $title    = sanitize_text_field($atts['title']);
    $folders  = ivy_fools_get_folders();
    $is_fools = current_user_can(IVY_FOOLS_PHOTO_CAP);

    $folder_data = [];
    $all_photos  = [];

    foreach ($folders as $folder) {
        $photos = ivy_fools_get_folder_photos($folder);
        $folder_data[] = [
            'name'   => $folder,
            'count'  => count($photos),
            'cover'  => !empty($photos) ? ivy_fools_photo_url($folder, $photos[0]) : '',
        ];
        foreach ($photos as $photo) {
            $meta = ivy_fools_photo_meta($folder, $photo);
            $all_photos[] = [
                'folder'  => $folder,
                'file'    => $photo,
                'url'     => ivy_fools_photo_url($folder, $photo),
                'caption' => $meta['caption'] ?? '',
                'batch'   => $meta['batch_note'] ?? '',
                'by'      => $meta['uploaded_by'] ?? '',
                'date'    => isset($meta['uploaded_at']) ? date('M j, Y', strtotime($meta['uploaded_at'])) : '',
            ];
        }
    }

    $nonce = wp_create_nonce('ivy_fools_nonce');
    ob_start();
    ?>
    <style>
    .ifpg-wrap { font-family: inherit; max-width: 1100px; margin: 0 auto; }
    .ifpg-title { font-size: 24px; font-weight: 700; color: #1d2327; margin-bottom: 18px; }

    /* Top bar */
    .ifpg-topbar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
    .ifpg-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
    .ifpg-tab { padding: 8px 18px; border-radius: 20px; border: 2px solid #e0e0e0; background: #fff; font-size: 13px; font-weight: 600; cursor: pointer; transition: all .15s; color: #555; }
    .ifpg-tab:hover { border-color: #0073aa; color: #0073aa; }
    .ifpg-tab.active { background: #0073aa; border-color: #0073aa; color: #fff; }
    .ifpg-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .ifpg-action-btn { padding: 8px 16px; border-radius: 20px; border: 2px solid #e0e0e0; background: #fff; font-size: 13px; font-weight: 600; cursor: pointer; transition: all .15s; color: #555; display: inline-flex; align-items: center; gap: 6px; }
    .ifpg-action-btn.upload-btn { border-color: #00a32a; color: #00a32a; }
    .ifpg-action-btn.upload-btn:hover { background: #00a32a; color: #fff; }
    .ifpg-action-btn.manage-btn { border-color: #0073aa; color: #0073aa; }
    .ifpg-action-btn.manage-btn:hover { background: #0073aa; color: #fff; }

    /* Views */
    .ifpg-view { display: none; }
    .ifpg-view.active { display: block; }

    /* Folder grid */
    .ifpg-folder-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 18px; }
    .ifpg-folder-card { border-radius: 10px; overflow: hidden; cursor: pointer; box-shadow: 0 2px 8px rgba(0,0,0,.08); transition: transform .15s, box-shadow .15s; background: #fff; }
    .ifpg-folder-card:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,.14); }
    .ifpg-folder-cover { width: 100%; height: 160px; object-fit: cover; display: block; }
    .ifpg-folder-empty-cover { width: 100%; height: 160px; background: #f0f0f0; display: flex; align-items: center; justify-content: center; font-size: 36px; }
    .ifpg-folder-info { padding: 12px 14px; border-top: 1px solid #f0f0f0; }
    .ifpg-folder-name { font-size: 14px; font-weight: 700; color: #1d2327; margin-bottom: 2px; }
    .ifpg-folder-count { font-size: 12px; color: #999; }

    /* Photo grid */
    .ifpg-photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
    .ifpg-photo-item { border-radius: 8px; overflow: hidden; cursor: pointer; position: relative; box-shadow: 0 1px 4px rgba(0,0,0,.08); transition: transform .15s, box-shadow .15s; aspect-ratio: 1; }
    .ifpg-photo-item:hover { transform: translateY(-2px); box-shadow: 0 4px 14px rgba(0,0,0,.15); }
    .ifpg-photo-item img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .ifpg-photo-overlay { position: absolute; bottom: 0; left: 0; right: 0; background: linear-gradient(transparent, rgba(0,0,0,.55)); padding: 20px 10px 8px; opacity: 0; transition: opacity .2s; }
    .ifpg-photo-item:hover .ifpg-photo-overlay { opacity: 1; }
    .ifpg-photo-caption-text { font-size: 11px; color: #fff; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    /* Back + titles */
    .ifpg-back { display: inline-flex; align-items: center; gap: 6px; margin-bottom: 16px; font-size: 13px; color: #0073aa; font-weight: 600; cursor: pointer; background: none; border: none; padding: 0; }
    .ifpg-back:hover { text-decoration: underline; }
    .ifpg-view-title { font-size: 20px; font-weight: 700; color: #1d2327; margin-bottom: 16px; }

    /* Pagination */
    .ifpg-pagination { display: flex; flex-direction: row !important; align-items: center; justify-content: center; gap: 10px; margin-top: 24px; flex-wrap: nowrap; }
    .ifpg-pg-btn { background: #fff; border: 2px solid #e0e0e0; border-radius: 8px; padding: 8px 18px; font-size: 20px; cursor: pointer; color: #555; transition: all .15s; line-height: 1; font-weight: 700; flex-shrink: 0; display: inline-block; }
    .ifpg-pg-btn:hover:not(:disabled) { border-color: #0073aa; color: #0073aa; }
    .ifpg-pg-btn:disabled { opacity: .3; cursor: not-allowed; }
    .ifpg-pg-dots { display: inline-flex; flex-direction: row; gap: 6px; align-items: center; }
    .ifpg-pg-dot { width: 8px; height: 8px; border-radius: 50%; background: #ddd; cursor: pointer; transition: background .15s; border: none; padding: 0; display: inline-block; flex-shrink: 0; }
    .ifpg-pg-dot.active { background: #0073aa; }

    /* Lightbox */
    .ifpg-lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.92); z-index: 99999; align-items: center; justify-content: center; flex-direction: column; }
    .ifpg-lightbox.open { display: flex; }
    .ifpg-lightbox-img { max-width: 90vw; max-height: 80vh; object-fit: contain; border-radius: 4px; display: block; }
    .ifpg-lightbox-info { margin-top: 14px; text-align: center; max-width: 600px; padding: 0 20px; }
    .ifpg-lightbox-caption { color: #fff; font-size: 15px; font-weight: 600; }
    .ifpg-lightbox-meta { color: #aaa; font-size: 12px; margin-top: 4px; }
    .ifpg-lightbox-close { position: fixed; top: 20px; right: 24px; background: none; border: none; color: #fff; font-size: 32px; cursor: pointer; line-height: 1; z-index: 100000; opacity: .7; }
    .ifpg-lightbox-close:hover { opacity: 1; }
    .ifpg-lightbox-nav { position: fixed; top: 50%; transform: translateY(-50%); background: rgba(255,255,255,.1); border: none; color: #fff; font-size: 28px; cursor: pointer; padding: 16px 14px; border-radius: 6px; line-height: 1; z-index: 100000; transition: background .15s; }
    .ifpg-lightbox-nav:hover { background: rgba(255,255,255,.2); }
    .ifpg-lb-prev { left: 16px; }
    .ifpg-lb-next { right: 16px; }
    .ifpg-lightbox-counter { position: fixed; top: 20px; left: 24px; color: #aaa; font-size: 13px; }

    /* Modal shared */
    .ifpg-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.6); z-index: 99998; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box; }
    .ifpg-modal-overlay.open { display: flex; }
    .ifpg-modal { background: #fff; border-radius: 12px; box-shadow: 0 8px 40px rgba(0,0,0,.25); width: 100%; max-width: 580px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; }
    .ifpg-modal-head { background: #1d2327; color: #fff; padding: 16px 22px; font-size: 16px; font-weight: 700; display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
    .ifpg-modal-close-btn { background: none; border: none; color: #fff; font-size: 22px; cursor: pointer; line-height: 1; opacity: .7; padding: 0; }
    .ifpg-modal-close-btn:hover { opacity: 1; }
    .ifpg-modal-body { padding: 22px; overflow-y: auto; flex: 1; }
    .ifpg-modal-footer { padding: 14px 22px; border-top: 1px solid #f0f0f0; display: flex; align-items: center; gap: 12px; flex-shrink: 0; flex-wrap: wrap; }

    /* Upload form */
    .ifpg-field { margin-bottom: 16px; }
    .ifpg-label { display: block; font-size: 13px; font-weight: 600; color: #444; margin-bottom: 5px; }
    .ifpg-label span { font-weight: 400; color: #999; margin-left: 4px; }
    .ifpg-select, .ifpg-textarea { width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; box-sizing: border-box; font-family: inherit; }
    .ifpg-select:focus, .ifpg-textarea:focus { outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,.15); }
    .ifpg-dropzone { border: 2px dashed #c0c8d0; border-radius: 8px; padding: 28px 20px; text-align: center; cursor: pointer; transition: border-color .2s, background .2s; background: #fafbfc; }
    .ifpg-dropzone:hover, .ifpg-dropzone.drag-over { border-color: #0073aa; background: #f0f6ff; }
    .ifpg-dropzone-icon { font-size: 30px; margin-bottom: 6px; }
    .ifpg-dropzone-text { font-size: 14px; color: #555; }
    .ifpg-dropzone-sub  { font-size: 12px; color: #aaa; margin-top: 3px; }
    .ifpg-preview-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; margin-top: 12px; }
    .ifpg-preview-item { border: 1px solid #e0e0e0; border-radius: 6px; overflow: hidden; background: #fff; }
    .ifpg-preview-img  { width: 100%; height: 90px; object-fit: cover; display: block; }
    .ifpg-preview-body { padding: 5px; }
    .ifpg-preview-name { font-size: 10px; color: #888; margin-bottom: 3px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ifpg-caption-input { width: 100%; padding: 3px 5px; border: 1px solid #ddd; border-radius: 3px; font-size: 11px; box-sizing: border-box; }
    .ifpg-remove-photo-btn { display: block; width: 100%; margin-top: 3px; padding: 3px; background: none; border: 1px solid #ddd; border-radius: 3px; font-size: 10px; color: #d63638; cursor: pointer; }
    .ifpg-remove-photo-btn:hover { background: #fff0f0; }
    .ifpg-submit-btn { background: #00a32a; color: #fff; border: none; border-radius: 6px; padding: 10px 22px; font-size: 14px; font-weight: 600; cursor: pointer; }
    .ifpg-submit-btn:hover { background: #008a22; }
    .ifpg-submit-btn:disabled { background: #aaa; cursor: not-allowed; }
    .ifpg-status-msg { font-size: 13px; }
    .ifpg-status-msg.ok  { color: #00a32a; }
    .ifpg-status-msg.err { color: #d63638; }
    .ifpg-progress-wrap { width: 100%; background: #f0f0f0; border-radius: 20px; height: 5px; margin-top: 8px; overflow: hidden; display: none; }
    .ifpg-progress-bar  { height: 100%; background: #00a32a; border-radius: 20px; transition: width .3s; width: 0%; }

    /* Manage folders */
    .ifpg-folder-list { list-style: none; margin: 0 0 18px; padding: 0; }
    .ifpg-folder-list li { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border: 1px solid #e8e8e8; border-radius: 6px; margin-bottom: 6px; background: #fafafa; }
    .ifpg-fl-name  { font-size: 14px; font-weight: 600; color: #1d2327; flex: 1; }
    .ifpg-fl-count { font-size: 12px; color: #999; flex-shrink: 0; }
    .ifpg-fl-del { background: none; border: 1px solid #ddd; border-radius: 4px; color: #d63638; font-size: 12px; padding: 4px 10px; cursor: pointer; flex-shrink: 0; transition: all .15s; }
    .ifpg-fl-del:hover:not(:disabled) { background: #d63638; color: #fff; border-color: #d63638; }
    .ifpg-fl-del:disabled { opacity: .3; cursor: not-allowed; }
    .ifpg-add-row { display: flex; gap: 8px; align-items: center; }
    .ifpg-add-input { flex: 1; padding: 9px 12px; border: 1px solid #ddd; border-radius: 6px; font-size: 14px; font-family: inherit; }
    .ifpg-add-input:focus { outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,.15); }
    .ifpg-add-btn { background: #0073aa; color: #fff; border: none; border-radius: 6px; padding: 9px 16px; font-size: 14px; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .ifpg-add-btn:hover { background: #005d8c; }

    @media (max-width: 600px) {
        .ifpg-folder-grid { grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); }
        .ifpg-photo-grid  { grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); }
        .ifpg-topbar { flex-direction: column; align-items: flex-start; }
    }
    </style>

    <div class="ifpg-wrap">

        <?php if ($title): ?>
        <div class="ifpg-title"><?php echo esc_html($title); ?></div>
        <?php endif; ?>

        <div class="ifpg-topbar">
            <div class="ifpg-tabs">
                <button class="ifpg-tab active" onclick="ifpgShowView('folders')">📁 Albums</button>
                <button class="ifpg-tab" onclick="ifpgShowView('all')">🖼 All Photos</button>
            </div>
            <?php if ($is_fools): ?>
            <div class="ifpg-actions">
                <button class="ifpg-action-btn upload-btn" onclick="ifpgOpenModal('upload')">📷 Upload Photos</button>
                <button class="ifpg-action-btn manage-btn" onclick="ifpgOpenModal('manage')">📂 Manage Folders</button>
            </div>
            <?php endif; ?>
        </div>

        <!-- Albums -->
        <div class="ifpg-view active" id="ifpg-view-folders">
            <?php $has_photos = array_filter($folder_data, fn($f) => $f['count'] > 0); ?>
            <?php if (empty($has_photos)): ?>
                <p style="color:#aaa;font-style:italic;">No albums yet.<?php echo $is_fools ? ' Use <strong>Manage Folders</strong> to create one, then upload photos.' : ''; ?></p>
            <?php else: ?>
            <div class="ifpg-folder-grid">
                <?php foreach ($folder_data as $fd): if ($fd['count'] === 0) continue; ?>
                <div class="ifpg-folder-card" onclick="ifpgOpenFolder(<?php echo esc_js(json_encode($fd['name'])); ?>)">
                    <?php if ($fd['cover']): ?>
                        <img class="ifpg-folder-cover" src="<?php echo esc_url($fd['cover']); ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <div class="ifpg-folder-empty-cover">📁</div>
                    <?php endif; ?>
                    <div class="ifpg-folder-info">
                        <div class="ifpg-folder-name"><?php echo esc_html($fd['name']); ?></div>
                        <div class="ifpg-folder-count"><?php echo $fd['count']; ?> photo<?php echo $fd['count'] !== 1 ? 's' : ''; ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Single folder -->
        <div class="ifpg-view" id="ifpg-view-folder-single">
            <button class="ifpg-back" onclick="ifpgShowView('folders')">← Back to Albums</button>
            <div class="ifpg-view-title" id="ifpg-folder-title"></div>
            <div class="ifpg-photo-grid" id="ifpg-folder-photos"></div>
        </div>

        <!-- All photos -->
        <div class="ifpg-view" id="ifpg-view-all">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:16px;">
                <div class="ifpg-view-title" style="margin-bottom:0;">All Photos</div>
                <div id="ifpg-page-info" style="font-size:13px;color:#999;"></div>
            </div>
            <div class="ifpg-photo-grid" id="ifpg-all-grid"></div>
            <div id="ifpg-pagination"></div>
        </div>

    </div>

    <!-- Lightbox -->
    <div class="ifpg-lightbox ifpg-lightbox-modal-overlay" id="ifpg-lightbox" onclick="ifpgLightboxBgClick(event)">
        <span class="ifpg-lightbox-counter" id="ifpg-lb-counter"></span>
        <button class="ifpg-lightbox-close" onclick="ifpgCloseLightbox()">✕</button>
        <button class="ifpg-lightbox-nav ifpg-lb-prev" onclick="ifpgLightboxNav(-1)">‹</button>
        <button class="ifpg-lightbox-nav ifpg-lb-next" onclick="ifpgLightboxNav(1)">›</button>
        <img class="ifpg-lightbox-img" id="ifpg-lb-img" src="" alt="">
        <div class="ifpg-lightbox-info">
            <div class="ifpg-lightbox-caption" id="ifpg-lb-caption"></div>
            <div class="ifpg-lightbox-meta" id="ifpg-lb-meta"></div>
        </div>
    </div>

    <?php if ($is_fools): ?>

    <!-- Upload modal -->
    <div class="ifpg-modal-overlay" id="ifpg-modal-upload" onclick="ifpgModalBgClick(event,'upload')">
        <div class="ifpg-modal">
            <div class="ifpg-modal-head">
                <span>📷 Upload Photos</span>
                <button class="ifpg-modal-close-btn" onclick="ifpgCloseModal('upload')">✕</button>
            </div>
            <div class="ifpg-modal-body">
                <div class="ifpg-field">
                    <label class="ifpg-label" for="ifpg-upload-folder">Album <span>*</span></label>
                    <select id="ifpg-upload-folder" class="ifpg-select">
                        <option value="">— Select an album —</option>
                        <?php foreach ($folders as $f): ?>
                        <option value="<?php echo esc_attr($f); ?>"><?php echo esc_html($f); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ifpg-field">
                    <label class="ifpg-label" for="ifpg-batch-note">Batch Note <span>(optional — describes this group)</span></label>
                    <textarea id="ifpg-batch-note" class="ifpg-textarea" rows="2" placeholder="e.g. Holiday party photos, Dec 2025"></textarea>
                </div>
                <div class="ifpg-field">
                    <label class="ifpg-label">Photos <span>* JPG, PNG, GIF, WEBP</span></label>
                    <div class="ifpg-dropzone" id="ifpg-dropzone">
                        <div class="ifpg-dropzone-icon">📷</div>
                        <div class="ifpg-dropzone-text">Click to choose photos or drag and drop</div>
                        <div class="ifpg-dropzone-sub">Multiple files supported</div>
                    </div>
                    <input type="file" id="ifpg-file-input" style="display:none;" accept="image/*" multiple>
                </div>
                <div class="ifpg-preview-grid" id="ifpg-preview-grid"></div>
                <div class="ifpg-progress-wrap" id="ifpg-progress-wrap">
                    <div class="ifpg-progress-bar" id="ifpg-progress-bar"></div>
                </div>
            </div>
            <div class="ifpg-modal-footer">
                <button class="ifpg-submit-btn" id="ifpg-submit-btn" disabled>Upload Photos</button>
                <span class="ifpg-status-msg" id="ifpg-upload-status"></span>
            </div>
        </div>
    </div>

    <!-- Manage folders modal -->
    <div class="ifpg-modal-overlay" id="ifpg-modal-manage" onclick="ifpgModalBgClick(event,'manage')">
        <div class="ifpg-modal">
            <div class="ifpg-modal-head">
                <span>📂 Manage Folders</span>
                <button class="ifpg-modal-close-btn" onclick="ifpgCloseModal('manage')">✕</button>
            </div>
            <div class="ifpg-modal-body">
                <?php if (empty($folder_data)): ?>
                    <p style="color:#aaa;font-style:italic;margin-bottom:18px;">No folders yet. Add one below.</p>
                <?php else: ?>
                <ul class="ifpg-folder-list" id="ifpg-folder-list">
                    <?php foreach ($folder_data as $fd):
                        $empty = $fd['count'] === 0;
                    ?>
                    <li id="ifpg-fl-<?php echo esc_attr(sanitize_html_class($fd['name'])); ?>">
                        <span class="ifpg-fl-name">📁 <?php echo esc_html($fd['name']); ?></span>
                        <span class="ifpg-fl-count"><?php echo $fd['count']; ?> photo<?php echo $fd['count'] !== 1 ? 's' : ''; ?></span>
                        <button class="ifpg-fl-del"
                            onclick="ifpgDeleteFolder(<?php echo esc_js(json_encode($fd['name'])); ?>,<?php echo (int)$fd['count']; ?>)"
                            <?php if (!$empty) echo 'disabled title="Remove all photos before deleting"'; ?>>
                            Delete
                        </button>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <hr style="margin-bottom:16px;border:none;border-top:1px solid #eee;">
                <p style="font-size:13px;font-weight:600;color:#444;margin-bottom:10px;">Add New Folder</p>
                <div class="ifpg-add-row">
                    <input type="text" id="ifpg-new-folder" class="ifpg-add-input" placeholder="Folder name…" maxlength="80">
                    <button class="ifpg-add-btn" onclick="ifpgAddFolder()">Add Folder</button>
                </div>
                <div class="ifpg-status-msg" id="ifpg-manage-status" style="margin-top:10px;min-height:20px;"></div>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <script>
    (function() {
        var ifpgAllPhotos   = <?php echo json_encode($all_photos); ?>;
        var ifpgAjax        = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;
        var ifpgNonce       = <?php echo json_encode($nonce); ?>;
        var ifpgCurrentSet  = [];
        var ifpgCurrentIdx  = 0;
        var IFPG_PER_PAGE   = 12;
        var uploadFiles     = [];

        // ── Views ────────────────────────────────────────────────────────────

        window.ifpgShowView = function(view) {
            document.querySelectorAll('.ifpg-view').forEach(function(el) { el.classList.remove('active'); });
            document.querySelectorAll('.ifpg-tab').forEach(function(el) { el.classList.remove('active'); });
            if (view === 'folders') {
                document.getElementById('ifpg-view-folders').classList.add('active');
                document.querySelectorAll('.ifpg-tab')[0].classList.add('active');
            } else if (view === 'all') {
                document.getElementById('ifpg-view-all').classList.add('active');
                document.querySelectorAll('.ifpg-tab')[1].classList.add('active');
                ifpgRenderPage(0);
            } else if (view === 'folder-single') {
                document.getElementById('ifpg-view-folder-single').classList.add('active');
            }
        };

        window.ifpgOpenFolder = function(name) {
            var photos = ifpgAllPhotos.filter(function(p) { return p.folder === name; });
            document.getElementById('ifpg-folder-title').textContent = name;
            var grid = document.getElementById('ifpg-folder-photos');
            grid.innerHTML = '';
            if (!photos.length) {
                grid.innerHTML = '<p style="color:#aaa;font-style:italic;">No photos in this album yet.</p>';
            } else {
                photos.forEach(function(p, i) {
                    var div = document.createElement('div');
                    div.className = 'ifpg-photo-item';
                    div.title = p.caption || p.file;
                    div.onclick = (function(idx) { return function() { ifpgOpenLightbox(idx, photos); }; })(i);
                    div.innerHTML = '<img src="' + p.url + '" alt="' + esc(p.caption) + '" loading="lazy">' +
                        (p.caption ? '<div class="ifpg-photo-overlay"><div class="ifpg-photo-caption-text">' + esc(p.caption) + '</div></div>' : '');
                    grid.appendChild(div);
                });
            }
            ifpgShowView('folder-single');
        };

        // ── Pagination ───────────────────────────────────────────────────────

        function ifpgRenderPage(page) {
            var total = ifpgAllPhotos.length;
            var pages = Math.ceil(total / IFPG_PER_PAGE);
            var start = page * IFPG_PER_PAGE;
            var end   = Math.min(start + IFPG_PER_PAGE, total);
            var slice = ifpgAllPhotos.slice(start, end);

            var info = document.getElementById('ifpg-page-info');
            if (info) info.textContent = total > 0 ? 'Showing ' + (start+1) + '–' + end + ' of ' + total : '';

            var grid = document.getElementById('ifpg-all-grid');
            grid.innerHTML = '';
            if (!total) { grid.innerHTML = '<p style="color:#aaa;font-style:italic;">No photos yet.</p>'; }
            slice.forEach(function(p, i) {
                var gi = start + i;
                var div = document.createElement('div');
                div.className = 'ifpg-photo-item';
                div.title = p.caption || p.file;
                div.onclick = (function(idx) { return function() { ifpgOpenLightbox(idx, ifpgAllPhotos); }; })(gi);
                div.innerHTML = '<img src="' + p.url + '" alt="' + esc(p.caption) + '" loading="lazy">' +
                    (p.caption ? '<div class="ifpg-photo-overlay"><div class="ifpg-photo-caption-text">' + esc(p.caption) + '</div></div>' : '');
                grid.appendChild(div);
            });

            var pag = document.getElementById('ifpg-pagination');
            pag.innerHTML = '';
            if (pages <= 1) return;

            var prev = btn('←', page === 0, function() { ifpgRenderPage(page-1); });
            var dots = document.createElement('div');
            dots.className = 'ifpg-pg-dots';
            for (var d = 0; d < pages; d++) {
                var dot = document.createElement('button');
                dot.className = 'ifpg-pg-dot' + (d === page ? ' active' : '');
                dot.title = 'Page ' + (d+1);
                dot.onclick = (function(dp) { return function() { ifpgRenderPage(dp); }; })(d);
                dots.appendChild(dot);
            }
            var next = btn('→', page >= pages-1, function() { ifpgRenderPage(page+1); });
            pag.appendChild(prev);
            pag.appendChild(dots);
            pag.appendChild(next);
        }

        function btn(label, disabled, fn) {
            var b = document.createElement('button');
            b.className = 'ifpg-pg-btn';
            b.textContent = label;
            b.disabled = disabled;
            b.onclick = fn;
            return b;
        }

        // ── Lightbox ─────────────────────────────────────────────────────────

        function ifpgOpenLightbox(idx, set) {
            ifpgCurrentSet = set;
            ifpgCurrentIdx = idx;
            renderLB();
            document.getElementById('ifpg-lightbox').classList.add('open');
            document.body.style.overflow = 'hidden';
        }

        function renderLB() {
            var p = ifpgCurrentSet[ifpgCurrentIdx];
            if (!p) return;
            document.getElementById('ifpg-lb-img').src = p.url;
            document.getElementById('ifpg-lb-caption').textContent = p.caption || '';
            var meta = [];
            if (p.batch)  meta.push(p.batch);
            if (p.folder) meta.push('📁 ' + p.folder);
            if (p.by)     meta.push('↑ ' + p.by);
            if (p.date)   meta.push(p.date);
            document.getElementById('ifpg-lb-meta').textContent = meta.join('  ·  ');
            document.getElementById('ifpg-lb-counter').textContent = (ifpgCurrentIdx+1) + ' / ' + ifpgCurrentSet.length;
        }

        window.ifpgLightboxNav = function(dir) {
            ifpgCurrentIdx = (ifpgCurrentIdx + dir + ifpgCurrentSet.length) % ifpgCurrentSet.length;
            renderLB();
        };

        window.ifpgLightboxBgClick = function(e) {
            if (e.target === document.getElementById('ifpg-lightbox')) ifpgCloseLightbox();
        };

        window.ifpgCloseLightbox = function() {
            document.getElementById('ifpg-lightbox').classList.remove('open');
            document.body.style.overflow = '';
        };

        document.addEventListener('keydown', function(e) {
            if (!document.getElementById('ifpg-lightbox').classList.contains('open')) return;
            if (e.key === 'ArrowRight') ifpgLightboxNav(1);
            if (e.key === 'ArrowLeft')  ifpgLightboxNav(-1);
            if (e.key === 'Escape')     ifpgCloseLightbox();
        });

        // ── Modals ────────────────────────────────────────────────────────────

        window.ifpgOpenModal = function(which) {
            document.getElementById('ifpg-modal-' + which).classList.add('open');
            document.body.style.overflow = 'hidden';
        };

        window.ifpgCloseModal = function(which) {
            document.getElementById('ifpg-modal-' + which).classList.remove('open');
            document.body.style.overflow = '';
        };

        window.ifpgModalBgClick = function(e, which) {
            if (e.target === document.getElementById('ifpg-modal-' + which)) ifpgCloseModal(which);
        };

        // ── Upload ────────────────────────────────────────────────────────────

        var dropzone  = document.getElementById('ifpg-dropzone');
        var fileInput = document.getElementById('ifpg-file-input');

        if (dropzone) {
            dropzone.addEventListener('click', function() { fileInput.click(); });
            dropzone.addEventListener('dragover', function(e) { e.preventDefault(); dropzone.classList.add('drag-over'); });
            dropzone.addEventListener('dragleave', function() { dropzone.classList.remove('drag-over'); });
            dropzone.addEventListener('drop', function(e) {
                e.preventDefault(); dropzone.classList.remove('drag-over');
                addFiles(e.dataTransfer.files);
            });
            fileInput.addEventListener('change', function() { addFiles(this.files); this.value = ''; });
        }

        function addFiles(list) {
            for (var i = 0; i < list.length; i++) {
                if (!list[i].type.match(/^image\//)) continue;
                uploadFiles.push(list[i]);
                renderPreview(list[i], uploadFiles.length - 1);
            }
            syncSubmit();
        }

        function renderPreview(file, idx) {
            var r = new FileReader();
            r.onload = function(e) {
                var item = document.createElement('div');
                item.className = 'ifpg-preview-item';
                item.innerHTML =
                    '<img class="ifpg-preview-img" src="' + e.target.result + '">' +
                    '<div class="ifpg-preview-body">' +
                        '<div class="ifpg-preview-name" title="' + esc(file.name) + '">' + esc(file.name) + '</div>' +
                        '<input type="text" class="ifpg-caption-input" placeholder="Caption…" data-index="' + idx + '">' +
                        '<button type="button" class="ifpg-remove-photo-btn" data-index="' + idx + '">Remove</button>' +
                    '</div>';
                document.getElementById('ifpg-preview-grid').appendChild(item);
                item.querySelector('.ifpg-remove-photo-btn').addEventListener('click', function() {
                    uploadFiles[parseInt(this.dataset.index)] = null;
                    item.remove();
                    syncSubmit();
                });
            };
            r.readAsDataURL(file);
        }

        function syncSubmit() {
            var btn = document.getElementById('ifpg-submit-btn');
            if (btn) btn.disabled = !uploadFiles.some(function(f) { return f !== null; });
        }

        var submitBtn = document.getElementById('ifpg-submit-btn');
        if (submitBtn) {
            submitBtn.addEventListener('click', function() {
                var folder = document.getElementById('ifpg-upload-folder').value;
                if (!folder) { setStatus('ifpg-upload-status', 'Please select an album.', 'err'); return; }
                if (!uploadFiles.some(function(f) { return f; })) { setStatus('ifpg-upload-status', 'Please add at least one photo.', 'err'); return; }

                var fd = new FormData();
                fd.append('action', 'ivy_fools_upload');
                fd.append('nonce', ifpgNonce);
                fd.append('folder', folder);
                fd.append('batch_note', document.getElementById('ifpg-batch-note').value);
                uploadFiles.forEach(function(f, i) {
                    if (!f) return;
                    fd.append('photos[]', f, f.name);
                    var cap = document.querySelector('.ifpg-caption-input[data-index="' + i + '"]');
                    fd.append('captions[]', cap ? cap.value : '');
                });

                submitBtn.disabled = true;
                setStatus('ifpg-upload-status', 'Uploading…', '');
                var pw = document.getElementById('ifpg-progress-wrap');
                var pb = document.getElementById('ifpg-progress-bar');
                pw.style.display = 'block'; pb.style.width = '0%';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', ifpgAjax);
                xhr.upload.addEventListener('progress', function(e) {
                    if (e.lengthComputable) pb.style.width = Math.round(e.loaded/e.total*100) + '%';
                });
                xhr.onload = function() {
                    pb.style.width = '100%';
                    try {
                        var resp = JSON.parse(xhr.responseText);
                        if (resp.success) {
                            setStatus('ifpg-upload-status', resp.data.message, 'ok');
                            uploadFiles = [];
                            document.getElementById('ifpg-preview-grid').innerHTML = '';
                            document.getElementById('ifpg-upload-folder').value = '';
                            document.getElementById('ifpg-batch-note').value = '';
                            syncSubmit();
                            setTimeout(function() { pw.style.display = 'none'; pb.style.width = '0%'; }, 2000);
                        } else {
                            setStatus('ifpg-upload-status', resp.data || 'Upload failed.', 'err');
                            submitBtn.disabled = false;
                        }
                    } catch(ex) { setStatus('ifpg-upload-status', 'Unexpected error.', 'err'); submitBtn.disabled = false; }
                };
                xhr.onerror = function() { setStatus('ifpg-upload-status', 'Network error.', 'err'); submitBtn.disabled = false; };
                xhr.send(fd);
            });
        }

        // ── Manage Folders ────────────────────────────────────────────────────

        window.ifpgAddFolder = function() {
            var name = (document.getElementById('ifpg-new-folder').value || '').trim();
            if (!name) { setStatus('ifpg-manage-status', 'Please enter a folder name.', 'err'); return; }

            var fd = new FormData();
            fd.append('action', 'ivy_fools_add_folder');
            fd.append('nonce', ifpgNonce);
            fd.append('folder_name', name);

            fetch(ifpgAjax, { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success) {
                        setStatus('ifpg-manage-status', '✓ "' + esc(resp.data.folder) + '" created.', 'ok');
                        document.getElementById('ifpg-new-folder').value = '';

                        // Add to folder list in modal
                        var ul = document.getElementById('ifpg-folder-list');
                        if (!ul) {
                            ul = document.createElement('ul');
                            ul.className = 'ifpg-folder-list';
                            ul.id = 'ifpg-folder-list';
                            document.getElementById('ifpg-manage-status').before(ul);
                        }
                        var li = document.createElement('li');
                        var fn = resp.data.folder;
                        li.id = 'ifpg-fl-' + fn.replace(/\W/g, '_');
                        li.innerHTML =
                            '<span class="ifpg-fl-name">📁 ' + esc(fn) + '</span>' +
                            '<span class="ifpg-fl-count">0 photos</span>' +
                            '<button class="ifpg-fl-del" onclick="ifpgDeleteFolder(' + JSON.stringify(fn) + ',0)">Delete</button>';
                        ul.appendChild(li);

                        // Add to upload dropdown
                        var sel = document.getElementById('ifpg-upload-folder');
                        if (sel) {
                            var opt = document.createElement('option');
                            opt.value = fn; opt.textContent = fn;
                            sel.appendChild(opt);
                        }
                    } else {
                        setStatus('ifpg-manage-status', resp.data || 'Error.', 'err');
                    }
                })
                .catch(function() { setStatus('ifpg-manage-status', 'Network error.', 'err'); });
        };

        window.ifpgDeleteFolder = function(name, count) {
            if (count > 0) { setStatus('ifpg-manage-status', 'Remove all photos from "' + esc(name) + '" before deleting it.', 'err'); return; }
            if (!confirm('Delete the folder "' + name + '"? This cannot be undone.')) return;

            var fd = new FormData();
            fd.append('action', 'ivy_fools_delete_folder');
            fd.append('nonce', ifpgNonce);
            fd.append('folder_name', name);

            fetch(ifpgAjax, { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success) {
                        setStatus('ifpg-manage-status', '✓ Folder deleted.', 'ok');
                        var li = document.getElementById('ifpg-fl-' + name.replace(/\W/g, '_'));
                        if (li) li.remove();
                        var sel = document.getElementById('ifpg-upload-folder');
                        if (sel) {
                            for (var i = 0; i < sel.options.length; i++) {
                                if (sel.options[i].value === name) { sel.remove(i); break; }
                            }
                        }
                    } else {
                        setStatus('ifpg-manage-status', resp.data || 'Error.', 'err');
                    }
                })
                .catch(function() { setStatus('ifpg-manage-status', 'Network error.', 'err'); });
        };

        var nfi = document.getElementById('ifpg-new-folder');
        if (nfi) nfi.addEventListener('keydown', function(e) { if (e.key === 'Enter') ifpgAddFolder(); });

        // ── Utils ─────────────────────────────────────────────────────────────

        function setStatus(id, msg, type) {
            var el = document.getElementById(id);
            if (!el) return;
            el.innerHTML = msg;
            el.className = 'ifpg-status-msg' + (type ? ' ' + type : '');
        }

        function esc(str) {
            if (!str) return '';
            return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

    })();
    </script>

    <?php
    return ob_get_clean();
});