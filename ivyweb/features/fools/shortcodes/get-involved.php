<?php
/**
 * Shortcodes: Get Involved Card (Committees & Clubs)
 */

if (!defined('ABSPATH')) exit;

// =============================================================================
// 1. ADMIN SETTINGS — Ivy Fools > Get Involved Settings
// =============================================================================

add_action('admin_menu', function() {
    add_submenu_page(
        'ivy-get-involved-hub',
        'Get Involved Settings',
        'Get Involved Settings',
        'manage_ivy_fools',
        'ivyweb-get-involved-settings',
        'ivyweb_gi_settings_page'
    );
}, 20);

function ivyweb_gi_settings_page() {
    if (isset($_POST['ivyweb_gi_nonce']) && wp_verify_nonce($_POST['ivyweb_gi_nonce'], 'ivyweb_gi_save')) {
        update_option('ivyweb_gi_suggest_text',  wp_kses_post($_POST['ivyweb_gi_suggest_text'] ?? ''));
        update_option('ivyweb_gi_suggest_email', sanitize_email($_POST['ivyweb_gi_suggest_email'] ?? ''));
        echo '<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>';
    }
    $text  = get_option('ivyweb_gi_suggest_text',  "Have an idea for a new club or activity? Whether it's meeting up regularly or just throwing together a plan every now and again, we'd love to hear it! Fill out the form below.");
    $email = get_option('ivyweb_gi_suggest_email', 'jessiel@ivycomputer.com');
    ?>
    <div class="wrap" style="max-width:700px;">
        <h1>Get Involved — Suggest a Club Settings</h1>
        <p>Controls the "Suggest a Club" section at the bottom of the <code>[ivy_get_involved]</code> card.</p>
        <form method="post" style="margin-top:20px;">
            <?php wp_nonce_field('ivyweb_gi_save', 'ivyweb_gi_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th><label for="ivyweb_gi_suggest_text">Intro Text</label></th>
                    <td>
                        <textarea name="ivyweb_gi_suggest_text" id="ivyweb_gi_suggest_text" rows="5"
                            style="width:100%;font-size:13px;"><?php echo esc_textarea($text); ?></textarea>
                        <p class="description">Appears above the suggestion form. Basic HTML allowed.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ivyweb_gi_suggest_email">Recipient Email</label></th>
                    <td>
                        <input type="email" name="ivyweb_gi_suggest_email" id="ivyweb_gi_suggest_email"
                            value="<?php echo esc_attr($email); ?>" class="regular-text">
                        <p class="description">Submissions are emailed here.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Save Settings'); ?>
        </form>
    </div>
    <?php
}

// =============================================================================
// 2. AJAX — process suggestion form
// =============================================================================

add_action('wp_ajax_ivyweb_suggest_club',        'ivyweb_handle_club_suggestion');
add_action('wp_ajax_nopriv_ivyweb_suggest_club', 'ivyweb_handle_club_suggestion');

function ivyweb_handle_club_suggestion() {
    check_ajax_referer('ivyweb_suggest_club_nonce', 'nonce');

    $name      = sanitize_text_field($_POST['suggest_name']    ?? '');
    $idea      = sanitize_textarea_field($_POST['suggest_idea'] ?? '');
    $frequency = sanitize_text_field($_POST['suggest_freq']    ?? '');
    $person    = sanitize_text_field($_POST['suggest_person']  ?? '');

    if (!$name || !$idea) {
        wp_send_json_error('Please fill in the required fields.');
    }

    $to      = get_option('ivyweb_gi_suggest_email', 'jessiel@ivycomputer.com');
    $subject = 'New Club Suggestion: ' . $name;
    $body    = "A new club suggestion was submitted via the intranet.\n\n";
    $body   .= "Club / Activity Name: {$name}\n\n";
    $body   .= "Idea / Description:\n{$idea}\n\n";
    if ($frequency) $body .= "How Often: {$frequency}\n";
    if ($person)    $body .= "Submitted By: {$person}\n";

    $sent = wp_mail($to, $subject, $body);

    if ($sent) {
        wp_send_json_success('Thanks! Your suggestion has been sent.');
    } else {
        wp_send_json_error('There was a problem sending. Please email ' . esc_html($to) . ' directly.');
    }
}

// =============================================================================
// 3. SHORTCODE — [ivy_get_involved]
// =============================================================================

add_shortcode('ivy_get_involved', function() {

    $committees = new WP_Query([
        'post_type'      => 'involved_item',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    $clubs = new WP_Query([
        'post_type'      => 'club',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    $suggest_text  = get_option('ivyweb_gi_suggest_text', "Have an idea for a new club or activity? Fill out the form below and we'll look into adding it!");
    $suggest_nonce = wp_create_nonce('ivyweb_suggest_club_nonce');
    $ajax_url      = admin_url('admin-ajax.php');
    $current_user  = wp_get_current_user();
    $user_name     = $current_user->display_name ?? '';

    ob_start(); ?>

    <style>
    .ivy-dash-card.involved-theme{background-color:var(--blue-bg,#b3d9e8);overflow:visible !important;border-radius:var(--ivy-card-radius,12px);position:relative;}
    .involved-theme .dash-card-content{overflow:visible !important;position:relative;padding:var(--ivy-header-padding,70px) 20px 20px 20px;}
    .ivy-involved-section{margin-bottom:22px;}
    .ivy-involved-section h3{font-size:0.8rem;font-weight:800;text-transform:uppercase;margin:0 0 10px 0;letter-spacing:0.5px;color:var(--ivy-action,#2c3e50);}
    .ivy-committee-buttons,.ivy-club-buttons{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;}
    .ivy-committee-btn,.ivy-club-btn{background:var(--ivy-action,#2c3e50);color:#fff;padding:6px 12px;border:none;border-radius:6px;cursor:pointer;font-weight:600;font-size:0.85rem;transition:all 0.2s;}
    .ivy-committee-btn:hover,.ivy-club-btn:hover{opacity:0.9;transform:translateY(-1px);}
    .ivy-suggest-section{border-top:1px solid rgba(0,0,0,0.12);margin-top:20px;padding-top:16px;}
    .ivy-suggest-toggle{background:var(--ivy-action,#2c3e50);color:#fff;padding:7px 16px;border:none;border-radius:6px;cursor:pointer;font-size:0.85rem;font-weight:600;transition:all 0.2s;width:100%;}
    .ivy-suggest-toggle:hover{opacity:0.9;}
    .ivy-suggest-field{margin-bottom:11px;}
    .ivy-suggest-field label{display:block;font-size:12px;font-weight:700;color:#2c3e50;margin-bottom:3px;}
    .ivy-suggest-field input,.ivy-suggest-field textarea,.ivy-suggest-field select{width:100%;padding:7px 9px;border:1px solid rgba(0,0,0,0.18);border-radius:5px;font-size:13px;background:#fff;box-sizing:border-box;font-family:inherit;}
    .ivy-suggest-field textarea{resize:vertical;min-height:75px;}
    .ivy-suggest-submit{background:var(--ivy-action,#2c3e50);color:#fff;border:none;border-radius:6px;padding:7px 18px;font-size:13px;font-weight:700;cursor:pointer;}
    .ivy-suggest-submit:disabled{opacity:0.5;cursor:not-allowed;}
    .ivy-suggest-msg{margin-top:10px;font-size:13px;font-weight:600;padding:8px 12px;border-radius:5px;display:none;}
    .ivy-suggest-msg.success{background:#d1fae5;color:#065f46;}
    .ivy-suggest-msg.error{background:#fee2e2;color:#991b1b;}
    .ivy-modal{display:none;position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.7);z-index:10000;justify-content:center;align-items:center;}
    .ivy-modal.open{display:flex;}
    .ivy-modal-content{background:#fff;padding:30px;border-radius:12px;max-width:600px;width:90%;position:relative;max-height:90vh;overflow-y:auto;color:#333;}
    .ivy-modal-close{position:absolute;top:10px;right:20px;font-size:28px;cursor:pointer;color:#666;}
    </style>

    <div class="ivy-dash-card involved-theme">
        <div class="ivy-section-title">Get Involved</div>
        <div class="dash-card-content">

            <div class="ivy-involved-section">
                <h3>Committees &amp; Sign-Ups</h3>
                <?php if ($committees->have_posts()): ?>
                    <div class="ivy-committee-buttons">
                        <?php while ($committees->have_posts()): $committees->the_post(); ?>
                            <button class="ivy-committee-btn committee-link" data-id="<?php echo get_the_ID(); ?>"><?php the_title(); ?></button>
                        <?php endwhile; wp_reset_postdata(); ?>
                    </div>
                <?php else: ?>
                    <p style="font-size:0.9rem;">No committees available.</p>
                <?php endif; ?>
            </div>

            <div class="ivy-involved-section">
                <h3>Employee Clubs</h3>
                <?php if ($clubs->have_posts()): ?>
                    <div class="ivy-club-buttons">
                        <?php while ($clubs->have_posts()): $clubs->the_post(); ?>
                            <button class="ivy-club-btn club-link" data-id="<?php echo get_the_ID(); ?>"><?php the_title(); ?></button>
                        <?php endwhile; wp_reset_postdata(); ?>
                    </div>
                <?php else: ?>
                    <p style="font-size:0.9rem;">No clubs yet.</p>
                <?php endif; ?>
            </div>

            <div class="ivy-suggest-section">
                <button class="ivy-suggest-toggle" onclick="ivyOpenSuggestModal()">&#128161; Idea for a New Club?</button>
            </div>

        </div>
    </div>

    <!-- Suggest a Club Modal -->
    <div id="ivy-suggest-modal" class="ivy-modal ivy-involved-modal-overlay">
        <div class="ivy-modal-content">
            <span class="ivy-modal-close" onclick="ivyCloseSuggestModal()">&times;</span>
            <h2 style="margin-top:0;color:#2c3e50;">&#128161; Idea for a New Club?</h2>
            <p style="font-size:0.9rem;line-height:1.55;color:#555;margin-bottom:18px;"><?php echo wp_kses_post($suggest_text); ?></p>
            <div class="ivy-suggest-field">
                <label>Club / Activity Name *</label>
                <input type="text" id="ivy-suggest-name" placeholder="e.g. Book Club, Hiking Group&#8230;">
            </div>
            <div class="ivy-suggest-field">
                <label>Describe Your Idea *</label>
                <textarea id="ivy-suggest-idea" placeholder="What would this club or activity involve?"></textarea>
            </div>
            <div class="ivy-suggest-field">
                <label>Your Name</label>
                <input type="text" id="ivy-suggest-person" value="<?php echo esc_attr($user_name); ?>">
            </div>
            <button class="ivy-suggest-submit" id="ivy-suggest-btn" onclick="ivySubmitSuggestion()">Send Suggestion</button>
            <div class="ivy-suggest-msg" id="ivy-suggest-msg"></div>
        </div>
    </div>

    <?php
    $committees->rewind_posts();
    while ($committees->have_posts()): $committees->the_post();
        $id = get_the_ID();
        $org     = get_post_meta($id, '_ivy_organizer', true);
        $email   = get_post_meta($id, '_ivy_email',     true);
        $details = get_post_meta($id, '_ivy_details',   true);
    ?>
        <div id="modal-committee-<?php echo $id; ?>" class="ivy-modal ivy-involved-modal-overlay">
            <div class="ivy-modal-content">
                <span class="ivy-modal-close close-ivy-modal">&times;</span>
                <h2 style="margin-top:0;color:#2c3e50;"><?php the_title(); ?></h2>
                <?php if ($details): ?><div style="margin-bottom:20px;line-height:1.5;"><?php echo wp_kses_post($details); ?></div><?php endif; ?>
                <?php if ($org || $email): ?>
                    <div style="border-top:1px solid #ddd;padding-top:15px;">
                        <p style="margin:0;font-weight:700;">Contact Information</p>
                        <?php if ($org):   ?><p style="margin:5px 0;">Contact: <?php echo esc_html($org); ?></p><?php endif; ?>
                        <?php if ($email): ?><p style="margin:5px 0;">Email: <a href="mailto:<?php echo esc_attr($email); ?>" style="color:var(--ivy-action,#2c3e50);"><?php echo esc_html($email); ?></a></p><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endwhile; wp_reset_postdata(); ?>

    <?php
    $clubs->rewind_posts();
    while ($clubs->have_posts()): $clubs->the_post();
        $id   = get_the_ID();
        $day  = get_post_meta($id, '_ivy_day',       true);
        $time = get_post_meta($id, '_ivy_time',      true);
        $freq = get_post_meta($id, '_ivy_frequency', true);
        $loc  = get_post_meta($id, '_ivy_location',  true);
        $org  = get_post_meta($id, '_ivy_organizer', true);
        $em   = get_post_meta($id, '_ivy_email',     true);
        $det  = get_post_meta($id, '_ivy_details',   true);
    ?>
        <div id="modal-<?php echo $id; ?>" class="ivy-modal ivy-involved-modal-overlay">
            <div class="ivy-modal-content">
                <span class="ivy-modal-close close-ivy-modal">&times;</span>
                <h2 style="margin-top:0;color:#2c3e50;"><?php the_title(); ?></h2>
                <?php if ($day || $time || $freq || $loc): ?>
                    <div style="background:#f4f7f9;padding:15px;border-radius:8px;margin-bottom:20px;">
                        <?php if ($day && $day !== 'None'): ?><p style="margin:5px 0;"><strong>Day:</strong> <?php echo esc_html($day); ?></p><?php endif; ?>
                        <?php if ($time): ?><p style="margin:5px 0;"><strong>Time:</strong> <?php echo esc_html(date('g:i A', strtotime($time))); ?></p><?php endif; ?>
                        <?php if ($freq): ?><p style="margin:5px 0;"><strong>Frequency:</strong> <?php echo esc_html($freq); ?></p><?php endif; ?>
                        <?php if ($loc):  ?><p style="margin:5px 0;"><strong>Location:</strong> <?php echo esc_html($loc); ?></p><?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($det): ?><div style="margin-bottom:20px;line-height:1.5;"><?php echo wp_kses_post($det); ?></div><?php endif; ?>
                <?php if ($org || $em): ?>
                    <div style="border-top:1px solid #ddd;padding-top:15px;">
                        <p style="margin:0;font-weight:700;">Contact Information</p>
                        <?php if ($org): ?><p style="margin:5px 0;">Organizer: <?php echo esc_html($org); ?></p><?php endif; ?>
                        <?php if ($em):  ?><p style="margin:5px 0;">Email: <a href="mailto:<?php echo esc_attr($em); ?>" style="color:var(--ivy-action,#2c3e50);"><?php echo esc_html($em); ?></a></p><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endwhile; wp_reset_postdata(); ?>

    <script>
    var ivySuggestAjax  = <?php echo json_encode($ajax_url); ?>;
    var ivySuggestNonce = <?php echo json_encode($suggest_nonce); ?>;

    function ivyOpenSuggestModal() {
        document.getElementById('ivy-suggest-modal').classList.add('open');
        setTimeout(function() { document.getElementById('ivy-suggest-name').focus(); }, 50);
    }

    function ivyCloseSuggestModal() {
        document.getElementById('ivy-suggest-modal').classList.remove('open');
        document.getElementById('ivy-suggest-msg').style.display = 'none';
    }

    function ivySubmitSuggestion() {
        var name   = document.getElementById('ivy-suggest-name').value.trim();
        var idea   = document.getElementById('ivy-suggest-idea').value.trim();
        var person = document.getElementById('ivy-suggest-person').value.trim();
        var btn    = document.getElementById('ivy-suggest-btn');
        var msg    = document.getElementById('ivy-suggest-msg');

        if (!name || !idea) {
            msg.className = 'ivy-suggest-msg error';
            msg.textContent = 'Please fill in the club name and description.';
            msg.style.display = 'block';
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Sending\u2026';
        msg.style.display = 'none';

        var fd = new FormData();
        fd.append('action',         'ivyweb_suggest_club');
        fd.append('nonce',          ivySuggestNonce);
        fd.append('suggest_name',   name);
        fd.append('suggest_idea',   idea);
        fd.append('suggest_person', person);

        fetch(ivySuggestAjax, { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(resp) {
                btn.disabled = false;
                btn.textContent = 'Send Suggestion';
                msg.style.display = 'block';
                if (resp.success) {
                    msg.className = 'ivy-suggest-msg success';
                    msg.textContent = resp.data;
                    document.getElementById('ivy-suggest-name').value = '';
                    document.getElementById('ivy-suggest-idea').value = '';
                    setTimeout(ivyCloseSuggestModal, 2200);
                } else {
                    msg.className = 'ivy-suggest-msg error';
                    msg.textContent = resp.data || 'Something went wrong. Please try again.';
                }
            })
            .catch(function() {
                btn.disabled = false;
                btn.textContent = 'Send Suggestion';
                msg.className = 'ivy-suggest-msg error';
                msg.textContent = 'Connection error. Please try again.';
                msg.style.display = 'block';
            });
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.committee-link').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var modal = document.getElementById('modal-committee-' + this.getAttribute('data-id'));
                if (modal) modal.classList.add('open');
            });
        });
        document.querySelectorAll('.club-link').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var modal = document.getElementById('modal-' + this.getAttribute('data-id'));
                if (modal) modal.classList.add('open');
            });
        });
        // Club/committee modals: close on the × or a click on the backdrop
        // (this used to live in assets/js/main-logic.js)
        document.querySelectorAll('.ivy-involved-modal-overlay').forEach(function(modal) {
            modal.addEventListener('click', function(e) {
                if (e.target === modal || e.target.classList.contains('close-ivy-modal')) modal.classList.remove('open');
            });
        });
        document.getElementById('ivy-suggest-modal').addEventListener('click', function(e) {
            if (e.target === this) ivyCloseSuggestModal();
        });
    });
    </script>

    <?php return ob_get_clean();
});