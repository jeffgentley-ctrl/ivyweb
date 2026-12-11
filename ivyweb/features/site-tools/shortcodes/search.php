<?php
/**
 * Shortcode: [ivy_search]
 * Also includes: search metabox, neve_before_primary hook, AJAX handler,
 * user profile save redirect, login tweaks, nav menu filter, admin welcome removal.
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('ivy_search', function($atts) {
    $query       = isset($_GET['s'])           ? sanitize_text_field($_GET['s']) : '';
    $search_docs = isset($_GET['search_docs']) ? '1' : '';

    ob_start(); ?>
    <div class="ivy-search-container">
        <form method="get" class="ivy-search-form">
            <input type="text" name="s" value="<?php echo esc_attr($query); ?>" placeholder="Search posts and links..." class="ivy-search-input">
            <label class="ivy-search-checkbox">
                <input type="checkbox" name="search_docs" value="1" <?php checked($search_docs, '1'); ?>>
                <span>Include Knowledgebase</span>
            </label>
            <button type="submit" class="ivy-search-button">Search</button>
        </form>

        <?php if ($query):
            $post_types = ['post', 'external_link', 'company_document'];
            if ($search_docs === '1') { $post_types[] = 'docs'; }

            $results = new WP_Query(['post_type' => $post_types, 's' => $query, 'posts_per_page' => 20, 'post_status' => 'publish']);
        ?>
            <?php if ($results->have_posts()): ?>
                <div style="margin:20px 0;color:#666;font-size:14px">Found <strong><?php echo $results->found_posts; ?></strong> results</div>
                <?php while ($results->have_posts()):
                    $results->the_post();
                    if (get_post_type() === 'company_document' && function_exists('ivydoc_user_can_view_document') && !ivydoc_user_can_view_document(get_the_ID())) { continue; }
                    $type        = get_post_type();
                    $type_labels = ['post' => 'Post', 'external_link' => 'Link', 'docs' => 'Doc', 'company_document' => 'Doc File'];
                    if ($type === 'external_link' && get_post_meta(get_the_ID(), '_external_link_type', true) === 'url') {
                        $url = get_post_meta(get_the_ID(), '_external_link_url', true);
                    } elseif ($type === 'company_document') {
                        $file_id = (int) get_post_meta(get_the_ID(), '_ivydoc_file_id', true);
                        $url     = $file_id ? admin_url('admin-ajax.php?action=ivydoc_download&id=' . get_the_ID()) : '';
                    } else {
                        $url = get_permalink();
                    }
                ?>
                    <article class="ivy-search-result">
                        <span class="ivy-result-type type-<?php echo $type; ?>"><?php echo $type_labels[$type]; ?></span>
                        <h3><a href="<?php echo esc_url($url); ?>"><?php the_title(); ?></a></h3>
                        <?php if (get_the_excerpt()): ?><p><?php echo wp_trim_words(get_the_excerpt(), 25); ?></p><?php endif; ?>
                    </article>
                <?php endwhile; wp_reset_postdata(); ?>
            <?php else: ?>
                <div style="text-align:center;padding:40px;background:#f9f9f9;border-radius:4px;">No results found</div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <style>
        .ivy-search-container{max-width:900px;margin:0 auto;padding:20px}
        .ivy-search-form{display:flex;gap:10px;align-items:center;margin-bottom:20px}
        .ivy-search-input{flex:1;padding:10px 15px;font-size:14px;border:2px solid #ddd;border-radius:4px}
        .ivy-search-checkbox{display:flex;align-items:center;gap:5px;font-size:14px;white-space:nowrap;cursor:pointer}
        .ivy-search-button{padding:10px 15px;background:#0073aa;color:#fff;border:none;border-radius:4px;cursor:pointer}
        .ivy-search-button:hover{background:#005177}
        .ivy-search-result{background:#fff;border:1px solid #eee;border-radius:4px;padding:15px;margin-bottom:12px}
        .ivy-search-result:hover{border-color:#0073aa;box-shadow:0 2px 8px rgba(0,0,0,.1)}
        .ivy-result-type{display:inline-block;padding:3px 8px;border-radius:10px;font-size:11px;font-weight:600;text-transform:uppercase;margin-bottom:5px}
        .ivy-result-type.type-post{background:#fce4ec;color:#c2185b}
        .ivy-result-type.type-external_link{background:#f3e5f5;color:#7b1fa2}
        .ivy-result-type.type-docs{background:#e8f5e9;color:#2e7d32}
        .ivy-result-type.type-company_document{background:#fff3e0;color:#e65100}
        .ivy-search-result h3{margin:5px 0;font-size:18px}
        .ivy-search-result h3 a{color:#333;text-decoration:none}
        .ivy-search-result h3 a:hover{color:#0073aa}
        .ivy-search-result p{color:#666;font-size:14px;margin:8px 0 0}
        @media(max-width:768px){.ivy-search-form{flex-wrap:wrap}.ivy-search-input{width:100%}}
    </style>
    <?php
    return ob_get_clean();
});

/**
 * 5. SEARCH BAR UNDER HEADER - AJAX VERSION
 */
/**
 * 5b. Per-page search department metabox
 * Adds a dropdown to pages so editors can pick which department the search bar filters to.
 * Leave blank to search the entire site.
 */
add_action('add_meta_boxes', function() {
    add_meta_box(
        'ivy_search_department',
        'Search Bar — Department Filter',
        function($post) {
            $val = get_post_meta($post->ID, '_ivy_search_department', true);

            // Build unique department list from landing_page_groups term meta
            $terms = get_terms(['taxonomy' => 'landing_page_groups', 'hide_empty' => false]);
            $departments = [];
            if (!is_wp_error($terms)) {
                foreach ($terms as $term) {
                    $dept = get_term_meta($term->term_id, 'department', true);
                    if ($dept) $departments[$dept] = true;
                }
            }
            ksort($departments);

            wp_nonce_field('ivy_search_dept_save', 'ivy_search_dept_nonce');
            echo '<p style="margin:0 0 6px;color:#555;font-size:12px;">Choose a department to restrict this page\'s search bar. Leave blank to search the entire site.</p>';
            echo '<select name="ivy_search_department" style="width:100%;">';
            echo '<option value="">— Search entire site —</option>';
            foreach (array_keys($departments) as $dept) {
                printf('<option value="%s"%s>%s</option>', esc_attr($dept), selected($val, $dept, false), esc_html($dept));
            }
            echo '</select>';
        },
        'page',
        'side',
        'default'
    );
});

add_action('save_post_page', function($post_id) {
    if (!isset($_POST['ivy_search_dept_nonce']) || !wp_verify_nonce($_POST['ivy_search_dept_nonce'], 'ivy_search_dept_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_page', $post_id)) return;
    $val = isset($_POST['ivy_search_department']) ? sanitize_text_field($_POST['ivy_search_department']) : '';
    update_post_meta($post_id, '_ivy_search_department', $val);
});

/**
 * 5c. SEARCH BAR UNDER HEADER - AJAX VERSION
 */
add_action('neve_before_primary', function() {
    if (is_admin()) return;

    // Hide on /docs/ — covers WP page slug, BetterDocs archive, and any docs CPT single
    global $post;
    $current_url = $_SERVER['REQUEST_URI'] ?? '';
    if (
        is_page('docs') ||
        (isset($post->post_name) && $post->post_name === 'docs') ||
        strpos($current_url, '/docs') !== false ||
        (function_exists('is_betterdocs') && is_betterdocs()) ||
        get_post_type() === 'docs'
    ) return;

    // Get department filter for this page (empty = search everything)
    $department = '';
    if (is_page()) {
        $department = get_post_meta(get_queried_object_id(), '_ivy_search_department', true);
    }

    $placeholder = $department ? 'Search ' . esc_attr($department) . ' page' : 'Search IvyWeb';
    ?>
    <div style="padding:2px 0">
        <div class="container" style="max-width:1170px;margin:0 auto;padding:0 15px">
            <form id="ivy-search-form" style="display:flex;gap:10px;align-items:center;justify-content:center">
                <div class="ivy-search-input-wrap">
                    <svg class="ivy-search-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8.5" cy="8.5" r="5.5"/><line x1="13" y1="13" x2="18" y2="18"/></svg>
                    <input type="text" name="s" id="ivy-search-input" placeholder="<?php echo esc_attr($placeholder); ?>" autocomplete="off">
                    <button type="button" id="ivy-search-clear" class="ivy-search-clear" title="Clear">&times;</button>
                </div>
                <input type="hidden" id="ivy-search-department" value="<?php echo esc_attr($department); ?>">
                <?php if ($department) : ?>
                <label style="display:flex;align-items:center;gap:5px;font-size:14px;white-space:nowrap;cursor:pointer">
                    <input type="checkbox" id="ivy-search-whole-site" value="1">
                    <span>Search entire site</span>
                </label>
                <label style="display:flex;align-items:center;gap:5px;font-size:14px;white-space:nowrap;cursor:pointer">
                    <input type="checkbox" name="search_docs" id="ivy-search-docs" value="1">
                    <span>Include Knowledgebase</span>
                </label>
                <?php else : ?>
                <label style="display:flex;align-items:center;gap:5px;font-size:14px;white-space:nowrap;cursor:pointer">
                    <input type="checkbox" name="search_docs" id="ivy-search-docs" value="1">
                    <span>Include Knowledgebase</span>
                </label>
                <?php endif; ?>
            </form>
            <div id="ivy-search-results" style="margin-top:15px;display:none;"></div>
        </div>
    </div>

    <style>
        .ivy-search-input-wrap{position:relative;display:flex;align-items:center;width:100%;max-width:400px;}
        .ivy-search-icon{position:absolute;left:10px;width:16px;height:16px;color:#999;pointer-events:none;}
        #ivy-search-input{width:100%;padding:10px 32px 10px 34px;border:1px solid #ddd;border-radius:4px;font-size:14px;box-sizing:border-box;}
        #ivy-search-input:focus{outline:none;border-color:#0073aa;}
        .ivy-search-clear{position:absolute;right:8px;background:none;border:none;cursor:pointer;color:#aaa;font-size:18px;line-height:1;padding:0 2px;display:none;}
        .ivy-search-clear:hover{color:#555;}
        .ivy-search-result{background:#fff;border:1px solid #eee;border-radius:4px;padding:15px;margin-bottom:12px}
        .ivy-search-result:hover{border-color:#0073aa;box-shadow:0 2px 8px rgba(0,0,0,.1)}
        .ivy-search-result h3{margin:5px 0;font-size:18px}
        .ivy-search-result h3 a{color:#333;text-decoration:none}
        .ivy-search-result h3 a:hover{color:#0073aa}
        .ivy-search-result p{color:#666;font-size:14px;margin:8px 0 0}
        .ivy-no-results{text-align:center;padding:30px;background:#fff3cd;border:1px solid #ffc107;border-radius:4px;color:#856404}
    </style>

    <script>
    jQuery(document).ready(function($) {
        var searchTimer = null;

        function doSearch() {
            var query      = $('#ivy-search-input').val().trim();
            var wholesite  = $('#ivy-search-whole-site').is(':checked');
            var dept       = wholesite ? '' : $('#ivy-search-department').val();
            var inclDocs   = $('#ivy-search-docs').is(':checked');
            var $results   = $('#ivy-search-results');

            if (!query) { $results.hide(); return; }

            $results.html('<div style="text-align:center;padding:20px">Searching...</div>').show();

            $.ajax({
                url: '<?php echo admin_url('admin-ajax.php'); ?>',
                type: 'GET',
                data: { action: 'ivy_search', s: query, search_docs: inclDocs ? '1' : '', department: dept },
                success: function(response) {
                    $results.html(response.success ? response.data.html : '<div class="ivy-no-results">⚠️ No results found</div>');
                },
                error: function() {
                    $results.html('<div class="ivy-no-results">⚠️ Search error. Please try again.</div>');
                }
            });
        }

        // Show/hide clear button + debounced search as you type
        $('#ivy-search-input').on('input', function() {
            var val = $(this).val();
            $('#ivy-search-clear').toggle(val.length > 0);
            clearTimeout(searchTimer);
            if (!val.trim()) { $('#ivy-search-results').hide(); return; }
            searchTimer = setTimeout(doSearch, 150);
        });

        // Clear button
        $('#ivy-search-clear').on('click', function() {
            $('#ivy-search-input').val('').focus();
            $(this).hide();
            $('#ivy-search-results').hide();
            clearTimeout(searchTimer);
        });

        // Re-search immediately when checkboxes change
        $('#ivy-search-whole-site, #ivy-search-docs').on('change', function() {
            clearTimeout(searchTimer);
            if ($('#ivy-search-input').val().trim()) doSearch();
        });

        // Keep form submit working too (e.g. pressing Enter)
        $('#ivy-search-form').on('submit', function(e) {
            e.preventDefault();
            clearTimeout(searchTimer);
            doSearch();
        });

        $(document).on('click', function(e) {
            if (!$(e.target).closest('#ivy-search-form, #ivy-search-results').length) {
                $('#ivy-search-results').hide();
            }
        });
    });
    </script>
    <?php
}, 10);

/**
 * 6. AJAX SEARCH HANDLER
 */
add_action('wp_ajax_ivy_search',        'ivy_handle_ajax_search');
add_action('wp_ajax_nopriv_ivy_search', 'ivy_handle_ajax_search');

function ivy_handle_ajax_search() {
    $query      = isset($_GET['s'])          ? sanitize_text_field($_GET['s'])          : '';
    $search_docs = isset($_GET['search_docs']) ? $_GET['search_docs']                   : '';
    $department = isset($_GET['department']) ? sanitize_text_field($_GET['department']) : '';

    if (!$query) { wp_send_json_error(); }

    $post_types = ['post', 'external_link', 'company_document'];
    if ($search_docs === '1') { $post_types[] = 'docs'; }

    $query_args = [
        'post_type'      => $post_types,
        's'              => $query,
        'posts_per_page' => 20,
        'post_status'    => ['publish', 'inherit'],
    ];

    // If a department is set, restrict to posts assigned to groups in that department
    if (!empty($department)) {
        $dept_terms = get_terms([
            'taxonomy'   => 'landing_page_groups',
            'hide_empty' => false,
            'meta_query' => [['key' => 'department', 'value' => $department, 'compare' => '=']],
        ]);

        if (!empty($dept_terms) && !is_wp_error($dept_terms)) {
            $term_ids = wp_list_pluck($dept_terms, 'term_id');
            $query_args['tax_query'] = [[
                'taxonomy' => 'landing_page_groups',
                'field'    => 'term_id',
                'terms'    => $term_ids,
            ]];
        }
    }

    $results = new WP_Query($query_args);

    if (!$results->have_posts()) { wp_send_json_error(); }

    ob_start(); ?>
    <div style="margin:10px 0;color:#666;font-size:14px">Found <strong><?php echo $results->found_posts; ?></strong> result<?php echo $results->found_posts === 1 ? '' : 's'; ?><?php echo $department ? ' in ' . esc_html($department) : ''; ?></div>
    <?php while ($results->have_posts()):
        $results->the_post();
        if (get_post_type() === 'company_document' && function_exists('ivydoc_user_can_view_document') && !ivydoc_user_can_view_document(get_the_ID())) { continue; }
        $type = get_post_type();
        if ($type === 'external_link' && get_post_meta(get_the_ID(), '_external_link_type', true) === 'url') {
            $url = get_post_meta(get_the_ID(), '_external_link_url', true);
        } elseif ($type === 'attachment') {
            $url = wp_get_attachment_url(get_the_ID());
        } elseif ($type === 'company_document') {
            $file_id = (int) get_post_meta(get_the_ID(), '_ivydoc_file_id', true);
            $url     = $file_id ? admin_url('admin-ajax.php?action=ivydoc_download&id=' . get_the_ID()) : get_permalink();
        } else {
            $url = get_permalink();
        }
    ?>
        <article class="ivy-search-result">
            <h3><a href="<?php echo esc_url($url); ?>"><?php the_title(); ?></a></h3>
            <?php if (get_the_excerpt()): ?><p><?php echo wp_trim_words(get_the_excerpt(), 25); ?></p><?php endif; ?>
        </article>
    <?php endwhile;
    wp_reset_postdata();
    wp_send_json_success(['html' => ob_get_clean()]);
}
