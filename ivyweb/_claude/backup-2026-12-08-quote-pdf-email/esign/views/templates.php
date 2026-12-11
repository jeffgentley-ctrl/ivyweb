<?php
/**
 * Templates — list BoldSign templates, create/edit them in the embedded
 * editor, and flag which ones collect payment info (flag lives in ivyweb).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_esign_view_templates(): void {
    $editorKey = sanitize_key( $_GET['ive_editor'] ?? '' );
    if ( $editorKey !== '' ) {
        $data = get_transient( 'ivy_esign_tpl_editor_' . $editorKey );
        if ( ! is_array( $data ) ) {
            echo '<div class="ive-notice ive-notice-error">That editor session expired.</div>';
            return;
        }
        echo '<p class="ive-intro">Place fields for each signer role, then click <strong>Save</strong> in the editor. '
           . 'Name roles clearly (e.g. "Customer", "Ivy") — the Send screen asks for a name and email per role.</p>';
        ivy_esign_frame(
            $data['url'],
            $data['title'],
            ivy_esign_url( 'templates', [ 'ive_msg' => 'Template saved.', 'ive_refresh' => '1' ] ),
            ivy_esign_url( 'templates' ),
            'Saved? Back to templates'
        );
        return;
    }

    if ( ! empty( $_GET['ive_refresh'] ) ) delete_transient( 'ivy_esign_tpl_cache' );
    $res       = ivy_esign_enabled() ? ivy_esign_list_templates() : [ 'ok' => true, 'templates' => [] ];
    $templates = $res['ok'] ? $res['templates'] : [];
    if ( $res['ok'] ) set_transient( 'ivy_esign_tpl_cache', $templates, 5 * MINUTE_IN_SECONDS );
    $payIds = ivy_esign_payment_templates();
    $post   = esc_url( ivy_esign_post_url() );
    $hidden = function ( string $do, string $tid = '', string $title = '' ) {
        echo '<input type="hidden" name="action" value="ivy_esign_tpl"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
           . '<input type="hidden" name="template_id" value="' . esc_attr( $tid ) . '"><input type="hidden" name="title" value="' . esc_attr( $title ) . '">'
           . ivy_esign_base_field(); // phpcs:ignore
        wp_nonce_field( 'ivy_esign_tpl' );
    };
    ?>
    <h2>Templates</h2>
    <p class="ive-intro">Documents with fields already placed — reps pick one and enter who signs. Mark any that collect card or bank details as <strong>payment info</strong>.
       (The EFT authorization is built by ivyweb and doesn't need a template.)</p>
    <?php if ( ! $res['ok'] ) : ?><div class="ive-notice ive-notice-error"><?php echo esc_html( $res['error'] ); ?></div><?php endif; ?>

    <div class="ive-tablewrap" style="max-width:1000px;margin-bottom:14px">
    <table class="ive-table">
        <thead><tr><th>Template</th><th>Signer roles</th><th>Payment info</th><th></th></tr></thead>
        <tbody>
        <?php if ( ! $templates ) : ?><tr><td colspan="4" class="ive-empty">No templates yet — create one below.</td></tr><?php endif; ?>
        <?php foreach ( $templates as $t ) : $isPay = in_array( $t['id'], $payIds, true ); ?>
            <tr>
                <td><strong><?php echo esc_html( $t['name'] ); ?></strong>
                    <?php if ( $t['description'] ) : ?><div class="ive-hint"><?php echo esc_html( $t['description'] ); ?></div><?php endif; ?></td>
                <td><?php echo esc_html( $t['roles'] ? implode( ', ', $t['roles'] ) : '—' ); ?></td>
                <td class="ive-actions">
                    <form method="post" action="<?php echo $post; ?>">
                        <?php $hidden( $isPay ? 'unflag' : 'flag', $t['id'] ); ?>
                        <?php if ( $isPay ) : ?>
                            <span class="ive-lock"><span class="dashicons dashicons-lock"></span> Yes</span>
                            <button class="ive-link" style="margin-left:6px">unmark</button>
                        <?php else : ?>
                            <button class="ive-btn ive-btn-sm">Mark as payment</button>
                        <?php endif; ?>
                    </form>
                </td>
                <td class="ive-actions">
                    <a class="ive-btn ive-btn-sm ive-btn-primary" href="<?php echo esc_url( ivy_esign_url( 'send', [ 'ive_template' => $t['id'] ] ) ); ?>">Send</a>
                    <form method="post" action="<?php echo $post; ?>"><?php $hidden( 'edit', $t['id'], $t['name'] ); ?><button class="ive-btn ive-btn-sm">Edit fields</button></form>
                    <form method="post" action="<?php echo $post; ?>" onsubmit="return confirm('Delete this template from BoldSign? Documents already sent are not affected.');">
                        <?php $hidden( 'delete', $t['id'] ); ?><button class="ive-btn ive-btn-sm ive-btn-danger">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <div class="ive-card" style="max-width:560px">
        <h3>New template</h3>
        <form method="post" action="<?php echo $post; ?>" enctype="multipart/form-data">
            <input type="hidden" name="action" value="ivy_esign_tpl"><input type="hidden" name="do" value="new">
            <?php echo ivy_esign_base_field(); // phpcs:ignore ?>
            <?php wp_nonce_field( 'ivy_esign_tpl' ); ?>
            <div class="ive-fld"><label>Template name</label><input type="text" name="title" required placeholder="e.g. TrashFlow SaaS Agreement"></div>
            <div class="ive-fld"><label>PDF</label><input type="file" name="pdf" accept="application/pdf" required></div>
            <label class="ive-check"><input type="checkbox" name="contains_payment" value="1"> Collects payment information</label>
            <button class="ive-btn ive-btn-primary" <?php disabled( ! ivy_esign_enabled() ); ?>>Next: place fields &rarr;</button>
        </form>
    </div>
    <?php
}

add_action( 'admin_post_ivy_esign_tpl', function () {
    if ( ! current_user_can( 'ivy_esign_manage' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_tpl' );
    $do  = sanitize_key( $_POST['do'] ?? '' );
    $tid = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) );
    delete_transient( 'ivy_esign_tpl_cache' );

    switch ( $do ) {
        case 'flag':
        case 'unflag':
            ivy_esign_set_template_payment( $tid, $do === 'flag' );
            ivy_esign_go( 'templates', [], $do === 'flag' ? 'Marked as collecting payment info.' : 'Payment flag removed.' );
            break;
        case 'delete':
            $r = ivy_esign_delete_template( $tid );
            if ( ! $r['ok'] ) ivy_esign_go( 'templates', [], '', $r['error'] );
            ivy_esign_set_template_payment( $tid, false );
            ivy_esign_go( 'templates', [], 'Template deleted.' );
            break;
        case 'edit':
            $r = ivy_esign_edit_template_url( $tid );
            if ( ! $r['ok'] ) ivy_esign_go( 'templates', [], '', $r['error'] );
            $key = strtolower( wp_generate_password( 12, false ) );
            set_transient( 'ivy_esign_tpl_editor_' . $key, [ 'url' => $r['url'], 'title' => sanitize_text_field( wp_unslash( $_POST['title'] ?? 'Template' ) ) ], HOUR_IN_SECONDS );
            ivy_esign_go( 'templates', [ 'ive_editor' => $key ] );
            break;
        case 'new':
            $title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
            if ( $title === '' ) ivy_esign_go( 'templates', [], '', 'Template name is required.' );
            $err = ivy_esign_validate_pdf( $_FILES['pdf'] ?? null );
            if ( $err !== '' ) ivy_esign_go( 'templates', [], '', $err );
            $path = ivy_esign_stash_upload( $_FILES['pdf'] );
            $r    = ivy_esign_create_embedded_template( $title, $path );
            ivy_esign_unstash( $path );
            if ( ! $r['ok'] ) ivy_esign_go( 'templates', [], '', $r['error'] );
            if ( ! empty( $_POST['contains_payment'] ) ) ivy_esign_set_template_payment( $r['templateId'], true );
            $key = strtolower( wp_generate_password( 12, false ) );
            set_transient( 'ivy_esign_tpl_editor_' . $key, [ 'url' => $r['url'], 'title' => $title ], HOUR_IN_SECONDS );
            ivy_esign_go( 'templates', [ 'ive_editor' => $key ] );
            break;
    }
    ivy_esign_go( 'templates' );
} );
