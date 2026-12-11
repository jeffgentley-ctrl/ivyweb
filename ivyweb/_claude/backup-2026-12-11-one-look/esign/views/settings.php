<?php
/**
 * Settings (manage_options, wp-admin only).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function ivy_esign_view_settings(): void {
    $s        = ivy_esign_settings();
    $constKey = defined( 'IVY_BOLDSIGN_API_KEY' ) && IVY_BOLDSIGN_API_KEY;
    $brands   = null;
    if ( ivy_esign_enabled() ) {
        $b = ivy_esign_list_brands();
        if ( $b['ok'] ) $brands = $b['brands'];
    }
    $front = (string) get_option( 'ivy_esign_front_url', '' );
    $hlOk  = defined( 'IVYWEB_DB_CREDENTIALS' ) && ! empty( IVYWEB_DB_CREDENTIALS['holdlist']['host'] );
    ?>
    <h2>Settings</h2>
    <form method="post" action="<?php echo esc_url( ivy_esign_post_url() ); ?>">
        <input type="hidden" name="action" value="ivy_esign_settings">
        <?php echo ivy_esign_base_field(); // phpcs:ignore ?>
        <?php wp_nonce_field( 'ivy_esign_settings' ); ?>

        <div class="ive-card">
            <h3>BoldSign connection</h3>
            <div class="ive-fld">
                <label for="ive-key">API key</label>
                <?php if ( $constKey ) : ?>
                    <p>Set in <code>wp-config.php</code> (<code>IVY_BOLDSIGN_API_KEY</code>).</p>
                <?php else : ?>
                    <input type="password" name="api_key" id="ive-key" autocomplete="new-password"
                           placeholder="<?php echo $s['api_key'] !== '' ? esc_attr( 'saved (…' . substr( $s['api_key'], -4 ) . ') — leave blank to keep' ) : 'Paste key'; ?>">
                    <div class="ive-hint">BoldSign → API → API Key. Use a sandbox key while testing; swap for the live key when ready.</div>
                <?php endif; ?>
            </div>
            <div class="ive-fld">
                <label for="ive-brand">Brand</label>
                <?php if ( is_array( $brands ) && $brands ) : ?>
                    <select name="brand_id" id="ive-brand">
                        <option value="">BoldSign default</option>
                        <?php foreach ( $brands as $b ) : ?>
                            <option value="<?php echo esc_attr( $b['id'] ); ?>" <?php selected( $s['brand_id'], $b['id'] ); ?>><?php echo esc_html( $b['name'] ); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else : ?>
                    <input type="text" name="brand_id" id="ive-brand" value="<?php echo esc_attr( $s['brand_id'] ); ?>" placeholder="Brand ID (optional)">
                <?php endif; ?>
                <div class="ive-hint">Logo, colors and sender name on BoldSign's emails and signing page. Create one in BoldSign → Branding.</div>
            </div>
            <?php if ( ivy_esign_enabled() ) : ?>
                <a class="ive-btn" href="<?php echo esc_url( ivy_esign_action_url( 'ivy_esign_test', [], 'ivy_esign_test' ) ); ?>">Test connection</a>
            <?php endif; ?>
        </div>

        <div class="ive-card">
            <h3>EFT authorization</h3>
            <div class="ive-fld">
                <label>Payment methods a customer can use (default)</label>
                <select name="max_methods" style="max-width:200px">
                    <?php for ( $i = 1; $i <= 4; $i++ ) : ?><option value="<?php echo $i; ?>" <?php selected( (int) $s['max_methods'], $i ); ?>><?php echo $i; ?></option><?php endfor; ?>
                </select>
                <div class="ive-hint">Reps can change it per send. Each extra method adds space for one more on page 2.</div>
            </div>
            <label class="ive-check"><input type="checkbox" name="enforce_services" value="1" <?php checked( $s['enforce_services'] ); ?>>
                Require each service to be on exactly one payment method (BoldSign checks this before the customer can finish)</label>
            <div class="ive-hint">Hold List: <?php echo $hlOk ? 'connected through IVYWEB_DB_CREDENTIALS in wp-config.php.' : '<strong>not set up</strong> — add the \'holdlist\' entry to IVYWEB_DB_CREDENTIALS in wp-config.php (same as the quote builder). Reps can still type details in.'; // phpcs:ignore ?></div>
        </div>

        <div class="ive-card">
            <h3>Purchase agreement</h3>
            <p class="ive-hint">Page 1 is the quote (its own terms included); page 2 lists the monthly services with a &ldquo;Paid by payment method #&rdquo; box for each. The payment form and signature come from the BoldSign template &ldquo;EFT Authorization&rdquo;, added when sending. Sales can add a message for the customer on page 2 when they mark a quote accepted.</p>
            <div class="ive-fld">
                <label>Email the agreement to these people when a quote is accepted</label>
                <?php
                $picked = array_map( 'intval', (array) $s['agreement_notify_users'] );
                $people = get_users( [ 'orderby' => 'display_name', 'fields' => [ 'ID', 'display_name', 'user_email' ] ] );
                ?>
                <div style="max-height:220px;overflow:auto;border:1px solid #dcdcde;border-radius:6px;padding:6px 10px;background:#fff">
                    <?php foreach ( $people as $u ) : ?>
                        <label class="ive-check" style="display:block;margin:3px 0"><input type="checkbox" name="agreement_notify_users[]" value="<?php echo (int) $u->ID; ?>" <?php checked( in_array( (int) $u->ID, $picked, true ) ); ?>>
                            <?php echo esc_html( $u->display_name ); ?> <span class="ive-hint">(<?php echo esc_html( $u->user_email ); ?>)</span></label>
                    <?php endforeach; ?>
                </div>
                <div class="ive-hint">Only the people ticked here get the email. Sales can untick the email when they mark a quote accepted (handy while testing).</div>
            </div>
            <div class="ive-fld">
                <label for="ive-agnotify">Other addresses <span class="ive-hint">(optional, separate with commas)</span></label>
                <input type="text" name="agreement_notify" id="ive-agnotify" value="<?php echo esc_attr( $s['agreement_notify'] ); ?>" placeholder="admin@ivycomputer.com">
                <div class="ive-hint">For people without an IvyWeb login, or a shared mailbox.</div>
                <div class="ive-hint">Who can see every agreement and mark them sent/signed is separate: the <code>ivy_esign_agreements</code> capability (Users → Access Control). Sales see their own.</div>
            </div>
        </div>

        <div class="ive-card">
            <h3>Sending</h3>
            <div class="ive-grid">
                <div class="ive-fld">
                    <label>Link expires after (days)</label>
                    <input type="number" name="expiry_days" min="1" max="180" value="<?php echo (int) $s['expiry_days']; ?>">
                </div>
                <div class="ive-fld">
                    <label>Automatic reminders</label>
                    <label class="ive-check"><input type="checkbox" name="auto_reminder" value="1" <?php checked( $s['auto_reminder'] ); ?>>
                        every <input type="number" name="reminder_days" min="1" max="30" style="width:64px" value="<?php echo (int) $s['reminder_days']; ?>"> days (up to 3)</label>
                </div>
            </div>
            <label class="ive-check"><input type="checkbox" name="notify_sender" value="1" <?php checked( $s['notify_sender'] ); ?>> Email the sender when their document is signed</label>
        </div>

        <div class="ive-card">
            <h3>Payment information</h3>
            <p class="ive-hint">EFT authorizations and documents marked "payment info" can only be downloaded by people with the
               <code>ivy_esign_view_payment</code> capability (Users → Access Control). The rep who sent it sees the status only.</p>
            <div class="ive-fld">
                <label for="ive-payemail">Also email signed payment docs to</label>
                <input type="email" name="payment_email" id="ive-payemail" value="<?php echo esc_attr( $s['payment_email'] ); ?>" placeholder="billing@ivycomputer.com (optional)">
                <div class="ive-hint">Leave blank to keep them in BoldSign only (billing downloads from History). Only use a mailbox restricted to billing.</div>
            </div>
        </div>

        <button class="ive-btn ive-btn-primary">Save settings</button>
    </form>

    <div class="ive-card" style="margin-top:14px">
        <h3>Front-end page &amp; status updates</h3>
        <p>Put <code>[ivy_esign]</code> on any ivyweb page for the full E-Sign screens, or <code>[ivy_esign view="eft"]</code> for just the EFT form.
           <?php echo $front ? 'Signed-notice emails link to <a href="' . esc_url( $front ) . '">' . esc_html( $front ) . '</a>.' : 'Signed-notice emails will link to that page once someone has opened it.'; // phpcs:ignore ?></p>
        <p>ivyweb isn't reachable from the internet, so BoldSign can't push updates. ivyweb checks every 10 minutes (WP-Cron) and whenever someone opens History.
            <?php $next = wp_next_scheduled( 'ivy_esign_sweep' ); echo $next ? 'Next check: ' . esc_html( human_time_diff( $next ) ) . ( $next > time() ? ' from now.' : ' ago (waiting for a page load).' ) : 'Not scheduled yet — it schedules on the next page load.'; ?></p>
    </div>
    <?php
}

add_action( 'admin_post_ivy_esign_settings', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_settings' );
    $s = ivy_esign_settings();

    $key = trim( (string) wp_unslash( $_POST['api_key'] ?? '' ) );
    if ( $key !== '' ) $s['api_key'] = sanitize_text_field( $key );
    $s['brand_id']         = sanitize_text_field( wp_unslash( $_POST['brand_id'] ?? '' ) );
    $s['expiry_days']      = max( 1, min( 180, (int) ( $_POST['expiry_days'] ?? 30 ) ) );
    $s['auto_reminder']    = empty( $_POST['auto_reminder'] ) ? 0 : 1;
    $s['reminder_days']    = max( 1, min( 30, (int) ( $_POST['reminder_days'] ?? 3 ) ) );
    $s['notify_sender']    = empty( $_POST['notify_sender'] ) ? 0 : 1;
    $s['max_methods']      = max( 1, min( 4, (int) ( $_POST['max_methods'] ?? 3 ) ) );
    $s['enforce_services'] = empty( $_POST['enforce_services'] ) ? 0 : 1;
    $an = [];
    foreach ( preg_split( '/[,;\s]+/', (string) wp_unslash( $_POST['agreement_notify'] ?? '' ) ) as $e ) {
        $e = sanitize_email( $e );
        if ( is_email( $e ) ) $an[] = $e;
    }
    $s['agreement_notify']       = implode( ', ', array_unique( $an ) );
    $s['agreement_notify_users'] = array_values( array_filter( array_map( 'intval', (array) ( $_POST['agreement_notify_users'] ?? [] ) ) ) );
    $pe = sanitize_email( wp_unslash( $_POST['payment_email'] ?? '' ) );
    $s['payment_email'] = is_email( $pe ) ? $pe : '';

    update_option( 'ivy_esign_settings', $s, false );
    delete_transient( 'ivy_esign_tpl_cache' );
    ivy_esign_go( 'settings', [], 'Settings saved.' );
} );

add_action( 'admin_post_ivy_esign_test', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.', 403 );
    check_admin_referer( 'ivy_esign_test' );
    $r = ivy_esign_list_templates( 1, 5 );
    $r['ok'] ? ivy_esign_go( 'settings', [], 'Connected to BoldSign.' ) : ivy_esign_go( 'settings', [], '', $r['error'] );
} );
