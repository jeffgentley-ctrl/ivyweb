<?php
/**
 * Admin: IvyWeb Settings → Greetings
 * Manages the ivy_greetings_data option used by [ivy_greeting]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', function() {
    add_submenu_page(
        'ivyweb-settings',
        'Greetings',
        'Greetings',
        'ivy_admin_access',
        'ivy-greetings',
        'ivy_render_greetings_admin'
    );
}, 15 );

function ivy_render_greetings_admin() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $slots = [
        'early'     => [ 'label' => 'Early Morning', 'hours' => '4:00am – 7:59am'   ],
        'morning'   => [ 'label' => 'Morning',        'hours' => '8:00am – 10:59am'  ],
        'lunch'     => [ 'label' => 'Lunch',           'hours' => '11:00am – 12:59pm' ],
        'afternoon' => [ 'label' => 'Afternoon',       'hours' => '1:00pm – 6:59pm'   ],
        'late'      => [ 'label' => 'Evening',         'hours' => '7:00pm – 3:59am'   ],
    ];

    if ( isset( $_POST['ivy_greetings_nonce'] ) && wp_verify_nonce( $_POST['ivy_greetings_nonce'], 'ivy_greetings_save' ) ) {
        $data = [];
        foreach ( $slots as $key => $info ) {
            $data[ $key ] = sanitize_textarea_field( $_POST['greetings'][ $key ] ?? '' );
        }
        update_option( 'ivy_greetings_data', $data );
        echo '<div class="notice notice-success is-dismissible"><p>Greetings saved.</p></div>';
    }

    $saved = get_option( 'ivy_greetings_data', [] );
    if ( is_array( $saved ) ) {
        $saved = array_map( 'wp_unslash', $saved );
    }

    $defaults = [
        'early'     => "You're up early, {name}!\nBurning the midnight oil, {name}?",
        'morning'   => "Good morning, {name}!\nHappy {day}, {name}!\nMorning, {name}! Ready to have a great day?",
        'lunch'     => "Good afternoon, {name}!\nHappy {day}, {name}! Hope lunch was good.",
        'afternoon' => "Good afternoon, {name}!\nAfternoon, {name}! How's the day going?",
        'late'      => "Good evening, {name}!\nWorking late, {name}? Hope it's going well.",
    ];
    ?>
    <div class="wrap" style="max-width:800px;">
        <h1>Greetings</h1>
        <p style="color:#666;margin-bottom:20px;">
            Customize the greeting messages shown to employees on the dashboard. Add one greeting per line — a random one is picked each time. Use <code>{name}</code> for the employee's display name and <code>{day}</code> for the current day of the week.
        </p>

        <form method="post">
            <?php wp_nonce_field( 'ivy_greetings_save', 'ivy_greetings_nonce' ); ?>

            <table class="form-table" style="margin-top:0;">
                <?php foreach ( $slots as $key => $info ):
                    $value = $saved[ $key ] ?? $defaults[ $key ];
                ?>
                <tr>
                    <th scope="row" style="width:180px;">
                        <strong><?php echo esc_html( $info['label'] ); ?></strong><br>
                        <span style="font-weight:400;color:#888;font-size:12px;"><?php echo esc_html( $info['hours'] ); ?></span>
                    </th>
                    <td>
                        <textarea
                            name="greetings[<?php echo esc_attr( $key ); ?>]"
                            rows="4"
                            style="width:100%;font-family:monospace;font-size:13px;padding:8px;border:1px solid #ddd;border-radius:4px;resize:vertical;"
                        ><?php echo esc_textarea( $value ); ?></textarea>
                        <p style="margin:4px 0 0;font-size:12px;color:#999;">One greeting per line.</p>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>

            <div style="margin-top:20px;padding:14px 18px;background:#f8f9fa;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;color:#555;">
                <strong>Placeholders:</strong>
                &nbsp;&nbsp;<code>{name}</code> — employee's display name
                &nbsp;&nbsp;<code>{day}</code> — current day (e.g. Monday)
            </div>

            <?php submit_button( 'Save Greetings' ); ?>
        </form>
    </div>
    <?php
}
