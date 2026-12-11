<?php
/**
 * Fools — Metaboxes
 *
 * Contains:
 *   - add_meta_boxes registration for all fools CPTs
 *   - render_committee_fields()   — Committee Settings metabox
 *   - render_club_fields()        — Club Information & Schedule metabox
 *   - render_bio_fields()         — Bio Information metabox
 *   - render_idea_fields()        — Idea Submission Details metabox
 *   - All save_post hooks for above metaboxes
 *   - Post type support cleanup (removes editor, adds thumbnail)
 *   - Idea view → edit redirect
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// FOOLS METABOXES — Bio fields, Club, Committee, Ideas
// =============================================================================
/**
 * 1. REGISTER METABOXES
 */
add_action('add_meta_boxes', function() {
    add_meta_box('ivy_committee_settings', 'Committee Settings', 'render_committee_fields', 'involved_item', 'normal', 'high');
    add_meta_box('ivy_club_schedule', 'Club Information & Schedule', 'render_club_fields', 'club', 'normal', 'high');
    add_meta_box('ivy_bio_fields', 'Bio Information', 'render_bio_fields', 'fools_data', 'normal', 'high');
    add_meta_box('ivy_idea_details', 'Idea Submission Details', 'render_idea_fields', 'idea_submission', 'normal', 'high');
});

/**
 * 2. RENDER COMMITTEE FIELDS
 */
function render_committee_fields($post) {
    wp_nonce_field('ivy_save_meta', 'ivy_meta_nonce');
    
    $org     = get_post_meta($post->ID, '_ivy_organizer', true);
    $email   = get_post_meta($post->ID, '_ivy_email', true);
    $details = get_post_meta($post->ID, '_ivy_details', true);

    echo '<div style="background: #fdfdfd; padding: 15px; border: 1px solid #e2e4e7; margin-bottom: 20px;">';
    echo '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Contact Name</label>';
    echo '<input type="text" name="ivy_organizer" value="'.esc_attr($org).'" style="width:100%;"></div>';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Contact Email</label>';
    echo '<input type="email" name="ivy_email" value="'.esc_attr($email).'" style="width:100%;"></div>';
    echo '</div></div>';

    echo '<p><label style="font-weight:bold; display:block; margin-bottom:10px;">Details / Description</label>';
    wp_editor($details, 'comm_editor', ['textarea_name' => 'ivy_details', 'media_buttons' => false, 'textarea_rows' => 8, 'teeny' => true]);
    echo '</p>';
}

/**
 * 3. RENDER CLUB FIELDS
 */
function render_club_fields($post) {
    wp_nonce_field('ivy_save_meta', 'ivy_meta_nonce');
    
    $day   = get_post_meta($post->ID, '_ivy_day', true);
    $time  = get_post_meta($post->ID, '_ivy_time', true); 
    $freq  = get_post_meta($post->ID, '_ivy_frequency', true);
    $loc   = get_post_meta($post->ID, '_ivy_location', true);
    $org   = get_post_meta($post->ID, '_ivy_organizer', true);
    $email = get_post_meta($post->ID, '_ivy_email', true);
    $det   = get_post_meta($post->ID, '_ivy_details', true);

    echo '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; background: #fdfdfd; padding: 15px; border: 1px solid #e2e4e7;">';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Meeting Day</label>';
    echo '<select name="ivy_day" style="width:100%;">';
    foreach(['None', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'Weekdays', 'Monthly', 'TBD', 'Varies'] as $d) {
        echo '<option value="'.$d.'" '.selected($day, $d, false).'>'.$d.'</option>';
    }
    echo '</select></div>';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Meeting Time</label><input type="time" name="ivy_time" value="'.esc_attr($time).'" style="width:100%;"></div>';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Frequency</label><input type="text" name="ivy_frequency" value="'.esc_attr($freq).'" style="width:100%;"></div>';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Location</label><input type="text" name="ivy_location" value="'.esc_attr($loc).'" style="width:100%;"></div>';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Organizer Name</label><input type="text" name="ivy_organizer" value="'.esc_attr($org).'" style="width:100%;"></div>';
    echo '<div><label style="font-weight:bold; display:block; margin-bottom:5px;">Contact Email</label><input type="email" name="ivy_email" value="'.esc_attr($email).'" style="width:100%;"></div>';
    echo '</div>';

    echo '<p><label style="font-weight:bold; display:block; margin-bottom:10px;">Details / Description</label>';
    wp_editor($det, 'club_editor', ['textarea_name' => 'ivy_details', 'media_buttons' => false, 'textarea_rows' => 8, 'teeny' => true]);
    echo '</p>';
}

/**
 * 4. RENDER BIO FIELDS
 */
function render_bio_fields($post) {
    wp_nonce_field('ivy_save_bio_meta', 'ivy_bio_meta_nonce');
    
    // Get custom labels
    $labels = get_option('fool_custom_labels', array_fill(0, 10, ''));
    
    // Count how many fields have labels
    $visible_fields = 0;
    foreach ($labels as $i => $label) {
        if (!empty($label)) {
            $visible_fields++;
        }
    }
    
    // If no fields have labels, show a message
    if ($visible_fields === 0) {
        echo '<div style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 20px; margin: 20px 0;">';
        echo '<p style="margin: 0;"><strong>No Bio Fields Configured</strong></p>';
        echo '<p style="margin: 10px 0 0 0;">Please configure bio field labels first by going to <strong>Ivy Fools → Directory Hub → Configure Fields</strong></p>';
        echo '</div>';
        return;
    }
    
    // Get the selected display field for this bio
    $display_field = get_post_meta($post->ID, '_fool_display_field', true);
    if ($display_field === '') {
        // Default to first field with a label
        foreach ($labels as $i => $label) {
            if (!empty($label)) {
                $display_field = $i;
                break;
            }
        }
    }
    
    echo '<div style="background: #f0f6fc; border-left: 4px solid #2271b1; padding: 20px; margin-bottom: 20px;">';
    echo '<h4 style="margin: 0 0 10px 0;">📌 Card Display Settings</h4>';
    echo '<p style="margin: 0 0 10px 0; color: #666;">Choose which field appears on your profile card in the directory:</p>';
    echo '<select name="fool_display_field" style="width: 100%; max-width: 400px; padding: 8px;">';
    foreach ($labels as $i => $label) {
        if (!empty($label)) {
            echo '<option value="' . $i . '" ' . selected($display_field, $i, false) . '>' . esc_html($label) . '</option>';
        }
    }
    echo '</select>';
    echo '</div>';
    
    echo '<div style="background: #fdfdfd; padding: 20px; border: 1px solid #e2e4e7; margin-bottom: 20px;">';
    echo '<h4 style="margin: 0 0 10px 0;">Bio Information</h4>';
    echo '<p style="color: #666; font-style: italic; margin-bottom: 15px;">Fill out your bio fields. The field selected above will show on your card, all others show when users click to expand.</p>';
    
    echo '<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">';
    
    for ($i = 0; $i < 10; $i++) {
        // Only show field if it has a label
        if (empty($labels[$i])) {
            continue;
        }
        
        $label = $labels[$i];
        $value = get_post_meta($post->ID, '_fool_field_' . $i, true);
        
        echo '<div>';
        echo '<label style="font-weight: bold; display: block; margin-bottom: 5px;">' . esc_html($label) . '</label>';
        echo '<input type="text" name="fool_field_' . $i . '" value="' . esc_attr($value) . '" style="width: 100%;" placeholder="' . esc_attr($label) . '">';
        echo '</div>';
    }
    
    echo '</div>'; // Close grid
    echo '</div>'; // Close container
    
    echo '<div style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 15px; margin-top: 20px;">';
    echo '<p style="margin: 0;"><strong>📷 Profile Photo:</strong> Use the "Featured Image" section on the right sidebar to upload your profile photo.</p>';
    echo '<p style="margin: 10px 0 0 0;"><em>To add more fields or change labels, go to: Ivy Fools → Directory Hub → Configure Fields</em></p>';
    echo '</div>';
}

/**
 * 6. RENDER IDEA SUBMISSION FIELDS
 */
function render_idea_fields($post) {
    wp_nonce_field('ivy_save_idea', 'ivy_idea_nonce');
    
    $name = get_post_meta($post->ID, '_idea_name', true);
    $email = get_post_meta($post->ID, '_idea_email', true);
    $date_flexibility = get_post_meta($post->ID, '_idea_date_flexibility', true);
    $target = get_post_meta($post->ID, '_idea_target', true);
    $idea_text = get_post_meta($post->ID, '_idea_text', true);
    $resources = get_post_meta($post->ID, '_idea_resources', true);
    $help_interest = get_post_meta($post->ID, '_idea_help_interest', true);
    $admin_notes = get_post_meta($post->ID, '_idea_admin_notes', true);
    $status = get_post_meta($post->ID, '_idea_status', true) ?: 'pending';
    $submission_date = get_the_date('F j, Y g:i a', $post->ID);
    
    ?>
    <style>
        .ivy-idea-section { margin-bottom: 20px; padding: 15px; background: #f9f9f9; border-radius: 6px; }
        .ivy-idea-label { font-weight: bold; color: #2271b1; margin-bottom: 8px; display: block; }
        .ivy-idea-value { color: #333; line-height: 1.6; }
        .ivy-idea-status-badge { display: inline-block; padding: 8px 16px; border-radius: 4px; font-weight: bold; }
        .ivy-status-pending { background: #fff3cd; color: #856404; }
        .ivy-status-approved { background: #d4edda; color: #155724; }
        .ivy-status-declined { background: #f8d7da; color: #721c24; }
        .ivy-status-considering { background: #d1ecf1; color: #0c5460; }
    </style>
    
    <!-- Submission Info -->
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">Submitted By</span>
        <div class="ivy-idea-value">
            <?php echo esc_html($name); ?><br>
            <a href="mailto:<?php echo esc_attr($email); ?>"><?php echo esc_html($email); ?></a><br>
            <small style="color: #666;">Submitted: <?php echo $submission_date; ?></small>
        </div>
    </div>
    
    <!-- Status -->
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">Status</span>
        <div class="ivy-idea-value">
            <?php 
            $status_class = 'ivy-status-' . $status;
            $status_text = ucfirst($status);
            ?>
            <span class="ivy-idea-status-badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
        </div>
    </div>
    
    <!-- Idea Details -->
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">Target Audience</span>
        <div class="ivy-idea-value"><?php echo esc_html($target); ?></div>
    </div>
    
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">Date Flexibility</span>
        <div class="ivy-idea-value"><?php echo esc_html($date_flexibility); ?></div>
    </div>
    
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">The Idea</span>
        <div class="ivy-idea-value" style="background: #fff; padding: 15px; border-radius: 4px; border: 1px solid #ddd;">
            <?php echo nl2br(esc_html($idea_text)); ?>
        </div>
    </div>
    
    <?php if ($resources): ?>
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">Resources Needed</span>
        <div class="ivy-idea-value" style="background: #fff; padding: 15px; border-radius: 4px; border: 1px solid #ddd;">
            <?php echo nl2br(esc_html($resources)); ?>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="ivy-idea-section">
        <span class="ivy-idea-label">Willing to Help Organize?</span>
        <div class="ivy-idea-value"><?php echo esc_html($help_interest); ?></div>
    </div>
    
    <!-- Admin Notes -->
    <?php if ($admin_notes): ?>
    <div class="ivy-idea-section" style="background: #f0f6fc; border-left: 4px solid #2271b1;">
        <span class="ivy-idea-label">Admin Notes</span>
        <div class="ivy-idea-value">
            <?php echo nl2br(esc_html($admin_notes)); ?>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Admin Actions -->
    <div style="background: #e8f4f8; border: 2px solid #2271b1; padding: 20px; border-radius: 8px; margin-top: 20px;">
        <h3 style="margin: 0 0 15px 0; color: #2271b1;">Admin Actions</h3>
        
        <div style="display: flex; gap: 10px; margin-bottom: 20px;">
            <button type="button" onclick="document.querySelector('select[name=idea_status]').value='approved'; this.closest('form').submit();" class="button" style="background: #28a745 !important; border-color: #28a745 !important; color: #fff !important; padding: 10px 20px !important;">
                ✅ Approve
            </button>
            <button type="button" onclick="document.querySelector('select[name=idea_status]').value='considering'; this.closest('form').submit();" class="button" style="background: #17a2b8 !important; border-color: #17a2b8 !important; color: #fff !important; padding: 10px 20px !important;">
                💭 Considering
            </button>
            <button type="button" onclick="document.querySelector('select[name=idea_status]').value='pending'; this.closest('form').submit();" class="button" style="padding: 10px 20px !important;">
                ⏸ Mark Pending
            </button>
            <button type="button" onclick="document.querySelector('select[name=idea_status]').value='declined'; this.closest('form').submit();" class="button" style="background: #dc3545 !important; border-color: #dc3545 !important; color: #fff !important; padding: 10px 20px !important;">
                ❌ Decline
            </button>
        </div>
        
        <div>
            <label style="display: block; font-weight: bold; margin-bottom: 8px; color: #333;">Admin Notes (Internal):</label>
            <textarea name="idea_admin_notes" rows="4" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px;" placeholder="Add internal notes about this idea..."><?php echo esc_textarea($admin_notes); ?></textarea>
        </div>
        
        <input type="hidden" name="idea_status" value="<?php echo esc_attr($status); ?>">
        <select name="idea_status" style="display: none;">
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="considering">Considering</option>
            <option value="declined">Declined</option>
        </select>
    </div>
    <?php
}

/**
 * 8. SAVE LOGIC FOR CLUBS & COMMITTEES
 */
add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_meta_nonce']) || !wp_verify_nonce($_POST['ivy_meta_nonce'], 'ivy_save_meta')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;

    $mapping = [
        'ivy_day'        => '_ivy_day',
        'ivy_time'       => '_ivy_time',
        'ivy_frequency'  => '_ivy_frequency',
        'ivy_location'   => '_ivy_location',
        'ivy_organizer'  => '_ivy_organizer',
        'ivy_email'      => '_ivy_email',
        'ivy_details'    => '_ivy_details',
    ];

    foreach ($mapping as $post_key => $meta_key) {
        if (isset($_POST[$post_key])) {
            $val = ($post_key === 'ivy_details') ? wp_kses_post($_POST[$post_key]) : sanitize_text_field($_POST[$post_key]);
            update_post_meta($post_id, $meta_key, $val);
        }
    }
});

/**
 * 9. SAVE LOGIC FOR BIO FIELDS
 */
add_action('save_post', function($post_id) {
    // Security checks
    if (!isset($_POST['ivy_bio_meta_nonce']) || !wp_verify_nonce($_POST['ivy_bio_meta_nonce'], 'ivy_save_bio_meta')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    
    // Only run for fools_data post type
    if (get_post_type($post_id) !== 'fools_data') return;
    
    // Save the display field selection
    if (isset($_POST['fool_display_field'])) {
        update_post_meta($post_id, '_fool_display_field', intval($_POST['fool_display_field']));
    }
    
    // Save all 10 custom fields
    for ($i = 0; $i < 10; $i++) {
        if (isset($_POST['fool_field_' . $i])) {
            $value = sanitize_text_field($_POST['fool_field_' . $i]);
            update_post_meta($post_id, '_fool_field_' . $i, $value);
        }
    }
}, 10, 1);

/**
 * 12. SAVE LOGIC FOR IDEA SUBMISSIONS
 */
add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_idea_nonce']) || !wp_verify_nonce($_POST['ivy_idea_nonce'], 'ivy_save_idea')) {
        return;
    }
    
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (get_post_type($post_id) !== 'idea_submission') return;
    
    // Save admin notes
    if (isset($_POST['idea_admin_notes'])) {
        update_post_meta($post_id, '_idea_admin_notes', sanitize_textarea_field($_POST['idea_admin_notes']));
    }
    
    // Save status
    if (isset($_POST['idea_status'])) {
        update_post_meta($post_id, '_idea_status', sanitize_text_field($_POST['idea_status']));
    }
}, 10, 1);

/**
 * 13. UI CLEANUP
 */
add_action('init', function() {
    remove_post_type_support('club', 'editor');
    remove_post_type_support('involved_item', 'editor');
    remove_post_type_support('fools_data', 'editor');
    remove_post_type_support('idea_submission', 'editor');
    add_post_type_support('fools_data', 'thumbnail');
}, 30);

/**
 * 13. UI CLEANUP
 */
add_action('init', function() {
    remove_post_type_support('club', 'editor');
    remove_post_type_support('involved_item', 'editor');
    remove_post_type_support('fools_data', 'editor');
    remove_post_type_support('idea_submission', 'editor');
    add_post_type_support('fools_data', 'thumbnail');
}, 30);

/**
 * 14. REDIRECT VIEW TO EDIT FOR RESPONSES AND IDEAS
 */
add_filter('post_row_actions', function($actions, $post) {
    if ($post->post_type === 'idea_submission') {
        // Replace View link with Edit link
        if (isset($actions['view'])) {
            $actions['view'] = '<a href="' . get_edit_post_link($post->ID) . '">View</a>';
        }
    }
    return $actions;
}, 10, 2);

// Also redirect if someone tries to view the post directly
add_action('template_redirect', function() {
    if (is_singular('idea_submission')) {
        global $post;
        wp_redirect(get_edit_post_link($post->ID));
        exit;
    }
});

