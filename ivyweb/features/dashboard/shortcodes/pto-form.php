<?php
/**
 * Shortcode: [ivy_pto_form] — Emergency PTO Request Form
 *
 * Managers shown in the form's dropdown are pulled live from anyone with
 * the "manager" WordPress role — no admin config page anymore. (Removed
 * 2026-09-22: the old "PTO Managers" admin page under Manager Menu let
 * Jeff hand-pick a subset of managers, a holdover from when EAs also held
 * the manager role and needed to be excluded. That's no longer the case,
 * so anyone in the manager role is eligible by default.)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_pto_form', function() {
    if (is_admin()) return '';

    $managers = get_users(['role' => 'manager', 'orderby' => 'display_name']);
    if (empty($managers)) {
        return '<p><em>The PTO request form is not yet configured. Please contact HR.</em></p>';
    }

    $current_user  = wp_get_current_user();
    $prefill_name  = is_user_logged_in() ? $current_user->display_name : '';
    $prefill_email = is_user_logged_in() ? $current_user->user_email   : '';

    ob_start(); ?>
    <div class="ivy-pto-wrap" style="max-width:640px;">
        <div style="background:#fff8e1;border-left:4px solid #ffc107;padding:14px 18px;border-radius:4px;margin-bottom:24px;font-size:0.95rem;line-height:1.6;">
            <strong>Emergency PTO Eligibility Notice:</strong><br>
            Emergency PTO is available for unexpected situations requiring immediate time off. Please ensure you have sufficient PTO balance before submitting. This form notifies your manager and HR directly.
        </div>
        <div id="ivy-pto-success" style="display:none;background:#d4edda;color:#155724;border:1px solid #c3e6cb;padding:15px;border-radius:6px;margin-bottom:15px;">
            ✅ Your PTO request has been submitted. Your manager and HR have been notified, and a confirmation has been sent to your email.
        </div>
        <div id="ivy-pto-error" style="display:none;background:#f8d7da;color:#721c24;border:1px solid #f5c6cb;padding:15px;border-radius:6px;margin-bottom:15px;"></div>
        <div style="display:flex;flex-direction:column;gap:16px;">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Your Name *</label>
                    <input type="text" id="pto-name" value="<?php echo esc_attr($prefill_name); ?>" <?php echo $prefill_name ? 'readonly style="background:#f9f9f9;color:#666;"' : ''; ?> placeholder="Full name" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Your Email *</label>
                    <input type="email" id="pto-email" value="<?php echo esc_attr($prefill_email); ?>" <?php echo $prefill_email ? 'readonly style="background:#f9f9f9;color:#666;"' : ''; ?> placeholder="your@email.com" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;">
                </div>
            </div>
            <div>
                <label style="display:block;font-weight:600;margin-bottom:4px;">Your Manager *</label>
                <select id="pto-manager" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;">
                    <option value="">— Select your manager —</option>
                    <?php foreach ($managers as $m): ?>
                        <option value="<?php echo esc_attr($m->ID); ?>"><?php echo esc_html($m->display_name); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Hours Requested *</label>
                    <input type="number" id="pto-hours" min="1" max="40" placeholder="e.g. 8" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;">
                </div>
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:4px;">Return Date *</label>
                    <input type="date" id="pto-return-date" style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;">
                </div>
            </div>
            <div>
                <label style="display:block;font-weight:600;margin-bottom:4px;">Return Schedule</label>
                <input type="text" id="pto-return-schedule" placeholder="e.g. Full day, After 1pm, etc." style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;">
            </div>
            <div>
                <label style="display:block;font-weight:600;margin-bottom:4px;">Reason *</label>
                <textarea id="pto-reason" rows="4" placeholder="Please briefly describe the reason for your emergency PTO request." style="width:100%;padding:8px 12px;border:1px solid #ddd;border-radius:4px;box-sizing:border-box;resize:vertical;"></textarea>
            </div>
            <div>
                <button id="ivy-pto-submit" style="background:var(--ivy-action,#0073aa);color:#fff;border:none;padding:10px 28px;border-radius:4px;cursor:pointer;font-weight:600;font-size:1rem;">Submit PTO Request</button>
            </div>
        </div>
    </div>
    <script>
    jQuery(document).ready(function($) {
        $('#ivy-pto-submit').on('click', function() {
            var name         = $.trim($('#pto-name').val());
            var email        = $.trim($('#pto-email').val());
            var manager_id   = $('#pto-manager').val();
            var hours        = $.trim($('#pto-hours').val());
            var return_date  = $('#pto-return-date').val();
            var return_sched = $.trim($('#pto-return-schedule').val());
            var reason       = $.trim($('#pto-reason').val());
            $('#ivy-pto-error').hide();
            if (!name || !email || !manager_id || !hours || !return_date || !reason) {
                $('#ivy-pto-error').text('Please fill in all required fields.').show(); return;
            }
            var $btn = $(this).prop('disabled', true).text('Submitting...');
            $.post('<?php echo esc_js(admin_url('admin-ajax.php')); ?>', {
                action: 'ivy_submit_emergency_pto', nonce: '<?php echo wp_create_nonce('ivy_pto_nonce'); ?>',
                pto_name: name, pto_email: email, pto_manager_id: manager_id,
                pto_hours: hours, pto_return_date: return_date, pto_return_sched: return_sched, pto_reason: reason
            }, function(response) {
                $btn.prop('disabled', false).text('Submit PTO Request');
                if (response.success) {
                    $('#ivy-pto-success').show();
                    $('#pto-manager').val('');
                    $('#pto-hours, #pto-return-date, #pto-return-schedule, #pto-reason').val('');
                    $('html, body').animate({ scrollTop: $('#ivy-pto-success').offset().top - 40 }, 400);
                } else {
                    $('#ivy-pto-error').text(response.data || 'Submission failed. Please try again.').show();
                }
            });
        });
    });
    </script>
    <?php
    return ob_get_clean();
});

add_action('wp_ajax_ivy_submit_emergency_pto',        'ivy_handle_emergency_pto_submission');
add_action('wp_ajax_nopriv_ivy_submit_emergency_pto', 'ivy_handle_emergency_pto_submission');

function ivy_handle_emergency_pto_submission() {
    if (!check_ajax_referer('ivy_pto_nonce', 'nonce', false)) wp_send_json_error('Security check failed.');
    $name         = sanitize_text_field($_POST['pto_name']         ?? '');
    $email        = sanitize_email($_POST['pto_email']             ?? '');
    $manager_id   = absint($_POST['pto_manager_id']                ?? 0);
    $hours        = absint($_POST['pto_hours']                     ?? 0);
    $return_date  = sanitize_text_field($_POST['pto_return_date']  ?? '');
    $return_sched = sanitize_text_field($_POST['pto_return_sched'] ?? '');
    $reason       = sanitize_textarea_field($_POST['pto_reason']   ?? '');
    if (!$name || !$email || !$manager_id || !$hours || !$return_date || !$reason) wp_send_json_error('Please fill in all required fields.');
    $manager = get_userdata($manager_id);
    if (!$manager || !in_array('manager', (array) $manager->roles, true)) wp_send_json_error('Invalid manager selection.');
    $hr_email     = 'hr@ivycomputer.com';
    $fin_email    = 'jessica@ivycomputer.com';
    $subject      = "Emergency PTO Request — {$name}";
    $return_label = $return_sched ? "{$return_date} ({$return_sched})" : $return_date;
    $body = "An emergency PTO request has been submitted.\n\nEmployee:    {$name}\nEmail:       {$email}\nHours:       {$hours}\nReturn Date: {$return_label}\nReason:\n{$reason}\n";
    wp_mail($manager->user_email, $subject, $body);
    wp_mail($hr_email,  $subject, $body);
    wp_mail($fin_email, $subject, $body);
    wp_mail($email, 'Your Emergency PTO Request Has Been Submitted',
        "Hi {$name},\n\nYour emergency PTO request has been submitted and your manager ({$manager->display_name}) and HR have been notified.\n\nDetails:\nHours: {$hours}\nReturn Date: {$return_label}\nReason: {$reason}\n\nIf you have questions, please reach out to HR directly.");
    wp_send_json_success();
}
