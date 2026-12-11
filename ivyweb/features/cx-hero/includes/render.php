<?php
/**
 * CX Hero — HTML builders shared by the daily card and the Hero Board.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function cxh_text( $s ) {
    return nl2br( esc_html( $s ) );
}

function cxh_render_header( $tenet ) {
    $html = '';
    if ( $tenet ) {
        $html .= '<h3 class="cxh-tenet">' . esc_html( $tenet['title'] ) . '</h3>';
        if ( ! empty( $tenet['tagline'] ) ) {
            $html .= '<p class="cxh-tagline">' . esc_html( $tenet['tagline'] ) . '</p>';
        }
    }
    return $html . '<div class="cxh-divider"></div>';
}

/**
 * Reactions: the emojis people have already used (with counts), then a
 * "+ React" button that opens the tenet's full emoji set — same pattern as
 * the Daily Leaf. cxh.js rebuilds the pills from data-emojis after a click.
 */
function cxh_render_reactions( $post_id, $tenet ) {
    if ( ! $tenet || empty( $tenet['emojis'] ) || ! is_user_logged_in() ) return '';
    $emojis = array_values( $tenet['emojis'] );
    $sum    = cxh_reaction_summary( $post_id, get_current_user_id() );
    $html   = '<div class="cxh-reactions" data-post="' . (int) $post_id . '" data-emojis="' . esc_attr( wp_json_encode( $emojis ) ) . '">';
    $html  .= '<span class="cxh-react-pills">';
    foreach ( $emojis as $i => $emoji ) {
        $count = $sum['counts'][ $i ] ?? 0;
        if ( ! $count ) continue;
        $html .= '<button type="button" class="cxh-react-btn' . ( $sum['mine'] === $i ? ' is-mine' : '' ) . '" data-idx="' . $i . '" aria-label="' . esc_attr( $emoji . ' ' . $count ) . '">'
            . '<span class="cxh-emoji">' . esc_html( $emoji ) . '</span><span class="cxh-count">' . (int) $count . '</span></button>';
    }
    $html .= '</span>';
    $html .= '<span class="cxh-picker-wrap"><button type="button" class="cxh-react-add" aria-expanded="false">+ React</button><span class="cxh-picker" role="menu">';
    foreach ( $emojis as $i => $emoji ) {
        $html .= '<button type="button" class="cxh-react-btn cxh-picker-emoji" data-idx="' . $i . '" role="menuitem" aria-label="React ' . esc_attr( $emoji ) . '">' . esc_html( $emoji ) . '</button>';
    }
    $html .= '</span></span>';
    return $html . '</div>';
}

/** First letter of a name, for the round avatar. */
function cxh_initial( $name ) {
    $name = trim( (string) $name );
    if ( $name === '' ) return '?';
    return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $name, 0, 1 ) ) : strtoupper( substr( $name, 0, 1 ) );
}

/** Full story of one hero — the "Read the full story" popup, also used on the Hero Board. */
function cxh_render_story_modal( $post_id ) {
    $d     = cxh_hero_data( $post_id );
    $tenet = $d['tenet'];
    $id    = 'cxh-story-' . (int) $post_id;
    $html  = '<div class="cxh-overlay" id="' . $id . '" aria-hidden="true">'
        . '<div class="cxh-modal cxh-story" role="dialog" aria-modal="true" aria-labelledby="' . $id . '-name">'
        . '<button type="button" class="cxh-modal-close" aria-label="Close">&times;</button>'
        . '<p class="cxh-story-eyebrow">Customer Experience Hero</p>'
        . '<h3 class="cxh-story-name" id="' . $id . '-name">' . esc_html( $d['recipient_name'] ) . '</h3>'
        . '<p class="cxh-story-meta">'
        . ( $tenet ? '<em>' . esc_html( $tenet['title'] ) . '</em> &middot; ' : '' )
        . 'from ' . esc_html( $d['from_name'] ) . ' &middot; ' . esc_html( $d['date'] ) . '</p>'
        . ( ( $tenet && ! empty( $tenet['tagline'] ) ) ? '<p class="cxh-story-tagline">' . esc_html( $tenet['tagline'] ) . '</p>' : '' )
        . '<div class="cxh-story-body">'
        . '<h4>What happened</h4><p>' . cxh_text( $d['what_happened'] ) . '</p>'
        . '<h4>What they did</h4><p>' . cxh_text( $d['what_did'] ) . '</p>'
        . '<h4>Why it&rsquo;s heroic</h4><p>' . cxh_text( $d['why_heroic'] ) . '</p>'
        . '</div>'
        . '<div class="cxh-story-foot">' . cxh_render_reactions( $post_id, $tenet ) . '</div>'
        . '</div></div>';
    return $html;
}

/** Daily card body: tenet tag, who, a short snippet, reactions + actions. */
function cxh_render_daily( $post_id ) {
    $d     = cxh_hero_data( $post_id );
    $tenet = $d['tenet'];
    $snip  = $d['what_did'] !== '' ? $d['what_did'] : $d['why_heroic'];
    $html  = '<div class="cxh-top">'
        . ( $tenet ? '<span class="cxh-tag">' . esc_html( $tenet['title'] ) . '</span>' : '<span></span>' )
        . '<span class="cxh-date">' . esc_html( get_the_date( 'M j', $post_id ) ) . '</span></div>';
    $html .= '<div class="cxh-who"><span class="cxh-avatar" aria-hidden="true">' . esc_html( cxh_initial( $d['recipient_name'] ) ) . '</span>'
        . '<div><p class="cxh-name">' . esc_html( $d['recipient_name'] ) . '</p>'
        . '<p class="cxh-by">Nominated by ' . esc_html( $d['from_name'] ) . '</p></div></div>';
    $html .= '<blockquote class="cxh-snippet"><p class="cxh-clamp">' . esc_html( $snip ) . '</p>'
        . '<button type="button" class="cxh-more" data-cxh-story="cxh-story-' . (int) $post_id . '">Read the full story &rarr;</button></blockquote>';
    $html .= '<div class="cxh-foot">' . cxh_render_reactions( $post_id, $tenet ) . cxh_render_actions() . '</div>';
    return $html;
}

/** Old full body (To / three answers / From) — kept for anything that still calls it. */
function cxh_render_hero_body( $post_id ) {
    $d    = cxh_hero_data( $post_id );
    $html = '<div class="cxh-body">';
    $html .= '<p class="cxh-to">To: ' . esc_html( $d['recipient_name'] ) . '</p>';
    $html .= '<p><span class="cxh-q">What happened:</span> ' . cxh_text( $d['what_happened'] ) . '</p>';
    $html .= '<p><span class="cxh-q">What did they do:</span> ' . cxh_text( $d['what_did'] ) . '</p>';
    $html .= '<p><span class="cxh-q">Why was this heroic:</span> ' . cxh_text( $d['why_heroic'] ) . '</p>';
    $html .= '<p class="cxh-from">&ndash; From: ' . esc_html( $d['from_name'] ) . '</p>';
    $html .= '</div>';
    $html .= cxh_render_reactions( $post_id, $d['tenet'] );
    return $html;
}

function cxh_render_actions() {
    $html = '<div class="cxh-actions">';
    $html .= '<a class="cxh-link" href="' . esc_url( cxh_board_url() ) . '">View Board</a>';
    if ( cxh_active_tenets() ) {
        $html .= '<button type="button" class="cxh-btn cxh-btn-gold" data-cxh-open="nominate">Nominate a Hero</button>';
    }
    return $html . '</div>';
}

/** Nomination modal — printed once per page in the footer. */
function cxh_render_nominate_modal() {
    $me        = wp_get_current_user();
    $employees = cxh_employee_list( $me->ID );
    $tenets    = cxh_active_tenets();
    ob_start(); ?>
    <div class="cxh-overlay" id="cxh-nominate-modal" aria-hidden="true">
        <div class="cxh-modal cxh-form-modal" role="dialog" aria-modal="true" aria-labelledby="cxh-nominate-title">
            <button type="button" class="cxh-modal-close" aria-label="Close">&times;</button>
            <div class="cxh-pill">Customer Experience Hero</div>
            <h3 class="cxh-tenet" id="cxh-nominate-title">Nominate a Hero</h3>
            <div class="cxh-divider"></div>

            <form id="cxh-nominate-form" novalidate>
                <label class="cxh-field">
                    <span>To</span>
                    <select name="recipient" required>
                        <option value="">Select a coworker&hellip;</option>
                        <?php foreach ( $employees as $uid => $name ) : ?>
                            <option value="<?php echo (int) $uid; ?>"><?php echo esc_html( $name ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="cxh-field">
                    <span>Tenet</span>
                    <select name="tenet" required>
                        <?php foreach ( $tenets as $t ) : ?>
                            <option value="<?php echo esc_attr( $t['id'] ); ?>"><?php echo esc_html( $t['title'] ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label class="cxh-field">
                    <span>What happened?</span>
                    <textarea name="what_happened" rows="3" maxlength="2000" required></textarea>
                </label>

                <label class="cxh-field">
                    <span>What did they do?</span>
                    <textarea name="what_did" rows="3" maxlength="2000" required></textarea>
                </label>

                <label class="cxh-field">
                    <span>Why was this heroic?</span>
                    <textarea name="why_heroic" rows="3" maxlength="2000" required></textarea>
                </label>

                <p class="cxh-from-line">&ndash; From: <strong><?php echo esc_html( $me->display_name ); ?></strong></p>

                <p class="cxh-form-error" role="alert" hidden></p>
                <div class="cxh-actions">
                    <button type="submit" class="cxh-btn cxh-btn-primary">Submit Nomination</button>
                </div>
            </form>

            <div class="cxh-form-success" hidden>
                <div class="cxh-success-icon">🦸</div>
                <p><strong>Thanks!</strong> Your hero nomination is in.</p>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}