<?php
/**
 * Leaves — Admin
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_action('admin_menu', 'ivy_leaves_hub_menu', 999);
function ivy_leaves_hub_menu() {
    // No longer its own top-level menu — nests under the Employee
    // Engagement top-level menu instead (registered in
    // features/fools/admin/menus.php). Own page slug is unchanged, so any
    // existing admin.php?page=ivy-leaves-manager-v4 links still work.
    add_submenu_page(
        'ivy-engagement-hub',
        'Ivy Leaves',
        'Ivy Leaves',
        'ivy_admin_access',
        'ivy-leaves-manager-v4',
        'ivy_render_leaves_hub_page'
    );

    // Hidden — reached via the "Leaves Settings" button on the hub page,
    // not shown as its own menu row (mirrors the single-link Leaf Board menu).
    add_submenu_page(
        null,
        'Leaves Settings',
        'Settings',
        'ivy_admin_access',
        'ivy-leaves-settings',
        'ivy_leaves_settings_render'
    );
}

function ivy_render_leaves_hub_page() {
    ?>
    <div class="wrap">
        <h1>Ivy Leaves</h1>
        <div style="display: flex; gap: 20px; margin-top: 20px;">
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; text-align: center;">
                <span class="dashicons dashicons-art" style="font-size: 50px; width: 50px; height: 50px; color: #2e7d32; margin-bottom: 15px;"></span>
                <h3>Recognition Board</h3>
                <p>Approve or delete submitted Ivy Leaves.</p>
                <a href="<?php echo admin_url('edit.php?post_type=ivy_leaf'); ?>" class="button button-primary button-large">Manage All Leaves</a>
            </div>
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; text-align: center;">
                <span class="dashicons dashicons-admin-settings" style="font-size: 50px; width: 50px; height: 50px; color: #666; margin-bottom: 15px;"></span>
                <h3>System Settings</h3>
                <p>Configure auto-approval and notification emails.</p>
                <a href="<?php echo admin_url('admin.php?page=ivy-leaves-settings'); ?>" class="button button-secondary button-large">Leaves Settings</a>
            </div>
        </div>
    </div>
    <?php
}

function ivy_leaves_settings_render() {
    if (isset($_POST['reset_ivy_counts']) && check_admin_referer('ivy_reset_counts_action')) {
        $leaves = get_posts(['post_type' => 'ivy_leaf', 'posts_per_page' => -1]);
        foreach ($leaves as $l) { update_post_meta($l->ID, '_display_count', 0); }
        update_option('ivy_used_leaves', []);
        echo '<div class="updated"><p>All display counts and history have been reset.</p></div>';
    }
    ?>
    <div class="wrap">
        <h1>Ivy Leaves Settings</h1>
        <form method="post" action="options.php">
            <?php settings_fields('ivy-leaves-group'); ?>
            <table class="form-table">
                <tr valign="top">
                    <th scope="row">Auto-Approve Leaves?</th>
                    <td><input type="checkbox" name="ivy_auto_approve" value="1" <?php checked(1, get_option('ivy_auto_approve'), true); ?> /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">Notification Email</th>
                    <td><input type="email" name="ivy_hr_email" value="<?php echo esc_attr(get_option('ivy_hr_email')); ?>" class="regular-text" /></td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <hr>
        <h3>Maintenance</h3>
        <form method="post" action="">
            <?php wp_nonce_field('ivy_reset_counts_action'); ?>
            <input type="submit" name="reset_ivy_counts" class="button button-link-delete" value="Reset All Display Counts & History" onclick="return confirm('This will reset all stats to zero. Proceed?');">
        </form>
    </div>
    <?php
}

add_action('admin_init', 'ivy_leaves_register_settings');
function ivy_leaves_register_settings() {
    register_setting('ivy-leaves-group', 'ivy_auto_approve');
    register_setting('ivy-leaves-group', 'ivy_hr_email');
}

// 3. ADMIN COLUMNS
add_filter('manage_ivy_leaf_posts_columns', 'ivy_set_custom_columns');
function ivy_set_custom_columns($columns) {
    return [
        'cb' => '<input type="checkbox" />',
        'title' => 'To',
        'sender_display' => 'From (Display)',
        'display_count' => 'Times Shown',
        'content' => 'Message',
        'status' => 'Status',
        'date' => 'Date Submitted',
        'actions' => 'Quick Actions'
    ];
}

add_action('manage_ivy_leaf_posts_custom_column', 'ivy_fill_custom_columns', 10, 2);
function ivy_fill_custom_columns($column, $post_id) {
    switch ($column) {
        case 'sender_display': 
            $is_anon = get_post_meta($post_id, '_is_anonymous', true);
            echo ($is_anon === '1') ? '<strong>Anonymous</strong>' : esc_html(get_post_meta($post_id, '_sender_name', true)); 
            break;
        case 'display_count':
            $count = get_post_meta($post_id, '_display_count', true);
            echo '<strong>' . ($count ? esc_html($count) : '0') . '</strong>';
            break;
        case 'content': echo esc_html(wp_trim_words(get_post_field('post_content', $post_id), 10)); break;
        case 'status': 
            $status = get_post_status($post_id);
            echo ($status == 'publish') ? '<span style="color:#2e7d32;">✅ Live</span>' : '<span style="color:#d32f2f;">⏳ Pending</span>';
            break;
        case 'actions':
            $approve_url = wp_nonce_url(admin_url('admin-ajax.php?action=ivy_quick_approve&post_id=' . $post_id), 'ivy_approve_' . $post_id);
            if (get_post_status($post_id) !== 'publish') echo '<a href="' . esc_url($approve_url) . '" class="button button-primary">Approve</a> ';
            echo '<a href="' . esc_url(get_delete_post_link($post_id)) . '" class="button button-link-delete" style="color:#d32f2f;">Delete</a>';
            break;
    }
}
