<?php
/**
 * Shortcodes: [ivy_leaf] / [ivy_leaf_daily] / [ivy_leaf_actions]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_leaf_combined_shortcode() {
    if (!is_user_logged_in()) return 'Please log in to participate.';

    $current_user = wp_get_current_user();
    $board_url    = home_url('/index.php/leaf-board/');
    $day_of_week  = (int) current_time('N');

    if ($day_of_week > 5) {
        $leaf_html = '<div class="daily-leaf-container"><div class="daily-leaf" style="opacity:0.8;"><h3>Daily Leaf</h3><h2>Taking a weekend break!</h2><blockquote class="ivy-quote">"Check back on Monday morning for our next spotlighted Ivy Leaf."</blockquote></div></div>';
    } else {
        $today         = current_time('Y-m-d');
        $current_daily = get_option('ivy_daily_leaf_data');
        $used_leaves   = get_option('ivy_used_leaves', []);
        $needs_new     = false;

        if (!$current_daily || $current_daily['date'] !== $today) {
            $needs_new = true;
        } else {
            $check = get_post($current_daily['post_id']);
            if (!$check || $check->post_status !== 'publish') $needs_new = true;
        }

        if ($needs_new) {
            $args  = ['post_type' => 'ivy_leaf', 'post_status' => 'publish', 'posts_per_page' => 1, 'post__not_in' => $used_leaves, 'orderby' => 'rand'];
            $query = new WP_Query($args);
            if (!$query->have_posts() && !empty($used_leaves)) {
                update_option('ivy_used_leaves', []);
                $args['post__not_in'] = [];
                $query = new WP_Query($args);
            }
            if ($query->have_posts()) {
                $query->the_post();
                $new_id        = get_the_ID();
                $current_daily = ['date' => $today, 'post_id' => $new_id];
                update_option('ivy_daily_leaf_data', $current_daily);
                $used_leaves[] = $new_id;
                update_option('ivy_used_leaves', $used_leaves);
                update_post_meta($new_id, '_display_count', (int) get_post_meta($new_id, '_display_count', true) + 1);
            } else {
                return '';
            }
            wp_reset_postdata();
        }

        $post           = get_post($current_daily['post_id']);
        $display_sender = (get_post_meta($post->ID, '_is_anonymous', true) === '1') ? 'Anonymous' : get_post_meta($post->ID, '_sender_name', true);

        ob_start(); ?>
        <div class="daily-leaf-container"><div class="daily-leaf"><h3>Daily Leaf</h3><h2>To: <?php echo esc_html($post->post_title); ?></h2><blockquote class="ivy-quote">"<?php echo wp_kses_post($post->post_content); ?>"</blockquote><p class="leaf-meta">— From <?php echo esc_html($display_sender); ?></p></div></div>
        <?php
        $leaf_html = ob_get_clean();
    }

    ob_start(); ?>
    <?php echo $leaf_html; ?>

    <div class="ivy-actions-row" style="display:flex;gap:10px;justify-content:center;width:100%;max-width:500px;margin:20px auto;">
        <button id="ivy-open-modal" class="ivy-main-btn" style="flex:1;white-space:nowrap;">🍃 Submit a Leaf</button>
        <a href="<?php echo esc_url($board_url); ?>" class="ivy-main-btn" style="flex:1;text-decoration:none;text-align:center;white-space:nowrap;display:flex;align-items:center;justify-content:center;background:#1b5e20;">View Leaf Board</a>
    </div>

    <div id="ivy-success-toast" class="ivy-toast" style="display:none;">🍃 Your Ivy Leaf has been submitted!</div>

    <div id="ivy-modal" class="ivy-modal-overlay">
        <div class="ivy-modal-content">
            <span id="ivy-close-modal" class="ivy-close">&times;</span>
            <h3>Submit an Ivy Leaf</h3>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" id="ivy-leaf-form">
                <?php wp_nonce_field('submit_ivy_leaf_action', 'ivy_nonce'); ?>
                <input type="hidden" name="action" value="process_ivy_leaf">
                <div style="margin:0 0 1em;"><label>Who are you recognizing?</label><br><?php echo str_replace( 'class="ivy-lp"', 'class="ivy-lp" data-required', ivy_leaf_picker_html( 'leaf_recipients' ) ); ?></div>
                <p><label>From:</label><br><input type="text" id="ivy_sender_field" name="sender_name" value="<?php echo esc_attr($current_user->display_name); ?>" required style="width:100%;"></p>
                <p><label><input type="checkbox" id="ivy_anon_check" name="is_anonymous" value="1"> Submit Anonymously</label></p>
                <p><label>Why do they deserve a leaf?</label><br><textarea name="leaf_content" rows="5" style="width:100%;" required></textarea></p>
                <button type="submit" class="ivy-submit-btn">Submit</button>
            </form>
        </div>
    </div>
    <?php echo ivy_leaf_picker_assets(); ?>

    <script>
    (function() {
        var modal       = document.getElementById('ivy-modal'),
            btn         = document.getElementById('ivy-open-modal'),
            span        = document.getElementById('ivy-close-modal'),
            anonCheck   = document.getElementById('ivy_anon_check'),
            senderField = document.getElementById('ivy_sender_field'),
            form        = document.getElementById('ivy-leaf-form');

        if (anonCheck) {
            anonCheck.addEventListener('change', function() {
                if (this.checked) {
                    senderField.dataset.orig = senderField.value;
                    senderField.value        = 'Anonymous';
                    senderField.readOnly     = true;
                } else {
                    senderField.value    = senderField.dataset.orig || '<?php echo esc_js($current_user->display_name); ?>';
                    senderField.readOnly = false;
                }
            });
        }

        if (form) {
            form.addEventListener('submit', function(e) {
                var submitBtn = this.querySelector('.ivy-submit-btn');
                if (submitBtn.disabled) { e.preventDefault(); return false; }
                submitBtn.disabled    = true;
                submitBtn.textContent = 'Submitting...';
                submitBtn.style.opacity = '0.6';
            });
        }

        if (btn)  btn.onclick  = function() { modal.classList.add('open'); };
        if (span) span.onclick = function() { modal.classList.remove('open'); };

        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('leaf_success') === 'true') {
            var toast = document.getElementById('ivy-success-toast');
            toast.style.display = 'block';
            setTimeout(function() { toast.classList.add('show-toast'); }, 100);
            setTimeout(function() { toast.classList.remove('show-toast'); }, 4000);
        }
    })();
    </script>
    <?php
    return ob_get_clean();
}

// ivy_leaf_daily and ivy_leaf_actions were also registered here, pointing at
// this same combined function — but features/leaves/shortcodes/ already
// registers those two tags with its own (different) implementations, and
// since 'leaves' loads after 'dashboard', those always won. Removed the
// duplicate registrations here (2026-09-22) so this file only owns the tag
// it's actually the source of truth for.
add_shortcode('ivy_leaf', 'ivy_leaf_combined_shortcode');
