<?php
/**
 * IvyWeb Settings → User Calendars
 *
 * Read-only admin view of what people have set up in [ivy_calendar].
 * All of this lives in each user's user_meta (nothing is a post), so
 * there was previously no way to see it from wp-admin:
 *
 *   ivy_cal_my_events            events on the user's own "My Calendar"
 *   ivy_cal_user_calendars       calendars they created (max 4: id/name/color)
 *   ivy_cal_events_{cal_id}      events inside each of those calendars
 *   ivy_cal_personal_feeds       iCal subscriptions (url/name)
 *
 * Event counts treat a recurring series as one event (occurrences are
 * stored individually, sharing a master_id).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function() {
    add_submenu_page(
        'ivyweb-settings',
        'User Calendars',
        'User Calendars',
        'ivy_admin_access',
        'ivy-user-calendars',
        'ivy_render_user_calendars_page'
    );
}, 20 );

/** Count events, collapsing recurring occurrences into one per series. */
function ivy_ucal_admin_count_events( $events ) {
    if ( ! is_array( $events ) ) return 0;
    $seen = array();
    foreach ( $events as $ev ) {
        if ( ! is_array( $ev ) ) continue;
        $key = ! empty( $ev['master_id'] ) ? $ev['master_id'] : ( $ev['id'] ?? '' );
        if ( $key === '' ) $key = md5( serialize( $ev ) );
        $seen[ $key ] = true;
    }
    return count( $seen );
}

function ivy_render_user_calendars_page() {
    if ( ! current_user_can( 'ivy_admin_access' ) ) {
        wp_die( 'You do not have permission to view this page.' );
    }

    global $wpdb;

    // Users with any calendar data worth showing.
    $user_ids = $wpdb->get_col(
        "SELECT DISTINCT user_id FROM {$wpdb->usermeta}
         WHERE meta_key IN ( 'ivy_cal_my_events', 'ivy_cal_user_calendars', 'ivy_cal_personal_feeds' )
           AND meta_value NOT IN ( '', 'a:0:{}' )"
    );

    // Same palette as Ivy_Calendar_Renderer::$ucal_colors (private there).
    $dots = array(
        'ucal-rose'   => '#c2185b', 'ucal-orange' => '#ef6c00', 'ucal-yellow' => '#f9a825',
        'ucal-green'  => '#388e3c', 'ucal-teal'   => '#00796b', 'ucal-indigo' => '#3949ab',
        'ucal-purple' => '#7b1fa2', 'ucal-brown'  => '#5d4037',
    );

    $rows = array();
    $tot  = array( 'users' => 0, 'cals' => 0, 'feeds' => 0 );

    foreach ( $user_ids as $uid ) {
        $user = get_userdata( (int) $uid );
        if ( ! $user ) continue;

        $my_count = ivy_ucal_admin_count_events( get_user_meta( $uid, 'ivy_cal_my_events', true ) );

        $cals = array();
        $raw  = get_user_meta( $uid, 'ivy_cal_user_calendars', true );
        foreach ( ( is_array( $raw ) ? $raw : array() ) as $c ) {
            if ( ! is_array( $c ) || empty( $c['id'] ) ) continue;
            $cals[] = array(
                'name'  => $c['name'] ?? '(untitled)',
                'color' => $dots[ $c['color'] ?? '' ] ?? '#00796b',
                'count' => ivy_ucal_admin_count_events( get_user_meta( $uid, 'ivy_cal_events_' . $c['id'], true ) ),
            );
        }

        $feeds = array();
        $rawf  = get_user_meta( $uid, 'ivy_cal_personal_feeds', true );
        foreach ( ( is_array( $rawf ) ? $rawf : array() ) as $i => $f ) {
            $url  = is_array( $f ) ? ( $f['url'] ?? '' ) : (string) $f;
            if ( $url === '' ) continue;
            $name = ( is_array( $f ) && ! empty( $f['name'] ) ) ? $f['name'] : 'My Feed ' . ( $i + 1 );
            $feeds[] = array( 'name' => $name, 'url' => $url );
        }

        if ( ! $my_count && ! $cals && ! $feeds ) continue;

        $tot['users']++;
        $tot['cals']  += count( $cals );
        $tot['feeds'] += count( $feeds );

        $rows[] = array(
            'user'  => $user,
            'my'    => $my_count,
            'cals'  => $cals,
            'feeds' => $feeds,
        );
    }

    usort( $rows, function( $a, $b ) {
        return strcasecmp( $a['user']->display_name, $b['user']->display_name );
    } );
    ?>
    <div class="wrap">
        <h1>User Calendars</h1>
        <p>What people have set up in the calendar. View only.
           <strong><?php echo (int) $tot['users']; ?></strong> users ·
           <strong><?php echo (int) $tot['cals']; ?></strong> created calendars ·
           <strong><?php echo (int) $tot['feeds']; ?></strong> subscribed feeds.
           Recurring events count once.</p>

        <?php if ( empty( $rows ) ) : ?>
            <p><em>Nobody has added calendars, feeds or personal events yet.</em></p>
        <?php else : ?>
        <table class="widefat striped" style="margin-top:12px;">
            <thead>
                <tr>
                    <th style="width:18%;">User</th>
                    <th style="width:12%;">My Calendar</th>
                    <th style="width:25%;">Created Calendars</th>
                    <th>Subscribed Feeds</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ( $rows as $r ) : $u = $r['user']; ?>
                <tr>
                    <td>
                        <strong><?php echo esc_html( $u->display_name ); ?></strong><br>
                        <span style="color:#666;"><?php echo esc_html( $u->user_email ); ?></span>
                    </td>
                    <td><?php echo (int) $r['my']; ?> event<?php echo $r['my'] === 1 ? '' : 's'; ?></td>
                    <td>
                        <?php if ( ! $r['cals'] ) : ?><span style="color:#999;">—</span><?php endif; ?>
                        <?php foreach ( $r['cals'] as $c ) : ?>
                            <div style="margin-bottom:4px;">
                                <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?php echo esc_attr( $c['color'] ); ?>;margin-right:6px;"></span>
                                <?php echo esc_html( $c['name'] ); ?>
                                <span style="color:#666;">— <?php echo (int) $c['count']; ?> event<?php echo $c['count'] === 1 ? '' : 's'; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </td>
                    <td>
                        <?php if ( ! $r['feeds'] ) : ?><span style="color:#999;">—</span><?php endif; ?>
                        <?php foreach ( $r['feeds'] as $f ) : ?>
                            <div style="margin-bottom:6px;">
                                <strong><?php echo esc_html( $f['name'] ); ?></strong><br>
                                <code style="word-break:break-all;font-size:11px;"><?php echo esc_html( $f['url'] ); ?></code>
                            </div>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
    <?php
}