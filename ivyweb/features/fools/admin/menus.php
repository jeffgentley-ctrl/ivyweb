<?php
/**
 * Fools — Admin Menus & Hub Pages
 *
 * Contains:
 *   - ivy_fools_master_menu()          — full Ivy Fools admin menu
 *   - ivy_fools_bio_only_menu()        — My Bio menu for fools role only
 *   - ivy_engagement_render_hub_page() — Employee Engagement hub render
 *   - ivy_fools_render_hub_page()      — Fools Directory hub render
 *   - ivy_get_involved_render_hub_page() — Get Involved hub render
 *   - ivy_events_render_hub_page()     — Events Management hub render
 *   - ivy_events_settings_render()     — Events settings render
 *   - ivy_fools_render_settings()      — Bio field labels settings render
 *   - ivy_render_gallery_page()        — Office photo gallery admin render
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_fools_master_menu() {
    // Visibility controlled entirely by User Role Editor — grant 'manage_ivy_fools' to any role that should see this menu
    if ( ! current_user_can('manage_ivy_fools') ) return;

    $cap = 'manage_ivy_fools';
    
    $master_id = get_option('ivy_master_gallery_id');
    if (!$master_id) {
        $master_id = wp_insert_post(['post_title'=>'Master Office Gallery','post_type'=>'fools_gallery','post_status'=>'publish']);
        update_option('ivy_master_gallery_id', $master_id);
    }

    // 1. MAIN PARENT - Ivy Fools
    // Nested under Employee Engagement (2026-09-22, Jeff's menu reorg) —
    // was its own top-level add_menu_page(). This one row is the only thing
    // that moved; every item below still registers against 'ivy-fools-settings'
    // unchanged, so the hub page's own card links (Bio Records, Gallery,
    // Events, Idea Submissions, etc.) are still how those get reached.
    add_submenu_page('ivy-engagement-hub', 'Ivy Fools', 'Ivy Fools', $cap, 'ivy-fools-settings', 'ivy_fools_render_hub_page');
    
    // 2. FOOLS DIRECTORY
    add_submenu_page('ivy-fools-settings', 'Fools Directory', 'Fools Directory', $cap, 'ivy-fools-settings', 'ivy_fools_render_hub_page');

    // 3. DIRECTORY SETTINGS (formerly "Bio Field Labels")
    add_submenu_page('ivy-fools-settings', 'Directory Settings', 'Directory Settings', $cap, 'fool-settings', 'ivy_fools_render_settings');

    // 4. BIO RECORDS
    add_submenu_page('ivy-fools-settings', 'Bio Records', 'Bio Records', $cap, 'edit.php?post_type=fools_data');

    // 5. OFFICE PHOTO GALLERY
    add_submenu_page('ivy-fools-settings', 'Office Photo Gallery', 'Office Photo Gallery', $cap, 'ivy-office-gallery', 'ivy_render_gallery_page');

    // 6. EVENTS MANAGEMENT
    add_submenu_page('ivy-fools-settings', 'Events Management', 'Events Management', $cap, 'ivy-events-hub', 'ivy_events_render_hub_page');

    // 7. EVENTS CONFIGURATION
    add_submenu_page('ivy-fools-settings', 'Events Configuration', 'Events Configuration', $cap, 'ivy-events-settings', 'ivy_events_settings_render');

    // 8. IDEA SUBMISSIONS
    add_submenu_page('ivy-fools-settings', 'Idea Submissions', 'Idea Submissions', $cap, 'edit.php?post_type=idea_submission');
}
// Priority 20: must run AFTER ivy_employee_engagement_menu() creates the
// 'ivy-engagement-hub' top-level (default priority 10), since this adds
// 'Ivy Fools' as a submenu of it. Same bug class fixed under Office.
add_action('admin_menu', 'ivy_fools_master_menu', 20);

/**
 * SEPARATE TOP-LEVEL MENU: Get Involved
 * Split out of Ivy Fools — committees, clubs, and engagement live in their
 * own hub instead of being buried (some were previously unreachable
 * null-parent pages).
 */
function ivy_get_involved_menu() {
    if ( ! current_user_can('manage_ivy_fools') ) return;
    $cap = 'manage_ivy_fools';

    // Nested under Employee Engagement (2026-09-22, Jeff's menu reorg) —
    // was its own top-level add_menu_page(). Same treatment as Ivy Fools
    // above: only this row moved, Committees/Clubs below are unchanged and
    // stay reachable via this hub page's own card links.
    add_submenu_page('ivy-engagement-hub', 'Get Involved', 'Get Involved', $cap, 'ivy-get-involved-hub', 'ivy_get_involved_render_hub_page');

    add_submenu_page('ivy-get-involved-hub', 'Get Involved', 'Get Involved Overview', $cap, 'ivy-get-involved-hub', 'ivy_get_involved_render_hub_page'); // Doc calls for renaming this to "Get Involved Settings" — kept distinct since a separate, actual "Get Involved Settings" page already exists (features/fools/shortcodes/get-involved.php); flagged for Jeff to confirm.
    add_submenu_page('ivy-get-involved-hub', 'Committees', 'Committees', $cap, 'edit.php?post_type=involved_item');
    add_submenu_page('ivy-get-involved-hub', 'Clubs', 'Clubs', $cap, 'edit.php?post_type=club');
    // Employee Engagement + its Challenges/Responses moved to their own
    // top-level menu — see ivy_employee_engagement_menu() below.
    // Note: "Get Involved Settings" is registered separately against this
    // same parent slug in features/fools/shortcodes/get-involved.php.
}
// Priority 20: must run AFTER ivy_employee_engagement_menu() creates the
// 'ivy-engagement-hub' top-level (default priority 10). Same fix as above.
add_action('admin_menu', 'ivy_get_involved_menu', 20);

/**
 * SEPARATE TOP-LEVEL MENU: Employee Engagement
 * Split out of Get Involved so it reads as its own department area rather
 * than a sub-item — also now the new home for Ivy Leaves' Management Hub
 * and Settings, since Leaf Board no longer needs its own top-level slot.
 */
function ivy_employee_engagement_menu() {
    if ( ! current_user_can('manage_ivy_fools') ) return;
    $cap = 'manage_ivy_fools';

    add_menu_page('Employee Engagement', 'Employee Engagement', $cap, 'ivy-engagement-hub', 'ivy_engagement_render_hub_page', 'dashicons-groups', 27);

    add_submenu_page('ivy-engagement-hub', 'Employee Engagement', 'Overview', $cap, 'ivy-engagement-hub', 'ivy_engagement_render_hub_page');
    // Ivy Leaves' Management Hub + Settings register themselves against this
    // same parent slug from features/leaves/admin.php.
}
add_action('admin_menu', 'ivy_employee_engagement_menu');

/**
 * SEPARATE MENU FOR FOOLS ROLE (Bio-only access)
 */
function ivy_fools_bio_only_menu() {
    // Show My Bio menu only to users who can edit bios but NOT the full fools menu
    if ( current_user_can('manage_ivy_fools') ) return;
    if ( current_user_can('edit_fools_data') ) {
        // No longer its own top-level add_menu_page() call — registered as
        // a submenu of Ivy Fools instead. This cohort can't see the rest of
        // that hub (gated by manage_ivy_fools above), so WordPress falls
        // back to showing this one accessible child as its own menu row —
        // same visible result as before, just not a separate top-level
        // registration.
        add_submenu_page( 'ivy-fools-settings', 'My Bio', 'My Bio', 'edit_fools_data', 'edit.php?post_type=fools_data' );
    }
}
// Priority 21: must run AFTER ivy_fools_master_menu() (priority 20) creates
// the 'ivy-fools-settings' page it registers against.
add_action('admin_menu', 'ivy_fools_bio_only_menu', 21);

/**
 * RENDER: Employee Engagement Hub
 */
function ivy_engagement_render_hub_page() {
    // Handle email setting save
    if (isset($_POST['save_idea_email']) && check_admin_referer('ivy_save_idea_email', 'ivy_idea_email_nonce')) {
        update_option('ivy_idea_notification_email', sanitize_email($_POST['idea_notification_email']));
        echo '<div class="notice notice-success"><p>Notification email updated!</p></div>';
    }
    
    $current_email = get_option('ivy_idea_notification_email', 'jessiel@ivycomputer.com');
    
    ?>
    <div class="wrap">
        <h1>Employee Engagement Management</h1>
        <p>Settings for employee idea submissions. Ivy Leaves, Ivy Fools and Get Involved are in this menu too.</p>
        <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; margin-top: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
            <h3 style="margin: 0 0 15px 0;">Idea Submission Settings</h3>
            <form method="post" action="">
                <?php wp_nonce_field('ivy_save_idea_email', 'ivy_idea_email_nonce'); ?>
                <p><strong>Notification Email for Idea Submissions:</strong></p>
                <p style="color: #666; margin: 5px 0 10px 0;">Where should notifications be sent when employees submit new ideas?</p>
                <input type="email" name="idea_notification_email" value="<?php echo esc_attr($current_email); ?>" style="width: 100%; max-width: 400px; padding: 8px;" required>
                <p style="margin-top: 10px;">
                    <input type="submit" name="save_idea_email" class="button button-primary" value="Save Email Setting">
                </p>
            </form>
        </div>
    </div>
    <?php
}

/**
 * RENDER: Fools Directory Management Hub
 */
function ivy_fools_render_hub_page() {
    // Every submenu registered under 'ivy-fools-settings', so this page
    // stays a complete directory instead of leaving newer submenus
    // (Office Photo Gallery, Events, Idea Submissions) undiscoverable.
    $cards = [
        [ 'icon' => 'id-alt',          'color' => '#2271b1', 'label' => 'Bio Records',         'desc' => 'Add or edit individual employee bio entries.',        'page' => 'edit.php?post_type=fools_data',          'style' => 'primary' ],
        [ 'icon' => 'admin-settings',  'color' => '#666',    'label' => 'Bio Labels',           'desc' => 'Rename the 10 custom fields used in the bios.',        'page' => 'fool-settings',                          'style' => 'secondary' ],
        [ 'icon' => 'format-gallery',  'color' => '#2271b1', 'label' => 'Office Photo Gallery', 'desc' => 'Upload and organize the office photo albums.',        'page' => 'ivy-office-gallery',                     'style' => 'primary' ],
        [ 'icon' => 'yes-alt',         'color' => '#666',    'label' => 'Pending Photos',       'desc' => 'Approve or reject employee-submitted "photo of the day" uploads.', 'page' => 'ivy-pending-photos', 'style' => 'secondary' ],
        [ 'icon' => 'calendar-alt',    'color' => '#2e8b57', 'label' => 'Events Management',    'desc' => 'View and manage the events list.',                    'page' => 'ivy-events-hub',                         'style' => 'primary' ],
        [ 'icon' => 'admin-tools',     'color' => '#666',    'label' => 'Events Configuration', 'desc' => 'Configure event form fields and categories.',         'page' => 'ivy-events-settings',                    'style' => 'secondary' ],
        [ 'icon' => 'lightbulb',       'color' => '#666',    'label' => 'Idea Submissions',     'desc' => 'Review employee-submitted ideas.',                    'page' => 'edit.php?post_type=idea_submission',     'style' => 'secondary' ],
    ];
    ?>
    <div class="wrap">
        <h1>Fools Directory Management</h1>
        <p>Manage employee bios, the office photo gallery, events, and idea submissions.</p>
        <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-top: 20px;">
            <?php foreach ( $cards as $c ) : ?>
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; min-width: 240px; max-width: 280px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-<?php echo esc_attr( $c['icon'] ); ?>" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo esc_attr( $c['color'] ); ?>;"></span>
                <h3><?php echo esc_html( $c['label'] ); ?></h3>
                <p><?php echo esc_html( $c['desc'] ); ?></p>
                <a href="<?php echo esc_url( admin_url( strpos( $c['page'], '.php' ) !== false ? $c['page'] : 'admin.php?page=' . $c['page'] ) ); ?>" class="button button-<?php echo esc_attr( $c['style'] ); ?>">Manage</a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/**
 * RENDER: Get Involved Hub
 */
function ivy_get_involved_render_hub_page() {
    ?>
    <div class="wrap">
        <h1>Get Involved Management</h1>
        <p>Manage employee clubs and committees.</p>
        <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-top: 20px;">
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; min-width: 280px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-groups" style="font-size: 40px; width: 40px; height: 40px; color: #2271b1;"></span>
                <h3>Clubs</h3>
                <p>Manage employee clubs with schedules and details.</p>
                <a href="edit.php?post_type=club" class="button button-primary">Manage Clubs</a>
            </div>
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; min-width: 280px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-businessman" style="font-size: 40px; width: 40px; height: 40px; color: #666;"></span>
                <h3>Committees</h3>
                <p>Manage committees and sign-up opportunities.</p>
                <a href="edit.php?post_type=involved_item" class="button button-secondary">Manage Committees</a>
            </div>
        </div>
    </div>
    <?php
}

/**
 * RENDER: Events Management Hub
 */
function ivy_events_render_hub_page() {
    ?>
    <div class="wrap">
        <h1>Events Management Hub</h1>
        <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-top: 20px;">
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; min-width: 280px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-calendar-alt" style="font-size: 40px; width: 40px; height: 40px; color: #2e8b57;"></span>
                <h3>Event List</h3>
                <p>View and manage the full list of calendar events.</p>
                <a href="edit.php?post_type=ivy_event" class="button button-primary">View All Events</a>
            </div>
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; min-width: 280px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-admin-tools" style="font-size: 40px; width: 40px; height: 40px; color: #666;"></span>
                <h3>Calendar Config</h3>
                <p>Configure the event form fields and categories.</p>
                <a href="admin.php?page=ivy-events-settings" class="button button-secondary">Form Builder</a>
            </div>
        </div>
    </div>
    <?php
}

/**
 * RENDER: Events Config (Form Builder)
 */
function ivy_events_settings_render() {
    if (isset($_POST['add_new_cat']) && !empty($_POST['new_cat_name'])) wp_insert_term(sanitize_text_field($_POST['new_cat_name']), 'ivy_event_cat');
    if (isset($_GET['delete_cat'])) wp_delete_term(intval($_GET['delete_cat']), 'ivy_event_cat');

    if (isset($_POST['save_ivy_schema'])) {
        $new_schema = [];
        if (isset($_POST['f_label'])) {
            foreach ($_POST['f_label'] as $i => $label) {
                if (empty($label)) continue;
                $new_schema[] = [
                    'label' => sanitize_text_field($label),
                    'type'  => sanitize_text_field($_POST['f_type'][$i]),
                    'width' => sanitize_text_field($_POST['f_width'][$i]),
                    'req'   => isset($_POST['f_req'][$i]) ? 1 : 0
                ];
            }
        }
        update_option('ivy_event_form_schema_v2', $new_schema);
    }
    $schema = get_option('ivy_event_form_schema_v2', []);
    ?>
    <div class="wrap">
        <h1>Events Configuration</h1>
        <div class="card" style="padding:20px; background:#fff; border:1px solid #ccd0d4;">
            <h3>Event Form Builder</h3>
            <form method="post">
                <table class="widefat fixed striped">
                    <thead><tr><th width="30"></th><th>Label</th><th>Type</th><th>Width</th><th>Req</th><th></th></tr></thead>
                    <tbody id="ivy-sortable-rows">
                        <?php foreach ($schema as $i => $f) : ?>
                        <tr><td class="drag-handle" style="cursor:move;">â˜°</td>
                            <td><input type="text" name="f_label[]" value="<?php echo esc_attr($f['label']); ?>" placeholder="Label" style="width:100%;"></td>
                            <td><select name="f_type[]" style="width:100%;">
                                <option value="text" <?php selected($f['type'],'text');?>>Text</option>
                                <option value="date" <?php selected($f['type'],'date');?>>Date</option>
                                <option value="time" <?php selected($f['type'],'time');?>>Time</option>
                                <option value="textarea" <?php selected($f['type'],'textarea');?>>Large Box</option>
                                <option value="role_selector" <?php selected($f['type'],'role_selector');?>>Dept</option>
                                <option value="user_selector" <?php selected($f['type'],'user_selector');?>>User</option>
                            </select></td>
                            <td><select name="f_width[]"><option value="100" <?php selected($f['width'],'100');?>>100%</option><option value="50" <?php selected($f['width'],'50');?>>50%</option></select></td>
                            <td><input type="checkbox" name="f_req[<?php echo $i; ?>]" <?php checked($f['req'], 1); ?>></td>
                            <td><button type="button" class="button" onclick="this.closest('tr').remove()">Ã—</button></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p><button type="button" class="button" id="add-row">+ Add Field</button> <input type="submit" name="save_ivy_schema" class="button-primary" value="Save Layout"></p>
            </form>
        </div>
    </div>
    <script>
        jQuery(document).ready(function($) {
            $('#add-row').on('click', function() { 
                var row = $('#ivy-sortable-rows tr:first').clone(); 
                row.find('input[type="text"]').val(''); 
                row.find('input[type="checkbox"]').prop('checked', false);
                $('#ivy-sortable-rows').append(row); 
            });
        });
    </script>
    <?php
}

/**
 * RENDER: Bio Labels Settings
 */
function ivy_fools_render_settings() {
    $labels = get_option('fool_custom_labels', array_fill(0, 10, ''));
    
    if (isset($_POST['save_fool_settings'])) {
        update_option('fool_custom_labels', array_map('sanitize_text_field', $_POST['fool_labels']));
        echo '<div class="updated"><p>Settings saved!</p></div>';
        $labels = get_option('fool_custom_labels');
    }
    ?>
    <div class="wrap">
        <h1>Bio Field Configuration</h1>
        <p>Configure the custom fields for employee bios. Leave a field blank to hide it from the bio form.</p>
        
        <form method="post">
            <table class="form-table">
                <thead>
                    <tr>
                        <th width="120">Field #</th>
                        <th>Label Name</th>
                    </tr>
                </thead>
                <tbody>
                    <?php for ($i = 0; $i < 10; $i++): ?>
                        <tr>
                            <th>Field <?php echo $i + 1; ?></th>
                            <td>
                                <input type="text" 
                                       name="fool_labels[<?php echo $i; ?>]" 
                                       value="<?php echo esc_attr($labels[$i]); ?>" 
                                       class="regular-text" 
                                       placeholder="Leave blank to hide this field"/>
                            </td>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
            
            <div style="background: #f0f6fc; border-left: 4px solid #2271b1; padding: 15px; margin: 20px 0;">
                <p style="margin: 0 0 8px 0;"><strong>ðŸ’¡ How Profile Cards Work:</strong></p>
                <ul style="margin: 0; padding-left: 20px;">
                    <li><strong>Field Labels:</strong> Only fields with labels will appear in the bio form</li>
                    <li><strong>Card Display:</strong> Each person chooses which field shows on their profile card</li>
                    <li><strong>Expandable Details:</strong> All other fields show when users click the card to expand</li>
                </ul>
            </div>
            
            <input type="submit" name="save_fool_settings" class="button-primary" value="Save Settings"/>
        </form>
    </div>
    <?php
}
/**
 * RENDER: Office Photo Gallery Page
 */
function ivy_render_gallery_page() {
    // Enqueue media scripts
    wp_enqueue_media();
    wp_enqueue_script('jquery-ui-sortable');
    
    // Get or create master gallery
    $master_id = get_option('ivy_master_gallery_id');
    if (!$master_id) {
        $master_id = wp_insert_post([
            'post_title' => 'Master Office Gallery',
            'post_type' => 'fools_gallery',
            'post_status' => 'publish'
        ]);
        update_option('ivy_master_gallery_id', $master_id);
    }
    
    // Get attached images
    $images = get_posts([
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_parent'    => $master_id,
        'posts_per_page' => -1,
        'orderby'        => 'menu_order',
        'order'          => 'ASC'
    ]);
    
    // Handle form submission
    if (isset($_POST['ivy_gallery_nonce']) && wp_verify_nonce($_POST['ivy_gallery_nonce'], 'ivy_save_gallery')) {
        // Handle removed images
        if (isset($_POST['ivy_removed_images']) && !empty($_POST['ivy_removed_images'])) {
            $removed_ids = array_filter(array_map('intval', explode(',', $_POST['ivy_removed_images'])));
            foreach ($removed_ids as $image_id) {
                wp_update_post(['ID' => $image_id, 'post_parent' => 0]);
            }
        }
        
        // Handle gallery images
        if (isset($_POST['ivy_gallery_images'])) {
            $image_ids = array_filter(array_map('intval', explode(',', $_POST['ivy_gallery_images'])));
            foreach ($image_ids as $order => $image_id) {
                wp_update_post([
                    'ID' => $image_id,
                    'post_parent' => $master_id,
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
        
        echo '<div class="notice notice-success"><p>Gallery updated successfully!</p></div>';
        
        // Refresh images after save
        $images = get_posts([
            'post_type'      => 'attachment',
            'post_mime_type' => 'image',
            'post_parent'    => $master_id,
            'posts_per_page' => -1,
            'orderby'        => 'menu_order',
            'order'          => 'ASC'
        ]);
    }
    
    ?>
    <div class="wrap">
        <h1>Office Photo Gallery Manager</h1>
        
        <form method="post">
            <?php wp_nonce_field('ivy_save_gallery', 'ivy_gallery_nonce'); ?>
            
            <div style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 15px; margin: 20px 0;">
                <p style="margin: 0;"><strong>ðŸ“¸ Instructions:</strong></p>
                <ol style="margin: 10px 0 0 20px; padding: 0;">
                    <li>Click "Add/View Gallery Photos" to upload or manage photos</li>
                    <li>Drag photos to reorder them</li>
                    <li>Click the red Ã— to remove a photo</li>
                    <li>Click "Save Gallery" button below to save changes</li>
                </ol>
            </div>
            
            <div style="margin-bottom: 20px;">
                <button type="button" class="button button-primary button-large" id="ivy-manage-gallery-photos">
                    ðŸ“· Add/View Gallery Photos
                </button>
            </div>
            
            <div id="ivy-gallery-container" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 15px; background: #fff; padding: 20px; border: 1px solid #ccc;">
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
                        <button type="button" class="ivy-remove-image" data-id="<?php echo $image->ID; ?>" style="position: absolute; top: 5px; right: 5px; background: #dc3232; color: #fff; border: none; border-radius: 4px; padding: 5px 10px; cursor: pointer; font-weight: bold;">Ã—</button>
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
            
            <p class="submit">
                <input type="submit" class="button button-primary button-large" value="Save Gallery">
            </p>
        </form>
    </div>
    
    <script>
    jQuery(document).ready(function($) {
        var galleryFrame;
        var postId = <?php echo $master_id; ?>;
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
                        '<button type="button" class="ivy-remove-image" data-id="' + attachment.id + '" style="position: absolute; top: 5px; right: 5px; background: #dc3232; color: #fff; border: none; border-radius: 4px; padding: 5px 10px; cursor: pointer; font-weight: bold;">Ã—</button>' +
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
