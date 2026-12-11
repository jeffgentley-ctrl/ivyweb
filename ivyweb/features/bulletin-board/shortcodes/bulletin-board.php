<?php
/**
 * Shortcode: [ivy_bulletin_board]
 * Renders the full bulletin board on the frontend.
 * Depends on: caps.php, renderer.php
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_bulletin_board', function() {
    if (is_admin()) return '';
    if (!is_user_logged_in()) return '<p style="color:#888;font-style:italic;">Please log in to view the bulletin board.</p>';

    $categories = (array) get_option('ivy_bulletin_categories', ['Events', 'Borrowing & Lending', 'Recommendations', 'For Sale', 'General']);
    $nonce      = wp_create_nonce('ivy_bulletin_nonce');
    $uid        = get_current_user_id();
    $is_admin   = current_user_can('manage_options');

    // Load posts
    $filter_cat = sanitize_text_field($_GET['bcat'] ?? '');
    $filter_status = sanitize_text_field($_GET['bstatus'] ?? 'open');

    $args = [
        'post_type'      => 'bulletin_post',
        'posts_per_page' => 20,
        'post_status'    => 'publish',
        'orderby'        => 'date',
        'order'          => 'DESC',
        'meta_query'     => [],
    ];
    if ($filter_cat) {
        $args['meta_query'][] = ['key' => '_bulletin_category', 'value' => $filter_cat, 'compare' => '='];
    }
    if ($filter_status === 'closed') {
        $args['meta_query'][] = ['key' => '_bulletin_status', 'value' => 'closed', 'compare' => '='];
    } elseif ($filter_status === 'all') {
        // no filter
    } else {
        // default: open only (also include posts with no status set)
        $args['meta_query'][] = [
            'relation' => 'OR',
            ['key' => '_bulletin_status', 'value' => 'open', 'compare' => '='],
            ['key' => '_bulletin_status', 'compare' => 'NOT EXISTS'],
        ];
    }

    $posts = get_posts($args);

    ob_start();
    ?>
    <style>
    .ibb-wrap { max-width: 780px; margin: 0 auto; font-family: inherit; }

    /* Header bar */
    .ibb-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 24px; }
    .ibb-new-btn { background: #1d2327; color: #fff; border: none; border-radius: 8px; padding: 10px 20px; font-size: 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: background .15s; }
    .ibb-new-btn:hover { background: #2c3338; }

    /* Filters */
    .ibb-filters { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 20px; align-items: center; }
    .ibb-filter-btn { padding: 6px 14px; border-radius: 16px; border: 2px solid #e0e0e0; background: #fff; font-size: 12px; font-weight: 600; cursor: pointer; color: #555; transition: all .15s; }
    .ibb-filter-btn:hover { border-color: #0073aa; color: #0073aa; }
    .ibb-filter-btn.active { background: #0073aa; border-color: #0073aa; color: #fff; }
    .ibb-filter-sep { color: #ddd; font-size: 18px; }
    .ibb-status-filter { padding: 6px 12px; border: 2px solid #e0e0e0; border-radius: 16px; font-size: 12px; font-weight: 600; color: #555; background: #fff; cursor: pointer; transition: all .15s; }
    .ibb-status-filter.active { background: #6c757d; border-color: #6c757d; color: #fff; }

    /* Post card */
    .ibb-post { background: #fff; border: 1px solid #e8ecef; border-radius: 12px; padding: 20px; margin-bottom: 16px; box-shadow: 0 1px 4px rgba(0,0,0,.05); transition: box-shadow .15s; }
    .ibb-post:hover { box-shadow: 0 3px 12px rgba(0,0,0,.08); }
    .ibb-post--closed { opacity: .65; background: #f8f8f8; }
    .ibb-post-header { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .ibb-avatar { border-radius: 50%; object-fit: cover; flex-shrink: 0; }
    .ibb-avatar--lg { width: 40px; height: 40px; }
    .ibb-post-meta { flex: 1; }
    .ibb-post-author { font-size: 14px; font-weight: 700; color: #1d2327; }
    .ibb-post-time { font-size: 12px; color: #999; margin-top: 2px; }
    .ibb-cat-badge { display: inline-block; background: #e8f4fd; color: #0073aa; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 10px; }
    .ibb-closed-badge { background: #d4edda; color: #155724; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 10px; flex-shrink: 0; }
    .ibb-post-title { font-size: 17px; font-weight: 700; color: #1d2327; margin: 0 0 8px; }
    .ibb-post-content { font-size: 14px; color: #444; line-height: 1.6; margin-bottom: 12px; white-space: pre-wrap; }
    .ibb-post-image { margin-bottom: 12px; }
    .ibb-post-image img { max-width: 100%; max-height: 400px; object-fit: cover; border-radius: 8px; cursor: zoom-in; display: block; }

    /* Actions */
    .ibb-post-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; padding-bottom: 14px; border-bottom: 1px solid #f0f0f0; }
    .ibb-action-btn { background: none; border: 1px solid #e0e0e0; border-radius: 6px; padding: 5px 12px; font-size: 12px; cursor: pointer; color: #666; transition: all .15s; font-weight: 600; }
    .ibb-action-btn:hover:not(:disabled) { border-color: #0073aa; color: #0073aa; }
    .ibb-action-btn:disabled { opacity: .5; cursor: not-allowed; }
    .ibb-toggle-btn.resolved { border-color: #00a32a; color: #00a32a; }
    .ibb-delete-btn:hover { border-color: #d63638 !important; color: #d63638 !important; }
    .ibb-flag-btn:hover:not(:disabled) { border-color: #e65f00 !important; color: #e65f00 !important; }

    /* Comments */
    .ibb-comments { margin-bottom: 12px; }
    .ibb-comment { margin-bottom: 10px; }
    .ibb-comment-inner { display: flex; gap: 10px; align-items: flex-start; }
    .ibb-comment-body { flex: 1; background: #f8f9fa; border-radius: 8px; padding: 10px 12px; }
    .ibb-comment-meta { display: flex; align-items: center; gap: 8px; margin-bottom: 4px; }
    .ibb-comment-author { font-size: 13px; font-weight: 700; color: #1d2327; }
    .ibb-comment-time { font-size: 11px; color: #aaa; }
    .ibb-comment-content { font-size: 13px; color: #444; line-height: 1.5; }
    .ibb-reply-btn { background: none; border: none; font-size: 11px; color: #0073aa; cursor: pointer; padding: 4px 0 0; font-weight: 600; }
    .ibb-reply-btn:hover { text-decoration: underline; }

    /* Reply form */
    .ibb-reply-form { margin-top: 10px; }
    .ibb-reply-to { font-size: 12px; color: #0073aa; font-weight: 600; margin-bottom: 6px; display: flex; align-items: center; justify-content: space-between; }
    .ibb-cancel-thread-btn { background: none; border: none; font-size: 11px; color: #999; cursor: pointer; }
    .ibb-reply-input { width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; font-family: inherit; box-sizing: border-box; resize: vertical; transition: border-color .15s; }
    .ibb-reply-input:focus { outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,.1); }
    .ibb-reply-actions { display: flex; gap: 8px; margin-top: 6px; align-items: center; }
    .ibb-submit-reply-btn { background: #0073aa; color: #fff; border: none; border-radius: 6px; padding: 7px 16px; font-size: 13px; font-weight: 700; cursor: pointer; }
    .ibb-submit-reply-btn:hover { background: #005d8c; }
    .ibb-cancel-reply-btn { background: none; border: 1px solid #ddd; border-radius: 6px; padding: 6px 12px; font-size: 12px; cursor: pointer; color: #666; }

    /* New post modal */
    .ibb-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.55); z-index: 99998; align-items: center; justify-content: center; padding: 20px; box-sizing: border-box; }
    .ibb-modal-overlay.open { display: flex; }
    .ibb-modal { background: #fff; border-radius: 14px; box-shadow: 0 8px 48px rgba(0,0,0,.2); width: 100%; max-width: 560px; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden; }
    .ibb-modal-head { background: #1d2327; color: #fff; padding: 16px 22px; font-size: 16px; font-weight: 700; display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; }
    .ibb-modal-x { background: none; border: none; color: #fff; font-size: 22px; cursor: pointer; opacity: .7; padding: 0; line-height: 1; }
    .ibb-modal-x:hover { opacity: 1; }
    .ibb-modal-body { padding: 22px; overflow-y: auto; flex: 1; }
    .ibb-modal-foot { padding: 14px 22px; border-top: 1px solid #f0f0f0; display: flex; gap: 12px; align-items: center; flex-shrink: 0; }
    .ibb-field { margin-bottom: 16px; }
    .ibb-field label { display: block; font-size: 13px; font-weight: 600; color: #444; margin-bottom: 5px; }
    .ibb-field label span { font-weight: 400; color: #999; margin-left: 4px; }
    .ibb-input, .ibb-select, .ibb-textarea { width: 100%; padding: 9px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 14px; font-family: inherit; box-sizing: border-box; }
    .ibb-input:focus, .ibb-select:focus, .ibb-textarea:focus { outline: none; border-color: #0073aa; box-shadow: 0 0 0 2px rgba(0,115,170,.1); }
    .ibb-img-drop { border: 2px dashed #ddd; border-radius: 8px; padding: 20px; text-align: center; cursor: pointer; transition: all .15s; color: #888; font-size: 13px; }
    .ibb-img-drop:hover, .ibb-img-drop.drag-over { border-color: #0073aa; color: #0073aa; background: #f0f6ff; }
    .ibb-img-preview { margin-top: 10px; display: none; position: relative; }
    .ibb-img-preview img { max-width: 100%; max-height: 200px; object-fit: cover; border-radius: 6px; display: block; }
    .ibb-img-remove { position: absolute; top: 6px; right: 6px; background: rgba(0,0,0,.6); color: #fff; border: none; border-radius: 4px; padding: 3px 8px; font-size: 11px; cursor: pointer; }
    .ibb-post-submit-btn { background: #1d2327; color: #fff; border: none; border-radius: 8px; padding: 10px 22px; font-size: 14px; font-weight: 700; cursor: pointer; }
    .ibb-post-submit-btn:hover { background: #2c3338; }
    .ibb-post-submit-btn:disabled { background: #aaa; cursor: not-allowed; }
    .ibb-form-status { font-size: 13px; }
    .ibb-form-status.err { color: #d63638; }
    .ibb-form-status.ok  { color: #00a32a; }

    /* Image lightbox */
    .ibb-img-lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.9); z-index: 99999; align-items: center; justify-content: center; cursor: zoom-out; }
    .ibb-img-lightbox.open { display: flex; }
    .ibb-img-lightbox img { max-width: 95vw; max-height: 95vh; object-fit: contain; border-radius: 4px; }

    /* Empty state */
    .ibb-empty { text-align: center; padding: 48px 20px; color: #aaa; }
    .ibb-empty-icon { font-size: 48px; margin-bottom: 12px; }
    .ibb-empty-text { font-size: 15px; }

    @media (max-width: 600px) {
        .ibb-header { flex-direction: column; align-items: flex-start; }
        .ibb-post { padding: 14px; }
    }
    </style>

    <div class="ibb-wrap">

        <div class="ibb-header">
            <div style="font-size:22px;font-weight:700;color:#1d2327;">📋 Bulletin Board</div>
            <button class="ibb-new-btn" onclick="ibbOpenModal()">+ New Post</button>
        </div>

        <!-- Filters -->
        <div class="ibb-filters">
            <button class="ibb-filter-btn <?php echo !$filter_cat ? 'active' : ''; ?>" onclick="ibbFilter('')">All</button>
            <?php foreach ($categories as $cat): ?>
            <button class="ibb-filter-btn <?php echo $filter_cat === $cat ? 'active' : ''; ?>" onclick="ibbFilter(<?php echo esc_js(json_encode($cat)); ?>)"><?php echo esc_html($cat); ?></button>
            <?php endforeach; ?>
            <span class="ibb-filter-sep">|</span>
            <button class="ibb-status-filter <?php echo $filter_status === 'open' ? 'active' : ''; ?>" onclick="ibbStatusFilter('open')">Open</button>
            <button class="ibb-status-filter <?php echo $filter_status === 'closed' ? 'active' : ''; ?>" onclick="ibbStatusFilter('closed')">Resolved</button>
        </div>

        <!-- Posts -->
        <div id="ibb-posts-list">
            <?php if (empty($posts)): ?>
            <div class="ibb-empty">
                <div class="ibb-empty-icon">📌</div>
                <div class="ibb-empty-text">No posts yet. Be the first to post something!</div>
            </div>
            <?php else: ?>
                <?php foreach ($posts as $p): echo ivy_bulletin_render_post($p->ID); endforeach; ?>
            <?php endif; ?>
        </div>

    </div><!-- .ibb-wrap -->

    <!-- New post modal -->
    <div class="ibb-modal-overlay" id="ibb-modal">
        <div class="ibb-modal">
            <div class="ibb-modal-head">
                <span>📌 New Post</span>
                <button class="ibb-modal-x" onclick="ibbCloseModal()">✕</button>
            </div>
            <div class="ibb-modal-body">
                <div class="ibb-field">
                    <label for="ibb-title">Title <span>*</span></label>
                    <input type="text" id="ibb-title" class="ibb-input" placeholder="What's this about?">
                </div>
                <div class="ibb-field">
                    <label for="ibb-category">Category <span>*</span></label>
                    <select id="ibb-category" class="ibb-select">
                        <option value="">— Select a category —</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo esc_attr($cat); ?>"><?php echo esc_html($cat); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ibb-field">
                    <label for="ibb-content">Details <span>*</span></label>
                    <textarea id="ibb-content" class="ibb-textarea" rows="5" placeholder="Share the details…"></textarea>
                </div>
                <div class="ibb-field">
                    <label>Image <span>(optional)</span></label>
                    <div class="ibb-img-drop" id="ibb-img-drop">
                        📷 Click or drag an image here
                    </div>
                    <input type="file" id="ibb-img-input" accept="image/*" style="display:none;">
                    <div class="ibb-img-preview" id="ibb-img-preview">
                        <img id="ibb-img-thumb" src="" alt="">
                        <button class="ibb-img-remove" onclick="ibbRemoveImg()">✕ Remove</button>
                    </div>
                </div>
            </div>
            <div class="ibb-modal-foot">
                <button class="ibb-post-submit-btn" id="ibb-post-submit">Post to Board</button>
                <span class="ibb-form-status" id="ibb-form-status"></span>
            </div>
        </div>
    </div>

    <!-- Image lightbox -->
    <div class="ibb-img-lightbox ibb-lightbox-modal-overlay" id="ibb-lightbox" onclick="ibbCloseLightbox()">
        <img id="ibb-lightbox-img" src="" alt="">
    </div>

    <script>
    (function() {
        var ajaxUrl = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;
        var nonce   = <?php echo json_encode($nonce); ?>;
        var imgFile = null;

        // ── Filters ───────────────────────────────────────────────────────────

        window.ibbFilter = function(cat) {
            var url = new URL(window.location.href);
            if (cat) url.searchParams.set('bcat', cat);
            else url.searchParams.delete('bcat');
            window.location.href = url.toString();
        };

        window.ibbStatusFilter = function(status) {
            var url = new URL(window.location.href);
            url.searchParams.set('bstatus', status);
            window.location.href = url.toString();
        };

        // ── Modal ─────────────────────────────────────────────────────────────

        window.ibbOpenModal = function() {
            document.getElementById('ibb-modal').classList.add('open');
            document.body.style.overflow = 'hidden';
            document.getElementById('ibb-title').focus();
        };

        window.ibbCloseModal = function() {
            document.getElementById('ibb-modal').classList.remove('open');
            document.body.style.overflow = '';
        };

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') { ibbCloseModal(); ibbCloseLightbox(); }
        });

        // ── Image upload in modal ─────────────────────────────────────────────

        var imgDrop  = document.getElementById('ibb-img-drop');
        var imgInput = document.getElementById('ibb-img-input');

        imgDrop.addEventListener('click', function() { imgInput.click(); });
        imgDrop.addEventListener('dragover', function(e) { e.preventDefault(); imgDrop.classList.add('drag-over'); });
        imgDrop.addEventListener('dragleave', function() { imgDrop.classList.remove('drag-over'); });
        imgDrop.addEventListener('drop', function(e) {
            e.preventDefault(); imgDrop.classList.remove('drag-over');
            if (e.dataTransfer.files[0]) setImg(e.dataTransfer.files[0]);
        });
        imgInput.addEventListener('change', function() { if (this.files[0]) setImg(this.files[0]); this.value = ''; });

        function setImg(file) {
            if (!file.type.match(/^image\//)) return;
            imgFile = file;
            var r = new FileReader();
            r.onload = function(e) {
                document.getElementById('ibb-img-thumb').src = e.target.result;
                document.getElementById('ibb-img-preview').style.display = 'block';
                imgDrop.style.display = 'none';
            };
            r.readAsDataURL(file);
        }

        window.ibbRemoveImg = function() {
            imgFile = null;
            document.getElementById('ibb-img-preview').style.display = 'none';
            document.getElementById('ibb-img-thumb').src = '';
            imgDrop.style.display = 'block';
        };

        // ── Submit new post ───────────────────────────────────────────────────

        document.getElementById('ibb-post-submit').addEventListener('click', function() {
            var title    = document.getElementById('ibb-title').value.trim();
            var category = document.getElementById('ibb-category').value;
            var content  = document.getElementById('ibb-content').value.trim();

            if (!title)    { setFormStatus('Please enter a title.', 'err'); return; }
            if (!category) { setFormStatus('Please select a category.', 'err'); return; }
            if (!content)  { setFormStatus('Please add some details.', 'err'); return; }

            var fd = new FormData();
            fd.append('action', 'ivy_bulletin_post');
            fd.append('nonce', nonce);
            fd.append('title', title);
            fd.append('category', category);
            fd.append('content', content);
            if (imgFile) fd.append('image', imgFile, imgFile.name);

            var btn = document.getElementById('ibb-post-submit');
            btn.disabled = true;
            setFormStatus('Posting…', '');

            fetch(ajaxUrl, { method: 'POST', body: fd })
                .then(function(r) { return r.json(); })
                .then(function(resp) {
                    if (resp.success) {
                        // Prepend new post
                        var list = document.getElementById('ibb-posts-list');
                        var empty = list.querySelector('.ibb-empty');
                        if (empty) empty.remove();
                        var tmp = document.createElement('div');
                        tmp.innerHTML = resp.data.html;
                        list.insertBefore(tmp.firstElementChild, list.firstChild);
                        bindPostEvents(document.getElementById('ibb-post-' + resp.data.post_id));

                        // Reset form
                        document.getElementById('ibb-title').value = '';
                        document.getElementById('ibb-category').value = '';
                        document.getElementById('ibb-content').value = '';
                        ibbRemoveImg();
                        ibbCloseModal();
                        btn.disabled = false;
                        setFormStatus('', '');
                    } else {
                        setFormStatus(resp.data || 'Error posting.', 'err');
                        btn.disabled = false;
                    }
                })
                .catch(function() { setFormStatus('Network error.', 'err'); btn.disabled = false; });
        });

        function setFormStatus(msg, type) {
            var el = document.getElementById('ibb-form-status');
            el.textContent = msg;
            el.className = 'ibb-form-status' + (type ? ' ' + type : '');
        }

        // ── Reply handling ────────────────────────────────────────────────────

        var replyParents = {}; // post_id → parent comment id

        function bindPostEvents(postEl) {
            if (!postEl) return;
            var postId = postEl.dataset.id;

            // Reply buttons on comments
            postEl.querySelectorAll('.ibb-reply-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var parent = btn.dataset.parent;
                    var author = btn.dataset.author;
                    replyParents[postId] = parent;
                    var replyTo = document.getElementById('ibb-reply-to-' + postId);
                    replyTo.style.display = 'flex';
                    replyTo.innerHTML = '↩ Replying to <strong style="margin-left:4px">' + author + '</strong><button class="ibb-cancel-thread-btn" onclick="ibbCancelThread(\'' + postId + '\')">✕</button>';
                    var input = document.getElementById('ibb-reply-input-' + postId);
                    if (input) { input.focus(); }
                    var cancelBtn = document.getElementById('ibb-reply-form-' + postId).querySelector('.ibb-cancel-reply-btn');
                    if (cancelBtn) cancelBtn.style.display = 'inline-block';
                });
            });

            // Submit reply
            var submitBtn = postEl.querySelector('.ibb-submit-reply-btn');
            if (submitBtn) {
                submitBtn.addEventListener('click', function() {
                    var content = document.getElementById('ibb-reply-input-' + postId).value.trim();
                    if (!content) return;
                    var parent = replyParents[postId] || 0;

                    var fd = new FormData();
                    fd.append('action', 'ivy_bulletin_reply');
                    fd.append('nonce', nonce);
                    fd.append('post_id', postId);
                    fd.append('parent_id', parent);
                    fd.append('content', content);

                    submitBtn.disabled = true;
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(resp) {
                            if (resp.success) {
                                var comments = document.getElementById('ibb-comments-' + postId);
                                var tmp = document.createElement('div');
                                tmp.innerHTML = resp.data.html;
                                var newComment = tmp.firstElementChild;
                                comments.appendChild(newComment);
                                bindCommentEvents(newComment, postId);
                                document.getElementById('ibb-reply-input-' + postId).value = '';
                                ibbCancelThread(postId);
                            }
                            submitBtn.disabled = false;
                        })
                        .catch(function() { submitBtn.disabled = false; });
                });
            }

            // Cancel reply
            var cancelBtn = postEl.querySelector('.ibb-cancel-reply-btn');
            if (cancelBtn) {
                cancelBtn.addEventListener('click', function() { ibbCancelThread(postId); });
            }

            // Toggle close
            var toggleBtn = postEl.querySelector('.ibb-toggle-btn');
            if (toggleBtn) {
                toggleBtn.addEventListener('click', function() {
                    var fd = new FormData();
                    fd.append('action', 'ivy_bulletin_toggle_status');
                    fd.append('nonce', nonce);
                    fd.append('post_id', postId);
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(resp) {
                            if (resp.success) {
                                var el = document.getElementById('ibb-post-' + postId);
                                if (resp.data.status === 'closed') {
                                    el.classList.add('ibb-post--closed');
                                    toggleBtn.textContent = '🔓 Reopen';
                                    // Remove reply form
                                    var rf = document.getElementById('ibb-reply-form-' + postId);
                                    if (rf) rf.style.display = 'none';
                                    // Add resolved badge
                                    var meta = el.querySelector('.ibb-post-meta');
                                    if (meta && !el.querySelector('.ibb-closed-badge')) {
                                        var badge = document.createElement('span');
                                        badge.className = 'ibb-closed-badge';
                                        badge.textContent = 'Resolved';
                                        el.querySelector('.ibb-post-header').appendChild(badge);
                                    }
                                } else {
                                    el.classList.remove('ibb-post--closed');
                                    toggleBtn.textContent = '✓ Mark Resolved';
                                    var rf = document.getElementById('ibb-reply-form-' + postId);
                                    if (rf) rf.style.display = 'block';
                                    var badge = el.querySelector('.ibb-closed-badge');
                                    if (badge) badge.remove();
                                }
                            }
                        });
                });
            }

            // Flag
            var flagBtn = postEl.querySelector('.ibb-flag-btn');
            if (flagBtn) {
                flagBtn.addEventListener('click', function() {
                    if (!confirm('Flag this post as inappropriate?')) return;
                    var fd = new FormData();
                    fd.append('action', 'ivy_bulletin_flag');
                    fd.append('nonce', nonce);
                    fd.append('post_id', postId);
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(resp) {
                            if (resp.success) {
                                flagBtn.textContent = 'Flagged (' + resp.data.count + ')';
                                flagBtn.disabled = true;
                            } else {
                                alert(resp.data || 'Could not flag post.');
                            }
                        });
                });
            }

            // Delete
            var deleteBtn = postEl.querySelector('.ibb-delete-btn');
            if (deleteBtn) {
                deleteBtn.addEventListener('click', function() {
                    if (!confirm('Delete this post? This cannot be undone.')) return;
                    var fd = new FormData();
                    fd.append('action', 'ivy_bulletin_delete');
                    fd.append('nonce', nonce);
                    fd.append('post_id', postId);
                    fetch(ajaxUrl, { method: 'POST', body: fd })
                        .then(function(r) { return r.json(); })
                        .then(function(resp) {
                            if (resp.success) {
                                postEl.style.transition = 'opacity .3s';
                                postEl.style.opacity = '0';
                                setTimeout(function() { postEl.remove(); }, 300);
                            } else {
                                alert(resp.data || 'Could not delete post.');
                            }
                        });
                });
            }
        }

        function bindCommentEvents(commentEl, postId) {
            commentEl.querySelectorAll('.ibb-reply-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    replyParents[postId] = btn.dataset.parent;
                    var replyTo = document.getElementById('ibb-reply-to-' + postId);
                    replyTo.style.display = 'flex';
                    replyTo.innerHTML = '↩ Replying to <strong style="margin-left:4px">' + btn.dataset.author + '</strong><button class="ibb-cancel-thread-btn" onclick="ibbCancelThread(\'' + postId + '\')">✕</button>';
                    document.getElementById('ibb-reply-input-' + postId).focus();
                });
            });
        }

        window.ibbCancelThread = function(postId) {
            replyParents[postId] = 0;
            var replyTo = document.getElementById('ibb-reply-to-' + postId);
            if (replyTo) replyTo.style.display = 'none';
        };

        // Bind all existing posts on load
        document.querySelectorAll('.ibb-post').forEach(function(el) { bindPostEvents(el); });

        // ── Image lightbox ────────────────────────────────────────────────────

        window.ibbOpenImage = function(url) {
            document.getElementById('ibb-lightbox-img').src = url;
            document.getElementById('ibb-lightbox').classList.add('open');
            document.body.style.overflow = 'hidden';
        };

        window.ibbCloseLightbox = function() {
            document.getElementById('ibb-lightbox').classList.remove('open');
            document.body.style.overflow = '';
        };

    })();
    </script>

    <?php
    return ob_get_clean();
});
