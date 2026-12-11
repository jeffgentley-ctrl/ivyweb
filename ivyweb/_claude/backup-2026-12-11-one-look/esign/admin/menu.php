<?php
/**
 * wp-admin menu: E-Sign → Agreements / EFT Authorization / Send / History / Templates / Settings.
 * Each page renders the same screen as the [ivy_esign] front-end page.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function () {
    $page = fn( string $view ) => function () use ( $view ) {
        echo '<div class="wrap"><h1>E-Sign</h1>' . ivy_esign_render( $view, 'admin' ) . '</div>'; // phpcs:ignore -- escaped inside
    };
    // Agreements is the first screen; whoever can use it gets the menu.
    // (The admin team may only have ivy_esign_agreements, sales only the quote builder.)
    if ( ! ivy_esign_can_use_agreements() && ! current_user_can( 'ivy_esign_send' ) ) return;
    $top = current_user_can( 'ivy_esign_send' ) ? 'ivy_esign_send' : 'read';
    // Admin team: a red count of agreements waiting to be sent, like WordPress's update bubbles.
    $ready  = ivy_esign_can_manage_agreements() ? ivy_esign_agreements_ready_count() : 0;
    $bubble = $ready ? ' <span class="awaiting-mod count-' . $ready . '"><span class="pending-count">' . $ready . '</span></span>' : '';
    add_menu_page( 'E-Sign', 'E-Sign' . $bubble, $top, 'ivy-esign-agreements', $page( 'agreements' ), 'dashicons-edit-page', 24 );
    add_submenu_page( 'ivy-esign-agreements', 'Purchase Agreements', 'Agreements' . $bubble, $top, 'ivy-esign-agreements', $page( 'agreements' ) );
    // API-only screens: hidden until a BoldSign API key is entered in Settings (the web-app flow doesn't use them).
    if ( ivy_esign_enabled() ) {
        add_submenu_page( 'ivy-esign-agreements', 'EFT Authorization', 'EFT Authorization', 'ivy_esign_send', 'ivy-esign-eft', $page( 'eft' ) );
        add_submenu_page( 'ivy-esign-agreements', 'Send a Document', 'Send a Document', 'ivy_esign_send', 'ivy-esign-send', $page( 'send' ) );
        add_submenu_page( 'ivy-esign-agreements', 'E-Sign History', 'History', 'ivy_esign_send', 'ivy-esign-history', $page( 'history' ) );
        add_submenu_page( 'ivy-esign-agreements', 'E-Sign Templates', 'Templates', 'ivy_esign_manage', 'ivy-esign-templates', $page( 'templates' ) );
    }
    add_submenu_page( 'ivy-esign-agreements', 'E-Sign Settings', 'Settings', 'manage_options', 'ivy-esign-settings', $page( 'settings' ) );
}, 12 );
