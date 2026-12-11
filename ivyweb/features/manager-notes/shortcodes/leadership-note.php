<?php
/**
 * Shortcode: [ivy_leadership_note]
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('ivy_leadership_note', function() {
    if (is_admin()) return '';

    $q = new WP_Query([
        'post_type'      => 'leadership_note',
        'posts_per_page' => 1,
        'post_status'    => 'publish',
        'orderby'        => 'date',
        'order'          => 'DESC',
    ]);

    if (!$q->have_posts()) return '';
    $q->the_post();
    $post_id     = get_the_ID();
    $content     = apply_filters('the_content', get_the_content());
    $date        = get_the_title();
    $departments = get_post_meta($post_id, '_ln_departments', true);
    $departments = is_array($departments) ? $departments : [];
    $can_edit = current_user_can('administrator') || current_user_can('manage_ivy_fools') || current_user_can(IVY_NOTES_CAP);
    $edit_nonce = $can_edit ? wp_create_nonce('ivy_ln_edit_nonce') : '';

    ob_start(); ?>
    <style>
    .ivy-ln-dept { margin-bottom: 16px; }
    .ivy-ln-dept:last-child { margin-bottom: 0; }
    .ivy-ln-dept-name { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: rgba(0,0,0,.55); margin-bottom: 6px; }
    .ivy-ln-note { border: 1px solid rgba(0,0,0,.12); border-radius: 8px; background: rgba(255,255,255,.55); margin-bottom: 8px; overflow: hidden; }
    .ivy-ln-note:last-child { margin-bottom: 0; }
    .ivy-ln-note-head { padding: 10px 12px; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .ivy-ln-note-head:hover { background: rgba(255,255,255,.4); }
    .ivy-ln-note-text { font-size: 14px; color: #1d2327; }
    .ivy-ln-chevron { transition: transform .15s; flex-shrink: 0; color: rgba(0,0,0,.4); font-size: 12px; }
    .ivy-ln-note.open .ivy-ln-chevron { transform: rotate(180deg); }
    .ivy-ln-note-detail { display: none; padding: 0 12px 12px; border-top: 1px solid rgba(0,0,0,.08); }
    .ivy-ln-note.open .ivy-ln-note-detail { display: block; }
    .ivy-ln-addnote { font-size: 13px; color: #444; margin: 8px 0; }
    .ivy-ln-pills { display: flex; gap: 6px; flex-wrap: wrap; }
    .ivy-ln-pill { background: rgba(0,115,170,.1); color: #0073aa; border-radius: 20px; padding: 3px 10px; font-size: 11px; font-weight: 600; }
    </style>
    <div class="ivy-dash-card card-notes" style="border-radius:var(--ivy-card-radius,12px);background-color:var(--blue-bg,#b3d9e8);">
        <div class="ivy-section-title">Leadership Notes</div>
        <div class="ivy-notes-content-area" style="padding:var(--ivy-header-padding,70px) 20px 20px 20px;">

            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:15px;flex-wrap:wrap;gap:8px;">
                <div style="font-weight:bold;color:var(--ivy-link-icon,#d63638);"><?php echo esc_html($date); ?></div>
                <?php if ($can_edit): ?>
                <button type="button"
                    onclick="ivyLnOpenEdit(<?php echo $post_id; ?>)"
                    style="background:none;border:1px solid rgba(0,0,0,.2);border-radius:5px;padding:4px 10px;font-size:12px;cursor:pointer;color:#444;line-height:1.4;">
                    ✏️ Edit
                </button>
                <?php endif; ?>
            </div>

            <!-- Display view -->
            <div id="ivy-ln-display-<?php echo $post_id; ?>">
                <?php echo ivy_notes_render_leadership_departments_html($post_id, $departments, $content); ?>
            </div>

            <!-- Inline edit form (hidden until button clicked) -->
            <?php if ($can_edit):
                $edit_depts = [];
                foreach (IVY_NOTES_DEPARTMENTS as $dept_key => $dept_label) {
                    if ($dept_key === 'agenda') continue;
                    $edit_depts[$dept_key] = [
                        'label' => $dept_label,
                        'notes' => $departments[$dept_key]['notes'] ?? [],
                    ];
                }
                $edit_row = function($note = []) {
                    $note = wp_parse_args($note, ['text' => '', 'addnote' => '', 'notable' => '', 'keydate' => '']);
                    ob_start(); ?>
                    <div class="ivy-ln-edit-row">
                        <input type="text" class="ln-edit-text"    value="<?php echo esc_attr($note['text']); ?>"    placeholder="Note text *">
                        <input type="text" class="ln-edit-addnote" value="<?php echo esc_attr($note['addnote']); ?>" placeholder="Additional note (expandable)">
                        <input type="text" class="ln-edit-notable" value="<?php echo esc_attr($note['notable']); ?>" placeholder="Notable people (expandable)">
                        <input type="text" class="ln-edit-keydate" value="<?php echo esc_attr($note['keydate']); ?>" placeholder="Key date (expandable)">
                        <button type="button" class="ln-edit-remove" onclick="this.closest('.ivy-ln-edit-row').remove()" aria-label="Remove note">✕</button>
                    </div>
                    <?php return ob_get_clean();
                };
            ?>
            <style>
            .ivy-ln-edit-dept { background: rgba(255,255,255,.6); border: 1px solid rgba(0,0,0,.1); border-radius: 8px; padding: 12px; margin-bottom: 10px; }
            .ivy-ln-edit-dept-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: rgba(0,0,0,.55); margin-bottom: 8px; }
            .ivy-ln-edit-row { display: grid; grid-template-columns: 1.3fr 1fr 1fr 1fr auto; gap: 6px; margin-bottom: 6px; align-items: center; }
            .ivy-ln-edit-row input { width: 100%; padding: 6px 8px; border: 1px solid #ccc; border-radius: 4px; font-size: 12px; box-sizing: border-box; }
            .ln-edit-remove { background: none; border: 1px solid #e0a0a0; border-radius: 4px; color: #d63638; cursor: pointer; padding: 5px 9px; font-size: 11px; }
            .ivy-ln-edit-add { background: none; border: 1px dashed #999; border-radius: 5px; padding: 5px 12px; font-size: 12px; cursor: pointer; color: #555; }
            @media (max-width: 700px) { .ivy-ln-edit-row { grid-template-columns: 1fr; } }
            </style>
            <div id="ivy-ln-edit-<?php echo $post_id; ?>" style="display:none;" data-nonce="<?php echo esc_attr($edit_nonce); ?>">
                <?php foreach ($edit_depts as $dept_key => $dept): ?>
                <div class="ivy-ln-edit-dept" data-dept="<?php echo esc_attr($dept_key); ?>">
                    <div class="ivy-ln-edit-dept-label"><?php echo esc_html($dept['label']); ?></div>
                    <div class="ivy-ln-edit-notes" id="ivy-ln-edit-notes-<?php echo $post_id . '-' . esc_attr($dept_key); ?>">
                        <?php foreach ($dept['notes'] as $note) echo $edit_row($note); ?>
                    </div>
                    <button type="button" class="ivy-ln-edit-add" onclick="ivyLnAddNoteRow('<?php echo $post_id; ?>','<?php echo esc_js($dept_key); ?>')">+ Add note</button>
                </div>
                <?php endforeach; ?>

                <div style="display:flex;gap:8px;margin-top:8px;align-items:center;">
                    <button type="button" onclick="ivyLnSave(<?php echo $post_id; ?>)"
                        style="background:#0073aa;color:#fff;border:none;border-radius:5px;padding:7px 16px;font-size:13px;font-weight:700;cursor:pointer;">
                        Save
                    </button>
                    <button type="button" onclick="ivyLnCancelEdit(<?php echo $post_id; ?>)"
                        style="background:none;border:1px solid #ccc;border-radius:5px;padding:7px 16px;font-size:13px;cursor:pointer;color:#444;">
                        Cancel
                    </button>
                    <span id="ivy-ln-saving-<?php echo $post_id; ?>" style="font-size:12px;color:#888;display:none;">Saving…</span>
                </div>
                <p style="margin:8px 0 0;font-size:11px;color:#888;">
                    Notable people and key date show as small pills only when a note is expanded. Blank note-text rows are ignored on save.
                </p>
            </div>
            <?php endif; ?>

            <div style="margin-top:20px;border-top:1px solid rgba(0,0,0,0.1);padding-top:15px;">
                <a href="/index.php/tools/leadership-notes-list/ " style="color:var(--ivy-action,#0073aa);font-weight:700;text-decoration:underline;font-size:0.85rem;">View Archive →</a>
            </div>
        </div>
    </div>

    <script>
    function ivyLnToggleNote(uid) {
        var el = document.getElementById(uid);
        if (el) el.classList.toggle('open');
    }
    </script>

    <?php if ($can_edit): ?>
    <script>
    var ivyLnAjax = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;

    function ivyLnOpenEdit(postId) {
        document.getElementById('ivy-ln-display-' + postId).style.display = 'none';
        var editDiv = document.getElementById('ivy-ln-edit-' + postId);
        editDiv.style.display = 'block';
    }

    function ivyLnCancelEdit(postId) {
        document.getElementById('ivy-ln-display-' + postId).style.display = '';
        document.getElementById('ivy-ln-edit-'    + postId).style.display = 'none';
    }

    function ivyLnBuildEditRow() {
        var wrap = document.createElement('div');
        wrap.className = 'ivy-ln-edit-row';
        wrap.innerHTML =
            '<input type="text" class="ln-edit-text" placeholder="Note text *">' +
            '<input type="text" class="ln-edit-addnote" placeholder="Additional note (expandable)">' +
            '<input type="text" class="ln-edit-notable" placeholder="Notable people (expandable)">' +
            '<input type="text" class="ln-edit-keydate" placeholder="Key date (expandable)">' +
            '<button type="button" class="ln-edit-remove" aria-label="Remove note">✕</button>';
        wrap.querySelector('.ln-edit-remove').onclick = function() { wrap.remove(); };
        return wrap;
    }

    function ivyLnAddNoteRow(postId, deptKey) {
        var container = document.getElementById('ivy-ln-edit-notes-' + postId + '-' + deptKey);
        if (!container) return;
        var row = ivyLnBuildEditRow();
        container.appendChild(row);
        row.querySelector('.ln-edit-text').focus();
    }

    function ivyLnSave(postId) {
        var editDiv = document.getElementById('ivy-ln-edit-' + postId);
        var saving  = document.getElementById('ivy-ln-saving-' + postId);
        var nonce   = editDiv.dataset.nonce;

        var departments = {};
        editDiv.querySelectorAll('.ivy-ln-edit-dept').forEach(function(deptEl) {
            var dept = deptEl.dataset.dept;
            var notes = [];
            deptEl.querySelectorAll('.ivy-ln-edit-row').forEach(function(row) {
                var text = row.querySelector('.ln-edit-text').value.trim();
                if (!text) return;
                notes.push({
                    text:    text,
                    addnote: row.querySelector('.ln-edit-addnote').value.trim(),
                    notable: row.querySelector('.ln-edit-notable').value.trim(),
                    keydate: row.querySelector('.ln-edit-keydate').value.trim()
                });
            });
            departments[dept] = notes;
        });

        saving.style.display = 'inline';

        var fd = new FormData();
        fd.append('action',      'ivy_ln_save_structured');
        fd.append('nonce',       nonce);
        fd.append('post_id',     postId);
        fd.append('departments', JSON.stringify(departments));

        fetch(ivyLnAjax, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                saving.style.display = 'none';
                if (resp.success) {
                    document.getElementById('ivy-ln-display-' + postId).innerHTML = resp.data.rendered;
                    ivyLnCancelEdit(postId);
                } else {
                    alert('Error saving: ' + (resp.data || 'Please try again.'));
                }
            })
            .catch(function() {
                saving.style.display = 'none';
                alert('Connection error — please try again.');
            });
    }
    </script>
    <?php endif; ?>

    <?php
    wp_reset_postdata();
    return ob_get_clean();
});

// =============================================================================
// [ivy_leadership_notes] — Full archive
// =============================================================================

add_shortcode('ivy_leadership_notes', function() {
    if (is_admin()) return '';
    $q = new WP_Query(['post_type' => 'leadership_note', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    if (!$q->have_posts()) return '<p>No notes found in archive.</p>';
    ob_start(); ?>
    <style>
    /* Same department/note styles as [ivy_leadership_note] — the archive page
       doesn't include that card, so they're repeated here. */
    .ivy-notes-archive-container .ivy-ln-dept { margin-bottom: 16px; }
    .ivy-notes-archive-container .ivy-ln-dept:last-child { margin-bottom: 0; }
    .ivy-notes-archive-container .ivy-ln-dept-name { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: rgba(0,0,0,.55); margin-bottom: 6px; }
    .ivy-notes-archive-container .ivy-ln-note { border: 1px solid rgba(0,0,0,.12); border-radius: 8px; background: rgba(0,0,0,.02); margin-bottom: 8px; overflow: hidden; }
    .ivy-notes-archive-container .ivy-ln-note:last-child { margin-bottom: 0; }
    .ivy-notes-archive-container .ivy-ln-note-head { padding: 10px 12px; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .ivy-notes-archive-container .ivy-ln-note-head:hover { background: rgba(0,0,0,.03); }
    .ivy-notes-archive-container .ivy-ln-note-text { font-size: 14px; color: #1d2327; }
    .ivy-notes-archive-container .ivy-ln-chevron { transition: transform .15s; flex-shrink: 0; color: rgba(0,0,0,.4); font-size: 12px; }
    .ivy-notes-archive-container .ivy-ln-note.open .ivy-ln-chevron { transform: rotate(180deg); }
    .ivy-notes-archive-container .ivy-ln-note-detail { display: none; padding: 0 12px 12px; border-top: 1px solid rgba(0,0,0,.08); }
    .ivy-notes-archive-container .ivy-ln-note.open .ivy-ln-note-detail { display: block; }
    .ivy-notes-archive-container .ivy-ln-addnote { font-size: 13px; color: #444; margin: 8px 0; }
    .ivy-notes-archive-container .ivy-ln-pills { display: flex; gap: 6px; flex-wrap: wrap; }
    .ivy-notes-archive-container .ivy-ln-pill { background: rgba(0,115,170,.1); color: #0073aa; border-radius: 20px; padding: 3px 10px; font-size: 11px; font-weight: 600; }
    </style>
    <div class="ivy-notes-archive-container" style="max-width:900px;margin:0 auto;padding:20px;">
        <?php while ($q->have_posts()): $q->the_post();
            $post_id     = get_the_ID();
            $departments = get_post_meta($post_id, '_ln_departments', true);
            $departments = is_array($departments) ? $departments : [];
            $content     = apply_filters('the_content', get_the_content());
        ?>
            <div class="ivy-archive-item" style="background:#fff;padding:30px;border-radius:var(--ivy-card-radius,12px);border:1px solid #e2e8f0;margin-bottom:30px;box-shadow:0 4px 6px rgba(0,0,0,0.05);">
                <div style="font-weight:bold;color:var(--ivy-link-icon,#d63638);font-size:1rem;margin-bottom:10px;display:flex;align-items:center;gap:8px;">
                    <span class="dashicons dashicons-calendar-alt"></span>
                    <?php echo get_the_date('F j, Y'); ?>
                </div>
                <h2 style="margin:0 0 20px;color:#1e293b;font-size:1.8rem;"><?php the_title(); ?></h2>
                <div class="entry-content" style="line-height:1.6;color:#475569;font-size:1.1rem;">
                    <?php // Department-grouped notes (same renderer as the dashboard card); falls back to post content for older posts
                    echo ivy_notes_render_leadership_departments_html($post_id, $departments, $content); ?>
                </div>
            </div>
        <?php endwhile; wp_reset_postdata(); ?>
    </div>
    <script>
    window.ivyLnToggleNote = window.ivyLnToggleNote || function(uid) {
        var el = document.getElementById(uid);
        if (el) el.classList.toggle('open');
    };
    </script>
    <?php return ob_get_clean();
});