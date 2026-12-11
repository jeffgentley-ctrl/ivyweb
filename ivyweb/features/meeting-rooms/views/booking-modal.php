<?php
/**
 * Template for creating new reservations.
 * Version: 6.5.4 - Restored all features and styling with correct IDs.
 */
if (!defined('ABSPATH')) exit;

global $wpdb;
$attendees_enabled = get_option('mrb_enable_attendees', '1') === '1';
$virtual_rooms = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}mrb_rooms WHERE is_virtual = 1 ORDER BY name ASC");
?>

<style>
    /* Maintained high contrast styling */
    #mrb-booking-modal .mrb-modal-content {
        background-color: #ffffff !important;
        color: #333333 !important;
        position: relative;
        padding: 25px !important;
    }

    #mrb-booking-modal .mrb-modal-close-button {
        position: absolute !important;
        top: 10px !important;
        right: 15px !important;
        font-size: 28px !important;
        font-weight: bold !important;
        color: #333333 !important;
        cursor: pointer !important;
        line-height: 1 !important;
        z-index: 10001;
    }

    #mrb-booking-modal h3, #mrb-booking-modal label, #mrb-booking-modal strong {
        color: #333333 !important;
    }

    #mrb-booking-modal input[type="text"], 
    #mrb-booking-modal select, 
    #mrb-booking-modal textarea {
        background-color: #ffffff !important;
        color: #333333 !important;
        border: 1px solid #ccc !important;
    }
</style>

<div id="mrb-booking-modal" class="mrb-modal-overlay">
    <div class="mrb-modal-content" style="max-width: 800px !important; width: 95%; max-height: 90vh; overflow-y: auto;">
        <span class="mrb-modal-close-button" title="Close Window">&times;</span>
        
        <h3 style="border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px;">Book Meeting Room</h3>
        
        <form id="mrb-booking-form" method="post" style="display: flex; gap: 20px; flex-wrap: nowrap; align-items: flex-start;">
            <input type="hidden" name="action" value="mrb_submit_booking">
            <input type="hidden" name="room_id" id="mrb-form-room-id">
            <input type="hidden" name="booking_date" id="mrb-form-date">

            <!-- LEFT COLUMN -->
            <div class="mrb-form-column" style="flex: 1; min-width: 0;">
                <div style="background: #f1f1f1; padding: 10px; border-radius: 4px; font-size: 13px; border: 1px solid #ccc; margin-bottom: 15px;">
                    <strong>Room:</strong> <span id="mrb-display-room-name"></span><br>
                    <strong>Date:</strong> <span id="mrb-display-date"></span>
                </div>

                <div class="mrb-form-group">
                    <label>Meeting Title:</label>
                    <input type="text" name="meeting_name" required>
                </div>

                <div style="display: flex; gap: 10px; margin-bottom: 10px;">
                    <div class="mrb-form-group" style="flex: 1;">
                        <label>Start:</label>
                        <select name="start_time" id="mrb-form-start-time-select" required>
                            <?php for ($i = 8; $i <= 18; $i++): ?>
                                <?php foreach ([0, 15, 30, 45] as $min): ?>
                                <option value="<?php echo $i + $min / 60; ?>"><?php echo date('g:i a', mktime($i, $min)); ?></option>
                                <?php endforeach; ?>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="mrb-form-group" style="flex: 1;">
                        <label>End:</label>
                        <select name="end_time" id="mrb-form-end-time-select" required></select>
                    </div>
                </div>

                <div class="mrb-form-group">
                    <label>Recurrence:</label>
                    <select id="mrb-recurrence" name="recurrence">
                        <option value="non-recurring">No Repeat</option>
                        <option value="weekly">Weekly</option>
                        <option value="biweekly">Bi-weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                </div>

                <div id="mrb-recurrence-count-group" style="display:none;" class="mrb-form-group">
                    <label>Number of occurrences:</label>
                    <input type="number" name="recurrence_count" value="10" min="1" max="52">
                </div>

                <div class="mrb-form-group">
                    <label>Agenda:</label>
                    <textarea name="agenda" rows="3" style="width:100%; font-size: 13px;"></textarea>
                </div>
                
                <div class="mrb-form-actions" style="margin-top: 15px;">
                    <button type="submit" class="mrb-submit-button" style="width: 100%; padding: 10px;">Confirm Booking</button>
                </div>
                <div id="mrb-form-message" style="margin-top: 10px; font-size: 13px;"></div>
            </div>

            <!-- RIGHT COLUMN -->
            <div class="mrb-form-column" style="flex: 1.2; min-width: 0; border-left: 1px solid #eee; padding-left: 20px;">

                <div class="mrb-form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px;">
                        <input type="checkbox" name="is_open" value="1"> 
                        <strong>Mark as "Open Meeting"</strong>
                    </label>
                </div>

                <div class="mrb-form-group" style="background: #eef7ff; padding: 10px; border-radius: 4px; border: 1px solid #d0e5f5; margin-bottom: 10px;">
                    <label style="font-size: 13px; font-weight: bold; display: block; margin-bottom: 5px; color: #004a80 !important;">Include Virtual Room:</label>
                    <select name="virtual_room_id" style="width: 100%; font-size: 12px;">
                        <option value="">-- No Virtual Room --</option>
                        <?php foreach ($virtual_rooms as $vroom): ?>
                            <option value="<?php echo $vroom->id; ?>"><?php echo esc_html($vroom->name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($attendees_enabled) : ?>
                <div class="mrb-form-group">
                    <label style="font-size: 13px; font-weight: bold;">Attendees:</label>
                    <div style="display: flex; gap: 10px;">
                        <div style="flex: 1;">
                            <span style="font-size: 10px; color: #666; text-transform: uppercase;">Dept</span>
                            <div id="mrb-booking-role-list" style="height: 280px; overflow-y: auto; padding: 5px; border: 1px solid #ddd;">
                                <?php 
                                // Departments (core/departments.php); before the move-over, the old role list
                                $all_wp_roles  = ivy_audience_choices(false);
                                $allowed_slugs = ivy_dept_is_active() ? array_keys($all_wp_roles) : get_option('mrb_allowed_roles', []);
                                foreach ($allowed_slugs as $slug) {
                                    if (isset($all_wp_roles[$slug])) : ?>
                                        <label style="font-size: 12px; display: flex; align-items: center; gap: 5px; margin-bottom: 3px;">
                                            <input type="checkbox" name="attendee_roles[]" value="<?php echo esc_attr($slug); ?>"> 
                                            <span><?php echo esc_html($all_wp_roles[$slug]); ?></span>
                                        </label>
                                    <?php endif;
                                } ?>
                            </div>
                        </div>
                        <div style="flex: 1;">
                            <span style="font-size: 10px; color: #666; text-transform: uppercase;">Search</span>
                            <input type="text" id="mrb-user-search" placeholder="Filter..." style="padding: 4px; font-size: 12px; margin-bottom: 3px; width: 100%;">
                            <div id="mrb-booking-user-list" style="height: 260px; overflow-y: auto; padding: 5px; border: 1px solid #ddd;">
                                <?php 
                                $users = get_users(['orderby' => 'display_name', 'order' => 'ASC']);
                                foreach ($users as $u) : ?>
                                    <label style="font-size: 12px; display: flex; align-items: center; gap: 5px; margin-bottom: 3px;">
                                        <input type="checkbox" name="attendee_users[]" value="<?php echo $u->ID; ?>"> 
                                        <span><?php echo esc_html($u->display_name); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>