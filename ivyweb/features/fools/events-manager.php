<?php
/**
 * Ivy Events Manager Module
 */

if (!defined('ABSPATH')) exit;

/**
 * 1. REGISTER EVENT METABOX
 */
add_action('add_meta_boxes', function() {
    add_meta_box(
        'ivy_event_details',
        'Event Details',
        'ivy_render_event_metabox',
        'ivy_event',
        'normal',
        'high'
    );
});

/**
 * 2. RENDER EVENT METABOX
 */
function ivy_render_event_metabox($post) {
    wp_nonce_field('ivy_save_event', 'ivy_event_nonce');
    
    $schema = get_option('ivy_event_form_schema_v2', []);
    
    if (empty($schema)) {
        echo '<div style="background: #fff8e5; border-left: 4px solid #ffb900; padding: 20px;">';
        echo '<p style="margin: 0;"><strong>No Event Fields Configured</strong></p>';
        echo '<p style="margin: 10px 0 0 0;">Please configure event form fields by going to <strong>Ivy Fools → Events Hub → Form Builder</strong></p>';
        echo '</div>';
        return;
    }
    
    echo '<div style="background: #fdfdfd; padding: 20px; border: 1px solid #e2e4e7;">';
    echo '<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px;">';
    
    $first_date_read = false;
    $first_time_read = false;

    foreach ($schema as $field) {
        $slug = strtolower(preg_replace('/[^a-z]/', '', $field['label']));

        // Always read from the field's own slug key.
        $value = get_post_meta($post->ID, '_event_' . $slug, true);

        // For the first date/time field only, fall back to canonical keys
        // so events saved before the multi-date fix still display correctly.
        if ($field['type'] === 'date' && !$first_date_read) {
            if ($value === '') $value = get_post_meta($post->ID, '_event_startdate', true);
            if ($value === '') $value = get_post_meta($post->ID, '_event_date', true);
            $first_date_read = true;
        } elseif ($field['type'] === 'time' && !$first_time_read) {
            if ($value === '') $value = get_post_meta($post->ID, '_event_starttime', true);
            if ($value === '') $value = get_post_meta($post->ID, '_event_time', true);
            $first_time_read = true;
        }

        $width    = isset($field['width']) ? $field['width'] : '100';
        $required = isset($field['req']) && $field['req'] ? 'required' : '';
        
        $style = $width == '50' ? 'grid-column: span 1;' : 'grid-column: 1 / -1;';
        
        echo '<div style="' . $style . '">';
        echo '<label style="font-weight: bold; display: block; margin-bottom: 5px;">';
        echo esc_html($field['label']);
        if ($required) echo ' <span style="color: #dc3232;">*</span>';
        echo '</label>';
        
        switch ($field['type']) {
            case 'textarea':
                echo '<textarea name="event_field_' . $slug . '" rows="4" style="width: 100%;" ' . $required . '>' . esc_textarea($value) . '</textarea>';
                break;
                
            case 'date':
                echo '<input type="date" name="event_field_' . $slug . '" value="' . esc_attr($value) . '" style="width: 100%;" ' . $required . '>';
                break;
                
            case 'time':
                echo '<input type="time" name="event_field_' . $slug . '" value="' . esc_attr($value) . '" style="width: 100%;" ' . $required . '>';
                break;
                
            case 'role_selector':
                $roles = ivy_audience_choices(); // departments + roles
                echo '<select name="event_field_' . $slug . '[]" multiple style="width: 100%; height: 100px;" ' . $required . '>';
                foreach ($roles as $role_id => $role_name) {
                    $selected = is_array($value) && in_array($role_id, $value) ? 'selected' : '';
                    echo '<option value="' . esc_attr($role_id) . '" ' . $selected . '>' . esc_html($role_name) . '</option>';
                }
                echo '</select>';
                echo '<p style="margin: 5px 0 0 0; font-size: 0.9rem; color: #666;">Hold Ctrl/Cmd to select multiple</p>';
                break;
                
            case 'user_selector':
                $users = get_users(['orderby' => 'display_name']);
                echo '<select name="event_field_' . $slug . '" style="width: 100%;" ' . $required . '>';
                echo '<option value="">Select User...</option>';
                foreach ($users as $user) {
                    $selected = selected($value, $user->ID, false);
                    echo '<option value="' . $user->ID . '" ' . $selected . '>' . esc_html($user->display_name) . '</option>';
                }
                echo '</select>';
                break;
                
            default: // text
                echo '<input type="text" name="event_field_' . $slug . '" value="' . esc_attr($value) . '" style="width: 100%;" ' . $required . '>';
                break;
        }
        
        echo '</div>';
    }
    
    echo '</div>'; // Close grid
    echo '</div>'; // Close container
}

/**
 * 3. SAVE EVENT METABOX
 *
 * Every field saves to _event_{slug} (its own key).
 * The FIRST date-type field in the schema additionally writes _event_startdate
 * and _event_date (canonical + legacy) so the shortcodes can reliably query it.
 * The FIRST time-type field additionally writes _event_starttime / _event_time.
 * Subsequent date/time fields (e.g. End Date, End Time) only save to their slug.
 */
add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_event_nonce']) || !wp_verify_nonce($_POST['ivy_event_nonce'], 'ivy_save_event')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (get_post_type($post_id) !== 'ivy_event') return;

    $schema           = get_option('ivy_event_form_schema_v2', []);
    $first_date_saved = false;
    $first_time_saved = false;

    foreach ($schema as $field) {
        $slug       = strtolower(preg_replace('/[^a-z]/', '', $field['label']));
        $field_name = 'event_field_' . $slug;

        if (!isset($_POST[$field_name])) continue;

        $value = $_POST[$field_name];

        if (is_array($value)) {
            $value = array_map('sanitize_text_field', $value);
        } elseif ($field['type'] === 'textarea') {
            $value = sanitize_textarea_field($value);
        } else {
            $value = sanitize_text_field($value);
        }

        // Always save to the field's own slug key.
        update_post_meta($post_id, '_event_' . $slug, $value);

        // Additionally alias the first date/time field to canonical keys.
        if ($field['type'] === 'date' && !$first_date_saved) {
            update_post_meta($post_id, '_event_startdate', $value);
            update_post_meta($post_id, '_event_date',      $value); // legacy/iCal
            $first_date_saved = true;
        } elseif ($field['type'] === 'time' && !$first_time_saved) {
            update_post_meta($post_id, '_event_starttime', $value);
            update_post_meta($post_id, '_event_time',      $value); // legacy
            $first_time_saved = true;
        }
    }
});

/**
 * 4. RENAME TAXONOMY LABELS
 */
add_action('init', function() {
    global $wp_taxonomies;
    
    if (isset($wp_taxonomies['ivy_event_cat'])) {
        $wp_taxonomies['ivy_event_cat']->label = 'Event Categories';
        $wp_taxonomies['ivy_event_cat']->labels->name = 'Event Categories';
        $wp_taxonomies['ivy_event_cat']->labels->singular_name = 'Event Category';
        $wp_taxonomies['ivy_event_cat']->labels->menu_name = 'Event Categories';
        $wp_taxonomies['ivy_event_cat']->labels->all_items = 'All Event Categories';
        $wp_taxonomies['ivy_event_cat']->labels->edit_item = 'Edit Event Category';
        $wp_taxonomies['ivy_event_cat']->labels->view_item = 'View Event Category';
        $wp_taxonomies['ivy_event_cat']->labels->update_item = 'Update Event Category';
        $wp_taxonomies['ivy_event_cat']->labels->add_new_item = 'Add New Event Category';
        $wp_taxonomies['ivy_event_cat']->labels->new_item_name = 'New Event Category Name';
        $wp_taxonomies['ivy_event_cat']->labels->search_items = 'Search Event Categories';
        $wp_taxonomies['ivy_event_cat']->labels->popular_items = 'Popular Event Categories';
    }
}, 11);

/**
 * 5. UI CLEANUP - Remove default editor
 */
add_action('init', function() {
    remove_post_type_support('ivy_event', 'editor');
}, 30);

/**
 * 6. iCAL & GLOBAL FEED ENGINE
 */
add_action('init', function() {
    if (isset($_GET['ivy_feed']) || (isset($_GET['export_ivy_ical']) && !empty($_GET['event_id']))) {
        $events = (isset($_GET['ivy_feed'])) ? 
            get_posts(['post_type' => 'ivy_event', 'posts_per_page' => 50]) : 
            [get_post(intval($_GET['event_id']))];

        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: inline; filename="events.ics"');
        echo "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Ivy Computer//Events Manager//EN\r\n";
        foreach ($events as $post) {
            if (!$post || $post->post_type !== 'ivy_event') continue;
            $sd = get_post_meta($post->ID, '_event_date', true);
            $st = get_post_meta($post->ID, '_event_time', true) ?: '00:00';
            echo "BEGIN:VEVENT\r\nDTSTART:" . date('Ymd\THis', strtotime("$sd $st")) . "\r\nSUMMARY:" . esc_html($post->post_title) . "\r\nEND:VEVENT\r\n";
        }
        echo "END:VCALENDAR\r\n"; exit;
    }
});

/**
 * 7. SAVE HANDLER (Admin Post - for frontend forms)
 * Supports recurrence: stores _event_recurrence and _event_recur_end on the post.
 * The calendar shortcode expands recurring events visually — no extra posts needed.
 */
add_action('admin_post_submit_front_event_v7', function() {
    check_admin_referer('ivy_front_event_nonce');

    $event_id  = !empty($_POST['event_id']) ? intval($_POST['event_id']) : 0;
    $post_data = [
        'post_title'  => sanitize_text_field($_POST['event_title']),
        'post_type'   => 'ivy_event',
        'post_status' => 'publish',
    ];

    if ($event_id > 0) {
        $post_data['ID'] = $event_id;
        wp_update_post($post_data);
    } else {
        $event_id = wp_insert_post($post_data);
    }

    if ($event_id && isset($_POST['f_val'])) {
        $recurrence = '';
        $recur_end  = '';

        foreach ($_POST['f_val'] as $key => $val) {
            $data = is_array($val) ? array_map('sanitize_text_field', $val) : sanitize_text_field($val);

            if ($key === 'startdate') {
                update_post_meta($event_id, '_event_startdate', $data);
                update_post_meta($event_id, '_event_date',      $data);
            } elseif ($key === 'starttime') {
                update_post_meta($event_id, '_event_starttime', $data);
                update_post_meta($event_id, '_event_time',      $data);
            } elseif ($key === 'recurrence') {
                $recurrence = $data;
                update_post_meta($event_id, '_event_recurrence', $data);
                // Assign a series ID if this is a new recurring event
                if ($recurrence && !get_post_meta($event_id, '_event_series_id', true)) {
                    update_post_meta($event_id, '_event_series_id', uniqid('evser_'));
                }
                // Clear series ID if recurrence was removed
                if (!$recurrence) {
                    delete_post_meta($event_id, '_event_series_id');
                }
            } elseif ($key === 'recur_end') {
                $recur_end = $data;
                update_post_meta($event_id, '_event_recur_end', $data);
            } else {
                update_post_meta($event_id, '_event_' . $key, $data);
            }
        }

        if (!empty($_POST['event_cat'])) {
            wp_set_post_terms($event_id, [intval($_POST['event_cat'])], 'ivy_event_cat');
        }
    }

    wp_redirect(wp_get_referer()); exit;
});

/**
 * 8. ONE-TIME MIGRATION
 * Backfills _event_startdate / _event_starttime on events that were saved
 * before the canonical-key fix. Runs once and sets a flag so it never repeats.
 */
add_action('admin_init', function() {
    if (get_option('ivy_event_meta_migration_v1')) return;

    $events = get_posts(['post_type' => 'ivy_event', 'posts_per_page' => -1, 'fields' => 'ids']);
    foreach ($events as $id) {
        // Date
        $canonical = get_post_meta($id, '_event_startdate', true);
        if ($canonical === '') {
            $legacy = get_post_meta($id, '_event_date', true);
            if ($legacy !== '') update_post_meta($id, '_event_startdate', $legacy);
        }
        // Time
        $canonical_t = get_post_meta($id, '_event_starttime', true);
        if ($canonical_t === '') {
            $legacy_t = get_post_meta($id, '_event_time', true);
            if ($legacy_t !== '') update_post_meta($id, '_event_starttime', $legacy_t);
        }
    }

    update_option('ivy_event_meta_migration_v1', true);
});

/**
 * 9. DASHBOARD HIJACKER
 */
add_filter('do_shortcode_tag', function($output, $tag) {
    if ($tag !== 'mrb_dashboard') return $output;
    $user = wp_get_current_user();
    $day_offset = (isset($_GET['dash_offset']) && is_numeric($_GET['dash_offset'])) ? intval($_GET['dash_offset']) : 0;
    $target_date = date('Y-m-d', strtotime("+$day_offset days", current_time('timestamp')));
    $events = new WP_Query(['post_type' => 'ivy_event', 'meta_query' => [['key' => '_event_date', 'value' => $target_date]]]);
    $event_html = '';
    while ($events->have_posts()) {
        $events->the_post();
        $role = get_post_meta(get_the_ID(), '_event_role_selector', true);
        if (empty($role) || (is_array($role) && ivy_user_in_audience($user, $role))) {
            $event_html .= "<div style='border-left:4px solid #2e8b57; background:#f0fdf4; padding:10px; margin-bottom:10px;'><div style='font-weight:bold; color:#166534;'>EVENT: ".get_post_meta(get_the_ID(), '_event_time', true)."</div><div style='font-weight:700; color:#2e8b57;'>".get_the_title()."</div></div>";
        }
    }
    wp_reset_postdata();
    if (!empty($event_html)) $output = str_replace('<div class="mrb-dashboard-content">', '<div class="mrb-dashboard-content"><div class="ivy-events">'.$event_html.'</div><hr>', $output);
    return $output;
}, 10, 2);