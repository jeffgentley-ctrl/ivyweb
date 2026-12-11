<?php
/**
 * EFT Authorization screen.
 *
 * Rep enters a Hold List ID → business, address, contacts and the customer's
 * monthly services fill in → adjust anything → Preview PDF / Send.
 * The customer chooses on BoldSign's signing page whether to split services
 * across more payment methods (see includes/eft.php).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_esign_view_eft(): void {
    $s        = ivy_esign_settings();
    $catalog  = ivy_esign_service_catalog();
    $hlId     = preg_replace( '/\D/', '', (string) wp_unslash( $_GET['ive_hl'] ?? '' ) );
    $quote    = ivy_esign_quote_prefill( (int) ( $_GET['ive_quote'] ?? 0 ) );
    if ( $quote && $hlId === '' ) $hlId = $quote['hl_id'];
    $draft    = ! empty( $_GET['ive_draft'] ) ? get_transient( 'ivy_esign_eft_draft_' . get_current_user_id() ) : null;
    $hl       = null;
    $v        = [
        'hl_id' => $hlId, 'business' => '', 'address' => '', 'signer_name' => '', 'signer_title' => '',
        'signer_email' => '', 'receipt_email' => '', 'services' => [], 'other' => [ '', '' ],
        'methods' => (int) $s['max_methods'], 'message' => '', 'note' => '', 'cc' => '',
    ];
    $contacts = [];

    if ( is_array( $draft ) ) {
        $v = array_merge( $v, $draft );
    } elseif ( $hlId !== '' ) {
        $hl = ivy_esign_hl_fetch( (int) $hlId );
        $v['hl_id'] = $hlId;
        if ( $hl['ok'] ) {
            $contacts          = $hl['contacts'];
            $first             = $contacts[0] ?? [ 'name' => '', 'title' => '', 'email' => '' ];
            $v['business']     = $hl['business'];
            $v['address']      = $hl['address'];
            $v['signer_name']  = $first['name'];
            $v['signer_title'] = $first['title'];
            $v['signer_email'] = $first['email'];
            $v['receipt_email'] = $hl['email'] ?: $first['email'];
            $v['services']     = $hl['services'];
        }
    }
    if ( ! is_array( $draft ) && $quote ) {
        // The quote decides the services; Hold List still supplies contacts/emails.
        foreach ( [ 'business', 'address', 'signer_name' ] as $k ) {
            if ( $quote[ $k ] !== '' && $v[ $k ] === '' ) $v[ $k ] = $quote[ $k ];
        }
        $v['services'] = $quote['services'];
        $v['note']     = 'From quote ' . $quote['quote_no'];
    }
    $loadUrlFields = ivy_esign_get_form_fields( 'eft' );
    ?>
    <h2>EFT Authorization</h2>
    <p class="ive-intro">Builds the "Authorization to pay by Electronic Funds Transfer" form from Hold List and sends it through BoldSign.
       The customer fills in their bank or card details on BoldSign's signing page, and can add more payment methods there if they
       want different services paid different ways. Only billing can open the signed copy.</p>

    <div class="ive-card">
        <h3>1. Customer</h3>
        <form method="get" action="<?php echo esc_url( strtok( ivy_esign_url( 'eft' ), '?' ) ); ?>" class="ive-inline">
            <?php echo $loadUrlFields; // phpcs:ignore -- escaped inside ?>
            <label class="ive-lbl" for="ive-hl" style="margin:0">Hold List ID</label>
            <input type="text" id="ive-hl" name="ive_hl" value="<?php echo esc_attr( $hlId ?: $v['hl_id'] ); ?>" inputmode="numeric" style="width:140px">
            <button class="ive-btn">Load from Hold List</button>
            <a class="ive-link" href="<?php echo esc_url( ivy_esign_url( 'eft' ) ); ?>">Clear</a>
        </form>
        <?php if ( $quote ) : ?>
            <div class="ive-notice ive-notice-info" style="margin:12px 0 0">Services filled in from quote <?php echo esc_html( $quote['quote_no'] ); ?> (<?php echo esc_html( $quote['business'] ); ?>).</div>
        <?php endif; ?>
        <?php if ( $hl && ! $hl['ok'] ) : ?>
            <div class="ive-notice ive-notice-error" style="margin:12px 0 0"><?php echo esc_html( $hl['error'] ); ?></div>
        <?php elseif ( $hl && $hl['notes'] ) : ?>
            <div class="ive-notice ive-notice-info" style="margin:12px 0 0"><?php echo esc_html( implode( ' ', $hl['notes'] ) ); ?></div>
        <?php elseif ( $hl ) : ?>
            <div class="ive-hint" style="margin-top:8px">Loaded <?php echo esc_html( $hl['business'] ); ?> — check everything below before sending.</div>
        <?php endif; ?>
    </div>

    <form method="post" action="<?php echo esc_url( ivy_esign_post_url() ); ?>" id="ive-eft-form">
        <?php echo ivy_esign_base_field(); // phpcs:ignore ?>
        <?php wp_nonce_field( 'ivy_esign_eft' ); ?>
        <input type="hidden" name="action" value="ivy_esign_eft_send" id="ive-eft-action">
        <input type="hidden" name="hl_id" value="<?php echo esc_attr( $v['hl_id'] ); ?>">

        <div class="ive-card">
            <h3>2. On the form</h3>
            <div class="ive-grid">
                <div class="ive-fld"><label>Business name</label><input type="text" name="business" required value="<?php echo esc_attr( $v['business'] ); ?>"></div>
                <div class="ive-fld"><label>Email for receipts <span class="ive-hint">(customer can change it)</span></label><input type="email" name="receipt_email" value="<?php echo esc_attr( $v['receipt_email'] ); ?>"></div>
                <div class="ive-fld"><label>Billing address</label><textarea name="address" rows="2"><?php echo esc_textarea( $v['address'] ); ?></textarea></div>
                <div class="ive-fld"><label>Customer #</label><input type="text" value="<?php echo esc_attr( $v['hl_id'] ?: '—' ); ?>" disabled></div>
            </div>
        </div>

        <div class="ive-card">
            <h3>3. Who signs</h3>
            <?php if ( $contacts ) : ?>
                <div class="ive-fld">
                    <label for="ive-contact">Hold List contact</label>
                    <select id="ive-contact">
                        <?php foreach ( $contacts as $c ) : ?>
                            <option data-name="<?php echo esc_attr( $c['name'] ); ?>" data-title="<?php echo esc_attr( $c['title'] ); ?>" data-email="<?php echo esc_attr( $c['email'] ); ?>">
                                <?php echo esc_html( $c['name'] . ( $c['title'] ? ' — ' . $c['title'] : '' ) . ( $c['email'] ? ' (' . $c['email'] . ')' : '' ) ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="ive-grid">
                <div class="ive-fld"><label>Name</label><input type="text" name="signer_name" id="ive-sname" required value="<?php echo esc_attr( $v['signer_name'] ); ?>"></div>
                <div class="ive-fld"><label>Email <span class="ive-hint">(BoldSign sends the signing link here)</span></label><input type="email" name="signer_email" id="ive-semail" required value="<?php echo esc_attr( $v['signer_email'] ); ?>"></div>
                <div class="ive-fld"><label>Title <span class="ive-hint">(pre-filled on the form, they can change it)</span></label><input type="text" name="signer_title" id="ive-stitle" value="<?php echo esc_attr( $v['signer_title'] ); ?>"></div>
            </div>
        </div>

        <div class="ive-card">
            <h3>4. Monthly services on this authorization</h3>
            <div class="ive-grid-3">
                <?php foreach ( $catalog as $key => $label ) : ?>
                    <label class="ive-check"><input type="checkbox" name="services[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $v['services'], true ) ); ?>> <?php echo esc_html( $label ); ?></label>
                <?php endforeach; ?>
            </div>
            <div class="ive-grid" style="margin-top:8px">
                <div class="ive-fld"><label>Other service</label><input type="text" name="other[]" value="<?php echo esc_attr( $v['other'][0] ?? '' ); ?>"></div>
                <div class="ive-fld"><label>Other service</label><input type="text" name="other[]" value="<?php echo esc_attr( $v['other'][1] ?? '' ); ?>"></div>
            </div>
            <div class="ive-fld" style="max-width:420px">
                <label>Payment methods the customer can use</label>
                <select name="methods">
                    <?php for ( $i = 1; $i <= 4; $i++ ) : ?>
                        <option value="<?php echo $i; ?>" <?php selected( (int) $v['methods'], $i ); ?>><?php echo $i === 1 ? '1 (one method for everything)' : "Up to $i (customer can add more)"; ?></option>
                    <?php endfor; ?>
                </select>
                <div class="ive-hint">Payment Method 1 starts with every service ticked. If the customer adds another method they move services to it; BoldSign makes sure each service ends up on exactly one.</div>
            </div>
        </div>

        <div class="ive-card">
            <h3>5. Send</h3>
            <div class="ive-fld"><label>Message to the customer <span class="ive-hint">(optional — in BoldSign's email)</span></label>
                <textarea name="message" placeholder="Please fill in your payment details and sign. Thank you!"><?php echo esc_textarea( $v['message'] ); ?></textarea></div>
            <div class="ive-fld"><label>Internal note <span class="ive-hint">(optional, History only)</span></label><input type="text" name="note" value="<?php echo esc_attr( $v['note'] ); ?>"></div>
            <div class="ive-pay ive-hint" style="margin-bottom:14px">
                <span class="dashicons dashicons-lock"></span> This form collects payment information: no CCs, you'll get a "signed" notice without the PDF,
                and only billing can download the signed copy.
            </div>
            <div class="ive-inline">
                <button type="submit" class="ive-btn" id="ive-preview" formtarget="_blank">Preview PDF</button>
                <button type="submit" class="ive-btn ive-btn-primary" id="ive-send" <?php disabled( ! ivy_esign_enabled() ); ?>>Send for signature</button>
            </div>
        </div>
    </form>
    <script>
    (function () {
        var f = document.getElementById('ive-eft-form'), act = document.getElementById('ive-eft-action'), sel = document.getElementById('ive-contact');
        document.getElementById('ive-preview').addEventListener('click', function () { act.value = 'ivy_esign_eft_preview'; });
        document.getElementById('ive-send').addEventListener('click', function () { act.value = 'ivy_esign_eft_send'; });
        f.addEventListener('submit', function () {
            if (act.value !== 'ivy_esign_eft_send') return;
            var b = document.getElementById('ive-send');
            setTimeout(function () { b.disabled = true; b.textContent = 'Sending…'; }, 0);
        });
        if (sel) sel.addEventListener('change', function () {
            var o = sel.options[sel.selectedIndex];
            document.getElementById('ive-sname').value = o.dataset.name || '';
            document.getElementById('ive-stitle').value = o.dataset.title || '';
            document.getElementById('ive-semail').value = o.dataset.email || '';
        });
    })();
    </script>
    <?php
    if ( is_array( $draft ) ) delete_transient( 'ivy_esign_eft_draft_' . get_current_user_id() );
}

/** Clean the posted EFT form. */
function ivy_esign_eft_input(): array {
    $catalog  = ivy_esign_service_catalog();
    $picked   = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $_POST['services'] ?? [] ) ), array_keys( $catalog ) ) );
    $other    = array_map( fn( $o ) => sanitize_text_field( wp_unslash( $o ) ), (array) ( $_POST['other'] ?? [] ) );
    return [
        'hl_id'         => preg_replace( '/\D/', '', (string) wp_unslash( $_POST['hl_id'] ?? '' ) ),
        'business'      => sanitize_text_field( wp_unslash( $_POST['business'] ?? '' ) ),
        'address'       => sanitize_textarea_field( wp_unslash( $_POST['address'] ?? '' ) ),
        'receipt_email' => sanitize_email( wp_unslash( $_POST['receipt_email'] ?? '' ) ),
        'signer_name'   => sanitize_text_field( wp_unslash( $_POST['signer_name'] ?? '' ) ),
        'signer_title'  => sanitize_text_field( wp_unslash( $_POST['signer_title'] ?? '' ) ),
        'signer_email'  => sanitize_email( wp_unslash( $_POST['signer_email'] ?? '' ) ),
        'services'      => $picked,
        'other'         => array_slice( array_pad( $other, 2, '' ), 0, 2 ),
        'methods'       => max( 1, min( 4, (int) ( $_POST['methods'] ?? 1 ) ) ),
        'message'       => sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ),
        'note'          => sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ),
    ];
}

/** Input → the array ivy_esign_eft_build() expects. */
function ivy_esign_eft_doc( array $in ): array {
    $catalog = ivy_esign_service_catalog();
    $labels  = array_map( fn( $k ) => $catalog[ $k ], $in['services'] );
    foreach ( $in['other'] as $o ) if ( $o !== '' ) $labels[] = $o;
    return [
        'business'      => $in['business'],
        'address'       => $in['address'],
        'hl_id'         => $in['hl_id'],
        'contact_name'  => $in['signer_name'],
        'contact_title' => $in['signer_title'],
        'receipt_email' => $in['receipt_email'],
        'services'      => $labels,
        'methods'       => $in['methods'],
        'enforce'       => (bool) ivy_esign_setting( 'enforce_services' ),
    ];
}

add_action( 'admin_post_ivy_esign_eft_preview', function () {
    if ( ! current_user_can( 'ivy_esign_send' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_eft' );
    $built = ivy_esign_eft_build( ivy_esign_eft_doc( ivy_esign_eft_input() ) );
    nocache_headers();
    header( 'Content-Type: application/pdf' );
    header( 'Content-Disposition: inline; filename="EFT-authorization-preview.pdf"' );
    echo $built['pdf']; // phpcs:ignore
    exit;
} );

add_action( 'admin_post_ivy_esign_eft_send', function () {
    if ( ! current_user_can( 'ivy_esign_send' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_eft' );
    $in  = ivy_esign_eft_input();
    $doc = ivy_esign_eft_doc( $in );

    $err = '';
    if ( $in['business'] === '' )                                  $err = 'Business name is required.';
    elseif ( $in['signer_name'] === '' )                           $err = 'Who signs? Enter their name.';
    elseif ( ! is_email( $in['signer_email'] ) )                   $err = 'Enter a valid email for the signer.';
    elseif ( ! $doc['services'] )                                  $err = 'Pick at least one monthly service.';
    elseif ( $in['receipt_email'] !== '' && ! is_email( $in['receipt_email'] ) ) $err = 'Email for receipts isn\'t valid.';
    if ( $err !== '' ) {
        set_transient( 'ivy_esign_eft_draft_' . get_current_user_id(), $in, 15 * MINUTE_IN_SECONDS );
        ivy_esign_go( 'eft', [ 'ive_draft' => '1' ], '', $err );
    }

    $built = ivy_esign_eft_build( $doc );
    $title = 'Authorization to pay by EFT — ' . $in['business'];
    $res   = ivy_esign_send_built( $title, $in['message'], $in['signer_name'], $in['signer_email'], $built );
    if ( ! $res['ok'] ) {
        set_transient( 'ivy_esign_eft_draft_' . get_current_user_id(), $in, 15 * MINUTE_IN_SECONDS );
        ivy_esign_go( 'eft', [ 'ive_draft' => '1' ], '', $res['error'] );
    }

    ivy_esign_insert( [
        'document_id'      => $res['documentId'],
        'doc_type'         => 'eft',
        'hl_id'            => $in['hl_id'] ?: null,
        'title'            => $title,
        'recipient_name'   => $in['signer_name'],
        'recipient_email'  => $in['signer_email'],
        'message'          => $in['message'] ?: null,
        'note'             => $in['note'] ?: null,
        'contains_payment' => 1,
    ] );
    ivy_esign_go( 'history', [], 'EFT authorization sent to ' . $in['signer_name'] . ' <' . $in['signer_email'] . '>. BoldSign is emailing the signing link now.' );
} );

/**
 * Pre-fill from a saved TF quote (quote builder in IvyWeb), if that plugin
 * is active and the user can see the quote.
 *
 * @return array{hl_id:string,business:string,address:string,signer_name:string,services:array,quote_no:string}|null
 */
function ivy_esign_quote_prefill( int $quoteId ): ?array {
    if ( $quoteId <= 0 || ! function_exists( 'tfqb_get_quote' ) || ! function_exists( 'tfqb_user_can_view_quote' ) ) return null;
    if ( ! tfqb_user_can_view_quote( $quoteId ) ) return null;
    $rec = tfqb_get_quote( $quoteId );
    if ( ! $rec ) return null;
    $map = ivy_esign_quote_column_map();
    $services = [];
    foreach ( (array) ( $rec['quote']['lines'] ?? [] ) as $line ) {
        $col = (string) ( $line['column'] ?? '' );
        if ( isset( $map[ $col ] ) && (int) ( $line['line_cents'] ?? 0 ) > 0 ) $services[] = $map[ $col ];
    }
    return [
        'hl_id'       => preg_replace( '/\D/', '', (string) ( $rec['inputs']['customer_id'] ?? '' ) ),
        'business'    => (string) ( $rec['meta']['business_name'] ?? '' ),
        'address'     => (string) ( $rec['meta']['address'] ?? '' ),
        'signer_name' => (string) ( $rec['meta']['contact_name'] ?? '' ),
        'services'    => array_values( array_unique( $services ) ),
        'quote_no'    => (string) ( $rec['meta']['quote_no'] ?? '' ),
    ];
}

/** "Send EFT authorization" button on saved quotes (needs the tfqb_quote_view_actions hook in the quote builder). */
add_action( 'tfqb_quote_view_actions', function ( $quoteId ) {
    // Only once the API is connected; until then the agreement + the BoldSign "EFT Authorization" template carry the payment form.
    if ( ! current_user_can( 'ivy_esign_send' ) || ! ivy_esign_enabled() ) return;
    $front = (string) get_option( 'ivy_esign_front_url', '' );
    $url   = $front !== ''
        ? add_query_arg( [ 'ive_view' => 'eft', 'ive_quote' => (int) $quoteId ], $front )
        : add_query_arg( [ 'page' => 'ivy-esign-eft', 'ive_quote' => (int) $quoteId ], admin_url( 'admin.php' ) );
    // A quiet aside under the agreement card (tf-ui.css), not another button in the header.
    echo '<div class="tf-aside"><span>BoldSign API is on: you can also send the payment form by itself.</span> <a class="tf-btn tf-btn-sm" href="' . esc_url( $url ) . '">Send EFT authorization</a></div>';
}, 20 );
