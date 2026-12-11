<?php
/**
 * Shortcode: [ivy_submit_idea] — employee idea submission form + handler.
 *
 * The Engagement Challenge ([ivy_engagement_challenge], challenge responses,
 * [ivy_engagement_archive], [ivy_activities_list]) was removed 2026-10-24 —
 * not used.
 */

if (!defined('ABSPATH')) exit;

// [ivy_daily_fun] ("Today Is…" via the Groq API) was removed 2026-10-09 —
// not used. One-time cleanup of the options it left behind (its API key
// and last-error message); a no-op once they're gone.
add_action('admin_init', function() {
    if (get_option('ivy_groq_api_key', null) !== null) delete_option('ivy_groq_api_key');
    if (get_option('ivy_fun_last_error', null) !== null) delete_option('ivy_fun_last_error');
});

/**
 * Handle Idea Submission
 */
add_action('admin_post_submit_employee_idea', 'ivy_handle_idea_submission');
add_action('admin_post_nopriv_submit_employee_idea', 'ivy_handle_idea_submission');

function ivy_handle_idea_submission() {
    // Verify nonce
    if (!isset($_POST['idea_submission_nonce']) || !wp_verify_nonce($_POST['idea_submission_nonce'], 'submit_employee_idea')) {
        wp_die('Security check failed');
    }
    
    $name = isset($_POST['idea_name']) ? sanitize_text_field($_POST['idea_name']) : '';
    $email = isset($_POST['idea_email']) ? sanitize_email($_POST['idea_email']) : '';
    $date_flexibility = isset($_POST['idea_date_flexibility']) ? sanitize_text_field($_POST['idea_date_flexibility']) : '';
    $target = isset($_POST['idea_target']) ? sanitize_text_field($_POST['idea_target']) : '';
    $idea_text = isset($_POST['idea_text']) ? sanitize_textarea_field($_POST['idea_text']) : '';
    $resources = isset($_POST['idea_resources']) ? sanitize_textarea_field($_POST['idea_resources']) : '';
    $help_interest = isset($_POST['idea_help_interest']) ? sanitize_text_field($_POST['idea_help_interest']) : '';
    
    if (!$name || !$email || !$idea_text) {
        wp_die('Required fields missing');
    }
    
    // Create idea submission post
    $idea_id = wp_insert_post([
        'post_title' => $name . ' - Idea Submission',
        'post_type' => 'idea_submission',
        'post_status' => 'publish'
    ]);
    
    if ($idea_id) {
        update_post_meta($idea_id, '_idea_name', $name);
        update_post_meta($idea_id, '_idea_email', $email);
        update_post_meta($idea_id, '_idea_date_flexibility', $date_flexibility);
        update_post_meta($idea_id, '_idea_target', $target);
        update_post_meta($idea_id, '_idea_text', $idea_text);
        update_post_meta($idea_id, '_idea_resources', $resources);
        update_post_meta($idea_id, '_idea_help_interest', $help_interest);
        update_post_meta($idea_id, '_idea_status', 'pending');
        
        // Send email notification - get email from option, fallback to default
        $notification_email = get_option('ivy_idea_notification_email', 'jessiel@ivycomputer.com');
        $subject = 'New Employee Idea Submitted';
        $message = "New idea submission received!\n\n";
        $message .= "From: $name ($email)\n\n";
        $message .= "Date Flexibility: $date_flexibility\n";
        $message .= "Target: $target\n";
        $message .= "Willing to Help: $help_interest\n\n";
        $message .= "The Idea:\n$idea_text\n\n";
        if ($resources) {
            $message .= "Resources:\n$resources\n\n";
        }
        $message .= "View submission in admin: " . admin_url('post.php?post=' . $idea_id . '&action=edit');
        
        wp_mail($notification_email, $subject, $message);
    }
    
    // Redirect back with success message
    wp_redirect(add_query_arg('idea_submitted', 'success', wp_get_referer()));
    exit;
}

/**
 * Shortcode: [ivy_submit_idea]
 * Display Idea Submission Form
 */
add_shortcode('ivy_submit_idea', function() {
    $current_user = wp_get_current_user();
    
    ob_start();
    ?>
    <div class="ivy-idea-submission-form" style="background: #fff; border-radius: 8px; padding: 25px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin: 20px 0; max-width: 800px;">
        <h2 style="color: #2271b1; margin: 0 0 10px 0; font-size: 1.5rem;">💡 Submit Your Ideas</h2>
        <p style="color: #666; margin-bottom: 25px; font-size: 0.95rem;">
            Have an idea for a fun employee engagement activity or FOOLS initiative? We'd love to hear from you!
        </p>
        
        <?php if (isset($_GET['idea_submitted']) && $_GET['idea_submitted'] === 'success'): ?>
            <div style="background: #d4edda; border: 1px solid #c3e6cb; color: #155724; padding: 20px; border-radius: 8px; margin-bottom: 20px; text-align: center;">
                <h3 style="margin: 0 0 10px 0;">✅ Thank You!</h3>
                <p style="margin: 0;">Your idea has been submitted successfully. We appreciate your creativity and enthusiasm!</p>
            </div>
        <?php elseif ($current_user->ID > 0): ?>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" style="max-width: 100%;">
                <input type="hidden" name="action" value="submit_employee_idea">
                <input type="hidden" name="idea_name" value="<?php echo esc_attr($current_user->display_name); ?>">
                <input type="hidden" name="idea_email" value="<?php echo esc_attr($current_user->user_email); ?>">
                <?php wp_nonce_field('submit_employee_idea', 'idea_submission_nonce'); ?>
                
                <div style="margin-bottom: 15px; padding: 12px; background: #e8f4f8; border-radius: 4px; border-left: 3px solid #2271b1;">
                    <p style="margin: 0; color: #333; font-size: 0.95rem;">
                        <strong>Submitting as:</strong> <?php echo esc_html($current_user->display_name); ?> (<?php echo esc_html($current_user->user_email); ?>)
                    </p>
                </div>
                
                <div style="background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 20px;">
                    <h3 style="margin: 0 0 15px 0; color: #333; font-size: 1.1rem;">About Your Idea</h3>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 5px; color: #333; font-size: 0.95rem;">Is this for a specific date or is it flexible? *</label>
                        <select name="idea_date_flexibility" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; background: #fff; color: #333;">
                            <option value="">Select...</option>
                            <option value="Specific Date">Specific Date</option>
                            <option value="Flexible">Flexible</option>
                            <option value="Not Sure">Not Sure</option>
                        </select>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 5px; color: #333; font-size: 0.95rem;">Who is this idea for? *</label>
                        <select name="idea_target" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; background: #fff; color: #333;">
                            <option value="">Select...</option>
                            <option value="Employee Engagement">Employee Engagement</option>
                            <option value="Fools">Fools</option>
                        </select>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 5px; color: #333; font-size: 0.95rem;">What's your idea? *</label>
                        <textarea name="idea_text" rows="5" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; background: #fff; color: #333;" placeholder="Describe your idea in detail..."></textarea>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 5px; color: #333; font-size: 0.95rem;">Resources Needed (optional)</label>
                        <textarea name="idea_resources" rows="3" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; background: #fff; color: #333;" placeholder="Links, materials, costs, etc."></textarea>
                    </div>
                    
                    <div style="margin-bottom: 15px;">
                        <label style="display: block; font-weight: bold; margin-bottom: 5px; color: #333; font-size: 0.95rem;">Are you interested in helping to bring this idea to life? *</label>
                        <select name="idea_help_interest" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; background: #fff; color: #333;">
                            <option value="">Select...</option>
                            <option value="Yes, I'd love to help!">Yes, I'd love to help!</option>
                            <option value="Maybe, depending on the commitment">Maybe, depending on the commitment</option>
                            <option value="Just sharing the idea">Just sharing the idea</option>
                        </select>
                    </div>
                </div>
                
                <button type="submit" style="background: #2271b1; color: #fff; padding: 12px 30px; border: none; border-radius: 6px; font-size: 1rem; font-weight: bold; cursor: pointer; width: 100%;">
                    Submit Your Idea
                </button>
            </form>
        <?php else: ?>
            <div style="background: #fff3cd; border: 1px solid #ffc107; color: #856404; padding: 20px; border-radius: 6px; text-align: center;">
                <p style="margin: 0;">Please <a href="<?php echo wp_login_url(get_permalink()); ?>" style="color: #2271b1; font-weight: bold;">log in</a> to submit an idea.</p>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
});