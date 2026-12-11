<?php
/**
 * Landing Pages: Taxonomy UI
 * Admin UI customizations for the landing_page_groups taxonomy.
 * CPT and taxonomy registration is handled in core/post-types.php and core/taxonomies.php.
 */

if (!defined('ABSPATH')) exit;

/**
 * One-time repair: clear WordPress's cached parent/child hierarchy for
 * landing_page_groups, which older versions of the get_terms sort filter
 * below corrupted. WordPress rebuilds it correctly on the next request.
 * Safe to leave in; it only runs once.
 */
add_action('init', function() {
    if (get_option('ivy_lpg_hierarchy_repaired') === '1') return;
    delete_option('landing_page_groups_children');
    update_option('ivy_lpg_hierarchy_repaired', '1', false);
});

/**
 * UI CUSTOMIZATION: STYLING & JAVASCRIPT OVERRIDES
 */
add_action('admin_head', function() {
    $screen = get_current_screen();
    if ($screen && $screen->taxonomy === 'landing_page_groups') {
        ?>
        <style>
            .term-description-wrap, .term-slug-wrap,
            .inline-edit-col .term-slug-wrap,
            .inline-edit-row-taxonomy .inline-edit-col .form-field.term-slug-wrap { display: none !important; }
            input[name="group_order"] { width: 60px !important; text-align: center; }
            #ivy-filter-group { display: inline-block; margin-left: 10px; padding-left: 10px; border-left: 1px solid #ccc; vertical-align: middle; }
            .ivy-quick-edit-field { margin-top: 10px; display: block; }
            .ivy-quick-edit-field span.title { font-weight: 600; min-width: 80px; display: inline-block; }
        </style>
        <?php
    }
});

add_action('admin_footer', function() {
    $screen = get_current_screen();
    if ($screen && $screen->taxonomy === 'landing_page_groups') {
        $selected_dept = $_GET['filter_department'] ?? '';
        $pages = ivy_get_department_pages();
        $dept_map = ivy_group_department_map();
        ?>
        <script>
        jQuery(document).ready(function($) {
            // 1. Move Sidebar Fields
            $('.form-field.term-group-order-wrap').insertAfter('.form-field.term-department-wrap');

            // 2. Inject Filter
            if ($('.tablenav.top .actions').length && !$('#ivy-filter-group').length) {
                var filterHtml = '<div id="ivy-filter-group">';
                filterHtml += '<select id="ivy-dept-filter" style="vertical-align: middle;">';
                filterHtml += '<option value="">All Departments</option>';
                <?php foreach ($pages as $page): ?>
                filterHtml += '<option value="<?php echo esc_attr($page->post_title); ?>" <?php echo ($selected_dept === $page->post_title) ? "selected" : ""; ?>><?php echo esc_js($page->post_title); ?></option>';
                <?php endforeach; ?>
                filterHtml += '</select>';
                filterHtml += '<button type="button" id="ivy-filter-btn" class="button" style="margin-left:5px; vertical-align: middle;">Filter</button>';
                filterHtml += '</div>';
                $('.tablenav.top .actions').last().append(filterHtml);
                $('#ivy-filter-btn').on('click', function() {
                    var url = new URL(window.location.href);
                    var dept = $('#ivy-dept-filter').val();
                    if (dept) url.searchParams.set('filter_department', dept); else url.searchParams.delete('filter_department');
                    window.location.href = url.toString();
                });
            }

            // 3. Robust Quick Edit Override
            if (typeof inlineEditTax !== 'undefined') {
                var wp_inline_edit = inlineEditTax.edit;
                inlineEditTax.edit = function(id) {
                    wp_inline_edit.apply(this, arguments);
                    var tag_id   = (typeof(id) === 'object') ? $(id).closest('tr').attr('id').replace('tag-', '') : id;
                    var $row     = $('#tag-' + tag_id);
                    var $editRow = $('#edit-' + tag_id);
                    var dept     = $row.find('.ivy-column-dept').text().trim();
                    var order    = $row.find('.ivy-column-order').text().trim();
                    if (dept === '—') dept = '';
                    $editRow.find('select[name="department"]').val(dept);
                    $editRow.find('input[name="group_order"]').val(order);
                    return false;
                };
            }

            // 4. Parent dropdown: pick a Department first, then only show parents from that department
            (function() {
                var deptMap = <?php echo wp_json_encode($dept_map); ?>;
                var $form   = $('#addtag').length ? $('#addtag') : $('#edittag');
                var $parent = $form.find('#parent');
                var $dept   = $form.find('select[name="department"]');
                if (!$parent.length || !$dept.length) return;

                // Department (and Order, which follows it) directly above Parent
                $dept.closest('.form-field').insertBefore($parent.closest('.form-field'));
                $('.form-field.term-group-order-wrap').insertAfter($dept.closest('.form-field'));

                var $hint = $('<p class="description ivy-parent-hint"></p>').insertAfter($parent);

                function filterParents() {
                    var dept = $dept.val() || '', visible = 0;
                    $parent.find('option').each(function() {
                        var id = $(this).val();
                        if (id === '-1' || id === '') return; // always keep "None"
                        var match = dept !== '' && (deptMap[id] || '') === dept;
                        $(this).toggle(match).prop('disabled', !match);
                        if (match) visible++;
                    });
                    if ($parent.find('option:selected').prop('disabled')) $parent.val('-1');

                    if (!dept)         $hint.text('Choose a Department first to see its parent groups.');
                    else if (!visible) $hint.text('No groups in ' + dept + ' yet. This will be a top-level group.');
                    else               $hint.text('Showing ' + visible + ' group' + (visible === 1 ? '' : 's') + ' in ' + dept + '.');
                }
                $dept.on('change', filterParents);
                filterParents();

                // After an AJAX "Add New Group", WP adds the new term to the Parent list;
                // tag it with the department it was created under, then re-filter.
                $(document).ajaxComplete(function(e, xhr, settings) {
                    if (!settings || typeof settings.data !== 'string' || settings.data.indexOf('action=add-tag') === -1) return;
                    setTimeout(function() {
                        $parent.find('option').each(function() {
                            var id = $(this).val();
                            if (id !== '-1' && id !== '' && !(id in deptMap)) deptMap[id] = $dept.val() || '';
                        });
                        filterParents();
                    }, 50);
                });
            })();
        });
        </script>
        <?php
    }
});

/**
 * 3. FIELD RENDERING
 */
if (!function_exists('ivy_render_custom_taxonomy_fields')):
function ivy_render_custom_taxonomy_fields($term = null) {
    $department = ($term && is_object($term)) ? get_term_meta($term->term_id, 'department', true)        : '';
    $order      = ($term && is_object($term)) ? get_term_meta($term->term_id, 'group_order', true)       : '0';
    $raw        = ($term && is_object($term)) ? get_term_meta($term->term_id, 'visibility_roles', true)  : [];
    $vis_roles  = is_array($raw) ? $raw : [];
    $pages      = ivy_get_department_pages();

    $all_roles = ivy_audience_choices(); // departments + roles

    if (!$term) { ?>
        <div class="form-field term-department-wrap">
            <label>Department</label>
            <select name="department">
                <option value="">None</option>
                <?php foreach ($pages as $page): ?>
                    <option value="<?php echo esc_attr($page->post_title); ?>"><?php echo esc_html($page->post_title); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-field term-group-order-wrap">
            <label>Order</label>
            <input type="number" name="group_order" value="0">
        </div>
        <div class="form-field term-visibility-wrap">
            <label>Visible To</label>
            <select name="visibility_roles[]" multiple style="min-height:100px;">
                <?php foreach ($all_roles as $slug => $name): ?>
                    <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($name); ?></option>
                <?php endforeach; ?>
            </select>
            <p class="description">Hold Ctrl/Cmd to select multiple. Leave blank to show to everyone.</p>
        </div>
    <?php } else { ?>
        <tr class="form-field term-department-wrap">
            <th scope="row"><label>Department</label></th>
            <td>
                <select name="department">
                    <option value="">None</option>
                    <?php foreach ($pages as $page): ?>
                        <option value="<?php echo esc_attr($page->post_title); ?>" <?php selected($department, $page->post_title); ?>><?php echo esc_html($page->post_title); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
        <tr class="form-field term-group-order-wrap">
            <th scope="row"><label>Order</label></th>
            <td><input type="number" name="group_order" value="<?php echo esc_attr($order); ?>"></td>
        </tr>
        <tr class="form-field term-visibility-wrap">
            <th scope="row"><label>Visible To</label></th>
            <td>
                <select name="visibility_roles[]" multiple style="min-height:100px;">
                    <?php foreach ($all_roles as $slug => $name): ?>
                        <option value="<?php echo esc_attr($slug); ?>" <?php echo in_array($slug, $vis_roles) ? 'selected' : ''; ?>>
                            <?php echo esc_html($name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <p class="description">Hold Ctrl/Cmd to select multiple. Leave blank to show to everyone.</p>
            </td>
        </tr>
    <?php }
}
endif;
add_action('landing_page_groups_add_form_fields',  'ivy_render_custom_taxonomy_fields', 1);
add_action('landing_page_groups_edit_form_fields', 'ivy_render_custom_taxonomy_fields', 1);

add_action('quick_edit_custom_box', function($col, $screen, $tax) {
    if ($tax !== 'landing_page_groups' || $col !== 'department') return;
    $pages     = ivy_get_department_pages();
    $all_roles = ivy_audience_choices(); // departments + roles
    ?>
    <fieldset class="inline-edit-col-left">
        <div class="inline-edit-col">
            <label class="ivy-quick-edit-field">
                <span class="title">Department</span>
                <select name="department">
                    <option value="">None</option>
                    <?php foreach ($pages as $page): ?>
                        <option value="<?php echo esc_attr($page->post_title); ?>"><?php echo esc_html($page->post_title); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="ivy-quick-edit-field">
                <span class="title">Group Order</span>
                <input type="number" name="group_order" value="0">
            </label>
            <label class="ivy-quick-edit-field">
                <span class="title">Visible To</span>
                <select name="visibility_roles[]" multiple style="min-height:80px; width:100%;">
                    <?php foreach ($all_roles as $slug => $name): ?>
                        <option value="<?php echo esc_attr($slug); ?>"><?php echo esc_html($name); ?></option>
                    <?php endforeach; ?>
                </select>
                <span style="font-size:11px; color:#666;">Leave blank for everyone.</span>
            </label>
        </div>
    </fieldset>
    <?php
}, 10, 3);

/**
 * 4. SAVING & COLUMN LOGIC
 */
add_action('created_landing_page_groups', 'ivy_save_group_meta');
add_action('edited_landing_page_groups',  'ivy_save_group_meta');
function ivy_save_group_meta($term_id) {
    if (isset($_POST['department']))  update_term_meta($term_id, 'department',  sanitize_text_field($_POST['department']));
    if (isset($_POST['group_order'])) update_term_meta($term_id, 'group_order', intval($_POST['group_order']));

    if (isset($_POST['visibility_roles'])) {
        update_term_meta($term_id, 'visibility_roles', array_map('sanitize_text_field', (array) $_POST['visibility_roles']));
    } else {
        // Nothing selected = visible to everyone
        update_term_meta($term_id, 'visibility_roles', []);
    }
}

add_action('load-edit-tags.php', function() {
    if (isset($_GET['message']) && $_GET['message'] == 3 && isset($_GET['taxonomy']) && $_GET['taxonomy'] == 'landing_page_groups') {
        wp_safe_redirect(admin_url('edit-tags.php?taxonomy=landing_page_groups'));
        exit;
    }
});

add_filter('manage_edit-landing_page_groups_columns', function($columns) {
    return [
        'cb'          => $columns['cb'],
        'name'        => $columns['name'],
        'group_order' => 'Order',
        'posts'       => $columns['posts'],
    ];
});

add_filter('manage_landing_page_groups_custom_column', function($content, $col, $tid) {
    if ($col === 'department') {
        $val = get_term_meta($tid, 'department', true);
        return '<span class="ivy-column-dept">' . ($val ?: '—') . '</span>';
    }
    if ($col === 'group_order') {
        $val = get_term_meta($tid, 'group_order', true);
        return '<span class="ivy-column-order">' . ($val ?: '0') . '</span>';
    }
    return $content;
}, 10, 3);

add_filter('manage_edit-landing_page_groups_sortable_columns', function($sortable) {
    $sortable['group_order'] = 'group_order';
    return $sortable;
});

/**
 * 5. TAXONOMY LIST ORDERING
 * Default: department alphabetically, then group name alphabetically.
 * Column-click sorting (department, group_order) layered on top.
 * Also handles admin department filter on the taxonomy list screen.
 */
// Sort Department Page Groups by department meta then name, using PHP after query
add_filter('get_terms', function($terms, $taxonomies, $args) {
    if (!is_array($terms) || empty($terms)) return $terms;
    if (!in_array('landing_page_groups', (array)$taxonomies)) return $terms;
    if (!is_admin()) return $terms;
    if (!empty($_GET['orderby'])) return $terms;
    // Only sort full term-object lists. WordPress also calls get_terms with
    // fields => 'id=>parent' to build the cached parent/child hierarchy
    // (landing_page_groups_children); usort() would throw away those
    // term-ID keys and corrupt the cache, which breaks include_children
    // (parent groups with only sub-group content vanish from the front page).
    if (($args['fields'] ?? 'all') !== 'all') return $terms;

    usort($terms, function($a, $b) {
        if (!isset($a->term_id) || !isset($b->term_id)) return 0;
        $dept_a = get_term_meta($a->term_id, 'department', true) ?: 'ZZZZZ';
        $dept_b = get_term_meta($b->term_id, 'department', true) ?: 'ZZZZZ';
        $cmp = strcmp($dept_a, $dept_b);
        if ($cmp !== 0) return $cmp;
        return strcmp($a->name, $b->name);
    });

    return $terms;
}, 10, 3);

// Also hook get_terms_args to set meta_key orderby BEFORE the query runs
add_filter('get_terms_args', function($args, $taxonomies) {
    global $pagenow;
    if (!in_array('landing_page_groups', (array)$taxonomies)) return $args;
    if (!is_admin()) return $args;
    if (($pagenow ?? '') !== 'edit-tags.php') return $args;
    if (!empty($_GET['orderby'])) return $args;
    if (($args['fields'] ?? 'all') !== 'all') return $args; // leave WP's hierarchy/ID lookups alone

    $args['meta_key']  = 'department';
    $args['orderby']   = 'meta_value';
    $args['order']     = 'ASC';

    return $args;
}, 10, 2);

// Keep department filter (filter_department) working via terms_clauses JOIN
add_filter('terms_clauses', function($clauses, $taxonomies, $args) {
    global $wpdb, $pagenow;

    if (!in_array('landing_page_groups', $taxonomies)) return $clauses;
    if (!is_admin()) return $clauses;
    if ($pagenow !== 'edit-tags.php') return $clauses;
    if (($_GET['taxonomy'] ?? '') !== 'landing_page_groups') return $clauses;
    if (empty($_GET['filter_department'])) return $clauses;
    if (($args['fields'] ?? 'all') !== 'all') return $clauses; // don't restrict WP's hierarchy/ID lookups to one department

    $dept = sanitize_text_field($_GET['filter_department']);
    $clauses['join'] .= $wpdb->prepare(
        " JOIN {$wpdb->termmeta} AS tm_dept_f ON (t.term_id = tm_dept_f.term_id AND tm_dept_f.meta_key = 'department' AND tm_dept_f.meta_value = %s)",
        $dept
    );

    return $clauses;
}, 10, 3);


/**
 * 6. FILTER DROPDOWN: Filter Posts by Department Page Group
 * Terms grouped by department via <optgroup>.
 * Includes "No Group Assigned" option to find unassigned posts.
 */
add_action('restrict_manage_posts', function($post_type) {
    if (!in_array($post_type, ['external_link', 'page'], true)) return;

    $taxonomy = 'landing_page_groups';
    $selected = $_GET[$taxonomy] ?? '';
    $terms    = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);

    if (empty($terms) || is_wp_error($terms)) return;

    $grouped = [];
    foreach ($terms as $term) {
        $dept = get_term_meta($term->term_id, 'department', true) ?: '— No Department —';
        $grouped[$dept][] = $term;
    }
    ksort($grouped);

    echo '<select name="' . esc_attr($taxonomy) . '" id="' . esc_attr($taxonomy) . '" class="postform">';
    echo '<option value="">All Department Page Groups</option>';
    echo '<option value="ivy_no_group"' . selected($selected, 'ivy_no_group', false) . '>— No Group Assigned —</option>';
    foreach ($grouped as $dept_label => $dept_terms) {
        echo '<optgroup label="' . esc_attr($dept_label) . '">';
        foreach ($dept_terms as $term) {
            printf('<option value="%s"%s>%s</option>', esc_attr($term->slug), selected($selected, $term->slug, false), esc_html($term->name));
        }
        echo '</optgroup>';
    }
    echo '</select>';
});

/**
 * 6b. Handle "No Group Assigned" filter in post list queries.
 */
add_action('pre_get_posts', function($query) {
    if (!is_admin() || !$query->is_main_query()) return;
    $selected = $_GET['landing_page_groups'] ?? '';
    if ($selected !== 'ivy_no_group') return;

    $query->set('landing_page_groups', '');
    $assigned_ids = get_posts([
        'post_type'      => $query->get('post_type') ?: 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'tax_query'      => [['taxonomy' => 'landing_page_groups', 'operator' => 'EXISTS']],
    ]);
    if (!empty($assigned_ids)) {
        $existing = (array) $query->get('post__not_in');
        $query->set('post__not_in', array_unique(array_merge($existing, $assigned_ids)));
    }
});

/**
 * 6c. FILTER DROPDOWN: Filter Posts by Tag, with a "— No Tags —" option.
 * Quick link (same effect, no dropdown needed): /wp-admin/edit.php?post_type=post&no_tags=1
 */
add_action('restrict_manage_posts', function($post_type) {
    if ($post_type !== 'post') return;

    $selected      = $_GET['tag'] ?? '';
    $no_tags       = !empty($_GET['no_tags']);
    $terms         = get_terms(['taxonomy' => 'post_tag', 'hide_empty' => false]);
    if (is_wp_error($terms)) return;

    // "— No Tags —" is NOT submitted as tag=ivy_no_tag. WordPress parses the
    // 'tag' query var into a real taxonomy lookup before our own code ever
    // runs, so a fake slug like that locks in an unmatchable-term filter we
    // can't reliably undo afterward. Instead, the option below is rewritten
    // by JS at submit time into the already-working no_tags=1 parameter,
    // which WordPress never touches -- so our own pre_get_posts handler is
    // the only thing that ever interprets it.
    echo '<select name="tag" id="filter-by-tag" class="postform">';
    echo '<option value="">All Tags</option>';
    echo '<option value="ivy_no_tag"' . selected($no_tags, true, false) . '>— No Tags —</option>';
    foreach ($terms as $term) {
        printf('<option value="%s"%s>%s</option>', esc_attr($term->slug), selected($selected, $term->slug, false), esc_html($term->name));
    }
    echo '</select>';
    echo '<input type="hidden" name="no_tags" id="ivy-no-tags-input" value="' . ($no_tags ? '1' : '') . '">';
    ?>
    <script>
    (function() {
        var form = document.getElementById('posts-filter');
        var sel  = document.getElementById('filter-by-tag');
        var flag = document.getElementById('ivy-no-tags-input');
        if (!form || !sel || !flag) return;
        form.addEventListener('submit', function() {
            if (sel.value === 'ivy_no_tag') {
                flag.value = '1';
                sel.value  = '';
            } else {
                flag.value = '';
            }
        });
    })();
    </script>
    <?php
});

/**
 * 6d. Handle "— No Tags —" (dropdown) and ?no_tags=1 (URL) filters.
 * Uses post__not_in against tagged IDs rather than a tax_query NOT EXISTS
 * clause — WordPress merges a pre_get_posts tax_query with the one it
 * already auto-built from the 'tag' query var instead of replacing it,
 * which produced an always-empty result. post__not_in sidesteps that
 * entirely (same technique 6b above uses for "No Group Assigned").
 */
add_action('pre_get_posts', function($query) {
    if (!is_admin() || !$query->is_main_query()) return;
    $wants_no_tags = (($_GET['tag'] ?? '') === 'ivy_no_tag') || !empty($_GET['no_tags']);
    if (!$wants_no_tags) return;

    // Clearing the 'tag' query var here is not enough on its own: WordPress
    // already parsed it into a WP_Tax_Query object (matching a term slug
    // "ivy_no_tag" that doesn't exist -> zero results) during parse_query(),
    // which runs before pre_get_posts. That already-built tax_query keeps
    // applying to the query unless we reset it directly, so do that here.
    $query->set('tag', '');
    $query->set('tax_query', []);
    $query->tax_query = new WP_Tax_Query([]);

    $tagged_ids = get_posts([
        'post_type'      => $query->get('post_type') ?: 'post',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'tax_query'      => [['taxonomy' => 'post_tag', 'operator' => 'EXISTS']],
    ]);
    if (!empty($tagged_ids)) {
        $existing = (array) $query->get('post__not_in');
        $query->set('post__not_in', array_unique(array_merge($existing, $tagged_ids)));
    }
});

/**
 * 6e. Add a "— No Category —" option to WordPress's native Category filter
 * dropdown on the Posts list, handled the same post__not_in way 6c/6d above
 * handle "No Tags". Needed because Category was unregistered for Posts for
 * a while, so some existing posts have zero category term relationships at
 * all (not even the default "Uncategorized" term) — a state the native
 * dropdown, which only lists real terms, has no way to select for.
 * Quick link (same effect, no dropdown needed): /wp-admin/edit.php?post_type=post&no_category=1
 */
add_action('restrict_manage_posts', function($post_type) {
    if ($post_type !== 'post') return;

    $no_category = !empty($_GET['no_category']);
    echo '<input type="hidden" name="no_category" id="ivy-no-category-input" value="' . ($no_category ? '1' : '') . '">';
    ?>
    <script>
    (function() {
        var sel = document.getElementById('cat');
        if (!sel) return;
        var opt = document.createElement('option');
        opt.value = 'ivy_no_category';
        opt.textContent = '— No Category —';
        <?php if ($no_category): ?>opt.selected = true;<?php endif; ?>
        sel.appendChild(opt);

        var form = sel.closest('form');
        var flag = document.getElementById('ivy-no-category-input');
        if (!form || !flag) return;
        form.addEventListener('submit', function() {
            if (sel.value === 'ivy_no_category') {
                flag.value = '1';
                sel.value  = '';
            } else {
                flag.value = '';
            }
        });
    })();
    </script>
    <?php
});

/**
 * 6f. Handle the "— No Category —" (dropdown) and ?no_category=1 (URL) filters.
 * Uses post__not_in against categorized IDs rather than a tax_query NOT
 * EXISTS clause, same technique 6d uses for "No Tags" and 6b uses for
 * "No Group Assigned".
 */
add_action('pre_get_posts', function($query) {
    if (!is_admin() || !$query->is_main_query()) return;
    if (empty($_GET['no_category'])) return;

    // The native dropdown submits a numeric term ID as 'cat'; WordPress has
    // already parsed that into the query's tax_query by this point, so it
    // needs clearing the same way 6d clears the 'tag' var for "No Tags".
    $query->set('cat', '');
    $query->set('tax_query', []);
    $query->tax_query = new WP_Tax_Query([]);

    $categorized_ids = get_posts([
        'post_type'      => $query->get('post_type') ?: 'post',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'tax_query'      => [['taxonomy' => 'category', 'operator' => 'EXISTS']],
    ]);
    if (!empty($categorized_ids)) {
        $existing = (array) $query->get('post__not_in');
        $query->set('post__not_in', array_unique(array_merge($existing, $categorized_ids)));
    }
});

/**
 * 7. COLUMN DISPLAY: Show "Department - Name" in admin taxonomy columns
 */
add_filter('term_name', function($term_name, $term) {
    if (is_admin() && isset($term->taxonomy) && $term->taxonomy === 'landing_page_groups') {
        $department = get_term_meta($term->term_id, 'department', true);
        $prefix     = $department ? esc_html($department) . ' - ' : '';

        // If this term has a parent, prepend parent name too
        if (!empty($term->parent)) {
            $parent = get_term($term->parent, 'landing_page_groups');
            if ($parent && !is_wp_error($parent)) {
                return $prefix . esc_html($parent->name) . ' &rsaquo; ' . $term_name;
            }
        }

        if ($prefix) {
            return $prefix . $term_name;
        }
    }
    return $term_name;
}, 10, 2);

/**
 * 8. CHECKBOX DISPLAY: Show "Department - Name" in post edit sidebar
 */
add_filter('wp_terms_checklist_args', function($args, $post_id) {
    if (isset($args['taxonomy']) && $args['taxonomy'] === 'landing_page_groups') {
        $args['walker'] = new Ivy_Department_Groups_Walker();
    }
    return $args;
}, 10, 2);

class Ivy_Department_Groups_Walker extends Walker {
    public $tree_type = 'category';
    public $db_fields = ['parent' => 'parent', 'id' => 'term_id'];

    public function start_el(&$output, $term, $depth = 0, $args = [], $id = 0) {
        $taxonomy              = !empty($args['taxonomy']) ? $args['taxonomy'] : 'category';
        $name                  = 'tax_input[' . $taxonomy . ']';
        $args['popular_cats']  = !empty($args['popular_cats'])  ? $args['popular_cats']  : [];
        $args['selected_cats'] = !empty($args['selected_cats']) ? $args['selected_cats'] : [];
        $class                 = in_array($term->term_id, $args['popular_cats']) ? ' class="popular-category"' : '';
        $department            = get_term_meta($term->term_id, 'department', true);
        $display_name          = $department ? esc_html($department) . ' - ' . esc_html($term->name) : esc_html($term->name);

        $output .= "\n<li id='{$taxonomy}-{$term->term_id}'$class>" .
            '<label class="selectit"><input value="' . $term->term_id . '" type="checkbox" name="' . $name . '[]" id="in-' . $taxonomy . '-' . $term->term_id . '"' .
            checked(in_array($term->term_id, $args['selected_cats']), true, false) .
            disabled(empty($args['disabled']), false, false) . ' /> ' .
            $display_name . '</label>';
    }
}

// =============================================================================
// 9. DOC ADMIN DIRECTORY
// Shortcode: [ivy_doc_admins]
// Displays users who hold both a department role AND a documentation role,
// grouped by department in a card grid.
//
// Usage:
//   [ivy_doc_admins]
//   [ivy_doc_admins show_email="true" show_role="true"]
//   [ivy_doc_admins cache="600"]
// =============================================================================

add_shortcode('ivy_doc_admins', function($atts) {
    if (is_admin()) return '';

    $a = shortcode_atts([
        'show_email' => 'false',
        'show_role'  => 'false',
        'cache'      => 300,
    ], $atts);

    $show_email = filter_var($a['show_email'], FILTER_VALIDATE_BOOLEAN);
    $show_role  = filter_var($a['show_role'],  FILTER_VALIDATE_BOOLEAN);
    $cache_ttl  = absint($a['cache']);

    // Department roles in display order
    $dept_roles = [
        'training'      => 'Training',
        'finance'       => 'Finance',
        'programming'   => 'Programming',
        'trash_billing' => 'Trash & Billing',
        'trash-billing' => 'Trash & Billing',
        'admin'         => 'Admin',
        'sales'         => 'Sales',
        'tech'          => 'Tech',
        'data'          => 'Data',
        'testing'       => 'Testing',
        'ico'           => 'ICO',
        'operations'    => 'Operations',
        'marketing'     => 'Marketing',
        'documentation' => 'Documentation',
    ];

    // Canonical display order (deduped)
    $dept_order = [];
    foreach ($dept_roles as $slug => $label) {
        if (!in_array($label, $dept_order)) {
            $dept_order[$label] = $label;
        }
    }

    $doc_roles = ['documentation_admin', 'documentation_editor', 'documentation_contributor'];

    $cache_key = 'ivy_doc_admins_' . md5(serialize($a));
    $grouped   = get_transient($cache_key);

    if ($grouped === false) {
        $all_users = get_users(['fields' => 'all']);
        $grouped   = [];

        foreach ($all_users as $user) {
            $roles        = (array) $user->roles;
            $has_doc_role = !empty(array_intersect($roles, $doc_roles));
            if (!$has_doc_role) continue;

            // Find which department role(s) this user has
            foreach ($roles as $role) {
                $role_normalized = str_replace('-', '_', $role);
                if (isset($dept_roles[$role]) || isset($dept_roles[$role_normalized])) {
                    $dept_label = $dept_roles[$role] ?? $dept_roles[$role_normalized];

                    // Find their doc role label
                    $doc_role_label = '';
                    if ($show_role) {
                        $role_labels = [
                            'documentation_admin'       => 'Doc Admin',
                            'documentation_editor'      => 'Doc Editor',
                            'documentation_contributor' => 'Doc Contributor',
                        ];
                        foreach ($doc_roles as $dr) {
                            if (in_array($dr, $roles)) {
                                $doc_role_label = $role_labels[$dr] ?? $dr;
                                break;
                            }
                        }
                    }

                    $grouped[$dept_label][] = [
                        'name'      => $user->display_name,
                        'email'     => $user->user_email,
                        'doc_role'  => $doc_role_label,
                        'avatar'    => get_avatar_url($user->ID, ['size' => 48]),
                    ];
                    break; // Only assign user to first matching dept
                }
            }
        }

        // Sort users within each department alphabetically
        foreach ($grouped as $dept => &$users) {
            usort($users, fn($a, $b) => strcmp($a['name'], $b['name']));
        }
        unset($users);

        set_transient($cache_key, $grouped, $cache_ttl);
    }

    if (empty($grouped)) {
        return '<p>No documentation admins found.</p>';
    }

    // Sort departments by canonical order
    $sorted = [];
    foreach ($dept_order as $label) {
        if (isset($grouped[$label])) {
            $sorted[$label] = $grouped[$label];
        }
    }
    // Append any remaining departments not in canonical list
    foreach ($grouped as $label => $users) {
        if (!isset($sorted[$label])) {
            $sorted[$label] = $users;
        }
    }

    ob_start();
    echo '<div class="card">';
    echo '<div class="card-header"><h3>Documentation Contacts</h3></div>';
    foreach ($sorted as $dept_label => $users) {
        echo '<div style="font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:0.8px; color:#888; margin:12px 0 4px;">' . esc_html($dept_label) . '</div>';
        foreach ($users as $u) {
            echo '<div style="display:flex; align-items:center; gap:8px; padding:3px 0;">';
            echo '<img src="' . esc_url($u['avatar']) . '" width="24" height="24" style="border-radius:50%; flex-shrink:0;" alt="">';
            echo '<span style="font-size:0.9rem;">' . esc_html($u['name']) . '</span>';
            if ($show_role && $u['doc_role'])  echo '<span style="font-size:0.8rem; color:#888;"> &middot; ' . esc_html($u['doc_role']) . '</span>';
            if ($show_email && $u['email'])    echo ' <a href="mailto:' . esc_attr($u['email']) . '" style="font-size:0.8rem; color:var(--ivy-action,#0073aa); margin-left:4px;">' . esc_html($u['email']) . '</a>';
            echo '</div>';
        }
    }
    echo '</div>';

    return ob_get_clean();
});

// Clear doc admin cache when a user's profile is updated
add_action('profile_update', function($user_id) {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_ivy_doc_admins_%' OR option_name LIKE '_transient_timeout_ivy_doc_admins_%'");
});

// =============================================================================
// EXCLUDED PAGES SETTINGS
// IvyWeb Settings > Landing Pages > Excluded Pages
// =============================================================================

/**
 * term_id => department for every Department Page Group. Used to filter the
 * Parent dropdown by department. Queried directly so the list screen's own
 * department sort/filter hooks on get_terms don't drop any terms.
 * Groups with no department inherit their nearest ancestor's.
 */
function ivy_group_department_map() {
    global $wpdb;
    $rows = $wpdb->get_results(
        "SELECT tt.term_id, tt.parent, tm.meta_value AS dept
           FROM {$wpdb->term_taxonomy} tt
      LEFT JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = 'department'
          WHERE tt.taxonomy = 'landing_page_groups'"
    );
    $parents = [];
    $depts   = [];
    foreach ($rows as $r) {
        $parents[(int) $r->term_id] = (int) $r->parent;
        $depts[(int) $r->term_id]   = (string) $r->dept;
    }
    $map = [];
    foreach ($depts as $id => $dept) {
        $cur = $id; $guard = 0;
        while ($dept === '' && !empty($parents[$cur]) && $guard++ < 20) {
            $cur  = $parents[$cur];
            $dept = $depts[$cur] ?? '';
        }
        $map[$id] = $dept;
    }
    return $map;
}

/**
 * Returns pages excluding any set in the excluded pages option.
 */
function ivy_get_department_pages() {
    $excluded = get_option('ivy_excluded_dept_pages', []);
    $all      = get_pages(['post_status' => 'publish', 'sort_column' => 'post_title', 'sort_order' => 'ASC']);
    return array_filter($all, function($p) use ($excluded) {
        return !in_array($p->ID, (array) $excluded);
    });
}

/**
 * Settings page render.
 */
function ivyweb_excluded_pages_settings_page() {
    if (isset($_POST['ivyweb_excluded_nonce']) && wp_verify_nonce($_POST['ivyweb_excluded_nonce'], 'ivyweb_save_excluded_pages')) {
        $ids = array_map('intval', (array) ($_POST['ivy_excluded_dept_pages'] ?? []));
        update_option('ivy_excluded_dept_pages', $ids);
        echo '<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>';
    }

    $excluded = get_option('ivy_excluded_dept_pages', []);
    $all      = get_pages(['post_status' => 'publish', 'sort_column' => 'post_title', 'sort_order' => 'ASC']);
    ?>
    <div class="wrap" style="max-width:700px;">
        <h1>Department Page Groups — Excluded Pages</h1>
        <p>Pages checked below will not appear in the Department dropdown when adding or editing groups.</p>
        <form method="post" style="margin-top:20px;">
            <?php wp_nonce_field('ivyweb_save_excluded_pages', 'ivyweb_excluded_nonce'); ?>
            <div style="background:#fff;border:1px solid #e0e0e0;border-radius:8px;padding:20px;max-height:400px;overflow-y:auto;">
                <?php foreach ($all as $page): ?>
                <label style="display:flex;align-items:center;gap:8px;margin-bottom:8px;font-size:13px;cursor:pointer;">
                    <input type="checkbox" name="ivy_excluded_dept_pages[]"
                        value="<?php echo $page->ID; ?>"
                        <?php checked(in_array($page->ID, (array) $excluded)); ?>>
                    <?php echo esc_html($page->post_title); ?>
                    <span style="color:#999;font-size:11px;">(ID: <?php echo $page->ID; ?>)</span>
                </label>
                <?php endforeach; ?>
            </div>
            <?php submit_button('Save Settings'); ?>
        </form>
    </div>
    <?php
}

// Moved from IvyWeb Settings to Department Pages (the renamed core Pages
// menu, 'edit.php?post_type=page' — see core/settings.php), 2026-09-22.
add_action('admin_menu', function() {
    add_submenu_page(
        'edit.php?post_type=page',
        'Excluded Department Pages',
        'Excluded Dept Pages',
        'ivy_admin_access',
        'ivyweb-excluded-pages',
        'ivyweb_excluded_pages_settings_page'
    );
}, 14);