<?php
/**
 * Meeting Room Booking — Admin Hub
 * Top-level menu: Meeting Rooms
 * Tabs: Rooms · Holidays · Bookings · Settings
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// ── Admin menu ───────────────────────────────────────────────────────────────
add_action( 'admin_menu', function() {
    // Nested under the "Office" top-level menu.
    add_submenu_page(
        'ivyweb-office',
        'Meeting Rooms',
        'Meeting Rooms',
        'manage_options',
        'ivy-meeting-rooms',
        'mrb_admin_hub'
    );
// Priority 20 — must run AFTER core/settings.php registers the "Office"
// top-level menu (priority 11). add_submenu_page() computes WordPress's
// internal page-hook name based on whether the parent slug is already
// registered at the moment it's called; registering at the default
// priority (10) ran before "Office" existed, silently producing the wrong
// hook name. The visible symptom: the sidebar link renders without
// "admin.php?page=", and visiting the correct URL directly gives WordPress's
// generic "Sorry, you are not allowed to access this page." Both are fixed
// by simply registering after the parent exists.
}, 20 );

// ── Tablet room displays / kiosk — removed 2026-10-09 (not used) ─────────────
// One-time cleanup of the kiosk auto-login options; a no-op once gone.
// The wp_mrb_displays table is left in place (harmless, holds only display names).
add_action( 'admin_init', function() {
    if ( get_option( 'mrb_kiosk_token', null ) !== null )   delete_option( 'mrb_kiosk_token' );
    if ( get_option( 'mrb_kiosk_user_id', null ) !== null ) delete_option( 'mrb_kiosk_user_id' );
} );

// ── Hub router ───────────────────────────────────────────────────────────────
function mrb_admin_hub() {
    $tab  = sanitize_key( $_GET['tab'] ?? 'rooms' );
    $tabs = [ 'rooms' => 'Rooms', 'holidays' => 'Holidays', 'bookings' => 'Bookings', 'settings' => 'Settings' ];
    ?>
    <div class="wrap">
        <h1>Meeting Rooms</h1>
        <nav class="nav-tab-wrapper" style="margin-bottom:20px;">
            <?php foreach ( $tabs as $slug => $label ):
                $url    = add_query_arg( [ 'page' => 'ivy-meeting-rooms', 'tab' => $slug ], admin_url( 'admin.php' ) );
                $active = ( $tab === $slug ) ? ' nav-tab-active' : '';
            ?>
                <a href="<?php echo esc_url( $url ); ?>" class="nav-tab<?php echo $active; ?>"><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
        <?php
        switch ( $tab ) {
            case 'rooms':    mrb_admin_rooms();    break;
            case 'holidays': mrb_admin_holidays(); break;
            case 'bookings': mrb_admin_bookings(); break;
            case 'settings': mrb_admin_settings(); break;
        }
        ?>
    </div>
    <?php
}

// ── ROOMS tab ─────────────────────────────────────────────────────────────────
function mrb_admin_rooms() {
    global $wpdb;
    $table = $wpdb->prefix . 'mrb_rooms';

    // Handle actions
    if ( isset( $_POST['mrb_rooms_nonce'] ) && wp_verify_nonce( $_POST['mrb_rooms_nonce'], 'mrb_rooms_save' ) ) {
        $action = sanitize_key( $_POST['mrb_action'] ?? '' );

        if ( $action === 'add' ) {
            $wpdb->insert( $table, [
                'name'        => sanitize_text_field( $_POST['room_name']     ?? '' ),
                'location'    => sanitize_text_field( $_POST['room_location'] ?? '' ),
                'capacity'    => absint( $_POST['room_capacity']  ?? 0 ),
                'room_order'  => absint( $_POST['room_order']     ?? 0 ),
                'is_virtual'  => isset( $_POST['room_virtual'] )  ? 1 : 0,
                'meeting_url' => esc_url_raw( $_POST['room_meeting_url'] ?? '' ),
                'is_personal' => 0,
                'owner_id'    => 0,
            ] );
            echo '<div class="notice notice-success"><p>Room added.</p></div>';
        }

        if ( $action === 'edit' ) {
            $id = absint( $_POST['room_id'] ?? 0 );
            if ( $id ) {
                $wpdb->update( $table, [
                    'name'        => sanitize_text_field( $_POST['room_name']     ?? '' ),
                    'location'    => sanitize_text_field( $_POST['room_location'] ?? '' ),
                    'capacity'    => absint( $_POST['room_capacity']  ?? 0 ),
                    'room_order'  => absint( $_POST['room_order']     ?? 0 ),
                    'is_virtual'  => isset( $_POST['room_virtual'] )  ? 1 : 0,
                    'meeting_url' => esc_url_raw( $_POST['room_meeting_url'] ?? '' ),
                ], [ 'id' => $id ] );
                echo '<div class="notice notice-success"><p>Room updated.</p></div>';
            }
        }

        if ( $action === 'delete' ) {
            $id = absint( $_POST['room_id'] ?? 0 );
            if ( $id ) {
                $wpdb->delete( $table, [ 'id' => $id ] );
                echo '<div class="notice notice-success"><p>Room deleted.</p></div>';
            }
        }
    }

    $editing_id = isset( $_GET['edit_room'] ) ? absint( $_GET['edit_room'] ) : 0;
    $editing    = $editing_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $editing_id ) ) : null;

    // Only show shared rooms in this tab
    $rooms = $wpdb->get_results( "SELECT r.*, u.display_name as owner_name FROM $table r LEFT JOIN {$wpdb->users} u ON r.owner_id = u.ID ORDER BY r.room_order ASC, r.id ASC" );
    ?>
    <div style="display:grid;grid-template-columns:1fr 340px;gap:24px;align-items:start;">

        <!-- Room list -->
        <div>
            <h3 style="margin-top:0;">Shared Rooms</h3>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr>
                    <th>Name</th><th>Location</th>
                    <th style="width:80px;">Capacity</th><th style="width:60px;">Order</th>
                    <th style="width:70px;">Virtual</th><th style="width:90px;">Personal</th>
                    <th style="width:130px;">Actions</th>
                </tr></thead>
                <tbody>
                    <?php if ( empty( $rooms ) ): ?>
                        <tr><td colspan="7" style="color:#aaa;font-style:italic;">No rooms yet.</td></tr>
                    <?php else: foreach ( $rooms as $room ):
                        $is_personal = ! empty( $room->is_personal );
                        $row_style   = $is_personal ? 'background:#fffbea;' : '';
                    ?>
                    <tr style="<?php echo $row_style; ?>">
                        <td><strong><?php echo esc_html( $room->name ); ?></strong></td>
                        <td><?php echo esc_html( $room->location ); ?></td>
                        <td><?php echo esc_html( $room->capacity ); ?></td>
                        <td><?php echo esc_html( $room->room_order ); ?></td>
                        <td><?php echo $room->is_virtual  ? '✅' : '—'; ?></td>
                        <td><?php echo $is_personal ? '<span style="color:#b45309;font-size:12px;">👤 ' . esc_html( $room->owner_name ?: 'Unknown' ) . '</span>' : '—'; ?></td>
                        <td>
                            <?php if ( ! $is_personal ): ?>
                            <a href="<?php echo esc_url( add_query_arg( [ 'page' => 'ivy-meeting-rooms', 'tab' => 'rooms', 'edit_room' => $room->id ], admin_url( 'admin.php' ) ) ); ?>" class="button button-small">Edit</a>
                            <?php endif; ?>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Delete this room? All bookings for it will remain in the database.')">
                                <?php wp_nonce_field( 'mrb_rooms_save', 'mrb_rooms_nonce' ); ?>
                                <input type="hidden" name="mrb_action" value="delete">
                                <input type="hidden" name="room_id" value="<?php echo esc_attr( $room->id ); ?>">
                                <button type="submit" class="button button-small" style="color:#a00;">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
            <p style="font-size:12px;color:#888;margin-top:6px;">Personal offices (highlighted in yellow) are managed by their owners — you can delete them here if needed.</p>
        </div>

        <!-- Add / Edit form -->
        <div style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:18px;">
            <h3 style="margin-top:0;"><?php echo $editing ? 'Edit Room' : 'Add Shared Room'; ?></h3>
            <form method="post">
                <?php wp_nonce_field( 'mrb_rooms_save', 'mrb_rooms_nonce' ); ?>
                <input type="hidden" name="mrb_action" value="<?php echo $editing ? 'edit' : 'add'; ?>">
                <?php if ( $editing ): ?>
                    <input type="hidden" name="room_id" value="<?php echo esc_attr( $editing->id ); ?>">
                <?php endif; ?>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Name *</label>
                        <input type="text" name="room_name" required style="width:100%;" value="<?php echo esc_attr( $editing->name ?? '' ); ?>">
                    </div>
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Location</label>
                        <input type="text" name="room_location" style="width:100%;" value="<?php echo esc_attr( $editing->location ?? '' ); ?>">
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                        <div>
                            <label style="display:block;font-weight:600;margin-bottom:3px;">Capacity</label>
                            <input type="number" name="room_capacity" min="0" style="width:100%;" value="<?php echo esc_attr( $editing->capacity ?? 0 ); ?>">
                        </div>
                        <div>
                            <label style="display:block;font-weight:600;margin-bottom:3px;">Order</label>
                            <input type="number" name="room_order" min="0" style="width:100%;" value="<?php echo esc_attr( $editing->room_order ?? 0 ); ?>">
                        </div>
                    </div>
                    <div>
                        <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" id="mrb-room-virtual" name="room_virtual" value="1" <?php checked( $editing->is_virtual ?? 0, 1 ); ?>>
                            <span style="font-weight:600;">Virtual Room</span>
                        </label>
                    </div>
                    <div id="mrb-room-meeting-url-wrap" style="<?php echo empty( $editing->is_virtual ) ? 'display:none;' : ''; ?>">
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Meeting URL</label>
                        <input type="url" name="room_meeting_url" style="width:100%;" value="<?php echo esc_attr( $editing->meeting_url ?? '' ); ?>" placeholder="https://zoom.us/j/...">
                        <p style="font-size:11px;color:#888;margin:4px 0 0;">Shown as a one-click "Join" button on My Schedule for bookings in this room.</p>
                    </div>
                    <script>
                    (function(){
                        var cb = document.getElementById('mrb-room-virtual');
                        var wrap = document.getElementById('mrb-room-meeting-url-wrap');
                        if (cb && wrap) cb.addEventListener('change', function(){ wrap.style.display = this.checked ? '' : 'none'; });
                    })();
                    </script>
                    <div style="display:flex;gap:8px;">
                        <button type="submit" class="button button-primary"><?php echo $editing ? 'Update Room' : 'Add Room'; ?></button>
                        <?php if ( $editing ): ?>
                            <a href="<?php echo esc_url( add_query_arg( [ 'page' => 'ivy-meeting-rooms', 'tab' => 'rooms' ], admin_url( 'admin.php' ) ) ); ?>" class="button">Cancel</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>

            <!-- Personal office admin section -->
            <?php
            $managers = get_users( [ 'role__in' => [ 'administrator', 'manager', 'editor' ], 'orderby' => 'display_name' ] );

            // Handle admin adding a personal room on behalf of a manager
            if ( isset( $_POST['mrb_personal_nonce'] ) && wp_verify_nonce( $_POST['mrb_personal_nonce'], 'mrb_personal_save' ) ) {
                $owner_id   = absint( $_POST['personal_owner_id'] ?? 0 );
                $room_name  = sanitize_text_field( $_POST['personal_room_name'] ?? '' );
                $capacity   = absint( $_POST['personal_capacity'] ?? 1 );
                if ( $owner_id && $room_name ) {
                    // Remove existing personal room for this user first
                    $wpdb->delete( $table, [ 'owner_id' => $owner_id, 'is_personal' => 1 ] );
                    $wpdb->insert( $table, [
                        'name'        => $room_name,
                        'location'    => '',
                        'capacity'    => $capacity,
                        'room_order'  => 999,
                        'is_virtual'  => 0,
                        'is_personal' => 1,
                        'owner_id'    => $owner_id,
                    ] );
                    echo '<div class="notice notice-success" style="margin:10px 0 0;"><p>Personal office saved.</p></div>';
                }
            }
            ?>
            <hr style="margin:20px 0;">
            <h3 style="margin-top:0;">Add Personal Office</h3>
            <p style="font-size:12px;color:#888;margin-top:-8px;">Creates a room only visible to the selected manager when booking.</p>
            <form method="post">
                <?php wp_nonce_field( 'mrb_personal_save', 'mrb_personal_nonce' ); ?>
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Manager</label>
                        <select name="personal_owner_id" style="width:100%;">
                            <option value="">— Select manager —</option>
                            <?php foreach ( $managers as $m ): ?>
                                <option value="<?php echo esc_attr( $m->ID ); ?>"><?php echo esc_html( $m->display_name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Office Name</label>
                        <input type="text" name="personal_room_name" style="width:100%;" placeholder="e.g. Jeff's Office">
                    </div>
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Capacity</label>
                        <input type="number" name="personal_capacity" min="1" value="1" style="width:100%;">
                    </div>
                    <button type="submit" class="button button-primary">Save Personal Office</button>
                </div>
            </form>
        </div>
    </div>
    <?php
}

// ── HOLIDAYS tab ──────────────────────────────────────────────────────────────
function mrb_admin_holidays() {
    global $wpdb;
    $table = $wpdb->prefix . 'mrb_holidays';

    if ( isset( $_POST['mrb_holiday_nonce'] ) && wp_verify_nonce( $_POST['mrb_holiday_nonce'], 'mrb_holiday_save' ) ) {
        $action = sanitize_key( $_POST['mrb_action'] ?? '' );
        if ( $action === 'add' ) {
            $date = sanitize_text_field( $_POST['holiday_date'] ?? '' );
            $name = sanitize_text_field( $_POST['holiday_name'] ?? '' );
            if ( $date && $name ) {
                $wpdb->replace( $table, [ 'holiday_date' => $date, 'holiday_name' => $name, 'is_standard' => 0 ] );
                echo '<div class="notice notice-success"><p>Holiday added.</p></div>';
            }
        }
        if ( $action === 'delete' ) {
            $id = absint( $_POST['holiday_id'] ?? 0 );
            if ( $id ) {
                $wpdb->delete( $table, [ 'id' => $id ] );
                echo '<div class="notice notice-success"><p>Holiday removed.</p></div>';
            }
        }
    }

    $holidays = $wpdb->get_results( "SELECT * FROM $table ORDER BY holiday_date ASC" );
    ?>
    <div style="display:grid;grid-template-columns:1fr 300px;gap:24px;align-items:start;">
        <table class="wp-list-table widefat fixed striped">
            <thead><tr><th>Date</th><th>Name</th><th style="width:80px;">Type</th><th style="width:80px;">Remove</th></tr></thead>
            <tbody>
                <?php if ( empty( $holidays ) ): ?>
                    <tr><td colspan="4" style="color:#aaa;font-style:italic;">No holidays.</td></tr>
                <?php else: foreach ( $holidays as $h ): ?>
                <tr>
                    <td><?php echo esc_html( date( 'M j, Y', strtotime( $h->holiday_date ) ) ); ?></td>
                    <td><?php echo esc_html( $h->holiday_name ); ?></td>
                    <td><?php echo $h->is_standard ? '<span style="color:#666;">Standard</span>' : '<span style="color:#2271b1;">Custom</span>'; ?></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Remove this holiday?')">
                            <?php wp_nonce_field( 'mrb_holiday_save', 'mrb_holiday_nonce' ); ?>
                            <input type="hidden" name="mrb_action" value="delete">
                            <input type="hidden" name="holiday_id" value="<?php echo esc_attr( $h->id ); ?>">
                            <button type="submit" class="button button-small" style="color:#a00;">Remove</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
        <div style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:18px;">
            <h3 style="margin-top:0;">Add Holiday</h3>
            <form method="post">
                <?php wp_nonce_field( 'mrb_holiday_save', 'mrb_holiday_nonce' ); ?>
                <input type="hidden" name="mrb_action" value="add">
                <div style="display:flex;flex-direction:column;gap:10px;">
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Date *</label>
                        <input type="date" name="holiday_date" required style="width:100%;">
                    </div>
                    <div>
                        <label style="display:block;font-weight:600;margin-bottom:3px;">Name *</label>
                        <input type="text" name="holiday_name" required style="width:100%;" placeholder="e.g. Company Picnic">
                    </div>
                    <button type="submit" class="button button-primary">Add Holiday</button>
                </div>
            </form>
        </div>
    </div>
    <?php
}

// ── BOOKINGS tab ──────────────────────────────────────────────────────────────
function mrb_admin_bookings() {
    global $wpdb;
    $rt = $wpdb->prefix . 'mrb_reservations';
    $rm = $wpdb->prefix . 'mrb_rooms';

    if ( isset( $_POST['mrb_booking_nonce'] ) && wp_verify_nonce( $_POST['mrb_booking_nonce'], 'mrb_booking_delete' ) ) {
        $id      = absint( $_POST['booking_id'] ?? 0 );
        $booking = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $rt WHERE id = %d", $id ) ) : null;
        if ( $booking ) {
            // Same rules as the calendar (ajax.php): series = upcoming only, past kept;
            // attendees cleaned up and Outlook notified by mrb_delete_reservations().
            $scope   = ! empty( $_POST['delete_series'] ) ? 'series' : 'single';
            $ids     = mrb_ids_to_delete( $booking, $scope );
            $deleted = $ids ? mrb_delete_reservations( $ids ) : 0;
            if ( $deleted ) {
                $label = $deleted === 1 ? '1 booking' : "{$deleted} bookings";
                $note  = $scope === 'series' ? ' (upcoming occurrences; past ones kept)' : '';
                echo '<div class="notice notice-success"><p>Deleted ' . esc_html( $label . $note ) . '.</p></div>';
            } else {
                echo '<div class="notice notice-warning"><p>Nothing deleted — every occurrence in this series has already happened.</p></div>';
            }
        }
    }

    // Edit "Booked By" (who originally reserved it)
    if ( isset( $_POST['mrb_booking_edit_nonce'] ) && wp_verify_nonce( $_POST['mrb_booking_edit_nonce'], 'mrb_booking_edit' ) ) {
        $id       = absint( $_POST['booking_id'] ?? 0 );
        $new_name = sanitize_text_field( wp_unslash( $_POST['new_booked_by'] ?? '' ) );
        if ( $id && $new_name !== '' ) {
            if ( ! empty( $_POST['apply_series'] ) ) {
                $series_id = $wpdb->get_var( $wpdb->prepare( "SELECT series_id FROM $rt WHERE id = %d", $id ) );
                if ( $series_id ) {
                    $wpdb->update( $rt, [ 'wp_user_name' => $new_name ], [ 'series_id' => $series_id ] );
                } else {
                    $wpdb->update( $rt, [ 'wp_user_name' => $new_name ], [ 'id' => $id ] );
                }
            } else {
                $wpdb->update( $rt, [ 'wp_user_name' => $new_name ], [ 'id' => $id ] );
            }
            echo '<div class="notice notice-success"><p>Booking updated.</p></div>';
        }
    }

    $filter_room = absint( $_GET['filter_room'] ?? 0 );
    $filter_date = sanitize_text_field( $_GET['filter_date'] ?? '' );

    $where  = 'WHERE 1=1';
    $values = [];
    if ( $filter_room ) { $where .= ' AND r.room_id = %d'; $values[] = $filter_room; }
    if ( $filter_date ) { $where .= ' AND DATE(r.start_time) = %s'; $values[] = $filter_date; }
    $where .= ' ORDER BY r.start_time DESC LIMIT 300';

    $sql      = "SELECT r.*, rm.name AS room_name FROM $rt r LEFT JOIN $rm rm ON r.room_id = rm.id $where";
    $raw_bookings = $values ? $wpdb->get_results( $wpdb->prepare( $sql, ...$values ) ) : $wpdb->get_results( $sql );
    $rooms    = $wpdb->get_results( "SELECT id, name FROM $rm ORDER BY room_order ASC" );

    // Collapse recurring occurrences (same series_id) into a single representative row.
    $grouped = [];
    foreach ( $raw_bookings as $b ) {
        $key = $b->series_id ? $b->series_id : ( 'single_' . $b->id );
        if ( ! isset( $grouped[ $key ] ) ) {
            $b->occurrence_count = 1;
            $grouped[ $key ]     = $b;
        } else {
            $grouped[ $key ]->occurrence_count++;
            // Keep the earliest occurrence as the representative row.
            if ( strtotime( $b->start_time ) < strtotime( $grouped[ $key ]->start_time ) ) {
                $count               = $grouped[ $key ]->occurrence_count;
                $b->occurrence_count = $count;
                $grouped[ $key ]     = $b;
            }
        }
    }
    $bookings = array_values( $grouped );
    usort( $bookings, function( $a, $b ) { return strtotime( $b->start_time ) <=> strtotime( $a->start_time ); } );

    $base_url = add_query_arg( [ 'page' => 'ivy-meeting-rooms', 'tab' => 'bookings' ], admin_url( 'admin.php' ) );

    $recurrence_labels = [
        'weekly'   => 'Weekly',
        'biweekly' => 'Bi-weekly',
        'monthly'  => 'Monthly',
    ];

    $editing_id = absint( $_GET['edit_booking'] ?? 0 );
    $editing    = $editing_id ? $wpdb->get_row( $wpdb->prepare( "SELECT r.*, rm.name AS room_name FROM $rt r LEFT JOIN $rm rm ON r.room_id = rm.id WHERE r.id = %d", $editing_id ) ) : null;
    ?>
    <div style="display:flex;gap:10px;align-items:center;margin-bottom:16px;flex-wrap:wrap;">
        <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="page" value="ivy-meeting-rooms">
            <input type="hidden" name="tab" value="bookings">
            <select name="filter_room" style="padding:5px 8px;">
                <option value="">All Rooms</option>
                <?php foreach ( $rooms as $rm ): ?>
                    <option value="<?php echo esc_attr( $rm->id ); ?>" <?php selected( $filter_room, $rm->id ); ?>><?php echo esc_html( $rm->name ); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="filter_date" value="<?php echo esc_attr( $filter_date ); ?>" style="padding:5px 8px;">
            <button type="submit" class="button">Filter</button>
            <a href="<?php echo esc_url( $base_url ); ?>" class="button">Reset</a>
        </form>
        <span style="color:#666;font-size:13px;">Showing <?php echo count( $bookings ); ?> booking(s)</span>
    </div>

    <?php if ( $editing ): ?>
    <div style="background:#fff;border:1px solid #ddd;border-radius:8px;padding:18px;max-width:420px;margin-bottom:20px;">
        <h3 style="margin-top:0;">Edit Booking — Booked By</h3>
        <p style="color:#666;font-size:12px;margin-top:-8px;">
            <?php echo esc_html( $editing->meeting_name ); ?> · <?php echo esc_html( $editing->room_name ); ?> ·
            <?php echo esc_html( date( 'M j, Y g:ia', strtotime( $editing->start_time ) ) ); ?>
        </p>
        <form method="post">
            <?php wp_nonce_field( 'mrb_booking_edit', 'mrb_booking_edit_nonce' ); ?>
            <input type="hidden" name="booking_id" value="<?php echo esc_attr( $editing->id ); ?>">
            <div style="display:flex;flex-direction:column;gap:10px;">
                <div>
                    <label style="display:block;font-weight:600;margin-bottom:3px;">Booked By *</label>
                    <input type="text" name="new_booked_by" required style="width:100%;" value="<?php echo esc_attr( $editing->wp_user_name ); ?>">
                </div>
                <?php if ( $editing->series_id ): ?>
                <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;">
                    <input type="checkbox" name="apply_series" value="1">
                    Apply to entire recurring series
                </label>
                <?php endif; ?>
                <div style="display:flex;gap:8px;">
                    <button type="submit" class="button button-primary">Save</button>
                    <a href="<?php echo esc_url( $base_url ); ?>" class="button">Cancel</a>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <table class="wp-list-table widefat fixed striped">
        <thead><tr>
            <th>Meeting</th><th style="width:130px;">Room</th>
            <th style="width:150px;">Start</th><th style="width:150px;">End</th>
            <th style="width:110px;">Recurrence</th>
            <th style="width:140px;">Booked By</th><th style="width:60px;">Open</th>
            <th style="width:150px;">Actions</th>
        </tr></thead>
        <tbody>
            <?php if ( empty( $bookings ) ): ?>
                <tr><td colspan="8" style="color:#aaa;font-style:italic;">No bookings found.</td></tr>
            <?php else: foreach ( $bookings as $b ):
                $is_recurring = ! empty( $b->series_id ) && $b->occurrence_count > 0;
                $recur_label  = $recurrence_labels[ $b->recurrence ] ?? null;
            ?>
            <tr>
                <td><strong><?php echo esc_html( $b->meeting_name ); ?></strong>
                    <?php if ( $b->agenda ): ?><br><span style="color:#666;font-size:12px;"><?php echo esc_html( wp_trim_words( $b->agenda, 10 ) ); ?></span><?php endif; ?>
                </td>
                <td><?php echo esc_html( $b->room_name ); ?></td>
                <td><?php echo esc_html( date( 'M j, Y g:ia', strtotime( $b->start_time ) ) ); ?></td>
                <td><?php echo esc_html( date( 'M j, Y g:ia', strtotime( $b->end_time   ) ) ); ?></td>
                <td>
                    <?php if ( $recur_label ): ?>
                        <span style="color:#2271b1;font-weight:600;"><?php echo esc_html( $recur_label ); ?></span>
                        <br><span style="font-size:11px;color:#666;">&times; <?php echo (int) $b->occurrence_count; ?> occurrences</span>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
                <td><?php echo esc_html( $b->wp_user_name ); ?></td>
                <td><?php echo $b->is_open ? '✅' : '—'; ?></td>
                <td>
                    <a href="<?php echo esc_url( add_query_arg( [ 'edit_booking' => $b->id ], $base_url ) ); ?>" class="button button-small">Edit</a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('<?php echo $is_recurring ? 'Delete all upcoming occurrences in this series? Past occurrences are kept.' : 'Delete this booking?'; ?>')">
                        <?php wp_nonce_field( 'mrb_booking_delete', 'mrb_booking_nonce' ); ?>
                        <input type="hidden" name="booking_id" value="<?php echo esc_attr( $b->id ); ?>">
                        <?php if ( $is_recurring ): ?>
                            <input type="hidden" name="delete_series" value="1">
                        <?php endif; ?>
                        <button type="submit" class="button button-small" style="color:#a00;">Delete<?php echo $is_recurring ? ' Series' : ''; ?></button>
                    </form>
                </td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>
    <?php
}

// ── SETTINGS tab ──────────────────────────────────────────────────────────────
function mrb_admin_settings() {
    if ( isset( $_POST['mrb_invite_test'] ) && check_admin_referer( 'mrb_invite_test' ) && function_exists( 'mrb_invites_send_test' ) ) {
        $me = wp_get_current_user();
        mrb_invites_send_test( $me );
        echo '<div class="notice notice-info"><p>Test invite sent to ' . esc_html( $me->user_email ) . '. If it doesn\'t show up in a few minutes (check junk too), this site isn\'t able to send email yet.</p></div>';
    }
    if ( isset( $_POST['mrb_settings_nonce'] ) && wp_verify_nonce( $_POST['mrb_settings_nonce'], 'mrb_settings_save' ) ) {
        update_option( 'mrb_restrict_editing',   isset( $_POST['mrb_restrict_editing'] ) ? '1' : '0' );
        update_option( 'mrb_booking_page_url',   esc_url_raw( $_POST['mrb_booking_page_url']  ?? '' ) );
        update_option( 'mrb_reminders_enabled',  isset( $_POST['mrb_reminders_enabled'] ) ? '1' : '0' );
        update_option( 'mrb_invites_enabled',    isset( $_POST['mrb_invites_enabled'] ) ? '1' : '0' );
        $inv_email = sanitize_email( wp_unslash( $_POST['mrb_invites_from_email'] ?? '' ) );
        update_option( 'mrb_invites_from_email', is_email( $inv_email ) ? $inv_email : '' );
        update_option( 'mrb_invites_from_name',  sanitize_text_field( wp_unslash( $_POST['mrb_invites_from_name'] ?? '' ) ) );

        echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
    }
    ?>
    <form method="post" style="max-width:600px;">
        <?php wp_nonce_field( 'mrb_settings_save', 'mrb_settings_nonce' ); ?>
        <table class="form-table">
            <tr>
                <th>Booking Page URL</th>
                <td>
                    <input type="text" name="mrb_booking_page_url" value="<?php echo esc_attr( get_option( 'mrb_booking_page_url', '' ) ); ?>" style="width:100%;max-width:400px;">
                    <p class="description">The URL of the page containing the <code>[mrb_calendar]</code> shortcode.</p>
                </td>
            </tr>
            <tr>
                <th>Restrict Editing</th>
                <td>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="mrb_restrict_editing" value="1" <?php checked( get_option( 'mrb_restrict_editing', '0' ), '1' ); ?>>
                        <span>Only allow users to edit/delete their own bookings (admins can edit all)</span>
                    </label>
                </td>
            </tr>
            <tr>
                <th>Meeting Reminders</th>
                <td>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="mrb_reminders_enabled" value="1" <?php checked( get_option( 'mrb_reminders_enabled', '0' ), '1' ); ?>>
                        <span>Email attendees and the organizer 1 hour before a booking starts</span>
                    </label>
                    <p class="description">Off by default. People can still opt out individually from their profile even while this is on.</p>
                </td>
            </tr>
            <tr>
                <th>Outlook Calendar Invites</th>
                <td>
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                        <input type="checkbox" name="mrb_invites_enabled" value="1" <?php checked( get_option( 'mrb_invites_enabled', '0' ), '1' ); ?>>
                        <span>Email the booker and attendees a calendar invite when a room is booked, changed or canceled</span>
                    </label>
                    <p class="description">Off by default. Once on, everyone gets invites; people can turn them off from their profile or from the link in each invite. The test invite button below works either way.</p>
                    <p style="margin-top:12px;"><label>Send invites from (address)<br>
                        <input type="email" name="mrb_invites_from_email" value="<?php echo esc_attr( get_option( 'mrb_invites_from_email', '' ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" style="width:100%;max-width:400px;"></label></p>
                    <p><label>Send invites from (name)<br>
                        <input type="text" name="mrb_invites_from_name" value="<?php echo esc_attr( get_option( 'mrb_invites_from_name', '' ) ); ?>" placeholder="IvyWeb Meeting Rooms" style="width:100%;max-width:400px;"></label></p>
                    <p class="description">Use a real mailbox (e.g. rooms@…) — it shows as the meeting organizer. Blank uses the site admin email.</p>
                </td>
            </tr>
            <tr>
                <th>Attendee Tracking</th>
                <td>
                    <span style="color:#2e7d32;font-weight:600;">✅ Always enabled</span>
                    <p class="description">Attendee tracking is permanently enabled for all bookings.</p>
                </td>
            </tr>
        </table>
        <?php submit_button( 'Save Settings' ); ?>
    </form>
    <form method="post" style="max-width:600px;margin-top:10px;">
        <?php wp_nonce_field( 'mrb_invite_test' ); ?>
        <button type="submit" name="mrb_invite_test" value="1" class="button">Send me a test invite</button>
        <span class="description" style="margin-left:8px;">Sends a calendar invite for tomorrow to your own email so you can check it lands in Outlook.</span>
    </form>
    <?php
}