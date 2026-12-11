<?php
/**
 * Template: Availability Grid
 * Version: 6.1.0 - Stability & Debug Mode
 */
if (!defined('ABSPATH')) exit;

global $wpdb;

// 1. DATA VALIDATION: If rooms aren't passed from frontend.php, fetch them manually to prevent crash
if (!isset($rooms) || empty($rooms)) {
    $table_rooms = $wpdb->prefix . 'mrb_rooms';
    $rooms = $wpdb->get_results("SELECT * FROM $table_rooms ORDER BY room_order ASC, name ASC", ARRAY_A);
}

// 2. SAFETY CHECK: If still empty, do not proceed to the loop
if (empty($rooms)) {
    echo '<div style="color:red; padding:20px; border:1px solid red;">CRITICAL ERROR: No rooms found in database.</div>';
    return;
}

$week_days = [];
$temp_day = clone $start_date;
?>

<div id="mrb-availability-view-container" class="mrb-calendar-grid mrb-availability-grid">
    <div class="mrb-grid-header">Time</div>
    
    <?php 
    // Header Row: Mon - Fri
    for ($i = 0; $i < 5; $i++) {
        $day = clone $temp_day;
        if ($i > 0) $day->modify("+$i days");
        $week_days[] = $day;
        echo '<div class="mrb-day-header">' . $day->format('D j') . '</div>';
    }

    /**
     * Time Rows: 8:00 AM to 7:00 PM (19.0)
     * Using 15-minute steps
     */
    for ($hour_val = 8; $hour_val < 19; $hour_val += 0.25): 
        $h = floor($hour_val);
        $m = ($hour_val - $h) * 60;
        $label = date('g:ia', mktime($h, $m));
    ?>
        <div class="mrb-time-slot"><?php echo $label; ?></div>
        
        <?php foreach ($week_days as $day): 
            $date_str = $day->format('Y-m-d');
            $booked_ids = [];
            
            // Collect IDs of rooms booked in THIS 15-min window
            if (isset($reservations_by_date[$date_str])) {
                foreach ($reservations_by_date[$date_str] as $res) {
                    $res_start = strtotime($res['start_time']);
                    $res_end = strtotime($res['end_time']);
                    $slot_time = strtotime("$date_str " . date('H:i', mktime($h, $m)));
                    
                    if ($slot_time >= $res_start && $slot_time < $res_end) {
                        $booked_ids[] = (int)$res['room_id'];
                    }
                }
            }
        ?>
            <div class="mrb-day-slot is-available" data-date="<?php echo $date_str; ?>" data-start-time="<?php echo $hour_val; ?>">
                <?php 
                $found_any = false;
                foreach ($rooms as $r): 
                    if (!in_array((int)$r['id'], $booked_ids)): 
                        $found_any = true;
                ?>
                    <div class="mrb-room-available mrb-room-<?php echo $r['id']; ?>" 
                         data-room-id="<?php echo $r['id']; ?>" 
                         data-room-name="<?php echo esc_attr(stripslashes($r['name'])); ?>"
                         title="Book <?php echo esc_attr(stripslashes($r['name'])); ?> at <?php echo $label; ?>">
                        <?php echo esc_html(stripslashes($r['name'])); ?>
                    </div>
                <?php 
                    endif;
                endforeach; 
                
                if (!$found_any) {
                    echo '<div class="mrb-full-booked-label" style="font-size:10px; color:#999; font-style:italic;">Full</div>';
                }
                ?>
            </div>
        <?php endforeach; ?>
    <?php endfor; ?>
</div>