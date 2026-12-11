<?php
/**
 * Table of Contents — auto filter + [ivy_toc] shortcode
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// Auto TOC injected into single post content
add_filter('the_content', function($content) {
    if (!is_single() || !in_the_loop() || !is_main_query()) return $content;
    $excluded_types = ['attachment', 'external_link', 'leadership_note', 'docs', 'page'];
    if (in_array(get_post_type(), $excluded_types)) return $content;
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/i', $content, $matches);
    if (count($matches[0]) < 3) return $content;
    $list_class  = count($matches[0]) >= 6 ? ' class="ivy-toc-list toc-long"' : ' class="ivy-toc-list"';
    $toc_html    = '<div class="ivy-toc-container"><div class="ivy-toc-header">Table of Contents</div><ul' . $list_class . '>';
    $new_content = $content;
    foreach ($matches[1] as $index => $heading_text) {
        $clean_text  = wp_strip_all_tags($heading_text);
        $anchor_id   = 'toc-' . sanitize_title($clean_text);
        $toc_html   .= '<li><a href="#' . esc_attr($anchor_id) . '">' . esc_html($clean_text) . '</a></li>';
        $new_h2      = preg_replace('/<h2/', '<h2 id="' . esc_attr($anchor_id) . '"', $matches[0][$index], 1);
        $new_content = str_replace($matches[0][$index], $new_h2, $new_content);
    }
    $toc_html .= '</ul></div>';
    return $toc_html . $new_content;
}, 10);

add_action('wp_head', function() { ?>
    <style>
    .ivy-toc-container { background:#f8f9fa; border-radius:var(--ivy-card-radius,8px); padding:15px 20px; margin:20px 0; max-width:700px; }
    .ivy-toc-header { font-weight:700; font-size:0.95rem; color:var(--ivy-action,#0073aa); margin-bottom:12px; text-transform:uppercase; letter-spacing:0.5px; }
    .ivy-toc-list { list-style:none; padding:0; margin:0; column-count:1; column-gap:25px; }
    .ivy-toc-list.toc-long { column-count:2; }
    .ivy-toc-list li { margin-bottom:6px; padding-left:18px; position:relative; break-inside:avoid; page-break-inside:avoid; }
    .ivy-toc-list li:before { content:"▸"; position:absolute; left:0; color:var(--ivy-action,#0073aa); font-weight:bold; font-size:0.85rem; }
    .ivy-toc-list a { color:#333; text-decoration:none; transition:color 0.2s; display:block; font-size:0.9rem; line-height:1.4; }
    .ivy-toc-list a:hover { color:var(--ivy-action,#0073aa); text-decoration:underline; }
    html { scroll-behavior:smooth; }
    h2[id^="toc-"] { scroll-margin-top:20px; }
    @media (max-width:768px) { .ivy-toc-container { margin:15px 0; padding:12px 15px; max-width:100%; } .ivy-toc-list.toc-long { column-count:1; } }
    html[data-neve-theme="dark"] .ivy-toc-container { background:#1a1a1a !important; }
    html[data-neve-theme="dark"] .ivy-toc-header { color:#fff !important; }
    html[data-neve-theme="dark"] .ivy-toc-list a { color:#e0e0e0 !important; }
    html[data-neve-theme="dark"] .ivy-toc-list a:hover { color:var(--ivy-action,#0073aa) !important; }
    html[data-neve-theme="dark"] .ivy-toc-list li:before { color:var(--ivy-action,#0073aa) !important; }
    </style>
<?php }, 100);

// Manual TOC shortcode
add_shortcode('ivy_toc', function() {
    global $post;
    if (!$post) return '';
    preg_match_all('/<h2[^>]*>(.*?)<\/h2>/i', $post->post_content, $matches);
    if (count($matches[0]) < 1) return '';
    ob_start(); ?>
    <div class="ivy-toc-container">
        <div class="ivy-toc-header">Table of Contents</div>
        <ul class="ivy-toc-list">
            <?php foreach ($matches[1] as $heading_text):
                $clean_text = wp_strip_all_tags($heading_text);
                $anchor_id  = 'toc-' . sanitize_title($clean_text);
            ?>
                <li><a href="#<?php echo esc_attr($anchor_id); ?>"><?php echo esc_html($clean_text); ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php return ob_get_clean();
});
