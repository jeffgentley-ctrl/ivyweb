<?php
/**
 * Shortcode: [ivy_pto_request]
 * PTO Request Form
 *
 * Renders a time-off request form for logged-in users.
 * Submits requests to BambooHR via REST API (PUT /v1/employees/{id}/time_off/request).
 * BambooHR handles approval workflow and notification emails.
 *
 * Also contains: ivy_bamboo_api_request() helper and wp_ajax_ivy_submit_pto handler.
 *
 * Depends on: helpers.php (ivy_get_bamboo_setting, ivy_log_error)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Helper: make an authenticated BambooHR API request
 */
function ivy_bamboo_api_request($method, $endpoint, $body = null) {
    $api_key   = ivy_get_bamboo_setting('bamboo_api_key');
    $subdomain = ivy_get_bamboo_setting('bamboo_subdomain');

    if (!$api_key || !$subdomain) return new WP_Error('no_config', 'BambooHR API not configured.');

    $url  = "https://api.bamboohr.com/api/gateway.php/{$subdomain}/v1/{$endpoint}";
    $args = [
        'method'  => $method,
        'timeout' => 30,
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode($api_key . ':x'),
            'Content-Type'  => 'application/json',
            'Accept'        => 'application/json',
        ],
    ];
    if ($body !== null) {
        $args['body'] = json_encode($body);
    }

    $response = wp_remote_request($url, $args);
    if (is_wp_error($response)) return $response;

    $code = wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true);

    if ($code >= 400) {
        $msg = $data['errors'][0]['message'] ?? $data['message'] ?? "BambooHR API error (HTTP {$code})";
        return new WP_Error('bamboo_api', $msg);
    }

    return $data;
}

/**
 * [ivy_pto_request] shortcode
 * Renders a time-off request form for logged-in users.
 */
add_shortcode('ivy_pto_request', function() {
    if (!is_user_logged_in()) {
        return '<p>You must be logged in to request time off.</p>';
    }

    $user_id    = get_current_user_id();
    $bamboo_id  = get_user_meta($user_id, 'bamboohr_id', true);
    $nonce      = wp_create_nonce('ivy_pto_nonce');
    $ajax_url   = admin_url('admin-ajax.php');

    $time_off_types = [
        83 => 'Regular PTO',
        84 => 'Sick / Unplanned PTO',
        86 => 'Flex / Unpaid Time Off',
        88 => 'Bereavement Leave',
    ];

    ob_start();

    if (!$bamboo_id) : ?>
        <div style="background:#fff3cd;border:1px solid #ffc107;border-radius:8px;padding:20px;max-width:560px;">
            <strong>Account not linked to BambooHR.</strong>
            <p style="margin:8px 0 0;">Your WordPress account hasn't been matched to a BambooHR employee record yet. Please contact HR or IT to get this set up.</p>
        </div>
    <?php else : ?>
        <div id="ivy-pto-wrap" style="max-width:560px;">

            <div id="ivy-pto-success" style="display:none;background:#d4edda;border:1px solid #c3e6cb;border-radius:8px;padding:20px;margin-bottom:16px;">
                <strong>&#10003; Request submitted!</strong>
                <p style="margin:8px 0 0;">Your time-off request has been sent to BambooHR. You'll receive an email confirmation and approval notification as normal.</p>
                <button type="button" onclick="document.getElementById('ivy-pto-success').style.display='none';document.getElementById('ivy-pto-form').style.display='';"
                    style="margin-top:12px;padding:6px 14px;border:1px solid #28a745;border-radius:6px;background:#fff;cursor:pointer;color:#28a745;font-weight:600;">
                    Submit Another
                </button>
            </div>

            <div id="ivy-pto-error" style="display:none;background:#f8d7da;border:1px solid #f5c6cb;border-radius:8px;padding:16px;margin-bottom:16px;">
                <strong>Error:</strong> <span id="ivy-pto-error-msg"></span>
            </div>

            <form id="ivy-pto-form" style="background:#fff;border:1px solid #ddd;border-radius:10px;padding:28px;">
                <h3 style="margin:0 0 20px;font-size:1.1rem;">Request Time Off</h3>

                <div style="margin-bottom:16px;">
                    <label style="display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:5px;">Time Off Type</label>
                    <select id="ivy-pto-type" required style="width:100%;padding:9px 10px;border:1px solid #ccc;border-radius:6px;font-size:14px;">
                        <option value="">— Select type —</option>
                        <?php foreach ($time_off_types as $id => $label) : ?>
                            <option value="<?php echo $id; ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div style="display:flex;gap:14px;margin-bottom:16px;">
                    <div style="flex:1;">
                        <label style="display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:5px;">Start Date</label>
                        <input type="date" id="ivy-pto-start" required
                               min="<?php echo date('Y-m-d'); ?>"
                               style="width:100%;padding:9px 10px;border:1px solid #ccc;border-radius:6px;font-size:14px;">
                    </div>
                    <div style="flex:1;">
                        <label style="display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:5px;">End Date</label>
                        <input type="date" id="ivy-pto-end" required
                               min="<?php echo date('Y-m-d'); ?>"
                               style="width:100%;padding:9px 10px;border:1px solid #ccc;border-radius:6px;font-size:14px;">
                    </div>
                </div>

                <!-- Partial day toggle -->
                <div style="margin-bottom:16px;">
                    <label style="display:flex;align-items:center;gap:8px;font-size:14px;cursor:pointer;">
                        <input type="checkbox" id="ivy-pto-partial">
                        This is a partial day (I'm only out for part of the day)
                    </label>
                </div>

                <!-- Partial day time fields — hidden unless partial is checked -->
                <div id="ivy-pto-partial-fields" style="display:none;background:#f8f9fa;border-radius:8px;padding:16px;margin-bottom:16px;">
                    <p style="margin:0 0 12px;font-size:13px;color:#555;">Enter the time range you'll be out. Hours will be calculated automatically.</p>
                    <div style="display:flex;gap:14px;">
                        <div style="flex:1;">
                            <label style="display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:5px;">From</label>
                            <input type="time" id="ivy-pto-time-start" style="width:100%;padding:9px 10px;border:1px solid #ccc;border-radius:6px;font-size:14px;">
                        </div>
                        <div style="flex:1;">
                            <label style="display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:5px;">To</label>
                            <input type="time" id="ivy-pto-time-end" style="width:100%;padding:9px 10px;border:1px solid #ccc;border-radius:6px;font-size:14px;">
                        </div>
                    </div>
                    <div id="ivy-pto-hours-preview" style="margin-top:10px;font-size:13px;color:#0073aa;font-weight:600;"></div>
                </div>

                <div style="margin-bottom:20px;">
                    <label style="display:block;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#666;margin-bottom:5px;">Note <span style="font-weight:400;text-transform:none;">(optional)</span></label>
                    <textarea id="ivy-pto-note" rows="3"
                              placeholder="Any additional details for your manager..."
                              style="width:100%;padding:9px 10px;border:1px solid #ccc;border-radius:6px;font-size:14px;resize:vertical;font-family:inherit;"></textarea>
                </div>

                <div id="ivy-pto-summary" style="display:none;background:#e8f4fd;border-radius:6px;padding:12px 14px;margin-bottom:16px;font-size:14px;color:#01579b;"></div>

                <button type="button" id="ivy-pto-submit"
                        style="width:100%;padding:11px;background:var(--ivy-action,#0073aa);color:#fff;border:none;border-radius:7px;font-size:15px;font-weight:700;cursor:pointer;">
                    Submit Request
                </button>
                <p style="text-align:center;font-size:12px;color:#999;margin:10px 0 0;">
                    This request will be sent to BambooHR and your manager will be notified for approval.
                </p>
            </form>
        </div>

        <script>
        (function() {
            var startEl    = document.getElementById('ivy-pto-start');
            var endEl      = document.getElementById('ivy-pto-end');
            var partialEl  = document.getElementById('ivy-pto-partial');
            var tStartEl   = document.getElementById('ivy-pto-time-start');
            var tEndEl     = document.getElementById('ivy-pto-time-end');
            var partFields = document.getElementById('ivy-pto-partial-fields');
            var preview    = document.getElementById('ivy-pto-hours-preview');
            var summary    = document.getElementById('ivy-pto-summary');
            var submitBtn  = document.getElementById('ivy-pto-submit');

            // Show/hide partial day fields
            partialEl.addEventListener('change', function() {
                partFields.style.display = this.checked ? '' : 'none';
                if (!this.checked) { preview.textContent = ''; }
                updateSummary();
            });

            // Keep end date >= start date
            startEl.addEventListener('change', function() {
                if (endEl.value && endEl.value < this.value) endEl.value = this.value;
                endEl.min = this.value;
                updateSummary();
            });
            endEl.addEventListener('change', updateSummary);

            // Calculate hours from time inputs
            function calcHours() {
                if (!tStartEl.value || !tEndEl.value) return null;
                var start = tStartEl.value.split(':').map(Number);
                var end   = tEndEl.value.split(':').map(Number);
                var mins  = (end[0] * 60 + end[1]) - (start[0] * 60 + start[1]);
                return mins > 0 ? Math.round(mins / 60 * 10) / 10 : null;
            }

            tStartEl.addEventListener('change', function() { updateHoursPreview(); updateSummary(); });
            tEndEl.addEventListener('change',   function() { updateHoursPreview(); updateSummary(); });

            function updateHoursPreview() {
                var h = calcHours();
                preview.textContent = h !== null ? h + ' hour' + (h !== 1 ? 's' : '') + ' will be submitted to BambooHR' : '';
            }

            // Build a readable summary before submit
            function updateSummary() {
                var typeEl = document.getElementById('ivy-pto-type');
                var type   = typeEl.options[typeEl.selectedIndex]?.text || '';
                var start  = startEl.value;
                var end    = endEl.value;
                if (!type || !start || !end) { summary.style.display = 'none'; return; }

                var txt = type + ' — ';
                if (start === end) {
                    txt += formatDate(start);
                } else {
                    txt += formatDate(start) + ' to ' + formatDate(end);
                }

                if (partialEl.checked) {
                    var h = calcHours();
                    if (h) txt += ' (' + h + ' hr' + (h !== 1 ? 's' : '') + ')';
                } else {
                    var days = countWeekdays(start, end);
                    txt += ' (' + (days * 8) + ' hrs / ' + days + ' day' + (days !== 1 ? 's' : '') + ')';
                }

                summary.textContent = txt;
                summary.style.display = '';
            }

            document.getElementById('ivy-pto-type').addEventListener('change', updateSummary);

            function formatDate(str) {
                var d = new Date(str + 'T00:00:00');
                return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
            }

            // Count Mon-Fri days between two date strings inclusive
            function countWeekdays(startStr, endStr) {
                var cur   = new Date(startStr + 'T00:00:00');
                var end   = new Date(endStr + 'T00:00:00');
                var count = 0;
                while (cur <= end) {
                    var d = cur.getDay();
                    if (d !== 0 && d !== 6) count++;
                    cur.setDate(cur.getDate() + 1);
                }
                return count || 1;
            }

            // Submit
            submitBtn.addEventListener('click', function() {
                var typeId  = document.getElementById('ivy-pto-type').value;
                var start   = startEl.value;
                var end     = endEl.value;
                var note    = document.getElementById('ivy-pto-note').value.trim();
                var partial = partialEl.checked;
                var errDiv  = document.getElementById('ivy-pto-error');
                var errMsg  = document.getElementById('ivy-pto-error-msg');

                errDiv.style.display = 'none';

                if (!typeId) { errMsg.textContent = 'Please select a time-off type.'; errDiv.style.display = ''; return; }
                if (!start)  { errMsg.textContent = 'Please select a start date.'; errDiv.style.display = ''; return; }
                if (!end)    { errMsg.textContent = 'Please select an end date.'; errDiv.style.display = ''; return; }
                if (end < start) { errMsg.textContent = 'End date must be on or after start date.'; errDiv.style.display = ''; return; }

                var hours = null;
                if (partial) {
                    hours = calcHours();
                    if (!hours) { errMsg.textContent = 'Please enter valid start and end times for your partial day.'; errDiv.style.display = ''; return; }
                }

                submitBtn.disabled = true;
                submitBtn.textContent = 'Submitting…';

                var fd = new FormData();
                fd.append('action',   'ivy_submit_pto');
                fd.append('nonce',    '<?php echo esc_js($nonce); ?>');
                fd.append('type_id',  typeId);
                fd.append('start',    start);
                fd.append('end',      end);
                fd.append('note',     note);
                fd.append('partial',  partial ? '1' : '0');
                if (hours !== null) fd.append('hours', hours);
                if (partial && tStartEl.value) fd.append('time_start', tStartEl.value);
                if (partial && tEndEl.value)   fd.append('time_end',   tEndEl.value);

                fetch('<?php echo esc_js($ajax_url); ?>', { method: 'POST', body: fd })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Submit Request';
                        if (data.success) {
                            document.getElementById('ivy-pto-form').style.display    = 'none';
                            document.getElementById('ivy-pto-success').style.display = '';
                        } else {
                            errMsg.textContent   = data.data || 'Something went wrong. Please try again.';
                            errDiv.style.display = '';
                        }
                    })
                    .catch(function() {
                        submitBtn.disabled     = false;
                        submitBtn.textContent  = 'Submit Request';
                        errMsg.textContent     = 'Network error. Please check your connection and try again.';
                        errDiv.style.display   = '';
                    });
            });
        })();
        </script>
    <?php endif;

    return ob_get_clean();
});

/**
 * AJAX handler: submit the PTO request to BambooHR
 */
add_action('wp_ajax_ivy_submit_pto', function() {
    check_ajax_referer('ivy_pto_nonce', 'nonce');

    $user_id   = get_current_user_id();
    $bamboo_id = get_user_meta($user_id, 'bamboohr_id', true);

    if (!$bamboo_id) {
        wp_send_json_error('Your account is not linked to BambooHR. Please contact HR or IT.');
    }

    $type_id    = intval($_POST['type_id'] ?? 0);
    $start      = sanitize_text_field($_POST['start']      ?? '');
    $end        = sanitize_text_field($_POST['end']        ?? '');
    $note       = sanitize_textarea_field($_POST['note']   ?? '');
    $partial    = ($_POST['partial'] ?? '0') === '1';
    $hours      = isset($_POST['hours']) ? floatval($_POST['hours']) : null;
    $time_start = sanitize_text_field($_POST['time_start'] ?? '');
    $time_end   = sanitize_text_field($_POST['time_end']   ?? '');

    $valid_types = [83, 84, 86, 88];
    if (!in_array($type_id, $valid_types, true)) {
        wp_send_json_error('Invalid time-off type.');
    }

    if (!$start || !$end || $end < $start) {
        wp_send_json_error('Invalid dates.');
    }

    // Calculate hours if not a partial day
    if (!$partial || !$hours) {
        $cur      = new DateTime($start);
        $end_dt   = new DateTime($end);
        $weekdays = 0;
        while ($cur <= $end_dt) {
            $dow = (int) $cur->format('N');
            if ($dow <= 5) $weekdays++;
            $cur->modify('+1 day');
        }
        $hours = max(1, $weekdays) * 8;
    }

    // Build the note — prepend time range for partial days
    $full_note = '';
    if ($partial && $time_start && $time_end) {
        // Format 24h time strings (e.g. "11:00") to 12h display (e.g. "11:00 AM")
        $fmt = function($t) {
            $parts = explode(':', $t);
            $h = intval($parts[0]);
            $m = $parts[1] ?? '00';
            $ap = $h >= 12 ? 'PM' : 'AM';
            $h12 = $h % 12 ?: 12;
            return $h12 . ':' . $m . ' ' . $ap;
        };
        $full_note = $fmt($time_start) . ' - ' . $fmt($time_end);
        if ($note) {
            $full_note .= "\n" . $note;
        }
    } else {
        $full_note = $note;
    }

    // BambooHR Add Time Off Request
    // PUT /v1/employees/{id}/time_off/request
    $amount_str = (fmod($hours, 1) === 0.0) ? number_format($hours, 0, '.', '') : number_format($hours, 2, '.', '');
    $xml = '<?xml version="1.0"?>' . "\n" .
        '<request>' . "\n" .
        '  <status>requested</status>' . "\n" .
        '  <start>' . esc_xml($start) . '</start>' . "\n" .
        '  <end>' . esc_xml($end) . '</end>' . "\n" .
        '  <timeOffTypeId>' . intval($type_id) . '</timeOffTypeId>' . "\n" .
        '  <amount>' . $amount_str . '</amount>' . "\n" .
        ( $full_note ? '  <note>' . esc_xml($full_note) . '</note>' . "\n" : '' ) .
        '</request>';

    $api_key   = ivy_get_bamboo_setting('bamboo_api_key');
    $subdomain = ivy_get_bamboo_setting('bamboo_subdomain');

    if (!$api_key || !$subdomain) {
        wp_send_json_error('BambooHR API not configured.');
    }

    $url      = "https://api.bamboohr.com/api/gateway.php/{$subdomain}/v1/employees/{$bamboo_id}/time_off/request";

    // Log what we're sending for debugging
    error_log('[IvyWeb PTO] URL: ' . $url);
    error_log('[IvyWeb PTO] XML: ' . $xml);

    $response = wp_remote_request($url, [
        'method'  => 'PUT',
        'timeout' => 30,
        'headers' => [
            'Authorization' => 'Basic ' . base64_encode($api_key . ':x'),
            'Content-Type'  => 'application/xml',
            'Accept'        => 'application/xml',
        ],
        'body' => $xml,
    ]);

    if (is_wp_error($response)) {
        wp_send_json_error($response->get_error_message());
    }

    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    error_log('[IvyWeb PTO] Response code: ' . $code);
    error_log('[IvyWeb PTO] Response body: ' . $body);

    if ($code >= 400) {
        preg_match('/<message>(.*?)<\/message>/is', $body, $m);
        $msg = $m[1] ?? $body;
        wp_send_json_error('HTTP ' . $code . ': ' . substr(wp_strip_all_tags($msg), 0, 400));
    }

    $result = true;

    wp_send_json_success();
});