<?php
/**
 * CX Hero — admin: menus, settings (tenets, email, board URL), list columns, edit meta box.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ---------------------------------------------------------------------------
// Menus — nest under IvyWeb's Employee Engagement menu when it exists,
// otherwise add a standalone "CX Hero" top-level menu.
// ---------------------------------------------------------------------------
add_action( 'admin_menu', 'cxh_admin_menu', 20 );
function cxh_admin_menu() {
    global $admin_page_hooks;
    $cap  = cxh_admin_cap();
    $list = 'edit.php?post_type=cx_hero';

    if ( isset( $admin_page_hooks['ivy-engagement-hub'] ) ) {
        add_submenu_page( 'ivy-engagement-hub', 'Customer Experience Heroes', 'CX Heroes', $cap, $list );
        add_submenu_page( 'ivy-engagement-hub', 'CX Hero Settings', 'CX Hero Settings', $cap, 'cxh-settings', 'cxh_render_settings_page' );
    } else {
        add_menu_page( 'Customer Experience Heroes', 'CX Hero', $cap, $list, '', 'dashicons-superhero', 28 );
        add_submenu_page( $list, 'Customer Experience Heroes', 'All Heroes', $cap, $list );
        add_submenu_page( $list, 'CX Hero Settings', 'Settings', $cap, 'cxh-settings', 'cxh_render_settings_page' );
    }
}

// ---------------------------------------------------------------------------
// Emoji picker for the tenet Reactions column — settings page only.
// ---------------------------------------------------------------------------
define( 'CXH_MAX_EMOJIS', 5 );

add_action( 'admin_enqueue_scripts', function () {
    if ( ( $_GET['page'] ?? '' ) !== 'cxh-settings' ) return;
    wp_enqueue_style( 'cxh-admin', CXH_URL . 'assets/cxh-admin.css', [], CXH_VERSION );
    wp_enqueue_script( 'cxh-emoji-data', CXH_URL . 'assets/emoji-data.js', [], CXH_VERSION, true );
    wp_enqueue_script( 'cxh-admin', CXH_URL . 'assets/cxh-admin.js', [ 'cxh-emoji-data' ], CXH_VERSION, true );
} );

/** Reactions cell: chips + "Add" button, backed by a hidden space-separated input. */
function cxh_emoji_field( $name, array $emojis ) {
    $value = implode( ' ', $emojis );
    return '<div class="cxh-emoji-field" data-max="' . (int) CXH_MAX_EMOJIS . '">'
        . '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">'
        . '<div class="cxh-emoji-chips"></div>'
        . '<button type="button" class="button cxh-emoji-add" aria-haspopup="dialog">+ Add</button>'
        . '<noscript><input type="text" class="widefat" style="font-size:18px" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"></noscript>'
        . '</div>';
}

// ---------------------------------------------------------------------------
// Settings page
// ---------------------------------------------------------------------------
function cxh_tenet_hero_counts() {
    $counts = [];
    $ids = get_posts( [ 'post_type' => 'cx_hero', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ] );
    foreach ( $ids as $id ) {
        $t = (string) get_post_meta( $id, '_cxh_tenet_id', true );
        $counts[ $t ] = ( $counts[ $t ] ?? 0 ) + 1;
    }
    return $counts;
}

function cxh_render_settings_page() {
    if ( ! current_user_can( cxh_admin_cap() ) ) wp_die( 'Access denied.' );
    $tenets = cxh_get_tenets();
    $counts = cxh_tenet_hero_counts();
    $msg    = sanitize_key( $_GET['cxh_msg'] ?? '' );
    ?>
    <div class="wrap">
        <h1>Customer Experience Hero — Settings</h1>

        <?php if ( $msg === 'saved' ) : ?><div class="notice notice-success is-dismissible"><p>Settings saved.</p></div><?php endif; ?>
        <?php if ( $msg === 'reset' ) : ?><div class="notice notice-success is-dismissible"><p>Rotation reset — every hero will be shown again, oldest first.</p></div><?php endif; ?>
        <?php if ( $msg === 'launched' ) : ?><div class="notice notice-success is-dismissible"><p><strong>CX Hero is live!</strong> Everyone now sees the daily hero card on the homepage.</p></div><?php endif; ?>
        <?php if ( $msg === 'unlaunched' ) : ?><div class="notice notice-success is-dismissible"><p>CX Hero is back to “Coming soon”.</p></div><?php endif; ?>
        <?php if ( $msg === 'launch_saved' ) : ?><div class="notice notice-success is-dismissible"><p>Coming-soon settings saved.</p></div><?php endif; ?>

        <?php cxh_render_launch_box(); ?>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="cxh_save_settings">
            <?php wp_nonce_field( 'cxh_save_settings' ); ?>

            <h2>Tenets</h2>
            <p class="description">
                Turn a tenet on when the committee is ready to roll it out. Active tenets show in the nomination form; tenets stack, so earlier ones stay available.
                Reactions are the emojis people can react with on heroes for that tenet — click <strong>+ Add</strong> to pick up to <?php echo (int) CXH_MAX_EMOJIS; ?>, click one to remove it.
            </p>
            <table class="widefat striped" style="max-width:1100px">
                <thead><tr>
                    <th style="width:70px">Active</th>
                    <th style="width:22%">Title</th>
                    <th>Tagline</th>
                    <th style="width:24%">Reactions</th>
                    <th style="width:80px">Heroes</th>
                    <th style="width:70px">Remove</th>
                </tr></thead>
                <tbody>
                <?php foreach ( $tenets as $i => $t ) :
                    $n = (int) ( $counts[ $t['id'] ] ?? 0 ); ?>
                    <tr>
                        <td>
                            <input type="hidden" name="tenets[<?php echo $i; ?>][id]" value="<?php echo esc_attr( $t['id'] ); ?>">
                            <input type="checkbox" name="tenets[<?php echo $i; ?>][active]" value="1" <?php checked( ! empty( $t['active'] ) ); ?>>
                        </td>
                        <td><input type="text" class="widefat" name="tenets[<?php echo $i; ?>][title]" value="<?php echo esc_attr( $t['title'] ); ?>" required></td>
                        <td><textarea class="widefat" rows="2" name="tenets[<?php echo $i; ?>][tagline]"><?php echo esc_textarea( $t['tagline'] ); ?></textarea></td>
                        <td><?php echo cxh_emoji_field( "tenets[$i][emojis]", (array) $t['emojis'] ); // phpcs:ignore — escaped inside ?></td>
                        <td><?php echo $n; ?></td>
                        <td>
                            <?php if ( $n ) : ?>
                                <span class="description" title="Has heroes — turn it off instead">—</span>
                            <?php else : ?>
                                <input type="checkbox" name="tenets[<?php echo $i; ?>][remove]" value="1">
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; $new = count( $tenets ); ?>
                    <tr>
                        <td><input type="checkbox" name="tenets[<?php echo $new; ?>][active]" value="1"></td>
                        <td><input type="text" class="widefat" name="tenets[<?php echo $new; ?>][title]" placeholder="Add a new tenet…"></td>
                        <td><textarea class="widefat" rows="2" name="tenets[<?php echo $new; ?>][tagline]" placeholder="Tagline"></textarea></td>
                        <td><?php echo cxh_emoji_field( "tenets[$new][emojis]", [] ); // phpcs:ignore — escaped inside ?></td>
                        <td></td><td></td>
                    </tr>
                </tbody>
            </table>
            <p class="description">Changing a tenet's reactions later re-maps existing reactions by position (1st emoji stays 1st, etc.).</p>

            <h2 style="margin-top:28px">Hero Board</h2>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="cxh_board_url">Board page URL</label></th>
                    <td>
                        <input type="url" id="cxh_board_url" class="regular-text" name="cxh_board_url" value="<?php echo esc_attr( cxh_board_url() ); ?>">
                        <p class="description">The page that has the <code>[ivy_cx_hero_board]</code> shortcode. Used by the "View Board" button.</p>
                    </td>
                </tr>
            </table>

            <h2>Submission Emails</h2>
            <table class="form-table">
                <tr>
                    <th scope="row">Email on each nomination</th>
                    <td><label><input type="checkbox" name="cxh_email_enabled" value="1" <?php checked( get_option( 'cxh_email_enabled' ), '1' ); ?>> Send an email every time a hero is nominated</label></td>
                </tr>
                <tr>
                    <th scope="row"><label for="cxh_email_to">Send to</label></th>
                    <td>
                        <input type="text" id="cxh_email_to" class="regular-text" name="cxh_email_to" value="<?php echo esc_attr( get_option( 'cxh_email_to', '' ) ); ?>">
                        <p class="description">Comma-separate multiple addresses.</p>
                    </td>
                </tr>
            </table>

            <?php submit_button( 'Save Settings' ); ?>
        </form>

        <hr>
        <h2>Daily Rotation</h2>
        <?php
        $state = get_option( 'cxh_daily' );
        if ( is_array( $state ) && get_post( (int) $state['post_id'] ) ) {
            $d = cxh_hero_data( (int) $state['post_id'] );
            echo '<p>Last shown (' . esc_html( $state['date'] ) . '): <strong>' . esc_html( $d['recipient_name'] ) . '</strong> from ' . esc_html( $d['from_name'] ) . '</p>';
        }
        ?>
        <p class="description">One hero per weekday. Heroes that haven't been shown go first (oldest first); after that it cycles through the ones shown longest ago. Weekends don't advance it.</p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="cxh_reset_rotation">
            <?php wp_nonce_field( 'cxh_reset_rotation' ); ?>
            <input type="submit" class="button button-link-delete" value="Reset Rotation" onclick="return confirm('Start the rotation over from the oldest hero?');">
        </form>

        <hr>
        <h2>Shortcodes</h2>
        <p><code>[ivy_cx_hero]</code> — daily hero card (add it in the Dashboard Builder as a custom widget).<br>
           <code>[ivy_cx_hero_board]</code> — Hero Board page.</p>
    </div>
    <?php
}

add_action( 'admin_post_cxh_save_settings', 'cxh_save_settings' );
function cxh_save_settings() {
    if ( ! current_user_can( cxh_admin_cap() ) ) wp_die( 'Access denied.' );
    check_admin_referer( 'cxh_save_settings' );

    $existing = [];
    foreach ( cxh_get_tenets() as $t ) $existing[ $t['id'] ] = $t;
    $counts = cxh_tenet_hero_counts();

    $out  = [];
    $seen = [];
    foreach ( (array) ( $_POST['tenets'] ?? [] ) as $row ) {
        $row   = wp_unslash( $row );
        $title = sanitize_text_field( $row['title'] ?? '' );
        $id    = sanitize_title( $row['id'] ?? '' );

        if ( $title === '' ) {
            // Blank title on an existing tenet = keep it unchanged (don't silently drop heroes' tenet).
            if ( $id && isset( $existing[ $id ] ) ) { $out[] = $existing[ $id ]; $seen[ $id ] = true; }
            continue;
        }
        if ( ! empty( $row['remove'] ) && empty( $counts[ $id ] ) ) continue;

        if ( ! $id || ! isset( $existing[ $id ] ) ) {
            $base = sanitize_title( $title ) ?: 'tenet';
            $id   = $base;
            $n    = 2;
            while ( isset( $existing[ $id ] ) || isset( $seen[ $id ] ) ) $id = $base . '-' . $n++;
        }

        $emojis = array_values( array_filter( preg_split( '/\s+/u', trim( (string) ( $row['emojis'] ?? '' ) ) ) ) );
        $emojis = array_slice( array_values( array_unique( array_map( 'sanitize_text_field', $emojis ) ) ), 0, CXH_MAX_EMOJIS );
        if ( ! $emojis ) $emojis = [ '🦸', '⭐', '🏆' ];

        $out[] = [
            'id'      => $id,
            'title'   => $title,
            'tagline' => sanitize_textarea_field( $row['tagline'] ?? '' ),
            'emojis'  => $emojis,
            'active'  => empty( $row['active'] ) ? 0 : 1,
        ];
        $seen[ $id ] = true;
    }
    cxh_save_tenets( $out );

    $url = esc_url_raw( wp_unslash( $_POST['cxh_board_url'] ?? '' ) );
    update_option( 'cxh_board_url', $url ?: home_url( '/hero-board/' ) );
    update_option( 'cxh_email_enabled', empty( $_POST['cxh_email_enabled'] ) ? '0' : '1' );
    $emails = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', wp_unslash( $_POST['cxh_email_to'] ?? '' ) ) ) ) );
    update_option( 'cxh_email_to', implode( ', ', $emails ) );

    wp_safe_redirect( add_query_arg( 'cxh_msg', 'saved', wp_get_referer() ?: admin_url( 'admin.php?page=cxh-settings' ) ) );
    exit;
}

// ---------------------------------------------------------------------------
// Launch box — top of the settings page.
// ---------------------------------------------------------------------------
function cxh_render_launch_box() {
    $live    = cxh_is_launched();
    $at      = (int) get_option( 'cxh_launch_at', 0 );
    $at_val  = $at ? wp_date( 'Y-m-d\TH:i', $at ) : '';
    $preview = add_query_arg( 'cxh_preview', '1', home_url( '/' ) );
    $border  = $live ? '#00a32a' : '#dba617';
    ?>
    <div style="max-width:1100px;background:#fff;border:1px solid #c3c4c7;border-left:4px solid <?php echo esc_attr( $border ); ?>;padding:16px 20px;margin:16px 0 24px">
        <h2 style="margin-top:0">Launch status:
            <?php if ( $live ) : ?>
                <span style="color:#00a32a">● Live</span>
            <?php else : ?>
                <span style="color:#996800">● Coming soon</span>
            <?php endif; ?>
        </h2>

        <?php if ( $live ) : ?>
            <p>Everyone sees the daily hero card on the homepage.</p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="cxh_launch">
                <input type="hidden" name="cxh_do" value="unlaunch">
                <?php wp_nonce_field( 'cxh_launch' ); ?>
                <input type="submit" class="button" value="Switch back to Coming soon" onclick="return confirm('Hide CX Hero again and show the Coming soon box?');">
            </form>
        <?php else : ?>
            <p>The homepage card shows a “Coming soon” box. The Hero Board stays open, so people can already nominate heroes.
               <a href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener">Preview the real card</a> (only admins can see the preview).</p>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:12px 0 18px">
                <input type="hidden" name="action" value="cxh_launch">
                <input type="hidden" name="cxh_do" value="launch">
                <?php wp_nonce_field( 'cxh_launch' ); ?>
                <input type="submit" class="button button-primary button-hero" value="🚀 Launch CX Hero now" onclick="return confirm('Launch CX Hero for everyone now?');">
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="cxh_launch">
                <input type="hidden" name="cxh_do" value="save">
                <?php wp_nonce_field( 'cxh_launch' ); ?>
                <table class="form-table" style="margin-top:0">
                    <tr>
                        <th scope="row"><label for="cxh_launch_at">Or launch automatically at</label></th>
                        <td>
                            <input type="datetime-local" id="cxh_launch_at" name="cxh_launch_at" value="<?php echo esc_attr( $at_val ); ?>">
                            <p class="description">Optional. Site time (<?php echo esc_html( wp_timezone_string() ); ?>). It goes live the first time anyone loads a page after this time. Leave blank to launch by hand.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="cxh_soon_message">Coming soon message</label></th>
                        <td>
                            <input type="text" id="cxh_soon_message" class="large-text" name="cxh_soon_message" value="<?php echo esc_attr( get_option( 'cxh_soon_message', '' ) ); ?>" placeholder="<?php echo esc_attr( cxh_coming_soon_message() ); ?>">
                        </td>
                    </tr>
                </table>
                <?php submit_button( 'Save', 'secondary', 'submit', false ); ?>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

add_action( 'admin_post_cxh_launch', 'cxh_launch_action' );
function cxh_launch_action() {
    if ( ! current_user_can( cxh_admin_cap() ) ) wp_die( 'Access denied.' );
    check_admin_referer( 'cxh_launch' );
    $do  = sanitize_key( $_POST['cxh_do'] ?? '' );
    $msg = 'launch_saved';

    if ( $do === 'launch' ) {
        update_option( 'cxh_launched', '1' );
        delete_option( 'cxh_launch_at' );
        $msg = 'launched';
    } elseif ( $do === 'unlaunch' ) {
        update_option( 'cxh_launched', '0' );
        $msg = 'unlaunched';
    } elseif ( $do === 'save' ) {
        $raw = sanitize_text_field( wp_unslash( $_POST['cxh_launch_at'] ?? '' ) );
        $dt  = $raw ? date_create_immutable( $raw, wp_timezone() ) : false;
        if ( $dt ) update_option( 'cxh_launch_at', $dt->getTimestamp() );
        else delete_option( 'cxh_launch_at' );
        update_option( 'cxh_soon_message', sanitize_text_field( wp_unslash( $_POST['cxh_soon_message'] ?? '' ) ) );
    }

    wp_safe_redirect( add_query_arg( 'cxh_msg', $msg, admin_url( 'admin.php?page=cxh-settings' ) ) );
    exit;
}

// Reminder on the WordPress dashboard and plugin screens while it's waiting.
add_action( 'admin_notices', function () {
    if ( ! current_user_can( cxh_admin_cap() ) || cxh_is_launched() ) return;
    if ( ( $_GET['page'] ?? '' ) === 'cxh-settings' ) return;
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || ! in_array( $screen->id, [ 'dashboard', 'edit-cx_hero' ], true ) ) return;
    $at = (int) get_option( 'cxh_launch_at', 0 );
    echo '<div class="notice notice-info"><p><strong>CX Hero is set to “Coming soon”.</strong> '
       . ( $at ? 'It goes live automatically ' . esc_html( wp_date( 'l, M j \a\t g:i a', $at ) ) . '. ' : '' )
       . '<a href="' . esc_url( admin_url( 'admin.php?page=cxh-settings' ) ) . '">Launch it from CX Hero Settings</a></p></div>';
} );

add_action( 'admin_post_cxh_reset_rotation', 'cxh_reset_rotation' );
function cxh_reset_rotation() {
    if ( ! current_user_can( cxh_admin_cap() ) ) wp_die( 'Access denied.' );
    check_admin_referer( 'cxh_reset_rotation' );
    delete_post_meta_by_key( '_cxh_last_shown' );
    delete_option( 'cxh_daily' );
    wp_safe_redirect( add_query_arg( 'cxh_msg', 'reset', wp_get_referer() ?: admin_url( 'admin.php?page=cxh-settings' ) ) );
    exit;
}

// ---------------------------------------------------------------------------
// List table columns
// ---------------------------------------------------------------------------
add_filter( 'manage_cx_hero_posts_columns', function () {
    return [
        'cb'          => '<input type="checkbox" />',
        'title'       => 'Hero',
        'cxh_tenet'   => 'Tenet',
        'cxh_from'    => 'From',
        'cxh_story'   => 'What happened',
        'cxh_shown'   => 'Times Shown',
        'cxh_react'   => 'Reactions',
        'date'        => 'Submitted',
    ];
} );

add_action( 'manage_cx_hero_posts_custom_column', function ( $col, $post_id ) {
    switch ( $col ) {
        case 'cxh_tenet':
            $t = cxh_get_tenet( get_post_meta( $post_id, '_cxh_tenet_id', true ) );
            echo $t ? esc_html( $t['title'] ) : '<em>—</em>';
            break;
        case 'cxh_from':
            echo esc_html( get_post_meta( $post_id, '_cxh_from_name', true ) );
            break;
        case 'cxh_story':
            echo esc_html( wp_trim_words( get_post_meta( $post_id, '_cxh_what_happened', true ), 14 ) );
            break;
        case 'cxh_shown':
            echo (int) get_post_meta( $post_id, '_cxh_display_count', true );
            break;
        case 'cxh_react':
            $t   = cxh_get_tenet( get_post_meta( $post_id, '_cxh_tenet_id', true ) );
            $out = [];
            foreach ( cxh_get_reactions( $post_id ) as $i => $users ) {
                $e = ( $t && isset( $t['emojis'][ $i ] ) ) ? $t['emojis'][ $i ] : '?';
                $out[] = esc_html( $e ) . ' ' . count( $users );
            }
            echo $out ? implode( ' &nbsp; ', $out ) : '—';
            break;
    }
}, 10, 2 );

// ---------------------------------------------------------------------------
// Edit screen — fix typos / reassign tenet. Title is generated from recipient + tenet.
// ---------------------------------------------------------------------------
add_action( 'add_meta_boxes_cx_hero', function () {
    add_meta_box( 'cxh_details', 'Hero Details', 'cxh_render_meta_box', 'cx_hero', 'normal', 'high' );
} );

function cxh_render_meta_box( $post ) {
    wp_nonce_field( 'cxh_meta', 'cxh_meta_nonce' );
    $d         = cxh_hero_data( $post->ID );
    $employees = cxh_employee_list();
    $tenet_id  = $d['tenet'] ? $d['tenet']['id'] : '';
    $from      = $d['from_name'] ?: wp_get_current_user()->display_name;
    ?>
    <table class="form-table">
        <tr><th>To</th><td>
            <select name="cxh_recipient">
                <option value="">— Select —</option>
                <?php foreach ( $employees as $uid => $name ) : ?>
                    <option value="<?php echo (int) $uid; ?>" <?php selected( $d['recipient_id'], $uid ); ?>><?php echo esc_html( $name ); ?></option>
                <?php endforeach; ?>
            </select>
        </td></tr>
        <tr><th>Tenet</th><td>
            <select name="cxh_tenet">
                <?php foreach ( cxh_get_tenets() as $t ) : ?>
                    <option value="<?php echo esc_attr( $t['id'] ); ?>" <?php selected( $tenet_id, $t['id'] ); ?>><?php echo esc_html( $t['title'] . ( empty( $t['active'] ) ? ' (inactive)' : '' ) ); ?></option>
                <?php endforeach; ?>
            </select>
        </td></tr>
        <tr><th>From</th><td><input type="text" class="regular-text" name="cxh_from" value="<?php echo esc_attr( $from ); ?>"></td></tr>
        <tr><th>What happened</th><td><textarea class="large-text" rows="3" name="cxh_what_happened"><?php echo esc_textarea( $d['what_happened'] ); ?></textarea></td></tr>
        <tr><th>What did they do</th><td><textarea class="large-text" rows="3" name="cxh_what_did"><?php echo esc_textarea( $d['what_did'] ); ?></textarea></td></tr>
        <tr><th>Why was this heroic</th><td><textarea class="large-text" rows="3" name="cxh_why_heroic"><?php echo esc_textarea( $d['why_heroic'] ); ?></textarea></td></tr>
        <tr><th>Times shown</th><td><?php echo (int) get_post_meta( $post->ID, '_cxh_display_count', true ); ?></td></tr>
    </table>
    <?php
}

function cxh_meta_post_ok() {
    return isset( $_POST['cxh_meta_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cxh_meta_nonce'] ) ), 'cxh_meta' );
}

// Build the title before insert so we don't need a second save.
add_filter( 'wp_insert_post_data', function ( $data ) {
    if ( $data['post_type'] !== 'cx_hero' || ! cxh_meta_post_ok() ) return $data;
    $uid   = absint( $_POST['cxh_recipient'] ?? 0 );
    $u     = $uid ? get_userdata( $uid ) : false;
    $tenet = cxh_get_tenet( sanitize_title( wp_unslash( $_POST['cxh_tenet'] ?? '' ) ) );
    if ( $u ) $data['post_title'] = $u->display_name . ' — ' . ( $tenet ? $tenet['title'] : '' );
    return $data;
} );

add_action( 'save_post_cx_hero', function ( $post_id ) {
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
    if ( ! cxh_meta_post_ok() || ! current_user_can( cxh_admin_cap() ) ) return;

    $uid = absint( $_POST['cxh_recipient'] ?? 0 );
    if ( $uid && ( $u = get_userdata( $uid ) ) ) {
        update_post_meta( $post_id, '_cxh_recipient_id', $uid );
        update_post_meta( $post_id, '_cxh_recipient_name', $u->display_name );
    }
    $tenet = cxh_get_tenet( sanitize_title( wp_unslash( $_POST['cxh_tenet'] ?? '' ) ) );
    if ( $tenet ) update_post_meta( $post_id, '_cxh_tenet_id', $tenet['id'] );

    update_post_meta( $post_id, '_cxh_from_name', sanitize_text_field( wp_unslash( $_POST['cxh_from'] ?? '' ) ) );
    foreach ( [ 'what_happened', 'what_did', 'why_heroic' ] as $f ) {
        update_post_meta( $post_id, '_cxh_' . $f, sanitize_textarea_field( wp_unslash( $_POST[ 'cxh_' . $f ] ?? '' ) ) );
    }
} );