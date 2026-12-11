<?php
/**
 * Signature Generator — AJAX Handlers
 *
 *   - wp_ajax_isg_update_settings  — saves company/dept/title/award settings
 */
if (!defined('ABSPATH')) exit;

/**
 * Save / edit / remove an item in one of the settings collections
 * (companies, departments, titles, awards) from the admin screen.
 */
function isg_ajax_update_settings() {
    check_ajax_referer( 'isg-update-nonce', '_ajax_nonce' );

    if ( ! current_user_can( 'ivy_admin_access' ) ) {
        wp_send_json_error( 'Not allowed' );
    }

    $section = isset( $_POST['section'] ) ? sanitize_key( $_POST['section'] ) : '';
    $id      = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';

    $fields_by_section = array(
        'companies'   => array( 'companyName', 'logoImg', 'logoLink', 'address_line1', 'address_line2' ),
        'departments' => array( 'shortcode', 'phone1', 'phone2' ),
        'titles'      => array( 'titleName' ),
        'awards'      => array( 'awardName', 'awardImg', 'awardAlt' ),
    );
    $option_by_section = array(
        'companies'   => 'isg_companies',
        'departments' => 'isg_departments',
        'titles'      => 'isg_titles',
        'awards'      => 'isg_awards',
    );

    if ( ! isset( $fields_by_section[ $section ] ) || $id === '' ) {
        wp_send_json_error( 'Invalid section' );
    }

    $option_name = $option_by_section[ $section ];
    $existing    = get_option( $option_name, array() );
    if ( is_string( $existing ) ) {
        $existing = json_decode( $existing, true ) ?: array();
    }
    if ( ! is_array( $existing ) ) $existing = array();

    // Remove
    if ( ! empty( $_POST['remove'] ) ) {
        unset( $existing[ $id ] );
        update_option( $option_name, $existing );
        wp_send_json_success( array( 'removed' => $id ) );
    }

    // Add / edit
    $key = ( $id === 'new' ) ? uniqid( $section . '_' ) : $id;

    $entry = isset( $existing[ $key ] ) ? $existing[ $key ] : array();
    foreach ( $fields_by_section[ $section ] as $field ) {
        if ( isset( $_POST[ $field ] ) ) {
            $value = wp_unslash( $_POST[ $field ] );
            // Logo/award image + website link fields may be URLs; everything else is plain text.
            if ( in_array( $field, array( 'logoImg', 'logoLink', 'awardImg' ), true ) ) {
                $entry[ $field ] = esc_url_raw( $value );
            } else {
                $entry[ $field ] = sanitize_text_field( $value );
            }
        }
    }

    $existing[ $key ] = $entry;
    update_option( $option_name, $existing );

    wp_send_json_success( array( 'id' => $key, 'entry' => $entry ) );
}
add_action( 'wp_ajax_isg_update_settings', 'isg_ajax_update_settings' );