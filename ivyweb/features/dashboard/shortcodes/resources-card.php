<?php
/**
 * Shortcode: [ivy_resources_card]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_resources_card', function() {
    if (is_admin()) return '';
    $menu_html = wp_nav_menu(['menu' => 'Quick Links', 'echo' => false, 'fallback_cb' => false]);
    ob_start(); ?>
    <div class="ivy-dash-card card-resources" style="border-radius:var(--ivy-card-radius,12px);background-color:var(--blue-bg,#b3d9e8);">
        <div class="ivy-section-title">Resources & Links</div>
        <div class="ivy-menu-wrap" style="padding:var(--ivy-header-padding,70px) 15px 15px 15px;">
            <?php echo $menu_html ?: 'Menu not found.'; ?>
        </div>
    </div>
    <?php return ob_get_clean();
});
