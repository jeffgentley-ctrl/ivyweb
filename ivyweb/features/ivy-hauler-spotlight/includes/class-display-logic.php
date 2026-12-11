<?php
/**
 * Front-end display: shortcodes and rendering.
 *
 * Always-on:  [hauler_spotlight]
 * Feature-gated: [hauler_mini], [hauler_leaderboard]
 */
if ( class_exists( 'Ivy_Hauler_Display' ) ) return;

class Ivy_Hauler_Display {

    public function __construct() {
        add_shortcode( 'hauler_spotlight', array( $this, 'shortcode_full' ) );
        add_shortcode( 'hauler_all',       array( $this, 'shortcode_all' ) );
        add_action( 'wp_enqueue_scripts',  array( $this, 'enqueue' ) );
        add_filter( 'the_content',         array( $this, 'inject_on_single' ) );

        if ( ivy_hauler_feature_enabled( 'mini_card' ) ) {
            add_shortcode( 'hauler_mini', array( $this, 'shortcode_mini' ) );
        }
        if ( ivy_hauler_feature_enabled( 'leaderboard' ) ) {
            add_shortcode( 'hauler_leaderboard', array( $this, 'shortcode_leaderboard' ) );
        }
    }

    public function enqueue() {
        wp_enqueue_style( 'ivy-hauler-front', IVY_HAULER_URL . 'assets/css/frontend.css', array(), '2.5.0' );
        // Lightbox click handling (image zoom on the customer photo). Delegated
        // to document, so it's bound once regardless of how many spotlight
        // cards render on a page — see assets/js/frontend.js.
        wp_enqueue_script( 'ivy-hauler-front', IVY_HAULER_URL . 'assets/js/frontend.js', array(), '1.0.0', true );

        // Output CSS custom properties from the admin style settings
        $s = get_option( 'ivy_hauler_styles', ivy_hauler_default_styles() );
        if ( ! is_array( $s ) ) $s = ivy_hauler_default_styles();
        $css = sprintf(
            ':root{--ivy-logo-max-width:%dpx;--ivy-name-font-size:%dpx;--ivy-accent:%s;--ivy-card-bg:%s;--ivy-radius:%dpx;--ivy-label-color:%s;}',
            (int) $s['logo_max_width'],
            (int) $s['name_font_size'],
            esc_attr( $s['accent'] ),
            esc_attr( $s['card_bg'] ),
            (int) $s['radius'],
            esc_attr( $s['label_color'] )
        );
        wp_add_inline_style( 'ivy-hauler-front', $css );
    }

    // -------------------------------------------------------------------------
    // FULL CARD  [hauler_spotlight]
    // -------------------------------------------------------------------------

    public function shortcode_full( $atts ) {
        $atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'hauler_spotlight' );
        $forced  = (int) $atts['id'];
        $post_id = $forced ?: Ivy_Hauler_Rotation::get_current_hauler();
        if ( ! $post_id ) {
            return '<p class="hauler-empty">No hauler spotlight available yet.</p>';
        }
        $post = get_post( $post_id );
        if ( ! $post || 'publish' !== $post->post_status ) {
            return '<p class="hauler-empty">Spotlight unavailable.</p>';
        }
        return $this->render_full_card( $post_id, $forced );
    }

    public function inject_on_single( $content ) {
        if ( ! is_singular( 'hauler' ) || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }
        $post_id = get_the_ID();
        return $this->render_full_card( $post_id, $post_id ) . $this->render_prev_next_nav( $post_id ) . $content;
    }

    private function render_full_card( $post_id, $forced ) {
        $user_id = get_current_user_id();

        // ── Hard-coded field values ───────────────────────────────────────
        $logo       = (string) get_post_meta( $post_id, 'company_logo',   true );
        $location   = (string) get_post_meta( $post_id, 'location',       true );
        $contacts   =          get_post_meta( $post_id, 'contacts',       true );
        $about      = (string) get_post_meta( $post_id, 'about',          true );
        $why        = (string) get_post_meta( $post_id, 'why_trash_flow', true );
        $sp_id      = (int)    get_post_meta( $post_id, 'salesperson',    true );
        $cust_image = (string) get_post_meta( $post_id, 'customer_image', true );

        if ( ! is_array( $contacts ) ) $contacts = array();

        // Salesperson display name
        $sp_name = '';
        if ( $sp_id ) {
            $sp = get_userdata( $sp_id );
            if ( $sp ) $sp_name = $sp->display_name;
        }

        // ── Custom fields from form builder (hard-coded keys excluded) ────
        $hardcoded_keys = array( 'company_logo', 'location', 'contacts', 'about', 'why_trash_flow', 'salesperson', 'customer_image' );
        $custom_fields  = array_filter(
            (array) get_option( 'ivy_hauler_fields', array() ),
            function ( $f ) use ( $hardcoded_keys ) {
                return ! empty( $f['key'] ) && ! in_array( $f['key'], $hardcoded_keys, true );
            }
        );

        // ── Engagement ───────────────────────────────────────────────────
        $show_engagement = ivy_hauler_feature_enabled( 'engagement' );
        $views       = $show_engagement ? Ivy_Hauler_Engagement::get_view_count( $post_id )                            : 0;
        $reactions   = $show_engagement ? Ivy_Hauler_Engagement::get_reaction_count( $post_id )                        : 0;
        $has_reacted = ( $show_engagement && $user_id ) ? Ivy_Hauler_Engagement::user_has_reacted( $post_id, $user_id ) : false;
        $user_views  = ( $show_engagement && $user_id ) ? Ivy_Hauler_Engagement::get_user_view_count( $user_id )        : 0;
        $total       = $show_engagement ? Ivy_Hauler_Engagement::get_total_published() : 0;
        $reacted_cls = $has_reacted ? ' ivy-reacted' : '';

        ob_start();
        ?>
        <div class="hauler-spotlight" data-hauler-id="<?php echo (int) $post_id; ?>">

            <?php if ( ! $forced ) : ?>
                <div class="hauler-spotlight-badge">Current Spotlight</div>
            <?php endif; ?>

            <!-- Header: company name + location | logo -->
            <div class="hauler-header">
                <div class="hauler-header-left">
                    <h2 class="hauler-title"><?php echo esc_html( get_the_title( $post_id ) ); ?></h2>
                    <?php if ( $location ) : ?>
                        <div class="hauler-header-location">
                            <?php echo esc_html( $location ); ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ( $logo ) : ?>
                    <img src="<?php echo esc_url( $logo ); ?>"
                         alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?> logo"
                         class="hauler-logo">
                <?php endif; ?>
            </div>

            <!-- Body content -->
            <div class="hauler-body">

                <?php if ( $about ) : ?>
                    <div class="hauler-about"><?php echo nl2br( esc_html( $about ) ); ?></div>
                <?php endif; ?>

                <!-- Fields + customer image side by side -->
                <div class="hauler-lower-section">
                    <div class="hauler-fields">

                        <?php if ( $why ) : ?>
                        <div class="hauler-field hauler-field--textarea">
                            <span class="hauler-label">Why They Chose Trash Flow?</span>
                            <span class="hauler-value hauler-multiline"><?php echo nl2br( esc_html( $why ) ); ?></span>
                        </div>
                        <?php endif; ?>

                        <?php if ( ! empty( $contacts ) ) : ?>
                        <div class="hauler-field hauler-field--contacts">
                            <span class="hauler-label">Contacts</span>
                            <div class="hauler-contacts">
                                <?php foreach ( $contacts as $c ) :
                                    $cname  = isset( $c['name'] )  ? esc_html( $c['name'] )  : '';
                                    $ctitle = isset( $c['title'] ) ? esc_html( $c['title'] ) : '';
                                    if ( ! $cname && ! $ctitle ) continue;
                                ?>
                                    <div class="hauler-contact">
                                        <?php if ( $cname )  echo '<span class="hauler-contact-name">'  . $cname  . '</span>'; ?>
                                        <?php if ( $ctitle ) echo '<span class="hauler-contact-title">' . $ctitle . '</span>'; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <?php if ( $sp_name ) : ?>
                        <div class="hauler-field hauler-field--salesperson">
                            <span class="hauler-label">Sales Rep</span>
                            <span class="hauler-value"><?php echo esc_html( $sp_name ); ?></span>
                        </div>
                        <?php endif; ?>

                        <?php foreach ( $custom_fields as $field ) :
                            if ( empty( $field['key'] ) ) continue;
                            $ck    = $field['key'];
                            $clbl  = isset( $field['label'] ) ? $field['label'] : $ck;
                            $ctype = isset( $field['type'] )  ? $field['type']  : 'text';
                            $cval  = get_post_meta( $post_id, $ck, true );
                            if ( '' === $cval || false === $cval || ( is_array( $cval ) && empty( $cval ) ) ) continue;
                        ?>
                            <div class="hauler-field hauler-field--<?php echo esc_attr( $ctype ); ?>">
                                <span class="hauler-label"><?php echo esc_html( $clbl ); ?></span>
                                <?php echo $this->render_field_value( $cval, $ctype, $clbl ); ?>
                            </div>
                        <?php endforeach; ?>

                    </div><!-- .hauler-fields -->

                    <?php if ( $cust_image ) : ?>
                    <div class="hauler-customer-image-wrap">
                        <img src="<?php echo esc_url( $cust_image ); ?>"
                             alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?>"
                             class="hauler-customer-image ivy-zoomable">
                    </div>
                    <?php endif; ?>

                </div><!-- .hauler-lower-section -->

            </div><!-- .hauler-body -->

            <?php if ( $show_engagement ) : ?>
            <div class="hauler-engagement">
                <div class="hauler-engagement-left">
                    <?php if ( is_user_logged_in() ) : ?>
                        <button class="ivy-react-btn<?php echo esc_attr( $reacted_cls ); ?>" data-post-id="<?php echo (int) $post_id; ?>">
                            &#x1F44D; <span class="ivy-react-count"><?php echo (int) $reactions; ?></span>
                        </button>
                    <?php else : ?>
                        <span class="hauler-reaction-count">&#x1F44D; <?php echo (int) $reactions; ?></span>
                    <?php endif; ?>
                    <span class="hauler-view-count">
                        <?php echo (int) $views; ?> <?php echo 1 === $views ? 'employee has' : 'employees have'; ?> viewed this profile
                    </span>
                </div>
                <?php if ( is_user_logged_in() ) : ?>
                    <span class="hauler-my-progress">
                        You've explored <strong><span class="hauler-my-views"><?php echo (int) $user_views; ?></span> of <span class="hauler-total-haulers"><?php echo (int) $total; ?></span></strong> hauler<?php echo 1 !== $total ? 's' : ''; ?>
                    </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ( ! $forced ) :
                $current  = get_option( 'ivy_hauler_current', array() );
                $duration = max( 1, (int) get_option( 'ivy_hauler_duration', 7 ) );
                if ( ! empty( $current['start'] ) ) :
                    $days_left = max( 0, $duration - floor( ( time() - (int) $current['start'] ) / DAY_IN_SECONDS ) );
            ?>
                    <p class="hauler-rotation-note">Next spotlight in <?php echo (int) $days_left; ?> <?php echo 1 === (int) $days_left ? 'day' : 'days'; ?>.</p>
            <?php endif; endif; ?>

        </div><!-- .hauler-spotlight -->
        <?php
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // PREV / NEXT NAVIGATION (single hauler page only)
    // -------------------------------------------------------------------------

    /**
     * Renders prev/next links to browse between hauler profiles, alphabetically
     * by title (same order the [hauler_all] grid uses by default). Only shown
     * on a hauler's own single page — not on the rotating [hauler_spotlight]
     * shortcode embed, since that's a different browsing context.
     */
    private function render_prev_next_nav( $post_id ) {
        $ids = get_posts( array(
            'post_type'      => 'hauler',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'fields'         => 'ids',
        ) );

        $count = count( $ids );
        if ( $count < 2 ) return '';

        $idx = array_search( (int) $post_id, array_map( 'intval', $ids ), true );
        if ( false === $idx ) return '';

        $prev_id = $ids[ ( $idx - 1 + $count ) % $count ];
        $next_id = $ids[ ( $idx + 1 ) % $count ];

        ob_start();
        ?>
        <nav class="hauler-prev-next" aria-label="Hauler navigation">
            <a href="<?php echo esc_url( get_permalink( $prev_id ) ); ?>" class="hauler-prev-next-link hauler-prev-next-link--prev">
                <span class="hauler-prev-next-arrow">&larr;</span>
                <span class="hauler-prev-next-title"><?php echo esc_html( get_the_title( $prev_id ) ); ?></span>
            </a>
            <a href="<?php echo esc_url( get_post_type_archive_link( 'hauler' ) ); ?>" class="hauler-prev-next-all">All Haulers</a>
            <a href="<?php echo esc_url( get_permalink( $next_id ) ); ?>" class="hauler-prev-next-link hauler-prev-next-link--next">
                <span class="hauler-prev-next-title"><?php echo esc_html( get_the_title( $next_id ) ); ?></span>
                <span class="hauler-prev-next-arrow">&rarr;</span>
            </a>
        </nav>
        <?php
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // MINI CARD  [hauler_mini]
    // -------------------------------------------------------------------------

    public function shortcode_mini( $atts ) {
        $atts    = shortcode_atts( array( 'id' => 0 ), $atts, 'hauler_mini' );
        $post_id = (int) $atts['id'] ?: Ivy_Hauler_Rotation::get_current_hauler();
        if ( ! $post_id ) {
            return '<p class="hauler-empty">No spotlight yet.</p>';
        }
        $post = get_post( $post_id );
        if ( ! $post || 'publish' !== $post->post_status ) {
            return '';
        }

        $logo    = get_post_meta( $post_id, 'company_logo', true );
        $about   = get_post_meta( $post_id, 'about', true );
        $user_id = get_current_user_id();

        $about_short = '';
        if ( $about ) {
            $about_short = mb_strlen( $about ) > 120 ? mb_substr( $about, 0, 117 ) . '...' : $about;
        }

        $show_engagement = ivy_hauler_feature_enabled( 'engagement' );
        $reactions       = $show_engagement ? Ivy_Hauler_Engagement::get_reaction_count( $post_id ) : 0;
        $views           = $show_engagement ? Ivy_Hauler_Engagement::get_view_count( $post_id )     : 0;
        $has_reacted     = ( $show_engagement && $user_id ) ? Ivy_Hauler_Engagement::user_has_reacted( $post_id, $user_id ) : false;
        $reacted_cls     = $has_reacted ? ' ivy-reacted' : '';

        $current   = get_option( 'ivy_hauler_current', array() );
        $is_new    = ! empty( $current['start'] ) && ( time() - (int) $current['start'] ) < ( 2 * DAY_IN_SECONDS );
        $new_class = $is_new ? ' hauler-mini-link--new' : '';

        $url = get_permalink( $post_id );
        ob_start();
        ?>
        <a href="<?php echo esc_url( $url ); ?>" class="hauler-mini-link<?php echo esc_attr( $new_class ); ?>">
        <div class="hauler-mini">

            <div class="hauler-mini-body">
                <?php if ( $logo ) : ?>
                    <img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_the_title( $post_id ) ); ?>" class="hauler-mini-logo">
                <?php endif; ?>
                <div class="hauler-mini-info">
                    <h3 class="hauler-mini-title"><?php echo esc_html( get_the_title( $post_id ) ); ?></h3>
                    <?php if ( $about_short ) : ?>
                        <p class="hauler-mini-about"><?php echo esc_html( $about_short ); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="hauler-mini-footer">
                <div class="hauler-mini-stats">
                    <?php if ( $show_engagement ) : ?>
                        <span class="hauler-mini-stat">&#x1F44D; <?php echo (int) $reactions; ?></span>
                        <span class="hauler-mini-stat">&#x1F465; <?php echo (int) $views; ?></span>
                    <?php endif; ?>
                </div>
                <span class="hauler-mini-cta">View Full Profile &rarr;</span>
            </div>
        </div><!-- .hauler-mini -->
        </a>
        <?php
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // ALL HAULERS GRID  [hauler_all]
    // -------------------------------------------------------------------------

    public function shortcode_all( $atts ) {
        $atts = shortcode_atts( array(
            'columns' => 3,
            'orderby' => 'title',
            'order'   => 'ASC',
        ), $atts, 'hauler_all' );

        $posts = get_posts( array(
            'post_type'      => 'hauler',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => sanitize_key( $atts['orderby'] ),
            'order'          => 'DESC' === strtoupper( $atts['order'] ) ? 'DESC' : 'ASC',
        ) );

        if ( empty( $posts ) ) {
            return '<p class="hauler-empty">No hauler profiles found.</p>';
        }

        $cols = max( 1, min( 4, (int) $atts['columns'] ) );

        ob_start();
        echo '<div class="hauler-all hauler-all--cols-' . (int) $cols . '">';
        foreach ( $posts as $post ) {
            $pid      = $post->ID;
            $logo     = get_post_meta( $pid, 'company_logo', true );
            $location = get_post_meta( $pid, 'location',     true );
            $about    = get_post_meta( $pid, 'about',        true );
            $excerpt  = '';
            if ( $about ) {
                $excerpt = mb_strlen( $about ) > 110 ? mb_substr( $about, 0, 107 ) . '&hellip;' : esc_html( $about );
            }
            ?>
            <a href="<?php echo esc_url( get_permalink( $pid ) ); ?>" class="hauler-all-card">
                <div class="hauler-all-card-header">
                    <?php if ( $logo ) : ?>
                        <img src="<?php echo esc_url( $logo ); ?>"
                             alt="<?php echo esc_attr( $post->post_title ); ?>"
                             class="hauler-all-logo">
                    <?php else : ?>
                        <div class="hauler-all-logo-placeholder"></div>
                    <?php endif; ?>
                    <div class="hauler-all-card-title-wrap">
                        <h3 class="hauler-all-name"><?php echo esc_html( $post->post_title ); ?></h3>
                        <?php if ( $location ) : ?>
                            <p class="hauler-all-location"><?php echo esc_html( $location ); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ( $excerpt ) : ?>
                <div class="hauler-all-card-body">
                    <p class="hauler-all-excerpt"><?php echo $excerpt; ?></p>
                </div>
                <?php endif; ?>
                <div class="hauler-all-card-footer">
                    <span class="hauler-all-cta">View Profile &rarr;</span>
                </div>
            </a>
            <?php
        }
        echo '</div>';
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // VIEW LEADERBOARD  [hauler_leaderboard]
    // -------------------------------------------------------------------------

    public function shortcode_leaderboard( $atts ) {
        $atts    = shortcode_atts( array( 'limit' => 10 ), $atts, 'hauler_leaderboard' );
        $limit   = max( 1, min( 50, (int) $atts['limit'] ) );
        $rows    = Ivy_Hauler_Engagement::get_leaderboard( $limit );
        $total   = Ivy_Hauler_Engagement::get_total_published();
        $user_id = get_current_user_id();
        $medals  = array( '&#x1F947;', '&#x1F948;', '&#x1F949;' );

        if ( empty( $rows ) ) {
            return '<div class="hauler-leaderboard"><p class="hauler-lb-empty">No profiles viewed yet - be the first!</p></div>';
        }

        $my_views      = 0;
        $user_in_board = false;
        foreach ( $rows as $i => $row ) {
            if ( (int) $row['user_id'] === $user_id ) {
                $my_views      = (int) $row['view_count'];
                $user_in_board = true;
                break;
            }
        }
        if ( ! $user_in_board && $user_id ) {
            $my_views = Ivy_Hauler_Engagement::get_user_view_count( $user_id );
        }

        ob_start();
        ?>
        <div class="hauler-leaderboard">
            <h3 class="hauler-lb-title">&#x1F3C6; Profile Explorer Leaderboard</h3>
            <p class="hauler-lb-sub"><?php echo (int) $total; ?> hauler profiles to discover</p>
            <ol class="hauler-lb-list">
                <?php foreach ( $rows as $i => $row ) :
                    $uid      = (int) $row['user_id'];
                    $count    = (int) $row['view_count'];
                    $is_you   = ( $uid === $user_id );
                    $user_obj = get_userdata( $uid );
                    if ( ! $user_obj ) continue;
                    $medal = isset( $medals[ $i ] ) ? $medals[ $i ] . ' ' : '';
                    $pct   = $total > 0 ? round( ( $count / $total ) * 100 ) : 0;
                ?>
                    <li class="hauler-lb-item<?php echo $is_you ? ' hauler-lb-you' : ''; ?>">
                        <span class="hauler-lb-rank"><?php echo $medal . ( $i + 1 ); ?></span>
                        <?php echo get_avatar( $uid, 32, '', '', array( 'class' => 'hauler-lb-avatar' ) ); ?>
                        <span class="hauler-lb-name">
                            <?php echo esc_html( $user_obj->display_name ); ?>
                            <?php if ( $is_you ) : ?><em>(you)</em><?php endif; ?>
                        </span>
                        <span class="hauler-lb-score"><?php echo (int) $count; ?>/<?php echo (int) $total; ?></span>
                        <div class="hauler-lb-bar-wrap"><div class="hauler-lb-bar" style="width:<?php echo (int) $pct; ?>%"></div></div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php if ( $user_id && ! $user_in_board ) : ?>
                <p class="hauler-lb-not-ranked">You have not explored any profiles yet. <a href="<?php echo esc_url( get_post_type_archive_link( 'hauler' ) ); ?>">Start now</a></p>
            <?php elseif ( $user_id ) : ?>
                <p class="hauler-lb-my-score">Your score: <strong><?php echo (int) $my_views; ?> of <?php echo (int) $total; ?></strong> profiles viewed<?php if ( $total > 0 ) : ?> - <?php echo round( ( $my_views / $total ) * 100 ); ?>% complete<?php endif; ?></p>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    // -------------------------------------------------------------------------
    // FIELD VALUE RENDERER
    // -------------------------------------------------------------------------

    private function render_field_value( $val, $type, $label = '' ) {
        switch ( $type ) {
            case 'image':
                if ( ! $val ) return '';
                return '<img src="' . esc_url( $val ) . '" alt="' . esc_attr( $label ) . '" class="hauler-value-img">';

            case 'url':
                if ( ! $val ) return '';
                return '<a href="' . esc_url( $val ) . '" class="hauler-value hauler-value--link" target="_blank" rel="noopener">' . esc_html( $val ) . '</a>';

            case 'email':
                if ( ! $val ) return '';
                return '<a href="mailto:' . esc_attr( $val ) . '" class="hauler-value hauler-value--link">' . esc_html( $val ) . '</a>';

            case 'tel':
                if ( ! $val ) return '';
                return '<a href="tel:' . esc_attr( $val ) . '" class="hauler-value hauler-value--link">' . esc_html( $val ) . '</a>';

            case 'date':
                $ts      = strtotime( $val );
                $display = $ts ? date_i18n( get_option( 'date_format', 'F j, Y' ), $ts ) : esc_html( $val );
                return '<span class="hauler-value">' . esc_html( $display ) . '</span>';

            default:
                return '<span class="hauler-value">' . esc_html( $val ) . '</span>';
        }
    }
}
