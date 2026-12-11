<?php
/**
 * Shortcodes: [ivy_nerdle] + [ivy_nerdle_widget]
 * Admin: IvyWeb Settings → Ivy Nerdle
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Equation engine ─────────────────────────────────────────────────────────
function ivy_nerdle_tokenize( $expr ) {
    preg_match_all( '/\d+|[+\-*\/]/', $expr, $m );
    return $m[0];
}

function ivy_nerdle_has_leading_zero( $expr ) {
    foreach ( ivy_nerdle_tokenize( $expr ) as $t ) {
        if ( ctype_digit( $t ) && strlen( $t ) > 1 && $t[0] === '0' ) return true;
    }
    return false;
}

// Evaluates a chain like "12+3*4" respecting standard order of operations.
// Returns false on malformed input or division by zero.
function ivy_nerdle_eval( $expr ) {
    $tokens = ivy_nerdle_tokenize( $expr );
    $n = count( $tokens );
    if ( $n === 0 || $n % 2 === 0 ) return false;
    for ( $i = 0; $i < $n; $i++ ) {
        if ( $i % 2 === 0 ) { if ( ! ctype_digit( $tokens[$i] ) ) return false; }
        else { if ( ! in_array( $tokens[$i], ['+','-','*','/'], true ) ) return false; }
    }
    $vals = [ (float) $tokens[0] ];
    $ops  = [];
    for ( $i = 1; $i < $n; $i += 2 ) {
        $op  = $tokens[$i];
        $num = (float) $tokens[$i + 1];
        if ( $op === '*' ) { $vals[ count( $vals ) - 1 ] *= $num; }
        elseif ( $op === '/' ) { if ( $num == 0 ) return false; $vals[ count( $vals ) - 1 ] /= $num; }
        else { $ops[] = $op; $vals[] = $num; }
    }
    $result = $vals[0];
    foreach ( $ops as $i => $op ) {
        $result = $op === '+' ? $result + $vals[ $i + 1 ] : $result - $vals[ $i + 1 ];
    }
    return $result;
}

// Full equation validity check: exactly 8 chars, one '=', a real arithmetic
// statement on the left, a bare integer on the right, no leading zeros.
function ivy_nerdle_validate_equation( $eq ) {
    if ( strlen( $eq ) !== 8 ) return false;
    if ( ! preg_match( '/^[0-9+\-*\/=]+$/', $eq ) ) return false;
    $parts = explode( '=', $eq );
    if ( count( $parts ) !== 2 ) return false;
    [ $left, $right ] = $parts;
    if ( $left === '' || $right === '' ) return false;
    if ( ! preg_match( '/^\d+([+\-*\/]\d+)+$/', $left ) ) return false;
    if ( ! preg_match( '/^\d+$/', $right ) ) return false;
    if ( ivy_nerdle_has_leading_zero( $left ) || ivy_nerdle_has_leading_zero( $right ) ) return false;
    $lval = ivy_nerdle_eval( $left );
    if ( $lval === false ) return false;
    return abs( $lval - (float) $right ) < 0.0001;
}

// Builds a random, valid 8-character equation from a seed (deterministic).
function ivy_nerdle_generate_equation( $seed ) {
    srand( $seed );
    for ( $attempt = 0; $attempt < 3000; $attempt++ ) {
        $op = ['+','-','*','/'][ rand( 0, 3 ) ];
        switch ( $op ) {
            case '+':
                $a = rand( 1, 999 ); $b = rand( 1, 999 ); $result = $a + $b;
                break;
            case '-':
                $a = rand( 1, 999 ); $b = rand( 1, $a ); $result = $a - $b;
                break;
            case '*':
                $a = rand( 1, 99 ); $b = rand( 1, 99 ); $result = $a * $b;
                break;
            default: // '/'
                $b = rand( 1, 99 ); $result = rand( 1, 99 ); $a = $b * $result;
                break;
        }
        $eq = "{$a}{$op}{$b}={$result}";
        if ( ivy_nerdle_validate_equation( $eq ) ) { srand(); return $eq; }
    }
    srand();
    return '10+20=30'; // guaranteed-valid fallback (8 chars)
}

function ivy_nerdle_get_today() {
    $override      = get_option( 'ivy_nerdle_override_equation', '' );
    $override_date = get_option( 'ivy_nerdle_override_date', '' );
    $today         = current_time( 'Y-m-d' );
    if ( $override && $override_date === $today && ivy_nerdle_validate_equation( $override ) ) return $override;
    $seed = (int) str_replace( '-', '', $today ) + 1; // offset so it never syncs with Wordle's seed
    return ivy_nerdle_generate_equation( $seed );
}

// ── Leaderboard builder ─────────────────────────────────────────────────────
// Returns ['rows' => top $limit, 'me' => current user's row if outside the top $limit (else null)].
// Tied scores share a rank (1, 1, 3 …).
function ivy_nerdle_build_leaderboard( $limit ) {
    $uid    = get_current_user_id();
    $scores = get_option( 'ivy_nerdle_scores', [] );
    arsort( $scores );
    $rows = []; $me = null; $pos = 0; $rank = 0; $prev = null;
    foreach ( $scores as $id => $p ) {
        $u = get_userdata( $id );
        if ( ! $u ) continue;
        $pos++;
        $p = (int) $p;
        if ( $p !== $prev ) { $rank = $pos; $prev = $p; }
        $row = [ 'rank' => $rank, 'name' => $u->display_name, 'pts' => $p, 'me' => ( (int) $id === $uid ) ];
        if ( $pos <= $limit ) {
            $rows[] = $row;
        } elseif ( $row['me'] ) {
            $me = $row;
            break;
        }
        if ( $pos >= $limit && ! isset( $scores[ $uid ] ) ) break;
    }
    return [ 'rows' => $rows, 'me' => $me ];
}

// ── Admin settings ───────────────────────────────────────────────────────────
add_action( 'admin_menu', function() {
    add_submenu_page( 'ivyweb-settings', 'Nerdle Settings', 'Ivy Nerdle', 'ivy_admin_access', 'ivy-nerdle-settings', 'ivy_nerdle_settings_page' );
}, 26 );

function ivy_nerdle_settings_page() {
    if ( isset( $_POST['ivy_nerdle_nonce'] ) && wp_verify_nonce( $_POST['ivy_nerdle_nonce'], 'ivy_nerdle_save' ) ) {
        update_option( 'ivy_nerdle_page_url', esc_url_raw( $_POST['nerdle_page_url'] ?? home_url( '/nerdle/' ) ) );
        $oe = strtoupper( sanitize_text_field( $_POST['override_equation'] ?? '' ) );
        $oe = str_replace( ' ', '', $oe );
        if ( ivy_nerdle_validate_equation( $oe ) ) {
            update_option( 'ivy_nerdle_override_equation', $oe );
            update_option( 'ivy_nerdle_override_date', sanitize_text_field( $_POST['override_date'] ?? current_time( 'Y-m-d' ) ) );
            echo '<div class="notice notice-success"><p>Saved.</p></div>';
        } else {
            update_option( 'ivy_nerdle_override_equation', '' );
            if ( $oe !== '' ) echo '<div class="notice notice-error"><p>Override equation must be a valid 8-character equation (e.g. 12+3=15).</p></div>';
            else echo '<div class="notice notice-success"><p>Saved.</p></div>';
        }
    }
    $today = ivy_nerdle_get_today();
    ?>
    <div class="wrap" style="max-width:700px;">
        <h1>🟪 Ivy Nerdle Settings</h1>
        <p>Today's equation: <strong><?php echo esc_html( $today ); ?></strong></p>
        <form method="post" style="margin-top:20px;">
            <?php wp_nonce_field( 'ivy_nerdle_save', 'ivy_nerdle_nonce' ); ?>
            <table class="form-table">
                <tr>
                    <th>Nerdle Page URL</th>
                    <td>
                        <input type="text" name="nerdle_page_url" value="<?php echo esc_attr( get_option( 'ivy_nerdle_page_url', home_url( '/nerdle/' ) ) ); ?>" style="width:100%;max-width:400px;">
                        <p class="description">The URL of the page where you placed <code>[ivy_nerdle]</code>. Used by the dashboard widget's Play button.</p>
                    </td>
                </tr>
                <tr>
                    <th>Override Today's Equation</th>
                    <td>
                        <input type="text" name="override_equation" maxlength="8" placeholder="e.g. 12+3=15" style="letter-spacing:2px;font-size:16px;width:160px;font-family:monospace;" value="<?php echo esc_attr( get_option( 'ivy_nerdle_override_equation', '' ) ); ?>">
                        <input type="date" name="override_date" value="<?php echo esc_attr( get_option( 'ivy_nerdle_override_date', current_time( 'Y-m-d' ) ) ); ?>" style="margin-left:10px;">
                        <p class="description">Leave blank to use the auto-generated equation. Must be exactly 8 characters and mathematically true (one <code>=</code>, no leading zeros).</p>
                    </td>
                </tr>
            </table>
            <?php submit_button( 'Save Settings' ); ?>
        </form>
        <h2>Leaderboard</h2>
        <?php
        $scores = get_option( 'ivy_nerdle_scores', [] );
        if ( empty( $scores ) ) { echo '<p>No scores yet.</p>'; }
        else {
            arsort( $scores );
            echo '<table class="wp-list-table widefat fixed striped" style="max-width:400px;">';
            echo '<thead><tr><th>Player</th><th>Total Points</th><th>Games Played</th></tr></thead><tbody>';
            foreach ( array_slice( $scores, 0, 20, true ) as $uid => $pts ) {
                $u = get_userdata( $uid );
                if ( ! $u ) continue;
                $games = get_user_meta( $uid, 'ivy_nerdle_games', true ) ?: 0;
                echo '<tr><td>' . esc_html( $u->display_name ) . '</td><td>' . esc_html( $pts ) . '</td><td>' . esc_html( $games ) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        ?>
        <p style="margin-top:12px;"><a href="<?php echo wp_nonce_url( admin_url( 'admin.php?page=ivy-nerdle-settings&reset_scores=1' ), 'ivy_nerdle_reset' ); ?>" class="button" onclick="return confirm('Reset all scores?')">Reset All Scores</a></p>
        <?php
        if ( isset( $_GET['reset_scores'] ) && check_admin_referer( 'ivy_nerdle_reset' ) ) {
            delete_option( 'ivy_nerdle_scores' );
            echo '<div class="notice notice-success"><p>Scores reset.</p></div>';
        }
        ?>
    </div>
    <?php
}

// ── AJAX: submit guess ───────────────────────────────────────────────────────
add_action( 'wp_ajax_ivy_nerdle_guess', function() {
    check_ajax_referer( 'ivy_nerdle_nonce', 'nonce' );
    $uid   = get_current_user_id();
    $guess = strtoupper( sanitize_text_field( $_POST['guess'] ?? '' ) );
    $guess = str_replace( ' ', '', $guess );
    $today = current_time( 'Y-m-d' );
    if ( ! ivy_nerdle_validate_equation( $guess ) ) wp_send_json_error( 'Not a valid equation.' );
    $played = get_user_meta( $uid, 'ivy_nerdle_played_' . $today, true );
    if ( $played ) wp_send_json_error( 'Already played today.' );
    $eq  = ivy_nerdle_get_today();
    $len = strlen( $eq );
    $eq_arr    = str_split( $eq );
    $guess_arr = str_split( $guess );
    $result    = [];
    $used      = array_fill( 0, $len, false );
    for ( $i = 0; $i < $len; $i++ ) {
        if ( $guess_arr[$i] === $eq_arr[$i] ) { $result[$i] = 'correct'; $used[$i] = true; }
        else { $result[$i] = 'absent'; }
    }
    for ( $i = 0; $i < $len; $i++ ) {
        if ( $result[$i] === 'correct' ) continue;
        for ( $j = 0; $j < $len; $j++ ) {
            if ( ! $used[$j] && $guess_arr[$i] === $eq_arr[$j] ) { $result[$i] = 'present'; $used[$j] = true; break; }
        }
    }

    // Save ongoing state immediately so a reload can't reset the game
    $guesses_state = get_user_meta( $uid, 'ivy_nerdle_guesses_' . $today, true );
    if ( ! is_array( $guesses_state ) ) $guesses_state = [];
    $guesses_state[] = [ 'guess' => $guess, 'result' => $result ];
    update_user_meta( $uid, 'ivy_nerdle_guesses_' . $today, $guesses_state );

    $won           = ( $guess === $eq );
    $total_guesses = count( $guesses_state );
    $finished      = $won || $total_guesses >= 6;

    if ( $finished ) {
        // Finalize on the server when the game ends
        $pts = $won ? max( 0, 7 - $total_guesses ) : 0;
        update_user_meta( $uid, 'ivy_nerdle_played_' . $today, [ 'guesses' => $total_guesses, 'won' => $won, 'pts' => $pts ] );
        update_user_meta( $uid, 'ivy_nerdle_games', (int) ( get_user_meta( $uid, 'ivy_nerdle_games', true ) ?: 0 ) + 1 );

        $scores = get_option( 'ivy_nerdle_scores', [] );
        $scores[$uid] = ( $scores[$uid] ?? 0 ) + $pts;
        update_option( 'ivy_nerdle_scores', $scores );
    }

    wp_send_json_success( [ 'result' => $result, 'equation' => $eq, 'finished' => $finished, 'won' => $won, 'guesses_count' => $total_guesses ] );
} );

// ── AJAX: save game (fallback endpoint) ──────────────────────────────────────
add_action( 'wp_ajax_ivy_nerdle_save', function() {
    check_ajax_referer( 'ivy_nerdle_nonce', 'nonce' );
    $uid     = get_current_user_id();
    $today   = current_time( 'Y-m-d' );
    $guesses = intval( $_POST['guesses'] ?? 0 );
    $won     = filter_var( $_POST['won'] ?? false, FILTER_VALIDATE_BOOLEAN );
    if ( get_user_meta( $uid, 'ivy_nerdle_played_' . $today, true ) ) wp_send_json_error( 'Already saved.' );
    $pts = $won ? max( 0, 7 - $guesses ) : 0;
    update_user_meta( $uid, 'ivy_nerdle_played_' . $today, [ 'guesses' => $guesses, 'won' => $won, 'pts' => $pts ] );
    update_user_meta( $uid, 'ivy_nerdle_games', (int) ( get_user_meta( $uid, 'ivy_nerdle_games', true ) ?: 0 ) + 1 );
    $scores = get_option( 'ivy_nerdle_scores', [] );
    $scores[$uid] = ( $scores[$uid] ?? 0 ) + $pts;
    update_option( 'ivy_nerdle_scores', $scores );
    $lb = ivy_nerdle_build_leaderboard( 10 );
    wp_send_json_success( [ 'pts' => $pts, 'leaderboard' => $lb ] );
} );

// ── AJAX: leaderboard ─────────────────────────────────────────────────────────
add_action( 'wp_ajax_ivy_nerdle_leaderboard', function() {
    check_ajax_referer( 'ivy_nerdle_nonce', 'nonce' );
    $lb = ivy_nerdle_build_leaderboard( 10 );
    wp_send_json_success( $lb );
} );

// ── Game board renderer ──────────────────────────────────────────────────────
function ivy_nerdle_render() {
    if ( ! is_user_logged_in() ) return '<p>Please log in to play.</p>';
    $uid    = get_current_user_id();
    $today  = current_time( 'Y-m-d' );
    $nonce  = wp_create_nonce( 'ivy_nerdle_nonce' );
    $ajax   = admin_url( 'admin-ajax.php' );
    $played = get_user_meta( $uid, 'ivy_nerdle_played_' . $today, true );
    $lb = ivy_nerdle_build_leaderboard( 10 );
    ob_start(); ?>
    <div class="ivn-wrap" data-saved-guesses="<?php echo esc_attr( wp_json_encode( get_user_meta( $uid, 'ivy_nerdle_guesses_' . $today, true ) ?: [] ) ); ?>">
        <div class="ivn-header">
            <h2 class="ivn-title">🟪 IvyNerdle</h2>
            <p class="ivn-subtitle"><?php echo esc_html( current_time( 'l, F j' ) ); ?></p>
        </div>
        <?php if ( $played ): ?>
        <div class="ivn-played-msg">
            <?php if ( $played['won'] ): ?>
                <div class="ivn-result win">🎉 You got it in <?php echo esc_html( $played['guesses'] ); ?> <?php echo $played['guesses'] === 1 ? 'guess' : 'guesses'; ?>! +<?php echo esc_html( $played['pts'] ); ?> pts</div>
            <?php else: ?>
                <div class="ivn-result loss">😔 Better luck tomorrow! The equation was <strong><?php echo esc_html( ivy_nerdle_get_today() ); ?></strong></div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="ivn-board" id="ivn-board">
            <?php for ( $r = 0; $r < 6; $r++ ): ?>
            <div class="ivn-row" id="ivn-row-<?php echo $r; ?>">
                <?php for ( $c = 0; $c < 8; $c++ ): ?>
                <div class="ivn-tile" id="ivn-tile-<?php echo $r; ?>-<?php echo $c; ?>"></div>
                <?php endfor; ?>
            </div>
            <?php endfor; ?>
        </div>
        <div id="ivn-message" class="ivn-message"></div>
        <div class="ivn-keyboard" id="ivn-keyboard">
            <?php foreach ( [ ['1','2','3','4','5','6','7','8','9','0'], ['+','-','*','/','='], ['ENTER','⌫'] ] as $row ): ?>
            <div class="ivn-kb-row">
                <?php foreach ( $row as $key ): ?>
                <button class="ivn-kb-key<?php echo strlen( $key ) > 1 ? ' ivn-kb-wide' : ''; ?>" data-key="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $key ); ?></button>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="ivn-leaderboard" id="ivn-leaderboard">
            <h3 class="ivn-lb-title">🏆 All-Time Leaderboard</h3>
            <div class="ivn-lb-list" id="ivn-lb-list">
                <?php foreach ( $lb['rows'] as $entry ): ?>
                <div class="ivn-lb-row<?php echo $entry['me'] ? ' ivn-lb-me' : ''; ?>">
                    <span class="ivn-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivn-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivn-lb-pts"><?php echo esc_html( $entry['pts'] ); ?> pts</span>
                </div>
                <?php endforeach; ?>
                <?php if ( $lb['me'] ): $entry = $lb['me']; ?>
                <div class="ivn-lb-gap">…</div>
                <div class="ivn-lb-row<?php echo $entry['me'] ? ' ivn-lb-me' : ''; ?>">
                    <span class="ivn-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivn-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivn-lb-pts"><?php echo esc_html( $entry['pts'] ); ?> pts</span>
                </div>
                <?php endif; ?>
                <?php if ( empty( $lb['rows'] ) ): ?><div class="ivn-lb-empty">No scores yet — be the first!</div><?php endif; ?>
            </div>
        </div>
    </div>
    <style>
    .ivn-wrap { max-width:520px; margin:0 auto; font-family:'Inter',sans-serif; padding:20px 10px; }
    .ivn-header { text-align:center; margin-bottom:20px; border-bottom:1px solid rgba(0,0,0,.1); padding-bottom:14px; }
    .ivn-title { font-size:1.8rem; font-weight:700; margin:0 0 4px; letter-spacing:2px; color:#1e293b; }
    .ivn-subtitle { font-size:0.85rem; color:#94a3b8; margin:0; }
    .ivn-board { display:flex; flex-direction:column; gap:6px; align-items:center; margin-bottom:16px; }
    .ivn-row { display:flex; gap:5px; }
    .ivn-tile { width:44px; height:44px; border:2px solid #d1d5db; display:flex; align-items:center; justify-content:center; font-size:1.25rem; font-weight:700; color:#1e293b; border-radius:4px; transition:border-color .1s; user-select:none; }
    .ivn-tile.filled { border-color:#9ca3af; animation:ivn-pop .1s ease; }
    .ivn-tile.correct { background:#22c55e; border-color:#22c55e; color:#fff; }
    .ivn-tile.present { background:#8b5cf6; border-color:#8b5cf6; color:#fff; }
    .ivn-tile.absent  { background:#374151; border-color:#374151; color:#fff; }
    .ivn-tile.shake { animation:ivn-shake .5s ease; }
    .ivn-tile.flip  { animation:ivn-flip .5s ease forwards; }
    @keyframes ivn-pop   { 0%,100% { transform:scale(1); } 50% { transform:scale(1.12); } }
    @keyframes ivn-shake { 0%,100% { transform:translateX(0); } 20%,60% { transform:translateX(-4px); } 40%,80% { transform:translateX(4px); } }
    @keyframes ivn-flip  { 0% { transform:rotateX(0); } 50% { transform:rotateX(-90deg); } 100% { transform:rotateX(0); } }
    .ivn-message { text-align:center; height:28px; font-size:0.9rem; font-weight:600; color:#1e293b; margin-bottom:8px; }
    .ivn-keyboard { display:flex; flex-direction:column; gap:6px; align-items:center; margin-bottom:24px; }
    .ivn-kb-row { display:flex; gap:5px; }
    .ivn-kb-key { height:48px; min-width:38px; padding:0 8px; border:none; border-radius:6px; background:#e2e8f0; font-size:0.9rem; font-weight:700; cursor:pointer; color:#1e293b; transition:background .1s; user-select:none; }
    .ivn-kb-wide { min-width:64px; font-size:0.8rem; }
    .ivn-kb-key:hover { background:#cbd5e1; }
    .ivn-kb-key.correct { background:#22c55e; color:#fff; }
    .ivn-kb-key.present { background:#8b5cf6; color:#fff; }
    .ivn-kb-key.absent  { background:#6b7280; color:#fff; }
    .ivn-result { text-align:center; padding:16px 20px; border-radius:12px; font-size:1rem; font-weight:600; margin-bottom:20px; }
    .ivn-result.win  { background:#ede9fe; color:#5b21b6; border:1px solid #c4b5fd; }
    .ivn-result.loss { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
    .ivn-leaderboard { border-top:1px solid rgba(0,0,0,.1); padding-top:16px; }
    .ivn-lb-title { font-size:1rem; font-weight:700; margin:0 0 12px; color:#1e293b; }
    .ivn-lb-row { display:flex; align-items:center; gap:10px; padding:7px 10px; border-radius:8px; margin-bottom:4px; }
    .ivn-lb-row.ivn-lb-me { background:#ede9fe; }
    .ivn-lb-rank { font-size:0.85rem; font-weight:700; color:#94a3b8; width:20px; flex-shrink:0; }
    .ivn-lb-name { flex:1; font-size:0.9rem; color:#1e293b; font-weight:500; }
    .ivn-lb-pts  { font-size:0.85rem; font-weight:700; color:#8b5cf6; }
    .ivn-lb-empty { font-size:0.9rem; color:#94a3b8; font-style:italic; padding:8px 10px; }
    .ivn-lb-gap { text-align:center; color:#94a3b8; font-size:0.85rem; line-height:1; padding:0 0 4px; }
    </style>
    <script>
    (function() {
        var EQ_LEN = 8, MAX_ROWS = 6;
        var ajaxUrl = <?php echo json_encode( $ajax ); ?>;
        var nonce   = <?php echo json_encode( $nonce ); ?>;
        var wrap = document.querySelector('.ivn-wrap');
        if (!wrap) return;
        var savedGuesses = JSON.parse(wrap.dataset.savedGuesses || '[]');
        var currentRow = 0, currentCol = 0, currentGuess = [], gameOver = false, keyStates = {};

        function getTile(r,c) { return document.getElementById('ivn-tile-'+r+'-'+c); }
        function showMessage(msg,dur) { var el=document.getElementById('ivn-message'); if(!el)return; el.textContent=msg; if(dur)setTimeout(function(){el.textContent='';},dur); }

        function addChar(ch) { if(gameOver||currentCol>=EQ_LEN)return; currentGuess.push(ch); var t=getTile(currentRow,currentCol); t.textContent=ch; t.classList.add('filled'); currentCol++; }
        function deleteChar() { if(gameOver||currentCol<=0)return; currentCol--; currentGuess.pop(); var t=getTile(currentRow,currentCol); t.textContent=''; t.classList.remove('filled'); }
        function shakeTiles() { for(var c=0;c<EQ_LEN;c++){(function(c){var t=getTile(currentRow,c);t.classList.add('shake');t.addEventListener('animationend',function(){this.classList.remove('shake');},{once:true});})(c);} }

        function applyKeyState(key, state) {
            var kb = document.querySelector('.ivn-kb-key[data-key="'+key+'"]');
            if(kb){
                var cur = keyStates[key];
                if(state==='correct'||(state==='present'&&cur!=='correct')||(state==='absent'&&!cur)){
                    kb.className = kb.className.replace(/\b(correct|present|absent)\b/g,'').trim();
                    kb.classList.add(state);
                    keyStates[key] = state;
                }
            }
        }

        function revealRowInstant(rowIdx, guessStr, resultArr) {
            var chars = guessStr.split('');
            for(var c=0; c<EQ_LEN; c++) {
                var t = getTile(rowIdx, c);
                t.textContent = chars[c];
                t.classList.add('filled', resultArr[c]);
                applyKeyState(chars[c], resultArr[c]);
            }
        }

        // Restore past progress instantly on load if any exists
        if (savedGuesses.length > 0) {
            savedGuesses.forEach(function(item, idx) {
                revealRowInstant(idx, item.guess, item.result);
            });
            currentRow = savedGuesses.length;
            if (currentRow >= MAX_ROWS || savedGuesses[savedGuesses.length - 1].guess === <?php echo json_encode( ivy_nerdle_get_today() ); ?>) {
                gameOver = true;
            }
        }

        function revealRow(result,guess,cb) {
            for(var c=0;c<EQ_LEN;c++){(function(col,state){
                setTimeout(function(){
                    var t=getTile(currentRow-1,col); t.classList.add('flip');
                    setTimeout(function(){
                        t.classList.add(state);
                        applyKeyState(guess[col], state);
                        if(col===EQ_LEN-1&&cb)cb();
                    },200);
                },col*220);
            })(c,result[c]);}
        }

        function submitGuess() {
            if(gameOver||currentCol<EQ_LEN){if(currentCol<EQ_LEN){shakeTiles();showMessage('Not enough characters',1500);}return;}
            var guess=currentGuess.join('');
            var fd=new FormData(); fd.append('action','ivy_nerdle_guess'); fd.append('nonce',nonce); fd.append('guess',guess);
            fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(data){
                if(!data.success){shakeTiles();showMessage(data.data||'Not a valid equation',1500);return;}
                var result=data.data.result, equation=data.data.equation, finished=data.data.finished, won=data.data.won;
                currentRow++;
                revealRow(result,guess.split(''),function(){
                    if(finished){
                        gameOver=true;
                        if(won){
                            var msgs=['Genius!','Magnificent!','Impressive!','Splendid!','Great!','Phew!'];
                            showMessage(msgs[Math.min(data.data.guesses_count-1,5)]);
                        } else {
                            showMessage('The equation was '+equation,0);
                        }
                        // Reload to show the final result block
                        setTimeout(function(){ location.reload(); }, 2000);
                    }
                });
                currentCol=0; currentGuess=[];
            });
        }

        document.querySelectorAll('.ivn-kb-key').forEach(function(btn){
            btn.addEventListener('click',function(){
                var key=this.dataset.key;
                if(key==='⌫'||key==='BACKSPACE')deleteChar();
                else if(key==='ENTER')submitGuess();
                else if(key.length===1)addChar(key);
            });
        });
        document.addEventListener('keydown',function(e){
            if(e.ctrlKey||e.altKey||e.metaKey)return;
            var key=e.key;
            if(key==='Backspace')deleteChar();
            else if(key==='Enter')submitGuess();
            else if(/^[0-9+\-*\/=]$/.test(key))addChar(key);
        });
    })();
    </script>
    <?php
    return ob_get_clean();
}

// ── [ivy_nerdle] shortcode ───────────────────────────────────────────────────
add_shortcode( 'ivy_nerdle', 'ivy_nerdle_render' );

// ── [ivy_nerdle_widget] shortcode ────────────────────────────────────────────
add_shortcode( 'ivy_nerdle_widget', function() {
    if ( ! is_user_logged_in() ) return '';
    $uid    = get_current_user_id();
    $today  = current_time( 'Y-m-d' );
    $nonce  = wp_create_nonce( 'ivy_nerdle_nonce' );
    $played = get_user_meta( $uid, 'ivy_nerdle_played_' . $today, true );
    $lb = ivy_nerdle_build_leaderboard( 5 );
    ob_start(); ?>
    <style>
    .ivnw-wrap { font-family:'Inter',sans-serif; }
    .ivnw-status { text-align:center; padding:10px; border-radius:10px; margin-bottom:12px; font-weight:600; font-size:0.9rem; }
    .ivnw-status.win   { background:#ede9fe; color:#5b21b6; }
    .ivnw-status.loss  { background:#fee2e2; color:#991b1b; }
    .ivnw-status.unplayed { background:rgba(0,0,0,.06); color:#475569; }
    .ivnw-play-btn { display:block; width:100%; padding:10px; border-radius:10px; background:#8b5cf6; color:#fff; border:none; cursor:pointer; font-size:0.95rem; font-weight:700; text-align:center; transition:background .15s; margin-bottom:14px; }
    .ivnw-play-btn:hover { background:#7c3aed; }
    .ivnw-collapse-btn { display:block; width:100%; padding:7px; border-radius:10px; background:rgba(0,0,0,.06); color:#64748b; border:none; cursor:pointer; font-size:0.85rem; font-weight:600; text-align:center; transition:background .15s; margin-bottom:10px; }
    .ivnw-collapse-btn:hover { background:rgba(0,0,0,.1); }
    .ivnw-lb-title { font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:rgba(0,0,0,.4); margin-bottom:6px; }
    .ivnw-lb-row { display:flex; align-items:center; gap:8px; padding:4px 0; border-bottom:1px solid rgba(0,0,0,.06); font-size:0.85rem; }
    .ivnw-lb-row:last-child { border-bottom:none; }
    .ivnw-lb-row.me { font-weight:700; }
    .ivnw-lb-rank { color:#94a3b8; width:16px; flex-shrink:0; font-size:0.8rem; }
    .ivnw-lb-name { flex:1; color:#1e293b; }
    .ivnw-lb-pts  { color:#8b5cf6; font-weight:700; font-size:0.8rem; }
    .ivnw-lb-gap { text-align:center; color:#94a3b8; font-size:0.8rem; line-height:1; padding:2px 0; border-bottom:1px solid rgba(0,0,0,.06); }
    .ivnw-game-area { display:none; margin-top:10px; border-top:1px solid rgba(0,0,0,.08); padding-top:10px; }
    </style>
    <div class="ivnw-wrap">
        <?php if ( $played ): ?>
            <div class="ivnw-status <?php echo $played['won'] ? 'win' : 'loss'; ?>">
                <?php if ( $played['won'] ): ?>
                    🎉 Solved in <?php echo esc_html( $played['guesses'] ); ?> <?php echo $played['guesses'] === 1 ? 'guess' : 'guesses'; ?> · +<?php echo esc_html( $played['pts'] ); ?> pts
                <?php else: ?>
                    😔 Better luck tomorrow! The equation was <strong><?php echo esc_html( ivy_nerdle_get_today() ); ?></strong>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="ivnw-status unplayed">🟪 Today's Ivy Nerdle is waiting!</div>
            <button class="ivnw-play-btn" id="ivnw-play-btn">▶ Play Today's Nerdle</button>
            <div class="ivnw-game-area" id="ivnw-game-area">
                <button class="ivnw-collapse-btn" id="ivnw-collapse-btn">▲ Collapse</button>
                <?php echo ivy_nerdle_render(); ?>
            </div>
        <?php endif; ?>
        <?php if ( ! empty( $lb['rows'] ) ): ?>
        <div class="ivnw-lb-title">🏆 Leaderboard</div>
        <?php foreach ( $lb['rows'] as $entry ): ?>
                <div class="ivnw-lb-row<?php echo $entry['me'] ? ' me' : ''; ?>">
                    <span class="ivnw-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivnw-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivnw-lb-pts"><?php echo esc_html( $entry['pts'] ); ?></span>
                </div>
                <?php endforeach; ?>
                <?php if ( $lb['me'] ): $entry = $lb['me']; ?>
                <div class="ivnw-lb-gap">…</div>
                <div class="ivnw-lb-row<?php echo $entry['me'] ? ' me' : ''; ?>">
                    <span class="ivnw-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivnw-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivnw-lb-pts"><?php echo esc_html( $entry['pts'] ); ?></span>
                </div>
                <?php endif; ?>
        <?php endif; ?>
    </div>
    <script>
    (function() {
        var playBtn     = document.getElementById('ivnw-play-btn');
        var gameArea    = document.getElementById('ivnw-game-area');
        var collapseBtn = document.getElementById('ivnw-collapse-btn');
        if (playBtn && gameArea) {
            playBtn.addEventListener('click', function() { playBtn.style.display='none'; gameArea.style.display='block'; });
        }
        if (collapseBtn && gameArea) {
            collapseBtn.addEventListener('click', function() { gameArea.style.display='none'; if(playBtn)playBtn.style.display='block'; });
        }
    })();
    </script>
    <?php
    return ob_get_clean();
} );
