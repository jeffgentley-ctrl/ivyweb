<?php
/**
 * Newsletter — Admin
 *
 * Contains:
 *   - Block editor sidebar toggle (Gutenberg)
 *   - save_post hook — auto-unsets current flag on older issues
 *   - Admin column filters (Is Current column)
 *   - Customizer registration (newsletter archive page setting)
 *   - wp_head styles for newsletter display
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 2. SIDEBAR TOGGLE (GUTENBERG)
 */
add_action('enqueue_block_editor_assets', function() {
    if (get_post_type() !== NL_POST_TYPE) return;

    wp_enqueue_script('wp-edit-post');
    wp_enqueue_script('wp-dom-ready');

    $script = "
        wp.domReady( function() {
            const { registerPlugin } = wp.plugins;
            const { PluginDocumentSettingPanel } = wp.editPost;
            const { ToggleControl } = wp.components;
            const { useSelect, useDispatch } = wp.data;
            const { useEffect } = wp.element;
            const el = wp.element.createElement;

            const NewsletterSidebarPanel = () => {
                const meta = useSelect( ( select ) => select( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {} );
                const { editPost } = useDispatch( 'core/editor' );

                useEffect( () => {
                    if ( meta['" . NL_CURRENT_META_KEY . "'] === undefined || meta['" . NL_CURRENT_META_KEY . "'] === '' ) {
                        editPost( { meta: { '" . NL_CURRENT_META_KEY . "': '0' } } );
                    }
                }, [] );

                return el(
                    PluginDocumentSettingPanel,
                    { 
                        name: 'nl-sidebar-panel',
                        title: 'Featured Status', 
                        className: 'nl-sidebar-panel'
                    },
                    el( ToggleControl, {
                        label: 'Set as Current Newsletter',
                        help: meta['" . NL_CURRENT_META_KEY . "'] === '1' ? 'This issue will be live once published.' : 'This will be an archived issue.',
                        checked: meta['" . NL_CURRENT_META_KEY . "'] === '1',
                        onChange: ( value ) => {
                            editPost( { meta: { '" . NL_CURRENT_META_KEY . "': value ? '1' : '0' } } );
                        },
                    } )
                );
            };

            registerPlugin( 'nl-sidebar-plugin', { render: NewsletterSidebarPanel } );
        } );
    ";
    wp_add_inline_script('wp-edit-post', $script);
});

/**
 * 3. DATABASE ENFORCEMENT & AJAX
 */
add_action('save_post', function($post_id, $post) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if ($post->post_type !== NL_POST_TYPE) return;
    
    $is_current = get_post_meta($post_id, NL_CURRENT_META_KEY, true);
    if ($is_current === '1' && $post->post_status === 'publish') {
        $other_newsletters = get_posts([
            'post_type' => NL_POST_TYPE,
            'post__not_in' => [$post_id],
            'posts_per_page' => -1,
            'fields' => 'ids',
            'meta_query' => [[
                'key' => NL_CURRENT_META_KEY,
                'value' => '1'
            ]]
        ]);
        
        foreach ($other_newsletters as $newsletter_id) {
            update_post_meta($newsletter_id, NL_CURRENT_META_KEY, '0');
        }
    }
}, 10, 2);

add_action('wp_ajax_set_nl_current', function() {
    check_admin_referer('nl_ajax_nonce');
    
    // Security: Check user capability
    if (!current_user_can('edit_newsletters')) {
        wp_die('Unauthorized', 403);
    }
    
    $post_id = intval($_GET['post_id']);
    
    // Verify it's a valid newsletter
    $post = get_post($post_id);
    if (!$post || $post->post_type !== NL_POST_TYPE) {
        wp_die('Invalid newsletter', 400);
    }
    
    global $wpdb;
    $wpdb->query($wpdb->prepare(
        "UPDATE $wpdb->postmeta SET meta_value = '0' WHERE meta_key = %s", 
        NL_CURRENT_META_KEY
    ));
    update_post_meta($post_id, NL_CURRENT_META_KEY, '1');
    
    wp_safe_redirect(wp_get_referer());
    exit;
});

/**
 * 4. ADMIN COLUMNS
 */
add_filter('manage_' . NL_POST_TYPE . '_posts_columns', function($columns) {
    $columns['nl_status'] = 'Current Status';
    return $columns;
});

add_action('manage_' . NL_POST_TYPE . '_posts_custom_column', function($column, $post_id) {
    if ($column === 'nl_status') {
        $is_current = get_post_meta($post_id, NL_CURRENT_META_KEY, true);
        if ($is_current === '1') {
            echo '<strong style="color: #2e7d32; background: #e7f4e9; padding: 4px 8px; border-radius: 4px;">CURRENTLY ACTIVE</strong>';
        } elseif (get_post_status($post_id) === 'publish') {
            $url = wp_nonce_url(admin_url('admin-ajax.php?action=set_nl_current&post_id=' . $post_id), 'nl_ajax_nonce');
            echo '<a href="' . esc_url($url) . '" class="button button-secondary">Set as Current</a>';
        }
    }
}, 10, 2);

/**
 * 5. CUSTOMIZER SETTINGS
 */
add_action('customize_register', function($wp_customize) {
    $wp_customize->add_section('inm_settings', [
        'title'    => 'Newsletter Manager',
        'priority' => 36,
    ]);

    $wp_customize->add_setting('inm_action_color', [
        'default'   => '#0073aa',
        'transport' => 'refresh',
        'sanitize_callback' => 'sanitize_hex_color'
    ]);
    
    $wp_customize->add_control(new WP_Customize_Color_Control($wp_customize, 'inm_action_color', [
        'label'   => 'Action Color',
        'section' => 'inm_settings'
    ]));

    $wp_customize->add_setting('inm_card_radius', [
        'default'   => 8,
        'transport' => 'refresh',
        'sanitize_callback' => 'absint'
    ]);
    
    $wp_customize->add_control('inm_card_radius', [
        'label'       => 'Card Corner Radius (px)',
        'section'     => 'inm_settings',
        'type'        => 'range',
        'input_attrs' => ['min' => 0, 'max' => 30],
    ]);
});

/**
 * 6. CSS VARIABLES
 */
add_action('wp_head', function() {
    ?>
    <style id="inm-customizer-variables">
        :root {
            --inm-action: <?php echo get_theme_mod('inm_action_color', '#0073aa'); ?>;
            --inm-card-radius: <?php echo get_theme_mod('inm_card_radius', 8); ?>px;
        }
    </style>
    <?php
});
