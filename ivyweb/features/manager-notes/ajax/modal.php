<?php
/**
 * Manager Notes — AJAX: Modal Handlers
 *
 * Contains: ivy_notes_modal_auth() + all wp_ajax_ivy_notes_modal_* handlers
 *   - ivy_notes_modal_get
 *   - ivy_notes_modal_get_all
 *   - ivy_notes_modal_add
 *   - ivy_notes_modal_edit
 *   - ivy_notes_modal_delete
 *   - ivy_notes_modal_ntw
 *   - ivy_notes_modal_refresh
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================================================
// 11b. AJAX HANDLERS — modal add / edit / delete / ntw / get / refresh
// =============================================================================

/**
 * Shared nonce + permission check for all modal actions.
 */
function ivy_notes_modal_auth() {
    check_ajax_referer('ivy_notes_modal_nonce', 'nonce');
    if (!current_user_can(IVY_NOTES_CAP)) wp_send_json_error('Permission denied.');
}

/**
 * GET notes for a dept + NTW state — used by modal to populate the list.
 */
add_action('wp_ajax_ivy_notes_modal_get', function() {
    ivy_notes_modal_auth();

    $week_key = sanitize_text_field($_POST['week_key'] ?? ivy_notes_current_week_key());
    $dept     = sanitize_key($_POST['dept'] ?? '');

    if (!isset(IVY_NOTES_DEPARTMENTS[$dept])) wp_send_json_error('Invalid dept.');

    $grouped = ivy_notes_get_week_notes($week_key);
    $ntw     = ivy_notes_get_ntw($week_key);
    $notes   = $grouped[$dept] ?? [];

    $out = [];
    foreach ($notes as $post) {
        $out[] = [
            'id'        => $post->ID,
            'text'      => $post->post_title,
            'author'    => get_post_meta($post->ID, '_note_author', true),
            'author_id' => $post->post_author,
            'date'      => get_the_date('M j', $post->ID),
            'selected'  => get_post_meta($post->ID, '_note_selected', true) === '1',
            'addnote'   => get_post_meta($post->ID, '_note_addnote', true),
            'notable'   => get_post_meta($post->ID, '_note_notable', true),
            'keydate'   => get_post_meta($post->ID, '_note_keydate', true),
            'internal'  => get_post_meta($post->ID, '_note_internal', true),
        ];
    }

    wp_send_json_success([
        'notes' => $out,
        'ntw'   => !empty($ntw[$dept]),
    ]);
});

/**
 * GET all depts at once — used by the all-open modal on load.
 */
add_action('wp_ajax_ivy_notes_modal_get_all', function() {
    ivy_notes_modal_auth();

    $week_key    = sanitize_text_field($_POST['week_key'] ?? ivy_notes_current_week_key());
    $grouped     = ivy_notes_get_week_notes($week_key);
    $ntw         = ivy_notes_get_ntw($week_key);
    $user_depts  = ivy_notes_get_user_depts();

    $result = [];
    foreach ($user_depts as $dept => $label) {
        $notes = $grouped[$dept] ?? [];
        $out   = [];
        foreach ($notes as $post) {
            $out[] = [
                'id'        => $post->ID,
                'text'      => $post->post_title,
                'author'    => get_post_meta($post->ID, '_note_author',  true),
                'author_id' => $post->post_author,
                'date'      => get_the_date('M j', $post->ID),
                'selected'  => get_post_meta($post->ID, '_note_selected', true) === '1',
                'addnote'   => get_post_meta($post->ID, '_note_addnote',  true),
                'notable'   => get_post_meta($post->ID, '_note_notable',  true),
                'keydate'   => get_post_meta($post->ID, '_note_keydate',  true),
                'internal'  => get_post_meta($post->ID, '_note_internal', true),
            ];
        }
        $result[$dept] = [
            'notes' => $out,
            'ntw'   => !empty($ntw[$dept]),
        ];
    }

    wp_send_json_success($result);
});

/**
 * ADD a note via modal form.
 */
add_action('wp_ajax_ivy_notes_modal_add', function() {
    ivy_notes_modal_auth();

    $week_key = sanitize_text_field($_POST['week_key'] ?? ivy_notes_current_week_key());
    $dept     = sanitize_key($_POST['dept'] ?? '');
    $text     = sanitize_text_field($_POST['note_text'] ?? '');

    if (!$text || !$dept || !isset(IVY_NOTES_DEPARTMENTS[$dept])) {
        wp_send_json_error('Missing required fields.');
    }

    $post_id = wp_insert_post([
        'post_type'   => 'manager_note',
        'post_title'  => $text,
        'post_status' => 'publish',
        'meta_input'  => [
            '_note_week'     => $week_key,
            '_note_dept'     => $dept,
            '_note_selected' => '0',
            '_note_author'   => wp_get_current_user()->display_name,
            '_note_order'    => time(),
            '_note_addnote'  => sanitize_text_field($_POST['addnote'] ?? ''),
            '_note_notable'  => sanitize_text_field($_POST['notable'] ?? ''),
            '_note_keydate'  => sanitize_text_field($_POST['keydate'] ?? ''),
            '_note_internal' => sanitize_text_field($_POST['internal'] ?? ''),
        ],
    ]);

    if (is_wp_error($post_id)) wp_send_json_error($post_id->get_error_message());

    wp_send_json_success(['post_id' => $post_id]);
});

/**
 * EDIT a note via modal inline form.
 */
add_action('wp_ajax_ivy_notes_modal_edit', function() {
    ivy_notes_modal_auth();

    $note_id = intval($_POST['note_id'] ?? 0);
    $text    = sanitize_text_field($_POST['note_text'] ?? '');

    if (!$note_id || !$text || get_post_type($note_id) !== 'manager_note') {
        wp_send_json_error('Invalid request.');
    }

    $author = (int) get_post_field('post_author', $note_id);
    if (!current_user_can('administrator') && !current_user_can('manage_ivy_fools') && $author !== get_current_user_id()) {
        wp_send_json_error('Permission denied.');
    }

    wp_update_post(['ID' => $note_id, 'post_title' => $text]);
    update_post_meta($note_id, '_note_addnote', sanitize_text_field($_POST['addnote'] ?? ''));
    update_post_meta($note_id, '_note_notable', sanitize_text_field($_POST['notable'] ?? ''));
    update_post_meta($note_id, '_note_keydate', sanitize_text_field($_POST['keydate'] ?? ''));
    update_post_meta($note_id, '_note_internal', sanitize_text_field($_POST['internal'] ?? ''));

    wp_send_json_success();
});

/**
 * DELETE a note via modal.
 */
add_action('wp_ajax_ivy_notes_modal_delete', function() {
    ivy_notes_modal_auth();

    $note_id = intval($_POST['note_id'] ?? 0);

    if (!$note_id || get_post_type($note_id) !== 'manager_note') {
        wp_send_json_error('Invalid note.');
    }

    $author = (int) get_post_field('post_author', $note_id);
    if (!current_user_can('administrator') && !current_user_can('manage_ivy_fools') && $author !== get_current_user_id()) {
        wp_send_json_error('Permission denied.');
    }

    wp_delete_post($note_id, true);
    wp_send_json_success();
});

/**
 * NOTHING THIS WEEK toggle via modal.
 */
add_action('wp_ajax_ivy_notes_modal_ntw', function() {
    ivy_notes_modal_auth();

    $week_key = sanitize_text_field($_POST['week_key'] ?? ivy_notes_current_week_key());
    $dept     = sanitize_key($_POST['dept'] ?? '');
    $checked  = $_POST['checked'] === '1';

    if (!$dept || !isset(IVY_NOTES_DEPARTMENTS[$dept])) wp_send_json_error('Invalid dept.');

    ivy_notes_set_ntw($week_key, $dept, $checked);
    wp_send_json_success();
});

/**
 * REFRESH — returns updated body HTML so the read-only view stays in sync.
 */
add_action('wp_ajax_ivy_notes_modal_refresh', function() {
    ivy_notes_modal_auth();

    $week_key = sanitize_text_field($_POST['week_key'] ?? ivy_notes_current_week_key());
    $grouped  = ivy_notes_get_week_notes($week_key);
    $depts    = IVY_NOTES_DEPARTMENTS;
    $ntw      = ivy_notes_get_ntw($week_key);
    $archived = ivy_notes_is_archived($week_key);

    ob_start(); ?>
    <div class="ivym-body">
        <?php foreach ($depts as $dept_key => $dept_label):
            $notes               = $grouped[$dept_key] ?? [];
            $is_agenda           = ($dept_key === 'agenda');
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
                    <span class="ivym-dept-badge" id="ivym-dept-badge-<?php echo esc_attr($dept_key); ?>" <?php echo $dept_selected_count === 0 ? 'style="display:none"' : ''; ?>>
                        <span class="ivym-dept-badge-num"><?php echo $dept_selected_count; ?></span> to share
                    </span>
                </div>
                <?php endif; ?>
            </div>
            <?php if (empty($notes)): ?>
                <div class="ivym-empty">Nothing this week</div>
            <?php else: ?>
                <?php foreach ($notes as $note):
                    $selected = get_post_meta($note->ID, '_note_selected', true) === '1';
                    $author   = get_post_meta($note->ID, '_note_author',   true);
                    $addnote  = get_post_meta($note->ID, '_note_addnote',  true);
                    $notable  = get_post_meta($note->ID, '_note_notable',  true);
                    $keydate  = get_post_meta($note->ID, '_note_keydate',  true);
                    $internal = get_post_meta($note->ID, '_note_internal', true);
                ?>
                <div class="ivym-note-row <?php echo $selected ? 'is-shared' : ''; ?>"
                     id="ivym-row-<?php echo $note->ID; ?>"
                     data-note-id="<?php echo $note->ID; ?>"
                     data-selected="<?php echo $selected ? '1' : '0'; ?>"
                     data-dept="<?php echo esc_attr($dept_key); ?>"
                     <?php echo $archived ? '' : 'onclick="ivymToggle(this)"'; ?>>
                    <div class="ivym-checkbox">
                        <button class="ivym-cb-btn <?php echo $selected ? 'checked' : ''; ?>"
                                id="ivym-cb-<?php echo $note->ID; ?>" type="button"
                                <?php echo $archived ? 'disabled' : ''; ?>
                                onclick="event.stopPropagation(); ivymToggle(document.getElementById('ivym-row-<?php echo $note->ID; ?>'))">
                            <span class="check-icon">✓</span>
                            <span class="saving-ring"></span>
                        </button>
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
                        <?php if ($author): ?><div class="ivym-note-author"><?php echo esc_html($author); ?></div><?php endif; ?>
                    </div>
                    <div class="ivym-share-pill"><span>Share</span></div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
    $html = ob_get_clean();
    wp_send_json_success(['html' => $html]);
});

