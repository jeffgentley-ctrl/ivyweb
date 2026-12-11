<?php
/**
 * PushFeedback Integration
 *
 * Auto-appends the PushFeedback embedded form to any 'post' tagged
 * "Documentation" (the "Documentation" tag is the on/off switch — tag a
 * post to turn the form on, remove the tag to turn it off).
 *
 * The form is wrapped in a container capped at one-third of the browser's
 * viewport width and centered on the full page (not just the post's
 * content column, which may be narrower e.g. due to a sidebar).
 *
 * Added 2026-09-08 while testing the pushfeedback plugin on this site.
 * Requires the PushFeedback plugin (and its [pushfeedback] shortcode) to
 * be active; if it's ever removed/disabled, do_shortcode() below just
 * returns nothing extra, so this is safe to leave in place either way.
 *
 * The shortcode above is injected dynamically via this filter rather than
 * living in the post's actual saved content, so PushFeedback's own
 * "does this page need my script?" detection (which scans raw post
 * content for the shortcode) never sees it and skips loading its JS/CSS.
 * We load those assets ourselves below instead, tied to the same tag
 * condition, so the widget doesn't silently fail to render.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_filter( 'the_content', function( $content ) {
    if ( is_admin() || ! is_singular( 'post' ) || ! in_the_loop() || ! is_main_query() ) {
        return $content;
    }

    if ( ! has_tag( 'documentation' ) ) {
        return $content;
    }

    $content .= '<div class="ivy-pushfeedback-embed">'
        . do_shortcode( '[pushfeedback embedded="true" rating_mode="stars"]' )
        . '</div>';

    return $content;
} );

add_action( 'wp_enqueue_scripts', function() {
    if ( is_admin() || ! is_singular( 'post' ) || ! has_tag( 'documentation' ) ) {
        return;
    }
    wp_enqueue_style( 'pushfeedback', 'https://cdn.jsdelivr.net/npm/pushfeedback/dist/pushfeedback/pushfeedback.css', [], null );
    wp_enqueue_script( 'pushfeedback', 'https://cdn.jsdelivr.net/npm/pushfeedback/dist/pushfeedback/pushfeedback.esm.js', [], null, true );
} );

// wp_enqueue_script() has no built-in way to mark a script type="module",
// which the pushfeedback build requires (it's an ES module, not a plain
// script) -- without this, the browser tries to run it as a classic
// script and it silently fails.
add_filter( 'script_loader_tag', function( $tag, $handle ) {
    if ( 'pushfeedback' !== $handle ) {
        return $tag;
    }
    return str_replace( ' src=', ' type="module" src=', $tag );
}, 10, 2 );

add_action( 'wp_head', function() {
    if ( is_admin() || ! is_singular( 'post' ) || ! has_tag( 'documentation' ) ) {
        return;
    }
    ?>
    <style>
        .ivy-pushfeedback-embed {
            width: 33.333vw;
            max-width: 33.333vw;
            position: relative;
            left: 50%;
            margin-left: -16.6665vw;
            box-sizing: border-box;
        }
        .ivy-pushfeedback-embed feedback-modal {
            display: block;
            width: 100% !important;
            max-width: 100% !important;
        }
    </style>
    <?php
} );
