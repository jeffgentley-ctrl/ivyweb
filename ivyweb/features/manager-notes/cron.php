<?php
/**
 * Manager Notes — Cron Jobs
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_action('imn_tuesday_reminder', function() {
    $now = current_time('timestamp');
    if ((int) date('N', $now) !== 2) return; // Safety check: Tuesdays only

    $week_key   = ivy_notes_current_week_key();
    $grouped    = ivy_notes_get_week_notes($week_key);
    $ntw        = ivy_notes_get_ntw($week_key);
    $date_label = ivy_notes_week_label($week_key);
    $sheet_url  = get_permalink(get_option('imn_sheet_page_id', 0)) ?: home_url('/');

    foreach (get_users(['role__in' => ['manager', 'marketing', 'leadership_notes']]) as $user) {
        $has_notes = false;
        foreach ($grouped as $dept_notes) {
            foreach ($dept_notes as $note) {
                if (get_post_meta($note->ID, '_note_author', true) === $user->display_name) {
                    $has_notes = true; break 2;
                }
            }
        }
        if (!$has_notes && empty($ntw)) {
            wp_mail(
                $user->user_email,
                'Reminder: Manager Notes Due by 1:00 PM Today',
                "Hi {$user->display_name},\n\nThis is a friendly reminder that manager meeting notes for {$date_label} are due by 1:00 PM today.\n\nIf you have no updates, please check \"Nothing this week\" for your department.\n\nSubmit notes here:\n{$sheet_url}\n\nThanks!"
            );
        }
    }
});

// Wednesday 7am — auto-publish checked notes to Leadership Notes
add_action('imn_wednesday_publish', function() {
    $now = current_time('timestamp');
    if ((int) date('N', $now) !== 3) return; // Safety check: Wednesdays only

    // Publish the most recent Tuesday's week
    $prev_tuesday = strtotime('last tuesday', $now);
    $week_key     = date('Y-m-d', strtotime('last monday', $prev_tuesday));

    // Only publish if not already archived
    if (ivy_notes_is_archived($week_key)) return;

    ivy_notes_publish_to_leadership($week_key, true, false); // force=true, redirect=false (cron)
});

// Wednesday 7:05am — auto-archive (runs after publish)
add_action('imn_wednesday_archive', function() {
    $now = current_time('timestamp');
    if ((int) date('N', $now) !== 3) return; // Safety check: Wednesdays only

    $prev_tuesday = strtotime('last tuesday', $now);
    $week_key     = date('Y-m-d', strtotime('last monday', $prev_tuesday));

    // Only archive if not already archived
    if (ivy_notes_is_archived($week_key)) return;

    ivy_notes_take_snapshot($week_key);
    update_option('ivy_notes_archived_' . md5($week_key), true);
    update_option('ivy_notes_archived_date_' . md5($week_key), current_time('mysql'));
});
