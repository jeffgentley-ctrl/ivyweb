<?php
/**
 * Shortcode: [ivy_leaf_daily]      — unchanged original
 * Shortcode: [ivy_leaf_hub]        — new combined: daily card + actions + reactions
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'IVY_LEAF_EMOJIS', ['❤️', '🎉', '👏', '🌟', '🔥', '🏆', '💯', '💪', '👑', '🫶'] );

// ---------------------------------------------------------------------------
// 7. DAILY LEAF (original, unchanged)
// ---------------------------------------------------------------------------
add_shortcode('ivy_leaf_daily', 'ivy_leaf_daily_shortcode');
function ivy_leaf_daily_shortcode() {
    $day_of_week = (int)current_time('N');
    if ($day_of_week > 5) {
        return '<div class="daily-leaf-container"><div class="daily-leaf" style="opacity: 0.8;"><h3>Daily Leaf</h3><h2>Taking a weekend break!</h2><blockquote class="ivy-quote">"Check back on Monday morning for our next spotlighted Ivy Leaf."</blockquote></div></div>';
    }
    $today         = current_time('Y-m-d');
    $current_daily = get_option('ivy_daily_leaf_data');
    $used_leaves   = get_option('ivy_used_leaves', []);
    $needs_new     = false;
    if (!$current_daily || $current_daily['date'] !== $today) {
        $needs_new = true;
    } else {
        $check_post = get_post($current_daily['post_id']);
        if (!$check_post || $check_post->post_status !== 'publish') $needs_new = true;
    }
    if ($needs_new) {
        $query_args = ['post_type' => 'ivy_leaf', 'post_status' => 'publish', 'posts_per_page' => 1, 'post__not_in' => $used_leaves, 'orderby' => 'rand'];
        $query = new WP_Query($query_args);
        if (!$query->have_posts() && !empty($used_leaves)) {
            update_option('ivy_used_leaves', []);
            $query_args['post__not_in'] = [];
            $query = new WP_Query($query_args);
        }
        if ($query->have_posts()) {
            $query->the_post();
            $new_id        = get_the_ID();
            $current_daily = ['date' => $today, 'post_id' => $new_id];
            update_option('ivy_daily_leaf_data', $current_daily);
            $used_leaves[] = $new_id;
            update_option('ivy_used_leaves', $used_leaves);
            $count = (int)get_post_meta($new_id, '_display_count', true);
            update_post_meta($new_id, '_display_count', $count + 1);
        } else { return ""; }
        wp_reset_postdata();
    }
    $post           = get_post($current_daily['post_id']);
    $display_sender = (get_post_meta($post->ID, '_is_anonymous', true) === '1') ? 'Anonymous' : get_post_meta($post->ID, '_sender_name', true);
    ob_start(); ?>
    <div class="daily-leaf-container"><div class="daily-leaf"><h3>Daily Leaf</h3><h2>To: <?php echo esc_html($post->post_title); ?></h2><blockquote class="ivy-quote">"<?php echo wp_kses_post($post->post_content); ?>"</blockquote><p class="leaf-meta">— From <?php echo esc_html($display_sender); ?></p></div></div>
    <?php return ob_get_clean();
}

// ---------------------------------------------------------------------------
// AJAX: Emoji Reactions (only used by [ivy_leaf_hub])
// Uses numeric index to avoid emoji encoding issues
// ---------------------------------------------------------------------------
add_action('wp_ajax_ivy_leaf_react', 'ivy_leaf_react_handler');
function ivy_leaf_react_handler() {
    check_ajax_referer('ivy_leaf_reaction', 'nonce');
    if (!is_user_logged_in()) wp_send_json_error('Not logged in.');

    $post_id = absint($_POST['post_id'] ?? 0);
    $idx     = intval($_POST['emoji_idx'] ?? -1);
    $user_id = get_current_user_id();

    $allowed = IVY_LEAF_EMOJIS;

    if (!$post_id || $idx < 0 || $idx >= count($allowed)) wp_send_json_error('Invalid data.');
    if (get_post_type($post_id) !== 'ivy_leaf') wp_send_json_error('Invalid post.');

    $emoji     = $allowed[$idx];
    $raw       = get_post_meta($post_id, '_ivy_leaf_reactions', true);
    $raw_decoded = $raw ? json_decode($raw, true) : [];
    // Normalize all keys to integers (json_decode returns numeric string keys)
    $reactions = [];
    foreach ($raw_decoded as $k => $v) {
        $reactions[(int)$k] = $v;
    }

    // Find if user already has a reaction on this leaf
    $prev_idx = null;
    foreach ($reactions as $i => $users) {
        if (is_array($users) && in_array($user_id, $users, true)) {
            $prev_idx = (int)$i;
            break;
        }
    }

    $removed = false;

    if ($prev_idx !== null && $prev_idx == $idx) {
        // Same emoji clicked — remove it
        $key = array_search($user_id, $reactions[$idx], true);
        array_splice($reactions[$idx], $key, 1);
        if (empty($reactions[$idx])) unset($reactions[$idx]);
        $removed = true;
    } else {
        // Remove from previous emoji if switching
        if ($prev_idx !== null) {
            $key = array_search($user_id, $reactions[$prev_idx], true);
            array_splice($reactions[$prev_idx], $key, 1);
            if (empty($reactions[$prev_idx])) unset($reactions[$prev_idx]);
        }
        // Add to new emoji
        if (!isset($reactions[$idx]) || !is_array($reactions[$idx])) {
            $reactions[$idx] = [];
        }
        $reactions[$idx][] = $user_id;
    }

    update_post_meta($post_id, '_ivy_leaf_reactions', wp_json_encode($reactions));

    $count      = isset($reactions[$idx]) ? count($reactions[$idx]) : 0;
    $prev_count = ($prev_idx !== null && $prev_idx != $idx) ? (isset($reactions[$prev_idx]) ? count($reactions[$prev_idx]) : 0) : null;

    wp_send_json_success([
        'removed'    => $removed,
        'count'      => $count,
        'idx'        => $idx,
        'prev_idx'   => ($prev_idx !== null && $prev_idx != $idx) ? $prev_idx : null,
        'prev_count' => $prev_count,
    ]);
}

// ---------------------------------------------------------------------------
// NEW: [ivy_leaf_hub] — daily card with actions + reactions built in
// ---------------------------------------------------------------------------
add_shortcode('ivy_leaf_hub', 'ivy_leaf_hub_shortcode');
function ivy_leaf_hub_shortcode() {
    if (!is_user_logged_in()) return '<p>Please log in to participate.</p>';

    $current_user = wp_get_current_user();
    $board_url    = home_url('/index.php/tools/ivy-leaf-board/');
    $day_of_week  = (int)current_time('N');
    $available    = IVY_LEAF_EMOJIS;

    // Weekend state
    if ($day_of_week > 5) {
        ob_start(); ?>
        <div class="ilh-wrap">
            <div class="ilh-card" style="opacity:0.8;">
                <p class="ilh-label">Daily Leaf</p>
                <h2 class="ilh-title">Taking a weekend break!</h2>
                <blockquote class="ilh-quote">Check back on Monday morning for our next spotlighted Ivy Leaf.</blockquote>
                <div class="ilh-actions">
                    <button class="ilh-btn ilh-btn-submit" id="ilh-open-modal">🍃 Submit a Leaf</button>
                    <a href="<?php echo esc_url($board_url); ?>" class="ilh-btn ilh-btn-board">View Board</a>
                </div>
            </div>
        </div>
        <?php
        ivy_leaf_hub_modal($current_user);
        ivy_leaf_hub_scripts($current_user, 0, [], $available);
        return ob_get_clean();
    }

    // Get today's leaf
    $today         = current_time('Y-m-d');
    $current_daily = get_option('ivy_daily_leaf_data');
    $used_leaves   = get_option('ivy_used_leaves', []);
    $needs_new     = false;

    if (!$current_daily || $current_daily['date'] !== $today) {
        $needs_new = true;
    } else {
        $check_post = get_post($current_daily['post_id']);
        if (!$check_post || $check_post->post_status !== 'publish') $needs_new = true;
    }
    if ($needs_new) {
        $query_args = ['post_type' => 'ivy_leaf', 'post_status' => 'publish', 'posts_per_page' => 1, 'post__not_in' => $used_leaves, 'orderby' => 'rand'];
        $query = new WP_Query($query_args);
        if (!$query->have_posts() && !empty($used_leaves)) {
            update_option('ivy_used_leaves', []);
            $query_args['post__not_in'] = [];
            $query = new WP_Query($query_args);
        }
        if ($query->have_posts()) {
            $query->the_post();
            $new_id        = get_the_ID();
            $current_daily = ['date' => $today, 'post_id' => $new_id];
            update_option('ivy_daily_leaf_data', $current_daily);
            $used_leaves[] = $new_id;
            update_option('ivy_used_leaves', $used_leaves);
            $count = (int)get_post_meta($new_id, '_display_count', true);
            update_post_meta($new_id, '_display_count', $count + 1);
        } else { return ''; }
        wp_reset_postdata();
    }

    $post           = get_post($current_daily['post_id']);
    $post_id        = $post->ID;
    $display_sender = (get_post_meta($post_id, '_is_anonymous', true) === '1') ? 'Anonymous' : get_post_meta($post_id, '_sender_name', true);
    $user_id        = get_current_user_id();

    // Reactions stored by numeric index to avoid emoji encoding issues
    $reactions_raw = get_post_meta($post_id, '_ivy_leaf_reactions', true);
    $reactions     = $reactions_raw ? json_decode($reactions_raw, true) : [];

    $ilh_is_mention = ivy_leaf_is_about_current_user( $post_id ); // linked recipients only (features/leaves/recipients.php)

    ob_start(); ?>
    <div class="ilh-wrap">
        <div class="ilh-card<?php echo $ilh_is_mention ? ' ilh-card-mention' : ''; ?>">
            <?php if ( $ilh_is_mention ): ?><span class="ilh-mention-badge">🎉 This one's about you!</span><?php endif; ?>
            <p class="ilh-label">Daily Leaf</p>
            <h2 class="ilh-title">To: <?php echo esc_html($post->post_title); ?></h2>
            <blockquote class="ilh-quote">"<?php echo wp_kses_post($post->post_content); ?>"</blockquote>
            <p class="ilh-sender">— From <?php echo esc_html($display_sender); ?></p>

            <div class="ilh-reactions" data-post-id="<?php echo esc_attr($post_id); ?>">
                <?php foreach ($available as $idx => $emoji):
                    $users = isset($reactions[$idx]) && is_array($reactions[$idx]) ? $reactions[$idx] : [];
                    if (empty($users)) continue;
                    $reacted = in_array($user_id, $users);
                ?>
                    <button class="ilh-reaction-btn<?php echo $reacted ? ' reacted' : ''; ?>" data-idx="<?php echo $idx; ?>" data-post-id="<?php echo esc_attr($post_id); ?>">
                        <span class="ilh-emoji"><?php echo $emoji; ?></span><span class="ilh-count"><?php echo count($users); ?></span>
                    </button>
                <?php endforeach; ?>
                <div class="ilh-picker-wrap">
                    <button class="ilh-add-btn">😊 React</button>
                    <div class="ilh-picker">
                        <?php foreach ($available as $idx => $emoji): ?>
                            <span class="ilh-picker-emoji" data-idx="<?php echo $idx; ?>" data-post-id="<?php echo esc_attr($post_id); ?>" role="button" tabindex="0"><?php echo $emoji; ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="ilh-actions">
                <button class="ilh-btn ilh-btn-submit" id="ilh-open-modal">🍃 Submit a Leaf</button>
                <a href="<?php echo esc_url($board_url); ?>" class="ilh-btn ilh-btn-board">View Board</a>
            </div>
        </div>
    </div>
    <?php
    ivy_leaf_hub_modal($current_user);
    ivy_leaf_hub_scripts($current_user, $post_id, $available);
    return ob_get_clean();
}

function ivy_leaf_hub_modal($current_user) { ?>
    <div id="ilh-success-toast" class="ivy-toast" style="display:none;">🍃 Your Ivy Leaf has been submitted!</div>
    <div id="ilh-modal" class="ivy-modal-overlay">
        <div class="ivy-modal-content">
            <span id="ilh-close-modal" class="ivy-close">&times;</span>
            <h3>Submit an Ivy Leaf</h3>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" id="ilh-leaf-form">
                <?php wp_nonce_field('submit_ivy_leaf_action', 'ivy_nonce'); ?>
                <input type="hidden" name="action" value="process_ivy_leaf">
                <div style="margin:0 0 1em;"><label>Who are you recognizing?</label><br><?php echo str_replace( 'class="ivy-lp"', 'class="ivy-lp" data-required', ivy_leaf_picker_html( 'leaf_recipients' ) ); ?></div>
                <p><label>From:</label><br><input type="text" id="ilh-sender-field" name="sender_name" value="<?php echo esc_attr($current_user->display_name); ?>" required style="width:100%;"></p>
                <p><label><input type="checkbox" id="ilh-anon-check" name="is_anonymous" value="1"> Submit Anonymously</label></p>
                <p><label>Why do they deserve a leaf?</label><br><textarea name="leaf_content" rows="5" style="width:100%;" required></textarea></p>
                <button type="submit" class="ivy-submit-btn">Submit</button>
            </form>
        </div>
    </div>
    <?php echo ivy_leaf_picker_assets(); ?>
<?php }

function ivy_leaf_hub_scripts($current_user, $post_id, $available = []) {
    $nonce        = wp_create_nonce('ivy_leaf_reaction');
    $display_name = esc_js($current_user->display_name);
    // Pass emoji array to JS as a JSON-encoded list so JS can resolve idx -> emoji safely
    $emojis_json  = wp_json_encode(array_values($available));
    ?>
    <script>
    (function() {
        // Modal
        var modal     = document.getElementById('ilh-modal');
        var openBtn   = document.getElementById('ilh-open-modal');
        var closeBtn  = document.getElementById('ilh-close-modal');
        var anonCheck = document.getElementById('ilh-anon-check');
        var sender    = document.getElementById('ilh-sender-field');
        var form      = document.getElementById('ilh-leaf-form');

        // Move the modal to <body> so it isn't trapped inside the dashboard card's
        // stacking context (otherwise neighbouring cards like CX Hero paint over it).
        if (modal && modal.parentNode !== document.body) document.body.appendChild(modal);

        if (openBtn)  openBtn.onclick  = function() { modal.classList.add('open'); };
        if (closeBtn) closeBtn.onclick = function() { modal.classList.remove('open'); };

        if (anonCheck) {
            anonCheck.addEventListener('change', function() {
                if (this.checked) { sender.dataset.orig = sender.value; sender.value = 'Anonymous'; sender.readOnly = true; }
                else              { sender.value = sender.dataset.orig || '<?php echo $display_name; ?>'; sender.readOnly = false; }
            });
        }

        if (form) {
            form.addEventListener('submit', function(e) {
                var btn = this.querySelector('.ivy-submit-btn');
                if (btn.disabled) { e.preventDefault(); return false; }
                btn.disabled = true; btn.textContent = 'Submitting...'; btn.style.opacity = '0.6';
            });
        }

        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('leaf_success') === 'true') {
            var toast = document.getElementById('ilh-success-toast');
            toast.style.display = 'block';
            setTimeout(function() { toast.classList.add('show-toast'); }, 100);
            setTimeout(function() { toast.classList.remove('show-toast'); }, 4000);
        }

        <?php if ($post_id): ?>
        var ajaxUrl = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;
        var nonce   = <?php echo json_encode($nonce); ?>;
        var emojis  = <?php echo $emojis_json; ?>;

        function sendReaction(postId, idx, triggerBtn) {
            triggerBtn.disabled = true;
            var fd = new FormData();
            fd.append('action', 'ivy_leaf_react');
            fd.append('nonce', nonce);
            fd.append('post_id', postId);
            fd.append('emoji_idx', idx);
            fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    if (!data.success) { triggerBtn.disabled = false; return; }
                    var wrap = document.querySelector('.ilh-reactions[data-post-id="' + postId + '"]');
                    if (!wrap) { triggerBtn.disabled = false; return; }

                    // Remove or update the previous reaction pill when switching
                    if (data.data.prev_idx !== null && data.data.prev_idx !== undefined) {
                        var prevBtn = wrap.querySelector('.ilh-reaction-btn[data-idx="' + data.data.prev_idx + '"]');
                        if (prevBtn) {
                            if (data.data.prev_count === 0) {
                                prevBtn.remove();
                            } else {
                                prevBtn.classList.remove('reacted');
                                prevBtn.querySelector('.ilh-count').textContent = data.data.prev_count;
                            }
                        }
                    }

                    // Update or create the new reaction pill
                    var existing = wrap.querySelector('.ilh-reaction-btn[data-idx="' + idx + '"]');
                    if (data.data.removed) {
                        if (existing) {
                            if (data.data.count === 0) { existing.remove(); }
                            else { existing.classList.remove('reacted'); existing.querySelector('.ilh-count').textContent = data.data.count; }
                        }
                    } else {
                        if (existing) {
                            existing.classList.add('reacted');
                            existing.querySelector('.ilh-count').textContent = data.data.count;
                        } else {
                            var nb = document.createElement('button');
                            nb.className = 'ilh-reaction-btn reacted';
                            nb.dataset.idx = idx;
                            nb.dataset.postId = postId;
                            nb.innerHTML = '<span class="ilh-emoji">' + emojis[idx] + '</span><span class="ilh-count">' + data.data.count + '</span>';
                            nb.addEventListener('click', reactionClick);
                            wrap.insertBefore(nb, wrap.querySelector('.ilh-picker-wrap'));
                        }
                    }
                    triggerBtn.disabled = false;
                })
                .catch(function() { triggerBtn.disabled = false; });
        }

        function reactionClick(e) {
            var b = e.currentTarget;
            sendReaction(b.dataset.postId, b.dataset.idx, b);
        }

        function pickerClick(e) {
            var b      = e.currentTarget;
            var idx    = b.dataset.idx;
            var postId = b.dataset.postId;
            var picker = b.closest('.ilh-picker');
            if (picker) picker.classList.remove('open');
            var wrap     = document.querySelector('.ilh-reactions[data-post-id="' + postId + '"]');
            var existing = wrap ? wrap.querySelector('.ilh-reaction-btn[data-idx="' + idx + '"]') : null;
            if (existing) { sendReaction(postId, idx, existing); }
            else          { sendReaction(postId, idx, b); }
        }

        document.querySelectorAll('.ilh-reaction-btn').forEach(function(b) { b.addEventListener('click', reactionClick); });
        document.querySelectorAll('.ilh-picker-emoji').forEach(function(b) {
            b.addEventListener('click', pickerClick);
            b.addEventListener('keypress', function(e) { if (e.key === 'Enter' || e.key === ' ') pickerClick(e); });
        });
        // Move pickers to body to escape overflow:hidden parents
        document.querySelectorAll('.ilh-picker-wrap').forEach(function(wrap) {
            var picker = wrap.querySelector('.ilh-picker');
            var addBtn = wrap.querySelector('.ilh-add-btn');
            if (!picker || !addBtn) return;
            document.body.appendChild(picker);
            picker.style.position   = 'fixed';
            picker.style.zIndex     = '999999';
            picker.style.display    = 'none';

            addBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var isOpen = picker.classList.contains('open');
                document.querySelectorAll('.ilh-picker.open').forEach(function(p) {
                    p.classList.remove('open');
                    p.style.display = 'none';
                });
                if (!isOpen) {
                    picker.style.display     = 'flex';
                    picker.style.visibility  = 'hidden';
                    picker.classList.add('open');
                    var rect = addBtn.getBoundingClientRect();
                    var pw   = picker.offsetWidth;
                    var ph   = picker.offsetHeight;
                    var left = rect.right - pw;
                    if (left < 8) left = 8;
                    picker.style.left       = left + 'px';
                    picker.style.top        = (rect.top - ph - 8) + 'px';
                    picker.style.visibility = 'visible';
                }
            });
        });
        document.addEventListener('click', function() {
            document.querySelectorAll('.ilh-picker.open').forEach(function(p) {
                p.classList.remove('open');
                p.style.display = 'none';
            });
        });
        <?php endif; ?>
    })();
    </script>
    <style>
        /* Daily Leaf submit modal — always on top of every dashboard card */
        #ilh-modal { position: fixed !important; inset: 0 !important; background: rgba(0,0,0,0.7); display: none; justify-content: center; align-items: center; z-index: 100001 !important; isolation: isolate; }
        #ilh-modal.open { display: flex !important; }
        #ilh-modal .ivy-modal-content { position: relative; z-index: 1; background: #fff; color: #333; max-height: 90vh; overflow-y: auto; }
        .ilh-wrap { display: flex; justify-content: center; }
        .ilh-card {
            background: linear-gradient(135deg, #2e7d32, #1b5e20);
            color: #fff;
            padding: 36px 40px 28px;
            border-radius: 0 80px 0 80px;
            text-align: center;
            max-width: 480px;
            width: 100%;
        }
        .ilh-card-mention {
            box-shadow: 0 0 0 3px #ffd54f, 0 8px 24px rgba(255, 213, 79, 0.35);
        }
        .ilh-mention-badge {
            display: inline-block;
            background: #ffd54f;
            color: #4a3b00;
            font-size: 0.7rem;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 4px 12px;
            border-radius: 20px;
            margin-bottom: 10px;
        }
        .ilh-label { color: #a5d6a7; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.1em; margin: 0 0 8px; }
        .ilh-title { font-size: 1.4rem; margin: 0 0 12px; }
        .ilh-quote { font-style: italic; margin: 0 0 8px; line-height: 1.5; }
        .ilh-sender { font-size: 0.8rem; opacity: 0.8; margin: 0 0 16px; }

        /* Reactions */
        .ilh-reactions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; align-items: center; margin-bottom: 18px; overflow: visible; }
        .ilh-reaction-btn { background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); border-radius: 30px; color: #fff; padding: 6px 14px; cursor: pointer; display: flex; align-items: center; gap: 6px; transition: background 0.15s; }
        .ilh-reaction-btn:hover { background: rgba(255,255,255,0.25); }
        .ilh-reaction-btn.reacted { background: rgba(255,255,255,0.35); border-color: rgba(255,255,255,0.7); font-weight: bold; }
        .ilh-emoji { font-size: 24px !important; line-height: 1 !important; display: inline-block; }
        .ilh-count { font-size: 0.95rem; }
        .ilh-picker-wrap { position: relative; }
        .ilh-add-btn { background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.5); border-radius: 30px; color: #fff; height: 36px; padding: 0 14px; font-size: 0.85rem; font-weight: bold; cursor: pointer; display: flex; align-items: center; gap: 5px; white-space: nowrap; }
        .ilh-add-btn:hover { background: rgba(255,255,255,0.3); }
        .ilh-picker { display: none; min-width: max-content; background: #fff; border-radius: 40px; padding: 8px 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.25); gap: 2px; overflow: visible; }
        .ilh-picker.open { display: flex; align-items: center; }
        .ilh-picker-emoji { font-size: 26px; line-height: 28px; height: 30px; width: 30px; cursor: pointer; border-radius: 50%; transition: transform 0.1s; display: inline-flex; align-items: center; justify-content: center; overflow: visible; }
        .ilh-picker-emoji:hover { transform: scale(1.3); }

        /* Action buttons */
        .ilh-actions { display: flex; gap: 8px; justify-content: center; border-top: 1px dashed rgba(255,255,255,0.3); padding-top: 16px; margin-top: 4px; }
        .ilh-btn { padding: 8px 18px; border-radius: 50px; border: none; cursor: pointer; font-weight: bold; font-size: 0.85rem; white-space: nowrap; text-decoration: none; display: inline-flex; align-items: center; }
        .ilh-btn-submit { background: rgba(255,255,255,0.2); color: #fff; border: 1px solid rgba(255,255,255,0.5); }
        .ilh-btn-submit:hover { background: rgba(255,255,255,0.3); }
        .ilh-btn-board { background: rgba(0,0,0,0.2); color: #fff; border: 1px solid rgba(255,255,255,0.3); }
        .ilh-btn-board:hover { background: rgba(0,0,0,0.3); }
    </style>
<?php }