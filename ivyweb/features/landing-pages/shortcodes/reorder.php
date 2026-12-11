<?php
/**
 * Reorder — Item Reorder Admin Page
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_action('personal_options_update', function($user_id) {
    set_transient('ivy_user_saved_' . get_current_user_id(), $user_id, 10);
});
add_action('edit_user_profile_update', function($user_id) {
    set_transient('ivy_user_saved_' . get_current_user_id(), $user_id, 10);
});
add_action('admin_init', function() {
    $saved_user = get_transient('ivy_user_saved_' . get_current_user_id());
    if ($saved_user && isset($_GET['user_id'])) {
        delete_transient('ivy_user_saved_' . get_current_user_id());
        wp_safe_redirect(admin_url('users.php'));
        exit;
    }
});
add_action('admin_footer-user-edit.php', function() { ?>
    <script>jQuery(document).ready(function($){window.onbeforeunload=null;$(window).off('beforeunload.edit-post');});</script>
<?php });
add_action('admin_footer-profile.php', function() { ?>
    <script>jQuery(document).ready(function($){window.onbeforeunload=null;$(window).off('beforeunload.edit-post');});</script>
<?php });

// =============================================================================
// 11. LOGIN PAGE TWEAKS
// Styles the "Forgot your password?" link, hides the back-to-blog link,
// and renames "Lost your password?" to "Forgot your password?".
// =============================================================================

add_action('login_head', function() { ?>
    <style type="text/css">
        .wp-login-lost-password{color:#ffffff!important;background-color:rgba(0,0,0,.3)!important;padding:8px 15px!important;border-radius:5px!important;display:inline-block!important;text-decoration:none!important;font-weight:600!important;margin-top:10px!important;}
        .wp-login-lost-password:hover{background-color:rgba(0,0,0,.5)!important;color:#ffffff!important;}
        #backtoblog{display:none!important;}
    </style>
<?php }, 999);

add_filter('gettext', function($translated, $text, $domain) {
    return ($text === 'Lost your password?') ? 'Forgot your password?' : $translated;
}, 20, 3);

// =============================================================================
// 12. ROLE-BASED MENU VISIBILITY — MANAGER ONLY
// Hides any nav menu item labeled "Manager" from non-manager users.
// =============================================================================

add_filter('wp_get_nav_menu_items', function($items, $menu, $args) {
    if (is_admin()) return $items;
    $is_manager = is_user_logged_in() && ivy_user_in_audience(wp_get_current_user(), ['manager', 'marketing', 'leadership_notes']);
    foreach ($items as $key => $item) {
        if ($item->title === 'Manager' && !$is_manager) unset($items[$key]);
    }
    return $items;
}, 10, 3);

// =============================================================================
// 13. REMOVE IVYWEB WELCOME PAGE FROM ADMIN MENU
// =============================================================================

add_action('admin_menu', function() {
    remove_menu_page('IvyWeb-welcome');
}, 9999);


// =============================================================================
// 8. GROUP ITEM REORDER PAGE
// Admin UI: IvyWeb Settings → Reorder Group Items
// Drag-and-drop reordering of posts/external links within a landing page group.
// Saves to menu_order, which dynamic_all_content already sorts by.
// =============================================================================

add_action('admin_menu', function() {
    add_submenu_page(
        'edit.php',
        'Reorder Group Items',
        'Reorder Group Items',
        'ivy_admin_access',
        'ivy-reorder-groups',
        'ivy_render_reorder_page'
    );
}, 15);

add_action('admin_enqueue_scripts', function($hook) {
    if ($hook !== 'posts_page_ivy-reorder-groups') return;
    wp_enqueue_script('jquery-ui-sortable');
});

function ivy_render_reorder_page() {
    $selected_group = isset($_GET['group']) ? absint($_GET['group']) : 0;

    // Load all groups for the dropdown, grouped by department
    $all_terms = get_terms(['taxonomy' => 'landing_page_groups', 'hide_empty' => false]);
    $grouped   = [];
    foreach ($all_terms as $term) {
        $dept = get_term_meta($term->term_id, 'department', true) ?: '— No Department —';
        $grouped[$dept][] = $term;
    }
    ksort($grouped);

    // Load items for selected group
    // If the selected group is a parent (has children), load items from child groups instead
    $items         = [];
    $child_terms   = [];
    $is_parent     = false;
    if ($selected_group) {
        $children = get_terms([
            'taxonomy'   => 'landing_page_groups',
            'hide_empty' => false,
            'parent'     => $selected_group,
        ]);
        if (!is_wp_error($children) && !empty($children)) {
            $is_parent   = true;
            $child_terms = $children;
            // Load items from all child groups, grouped by child term
            foreach ($children as $child) {
                $child_items = get_posts([
                    'post_type'      => ['post', 'page', 'external_link', 'attachment'],
                    'post_status'    => ['publish', 'inherit'],
                    'posts_per_page' => -1,
                    'orderby'        => 'menu_order',
                    'order'          => 'ASC',
                    'tax_query'      => [[
                        'taxonomy' => 'landing_page_groups',
                        'field'    => 'term_id',
                        'terms'    => $child->term_id,
                    ]],
                ]);
                if (!empty($child_items)) {
                    $items[$child->term_id] = [
                        'term'  => $child,
                        'posts' => $child_items,
                    ];
                }
            }
        } else {
            $items = get_posts([
                'post_type'      => ['post', 'page', 'external_link', 'attachment'],
                'post_status'    => ['publish', 'inherit'],
                'posts_per_page' => -1,
                'orderby'        => 'menu_order',
                'order'          => 'ASC',
                'tax_query'      => [[
                    'taxonomy' => 'landing_page_groups',
                    'field'    => 'term_id',
                    'terms'    => $selected_group,
                ]],
            ]);
        }
    }
    ?>
    <div class="wrap">
        <h1>Reorder Group Items</h1>
        <p>Select a Department Page Group, then drag items into the order you want. Click <strong>Save Order</strong> when done.</p>

        <div style="margin: 15px 0;">
            <select id="ivy-reorder-group-select" style="min-width:280px; padding:6px 10px; font-size:14px;">
                <option value="">— Select a group —</option>
                <?php foreach ($grouped as $dept_label => $terms): ?>
                    <optgroup label="<?php echo esc_attr($dept_label); ?>">
                        <?php foreach ($terms as $term): ?>
                            <option value="<?php echo esc_attr($term->term_id); ?>" <?php selected($selected_group, $term->term_id); ?>>
                                <?php echo esc_html($term->name); ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($selected_group && empty($items)): ?>
            <p>No items found in this group.</p>
        <?php elseif ($selected_group && $is_parent): ?>
            <?php // Parent group — show each child as a separate sortable section ?>
            <p>This is a grouped section. Reorder items within each sub-group below.</p>
            <div id="ivy-reorder-feedback" style="display:none; padding:10px 15px; border-radius:4px; margin-bottom:15px;"></div>
            <?php foreach ($items as $group_data):
                $child_term  = $group_data['term'];
                $child_posts = $group_data['posts'];
                $list_id     = 'ivy-sortable-list-' . $child_term->term_id;
            ?>
                <h3 style="margin: 20px 0 8px; color:#23282d;"><?php echo esc_html($child_term->name); ?></h3>
                <ul id="<?php echo esc_attr($list_id); ?>" class="ivy-sortable-list" style="list-style:none; padding:0; margin:0 0 8px; max-width:600px;">
                    <?php foreach ($child_posts as $item): ?>
                        <li data-id="<?php echo esc_attr($item->ID); ?>" style="display:flex; align-items:center; gap:12px; background:#fff; border:1px solid #ddd; border-radius:6px; padding:10px 15px; margin-bottom:6px; cursor:grab; user-select:none;">
                            <span class="dashicons dashicons-menu" style="color:#aaa; flex-shrink:0;"></span>
                            <span style="flex:1; font-size:0.95rem;"><?php echo esc_html($item->post_title); ?></span>
                            <span style="font-size:0.8rem; color:#999; background:#f5f5f5; padding:2px 8px; border-radius:10px;"><?php echo esc_html(get_post_type_object($item->post_type)->labels->singular_name); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
            <button id="ivy-reorder-save" class="button button-primary" style="margin-top:10px;">Save All Orders</button>
            <span id="ivy-reorder-spinner" style="display:none; margin-left:10px; vertical-align:middle;">
                <span class="spinner is-active" style="float:none; margin:0;"></span>
            </span>
        <?php elseif ($selected_group): ?>
            <div id="ivy-reorder-feedback" style="display:none; padding:10px 15px; border-radius:4px; margin-bottom:15px;"></div>

            <ul id="ivy-sortable-list" class="ivy-sortable-list" style="list-style:none; padding:0; margin:0 0 15px; max-width:600px;">
                <?php foreach ($items as $item): ?>
                    <li data-id="<?php echo esc_attr($item->ID); ?>" style="display:flex; align-items:center; gap:12px; background:#fff; border:1px solid #ddd; border-radius:6px; padding:10px 15px; margin-bottom:6px; cursor:grab; user-select:none;">
                        <span class="dashicons dashicons-menu" style="color:#aaa; flex-shrink:0;"></span>
                        <span style="flex:1; font-size:0.95rem;"><?php echo esc_html($item->post_title); ?></span>
                        <span style="font-size:0.8rem; color:#999; background:#f5f5f5; padding:2px 8px; border-radius:10px;"><?php echo esc_html(get_post_type_object($item->post_type)->labels->singular_name); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>

            <button id="ivy-reorder-save" class="button button-primary">Save Order</button>
            <span id="ivy-reorder-spinner" style="display:none; margin-left:10px; vertical-align:middle;">
                <span class="spinner is-active" style="float:none; margin:0;"></span>
            </span>
        <?php endif; ?>
    </div>

    <script>
    jQuery(document).ready(function($) {
        // Redirect on group change
        $('#ivy-reorder-group-select').on('change', function() {
            var val = $(this).val();
            if (val) {
                window.location = '<?php echo admin_url('admin.php?page=ivy-reorder-groups&group='); ?>' + val;
            }
        });

        <?php if ($selected_group && !empty($items)): ?>
        // Make all sortable lists draggable
        $('.ivy-sortable-list').sortable({
            handle: '.dashicons-menu',
            placeholder: 'ivy-sort-placeholder',
            tolerance: 'pointer',
            start: function(e, ui) {
                ui.item.css('cursor', 'grabbing');
                ui.placeholder.css({
                    height: ui.item.outerHeight(),
                    background: '#f0f0f0',
                    border: '2px dashed #ccc',
                    borderRadius: '6px',
                    display: 'block',
                    marginBottom: '6px',
                    visibility: 'visible'
                });
            },
            stop: function(e, ui) {
                ui.item.css('cursor', 'grab');
            }
        });

        // Save order via AJAX — collects all sortable lists
        $('#ivy-reorder-save').on('click', function() {
            var order = [];
            $('.ivy-sortable-list li').each(function(index) {
                order.push({ id: $(this).data('id'), order: index });
            });

            $('#ivy-reorder-spinner').show();
            $(this).prop('disabled', true);

            $.post(ajaxurl, {
                action:   'ivy_save_item_order',
                nonce:    '<?php echo wp_create_nonce('ivy_reorder_nonce'); ?>',
                order:    JSON.stringify(order)
            }, function(response) {
                $('#ivy-reorder-spinner').hide();
                $('#ivy-reorder-save').prop('disabled', false);
                var $msg = $('#ivy-reorder-feedback');
                if (response.success) {
                    $msg.css({ background: '#d4edda', color: '#155724', border: '1px solid #c3e6cb' })
                        .text('✅ Order saved successfully.').show();
                } else {
                    $msg.css({ background: '#f8d7da', color: '#721c24', border: '1px solid #f5c6cb' })
                        .text('❌ Could not save order. Please try again.').show();
                }
                setTimeout(function() { $msg.fadeOut(); }, 3000);
            });
        });
        <?php endif; ?>
    });
    </script>
    <?php
}

/**
 * AJAX handler: save menu_order for each post
 */
add_action('wp_ajax_ivy_save_item_order', function() {
    if (!check_ajax_referer('ivy_reorder_nonce', 'nonce', false)) {
        wp_send_json_error('Security check failed.');
    }
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions.');
    }

    $order = json_decode(stripslashes($_POST['order'] ?? '[]'), true);
    if (!is_array($order)) {
        wp_send_json_error('Invalid data.');
    }

    foreach ($order as $item) {
        $id  = absint($item['id']   ?? 0);
        $pos = absint($item['order'] ?? 0);
        if ($id) {
            wp_update_post(['ID' => $id, 'menu_order' => $pos]);
        }
    }

    wp_send_json_success();
});
