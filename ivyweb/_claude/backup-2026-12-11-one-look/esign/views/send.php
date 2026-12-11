<?php
/**
 * Send a Document — from a saved BoldSign template, or upload a one-off PDF
 * and place fields in BoldSign's editor (embedded on this page).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_esign_view_send(): void {
    // Step 2 of an upload: the BoldSign editor.
    $prepare = (int) ( $_GET['ive_prepare'] ?? 0 );
    if ( $prepare ) {
        $row = ivy_esign_get( $prepare );
        $url = get_transient( 'ivy_esign_prep_' . $prepare . '_' . get_current_user_id() );
        if ( ! $row || ! $url || (int) $row['sent_by'] !== get_current_user_id() ) {
            echo '<div class="ive-notice ive-notice-error">That editor session has expired. Start the send again.</div>';
            echo '<a class="ive-btn" href="' . esc_url( ivy_esign_url( 'send', [ 'ive_mode' => 'upload' ] ) ) . '">Back to Send</a>';
            return;
        }
        echo '<p class="ive-intro">Drag signature, date and any other fields onto the document, then click <strong>Send</strong> in the editor.</p>';
        ivy_esign_frame(
            $url,
            $row['title'] . ' → ' . $row['recipient_name'] . ' <' . $row['recipient_email'] . '>',
            ivy_esign_action_url( 'ivy_esign_prepared', [ 'id' => $prepare ], 'ivy_esign_prepared_' . $prepare ),
            ivy_esign_url( 'send', [ 'ive_mode' => 'upload' ] ),
            'Clicked Send? Finish'
        );
        return;
    }

    $mode      = ( $_GET['ive_mode'] ?? '' ) === 'upload' ? 'upload' : 'template';
    $preTpl    = sanitize_text_field( wp_unslash( $_GET['ive_template'] ?? '' ) );
    $templates = [];
    $tplErr    = '';
    if ( ivy_esign_enabled() && $mode === 'template' ) {
        $list = get_transient( 'ivy_esign_tpl_cache' );
        if ( ! is_array( $list ) ) {
            $res = ivy_esign_list_templates();
            if ( $res['ok'] ) {
                $list = $res['templates'];
                set_transient( 'ivy_esign_tpl_cache', $list, 5 * MINUTE_IN_SECONDS );
            } else {
                $tplErr = $res['error'];
                $list   = [];
            }
        }
        $templates = $list;
    }
    $payIds = ivy_esign_payment_templates();
    ?>
    <h2>Send a Document</h2>
    <p class="ive-intro">For anything other than the EFT authorization: a saved template, or a one-off PDF where you place the fields yourself.</p>
    <div class="ive-inline" style="margin-bottom:12px">
        <a class="ive-btn <?php echo $mode === 'template' ? 'ive-btn-primary' : ''; ?>" href="<?php echo esc_url( ivy_esign_url( 'send' ) ); ?>">From a template</a>
        <a class="ive-btn <?php echo $mode === 'upload' ? 'ive-btn-primary' : ''; ?>" href="<?php echo esc_url( ivy_esign_url( 'send', [ 'ive_mode' => 'upload' ] ) ); ?>">Upload a PDF</a>
    </div>

    <div class="ive-card">
    <form method="post" action="<?php echo esc_url( ivy_esign_post_url() ); ?>" enctype="multipart/form-data" id="ive-send-form">
        <input type="hidden" name="action" value="ivy_esign_send">
        <input type="hidden" name="mode" value="<?php echo esc_attr( $mode ); ?>">
        <?php echo ivy_esign_base_field(); // phpcs:ignore ?>
        <?php wp_nonce_field( 'ivy_esign_send' ); ?>

        <?php if ( $mode === 'template' ) : ?>
            <?php if ( $tplErr ) : ?>
                <div class="ive-notice ive-notice-error"><?php echo esc_html( $tplErr ); ?></div>
            <?php elseif ( ! $templates && ivy_esign_enabled() ) : ?>
                <div class="ive-notice ive-notice-info">No templates yet.
                    <?php if ( current_user_can( 'ivy_esign_manage' ) ) : ?><a href="<?php echo esc_url( ivy_esign_url( 'templates' ) ); ?>">Create one</a>, or<?php endif; ?>
                    <a href="<?php echo esc_url( ivy_esign_url( 'send', [ 'ive_mode' => 'upload' ] ) ); ?>">upload a PDF</a> instead.</div>
            <?php endif; ?>
            <div class="ive-fld">
                <label for="ive-tpl">Template</label>
                <select name="template_id" id="ive-tpl" required>
                    <option value="">— Choose a template —</option>
                    <?php foreach ( $templates as $t ) : $isPay = in_array( $t['id'], $payIds, true ); ?>
                        <option value="<?php echo esc_attr( $t['id'] ); ?>"
                                data-roles="<?php echo esc_attr( wp_json_encode( $t['roles'] ?: [ 'Signer' ] ) ); ?>"
                                data-title="<?php echo esc_attr( $t['name'] ); ?>"
                                data-payment="<?php echo $isPay ? '1' : '0'; ?>"
                                <?php selected( $preTpl, $t['id'] ); ?>>
                            <?php echo esc_html( $t['name'] . ( $isPay ? '  (payment info)' : '' ) ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php else : ?>
            <div class="ive-fld">
                <label for="ive-pdf">PDF</label>
                <input type="file" name="pdf" id="ive-pdf" accept="application/pdf" required>
                <div class="ive-hint">Next step: place signature and other fields in BoldSign's editor, then Send.</div>
            </div>
        <?php endif; ?>

        <div class="ive-fld">
            <label for="ive-title">Document title</label>
            <input type="text" name="title" id="ive-title" required placeholder="e.g. TrashFlow Agreement — Acme Hauling">
            <div class="ive-hint">The signer sees this in the email subject and on the signing page.</div>
        </div>

        <div id="ive-recipients">
            <div class="ive-grid ive-recipient">
                <div class="ive-fld"><label><span class="ive-role-label">Signer</span> name</label><input type="text" name="recipients[0][name]" required></div>
                <div class="ive-fld"><label><span class="ive-role-label">Signer</span> email</label><input type="email" name="recipients[0][email]" required></div>
            </div>
        </div>

        <div class="ive-fld">
            <label for="ive-message">Message to the signer <span class="ive-hint">(optional)</span></label>
            <textarea name="message" id="ive-message" placeholder="Shown in BoldSign's email and on the signing page."></textarea>
        </div>

        <div class="ive-fld" id="ive-cc-wrap">
            <label for="ive-cc">CC <span class="ive-hint">(optional — comma separated)</span></label>
            <input type="text" name="cc" id="ive-cc" placeholder="you@ivycomputer.com">
            <div class="ive-hint">CC'd people get BoldSign's emails, including the completed signed PDF.</div>
        </div>

        <div class="ive-fld ive-pay">
            <label class="ive-check" style="font-weight:600;margin:0">
                <input type="checkbox" name="contains_payment" id="ive-pay" value="1">
                This document collects payment information (card / bank details)
            </label>
            <div class="ive-hint">When checked: only billing can download the signed copy, you'll get a "signed" notice without the PDF,
                and CCs are turned off (BoldSign would email them the filled-in document).</div>
        </div>

        <div class="ive-fld">
            <label for="ive-note">Internal note <span class="ive-hint">(optional, History only)</span></label>
            <input type="text" name="note" id="ive-note">
        </div>

        <button type="submit" class="ive-btn ive-btn-primary" id="ive-submit" <?php disabled( ! ivy_esign_enabled() ); ?>>
            <?php echo $mode === 'upload' ? 'Next: place fields &rarr;' : 'Send for signature'; ?>
        </button>
    </form>
    </div>
    <script>
    (function () {
        var form = document.getElementById('ive-send-form'), tpl = document.getElementById('ive-tpl'),
            title = document.getElementById('ive-title'), wrap = document.getElementById('ive-recipients'),
            pay = document.getElementById('ive-pay'), cc = document.getElementById('ive-cc'),
            ccWrap = document.getElementById('ive-cc-wrap'), lastAutoTitle = '';
        function syncPay(locked) {
            if (locked) pay.checked = true;
            pay.disabled = !!locked;
            cc.disabled = pay.checked;
            if (pay.checked) cc.value = '';
            ccWrap.style.opacity = pay.checked ? .5 : 1;
        }
        pay.addEventListener('change', function () { syncPay(false); });
        function buildRecipients(roles) {
            var rows = wrap.querySelectorAll('.ive-recipient'), first = rows[0];
            for (var r = 1; r < rows.length; r++) rows[r].remove();
            roles.forEach(function (role, i) {
                var row = i ? first.cloneNode(true) : first;
                row.querySelectorAll('.ive-role-label').forEach(function (l) { l.textContent = role || 'Signer'; });
                row.querySelectorAll('input').forEach(function (inp) {
                    inp.name = inp.name.replace(/recipients\[\d+\]/, 'recipients[' + i + ']');
                    if (i) inp.value = '';
                });
                if (i) wrap.appendChild(row);
            });
        }
        if (tpl) {
            tpl.addEventListener('change', function () {
                var o = tpl.options[tpl.selectedIndex], roles = ['Signer'];
                try { roles = JSON.parse(o.dataset.roles || '["Signer"]'); } catch (x) {}
                buildRecipients(roles.length ? roles : ['Signer']);
                if (title.value === '' || title.value === lastAutoTitle) { title.value = o.dataset.title || ''; lastAutoTitle = title.value; }
                syncPay(o.dataset.payment === '1');
            });
            if (tpl.value) tpl.dispatchEvent(new Event('change'));
        }
        form.addEventListener('submit', function () {
            pay.disabled = false;
            var b = document.getElementById('ive-submit');
            setTimeout(function () { b.disabled = true; b.textContent = 'Working…'; }, 0);
        });
        syncPay(false);
    })();
    </script>
    <?php
}

add_action( 'admin_post_ivy_esign_send', function () {
    if ( ! current_user_can( 'ivy_esign_send' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_send' );

    $mode    = ( $_POST['mode'] ?? '' ) === 'upload' ? 'upload' : 'template';
    $back    = $mode === 'upload' ? [ 'ive_mode' => 'upload' ] : [];
    $title   = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
    $message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
    $note    = sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) );
    $tplId   = sanitize_text_field( wp_unslash( $_POST['template_id'] ?? '' ) );
    $payment = ! empty( $_POST['contains_payment'] ) || ( $mode === 'template' && ivy_esign_template_is_payment( $tplId ) );

    $recipients = [];
    foreach ( (array) ( $_POST['recipients'] ?? [] ) as $r ) {
        $name  = sanitize_text_field( wp_unslash( $r['name'] ?? '' ) );
        $email = sanitize_email( wp_unslash( $r['email'] ?? '' ) );
        if ( $name === '' || ! is_email( $email ) ) ivy_esign_go( 'send', $back, '', 'Every signer needs a name and a valid email.' );
        $recipients[] = [ 'name' => $name, 'email' => $email ];
    }
    if ( ! $recipients ) ivy_esign_go( 'send', $back, '', 'Add who should sign.' );
    if ( $title === '' )  ivy_esign_go( 'send', $back, '', 'Document title is required.' );

    $cc = [];
    if ( ! $payment ) {
        foreach ( preg_split( '/[\s,;]+/', (string) wp_unslash( $_POST['cc'] ?? '' ) ) as $e ) {
            $e = sanitize_email( $e );
            if ( $e !== '' && is_email( $e ) ) $cc[] = $e;
        }
    }

    $base = [
        'title'            => $title,
        'recipient_name'   => implode( ', ', array_column( $recipients, 'name' ) ),
        'recipient_email'  => implode( ', ', array_column( $recipients, 'email' ) ),
        'cc_emails'        => $cc ? implode( ', ', $cc ) : null,
        'message'          => $message ?: null,
        'note'             => $note ?: null,
        'contains_payment' => $payment ? 1 : 0,
    ];

    if ( $mode === 'template' ) {
        if ( $tplId === '' ) ivy_esign_go( 'send', $back, '', 'Choose a template.' );
        $tpl = ivy_esign_get_template( $tplId );
        if ( ! $tpl['ok'] ) ivy_esign_go( 'send', $back, '', 'Could not load template: ' . $tpl['error'] );
        $roles = $tpl['roles'] ?: [ [ 'name' => 'Signer', 'index' => 1 ] ];
        if ( count( $recipients ) !== count( $roles ) ) {
            ivy_esign_go( 'send', [ 'ive_template' => $tplId ], '', 'This template has ' . count( $roles ) . ' signer role(s) — fill in each one.' );
        }
        foreach ( $recipients as $i => &$r ) $r['roleIndex'] = $roles[ $i ]['index'];
        unset( $r );

        $res = ivy_esign_send_template( $tplId, $recipients, $title, $message, $cc );
        if ( ! $res['ok'] ) ivy_esign_go( 'send', [ 'ive_template' => $tplId ], '', $res['error'] );

        ivy_esign_insert( $base + [ 'document_id' => $res['documentId'], 'template_id' => $tplId, 'doc_type' => 'template' ] );
        ivy_esign_go( 'history', [], 'Sent "' . $title . '" to ' . $base['recipient_name'] . '. BoldSign is emailing the signing link now.' );
    }

    if ( count( $recipients ) !== 1 ) ivy_esign_go( 'send', $back, '', 'Uploads go to one signer.' );
    $pdfErr = ivy_esign_validate_pdf( $_FILES['pdf'] ?? null );
    if ( $pdfErr !== '' ) ivy_esign_go( 'send', $back, '', $pdfErr );

    $path = ivy_esign_stash_upload( $_FILES['pdf'] );
    $res  = ivy_esign_create_embedded_request( $title, $message, $recipients[0]['name'], $recipients[0]['email'], $path, $cc );
    ivy_esign_unstash( $path );
    if ( ! $res['ok'] ) ivy_esign_go( 'send', $back, '', $res['error'] );

    $id = ivy_esign_insert( $base + [ 'document_id' => $res['documentId'], 'status' => 'draft', 'doc_type' => 'document' ] );
    set_transient( 'ivy_esign_prep_' . $id . '_' . get_current_user_id(), $res['sendUrl'], 8 * HOUR_IN_SECONDS );
    ivy_esign_go( 'send', [ 'ive_prepare' => (string) $id ] );
} );

/** After Send inside the embedded editor. */
add_action( 'admin_post_ivy_esign_prepared', function () {
    $id = (int) ( $_GET['id'] ?? 0 );
    if ( ! current_user_can( 'ivy_esign_send' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_prepared_' . $id );
    $row = ivy_esign_get( $id );
    if ( ! $row || (int) $row['sent_by'] !== get_current_user_id() ) wp_die( 'Not found.' );

    $status = '';
    for ( $i = 0; $i < 5; $i++ ) {
        $p      = ivy_esign_document_properties( $row['document_id'] );
        $status = $p['ok'] ? $p['status'] : '';
        if ( $status !== '' && $status !== 'draft' ) break;
        sleep( 1 );
    }
    if ( $status === 'draft' || $status === '' ) {
        ivy_esign_go( 'send', [ 'ive_prepare' => (string) $id ], '', 'BoldSign still has this as a draft — click Send inside the editor first.' );
    }
    ivy_esign_update( $id, [ 'status' => $status, 'sent_at' => ivy_esign_now() ] );
    delete_transient( 'ivy_esign_prep_' . $id . '_' . get_current_user_id() );
    ivy_esign_go( 'history', [], 'Sent "' . $row['title'] . '" to ' . $row['recipient_name'] . '. BoldSign is emailing the signing link now.' );
} );
