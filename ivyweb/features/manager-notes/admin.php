<?php
/**
 * Manager Notes — Admin
 *
 * Contains:
 *   - Admin menu registration
 *   - admin_init form action handler (add/delete/toggle/edit/publish/archive)
 *   - ivy_notes_publish_to_leadership()
 *   - admin_head styles (scoped to Manager Notes screens)
 *   - ivy_notes_render_page()
 *   - ivy_notes_render_leadership_page()
 *   - ivy_notes_render_archive_page()
 *   - ivy_notes_render_snapshot_view()
 *   - ivy_notes_render_settings_content()
 *
 * Depends on: helpers.php (all ivy_notes_* helpers)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action('admin_menu', function() {
    // Top-level "Manager Menu" (2026-09-22 reorg) — lands on a hub page
    // (ivy_notes_render_manager_hub_page below) that cards out to This
    // Week, Leadership Notes, and Meeting Archive, plus the old Notes
    // Settings page's content (automation schedule + role access) baked
    // directly into the bottom of this same hub page — that page no
    // longer exists as its own destination. Employee Manual, PTO Managers,
    // Newsletters, and Managers Directory register their own visible rows
    // against this same 'ivy-manager-hub' slug from their own files.
    //
    // NOTE: the slug 'ivy-manager-notes' (the OLD top-level slug) is kept
    // as This Week's own page slug below rather than reused for the hub,
    // because a lot of internal code (redirects, a hidden form field, the
    // admin_head screen-ID check further down this file) already targets
    // admin.php?page=ivy-manager-notes expecting This Week specifically —
    // repointing that slug to the hub would silently break all of that.
    add_menu_page(
        'Manager Notes',
        'Manager Notes',
        IVY_NOTES_CAP,
        'ivy-manager-hub',
        'ivy_notes_render_manager_hub_page',
        'dashicons-clipboard',
        24
    );

    // Visible row — same slug as the parent, so this is what "Manager Menu" opens to.
    add_submenu_page('ivy-manager-hub', 'Leadership Notes', 'Leadership Notes', IVY_NOTES_CAP, 'ivy-manager-hub', 'ivy_notes_render_manager_hub_page');

    // Hidden — reached via the hub page's cards above, not shown as their
    // own sidebar rows (same null-parent trick used elsewhere in the
    // plugin, e.g. features/leaves/admin.php's Settings page). Slugs and
    // callbacks are unchanged from before, so every existing link/redirect
    // to these pages still works exactly as it did.
    add_submenu_page(null, 'Manager Notes',    'This Week',          IVY_NOTES_CAP,  'ivy-manager-notes',     'ivy_notes_render_page');
    add_submenu_page(null, 'Leadership Notes', 'Leadership Notes',   IVY_NOTES_CAP,  'ivy-leadership-notes',  'ivy_notes_render_leadership_page');
    add_submenu_page(null, 'Meeting Archive',  'Meeting Archive',    IVY_NOTES_CAP,  'ivy-meeting-archive',   'ivy_notes_render_archive_page');
    // Notes Settings (ivy-notes-settings) removed as its own page 2026-09-22
    // — its content (ivy_notes_render_settings_content() below) now renders
    // directly on the hub page instead.
});

/**
 * RENDER: Manager Menu hub — cards linking to the 4 pages above.
 */
function ivy_notes_render_manager_hub_page() {
    $cards = [
        [ 'icon' => 'clipboard',      'color' => '#2271b1', 'label' => 'This Week',         'desc' => 'This week\'s manager notes — add, edit, publish.', 'page' => 'ivy-manager-notes',    'style' => 'primary' ],
        [ 'icon' => 'star-filled',    'color' => '#2271b1', 'label' => 'Leadership Notes',  'desc' => 'Notes published up to leadership.',                 'page' => 'ivy-leadership-notes', 'style' => 'primary' ],
        [ 'icon' => 'archive',        'color' => '#666',    'label' => 'Meeting Archive',   'desc' => 'Browse past weeks\' notes.',                       'page' => 'ivy-meeting-archive',  'style' => 'secondary' ],
    ];
    ?>
    <div class="wrap">
        <h1>Manager Notes</h1>
        <p>Manager notes, PTO managers, newsletters, the employee manual, and the managers directory.</p>
        <div style="display: flex; gap: 20px; flex-wrap: wrap; margin-top: 20px;">
            <?php foreach ( $cards as $c ) : ?>
            <div style="background: #fff; padding: 25px; border: 1px solid #ccd0d4; border-radius: 8px; flex: 1; min-width: 240px; max-width: 280px; text-align: center; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <span class="dashicons dashicons-<?php echo esc_attr( $c['icon'] ); ?>" style="font-size: 40px; width: 40px; height: 40px; color: <?php echo esc_attr( $c['color'] ); ?>;"></span>
                <h3><?php echo esc_html( $c['label'] ); ?></h3>
                <p><?php echo esc_html( $c['desc'] ); ?></p>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $c['page'] ) ); ?>" class="button button-<?php echo esc_attr( $c['style'] ); ?>">Manage</a>
            </div>
            <?php endforeach; ?>
        </div>

        <?php ivy_notes_render_settings_content(); ?>
    </div>
    <?php
}
add_action('admin_init', function() {
    // ── Archive delete (separate nonce per week, admin-only) ──────────────────
    if (isset($_POST['action']) && $_POST['action'] === 'delete_archive' && isset($_POST['archive_week'])) {
        $wk = sanitize_text_field($_POST['archive_week']);
        check_admin_referer('ivy_notes_delete_archive_' . $wk, 'ivy_archive_delete_nonce');
        if (!current_user_can('administrator') && !current_user_can('manage_ivy_fools')) {
            wp_die('Permission denied.');
        }

        $hash = md5($wk);

        // Remove the three options for this week
        delete_option('ivy_notes_archived_'      . $hash);
        delete_option('ivy_notes_archived_date_' . $hash);
        delete_option('ivy_notes_snapshot_'      . $hash);
        delete_option('ivy_notes_ntw_'           . $hash);

        // Remove from the archive index
        $index = get_option('ivy_notes_archive_index', []);
        $index = array_values(array_filter($index, fn($w) => $w !== $wk));
        update_option('ivy_notes_archive_index', $index);

        wp_redirect(add_query_arg(['page' => 'ivy-meeting-archive', 'msg' => 'deleted'], admin_url('admin.php')));
        exit;
    }

    if (!isset($_POST['ivy_notes_nonce'])) return;
    if (!wp_verify_nonce($_POST['ivy_notes_nonce'], 'ivy_manager_notes_action')) return;
    if (!ivy_notes_can_edit()) wp_die('Permission denied.');

    $action   = sanitize_key($_POST['action'] ?? '');
    $week_key = sanitize_text_field($_POST['note_week'] ?? ivy_notes_current_week_key());

    switch ($action) {

        case 'add_note':
            $text  = sanitize_textarea_field($_POST['note_text'] ?? '');
            $dept  = sanitize_key($_POST['note_dept'] ?? '');
            if ($text && $dept && isset(IVY_NOTES_DEPARTMENTS[$dept])) {
                wp_insert_post([
                    'post_type'   => 'manager_note',
                    'post_title'  => $text,
                    'post_status' => 'publish',
                    'meta_input'  => [
                        '_note_week'     => $week_key,
                        '_note_dept'     => $dept,
                        '_note_selected' => '0',
                        '_note_author'   => wp_get_current_user()->display_name,
                        '_note_order'    => time(),
                    ],
                ]);
            }
            break;

        case 'delete_note':
            $id = intval($_POST['note_id'] ?? 0);
            if ($id && get_post_type($id) === 'manager_note') {
                // Only admins/employee_engagement can delete others' notes; managers only own
                $author = get_post_field('post_author', $id);
                if (current_user_can('administrator') || current_user_can('manage_ivy_fools') || $author == get_current_user_id()) {
                    wp_delete_post($id, true);
                }
            }
            break;

        case 'toggle_note':
            $id  = intval($_POST['note_id'] ?? 0);
            $val = $_POST['selected'] === '1' ? '1' : '0';
            if ($id && get_post_type($id) === 'manager_note') {
                update_post_meta($id, '_note_selected', $val);
            }
            break;

        case 'toggle_completed':
            $id  = intval($_POST['note_id'] ?? 0);
            $val = $_POST['completed'] === '1' ? '1' : '0';
            if ($id && get_post_type($id) === 'manager_note') {
                update_post_meta($id, '_note_completed', $val);
            }
            break;

        case 'edit_note':
            $id   = intval($_POST['note_id'] ?? 0);
            $text = sanitize_textarea_field($_POST['note_text'] ?? '');
            if ($id && $text && get_post_type($id) === 'manager_note') {
                $author = get_post_field('post_author', $id);
                if (current_user_can('administrator') || current_user_can('manage_ivy_fools') || $author == get_current_user_id()) {
                    wp_update_post(['ID' => $id, 'post_title' => $text]);
                }
            }
            break;

        case 'nothing_this_week':
            $dept    = sanitize_key($_POST['note_dept'] ?? '');
            $checked = !empty($_POST['ntw_checked']);
            if ($dept && isset(IVY_NOTES_DEPARTMENTS[$dept])) {
                ivy_notes_set_ntw($week_key, $dept, $checked);
            }
            break;

        case 'publish_notes':
            ivy_notes_publish_to_leadership($week_key);
            return;

        case 'force_publish_notes':
            ivy_notes_publish_to_leadership($week_key, true);
            return;

        case 'archive_week':
            ivy_notes_take_snapshot($week_key);
            update_option('ivy_notes_archived_' . md5($week_key), true);
            update_option('ivy_notes_archived_date_' . md5($week_key), current_time('mysql'));
            wp_redirect(add_query_arg(['page' => 'ivy-manager-notes', 'week' => $week_key, 'msg' => 'archived'], admin_url('admin.php')));
            exit;
    }

    wp_redirect(add_query_arg(['page' => 'ivy-manager-notes', 'week' => $week_key], admin_url('admin.php')));
    exit;
});

// =============================================================================
// 7. PUBLISH SELECTED NOTES → leadership_note
// =============================================================================

function ivy_notes_publish_to_leadership($week_key, $force = false, $redirect = true) {
    $grouped = ivy_notes_get_week_notes($week_key);
    $depts   = IVY_NOTES_DEPARTMENTS;

    // Structured data for the new dashboard render: dept => label + notes[]
    // (addnote / notable / keydate are now published fields; _note_internal never leaves this array)
    $departments_data = [];
    $content_parts     = []; // legacy flat list, kept for post_content / RSS / search

    foreach ($depts as $key => $label) {
        if ($key === 'agenda') continue;
        $dept_notes = $grouped[$key] ?? [];
        $selected   = array_values(array_filter($dept_notes, fn($n) => get_post_meta($n->ID, '_note_selected', true) === '1'));
        if (empty($selected)) continue;

        $note_rows = [];
        foreach ($selected as $n) {
            $note_rows[] = [
                'text'    => $n->post_title,
                'addnote' => get_post_meta($n->ID, '_note_addnote', true),
                'notable' => get_post_meta($n->ID, '_note_notable', true),
                'keydate' => get_post_meta($n->ID, '_note_keydate', true),
            ];
            $content_parts[] = '<li>' . esc_html($n->post_title) . '</li>';
        }

        $departments_data[$key] = [
            'label' => $label,
            'notes' => $note_rows,
        ];
    }

    if (empty($content_parts) && !$force) {
        if ($redirect) {
            wp_redirect(add_query_arg(['page' => 'ivy-manager-notes', 'week' => $week_key, 'msg' => 'nothing_checked'], admin_url('admin.php')));
            exit;
        }
        return;
    }

    $content = '<ul>' . implode('', $content_parts) . '</ul>';
    $title   = ivy_notes_week_label($week_key);

    // Update existing note for this week rather than creating a duplicate
    $existing = get_posts([
        'post_type'      => 'leadership_note',
        'posts_per_page' => 1,
        'post_status'    => ['publish', 'draft', 'future'],
        'meta_query'     => [['key' => '_from_manager_notes_week', 'value' => $week_key]],
    ]);

    if ($existing) {
        $ln_id = $existing[0]->ID;
        wp_update_post([
            'ID'           => $ln_id,
            'post_title'   => $title,
            'post_content' => $content,
            'post_status'  => 'publish',
            'post_date'    => current_time('mysql'),
            'post_date_gmt'=> current_time('mysql', true),
        ]);
        update_post_meta($ln_id, '_ln_departments', $departments_data);
    } else {
        $ln_id = wp_insert_post([
            'post_type'     => 'leadership_note',
            'post_title'    => $title,
            'post_content'  => $content,
            'post_status'   => 'publish',
            'post_date'     => current_time('mysql'),
            'post_date_gmt' => current_time('mysql', true),
        ]);
        if ($ln_id && !is_wp_error($ln_id)) {
            update_post_meta($ln_id, '_from_manager_notes_week', $week_key);
            update_post_meta($ln_id, '_ln_departments', $departments_data);
        }
    }

    if ($redirect) {
        wp_redirect(add_query_arg(['page' => 'ivy-manager-notes', 'week' => $week_key, 'msg' => 'published'], admin_url('admin.php')));
        exit;
    }
}

// Leadership Notes admin page render
function ivy_notes_render_leadership_page() {
    $posts = get_posts(['post_type' => 'leadership_note', 'posts_per_page' => 20, 'post_status' => 'publish', 'orderby' => 'date', 'order' => 'DESC']);
    ?>
    <div class="wrap">
        <h1 style="display:flex;align-items:center;gap:12px;">
            <span class="dashicons dashicons-welcome-write-blog" style="font-size:26px;width:26px;height:26px;color:#0073aa;"></span>
            Leadership Notes
        </h1>
        <p class="description">Published leadership notes visible to all staff via <code>[ivy_leadership_note]</code>. Notes are auto-published from checked manager notes every Wednesday.</p>
        <p><a href="<?php echo admin_url('post-new.php?post_type=leadership_note'); ?>" class="button button-primary">+ Add New Note</a></p>
        <?php if (empty($posts)): ?>
            <p style="color:#888;">No leadership notes published yet.</p>
        <?php else: ?>
        <table class="widefat striped" style="margin-top:16px;border-radius:8px;overflow:hidden;">
            <thead><tr><th>Title / Date</th><th>Published</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($posts as $p): ?>
                <tr>
                    <td><strong><?php echo esc_html($p->post_title); ?></strong></td>
                    <td><?php echo get_the_date('M j, Y', $p->ID); ?></td>
                    <td><a href="<?php echo get_edit_post_link($p->ID); ?>">Edit</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}

function ivy_notes_render_archive_page() {
    if (!ivy_notes_can_edit()) wp_die('Permission denied.');

    $view = sanitize_text_field($_GET['view'] ?? '');
    $msg  = sanitize_key($_GET['msg'] ?? '');

    // ── Handle historical record save ─────────────────────────────────────────
    if (isset($_POST['ivy_add_historical_nonce']) && wp_verify_nonce($_POST['ivy_add_historical_nonce'], 'ivy_add_historical')) {
        $week_key = sanitize_text_field($_POST['historical_week'] ?? '');
        // Normalise to Monday
        if ($week_key) {
            $ts = strtotime($week_key);
            $dow = (int) date('N', $ts); // 1=Mon
            $monday_ts = $ts - (($dow - 1) * 86400);
            $week_key = date('Y-m-d', $monday_ts);
        }

        if ($week_key) {
            $depts = IVY_NOTES_DEPARTMENTS;
            $snapshot = [
                'week_key'     => $week_key,
                'meeting_date' => ivy_notes_week_label($week_key),
                'archived_at'  => current_time('mysql'),
                'ntw'          => [],
                'departments'  => [],
            ];

            foreach ($depts as $key => $label) {
                $raw   = sanitize_textarea_field(wp_unslash($_POST['hist_dept'][$key] ?? ''));
                $lines = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $raw))));
                $notes = [];
                foreach ($lines as $line) {
                    $notes[] = [
                        'text'     => $line,
                        'addnote'  => '',
                        'notable'  => '',
                        'keydate'  => '',
                        'author'   => '',
                        'selected' => false,
                    ];
                }
                $ntw = !empty($_POST['hist_ntw'][$key]);
                if ($ntw) $snapshot['ntw'][$key] = true;
                $snapshot['departments'][$key] = [
                    'label'              => $label,
                    'nothing_this_week'  => $ntw,
                    'notes'              => $notes,
                ];
            }

            update_option('ivy_notes_snapshot_' . md5($week_key), $snapshot);
            update_option('ivy_notes_archived_date_' . md5($week_key), current_time('mysql'));
            update_option('ivy_notes_archived_' . md5($week_key), true);

            $index = get_option('ivy_notes_archive_index', []);
            if (!in_array($week_key, $index)) {
                $index[] = $week_key;
                update_option('ivy_notes_archive_index', $index);
            }

            wp_redirect(admin_url('admin.php?page=ivy-meeting-archive&msg=historical_added'));
            exit;
        }
    }

    // ── Show add historical form ──────────────────────────────────────────────
    if (isset($_GET['action']) && $_GET['action'] === 'add_historical') {
        $depts = IVY_NOTES_DEPARTMENTS;
        ?>
        <div class="wrap" style="max-width:800px;">
            <p><a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive'); ?>">← Meeting Archive</a></p>
            <h1>Add Historical Record</h1>
            <p class="description">Enter notes from a past meeting. Each line in a department box becomes one note. Leave departments blank if there were no notes.</p>
            <form method="post" style="margin-top:20px;">
                <?php wp_nonce_field('ivy_add_historical', 'ivy_add_historical_nonce'); ?>
                <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px;margin-bottom:16px;">
                    <label style="font-weight:700;font-size:13px;display:block;margin-bottom:6px;">Meeting Date (any day in that week)</label>
                    <input type="date" name="historical_week" required style="padding:6px 10px;border:1px solid #ccc;border-radius:4px;font-size:13px;">
                    <p class="description" style="margin-top:4px;">Will be normalised to the Monday of that week.</p>
                </div>

                <?php foreach ($depts as $key => $label): ?>
                <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;margin-bottom:12px;overflow:hidden;">
                    <div style="background:<?php echo $key === 'agenda' ? '#1d2327' : '#f6f7f7'; ?>;padding:10px 18px;display:flex;align-items:center;justify-content:space-between;">
                        <span style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:<?php echo $key === 'agenda' ? '#fff' : '#1d2327'; ?>;">
                            <?php echo esc_html($label); ?>
                        </span>
                        <?php if ($key !== 'agenda'): ?>
                        <label style="display:flex;align-items:center;gap:6px;font-size:12px;color:<?php echo $key === 'agenda' ? '#fff' : '#555'; ?>;cursor:pointer;">
                            <input type="checkbox" name="hist_ntw[<?php echo esc_attr($key); ?>]" value="1">
                            Nothing this week
                        </label>
                        <?php endif; ?>
                    </div>
                    <div style="padding:12px 18px;">
                        <textarea name="hist_dept[<?php echo esc_attr($key); ?>]" rows="4"
                            style="width:100%;font-size:13px;border:1px solid #ddd;border-radius:4px;padding:8px;box-sizing:border-box;font-family:inherit;resize:vertical;"
                            placeholder="One note per line..."></textarea>
                    </div>
                </div>
                <?php endforeach; ?>

                <div style="margin-top:16px;display:flex;gap:10px;">
                    <?php submit_button('Save Historical Record', 'primary', 'submit', false); ?>
                    <a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive'); ?>" class="button">Cancel</a>
                </div>
            </form>
        </div>
        <?php
        return;
    }

    // Single week view
    if ($view) {
        $snapshot = ivy_notes_get_snapshot($view);
        if (!$snapshot) {
            echo '<div class="wrap"><h1>Meeting Archive</h1><p>No snapshot found for this week. It may have been archived before snapshots were introduced.</p><p><a href="' . admin_url('admin.php?page=ivy-meeting-archive') . '">← Back to Archive</a></p></div>';
            return;
        }
        ivy_notes_render_snapshot_view($snapshot);
        return;
    }

    // Archive index
    $index = get_option('ivy_notes_archive_index', []);
    $all_weeks = ivy_notes_get_all_weeks();
    foreach ($all_weeks as $wk) {
        if (ivy_notes_is_archived($wk) && !in_array($wk, $index)) {
            $index[] = $wk;
        }
    }
    usort($index, fn($a, $b) => strcmp($b, $a));
    ?>
    <div class="wrap" style="max-width:900px;">
        <h1 style="display:flex;align-items:center;gap:10px;">
            <span class="dashicons dashicons-archive" style="font-size:26px;width:26px;height:26px;color:#0073aa;"></span>
            Meeting Archive
            <a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive&action=add_historical'); ?>" class="button button-primary" style="margin-left:auto;font-size:13px;">+ Add Historical Record</a>
        </h1>
        <p class="description">Full read-only records of all archived manager meetings.</p>

        <?php if ($msg === 'deleted'): ?>
            <div style="background:#f0fdf4;border-left:4px solid #00a32a;padding:10px 14px;border-radius:5px;font-size:13px;color:#166534;margin-bottom:16px;">✅ Archive record deleted.</div>
        <?php elseif ($msg === 'historical_added'): ?>
            <div style="background:#f0fdf4;border-left:4px solid #00a32a;padding:10px 14px;border-radius:5px;font-size:13px;color:#166534;margin-bottom:16px;">✅ Historical record saved.</div>
        <?php endif; ?>

        <?php if (empty($index)): ?>
            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:40px;text-align:center;color:#888;margin-top:20px;">
                No archived meetings yet. Archive a week from the Manager Notes page to start building the record.
            </div>
        <?php else: ?>
        <table class="widefat striped" style="margin-top:20px;border-radius:8px;overflow:hidden;">
            <thead>
                <tr>
                    <th style="font-size:13px;">Meeting Date</th>
                    <th style="font-size:13px;">Archived On</th>
                    <th style="font-size:13px;">Snapshot</th>
                    <th style="font-size:13px;"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($index as $wk):
                $archived_date = get_option('ivy_notes_archived_date_' . md5($wk), '');
                $has_snapshot  = (bool) ivy_notes_get_snapshot($wk);
            ?>
                <tr>
                    <td style="font-weight:600;font-size:13px;"><?php echo esc_html(ivy_notes_week_label($wk)); ?></td>
                    <td style="font-size:13px;color:#666;"><?php echo $archived_date ? esc_html(date('M j, Y', strtotime($archived_date))) : '—'; ?></td>
                    <td>
                        <?php if ($has_snapshot): ?>
                            <span style="color:#166534;font-size:12px;font-weight:600;">✓ Full snapshot</span>
                        <?php else: ?>
                            <span style="color:#888;font-size:12px;">Notes only (no snapshot)</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <?php if ($has_snapshot): ?>
                            <a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive&view=' . urlencode($wk)); ?>" class="button button-small">View Full Record →</a>
                        <?php endif; ?>
                        <a href="<?php echo admin_url('admin.php?page=ivy-manager-notes&week=' . urlencode($wk)); ?>" class="button button-small" style="margin-left:4px;">Browse Notes</a>
                        <?php if (current_user_can('administrator') || current_user_can('manage_ivy_fools')): ?>
                        <form method="post" style="display:inline-block;margin-left:4px;" onsubmit="return confirm('Permanently delete the archive record for <?php echo esc_js(ivy_notes_week_label($wk)); ?>?\n\nThis removes the snapshot and archive entry but does NOT delete the underlying notes or the published Leadership Note.');">
                            <?php wp_nonce_field('ivy_notes_delete_archive_' . $wk, 'ivy_archive_delete_nonce'); ?>
                            <input type="hidden" name="action" value="delete_archive">
                            <input type="hidden" name="archive_week" value="<?php echo esc_attr($wk); ?>">
                            <button type="submit" class="button button-small" style="color:#d63638;border-color:#d63638;">Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}

function ivy_notes_render_snapshot_view($snapshot) {
    $depts = $snapshot['departments'];
    ?>
    <div class="wrap" style="max-width:1000px;">
        <p style="margin-bottom:6px;"><a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive'); ?>">← Meeting Archive</a></p>
        <h1 style="display:flex;align-items:center;gap:12px;margin-bottom:4px;">
            📋 <?php echo esc_html($snapshot['meeting_date']); ?>
            <span style="background:#555;color:#fff;border-radius:20px;padding:3px 12px;font-size:13px;font-weight:500;">Archived</span>
        </h1>
        <p style="color:#888;font-size:12px;margin-bottom:20px;">
            Archived <?php echo esc_html(date('F j, Y \a\t g:i a', strtotime($snapshot['archived_at']))); ?>
            &nbsp;·&nbsp; Full record — all notes including internal fields
        </p>

        <?php foreach ($depts as $dept_key => $dept): ?>
        <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;margin-bottom:16px;overflow:hidden;">

            <!-- Dept header -->
            <div style="background:<?php echo $dept_key === 'agenda' ? '#1d2327' : '#f6f7f7'; ?>;padding:10px 18px;display:flex;align-items:center;justify-content:space-between;">
                <span style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:<?php echo $dept_key === 'agenda' ? '#fff' : '#1d2327'; ?>;">
                    <?php echo esc_html($dept['label']); ?>
                </span>
                <?php if ($dept['nothing_this_week']): ?>
                    <span style="background:#fef9c3;color:#713f12;border-radius:20px;padding:2px 10px;font-size:11px;font-weight:600;">— Nothing this week</span>
                <?php endif; ?>
            </div>

            <!-- Notes -->
            <?php if (empty($dept['notes'])): ?>
                <div style="padding:12px 18px;color:#aaa;font-style:italic;font-size:13px;">No notes added.</div>
            <?php else: ?>
                <?php foreach ($dept['notes'] as $note): ?>
                <div style="padding:10px 18px;border-bottom:1px solid #f0f0f0;display:flex;align-items:flex-start;gap:12px;">

                    <!-- Share indicator -->
                    <?php if ($dept_key !== 'agenda'): ?>
                    <div style="flex-shrink:0;margin-top:2px;">
                        <?php if ($note['selected']): ?>
                            <span class="dashicons dashicons-yes-alt" style="color:#00a32a;font-size:18px;width:18px;height:18px;" title="Shared to Leadership Notes"></span>
                        <?php else: ?>
                            <span class="dashicons dashicons-minus" style="color:#ddd;font-size:18px;width:18px;height:18px;" title="Not shared"></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Note content -->
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:13.5px;color:<?php echo $note['selected'] ? '#166534' : '#333'; ?>;font-weight:<?php echo $note['selected'] ? '600' : 'normal'; ?>;line-height:1.5;">
                            <?php echo esc_html($note['text']); ?>
                        </div>
                        <?php if ($dept_key !== 'agenda' && ($note['addnote'] || $note['notable'] || $note['keydate'])): ?>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:5px;">
                            <?php if ($note['addnote']): ?>
                                <span style="background:#f1f5f9;border-radius:3px;padding:2px 8px;font-size:12px;color:#555;"><?php echo esc_html($note['addnote']); ?></span>
                            <?php endif; ?>
                            <?php if ($note['notable']): ?>
                                <span style="background:#f1f5f9;border-radius:3px;padding:2px 8px;font-size:12px;color:#555;">👤 <?php echo esc_html($note['notable']); ?></span>
                            <?php endif; ?>
                            <?php if ($note['keydate']): ?>
                                <span style="background:#f1f5f9;border-radius:3px;padding:2px 8px;font-size:12px;color:#555;">📅 <?php echo esc_html($note['keydate']); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <?php if ($note['author']): ?>
                            <div style="font-size:11px;color:#999;margin-top:3px;"><?php echo esc_html($note['author']); ?></div>
                        <?php endif; ?>
                    </div>

                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>

    </div>
    <?php
}

add_action('admin_head', function() {
    $screen = get_current_screen();
    if (!$screen || strpos($screen->id, 'ivy-manager-notes') === false) return;
    ?>
    <style>
    .ivy-notes-wrap { max-width: 1200px; }
    .ivy-notes-grid { display: grid; grid-template-columns: 1fr 360px; gap: 22px; margin-top: 20px; }
    .ivy-notes-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,.05); overflow: hidden; }
    .ivy-notes-card-head { background: #1d2327; color: #fff; padding: 12px 18px; font-size: 14px; font-weight: 600; display: flex; align-items: center; justify-content: space-between; }
    .ivy-notes-card-body { padding: 18px; }
    .ivy-notes-dept-section { margin-bottom: 22px; }
    .ivy-notes-dept-section:last-child { margin-bottom: 0; }
    .ivy-notes-dept-header { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #666; padding: 6px 0 6px 0; border-bottom: 2px solid #f0f0f0; margin-bottom: 8px; display: flex; align-items: center; justify-content: space-between; }
    .ivy-notes-dept-header .dept-label { color: #1d2327; }
    .ivy-note-row { display: flex; align-items: flex-start; gap: 8px; padding: 7px 8px; border-radius: 5px; margin-bottom: 3px; transition: background .15s; }
    .ivy-note-row:hover { background: #f8f9fa; }
    .ivy-note-row.is-selected { background: #f0fdf4; }
    .ivy-note-row.is-selected .note-text { color: #166534; }
    .ivy-note-checkbox-btn { background: none; border: none; cursor: pointer; padding: 2px; flex-shrink: 0; margin-top: 1px; }
    .ivy-note-checkbox-btn .dashicons { font-size: 20px; width: 20px; height: 20px; }
    .note-text { flex: 1; font-size: 13.5px; line-height: 1.5; color: #333; }
    .note-meta { font-size: 11px; color: #999; margin-top: 2px; }
    .note-actions { display: flex; gap: 4px; opacity: 0; transition: opacity .15s; flex-shrink: 0; }
    .ivy-note-row:hover .note-actions { opacity: 1; }
    .note-empty { color: #aaa; font-size: 13px; font-style: italic; padding: 4px 0; }
    .ivy-add-note-form { display: flex; gap: 8px; align-items: flex-start; margin-top: 8px; }
    .ivy-add-note-form textarea { flex: 1; padding: 7px 10px; border-radius: 5px; border: 1px solid #ddd; font-size: 13px; resize: vertical; min-height: 38px; }
    .ivy-add-note-form select { padding: 7px 10px; border-radius: 5px; border: 1px solid #ddd; font-size: 13px; }
    .ivy-week-badge { padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
    .badge-current { background: #00a32a; color: #fff; }
    .badge-archived { background: #555; color: #fff; }
    .action-card { background: #fff; border: 1px solid #e0e0e0; border-radius: 8px; padding: 18px; box-shadow: 0 2px 6px rgba(0,0,0,.05); margin-bottom: 16px; }
    .action-card h3 { margin: 0 0 8px; font-size: 14px; }
    .action-card p { font-size: 12.5px; color: #666; margin: 0 0 12px; line-height: 1.5; }
    .action-card .button { width: 100%; text-align: center; justify-content: center; }
    .notice-bar { padding: 10px 14px; border-radius: 5px; font-size: 13px; margin-bottom: 12px; }
    .notice-success { background: #f0fdf4; border-left: 4px solid #00a32a; color: #166534; }
    .notice-info    { background: #f0f6ff; border-left: 4px solid #0073aa; color: #004d7a; }
    .notice-warn    { background: #fff8e1; border-left: 4px solid #f0b90b; color: #7a5c00; }
    .selected-count-badge { display: inline-block; background: #00a32a; color: #fff; border-radius: 20px; padding: 1px 8px; font-size: 12px; margin-left: 6px; }
    .inline-edit-form { display: none; margin-top: 6px; }
    .inline-edit-form textarea { width: 100%; padding: 6px 8px; border-radius: 4px; border: 1px solid #ddd; font-size: 13px; }
    .inline-edit-actions { display: flex; gap: 6px; margin-top: 4px; }
    @media (max-width: 900px) { .ivy-notes-grid { grid-template-columns: 1fr; } }
    /* Add note form grid */
    .ivy-add-form-grid { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 8px; margin-bottom: 8px; }
    .ivy-add-form-grid input { padding: 6px 8px; border: 1px solid #ddd; border-radius: 4px; font-size: 13px; width: 100%; box-sizing: border-box; }
    .ivy-add-form-grid label { font-size: 11px; color: #888; display: block; margin-bottom: 3px; }
    .ntw-label { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; color: #888; cursor: pointer; font-weight: normal; text-transform: none; letter-spacing: 0; }
    .ntw-label input { accent-color: #00a32a; }
    @media (max-width: 900px) { .ivy-add-form-grid { grid-template-columns: 1fr 1fr; } }
    </style>
    <?php
});
function ivy_notes_render_page() {
    if (!ivy_notes_can_edit()) {
        wp_die('You do not have permission to access Manager Notes.');
    }

    $current_week = ivy_notes_current_week_key();
    // Always the current week now (2026-09-22 condense) — browsing older
    // weeks moved entirely to Meeting Archive (?page=ivy-meeting-archive),
    // this page no longer has its own week-switcher.
    $view_week    = $current_week;
    $msg          = sanitize_key($_GET['msg'] ?? '');
    $is_admin     = current_user_can('administrator') || current_user_can('manage_ivy_fools');

    // Carry over incomplete agenda items from last week (runs once per week)
    ivy_notes_carryover_agenda( $current_week );

    $grouped     = ivy_notes_get_week_notes($view_week);
    $is_archived = ivy_notes_is_archived($view_week);
    $is_current  = ($view_week === $current_week);
    $depts       = ivy_notes_get_user_depts(); // Agenda + user's own dept (or all if no dept role)

    // Count selected notes across visible depts only
    $selected_total = 0;
    foreach ($grouped as $dept_key => $dept_notes) {
        if (!isset($depts[$dept_key])) continue;
        foreach ($dept_notes as $n) {
            if (get_post_meta($n->ID, '_note_selected', true) === '1') $selected_total++;
        }
    }

    ?>
    <div class="wrap ivy-notes-wrap">

        <h1 style="display:flex;align-items:center;gap:10px;margin-bottom:4px;">
            <span class="dashicons dashicons-clipboard" style="font-size:26px;width:26px;height:26px;color:#0073aa;"></span>
            Manager Meeting Notes
        </h1>
        <p class="description" style="margin-bottom:16px;">Add department updates for Tuesday's meeting. Check items to share, then publish to Leadership Notes on Wednesday.</p>

        <?php if ($msg === 'published'): ?>
            <div class="notice-bar notice-success">✅ Selected notes published to <strong>Leadership Notes</strong> and will appear on the dashboard.</div>
        <?php elseif ($msg === 'archived'): ?>
            <div class="notice-bar notice-info">📦 Notes for this week have been archived (read-only).</div>
        <?php endif; ?>

        <!-- Week indicator (no more switcher here — see Meeting Archive for past weeks) -->
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:4px;">
            <span style="font-weight:600;font-size:13px;"><?php echo esc_html(ivy_notes_week_label($view_week)); ?></span>
            <?php if ($is_archived): ?>
                <span class="ivy-week-badge badge-archived">Archived</span>
            <?php elseif ($is_current): ?>
                <span class="ivy-week-badge badge-current">Current Week</span>
            <?php endif; ?>
            <a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive'); ?>" style="font-size:12px;">View past weeks &rarr;</a>
        </div>

        <div class="ivy-notes-grid">

            <!-- ═══════════════════════════════════════════════════════════════
                 LEFT COLUMN: Department note sections
            ═══════════════════════════════════════════════════════════════ -->
            <div>
                <div class="ivy-notes-card">
                    <div class="ivy-notes-card-head">
                        <span><?php echo esc_html(ivy_notes_week_label($view_week)); ?></span>
                        <?php if ($selected_total > 0): ?>
                            <span class="selected-count-badge"><?php echo $selected_total; ?> selected</span>
                        <?php endif; ?>
                    </div>
                    <div class="ivy-notes-card-body">

                        <?php foreach ($depts as $dept_key => $dept_label):
                            $notes = $grouped[$dept_key] ?? [];
                            $is_agenda = ($dept_key === 'agenda');
                        ?>
                        <div class="ivy-notes-dept-section" id="dept-<?php echo esc_attr($dept_key); ?>">

                            <div class="ivy-notes-dept-header">
                                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                    <span class="dept-label"><?php echo esc_html($dept_label); ?></span>
                                    <?php if ($dept_key !== 'agenda' && !$is_archived): ?>
                                        <form method="post" style="margin:0;" id="ntw-form-<?php echo esc_attr($dept_key); ?>">
                                            <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                                            <input type="hidden" name="action" value="nothing_this_week">
                                            <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                                            <input type="hidden" name="note_dept" value="<?php echo esc_attr($dept_key); ?>">
                                            <label class="ntw-label">
                                                <input type="checkbox" name="ntw_checked" value="1"
                                                    <?php $ntw_opt = get_option('ivy_notes_ntw_' . md5($view_week), []); checked(!empty($ntw_opt[$dept_key])); ?>
                                                    onchange="this.form.submit()">
                                                Nothing this week
                                            </label>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Add note form — open by default -->
                            <?php if (!$is_archived): ?>
                            <div id="add-form-<?php echo esc_attr($dept_key); ?>" style="margin-bottom:12px;background:#f9f9f9;padding:12px;border-radius:6px;border:1px solid #e8e8e8;">
                                <form method="post">
                                    <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                                    <input type="hidden" name="action" value="add_note">
                                    <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                                    <input type="hidden" name="note_dept" value="<?php echo esc_attr($dept_key); ?>">
                                    <?php if ($dept_key === 'agenda'): ?>
                                        <input type="text" name="note_text" required placeholder="Add agenda item…"
                                            style="width:100%;padding:6px 8px;border:1px solid #ddd;border-radius:4px;font-size:13px;box-sizing:border-box;margin-bottom:8px;">
                                    <?php else: ?>
                                        <div class="ivy-add-form-grid">
                                            <div>
                                                <label>Update Item * <span style="color:#999;">(published)</span></label>
                                                <input type="text" name="note_text" required>
                                            </div>
                                            <div>
                                                <label>Additional Note <span style="color:#999;">(internal)</span></label>
                                                <input type="text" name="additional_note">
                                            </div>
                                            <div>
                                                <label>Notable People <span style="color:#999;">(internal)</span></label>
                                                <input type="text" name="notable_people">
                                            </div>
                                            <div>
                                                <label>Next Key Date <span style="color:#999;">(internal)</span></label>
                                                <input type="text" name="key_date">
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <button type="submit" class="button button-primary" style="height:30px;font-size:12px;">Add Note</button>
                                </form>
                            </div>
                            <?php endif; ?>

                            <!-- Notes list -->
                            <?php if (empty($notes)): ?>
                                <div class="note-empty">Nothing this week</div>
                            <?php else: ?>
                                <?php foreach ($notes as $note):
                                    $selected   = get_post_meta($note->ID, '_note_selected', true) === '1';
                                    $note_author = get_post_meta($note->ID, '_note_author', true) ?: '';
                                    $note_date   = get_the_date('M j', $note->ID);
                                    $can_delete  = $is_admin || ($note->post_author == get_current_user_id());
                                ?>
                                <div class="ivy-note-row <?php echo $selected ? 'is-selected' : ''; ?>" id="note-row-<?php echo $note->ID; ?>">

                                    <!-- Checkbox toggle -->
                                    <?php if (!$is_archived): ?>
                                    <?php if ($dept_key === 'agenda'): ?>
                                        <?php $completed = get_post_meta($note->ID, '_note_completed', true) === '1'; ?>
                                        <form method="post" style="margin:0;">
                                            <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                                            <input type="hidden" name="action" value="toggle_completed">
                                            <input type="hidden" name="note_id" value="<?php echo $note->ID; ?>">
                                            <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                                            <input type="hidden" name="completed" value="<?php echo $completed ? '0' : '1'; ?>">
                                            <button type="submit" class="ivy-note-checkbox-btn" title="<?php echo $completed ? 'Mark incomplete' : 'Mark complete'; ?>">
                                                <?php if ($completed): ?>
                                                    <span class="dashicons dashicons-yes-alt" style="color:#00a32a;"></span>
                                                <?php else: ?>
                                                    <span class="dashicons dashicons-marker" style="color:#ccc;"></span>
                                                <?php endif; ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                    <form method="post" style="margin:0;">
                                        <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                                        <input type="hidden" name="action" value="toggle_note">
                                        <input type="hidden" name="note_id" value="<?php echo $note->ID; ?>">
                                        <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                                        <input type="hidden" name="selected" value="<?php echo $selected ? '0' : '1'; ?>">
                                        <button type="submit" class="ivy-note-checkbox-btn" title="<?php echo $selected ? 'Remove from Leadership Notes' : 'Include in Leadership Notes'; ?>">
                                            <?php if ($selected): ?>
                                                <span class="dashicons dashicons-yes-alt" style="color:#00a32a;"></span>
                                            <?php else: ?>
                                                <span class="dashicons dashicons-marker" style="color:#ccc;"></span>
                                            <?php endif; ?>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <?php else: ?>
                                        <span style="flex-shrink:0;padding:2px;">
                                            <?php if ($dept_key === 'agenda'): $completed = get_post_meta($note->ID, '_note_completed', true) === '1'; ?>
                                                <?php if ($completed): ?>
                                                    <span class="dashicons dashicons-yes-alt" style="color:#00a32a;font-size:20px;width:20px;height:20px;"></span>
                                                <?php else: ?>
                                                    <span class="dashicons dashicons-minus" style="color:#ddd;font-size:20px;width:20px;height:20px;"></span>
                                                <?php endif; ?>
                                            <?php elseif ($selected): ?>
                                                <span class="dashicons dashicons-yes-alt" style="color:#00a32a;font-size:20px;width:20px;height:20px;"></span>
                                            <?php else: ?>
                                                <span class="dashicons dashicons-minus" style="color:#ddd;font-size:20px;width:20px;height:20px;"></span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>

                                    <!-- Note text + inline edit -->
                                    <div style="flex:1;min-width:0;">
                                        <div class="note-text" id="note-text-<?php echo $note->ID; ?>"><?php echo esc_html($note->post_title); ?></div>
                                        <div class="note-meta"><?php echo esc_html($note_author); ?><?php if ($note_author) echo ' · '; ?><?php echo esc_html($note_date); ?></div>

                                        <!-- Inline edit form -->
                                        <?php if (!$is_archived && $can_delete): ?>
                                        <div class="inline-edit-form" id="edit-form-<?php echo $note->ID; ?>">
                                            <form method="post">
                                                <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                                                <input type="hidden" name="action" value="edit_note">
                                                <input type="hidden" name="note_id" value="<?php echo $note->ID; ?>">
                                                <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                                                <textarea name="note_text" rows="2" style="width:100%;padding:6px 8px;border-radius:4px;border:1px solid #ddd;font-size:13px;"><?php echo esc_textarea($note->post_title); ?></textarea>
                                                <div class="inline-edit-actions">
                                                    <button type="submit" class="button button-primary" style="height:28px;font-size:12px;">Save</button>
                                                    <button type="button" class="button" style="height:28px;font-size:12px;" onclick="ivyNotesCancelEdit(<?php echo $note->ID; ?>)">Cancel</button>
                                                </div>
                                            </form>
                                        </div>
                                        <?php endif; ?>
                                    </div>

                                    <!-- Row actions (edit/delete) -->
                                    <?php if (!$is_archived && $can_delete): ?>
                                    <div class="note-actions">
                                        <button type="button" class="button button-small"
                                            style="font-size:11px;height:24px;line-height:22px;padding:0 7px;"
                                            onclick="ivyNotesEditNote(<?php echo $note->ID; ?>)">Edit</button>
                                        <form method="post" style="margin:0;" onsubmit="return confirm('Delete this note?');">
                                            <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                                            <input type="hidden" name="action" value="delete_note">
                                            <input type="hidden" name="note_id" value="<?php echo $note->ID; ?>">
                                            <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                                            <button type="submit" class="button button-small"
                                                style="font-size:11px;height:24px;line-height:22px;padding:0 7px;color:#d63638;border-color:#d63638;">✕</button>
                                        </form>
                                    </div>
                                    <?php endif; ?>

                                </div><!-- /note-row -->
                                <?php endforeach; ?>
                            <?php endif; ?>

                        </div><!-- /dept-section -->
                        <?php endforeach; ?>

                    </div><!-- /card-body -->
                </div><!-- /card -->
            </div>

            <!-- ═══════════════════════════════════════════════════════════════
                 RIGHT COLUMN: Actions
            ═══════════════════════════════════════════════════════════════ -->
            <div>

                <!-- Publish -->
                <div class="action-card">
                    <h3>🚀 Publish to Leadership Notes</h3>
                    <p>Checked notes will appear in <code>[ivy_leadership_note]</code>, organized by department. Re-publishing updates the existing note — no duplicates.</p>
                    <?php if ($is_archived): ?>
                        <div class="notice-bar notice-info" style="margin:0;">This week is archived. Publishing is disabled.</div>
                    <?php elseif ($selected_total === 0): ?>
                        <div class="notice-bar notice-warn" style="margin:0;">Check at least one note to publish.</div>
                    <?php else: ?>
                        <form method="post">
                            <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                            <input type="hidden" name="action" value="publish_notes">
                            <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                            <button type="submit" class="button button-primary" style="width:100%;height:38px;font-size:13px;">
                                Publish <?php echo $selected_total; ?> Item<?php echo $selected_total !== 1 ? 's' : ''; ?> → Leadership Notes
                            </button>
                        </form>
                    <?php endif; ?>
                    <div style="margin-top:10px;padding-top:10px;border-top:1px dashed #e0e0e0;">
                        <form method="post" onsubmit="return confirm('Force publish? Bypasses all checks and publishes whatever is currently checked.');">
                            <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                            <input type="hidden" name="action" value="force_publish_notes">
                            <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                            <button type="submit" class="button" style="width:100%;height:30px;font-size:12px;color:#996800;border-color:#996800;">
                                🔧 Force Publish (testing)
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Archive -->
                <div class="action-card">
                    <h3>📦 Archive This Week</h3>
                    <p>Takes a full snapshot of all notes, then locks this week as read-only. View past meetings under <strong>Meeting Archive</strong>.</p>
                    <?php if ($is_archived): ?>
                        <div class="notice-bar notice-success" style="margin:0 0 10px;">✅ Archived on <?php echo esc_html(date('M j, Y', strtotime(get_option('ivy_notes_archived_date_' . md5($view_week), 'now')))); ?></div>
                        <a href="<?php echo admin_url('admin.php?page=ivy-meeting-archive&view=' . urlencode($view_week)); ?>" class="button" style="width:100%;text-align:center;box-sizing:border-box;">View Full Record →</a>
                    <?php else: ?>
                        <form method="post" onsubmit="return confirm('Archive this week\'s notes? A full snapshot will be saved and notes will become read-only.');">
                            <?php wp_nonce_field('ivy_manager_notes_action', 'ivy_notes_nonce'); ?>
                            <input type="hidden" name="action" value="archive_week">
                            <input type="hidden" name="note_week" value="<?php echo esc_attr($view_week); ?>">
                            <button type="submit" class="button" style="width:100%;height:38px;font-size:13px;color:#d63638;border-color:#d63638;">
                                Archive <?php echo esc_html(ivy_notes_week_label($view_week)); ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Current leadership note -->
                <div class="action-card" style="background:#f0f6ff;border-color:#c8dfff;">
                    <h3 style="color:#0073aa;">📄 Current Leadership Note</h3>
                    <?php
                    $latest_ln = get_posts(['post_type' => 'leadership_note', 'posts_per_page' => 1, 'post_status' => 'publish']);
                    if ($latest_ln): ?>
                        <p><strong><?php echo esc_html($latest_ln[0]->post_title); ?></strong><br>
                        <span style="color:#888;font-size:12px;">Published <?php echo get_the_date('M j, Y', $latest_ln[0]->ID); ?></span></p>
                        <a href="<?php echo get_edit_post_link($latest_ln[0]->ID); ?>" class="button" target="_blank">Edit in WordPress →</a>
                    <?php else: ?>
                        <p>No leadership note published yet.</p>
                    <?php endif; ?>
                </div>

                <!-- Workflow guide -->
                <div class="action-card" style="background:#fafafa;">
                    <h3>📅 Weekly Workflow</h3>
                    <ol style="margin:8px 0 0 18px;padding:0;font-size:13px;line-height:1.9;color:#555;">
                        <li>Managers add notes throughout the week</li>
                        <li>Tuesday meeting: ✅ check items to share</li>
                        <li>Wednesday: <strong>Publish → Leadership Notes</strong></li>
                        <li>Click <strong>Archive This Week</strong> to lock it</li>
                        <li>New week auto-starts — repeat 🔁</li>
                    </ol>
                </div>

            </div><!-- /right col -->
        </div><!-- /grid -->
    </div><!-- /wrap -->

    <script>
    function ivyNotesShowAdd(deptKey) {
        var el = document.getElementById('add-form-' + deptKey);
        if (el) {
            el.style.display = el.style.display === 'none' ? 'block' : 'none';
            if (el.style.display === 'block') el.querySelector('textarea').focus();
        }
    }
    function ivyNotesEditNote(noteId) {
        document.getElementById('note-text-' + noteId).style.display = 'none';
        document.getElementById('edit-form-' + noteId).style.display = 'block';
    }
    function ivyNotesCancelEdit(noteId) {
        document.getElementById('note-text-' + noteId).style.display = 'block';
        document.getElementById('edit-form-' + noteId).style.display = 'none';
    }
    </script>
    <?php
}

// =============================================================================
// 10. SETTINGS PAGE (admin-only: manage who can add to which dept, future use)
// =============================================================================

/**
 * Renders the old Notes Settings page's content inline on the hub page
 * (2026-09-22 condense — this used to be its own ?page=ivy-notes-settings
 * destination). Unlike the old standalone page, this does NOT wp_die() for
 * non-admins — it just renders nothing, since the hub page above it is
 * visible to any manager, not just administrators.
 */
function ivy_notes_render_settings_content() {
    if (!current_user_can('administrator')) return;

    $next_reminder = wp_next_scheduled('imn_tuesday_reminder');
    $next_publish  = wp_next_scheduled('imn_wednesday_publish');
    $next_archive  = wp_next_scheduled('imn_wednesday_archive');
    ?>
    <div style="max-width:800px;margin-top:32px;padding-top:24px;border-top:1px solid #dcdcde;">
        <h2 style="margin-top:0;">Manager Notes — Settings</h2>

        <h3>Automated Schedule</h3>
        <table class="widefat" style="margin-bottom:20px;">
            <thead><tr><th>Event</th><th>Scheduled For</th><th>Status</th></tr></thead>
            <tbody>
                <tr>
                    <td><strong>Tuesday 9am</strong> — Reminder email to managers who haven't submitted</td>
                    <td><?php echo $next_reminder ? esc_html(get_date_from_gmt(date('Y-m-d H:i:s', $next_reminder), 'D M j, Y g:i a')) : '—'; ?></td>
                    <td><?php echo $next_reminder ? '<span style="color:#00a32a;">✓ Scheduled</span>' : '<span style="color:#d63638;">Not scheduled — deactivate and reactivate the plugin</span>'; ?></td>
                </tr>
                <tr>
                    <td><strong>Wednesday 7am</strong> — Auto-publish checked notes to Leadership Notes</td>
                    <td><?php echo $next_publish ? esc_html(get_date_from_gmt(date('Y-m-d H:i:s', $next_publish), 'D M j, Y g:i a')) : '—'; ?></td>
                    <td><?php echo $next_publish ? '<span style="color:#00a32a;">✓ Scheduled</span>' : '<span style="color:#d63638;">Not scheduled — deactivate and reactivate the plugin</span>'; ?></td>
                </tr>
                <tr>
                    <td><strong>Wednesday 7:05am</strong> — Auto-archive the week (full snapshot saved)</td>
                    <td><?php echo $next_archive ? esc_html(get_date_from_gmt(date('Y-m-d H:i:s', $next_archive), 'D M j, Y g:i a')) : '—'; ?></td>
                    <td><?php echo $next_archive ? '<span style="color:#00a32a;">✓ Scheduled</span>' : '<span style="color:#d63638;">Not scheduled — deactivate and reactivate the plugin</span>'; ?></td>
                </tr>
            </tbody>
        </table>
        <p class="description" style="margin-bottom:20px;">⚠️ WordPress cron only fires when someone visits the site. For reliable 7am timing, set up a real server cron job: <code>wget -q -O - <?php echo esc_url(site_url('/?doing_wp_cron')); ?> &gt;/dev/null 2&gt;&amp;1</code> running every 5 minutes.</p>

        <h3>Role Access</h3>
        <ul style="list-style:disc;margin-left:20px;line-height:2;">
            <li><strong>manager</strong> — Can add/edit own notes, check items for sharing</li>
            <li><strong>marketing</strong> — Can add/edit own notes, check items for sharing</li>
            <li><strong>administrator</strong> — Full access including delete all notes, archive, and publish</li>
        </ul>
        <p style="margin-top:10px;">To assign roles, go to <a href="<?php echo admin_url('users.php'); ?>">Users</a> and edit the user's profile. Each manager should have the <strong>manager</strong> role plus their department role (e.g. <code>sales</code>).</p>
    </div>
    <?php
}
