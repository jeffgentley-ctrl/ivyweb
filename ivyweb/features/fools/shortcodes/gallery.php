<?php
/**
 * Shortcodes: Office photo gallery — [ivy_fools_photo]
 */
if (!defined('ABSPATH')) exit;

// 1. Random Office Photo: [ivy_fools_photo]
add_shortcode('ivy_fools_photo', function () {
    $master_id = get_option('ivy_master_gallery_id');

    $output = '';
    if ($master_id) {
        $query = new WP_Query([
            'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image',
            'posts_per_page' => 1, 'orderby' => 'rand', 'post_parent' => $master_id
        ]);
        if ($query->have_posts()) {
            $img = wp_get_attachment_image_url($query->posts[0]->ID, 'large');
            $caption = get_post_meta($query->posts[0]->ID, '_ivy_gallery_caption', true);

            $output = '<div style="display: inline-block; background: #fff; padding: 15px 15px 60px 15px; box-shadow: 0 4px 8px rgba(0,0,0,0.15), 0 6px 20px rgba(0,0,0,0.1); transform: rotate(-1deg); margin: 30px auto; max-width: 500px;">';
            $output .= '<img src="'.esc_url($img).'" style="width: 100%; display: block; border: 1px solid #ddd;">';
            if ($caption) {
                $caption_length = strlen($caption);
                if ($caption_length < 20) {
                    $font_size = '1.8rem';
                } elseif ($caption_length < 40) {
                    $font_size = '1.5rem';
                } else {
                    $font_size = '1.2rem';
                }
                $output .= '<p style="margin: 15px 0 0 0; text-align: center; font-family: \'Permanent Marker\', \'Brush Script MT\', cursive; font-size: ' . $font_size . '; color: #333; line-height: 1.4;">' . esc_html($caption) . '</p>';
            }
            $output .= '</div>';
        }
        wp_reset_postdata();
    }

    if ($output) {
        $output = '<link href="https://fonts.googleapis.com/css2?family=Permanent+Marker&display=swap" rel="stylesheet">' . $output;
    }

    // Let any logged-in employee submit their own "photo of the day" —
    // submissions land in a pending queue (Office menu → Pending Photos)
    // and don't show here until someone approves them.
    if (is_user_logged_in()) {
        $output .= ivy_fools_photo_submit_widget();
    }

    return $output;
});

function ivy_fools_photo_submit_widget() {
    $nonce = wp_create_nonce('ivy_photo_submit');
    $ajax  = admin_url('admin-ajax.php');
    ob_start();
    ?>
    <div style="text-align:center;margin-top:14px;">
        <button type="button" id="ivyps-open-btn" style="background:none;border:1px solid #ccc;border-radius:20px;padding:7px 16px;font-size:0.82rem;font-weight:600;color:#555;cursor:pointer;">📷 Submit Your Own Photo</button>
    </div>

    <style>
        .ivyps-modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:99999; align-items:center; justify-content:center; }
        .ivyps-modal-overlay.open { display:flex; }
    </style>
    <div id="ivyps-modal" class="ivyps-modal-overlay">
        <div style="background:#fff;border-radius:12px;padding:26px 28px;width:100%;max-width:420px;position:relative;">
            <span id="ivyps-close" style="position:absolute;top:10px;right:15px;cursor:pointer;font-size:22px;color:#888;">&times;</span>
            <h3 style="margin-top:0;">Submit a Photo</h3>
            <p style="font-size:0.85rem;color:#777;margin-top:-8px;">Share a photo of the day — it'll be reviewed before it shows up here.</p>
            <form id="ivyps-form">
                <p><label style="font-size:0.85rem;font-weight:600;">Photo</label><br>
                    <input type="file" name="photo" id="ivyps-file" accept="image/*" required style="width:100%;">
                </p>
                <p><label style="font-size:0.85rem;font-weight:600;">Caption <span style="font-weight:400;color:#999;">(optional)</span></label><br>
                    <input type="text" name="caption" id="ivyps-caption" maxlength="120" style="width:100%;padding:7px;border:1px solid #ddd;border-radius:5px;">
                </p>
                <button type="submit" id="ivyps-submit-btn" style="background:#2c7be5;color:#fff;border:none;border-radius:20px;padding:9px 22px;font-weight:700;cursor:pointer;">Submit</button>
                <span id="ivyps-status" style="margin-left:10px;font-size:0.85rem;"></span>
            </form>
        </div>
    </div>

    <script>
    (function() {
        var openBtn  = document.getElementById('ivyps-open-btn');
        var closeBtn = document.getElementById('ivyps-close');
        var modal    = document.getElementById('ivyps-modal');
        var form     = document.getElementById('ivyps-form');
        if (!openBtn || !modal || !form) return;

        openBtn.addEventListener('click', function() { modal.classList.add('open'); });
        closeBtn.addEventListener('click', function() { modal.classList.remove('open'); });
        modal.addEventListener('click', function(e) { if (e.target === modal) modal.classList.remove('open'); });

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var btn    = document.getElementById('ivyps-submit-btn');
            var status = document.getElementById('ivyps-status');
            var fileEl = document.getElementById('ivyps-file');
            if (!fileEl.files.length) { status.textContent = 'Please choose a photo.'; status.style.color = '#c62828'; return; }

            var fd = new FormData();
            fd.append('action', 'ivy_photo_submit');
            fd.append('nonce', '<?php echo esc_js($nonce); ?>');
            fd.append('photo', fileEl.files[0]);
            fd.append('caption', document.getElementById('ivyps-caption').value);

            btn.disabled = true;
            status.textContent = 'Uploading…'; status.style.color = '#666';

            fetch('<?php echo esc_url($ajax); ?>', { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success) {
                        status.textContent = resp.data.message;
                        status.style.color = '#2e7d32';
                        form.reset();
                        setTimeout(function() { modal.classList.remove('open'); status.textContent = ''; }, 2500);
                    } else {
                        status.textContent = resp.data || 'Something went wrong.';
                        status.style.color = '#c62828';
                    }
                    btn.disabled = false;
                })
                .catch(function() {
                    status.textContent = 'Network error.'; status.style.color = '#c62828'; btn.disabled = false;
                });
        });
    })();
    </script>
    <?php
    return ob_get_clean();
}
