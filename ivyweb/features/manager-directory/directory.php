<?php
if (!defined('ABSPATH')) exit;

// No external asset files — all CSS and JS are inline.

/**
 * 1. REGISTER TEAM MEMBER CPT
 */
// team_member CPT is registered in core/post-types.php

add_action('init', function() {
    remove_post_type_support('team_member', 'editor');
}, 20);

/**
 * 2. METABOX
 */
add_action('add_meta_boxes', function() {
    add_meta_box('man_meta', 'Manager Info', 'imd_render_metabox', 'team_member');
});

/**
 * INSTRUCTIONS NOTICE — team_member list page
 */
add_action('admin_notices', function() {
    $screen = get_current_screen();
    if ( ! $screen || $screen->id !== 'edit-team_member' ) {
        return;
    }
    ?>
    <div style="background:#f0f6fc;border-left:4px solid #2271b1;padding:10px 16px;border-radius:4px;max-width:700px;margin:16px 0;">
        <p style="margin:0;">Each entry here is a manager profile shown on the <code>[manager_directory]</code> shortcode. Click <strong>Add New</strong>, then fill in Department, Position, Email, and Phone in the Manager Info box, and upload a Profile Photo if you have one. The entry must be <strong>Published</strong> to appear in the directory &mdash; drafts won't show.</p>
    </div>
    <?php
});

function imd_render_metabox($post) {
    wp_nonce_field('imd_save_meta', 'imd_meta_nonce');

    $dept     = get_post_meta($post->ID, '_ivy_department', true);
    $pos      = get_post_meta($post->ID, '_ivy_position', true);
    $email    = get_post_meta($post->ID, '_ivy_email', true);
    $phone    = get_post_meta($post->ID, '_ivy_phone', true);
    $photo_id = get_post_meta($post->ID, '_ivy_photo_id', true);
    ?>
    <div style="padding: 10px;">
        <p><label style="display:block; font-weight:bold; margin-bottom:5px;">Department</label>
        <input type="text" name="_ivy_department" value="<?php echo esc_attr($dept); ?>" style="width:100%;"></p>
        <p><label style="display:block; font-weight:bold; margin-bottom:5px;">Position</label>
        <input type="text" name="_ivy_position" value="<?php echo esc_attr($pos); ?>" style="width:100%;"></p>
        <p><label style="display:block; font-weight:bold; margin-bottom:5px;">Email Address</label>
        <input type="email" name="_ivy_email" value="<?php echo esc_attr($email); ?>" style="width:100%;"></p>
        <p><label style="display:block; font-weight:bold; margin-bottom:5px;">Phone Number</label>
        <input type="text" name="_ivy_phone" value="<?php echo esc_attr($phone); ?>" style="width:100%;" placeholder="(802) 555-0123"></p>

        <div class="ivy-photo-wrapper">
            <label style="display:block; font-weight:bold; margin-bottom:8px;">Profile Photo</label>
            <input type="hidden" name="_ivy_photo_id" id="ivy-photo-id-field" value="<?php echo esc_attr($photo_id); ?>">
            <div id="ivy-photo-preview" style="margin-bottom: 10px;">
                <?php if ($photo_id) {
                    echo wp_get_attachment_image($photo_id, 'thumbnail', false, ['style' => 'width:80px;height:80px;object-fit:cover;border-radius:50%;display:block;']);
                } ?>
            </div>
            <button type="button" class="button" id="ivy-photo-upload-button">Upload Photo</button>
            <?php if ($photo_id): ?>
                <button type="button" class="button" id="ivy-photo-remove-button" style="margin-left:5px;">Remove Photo</button>
            <?php endif; ?>
        </div>
    </div>

    <script>
    jQuery(document).ready(function($) {
        var mediaFrame;

        $('#ivy-photo-upload-button').on('click', function(e) {
            e.preventDefault();

            if (mediaFrame) {
                mediaFrame.open();
                return;
            }

            mediaFrame = wp.media({
                title: 'Select Profile Photo',
                button: { text: 'Use this photo' },
                multiple: false,
                library: { type: 'image' }
            });

            mediaFrame.on('select', function() {
                var attachment = mediaFrame.state().get('selection').first().toJSON();
                $('#ivy-photo-id-field').val(attachment.id);
                var imgUrl = attachment.sizes && attachment.sizes.thumbnail ? attachment.sizes.thumbnail.url : attachment.url;
                $('#ivy-photo-preview').html('<img src="' + imgUrl + '" style="width:80px;height:80px;object-fit:cover;border-radius:50%;display:block;">');
                $('#ivy-photo-remove-button').show();
            });

            mediaFrame.open();
        });

        // Remove photo
        $(document).on('click', '#ivy-photo-remove-button', function(e) {
            e.preventDefault();
            $('#ivy-photo-id-field').val('');
            $('#ivy-photo-preview').html('');
            $(this).hide();
        });
    });
    </script>
    <?php
}

/**
 * 3. SAVE METABOX
 */
add_action('save_post', function($post_id) {
    if (!isset($_POST['imd_meta_nonce']) || !wp_verify_nonce($_POST['imd_meta_nonce'], 'imd_save_meta')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    $fields = ['_ivy_department', '_ivy_position', '_ivy_email', '_ivy_phone', '_ivy_photo_id'];
    foreach ($fields as $field) {
        if (isset($_POST[$field])) {
            update_post_meta($post_id, $field, sanitize_text_field($_POST[$field]));
        }
    }
});

/**
 * 4. ADMIN ASSETS — enqueue media uploader on team_member edit screens
 */
add_action('admin_enqueue_scripts', function($hook) {
    if (in_array($hook, ['post.php', 'post-new.php']) && get_post_type() === 'team_member') {
        wp_enqueue_media();
    }
});

/**
 * 5. CSS VARIABLES
 */
add_action('wp_head', function() {
    ?>
    <style id="imd-customizer-variables">
        :root {
            --imd-action:          <?php echo get_theme_mod('imd_action_color', '#0073aa'); ?>;
            --imd-card-radius:     <?php echo get_theme_mod('imd_card_radius', 12); ?>px;
            --imd-member-card-bg:  <?php echo get_theme_mod('imd_member_card_bg', '#f9fafb'); ?>;
        }
    </style>
    <?php
});

/**
 * 6. CUSTOMIZER SETTINGS
 */
add_action('customize_register', function($wp_customize) {
    $wp_customize->add_section('imd_settings', [
        'title'    => 'Manager Directory',
        'priority' => 35,
    ]);

    $wp_customize->add_setting('imd_member_card_bg', [
        'default'           => '#f9fafb',
        'transport'         => 'refresh',
        'sanitize_callback' => 'sanitize_hex_color'
    ]);
    $wp_customize->add_control(new WP_Customize_Color_Control($wp_customize, 'imd_member_card_bg', [
        'label'   => 'Member Card Background',
        'section' => 'imd_settings'
    ]));

    $wp_customize->add_setting('imd_directory_cols', [
        'default'           => 3,
        'transport'         => 'refresh',
        'sanitize_callback' => 'absint'
    ]);
    $wp_customize->add_control('imd_directory_cols', [
        'label'       => 'Directory Grid Columns',
        'section'     => 'imd_settings',
        'type'        => 'range',
        'input_attrs' => ['min' => 1, 'max' => 6],
    ]);

    $wp_customize->add_setting('imd_action_color', [
        'default'           => '#0073aa',
        'transport'         => 'refresh',
        'sanitize_callback' => 'sanitize_hex_color'
    ]);
    $wp_customize->add_control(new WP_Customize_Color_Control($wp_customize, 'imd_action_color', [
        'label'   => 'Action Color',
        'section' => 'imd_settings'
    ]));

    $wp_customize->add_setting('imd_card_radius', [
        'default'           => 12,
        'transport'         => 'refresh',
        'sanitize_callback' => 'absint'
    ]);
    $wp_customize->add_control('imd_card_radius', [
        'label'       => 'Card Corner Radius (px)',
        'section'     => 'imd_settings',
        'type'        => 'range',
        'input_attrs' => ['min' => 0, 'max' => 30],
    ]);

    $wp_customize->add_setting('imd_default_photo', [
        'default'           => '',
        'transport'         => 'refresh',
        'sanitize_callback' => 'esc_url_raw'
    ]);
    $wp_customize->add_control(new WP_Customize_Image_Control($wp_customize, 'imd_default_photo', [
        'label'       => 'Default Profile Photo',
        'section'     => 'imd_settings',
        'description' => 'Used when no photo is uploaded for a team member'
    ]));
});

/**
 * 7. SHORTCODE [manager_directory]
 */
add_shortcode('manager_directory', function() {
    wp_enqueue_style('dashicons');
    wp_enqueue_style('ivyweb-directory', IVYWEB_URL . 'features/manager-directory/assets/directory.css', [], IVYWEB_VERSION);

    $cols          = get_theme_mod('imd_directory_cols', 3);
    $default_photo = get_theme_mod('imd_default_photo');

    $q = new WP_Query([
        'post_type'      => 'team_member',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC'
    ]);

    ob_start(); ?>
    <style>
        /* ── Directory Container ── */
        .ivy-directory-container { font-family: sans-serif; }

        /* ── Search Form ── */
        .ivy-search-form { margin-bottom: 2rem; display: flex; gap: 10px; align-items: center; }
        .ivy-search-field { width: 100%; max-width: 400px; padding: 10px 15px; border-radius: 8px; border: 1px solid #ddd; font-size: 14px; }
        .ivy-search-submit { padding: 10px 20px; background-color: var(--imd-action, #0073aa); color: #fff; border: none; border-radius: var(--imd-card-radius, 8px); cursor: pointer; font-weight: bold; }
        .ivy-search-submit:hover { opacity: 0.9; }

        /* ── Grid ── */
        .ivy-directory-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 2rem; }

        /* ── Member Card ── */
        .ivy-member-card {
            background-color: var(--imd-member-card-bg, #f9fafb);
            border: 1px solid #e5e7eb;
            border-radius: var(--imd-card-radius, 12px);
            padding: 1.5rem;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .ivy-member-card:hover { transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.1); }

        /* ── Circle Photo ── */
        .ivy-photo { margin-bottom: 1rem; }
        .ivy-photo img {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 50%;
            border: 3px solid #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: block;
        }

        /* ── Info ── */
        .ivy-info h3 { margin: 0 0 0.5rem; font-size: 1.5rem; font-weight: 600; color: #111827; }
        .ivy-info p { margin: 0.25rem 0; font-size: 1rem; color: #4b5563; }
        .ivy-position { color: #4b5563; }
        .ivy-dept { color: var(--imd-action, #0073aa) !important; font-weight: 600; }

        /* ── Bio ── */
        .ivy-bio { margin-top: 1rem; font-style: italic; color: #6b7280; font-size: 0.9rem; }

        /* ── Hidden card filter ── */
        .ivy-member-card.imd-hidden { display: none; }

        /* ── Dark Mode Overrides ───────────────────────────────────────────
           Neve uses [data-neve-theme="dark"] on <html> as its dark mode
           selector (same pattern as features/meeting-rooms/assets/meeting-rooms.css
           and the BetterDocs overrides in assets/css/dashboard.css). This
           shortcode had no dark mode handling at all, so the search field,
           member cards, and text stayed hard-coded light-mode colors.
           ───────────────────────────────────────────────────────────────── */
        [data-neve-theme="dark"] .ivy-search-field {
            background-color: #2a2a2a !important;
            color: #ffffff !important;
            border-color: #444 !important;
        }
        [data-neve-theme="dark"] .ivy-search-field::placeholder {
            color: #999 !important;
        }
        [data-neve-theme="dark"] .ivy-member-card {
            background-color: #262626 !important;
            border-color: #444 !important;
            box-shadow: 0 4px 6px rgba(0,0,0,0.3) !important;
        }
        [data-neve-theme="dark"] .ivy-member-card:hover {
            box-shadow: 0 8px 20px rgba(0,0,0,0.4) !important;
        }
        [data-neve-theme="dark"] .ivy-photo img {
            border-color: #333 !important;
        }
        [data-neve-theme="dark"] .ivy-info h3 {
            color: #f5f5f5 !important;
        }
        [data-neve-theme="dark"] .ivy-info p,
        [data-neve-theme="dark"] .ivy-position {
            color: #cccccc !important;
        }
        [data-neve-theme="dark"] .ivy-bio {
            color: #aaaaaa !important;
        }
        [data-neve-theme="dark"] .ivy-contact-details {
            border-top-color: rgba(255,255,255,0.15) !important;
        }
    </style>

    <div class="ivy-directory-container">

        <!-- Search -->
        <div class="ivy-search-form">
            <input type="text" id="imd-search-field" class="ivy-search-field" placeholder="Search by name, department, or position...">
            <button type="button" class="ivy-search-submit" id="imd-search-btn">Search</button>
            <button type="button" class="ivy-search-submit" id="imd-clear-btn" style="background:#6b7280; display:none;">Clear</button>
        </div>

        <div class="ivy-directory-grid">
            <?php if ($q->have_posts()): while ($q->have_posts()): $q->the_post();
                $id       = get_the_ID();
                $photo_id = get_post_meta($id, '_ivy_photo_id', true);
                $position = get_post_meta($id, '_ivy_position', true);
                $dept     = get_post_meta($id, '_ivy_department', true);
                $email    = get_post_meta($id, '_ivy_email', true);
                $phone    = get_post_meta($id, '_ivy_phone', true);
                $bio      = get_the_content();
            ?>
            <div class="ivy-member-card"
                 data-name="<?php echo esc_attr(strtolower(get_the_title())); ?>"
                 data-dept="<?php echo esc_attr(strtolower($dept)); ?>"
                 data-pos="<?php echo esc_attr(strtolower($position)); ?>">

                <div class="ivy-photo">
                    <?php
                    if ($photo_id) {
                        echo wp_get_attachment_image($photo_id, 'medium');
                    } elseif ($default_photo) {
                        echo '<img src="' . esc_url($default_photo) . '" alt="' . esc_attr(get_the_title()) . '">';
                    } else {
                        echo '<img src="https://placehold.co/300x300?text=No+Photo" alt="No Photo">';
                    }
                    ?>
                </div>

                <div class="ivy-info">
                    <h3><?php the_title(); ?></h3>
                    <?php if ($position): ?><p class="ivy-position"><strong><?php echo esc_html($position); ?></strong></p><?php endif; ?>
                    <?php if ($dept): ?><p class="ivy-dept"><?php echo esc_html($dept); ?></p><?php endif; ?>
                </div>

                <?php if ($bio): ?>
                    <div class="ivy-bio"><?php echo wp_kses_post($bio); ?></div>
                <?php endif; ?>

                <div class="ivy-contact-details" style="display:none; margin-top:15px; padding-top:15px; border-top:1px solid rgba(0,0,0,0.1); width:100%;">
                    <?php if ($email): ?>
                        <div style="margin-bottom:8px;">
                            <span class="dashicons dashicons-email" style="font-size:18px; color:var(--imd-action); vertical-align:middle; margin-right:5px;"></span>
                            <a href="mailto:<?php echo esc_attr($email); ?>" style="color:var(--imd-action); text-decoration:none; font-weight:600;"><?php echo esc_html($email); ?></a>
                        </div>
                    <?php endif; ?>
                    <?php if ($phone): ?>
                        <div style="margin-bottom:8px;">
                            <span class="dashicons dashicons-phone" style="font-size:18px; color:var(--imd-action); vertical-align:middle; margin-right:5px;"></span>
                            <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $phone)); ?>" style="color:var(--imd-action); text-decoration:none; font-weight:600;"><?php echo esc_html($phone); ?></a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endwhile; wp_reset_postdata(); endif; ?>
        </div>
    </div>

    <script>
    (function() {
        // Toggle contact details on card click
        document.querySelectorAll('.ivy-member-card').forEach(function(card) {
            card.addEventListener('click', function(e) {
                if (e.target.tagName === 'A' || e.target.closest('.ivy-contact-details')) return;
                var details = this.querySelector('.ivy-contact-details');
                if (details) {
                    details.style.display = (details.style.display === 'none' || details.style.display === '') ? 'block' : 'none';
                }
            });
        });

        // Live search
        function runSearch() {
            var term = document.getElementById('imd-search-field').value.toLowerCase().trim();
            var cards = document.querySelectorAll('.ivy-member-card');
            document.getElementById('imd-clear-btn').style.display = term ? 'inline-block' : 'none';
            cards.forEach(function(card) {
                var name = card.dataset.name || '';
                var dept = card.dataset.dept || '';
                var pos  = card.dataset.pos  || '';
                card.classList.toggle('imd-hidden', term !== '' && name.indexOf(term) === -1 && dept.indexOf(term) === -1 && pos.indexOf(term) === -1);
            });
        }

        document.getElementById('imd-search-field').addEventListener('input', runSearch);
        document.getElementById('imd-search-btn').addEventListener('click', runSearch);
        document.getElementById('imd-clear-btn').addEventListener('click', function() {
            document.getElementById('imd-search-field').value = '';
            runSearch();
        });
    })();
    </script>
    <?php
    return ob_get_clean();
});