<?php
/**
 * Metaboxes for Dashboard Plugin
 * Clubs and Committees now handled by Ivy Fools plugin
 *
 * NOTE: The external_link metabox (Link Configuration) is registered and saved
 * entirely in tool-landing-pages.php → ivy_render_link_meta() / save_post hook.
 * The duplicate registration that previously existed here has been removed.
 */

if (!defined('ABSPATH')) exit;

/**
 * UI CLEANUP — remove the classic editor from external_link posts
 * (content area is repurposed as "Shortcode Content" when in shortcode mode)
 */
add_action('init', function() {
    remove_post_type_support('external_link', 'editor');
}, 30);

// =============================================================================
// PAGE TABLE OF CONTENTS OPT-IN
// Adds a checkbox metabox to Pages so editors can enable the auto TOC.
// =============================================================================

add_action('add_meta_boxes', function() {
    foreach (['post', 'page'] as $type) {
        add_meta_box(
            'ivy_page_toc',
            'Table of Contents',
            'ivy_render_page_toc_metabox',
            $type,
            'side',
            'default'
        );
    }
});

function ivy_render_page_toc_metabox($post) {
    wp_nonce_field('ivy_page_toc_save', 'ivy_page_toc_nonce');
    $enabled = get_post_meta($post->ID, '_ivy_toc_enabled', true);
    ?>
    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.95rem; cursor: pointer;">
        <input type="checkbox" name="ivy_toc_enabled" value="1" <?php checked($enabled, '1'); ?> style="margin: 0;">
        Show Table of Contents on this page
    </label>
    <p style="margin: 8px 0 0; color: #666; font-size: 0.85rem;">
        Automatically generates a TOC from H2 and H3 headings. Requires at least 2 H2 headings.
    </p>
    <?php
}

add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_page_toc_nonce']) || !wp_verify_nonce($_POST['ivy_page_toc_nonce'], 'ivy_page_toc_save')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (!in_array(get_post_type($post_id), ['post', 'page'])) return;

    $enabled = isset($_POST['ivy_toc_enabled']) ? '1' : '';
    update_post_meta($post_id, '_ivy_toc_enabled', $enabled);
});
// =============================================================================
// DEPARTMENT MISSION STATEMENT
// Adds a textarea metabox to Pages for a department mission statement.
// Displayed via the [ivy_mission] shortcode on the page itself.
// =============================================================================

add_action('add_meta_boxes', function() {
    add_meta_box(
        'ivy_mission_statement',
        'Department Mission Statement',
        'ivy_render_mission_metabox',
        'page',
        'normal',
        'default'
    );
});

function ivy_render_mission_metabox($post) {
    wp_nonce_field('ivy_mission_save', 'ivy_mission_nonce');
    $mission = get_post_meta($post->ID, '_ivy_mission_statement', true);
    ?>
    <p style="margin: 0 0 8px; color: #666; font-size: 0.85rem;">
        Enter a mission or vision statement for this department page. Display it on the page using the <code>[ivy_mission]</code> shortcode.
    </p>
    <textarea
        name="ivy_mission_statement"
        rows="4"
        style="width: 100%; box-sizing: border-box; font-size: 0.95rem; padding: 8px; border: 1px solid #ddd; border-radius: 4px; resize: vertical;"
        placeholder="e.g. Our mission is to..."
    ><?php echo esc_textarea($mission); ?></textarea>
    <?php
}

add_action('save_post', function($post_id) {
    if (!isset($_POST['ivy_mission_nonce']) || !wp_verify_nonce($_POST['ivy_mission_nonce'], 'ivy_mission_save')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (get_post_type($post_id) !== 'page') return;

    $mission = isset($_POST['ivy_mission_statement']) ? sanitize_textarea_field($_POST['ivy_mission_statement']) : '';
    update_post_meta($post_id, '_ivy_mission_statement', $mission);
});
