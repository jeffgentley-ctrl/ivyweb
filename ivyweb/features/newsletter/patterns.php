<?php
/**
 * Newsletter — Block Patterns
 *
 * Registers starter block patterns scoped to the Newsletter CPT (NL_POST_TYPE)
 * so they appear in the pattern picker when clicking "Add New Newsletter."
 *
 * Currently registers:
 *   - Monthly Update — mirrors the team's existing monthly programming-update
 *     format (greeting, collapsible intro note, gradient section headings,
 *     two-column project details in collapsible <details> blocks) so editors
 *     start from a ready-to-fill layout instead of a blank editor.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', function() {

    if ( ! function_exists( 'register_block_pattern' ) ) return;

    if ( function_exists( 'register_block_pattern_category' ) ) {
        register_block_pattern_category( 'ivyweb-newsletter', [
            'label' => __( 'Newsletter', 'ivyweb' ),
        ] );
    }

    register_block_pattern( 'ivyweb/newsletter-monthly-update', [
        'title'       => __( 'Monthly Update', 'ivyweb' ),
        'description' => __( 'Standard monthly programming update: greeting, intro note, and New/Ongoing/Released/Beta project sections in two-column collapsible details blocks.', 'ivyweb' ),
        'categories'  => [ 'ivyweb-newsletter' ],
        'postTypes'   => [ NL_POST_TYPE ],
        'content'     => '<!-- wp:heading -->
<h2 class="wp-block-heading">Hello Ivy!</h2>
<!-- /wp:heading -->

<!-- wp:details --><details class="wp-block-details">
<summary>Add a short personal note here — announcements, thank-yous, heads up on schedule/office changes, etc.</summary>
</details><!-- /wp:details -->

<!-- wp:heading {"gradient":"blush-bordeaux"} -->
<h2 class="wp-block-heading has-blush-bordeaux-gradient-background has-background">New Projects</h2>
<!-- /wp:heading -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:heading {"gradient":"blush-bordeaux"} -->
<h2 class="wp-block-heading has-blush-bordeaux-gradient-background has-background">Ongoing Projects</h2>
<!-- /wp:heading -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>Status:</u></em> [In Progress / Code Review / Testing]<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details -->

<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity" /><!-- /wp:separator -->

<!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>Status:</u></em> [In Progress / Code Review / Testing]<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>Status:</u></em> [In Progress / Code Review / Testing]<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity" /><!-- /wp:separator -->

<!-- wp:heading {"gradient":"blush-bordeaux"} -->
<h2 class="wp-block-heading has-blush-bordeaux-gradient-background has-background">Released Projects</h2>
<!-- /wp:heading -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>Status:</u></em> Released<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:details --><details class="wp-block-details">
<summary><strong>[Feature Name]</strong><br /><strong>[Ticket # - Owner]</strong></summary>
<!-- wp:paragraph -->
<p><em><u>Description:</u></em> [What this feature does]<br /><em><u>Status:</u></em> Released<br /><em><u>ETA:</u></em> [Quarter/Date]</p>
<!-- /wp:paragraph --></details><!-- /wp:details --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:separator --><hr class="wp-block-separator has-alpha-channel-opacity" /><!-- /wp:separator -->

<!-- wp:heading {"gradient":"blush-bordeaux"} -->
<h2 class="wp-block-heading has-blush-bordeaux-gradient-background has-background">In Beta</h2>
<!-- /wp:heading -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><strong>[Feature Name] - [Ticket # - Owner]</strong><br /><em><u>Description:</u></em> [What this feature does]<br /><em><u>Status:</u></em> [Beta status / date]</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"> </div>
<!-- /wp:column --></div>
<!-- /wp:columns -->',
    ] );
});
