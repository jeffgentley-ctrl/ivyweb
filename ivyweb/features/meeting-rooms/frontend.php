<?php
/**
 * Frontend Logic for Ivy Meeting Rooms - Version 7.2.1
 * FIXED: Proper SQL prepared statements with placeholders
 */

if (!defined('ABSPATH')) exit;

/**
 * 1. HELPER: FETCH HOLIDAYS
 */
function mrb_get_holidays() {
    global $wpdb;
    $table_hol = $wpdb->prefix . 'mrb_holidays';
    $raw = $wpdb->get_results("SELECT holiday_date, holiday_name FROM $table_hol", ARRAY_A);
    $map = [];
    if($raw){
        foreach ($raw as $h) { $map[$h['holiday_date']] = esc_html($h['holiday_name']); }
    }
    return $map; 
}

/**
 * 2. MAIN CALENDAR SHORTCODE: [mrb_calendar]
 */
function mrb_display_calendar($atts) {
    global $wpdb;
    $table_rooms = $wpdb->prefix . 'mrb_rooms';
    $table_res = $wpdb->prefix . 'mrb_reservations';
    
    $view_mode = $_GET['mrb_view'] ?? 'weekly';
    if (!in_array($view_mode, ['weekly', 'monthly', 'availability', 'all_meetings'])) $view_mode = 'weekly';

    $current_uid = get_current_user_id();
    $all_rooms_raw = $wpdb->get_results("SELECT * FROM $table_rooms ORDER BY room_order ASC, name ASC", ARRAY_A);
    // Filter: show shared rooms (owner_id=0) + this user's personal room only
    $rooms = array_filter($all_rooms_raw, function($r) use ($current_uid) {
        if ( empty($r['is_personal']) ) return true; // shared room — always show
        return intval($r['owner_id']) === $current_uid; // personal — only owner sees it
    });
    $rooms = array_values($rooms);
    $all_rooms = $rooms;
    $selected_room_id = 0;
    if ($view_mode !== 'availability' && $view_mode !== 'all_meetings') {
        $selected_room_id = isset($_GET['mrb_room']) ? intval($_GET['mrb_room']) : ($rooms[0]['id'] ?? 0);
    }
    
    if (isset($_GET['mrb_month']) && $view_mode === 'monthly') {
        $current_date_str = $_GET['mrb_month'];
    } elseif (isset($_GET['mrb_day']) && $view_mode === 'all_meetings') {
        $current_date_str = $_GET['mrb_day'];
    } elseif (isset($_GET['mrb_week'])) {
        $current_date_str = $_GET['mrb_week'];
    } else {
        $current_date_str = date('Y-m-d');
    }

    $current_page_url = home_url(add_query_arg(null, null));

    try { $base_date = new DateTime($current_date_str); } catch (Exception $e) { $base_date = new DateTime(); }

    if ($view_mode === 'monthly') { 
        $base_date->modify('first day of this month');
        $start_date = clone $base_date;
        $end_date = (clone $start_date)->modify('last day of this month')->setTime(23, 59, 59);
        $prev_link_param = 'mrb_month=' . (clone $base_date)->modify('-1 month')->format('Y-m-d');
        $next_link_param = 'mrb_month=' . (clone $base_date)->modify('+1 month')->format('Y-m-d');
    } elseif ($view_mode === 'all_meetings') {
        $start_date = clone $base_date;
        $start_date->setTime(0, 0, 0);
        $end_date = clone $base_date;
        $end_date->setTime(23, 59, 59);
        $prev_link_param = 'mrb_day=' . (clone $base_date)->modify('-1 day')->format('Y-m-d');
        $next_link_param = 'mrb_day=' . (clone $base_date)->modify('+1 day')->format('Y-m-d');
    } else {
        $base_date->modify('monday this week');
        $start_date = clone $base_date;
        $end_date = (clone $start_date)->modify('+4 days')->setTime(23, 59, 59); 
        $prev_link_param = 'mrb_week=' . (clone $base_date)->modify('-1 week')->format('Y-m-d');
        $next_link_param = 'mrb_week=' . (clone $base_date)->modify('+1 week')->format('Y-m-d');
    }

    $query = "SELECT r.*, rm.name AS room_name FROM $table_res AS r LEFT JOIN $table_rooms AS rm ON r.room_id = rm.id WHERE 1=1";
    if ($view_mode !== 'availability' && $view_mode !== 'all_meetings' && $selected_room_id > 0) {
        $query .= $wpdb->prepare(" AND (r.room_id = %d OR r.virtual_room_id = %d)", $selected_room_id, $selected_room_id);
    }
    $query .= $wpdb->prepare(" AND r.start_time BETWEEN %s AND %s ORDER BY r.start_time ASC", $start_date->format('Y-m-d H:i:s'), $end_date->format('Y-m-d H:i:s'));

    $reservations = $wpdb->get_results($query, ARRAY_A);
    $reservations_by_date = [];
    if ($reservations) {
        foreach ($reservations as $res) {
            $date = date('Y-m-d', strtotime($res['start_time']));
            $reservations_by_date[$date][] = $res;
        }
    }
    
    $time_slots = range(8, 18); 
    $holidays = mrb_get_holidays();

    ob_start();
    $tpl = IVYWEB_PATH . 'features/meeting-rooms/views/';
    include $tpl . 'calendar-layout.php';
    include $tpl . 'booking-modal.php';
    include $tpl . 'edit-modal.php';
    return ob_get_clean();
}

/**
 * 3. DASHBOARD SHORTCODE: [mrb_dashboard] (UNIFIED CHRONOLOGICAL)
 * FIXED: Proper SQL prepared statements for role filtering
 */
function mrb_display_user_dashboard() {
    if (!is_user_logged_in()) return '';
    $user = wp_get_current_user();
    $uid = $user->ID;
    $uname = $user->display_name;
    $uroles = ivy_user_meeting_tokens($user) ?: ['__none__']; // roles + departments + departments they manage

    global $wpdb;
    $table_res = $wpdb->prefix . 'mrb_reservations';
    $table_rooms = $wpdb->prefix . 'mrb_rooms';
    $table_att = $wpdb->prefix . 'mrb_attendees';
    
    $show_open_pref = get_user_meta($uid, 'mrb_show_open_meetings', true);
    if ($show_open_pref === '') { $show_open_pref = '1'; } 
    $is_checked = ($show_open_pref === '1') ? 'checked' : '';
    $box_display = ($show_open_pref === '1') ? 'block' : 'none';

    $day_offset = (isset($_GET['dash_offset']) && is_numeric($_GET['dash_offset'])) ? intval($_GET['dash_offset']) : 0;
    $target_date = date('Y-m-d', strtotime("+$day_offset days", current_time('timestamp')));
    $today_start = $target_date . ' 00:00:00';
    $today_end   = $target_date . ' 23:59:59';

    // FIXED: Build proper prepared statement with placeholders
    $role_placeholders = implode(',', array_fill(0, count($uroles), '%s'));
    
    $sql_meetings = "SELECT DISTINCT r.*, rm.name as room_name, rm.is_virtual as room_is_virtual, rm.meeting_url as room_meeting_url, 'meeting' as item_type 
            FROM $table_res r 
            LEFT JOIN $table_rooms rm ON r.room_id = rm.id 
            LEFT JOIN $table_att att ON r.id = att.reservation_id
            WHERE (r.wp_user_name = %s OR att.user_id = %d OR att.role_slug IN ($role_placeholders))
            AND r.start_time BETWEEN %s AND %s";
    
    // Merge all parameters in the correct order
    $params = array_merge([$uname, $uid], $uroles, [$today_start, $today_end]);
    $meetings = $wpdb->get_results($wpdb->prepare($sql_meetings, $params));

    // 2. Fetch Ivy Events (Filtered by Multi-Select Users/Roles)
    $events_query = new WP_Query([
        'post_type' => 'ivy_event',
        'posts_per_page' => -1,
        'meta_query' => [['key' => '_event_date', 'value' => $target_date, 'compare' => '=' ]]
    ]);

    $schedule = [];
    foreach ($meetings as $m) { $schedule[] = $m; }
    
    if ($events_query->have_posts()) {
        foreach ($events_query->posts as $p) {
            $e_roles = get_post_meta($p->ID, '_event_role_selector', true);
            $e_users = get_post_meta($p->ID, '_event_user_selector', true);
            $show_to_user = false;

            if (empty($e_roles) && empty($e_users)) { $show_to_user = true; } 
            elseif (!empty($e_roles) && is_array($e_roles) && array_intersect($uroles, $e_roles)) { $show_to_user = true; }
            elseif (!empty($e_users) && is_array($e_users) && in_array($uid, $e_users)) { $show_to_user = true; }

            if ($show_to_user) {
                $categories = get_the_terms($p->ID, 'ivy_event_cat');
                $display_cat = ($categories && !is_wp_error($categories)) ? $categories[0]->name : 'Event';
                $schedule[] = (object) [
                    'start_time'      => $target_date . ' ' . (get_post_meta($p->ID, '_event_time', true) ?: '00:00:00'),
                    'meeting_name'    => $p->post_title,
                    'room_name'       => $display_cat,
                    'agenda'          => get_post_meta($p->ID, '_event_details_text', true),
                    'item_type'       => 'event',
                    'room_is_virtual' => 0,
                    'room_meeting_url'=> '',
                ];
            }
        }
    }

    // 3. Chronological Sort
    usort($schedule, function($a, $b) { return strtotime($a->start_time) - strtotime($b->start_time); });

    // 4. Fetch Open Meetings
    $open_sql = "SELECT r.*, rm.name as room_name, rm.is_virtual as room_is_virtual, rm.meeting_url as room_meeting_url FROM $table_res r 
                 LEFT JOIN $table_rooms rm ON r.room_id = rm.id 
                 WHERE r.is_open = 1 AND r.start_time BETWEEN %s AND %s ORDER BY r.start_time ASC";
    $open_bookings = $wpdb->get_results($wpdb->prepare($open_sql, $today_start, $today_end));

    ob_start();
        ?>
        <style>
            /* Navigation Button Styling */
            .mrb-nav-btn, .mrb-today-link {
                background: #f1f5f9;
                color: #475569;
                padding: 6px 12px;
                border-radius: 20px;
                text-decoration: none;
                font-size: 13px;
                font-weight: 600;
                border: 1px solid #e2e8f0;
                transition: all 0.2s ease;
                display: inline-block;
            }
            .mrb-nav-btn:hover, .mrb-today-link:hover {
                background: #e2e8f0;
                color: #1e293b;
                border-color: #cbd5e1;
            }
            /* Highlight Today */
            .mrb-today-link {
                background: #0073aa;
                color: #ffffff;
                border-color: #006799;
            }
            .mrb-today-link:hover {
                background: #006799;
                color: #ffffff;
            }
            /* Agenda hover display */
            .mrb-booking-item {
                position: relative;
            }
            .mrb-dash-agenda {
                display: none;
                position: absolute;
                left: 0;
                right: 0;
                z-index: 1000;
                font-size: 0.85rem;
                color: #555;
                background: #fdfdfd;
                padding: 8px;
                border-left: 3px solid #d63638;
                margin-top: 10px;
                border-radius: 0 4px 4px 0;
                box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            }
            .mrb-booking-item:hover .mrb-dash-agenda {
                display: block;
            }
        </style>
        <div class="ivy-dash-card card-mrb">
            <div class="ivy-section-title">My Schedule</div>
            <div class="dash-card-content">
                <div style="text-align: center; margin-bottom: 15px;">
                    <div style="font-weight: bold; font-size: 1rem; margin-bottom: 10px; color: #1e293b;">
                        <?php echo date('F j, Y', strtotime($target_date)); ?>
                    </div>
                    <div style="display: flex; justify-content: center; align-items: center; gap: 10px;">
                        <a href="?dash_offset=<?php echo $day_offset - 1; ?>" 
                           class="mrb-nav-btn" 
                           style="<?php echo ($day_offset <= 0) ? 'visibility:hidden;' : ''; ?>">
                           &larr; Prev
                        </a>
                        
                        <a href="<?php echo strtok($_SERVER["REQUEST_URI"], '?'); ?>" 
                           class="mrb-today-link">
                           Today
                        </a>
                        
                        <a href="?dash_offset=<?php echo $day_offset + 1; ?>" 
                           class="mrb-nav-btn" 
                           style="<?php echo ($day_offset >= 5) ? 'visibility:hidden;' : ''; ?>">
                           Next &rarr;
                        </a>
                    </div>
                </div>

            <?php if (!empty($schedule)) : foreach ($schedule as $item) :
                    $is_virtual  = !empty($item->room_is_virtual);
                    $is_event    = ($item->item_type ?? '') === 'event';
                    $accent      = $is_event ? '#2271b1' : ($is_virtual ? '#0e8a6a' : '#d63638');
                    $join_url    = $is_virtual ? ($item->room_meeting_url ?? '') : '';
                ?>
                <div class="mrb-booking-item" style="padding: 15px 0; border-bottom: 1px solid #eee; border-left: 3px solid <?php echo esc_attr($accent); ?>; padding-left: 10px;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                        <div style="font-weight: bold; color: #333;"><?php echo date('g:i a', strtotime($item->start_time)); ?></div>
                        <span style="font-size:10px;font-weight:700;letter-spacing:.3px;text-transform:uppercase;color:<?php echo esc_attr($accent); ?>;"><?php echo $is_event ? 'Event' : ($is_virtual ? 'Virtual' : 'In-Person'); ?></span>
                    </div>
                    <div style="color: <?php echo esc_attr($accent); ?>; font-weight: 700; font-size: 1.25rem; line-height: 1.2; margin-top:2px;"><?php echo esc_html($item->meeting_name); ?></div>
                    <div style="display:flex;align-items:center;gap:6px;color: #666; font-size: 1rem; margin-top: 5px;">
                        <span class="dashicons <?php echo $is_virtual ? 'dashicons-video-alt2' : 'dashicons-location'; ?>" style="font-size:16px;width:16px;height:16px;"></span>
                        <span><?php echo esc_html(stripslashes($item->room_name)); ?></span>
                    </div>
                    <?php if ($join_url) : ?>
                        <a href="<?php echo esc_url($join_url); ?>" target="_blank" style="display:inline-block;margin-top:8px;background:#0e8a6a;color:#fff;font-size:12px;font-weight:700;padding:6px 14px;border-radius:20px;text-decoration:none;">Join Meeting &rarr;</a>
                    <?php endif; ?>
                    <?php if (!empty($item->agenda)) : ?>
                        <div class="mrb-dash-agenda">
                            <strong>Agenda:</strong><br><?php echo nl2br(esc_html($item->agenda)); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; else : ?>
                <p style="color: #888; font-style: italic; text-align: center; padding: 30px 0;">No meetings or events scheduled.</p>
            <?php endif; ?>

            <div style="text-align: center; margin-top: 25px;">
                <div style="margin-bottom: 12px; display: flex; justify-content: center; align-items: center;">
                    <span style="font-size: 13px; font-weight: bold; color: #555;">Open Meetings<?php if (!empty($open_bookings)) : ?> <span style="display:inline-block;background:#d63638;color:#fff;font-size:11px;font-weight:700;border-radius:10px;padding:1px 7px;vertical-align:1px;"><?php echo count($open_bookings); ?></span><?php endif; ?>&nbsp;</span>
                    <label class="mrb-switch">
                        <input type="checkbox" onchange="mrb_toggle_persistence(this)" <?php echo $is_checked; ?>>
                        <span class="mrb-slider"></span>
                    </label>
                </div>
                <div id="mrb-open-meetings" style="display:<?php echo $box_display; ?>;">
                    <?php if (!empty($open_bookings)) : foreach ($open_bookings as $ob) :
                            $ob_virtual = !empty($ob->room_is_virtual);
                            $ob_accent  = $ob_virtual ? '#0e8a6a' : '#d63638';
                            $ob_join    = $ob_virtual ? ($ob->room_meeting_url ?? '') : '';
                        ?>
                        <div class="mrb-booking-item" style="padding: 15px 0; border-bottom: 1px solid #eee; text-align: left; border-left: 3px solid <?php echo esc_attr($ob_accent); ?>; padding-left: 10px;">
                            <div style="font-weight: bold; color: #333; margin-bottom: 4px;"><?php echo date('g:i a', strtotime($ob->start_time)); ?></div>
                            <div style="color: <?php echo esc_attr($ob_accent); ?>; font-weight: 700; font-size: 1.25rem; line-height: 1.2;"><?php echo esc_html(stripslashes($ob->meeting_name)); ?></div>
                            <div style="display:flex;align-items:center;gap:6px;color: #666; font-size: 1rem; margin-top: 5px;">
                                <span class="dashicons <?php echo $ob_virtual ? 'dashicons-video-alt2' : 'dashicons-location'; ?>" style="font-size:16px;width:16px;height:16px;"></span>
                                <span><?php echo esc_html(stripslashes($ob->room_name)); ?></span>
                            </div>
                            <?php if ($ob_join) : ?>
                                <a href="<?php echo esc_url($ob_join); ?>" target="_blank" style="display:inline-block;margin-top:8px;background:#0e8a6a;color:#fff;font-size:12px;font-weight:700;padding:6px 14px;border-radius:20px;text-decoration:none;">Join Meeting &rarr;</a>
                            <?php endif; ?>
                            <?php if (!empty($ob->agenda)) : ?>
                                <div class="mrb-dash-agenda">
                                    <strong>Agenda:</strong><br><?php echo nl2br(esc_html($ob->agenda)); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; else : ?>
                        <p style="color: #888; font-style: italic; text-align: center; padding: 30px 0;">No open meetings today.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div style="text-align: center; margin-top: 25px;">
                <a href="<?php echo home_url('/index.php/tools/meeting-room-reservations/'); ?>" target="_blank" class="ivy-main-btn" style="display: inline-block; width: 100%; text-decoration: none; background: #0073aa; color: #fff; padding: 12px; border-radius: 4px; font-weight: bold;">Book a Meeting</a>
            </div>
        </div>
    </div>
    <script>
    function mrb_toggle_persistence(checkbox) {
        const isVisible = checkbox.checked;
        jQuery('#mrb-open-meetings').slideToggle();
        jQuery.post(mrb_ajax.ajax_url, { action: 'mrb_save_toggle_pref', nonce: mrb_ajax.nonce, show_open: isVisible ? 1 : 0 });
    }
    </script>
    <?php
    return ob_get_clean();
}
