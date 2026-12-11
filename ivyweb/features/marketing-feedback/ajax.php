<?php
/**
 * Marketing Feedback — AJAX: Submit Feedback
 * Action: ivy_marketing_feedback
 * Emails submissions to campaigns@trashflow.com
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_ajax_ivy_marketing_feedback',        'ivy_marketing_feedback_handle' );
add_action( 'wp_ajax_nopriv_ivy_marketing_feedback', 'ivy_marketing_feedback_handle' );

function ivy_marketing_feedback_handle() {
    check_ajax_referer( 'ivy_marketing_feedback_nonce', 'nonce' );

    $name    = sanitize_text_field( $_POST['name'] ?? '' );
    $method  = sanitize_text_field( $_POST['method'] ?? '' );
    $message = sanitize_textarea_field( $_POST['message'] ?? '' );

    $allowed_methods = [ 'teams', 'trillian', 'email', 'in-person' ];

    if ( ! $name )    wp_send_json_error( 'Please enter your name.' );
    if ( ! $method || ! in_array( $method, $allowed_methods, true ) ) wp_send_json_error( 'Please select a preferred follow-up method.' );
    if ( ! $message ) wp_send_json_error( 'Please enter your feedback or idea.' );

    $method_labels = [
        'teams'     => 'Teams',
        'trillian'  => 'Trillian',
        'email'     => 'Email',
        'in-person' => 'In-person discussion',
    ];

    $to      = 'campaigns@trashflow.com';
    $subject = 'Marketing Feedback: ' . $name;
    $body    = "New marketing feedback / idea submitted:\n\n"
             . "Name: {$name}\n"
             . "Preferred follow-up method: {$method_labels[ $method ]}\n\n"
             . "Feedback / Idea:\n{$message}\n";

    $headers = [ 'Content-Type: text/plain; charset=UTF-8' ];

    $sent = wp_mail( $to, $subject, $body, $headers );

    if ( ! $sent ) {
        wp_send_json_error( 'Could not send feedback. Please try again later.' );
    }

    wp_send_json_success( 'Thanks! Your feedback has been sent.' );
}
