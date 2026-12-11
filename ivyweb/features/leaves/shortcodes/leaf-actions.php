<?php
/**
 * Shortcode: [ivy_leaf_actions]
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('ivy_leaf_actions', 'ivy_leaf_actions_shortcode');
function ivy_leaf_actions_shortcode() {
    if (!is_user_logged_in()) return "Please log in to participate.";
    $current_user = wp_get_current_user();
    $board_url = home_url('/index.php/leaf-board/'); 

    ob_start(); ?>
    <div class="ivy-actions-row" style="display: flex; gap: 10px; justify-content: center; width: 100%; max-width: 500px; margin: 20px auto;">
        <button id="ivy-open-modal" class="ivy-main-btn" style="flex: 1; white-space: nowrap;">🍃 Submit a Leaf</button>
        <a href="<?php echo esc_url($board_url); ?>" class="ivy-main-btn" style="flex: 1; text-decoration: none; text-align: center; white-space: nowrap; display: flex; align-items: center; justify-content: center; background: #1b5e20;">
            View Leaf Board
        </a>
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
        var modal = document.getElementById("ivy-modal"), 
            btn = document.getElementById("ivy-open-modal"), 
            span = document.getElementById("ivy-close-modal"), 
            anonCheck = document.getElementById('ivy_anon_check'), 
            senderField = document.getElementById('ivy_sender_field'),
            form = document.getElementById('ivy-leaf-form');
        
        // Anonymous checkbox handler
        if(anonCheck) { 
            anonCheck.addEventListener('change', function() { 
                if(this.checked) { 
                    senderField.dataset.orig = senderField.value; 
                    senderField.value = "Anonymous"; 
                    senderField.readOnly = true; 
                } else { 
                    senderField.value = senderField.dataset.orig || "<?php echo esc_attr($current_user->display_name); ?>"; 
                    senderField.readOnly = false; 
                } 
            }); 
        }
        
        // Prevent double submission
        if(form) {
            form.addEventListener('submit', function(e) {
                var submitBtn = this.querySelector('.ivy-submit-btn');
                if(submitBtn.disabled) {
                    e.preventDefault();
                    return false;
                }
                submitBtn.disabled = true;
                submitBtn.textContent = 'Submitting...';
                submitBtn.style.opacity = '0.6';
            });
        }
        
        if(btn) btn.onclick = function() { modal.classList.add("open"); };
        if(span) span.onclick = function() { modal.classList.remove("open"); };
        
        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('leaf_success') === 'true') { 
            var toast = document.getElementById("ivy-success-toast");
            toast.style.display = "block"; 
            setTimeout(function() { toast.classList.add("show-toast"); }, 100);
            setTimeout(function() { toast.classList.remove("show-toast"); }, 4000);
        }
    })();
    </script>
    <?php return ob_get_clean();
}

