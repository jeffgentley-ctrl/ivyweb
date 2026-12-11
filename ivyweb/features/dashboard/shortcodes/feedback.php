<?php
/**
 * Shortcode: [ivy_feedback_form]
 * Admin page: IvyWeb Settings > Site Feedback
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('init', function() {
    register_post_type('ivy_feedback', [
        'labels'          => ['name' => 'Site Feedback', 'singular_name' => 'Feedback', 'all_items' => 'All Feedback', 'menu_name' => 'Site Feedback'],
        'public'          => false,
        'show_ui'         => false,
        'show_in_menu'    => false,
        'supports'        => ['title', 'editor', 'custom-fields'],
        'capability_type' => 'ivy_feedback',
        'map_meta_cap'    => true,
    ]);
    register_post_status('ivy_new',      ['label' => 'New',      'public' => false, 'show_in_admin_status_list' => true]);
    register_post_status('ivy_reviewed', ['label' => 'Reviewed', 'public' => false, 'show_in_admin_status_list' => true]);
    register_post_status('ivy_planned',  ['label' => 'Planned',  'public' => false, 'show_in_admin_status_list' => true]);
    register_post_status('ivy_closed',   ['label' => 'Closed',   'public' => false, 'show_in_admin_status_list' => true]);
});

add_action('admin_menu', function() {
    add_submenu_page('ivyweb-settings', 'Site Feedback', 'Site Feedback', 'ivy_admin_access', 'ivy-feedback', 'ivy_render_feedback_admin');
}, 13);

// The status-change + redirect used to live inside ivy_render_feedback_admin()
// itself, but by the time that render callback runs, WordPress has already
// sent the admin page's HTML (header/sidebar chrome) — calling
// wp_safe_redirect() (a header() call) at that point silently fails
// ("headers already sent"), and the immediate exit; left the content area
// blank. Handling it on admin_init instead runs before any output, so the
// redirect actually works. Found 2026-09-22 (Jeff: page goes blank on
// closing a feedback item).
add_action('admin_init', function() {
    if (($_GET['page'] ?? '') !== 'ivy-feedback') return;
    if (!isset($_GET['action'], $_GET['feedback_id'], $_GET['_wpnonce']) || $_GET['action'] !== 'change_status') return;
    if (!wp_verify_nonce($_GET['_wpnonce'], 'ivy_feedback_status')) return;

    $new_status  = sanitize_key($_GET['status'] ?? 'ivy_new');
    $allowed     = ['ivy_new', 'ivy_reviewed', 'ivy_planned', 'ivy_closed'];
    $feedback_id = absint($_GET['feedback_id']);
    if (in_array($new_status, $allowed) && $feedback_id) {
        wp_update_post(['ID' => $feedback_id, 'post_status' => $new_status]);
    }
    wp_safe_redirect(admin_url('admin.php?page=ivy-feedback'));
    exit;
});

function ivy_render_feedback_admin() {
    $filter_status   = sanitize_key($_GET['filter_status'] ?? '');
    $filter_category = sanitize_text_field($_GET['filter_category'] ?? '');
    $query_args = [
        'post_type'      => 'ivy_feedback',
        'posts_per_page' => 50,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'post_status'    => $filter_status ?: ['ivy_new', 'ivy_reviewed', 'ivy_planned', 'ivy_closed'],
    ];
    if ($filter_category) {
        $query_args['meta_query'] = [['key' => '_feedback_category', 'value' => $filter_category]];
    }

    $items         = get_posts($query_args);
    $status_labels = ['' => 'All', 'ivy_new' => 'New', 'ivy_reviewed' => 'Reviewed', 'ivy_planned' => 'Planned', 'ivy_closed' => 'Closed'];
    $status_colors = ['ivy_new' => '#2196F3', 'ivy_reviewed' => '#FF9800', 'ivy_planned' => '#9C27B0', 'ivy_closed' => '#9E9E9E'];
    $categories    = ['Feature Request', 'General Feedback', 'Content Suggestion'];
    ?>
    <div class="wrap">
        <h1>Site Feedback</h1>
        <div style="margin:15px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
            <?php foreach ($status_labels as $slug => $label):
                $url    = add_query_arg(['page' => 'ivy-feedback', 'filter_status' => $slug], admin_url('admin.php'));
                $active = ($filter_status === $slug);
            ?>
                <a href="<?php echo esc_url($url); ?>" style="padding:6px 14px;background:<?php echo $active ? '#2c3e50' : '#eee'; ?>;color:<?php echo $active ? '#fff' : '#333'; ?>;border-radius:20px;text-decoration:none;font-size:0.85rem;font-weight:600;"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
            <select onchange="window.location=this.value" style="margin-left:10px;">
                <option value="<?php echo esc_url(add_query_arg(['page' => 'ivy-feedback', 'filter_status' => $filter_status, 'filter_category' => ''], admin_url('admin.php'))); ?>">All Categories</option>
                <?php foreach ($categories as $cat):
                    $url = add_query_arg(['page' => 'ivy-feedback', 'filter_status' => $filter_status, 'filter_category' => $cat], admin_url('admin.php'));
                ?>
                    <option value="<?php echo esc_url($url); ?>" <?php selected($filter_category, $cat); ?>><?php echo esc_html($cat); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (empty($items)): ?>
            <p>No feedback found.</p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped" style="margin-top:10px;">
                <thead>
                    <tr><th style="width:140px;">Date</th><th style="width:160px;">From</th><th style="width:160px;">Category</th><th>Feedback</th><th style="width:100px;">Status</th><th style="width:200px;">Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item):
                        $status   = $item->post_status;
                        $color    = $status_colors[$status] ?? '#999';
                        $label    = $status_labels[$status] ?? $status;
                        $from     = get_post_meta($item->ID, '_feedback_name', true);
                        $email    = get_post_meta($item->ID, '_feedback_email', true);
                        $category = get_post_meta($item->ID, '_feedback_category', true);
                    ?>
                    <tr>
                        <td><?php echo get_the_date('M j, Y g:ia', $item); ?></td>
                        <td><?php echo esc_html($from); ?><?php if ($email): ?><br><a href="mailto:<?php echo esc_attr($email); ?>" style="font-size:0.8rem;"><?php echo esc_html($email); ?></a><?php endif; ?></td>
                        <td><?php echo esc_html($category); ?></td>
                        <td><strong><?php echo esc_html($item->post_title); ?></strong><div style="color:#555;font-size:0.9rem;margin-top:4px;"><?php echo esc_html(wp_trim_words($item->post_content, 30)); ?></div></td>
                        <td><span style="background:<?php echo $color; ?>;color:#fff;padding:3px 10px;border-radius:20px;font-size:0.8rem;font-weight:600;"><?php echo esc_html($label); ?></span></td>
                        <td style="font-size:0.85rem;">
                            <?php foreach (['ivy_new' => 'New', 'ivy_reviewed' => 'Reviewed', 'ivy_planned' => 'Planned', 'ivy_closed' => 'Closed'] as $s => $l):
                                if ($s === $status) continue;
                                $action_url = wp_nonce_url(add_query_arg(['page' => 'ivy-feedback', 'action' => 'change_status', 'feedback_id' => $item->ID, 'status' => $s], admin_url('admin.php')), 'ivy_feedback_status');
                            ?>
                                <a href="<?php echo esc_url($action_url); ?>" style="margin-right:6px;"><?php echo esc_html($l); ?></a>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
}

add_shortcode('ivy_feedback_form', function() {
    if (is_admin()) return '';
    if (!is_user_logged_in()) return '<p>Please log in to submit feedback.</p>';
    $user       = wp_get_current_user();
    $categories = ['Feature Request', 'General Feedback', 'Content Suggestion'];
    ob_start(); ?>
    <div class="ivy-dash-card card-notes" style="border-radius:var(--ivy-card-radius,12px);background-color:var(--blue-bg,#b3d9e8);">
        <div class="ivy-section-title">IvyWeb Feedback</div>
        <div style="padding:var(--ivy-header-padding,70px) 20px 20px 20px;">
            <div id="ivy-feedback-success" style="display:none;background:#d4edda;color:#155724;border:1px solid #c3e6cb;padding:12px 15px;border-radius:6px;margin-bottom:15px;">✅ Thanks for your feedback! We'll review it soon.</div>
            <div id="ivy-feedback-error" style="display:none;background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;padding:12px 15px;border-radius:6px;margin-bottom:15px;"></div>
            <p style="margin:0 0 15px;font-size:0.95rem;">Have a suggestion or feature for the site?</p>
            <div style="display:flex;justify-content:center;">
                <button id="ivy-feedback-toggle" style="background:var(--ivy-action,#0073aa);color:#fff;border:none;padding:9px 20px;border-radius:var(--ivy-card-radius,4px);cursor:pointer;font-weight:600;font-size:0.95rem;">Submit Feedback</button>
            </div>
            <div id="ivy-feedback-form-wrap" style="display:none;margin-top:20px;border-top:1px solid rgba(0,0,0,0.1);padding-top:20px;">
                <div style="display:flex;flex-direction:column;gap:12px;">
                    <div><label style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Your Name</label><input type="text" value="<?php echo esc_attr($user->display_name); ?>" disabled style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;background:#f9f9f9;color:#666;box-sizing:border-box;"></div>
                    <div><label style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Category</label>
                        <select id="ivy-feedback-category" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;">
                            <option value="">— Select a category —</option>
                            <?php foreach ($categories as $cat): ?><option value="<?php echo esc_attr($cat); ?>"><?php echo esc_html($cat); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div><label style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Subject</label><input type="text" id="ivy-feedback-subject" placeholder="Brief summary of your feedback" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;"></div>
                    <div><label style="display:block;font-weight:600;margin-bottom:4px;font-size:0.9rem;">Details</label><textarea id="ivy-feedback-message" rows="4" placeholder="Tell us more..." style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;resize:vertical;"></textarea></div>
                    <div style="display:flex;gap:10px;align-items:center;">
                        <button id="ivy-feedback-submit" style="background:var(--ivy-action,#0073aa);color:#fff;border:none;padding:9px 20px;border-radius:var(--ivy-card-radius,4px);cursor:pointer;font-weight:600;">Send Feedback</button>
                        <button id="ivy-feedback-cancel" style="background:transparent;color:#666;border:1px solid #ccc;padding:9px 16px;border-radius:var(--ivy-card-radius,4px);cursor:pointer;">Cancel</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
    jQuery(document).ready(function($) {
        $('#ivy-feedback-toggle').on('click', function() { $('#ivy-feedback-form-wrap').slideDown(200); $(this).hide(); });
        $('#ivy-feedback-cancel').on('click', function() { $('#ivy-feedback-form-wrap').slideUp(200); $('#ivy-feedback-toggle').show(); $('#ivy-feedback-error').hide(); });
        $('#ivy-feedback-submit').on('click', function() {
            var category = $('#ivy-feedback-category').val();
            var subject  = $.trim($('#ivy-feedback-subject').val());
            var message  = $.trim($('#ivy-feedback-message').val());
            $('#ivy-feedback-error').hide();
            if (!category || !subject || !message) { $('#ivy-feedback-error').text('Please fill in all fields.').show(); return; }
            var $btn = $(this).prop('disabled', true).text('Submitting...');
            $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
                action: 'ivy_submit_feedback', nonce: '<?php echo wp_create_nonce('ivy_feedback_nonce'); ?>',
                feedback_category: category, feedback_subject: subject, feedback_message: message
            }, function(response) {
                $btn.prop('disabled', false).text('Send Feedback');
                if (response.success) { $('#ivy-feedback-form-wrap').slideUp(200); $('#ivy-feedback-toggle').show(); $('#ivy-feedback-success').show(); $('#ivy-feedback-category').val(''); $('#ivy-feedback-subject, #ivy-feedback-message').val(''); }
                else { $('#ivy-feedback-error').text(response.data || 'Submission failed.').show(); }
            });
        });
    });
    </script>
    <?php return ob_get_clean();
});

add_action('wp_ajax_ivy_submit_feedback', function() {
    if (!check_ajax_referer('ivy_feedback_nonce', 'nonce', false)) wp_send_json_error('Security check failed.');
    $user     = wp_get_current_user();
    $category = sanitize_text_field($_POST['feedback_category'] ?? '');
    $subject  = sanitize_text_field($_POST['feedback_subject']  ?? '');
    $message  = sanitize_textarea_field($_POST['feedback_message'] ?? '');
    $allowed_cats = ['Feature Request', 'General Feedback', 'Content Suggestion'];
    if (!$category || !$subject || !$message || !in_array($category, $allowed_cats)) wp_send_json_error('Please fill in all fields.');
    $post_id = wp_insert_post(['post_type' => 'ivy_feedback', 'post_status' => 'ivy_new', 'post_title' => $subject, 'post_content' => $message]);
    if (is_wp_error($post_id)) wp_send_json_error('Could not save feedback.');
    update_post_meta($post_id, '_feedback_name',     $user->display_name);
    update_post_meta($post_id, '_feedback_email',    $user->user_email);
    update_post_meta($post_id, '_feedback_category', $category);
    wp_mail(get_option('admin_email'), '[IvyWeb] New Feedback: ' . $subject,
        "From: {$user->display_name} ({$user->user_email})\nCategory: {$category}\nSubject: {$subject}\n\n{$message}\n\n" . admin_url('admin.php?page=ivy-feedback'));
    wp_send_json_success();
});
