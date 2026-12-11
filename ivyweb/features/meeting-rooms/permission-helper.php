<?php
/**
 * Meeting Rooms — Booking Permission Helper
 *
 * Single source of truth for who can edit/delete any booking.
 *
 * Option: IvyWeb Settings → Meeting Room Booking → "Restrict editing to booking owner"
 *   - OFF (default): every logged-in user can edit or delete any booking
 *   - ON:            only the booking owner can edit/delete their own bookings
 *
 * Administrators and editors (MRB_CAPABILITY) can always edit any booking
 * regardless of this setting.
 *
 * Used by:
 *   - meeting-rooms.php  (wp_localize_script → is_admin passed to JS)
 *   - ajax.php           (server-side gate on mrb_update_booking / mrb_delete_booking)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Returns true if the current user may edit/delete the given reservation.
 *
 * @param string $booking_owner_name  The wp_user_name stored on the reservation row.
 *                                    Pass empty string when checking general access
 *                                    (e.g. for the JS is_admin flag).
 * @return bool
 */
function mrb_current_user_can_edit_booking( $booking_owner_name = '' ) {
    if ( ! is_user_logged_in() ) return false;

    // Admins / editors always can
    if ( current_user_can( MRB_CAPABILITY ) ) return true;

    // Check the setting — default is open (everyone can edit)
    $restrict = get_option( 'mrb_restrict_editing', '0' );

    if ( $restrict !== '1' ) {
        // Open mode — any logged-in user can edit any booking
        return true;
    }

    // Restricted mode — only the booking owner
    // If no owner name passed (JS flag check), return false so JS
    // shows edit/delete only for the user's own bookings.
    if ( empty( $booking_owner_name ) ) return false;

    $current_user = wp_get_current_user();
    return ( $current_user->display_name === $booking_owner_name );
}
