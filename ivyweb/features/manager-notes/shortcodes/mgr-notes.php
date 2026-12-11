<?php
/**
 * Shortcode: [ivy_mgr_notes]
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('ivy_mgr_notes', function($atts) {
    if (is_admin()) return '';

    if (!is_user_logged_in() || !current_user_can(IVY_NOTES_CAP)) {
        return '<p style="color:#888;font-style:italic;">You do not have permission to view meeting notes.</p>';
    }

    $atts     = shortcode_atts(['week' => ''], $atts);
    $week_key = $atts['week'] ? sanitize_text_field($atts['week']) : ivy_notes_current_week_key();
    $grouped  = ivy_notes_get_week_notes($week_key);
    $ntw      = ivy_notes_get_ntw($week_key);
    $depts    = IVY_NOTES_DEPARTMENTS;
    $archived = ivy_notes_is_archived($week_key);

    $total_notes    = 0;
    $total_selected = 0;
    foreach ($grouped as $dept_notes) {
        foreach ($dept_notes as $n) {
            $total_notes++;
            if (get_post_meta($n->ID, '_note_selected', true) === '1') $total_selected++;
        }
    }

    // Status summary — which depts have submitted, marked nothing, or are pending
    $done_depts = $nothing_depts = $pending_depts = [];
    foreach ($depts as $key => $label) {
        if ($key === 'agenda') continue;
        if (!empty($ntw[$key]))         $nothing_depts[] = $label;
        elseif (!empty($grouped[$key])) $done_depts[]    = $label;
        else                            $pending_depts[] = $label;
    }

    $nonce = wp_create_nonce('ivy_notes_toggle_nonce');

    ob_start(); ?>

    <style>
    .ivym-wrap { font-family: inherit; max-width: 940px; margin: 0 auto; }
    .ivym-header { background: #1d2327; color: #fff; border-radius: 10px 10px 0 0; padding: 18px 28px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
    .ivym-header-title { font-size: 20px; font-weight: 700; }
    .ivym-header-sub { font-size: 11px; text-transform: uppercase; letter-spacing: .08em; color: #aaa; margin-bottom: 4px; }
    .ivym-badges { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .ivym-badge { border-radius: 20px; padding: 4px 14px; font-size: 13px; }
    .ivym-badge-neutral { background: rgba(255,255,255,.1); }
    .ivym-badge-green { background: #00a32a; font-weight: 600; }
    .ivym-badge-grey { background: #555; }
    .ivym-legend { background: #f9f9f9; border-left: 1px solid #e0e0e0; border-right: 1px solid #e0e0e0; padding: 9px 28px; display: flex; gap: 20px; font-size: 12px; color: #666; border-bottom: 1px solid #e8e8e8; flex-wrap: wrap; }
    .ivym-body { border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 10px 10px; overflow: hidden; }
    .ivym-dept { border-bottom: 2px solid #e8e8e8; }
    .ivym-dept:last-child { border-bottom: none; }
    .ivym-dept-head { padding: 9px 20px 9px 28px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #e8e8e8; }
    .ivym-dept-head-dark { background: #1d2327; color: #fff; border-bottom-color: #333; }
    .ivym-dept-head-light { background: #f6f7f7; color: #1d2327; }
    .ivym-dept-name { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; }
    .ivym-dept-badge { background: #00a32a; color: #fff; border-radius: 20px; padding: 2px 10px; font-size: 11px; font-weight: 600; }
    .ivym-note-row { display: flex; align-items: flex-start; gap: 14px; padding: 12px 20px 12px 16px; border-bottom: 1px solid #f0f0f0; transition: background .15s; cursor: pointer; }
    .ivym-note-row:last-child { border-bottom: none; }
    .ivym-note-row:hover { background: #fafafa !important; }
    .ivym-note-row.is-shared { background: #f0fdf4 !important; }
    .ivym-note-row.is-shared:hover { background: #e8faf0 !important; }
    .ivym-checkbox { flex-shrink: 0; width: 22px; height: 22px; margin-top: 1px; display: flex; align-items: center; justify-content: center; }
    .ivym-cb-btn { background: none; border: 2px solid #d0d0d0; border-radius: 5px; width: 22px; height: 22px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: border-color .15s, background .15s; padding: 0; position: relative; }
    .ivym-cb-btn.checked { background: #00a32a; border-color: #00a32a; }
    .ivym-cb-btn .check-icon { display: none; color: #fff; font-size: 14px; line-height: 1; font-weight: 700; }
    .ivym-cb-btn.checked .check-icon { display: block; }
    .ivym-cb-btn .saving-ring { display: none; width: 12px; height: 12px; border: 2px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 50%; animation: ivym-spin .6s linear infinite; }
    .ivym-cb-btn.saving .check-icon { display: none; }
    .ivym-cb-btn.saving .saving-ring { display: block; }
    @keyframes ivym-spin { to { transform: rotate(360deg); } }
    .ivym-note-body { flex: 1; min-width: 0; }
    .ivym-note-text { font-size: 14px; line-height: 1.55; color: #333; transition: color .15s, font-weight .15s; }
    .ivym-note-row.is-shared .ivym-note-text { color: #166534; font-weight: 600; }
    .ivym-note-author { font-size: 11.5px; color: #999; margin-top: 3px; }
    .ivym-share-pill { flex-shrink: 0; opacity: 0; transition: opacity .2s; }
    .ivym-note-row.is-shared .ivym-share-pill { opacity: 1; }
    .ivym-note-row.is-completed { background: #f0fdf4 !important; }
    .ivym-note-row.is-completed .ivym-note-text { color: #166534; text-decoration: line-through; opacity: .7; }
    .ivym-complete-btn.checked { background: #00a32a !important; border-color: #00a32a !important; }
    .ivym-share-pill span { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; border-radius: 20px; padding: 3px 11px; font-size: 11px; font-weight: 600; white-space: nowrap; }
    .ivym-empty { padding: 12px 28px; font-size: 13.5px; color: #aaa; font-style: italic; background: #fff; }
    .ivym-footer { margin-top: 14px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; }
    .ivym-footer-left { font-size: 12px; color: #aaa; }
    .ivym-footer-right { font-size: 12px; }
    .ivym-save-toast { position: fixed; bottom: 24px; right: 24px; background: #1d2327; color: #fff; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: 600; opacity: 0; pointer-events: none; transition: opacity .3s; z-index: 9999; }
    .ivym-save-toast.show { opacity: 1; }
    .ivym-status-bar { background:#f9f9f9;border-left:1px solid #e0e0e0;border-right:1px solid #e0e0e0;padding:9px 20px;display:flex;gap:6px;flex-wrap:wrap;border-bottom:1px solid #e8e8e8; }

    /* ── Dark Mode Overrides ───────────────────────────────────────────────
       Neve uses [data-neve-theme="dark"] on <html> as its dark mode selector
       (same pattern as features/meeting-rooms/assets/meeting-rooms.css and the
       BetterDocs overrides in assets/css/dashboard.css). This shortcode had
       no dark mode handling at all — the card, legend, department headers,
       and note text all stayed hard-coded light-mode colors. Small colored
       status chips/pills (done/nothing/pending, share, internal note, etc.)
       are left alone — they're self-contained color blocks that read fine
       on either background, same as elsewhere in the codebase.
       ───────────────────────────────────────────────────────────────────── */
    [data-neve-theme="dark"] .ivym-status-bar,
    [data-neve-theme="dark"] .ivym-legend {
        background: #262626 !important;
        border-color: #444 !important;
        color: #bbb !important;
    }
    [data-neve-theme="dark"] .ivym-legend span { color: #bbb !important; }
    [data-neve-theme="dark"] .ivym-body {
        border-color: #444 !important;
    }
    [data-neve-theme="dark"] .ivym-dept {
        border-bottom-color: #333 !important;
    }
    [data-neve-theme="dark"] .ivym-dept-head-light {
        background: #2a2a2a !important;
        color: #f0f0f0 !important;
    }
    [data-neve-theme="dark"] .ivym-note-row {
        border-bottom-color: #333 !important;
    }
    [data-neve-theme="dark"] .ivym-note-row:hover {
        background: #262626 !important;
    }
    [data-neve-theme="dark"] .ivym-note-row.is-shared {
        background: rgba(0,163,42,.15) !important;
    }
    [data-neve-theme="dark"] .ivym-note-row.is-shared:hover {
        background: rgba(0,163,42,.22) !important;
    }
    [data-neve-theme="dark"] .ivym-note-row.is-completed {
        background: rgba(0,163,42,.12) !important;
    }
    [data-neve-theme="dark"] .ivym-note-text {
        color: #eaeaea !important;
    }
    [data-neve-theme="dark"] .ivym-note-row.is-shared .ivym-note-text,
    [data-neve-theme="dark"] .ivym-note-row.is-completed .ivym-note-text {
        color: #4ade80 !important;
    }
    [data-neve-theme="dark"] .ivym-note-author {
        color: #999 !important;
    }
    [data-neve-theme="dark"] .ivym-cb-btn {
        border-color: #555 !important;
    }
    [data-neve-theme="dark"] .ivym-empty {
        background: #1d1d1d !important;
        color: #888 !important;
    }
    [data-neve-theme="dark"] .ivym-footer-left {
        color: #999 !important;
    }
    </style>

    <div class="ivym-wrap" id="ivy-meeting-<?php echo esc_attr($week_key); ?>">

        <!-- Add / Edit Notes — opens modal -->
        <div style="margin-bottom:12px;text-align:right;">
            <?php if (!$archived): ?>
            <button type="button" onclick="ivymOpenModal()"
               style="background:#0073aa;color:#fff;padding:10px 22px;border-radius:6px;font-size:14px;font-weight:700;border:none;cursor:pointer;line-height:1.4;">
                ✏️ Add / Edit Notes
            </button>
            <?php endif; ?>
        </div>

        <!-- Header -->
        <div class="ivym-header">
            <div>
                <div class="ivym-header-sub">Manager Meeting Notes</div>
                <div class="ivym-header-title"><?php echo esc_html(ivy_notes_week_label($week_key)); ?></div>
            </div>
            <div class="ivym-badges">
                <span class="ivym-badge ivym-badge-neutral">
                    <?php echo $total_notes; ?> note<?php echo $total_notes !== 1 ? 's' : ''; ?>
                </span>
                <span class="ivym-badge ivym-badge-green" id="ivym-share-count-badge" <?php echo $total_selected === 0 ? 'style="display:none"' : ''; ?>>
                    ✓ <span id="ivym-share-count"><?php echo $total_selected; ?></span> to share
                </span>
                <?php if ($archived): ?>
                <span class="ivym-badge ivym-badge-grey">Archived</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Status bar -->
        <div class="ivym-status-bar">
            <?php foreach ($done_depts    as $l): ?><span style="padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#d1fae5;color:#065f46;">✓ <?php echo esc_html($l); ?></span><?php endforeach; ?>
            <?php foreach ($nothing_depts as $l): ?><span style="padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#fef9c3;color:#713f12;">— <?php echo esc_html($l); ?></span><?php endforeach; ?>
            <?php foreach ($pending_depts as $l): ?><span style="padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600;background:#fee2e2;color:#991b1b;">⏳ <?php echo esc_html($l); ?></span><?php endforeach; ?>
        </div>

        <!-- Legend -->
        <div class="ivym-legend">
            <span>
                <span style="display:inline-block;width:14px;height:14px;background:#00a32a;border-radius:3px;vertical-align:middle;margin-right:5px;"></span>
                Checked = share in Leadership Notes
            </span>
            <span style="color:#bbb;">Click any row to toggle</span>
        </div>

        <!-- Department sections -->
        <div class="ivym-body">
            <?php foreach ($depts as $dept_key => $dept_label):
                $notes        = $grouped[$dept_key] ?? [];
                $is_agenda    = ($dept_key === 'agenda');
                $dept_selected_count = count(array_filter($notes, fn($n) => get_post_meta($n->ID, '_note_selected', true) === '1'));
            ?>
            <div class="ivym-dept" id="ivym-dept-<?php echo esc_attr($dept_key); ?>">

                <div class="ivym-dept-head <?php echo $is_agenda ? 'ivym-dept-head-dark' : 'ivym-dept-head-light'; ?>">
                    <span class="ivym-dept-name"><?php echo esc_html($dept_label); ?></span>
                    <?php if (!$is_agenda): ?>
                    <div style="display:flex;gap:8px;align-items:center;">
                        <?php if (!empty($ntw[$dept_key])): ?>
                            <span style="background:#fef9c3;color:#713f12;border-radius:20px;padding:2px 10px;font-size:11px;font-weight:600;border:1px solid #fde68a;">— Nothing this week</span>
                        <?php endif; ?>
                        <span class="ivym-dept-badge" id="ivym-dept-badge-<?php echo esc_attr($dept_key); ?>"
                            <?php echo $dept_selected_count === 0 ? 'style="display:none"' : ''; ?>>
                            <span class="ivym-dept-badge-num"><?php echo $dept_selected_count; ?></span> to share
                        </span>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if (empty($notes)): ?>
                    <div class="ivym-empty">Nothing this week</div>
                <?php else: ?>
                    <?php foreach ($notes as $note):
                        $selected  = get_post_meta($note->ID, '_note_selected', true) === '1';
                        $completed = get_post_meta($note->ID, '_note_completed', true) === '1';
                        $author    = get_post_meta($note->ID, '_note_author',   true);
                        $addnote   = get_post_meta($note->ID, '_note_addnote',  true);
                        $notable   = get_post_meta($note->ID, '_note_notable',  true);
                        $keydate   = get_post_meta($note->ID, '_note_keydate',  true);
                        $internal  = get_post_meta($note->ID, '_note_internal', true);
                    ?>
                    <div class="ivym-note-row <?php echo (!$is_agenda && $selected) ? 'is-shared' : ''; ?> <?php echo ($is_agenda && $completed) ? 'is-completed' : ''; ?>"
                         id="ivym-row-<?php echo $note->ID; ?>"
                         data-note-id="<?php echo $note->ID; ?>"
                         data-selected="<?php echo $selected ? '1' : '0'; ?>"
                         data-dept="<?php echo esc_attr($dept_key); ?>"
                         <?php echo (!$archived && !$is_agenda) ? 'onclick="ivymToggle(this)"' : ''; ?>
                         title="<?php echo ($archived || $is_agenda) ? '' : ($selected ? 'Click to uncheck' : 'Click to mark for sharing'); ?>">

                        <div class="ivym-checkbox">
                            <?php if ($is_agenda): ?>
                                <button class="ivym-cb-btn ivym-complete-btn <?php echo $completed ? 'checked' : ''; ?>"
                                        type="button"
                                        <?php echo $archived ? 'disabled' : ''; ?>
                                        title="<?php echo $completed ? 'Mark incomplete' : 'Mark complete'; ?>"
                                        onclick="event.stopPropagation(); ivymToggleComplete(<?php echo $note->ID; ?>, this)">
                                    <span class="check-icon">✓</span>
                                    <span class="saving-ring"></span>
                                </button>
                            <?php else: ?>
                                <button class="ivym-cb-btn <?php echo $selected ? 'checked' : ''; ?>"
                                        id="ivym-cb-<?php echo $note->ID; ?>"
                                        type="button"
                                        <?php echo $archived ? 'disabled' : ''; ?>
                                        onclick="event.stopPropagation(); ivymToggle(document.getElementById('ivym-row-<?php echo $note->ID; ?>'))">
                                    <span class="check-icon">✓</span>
                                    <span class="saving-ring"></span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <div class="ivym-note-body">
                            <div class="ivym-note-text"><?php echo esc_html($note->post_title); ?></div>
                            <?php if (!$is_agenda && ($addnote || $notable || $keydate)): ?>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:4px;">
                                <?php if ($addnote): ?><span style="background:#f1f5f9;border-radius:3px;padding:2px 7px;font-size:11px;color:#555;"><?php echo esc_html($addnote); ?></span><?php endif; ?>
                                <?php if ($notable): ?><span style="background:#f1f5f9;border-radius:3px;padding:2px 7px;font-size:11px;color:#555;">👤 <?php echo esc_html($notable); ?></span><?php endif; ?>
                                <?php if ($keydate): ?><span style="background:#f1f5f9;border-radius:3px;padding:2px 7px;font-size:11px;color:#555;">📅 <?php echo esc_html($keydate); ?></span><?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if (!$is_agenda && $internal): ?>
                            <div style="margin-top:4px;"><span style="background:#fef3c7;border-radius:3px;padding:2px 7px;font-size:11px;color:#78350f;">🔒 <?php echo esc_html($internal); ?></span></div>
                            <?php endif; ?>
                            <?php if ($author): ?>
                            <div class="ivym-note-author"><?php echo esc_html($author); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="ivym-share-pill" <?php echo $is_agenda ? 'style="display:none"' : ''; ?>>
                            <span>Share</span>
                        </div>

                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>

            </div><!-- /dept -->
            <?php endforeach; ?>
        </div><!-- /body -->

        <!-- Footer -->
        <div class="ivym-footer">
            <div class="ivym-footer-left">
                <span id="ivym-last-saved">Loaded <?php echo esc_html(current_time('g:i a')); ?></span>
                &nbsp;·&nbsp;
                <a href="javascript:window.location.reload()" style="color:#0073aa;text-decoration:none;">Refresh ↻</a>
            </div>
        </div>

    </div><!-- /ivym-wrap -->

    <!-- Save toast -->
    <div class="ivym-save-toast" id="ivym-toast">Saved ✓</div>

    <!-- =====================================================================
         ADD / EDIT MODAL
         ===================================================================== -->
    <?php
    $modal_nonce    = wp_create_nonce('ivy_notes_modal_nonce');
    $user_depts     = ivy_notes_get_user_depts();
    $is_admin_user  = current_user_can('administrator') || current_user_can('manage_ivy_fools');
    ?>

    <style>
    .ivym-modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:99998; align-items:center; justify-content:center; }
    .ivym-modal-overlay.open { display:flex; }
    .ivym-modal { background:#f6f7f7; border-radius:12px; width:min(700px,96vw); max-height:90vh; display:flex; flex-direction:column; box-shadow:0 20px 60px rgba(0,0,0,.3); overflow:hidden; }
    .ivym-modal-head { background:#1d2327; color:#fff; padding:16px 22px; display:flex; align-items:center; justify-content:space-between; flex-shrink:0; }
    .ivym-modal-head-title { font-size:16px; font-weight:700; }
    .ivym-modal-close { background:none; border:none; color:#fff; font-size:22px; cursor:pointer; line-height:1; padding:0 2px; opacity:.7; }
    .ivym-modal-close:hover { opacity:1; }
    .ivym-modal-body { overflow-y:auto; flex:1; }
    .ivym-modal-dept-section { border-bottom:2px solid #e0e0e0; background:#fff; }
    .ivym-modal-dept-section:last-child { border-bottom:none; }
    .ivym-modal-dept-head { padding:9px 18px; display:flex; align-items:center; }
    .ivym-modal-dept-head-dark { background:#1d2327; }
    .ivym-modal-dept-head-light { background:#f6f7f7; }
    .ivym-modal-dept-name { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.07em; }
    .ivym-modal-dept-body { padding:12px 18px 16px; }
    .ivym-modal-ntw { display:flex; align-items:center; gap:6px; margin-bottom:10px; font-size:12px; color:#666; cursor:pointer; }
    .ivym-modal-ntw input { accent-color:#0073aa; width:14px; height:14px; cursor:pointer; }
    .ivym-modal-add { background:#f9f9f9; border:1px solid #e8e8e8; border-radius:6px; padding:11px 12px; margin-bottom:10px; }
    .ivym-modal-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:8px; }
    .ivym-modal-grid.full { grid-template-columns:1fr; }
    .ivym-modal-field label { display:block; font-size:11px; color:#888; margin-bottom:3px; font-weight:600; }
    .ivym-modal-field input { width:100%; padding:6px 8px; border:1px solid #ddd; border-radius:5px; font-size:13px; box-sizing:border-box; }
    .ivym-modal-field input:focus { border-color:#0073aa; outline:none; box-shadow:0 0 0 2px rgba(0,115,170,.15); }
    .ivym-modal-submit { background:#0073aa; color:#fff; border:none; border-radius:5px; padding:6px 15px; font-size:12px; font-weight:700; cursor:pointer; }
    .ivym-modal-submit:hover { background:#005d8e; }
    .ivym-modal-submit:disabled { opacity:.5; cursor:not-allowed; }
    .ivym-modal-note-list { border:1px solid #e8e8e8; border-radius:6px; overflow:hidden; }
    .ivym-modal-note-item { display:flex; align-items:flex-start; gap:10px; padding:9px 11px; border-bottom:1px solid #f0f0f0; background:#fff; }
    .ivym-modal-note-item:last-child { border-bottom:none; }
    .ivym-modal-note-text-wrap { flex:1; font-size:13px; color:#333; line-height:1.45; }
    .ivym-modal-note-meta { font-size:11px; color:#aaa; margin-top:2px; }
    .ivym-modal-note-tags { display:flex; gap:5px; flex-wrap:wrap; margin-top:3px; }
    .ivym-modal-note-tag { background:#f1f5f9; border-radius:3px; padding:2px 6px; font-size:11px; color:#555; }
    .ivym-modal-note-actions { display:flex; gap:4px; flex-shrink:0; align-items:flex-start; padding-top:1px; }
    .ivym-modal-btn-edit { background:none; border:1px solid #ccc; border-radius:4px; padding:3px 8px; font-size:11px; cursor:pointer; color:#333; }
    .ivym-modal-btn-edit:hover { border-color:#0073aa; color:#0073aa; }
    .ivym-modal-btn-del { background:none; border:1px solid #e0a0a0; border-radius:4px; padding:3px 8px; font-size:11px; cursor:pointer; color:#d63638; }
    .ivym-modal-btn-del:hover { background:#fff0f0; }
    .ivym-modal-note-empty { padding:10px 11px; font-size:12px; color:#aaa; font-style:italic; }
    .ivym-modal-inline-edit { display:none; background:#f0f6ff; border-top:1px solid #dde8f7; padding:9px 11px; }
    .ivym-modal-inline-edit input { width:100%; padding:5px 7px; border:1px solid #c8d8f0; border-radius:4px; font-size:12px; box-sizing:border-box; margin-bottom:6px; }
    .ivym-modal-inline-actions { display:flex; gap:6px; }
    .ivym-modal-loading { text-align:center; padding:20px; color:#aaa; font-size:13px; }
    @media (max-width:600px) { .ivym-modal-grid { grid-template-columns:1fr; } }

    /* ── Dark Mode Overrides (modal) ─────────────────────────────────────── */
    [data-neve-theme="dark"] .ivym-modal {
        background: #2a2a2a !important;
    }
    [data-neve-theme="dark"] .ivym-modal-dept-section {
        background: #1d1d1d !important;
        border-bottom-color: #444 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-dept-head-light {
        background: #2a2a2a !important;
    }
    [data-neve-theme="dark"] .ivym-modal-dept-name {
        color: #fff !important;
    }
    [data-neve-theme="dark"] .ivym-modal-ntw {
        color: #bbb !important;
    }
    [data-neve-theme="dark"] .ivym-modal-add {
        background: #262626 !important;
        border-color: #444 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-field label {
        color: #999 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-field input,
    [data-neve-theme="dark"] .ivym-modal-inline-edit input {
        background: #1d1d1d !important;
        color: #eee !important;
        border-color: #444 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-note-list {
        border-color: #444 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-note-item {
        background: #1d1d1d !important;
        border-bottom-color: #333 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-note-text-wrap {
        color: #eaeaea !important;
    }
    [data-neve-theme="dark"] .ivym-modal-note-meta {
        color: #999 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-btn-edit {
        border-color: #555 !important;
        color: #ccc !important;
    }
    [data-neve-theme="dark"] .ivym-modal-btn-del {
        border-color: #7a3a3a !important;
    }
    [data-neve-theme="dark"] .ivym-modal-btn-del:hover {
        background: rgba(214,54,56,.15) !important;
    }
    [data-neve-theme="dark"] .ivym-modal-inline-edit {
        background: rgba(0,115,170,.12) !important;
        border-top-color: #2a4a63 !important;
    }
    [data-neve-theme="dark"] .ivym-modal-loading,
    [data-neve-theme="dark"] .ivym-modal-note-empty {
        color: #999 !important;
    }
    </style>

    <div class="ivym-modal-overlay" id="ivym-modal-overlay" onclick="if(event.target===this)ivymCloseModal()">
        <div class="ivym-modal" role="dialog" aria-modal="true" aria-label="Add / Edit Notes">
            <div class="ivym-modal-head">
                <span class="ivym-modal-head-title">✏️ Add / Edit Notes</span>
                <button class="ivym-modal-close" onclick="ivymCloseModal()" aria-label="Close">&times;</button>
            </div>
            <div class="ivym-modal-body" id="ivym-modal-body">
                <div class="ivym-modal-loading">Loading…</div>
            </div>
        </div>
    </div>

    <script>
    var ivymAjaxUrl       = <?php echo json_encode(admin_url('admin-ajax.php')); ?>;
    var ivymNonce         = <?php echo json_encode($nonce); ?>;
    var ivymModalNonce    = <?php echo json_encode($modal_nonce); ?>;
    var ivymWeekKey       = <?php echo json_encode($week_key); ?>;
    var ivymIsAdmin       = <?php echo json_encode($is_admin_user); ?>;
    var ivymCurrentUserId = <?php echo json_encode(get_current_user_id()); ?>;
    var ivymUserDepts     = <?php echo json_encode($user_depts); ?>;
    var ivymSaveTimer     = null;

    // ── Modal open/close ──────────────────────────────────────────────────────

    function ivymOpenModal() {
        document.getElementById('ivym-modal-overlay').classList.add('open');
        document.body.style.overflow = 'hidden';
        ivymModalLoadAll();
    }

    function ivymCloseModal() {
        document.getElementById('ivym-modal-overlay').classList.remove('open');
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') ivymCloseModal();
    });

    // ── Load all departments at once ──────────────────────────────────────────

    function ivymModalLoadAll() {
        var body = document.getElementById('ivym-modal-body');
        body.innerHTML = '<div class="ivym-modal-loading">Loading…</div>';

        var fd = new FormData();
        fd.append('action',   'ivy_notes_modal_get_all');
        fd.append('nonce',    ivymModalNonce);
        fd.append('week_key', ivymWeekKey);

        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                if (resp.success) {
                    ivymModalRenderAll(resp.data);
                } else {
                    body.innerHTML = '<div class="ivym-modal-loading">Error loading notes.</div>';
                }
            })
            .catch(function() {
                body.innerHTML = '<div class="ivym-modal-loading">Connection error.</div>';
            });
    }

    // ── Render all dept sections ──────────────────────────────────────────────

    function ivymModalRenderAll(data) {
        var body = document.getElementById('ivym-modal-body');
        var html = '';
        Object.keys(ivymUserDepts).forEach(function(dk) {
            var dl       = ivymUserDepts[dk];
            var isAgenda = (dk === 'agenda');
            var deptData = data[dk] || { notes: [], ntw: false };
            html += '<div class="ivym-modal-dept-section" id="ivym-modal-dept-' + dk + '">';
            html += '<div class="ivym-modal-dept-head ' + (isAgenda ? 'ivym-modal-dept-head-dark' : 'ivym-modal-dept-head-light') + '">';
            html += '<span class="ivym-modal-dept-name" style="color:' + (isAgenda ? '#fff' : '#1d2327') + ';">' + ivymEsc(dl) + '</span>';
            html += '</div>';
            html += '<div class="ivym-modal-dept-body">';
            if (!isAgenda) {
                html += '<label class="ivym-modal-ntw">';
                html += '<input type="checkbox" ' + (deptData.ntw ? 'checked' : '') + ' onchange="ivymModalToggleNtw(this,\'' + dk + '\')">';
                html += 'Nothing this week</label>';
            }
            html += '<div class="ivym-modal-add">';
            if (isAgenda) {
                html += '<div class="ivym-modal-grid full" style="margin-bottom:8px;"><div class="ivym-modal-field">';
                html += '<label>Agenda Item *</label>';
                html += '<input type="text" id="ivym-f-' + dk + '-text" placeholder="Add agenda item…">';
                html += '</div></div>';
            } else {
                html += '<div class="ivym-modal-grid" style="margin-bottom:8px;">';
                html += '<div class="ivym-modal-field"><label>Update Item * <span style="color:#999;font-weight:400;">(published)</span></label><input type="text" id="ivym-f-' + dk + '-text"></div>';
                html += '<div class="ivym-modal-field"><label>Additional Note <span style="color:#999;font-weight:400;">(published, expandable)</span></label><input type="text" id="ivym-f-' + dk + '-addnote"></div>';
                html += '<div class="ivym-modal-field"><label>Notable People <span style="color:#999;font-weight:400;">(published, expandable)</span></label><input type="text" id="ivym-f-' + dk + '-notable"></div>';
                html += '<div class="ivym-modal-field"><label>Next Key Date <span style="color:#999;font-weight:400;">(published, expandable)</span></label><input type="text" id="ivym-f-' + dk + '-keydate"></div>';
                html += '</div>';
                html += '<div style="border-top:1px dashed #ddd;margin-top:2px;padding-top:8px;">';
                html += '<div class="ivym-modal-field"><label>🔒 Internal Note <span style="color:#999;font-weight:400;">(managers only, never published)</span></label><input type="text" id="ivym-f-' + dk + '-internal" placeholder="Only visible here, not on Leadership Notes"></div>';
                html += '</div>';
            }
            html += '<button class="ivym-modal-submit" id="ivym-f-' + dk + '-btn" onclick="ivymModalAddNote(\'' + dk + '\')">Add Note</button>';
            html += '</div>';
            html += '<div id="ivym-modal-notes-' + dk + '">' + ivymModalBuildNoteList(deptData.notes, dk) + '</div>';
            html += '</div></div>';
        });
        body.innerHTML = html;
    }

    // ── Build note list HTML ──────────────────────────────────────────────────

    function ivymModalBuildNoteList(notes, deptKey) {
        if (!notes || notes.length === 0) {
            return '<div class="ivym-modal-note-empty">No notes yet.</div>';
        }
        var html = '<div class="ivym-modal-note-list">';
        notes.forEach(function(n) {
            var canEdit = ivymIsAdmin || (parseInt(n.author_id) === parseInt(ivymCurrentUserId));
            html += '<div class="ivym-modal-note-item" id="ivym-modal-item-' + n.id + '">';
            html += '<div class="ivym-modal-note-text-wrap">';
            html += '<div id="ivym-modal-display-' + n.id + '">';
            html += '<div>' + ivymEsc(n.text) + '</div>';
            if (n.addnote || n.notable || n.keydate) {
                html += '<div class="ivym-modal-note-tags">';
                if (n.addnote) html += '<span class="ivym-modal-note-tag">' + ivymEsc(n.addnote) + '</span>';
                if (n.notable) html += '<span class="ivym-modal-note-tag">👤 ' + ivymEsc(n.notable) + '</span>';
                if (n.keydate) html += '<span class="ivym-modal-note-tag">📅 ' + ivymEsc(n.keydate) + '</span>';
                html += '</div>';
            }
            if (n.internal) {
                html += '<div class="ivym-modal-note-tags" style="margin-top:3px;">';
                html += '<span class="ivym-modal-note-tag" style="background:#fef3c7;color:#78350f;">🔒 ' + ivymEsc(n.internal) + '</span>';
                html += '</div>';
            }
            html += '<div class="ivym-modal-note-meta">' + ivymEsc(n.author) + (n.author ? ' · ' : '') + ivymEsc(n.date) + '</div>';
            html += '</div>';
            if (canEdit) {
                html += '<div class="ivym-modal-inline-edit" id="ivym-modal-edit-' + n.id + '">';
                html += '<input type="text" id="ivym-modal-edit-text-' + n.id + '" value="' + ivymAttr(n.text) + '" placeholder="Note text">';
                if (deptKey !== 'agenda') {
                    html += '<input type="text" id="ivym-modal-edit-addnote-' + n.id + '" value="' + ivymAttr(n.addnote) + '" placeholder="Additional note (published)">';
                    html += '<input type="text" id="ivym-modal-edit-notable-' + n.id + '" value="' + ivymAttr(n.notable) + '" placeholder="Notable people (published)">';
                    html += '<input type="text" id="ivym-modal-edit-keydate-' + n.id + '" value="' + ivymAttr(n.keydate) + '" placeholder="Key date (published)">';
                    html += '<input type="text" id="ivym-modal-edit-internal-' + n.id + '" value="' + ivymAttr(n.internal) + '" placeholder="🔒 Internal note (managers only)">';
                }
                html += '<div class="ivym-modal-inline-actions">';
                html += '<button class="ivym-modal-submit" style="padding:4px 12px;font-size:11px;" onclick="ivymModalSaveEdit(' + n.id + ',\'' + deptKey + '\')">Save</button>';
                html += '<button class="ivym-modal-btn-edit" onclick="ivymModalCancelEdit(' + n.id + ')">Cancel</button>';
                html += '</div></div>';
            }
            html += '</div>';
            if (canEdit) {
                html += '<div class="ivym-modal-note-actions">';
                html += '<button class="ivym-modal-btn-edit" onclick="ivymModalStartEdit(' + n.id + ')">Edit</button>';
                html += '<button class="ivym-modal-btn-del" onclick="ivymModalDelete(' + n.id + ',\'' + deptKey + '\')">✕</button>';
                html += '</div>';
            }
            html += '</div>';
        });
        html += '</div>';
        return html;
    }

    // ── Reload just one dept's note list ─────────────────────────────────────

    function ivymModalReloadDept(deptKey) {
        var fd = new FormData();
        fd.append('action',   'ivy_notes_modal_get');
        fd.append('nonce',    ivymModalNonce);
        fd.append('week_key', ivymWeekKey);
        fd.append('dept',     deptKey);
        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                if (resp.success) {
                    var el = document.getElementById('ivym-modal-notes-' + deptKey);
                    if (el) el.innerHTML = ivymModalBuildNoteList(resp.data.notes, deptKey);
                }
            });
    }

    // ── Add note ──────────────────────────────────────────────────────────────

    function ivymModalAddNote(deptKey) {
        var textEl = document.getElementById('ivym-f-' + deptKey + '-text');
        var text   = textEl ? textEl.value.trim() : '';
        if (!text) { if (textEl) textEl.focus(); return; }

        var btn = document.getElementById('ivym-f-' + deptKey + '-btn');
        btn.disabled = true; btn.textContent = 'Saving…';

        var fd = new FormData();
        fd.append('action',    'ivy_notes_modal_add');
        fd.append('nonce',     ivymModalNonce);
        fd.append('week_key',  ivymWeekKey);
        fd.append('dept',      deptKey);
        fd.append('note_text', text);

        var addEl = document.getElementById('ivym-f-' + deptKey + '-addnote');
        var notEl = document.getElementById('ivym-f-' + deptKey + '-notable');
        var keyEl = document.getElementById('ivym-f-' + deptKey + '-keydate');
        var intEl = document.getElementById('ivym-f-' + deptKey + '-internal');
        if (addEl) fd.append('addnote', addEl.value.trim());
        if (notEl) fd.append('notable', notEl.value.trim());
        if (keyEl) fd.append('keydate', keyEl.value.trim());
        if (intEl) fd.append('internal', intEl.value.trim());

        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                btn.disabled = false; btn.textContent = 'Add Note';
                if (resp.success) {
                    [textEl, addEl, notEl, keyEl, intEl].forEach(function(el) { if (el) el.value = ''; });
                    if (textEl) textEl.focus();
                    ivymModalReloadDept(deptKey);
                    ivymRefreshMainView();
                    ivymShowToast('Note added ✓');
                } else {
                    ivymShowToast('Error — ' + (resp.data || 'try again'));
                }
            })
            .catch(function() {
                btn.disabled = false; btn.textContent = 'Add Note';
                ivymShowToast('Connection error');
            });
    }

    // ── Inline edit ───────────────────────────────────────────────────────────

    function ivymModalStartEdit(noteId) {
        document.getElementById('ivym-modal-display-' + noteId).style.display = 'none';
        document.getElementById('ivym-modal-edit-'    + noteId).style.display = 'block';
        var f = document.getElementById('ivym-modal-edit-text-' + noteId);
        if (f) { f.focus(); f.select(); }
    }

    function ivymModalCancelEdit(noteId) {
        document.getElementById('ivym-modal-display-' + noteId).style.display = '';
        document.getElementById('ivym-modal-edit-'    + noteId).style.display = 'none';
    }

    function ivymModalSaveEdit(noteId, deptKey) {
        var textEl = document.getElementById('ivym-modal-edit-text-' + noteId);
        var text   = textEl ? textEl.value.trim() : '';
        if (!text) { if (textEl) textEl.focus(); return; }

        var fd = new FormData();
        fd.append('action',    'ivy_notes_modal_edit');
        fd.append('nonce',     ivymModalNonce);
        fd.append('note_id',   noteId);
        fd.append('note_text', text);

        var addEl = document.getElementById('ivym-modal-edit-addnote-' + noteId);
        var notEl = document.getElementById('ivym-modal-edit-notable-' + noteId);
        var keyEl = document.getElementById('ivym-modal-edit-keydate-' + noteId);
        var intEl = document.getElementById('ivym-modal-edit-internal-' + noteId);
        if (addEl) fd.append('addnote', addEl.value.trim());
        if (notEl) fd.append('notable', notEl.value.trim());
        if (keyEl) fd.append('keydate', keyEl.value.trim());
        if (intEl) fd.append('internal', intEl.value.trim());

        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                if (resp.success) {
                    ivymModalReloadDept(deptKey);
                    ivymRefreshMainView();
                    ivymShowToast('Saved ✓');
                } else {
                    ivymShowToast('Error — ' + (resp.data || 'try again'));
                }
            });
    }

    // ── Delete note ───────────────────────────────────────────────────────────

    function ivymModalDelete(noteId, deptKey) {
        if (!confirm('Delete this note?')) return;
        var fd = new FormData();
        fd.append('action',  'ivy_notes_modal_delete');
        fd.append('nonce',   ivymModalNonce);
        fd.append('note_id', noteId);
        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                if (resp.success) {
                    ivymModalReloadDept(deptKey);
                    ivymRefreshMainView();
                    ivymShowToast('Deleted ✓');
                } else {
                    ivymShowToast('Error — ' + (resp.data || 'try again'));
                }
            });
    }

    // ── Nothing this week toggle ──────────────────────────────────────────────

    function ivymModalToggleNtw(cb, deptKey) {
        var fd = new FormData();
        fd.append('action',   'ivy_notes_modal_ntw');
        fd.append('nonce',    ivymModalNonce);
        fd.append('week_key', ivymWeekKey);
        fd.append('dept',     deptKey);
        fd.append('checked',  cb.checked ? '1' : '0');
        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                if (resp.success) {
                    ivymRefreshMainView();
                    ivymShowToast(cb.checked ? 'Marked — nothing this week' : 'Unmarked ✓');
                }
            });
    }

    // ── Refresh the read-only main view after edits ───────────────────────────

    function ivymRefreshMainView() {
        var fd = new FormData();
        fd.append('action',   'ivy_notes_modal_refresh');
        fd.append('nonce',    ivymModalNonce);
        fd.append('week_key', ivymWeekKey);
        fetch(ivymAjaxUrl, { method:'POST', body:fd })
            .then(r => r.json())
            .then(function(resp) {
                if (resp.success && resp.data.html) {
                    var body = document.querySelector('#ivy-meeting-<?php echo esc_js($week_key); ?> .ivym-body');
                    if (body) body.outerHTML = resp.data.html;
                    ivymUpdateTotalBadge();
                }
            });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    function ivymEsc(str) {
        if (!str) return '';
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }
    function ivymAttr(str) {
        if (!str) return '';
        return String(str).replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }

    // ── Toggle checkbox (read-only view) ─────────────────────────────────────

    function ivymToggle(row) {
        if (!row) return;
        var noteId   = row.dataset.noteId;
        var current  = row.dataset.selected === '1';
        var newVal   = current ? '0' : '1';
        var btn      = document.getElementById('ivym-cb-' + noteId);
        var dept     = row.dataset.dept;

        // Optimistic UI update
        row.dataset.selected = newVal;
        row.classList.toggle('is-shared', newVal === '1');
        if (btn) btn.classList.toggle('checked', newVal === '1');

        // Update dept badge
        ivymUpdateDeptBadge(dept);
        // Update header badge
        ivymUpdateTotalBadge();

        // Show saving state on button
        if (btn) btn.classList.add('saving');

        // AJAX save
        var fd = new FormData();
        fd.append('action',   'ivy_notes_toggle');
        fd.append('nonce',    ivymNonce);
        fd.append('note_id',  noteId);
        fd.append('selected', newVal);

        fetch(ivymAjaxUrl, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(function(resp) {
                if (btn) btn.classList.remove('saving');
                if (resp.success) {
                    ivymShowToast('Saved ✓');
                    document.getElementById('ivym-last-saved').textContent = 'Saved at ' + ivymCurrentTime();
                } else {
                    // Revert on failure
                    row.dataset.selected = current ? '1' : '0';
                    row.classList.toggle('is-shared', current);
                    if (btn) btn.classList.toggle('checked', current);
                    ivymUpdateDeptBadge(dept);
                    ivymUpdateTotalBadge();
                    ivymShowToast('Error saving — try again');
                }
            })
            .catch(function() {
                if (btn) btn.classList.remove('saving');
                ivymShowToast('Error saving — check connection');
            });
    }

    function ivymToggleComplete(noteId, btn) {
        var current  = btn.classList.contains('checked');
        var newVal   = current ? '0' : '1';
        var row      = document.getElementById('ivym-row-' + noteId);

        // Optimistic UI
        btn.classList.toggle('checked', !current);
        if (row) row.classList.toggle('is-completed', !current);
        btn.title = current ? 'Mark complete' : 'Mark incomplete';
        btn.classList.add('saving');

        var fd = new FormData();
        fd.append('action',    'ivy_notes_toggle_completed');
        fd.append('nonce',     ivymNonce);
        fd.append('note_id',   noteId);
        fd.append('completed', newVal);

        fetch(ivymAjaxUrl, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(function(resp) {
                btn.classList.remove('saving');
                if (resp.success) {
                    ivymShowToast(newVal === '1' ? 'Marked complete ✓' : 'Marked incomplete');
                    document.getElementById('ivym-last-saved').textContent = 'Saved at ' + ivymCurrentTime();
                } else {
                    // Revert
                    btn.classList.toggle('checked', current);
                    if (row) row.classList.toggle('is-completed', current);
                    ivymShowToast('Error saving — try again');
                }
            })
            .catch(function() {
                btn.classList.remove('saving');
                ivymShowToast('Error saving — check connection');
            });
    }

    function ivymUpdateDeptBadge(deptKey) {
        var dept  = document.getElementById('ivym-dept-' + deptKey);
        if (!dept) return;
        var rows  = dept.querySelectorAll('.ivym-note-row');
        var count = 0;
        rows.forEach(function(r) { if (r.dataset.selected === '1') count++; });
        var badge    = document.getElementById('ivym-dept-badge-' + deptKey);
        if (!badge) return;
        badge.style.display = count > 0 ? '' : 'none';
        var numEl = badge.querySelector('.ivym-dept-badge-num');
        if (numEl) numEl.textContent = count;
    }

    function ivymUpdateTotalBadge() {
        var rows  = document.querySelectorAll('.ivym-note-row');
        var count = 0;
        rows.forEach(function(r) { if (r.dataset.selected === '1') count++; });
        var badge = document.getElementById('ivym-share-count-badge');
        var num   = document.getElementById('ivym-share-count');
        if (badge) badge.style.display = count > 0 ? '' : 'none';
        if (num)   num.textContent = count;
    }

    function ivymCheckAll() {
        document.querySelectorAll('.ivym-note-row').forEach(function(row) {
            if (row.dataset.selected !== '1') ivymToggle(row);
        });
    }

    function ivymUncheckAll() {
        document.querySelectorAll('.ivym-note-row').forEach(function(row) {
            if (row.dataset.selected === '1') ivymToggle(row);
        });
    }

    function ivymShowToast(msg) {
        var toast = document.getElementById('ivym-toast');
        if (!toast) return;
        toast.textContent = msg;
        toast.classList.add('show');
        clearTimeout(ivymSaveTimer);
        ivymSaveTimer = setTimeout(function() { toast.classList.remove('show'); }, 2000);
    }

    function ivymCurrentTime() {
        var d = new Date();
        var h = d.getHours(), m = d.getMinutes();
        var ampm = h >= 12 ? 'pm' : 'am';
        h = h % 12 || 12;
        return h + ':' + (m < 10 ? '0' + m : m) + ' ' + ampm;
    }
    </script>

    <?php
    return ob_get_clean();
});
