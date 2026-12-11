<?php
/**
 * Shortcode: [ivy_celebrations]
 * Celebrations card — Birthdays and Anniversaries from BambooHR feeds.
 * Shows confetti animation when someone has a birthday or anniversary today.
 *
 * Depends on: helpers.php (ivy_parse_celebrations)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode('ivy_celebrations', function() {
    if (is_admin()) return '';

    $b_url      = ivy_get_bamboo_setting('bamboo_birthday_feed');

    // DEBUG — visit page with ?ivy_debug_parsed=1 to see what ivy_parse_celebrations returns
    if ( current_user_can('manage_options') && isset($_GET['ivy_debug_parsed']) ) {
        delete_transient('ivy_celebrations_' . md5($b_url . '7' . 'birthday'));
        $debug_bdays = ivy_parse_celebrations($b_url, 365, 'birthday');
        echo '<div style="background:#fff;border:2px solid blue;padding:10px;font-family:monospace;font-size:11px;position:relative;z-index:9999;max-height:400px;overflow:auto;">';
        echo '<strong>Parsed birthday data:</strong><br><br>';
        foreach ($debug_bdays as $e) {
            echo esc_html($e['name']) . ' → date: ' . esc_html($e['date']) . ' | is_today: ' . ($e['is_today'] ? 'YES' : 'no') . '<br>';
        }
        echo '</div>';
    }

    // DEBUG — visit page with ?ivy_debug_bday=1 as admin to see raw feed data
    if ( current_user_can('manage_options') && isset($_GET['ivy_debug_bday']) ) {
        $raw = wp_remote_get($b_url, ['timeout' => 15]);
        if (!is_wp_error($raw)) {
            $body = wp_remote_retrieve_body($raw);
            // Find all VEVENT blocks
            preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $body, $events);
            echo '<div style="background:#fff;border:2px solid red;padding:10px;font-family:monospace;font-size:11px;position:relative;z-index:9999;max-height:400px;overflow:auto;">';
            echo '<strong>Raw birthday feed entries:</strong><br><br>';
            foreach ($events[1] as $ev) {
                preg_match('/SUMMARY[^:]*:(.*)/', $ev, $sm);
                preg_match('/DTSTART[^:]*:(.*)/', $ev, $dt);
                $name = trim($sm[1] ?? '');
                $date = trim($dt[1] ?? '');
                echo esc_html($name) . ' → ' . esc_html($date) . '<br>';
            }
            echo '</div>';
        }
    }
    $a_url      = ivy_get_bamboo_setting('bamboo_anniversary_feed');

    delete_transient('ivy_celebrations_' . md5($b_url . '7' . 'birthday'));
    delete_transient('ivy_celebrations_' . md5($a_url . '7' . 'anniversary'));

    $birthdays     = ivy_parse_celebrations($b_url, 7, 'birthday');
    $anniversaries = ivy_parse_celebrations($a_url, 7, 'anniversary');

    // Build authoritative map from raw feed: bamboo_full_name → [display_name, month_day]
    // We fetch the raw feed ourselves so we can match by exact full name, not display name.
    // This prevents wrong matches when the parser does its own name lookup (e.g. two Jeffs).
    $wp_users_all = get_users(['number' => 500]);

    // Map: lowercase bamboo full name (first_name+last_name meta) → display_name
    $bamboo_to_display = [];
    foreach ($wp_users_all as $u) {
        $first = trim(get_user_meta($u->ID, 'first_name', true));
        $last  = trim(get_user_meta($u->ID, 'last_name',  true));
        if ($first && $last) {
            $bamboo_to_display[strtolower($first . ' ' . $last)] = $u->display_name;
        }
    }

    // Parse raw birthday feed to build: bamboo_full_name → display_name
    // Keyed by name (not date) so two people sharing a birthday don't collide.
    $raw_bday = wp_remote_get($b_url, ['timeout' => 10]);
    $bday_name_to_display = []; // 'jeff gentley' => 'Jeff G'
    if (!is_wp_error($raw_bday)) {
        $body = wp_remote_retrieve_body($raw_bday);
        preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $body, $events);
        foreach ($events[1] as $ev) {
            preg_match('/SUMMARY[^:]*:(.+)/', $ev, $sm);
            if (empty($sm[1])) continue;
            // Strip " - Birthday" suffix BambooHR appends
            $bamboo_name = trim(preg_replace('/ - Birthday.*$/i', '', trim($sm[1])));
            $display = $bamboo_to_display[strtolower($bamboo_name)] ?? null;
            if ($display) {
                $bday_name_to_display[strtolower($bamboo_name)] = $display;
            }
        }
    }

    // Now fix each parsed birthday: match by the person's own name, not by date
    foreach ($birthdays as &$b) {
        $key = strtolower($b['name'] ?? '');
        if (isset($bday_name_to_display[$key])) {
            $b['name'] = $bday_name_to_display[$key];
        }
    }
    unset($b);

    // Anniversaries: same approach — match by name, not date
    $raw_anniv = wp_remote_get($a_url, ['timeout' => 10]);
    $anniv_name_to_display = [];
    if (!is_wp_error($raw_anniv)) {
        $body = wp_remote_retrieve_body($raw_anniv);
        preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $body, $events);
        foreach ($events[1] as $ev) {
            preg_match('/SUMMARY[^:]*:(.+)/', $ev, $sm);
            if (empty($sm[1])) continue;
            $bamboo_name = trim(preg_replace('/ - Anniversary.*$/i', '', trim($sm[1])));
            $display = $bamboo_to_display[strtolower($bamboo_name)] ?? null;
            if ($display) {
                $anniv_name_to_display[strtolower($bamboo_name)] = $display;
            }
        }
    }
    foreach ($anniversaries as &$a) {
        $key = strtolower($a['name'] ?? '');
        if (isset($anniv_name_to_display[$key])) {
            $a['name'] = $anniv_name_to_display[$key];
        }
    }
    unset($a);

    $has_today = !empty(array_filter(array_merge(
        ivy_parse_celebrations($b_url, 7, 'birthday'),
        ivy_parse_celebrations($a_url, 7, 'anniversary')
    ), fn($e) => $e['is_today']));

    ob_start(); ?>
    <style>
        .ivy-celebrate-today-name { display: inline-block; }
        .ivy-celebrate-year { font-size: 0.78rem; opacity: 0.6; font-weight: 500; display: block; margin-top: 1px; }
        .ivy-confetti-canvas {
            position: absolute !important;
            top: 0 !important; left: 0 !important;
            width: 100% !important; height: 100% !important;
            pointer-events: none !important;
            z-index: 5 !important;
        }
    </style>

    <div class="ivy-dash-card card-celebrate" style="border-radius: var(--ivy-card-radius, 12px); background-color: var(--blue-bg, #b3d9e8);">
        <div class="ivy-section-title">Celebrations</div>
        <?php if ($has_today): ?>
        <canvas class="ivy-confetti-canvas" id="ivy-confetti-<?php echo uniqid(); ?>"></canvas>
        <script>
        (function() {
            document.addEventListener('DOMContentLoaded', function() {
                var canvas = document.querySelector('.ivy-confetti-canvas');
                if (!canvas) return;
                var ctx = canvas.getContext('2d');
                var W, H;
                var pieces = [];
                var colors = ['#f87171','#fb923c','#facc15','#4ade80','#60a5fa','#c084fc','#f472b6','#ffffff'];
                var shapes = ['rect','circle','ribbon'];

                function resize() {
                    W = canvas.width  = canvas.offsetWidth;
                    H = canvas.height = canvas.offsetHeight;
                }
                resize();
                window.addEventListener('resize', resize);

                for (var i = 0; i < 55; i++) {
                    pieces.push({
                        x: Math.random() * W,
                        y: Math.random() * H - H,
                        w: Math.random() * 7 + 4,
                        h: Math.random() * 4 + 2,
                        color: colors[Math.floor(Math.random() * colors.length)],
                        shape: shapes[Math.floor(Math.random() * shapes.length)],
                        speed: Math.random() * 1.2 + 0.4,
                        angle: Math.random() * Math.PI * 2,
                        spin:  (Math.random() - 0.5) * 0.12,
                        drift: (Math.random() - 0.5) * 0.5,
                        opacity: Math.random() * 0.5 + 0.5
                    });
                }

                var running = true;
                function draw() {
                    if (!running) return;
                    ctx.clearRect(0, 0, W, H);
                    pieces.forEach(function(p) {
                        ctx.save();
                        ctx.globalAlpha = p.opacity;
                        ctx.translate(p.x, p.y);
                        ctx.rotate(p.angle);
                        ctx.fillStyle = p.color;
                        if (p.shape === 'circle') {
                            ctx.beginPath();
                            ctx.arc(0, 0, p.w / 2, 0, Math.PI * 2);
                            ctx.fill();
                        } else if (p.shape === 'ribbon') {
                            ctx.beginPath();
                            ctx.moveTo(-p.w, 0);
                            ctx.quadraticCurveTo(0, -p.h, p.w, 0);
                            ctx.quadraticCurveTo(0, p.h, -p.w, 0);
                            ctx.fill();
                        } else {
                            ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
                        }
                        ctx.restore();

                        p.y += p.speed;
                        p.x += p.drift;
                        p.angle += p.spin;

                        if (p.y > H + 10) {
                            p.y = -10;
                            p.x = Math.random() * W;
                        }
                    });
                    requestAnimationFrame(draw);
                }
                draw();

                setTimeout(function() { running = false; ctx.clearRect(0, 0, W, H); }, 12000);
            });
        })();
        </script>
        <?php endif; ?>
        <div class="ivy-sidebar-container ivy-celebrate-v2" style="padding-top:0!important;">

                <!-- Birthdays -->
                <div class="ivy-celebrate-section">
                    <div class="bamboo-styled-label">🎂 Birthdays</div>
                    <?php
                    $b_today    = array_filter($birthdays, fn($e) => $e['is_today']);
                    $b_upcoming = array_filter($birthdays, fn($e) => !$e['is_today']);
                    if (empty($birthdays)): ?>
                        <div class="ivy-celebrate-none">None this week</div>
                    <?php else: ?>
                        <?php foreach ($b_today as $e): ?>
                            <div class="ivy-celebrate-row ivy-celebrate-today">
                                <span class="ivy-celebrate-name"><?php echo esc_html($e['name']); ?></span>
                                <span class="ivy-celebrate-meta today">Today! 🎂</span>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($b_today && $b_upcoming): ?>
                            <div class="ivy-celebrate-divider"></div>
                        <?php endif; ?>
                        <?php foreach ($b_upcoming as $e): ?>
                            <div class="ivy-celebrate-row">
                                <span class="ivy-celebrate-name"><?php echo esc_html($e['name']); ?></span>
                                <span class="ivy-celebrate-meta"><?php echo esc_html($e['date']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Anniversaries -->
                <div class="ivy-celebrate-section">
                    <div class="bamboo-styled-label">🎉 Anniversaries</div>
                    <?php
                    $a_today    = array_filter($anniversaries, fn($e) => $e['is_today']);
                    $a_upcoming = array_filter($anniversaries, fn($e) => !$e['is_today']);
                    if (empty($anniversaries)): ?>
                        <div class="ivy-celebrate-none">None this week</div>
                    <?php else: ?>
                        <?php foreach ($a_today as $e): ?>
                            <div class="ivy-celebrate-row ivy-celebrate-today">
                                <span class="ivy-celebrate-name"><?php echo esc_html($e['name']); ?></span>
                                <span class="ivy-celebrate-meta today">Today! 🎉<?php if ($e['years']): ?> · <?php echo esc_html($e['years']); ?><?php endif; ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($a_today && $a_upcoming): ?>
                            <div class="ivy-celebrate-divider"></div>
                        <?php endif; ?>
                        <?php foreach ($a_upcoming as $e): ?>
                            <div class="ivy-celebrate-row">
                                <span class="ivy-celebrate-name"><?php echo esc_html($e['name']); ?></span>
                                <span class="ivy-celebrate-meta"><?php echo esc_html($e['date']); ?><?php if ($e['years']): ?> · <?php echo esc_html($e['years']); ?><?php endif; ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

        </div>
    </div>
    <?php
    return ob_get_clean();
});