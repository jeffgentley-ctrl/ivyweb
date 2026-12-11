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
    // Purchase agreements are worked from the saved quote and the quotes list
    // (Office → Ready to send), so E-Sign only holds Settings and, once a
    // BoldSign API key is entered, the API screens.
    $first = ivy_esign_first_view();
    if ( $first === '' ) return;
    $slugs = [ 'eft' => 'ivy-esign-eft', 'send' => 'ivy-esign-send', 'history' => 'ivy-esign-history', 'templates' => 'ivy-esign-templates', 'settings' => 'ivy-esign-settings' ];
    $caps  = [ 'eft' => 'ivy_esign_send', 'send' => 'ivy_esign_send', 'history' => 'read', 'templates' => 'ivy_esign_manage', 'settings' => 'manage_options' ];
    $top   = $slugs[ $first ];
    add_menu_page( 'E-Sign', 'E-Sign', $caps[ $first ], $top, $page( $first ), 'dashicons-edit-page', 24 );
    $labels = [ 'eft' => 'EFT Authorization', 'send' => 'Send a Document', 'history' => 'History', 'templates' => 'Templates', 'settings' => 'Settings' ];
    foreach ( ivy_esign_views() as $key => [ $label, $can ] ) {
        if ( ! isset( $slugs[ $key ] ) || ! $can() ) continue;
        add_submenu_page( $top, 'E-Sign ' . $labels[ $key ], $labels[ $key ], $caps[ $key ], $slugs[ $key ], $page( $key ) );
    }
}, 12 );

// Old links to the Agreements page (bookmarks, earlier emails) go to the queue.
add_action( 'admin_init', function () {
    if ( ( $_GET['page'] ?? '' ) === 'ivy-esign-agreements' && function_exists( 'ivy_esign_agreements_url' ) ) {
        wp_safe_redirect( ivy_esign_agreements_url() );
        exit;
    }
} );
