<?php
/**
 * Template for displaying the Weekly Calendar Grid (Mon-Fri).
 * Extended to 7:00 PM availability.
 * ALSO handles All Meetings daily view when $view_mode === 'all_meetings'
 */

if (!defined('ABSPATH')) exit;

// ALL MEETINGS VIEW (Single Day, All Rooms)
if (isset($view_mode) && $view_mode === 'all_meetings') {
    $date_str = $start_date->format('Y-m-d');
    $holiday_name = $holidays[$date_str] ?? null;
    $is_holiday = $holiday_name !== null;
    
    // Filter out virtual rooms
    $physical_rooms = array_filter($all_rooms, function($room) {
        return empty($room['is_virtual']) || $room['is_virtual'] == 0;
    });
    ?>
    
    <div class="mrb-grid-header">Time</div>
    <?php foreach ($physical_rooms as $room): ?>
        <div class="mrb-grid-header <?php echo $is_holiday ? 'mrb-holiday-day' : ''; ?>">
            <?php echo esc_html(stripslashes($room['name'])); ?>
        </div>
    <?php endforeach; ?>
    
    <?php foreach ($time_slots as $hour): ?>
        <div class="mrb-time-slot">
            <?php echo date('g:i a', mktime($hour, 0)); ?>
        </div>
        
        <?php foreach ($physical_rooms as $room): 
            $slot_class = 'is-available';
            $slot_content = '';
            
            if ($is_holiday) {
                $slot_class = 'mrb-closed-slot';
                $slot_content = '<div class="mrb-holiday-text" style="color: #999; font-size: 0.75em; padding-top: 10px;">Office Closed</div>';
            } else {
                if (isset($reservations_by_date[$date_str])) {
                    foreach ($reservations_by_date[$date_str] as $res) {
                        if ((int)$res['room_id'] !== (int)$room['id']) continue;
                        
                        $start_ts = strtotime($res['start_time']);
                        $end_ts = strtotime($res['end_time']);
                        $res_hour = (int)date('H', $start_ts);
                        $res_min = (int)date('i', $start_ts);
                        
                        if ($res_hour === $hour) {
                            $duration_minutes = ($end_ts - $start_ts) / 60;
                            $offset_class = 'start-' . sprintf('%02d', floor($res_min / 15) * 15);
                            $pixel_height = $duration_minutes;
                            
                            $attendee_str = function_exists('mrb_get_attendees_string') ? mrb_get_attendees_string($res['id']) : 'No attendees assigned';

                            $slot_content .= sprintf(
                                '<div class="mrb-event %s-reservation %s" 
                                     data-reservation-id="%d" 
                                     data-room-id="%d"
                                     data-date="%s" 
                                     data-start-time="%s" 
                                     data-end-time="%s"
                                     data-meeting-name="%s"
                                     data-user-name="%s"
                                     data-recurrence="%s"
                                     data-attendees="%s"
                                     title="%s &#10;Attendees: %s"
                                     style="z-index: 100; position: absolute; width: 100%%; height: %dpx; overflow: hidden; pointer-events: none; left: 0; right: 0;">
                                     <div class="mrb-event-inner" style="padding: 2px 5px; font-size: 0.85em; font-weight: bold;">
                                         %s
                                     </div>
                                 </div>',
                                esc_attr($res['recurrence']), 
                                $offset_class,
                                intval($res['id']), 
                                intval($res['room_id']), 
                                $date_str,
                                ($res_hour + ($res_min/60)), 
                                ($res_hour + ($res_min/60) + ($duration_minutes/60)),
                                esc_attr($res['meeting_name']), 
                                esc_attr($res['wp_user_name']),
                                esc_attr($res['recurrence']), 
                                esc_attr($attendee_str),
                                esc_attr($res['meeting_name']),
                                esc_attr($attendee_str),
                                $pixel_height,
                                esc_html($res['meeting_name'])
                            );
                        }
                    }
                }
            }
        ?>
            <div class="mrb-day-slot <?php echo $slot_class; ?>" 
                 data-date="<?php echo $date_str; ?>" 
                 data-hour="<?php echo $hour; ?>"
                 data-room-id="<?php echo intval($room['id']); ?>"
                 data-room-name="<?php echo esc_attr(stripslashes($room['name'])); ?>"
                 style="position: relative; border-right: 1px solid #ddd; border-bottom: 1px solid #eee; height: 60px; box-sizing: border-box; pointer-events: none;">
                <?php echo $slot_content; ?>
            </div>
        <?php endforeach; ?>
    <?php endforeach; ?>
    
    <?php
    return; // Exit early, don't render weekly view
}

// STANDARD WEEKLY VIEW (Mon-Fri, Single Room)
$current_day = clone $start_date;
?>

<div class="mrb-grid-header">Time</div>

<?php 
for ($i = 0; $i < 5; $i++): 
    $date_to_check = $current_day->format('Y-m-d');
    $holiday_name = $holidays[$date_to_check] ?? null;
    $is_holiday = $holiday_name !== null;
    $header_class = $is_holiday ? 'mrb-holiday-day' : '';
?>
    <div class="mrb-grid-header <?php echo $header_class; ?>">
        <?php echo $current_day->format('D, M j'); ?>
        <?php if ($is_holiday): ?>
             <br><span class="mrb-closed-label" style="font-size: 0.8em; color: #d32f2f;"><?php echo esc_html($holiday_name); ?></span>
        <?php endif; ?>
    </div>
<?php
    $current_day->modify('+1 day');
endfor;

/**
 * Body: Loop through hours (8am to 6pm block)
 * The $time_slots array now contains 8 through 18.
 */
foreach ($time_slots as $hour):
?>
    <div class="mrb-time-slot">
        <?php echo date('g:i a', mktime($hour, 0)); ?>
    </div>

    <?php
    $current_day_inner = clone $start_date; 
    for ($j = 0; $j < 5; $j++):
        $date_to_check = $current_day_inner->format('Y-m-d');
        $slot_class = 'is-available';
        $slot_content = '';
        
        if (isset($holidays[$date_to_check])) {
             $slot_class = 'mrb-closed-slot';
             $slot_content = '<div class="mrb-holiday-text" style="color: #999; font-size: 0.75em; padding-top: 10px;">Office Closed</div>';
        } else {
            if (isset($reservations_by_date[$date_to_check])) {
                foreach ($reservations_by_date[$date_to_check] as $res) {
                    $start_ts = strtotime($res['start_time']);
                    $end_ts = strtotime($res['end_time']);
                    $res_hour = (int)date('H', $start_ts);
                    $res_min = (int)date('i', $start_ts);
                    
                    // If the reservation starts within this hour block
                    if ($res_hour === $hour) {
                        $duration_minutes = ($end_ts - $start_ts) / 60;
                        $offset_class = 'start-' . sprintf('%02d', floor($res_min / 15) * 15);
                        $pixel_height = $duration_minutes; // Assumes 1 minute = 1 pixel
                        
                        // Fetch the attendee string from the helper function
                        $attendee_str = function_exists('mrb_get_attendees_string') ? mrb_get_attendees_string($res['id']) : 'No attendees assigned';

                        $slot_content .= sprintf(
                            '<div class="mrb-event %s-reservation %s" 
                                 data-reservation-id="%d" 
                                 data-room-id="%d"
                                 data-date="%s" 
                                 data-start-time="%s" 
                                 data-end-time="%s"
                                 data-meeting-name="%s"
                                 data-user-name="%s"
                                 data-recurrence="%s"
                                 data-attendees="%s"
                                 title="%s &#10;Attendees: %s"
                                 style="z-index: 100; position: absolute; width: 100%%; height: %dpx; overflow: hidden; pointer-events: auto;">
                                 <div class="mrb-event-inner" style="padding: 2px 5px; font-size: 0.85em; font-weight: bold;">
                                     %s
                                 </div>
                             </div>',
                            esc_attr($res['recurrence']), 
                            $offset_class,
                            intval($res['id']), 
                            intval($res['room_id']), 
                            $date_to_check,
                            ($res_hour + ($res_min/60)), 
                            ($res_hour + ($res_min/60) + ($duration_minutes/60)),
                            esc_attr($res['meeting_name']), 
                            esc_attr($res['wp_user_name']),
                            esc_attr($res['recurrence']), 
                            esc_attr($attendee_str),
                            esc_attr($res['meeting_name']), // First %s in title
                            esc_attr($attendee_str),        // Second %s in title
                            $pixel_height,
                            esc_html($res['meeting_name'])
                        );
                    }
                }
            }
        }
    ?>
        <div class="mrb-day-slot <?php echo $slot_class; ?>" 
             data-date="<?php echo $date_to_check; ?>" 
             data-hour="<?php echo $hour; ?>"
             data-room-id="<?php echo intval($selected_room_id); ?>"
             data-room-name="<?php echo esc_attr($selected_room_name); ?>"
             style="position: relative; border-right: 1px solid #ddd; border-bottom: 1px solid #eee; height: 60px; box-sizing: border-box;">
            <?php echo $slot_content; ?>
        </div>
    <?php
    $current_day_inner->modify('+1 day');
    endfor;
endforeach; ?>