<?php
/**
 * BambooHR — Profile Field
 *
 * Shows and saves the BambooHR Employee ID on WP user profile screens.
 * Admins can set/correct this manually if the sync didn't pick it up.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'show_user_profile', 'ivy_bamboo_id_profile_field' );
add_action( 'edit_user_profile', 'ivy_bamboo_id_profile_field' );

function ivy_bamboo_id_profile_field( $user ) {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $bamboo_id = get_user_meta( $user->ID, 'bamboohr_id', true );
    ?>
    <h3>BambooHR</h3>
    <table class="form-table">
        <tr>
            <th><label for="bamboohr_id">BambooHR Employee ID</label></th>
            <td>
                <input type="text" name="bamboohr_id" id="bamboohr_id"
                       value="<?php echo esc_attr( $bamboo_id ); ?>"
                       class="regular-text" placeholder="e.g. 123">
                <p class="description">
                    Set automatically by the BambooHR sync. Only edit this if the sync
                    didn't pick up the correct ID. The ID appears in the BambooHR URL:
                    <code>bamboohr.com/employees/employee.php?id=<strong>123</strong></code>
                </p>
            </td>
        </tr>
    </table>
    <?php
}

add_action( 'personal_options_update',  'ivy_bamboo_id_profile_save' );
add_action( 'edit_user_profile_update', 'ivy_bamboo_id_profile_save' );

function ivy_bamboo_id_profile_save( $user_id ) {
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! isset( $_POST['bamboohr_id'] ) ) return;
    update_user_meta( $user_id, 'bamboohr_id', sanitize_text_field( $_POST['bamboohr_id'] ) );
}
