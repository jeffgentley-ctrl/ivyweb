<?php
/**
 * Shortcodes: [ivy_wordle] + [ivy_wordle_widget]
 * Admin: IvyWeb Settings → Ivy Wordle
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Word list ────────────────────────────────────────────────────────────────
function ivy_wordle_word_list() {
    $words = [
        'TROUT','ROUTE','TRASH','TRUCK','DRAIN','HAULS','MAPLE','BIRCH',
        'CEDAR','BLOOM','LEAFY','GREEN','ROOTS','VINES','DUMPS','TRASH',
        'CHUTE','MOTTO','PULSE','POWER','VALVE','MOTOR',
        'ABOUT','ABOVE','ABUSE','ACTOR','ACUTE','ADMIT','ADOPT','ADULT',
        'AFTER','AGAIN','AGILE','AGREE','AHEAD','ALARM','ALBUM',
        'ALERT','ALIKE','ALIGN','ALIVE','ALLEY','ALLOW','ALONE','ALONG',
        'ALTER','ANGEL','ANGER','ANGLE','ANGRY','ANNEX','ANNOY',
        'ANVIL','APART','APPLE','APPLY','APRON','APTLY',
        'ARENA','ARGUE','ARISE','ARMOR','AROMA','ARRAY','ARROW',
        'ASKEW','ATLAS','ATONE','ATTIC','AUDIT','AVAIL','AVOID',
        'AWAKE','AWARD','AWARE','AWFUL','BADLY','BAKER','BASIC','BASIS',
        'BATCH','BEACH','BEARD','BEAST','BEGIN','BEING','BELOW',
        'BENCH','BIBLE','BIRTH','BISON','BLAND',
        'BLANK','BLAST','BLAZE','BLEND','BLESS','BLIND','BLISS','BLOCK',
        'BLOOD','BLOOM','BLOWN','BOARD','BONUS','BOOST','BOOTH',
        'BOUND','BRAIN','BRAND','BRAVE','BREAD','BREAK','BREED','BRICK',
        'BRIDE','BRIEF','BRING','BROAD','BROKE','BROOK','BROWN','BRUSH',
        'BUILD','BUILT','BUNCH','BURNT','BURST','BUYER','CABIN','CABLE',
        'CAMEL','CANDY','CARGO','CARRY','CAUSE','CEASE','CHAIN','CHALK',
        'CHAOS','CHARM','CHASE','CHEAP','CHEAT','CHECK','CHEEK','CHESS',
        'CHEST','CHIEF','CHILD','CHOIR','CIVIC','CLAIM','CLAMP','CLANG',
        'CLASH','CLASP','CLASS','CLEAN','CLEAR','CLERK','CLICK','CLIFF',
        'CLING','CLOCK','CLONE','CLOSE','CLOTH','CLOUD','CLOWN','COACH',
        'COAST','COMET','COMIC','COMMA','CORAL','COUCH','COULD','COUNT',
        'COVER','CRAFT','CRANE','CRASH','CREAK','CREEK','CRISP','CROSS',
        'CROWD','CROWN','CRUDE','CRUST','CURVE','CYCLE','DAILY','DANCE',
        'DEALT','DECOY','DELAY','DEMON','DENSE','DEPOT','DEPTH',
        'DIRTY','DITCH','DIZZY','DODGE','DOING','DOUBT','DOUGH',
        'DRAFT','DRAMA','DRAWL','DREAM','DRESS','DRIFT','DRINK',
        'DRIVE','DRONE','DROVE','DRUMS','DRUNK','DRYER','DUSTY','DWARF',
        'EAGER','EARLY','EARTH','EIGHT','ELBOW','ELITE','EMBER',
        'EMPTY','ENEMY','ENJOY','ENTER','ENTRY','EQUAL','EVERY',
        'EXACT','EXCEL','EXIST','EXTRA','FABLE','FACET','FAINT','FAITH',
        'FALSE','FANCY','FAULT','FEAST','FENCE','FERRY','FETCH','FEVER',
        'FIBER','FIELD','FIFTH','FIFTY','FIGHT','FINAL','FIRST','FIXED',
        'FIZZY','FLAME','FLASK','FLATS','FLEET','FLESH','FLOAT','FLOOD',
        'FLOOR','FLORA','FLOSS','FLOUR','FLOWN','FLUTE','FOCAL','FOLLY',
        'FORAY','FORCE','FORGE','FORTH','FORUM','FOUND','FRAME','FRANK',
        'FRAUD','FRESH','FRONT','FROST','FROZE','FULLY','FUNGI','FUNNY',
        'GIVEN','GLAND','GLASS','GLOOM','GLOSS','GLOVE','GOING','GRACE',
        'GRADE','GRAND','GRANT','GRASP','GRASS','GRATE','GRAVE','GREAT',
        'GREED','GRIEF','GRILL','GRIND','GROAN','GROIN','GROOM','GROSS',
        'GROUP','GROVE','GROWN','GRUEL','GRUMP','GUARD','GUIDE','GUILD',
        'GUISE','GUSTO','HABIT','HAPPY','HARSH','HASTY','HEART','HEAVY',
        'HENCE','HERBS','HINGE','HIPPO','HOIST','HOLLY','HOMER','HONOR',
        'HORNS','HORSE','HOTEL','HOUSE','HUMAN','HUMOR','HURRY','HYDRA',
        'IDIOM','IMAGE','IMPEL','INDEX','INFER','INGOT','INNER','INPUT',
        'INTRO','ISSUE','IVORY','JAUNT','JERKY','JEWEL','JOINT','JOUST',
        'JUDGE','JUICE','JUICY','JUMBO','JUMPY','KAYAK','KEBAB','KNACK',
        'KNEEL','KNIFE','KNOCK','KNOWN','LABEL','LANCE','LARGE','LASER',
        'LATCH','LATER','LATHE','LAUGH','LAYER','LEAKY','LEAPT',
        'LEARN','LEASE','LEASH','LEAST','LEAVE','LEDGE','LEMON','LEVEL',
        'LIGHT','LIMIT','LINEN','LINER','LIVER','LOCAL','LODGE','LOGIC',
        'LOOSE','LOVER','LOWER','LUCID','LUNAR','LUNCH','LUSTY','LYRIC',
        'MAGIC','MAJOR','MANOR','MARCH','MATCH','MEDIA','MERIT','METAL',
        'MIGHT','MINOR','MINUS','MIXED','MODEL','MOGUL','MONEY','MONTH',
        'MORAL','MOTOR','MOUND','MOUNT','MOURN','MOUTH','MOVED','MUDDY',
        'MULTI','MUSIC','NAIVE','NASTY','NERVE','NEVER','NEWER','NIGHT',
        'NINJA','NOBLE','NOISE','NORMS','NORTH','NOTED','NOVEL','NURSE',
        'NYMPH','OCCUR','OCEAN','OFFER','OFTEN','OLIVE','ONSET','OPTIC',
        'ORDER','ORGAN','OTHER','OUGHT','OUTER','OVARY','OXIDE','OZONE',
        'PACED','PAINT','PANEL','PANIC','PAPER','PATCH','PAUSE','PEACE',
        'PEACH','PEARL','PENNY','PERCH','PHASE','PHONE','PHOTO','PIANO',
        'PILOT','PITCH','PIXEL','PIZZA','PLACE','PLAIN','PLANE','PLANT',
        'PLATE','PLAZA','PLEAD','PLUMB','PLUME','PLUMP','PLUNK','PLUSH',
        'POINT','POKER','POLAR','POUCH','POUND','POWER','PRESS','PRICE',
        'PRIDE','PRIME','PRINT','PRIOR','PRIZE','PROBE','PRONE','PRONG',
        'PROSE','PROUD','PROVE','PROXY','PULSE','PUPIL','PURGE','QUEEN',
        'QUERY','QUEST','QUEUE','QUICK','QUIET','QUOTA','QUOTE','RACER',
        'RADAR','RADIO','RAISE','RALLY','RANCH','RANGE','RAPID','RATIO',
        'REACH','REACT','REALM','REBEL','REFER','REIGN','RELAX','RENEW',
        'REPAY','REPLY','REUSE','REVEL','RISKY','RIVAL','RIVER','ROBIN',
        'ROBOT','ROCKY','ROUGE','ROUGH','ROUND','ROWDY','RULER','RURAL',
        'RUSTY','SADLY','SAINT','SALAD','SAUCE','SCALE','SCARE','SCENE',
        'SCORE','SCOUT','SEIZE','SENSE','SERVE','SEVEN','SHADE','SHAFT',
        'SHAKE','SHALL','SHAME','SHAPE','SHARE','SHARK','SHARP','SHEEP',
        'SHEER','SHELF','SHELL','SHIFT','SHINE','SHIRT','SHOCK','SHORE',
        'SHORT','SHOUT','SHRUB','SIEGE','SIGMA','SINCE','SIXTH','SIXTY',
        'SKATE','SKILL','SKIMP','SKULL','SLASH','SLATE','SLAVE','SLEEP',
        'SLEET','SLIDE','SLOPE','SLOTH','SLUMP','SMART','SMASH','SMILE',
        'SMOKE','SNACK','SNAKE','SNARE','SNEAK','SOLAR','SOLID','SOLVE',
        'SONIC','SORRY','SOUTH','SPACE','SPARE','SPARK','SPEAK','SPEND',
        'SPICE','SPINE','SPLIT','SPOKE','SPOON','SPORT','SPOUT','SPRAY',
        'SPREE','SPRIG','SQUAD','SQUAT','SQUID','STACK','STAFF','STAGE',
        'STAIN','STAIR','STAKE','STALE','STALL','STAMP','STAND','STARK',
        'START','STASH','STATE','STAYS','STEAL','STEAM','STEEL','STEEP',
        'STEER','STERN','STICK','STIFF','STILL','STOCK','STOMP','STONE',
        'STOOD','STORE','STORM','STORY','STOVE','STRAP','STRAW','STRIP',
        'STUCK','STUDY','STUFF','STUMP','STYLE','SUGAR','SUITE','SUPER',
        'SURGE','SWAMP','SWEAR','SWEEP','SWEET','SWEPT','SWIFT','SWIRL',
        'SWORD','SWORE','SWUNG','SYRUP','TABBY','TABLE','TAKEN','TALON',
        'TANGO','TASTE','TEACH','TEMPO','TENSE','TENTH','TEPID','TERMS',
        'TERRA','THORN','THREE','THREW','THROW','THEME','THERE','THICK',
        'THING','THINK','THIRD','TIGER','TIGHT','TIMER','TIRED','TITLE',
        'TODAY','TOKEN','TONAL','TONIC','TOPIC','TOTAL','TOUCH','TOUGH',
        'TOWER','TOXIC','TRACE','TRACK','TRADE','TRAIL','TRAIN','TRAIT',
        'TRAWL','TREAD','TREAT','TREND','TRIAL','TRIBE','TRICK',
        'TRIED','TROOP','TROVE','TRULY','TRUMP','TRUNK','TRUST','TRUTH',
        'TULIP','TUNER','TUNIC','TUPLE','TUMOR','TUTOR','TWIST','TYING',
        'ULTRA','UNCUT','UNDER','UNIFY','UNION','UNITE','UNTIL','UPPER',
        'UPSET','URBAN','USHER','USUAL','UTTER','VALID','VALUE','VALVE',
        'VAULT','VENOM','VENUE','VERSE','VIGOR','VIRAL','VISTA','VITAL',
        'VIVID','VOCAL','VOICE','VOTER','VOWED','WAGER','WATCH','WATER',
        'WEARY','WEAVE','WEEDY','WEIRD','WHALE','WHEAT','WHEEL','WHERE',
        'WHILE','WHIFF','WHIRL','WIDEN','WIELD','WINDY','WITTY','WOMAN',
        'WOMEN','WORLD','WORRY','WORSE','WORST','WORTH','WOULD','WOUND',
        'WRIST','YACHT','YEARN','YIELD','YOUNG','YOUTH','ZESTY','ZONAL',
    ];
    $custom = get_option('ivy_wordle_custom_words', '');
    if ($custom) {
        $extra = array_filter(array_map('strtoupper', array_map('trim', explode("\n", $custom))));
        // Filter for valid 5-letter alphabetical words (allows custom words >= 5 if sliced, but Wordle strictly requires 5-letter chunks)
        $valid_extra = [];
        foreach($extra as $w) {
            if (strlen($w) === 5 && ctype_alpha($w)) {
                $valid_extra[] = $w;
            }
        }
        $words = array_merge($words, $valid_extra);
    }
    return array_unique($words);
}

function ivy_wordle_get_today() {
    $override      = get_option('ivy_wordle_override_word', '');
    $override_date = get_option('ivy_wordle_override_date', '');
    $today         = current_time('Y-m-d');
    if ($override && $override_date === $today) return strtoupper($override);
    $words = ivy_wordle_word_list();
    $seed  = (int) str_replace('-', '', $today);
    srand($seed);
    $idx = array_rand($words);
    srand();
    return $words[$idx];
}

// ── Leaderboard builder ─────────────────────────────────────────────────────
// Returns ['rows' => top $limit, 'me' => current user's row if outside the top $limit (else null)].
// Tied scores share a rank (1, 1, 3 …).
function ivy_wordle_build_leaderboard( $limit ) {
    $uid    = get_current_user_id();
    $scores = get_option( 'ivy_wordle_scores', [] );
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
add_action('admin_menu', function() {
    add_submenu_page( 'ivyweb-settings', 'Wordle Settings', 'Ivy Wordle', 'ivy_admin_access', 'ivy-wordle-settings', 'ivy_wordle_settings_page' );
}, 25);

function ivy_wordle_settings_page() {
    if (isset($_POST['ivy_wordle_nonce']) && wp_verify_nonce($_POST['ivy_wordle_nonce'], 'ivy_wordle_save')) {
        update_option('ivy_wordle_custom_words', sanitize_textarea_field($_POST['custom_words'] ?? ''));
        update_option('ivy_wordle_page_url', esc_url_raw($_POST['wordle_page_url'] ?? home_url('/wordle/')));
        $ow = strtoupper(sanitize_text_field($_POST['override_word'] ?? ''));
        if (strlen($ow) === 5 && ctype_alpha($ow)) {
            update_option('ivy_wordle_override_word', $ow);
            update_option('ivy_wordle_override_date', sanitize_text_field($_POST['override_date'] ?? current_time('Y-m-d')));
        } else {
            update_option('ivy_wordle_override_word', '');
        }
        echo '<div class="notice notice-success"><p>Saved.</p></div>';
    }
    $today = ivy_wordle_get_today();
    ?>
    <div class="wrap" style="max-width:700px;">
        <h1>🟩 Ivy Wordle Settings</h1>
        <p>Today's word: <strong><?php echo esc_html($today); ?></strong></p>
        <form method="post" style="margin-top:20px;">
            <?php wp_nonce_field('ivy_wordle_save', 'ivy_wordle_nonce'); ?>
            <table class="form-table">
                <tr>
                    <th>Wordle Page URL</th>
                    <td>
                        <input type="text" name="wordle_page_url" value="<?php echo esc_attr(get_option('ivy_wordle_page_url', home_url('/wordle/'))); ?>" style="width:100%;max-width:400px;">
                        <p class="description">The URL of the page where you placed <code>[ivy_wordle]</code>. Used by the dashboard widget's Play button.</p>
                    </td>
                </tr>
                <tr>
                    <th>Override Today's Word</th>
                    <td>
                        <input type="text" name="override_word" maxlength="5" placeholder="5-letter word" style="text-transform:uppercase;letter-spacing:2px;font-size:16px;width:140px;" value="<?php echo esc_attr(get_option('ivy_wordle_override_word','')); ?>">
                        <input type="date" name="override_date" value="<?php echo esc_attr(get_option('ivy_wordle_override_date', current_time('Y-m-d'))); ?>" style="margin-left:10px;">
                        <p class="description">Leave blank to use the auto-generated word. Word must be exactly 5 letters.</p>
                    </td>
                </tr>
                <tr>
                    <th>Company Words</th>
                    <td>
                        <textarea name="custom_words" rows="6" style="width:100%;font-family:monospace;"><?php echo esc_textarea(get_option('ivy_wordle_custom_words','')); ?></textarea>
                        <p class="description">One 5-letter word per line. These are added to the standard word pool.</p>
                    </td>
                </tr>
            </table>
            <?php submit_button('Save Settings'); ?>
        </form>
        <h2>Leaderboard</h2>
        <?php
        $scores = get_option('ivy_wordle_scores', []);
        if (empty($scores)) { echo '<p>No scores yet.</p>'; }
        else {
            arsort($scores);
            echo '<table class="wp-list-table widefat fixed striped" style="max-width:400px;">';
            echo '<thead><tr><th>Player</th><th>Total Points</th><th>Games Played</th></tr></thead><tbody>';
            foreach (array_slice($scores, 0, 20, true) as $uid => $pts) {
                $u = get_userdata($uid);
                if (!$u) continue;
                $games = get_user_meta($uid, 'ivy_wordle_games', true) ?: 0;
                echo '<tr><td>' . esc_html($u->display_name) . '</td><td>' . esc_html($pts) . '</td><td>' . esc_html($games) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        ?>
        <p style="margin-top:12px;"><a href="<?php echo wp_nonce_url(admin_url('admin.php?page=ivy-wordle-settings&reset_scores=1'), 'ivy_wordle_reset'); ?>" class="button" onclick="return confirm('Reset all scores?')">Reset All Scores</a></p>
        <?php
        if (isset($_GET['reset_scores']) && check_admin_referer('ivy_wordle_reset')) {
            delete_option('ivy_wordle_scores');
            echo '<div class="notice notice-success"><p>Scores reset.</p></div>';
        }
        ?>
    </div>
    <?php
}

// ── AJAX: submit guess ───────────────────────────────────────────────────────
add_action('wp_ajax_ivy_wordle_guess', function() {
    check_ajax_referer('ivy_wordle_nonce', 'nonce');
    $uid   = get_current_user_id();
    $guess = strtoupper(sanitize_text_field($_POST['guess'] ?? ''));
    $today = current_time('Y-m-d');
    if (strlen($guess) !== 5 || !ctype_alpha($guess)) wp_send_json_error('Invalid guess.');

    // Check if fully played already
    $played = get_user_meta($uid, 'ivy_wordle_played_' . $today, true);
    if ($played) wp_send_json_error('Already played today.');

    $word = ivy_wordle_get_today();
    $result = [];
    $word_arr  = str_split($word);
    $guess_arr = str_split($guess);
    $used = array_fill(0, 5, false);
    for ($i = 0; $i < 5; $i++) {
        if ($guess_arr[$i] === $word_arr[$i]) { $result[$i] = 'correct'; $used[$i] = true; }
        else { $result[$i] = 'absent'; }
    }
    for ($i = 0; $i < 5; $i++) {
        if ($result[$i] === 'correct') continue;
        for ($j = 0; $j < 5; $j++) {
            if (!$used[$j] && $guess_arr[$i] === $word_arr[$j]) { $result[$i] = 'present'; $used[$j] = true; break; }
        }
    }

    // Save ongoing state immediately to prevent refresh exploit
    $guesses_state = get_user_meta($uid, 'ivy_wordle_guesses_' . $today, true);
    if (!is_array($guesses_state)) $guesses_state = [];
    $guesses_state[] = ['guess' => $guess, 'result' => $result];
    update_user_meta($uid, 'ivy_wordle_guesses_' . $today, $guesses_state);

    $won = ($guess === $word);
    $total_guesses = count($guesses_state);

    if ($won || $total_guesses >= 6) {
        // Automatically finalize if finished via guesses
        $pts = $won ? max(0, 7 - $total_guesses) : 0;
        update_user_meta($uid, 'ivy_wordle_played_' . $today, ['guesses' => $total_guesses, 'won' => $won, 'pts' => $pts]);
        update_user_meta($uid, 'ivy_wordle_games', (int)(get_user_meta($uid, 'ivy_wordle_games', true) ?: 0) + 1);
        
        $scores = get_option('ivy_wordle_scores', []);
        $scores[$uid] = ($scores[$uid] ?? 0) + $pts;
        update_option('ivy_wordle_scores', $scores);
    }

    wp_send_json_success(['result' => $result, 'word' => $word, 'finished' => ($won || $total_guesses >= 6), 'won' => $won, 'guesses_count' => $total_guesses]);
});

// ── AJAX: save game (fallback endpoint) ──────────────────────────────────────
add_action('wp_ajax_ivy_wordle_save', function() {
    check_ajax_referer('ivy_wordle_nonce', 'nonce');
    $uid     = get_current_user_id();
    $today   = current_time('Y-m-d');
    $guesses = intval($_POST['guesses'] ?? 0);
    $won     = filter_var($_POST['won'] ?? false, FILTER_VALIDATE_BOOLEAN);
    if (get_user_meta($uid, 'ivy_wordle_played_' . $today, true)) wp_send_json_error('Already saved.');
    $pts = $won ? max(0, 7 - $guesses) : 0;
    update_user_meta($uid, 'ivy_wordle_played_' . $today, ['guesses' => $guesses, 'won' => $won, 'pts' => $pts]);
    update_user_meta($uid, 'ivy_wordle_games', (int)(get_user_meta($uid, 'ivy_wordle_games', true) ?: 0) + 1);
    $scores = get_option('ivy_wordle_scores', []);
    $scores[$uid] = ($scores[$uid] ?? 0) + $pts;
    update_option('ivy_wordle_scores', $scores);
    $lb = ivy_wordle_build_leaderboard( 10 );
    wp_send_json_success(['pts' => $pts, 'leaderboard' => $lb]);
});

// ── AJAX: leaderboard ────────────────────────────────────────────────────────
add_action('wp_ajax_ivy_wordle_leaderboard', function() {
    check_ajax_referer('ivy_wordle_nonce', 'nonce');
    $lb = ivy_wordle_build_leaderboard( 10 );
    wp_send_json_success($lb);
});

// ── Game board renderer ──────────────────────────────────────────────────────
function ivy_wordle_render() {
    if (!is_user_logged_in()) return '<p>Please log in to play.</p>';
    $uid           = get_current_user_id();
    $today         = current_time('Y-m-d');
    $nonce         = wp_create_nonce('ivy_wordle_nonce');
    $ajax          = admin_url('admin-ajax.php');
    $played        = get_user_meta($uid, 'ivy_wordle_played_' . $today, true);
    $saved_guesses = get_user_meta($uid, 'ivy_wordle_guesses_' . $today, true) ?: [];
    $lb = ivy_wordle_build_leaderboard( 10 );
    ob_start(); ?>
    <div class="ivw-wrap" data-saved-guesses="<?php echo esc_attr(json_encode($saved_guesses)); ?>">
        <div class="ivw-header">
            <h2 class="ivw-title">🟩 IvyWordle</h2>
            <p class="ivw-subtitle"><?php echo esc_html(current_time('l, F j')); ?></p>
        </div>
        <?php if ($played): ?>
        <div class="ivw-played-msg">
            <?php if ($played['won']): ?>
                <div class="ivw-result win">🎉 You got it in <?php echo esc_html($played['guesses']); ?> <?php echo $played['guesses'] === 1 ? 'guess' : 'guesses'; ?>! +<?php echo esc_html($played['pts']); ?> pts</div>
            <?php else: ?>
                <div class="ivw-result loss">😔 Better luck tomorrow! The word was <strong><?php echo esc_html(ivy_wordle_get_today()); ?></strong></div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="ivw-board" id="ivw-board">
            <?php for ($r = 0; $r < 6; $r++): ?>
            <div class="ivw-row" id="ivw-row-<?php echo $r; ?>">
                <?php for ($c = 0; $c < 5; $c++): ?>
                <div class="ivw-tile" id="ivw-tile-<?php echo $r; ?>-<?php echo $c; ?>"></div>
                <?php endfor; ?>
            </div>
            <?php endfor; ?>
        </div>
        <div id="ivw-message" class="ivw-message"></div>
        <div class="ivw-keyboard" id="ivw-keyboard">
            <?php foreach ([['Q','W','E','R','T','Y','U','I','O','P'],['A','S','D','F','G','H','J','K','L'],['ENTER','Z','X','C','V','B','N','M','⌫']] as $row): ?>
            <div class="ivw-kb-row">
                <?php foreach ($row as $key): ?>
                <button class="ivw-kb-key<?php echo strlen($key) > 1 ? ' ivw-kb-wide' : ''; ?>" data-key="<?php echo esc_attr($key); ?>"><?php echo esc_html($key); ?></button>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="ivw-leaderboard" id="ivw-leaderboard">
            <h3 class="ivw-lb-title">🏆 All-Time Leaderboard</h3>
            <div class="ivw-lb-list" id="ivw-lb-list">
                <?php foreach ( $lb['rows'] as $entry ): ?>
                <div class="ivw-lb-row<?php echo $entry['me'] ? ' ivw-lb-me' : ''; ?>">
                    <span class="ivw-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivw-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivw-lb-pts"><?php echo esc_html( $entry['pts'] ); ?> pts</span>
                </div>
                <?php endforeach; ?>
                <?php if ( $lb['me'] ): $entry = $lb['me']; ?>
                <div class="ivw-lb-gap">…</div>
                <div class="ivw-lb-row<?php echo $entry['me'] ? ' ivw-lb-me' : ''; ?>">
                    <span class="ivw-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivw-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivw-lb-pts"><?php echo esc_html( $entry['pts'] ); ?> pts</span>
                </div>
                <?php endif; ?>
                <?php if (empty( $lb['rows'] )): ?><div class="ivw-lb-empty">No scores yet — be the first!</div><?php endif; ?>
            </div>
        </div>
    </div>
    <style>
    .ivw-wrap { max-width:480px; margin:0 auto; font-family:'Inter',sans-serif; padding:20px 10px; }
    .ivw-header { text-align:center; margin-bottom:20px; border-bottom:1px solid rgba(0,0,0,.1); padding-bottom:14px; }
    .ivw-title { font-size:1.8rem; font-weight:700; margin:0 0 4px; letter-spacing:2px; color:#1e293b; }
    .ivw-subtitle { font-size:0.85rem; color:#94a3b8; margin:0; }
    .ivw-board { display:flex; flex-direction:column; gap:6px; align-items:center; margin-bottom:16px; }
    .ivw-row { display:flex; gap:6px; }
    .ivw-tile { width:56px; height:56px; border:2px solid #d1d5db; display:flex; align-items:center; justify-content:center; font-size:1.6rem; font-weight:700; text-transform:uppercase; color:#1e293b; border-radius:4px; transition:border-color .1s; user-select:none; }
    .ivw-tile.filled { border-color:#9ca3af; animation:ivw-pop .1s ease; }
    .ivw-tile.correct { background:#22c55e; border-color:#22c55e; color:#fff; }
    .ivw-tile.present { background:#eab308; border-color:#eab308; color:#fff; }
    .ivw-tile.absent  { background:#6b7280; border-color:#6b7280; color:#fff; }
    .ivw-tile.shake { animation:ivw-shake .5s ease; }
    .ivw-tile.flip  { animation:ivw-flip .5s ease forwards; }
    @keyframes ivw-pop   { 0%,100% { transform:scale(1); } 50% { transform:scale(1.12); } }
    @keyframes ivw-shake { 0%,100% { transform:translateX(0); } 20%,60% { transform:translateX(-4px); } 40%,80% { transform:translateX(4px); } }
    @keyframes ivw-flip  { 0% { transform:rotateX(0); } 50% { transform:rotateX(-90deg); } 100% { transform:rotateX(0); } }
    .ivw-message { text-align:center; height:28px; font-size:0.9rem; font-weight:600; color:#1e293b; margin-bottom:8px; }
    .ivw-keyboard { display:flex; flex-direction:column; gap:6px; align-items:center; margin-bottom:24px; }
    .ivw-kb-row { display:flex; gap:5px; }
    .ivw-kb-key { height:52px; min-width:36px; padding:0 6px; border:none; border-radius:6px; background:#e2e8f0; font-size:0.85rem; font-weight:700; cursor:pointer; color:#1e293b; transition:background .1s; user-select:none; }
    .ivw-kb-wide { min-width:54px; font-size:0.75rem; }
    .ivw-kb-key:hover { background:#cbd5e1; }
    .ivw-kb-key.correct { background:#22c55e; color:#fff; }
    .ivw-kb-key.present { background:#eab308; color:#fff; }
    .ivw-kb-key.absent  { background:#9ca3af; color:#fff; }
    .ivw-result { text-align:center; padding:16px 20px; border-radius:12px; font-size:1rem; font-weight:600; margin-bottom:20px; }
    .ivw-result.win  { background:#dcfce7; color:#166534; border:1px solid #86efac; }
    .ivw-result.loss { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
    .ivw-leaderboard { border-top:1px solid rgba(0,0,0,.1); padding-top:16px; }
    .ivw-lb-title { font-size:1rem; font-weight:700; margin:0 0 12px; color:#1e293b; }
    .ivw-lb-row { display:flex; align-items:center; gap:10px; padding:7px 10px; border-radius:8px; margin-bottom:4px; }
    .ivw-lb-row.ivw-lb-me { background:#dbeafe; }
    .ivw-lb-rank { font-size:0.85rem; font-weight:700; color:#94a3b8; width:20px; flex-shrink:0; }
    .ivw-lb-name { flex:1; font-size:0.9rem; color:#1e293b; font-weight:500; }
    .ivw-lb-pts  { font-size:0.85rem; font-weight:700; color:#22c55e; }
    .ivw-lb-empty { font-size:0.9rem; color:#94a3b8; font-style:italic; padding:8px 10px; }
    .ivw-lb-gap { text-align:center; color:#94a3b8; font-size:0.85rem; line-height:1; padding:0 0 4px; }
    </style>
    <script>
    (function() {
        var WORD_LEN = 5, MAX_ROWS = 6;
        var wrap = document.querySelector('.ivw-wrap');
        if (!wrap) return;
        var ajaxUrl = <?php echo json_encode($ajax); ?>;
        var nonce   = <?php echo json_encode($nonce); ?>;
        var savedGuesses = JSON.parse(wrap.dataset.savedGuesses || '[]');
        var currentRow = 0, currentCol = 0, currentGuess = [], gameOver = false, keyStates = {};

        function getTile(r,c) { return document.getElementById('ivw-tile-'+r+'-'+c); }
        function showMessage(msg,dur) { var el=document.getElementById('ivw-message'); if(!el)return; el.textContent=msg; if(dur)setTimeout(function(){el.textContent='';},dur); }

        function addLetter(l) { if(gameOver||currentCol>=WORD_LEN)return; currentGuess.push(l); var t=getTile(currentRow,currentCol); t.textContent=l; t.classList.add('filled'); currentCol++; }
        function deleteLetter() { if(gameOver||currentCol<=0)return; currentCol--; currentGuess.pop(); var t=getTile(currentRow,currentCol); t.textContent=''; t.classList.remove('filled'); }
        function shakeTiles() { for(var c=0;c<WORD_LEN;c++){(function(c){var t=getTile(currentRow,c);t.classList.add('shake');t.addEventListener('animationend',function(){this.classList.remove('shake');},{once:true});})(c);} }

        function applyKeyState(key, state) {
            var kb = document.querySelector('.ivw-kb-key[data-key="'+key+'"]');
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
            var letters = guessStr.split('');
            for(var c=0; c<WORD_LEN; c++) {
                var t = getTile(rowIdx, c);
                t.textContent = letters[c];
                t.classList.add('filled', resultArr[c]);
                applyKeyState(letters[c], resultArr[c]);
            }
        }

        // Restore past progress instantly on load if any exists
        if (savedGuesses.length > 0) {
            savedGuesses.forEach(function(item, idx) {
                revealRowInstant(idx, item.guess, item.result);
            });
            currentRow = savedGuesses.length;
            if (currentRow >= MAX_ROWS || savedGuesses[savedGuesses.length - 1].guess === <?php echo json_encode(ivy_wordle_get_today()); ?>) {
                gameOver = true;
            }
        }

        function revealRow(result,guess,cb) {
            for(var c=0;c<WORD_LEN;c++){(function(col,state){
                setTimeout(function(){
                    var t=getTile(currentRow-1,col); t.classList.add('flip');
                    setTimeout(function(){
                        t.classList.add(state);
                        applyKeyState(guess[col], state);
                        if(col===WORD_LEN-1&&cb)cb();
                    },250);
                },col*300);
            })(c,result[c]);}
        }

        function submitGuess() {
            if(gameOver||currentCol<WORD_LEN){if(currentCol<WORD_LEN){shakeTiles();showMessage('Not enough letters',1500);}return;}
            var guess=currentGuess.join('');
            var fd=new FormData(); fd.append('action','ivy_wordle_guess'); fd.append('nonce',nonce); fd.append('guess',guess);
            fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(data){
                if(!data.success){shakeTiles();showMessage(data.data||'Invalid word',1500);return;}
                var result=data.data.result, word=data.data.word, finished=data.data.finished, won=data.data.won;
                currentRow++;
                revealRow(result,guess.split(''),function(){
                    if(finished){
                        gameOver=true;
                        if(won){
                            var msgs=['Genius!','Magnificent!','Impressive!','Splendid!','Great!','Phew!'];
                            showMessage(msgs[Math.min(data.data.guesses_count-1,5)]);
                        } else {
                            showMessage('The word was '+word,0);
                        }
                        // Refresh page or update section to show final state block
                        setTimeout(function(){ location.reload(); }, 2000);
                    }
                });
                currentCol=0; currentGuess=[];
            });
        }

        document.querySelectorAll('.ivw-kb-key').forEach(function(btn){
            btn.addEventListener('click',function(){
                var key=this.dataset.key;
                if(key==='⌫'||key==='BACKSPACE')deleteLetter();
                else if(key==='ENTER')submitGuess();
                else if(key.length===1)addLetter(key);
            });
        });
        document.addEventListener('keydown',function(e){
            if(e.ctrlKey||e.altKey||e.metaKey)return;
            var key=e.key.toUpperCase();
            if(key==='BACKSPACE')deleteLetter();
            else if(key==='ENTER')submitGuess();
            else if(key.length===1&&/[A-Z]/.test(key))addLetter(key);
        });
    })();
    </script>
    <?php
    return ob_get_clean();
}

// ── [ivy_wordle] shortcode ───────────────────────────────────────────────────
add_shortcode('ivy_wordle', 'ivy_wordle_render');

// ── [ivy_wordle_widget] shortcode ────────────────────────────────────────────
add_shortcode('ivy_wordle_widget', function() {
    if (!is_user_logged_in()) return '';
    $uid    = get_current_user_id();
    $today  = current_time('Y-m-d');
    $nonce  = wp_create_nonce('ivy_wordle_nonce');
    $played = get_user_meta($uid, 'ivy_wordle_played_' . $today, true);
    $lb = ivy_wordle_build_leaderboard( 5 );
    ob_start(); ?>
    <style>
    .ivww-wrap { font-family:'Inter',sans-serif; }
    .ivww-status { text-align:center; padding:10px; border-radius:10px; margin-bottom:12px; font-weight:600; font-size:0.9rem; }
    .ivww-status.win   { background:#dcfce7; color:#166534; }
    .ivww-status.loss  { background:#fee2e2; color:#991b1b; }
    .ivww-status.unplayed { background:rgba(0,0,0,.06); color:#475569; }
    .ivww-play-btn { display:block; width:100%; padding:10px; border-radius:10px; background:#22c55e; color:#fff; border:none; cursor:pointer; font-size:0.95rem; font-weight:700; text-align:center; transition:background .15s; margin-bottom:14px; }
    .ivww-play-btn:hover { background:#16a34a; }
    .ivww-collapse-btn { display:block; width:100%; padding:7px; border-radius:10px; background:rgba(0,0,0,.06); color:#64748b; border:none; cursor:pointer; font-size:0.85rem; font-weight:600; text-align:center; transition:background .15s; margin-bottom:10px; }
    .ivww-collapse-btn:hover { background:rgba(0,0,0,.1); }
    .ivww-lb-title { font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; color:rgba(0,0,0,.4); margin-bottom:6px; }
    .ivww-lb-row { display:flex; align-items:center; gap:8px; padding:4px 0; border-bottom:1px solid rgba(0,0,0,.06); font-size:0.85rem; }
    .ivww-lb-row:last-child { border-bottom:none; }
    .ivww-lb-row.me { font-weight:700; }
    .ivww-lb-rank { color:#94a3b8; width:16px; flex-shrink:0; font-size:0.8rem; }
    .ivww-lb-name { flex:1; color:#1e293b; }
    .ivww-lb-pts  { color:#22c55e; font-weight:700; font-size:0.8rem; }
    .ivww-lb-gap { text-align:center; color:#94a3b8; font-size:0.8rem; line-height:1; padding:2px 0; border-bottom:1px solid rgba(0,0,0,.06); }
    .ivww-game-area { display:none; margin-top:10px; border-top:1px solid rgba(0,0,0,.08); padding-top:10px; }
    </style>
    <div class="ivww-wrap">
        <?php if ($played): ?>
            <div class="ivww-status <?php echo $played['won'] ? 'win' : 'loss'; ?>">
                <?php if ($played['won']): ?>
                    🎉 Solved in <?php echo esc_html($played['guesses']); ?> <?php echo $played['guesses'] === 1 ? 'guess' : 'guesses'; ?> · +<?php echo esc_html($played['pts']); ?> pts
                <?php else: ?>
                    😔 Better luck tomorrow! The word was <strong><?php echo esc_html(ivy_wordle_get_today()); ?></strong>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="ivww-status unplayed">🟩 Today's Ivy Wordle is waiting!</div>
            <button class="ivww-play-btn" id="ivww-play-btn">▶ Play Today's Word</button>
            <div class="ivww-game-area" id="ivww-game-area">
                <button class="ivww-collapse-btn" id="ivww-collapse-btn">▲ Collapse</button>
                <?php echo ivy_wordle_render(); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty( $lb['rows'] )): ?>
        <div class="ivww-lb-title">🏆 Leaderboard</div>
        <?php foreach ( $lb['rows'] as $entry ): ?>
                <div class="ivww-lb-row<?php echo $entry['me'] ? ' me' : ''; ?>">
                    <span class="ivww-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivww-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivww-lb-pts"><?php echo esc_html( $entry['pts'] ); ?></span>
                </div>
                <?php endforeach; ?>
                <?php if ( $lb['me'] ): $entry = $lb['me']; ?>
                <div class="ivww-lb-gap">…</div>
                <div class="ivww-lb-row<?php echo $entry['me'] ? ' me' : ''; ?>">
                    <span class="ivww-lb-rank"><?php echo esc_html( $entry['rank'] ); ?></span>
                    <span class="ivww-lb-name"><?php echo esc_html( $entry['name'] ); ?></span>
                    <span class="ivww-lb-pts"><?php echo esc_html( $entry['pts'] ); ?></span>
                </div>
                <?php endif; ?>
        <?php endif; ?>
    </div>
    <script>
    (function() {
        var playBtn     = document.getElementById('ivww-play-btn');
        var gameArea    = document.getElementById('ivww-game-area');
        var collapseBtn = document.getElementById('ivww-collapse-btn');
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
});