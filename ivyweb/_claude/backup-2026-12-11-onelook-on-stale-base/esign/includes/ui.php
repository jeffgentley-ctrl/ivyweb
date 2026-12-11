<?php
/**
 * E-Sign — shared UI. Every screen renders the same way on an ivyweb page
 * ([ivy_esign] shortcode) and in wp-admin; only the base URL differs.
 *
 * "Base" is either the string 'admin' or the front-end page's URL. Forms
 * carry it as ive_base so the handlers (admin-post.php) send people back to
 * wherever they started.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Screens: view => [label, capability check]. */
function ivy_esign_views(): array {
    return [
        'agreements' => [ 'Agreements', fn() => ivy_esign_can_use_agreements() ],
        // These four talk to BoldSign's API, so they only appear once an API key is entered in Settings.
        'eft'       => [ 'EFT Authorization', fn() => ivy_esign_enabled() && current_user_can( 'ivy_esign_send' ) ],
        'send'      => [ 'Send a Document', fn() => ivy_esign_enabled() && current_user_can( 'ivy_esign_send' ) ],
        'history'   => [ 'History', fn() => ivy_esign_enabled() && ( current_user_can( 'ivy_esign_send' ) || current_user_can( 'ivy_esign_view_all' ) ) ],
        'templates' => [ 'Templates', fn() => ivy_esign_enabled() && current_user_can( 'ivy_esign_manage' ) ],
        'settings'  => [ 'Settings', fn() => current_user_can( 'manage_options' ) ],
    ];
}

function ivy_esign_base(): string {
    if ( isset( $GLOBALS['ivy_esign_base'] ) ) return $GLOBALS['ivy_esign_base'];
    $b = isset( $_REQUEST['ive_base'] ) ? (string) wp_unslash( $_REQUEST['ive_base'] ) : 'admin';
    if ( $b !== 'admin' ) {
        $b = wp_validate_redirect( esc_url_raw( $b ), '' );
        if ( $b === '' ) $b = 'admin';
    }
    return $b;
}

function ivy_esign_is_front(): bool {
    return ivy_esign_base() !== 'admin';
}

/** URL of a screen in the current context. String args are URL-encoded here. */
function ivy_esign_url( string $view, array $args = [] ): string {
    foreach ( $args as $k => $v ) {
        if ( is_string( $v ) ) $args[ $k ] = rawurlencode( $v );
    }
    $b = ivy_esign_base();
    if ( $b === 'admin' || $view === 'settings' ) {
        return add_query_arg( array_merge( [ 'page' => 'ivy-esign-' . $view ], $args ), admin_url( 'admin.php' ) );
    }
    return add_query_arg( array_merge( [ 'ive_view' => $view ], $args ), $b );
}

/** admin-post.php URL for a GET action, keeping the context. */
function ivy_esign_action_url( string $action, array $args, string $nonceAction ): string {
    $args = array_merge( [ 'action' => $action, 'ive_base' => rawurlencode( ivy_esign_base() ) ], $args );
    return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $nonceAction );
}

function ivy_esign_base_field(): string {
    return '<input type="hidden" name="ive_base" value="' . esc_attr( ivy_esign_base() ) . '">';
}

function ivy_esign_post_url(): string {
    return admin_url( 'admin-post.php' );
}

/** Redirect to a screen with an optional message / error, then exit. */
function ivy_esign_go( string $view, array $args = [], string $msg = '', string $err = '' ): void {
    if ( $msg !== '' ) $args['ive_msg'] = $msg;
    if ( $err !== '' ) $args['ive_err'] = $err;
    wp_safe_redirect( ivy_esign_url( $view, $args ) );
    exit;
}

/** Hidden inputs so a GET form keeps the base URL's own query args (?page=, ?page_id=). */
function ivy_esign_get_form_fields( string $view ): string {
    $url = ivy_esign_url( $view );
    $out = '';
    wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $keep );
    foreach ( $keep as $k => $v ) {
        if ( is_string( $v ) ) $out .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
    }
    return $out;
}

function ivy_esign_notices(): string {
    $out = '';
    if ( ! empty( $_GET['ive_msg'] ) ) {
        $out .= '<div class="ive-notice ive-notice-success">' . esc_html( wp_unslash( $_GET['ive_msg'] ) ) . '</div>';
    }
    if ( ! empty( $_GET['ive_err'] ) ) {
        $out .= '<div class="ive-notice ive-notice-error">' . esc_html( wp_unslash( $_GET['ive_err'] ) ) . '</div>';
    }
    if ( ! ivy_esign_enabled() && ( $GLOBALS['ivy_esign_view'] ?? '' ) !== 'agreements' ) {
        $out .= '<div class="ive-notice ive-notice-info">BoldSign\'s API isn\'t connected, so this screen can\'t send yet (Agreements works without it). '
            . ( current_user_can( 'manage_options' )
                ? '<a href="' . esc_url( admin_url( 'admin.php?page=ivy-esign-settings' ) ) . '">Add the API key in Settings.</a>'
                : 'Ask an administrator to add the BoldSign API key.' )
            . '</div>';
    }
    return $out;
}

function ivy_esign_status_badge( string $status ): string {
    $labels = [
        'pending'   => 'Waiting to sign',
        'completed' => 'Signed',
        'declined'  => 'Declined',
        'revoked'   => 'Revoked',
        'expired'   => 'Expired',
        'draft'     => 'Draft',
    ];
    return '<span class="ive-badge ive-b-' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ?? ucfirst( $status ) ) . '</span>';
}

/**
 * Render one screen inside the E-Sign frame (tabs + notices).
 * $base: 'admin' or the front-end page URL. $tabs: show the tab bar.
 */
function ivy_esign_render( string $view, string $base, bool $tabs = true ): string {
    $GLOBALS['ivy_esign_base'] = $base;
    $GLOBALS['ivy_esign_view'] = $view;
    $views = ivy_esign_views();
    if ( ! isset( $views[ $view ] ) ) $view = 'agreements';

    ob_start();
    echo ivy_esign_styles(); // phpcs:ignore
    echo ivy_esign_tf_ui_css(); // phpcs:ignore -- WordPress builds the tag
    echo '<div class="ive-app' . ( $base === 'admin' ? ' ive-admin' : ' ive-front' ) . '">';
    if ( $tabs ) {
        echo '<nav class="ive-tabs">';
        foreach ( $views as $key => [ $label, $can ] ) {
            if ( ! $can() ) continue;
            if ( $key === 'settings' && $base !== 'admin' ) continue; // settings stay in wp-admin
            // Admin team: how many agreements are waiting to be sent.
            if ( $key === 'agreements' && ivy_esign_can_manage_agreements() && ( $n = ivy_esign_agreements_ready_count() ) ) $label .= ' (' . $n . ')';
            printf( '<a href="%s" class="%s">%s</a>', esc_url( ivy_esign_url( $key ) ), $key === $view ? 'is-active' : '', esc_html( $label ) );
        }
        echo '</nav>';
    }
    echo ivy_esign_notices(); // phpcs:ignore -- escaped inside

    if ( ! $views[ $view ][1]() ) {
        echo '<div class="ive-notice ive-notice-error">Your account doesn\'t have access to this.</div>';
    } else {
        call_user_func( 'ivy_esign_view_' . $view );
    }
    echo '</div>';
    unset( $GLOBALS['ivy_esign_base'] );
    return (string) ob_get_clean();
}

/**
 * Embedded BoldSign editor + the listener that moves on once BoldSign
 * reports the document was sent / template saved.
 */
function ivy_esign_frame( string $url, string $heading, string $doneUrl, string $cancelUrl, string $doneLabel ): void {
    ?>
    <div class="ive-frame-bar">
        <strong><?php echo esc_html( $heading ); ?></strong>
        <a href="<?php echo esc_url( $doneUrl ); ?>" title="Use this if the page doesn't move on by itself"><?php echo esc_html( $doneLabel ); ?> &rarr;</a>
        <a href="<?php echo esc_url( $cancelUrl ); ?>" onclick="return confirm('Leave the editor? Anything not sent/saved in BoldSign is discarded.');">Cancel</a>
    </div>
    <iframe class="ive-frame" src="<?php echo esc_url( $url ); ?>" allow="camera; microphone; clipboard-write" title="BoldSign editor"></iframe>
    <script>
    (function () {
        var done = <?php echo wp_json_encode( $doneUrl ); ?>, fired = false;
        window.addEventListener('message', function (e) {
            try { if (!/(^|\.)boldsign\.com$/i.test(new URL(e.origin).hostname)) return; } catch (x) { return; }
            var t = '';
            if (typeof e.data === 'string') {
                t = e.data;
                try { var j = JSON.parse(e.data); t = (j && (j.action || j.type || j.event || j.status)) || t; } catch (x) {}
            } else if (e.data) {
                t = e.data.action || e.data.type || e.data.event || e.data.status || '';
            }
            t = String(t).toLowerCase();
            if (/sent|created|edited|saved|success/.test(t) && !/fail|error|draft/.test(t) && !fired) {
                fired = true;
                window.location = done;
            }
        });
    })();
    </script>
    <?php
}

/**
 * The shared look (quote-builder/assets/tf-ui.css), so E-Sign and the saved quote
 * are one product. Screens render after <head>, so it's printed right here.
 */
function ivy_esign_tf_ui_css(): string {
    if ( ! defined( 'TFQB_URL' ) || ! defined( 'TFQB_DIR' ) || wp_style_is( 'tf-ui', 'done' ) ) return '';
    $ver = ( defined( 'TFQB_VERSION' ) ? TFQB_VERSION : '1' ) . '.' . (int) @filemtime( TFQB_DIR . 'assets/tf-ui.css' );
    wp_enqueue_style( 'tf-ui', TFQB_URL . 'assets/tf-ui.css', [], $ver );
    if ( ! did_action( 'wp_head' ) && ! did_action( 'admin_head' ) ) return ''; // still in time for <head>
    ob_start();
    wp_print_styles( 'tf-ui' );
    return (string) ob_get_clean();
}

/**
 * Styles for the API screens (EFT, Send, History, Templates, Settings), self-contained
 * so they look the same under any theme. Same kit as tf-ui.css: teal buttons, 44px
 * targets, lime focus and tabs, Inter text, Outfit headings.
 */
function ivy_esign_styles(): string {
    static $done = false;
    if ( $done ) return '';
    $done = true;
    return '<style id="ivy-esign-css">
.ive-app{--ive-accent:#3d685c;--ive-accent-dark:#24443b;--ive-lime:#b5d334;--ive-text:#1f2937;--ive-muted:#4b5563;--ive-border:#e5e7eb;color:var(--ive-text);font-family:"TQ Inter","Segoe UI",Arial,sans-serif;font-size:14px;line-height:1.5;width:100%;margin:16px 0}
.ive-app *,.ive-app *::before,.ive-app *::after{box-sizing:border-box}
.ive-admin{max-width:1200px;padding-right:20px}
.ive-tabs{display:flex;flex-wrap:wrap;gap:4px;margin:0 0 14px;border-bottom:1px solid var(--ive-border)}
.ive-tabs a{padding:12px 18px;margin-bottom:-1px;border-bottom:3px solid transparent;color:var(--ive-muted);font-weight:600;text-decoration:none}
.ive-tabs a:hover{color:var(--ive-text)}
.ive-tabs a.is-active{color:var(--ive-text);border-bottom-color:var(--ive-lime)}
.ive-app h2{font:600 22px/1.25 "TQ Outfit","Segoe UI",Arial,sans-serif;margin:4px 0 6px}
.ive-app h3{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:var(--ive-muted);margin:0 0 10px}
.ive-intro{color:var(--ive-muted);margin:0 0 14px;max-width:760px}
.ive-card{background:#fff;border:1px solid #d9e7b0;border-radius:4px;padding:20px 24px;margin:0 0 14px;max-width:900px}
.ive-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px 16px}
.ive-grid-3{display:grid;grid-template-columns:repeat(3,1fr);gap:6px 16px}
@media(max-width:700px){.ive-grid,.ive-grid-3{grid-template-columns:1fr}}
.ive-fld{margin:0 0 12px}
.ive-fld>label,.ive-lbl{display:block;font-size:14px;font-weight:600;margin:0 0 6px}
.ive-app input[type=text],.ive-app input[type=email],.ive-app input[type=password],.ive-app input[type=number],.ive-app input[type=search],.ive-app select,.ive-app textarea{font:inherit;width:100%;max-width:100%;padding:7px 10px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:var(--ive-text);min-height:44px;line-height:1.4;border-radius:8px;border-color:#d1d5db;padding:10px 12px}
.ive-app textarea{min-height:64px}
.ive-app input:focus,.ive-app select:focus,.ive-app textarea:focus{outline:3px solid rgba(181,211,52,.6);outline-offset:0;border-color:var(--ive-accent);box-shadow:none}
.ive-app input[type=checkbox],.ive-app input[type=radio]{width:18px;height:18px;min-height:0;margin:0 6px 0 0;accent-color:var(--ive-accent);vertical-align:-3px}
.ive-check{display:block;font-size:13px;margin:0 0 6px;font-weight:400}
.ive-hint{font-size:12px;color:var(--ive-muted);margin-top:3px}
.ive-inline{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.ive-inline input[type=text],.ive-inline input[type=search],.ive-inline select{width:auto}
.ive-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:44px;font:inherit;font-weight:600;padding:10px 18px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;color:var(--ive-text);text-decoration:none;cursor:pointer;line-height:1.2;white-space:nowrap}.ive-btn:focus-visible{outline:3px solid var(--ive-lime);outline-offset:2px}
.ive-btn:hover{border-color:var(--ive-muted);color:var(--ive-text)}
.ive-btn-primary{background:var(--ive-accent);border-color:var(--ive-accent);color:#fff}
.ive-btn-primary:hover{background:var(--ive-accent-dark);border-color:var(--ive-accent-dark);color:#fff}
.ive-btn-sm{min-height:36px;padding:6px 12px;font-size:13px}
.ive-btn-danger{color:#b91c1c;border-color:#fca5a5}
.ive-btn:disabled{opacity:.5;cursor:default}
.ive-link{padding:0;border:0;background:none;font:inherit;color:var(--ive-accent-dark);text-decoration:underline;cursor:pointer}
.ive-notice{padding:12px 16px;margin:0 0 14px;border-radius:4px;border:1px solid;max-width:1152px}
.ive-notice-success{background:#f0fdf4;border-color:#bbf7d0;color:#166534}
.ive-notice-error{background:#fef2f2;border-color:#fecaca;color:#991b1b}
.ive-notice-info{background:#eff6ff;border-color:#bfdbfe;color:#1e40af}
.ive-pay{background:#fcf9e8;border:1px solid #e7d38a;border-radius:8px;padding:10px 14px}
.ive-tablewrap{overflow-x:auto;background:#fff;border:1px solid var(--ive-border);border-radius:4px}
.ive-table{width:100%;margin:0;border-collapse:collapse;border:0;font-size:13px}
.ive-table th,.ive-table td{padding:9px 12px;border:0;border-bottom:1px solid #f1f5f9;text-align:left;vertical-align:top;background:none}
.ive-table th{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#6b7280;background:#f3f3f1;border-bottom-color:var(--ive-border)}
.ive-table .ive-empty{padding:24px 12px;color:var(--ive-muted)}
.ive-actions form{display:inline}
.ive-actions .ive-btn{margin:0 4px 4px 0}
.ive-badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#f0f0f1}
.ive-b-pending{background:#fef3c7;color:#92400e}
.ive-b-completed{background:#dcfce7;color:#166534}
.ive-b-sent{background:#dbeafe;color:#1e40af}
.ive-b-declined,.ive-b-revoked,.ive-b-expired{background:#fef2f2;color:#b91c1c}
.ive-tag{display:inline-block;padding:1px 6px;border-radius:4px;font-size:10px;font-weight:700;background:#eef2ff;color:#3730a3;margin-left:6px;vertical-align:1px}
.ive-lock{color:#996800}
.ive-pages{margin:12px 0;display:flex;gap:6px}
.ive-pages .page-numbers{padding:4px 10px;border:1px solid var(--ive-border);border-radius:6px;text-decoration:none}
.ive-pages .current{background:var(--ive-accent);border-color:var(--ive-accent);color:#fff}
.ive-frame-bar{display:flex;align-items:center;gap:14px;background:#1d2327;color:#fff;padding:8px 14px;border-radius:8px 8px 0 0}
.ive-frame-bar strong{flex:1}
.ive-frame-bar a{color:#b5d334}
.ive-frame{width:100%;height:calc(100vh - 200px);min-height:620px;border:1px solid #1d2327;border-top:none;background:#fff;display:block}
</style>';
}
