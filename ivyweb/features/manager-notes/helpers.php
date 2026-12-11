<?php
/**
 * Manager Notes — Shared Helpers
 *
 * All pure utility functions used across admin, AJAX, and shortcode files.
 * No hooks registered here.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_notes_current_week_key() {
    $now = current_time( 'timestamp' );
    $dow = (int) date( 'N', $now ); // 1=Mon … 7=Sun
    // Wed–Sun: key off next Monday
    $monday = ( $dow >= 3 )
        ? strtotime( 'next monday', $now )
        : strtotime( 'monday this week', $now );
    return date( 'Y-m-d', $monday );
}

function ivy_notes_get_all_weeks() {
    global $wpdb;
    $rows = $wpdb->get_col(
        "SELECT DISTINCT meta_value FROM {$wpdb->postmeta}
         WHERE meta_key = '_note_week'
         ORDER BY meta_value DESC"
    );
    return $rows ?: [];
}

/**
 * Carry over incomplete agenda items from the previous week.
 * Runs once per week on first page load of the current week's notes.
 */
function ivy_notes_carryover_agenda( $current_week ) {
    $done_key = 'ivy_notes_carryover_done_' . md5( $current_week );
    if ( get_option( $done_key ) ) return;

    global $wpdb;
    $prev_week = $wpdb->get_var( $wpdb->prepare(
        "SELECT DISTINCT meta_value FROM {$wpdb->postmeta}
         WHERE meta_key = '_note_week' AND meta_value < %s
         ORDER BY meta_value DESC LIMIT 1",
        $current_week
    ) );

    if ( ! $prev_week ) {
        update_option( $done_key, true );
        return;
    }

    $prev_notes = get_posts( [
        'post_type'   => 'manager_note',
        'post_status' => 'publish',
        'numberposts' => -1,
        'meta_query'  => [
            [ 'key' => '_note_week', 'value' => $prev_week ],
            [ 'key' => '_note_dept', 'value' => 'agenda' ],
        ],
    ] );

    foreach ( $prev_notes as $note ) {
        if ( get_post_meta( $note->ID, '_note_completed', true ) === '1' ) continue;

        $already = get_posts( [
            'post_type'   => 'manager_note',
            'post_status' => 'publish',
            'numberposts' => 1,
            'meta_query'  => [
                [ 'key' => '_note_week',         'value' => $current_week ],
                [ 'key' => '_note_dept',         'value' => 'agenda' ],
                [ 'key' => '_note_carried_from', 'value' => $note->ID ],
            ],
        ] );
        if ( $already ) continue;

        wp_insert_post( [
            'post_type'   => 'manager_note',
            'post_status' => 'publish',
            'post_title'  => $note->post_title,
            'post_author' => $note->post_author,
            'meta_input'  => [
                '_note_dept'         => 'agenda',
                '_note_week'         => $current_week,
                '_note_selected'     => '0',
                '_note_completed'    => '0',
                '_note_carried_from' => $note->ID,
                '_note_author'       => get_post_meta( $note->ID, '_note_author', true ),
            ],
        ] );
    }

    update_option( $done_key, true );
}

function ivy_notes_week_label( $week_key ) {
    return date( 'F j, Y', strtotime( $week_key . ' +1 day' ) );
}

function ivy_notes_is_archived( $week_key ) {
    return (bool) get_option( 'ivy_notes_archived_' . md5( $week_key ), false );
}

function ivy_notes_get_ntw( $week_key ) {
    $val = get_option( 'ivy_notes_ntw_' . md5( $week_key ), [] );
    return is_array( $val ) ? $val : [];
}

function ivy_notes_set_ntw( $week_key, $dept, $checked ) {
    $ntw = ivy_notes_get_ntw( $week_key );
    if ( $checked ) $ntw[ $dept ] = true;
    else unset( $ntw[ $dept ] );
    update_option( 'ivy_notes_ntw_' . md5( $week_key ), $ntw );
}

function ivy_notes_can_edit() {
    return current_user_can( IVY_NOTES_CAP );
}

function ivy_notes_get_user_dept() {
    $user      = wp_get_current_user();
    $dept_keys = array_keys( IVY_NOTES_DEPARTMENTS );
    foreach ( ivy_user_audience_tokens( $user ) as $role ) { // roles + departments
        if ( in_array( $role, $dept_keys, true ) ) return $role;
    }
    return null;
}

function ivy_notes_get_user_depts() {
    $user_dept = ivy_notes_get_user_dept();
    if ( $user_dept === null ) return IVY_NOTES_DEPARTMENTS;
    $visible = [ 'agenda' => IVY_NOTES_DEPARTMENTS['agenda'] ];
    if ( isset( IVY_NOTES_DEPARTMENTS[ $user_dept ] ) ) {
        $visible[ $user_dept ] = IVY_NOTES_DEPARTMENTS[ $user_dept ];
    }
    return $visible;
}

function ivy_notes_get_week_notes( $week_key ) {
    $posts = get_posts( [
        'post_type'      => 'manager_note',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'meta_query'     => [ [ 'key' => '_note_week', 'value' => $week_key ] ],
        'orderby'        => 'meta_value_num',
        'meta_key'       => '_note_order',
        'order'          => 'ASC',
    ] );

    $grouped = array_fill_keys( array_keys( IVY_NOTES_DEPARTMENTS ), [] );
    foreach ( $posts as $post ) {
        $dept = get_post_meta( $post->ID, '_note_dept', true );
        if ( isset( $grouped[ $dept ] ) ) $grouped[ $dept ][] = $post;
    }
    return $grouped;
}

/**
 * Take a full snapshot of all notes for the week for archiving.
 * Stores every note (not just selected) along with all meta fields
 * so the archive view can render a complete picture.
 */
function ivy_notes_take_snapshot( $week_key ) {
    $notes = ivy_notes_get_week_notes( $week_key );
    $ntw   = ivy_notes_get_ntw( $week_key );

    $departments = [];
    foreach ( IVY_NOTES_DEPARTMENTS as $dept => $label ) {
        $dept_notes = $notes[ $dept ] ?? [];
        $ntw_flag   = ! empty( $ntw[ $dept ] );

        $note_rows = [];
        foreach ( $dept_notes as $n ) {
            $note_rows[] = [
                'text'      => $n->post_title,
                'author'    => get_post_meta( $n->ID, '_note_author',   true ),
                'selected'  => get_post_meta( $n->ID, '_note_selected', true ) === '1',
                'completed' => get_post_meta( $n->ID, '_note_completed', true ) === '1',
                'addnote'   => get_post_meta( $n->ID, '_note_addnote',  true ),
                'notable'   => get_post_meta( $n->ID, '_note_notable',  true ),
                'keydate'   => get_post_meta( $n->ID, '_note_keydate',  true ),
            ];
        }

        $departments[ $dept ] = [
            'label'            => $label,
            'nothing_this_week' => $ntw_flag,
            'notes'            => $note_rows,
        ];
    }

    $snap = [
        'meeting_date' => ivy_notes_week_label( $week_key ),
        'archived_at'  => current_time( 'mysql' ),
        'departments'  => $departments,
    ];

    update_option( 'ivy_notes_snapshot_' . md5( $week_key ), $snap );

    $index = get_option( 'ivy_notes_archive_index', [] );
    if ( ! in_array( $week_key, $index, true ) ) {
        array_unshift( $index, $week_key );
        update_option( 'ivy_notes_archive_index', $index );
    }
}

function ivy_notes_get_snapshot( $week_key ) {
    $snap = get_option( 'ivy_notes_snapshot_' . md5( $week_key ), [] );
    // Return false (not array) when empty so callers can do (bool) checks
    return ( is_array( $snap ) && ! empty( $snap ) ) ? $snap : false;
}

/**
 * Render the published Leadership Notes department/note markup.
 * Shared by the initial [ivy_leadership_note] render and the
 * ivy_ln_save_structured AJAX response so both stay in sync.
 *
 * $departments: [ dept_key => [ 'label' => ..., 'notes' => [ ['text','addnote','notable','keydate'], ... ] ] ]
 * $legacy_content: pre-rendered HTML fallback used when $departments is empty (older posts).
 */
function ivy_notes_render_leadership_departments_html( $post_id, $departments, $legacy_content = '' ) {
    $has_any = false;
    foreach ( $departments as $dept ) {
        if ( ! empty( $dept['notes'] ) ) { $has_any = true; break; }
    }

    if ( ! $has_any ) {
        return '<div class="ivy-notes-full-content">' . $legacy_content . '</div>';
    }

    ob_start(); ?>
    <div class="ivy-notes-full-content">
        <?php foreach ( $departments as $dept_key => $dept ):
            if ( empty( $dept['notes'] ) ) continue; // only show depts with notes this week
        ?>
        <div class="ivy-ln-dept">
            <div class="ivy-ln-dept-name"><?php echo esc_html( $dept['label'] ); ?></div>
            <?php foreach ( $dept['notes'] as $i => $note ):
                $has_detail = ! empty( $note['addnote'] ) || ! empty( $note['notable'] ) || ! empty( $note['keydate'] );
                $note_uid   = 'ivyln-' . $post_id . '-' . esc_attr( $dept_key ) . '-' . $i;
            ?>
            <div class="ivy-ln-note" id="<?php echo $note_uid; ?>">
                <div class="ivy-ln-note-head" <?php echo $has_detail ? 'onclick="ivyLnToggleNote(\'' . esc_js( $note_uid ) . '\')"' : ''; ?>>
                    <span class="ivy-ln-note-text"><?php echo esc_html( $note['text'] ); ?></span>
                    <?php if ( $has_detail ): ?><span class="ivy-ln-chevron">▼</span><?php endif; ?>
                </div>
                <?php if ( $has_detail ): ?>
                <div class="ivy-ln-note-detail">
                    <?php if ( ! empty( $note['addnote'] ) ): ?>
                    <div class="ivy-ln-addnote"><?php echo esc_html( $note['addnote'] ); ?></div>
                    <?php endif; ?>
                    <div class="ivy-ln-pills">
                        <?php if ( ! empty( $note['notable'] ) ): ?><span class="ivy-ln-pill">👤 <?php echo esc_html( $note['notable'] ); ?></span><?php endif; ?>
                        <?php if ( ! empty( $note['keydate'] ) ): ?><span class="ivy-ln-pill">📅 <?php echo esc_html( $note['keydate'] ); ?></span><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}