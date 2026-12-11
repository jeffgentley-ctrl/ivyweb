<?php
/**
 * Shortcode: [ivy_todo_list]
 *
 * A personal to-do list dashboard widget. Purely per-user (stored in user
 * meta, 'ivydash_todos') — no assignment, no shared/team view, no
 * categories, per Jeff's explicit scope call: "personal list only, just
 * make it nicer" + due dates.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function ivydash_get_todos( $user_id ) {
    $todos = get_user_meta( $user_id, 'ivydash_todos', true );
    return is_array( $todos ) ? $todos : [];
}

function ivydash_save_todos( $user_id, $todos ) {
    // Cap list length so this can't grow unbounded.
    $todos = array_slice( $todos, 0, 200 );
    update_user_meta( $user_id, 'ivydash_todos', $todos );
}

add_shortcode( 'ivy_todo_list', function() {
    if ( ! is_user_logged_in() ) return '';

    $user_id = get_current_user_id();
    $todos   = ivydash_get_todos( $user_id );

    // Sort: not-done first (soonest due date first, no-due-date last within
    // that group), then done items at the bottom.
    usort( $todos, function( $a, $b ) {
        if ( (bool) $a['done'] !== (bool) $b['done'] ) return $a['done'] ? 1 : -1;
        $ad = $a['due'] ?: '9999-99-99';
        $bd = $b['due'] ?: '9999-99-99';
        return $ad <=> $bd;
    } );

    $nonce = wp_create_nonce( 'ivydash-todo' );
    $ajax  = admin_url( 'admin-ajax.php' );

    ob_start(); ?>
    <div class="ivy-dash-card card-todo" style="border-radius:var(--ivy-card-radius,12px);background-color:var(--purple-bg,#d6e4f0);">
        <div class="ivy-section-title">To-Do List</div>
        <div class="dash-card-content" style="padding:var(--ivy-header-padding,60px) 15px 15px 15px;">
            <div id="ivydash-todo-list">
                <?php if ( empty( $todos ) ) : ?>
                    <p class="ivydash-todo-empty" style="color:#888;font-style:italic;text-align:center;padding:10px 0;">Nothing on your list yet.</p>
                <?php else : foreach ( $todos as $t ) :
                    $overdue = ! empty( $t['due'] ) && ! $t['done'] && strtotime( $t['due'] ) < strtotime( 'today' );
                    ?>
                    <div class="ivydash-todo-item<?php echo $t['done'] ? ' is-done' : ''; ?>" data-id="<?php echo esc_attr( $t['id'] ); ?>"
                         style="display:flex;align-items:flex-start;gap:8px;padding:7px 0;border-bottom:1px solid rgba(0,0,0,.06);">
                        <input type="checkbox" class="ivydash-todo-check" <?php checked( $t['done'] ); ?> style="margin-top:3px;width:15px;height:15px;flex-shrink:0;">
                        <div style="flex:1;min-width:0;">
                            <div class="ivydash-todo-text" style="font-size:13px;<?php echo $t['done'] ? 'text-decoration:line-through;color:#94a3b8;' : 'color:#1e293b;'; ?>"><?php echo esc_html( $t['text'] ); ?></div>
                            <?php if ( ! empty( $t['due'] ) ) : ?>
                                <div style="font-size:11px;<?php echo $overdue ? 'color:#b91c1c;font-weight:700;' : 'color:#94a3b8;'; ?>">
                                    <?php echo $overdue ? 'Overdue — ' : 'Due '; ?><?php echo esc_html( date( 'M j', strtotime( $t['due'] ) ) ); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="ivydash-todo-delete" title="Delete" style="background:none;border:none;color:#cbd5e1;cursor:pointer;font-size:16px;line-height:1;padding:0 2px;">&times;</button>
                    </div>
                <?php endforeach; endif; ?>
            </div>
            <form id="ivydash-todo-add-form" style="display:flex;gap:6px;margin-top:10px;flex-wrap:wrap;">
                <input type="text" id="ivydash-todo-text" placeholder="Add a task..." required style="flex:1;min-width:120px;border:1px solid rgba(0,0,0,.12);border-radius:6px;padding:6px 8px;font-size:12.5px;">
                <input type="date" id="ivydash-todo-due" style="border:1px solid rgba(0,0,0,.12);border-radius:6px;padding:6px 8px;font-size:12.5px;">
                <button type="submit" style="background:#0073aa;color:#fff;border:none;border-radius:6px;padding:6px 14px;font-size:12.5px;font-weight:600;cursor:pointer;">Add</button>
            </form>
        </div>
    </div>
    <script>
    (function($){
        var ajaxUrl = <?php echo wp_json_encode( $ajax ); ?>;
        var nonce   = <?php echo wp_json_encode( $nonce ); ?>;
        var $list   = $('#ivydash-todo-list');
        var $form   = $('#ivydash-todo-add-form');

        function post(action, data) {
            return $.post(ajaxUrl, $.extend({ action: action, _ajax_nonce: nonce }, data));
        }

        $form.on('submit', function(e){
            e.preventDefault();
            var text = $('#ivydash-todo-text').val().trim();
            var due  = $('#ivydash-todo-due').val();
            if (!text) return;
            post('ivydash_todo_add', { text: text, due: due }).done(function(res){
                if (res.success) location.reload();
            });
        });

        $list.on('change', '.ivydash-todo-check', function(){
            var id = $(this).closest('.ivydash-todo-item').data('id');
            post('ivydash_todo_toggle', { id: id }).done(function(res){
                if (res.success) location.reload();
            });
        });

        $list.on('click', '.ivydash-todo-delete', function(){
            var id = $(this).closest('.ivydash-todo-item').data('id');
            post('ivydash_todo_delete', { id: id }).done(function(res){
                if (res.success) location.reload();
            });
        });
    })(jQuery);
    </script>
    <?php
    return ob_get_clean();
} );

add_action( 'wp_ajax_ivydash_todo_add', function() {
    check_ajax_referer( 'ivydash-todo' );
    $text = isset( $_POST['text'] ) ? sanitize_text_field( wp_unslash( $_POST['text'] ) ) : '';
    $due  = isset( $_POST['due'] )  ? sanitize_text_field( wp_unslash( $_POST['due'] ) )  : '';
    if ( ! $text ) wp_send_json_error( 'Task text required.' );

    $user_id = get_current_user_id();
    $todos   = ivydash_get_todos( $user_id );
    $todos[] = [
        'id'   => uniqid( 'todo_', true ),
        'text' => $text,
        'due'  => $due,
        'done' => false,
    ];
    ivydash_save_todos( $user_id, $todos );
    wp_send_json_success();
} );

add_action( 'wp_ajax_ivydash_todo_toggle', function() {
    check_ajax_referer( 'ivydash-todo' );
    $id      = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
    $user_id = get_current_user_id();
    $todos   = ivydash_get_todos( $user_id );
    foreach ( $todos as &$t ) {
        if ( $t['id'] === $id ) $t['done'] = ! $t['done'];
    }
    unset( $t );
    ivydash_save_todos( $user_id, $todos );
    wp_send_json_success();
} );

add_action( 'wp_ajax_ivydash_todo_delete', function() {
    check_ajax_referer( 'ivydash-todo' );
    $id      = sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) );
    $user_id = get_current_user_id();
    $todos   = array_values( array_filter( ivydash_get_todos( $user_id ), function( $t ) use ( $id ) {
        return $t['id'] !== $id;
    } ) );
    ivydash_save_todos( $user_id, $todos );
    wp_send_json_success();
} );
