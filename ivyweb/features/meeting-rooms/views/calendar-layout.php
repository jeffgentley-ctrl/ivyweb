<?php
/**
 * Template for displaying the Meeting Rooms Booking calendar.
 */

/**
 * Builds the URL for Next/Previous/Today navigation.
 * Ensures the room ID remains 0 for Availability view and persists the selected room for others.
 */
$build_nav_url = function($params) use ($current_page_url, $selected_room_id, $view_mode) {
    // Determine which room to persist based on the view
    $room_id_param = ($view_mode === 'availability') ? 0 : $selected_room_id;
    
    // Start with current view and room
    $args = [
        'mrb_room' => $room_id_param, 
        'mrb_view' => $view_mode
    ];
    
    // Parse the incoming navigation parameters (like mrb_week=YYYY-MM-DD)
    parse_str($params, $date_args);
    
    // Merge them, ensuring the new date overrides any old date in the URL
    $args = array_merge($args, $date_args);
    
    return esc_url(add_query_arg($args, $current_page_url));
};

/**
 * Builds the URL for switching between Week, Month, Availability, and All Meetings views.
 * Fix: When switching AWAY from availability or all_meetings, it resets room 0 to the first available room.
 */
$build_view_url = function($new_view) use ($current_page_url, $selected_room_id, $rooms) {
    $current_date_param = ($new_view === 'monthly') ? 'mrb_month' : (($new_view === 'all_meetings') ? 'mrb_day' : 'mrb_week'); 
    
    $room_id_param = $selected_room_id;
    
    if ($new_view === 'availability' || $new_view === 'all_meetings') {
        $room_id_param = 0;
    } elseif ($selected_room_id == 0) {
        // If coming from Availability or All Meetings (room 0), default back to the first room in the list
        $room_id_param = !empty($rooms) ? $rooms[0]['id'] : 0;
    }

    $args = [
        'mrb_room' => $room_id_param, 
        'mrb_view' => $new_view, 
        $current_date_param => date('Y-m-d')
    ];
    return esc_url(add_query_arg($args, $current_page_url));
};
?>

<style>
.mrb-etiquette-banner {
    background: #fffbeb;
    border: 1px solid #fcd34d;
    border-radius: 6px;
    margin-bottom: 12px;
    font-size: 13px;
}
.mrb-etiquette-toggle {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    cursor: pointer;
    user-select: none;
    font-weight: 600;
    color: #92400e;
}
.mrb-etiquette-toggle:hover { background: #fef3c7; border-radius: 6px; }
.mrb-etiquette-toggle .mrb-etiq-arrow {
    font-size: 10px;
    transition: transform 0.2s ease;
    display: inline-block;
}
.mrb-etiquette-banner.open .mrb-etiq-arrow { transform: rotate(90deg); }
.mrb-etiquette-body {
    display: none;
    padding: 0 14px 12px 14px;
    color: #78350f;
    line-height: 1.6;
    border-top: 1px solid #fde68a;
}
.mrb-etiquette-body ol {
    margin: 8px 0 8px 18px;
    padding: 0;
}
.mrb-etiquette-body li { margin-bottom: 6px; }
.mrb-etiquette-body p { margin: 8px 0 0; font-style: italic; }
</style>

<div class="mrb-etiquette-banner" id="mrb-etiquette-banner">
    <div class="mrb-etiquette-toggle" onclick="mrbToggleEtiquette()">
        <span class="mrb-etiq-arrow">&#9654;</span>
        <span>📋 Meeting Room Reservation Etiquette</span>
    </div>
    <div class="mrb-etiquette-body" id="mrb-etiquette-body">
        <p style="margin-top:10px; margin-bottom:4px; font-style:normal;">To help maintain the efficiency of our meetings and use of the various meeting rooms we enjoy, please keep these points in mind:</p>
        <ol>
            <li>When booking a room, please try to consider the space you need and book according to size, if possible.</li>
            <li>Please be certain that you consider how much time you actually need for your meeting. Running past your scheduled time may impact a group scheduled immediately following. If they need to set up equipment, it could delay everyone involved and/or prevent them from keeping an appointment with an outside party.</li>
            <li>If you schedule a meeting or have recurring meetings set, and need to cancel with participants, please also remove that/those meetings from the schedule so someone else may make use of the space. (An individual meeting can be canceled within a recurring meeting set.)</li>
            <li>If you have not booked a meeting room ahead of time but find one available, please check the schedule so you know whether/when the next scheduled meeting is due to occur, and add yours to the schedule.</li>
            <li>You should expect a knock on the door if someone is waiting to begin their meeting and you are still occupying the space in their reserved time slot.</li>
        </ol>
        <p>Thank you for your courtesy and cooperation!</p>
    </div>
</div>
<script>
function mrbToggleEtiquette() {
    var banner = document.getElementById('mrb-etiquette-banner');
    var body   = document.getElementById('mrb-etiquette-body');
    var isOpen = banner.classList.toggle('open');
    body.style.display = isOpen ? 'block' : 'none';
}
</script>

<div class="mrb-calendar-container">
    <div class="mrb-compact-header">
        
        <div class="mrb-header-left">
            <?php if ($view_mode !== 'availability' && $view_mode !== 'all_meetings'): ?>
                <div class="mrb-room-selector-container">
                    <label for="mrb-room-selector">Select a Room:</label>
                    <select id="mrb-room-selector" name="mrb_room_selector">
                        <?php foreach ($rooms as $room): ?>
                            <option value="<?php echo intval($room['id']); ?>" <?php selected($selected_room_id, $room['id']); ?>>
                                <?php echo esc_html(stripslashes($room['name'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php elseif ($view_mode === 'all_meetings'): ?>
                 <div class="mrb-room-selector-container">
                    <p style="font-weight: bold; margin: 0; padding: 8px 0;">All Meetings - All Rooms</p>
                </div>
            <?php else: ?>
                 <div class="mrb-room-selector-container">
                    <p style="font-weight: bold; margin: 0; padding: 8px 0;">Master Availability View: <?php echo count($all_rooms); ?> Rooms</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="mrb-header-center">
            <h2 class="mrb-month-year">
                <?php 
                if ($view_mode === 'monthly') {
                    echo $base_date->format('F Y');
                } elseif ($view_mode === 'all_meetings') {
                    echo $base_date->format('l, F j, Y');
                } else {
                    echo $start_date->format('M j') . ' - ' . date('M j, Y', strtotime($end_date->format('Y-m-d H:i:s')));
                }
                ?>
            </h2>
            <div class="mrb-navigation">
                <a href="<?php echo $build_nav_url($prev_link_param); ?>">&laquo; Previous <?php echo $view_mode === 'monthly' ? 'Month' : ($view_mode === 'all_meetings' ? 'Day' : 'Week'); ?></a>
                <a href="<?php echo $build_nav_url(($view_mode === 'monthly' ? 'mrb_month' : ($view_mode === 'all_meetings' ? 'mrb_day' : 'mrb_week')) . '=' . date('Y-m-d')); ?>">Today</a>
                <a href="<?php echo $build_nav_url($next_link_param); ?>">Next <?php echo $view_mode === 'monthly' ? 'Month' : ($view_mode === 'all_meetings' ? 'Day' : 'Week'); ?> &raquo;</a>
            </div>
        </div>

        <div class="mrb-header-right">
            <div class="mrb-view-toggle">
                <a href="<?php echo $build_view_url('weekly'); ?>" class="mrb-view-button <?php echo $view_mode === 'weekly' ? 'active' : ''; ?>">Week</a>
                <a href="<?php echo $build_view_url('monthly'); ?>" class="mrb-view-button <?php echo $view_mode === 'monthly' ? 'active' : ''; ?>">Month</a>
                <a href="<?php echo $build_view_url('availability'); ?>" class="mrb-view-button <?php echo $view_mode === 'availability' ? 'active' : ''; ?>">Availability</a>
                <a href="<?php echo $build_view_url('all_meetings'); ?>" class="mrb-view-button <?php echo $view_mode === 'all_meetings' ? 'active' : ''; ?>">All Meetings</a>
            </div>
            
            <div class="mrb-legend">
                <div class="mrb-legend-item non-recurring-reservation">Non-recurring</div>
                <div class="mrb-legend-item weekly-reservation">Weekly</div>
                <div class="mrb-legend-item biweekly-reservation">Biweekly</div>
                <div class="mrb-legend-item monthly-reservation">Monthly</div>
            </div>
        </div>
    </div>
    
    <?php 
    // For all_meetings view, count only physical rooms
    $room_count = ($view_mode === 'all_meetings') ? count(array_filter($all_rooms, function($r) { return empty($r['is_virtual']) || $r['is_virtual'] == 0; })) : count($all_rooms);
    ?>
    <div class="mrb-calendar-grid <?php echo ($view_mode === 'monthly') ? 'mrb-monthly-grid' : (($view_mode === 'all_meetings') ? 'mrb-all-meetings-grid' : 'mrb-weekly-grid'); ?>" <?php if ($view_mode === 'all_meetings') echo 'style="grid-template-columns: 100px repeat(' . $room_count . ', 1fr);"'; ?>>
    <?php 
    $inner_template_path = plugin_dir_path(__FILE__); // Templates are in the same folder
    if ($view_mode === 'weekly' || $view_mode === 'all_meetings') {
        require $inner_template_path . 'weekly-grid.php';
    } elseif ($view_mode === 'monthly') {
        require $inner_template_path . 'monthly-grid.php';
    } else {
        require $inner_template_path . 'availability-grid.php';
    }
    ?>
    </div>
</div>