<?php
/**
 * Access Control page (Users → Access Control)
 *
 *   Departments   where people work — from BambooHR, plus roles each department hands out
 *   Roles         what people can do — one row per menu item, access levels, add/rename/delete roles
 *   Advanced      the previous capability grid + menu checkboxes (core/menu-access.php)
 *
 * Saving permissions and menu visibility reuses the AJAX endpoints in
 * core/menu-access.php (ivy_access_save_caps / ivy_access_save_menu).
 * Departments live in core/departments.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================================================
// Friendly names
// =============================================================================

function ivy_ac_cap_labels() {
    return [
        'read'                        => 'Sign in to the admin area',
        'upload_files'                => 'Upload to the Media Library',
        'manage_categories'           => 'Manage categories & page groups',
        'manage_links'                => 'Manage links',
        'list_users'                  => 'See the user list',
        'create_users'                => 'Add users',
        'edit_users'                  => 'Edit users',
        'delete_users'                => 'Delete users',
        'remove_users'                => 'Remove users',
        'promote_users'               => 'Change anyone’s role (can make a WPAdmin)',
        'manage_options'              => 'Site settings — every Settings page, Office home, Meeting Rooms, Access Control',
        'unfiltered_html'             => 'Paste raw HTML / scripts into pages',
        'edit_files'                  => 'Edit files on the server',
        'edit_theme_options'          => 'Change menus, widgets & theme options',
        'activate_plugins'            => 'Turn plugins on and off',
        'export'                      => 'Export site content',
        'import'                      => 'Import content',
        'moderate_comments'           => 'Moderate comments',
        'manage_cx_heroes'            => 'Manage CX Heroes',
        'tech_cloud_backup'           => 'Use the Cloud Backup loader',
        'tfqb_build_quotes'           => 'Build TF quotes',
        'upload_goals_pdf'            => 'Upload the Sales Goal PDF',
        'upload_employee_manual'      => 'Upload the Employee Manual',
        'edit_office_map'             => 'Edit the office map',
        'manage_ivy_notes'            => 'Use Leadership Notes',
        'manage_ivy_fools'            => 'Run the Engagement hub (Fools, Get Involved)',
        'moderate_bulletins'          => 'Moderate the Bulletin Board',
        'upload_fools_photos'         => 'Upload Fools photos',
        'manage_ivy_media_categories' => 'Manage document categories',
        'assign_ivy_media_categories' => 'Tag documents with categories',
        'edit_ivy_media_categories'   => 'Edit document categories',
        'delete_ivy_media_categories' => 'Delete document categories',
        'manage_doc_terms'            => 'Manage Knowledgebase categories',
        'edit_docs_settings'          => 'Change Knowledgebase settings',
        'read_docs_analytics'         => 'See Knowledgebase analytics',
        'manage_newsletters'          => 'Manage newsletters',
        'manage_ivy_signatures'       => 'Manage email signatures',
        'ure_manage_options'          => 'User Role Editor settings',
    ];
}

/** Powers that should stand out in red. */
function ivy_ac_danger_caps() {
    return [ 'manage_options', 'promote_users', 'edit_users', 'create_users', 'delete_users', 'remove_users',
        'unfiltered_html', 'edit_files', 'edit_theme_options', 'activate_plugins', 'install_plugins',
        'edit_plugins', 'edit_themes', 'switch_themes', 'update_core', 'update_plugins', 'delete_plugins',
        'install_themes', 'delete_themes', 'import', 'export', 'unfiltered_upload' ];
}

/** Roles IvyWeb's own code refers to — they can be renamed and edited but not deleted. */
function ivy_ac_protected_roles() {
    return [ 'team_member', 'manager', 'docs_editor', 'fools', 'engagement_admin', 'tf_quotes', 'leadership_notes', 'bulletin_editor', 'sales_uploads' ];
}

// =============================================================================
// Router
// =============================================================================

function ivy_access_control_render_page() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'You do not have permission to access this page.' );

    // Move-over tab and Sync button removed 2026-10-26 (move-over finished; BambooHR syncs at 6 AM,
    // or from the BambooHR Sync settings page).
    $tabs = [ 'departments' => 'Departments', 'roles' => 'Roles', 'advanced' => 'Advanced' ];
    $tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
    if ( ! isset( $tabs[ $tab ] ) ) $tab = isset( $_GET['role'] ) ? 'advanced' : 'departments';
    $base = admin_url( 'users.php?page=ivy-access-control' );
    ?>
    <div class="wrap ivy-ac2">
        <h1>Access Control</h1>
        <?php ivy_access_render_unused_caps_box(); ?>
        <?php ivy_ac2_notices(); ?>
        <nav class="nav-tab-wrapper" aria-label="Access Control sections" style="margin-bottom:14px;">
            <?php foreach ( $tabs as $k => $label ) : ?>
                <a href="<?php echo esc_url( add_query_arg( 'tab', $k, $base ) ); ?>" class="nav-tab <?php echo $k === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php
        if ( $tab === 'departments' ) ivy_ac2_render_departments();
        elseif ( $tab === 'roles' )   ivy_ac2_render_roles();
        else                          ivy_access_render_advanced( true );
        ?>
    </div>
    <?php
}

function ivy_ac2_notices() {
    if ( isset( $_GET['ivy_saved'] ) ) echo '<div class="notice notice-success is-dismissible"><p>Department saved.</p></div>';
    if ( isset( $_GET['ivy_synced'] ) ) echo '<div class="notice notice-success is-dismissible"><p>BambooHR sync finished.</p></div>';
    if ( isset( $_GET['ivy_role_msg'] ) ) echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( wp_unslash( $_GET['ivy_role_msg'] ) ) . '</p></div>';
    if ( isset( $_GET['ivy_move'] ) ) {
        $m = sanitize_text_field( wp_unslash( $_GET['ivy_move'] ) );
        $ok = [ 'step1' => 'Step 1 done — departments and new roles are in place. Check a few people under Roles › Check a user before step 2.', 'step2' => 'Step 2 done — the old department roles are gone.', 'undo' => 'Undone — roles, menus and people are back to how they were before step 1.' ];
        echo '<div class="notice ' . ( isset( $ok[ $m ] ) ? 'notice-success' : 'notice-error' ) . ' is-dismissible"><p>' . esc_html( $ok[ $m ] ?? $m ) . '</p></div>';
    }
}

add_action( 'admin_print_styles-users_page_ivy-access-control', function () {
    ?>
    <style>
        .ivy-ac2 .ivy-card { background:#fff; border:1px solid #c3c4c7; border-radius:6px; margin-bottom:16px; }
        .ivy-ac2 .ivy-card-h { padding:10px 14px; background:#f6f7f7; border-bottom:1px solid #dcdcde; font-weight:600; font-size:14px; display:flex; align-items:center; gap:10px; flex-wrap:wrap; border-radius:6px 6px 0 0; }
        .ivy-ac2 .ivy-card-b { padding:14px 16px; }
        .ivy-ac2 .ivy-muted { color:#50575e; font-size:12px; }
        .ivy-ac2 .ivy-cols { display:flex; gap:20px; align-items:flex-start; flex-wrap:wrap; }
        .ivy-ac2 .ivy-side { flex:1 1 230px; max-width:280px; }
        .ivy-ac2 .ivy-main { flex:999 1 600px; min-width:0; }
        .ivy-ac2 .ivy-list a, .ivy-ac2 .ivy-list button.ivy-li { display:flex; align-items:center; gap:8px; width:100%; box-sizing:border-box; padding:8px 12px; border:none; border-left:3px solid transparent; border-bottom:1px solid #f0f0f1; background:#fff; text-decoration:none; color:#1d2327; font-size:13px; text-align:left; cursor:pointer; min-height:38px; }
        .ivy-ac2 .ivy-list a:hover, .ivy-ac2 .ivy-list button.ivy-li:hover { background:#f6f7f7; }
        .ivy-ac2 .ivy-list .is-active { background:#f0f6fc; border-left-color:#2271b1; font-weight:600; }
        .ivy-ac2 .ivy-list .ivy-li-sub { display:block; font-size:11px; color:#50575e; font-weight:400; }
        .ivy-ac2 .ivy-list .ivy-li-n { margin-left:auto; font-size:11px; color:#50575e; background:#f0f0f1; border-radius:10px; padding:1px 7px; }
        .ivy-ac2 .ivy-group-label { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:#50575e; padding:10px 12px 4px; }
        .ivy-ac2 table.ivy-t { width:100%; border-collapse:collapse; font-size:13px; }
        .ivy-ac2 table.ivy-t th { text-align:left; font-weight:600; color:#50575e; padding:8px 12px; background:#f6f7f7; }
        .ivy-ac2 table.ivy-t td { padding:7px 12px; border-top:1px solid #f0f0f1; vertical-align:top; }
        .ivy-ac2 .ivy-chip { display:inline-block; font-size:12px; background:#f0f0f1; border-radius:10px; padding:1px 8px; margin:1px 2px 1px 0; }
        .ivy-ac2 .ivy-chip.dept { background:#e7f0f8; color:#135e96; }
        .ivy-ac2 .ivy-chip.ok { background:#edfaef; color:#005c12; }
        .ivy-ac2 .ivy-warn { background:#fcf9e8; border:1px solid #dba617; color:#6b4e00; border-radius:12px; padding:2px 10px; font-size:12px; cursor:pointer; }
        .ivy-ac2 .ivy-danger-box { background:#fcf0f1; border:1px solid #f0b8bd; color:#8a2424; border-radius:4px; padding:8px 12px; font-size:13px; }
        .ivy-ac2 .ivy-info-box { background:#f0f6fc; border:1px solid #c5d9ed; border-radius:4px; padding:8px 12px; font-size:13px; display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
        .ivy-ac2 .ivy-feat { display:grid; grid-template-columns:minmax(0,2fr) minmax(0,2.2fr) minmax(0,1.4fr); gap:12px; align-items:center; padding:7px 14px; border-top:1px solid #f0f0f1; min-height:36px; font-size:13px; }
        .ivy-ac2 .ivy-feat label { display:flex; align-items:center; gap:8px; cursor:pointer; }
        .ivy-ac2 .ivy-dim { color:#787c82; }
        .ivy-ac2 .ivy-stats { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; }
        .ivy-ac2 .ivy-stat { background:#f6f7f7; border-radius:6px; padding:8px 12px; }
        .ivy-ac2 .ivy-stat b { display:block; font-size:20px; }
        .ivy-ac2 .ivy-grid3 { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); }
        .ivy-ac2 .ivy-grid3 > div { padding:12px 14px; border-right:1px solid #f0f0f1; border-bottom:1px solid #f0f0f1; }
        .ivy-ac2 .ivy-abil label { display:flex; gap:8px; align-items:flex-start; font-size:13px; padding:3px 0; cursor:pointer; }
        .ivy-ac2 .ivy-abil .danger { color:#8a2424; }
        .ivy-ac2 .ivy-legend { display:flex; flex-wrap:wrap; gap:6px 18px; font-size:12px; color:#50575e; margin:0 0 12px 2px; }
        .ivy-ac2 .ivy-details { margin:0 14px 10px; padding:8px 12px; background:#f6f7f7; border-radius:4px; display:flex; flex-wrap:wrap; gap:14px; font-size:12px; }
        .ivy-ac2 .ivy-prompt { margin:0 14px 10px; }
        .ivy-ac2 #ivy-ac2-flash { margin-left:auto; color:#00a32a; font-weight:600; opacity:0; transition:opacity .3s; }
        .ivy-ac2 #ivy-ac2-flash.show { opacity:1; }
        .ivy-ac2 #ivy-ac2-flash.err { color:#d63638; }
        .ivy-ac2 .ivy-side-wide { flex:1 1 330px; max-width:370px; }
        .ivy-ac2 .ivy-list-2 { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); }
        .ivy-ac2 .ivy-list-2 a { padding:5px 10px; min-height:32px; font-size:12.5px; border-top:1px solid #f0f0f1; border-bottom:none; }
        .ivy-ac2 .ivy-list-2 .ivy-li-n { background:#f0f0f1; }
        .ivy-ac2 .ivy-kv { display:grid; grid-template-columns:120px minmax(0,1fr); gap:5px 10px; align-items:center; padding:7px 10px; font-size:12px; }
        .ivy-ac2 .ivy-kv > span { font-size:11px; font-weight:600; color:#50575e; }
        .ivy-ac2 .ivy-tags { display:flex; flex-wrap:wrap; gap:5px; align-items:center; }
        .ivy-ac2 .ivy-tags select, .ivy-ac2 .ivy-tags input[type=text] { min-height:26px; font-size:12px; padding:0 6px; }
        .ivy-ac2 .ivy-tags input[type=text] { width:130px; }
        .ivy-ac2 .ivy-tag { display:inline-flex; align-items:center; gap:2px; font-size:12px; background:#f0f0f1; border-radius:12px; padding:1px 2px 1px 9px; }
        .ivy-ac2 .ivy-tag.green { background:#edfaef; color:#005c12; }
        .ivy-ac2 .ivy-tag.blue { background:#e7f0f8; color:#135e96; }
        .ivy-ac2 .ivy-tag-x { border:none; background:none; cursor:pointer; color:inherit; font-size:14px; line-height:1; padding:0 5px; }
        .ivy-ac2 table.ivy-t-tight th { padding:4px 10px; font-size:12px; }
        .ivy-ac2 table.ivy-t-tight td { padding:3px 10px; font-size:12.5px; vertical-align:middle; }
        .ivy-ac2 .ivy-change { display:inline-block; position:relative; }
        .ivy-ac2 .ivy-change summary { cursor:pointer; color:#2271b1; list-style:none; display:inline; }
        .ivy-ac2 .ivy-change summary::-webkit-details-marker { display:none; }
        .ivy-ac2 .ivy-change[open] form { position:absolute; right:0; z-index:20; width:340px; background:#fff; border:1px solid #c3c4c7; border-radius:6px; padding:10px; box-shadow:0 4px 14px rgba(0,0,0,.12); text-align:left; }
        .ivy-ac2 .ivy-change-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:2px 10px; font-size:12px; }
        .ivy-ac2 .ivy-sec-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(420px,1fr)); gap:12px; align-items:start; }
        .ivy-ac2 .ivy-sec-grid .ivy-card { margin-bottom:0; }
        .ivy-ac2 .ivy-sec-grid .ivy-card-h { padding:6px 10px; font-size:13px; }
        .ivy-ac2 .ivy-sec-grid .ivy-feat { grid-template-columns:minmax(0,1fr) minmax(0,1.1fr); padding:4px 10px; min-height:32px; gap:8px; font-size:12.5px; }
        .ivy-ac2 .ivy-sec-grid .ivy-feat > div { text-align:right; }
        .ivy-ac2 .ivy-flag { background:#fcf9e8; border:1px solid #dba617; color:#6b4e00; border-radius:10px; padding:0 7px; font-size:11px; cursor:pointer; line-height:18px; }
        .ivy-ac2 .ivy-pill { display:inline-block; background:#f0f0f1; border-radius:12px; padding:2px 10px; font-size:12px; }
        .ivy-ac2 .ivy-pill.warn { background:#fcf9e8; color:#6b4e00; }
        .ivy-ac2 .ivy-pill.danger { background:#fcf0f1; color:#8a2424; border:1px solid #f0b8bd; }
        .ivy-ac2 .ivy-chev { margin-left:auto; border:none; background:none; color:#2271b1; cursor:pointer; font-size:12px; padding:2px 4px; }
        .ivy-ac2 .ivy-sec-grid .ivy-abil > div { padding:6px 10px; border-top:1px solid #f0f0f1; }
        @media (max-width: 782px) { .ivy-ac2 .ivy-feat { grid-template-columns:1fr; } .ivy-ac2 .ivy-stats { grid-template-columns:repeat(2,minmax(0,1fr)); } }
    </style>
    <?php
} );

// =============================================================================
// Departments tab
// =============================================================================

function ivy_ac2_render_departments() {
    if ( ! ivy_dept_is_active() ) {
        echo '<div class="ivy-card"><div class="ivy-card-b"><p>Departments haven\'t been set up on this site yet.</p></div></div>';
        return;
    }
    $depts = ivy_departments();
    $cur   = isset( $_GET['dept'] ) ? sanitize_key( $_GET['dept'] ) : '';
    if ( ! isset( $depts[ $cur ] ) ) $cur = (string) key( $depts );
    $roles = wp_roles()->role_names;
    unset( $roles['administrator'] );
    $unmatched = (array) get_option( 'ivy_dept_unmatched', [] );
    $url  = function ( $args ) { return add_query_arg( array_merge( [ 'tab' => 'departments' ], $args ), admin_url( 'users.php?page=ivy-access-control' ) ); };
    $form = function ( $do, $extra = '' ) use ( $cur ) {
        return '<input type="hidden" name="action" value="ivy_dept_action"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="dept" value="' . esc_attr( $cur ) . '">' . wp_nonce_field( 'ivy_dept_action', '_wpnonce', true, false ) . $extra;
    };
    $post = esc_url( admin_url( 'admin-post.php' ) );
    $chip = function ( $name, $value, $label, $cls = '' ) {
        return '<span class="ivy-tag ' . esc_attr( $cls ) . '">' . esc_html( $label ) . '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"><button type="button" class="ivy-tag-x" aria-label="Remove ' . esc_attr( $label ) . '">×</button></span>';
    };
    ?>

    <?php if ( $unmatched ) : ?>
        <div class="ivy-card">
            <div class="ivy-card-h">BambooHR departments nobody claims yet <span class="ivy-muted" style="font-weight:400;">those people keep their current department until matched</span></div>
            <table class="ivy-t"><tbody>
            <?php foreach ( $unmatched as $name => $n ) : ?>
                <tr><td><strong><?php echo esc_html( $name ); ?></strong> <span class="ivy-muted"><?php echo (int) $n; ?> people</span></td>
                <td><form method="post" action="<?php echo $post; ?>" style="display:flex;gap:6px;align-items:center;">
                    <input type="hidden" name="action" value="ivy_dept_action"><input type="hidden" name="do" value="map_bamboo"><?php wp_nonce_field( 'ivy_dept_action' ); ?>
                    <input type="hidden" name="bamboo_name" value="<?php echo esc_attr( $name ); ?>">
                    <select name="dept" aria-label="Department for <?php echo esc_attr( $name ); ?>"><?php foreach ( $depts as $s => $d ) echo '<option value="' . esc_attr( $s ) . '">' . esc_html( $d['name'] ) . '</option>'; ?></select>
                    <button class="button button-small">Match</button>
                </form></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
    <?php endif; ?>

    <div class="ivy-cols">
        <div class="ivy-side ivy-side-wide">
            <div class="ivy-card">
                <div class="ivy-card-h">Departments <span class="ivy-muted" style="margin-left:auto;font-weight:400;">BambooHR · 6 AM daily</span></div>
                <div class="ivy-list ivy-list-2">
                    <?php foreach ( $depts as $slug => $d ) : ?>
                        <a href="<?php echo esc_url( $url( [ 'dept' => $slug ] ) ); ?>" class="<?php echo $slug === $cur ? 'is-active' : ''; ?>">
                            <span><?php echo esc_html( $d['name'] ); ?></span><span class="ivy-li-n"><?php echo count( ivy_dept_member_ids( $slug ) ); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <form method="post" action="<?php echo $post; ?>" style="display:flex;gap:6px;padding:8px 10px;border-top:1px solid #dcdcde;">
                    <?php echo $form( 'add' ); ?>
                    <label class="screen-reader-text" for="ivy-new-dept">New department name</label>
                    <input type="text" id="ivy-new-dept" name="name" placeholder="New department" style="flex:1;min-width:0;">
                    <button class="button button-small">Add</button>
                </form>
            </div>
        </div>

        <div class="ivy-main">
            <?php if ( $cur ) :
                $d        = $depts[ $cur ];
                $members  = ivy_dept_member_ids( $cur );
                $mgr_ids  = ivy_dept_managers( $cur );
                $mgr_pool = get_users( [ 'role' => 'manager', 'orderby' => 'display_name' ] ); ?>
                <form method="post" action="<?php echo $post; ?>" class="ivy-card ivy-dept-form">
                    <?php echo $form( 'save' ); ?>
                    <div class="ivy-card-h" style="padding:5px 10px;">
                        <label class="screen-reader-text" for="ivy-dname">Department name</label>
                        <input type="text" id="ivy-dname" name="name" value="<?php echo esc_attr( $d['name'] ); ?>" style="font-weight:600;width:210px;">
                        <span class="ivy-muted" style="font-weight:400;"><?php echo count( $members ); ?> people</span>
                        <button class="button button-primary button-small" style="margin-left:auto;">Save</button>
                    </div>
                    <div class="ivy-kv">
                        <span>BambooHR name(s)</span>
                        <div class="ivy-tags" data-field="bamboo[]">
                            <?php foreach ( $d['bamboo'] as $b ) echo $chip( 'bamboo[]', $b, $b, 'green' ); ?>
                            <input type="text" class="ivy-tag-add-text" placeholder="+ add name" aria-label="Add a BambooHR department name">
                        </div>

                        <span>Gives roles</span>
                        <div class="ivy-tags" data-field="roles[]">
                            <?php foreach ( $d['roles'] as $r ) if ( isset( $roles[ $r ] ) ) echo $chip( 'roles[]', $r, translate_user_role( $roles[ $r ] ) ); ?>
                            <select class="ivy-tag-add" aria-label="Add a role"><option value="">+ add role</option>
                                <?php foreach ( $roles as $rs => $rn ) echo '<option value="' . esc_attr( $rs ) . '">' . esc_html( translate_user_role( $rn ) ) . '</option>'; ?>
                            </select>
                        </div>

                        <span>Manager(s)</span>
                        <div class="ivy-tags" data-field="managers[]" data-cls="blue">
                            <?php foreach ( $mgr_ids as $mid ) { $mu = get_userdata( $mid ); if ( $mu ) echo $chip( 'managers[]', $mid, $mu->display_name, 'blue' ); } ?>
                            <select class="ivy-tag-add" aria-label="Add a manager"><option value="">+ add manager</option>
                                <?php foreach ( $mgr_pool as $mu ) echo '<option value="' . (int) $mu->ID . '">' . esc_html( $mu->display_name ) . '</option>'; ?>
                            </select>
                            <span class="ivy-muted" style="font-size:11px;">also invited when this department is</span>
                        </div>
                    </div>
                </form>

                <div class="ivy-card">
                    <div class="ivy-card-h" style="padding:4px 10px;">Members
                        <form method="post" action="<?php echo $post; ?>" style="margin-left:auto;display:flex;gap:6px;font-weight:400;">
                            <?php echo $form( 'add_member' ); ?>
                            <label class="screen-reader-text" for="ivy-addm">Add someone by hand</label>
                            <select name="user" id="ivy-addm" onchange="if(this.value)this.form.submit();"><option value="">+ add someone by hand…</option>
                                <?php foreach ( get_users( [ 'orderby' => 'display_name', 'fields' => [ 'ID', 'display_name' ] ] ) as $u ) if ( ! in_array( (int) $u->ID, $members, true ) ) echo '<option value="' . (int) $u->ID . '">' . esc_html( $u->display_name ) . '</option>'; ?>
                            </select>
                        </form>
                    </div>
                    <table class="ivy-t ivy-t-tight">
                        <thead><tr><th>Name</th><th>Source</th><th>Also in</th><th>Roles</th><th></th></tr></thead>
                        <tbody>
                        <?php if ( ! $members ) echo '<tr><td colspan="5" class="ivy-muted">Nobody in this department.</td></tr>';
                        foreach ( $members as $id ) :
                            $u = get_userdata( $id ); if ( ! $u ) continue;
                            $src        = ivy_dept_user_sources( $id );
                            $is_over    = is_array( $src['override'] ) && in_array( $cur, $src['override'], true );
                            $is_manual  = ! $is_over && in_array( $cur, $src['manual'], true ) && ! in_array( $cur, is_array( $src['override'] ) ? $src['override'] : $src['bamboo'], true );
                            $bamboo_raw = (string) get_user_meta( $id, 'bamboo_department', true );
                            $mine       = ivy_user_departments( $id );
                            $others     = array_diff( $mine, [ $cur ] ); ?>
                            <tr>
                                <td><a href="<?php echo esc_url( get_edit_user_link( $id ) ); ?>"><?php echo esc_html( $u->display_name ); ?></a></td>
                                <td>
                                    <?php if ( $is_over ) : ?><span class="ivy-chip" title="Stays until BambooHR's department for them changes">Set by hand</span> <span class="ivy-muted" style="font-size:11px;">BambooHR: <?php echo esc_html( $bamboo_raw !== '' ? $bamboo_raw : '—' ); ?></span>
                                    <?php elseif ( $is_manual ) : ?><span class="ivy-chip">Added by hand</span>
                                    <?php else : ?><span class="ivy-chip ok">BambooHR</span><?php endif; ?>
                                </td>
                                <td class="ivy-muted"><?php echo $others ? esc_html( implode( ', ', array_map( 'ivy_dept_name', $others ) ) ) : '—'; ?></td>
                                <td class="ivy-muted"><?php echo esc_html( implode( ', ', array_map( function ( $r ) { return translate_user_role( wp_roles()->role_names[ $r ] ?? $r ); }, (array) $u->roles ) ) ); ?></td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <details class="ivy-change">
                                        <summary>Change</summary>
                                        <form method="post" action="<?php echo $post; ?>">
                                            <?php echo $form( 'set_override', '<input type="hidden" name="user" value="' . (int) $id . '">' ); ?>
                                            <div class="ivy-change-grid">
                                            <?php foreach ( $depts as $ds => $dd ) : ?>
                                                <label><input type="checkbox" name="depts[]" value="<?php echo esc_attr( $ds ); ?>" <?php checked( in_array( $ds, $mine, true ) ); ?>> <?php echo esc_html( $dd['name'] ); ?></label>
                                            <?php endforeach; ?>
                                            </div>
                                            <p class="ivy-muted" style="margin:6px 0;white-space:normal;">Replaces their BambooHR department until BambooHR's value for them changes.</p>
                                            <button class="button button-small button-primary">Save</button>
                                        </form>
                                    </details>
                                    <?php if ( $is_over ) : ?>
                                        <form method="post" action="<?php echo $post; ?>" style="display:inline;"><?php echo $form( 'clear_override', '<input type="hidden" name="user" value="' . (int) $id . '">' ); ?><button class="button-link">Use BambooHR</button></form>
                                    <?php endif; ?>
                                    <?php if ( $is_manual ) : ?>
                                        <form method="post" action="<?php echo $post; ?>" style="display:inline;"><?php echo $form( 'remove_member', '<input type="hidden" name="user" value="' . (int) $id . '">' ); ?><button class="button-link">Remove</button></form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;" class="ivy-muted">
                    <span>Someone can be in more than one department.</span>
                    <form method="post" action="<?php echo $post; ?>" onsubmit="return confirm('Delete the <?php echo esc_js( $d['name'] ); ?> department? People stay; they just leave this department.');">
                        <?php echo $form( 'delete' ); ?>
                        <button class="button-link" style="color:#b32d2e;">Delete this department</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <script>
    (function () {
        // Tag pickers: × removes a tag; the dropdown / text box adds one. Saved with the form's Save button.
        function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
        function addTag(box, value, label) {
            var name = box.dataset.field;
            if ([].some.call(box.querySelectorAll('input[type=hidden]'), function (i) { return i.value === value; })) return;
            var span = document.createElement('span');
            span.className = 'ivy-tag ' + (box.dataset.cls || (name === 'bamboo[]' ? 'green' : ''));
            span.innerHTML = esc(label) + '<input type="hidden" name="' + esc(name) + '" value="' + esc(value) + '"><button type="button" class="ivy-tag-x" aria-label="Remove ' + esc(label) + '">×</button>';
            box.insertBefore(span, box.querySelector('.ivy-tag-add, .ivy-tag-add-text'));
        }
        document.querySelectorAll('.ivy-dept-form').forEach(function (form) {
            form.addEventListener('click', function (e) { if (e.target.classList.contains('ivy-tag-x')) e.target.parentNode.remove(); });
            form.querySelectorAll('.ivy-tag-add').forEach(function (sel) {
                sel.addEventListener('change', function () { if (!sel.value) return; addTag(sel.closest('.ivy-tags'), sel.value, sel.options[sel.selectedIndex].text); sel.value = ''; });
            });
            form.querySelectorAll('.ivy-tag-add-text').forEach(function (inp) {
                inp.addEventListener('keydown', function (e) {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    var v = inp.value.trim(); if (v) addTag(inp.closest('.ivy-tags'), v, v); inp.value = '';
                });
                form.addEventListener('submit', function () { var v = inp.value.trim(); if (v) addTag(inp.closest('.ivy-tags'), v, v); });
            });
        });
    })();
    </script>
    <?php
}

// =============================================================================
// Roles tab — model built here, drawn by the script below
// =============================================================================

function ivy_ac2_menu_title( $raw ) {
    $t = preg_replace( '#<span[^>]*class="[^"]*(update-plugins|awaiting-mod|count|plugin-count)[^"]*"[^>]*>.*?</span>#is', '', (string) $raw );
    return trim( html_entity_decode( wp_strip_all_tags( $t ) ) );
}

function ivy_ac2_build_model() {
    global $menu, $submenu;
    $catalog = ivy_access_capability_catalog();
    list( $rows ) = ivy_access_build_cap_layout( $catalog );
    $labels  = ivy_ac_cap_labels();
    $danger  = array_flip( ivy_ac_danger_caps() );

    // Content-type rows with their caps split by access level
    $tier_of = function ( $cap ) {
        if ( preg_match( '/^(delete_others|delete_private)_/', $cap ) ) return 'full';
        if ( preg_match( '/^(edit_others|edit_private|read_private)_/', $cap ) ) return 'edit';
        if ( preg_match( '/^read_/', $cap ) ) return 'view';
        return 'write';
    };
    $m_rows = [];
    foreach ( $rows as $r ) {
        $tiers = [ 'view' => [], 'write' => [], 'edit' => [], 'full' => [] ];
        $all   = [];
        foreach ( $r['cells'] as $caps ) foreach ( $caps as $c ) { $tiers[ $tier_of( $c ) ][] = $c; $all[] = $c; }
        $m_rows[] = [ 'id' => $r['id'], 'label' => $r['label'], 'group' => $r['group'], 'tiers' => $tiers, 'caps' => $all, 'cells' => $r['cells'] ];
    }

    // Single permissions (everything not in a content row)
    $in_rows = [];
    foreach ( $m_rows as $r ) foreach ( $r['caps'] as $c ) $in_rows[ $c ] = true;
    $singles = [];
    foreach ( $catalog as $group => $entries ) {
        foreach ( $entries as $cap => $e ) {
            if ( isset( $in_rows[ $cap ] ) ) continue;
            $singles[ $cap ] = [ 'label' => $labels[ $cap ] ?? $e[0], 'group' => isset( $danger[ $cap ] ) ? 'Site admin powers' : $group, 'danger' => isset( $danger[ $cap ] ) ];
        }
    }

    // Menu sections as WordPress built them for this (admin) screen
    $sections = [];
    if ( is_array( $menu ) ) {
        foreach ( $menu as $item ) {
            $slug = $item[2] ?? '';
            if ( ! $slug || strpos( $slug, 'separator' ) === 0 ) continue;
            $title = ivy_ac2_menu_title( $item[0] ?? $slug ) ?: $slug;
            $items = [];
            foreach ( ( $submenu[ $slug ] ?? [] ) as $child ) {
                $cs = $child[2] ?? '';
                if ( $cs === '' ) continue;
                $items[] = [ 't' => ivy_ac2_menu_title( $child[0] ?? $cs ) ?: $cs, 's' => ivy_access_normalize_slug( $cs ), 'c' => (string) ( $child[1] ?? '' ) ];
            }
            if ( ! $items ) $items[] = [ 't' => $title, 's' => ivy_access_normalize_slug( $slug ), 'c' => (string) ( $item[1] ?? '' ) ];
            $sections[] = [ 't' => $title, 's' => ivy_access_normalize_slug( $slug ), 'items' => $items ];
        }
    }

    // Roles
    $rules  = get_option( 'ivy_menu_access_rules', [] );
    $counts = count_users();
    $depts  = function_exists( 'ivy_departments' ) ? ivy_departments() : [];
    $cat_caps = array_merge( array_keys( $in_rows ), array_keys( $singles ) );
    $roles  = [];
    foreach ( wp_roles()->roles as $slug => $data ) {
        if ( $slug === 'administrator' ) continue;
        $given = [];
        foreach ( $depts as $d ) if ( in_array( $slug, $d['roles'], true ) ) $given[] = $d['name'];
        $roles[ $slug ] = [
            'name'   => translate_user_role( $data['name'] ),
            'caps'   => array_values( array_intersect( array_keys( array_filter( (array) $data['capabilities'] ) ), $cat_caps ) ),
            'hidden' => array_values( (array) ( $rules[ $slug ]['hidden'] ?? [] ) ),
            'people' => (int) ( $counts['avail_roles'][ $slug ] ?? 0 ),
            'given'  => $given,
            'locked' => in_array( $slug, ivy_ac_protected_roles(), true ),
        ];
    }
    uasort( $roles, function ( $a, $b ) { return strcasecmp( $a['name'], $b['name'] ); } );

    // People (for "Check a user")
    $users = [];
    foreach ( get_users( [ 'orderby' => 'display_name', 'fields' => 'all_with_meta' ] ) as $u ) {
        $users[] = [
            'id'    => (int) $u->ID,
            'name'  => $u->display_name,
            'roles' => array_values( (array) $u->roles ),
            'depts' => function_exists( 'ivy_user_departments' ) ? array_map( 'ivy_dept_name', ivy_user_departments( $u->ID ) ) : [],
        ];
    }

    return [
        'rows' => $m_rows, 'singles' => $singles, 'sections' => $sections, 'roles' => $roles,
        'users' => $users, 'catalog' => $cat_caps,
        'cols' => ivy_access_cap_columns(),
        'createUrl' => admin_url( 'admin-post.php' ),
        'oldRoles'  => ( function_exists( 'ivy_dept_migration_state' ) && ivy_dept_migration_state()['step'] === 1 ) ? ivy_dept_old_roles_to_remove() : [],
    ];
}

function ivy_ac2_render_roles() {
    $model = ivy_ac2_build_model();
    $nonce = wp_create_nonce( 'ivy_access_nonce' );
    $role  = isset( $_GET['role2'] ) ? sanitize_key( $_GET['role2'] ) : '';
    ?>
    <div class="ivy-cols" id="ivy-ac2-app">
        <div class="ivy-side">
            <div class="ivy-card"><div class="ivy-card-b">
                <label for="ivy-ac2-user" style="display:block;font-size:12px;font-weight:600;color:#50575e;margin-bottom:6px;">Check a user</label>
                <select id="ivy-ac2-user" style="width:100%;"><option value="">Choose a person…</option>
                    <?php foreach ( $model['users'] as $u ) echo '<option value="' . (int) $u['id'] . '">' . esc_html( $u['name'] ) . '</option>'; ?>
                </select>
            </div></div>
            <div class="ivy-card">
                <div class="ivy-card-b" style="display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid #f0f0f1;">
                    <span class="dashicons dashicons-lock" aria-hidden="true"></span><strong>WPAdmin</strong><span class="ivy-muted" style="margin-left:auto;">full control · locked</span>
                </div>
                <div class="ivy-list" id="ivy-ac2-rail"></div>
                <div class="ivy-card-b"><button type="button" class="button" id="ivy-ac2-add" style="width:100%;">+ Add a role</button></div>
            </div>
            <p class="ivy-muted">Number = menu items the role opens up.</p>
        </div>
        <div class="ivy-main" id="ivy-ac2-main"></div>
    </div>
    <form id="ivy-ac2-roleform" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:none;">
        <input type="hidden" name="action" value="ivy_ac2_role"><?php wp_nonce_field( 'ivy_ac2_role' ); ?>
        <input type="hidden" name="do"><input type="hidden" name="role"><input type="hidden" name="name"><input type="hidden" name="from">
    </form>
    <script>
    (function () {
        var M = <?php echo wp_json_encode( $model ); ?>;
        var nonce = <?php echo wp_json_encode( $nonce ); ?>;
        var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        var startRole = <?php echo wp_json_encode( $role ); ?>;
        var ORDER = { None: 0, View: 1, Write: 2, Custom: 2.5, Edit: 3, Full: 4 };
        var TIERS = ['view', 'write', 'edit', 'full'], TNAME = { view: 'View', write: 'Write', edit: 'Edit', full: 'Full' };
        var GENERIC = { read: 1, ivy_admin_access: 1, exist: 1, '': 1 };

        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

        // ---- static lookups ----
        var rowById = {}, rowOfCap = {}, catalog = {};
        M.rows.forEach(function (r) { rowById[r.id] = r; r.caps.forEach(function (c) { rowOfCap[c] = r.id; }); });
        M.catalog.forEach(function (c) { catalog[c] = 1; });
        var capUse = {}, primaryRow = {};
        M.sections.forEach(function (sec) { sec.items.forEach(function (f) { capUse[f.c] = (capUse[f.c] || 0) + 1; }); });
        M.sections.forEach(function (sec) {
            sec.items.forEach(function (f) {
                if (GENERIC[f.c]) f.k = 'menu';
                else if (rowOfCap[f.c]) { f.r = rowOfCap[f.c]; if (!primaryRow[f.r]) { primaryRow[f.r] = f.s + '|' + f.t; f.k = 'row'; } else f.k = 'uses'; }
                else if (catalog[f.c]) f.k = capUse[f.c] > 1 ? 'shared' : 'cap';
                else f.k = 'admin';
            });
        });
        var inlineCaps = {};
        M.sections.forEach(function (sec) { sec.items.forEach(function (f) { if (f.k === 'cap') inlineCaps[f.c] = 1; }); });

        // ---- state ----
        var roles = M.roles;
        Object.keys(roles).forEach(function (k) { roles[k].capSet = {}; roles[k].caps.forEach(function (c) { roles[k].capSet[c] = 1; }); roles[k].hid = {}; roles[k].hidden.forEach(function (s) { roles[k].hid[s] = 1; }); });
        var cur = roles[startRole] ? startRole : (roles.manager ? 'manager' : Object.keys(roles)[0]);
        var view = 'role', userId = 0, prompt = '', open = '', openCards = {}; // cards start collapsed

        // ---- access helpers ----
        function levelOf(R, row) {
            var has = row.caps.filter(function (c) { return R.capSet[c]; });
            if (!has.length) return 'None';
            var best = 'None', bi = -1, need = {};
            for (var i = 0; i < TIERS.length; i++) {
                var t = row.tiers[TIERS[i]];
                if (!t.length) continue;
                var req = t.filter(function (c) { return c.indexOf('create_') !== 0; });
                if (req.every(function (c) { return R.capSet[c]; })) { best = TNAME[TIERS[i]]; bi = i; } else break;
            }
            var allowed = {};
            for (var j = 0; j <= bi; j++) row.tiers[TIERS[j]].forEach(function (c) { allowed[c] = 1; });
            return has.some(function (c) { return !allowed[c]; }) ? 'Custom' : best;
        }
        function setLevel(R, row, lvl) {
            row.caps.forEach(function (c) { delete R.capSet[c]; });
            var n = { View: 0, Write: 1, Edit: 2, Full: 3 }[lvl];
            if (n === undefined) return;
            for (var i = 0; i <= n; i++) row.tiers[TIERS[i]].forEach(function (c) { R.capSet[c] = 1; });
        }
        function allowed(R, f) {
            if (f.k === 'menu') return true;
            if (f.k === 'admin') return false;
            return !!R.capSet[f.c];
        }
        function capLabel(c) { return (M.singles[c] && M.singles[c].label) || c; }

        // ---- saving ----
        var flashEl = null, tCaps = null, tMenu = null, pending = {};
        function flash(ok) {
            flashEl = document.getElementById('ivy-ac2-flash'); if (!flashEl) return;
            flashEl.textContent = ok ? 'Saved' : 'Save failed — reload and try again';
            flashEl.className = ok ? 'show' : 'show err';
            setTimeout(function () { if (flashEl) flashEl.className = ''; }, ok ? 1200 : 5000);
        }
        function post(action, data) {
            var p = new URLSearchParams(); p.append('action', action); p.append('nonce', nonce);
            Object.keys(data).forEach(function (k) { var v = data[k]; if (Array.isArray(v)) v.forEach(function (x) { p.append(k + '[]', x); }); else p.append(k, v); });
            return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: p.toString() })
                .then(function (r) { return r.json(); }).then(function (j) { flash(j && j.success); }).catch(function () { flash(false); });
        }
        function saveCaps(slug) {
            pending['c' + slug] = function () { post('ivy_access_save_caps', { role: slug, caps: Object.keys(roles[slug].capSet) }); delete pending['c' + slug]; };
            clearTimeout(tCaps); tCaps = setTimeout(pending['c' + slug], 400);
        }
        function saveMenu(slug) {
            pending['m' + slug] = function () { post('ivy_access_save_menu', { role: slug, hidden: Object.keys(roles[slug].hid) }); delete pending['m' + slug]; };
            clearTimeout(tMenu); tMenu = setTimeout(pending['m' + slug], 400);
        }
        function flush() { Object.keys(pending).forEach(function (k) { pending[k](); }); }
        window.addEventListener('beforeunload', flush);

        // ---- rail ----
        function menuCount(R) {
            var n = 0;
            M.sections.forEach(function (sec) { sec.items.forEach(function (f) { if (f.k !== 'menu' && !R.hid[f.s] && allowed(R, f)) n++; }); });
            return n;
        }
        function drawRail() {
            var html = '', keys = Object.keys(roles), old = M.oldRoles || [];
            var groups = [['Everyone', keys.filter(function (k) { return k === 'team_member'; })],
                ['Roles', keys.filter(function (k) { return k !== 'team_member' && old.indexOf(k) < 0; })],
                ['Old department roles — removed in step 2', keys.filter(function (k) { return old.indexOf(k) >= 0; })]];
            groups.forEach(function (g) { if (!g[1].length) return; html += '<div class="ivy-group-label">' + esc(g[0]) + '</div>'; g[1].forEach(function (k) {
                var R = roles[k];
                html += '<button type="button" class="ivy-li' + (view === 'role' && k === cur ? ' is-active' : '') + '" data-role="' + esc(k) + '"><span>' + esc(R.name) +
                    '<span class="ivy-li-sub">' + (R.given.length ? 'from ' + esc(R.given.join(', ')) : R.people + ' people') + '</span></span><span class="ivy-li-n">' + menuCount(R) + '</span></button>';
            }); });
            var rail = document.getElementById('ivy-ac2-rail'); rail.innerHTML = html;
            rail.querySelectorAll('[data-role]').forEach(function (b) { b.onclick = function () { flush(); cur = b.dataset.role; view = 'role'; prompt = ''; open = ''; document.getElementById('ivy-ac2-user').value = ''; draw(); }; });
        }

        // ---- role view ----
        function opts(level) {
            return (level === 'Custom' ? ['Custom'] : []).concat(['None', 'View', 'Write', 'Edit', 'Full']).map(function (v) { return '<option' + (v === level ? ' selected' : '') + (v === 'Custom' ? ' disabled' : '') + '>' + v + '</option>'; }).join('');
        }
        function featRow(R, f, key) {
            var ok = allowed(R, f), on = !R.hid[f.s], level = f.r ? levelOf(R, rowById[f.r]) : '';
            var access = '';
            if (f.k === 'row') access = '<select data-level="' + esc(f.r) + '" aria-label="Access level for ' + esc(f.t) + '">' + opts(level) + '</select> <button type="button" class="button-link" data-open="' + esc(key) + '">' + (open === key ? 'Hide details' : 'Details') + '</button>';
            else if (f.k === 'cap') access = '<label><input type="checkbox" data-cap="' + esc(f.c) + '"' + (R.capSet[f.c] ? ' checked' : '') + '> ' + esc(capLabel(f.c)) + '</label>';
            else if (f.k === 'uses') access = '<span class="ivy-muted">Same as ' + esc(rowById[f.r].label) + ' · ' + level + '</span>';
            else if (f.k === 'shared') access = '<span class="ivy-muted">' + (R.capSet[f.c] ? 'On' : 'Off') + ' via General abilities</span>';
            else if (f.k === 'admin') access = '<span class="ivy-muted">WPAdmin only</span>';
            else access = '<span class="ivy-muted">Anyone signed in</span>';
            var status = '';
            if (!on && ok && f.k !== 'menu') status = ' <button type="button" class="ivy-flag" data-flag="' + esc(key) + '" title="Menu hidden, but the role still has the permission">hidden · allowed</button>';
            var h = '<div class="ivy-feat"><label title="' + (!ok && f.k !== 'menu' ? 'No access — the menu won’t appear' : '') + '"><input type="checkbox" data-menu="' + esc(f.s) + '"' + (on ? ' checked' : '') + '> <span' + (ok ? '' : ' class="ivy-dim"') + '>' + esc(f.t) + '</span>' + status + '</label><div>' + access + '</div></div>';
            if (prompt === key) {
                var txt = f.k === 'cap' ? 'Also turn off “' + capLabel(f.c) + '”?' : 'Also set ' + rowById[f.r].label + ' to None?' + (f.k === 'uses' ? ' (other pages use these permissions too)' : '');
                h += '<div class="ivy-prompt ivy-info-box"><span>Menu hidden. ' + esc(txt) + '</span><button type="button" class="button button-primary" data-remove="' + esc(key) + '" style="margin-left:auto;">Remove permission</button><button type="button" class="button" data-keep="1">Keep it</button></div>';
            }
            if (open === key && f.r) h += details(R, rowById[f.r]);
            return h;
        }
        function details(R, row) {
            var h = '<div class="ivy-details">';
            Object.keys(row.cells).forEach(function (col) {
                var caps = row.cells[col], all = caps.every(function (c) { return R.capSet[c]; });
                h += '<label title="' + esc(caps.join(', ')) + '"><input type="checkbox" data-cell="' + esc(caps.join(' ')) + '"' + (all ? ' checked' : '') + '> ' + esc(M.cols[col] || col) + '</label>';
            });
            return h + '</div>';
        }
        function drawRole() {
            var R = roles[cur], h = '';
            var editRows = [], viewN = 0, flags = 0;
            M.rows.forEach(function (r) { var l = levelOf(R, r); if (ORDER[l] >= 2) editRows.push(r.label + ' (' + l + ')'); else if (l === 'View') viewN++; });
            M.sections.forEach(function (sec) { sec.items.forEach(function (f) { if (R.hid[f.s] && allowed(R, f) && f.k !== 'menu') flags++; }); });
            var abil = Object.keys(R.capSet).filter(function (c) { return M.singles[c] && c !== 'read'; }).map(capLabel);

            h += '<div class="ivy-card"><div class="ivy-card-b" style="padding:10px 14px;">';
            h += '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;"><h2 style="margin:0;font-size:17px;">' + esc(R.name) + '</h2><span class="ivy-muted">' + R.people + ' people' + (R.given.length ? ' · given by ' + esc(R.given.join(', ')) : '') + '</span>' +
                '<span id="ivy-ac2-flash">Saved</span><span style="display:flex;gap:6px;"><button type="button" class="button button-small" data-act="rename">Rename</button><button type="button" class="button button-small" data-act="duplicate">Duplicate</button>' +
                (R.locked ? '' : '<button type="button" class="button button-small" data-act="delete" style="color:#b32d2e;">Delete</button>') + '</span></div>';
            h += '<div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:8px;"><span class="ivy-pill"><strong>' + menuCount(R) + '</strong> menu items</span><span class="ivy-pill"><strong>' + editRows.length + '</strong> content types they can change</span><span class="ivy-pill"><strong>' + viewN + '</strong> view-only</span>' +
                (flags ? '<span class="ivy-pill warn"><strong>' + flags + '</strong> hidden but still allowed</span>' : '') +
                (R.capSet.manage_options ? '<span class="ivy-pill danger" title="manage_options — every Settings page, Office home, Meeting Rooms and Access Control. Turn it off under General abilities › Site admin powers unless intended.">Site admin power</span>' : '') +
                '<button type="button" class="ivy-chev" data-toggle="sum">' + (openCards.sum ? 'Hide details' : 'Show everything this role can do') + '</button></div>';
            if (openCards.sum) h += '<div style="font-size:12px;line-height:1.6;border-top:1px solid #f0f0f1;margin-top:8px;padding-top:6px;"><strong>Can change:</strong> ' + (editRows.length ? esc(editRows.join(' · ')) : 'nothing — view only') + '<br><strong>Abilities:</strong> ' + (abil.length ? esc(abil.join(' · ')) : 'none beyond signing in') + '</div>';
            h += '</div></div>';

            h += '<div class="ivy-legend"><span><strong>View</strong> see it</span><span><strong>Write</strong> create &amp; publish their own</span><span><strong>Edit</strong> edit everyone’s, see private</span><span><strong>Full</strong> also delete everyone’s</span><span><strong>Custom</strong> a mix — open Details</span></div>';

            function chev(k) { return '<button type="button" class="ivy-chev" data-toggle="' + esc(k) + '">' + (openCards[k] ? 'Collapse ▴' : 'Expand ▾') + '</button>'; }
            h += '<div class="ivy-sec-grid">';
            M.sections.forEach(function (sec, si) {
                var allHidden = sec.items.every(function (f) { return R.hid[f.s]; }) && R.hid[sec.s];
                var shown = sec.items.filter(function (f) { return !R.hid[f.s] && allowed(R, f); }).length;
                var nflag = sec.items.filter(function (f) { return R.hid[f.s] && allowed(R, f) && f.k !== 'menu'; }).length;
                var hasRows = sec.items.some(function (f) { return f.k === 'row'; });
                var k = 's' + si, isOpen = openCards[k] || (prompt && prompt.split(':')[0] === String(si)) || (open && open.split(':')[0] === String(si));
                h += '<div class="ivy-card"><div class="ivy-card-h"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" data-sec="' + si + '"' + (allHidden ? '' : ' checked') + '> ' + esc(sec.t) + '</label><span class="ivy-muted" style="font-weight:400;font-size:12px;">' + shown + ' of ' + sec.items.length + ' shown</span>' +
                    (nflag ? '<span class="ivy-flag" style="cursor:default;">' + nflag + ' hidden · allowed</span>' : '') +
                    (hasRows ? '<label class="ivy-muted" style="font-weight:400;font-size:12px;">All <select data-bulk="' + si + '" aria-label="Set all content in ' + esc(sec.t) + ' to"><option value="">—</option><option>None</option><option>View</option><option>Write</option><option>Edit</option><option>Full</option></select></label>' : '') +
                    '<button type="button" class="ivy-chev" data-toggle="' + k + '">' + (isOpen ? 'Collapse ▴' : 'Expand ▾') + '</button></div>';
                if (isOpen) sec.items.forEach(function (f, fi) { h += featRow(R, f, si + ':' + fi); });
                h += '</div>';
            });

            var other = M.rows.filter(function (r) { return !primaryRow[r.id]; });
            if (other.length) {
                h += '<div class="ivy-card"><div class="ivy-card-h">Content without its own menu' + chev('other') + '</div>';
                if (openCards.other) {
                    other.forEach(function (r) {
                        var l = levelOf(R, r), key = 'o:' + r.id;
                        h += '<div class="ivy-feat"><span>' + esc(r.label) + ' <span class="ivy-muted">' + esc(r.group) + '</span></span><div><select data-level="' + esc(r.id) + '" aria-label="Access level for ' + esc(r.label) + '">' + opts(l) + '</select> <button type="button" class="button-link" data-open="' + esc(key) + '" style="font-size:12px;">' + (open === key ? 'Hide' : 'Details') + '</button></div></div>' + (open === key ? details(R, r) : '');
                    });
                }
                h += '</div>';
            }

            var groups = {};
            Object.keys(M.singles).forEach(function (c) { if (inlineCaps[c]) return; var g = M.singles[c].group; (groups[g] = groups[g] || []).push(c); });
            var gnames = Object.keys(groups).sort(function (a, b) { return a === 'Site admin powers' ? 1 : b === 'Site admin powers' ? -1 : a.localeCompare(b); });
            h += '<div class="ivy-card"><div class="ivy-card-h">General abilities' + chev('gen') + '</div>';
            if (openCards.gen) {
                h += '<div class="ivy-abil">';
                gnames.forEach(function (g) {
                    h += '<div><div class="ivy-muted" style="font-weight:600;text-transform:uppercase;letter-spacing:.04em;font-size:11px;">' + esc(g) + '</div>';
                    groups[g].forEach(function (c) { var d = M.singles[c].danger; h += '<label title="' + esc(c) + '"><input type="checkbox" data-cap="' + esc(c) + '"' + (R.capSet[c] ? ' checked' : '') + '> <span class="' + (d ? 'danger' : '') + '">' + esc(capLabel(c)) + '</span></label>'; });
                    h += '</div>';
                });
                h += '</div>';
            }
            h += '</div></div>';
            return h;
        }

        // ---- user view ----
        function drawUser() {
            var U = M.users.filter(function (u) { return u.id === userId; })[0]; if (!U) return '';
            var isAdmin = U.roles.indexOf('administrator') >= 0;
            var mine = U.roles.filter(function (r) { return roles[r]; });
            var h = '<div class="ivy-card"><div class="ivy-card-b"><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;"><h2 style="margin:0;font-size:18px;">' + esc(U.name) + '</h2>';
            h += '<span class="ivy-muted">Departments:</span>' + (U.depts.length ? U.depts.map(function (d) { return '<span class="ivy-chip dept">' + esc(d) + '</span>'; }).join('') : '<span class="ivy-muted">none</span>');
            h += '<span class="ivy-muted">Roles:</span>' + U.roles.map(function (r) { return '<span class="ivy-chip">' + esc(r === 'administrator' ? 'WPAdmin' : (roles[r] ? roles[r].name : r)) + '</span>'; }).join('') + '</div>';
            if (isAdmin) h += '<p>WPAdmin — sees and can do everything.</p>';
            h += '</div>';
            if (!isAdmin) {
                h += '<table class="ivy-t"><thead><tr><th>Page</th><th>Sees the menu</th><th>Access</th><th>Comes from</th></tr></thead><tbody>';
                M.sections.forEach(function (sec) {
                    sec.items.forEach(function (f) {
                        var vis = mine.some(function (r) { return !roles[r].hid[f.s]; });
                        var from = mine.filter(function (r) { return f.k !== 'menu' && allowed(roles[r], f); });
                        var ok = f.k === 'menu' || from.length > 0;
                        if (!ok || (f.k === 'menu' && !vis)) return; // open-to-all pages only matter when shown
                        var acc = 'Yes';
                        if (f.r) { var best = 'None'; mine.forEach(function (r) { var l = levelOf(roles[r], rowById[f.r]); if (ORDER[l] > ORDER[best]) best = l; }); acc = best; }
                        h += '<tr><td>' + esc(sec.t + ' › ' + f.t) + '</td><td>' + (vis ? 'Yes' : '<span class="ivy-dim">Hidden</span>') + '</td><td>' + acc + '</td><td class="ivy-muted">' + (f.k === 'menu' ? 'Everyone signed in' : esc(from.map(function (r) { return roles[r].name; }).join(', '))) + '</td></tr>';
                    });
                });
                M.rows.filter(function (r) { return !primaryRow[r.id]; }).forEach(function (r) {
                    var best = 'None', from = [];
                    mine.forEach(function (k) { var l = levelOf(roles[k], r); if (l !== 'None') from.push(roles[k].name); if (ORDER[l] > ORDER[best]) best = l; });
                    if (best !== 'None') h += '<tr><td>' + esc(r.label) + ' <span class="ivy-muted">(no menu)</span></td><td>—</td><td>' + best + '</td><td class="ivy-muted">' + esc(from.join(', ')) + '</td></tr>';
                });
                h += '</tbody></table>';
            }
            return h + '</div>';
        }

        // ---- create / rename / delete (page reloads) ----
        function roleForm(fields) {
            var f = document.getElementById('ivy-ac2-roleform');
            Object.keys(fields).forEach(function (k) { f.elements[k].value = fields[k]; });
            flush(); setTimeout(function () { f.submit(); }, 450);
        }
        function drawCreate() {
            var o = '<option value="">Nothing (blank role)</option>' + Object.keys(roles).map(function (k) { return '<option value="' + esc(k) + '">Copy of ' + esc(roles[k].name) + '</option>'; }).join('');
            return '<div class="ivy-card" style="border:2px solid #2271b1;"><div class="ivy-card-b"><h2 style="margin:0 0 10px;font-size:16px;">New role</h2>' +
                '<p><label>Name<br><input type="text" id="ivy-ac2-newname" class="regular-text" placeholder="e.g. Calendar Editor"></label></p>' +
                '<p><label>Start from<br><select id="ivy-ac2-newfrom">' + o + '</select></label></p>' +
                '<p class="ivy-muted">After creating it, set what it can do, then give it to people (their user profile) or to a department (Departments tab).</p>' +
                '<p><button type="button" class="button button-primary" data-act="create">Create role</button> <button type="button" class="button" data-act="cancel">Cancel</button></p></div></div>';
        }

        // ---- draw + events ----
        var main = document.getElementById('ivy-ac2-main');
        function draw() {
            drawRail();
            main.innerHTML = view === 'user' ? drawUser() : view === 'create' ? drawCreate() : drawRole();
        }
        main.addEventListener('change', function (e) {
            var t = e.target, R = roles[cur];
            if (t.dataset.level) { setLevel(R, rowById[t.dataset.level], t.value); saveCaps(cur); draw(); return; }
            if (t.dataset.bulk) { var v = t.value; if (!v) return; M.sections[+t.dataset.bulk].items.forEach(function (f) { if (f.k === 'row') setLevel(R, rowById[f.r], v); }); saveCaps(cur); draw(); return; }
            if (t.dataset.cap) { if (t.checked) R.capSet[t.dataset.cap] = 1; else delete R.capSet[t.dataset.cap]; saveCaps(cur); draw(); return; }
            if (t.dataset.cell) { t.dataset.cell.split(' ').forEach(function (c) { if (t.checked) R.capSet[c] = 1; else delete R.capSet[c]; }); saveCaps(cur); draw(); return; }
            if (t.dataset.menu) {
                var slug = t.dataset.menu, key = null, f = null;
                M.sections.forEach(function (sec, si) { sec.items.forEach(function (it, fi) { if (it.s === slug && key === null) { key = si + ':' + fi; f = it; } }); });
                if (t.checked) delete R.hid[slug]; else R.hid[slug] = 1;
                prompt = (!t.checked && f && allowed(R, f) && (f.k === 'row' || f.k === 'cap' || f.k === 'uses')) ? key : '';
                saveMenu(cur); draw(); return;
            }
            if (t.dataset.sec !== undefined) {
                var sec = M.sections[+t.dataset.sec];
                [sec.s].concat(sec.items.map(function (x) { return x.s; })).forEach(function (s) { if (t.checked) delete R.hid[s]; else R.hid[s] = 1; });
                prompt = ''; saveMenu(cur); draw(); return;
            }
        });
        main.addEventListener('click', function (e) {
            var t = e.target.closest('button'); if (!t) return;
            var R = roles[cur];
            if (t.dataset.toggle) { openCards[t.dataset.toggle] = !openCards[t.dataset.toggle]; draw(); return; }
            if (t.dataset.open) { open = open === t.dataset.open ? '' : t.dataset.open; draw(); return; }
            if (t.dataset.flag) { prompt = t.dataset.flag; draw(); return; }
            if (t.dataset.keep) { prompt = ''; draw(); return; }
            if (t.dataset.remove) {
                var p = t.dataset.remove.split(':'), f = M.sections[+p[0]].items[+p[1]];
                if (f.k === 'cap') delete R.capSet[f.c]; else setLevel(R, rowById[f.r], 'None');
                prompt = ''; saveCaps(cur); draw(); return;
            }
            var act = t.dataset.act;
            if (act === 'create') { var n = document.getElementById('ivy-ac2-newname').value.trim(); if (!n) return; roleForm({ do: 'create', name: n, from: document.getElementById('ivy-ac2-newfrom').value, role: '' }); }
            if (act === 'cancel') { view = 'role'; draw(); }
            if (act === 'duplicate') roleForm({ do: 'create', name: R.name + ' (copy)', from: cur, role: '' });
            if (act === 'rename') { var nn = window.prompt('New name for ' + R.name + ' (people keep the role):', R.name); if (nn && nn.trim()) roleForm({ do: 'rename', role: cur, name: nn.trim(), from: '' }); }
            if (act === 'delete') { if (window.confirm('Delete the ' + R.name + ' role? ' + R.people + ' people lose what it gives them; their other roles and departments stay.')) roleForm({ do: 'delete', role: cur, name: '', from: '' }); }
        });
        document.getElementById('ivy-ac2-add').onclick = function () { view = 'create'; draw(); };
        document.getElementById('ivy-ac2-user').onchange = function () { flush(); userId = +this.value; view = userId ? 'user' : 'role'; draw(); };
        draw();
    })();
    </script>
    <?php
}

// =============================================================================
// Create / rename / delete roles
// =============================================================================

add_action( 'admin_post_ivy_ac2_role', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission denied.' );
    check_admin_referer( 'ivy_ac2_role' );
    $do   = sanitize_key( $_POST['do'] ?? '' );
    $role = sanitize_key( $_POST['role'] ?? '' );
    $name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
    $msg  = '';
    $go   = $role;

    if ( $do === 'create' && $name !== '' ) {
        $slug = sanitize_key( str_replace( [ ' ', '-' ], '_', strtolower( $name ) ) );
        $slug = $slug ?: 'role';
        $base = $slug; $i = 2;
        while ( get_role( $slug ) || ( function_exists( 'ivy_departments' ) && isset( ivy_departments()[ $slug ] ) ) ) $slug = $base . '_' . $i++;
        $from = sanitize_key( $_POST['from'] ?? '' );
        $caps = [ 'read' => true ];
        $from_role = $from && $from !== 'administrator' ? get_role( $from ) : null;
        if ( $from_role ) $caps = array_filter( $from_role->capabilities );
        add_role( $slug, $name, $caps );
        $rules = get_option( 'ivy_menu_access_rules', [] );
        if ( $from_role && isset( $rules[ $from ] ) ) $rules[ $slug ] = $rules[ $from ];
        update_option( 'ivy_menu_access_rules', $rules );
        $msg = 'Role "' . $name . '" created.';
        $go  = $slug;
    } elseif ( $do === 'rename' && $role && $role !== 'administrator' && $name !== '' ) {
        global $wpdb;
        $key   = $wpdb->prefix . 'user_roles';
        $all   = get_option( $key );
        if ( isset( $all[ $role ] ) ) { $all[ $role ]['name'] = $name; update_option( $key, $all ); }
        $msg = 'Renamed to "' . $name . '".';
    } elseif ( $do === 'delete' && $role && $role !== 'administrator' && ! in_array( $role, ivy_ac_protected_roles(), true ) && get_role( $role ) ) {
        foreach ( get_users( [ 'role' => $role, 'fields' => 'all' ] ) as $u ) {
            $u->remove_role( $role );
            if ( ! $u->roles ) $u->add_role( 'team_member' );
        }
        remove_role( $role );
        $rules = get_option( 'ivy_menu_access_rules', [] );
        unset( $rules[ $role ] );
        update_option( 'ivy_menu_access_rules', $rules );
        if ( function_exists( 'ivy_departments' ) && ivy_departments() ) {
            $depts = ivy_departments();
            foreach ( $depts as &$d ) $d['roles'] = array_values( array_diff( $d['roles'], [ $role ] ) );
            unset( $d );
            ivy_dept_save_all( $depts );
        }
        $msg = 'Role deleted.';
        $go  = 'manager';
    }
    wp_safe_redirect( add_query_arg( [ 'tab' => 'roles', 'role2' => $go, 'ivy_role_msg' => rawurlencode( $msg ?: 'Nothing changed.' ) ], admin_url( 'users.php?page=ivy-access-control' ) ) );
    exit;
} );
