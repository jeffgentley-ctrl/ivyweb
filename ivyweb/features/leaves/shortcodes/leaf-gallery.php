<?php
/**
 * Shortcode: [ivy_leaf_gallery]
 * Also includes wp_head styles hook.
 * Board shows name tiles; clicking opens a modal with the full leaf.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// 8. GALLERY
add_shortcode('ivy_leaf_gallery', 'ivy_leaf_gallery_shortcode');
function ivy_leaf_gallery_shortcode() {
    $query = new WP_Query(['post_type' => 'ivy_leaf', 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'date', 'order' => 'DESC']);
    if (!$query->have_posts()) return '<p>No leaves yet.</p>';

    $tiles  = '';
    $modals = '';

    while ($query->have_posts()) {
        $query->the_post();
        $id     = get_the_ID();
        $name   = get_the_title();
        $sender = (get_post_meta($id, '_is_anonymous', true) === '1') ? 'Anonymous' : get_post_meta($id, '_sender_name', true);
        $body   = wp_kses_post(get_the_content());

        $is_mention = ivy_leaf_is_about_current_user( $id );

        $tiles .= '<button class="ilb-tile' . ( $is_mention ? ' ilb-tile-mention' : '' ) . '" data-modal="ilb-modal-' . $id . '">'
            . ( $is_mention ? '<span class="ilb-mention-star" title="This one\'s about you!">⭐</span>' : '' ) . '
            <span class="ilb-leaf-icon">🍃</span>
            <span class="ilb-name">' . esc_html($name) . '</span>
            <span class="ilb-from">From ' . esc_html($sender) . '</span>
        </button>';

        $modals .= '<div class="ilb-modal-overlay" id="ilb-modal-' . $id . '">
            <div class="ilb-modal-card' . ( $is_mention ? ' ilb-modal-card-mention' : '' ) . '">
                <button class="ilb-modal-close">&times;</button>
                <p class="ilb-modal-label">Ivy Leaf</p>
                <h2 class="ilb-modal-title">To: ' . esc_html($name) . '</h2>
                <blockquote class="ilb-modal-quote">&ldquo;' . $body . '&rdquo;</blockquote>
                <p class="ilb-modal-from">— From ' . esc_html($sender) . '</p>
            </div>
        </div>';
    }
    wp_reset_postdata();

    $output  = '<div class="ilb-grid">' . $tiles . '</div>';
    $output .= $modals;
    $output .= '<script>
(function() {
    document.querySelectorAll(".ilb-tile").forEach(function(tile) {
        tile.addEventListener("click", function() {
            var modal = document.getElementById(tile.dataset.modal);
            if (modal) modal.classList.add("open");
        });
    });
    document.querySelectorAll(".ilb-modal-overlay").forEach(function(overlay) {
        overlay.addEventListener("click", function(e) {
            if (e.target === overlay) overlay.classList.remove("open");
        });
    });
    document.querySelectorAll(".ilb-modal-close").forEach(function(btn) {
        btn.addEventListener("click", function() {
            btn.closest(".ilb-modal-overlay").classList.remove("open");
        });
    });
    document.addEventListener("keydown", function(e) {
        if (e.key === "Escape") {
            document.querySelectorAll(".ilb-modal-overlay").forEach(function(o) { o.classList.remove("open"); });
        }
    });
})();
</script>';

    return $output;
}

// 9. STYLES
add_action('wp_head', 'ivy_leaf_styles');
function ivy_leaf_styles() {
    ?>
    <style>
        :root { --ivy-green: #2e7d32; --ivy-mint: #a5d6a7; }
        .ivy-actions-row { display: flex; justify-content: center; margin: 20px 0; }
        .ivy-main-btn, .ivy-submit-btn { background: var(--ivy-green); color: #fff; padding: 12px 24px; border-radius: 50px; border: none; cursor: pointer; font-weight: bold; }
        .ivy-submit-btn:disabled { cursor: not-allowed; }
        .ivy-toast { position: fixed; bottom: -100px; left: 50%; transform: translateX(-50%); background: var(--ivy-green); color: #fff; padding: 15px 30px; border-radius: 10px; transition: 0.5s; z-index: 9999; }
        .ivy-toast.show-toast { bottom: 30px; }
        .ivy-modal-overlay { position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.7); display: none; justify-content: center; align-items: center; z-index: 10000; }
        .ivy-modal-overlay.open { display: flex; }
        .ivy-modal-content { background: #fff; padding: 30px; border-radius: 15px; width: 400px; position: relative; }
        .ivy-close { position: absolute; top: 10px; right: 15px; cursor: pointer; font-size: 24px; }
        .daily-leaf, .ivy-leaf-shape { background: linear-gradient(135deg, #2e7d32, #1b5e20); color: #fff; padding: 40px; border-radius: 0 80px 0 80px; text-align: center; }
        .daily-leaf h3 { color: var(--ivy-mint); font-size: 0.8rem; text-transform: uppercase; }
        .leaf-meta { font-size: 0.8rem; border-top: 1px dashed rgba(255,255,255,0.3); margin-top: 15px; padding-top: 10px; }

        /* Leaf Board */
        .ilb-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 14px; }
        .ilb-tile { background: linear-gradient(135deg, #2e7d32, #1b5e20); border: none; border-radius: 12px; color: #fff; cursor: pointer; padding: 20px 16px; display: flex; flex-direction: column; align-items: center; gap: 8px; text-align: center; transition: transform 0.15s, box-shadow 0.15s; }
        .ilb-tile-mention { box-shadow: 0 0 0 3px #ffd54f; position: relative; }
        .ilb-mention-star { position: absolute; top: 8px; right: 10px; font-size: 1rem; }
        .ilb-modal-card-mention { box-shadow: 0 0 0 3px #ffd54f, 0 8px 24px rgba(255, 213, 79, 0.35); }
        .ilb-tile:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.2); }
        .ilb-leaf-icon { font-size: 1.8rem; line-height: 1; }
        .ilb-name { font-size: 1rem; font-weight: bold; line-height: 1.2; }
        .ilb-from { font-size: 0.75rem; opacity: 0.75; }

        /* Leaf modal */
        .ilb-modal-overlay { position: fixed; top:0; left:0; width:100%; height:100%; background: rgba(0,0,0,0.65); display: none; justify-content: center; align-items: center; z-index: 10000; }
        .ilb-modal-overlay.open { display: flex; }
        .ilb-modal-card { background: linear-gradient(135deg, #2e7d32, #1b5e20); color: #fff; border-radius: 0 60px 0 60px; padding: 40px; max-width: 420px; width: 90%; position: relative; text-align: center; }
        .ilb-modal-close { position: absolute; top: 14px; right: 18px; background: rgba(255,255,255,0.2); border: none; color: #fff; font-size: 1.2rem; width: 30px; height: 30px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; }
        .ilb-modal-close:hover { background: rgba(255,255,255,0.35); }
        .ilb-modal-label { color: #a5d6a7; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.1em; margin: 0 0 8px; }
        .ilb-modal-title { font-size: 1.4rem; margin: 0 0 16px; }
        .ilb-modal-quote { font-style: italic; line-height: 1.6; margin: 0 0 16px; }
        .ilb-modal-from { font-size: 0.85rem; opacity: 0.8; margin: 0; border-top: 1px dashed rgba(255,255,255,0.3); padding-top: 12px; }
    </style>
    <?php
}