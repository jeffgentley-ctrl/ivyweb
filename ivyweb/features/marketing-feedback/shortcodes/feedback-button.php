<?php
/**
 * Shortcode: [ivy_marketing_feedback]
 * Renders a "Feedback" button that opens a modal form for marketing pages.
 * Submissions are AJAX-posted to ivy_marketing_feedback (see ../ajax.php).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ivy_marketing_feedback', function( $atts ) {

    if ( is_admin() ) return '';

    $atts = shortcode_atts( [
        'label' => 'Feedback',
    ], $atts, 'ivy_marketing_feedback' );

    $nonce = wp_create_nonce( 'ivy_marketing_feedback_nonce' );
    $uid   = 'imf-' . wp_unique_id();

    ob_start();
    ?>
    <style>
    .imf-btn {
        background: #0073aa; color: #fff; border: none; border-radius: 8px;
        padding: 10px 20px; font-size: 14px; font-weight: 700; cursor: pointer;
        display: inline-flex; align-items: center; gap: 8px; transition: background .15s;
    }
    .imf-btn:hover { background: #005d8c; }

    .imf-modal-overlay {
        display: none; position: fixed; inset: 0; background: rgba(0,0,0,.55);
        z-index: 99998; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box;
    }
    .imf-modal-overlay.open { display: flex; }
    .imf-modal {
        background: #fff; border-radius: 14px; box-shadow: 0 8px 48px rgba(0,0,0,.2);
        width: 100%; max-width: 520px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;
    }
    .imf-modal-head {
        background: #1d2327; color: #fff; padding: 16px 22px; font-size: 16px; font-weight: 700;
        display: flex; align-items: center; justify-content: space-between; flex-shrink: 0;
    }
    .imf-modal-x { background: none; border: none; color: #fff; font-size: 22px; cursor: pointer; opacity: .7; padding: 0; line-height: 1; }
    .imf-modal-x:hover { opacity: 1; }
    .imf-modal-body { padding: 22px; overflow-y: auto; flex: 1; }
    .imf-modal-foot { padding: 14px 22px; border-top: 1px solid #f0f0f0; display: flex; gap: 12px; align-items: center; flex-shrink: 0; }
    .imf-field { margin-bottom: 16px; }
    .imf-field label { display: block; font-size: 13px; font-weight: 600; color: #444; margin-bottom: 5px; }
    .imf-field label span { font-weight: 400; color: #999; margin-left: 4px; }
    .imf-input, .imf-select, .imf-textarea {
        width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px;
        font-size: 14px; font-family: inherit; box-sizing: border-box;
    }
    .imf-input:focus, .imf-select:focus, .imf-textarea:focus {
        outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,.1);
    }
    .imf-submit-btn { background: #1d2327; color: #fff; border: none; border-radius: 8px; padding: 10px 22px; font-size: 14px; font-weight: 700; cursor: pointer; }
    .imf-submit-btn:hover { background: #2c3338; }
    .imf-submit-btn:disabled { background: #aaa; cursor: not-allowed; }
    .imf-status { font-size: 13px; }
    .imf-status.err { color: #d63638; }
    .imf-status.ok  { color: #00a32a; }
    </style>

    <button class="imf-btn" id="<?php echo esc_attr( $uid ); ?>-open-btn">💬 <?php echo esc_html( $atts['label'] ); ?></button>

    <div class="imf-modal-overlay" id="<?php echo esc_attr( $uid ); ?>-modal">
        <div class="imf-modal">
            <div class="imf-modal-head">
                <span>💬 Marketing Feedback</span>
                <button class="imf-modal-x" id="<?php echo esc_attr( $uid ); ?>-close-btn">✕</button>
            </div>
            <div class="imf-modal-body">
                <div class="imf-field">
                    <label for="<?php echo esc_attr( $uid ); ?>-name">Name <span>*</span></label>
                    <input type="text" id="<?php echo esc_attr( $uid ); ?>-name" class="imf-input" placeholder="Your name">
                </div>
                <div class="imf-field">
                    <label for="<?php echo esc_attr( $uid ); ?>-method">Preferred follow-up method <span>*</span></label>
                    <select id="<?php echo esc_attr( $uid ); ?>-method" class="imf-select">
                        <option value="">— Select an option —</option>
                        <option value="teams">Teams</option>
                        <option value="trillian">Trillian</option>
                        <option value="email">Email</option>
                        <option value="in-person">In-person discussion</option>
                    </select>
                </div>
                <div class="imf-field">
                    <label for="<?php echo esc_attr( $uid ); ?>-message">Feedback / idea <span>*</span></label>
                    <textarea id="<?php echo esc_attr( $uid ); ?>-message" class="imf-textarea" rows="6" placeholder="Share your feedback or idea…"></textarea>
                </div>
            </div>
            <div class="imf-modal-foot">
                <button class="imf-submit-btn" id="<?php echo esc_attr( $uid ); ?>-submit">Send Feedback</button>
                <span class="imf-status" id="<?php echo esc_attr( $uid ); ?>-status"></span>
            </div>
        </div>
    </div>

    <script>
    (function() {
        var ajaxUrl = <?php echo json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        var nonce   = <?php echo json_encode( $nonce ); ?>;
        var uid     = <?php echo json_encode( $uid ); ?>;

        function openModal() {
            document.getElementById(uid + '-modal').classList.add('open');
            document.body.style.overflow = 'hidden';
            document.getElementById(uid + '-name').focus();
        }

        function closeModal() {
            document.getElementById(uid + '-modal').classList.remove('open');
            document.body.style.overflow = '';
        }

        document.getElementById(uid + '-open-btn').addEventListener('click', openModal);
        document.getElementById(uid + '-close-btn').addEventListener('click', closeModal);

        document.getElementById(uid + '-modal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });

        function setStatus(msg, type) {
            var el = document.getElementById(uid + '-status');
            el.textContent = msg;
            el.className = 'imf-status' + (type ? ' ' + type : '');
        }

        document.getElementById(uid + '-submit').addEventListener('click', function() {
            var name    = document.getElementById(uid + '-name').value.trim();
            var method  = document.getElementById(uid + '-method').value;
            var message = document.getElementById(uid + '-message').value.trim();

            if (!name)    { setStatus('Please enter your name.', 'err'); return; }
            if (!method)  { setStatus('Please select a follow-up method.', 'err'); return; }
            if (!message) { setStatus('Please enter your feedback or idea.', 'err'); return; }

            var fd = new FormData();
            fd.append('action', 'ivy_marketing_feedback');
            fd.append('nonce', nonce);
            fd.append('name', name);
            fd.append('method', method);
            fd.append('message', message);

            var btn = document.getElementById(uid + '-submit');
            btn.disabled = true;
            setStatus('Sending…', '');

            fetch(ajaxUrl, { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success) {
                        setStatus(resp.data || 'Thanks! Your feedback has been sent.', 'ok');
                        document.getElementById(uid + '-name').value = '';
                        document.getElementById(uid + '-method').value = '';
                        document.getElementById(uid + '-message').value = '';
                        setTimeout(function() { closeModal(); setStatus('', ''); btn.disabled = false; }, 1500);
                    } else {
                        setStatus(resp.data || 'Error sending feedback.', 'err');
                        btn.disabled = false;
                    }
                })
                .catch(function() { setStatus('Network error.', 'err'); btn.disabled = false; });
        });
    })();
    </script>
    <?php
    return ob_get_clean();
} );
