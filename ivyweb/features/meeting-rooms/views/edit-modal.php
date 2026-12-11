<?php
/**
 * Template for editing existing reservations.
 * Version: 6.7.0 - Recurrence field is editable; regenerates future occurrences on change
 */
if (!defined('ABSPATH')) exit;

global $wpdb;
$attendees_enabled = get_option('mrb_enable_attendees', '1') === '1';
$virtual_rooms = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}mrb_rooms WHERE is_virtual = 1 ORDER BY name ASC");
?>

<style>
    #mrb-edit-modal .mrb-modal-content {
        background-color: #ffffff !important;
        color: #333333 !important;
        position: relative;
        padding: 25px !important;
    }

    #mrb-edit-modal .mrb-modal-close-button {
        position: absolute !important;
        top: 10px !important;
        right: 15px !important;
        font-size: 28px !important;
        font-weight: bold !important;
        color: #333333 !important;
        cursor: pointer !important;
        line-height: 1 !important;
        z-index: 10001;
        transition: color 0.2s;
    }

    #mrb-edit-modal .mrb-modal-close-button:hover {
        color: #d63638 !important;
    }

    #mrb-edit-modal h3, #mrb-edit-modal label, #mrb-edit-modal strong {
        color: #333333 !important;
    }

    #mrb-edit-modal input[type="text"], 
    #mrb-edit-modal select, 
    #mrb-edit-modal textarea {
        background-color: #ffffff !important;
        color: #333333 !important;
        border: 1px solid #ccc !important;
    }

    #mrb-edit-modal #mrb-edit-attendee-roles,
    #mrb-edit-modal #mrb-edit-attendee-users {
        background-color: #ffffff !important;
        border: 1px solid #ddd !important;
    }

    #mrb-edit-modal .mrb-edit-role-check,
    #mrb-edit-modal .mrb-edit-user-check {
        cursor: pointer;
    }
</style>

<div id="mrb-edit-modal" class="mrb-modal-overlay">
    <div class="mrb-modal-content" style="max-width: 800px !important; width: 95%; max-height: 90vh; overflow-y: auto;">
        <span class="mrb-modal-close-button" title="Close Window">&times;</span>
        
        <h3 style="border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px;">Edit Reservation</h3>
        
        <form id="mrb-edit-form" method="post" style="display: flex; gap: 20px; flex-wrap: nowrap; align-items: flex-start;">
            <input type="hidden" name="action" value="mrb_update_booking">
            <input type="hidden" name="reservation_id" id="mrb-edit-reservation-id">
            <input type="hidden" name="room_id" id="mrb-edit-room-id">
            <input type="hidden" name="booking_date" id="mrb-edit-date-input">

            <!-- LEFT COLUMN -->
            <div class="mrb-form-column" style="flex: 1; min-width: 0;">
                <div style="background: #f1f1f1; padding: 10px; border-radius: 4px; font-size: 13px; border: 1px solid #ccc; margin-bottom: 15px; color: #333 !important;">
                    <strong style="color: #000 !important;">Room:</strong> <span id="mrb-edit-room-name" style="color: #333 !important;"></span><br>
                    <strong style="color: #000 !important;">Date:</strong> <span id="mrb-edit-display-date" style="color: #333 !important;"></span>
                </div>

                <div class="mrb-form-group">
                    <label for="mrb-edit-notes">Meeting Title:</label>
                    <input type="text" id="mrb-edit-notes" name="meeting_name" required>
                </div>

                <div style="display: flex; gap: 10px; margin-bottom: 10px;">
                    <div class="mrb-form-group" style="flex: 1;">
                        <label for="mrb-edit-start-time">Start:</label>
                        <select name="start_time" id="mrb-edit-start-time" required>
                            <?php for ($i = 8; $i <= 18; $i++): ?>
                                <?php foreach ([0, 15, 30, 45] as $min): ?>
                                <option value="<?php echo $i + $min / 60; ?>"><?php echo date('g:i a', mktime($i, $min)); ?></option>
                                <?php endforeach; ?>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="mrb-form-group" style="flex: 1;">
                        <label for="mrb-edit-end-time">End:</label>
                        <select name="end_time" id="mrb-edit-end-time" required></select>
                    </div>
                </div>

                <div class="mrb-form-group">
                    <label for="mrb-edit-user-name-display">Reserved By:</label>
                    <input type="text" id="mrb-edit-user-name-display" style="background:#eeeeee !important;" readonly disabled>
                </div>

                <div class="mrb-form-group">
                    <label for="mrb-edit-recurrence">Recurrence:</label>
                    <select id="mrb-edit-recurrence" name="recurrence">
                        <option value="non-recurring">No Repeat</option>
                        <option value="weekly">Weekly</option>
                        <option value="biweekly">Bi-weekly</option>
                        <option value="monthly">Monthly</option>
                    </select>
                    <small style="color: #666; font-size: 11px; display: block; margin-top: 3px;">
                        Changing this deletes and regenerates all upcoming occurrences on the new schedule. Past occurrences are kept as-is.
                    </small>
                </div>

                <div id="mrb-edit-recurrence-count-group" style="display:none;" class="mrb-form-group">
                    <label for="mrb-edit-recurrence-count">Number of occurrences:</label>
                    <input type="number" id="mrb-edit-recurrence-count" name="recurrence_count" value="10" min="1" max="52">
                </div>

                <!-- Scope box + buttons side-by-side -->
                <div style="display: flex; gap: 10px; align-items: stretch; margin-top: 15px;">
                    <div id="mrb-edit-scope-container" style="display: none; flex: 1; background: #fff9e6; padding: 10px; border: 1px solid #ffeeba; border-radius: 4px;">
                        <p style="margin: 0 0 8px 0; font-size: 12px; font-weight: bold; color: #856404 !important;">
                            Apply changes to:
                        </p>
                        <div style="display: flex; gap: 8px;">
                            <label style="flex: 1; font-size: 12px; color: #333 !important; cursor: pointer; padding: 8px; background: white; border: 1px solid #ddd; border-radius: 4px; text-align: center;">
                                <input type="radio" name="scope" value="single" checked style="margin-right: 5px;"> 
                                <strong>Just this one</strong>
                            </label>
                            <label style="flex: 1; font-size: 12px; color: #333 !important; cursor: pointer; padding: 8px; background: white; border: 1px solid #ddd; border-radius: 4px; text-align: center;">
                                <input type="radio" name="scope" value="series" style="margin-right: 5px;"> 
                                <strong>Entire series</strong>
                            </label>
                        </div>
                    </div>
                    <div class="mrb-form-actions" style="display: flex; flex-direction: column; gap: 8px; margin-top: 0; min-width: 100px;">
                        <button type="submit" id="mrb-update-button" class="mrb-submit-button" style="flex: 1; padding: 10px;">Update</button>
                        <button type="button" id="mrb-delete-button" class="mrb-delete-button" style="flex: 1; padding: 10px;">Delete</button>
                    </div>
                </div>
                <div id="mrb-edit-form-message" style="margin-top: 10px; font-size: 13px;"></div>
            </div>

            <!-- RIGHT COLUMN -->
            <div class="mrb-form-column" style="flex: 1.2; min-width: 0; border-left: 1px solid #eee; padding-left: 20px;">
                <div class="mrb-form-group">
                    <label for="mrb-edit-agenda">Agenda:</label>
                    <textarea id="mrb-edit-agenda" name="agenda" rows="3" style="width:100%; font-size: 13px;"></textarea>
                </div>

                <div class="mrb-form-group">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 13px;">
                        <input type="checkbox" id="mrb-edit-is-open" name="is_open" value="1"> 
                        <strong style="color: #333 !important;">Mark as "Open Meeting"</strong>
                    </label>
                </div>

                <div class="mrb-form-group" style="background: #eef7ff; padding: 10px; border-radius: 4px; border: 1px solid #d0e5f5; margin-bottom: 10px; color: #004a80 !important;">
                    <label style="font-size: 13px; font-weight: bold; display: block; margin-bottom: 5px; color: #004a80 !important;">Virtual Session:</label>
                    <select name="virtual_room_id" id="mrb-edit-virtual-room-id" style="width: 100%; font-size: 12px; background: #ffffff !important; color: #333 !important;">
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
                            <div id="mrb-edit-attendee-roles" style="height: 240px; overflow-y: auto; padding: 5px;">
                                <?php 
                                // Departments (core/departments.php); before the move-over, the old role list
                                $all_wp_roles  = ivy_audience_choices(false);
                                $allowed_slugs = ivy_dept_is_active() ? array_keys($all_wp_roles) : get_option('mrb_allowed_roles', []);
                                foreach ($allowed_slugs as $slug) {
                                    if (isset($all_wp_roles[$slug])) : ?>
                                        <label style="font-size: 12px; display: flex; align-items: center; gap: 5px; margin-bottom: 3px;">
                                            <input type="checkbox" name="attendee_roles[]" value="<?php echo esc_attr($slug); ?>" class="mrb-edit-role-check"> 
                                            <span style="color: #333 !important;"><?php echo esc_html($all_wp_roles[$slug]); ?></span>
                                        </label>
                                    <?php endif;
                                } ?>
                            </div>
                        </div>
                        <div style="flex: 1;">
                            <span style="font-size: 10px; color: #666; text-transform: uppercase;">Search</span>
                            <input type="text" id="mrb-edit-user-search" placeholder="Filter..." style="padding: 4px; font-size: 12px; margin-bottom: 3px; width: 100%; background: #ffffff !important; color: #333333 !important;">
                            <div id="mrb-edit-attendee-users" style="height: 220px; overflow-y: auto; padding: 5px;">
                                <?php 
                                $users = get_users(['orderby' => 'display_name', 'order' => 'ASC']);
                                foreach ($users as $u) : ?>
                                    <label style="font-size: 12px; display: flex; align-items: center; gap: 5px; margin-bottom: 3px;">
                                        <input type="checkbox" name="attendee_users[]" value="<?php echo $u->ID; ?>" class="mrb-edit-user-check"> 
                                        <span style="color: #333 !important;"><?php echo esc_html($u->display_name); ?></span>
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