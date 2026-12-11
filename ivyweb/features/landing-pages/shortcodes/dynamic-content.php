<?php
/**
 * Shortcode: [dynamic_all_content]
 * Also registers the external_link metabox and save hook.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('dynamic_all_content', function($atts) {
    if (is_admin()) return '<div style="padding:10px; border:1px dashed #ccc;">Dynamic Content Preview</div>';

    $a = shortcode_atts([
        'prefix'       => '',
        'department'   => '',
        'hide_prefix'  => true,
        'max_items'    => 10,
        'custom_order' => '',
    ], $atts);

    if ($a['department']) {
        $all_terms = get_terms(['taxonomy' => 'landing_page_groups', 'hide_empty' => false]);
        $groups    = [];
        foreach ($all_terms as $term) {
            if (get_term_meta($term->term_id, 'department', true) === $a['department']) {
                $groups[] = $term;
            }
        }
    } elseif ($a['prefix']) {
        $groups = get_terms(['taxonomy' => 'landing_page_groups', 'name__like' => $a['prefix'], 'hide_empty' => false]);
    } else {
        return '';
    }

    if (is_wp_error($groups) || empty($groups) || !is_array($groups)) return '';

    // Filter out groups with no content AND groups the current user can't see
    $user_roles = is_user_logged_in() ? ivy_user_audience_tokens() : []; // roles + departments
    $groups = array_filter($groups, function($term) use ($user_roles) {
        // Visibility check — only restrict if meta is a non-empty array of role slugs
        $raw = get_term_meta($term->term_id, 'visibility_roles', true);
        $visibility_roles = is_array($raw) ? array_filter($raw) : [];
        if (!empty($visibility_roles) && empty(array_intersect($user_roles, $visibility_roles))) {
            return false;
        }
        // Content check — term->count only includes 'publish' posts; attachments use 'inherit'
        // so we do a direct query that covers all relevant post types and statuses.
        $count = (int) (new WP_Query([
            'post_type'      => ['page', 'external_link', 'post', 'attachment'],
            'post_status'    => ['publish', 'inherit'],
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'tax_query'      => [['taxonomy' => 'landing_page_groups', 'field' => 'term_id', 'terms' => $term->term_id, 'include_children' => true]],
        ]))->found_posts;
        return $count > 0;
    });
    $groups = array_values($groups);

    if (empty($groups)) return '';

    if (!empty($a['custom_order'])) {
        $desired_order = array_map('trim', explode(',', $a['custom_order']));
        usort($groups, function($a_term, $b_term) use ($desired_order) {
            $pos_a = array_search($a_term->name, $desired_order);
            if ($pos_a === false) $pos_a = array_search($a_term->slug, $desired_order);
            $pos_b = array_search($b_term->name, $desired_order);
            if ($pos_b === false) $pos_b = array_search($b_term->slug, $desired_order);
            $pos_a = ($pos_a === false) ? 999 : $pos_a;
            $pos_b = ($pos_b === false) ? 999 : $pos_b;
            return $pos_a - $pos_b;
        });
    } else {
        // Default: sort by group_order meta, then name as tiebreaker
        usort($groups, function($a_term, $b_term) {
            $order_a = (int) get_term_meta($a_term->term_id, 'group_order', true);
            $order_b = (int) get_term_meta($b_term->term_id, 'group_order', true);
            if ($order_a !== $order_b) return $order_a - $order_b;
            return strcmp($a_term->name, $b_term->name);
        });
    }

    // Separate top-level groups from child groups
    // Parent groups (term->parent == 0) that have children get special "drill-down" rendering
    $all_group_ids  = wp_list_pluck($groups, 'term_id');
    $parent_groups  = [];
    $child_groups   = [];
    $children_map   = []; // parent_id => [child terms]

    foreach ($groups as $term) {
        if ($term->parent == 0) {
            // Check if this term has any children within our groups list
            $kids = get_terms([
                'taxonomy'   => 'landing_page_groups',
                'hide_empty' => false,
                'parent'     => $term->term_id,
            ]);
            if (!is_wp_error($kids) && !empty($kids)) {
                $children_map[$term->term_id] = $kids;
                $parent_groups[] = $term;
            } else {
                $child_groups[] = $term; // no children, treat as normal
            }
        } else {
            $child_groups[] = $term;
        }
    }

    // Remove children of parent groups from child_groups
    // (they render inside the parent card, not standalone)
    $parent_child_ids = [];
    foreach ($children_map as $kids) {
        foreach ($kids as $kid) {
            $parent_child_ids[] = $kid->term_id;
        }
    }
    $child_groups = array_filter($child_groups, function($t) use ($parent_child_ids) {
        return !in_array($t->term_id, $parent_child_ids);
    });

    // Fetch posts for: normal groups, child groups, AND parent groups (direct assignments)
    $fetch_ids = array_merge(
        wp_list_pluck($child_groups, 'term_id'),
        $parent_child_ids,
        wp_list_pluck($parent_groups, 'term_id')
    );

    $grouped = [];
    if (!empty($fetch_ids)) {
        $q = new WP_Query([
            'post_type'      => ['page', 'external_link', 'post', 'attachment'],
            'post_status'    => ['publish', 'inherit'],
            'posts_per_page' => -1,
            'orderby'        => 'menu_order',
            'order'          => 'ASC',
            'tax_query'      => [['taxonomy' => 'landing_page_groups', 'field' => 'term_id', 'terms' => $fetch_ids]],
        ]);
        if ($q->have_posts()) {
            while ($q->have_posts()) {
                $q->the_post();
                $ts = wp_get_post_terms(get_the_ID(), 'landing_page_groups');
                if (is_array($ts)) {
                    foreach ($ts as $t) {
                        if (in_array($t->term_id, $fetch_ids)) {
                            $grouped[$t->term_id][] = $q->post;
                        }
                    }
                }
            }
            wp_reset_postdata();
        }
    }

    // Helper: render a single group's items as <li> elements
    $render_items = function($term_id, $max_items, $uid) use ($grouped, $a) {
        $psts = $grouped[$term_id] ?? [];
        if (!$psts) { echo '<li>No content.</li>'; return; }
        $c = 0;
        foreach ($psts as $p) {
            $c++;
            $post_type   = get_post_type($p);
            $is_external = ($post_type === 'external_link');
            $is_media    = ($post_type === 'attachment');
            $link_type   = get_post_meta($p->ID, '_external_link_type', true) ?: 'url';
            if ($is_external)  { $url = get_post_meta($p->ID, '_external_link_url', true); }
            elseif ($is_media) { $url = wp_get_attachment_url($p->ID); }
            else               { $url = get_permalink($p); }
            $hid = ($c > $max_items) ? ' class="hidden-item"' : '';
            echo "<li$hid>";
            if ($is_external && $link_type === 'shortcode') {
                echo do_shortcode($p->post_content);
            } else {
                $target = ($is_media || $is_external) ? " target='_blank' rel='noopener noreferrer'" : "";
                echo "<a href='" . esc_url($url) . "'$target style='color: var(--ivy-action);'>" . esc_html($p->post_title) . "</a>";
                if ($post_type !== 'post' && !empty($p->post_content)) {
                    echo "<div class='item-instructions' style='font-size:0.85em; color:#666; margin-top:4px;'>" . wp_kses_post($p->post_content) . "</div>";
                }
            }
            echo "</li>";
        }
    };

    // Unique wrapper ID for this shortcode instance (scopes JS)
    $wrapper_id = 'dac-' . uniqid();

    ob_start();
    // dac-wrapper uses display:contents so it's invisible to the parent CSS grid
    echo '<div id="' . esc_attr($wrapper_id) . '" class="dac-wrapper" style="display:contents;">';

    // --- MAIN VIEW ---
    // dac-main-view also uses display:contents when visible so cards flow into parent grid
    echo '<div class="dac-main-view" style="display:contents;">';

    // --- MAIN VIEW: single loop over sorted $groups ---
    // $groups is already sorted by group_order. Render each in order,
    // using the parent card style for groups with children, normal card otherwise.
    foreach ($groups as $g) {
        // Skip child terms — they render inside their parent card
        if (in_array($g->term_id, $parent_child_ids)) continue;

        $is_parent = isset($children_map[$g->term_id]);

        if ($is_parent) {
            $kids = $children_map[$g->term_id] ?? [];
            usort($kids, function($a, $b) {
                return (int)get_term_meta($a->term_id, 'group_order', true) - (int)get_term_meta($b->term_id, 'group_order', true);
            });
            $direct_posts = $grouped[$g->term_id] ?? [];
            $uid = 'dyn-' . uniqid();
            ?>
            <div class="card dac-parent-card" style="border-radius: var(--ivy-card-radius, 8px);">
                <div class="card-header"><h3><?php echo esc_html($g->name); ?></h3></div>
                <ul id="<?php echo $uid; ?>">
                    <?php foreach ($kids as $kid): ?>
                        <li>
                            <a href="#"
                               class="dac-drilldown-link"
                               data-wrapper="<?php echo esc_attr($wrapper_id); ?>"
                               data-group-id="<?php echo esc_attr($kid->term_id); ?>"
                               data-group-name="<?php echo esc_attr($kid->name); ?>"
                               style="color: var(--ivy-action); font-weight: 500;">
                                <?php echo esc_html($kid->name); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <?php if ($direct_posts): ?>
                        <?php $c = 0; foreach ($direct_posts as $p):
                            $c++;
                            $post_type   = get_post_type($p);
                            $is_external = ($post_type === 'external_link');
                            $is_media    = ($post_type === 'attachment');
                            $link_type   = get_post_meta($p->ID, '_external_link_type', true) ?: 'url';
                            if ($is_external)  { $url = get_post_meta($p->ID, '_external_link_url', true); }
                            elseif ($is_media) { $url = wp_get_attachment_url($p->ID); }
                            else               { $url = get_permalink($p); }
                            $hid = ($c > $a['max_items']) ? ' class="hidden-item"' : '';
                            echo "<li$hid>";
                            if ($is_external && $link_type === 'shortcode') {
                                echo do_shortcode($p->post_content);
                            } else {
                                $target = ($is_media || $is_external) ? " target='_blank' rel='noopener noreferrer'" : "";
                                echo "<a href='" . esc_url($url) . "'$target style='color: var(--ivy-action);'>" . esc_html($p->post_title) . "</a>";
                                if ($post_type !== 'post' && !empty($p->post_content)) {
                                    echo "<div class='item-instructions' style='font-size:0.85em; color:#666; margin-top:4px;'>" . wp_kses_post($p->post_content) . "</div>";
                                }
                            }
                            echo "</li>";
                        endforeach; ?>
                    <?php endif; ?>
                </ul>
                <?php if (count($direct_posts) > $a['max_items']): ?>
                    <button class="show-more-button" data-target-list="#<?php echo $uid; ?>"
                        style="background-color: var(--ivy-action); border-radius: var(--ivy-card-radius, 4px);">Show More</button>
                <?php endif; ?>
            </div>
            <?php
        } else {
            $psts  = $grouped[$g->term_id] ?? [];
            $title = $a['department'] ? $g->name : ($a['hide_prefix'] ? trim(str_ireplace([$a['prefix'] . ' ', $a['prefix'] . '-'], '', $g->name)) : $g->name);
            $uid   = 'dyn-' . uniqid();
            ?>
            <div class="card" style="border-radius: var(--ivy-card-radius, 8px);">
                <div class="card-header"><h3><?php echo esc_html($title); ?></h3></div>
                <ul id="<?php echo $uid; ?>">
                    <?php
                    if (!$psts) { echo '<li>No content.</li>'; }
                    else { $render_items($g->term_id, $a['max_items'], $uid); }
                    ?>
                </ul>
                <?php if (count($psts) > $a['max_items']): ?>
                    <button class="show-more-button" data-target-list="#<?php echo $uid; ?>"
                        style="background-color: var(--ivy-action); border-radius: var(--ivy-card-radius, 4px);">Show More</button>
                <?php endif; ?>
            </div>
            <?php
        }
    }

    echo '</div>'; // .dac-main-view

    // --- DRILL-DOWN VIEWS (one hidden div per child group) ---
    foreach ($parent_groups as $pg) {
        $kids = $children_map[$pg->term_id] ?? [];
        foreach ($kids as $kid) {
            $uid  = 'dyn-' . uniqid();
            $psts = $grouped[$kid->term_id] ?? [];
            ?>
            <div class="dac-detail-view"
                 data-group-id="<?php echo esc_attr($kid->term_id); ?>"
                 data-wrapper="<?php echo esc_attr($wrapper_id); ?>"
                 style="display:none; grid-column: 1 / -1;">
                <button class="dac-back-btn"
                    data-wrapper="<?php echo esc_attr($wrapper_id); ?>"
                    style="margin-bottom:16px; padding:6px 16px; background:var(--ivy-action); color:#fff; border:none; border-radius:var(--ivy-card-radius,4px); cursor:pointer; font-size:0.9rem;">
                    &larr; Back
                </button>
                <div class="card" style="border-radius: var(--ivy-card-radius, 8px);">
                    <div class="card-header"><h3><?php echo esc_html($kid->name); ?></h3></div>
                    <ul id="<?php echo $uid; ?>">
                        <?php
                        if (!$psts) { echo '<li>No content.</li>'; }
                        else { $render_items($kid->term_id, PHP_INT_MAX, $uid); }
                        ?>
                    </ul>
                    <?php // Never show "Show More" in detail view — all items always visible ?>
                </div>
            </div>
            <?php
        }
    }

    echo '</div>'; // .dac-wrapper

    // --- JS for drill-down swap ---
    ?>
    <script>
    (function() {
        function showGroup(groupId) {
            document.querySelectorAll('.dac-wrapper').forEach(function(wrapper) {
                var detail = wrapper.querySelector('.dac-detail-view[data-group-id="' + groupId + '"]');
                if (detail) {
                    wrapper.querySelector('.dac-main-view').style.display = 'none';
                    wrapper.querySelectorAll('.dac-detail-view').forEach(function(v) {
                        v.style.display = (v.dataset.groupId === groupId) ? 'block' : 'none';
                    });
                }
            });
        }

        function showMain(wrapper) {
            wrapper.querySelectorAll('.dac-detail-view').forEach(function(v) { v.style.display = 'none'; });
            wrapper.querySelector('.dac-main-view').style.display = 'contents';
        }

        // On page load, check hash and open matching group
        function applyHash() {
            var hash = window.location.hash.replace('#group-', '');
            if (hash) {
                showGroup(hash);
            }
        }

        document.addEventListener('click', function(e) {
            // Drill down
            var link = e.target.closest('.dac-drilldown-link');
            if (link) {
                e.preventDefault();
                var groupId = link.dataset.groupId;
                window.location.hash = 'group-' + groupId;
                showGroup(groupId);
            }
            // Back button
            var back = e.target.closest('.dac-back-btn');
            if (back) {
                var wrapper = document.getElementById(back.dataset.wrapper);
                if (!wrapper) return;
                history.replaceState(null, '', window.location.pathname + window.location.search);
                showMain(wrapper);
                wrapper.scrollIntoView({behavior: 'smooth', block: 'start'});
            }
        });

        // Handle browser back/forward
        window.addEventListener('hashchange', function() {
            var hash = window.location.hash.replace('#group-', '');
            if (hash) {
                showGroup(hash);
            } else {
                document.querySelectorAll('.dac-wrapper').forEach(function(wrapper) {
                    showMain(wrapper);
                });
            }
        });

        // Apply on load
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', applyHash);
        } else {
            applyHash();
        }
    })();
    </script>
    <?php
    return ob_get_clean();
});

/**
 * 2. ADMIN METABOXES: External Link Logic
 */
add_action('add_meta_boxes', function() {
    // Remove any duplicate/legacy metaboxes first
    remove_meta_box('ivy_link_config_top', 'external_link', 'advanced');
    remove_meta_box('ivy_link_config',     'external_link', 'normal');

    // Single clean metabox
    add_meta_box('ivy_link_meta', 'Link Settings', 'ivy_render_link_meta', 'external_link', 'normal', 'high');
}, 20);

function ivy_render_link_meta($post) {
    $url  = get_post_meta($post->ID, '_external_link_url',  true);
    $type = get_post_meta($post->ID, '_external_link_type', true) ?: 'url';
    wp_nonce_field('ivy_link_save', 'ivy_link_nonce');
    ?>
    <p>
        <label><strong>Link Type:</strong></label><br>
        <select name="_external_link_type" id="ivy_link_type_select" class="widefat" style="margin-top:5px;">
            <option value="url"       <?php selected($type, 'url'); ?>>URL Mode - Link to external website</option>
            <option value="shortcode" <?php selected($type, 'shortcode'); ?>>Shortcode Mode - Execute shortcode content</option>
        </select>
    </p>
    <p id="ivy_url_field_wrap" style="<?php echo ($type === 'shortcode') ? 'display:none;' : ''; ?>">
        <label><strong>URL:</strong></label><br>
        <input type="url" name="_external_link_url" value="<?php echo esc_attr($url); ?>" class="widefat" placeholder="https://example.com">
    </p>
    <div id="ivy_shortcode_hint" style="<?php echo ($type === 'url') ? 'display:none;' : ''; ?> background: #e7f3ff; padding: 12px; border-left: 4px solid #0073aa; margin-top: 10px;">
        <strong style="color: #0073aa;">🔍 Shortcode Mode Instructions:</strong>
        <p style="margin: 8px 0 0 0;">Use the <strong>Shortcode Content</strong> editor below to paste your shortcode (e.g., <code>[copy_text]</code>). When users click this link, the shortcode will execute instead of opening a URL.</p>
    </div>
    <script>
    jQuery(document).ready(function($) {
        function toggleEditorVisibility() {
            var mode = $('#ivy_link_type_select').val();
            if (mode === 'shortcode') {
                $('#ivy_url_field_wrap').hide();
                $('#ivy_shortcode_hint').show();
                $('#postdivrich').show();
                $('#postdivrich h2').text('Shortcode Content');
            } else {
                $('#ivy_url_field_wrap').show();
                $('#ivy_shortcode_hint').hide();
                $('#postdivrich').hide();
            }
        }
        $('#ivy_link_type_select').on('change', toggleEditorVisibility);
        toggleEditorVisibility();
    });
    </script>
    <?php
}

add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_link_nonce']) || !wp_verify_nonce($_POST['ivy_link_nonce'], 'ivy_link_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

    if (isset($_POST['_external_link_url']))  update_post_meta($post_id, '_external_link_url',  esc_url_raw($_POST['_external_link_url']));
    if (isset($_POST['_external_link_type'])) update_post_meta($post_id, '_external_link_type', sanitize_text_field($_POST['_external_link_type']));
});