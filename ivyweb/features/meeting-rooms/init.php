<?php
/**
 * Feature: Meeting Room Booking
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MRB_CAPABILITY' ) ) define( 'MRB_CAPABILITY', 'manage_meeting_rooms' );

require_once IVYWEB_PATH . 'features/meeting-rooms/permission-helper.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/meeting-rooms.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/frontend.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/ajax.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/mrb-admin.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/reminders.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/outlook-invites.php';
require_once IVYWEB_PATH . 'features/meeting-rooms/ical-feed.php';

// Remove original enqueue hooks (they point to a css/ subfolder that doesn't exist)
remove_action( 'wp_enqueue_scripts',    'mrb_enqueue_styles' );
remove_action( 'admin_enqueue_scripts', 'mrb_enqueue_styles' );
remove_action( 'wp_enqueue_scripts',    'mrb_enqueue_scripts' );
remove_action( 'admin_enqueue_scripts', 'mrb_enqueue_scripts' );

add_action( 'wp_enqueue_scripts', function() {
    $base = IVYWEB_URL . 'features/meeting-rooms/assets/';
    $v    = IVYWEB_VERSION;
    wp_enqueue_style(  'mrb-style',  $base . 'meeting-rooms.css', [], $v );
    wp_enqueue_script( 'mrb-script', $base . 'meeting-rooms.js',  [ 'jquery' ], $v, true );
    $wp_user = is_user_logged_in() ? wp_get_current_user() : null;
    wp_localize_script( 'mrb-script', 'mrb_ajax', [
        'ajax_url'     => admin_url( 'admin-ajax.php' ),
        'nonce'        => wp_create_nonce( 'mrb_booking_nonce' ),
        'wp_user_name' => $wp_user ? $wp_user->display_name : '',
        'is_admin'     => mrb_current_user_can_edit_booking(),
    ] );
}, 20 );

add_action( 'admin_enqueue_scripts', function() {
    $base = IVYWEB_URL . 'features/meeting-rooms/assets/';
    $v    = IVYWEB_VERSION;
    wp_enqueue_style(  'mrb-style',  $base . 'meeting-rooms.css', [], $v );
    wp_enqueue_script( 'mrb-script', $base . 'meeting-rooms.js',  [ 'jquery' ], $v, true );
}, 20 );