<?php
/**
 * Shortcode: [ivy_current_newsletter]
 */
if ( ! defined( 'ABSPATH' ) ) exit;
add_shortcode('ivy_current_newsletter', function() {
    $query = new WP_Query(array( 
        'post_type' => NL_POST_TYPE, 
        'posts_per_page' => 1, 
        'meta_key' => NL_CURRENT_META_KEY, 
        'meta_value' => '1', 
        'post_status' => 'publish',
        'orderby' => 'modified',
        'order' => 'DESC'
    ));

    if ($query->have_posts()) {
        $query->the_post();
        $body = apply_filters('the_content', get_the_content());
        $html = '<article class="newsletter-full-view" style="border-radius: var(--inm-card-radius, 8px);"><header style="text-align:center; margin-bottom:30px;"><h1>' . get_the_title() . '</h1><div>Published: ' . get_the_date() . '</div></header>';
        $html .= '<div class="entry-content">' . $body . '</div>' . nl_shortcode_archive_link() . '</article>';
        wp_reset_postdata();
        return $html;
    }
    return '<p style="text-align:center; padding: 40px;">No current newsletter set.</p>';
});

function nl_shortcode_archive_link() {
    $link = get_post_type_archive_link(NL_POST_TYPE);
    $action_color = get_theme_mod('inm_action_color', '#0073aa');
    
    return $link ? '<div style="margin-top:30px; padding:15px; border-top:1px solid #ddd; text-align:center;">Looking for past issues? <a href="' . esc_url($link) . '" style="color: '.esc_attr($action_color).';"><strong>View Archive →</strong></a></div>' : '';
}