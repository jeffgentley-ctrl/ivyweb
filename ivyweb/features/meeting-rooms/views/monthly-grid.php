<?php
/**
 * Template for displaying the Monthly Calendar Grid with Attendee Hover.
 */
$day_of_week_labels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$first_day_of_month = clone $base_date;
$day_count = (int)$first_day_of_month->format('w');
$total_days_in_month = (int)$first_day_of_month->format('t');
$holidays = mrb_get_holidays(); 
?>

<?php foreach ($day_of_week_labels as $day_label): ?>
    <div class="mrb-day-header"><?php echo esc_html($day_label); ?></div>
<?php endforeach; ?>
    
<?php for ($i = 0; $i < $day_count; $i++): ?>
    <div class="mrb-day-slot mrb-empty-day"></div>
<?php endfor; ?>
    
<?php for ($day_num = 1; $day_num <= $total_days_in_month; $day_num++): 
    $current_day = clone $first_day_of_month;
    $current_day->setDate((int)$current_day->format('Y'), (int)$current_day->format('m'), $day_num);
    $date_to_check = $current_day->format('Y-m-d');
    $day_of_week = (int)$current_day->format('w');
    
    $has_reservations = isset($reservations_by_date[$date_to_check]);
    $holiday_name = $holidays[$date_to_check] ?? null;
    $is_holiday = $holiday_name !== null;
    $is_weekend = ($day_of_week === 0 || $day_of_week === 6);
    
    $slot_class = $is_holiday ? 'mrb-closed-slot' : ($is_weekend ? 'mrb-weekend-day' : 'is-available');
?>
    <div class="mrb-day-slot mrb-monthly-day <?php echo $slot_class; ?> <?php echo $has_reservations ? 'has-reservation' : ''; ?>"
         data-date="<?php echo esc_attr($date_to_check); ?>"
         data-hour="8"
         data-room-id="<?php echo intval($selected_room_id); ?>"
         data-room-name="<?php echo esc_attr($selected_room_name); ?>">
        
        <div class="mrb-day-number"><?php echo $day_num; ?></div>
        
        <div class="mrb-reservation-summary">
            <?php if ($is_holiday): ?>
                 <div class="mrb-holiday-text"><?php echo esc_html($holiday_name); ?></div>
            <?php elseif ($is_weekend): ?>
                 <div style="color: #999; font-size: 11px; margin-top: 5px;">Closed</div>
            <?php elseif ($has_reservations): ?>
                <?php foreach ($reservations_by_date[$date_to_check] as $reservation): 
                    $start_time_ts = strtotime($reservation['start_time']);
                    $end_time_ts = strtotime($reservation['end_time']);
                    
                    $display_time = date('g:i', $start_time_ts) . '-' . date('g:i', $end_time_ts);
                    $display_notes = !empty($reservation['meeting_name']) ? $reservation['meeting_name'] : 'No Notes'; 
                    $short_notes = (strlen($display_notes) > 12) ? substr($display_notes, 0, 10) . '...' : $display_notes;
                    
                    // FETCH ATTENDEES FOR HOVER
                    $attendees_list = mrb_get_attendees_string($reservation['id']);
                ?>
                    <div class="mrb-monthly-event <?php echo esc_attr($reservation['recurrence']); ?>-reservation" 
                          data-reservation-id="<?php echo esc_attr($reservation['id']); ?>"
                          data-user-name="<?php echo esc_attr($reservation['wp_user_name']); ?>" 
                          data-date="<?php echo esc_attr($date_to_check); ?>"           
                          data-start-time="<?php echo (int)date('H', $start_time_ts) + ((int)date('i', $start_time_ts)/60); ?>"    
                          data-end-time="<?php echo (int)date('H', $end_time_ts) + ((int)date('i', $end_time_ts)/60); ?>"        
                          data-meeting-name="<?php echo esc_attr($reservation['meeting_name']); ?>"    
                          data-recurrence="<?php echo esc_attr($reservation['recurrence']); ?>" 
                          data-attendees="<?php echo esc_attr($attendees_list); ?>"
                          style="cursor:pointer; margin-bottom: 2px;">
                        <?php echo esc_html($display_time) . ' ' . esc_html($short_notes); ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endfor; ?>

<?php 
$days_to_fill = 7 - (( (int)$first_day_of_month->format('w') + $total_days_in_month ) % 7);
if ($days_to_fill < 7) {
    for ($i = 0; $i < $days_to_fill; $i++): ?>
        <div class="mrb-day-slot mrb-empty-day"></div>
    <?php endfor;
}
?>