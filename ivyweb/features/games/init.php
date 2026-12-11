<?php
/**
 * Feature: Games
 * Ivy Wordle and Ivy Nerdle — moved out of features/dashboard/shortcodes/
 * 2026-09-22 since they aren't dashboard-specific.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once IVYWEB_PATH . 'features/games/shortcodes/wordle.php';
require_once IVYWEB_PATH . 'features/games/shortcodes/nerdle.php';

// ---------------------------------------------------------------------------
// [ivy_games_card] — one dashboard card for both daily games (added
// 2026-11-16). Each game is a row: tile preview, name, today's status, Play
// (opens the game right in the card) and a trophy button (leaderboard).
// Use it instead of the separate Ivy Wordle / Ivy Nerdle cards, not
// alongside them — each game can only be on a page once.
// ---------------------------------------------------------------------------
add_shortcode( 'ivy_games_card', 'ivy_games_card_render' );

function ivy_games_card_render() {
    if ( ! is_user_logged_in() ) return '';
    $uid   = get_current_user_id();
    $today = current_time( 'Y-m-d' );

    $games = [];
    if ( function_exists( 'ivy_wordle_render' ) ) {
        $games['wordle'] = [
            'name'    => 'Wordle',
            'played'  => get_user_meta( $uid, 'ivy_wordle_played_' . $today, true ),
            'answer'  => function_exists( 'ivy_wordle_get_today' ) ? 'ivy_wordle_get_today' : null,
            'lb'      => function_exists( 'ivy_wordle_build_leaderboard' ) ? ivy_wordle_build_leaderboard( 5 ) : [],
            'render'  => 'ivy_wordle_render',
            'tiles'   => [ [ '', 'g' ], [ '', 'y' ], [ '', 'n' ], [ '', 'g' ], [ '', 'g' ] ],
            'color'   => '#1a7f45',
        ];
    }
    if ( function_exists( 'ivy_nerdle_render' ) ) {
        $games['nerdle'] = [
            'name'    => 'Nerdle',
            'played'  => get_user_meta( $uid, 'ivy_nerdle_played_' . $today, true ),
            'answer'  => function_exists( 'ivy_nerdle_get_today' ) ? 'ivy_nerdle_get_today' : null,
            'lb'      => function_exists( 'ivy_nerdle_build_leaderboard' ) ? ivy_nerdle_build_leaderboard( 5 ) : [],
            'render'  => 'ivy_nerdle_render',
            'tiles'   => [ [ '4', 'g' ], [ '+', 'y' ], [ '7', 'n' ], [ '=', 'g' ], [ '1', 'g' ] ],
            'color'   => '#7c4dcc',
        ];
    }
    if ( ! $games ) return '';

    ob_start(); ?>
    <style>
    .ivgc { display: flex; flex-direction: column; gap: 10px; font-family: 'Inter', system-ui, sans-serif; container-type: inline-size; }
    /* In a narrow card, drop the tile preview so the name and status keep their room. */
    @container (max-width: 330px) { .ivgc-tiles { display: none; } .ivgc-row { grid-template-columns: minmax(0, 1fr) auto auto; gap: 8px; } }
    .ivgc-game { background: #f6f9fb; border: 1px solid #e6ecf2; border-radius: 12px; }
    .ivgc-row { display: grid; grid-template-columns: auto minmax(0, 1fr) auto auto; gap: 12px; align-items: center; padding: 12px; }
    .ivgc-tiles { display: flex; gap: 3px; }
    .ivgc-tile { width: 15px; height: 15px; border-radius: 3px; display: flex; align-items: center; justify-content: center; font-size: 10px !important; font-weight: 800; color: #fff; line-height: 1; }
    .ivgc-tile.g { background: #3a9b5c; } .ivgc-tile.y { background: #c9a227; } .ivgc-tile.n { background: #9aa5b1; }
    .ivgc-name { display: block; font-size: 15px; font-weight: 700; color: #1c2430; line-height: 1.2; }
    .ivgc-status { display: block; font-size: 13px !important; color: #5a6878; line-height: 1.3; }
    .ivgc-status.win { color: #1a7f45; font-weight: 600; }
    .ivgc-status.loss { color: #b42318; }
    .ivgc-play { font: inherit; font-size: 13px !important; font-weight: 700; color: #fff; border: none; border-radius: 8px; padding: 8px 14px; cursor: pointer; }
    .ivgc-play:hover { filter: brightness(1.08); }
    .ivgc-trophy { width: 36px; height: 36px; border: 1px solid #dde4ec; border-radius: 8px; background: #fff; color: #4f5d6c; display: flex; align-items: center; justify-content: center; cursor: pointer; padding: 0; }
    .ivgc-trophy:hover, .ivgc-trophy[aria-expanded="true"] { border-color: #5b84c9; color: #1a5f96; }
    .ivgc-panel { border-top: 1px solid #e6ecf2; padding: 10px 12px 12px; }
    .ivgc-panel[hidden] { display: none; }
    .ivgc-lb-title { font-size: 11px !important; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #5a6878; margin-bottom: 6px; }
    .ivgc-lb-row { display: grid; grid-template-columns: 22px minmax(0, 1fr) auto; gap: 6px; padding: 3px 0; font-size: 13px !important; color: #1c2430; }
    .ivgc-lb-row.me { font-weight: 700; }
    .ivgc-lb-rank { color: #8a96a3; }
    .ivgc-lb-pts { font-weight: 700; }
    .ivgc-lb-gap { text-align: center; color: #8a96a3; font-size: 12px !important; line-height: 1; }
    .ivgc-lb-empty { font-size: 13px !important; color: #5a6878; }
    .ivgc-close { display: block; width: 100%; margin-bottom: 10px; padding: 7px; border: none; border-radius: 8px; background: rgba(0,0,0,.06); color: #4f5d6c; font: inherit; font-size: 13px !important; font-weight: 600; cursor: pointer; }
    html[data-neve-theme="dark"] .ivgc-name, html[data-neve-theme="dark"] .ivgc-lb-row { color: #1c2430 !important; }
    </style>
    <div class="ivgc">
    <?php foreach ( $games as $slug => $g ):
        $played = is_array( $g['played'] ) ? $g['played'] : null;
        if ( $played ) {
            if ( ! empty( $played['won'] ) ) {
                $n      = (int) ( $played['guesses'] ?? 0 );
                $status = 'Solved in ' . $n . ' ' . ( $n === 1 ? 'guess' : 'guesses' ) . ' · +' . (int) ( $played['pts'] ?? 0 ) . ' pts';
                $sclass = 'win';
            } else {
                $answer = $g['answer'] ? call_user_func( $g['answer'] ) : '';
                $status = 'Better luck tomorrow' . ( $answer ? ' — it was ' . $answer : '' );
                $sclass = 'loss';
            }
        } else {
            $status = "Today's puzzle is waiting";
            $sclass = '';
        }
        $lb = is_array( $g['lb'] ) ? $g['lb'] : [];
    ?>
        <div class="ivgc-game" data-game="<?php echo esc_attr( $slug ); ?>">
            <div class="ivgc-row">
                <span class="ivgc-tiles" aria-hidden="true">
                    <?php foreach ( $g['tiles'] as $t ): ?><span class="ivgc-tile <?php echo esc_attr( $t[1] ); ?>"><?php echo esc_html( $t[0] ); ?></span><?php endforeach; ?>
                </span>
                <span>
                    <span class="ivgc-name"><?php echo esc_html( $g['name'] ); ?></span>
                    <span class="ivgc-status <?php echo esc_attr( $sclass ); ?>"><?php echo esc_html( $status ); ?></span>
                </span>
                <?php if ( ! $played ): ?>
                    <button type="button" class="ivgc-play" style="background:<?php echo esc_attr( $g['color'] ); ?>" aria-expanded="false" aria-controls="ivgc-play-<?php echo esc_attr( $slug ); ?>">Play</button>
                <?php else: ?>
                    <span></span>
                <?php endif; ?>
                <button type="button" class="ivgc-trophy" aria-label="<?php echo esc_attr( $g['name'] ); ?> leaderboard" aria-expanded="false" aria-controls="ivgc-lb-<?php echo esc_attr( $slug ); ?>">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/></svg>
                </button>
            </div>
            <div class="ivgc-panel ivgc-lb" id="ivgc-lb-<?php echo esc_attr( $slug ); ?>" hidden>
                <div class="ivgc-lb-title"><?php echo esc_html( $g['name'] ); ?> leaderboard</div>
                <?php if ( ! empty( $lb['rows'] ) ): ?>
                    <?php foreach ( $lb['rows'] as $e ): ?>
                        <div class="ivgc-lb-row<?php echo ! empty( $e['me'] ) ? ' me' : ''; ?>"><span class="ivgc-lb-rank"><?php echo esc_html( $e['rank'] ); ?></span><span><?php echo esc_html( $e['name'] ); ?></span><span class="ivgc-lb-pts" style="color:<?php echo esc_attr( $g['color'] ); ?>"><?php echo esc_html( $e['pts'] ); ?></span></div>
                    <?php endforeach; ?>
                    <?php if ( ! empty( $lb['me'] ) ): $e = $lb['me']; ?>
                        <div class="ivgc-lb-gap">…</div>
                        <div class="ivgc-lb-row me"><span class="ivgc-lb-rank"><?php echo esc_html( $e['rank'] ); ?></span><span><?php echo esc_html( $e['name'] ); ?></span><span class="ivgc-lb-pts" style="color:<?php echo esc_attr( $g['color'] ); ?>"><?php echo esc_html( $e['pts'] ); ?></span></div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="ivgc-lb-empty">No scores yet.</p>
                <?php endif; ?>
            </div>
            <?php if ( ! $played ): ?>
            <div class="ivgc-panel ivgc-play-area" id="ivgc-play-<?php echo esc_attr( $slug ); ?>" hidden>
                <button type="button" class="ivgc-close">▲ Close game</button>
                <?php echo call_user_func( $g['render'] ); // phpcs:ignore — the game escapes its own output ?>
            </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>
    <script>
    (function() {
        document.querySelectorAll('.ivgc-game').forEach(function(game) {
            if (game.dataset.ivgcReady) return;
            game.dataset.ivgcReady = '1';
            var play   = game.querySelector('.ivgc-play');
            var trophy = game.querySelector('.ivgc-trophy');
            var area   = game.querySelector('.ivgc-play-area');
            var lb     = game.querySelector('.ivgc-lb');
            function show(panel, btn, open) {
                if (!panel) return;
                panel.hidden = !open;
                if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            if (play && area) {
                play.addEventListener('click', function() {
                    var open = area.hidden;
                    show(lb, trophy, false);
                    show(area, play, open);
                    play.textContent = open ? 'Close' : 'Play';
                });
                var close = area.querySelector('.ivgc-close');
                if (close) close.addEventListener('click', function() { show(area, play, false); play.textContent = 'Play'; });
            }
            if (trophy && lb) {
                trophy.addEventListener('click', function() {
                    var open = lb.hidden;
                    if (area && play) { show(area, play, false); play.textContent = 'Play'; }
                    show(lb, trophy, open);
                });
            }
        });
    })();
    </script>
    <?php
    return ob_get_clean();
}