<?php
/**
 * Shortcode: [ivy_greeting]
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_greeting', function() {
    if (is_admin()) return '';

    $user    = wp_get_current_user();
    $user_id = $user->ID;
    $name    = $user->display_name;
    $hour    = (int) current_time('G');
    $day     = current_time('l');
    $hidden  = get_user_meta($user_id, 'ivy_hide_greeting', true) === '1';
    $nonce   = wp_create_nonce('ivy_toggle_greeting_nonce');

    if ($hidden) {
        return '<div class="ivy-greeting-container ivy-greeting-hidden">
            <button class="ivy-greeting-restore" data-nonce="' . esc_attr($nonce) . '" title="Show greeting">👋 Show greeting</button>
        </div>';
    }

    $all_greetings = get_option('ivy_greetings_data');
    if (is_array($all_greetings)) {
        $all_greetings = array_map('wp_unslash', $all_greetings);
    }

    if ($hour >= 4 && $hour < 8)       { $slot = 'early'; }
    elseif ($hour >= 8 && $hour < 11)  { $slot = 'morning'; }
    elseif ($hour >= 11 && $hour < 13) { $slot = 'lunch'; }
    elseif ($hour >= 13 && $hour < 19) { $slot = 'afternoon'; }
    else                               { $slot = 'late'; } // 7:00pm - 3:59am

    $raw_options = isset($all_greetings[$slot]) ? $all_greetings[$slot] : "Hello, {name}!";
    $options     = array_filter(array_map('trim', explode("\n", str_replace("\r", "", $raw_options))));
    if (empty($options)) { $options = ["Welcome back, {name}!"]; }

    $chosen = $options[array_rand($options)];
    $chosen = str_replace(['{name}', '{day}'], [$name, $day], $chosen);

    return '<div class="ivy-greeting-container">
        <h1 class="ivy-greeting">' . esc_html($chosen) . '</h1>
        <button class="ivy-greeting-hide" data-nonce="' . esc_attr($nonce) . '" title="Hide greeting">✕</button>
    </div>';
});

add_action('wp_ajax_ivy_toggle_greeting', function() {
    check_ajax_referer('ivy_toggle_greeting_nonce', 'nonce');
    $user_id = get_current_user_id();
    if (!$user_id) wp_send_json_error('Not logged in.');
    $current = get_user_meta($user_id, 'ivy_hide_greeting', true);
    $new_val = ($current === '1') ? '0' : '1';
    update_user_meta($user_id, 'ivy_hide_greeting', $new_val);
    wp_send_json_success(['hidden' => $new_val === '1']);
});

add_action('wp_footer', function() {
    if (is_admin()) return;
    ?>
    <style>
    .ivy-greeting-container { position:relative; display:flex; align-items:center; gap:10px; }
    .ivy-greeting-hide { background:none; border:none; color:rgba(0,0,0,0.25); font-size:0.75rem; cursor:pointer; padding:2px 6px; border-radius:4px; line-height:1; transition:color 0.2s, background 0.2s; align-self:center; margin-top:4px; }
    .ivy-greeting-hide:hover { color:rgba(0,0,0,0.6); background:rgba(0,0,0,0.07); }
    .ivy-greeting-hidden { min-height:0; }
    .ivy-greeting-restore { background:none; border:1px dashed rgba(0,0,0,0.2); color:rgba(0,0,0,0.35); font-size:0.78rem; cursor:pointer; padding:4px 10px; border-radius:20px; transition:color 0.2s, border-color 0.2s; }
    .ivy-greeting-restore:hover { color:rgba(0,0,0,0.65); border-color:rgba(0,0,0,0.4); }
    </style>
    <script>
    (function($) {
        $(document).on('click', '.ivy-greeting-hide, .ivy-greeting-restore', function() {
            var $btn = $(this);
            $.post('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
                action: 'ivy_toggle_greeting',
                nonce:  $btn.data('nonce')
            }, function(response) {
                if (response.success) window.location.reload();
            });
        });
    })(jQuery);
    </script>
    <?php
});
