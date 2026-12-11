<?php
/**
 * Departments — where someone works.
 *
 * Kept separate from WordPress roles (which say what someone can DO).
 * A department carries no permissions of its own; it can hand out roles
 * automatically to everyone in it (Sales → TF Quotes, Leadership → Management).
 *
 * Storage
 *   option  ivy_departments          [ slug => [ name, bamboo => [names], roles => [role slugs], managers => [user ids] ] ]
 *   user    ivy_dept                 one row per department the person is in (effective list, queryable)
 *   user    ivy_dept_bamboo          [slugs] from BambooHR (or imported from their old department role)
 *   user    ivy_dept_manual          [slugs] added by hand on the Departments tab (on top of BambooHR)
 *   user    ivy_dept_override        [slugs] set by hand INSTEAD of BambooHR ("Change" on the Departments tab)
 *   user    ivy_dept_override_bamboo the BambooHR department at the time — when BambooHR changes, the override ends
 *   user    ivy_dept_granted         [role slugs] roles that departments added (removed again when they leave)
 *   user    bamboo_department        raw department text from the last BambooHR sync
 *   option  ivy_dept_unmatched       [ BambooHR name => people ] names no department claims yet
 *   option  ivy_dept_migration       [ step => 0|1|2, ... ] the one-time move from department roles
 *
 * Department slugs match the old department ROLE slugs (finance, sales, manager …),
 * so every saved "audience" list (meeting room invites, landing page group
 * visibility, event visibility, calendar rules …) keeps working unchanged:
 * ivy_user_audience_tokens() returns a person's roles AND departments.
 * The Leadership department keeps the slug "manager" for that reason.
 *
 * WPAdmin (administrator) is never handed out by a department.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================================================
// Departments list
// =============================================================================

/** Starting departments, created by the move-over (step 1). */
function ivy_dept_defaults() {
    return [
        'admin'               => [ 'name' => 'Admin',               'roles' => [] ],
        'data'                => [ 'name' => 'Data',                'roles' => [] ],
        'documentation'       => [ 'name' => 'Documentation',       'roles' => [ 'bulletin_editor' ] ],
        'eas'                 => [ 'name' => 'EAs',                 'roles' => [] ],
        'employee_engagement' => [ 'name' => 'Employee Engagement', 'roles' => [ 'engagement_admin' ] ],
        'finance'             => [ 'name' => 'Finance',             'roles' => [ 'sales_uploads' ] ],
        'ico'                 => [ 'name' => 'ICO',                 'roles' => [] ],
        'manager'             => [ 'name' => 'Leadership',          'roles' => [ 'manager' ] ],
        'marketing'           => [ 'name' => 'Marketing',           'roles' => [ 'leadership_notes' ] ],
        'operations'          => [ 'name' => 'Operations',          'roles' => [] ],
        'pres'                => [ 'name' => 'President',           'roles' => [] ],
        'programming'         => [ 'name' => 'Programming',         'roles' => [] ],
        'sales'               => [ 'name' => 'Sales',               'roles' => [ 'tf_quotes' ] ],
        'sysadmn'             => [ 'name' => 'Sys Admin',           'roles' => [] ],
        'tech'                => [ 'name' => 'Tech',                'roles' => [] ],
        'testing'             => [ 'name' => 'Testing',             'roles' => [] ],
        'training'            => [ 'name' => 'Training',            'roles' => [ 'bulletin_editor' ] ],
        'trashbilling'        => [ 'name' => 'Trash Billing',       'roles' => [] ],
    ];
}

/** Old department role slug → department slug (both Employee Engagement roles → one department). */
function ivy_dept_old_role_map() {
    $map = [];
    foreach ( array_keys( ivy_dept_defaults() ) as $slug ) $map[ $slug ] = $slug;
    $map['employeeengagement'] = 'employee_engagement';
    return $map;
}

/** Old department roles removed in step 2 (Management stays — it's a real role now). */
function ivy_dept_old_roles_to_remove() {
    return array_values( array_diff( array_keys( ivy_dept_old_role_map() ), [ 'manager' ] ) );
}

function ivy_departments() {
    $d = get_option( 'ivy_departments', [] );
    if ( ! is_array( $d ) ) return [];
    uasort( $d, function ( $a, $b ) { return strcasecmp( $a['name'], $b['name'] ); } );
    return $d;
}

function ivy_dept_save_all( array $depts ) {
    foreach ( $depts as $slug => &$d ) {
        $d = [
            'name'   => (string) ( $d['name'] ?? $slug ),
            'bamboo' => array_values( array_unique( array_filter( array_map( 'trim', (array) ( $d['bamboo'] ?? [] ) ) ) ) ),
            'roles'  => array_values( array_unique( array_diff( array_filter( (array) ( $d['roles'] ?? [] ) ), [ 'administrator' ] ) ) ),
            'managers' => array_values( array_unique( array_filter( array_map( 'intval', (array) ( $d['managers'] ?? [] ) ) ) ) ),
        ];
    }
    unset( $d );
    update_option( 'ivy_departments', $depts, false );
}

function ivy_dept_name( $slug ) {
    $d = ivy_departments();
    return $d[ $slug ]['name'] ?? '';
}

function ivy_dept_is_active() {
    return (bool) ivy_departments();
}

// =============================================================================
// People in departments
// =============================================================================

function ivy_user_departments( $user_id ) {
    return array_values( array_unique( (array) get_user_meta( (int) $user_id, 'ivy_dept', false ) ) );
}

function ivy_dept_user_sources( $user_id ) {
    $b = get_user_meta( (int) $user_id, 'ivy_dept_bamboo', true );
    $m = get_user_meta( (int) $user_id, 'ivy_dept_manual', true );
    $o = get_user_meta( (int) $user_id, 'ivy_dept_override', true );
    return [
        'bamboo'   => is_array( $b ) ? $b : [],
        'manual'   => is_array( $m ) ? $m : [],
        'override' => is_array( $o ) ? $o : null, // null = no override; array = replaces BambooHR
    ];
}

/** Set someone's department(s) by hand, replacing BambooHR until BambooHR's value for them changes. */
function ivy_dept_set_override( $user_id, array $slugs ) {
    $slugs = array_values( array_intersect( array_map( 'sanitize_key', $slugs ), array_keys( ivy_departments() ) ) );
    update_user_meta( $user_id, 'ivy_dept_override', $slugs );
    update_user_meta( $user_id, 'ivy_dept_override_bamboo', (string) get_user_meta( $user_id, 'bamboo_department', true ) );
    ivy_dept_recalc_user( $user_id );
}

function ivy_dept_clear_override( $user_id ) {
    delete_user_meta( $user_id, 'ivy_dept_override' );
    delete_user_meta( $user_id, 'ivy_dept_override_bamboo' );
    ivy_dept_recalc_user( $user_id );
}

/** True when a hand-set department is still in force (BambooHR hasn't changed since). Clears it if BambooHR changed. */
function ivy_dept_override_holds( $user_id, $bamboo_name ) {
    if ( ! is_array( get_user_meta( $user_id, 'ivy_dept_override', true ) ) ) return false;
    if ( (string) get_user_meta( $user_id, 'ivy_dept_override_bamboo', true ) === (string) $bamboo_name ) return true;
    delete_user_meta( $user_id, 'ivy_dept_override' );
    delete_user_meta( $user_id, 'ivy_dept_override_bamboo' );
    return false;
}

/** Recompute someone's departments from their sources and apply department roles. */
function ivy_dept_recalc_user( $user_id ) {
    $user_id = (int) $user_id;
    $depts   = ivy_departments();
    $src     = ivy_dept_user_sources( $user_id );
    $base    = is_array( $src['override'] ) ? $src['override'] : $src['bamboo'];
    $eff     = array_values( array_intersect( array_unique( array_merge( $base, $src['manual'] ) ), array_keys( $depts ) ) );

    $current = ivy_user_departments( $user_id );
    sort( $current ); $sorted = $eff; sort( $sorted );
    if ( $current !== $sorted ) {
        delete_user_meta( $user_id, 'ivy_dept' );
        foreach ( $eff as $slug ) add_user_meta( $user_id, 'ivy_dept', $slug );
    }
    ivy_dept_apply_roles( $user_id, $eff, $depts );
}

/** Add the roles a person's departments give; take back ones a department gave that no longer apply. */
function ivy_dept_apply_roles( $user_id, array $eff, array $depts ) {
    $user = new WP_User( $user_id );
    if ( ! $user->exists() ) return;

    $need = [];
    foreach ( $eff as $slug ) {
        foreach ( (array) ( $depts[ $slug ]['roles'] ?? [] ) as $r ) {
            if ( $r !== 'administrator' && get_role( $r ) ) $need[ $r ] = true;
        }
    }
    $granted = get_user_meta( $user_id, 'ivy_dept_granted', true );
    $granted = is_array( $granted ) ? $granted : [];

    foreach ( array_keys( $need ) as $r ) {
        if ( ! in_array( $r, (array) $user->roles, true ) ) {
            $user->add_role( $r );
            $granted[] = $r;
        }
    }
    foreach ( $granted as $i => $r ) {
        if ( ! isset( $need[ $r ] ) ) {
            $user->remove_role( $r );
            unset( $granted[ $i ] );
        }
    }
    update_user_meta( $user_id, 'ivy_dept_granted', array_values( array_unique( $granted ) ) );
}

/** Managers of a department (user IDs). */
function ivy_dept_managers( $slug ) {
    $d = ivy_departments();
    return array_values( array_filter( array_map( 'intval', (array) ( $d[ $slug ]['managers'] ?? [] ) ), 'get_userdata' ) );
}

/** Departments a person manages. */
function ivy_user_managed_departments( $user_id ) {
    $out = [];
    foreach ( ivy_departments() as $slug => $d ) {
        if ( in_array( (int) $user_id, array_map( 'intval', (array) ( $d['managers'] ?? [] ) ), true ) ) $out[] = $slug;
    }
    return $out;
}

/** Audience tokens for meetings/calendar: like ivy_user_audience_tokens() plus departments they manage. */
function ivy_user_meeting_tokens( $user = null ) {
    if ( $user === null ) $user = wp_get_current_user();
    if ( is_numeric( $user ) ) $user = get_userdata( (int) $user );
    if ( ! $user || ! $user->exists() ) return [];
    $t = array_merge( ivy_user_audience_tokens( $user ), ivy_user_managed_departments( $user->ID ) );
    if ( in_array( 'employee_engagement', $t, true ) ) $t[] = 'employeeengagement';
    return array_values( array_unique( $t ) );
}

function ivy_dept_member_ids( $slug ) {
    return array_map( 'intval', get_users( [ 'meta_key' => 'ivy_dept', 'meta_value' => $slug, 'fields' => 'ID' ] ) );
}

function ivy_dept_recalc_members( $slug ) {
    foreach ( ivy_dept_member_ids( $slug ) as $id ) ivy_dept_recalc_user( $id );
}

function ivy_dept_add_manual( $user_id, $slug ) {
    $src = ivy_dept_user_sources( $user_id );
    if ( ! in_array( $slug, $src['manual'], true ) ) $src['manual'][] = $slug;
    update_user_meta( $user_id, 'ivy_dept_manual', array_values( $src['manual'] ) );
    ivy_dept_recalc_user( $user_id );
}

function ivy_dept_remove_manual( $user_id, $slug ) {
    $src = ivy_dept_user_sources( $user_id );
    update_user_meta( $user_id, 'ivy_dept_manual', array_values( array_diff( $src['manual'], [ $slug ] ) ) );
    ivy_dept_recalc_user( $user_id );
}

// =============================================================================
// BambooHR
// =============================================================================

/** Department slugs whose BambooHR names include $name (case-insensitive). */
function ivy_dept_match_bamboo( $name ) {
    $name = strtolower( trim( (string) $name ) );
    if ( $name === '' ) return [];
    $out = [];
    foreach ( ivy_departments() as $slug => $d ) {
        foreach ( (array) $d['bamboo'] as $b ) {
            if ( strtolower( trim( $b ) ) === $name ) { $out[] = $slug; break; }
        }
    }
    return $out;
}

function ivy_dept_bamboo_begin() {
    $GLOBALS['ivy_dept_unmatched'] = [];
}

/**
 * Called for each employee during the BambooHR sync. Stores the raw name and,
 * when a department claims it, makes that the person's BambooHR department.
 * An unclaimed name leaves their current departments alone (so nobody loses a
 * department because of a name that hasn't been mapped yet).
 */
function ivy_dept_from_bamboo( $user_id, $bamboo_name ) {
    $bamboo_name = trim( (string) $bamboo_name );
    update_user_meta( $user_id, 'bamboo_department', $bamboo_name );
    if ( ! ivy_dept_is_active() ) return;
    if ( ivy_dept_override_holds( $user_id, $bamboo_name ) ) return; // set by hand, BambooHR unchanged
    if ( $bamboo_name === '' ) { ivy_dept_recalc_user( $user_id ); return; }

    $slugs = ivy_dept_match_bamboo( $bamboo_name );
    if ( ! $slugs ) {
        if ( isset( $GLOBALS['ivy_dept_unmatched'] ) ) {
            $GLOBALS['ivy_dept_unmatched'][ $bamboo_name ] = ( $GLOBALS['ivy_dept_unmatched'][ $bamboo_name ] ?? 0 ) + 1;
        }
        return;
    }
    update_user_meta( $user_id, 'ivy_dept_bamboo', $slugs );
    ivy_dept_recalc_user( $user_id );
}

function ivy_dept_bamboo_end() {
    if ( ! isset( $GLOBALS['ivy_dept_unmatched'] ) ) return;
    update_option( 'ivy_dept_unmatched', $GLOBALS['ivy_dept_unmatched'], false );
    update_option( 'ivy_dept_last_bamboo', time(), false );
    unset( $GLOBALS['ivy_dept_unmatched'] );
}

/** Re-map everyone from their stored BambooHR department (after names are mapped on the Departments tab). */
function ivy_dept_reapply_bamboo() {
    $unmatched = [];
    $ids = get_users( [ 'meta_key' => 'bamboo_department', 'meta_compare' => 'EXISTS', 'fields' => 'ID' ] );
    foreach ( $ids as $id ) {
        $name = (string) get_user_meta( $id, 'bamboo_department', true );
        if ( ivy_dept_override_holds( $id, $name ) ) continue;
        if ( $name === '' ) continue;
        $slugs = ivy_dept_match_bamboo( $name );
        if ( ! $slugs ) { $unmatched[ $name ] = ( $unmatched[ $name ] ?? 0 ) + 1; continue; }
        update_user_meta( $id, 'ivy_dept_bamboo', $slugs );
        ivy_dept_recalc_user( $id );
    }
    update_option( 'ivy_dept_unmatched', $unmatched, false );
}

// =============================================================================
// Audiences — "who is this for" lists that can name departments or roles
// =============================================================================

/** Everything a person counts as for audience lists: their roles plus their departments. */
function ivy_user_audience_tokens( $user = null ) {
    if ( $user === null ) $user = wp_get_current_user();
    if ( is_numeric( $user ) ) $user = get_userdata( (int) $user );
    if ( ! $user || ! $user->exists() ) return [];
    $tokens = array_merge( (array) $user->roles, ivy_user_departments( $user->ID ) );
    if ( in_array( 'employee_engagement', $tokens, true ) ) $tokens[] = 'employeeengagement';
    return array_values( array_unique( $tokens ) );
}

function ivy_user_in_audience( $user, array $slugs ) {
    return (bool) array_intersect( ivy_user_audience_tokens( $user ), $slugs );
}

/**
 * Everyone in a department and/or holding a role with this slug.
 * $with_managers: also the department's managers (used for meeting invites/reminders).
 */
function ivy_audience_users( $slug, array $args = [], $with_managers = false ) {
    if ( $slug === 'employeeengagement' ) $slug = 'employee_engagement';
    $users = [];
    foreach ( get_users( array_merge( $args, [ 'meta_key' => 'ivy_dept', 'meta_value' => $slug ] ) ) as $u ) $users[ $u->ID ] = $u;
    if ( $with_managers ) {
        foreach ( ivy_dept_managers( $slug ) as $mid ) { $m = get_userdata( $mid ); if ( $m ) $users[ $m->ID ] = $m; }
    }
    if ( get_role( $slug ) ) {
        foreach ( get_users( array_merge( $args, [ 'role' => $slug ] ) ) as $u ) $users[ $u->ID ] = $u;
    }
    if ( ! empty( $args['orderby'] ) && $args['orderby'] === 'display_name' ) {
        uasort( $users, function ( $a, $b ) { return strcasecmp( $a->display_name, $b->display_name ); } );
    }
    return array_values( $users );
}

function ivy_audience_label( $slug ) {
    $name = ivy_dept_name( $slug === 'employeeengagement' ? 'employee_engagement' : $slug );
    if ( $name !== '' ) return $name;
    $roles = wp_roles()->role_names;
    return isset( $roles[ $slug ] ) ? translate_user_role( $roles[ $slug ] ) : $slug;
}

/**
 * Choices for "who is this for" pickers: departments, then roles.
 * Before the move-over runs there are no departments, so it lists roles as before.
 * $with_roles = false gives departments only.
 */
function ivy_audience_choices( $with_roles = true ) {
    $out = [];
    foreach ( ivy_departments() as $slug => $d ) $out[ $slug ] = $d['name'];
    if ( $with_roles || ! $out ) {
        foreach ( wp_roles()->role_names as $slug => $name ) {
            if ( $slug === 'administrator' || isset( $out[ $slug ] ) ) continue;
            if ( $out && in_array( $slug, ivy_dept_old_roles_to_remove(), true ) ) continue;
            $out[ $slug ] = translate_user_role( $name ) . ( ivy_dept_is_active() ? ' (role)' : '' );
        }
    }
    return $out;
}

// =============================================================================
// CX Heroes gets its own permission (was site-admin only)
// =============================================================================

add_filter( 'cxh_admin_capability', function () { return 'manage_cx_heroes'; } );
add_action( 'init', function () {
    $admin = get_role( 'administrator' );
    if ( $admin && ! $admin->has_cap( 'manage_cx_heroes' ) ) $admin->add_cap( 'manage_cx_heroes' );
}, 4 );

// =============================================================================
// Move-over from department roles (Access Control → Move-over tab)
// =============================================================================

function ivy_dept_migration_state() {
    $s = get_option( 'ivy_dept_migration', [] );
    return is_array( $s ) ? array_merge( [ 'step' => 0 ], $s ) : [ 'step' => 0 ];
}

/** New roles created in step 1, built from the old department roles they replace. */
function ivy_dept_new_roles_plan() {
    return [
        'leadership_notes' => [ 'name' => 'Leadership Notes', 'from' => [ 'marketing' ],                                'drop' => [],                                   'add' => [ 'read', 'manage_ivy_notes' ] ],
        'bulletin_editor'  => [ 'name' => 'Bulletin Editor',  'from' => [ 'documentation', 'training' ],                 'drop' => [],                                   'add' => [ 'read', 'read_bulletins', 'edit_bulletins', 'edit_bulletin', 'publish_bulletins' ] ],
        'tf_quotes'        => [ 'name' => 'TF Quotes',        'from' => [ 'sales' ],                                     'drop' => [],                                   'add' => [ 'read', 'tfqb_build_quotes' ] ],
        'sales_uploads'    => [ 'name' => 'Sales Goals & Manual Uploads', 'from' => [ 'finance' ],                       'drop' => [],                                   'add' => [ 'read', 'upload_goals_pdf', 'upload_employee_manual' ] ],
        'engagement_admin' => [ 'name' => 'Engagement Admin', 'from' => [ 'employeeengagement', 'employee_engagement' ], 'drop' => [ 'manage_options', 'promote_users' ], 'add' => [ 'read', 'manage_cx_heroes', 'manage_ivy_fools' ] ],
    ];
}

/** What each old department role turns into — drives the Move-over table. */
function ivy_dept_move_rows() {
    $counts = count_users();
    $avail  = $counts['avail_roles'] ?? [];
    $defs   = ivy_dept_defaults();
    $plan   = ivy_dept_new_roles_plan();
    $rows   = [];
    foreach ( ivy_dept_old_role_map() as $old => $dept ) {
        if ( ! get_role( $old ) && empty( $avail[ $old ] ) ) continue;
        $roles = $defs[ $dept ]['roles'];
        $rows[] = [
            'old'   => $old,
            'name'  => wp_roles()->role_names[ $old ] ?? $old,
            'n'     => (int) ( $avail[ $old ] ?? 0 ),
            'dept'  => $defs[ $dept ]['name'],
            'roles' => array_map( function ( $r ) use ( $plan ) {
                return $plan[ $r ]['name'] ?? ( wp_roles()->role_names[ $r ] ?? $r );
            }, $roles ),
        ];
    }
    return $rows;
}

/** Backup taken before step 1 — restored by "Undo". */
function ivy_dept_take_backup() {
    global $wpdb;
    $users = [];
    foreach ( get_users( [ 'fields' => 'all_with_meta' ] ) as $u ) $users[ $u->ID ] = array_values( (array) $u->roles );
    update_option( 'ivy_dept_backup', [
        'roles' => get_option( $wpdb->prefix . 'user_roles' ),
        'menu'  => get_option( 'ivy_menu_access_rules', [] ),
        'users' => $users,
        'time'  => time(),
    ], false );
}

/**
 * Step 1: create departments + the new roles, put everyone in the department
 * their old role says, hand out department roles, make the chosen people WPAdmin.
 * Old department roles stay on people until step 2.
 */
function ivy_dept_run_step1( array $make_admin_ids = [] ) {
    $state = ivy_dept_migration_state();
    if ( $state['step'] >= 1 ) return new WP_Error( 'done', 'Step 1 has already run.' );

    ivy_dept_take_backup();

    // Departments
    $depts = [];
    foreach ( ivy_dept_defaults() as $slug => $d ) $depts[ $slug ] = [ 'name' => $d['name'], 'bamboo' => [ $d['name'] ], 'roles' => $d['roles'] ];
    ivy_dept_save_all( $depts );

    // New roles
    $rules = get_option( 'ivy_menu_access_rules', [] );
    if ( ! is_array( $rules ) ) $rules = [];
    foreach ( ivy_dept_new_roles_plan() as $slug => $p ) {
        $caps = array_fill_keys( $p['add'], true );
        $hidden = null;
        foreach ( $p['from'] as $old ) {
            $r = get_role( $old );
            if ( $r ) $caps = array_merge( $caps, array_filter( $r->capabilities ) );
            if ( $hidden === null && isset( $rules[ $old ]['hidden'] ) ) $hidden = (array) $rules[ $old ]['hidden'];
        }
        foreach ( $p['drop'] as $c ) unset( $caps[ $c ] );
        if ( ! get_role( $slug ) ) add_role( $slug, $p['name'], $caps );
        else foreach ( $caps as $c => $on ) get_role( $slug )->add_cap( $c );
        if ( $hidden !== null && ! isset( $rules[ $slug ] ) ) $rules[ $slug ] = [ 'hidden' => $hidden ];
    }

    // Base role: Cloud Backup for everyone; menu = what the typical department showed
    $base = get_role( 'team_member' );
    if ( $base ) $base->add_cap( 'tech_cloud_backup' );
    $lists = [];
    foreach ( ivy_dept_old_roles_to_remove() as $old ) {
        if ( isset( $rules[ $old ]['hidden'] ) ) {
            $l = (array) $rules[ $old ]['hidden']; sort( $l );
            $lists[ md5( implode( '|', $l ) ) ] = ( $lists[ md5( implode( '|', $l ) ) ] ?? [ 'n' => 0, 'l' => $l ] );
            $lists[ md5( implode( '|', $l ) ) ]['n']++;
        }
    }
    if ( $lists && isset( $rules['team_member']['hidden'] ) ) {
        usort( $lists, function ( $a, $b ) { return $b['n'] - $a['n']; } );
        $rules['team_member']['hidden'] = array_values( array_intersect( (array) $rules['team_member']['hidden'], $lists[0]['l'] ) );
    }
    update_option( 'ivy_menu_access_rules', $rules );

    // Site-admin power off Docs Editor (Engagement Admin was built without it)
    $docs = get_role( 'docs_editor' );
    if ( $docs ) $docs->remove_cap( 'manage_options' );

    // People → departments (imported from their old role; BambooHR takes over on its next sync)
    $map = ivy_dept_old_role_map();
    foreach ( get_users( [ 'fields' => 'all' ] ) as $u ) {
        $slugs = [];
        foreach ( (array) $u->roles as $r ) if ( isset( $map[ $r ] ) ) $slugs[] = $map[ $r ];
        $slugs = array_values( array_unique( $slugs ) );
        if ( ! $slugs ) continue;
        update_user_meta( $u->ID, 'ivy_dept_bamboo', $slugs );
        // Roles a department now hands out are managed by the department from here on.
        $granted = [];
        foreach ( $slugs as $s ) foreach ( $depts[ $s ]['roles'] as $r ) if ( in_array( $r, (array) $u->roles, true ) ) $granted[] = $r;
        update_user_meta( $u->ID, 'ivy_dept_granted', array_values( array_unique( $granted ) ) );
        ivy_dept_recalc_user( $u->ID );
    }

    foreach ( $make_admin_ids as $id ) {
        $u = get_userdata( (int) $id );
        if ( $u && in_array( 'sysadmn', (array) $u->roles, true ) ) $u->add_role( 'administrator' );
    }

    update_option( 'ivy_dept_migration', [ 'step' => 1, 'step1' => time(), 'admins' => array_map( 'intval', $make_admin_ids ) ], false );
    return true;
}

/** Permissions people would lose in step 2: [ user_id => [ caps ] ] (only people losing something). */
function ivy_dept_step2_losses() {
    $old    = ivy_dept_old_roles_to_remove();
    $losses = [];
    foreach ( get_users( [ 'role__in' => $old, 'fields' => 'all' ] ) as $u ) {
        $before = []; $after = [];
        foreach ( (array) $u->roles as $r ) {
            $role = get_role( $r );
            if ( ! $role ) continue;
            $caps = array_keys( array_filter( $role->capabilities ) );
            $before = array_merge( $before, $caps );
            if ( ! in_array( $r, $old, true ) ) $after = array_merge( $after, $caps );
        }
        if ( in_array( 'administrator', (array) $u->roles, true ) ) continue;
        $lost = array_values( array_filter( array_diff( array_unique( $before ), $after ), function ( $c ) {
            return strpos( $c, 'level_' ) !== 0;
        } ) );
        if ( $lost ) $losses[ $u->ID ] = $lost;
    }
    return $losses;
}

/** Step 2: take the old department roles off everyone and delete them. */
function ivy_dept_run_step2() {
    $state = ivy_dept_migration_state();
    if ( $state['step'] !== 1 ) return new WP_Error( 'order', 'Run step 1 first.' );
    $old = ivy_dept_old_roles_to_remove();
    foreach ( get_users( [ 'role__in' => $old, 'fields' => 'all' ] ) as $u ) {
        foreach ( $old as $r ) if ( in_array( $r, (array) $u->roles, true ) ) $u->remove_role( $r );
        if ( ! $u->roles ) $u->add_role( 'team_member' );
    }
    $rules = get_option( 'ivy_menu_access_rules', [] );
    foreach ( $old as $r ) {
        remove_role( $r );
        unset( $rules[ $r ] );
    }
    update_option( 'ivy_menu_access_rules', $rules );
    $state['step']  = 2;
    $state['step2'] = time();
    update_option( 'ivy_dept_migration', $state, false );
    return true;
}

/** Put roles, menus and people's roles back to how they were before step 1. */
function ivy_dept_undo() {
    global $wpdb;
    $b = get_option( 'ivy_dept_backup' );
    if ( ! is_array( $b ) || empty( $b['roles'] ) ) return new WP_Error( 'nobackup', 'No backup to restore.' );
    update_option( $wpdb->prefix . 'user_roles', $b['roles'] );
    update_option( 'ivy_menu_access_rules', $b['menu'] );
    wp_roles()->for_site(); // reload roles from the restored option
    foreach ( (array) $b['users'] as $id => $roles ) {
        $u = get_userdata( $id );
        if ( ! $u ) continue;
        $u->set_role( '' );
        foreach ( $roles as $r ) $u->add_role( $r );
    }
    foreach ( [ 'ivy_dept', 'ivy_dept_bamboo', 'ivy_dept_manual', 'ivy_dept_granted', 'ivy_dept_override', 'ivy_dept_override_bamboo' ] as $k ) delete_metadata( 'user', 0, $k, '', true );
    delete_option( 'ivy_departments' );
    delete_option( 'ivy_dept_migration' );
    delete_option( 'ivy_dept_unmatched' );
    return true;
}

// =============================================================================
// Admin actions (Departments + Move-over tabs)
// =============================================================================

function ivy_dept_admin_redirect( $args ) {
    wp_safe_redirect( add_query_arg( $args, admin_url( 'users.php?page=ivy-access-control' ) ) );
    exit;
}

add_action( 'admin_post_ivy_dept_action', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission denied.' );
    check_admin_referer( 'ivy_dept_action' );
    $do   = sanitize_key( $_POST['do'] ?? '' );
    $slug = sanitize_key( $_POST['dept'] ?? '' );
    $back = [ 'tab' => 'departments', 'dept' => $slug ];

    switch ( $do ) {
        case 'save':
            $depts = ivy_departments();
            if ( ! isset( $depts[ $slug ] ) ) break;
            $old_roles = $depts[ $slug ]['roles'];
            $depts[ $slug ]['name']   = sanitize_text_field( wp_unslash( $_POST['name'] ?? $depts[ $slug ]['name'] ) ) ?: $depts[ $slug ]['name'];
            $raw_b = wp_unslash( $_POST['bamboo'] ?? [] );
            $depts[ $slug ]['bamboo'] = array_map( 'sanitize_text_field', is_array( $raw_b ) ? $raw_b : explode( "\n", (string) $raw_b ) );
            $roles = array_map( 'sanitize_key', (array) ( $_POST['roles'] ?? [] ) );
            $depts[ $slug ]['roles']  = array_values( array_filter( $roles, function ( $r ) { return $r !== 'administrator' && get_role( $r ); } ) );
            $depts[ $slug ]['managers'] = array_values( array_filter( array_map( 'intval', (array) ( $_POST['managers'] ?? [] ) ), function ( $id ) {
                $u = get_userdata( $id ); return $u && in_array( 'manager', (array) $u->roles, true );
            } ) );
            ivy_dept_save_all( $depts );
            if ( $old_roles !== $depts[ $slug ]['roles'] ) ivy_dept_recalc_members( $slug );
            ivy_dept_reapply_bamboo();
            $back['ivy_saved'] = 1;
            break;

        case 'add':
            $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
            if ( $name === '' ) break;
            $depts = ivy_departments();
            $new   = sanitize_key( str_replace( ' ', '_', strtolower( $name ) ) );
            while ( $new === '' || isset( $depts[ $new ] ) || get_role( $new ) ) $new .= '_d';
            $depts[ $new ] = [ 'name' => $name, 'bamboo' => [ $name ], 'roles' => [] ];
            ivy_dept_save_all( $depts );
            ivy_dept_reapply_bamboo();
            $back['dept'] = $new;
            break;

        case 'delete':
            $depts = ivy_departments();
            if ( ! isset( $depts[ $slug ] ) ) break;
            $members = ivy_dept_member_ids( $slug );
            unset( $depts[ $slug ] );
            ivy_dept_save_all( $depts );
            foreach ( $members as $id ) {
                $src = ivy_dept_user_sources( $id );
                update_user_meta( $id, 'ivy_dept_bamboo', array_values( array_diff( $src['bamboo'], [ $slug ] ) ) );
                update_user_meta( $id, 'ivy_dept_manual', array_values( array_diff( $src['manual'], [ $slug ] ) ) );
                ivy_dept_recalc_user( $id );
            }
            $back['dept'] = '';
            break;

        case 'add_member':
            $uid = (int) ( $_POST['user'] ?? 0 );
            if ( $uid && get_userdata( $uid ) && isset( ivy_departments()[ $slug ] ) ) ivy_dept_add_manual( $uid, $slug );
            break;

        case 'set_override':
            $uid = (int) ( $_POST['user'] ?? 0 );
            if ( $uid && get_userdata( $uid ) ) ivy_dept_set_override( $uid, (array) ( $_POST['depts'] ?? [] ) );
            break;

        case 'clear_override':
            $uid = (int) ( $_POST['user'] ?? 0 );
            if ( $uid ) ivy_dept_clear_override( $uid );
            break;

        case 'remove_member':
            ivy_dept_remove_manual( (int) ( $_POST['user'] ?? 0 ), $slug );
            break;

        case 'map_bamboo':
            $name   = sanitize_text_field( wp_unslash( $_POST['bamboo_name'] ?? '' ) );
            $depts  = ivy_departments();
            if ( $name !== '' && isset( $depts[ $slug ] ) ) {
                $depts[ $slug ]['bamboo'][] = $name;
                ivy_dept_save_all( $depts );
                ivy_dept_reapply_bamboo();
            }
            $back['tab'] = 'departments';
            break;

        case 'sync':
            if ( function_exists( 'ivy_sync_bamboohr_users' ) ) ivy_sync_bamboohr_users();
            $back['ivy_synced'] = 1;
            break;
    }
    ivy_dept_admin_redirect( $back );
} );

add_action( 'admin_post_ivy_dept_move', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission denied.' );
    check_admin_referer( 'ivy_dept_move' );
    $do = sanitize_key( $_POST['do'] ?? '' );
    if ( $do === 'step1' ) {
        $r = ivy_dept_run_step1( array_map( 'intval', (array) ( $_POST['make_admin'] ?? [] ) ) );
    } elseif ( $do === 'step2' ) {
        $r = ivy_dept_run_step2();
    } elseif ( $do === 'undo' ) {
        $r = ivy_dept_undo();
    } else {
        $r = new WP_Error( 'bad', 'Unknown action.' );
    }
    ivy_dept_admin_redirect( [ 'tab' => 'move', 'ivy_move' => is_wp_error( $r ) ? rawurlencode( $r->get_error_message() ) : $do ] );
} );
