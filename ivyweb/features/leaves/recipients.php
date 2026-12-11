<?php
/**
 * Leaves — Recipients
 *
 * A leaf's recipients are real WordPress users (Ivy Employee role), stored as
 * one `_ivy_leaf_recipient` post meta row per user ID. The post title is still
 * written ("Jessie LeBeau and Mark Smith") so every existing "To:" display
 * keeps working.
 *
 * `_ivy_leaf_match_status` on each leaf:
 *   linked    — recipients confirmed (picked on the form, 100% auto-match, or saved by an admin)
 *   review    — auto-matched, but not 100% sure (e.g. first name only) — needs a look
 *   unmatched — auto-match found nobody for at least one name
 *   none      — admin marked it as "no employee to link" (e.g. former employee)
 *
 * A leaf can also go to one or more departments — the Access Control
 * departments from core/departments.php (BambooHR-synced, with hand overrides),
 * minus any unticked under "Departments" on the Leaf Recipients page. Stored as
 * one `_ivy_leaf_dept` post meta row per department slug; everyone currently in
 * that department (ivy_user_departments) sees it as theirs.
 *
 * The "This one's about you" badge only shows for `linked` leaves.
 *
 * Admin page: Employee Engagement → Leaf Recipients — lists review/unmatched
 * leaves so they can be fixed by hand.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'IVY_LEAF_RECIPIENT_ROLE', 'team_member' ); // "Ivy Employee" role — slug is team_member

// ---------------------------------------------------------------------------
// Data helpers
// ---------------------------------------------------------------------------

/** Users who can receive a leaf, sorted by name. Cached per request. */
function ivy_leaf_employees() {
    static $users = null;
    if ( $users === null ) {
        $users = get_users( [
            'role'    => IVY_LEAF_RECIPIENT_ROLE,
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ] );
    }
    return $users;
}

function ivy_leaf_employee_ids() {
    return array_map( function( $u ) { return (int) $u->ID; }, ivy_leaf_employees() );
}

// ---------------------------------------------------------------------------
// Departments
// ---------------------------------------------------------------------------

/** Every Access Control department, slug => name (empty if departments aren't set up). */
function ivy_leaf_all_departments() {
    if ( ! function_exists( 'ivy_departments' ) ) return [];
    $out = [];
    foreach ( ivy_departments() as $slug => $d ) $out[ $slug ] = (string) ( $d['name'] ?? $slug );
    return $out;
}

/** Departments unticked on the Leaf Recipients page — never offered for leaves. */
function ivy_leaf_dept_excluded() {
    $saved = get_option( 'ivy_leaf_dept_excluded', [] );
    return is_array( $saved ) ? $saved : [];
}

/** Departments a leaf can go to: slug => name. */
function ivy_leaf_departments() {
    return array_diff_key( ivy_leaf_all_departments(), array_flip( ivy_leaf_dept_excluded() ) );
}

function ivy_leaf_get_dept_slugs( $post_id ) {
    return array_values( array_unique( array_map( 'strval', (array) get_post_meta( $post_id, '_ivy_leaf_dept', false ) ) ) );
}

function ivy_leaf_get_recipient_ids( $post_id ) {
    return array_values( array_unique( array_map( 'intval', (array) get_post_meta( $post_id, '_ivy_leaf_recipient', false ) ) ) );
}

/** Replace a leaf's recipients (people and departments) and set its match status. */
function ivy_leaf_set_recipients( $post_id, array $user_ids, $status = 'linked', $note = '', array $dept_slugs = [] ) {
    delete_post_meta( $post_id, '_ivy_leaf_recipient' );
    delete_post_meta( $post_id, '_ivy_leaf_dept' );
    foreach ( array_unique( array_map( 'intval', $user_ids ) ) as $uid ) {
        if ( $uid > 0 ) add_post_meta( $post_id, '_ivy_leaf_recipient', $uid );
    }
    foreach ( array_unique( array_map( 'sanitize_text_field', $dept_slugs ) ) as $slug ) {
        if ( $slug !== '' ) add_post_meta( $post_id, '_ivy_leaf_dept', $slug );
    }
    update_post_meta( $post_id, '_ivy_leaf_match_status', $status );
    if ( $note !== '' ) update_post_meta( $post_id, '_ivy_leaf_match_note', $note );
    else delete_post_meta( $post_id, '_ivy_leaf_match_note' );
}

/** "Jessie LeBeau", "Sales and Mark Smith", "A, B and C" — departments first */
function ivy_leaf_format_names( array $user_ids, array $dept_slugs = [] ) {
    $names = [];
    $roles = ivy_leaf_all_departments();
    foreach ( $dept_slugs as $slug ) {
        if ( isset( $roles[ $slug ] ) ) $names[] = $roles[ $slug ];
    }
    foreach ( $user_ids as $uid ) {
        $u = get_userdata( (int) $uid );
        if ( $u ) $names[] = $u->display_name;
    }
    if ( count( $names ) <= 1 ) return implode( '', $names );
    $last = array_pop( $names );
    return implode( ', ', $names ) . ' and ' . $last;
}

/** Is the current user one of this leaf's confirmed recipients? */
function ivy_leaf_is_about_current_user( $post_id ) {
    if ( ! is_user_logged_in() || ! $post_id ) return false;
    if ( get_post_meta( $post_id, '_ivy_leaf_match_status', true ) !== 'linked' ) return false;
    if ( in_array( get_current_user_id(), ivy_leaf_get_recipient_ids( $post_id ), true ) ) return true;
    $depts = ivy_leaf_get_dept_slugs( $post_id );
    if ( ! $depts || ! function_exists( 'ivy_user_departments' ) ) return false;
    return (bool) array_intersect( $depts, ivy_user_departments( get_current_user_id() ) );
}

// ---------------------------------------------------------------------------
// Auto-match for leaves submitted before the picker existed
// ---------------------------------------------------------------------------

function ivy_leaf_norm( $s ) {
    $s = strtolower( remove_accents( wp_strip_all_tags( (string) $s ) ) );
    $s = preg_replace( '/[^a-z0-9\' ]+/', ' ', $s );
    return trim( preg_replace( '/\s+/', ' ', $s ) );
}

/**
 * Try to link one leaf from its free-text title.
 * Returns [ 'status' => linked|review|unmatched, 'ids' => [...], 'note' => '...' ]
 */
function ivy_leaf_match_title( $title ) {
    $index = [];
    foreach ( ivy_leaf_employees() as $u ) {
        $index[] = [
            'id'    => (int) $u->ID,
            'full'  => ivy_leaf_norm( $u->first_name . ' ' . $u->last_name ),
            'disp'  => ivy_leaf_norm( $u->display_name ),
            'first' => ivy_leaf_norm( $u->first_name ),
            'last'  => ivy_leaf_norm( $u->last_name ),
        ];
    }

    $dept_index = [];
    $dept_all = function_exists( 'ivy_departments' ) ? ivy_departments() : [];
    foreach ( ivy_leaf_departments() as $slug => $name ) {
        $keys = [ ivy_leaf_norm( $name ), ivy_leaf_norm( str_replace( [ '_', '-' ], ' ', $slug ) ) ];
        foreach ( (array) ( $dept_all[ $slug ]['bamboo'] ?? [] ) as $b ) $keys[] = ivy_leaf_norm( $b );
        $dept_index[ $slug ] = array_values( array_unique( array_filter( $keys ) ) );
    }

    $parts = preg_split( '/\s*(?:,|&|\+|\/|;|\band\b)\s*/i', wp_strip_all_tags( (string) $title ) );
    $parts = array_values( array_filter( array_map( 'trim', $parts ), 'strlen' ) );

    $ids = []; $depts = []; $notes = []; $all_exact = true; $any_miss = false;

    foreach ( $parts as $part ) {
        $p = ivy_leaf_norm( $part );
        if ( $p === '' ) continue;

        // 1. Exact full name or display name
        $hits = array_filter( $index, function( $e ) use ( $p ) {
            return ( $e['full'] !== '' && $e['full'] === $p ) || ( $e['disp'] !== '' && $e['disp'] === $p );
        } );
        if ( count( $hits ) === 1 ) { $ids[] = reset( $hits )['id']; continue; }
        if ( count( $hits ) > 1 ) {
            $all_exact = false; $any_miss = true;
            $notes[] = '"' . $part . '" matches more than one employee';
            continue;
        }

        // 1b. A department: "Sales", "the Sales team", "Tech department"
        $d = preg_replace( '/^(the|our|whole|entire)\s+/', '', $p );
        $d = trim( preg_replace( '/\s+(team|department|dept|crew|group|folks|staff|everyone)$/', '', $d ) );
        $dhits = [];
        foreach ( $dept_index as $slug => $keys ) {
            if ( $d !== '' && in_array( $d, $keys, true ) ) $dhits[] = $slug;
        }
        if ( count( $dhits ) === 1 ) { $depts[] = $dhits[0]; continue; }

        // 2. First name only, or first name + last initial ("Jessie L.")
        $tok   = explode( ' ', $p );
        $first = $tok[0];
        $init  = isset( $tok[1] ) ? substr( $tok[1], 0, 1 ) : '';
        $loose = ( count( $tok ) === 1 ) || ( count( $tok ) === 2 && strlen( $tok[1] ) === 1 );
        if ( $loose ) {
            $hits = array_filter( $index, function( $e ) use ( $first, $init ) {
                if ( $e['first'] !== $first ) return false;
                return $init === '' || substr( $e['last'], 0, 1 ) === $init;
            } );
            if ( count( $hits ) === 1 ) {
                $ids[] = reset( $hits )['id'];
                $all_exact = false;
                $notes[] = '"' . $part . '" matched by first name only';
                continue;
            }
            if ( count( $hits ) > 1 ) {
                $all_exact = false; $any_miss = true;
                $notes[] = '"' . $part . '" matches ' . count( $hits ) . ' employees';
                continue;
            }
        }

        $all_exact = false; $any_miss = true;
        $notes[] = '"' . $part . '" — no employee found';
    }

    if ( empty( $parts ) ) { $any_miss = true; $all_exact = false; $notes[] = 'No name on this leaf'; }

    $ids   = array_values( array_unique( $ids ) );
    $depts = array_values( array_unique( $depts ) );
    $found = $ids || $depts;
    if ( $all_exact && $found )      $status = 'linked';
    elseif ( $any_miss && ! $found ) $status = 'unmatched';
    else                             $status = 'review';

    return [ 'status' => $status, 'ids' => $ids, 'depts' => $depts, 'note' => implode( '; ', $notes ) ];
}

/**
 * Auto-match every leaf that has never been matched. With $rerun, also re-match
 * leaves still marked "needs review" / "not found" (never touches leaves that
 * were saved by hand or marked "No match"). Returns counts.
 */
function ivy_leaf_run_auto_match( $rerun = false ) {
    $meta_query = $rerun
        ? [ 'relation' => 'OR',
            [ 'key' => '_ivy_leaf_match_status', 'compare' => 'NOT EXISTS' ],
            [ 'key' => '_ivy_leaf_match_status', 'value' => [ 'review', 'unmatched' ], 'compare' => 'IN' ] ]
        : [ [ 'key' => '_ivy_leaf_match_status', 'compare' => 'NOT EXISTS' ] ];
    $leaves = get_posts( [
        'post_type'      => 'ivy_leaf',
        'post_status'    => [ 'publish', 'pending', 'draft', 'private', 'future' ],
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => $meta_query,
    ] );
    $counts = [ 'linked' => 0, 'review' => 0, 'unmatched' => 0 ];
    foreach ( $leaves as $id ) {
        $r = ivy_leaf_match_title( get_the_title( $id ) );
        ivy_leaf_set_recipients( $id, $r['ids'], $r['status'], $r['note'], $r['depts'] );
        $counts[ $r['status'] ]++;
    }
    return $counts;
}

// ---------------------------------------------------------------------------
// Recipient picker (used by both submit forms and the admin page)
// ---------------------------------------------------------------------------

/**
 * Picker markup. Selected people post as {$field}[] = user ID, selected
 * departments as {$field}_depts[] = role slug.
 * Call ivy_leaf_picker_assets() once after the first picker on a page.
 */
function ivy_leaf_picker_html( $field = 'leaf_recipients', array $selected = [], array $selected_depts = [] ) {
    $sel   = [];
    $roles = ivy_leaf_all_departments();
    foreach ( $selected_depts as $slug ) {
        if ( isset( $roles[ $slug ] ) ) $sel[] = [ 'id' => 'd:' . $slug, 'name' => $roles[ $slug ], 'dept' => true ];
    }
    foreach ( $selected as $uid ) {
        $u = get_userdata( (int) $uid );
        if ( $u ) $sel[] = [ 'id' => (int) $u->ID, 'name' => $u->display_name ];
    }
    return '<div class="ivy-lp" data-field="' . esc_attr( $field ) . '" data-selected="' . esc_attr( wp_json_encode( $sel ) ) . '">'
        . '<div class="ivy-lp-box"><input type="text" class="ivy-lp-input" placeholder="Start typing a name or department…" autocomplete="off"></div>'
        . '<div class="ivy-lp-list" hidden></div>'
        . '<div class="ivy-lp-error" hidden>Pick at least one person or department from the list.</div>'
        . '</div>';
}

function ivy_leaf_picker_assets() {
    static $done = false;
    if ( $done ) return '';
    $done = true;

    // Departments first so "Sa" shows Sales above Sarah
    $people = [];
    foreach ( ivy_leaf_departments() as $slug => $name ) {
        $people[] = [ 'id' => 'd:' . $slug, 'name' => $name, 'dept' => true ];
    }
    foreach ( ivy_leaf_employees() as $u ) {
        $people[] = [ 'id' => (int) $u->ID, 'name' => $u->display_name ];
    }

    ob_start(); ?>
    <style>
    .ivy-lp{position:relative;text-align:left}
    .ivy-lp-box{display:flex;flex-wrap:wrap;gap:6px;align-items:center;border:1px solid #ccc;border-radius:6px;padding:6px 8px;background:#fff;cursor:text;min-height:40px;box-sizing:border-box}
    .ivy-lp-box:focus-within{border-color:#2e7d32}
    .ivy-lp-chip{display:inline-flex;align-items:center;gap:6px;background:#e8f5e9;color:#1b5e20;border-radius:14px;padding:3px 6px 3px 10px;font-size:14px;line-height:1.3}
    .ivy-lp-chip button{background:none;border:none;color:#1b5e20;cursor:pointer;font-size:16px;line-height:1;padding:0 2px}
    .ivy-lp-input{flex:1;min-width:140px;border:none !important;outline:none !important;box-shadow:none !important;padding:4px 2px !important;margin:0 !important;font-size:15px;background:transparent}
    .ivy-lp-list{position:absolute;left:0;right:0;top:100%;margin-top:4px;background:#fff;border:1px solid #ddd;border-radius:6px;max-height:240px;overflow-y:auto;z-index:100000;box-shadow:0 4px 14px rgba(0,0,0,.12)}
    .ivy-lp-opt{padding:8px 12px;cursor:pointer;font-size:15px;color:#333}
    .ivy-lp-opt.active,.ivy-lp-opt:hover{background:#e8f5e9}
    .ivy-lp-empty{padding:8px 12px;color:#888;font-size:14px}
    .ivy-lp-error{color:#c62828;font-size:13px;margin-top:4px}
    .ivy-lp-chip.ivy-lp-dept{background:#e3f2fd;color:#0d47a1}
    .ivy-lp-chip.ivy-lp-dept button{color:#0d47a1}
    .ivy-lp-tag{font-size:11px;color:#888;margin-left:8px;text-transform:uppercase;letter-spacing:.03em}
    </style>
    <script>
    (function(){
        var PEOPLE = <?php echo wp_json_encode( $people ); ?>;

        function init(root){
            if (root.dataset.ready) return;
            root.dataset.ready = '1';
            var field = root.dataset.field || 'leaf_recipients';
            var box   = root.querySelector('.ivy-lp-box');
            var input = root.querySelector('.ivy-lp-input');
            var list  = root.querySelector('.ivy-lp-list');
            var err   = root.querySelector('.ivy-lp-error');
            var picked = [];
            var active = 0, shown = [];

            function render(){
                box.querySelectorAll('.ivy-lp-chip').forEach(function(c){ c.remove(); });
                picked.forEach(function(p){
                    var chip = document.createElement('span');
                    chip.className = 'ivy-lp-chip' + (p.dept ? ' ivy-lp-dept' : '');
                    chip.appendChild(document.createTextNode(p.name));
                    var x = document.createElement('button');
                    x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + p.name); x.innerHTML = '&times;';
                    x.onclick = function(e){ e.stopPropagation(); remove(p.id); };
                    chip.appendChild(x);
                    var h = document.createElement('input');
                    h.type = 'hidden';
                    h.name  = field + (p.dept ? '_depts[]' : '[]');
                    h.value = p.dept ? String(p.id).slice(2) : p.id;
                    chip.appendChild(h);
                    box.insertBefore(chip, input);
                });
            }
            function add(p){
                if (!picked.some(function(q){ return q.id === p.id; })) picked.push(p);
                input.value = ''; err.hidden = true; render(); filter(); input.focus();
            }
            function remove(id){
                picked = picked.filter(function(p){ return p.id !== id; });
                render(); filter();
            }
            function filter(){
                var q = input.value.trim().toLowerCase();
                if (!q) { list.hidden = true; return; }
                shown = PEOPLE.filter(function(p){
                    if (picked.some(function(s){ return s.id === p.id; })) return false;
                    var n = p.name.toLowerCase();
                    return n.indexOf(q) === 0 || n.indexOf(' ' + q) !== -1;
                }).slice(0, 8);
                active = 0;
                list.innerHTML = '';
                if (!shown.length) {
                    list.innerHTML = '<div class="ivy-lp-empty">No employee or department by that name</div>';
                } else {
                    shown.forEach(function(p, i){
                        var o = document.createElement('div');
                        o.className = 'ivy-lp-opt' + (i === 0 ? ' active' : '');
                        o.textContent = p.name;
                        if (p.dept) {
                            var t = document.createElement('span');
                            t.className = 'ivy-lp-tag'; t.textContent = 'Department';
                            o.appendChild(t);
                        }
                        o.onmousedown = function(e){ e.preventDefault(); add(p); };
                        list.appendChild(o);
                    });
                }
                list.hidden = false;
            }
            function highlight(){
                list.querySelectorAll('.ivy-lp-opt').forEach(function(o, i){
                    o.classList.toggle('active', i === active);
                    if (i === active) o.scrollIntoView({ block: 'nearest' });
                });
            }

            try { JSON.parse(root.dataset.selected || '[]').forEach(function(p){ picked.push(p); }); } catch(e) {}
            render();

            box.addEventListener('click', function(){ input.focus(); });
            input.addEventListener('input', filter);
            input.addEventListener('blur', function(){ setTimeout(function(){ list.hidden = true; }, 150); });
            input.addEventListener('keydown', function(e){
                if (e.key === 'ArrowDown' && shown.length) { e.preventDefault(); active = Math.min(active + 1, shown.length - 1); highlight(); }
                else if (e.key === 'ArrowUp' && shown.length) { e.preventDefault(); active = Math.max(active - 1, 0); highlight(); }
                else if (e.key === 'Enter') { e.preventDefault(); if (!list.hidden && shown[active]) add(shown[active]); }
                else if (e.key === 'Escape') { list.hidden = true; }
                else if (e.key === 'Backspace' && input.value === '' && picked.length) { remove(picked[picked.length - 1].id); }
            });

            // Front-end forms must have at least one person. Capture phase so this
            // runs before the form's own "Submitting..." handler.
            var form = root.closest('form');
            if (form && root.hasAttribute('data-required')) {
                form.addEventListener('submit', function(e){
                    if (!picked.length) {
                        e.preventDefault(); e.stopImmediatePropagation();
                        err.hidden = false; input.focus();
                    }
                }, true);
            }
        }

        function initAll(){ document.querySelectorAll('.ivy-lp').forEach(init); }
        initAll();
        document.addEventListener('DOMContentLoaded', initAll);
    })();
    </script>
    <?php
    return ob_get_clean();
}

// ---------------------------------------------------------------------------
// Admin: Employee Engagement → Leaf Recipients
// ---------------------------------------------------------------------------

add_action( 'admin_menu', 'ivy_leaf_recipients_menu', 1000 );
function ivy_leaf_recipients_menu() {
    add_submenu_page(
        'ivy-engagement-hub',
        'Leaf Recipients',
        'Leaf Recipients',
        'ivy_admin_access',
        'ivy-leaf-recipients',
        'ivy_leaf_recipients_page'
    );
}

function ivy_leaf_recipients_page() {
    if ( ! current_user_can( 'ivy_admin_access' ) ) wp_die( 'Access denied' );

    $msg = '';

    // Department settings — which departments leaves can go to
    if ( isset( $_POST['ivy_lr_depts_save'] ) && check_admin_referer( 'ivy_leaf_dept_settings' ) ) {
        $include  = array_map( 'strval', (array) wp_unslash( $_POST['ivy_lr_dept_include'] ?? [] ) );
        $excluded = array_values( array_diff( array_keys( ivy_leaf_all_departments() ), $include ) );
        update_option( 'ivy_leaf_dept_excluded', $excluded );
        $msg = 'Department list saved.';
    }

    // Save / dismiss one leaf
    if ( isset( $_POST['ivy_lr_post'] ) && check_admin_referer( 'ivy_leaf_recipients_save' ) ) {
        $pid = (int) $_POST['ivy_lr_post'];
        if ( get_post_type( $pid ) === 'ivy_leaf' ) {
            if ( isset( $_POST['ivy_lr_none'] ) ) {
                ivy_leaf_set_recipients( $pid, [], 'none' );
                $msg = 'Marked "' . get_the_title( $pid ) . '" as no employee to link.';
            } else {
                $allowed = ivy_leaf_employee_ids();
                $ids = array_values( array_intersect( array_map( 'intval', (array) ( $_POST['ivy_lr_people'] ?? [] ) ), $allowed ) );
                $depts = array_values( array_intersect(
                    array_map( 'strval', (array) wp_unslash( $_POST['ivy_lr_people_depts'] ?? [] ) ),
                    array_keys( ivy_leaf_departments() )
                ) );
                if ( ! $ids && ! $depts ) {
                    $msg = 'Pick at least one person or department, or use "No match" for this leaf.';
                } else {
                    ivy_leaf_set_recipients( $pid, $ids, 'linked', '', $depts );
                    if ( ! empty( $_POST['ivy_lr_retitle'] ) ) {
                        wp_update_post( [ 'ID' => $pid, 'post_title' => ivy_leaf_format_names( $ids, $depts ) ] );
                    }
                    $msg = 'Saved "' . get_the_title( $pid ) . '".';
                }
            }
        }
    }

    // Leaves never matched yet get matched on every visit. "Re-run auto-match"
    // also re-tries everything still marked needs review / not found.
    $rerun  = isset( $_POST['ivy_lr_rerun'] ) && check_admin_referer( 'ivy_leaf_recipients_rerun' );
    $counts = ivy_leaf_run_auto_match( $rerun );
    if ( $rerun || array_sum( $counts ) > 0 ) {
        $msg .= ( $msg ? ' ' : '' ) . sprintf(
            '%s %d leaves: %d linked, %d need review, %d not found.',
            $rerun ? 'Re-matched' : 'Auto-matched',
            array_sum( $counts ), $counts['linked'], $counts['review'], $counts['unmatched']
        );
    }

    $todo = get_posts( [
        'post_type'      => 'ivy_leaf',
        'post_status'    => [ 'publish', 'pending', 'draft', 'private', 'future' ],
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'meta_query'     => [ [ 'key' => '_ivy_leaf_match_status', 'value' => [ 'review', 'unmatched' ], 'compare' => 'IN' ] ],
    ] );

    $linked_count = count( get_posts( [
        'post_type' => 'ivy_leaf', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids',
        'meta_query' => [ [ 'key' => '_ivy_leaf_match_status', 'value' => 'linked' ] ],
    ] ) );
    ?>
    <div class="wrap">
        <h1>Leaf Recipients</h1>
        <p>Leaves are linked to the employees or departments they're about, so "This one's about you" shows for the right people.
           These older leaves couldn't be linked with 100% certainty. Pick the right people or departments and save, or mark "No match"
           (e.g. a former employee). <?php echo (int) $linked_count; ?> leaves are already linked.</p>
        <?php if ( $msg ) : ?><div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>

        <div style="display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin:12px 0;">
            <form method="post">
                <?php wp_nonce_field( 'ivy_leaf_recipients_rerun' ); ?>
                <button class="button" name="ivy_lr_rerun" value="1">Re-run auto-match</button>
                <span class="description" style="margin-left:6px;">Re-tries every leaf marked "Needs review" or "Not found". Leaves you've saved or marked "No match" aren't touched.</span>
            </form>
        </div>

        <details style="margin:0 0 16px;background:#fff;border:1px solid #dcdcde;padding:10px 14px;max-width:900px;">
            <summary style="cursor:pointer;font-weight:600;">Departments (<?php echo count( ivy_leaf_departments() ); ?> offered in the leaf picker)</summary>
            <p class="description">These are the departments from Users → Access Control → Departments (BambooHR, plus any you've changed by hand). Untick any you don't want people to send leaves to.</p>
            <form method="post">
                <?php wp_nonce_field( 'ivy_leaf_dept_settings' ); ?>
                <div style="columns:3 220px;margin:8px 0;">
                <?php $excluded = ivy_leaf_dept_excluded();
                foreach ( ivy_leaf_all_departments() as $slug => $name ) :
                    $count = function_exists( 'ivy_dept_member_ids' ) ? count( ivy_dept_member_ids( $slug ) ) : 0; ?>
                    <label style="display:block;margin:0 0 6px;break-inside:avoid;">
                        <input type="checkbox" name="ivy_lr_dept_include[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( ! in_array( $slug, $excluded, true ) ); ?>>
                        <?php echo esc_html( $name ); ?> <span style="color:#888;">(<?php echo (int) $count; ?>)</span>
                    </label>
                <?php endforeach; ?>
                </div>
                <button class="button button-primary" name="ivy_lr_depts_save" value="1">Save departments</button>
            </form>
        </details>

        <?php if ( ! $todo ) : ?>
            <p><strong>Nothing to fix — every leaf is linked or marked "No match".</strong></p>
        <?php else : ?>
        <table class="widefat striped" style="margin-top:12px;">
            <thead><tr>
                <th style="width:16%;">To (as written)</th>
                <th style="width:24%;">Message</th>
                <th style="width:16%;">Why it's here</th>
                <th>Recipients</th>
            </tr></thead>
            <tbody>
            <?php foreach ( $todo as $leaf ) :
                $status = get_post_meta( $leaf->ID, '_ivy_leaf_match_status', true ); ?>
                <tr>
                    <td><strong><?php echo esc_html( $leaf->post_title ); ?></strong><br>
                        <span style="color:#777;"><?php echo esc_html( get_the_date( 'M j, Y', $leaf ) ); ?></span></td>
                    <td><?php echo esc_html( wp_trim_words( $leaf->post_content, 18 ) ); ?></td>
                    <td><span style="color:<?php echo $status === 'review' ? '#b26a00' : '#c62828'; ?>;">
                        <?php echo $status === 'review' ? 'Needs review' : 'Not found'; ?></span><br>
                        <small><?php echo esc_html( get_post_meta( $leaf->ID, '_ivy_leaf_match_note', true ) ); ?></small></td>
                    <td>
                        <form method="post">
                            <?php wp_nonce_field( 'ivy_leaf_recipients_save' ); ?>
                            <input type="hidden" name="ivy_lr_post" value="<?php echo (int) $leaf->ID; ?>">
                            <?php echo ivy_leaf_picker_html( 'ivy_lr_people', ivy_leaf_get_recipient_ids( $leaf->ID ), ivy_leaf_get_dept_slugs( $leaf->ID ) ); ?>
                            <p style="margin:8px 0 0;">
                                <label><input type="checkbox" name="ivy_lr_retitle" value="1"> Also change the "To" line to these names / departments</label>
                            </p>
                            <p style="margin:8px 0 0;">
                                <button class="button button-primary">Save</button>
                                <button class="button" name="ivy_lr_none" value="1">No match</button>
                            </p>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php echo ivy_leaf_picker_assets(); ?>
        <?php endif; ?>
    </div>
    <?php
}