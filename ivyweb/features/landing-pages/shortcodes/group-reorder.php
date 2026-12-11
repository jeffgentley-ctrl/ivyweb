<?php
/**
 * Group Reorder — Group Reorder Admin Page
 * Also includes: external_link permalink redirect.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_action('admin_menu', function() {
    add_submenu_page(
        'edit.php',
        'Reorder Groups',
        'Reorder Groups',
        'ivy_admin_access',
        'ivy-reorder-groups-order',
        'ivy_render_group_reorder_page'
    );
}, 16);

add_action('admin_enqueue_scripts', function($hook) {
    if ($hook !== 'posts_page_ivy-reorder-groups-order') return;
    wp_enqueue_script('jquery-ui-sortable');
});

function ivy_render_group_reorder_page() {
    // Load all groups, organised by department
    $all_terms = get_terms(['taxonomy' => 'landing_page_groups', 'hide_empty' => false]);
    $grouped   = [];
    $term_map  = []; // term_id => term

    foreach ($all_terms as $term) {
        $term_map[$term->term_id] = $term;
    }

    foreach ($all_terms as $term) {
        // Skip child terms — they'll be rendered under their parent
        if ($term->parent != 0) continue;
        $dept  = get_term_meta($term->term_id, 'department', true) ?: '— No Department —';
        $order = (int) get_term_meta($term->term_id, 'group_order', true);
        $grouped[$dept][] = ['term' => $term, 'order' => $order];
    }
    ksort($grouped);

    // Sort each department's groups by current group_order
    foreach ($grouped as $dept => &$terms) {
        usort($terms, fn($a, $b) => $a['order'] - $b['order']);
    }
    unset($terms);
    ?>
    <div class="wrap">
        <h1>Reorder Groups</h1>
        <p>Drag groups into the order you want within each department, then click <strong>Save Order</strong>. Groups with sub-items (like Benefits) show their children indented below.</p>

        <div id="ivy-group-reorder-feedback" style="display:none; padding:10px 15px; border-radius:4px; margin-bottom:15px; max-width:600px;"></div>

        <?php foreach ($grouped as $dept_label => $terms): ?>
            <h3 style="margin: 20px 0 8px; color:#23282d;"><?php echo esc_html($dept_label); ?></h3>
            <ul class="ivy-group-sortable" style="list-style:none; padding:0; margin:0 0 5px; max-width:600px;">
                <?php foreach ($terms as $entry):
                    $term     = $entry['term'];
                    $children = get_terms([
                        'taxonomy'   => 'landing_page_groups',
                        'hide_empty' => false,
                        'parent'     => $term->term_id,
                    ]);
                    $has_children = !is_wp_error($children) && !empty($children);
                    if ($has_children) {
                        usort($children, function($a, $b) {
                            return (int)get_term_meta($a->term_id, 'group_order', true) - (int)get_term_meta($b->term_id, 'group_order', true);
                        });
                    }
                    ?>
                    <li data-id="<?php echo esc_attr($term->term_id); ?>"
                        style="background:#fff; border:1px solid #ddd; border-radius:6px; margin-bottom:6px; user-select:none;">
                        <div style="display:flex; align-items:center; gap:12px; padding:10px 15px; cursor:grab;">
                            <span class="dashicons dashicons-menu" style="color:#aaa; flex-shrink:0;"></span>
                            <span style="font-size:0.95rem; font-weight: <?php echo $has_children ? '600' : '400'; ?>;">
                                <?php echo esc_html($term->name); ?>
                                <?php if ($has_children): ?><span style="font-size:0.75rem; color:#888; font-weight:400; margin-left:6px;">(grouped)</span><?php endif; ?>
                            </span>
                        </div>
                        <?php if ($has_children): ?>
                            <ul class="ivy-group-sortable-children" data-parent="<?php echo esc_attr($term->term_id); ?>"
                                style="list-style:none; padding:0 0 8px 40px; margin:0;">
                                <?php foreach ($children as $child): ?>
                                    <li data-id="<?php echo esc_attr($child->term_id); ?>"
                                        style="display:flex; align-items:center; gap:12px; background:#f9f9f9; border:1px solid #e5e5e5; border-radius:6px; padding:8px 15px; margin-bottom:4px; cursor:grab; user-select:none;">
                                        <span class="dashicons dashicons-menu" style="color:#bbb; flex-shrink:0;"></span>
                                        <span style="font-size:0.9rem;"><?php echo esc_html($child->name); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>

        <div style="margin-top:20px;">
            <button id="ivy-group-reorder-save" class="button button-primary">Save Order</button>
            <span id="ivy-group-reorder-spinner" style="display:none; margin-left:10px; vertical-align:middle;">
                <span class="spinner is-active" style="float:none; margin:0;"></span>
            </span>
        </div>
    </div>

    <script>
    jQuery(document).ready(function($) {
        var sortOpts = {
            handle: '.dashicons-menu',
            tolerance: 'pointer',
            placeholder: 'ivy-sort-placeholder',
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
        };

        // Make top-level department lists sortable
        $('.ivy-group-sortable').sortable($.extend({}, sortOpts, {
            items: '> li', // only direct li children, not nested ones
            stop: function() { autoSave(); }
        }));

        // Make each child list sortable independently
        $('.ivy-group-sortable-children').sortable($.extend({}, sortOpts, {
            stop: function() { autoSave(); }
        }));

        function collectOrder() {
            var order = [];
            // Each department list gets its own index counter
            $('.ivy-group-sortable').each(function() {
                $(this).children('li').each(function(index) {
                    order.push({ id: $(this).data('id'), order: index + 1 });
                });
            });
            // Children within each parent get their own index counter
            $('.ivy-group-sortable-children').each(function() {
                $(this).children('li').each(function(index) {
                    order.push({ id: $(this).data('id'), order: index + 1 });
                });
            });
            return order;
        }

        function autoSave() {
            $.post(ajaxurl, {
                action: 'ivy_save_group_order',
                nonce:  '<?php echo wp_create_nonce('ivy_group_reorder_nonce'); ?>',
                order:  JSON.stringify(collectOrder())
            });
        }

        $('#ivy-group-reorder-save').on('click', function() {
            $('#ivy-group-reorder-spinner').show();
            $(this).prop('disabled', true);

            $.post(ajaxurl, {
                action: 'ivy_save_group_order',
                nonce:  '<?php echo wp_create_nonce('ivy_group_reorder_nonce'); ?>',
                order:  JSON.stringify(collectOrder())
            }, function(response) {
                $('#ivy-group-reorder-spinner').hide();
                $('#ivy-group-reorder-save').prop('disabled', false);
                var $msg = $('#ivy-group-reorder-feedback');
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
    });
    </script>
    <?php
}

/**
 * AJAX handler: save group_order term meta
 */
add_action('wp_ajax_ivy_save_group_order', function() {
    if (!check_ajax_referer('ivy_group_reorder_nonce', 'nonce', false)) {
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
        $id  = absint($item['id']    ?? 0);
        $pos = absint($item['order'] ?? 0);
        if ($id) {
            update_term_meta($id, 'group_order', $pos);
        }
    }

    wp_send_json_success();
});
// ── Redirect external_link permalinks to their actual URL ────────────────────
// Prevents search results linking to the WP permalink instead of the real URL.
add_action('template_redirect', function() {
    if (!is_singular('external_link')) return;
    $url = get_post_meta(get_the_ID(), '_external_link_url', true);
    if ($url) {
        wp_redirect($url, 301);
        exit;
    }
});