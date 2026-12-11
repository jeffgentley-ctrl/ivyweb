<?php
/**
 * Shortcode: [ivy_meeting_archive]
 * Displays the meeting archive on the frontend.
 * Depends on: helpers.php (ivy_notes_get_snapshot, ivy_notes_take_snapshot)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_meeting_archive', function() {
    if (!is_user_logged_in() || !current_user_can(IVY_NOTES_CAP)) {
        return '<p style="color:#888;font-style:italic;">You do not have permission to view the meeting archive.</p>';
    }

    // Build index of archived weeks
    $index     = get_option('ivy_notes_archive_index', []);
    $all_weeks = ivy_notes_get_all_weeks();
    foreach ($all_weeks as $wk) {
        if (ivy_notes_is_archived($wk) && !in_array($wk, $index)) {
            $index[] = $wk;
        }
    }
    usort($index, fn($a, $b) => strcmp($b, $a));

    $view = isset($_GET['meeting']) ? sanitize_text_field($_GET['meeting']) : '';

    ob_start();

    // ── Single meeting view ──────────────────────────────────────────────────
    if ($view && ivy_notes_is_archived($view)) {
        $snapshot = ivy_notes_get_snapshot($view);
        $back_url = remove_query_arg('meeting');
        ?>
        <div style="max-width:900px;margin:0 auto;font-family:inherit;">
            <p style="margin-bottom:12px;">
                <a href="<?php echo esc_url($back_url); ?>" style="color:#0073aa;text-decoration:none;">← Back to Archive</a>
            </p>

            <?php if (!$snapshot): ?>
                <div style="background:#fff8e1;border-left:4px solid #f0b90b;padding:14px 18px;border-radius:6px;">
                    <strong>No full snapshot available</strong> — this week was archived before snapshots were introduced. You can still browse the live notes in the admin area.
                </div>
            <?php else:
                $archived_at_ts = !empty($snapshot['archived_at']) ? strtotime($snapshot['archived_at']) : 0;
                if (!$archived_at_ts) {
                    $archived_at_ts = (int) get_option('ivy_notes_archived_date_' . md5($view), 0);
                    if (!$archived_at_ts) {
                        $raw = get_option('ivy_notes_archived_date_' . md5($view), '');
                        $archived_at_ts = $raw ? strtotime($raw) : 0;
                    }
                }
                $meeting_date = !empty($snapshot['meeting_date']) ? $snapshot['meeting_date'] : ivy_notes_week_label($view);
            ?>
            <div style="background:#1d2327;color:#fff;border-radius:10px 10px 0 0;padding:18px 24px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div>
                    <div style="font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#aaa;margin-bottom:4px;">Meeting Archive</div>
                    <div style="font-size:20px;font-weight:700;"><?php echo esc_html($meeting_date); ?></div>
                </div>
                <?php if ($archived_at_ts): ?>
                <span style="background:#555;color:#fff;border-radius:20px;padding:4px 14px;font-size:12px;">
                    Archived <?php echo esc_html(date('M j, Y', $archived_at_ts)); ?>
                </span>
                <?php endif; ?>
            </div>
            <div style="border:1px solid #e0e0e0;border-top:none;border-radius:0 0 10px 10px;overflow:hidden;margin-bottom:30px;">
                <?php foreach ($snapshot['departments'] as $dept_key => $dept): ?>
                <div style="border-bottom:2px solid #e8e8e8;">
                    <div style="background:<?php echo $dept_key === 'agenda' ? '#1d2327' : '#f6f7f7'; ?>;padding:9px 18px;display:flex;align-items:center;justify-content:space-between;">
                        <span style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:<?php echo $dept_key === 'agenda' ? '#fff' : '#1d2327'; ?>;">
                            <?php echo esc_html($dept['label']); ?>
                        </span>
                        <?php if (!empty($dept['nothing_this_week'])): ?>
                            <span style="background:#fef9c3;color:#713f12;border-radius:20px;padding:2px 10px;font-size:11px;font-weight:600;border:1px solid #fde68a;">— Nothing this week</span>
                        <?php endif; ?>
                    </div>
                    <?php if (empty($dept['notes'])): ?>
                        <div style="padding:11px 18px;color:#aaa;font-style:italic;font-size:13px;">No notes added.</div>
                    <?php else: ?>
                        <?php foreach ($dept['notes'] as $note): ?>
                        <div style="padding:10px 18px;border-bottom:1px solid #f5f5f5;display:flex;align-items:flex-start;gap:12px;">
                            <?php if ($dept_key !== 'agenda'): ?>
                            <div style="flex-shrink:0;padding-top:2px;font-size:16px;line-height:1;">
                                <?php echo !empty($note['selected']) ? '<span style="color:#00a32a;">✓</span>' : '<span style="color:#ddd;">○</span>'; ?>
                            </div>
                            <?php endif; ?>
                            <div style="flex:1;min-width:0;">
                                <div style="font-size:13.5px;line-height:1.5;color:<?php echo !empty($note['selected']) ? '#166534' : '#333'; ?>;font-weight:<?php echo !empty($note['selected']) ? '600' : 'normal'; ?>;">
                                    <?php echo esc_html($note['text']); ?>
                                </div>
                                <?php if ($dept_key !== 'agenda' && (!empty($note['addnote']) || !empty($note['notable']) || !empty($note['keydate']))): ?>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:5px;">
                                    <?php if (!empty($note['addnote'])): ?><span style="background:#f1f5f9;border-radius:3px;padding:2px 8px;font-size:12px;color:#555;"><?php echo esc_html($note['addnote']); ?></span><?php endif; ?>
                                    <?php if (!empty($note['notable'])): ?><span style="background:#f1f5f9;border-radius:3px;padding:2px 8px;font-size:12px;color:#555;">👤 <?php echo esc_html($note['notable']); ?></span><?php endif; ?>
                                    <?php if (!empty($note['keydate'])): ?><span style="background:#f1f5f9;border-radius:3px;padding:2px 8px;font-size:12px;color:#555;">📅 <?php echo esc_html($note['keydate']); ?></span><?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($note['author'])): ?>
                                    <div style="font-size:11px;color:#999;margin-top:3px;"><?php echo esc_html($note['author']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php

    // ── Archive index ────────────────────────────────────────────────────────
    } else {
        $current_url = get_permalink() ?: (home_url('/') . $_SERVER['REQUEST_URI']);
        $current_url = strtok($current_url, '?');
        ?>
        <div style="max-width:900px;margin:0 auto;font-family:inherit;">
            <h2 style="font-size:22px;font-weight:700;margin-bottom:6px;">Meeting Archive</h2>
            <p style="color:#666;margin-bottom:20px;">Full records of all archived manager meetings.</p>

            <?php if (empty($index)): ?>
                <div style="background:#f9f9f9;border:1px solid #e0e0e0;border-radius:8px;padding:40px;text-align:center;color:#888;">
                    No archived meetings yet.
                </div>
            <?php else: ?>
            <div style="border:1px solid #e0e0e0;border-radius:8px;overflow:hidden;">
                <?php foreach ($index as $i => $wk):
                    $has_snapshot  = (bool) ivy_notes_get_snapshot($wk);
                    $archived_raw  = get_option('ivy_notes_archived_date_' . md5($wk), '');
                    $archived_ts   = $archived_raw ? strtotime($archived_raw) : 0;
                    $meeting_url   = add_query_arg('meeting', $wk, $current_url);
                ?>
                <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 20px;background:<?php echo $i % 2 === 0 ? '#fff' : '#fafafa'; ?>;border-bottom:1px solid #f0f0f0;flex-wrap:wrap;gap:8px;">
                    <div>
                        <div style="font-size:14px;font-weight:600;color:#1d2327;"><?php echo esc_html(ivy_notes_week_label($wk)); ?></div>
                        <?php if ($archived_ts): ?>
                            <div style="font-size:12px;color:#888;margin-top:2px;">Archived <?php echo esc_html(date('M j, Y', $archived_ts)); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ($has_snapshot): ?>
                        <a href="<?php echo esc_url($meeting_url); ?>"
                           style="display:inline-block;background:#0073aa;color:#fff;padding:7px 16px;border-radius:5px;font-size:13px;font-weight:600;text-decoration:none;">
                            View Full Record →
                        </a>
                    <?php else: ?>
                        <span style="font-size:12px;color:#aaa;">No snapshot available</span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    return ob_get_clean();
});