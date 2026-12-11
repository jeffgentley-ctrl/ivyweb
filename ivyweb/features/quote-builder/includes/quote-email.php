<?php
/**
 * "Email to customer" on a saved quote.
 *
 * Opens a small form (to, cc, subject, message — all editable) and only
 * sends when the rep clicks "Send email" and confirms. Nothing is ever
 * emailed automatically, so testing can't send anything by accident.
 *
 * The quote goes out as a PDF attachment. Sender:
 *   - "Send as the salesperson" on (Quote Settings): From and Reply-To are
 *     the rep who prepared the quote. Works when the site's mail setup is
 *     allowed to send as that address (see README).
 *   - off: From is the site's normal address with the rep's name on it
 *     ("Jeff G (Trash Flow)"); replies still go to the rep.
 * The rep gets a blind copy (ticked by default), since it won't be in their
 * Outlook Sent folder. Every send is logged on the quote (_tfqb_emails).
 */
if (!defined('ABSPATH')) {
    exit;
}

const TFQB_EMAIL_LOG_META = '_tfqb_emails';

function tfqb_email_defaults(): array {
    return [
        'email_send_as_rep' => 1,
        'email_subject' => 'Your Trash Flow quote for {business}',
        'email_message' => "Hi {first_name},\n\nThanks for taking the time to look at Trash Flow. Your quote ({quote_no}) is attached. It's good until {valid_until}.\n\nIf you have any questions, just reply to this email or give me a call.\n\n{rep_name}\n{rep_title}, Trash Flow\n{rep_phone}\n{rep_email}",
    ];
}

function tfqb_email_setting(string $key) {
    $d = tfqb_email_defaults();
    $opts = get_option('tfqb_settings', []);
    if (is_array($opts) && array_key_exists($key, $opts) && ($opts[$key] !== '' || $key === 'email_send_as_rep')) {
        return $opts[$key];
    }
    return $d[$key] ?? '';
}

/** Who the email comes from: the rep who prepared the quote, else the person sending. */
function tfqb_email_sender(array $rec): array {
    $meta = $rec['meta'];
    $user = wp_get_current_user();
    $email = trim((string)($meta['sales_email'] ?? ''));
    $name = trim((string)($meta['salesperson'] ?? ''));
    if (!is_email($email)) {
        $email = $user && $user->exists() ? (string)$user->user_email : '';
    }
    if ($name === '') {
        $name = $user && $user->exists() ? (string)$user->display_name : 'Trash Flow';
    }
    return [
        'name'  => $name,
        'email' => $email,
        'title' => trim((string)($meta['sales_title'] ?? 'Sales Consultant')),
        'phone' => trim((string)($meta['sales_phone'] ?? '')),
    ];
}

/** Fill {placeholders} in the default subject/message for one quote. */
function tfqb_email_fill(string $text, array $rec, string $contactName = ''): string {
    $meta = $rec['meta'];
    $rep = tfqb_email_sender($rec);
    $contact = $contactName !== '' ? $contactName : trim((string)($meta['contact_name'] ?? ''));
    $first = $contact !== '' ? preg_split('/\s+/', $contact)[0] : 'there';
    $out = strtr($text, [
        '{first_name}'  => $first,
        '{contact}'     => $contact,
        '{business}'    => (string)($meta['business_name'] ?? ''),
        '{quote_no}'    => (string)($meta['quote_no'] ?? ''),
        '{valid_until}' => tfqb_long_date($meta['expires_ts'] ?? 0, (string)($meta['expires_label'] ?? '')),
        '{rep_name}'    => $rep['name'],
        '{rep_title}'   => $rep['title'],
        '{rep_phone}'   => $rep['phone'],
        '{rep_email}'   => $rep['email'],
    ]);
    // Drop lines a blank placeholder left empty at the end (e.g. no phone).
    return trim((string)preg_replace("/\n{3,}/", "\n\n", preg_replace("/[ \t]+\n/", "\n", $out)));
}

/** Hold List contacts with an email address, for the "To" picker. */
function tfqb_email_contacts(array $rec): array {
    $hlId = (int)preg_replace('/\D/', '', (string)($rec['inputs']['customer_id'] ?? ''));
    if ($hlId <= 0 || !function_exists('ivy_esign_hl_fetch')) {
        return [];
    }
    $hl = ivy_esign_hl_fetch($hlId);
    if (empty($hl['ok'])) {
        return [];
    }
    return array_values(array_filter((array)$hl['contacts'], static fn($c) => is_email((string)($c['email'] ?? ''))));
}

function tfqb_email_log(int $postId): array {
    $log = get_post_meta($postId, TFQB_EMAIL_LOG_META, true);
    return is_array($log) ? $log : [];
}

/** Can this quote be emailed right now? Expired/superseded quotes can't. */
function tfqb_email_allowed(array $rec): bool {
    return in_array((string)$rec['status'], ['active', 'accepted'], true);
}

/** The button + form on a saved quote. */
function tfqb_email_button_html(int $id, array $rec, string $label = 'Email to customer', bool $primary = false): string {
    if (!tfqb_user_can_view_quote($id)) {
        return '';
    }
    $log = tfqb_email_log($id);
    $last = $log ? end($log) : null;
    $lastHtml = '';
    if ($last && !empty($last['ok'])) {
        $lastHtml = '<span class="tfqb-em-last">Emailed to ' . esc_html((string)$last['to']) . ' &middot; '
            . esc_html(date('M j, g:ia', strtotime((string)$last['at']))) . '</span>';
    }
    if (!tfqb_email_allowed($rec)) {
        return $lastHtml;
    }

    $rep = tfqb_email_sender($rec);
    $contacts = tfqb_email_contacts($rec);
    $contactName = trim((string)($rec['meta']['contact_name'] ?? ''));
    $toEmail = '';
    foreach ($contacts as $c) {
        if ($contactName === '' || strcasecmp(trim((string)$c['name']), $contactName) === 0) {
            $toEmail = (string)$c['email'];
            $contactName = $contactName !== '' ? $contactName : (string)$c['name'];
            break;
        }
    }
    $asRep = (bool)tfqb_email_setting('email_send_as_rep');
    $fromLabel = $asRep
        ? $rep['name'] . ' <' . $rep['email'] . '>'
        : $rep['name'] . ' (Trash Flow) — the site\'s address; replies go to ' . $rep['email'];
    $return = remove_query_arg(['tfqb_msg', 'tfqb_err', 'tfqb_to', 'superseded', 'ive_accepted', 'ive_notified'], wp_unslash($_SERVER['REQUEST_URI'] ?? ''));

    ob_start();
    ?>
    <details class="tfqb-em">
      <summary class="button tfqb-btn<?php echo $primary ? ' button-primary tfqb-btn-primary' : ''; ?>"><?php echo esc_html($label); ?></summary>
      <div class="tfqb-em-pop">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tfqb-em-form">
          <input type="hidden" name="action" value="tfqb_email_quote">
          <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
          <input type="hidden" name="tfqb_return" value="<?php echo esc_attr($return); ?>">
          <?php wp_nonce_field('tfqb_email_quote_' . $id); ?>
          <p class="tfqb-em-from"><strong>From:</strong> <?php echo esc_html($fromLabel); ?></p>
          <?php if ($contacts): ?>
          <label>Hold List contact</label>
          <select class="tfqb-em-pick">
            <option value="">Pick a contact…</option>
            <?php foreach ($contacts as $c): ?>
            <option value="<?php echo esc_attr((string)$c['email']); ?>" <?php selected($toEmail, (string)$c['email']); ?>><?php echo esc_html($c['name'] . ' (' . $c['email'] . ')'); ?></option>
            <?php endforeach; ?>
          </select>
          <?php endif; ?>
          <label>To</label>
          <input type="text" name="to" required value="<?php echo esc_attr($toEmail); ?>" placeholder="customer@example.com">
          <label>Cc <span class="tfqb-em-opt">(optional, separate with commas)</span></label>
          <input type="text" name="cc" value="">
          <label>Subject</label>
          <input type="text" name="subject" required value="<?php echo esc_attr(tfqb_email_fill((string)tfqb_email_setting('email_subject'), $rec, $contactName)); ?>">
          <label>Message</label>
          <textarea name="message" rows="9" required><?php echo esc_textarea(tfqb_email_fill((string)tfqb_email_setting('email_message'), $rec, $contactName)); ?></textarea>
          <p class="tfqb-em-attach">Attached: <?php echo esc_html(tfqb_customer_pdf_filename($rec)); ?></p>
          <label class="tfqb-em-check"><input type="checkbox" name="copy_me" value="1" checked> Send a copy to <?php echo esc_html($rep['email'] !== '' ? $rep['email'] : 'me'); ?></label>
          <p class="tfqb-em-actions">
            <button type="submit" class="button button-primary tfqb-btn tfqb-btn-primary">Send email</button>
            <span class="tfqb-em-note">Nothing is sent until you click Send email and confirm.</span>
          </p>
        </form>
      </div>
    </details>
    <?php echo $lastHtml; // phpcs:ignore -- escaped above ?>
    <script>
    (function () {
      var forms = document.querySelectorAll('.tfqb-em-form:not([data-ready])');
      forms.forEach(function (f) {
        f.setAttribute('data-ready', '1');
        var pick = f.querySelector('.tfqb-em-pick');
        if (pick) pick.addEventListener('change', function () { if (pick.value) f.to.value = pick.value; });
        f.addEventListener('submit', function (ev) {
          var btn = f.querySelector('button[type=submit]');
          if (!window.confirm('Send this quote to ' + f.to.value + ' now?')) { ev.preventDefault(); return; }
          setTimeout(function () { btn.disabled = true; btn.textContent = 'Sending…'; }, 0);
        });
      });
    })();
    </script>
    <?php
    return (string)ob_get_clean();
}

/** "a@x.com, b@y.com" -> list of valid addresses, or null if any is invalid. */
function tfqb_email_parse_list(string $raw, int $max = 5): ?array {
    $out = [];
    foreach (preg_split('/[,;\s]+/', $raw) as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }
        $e = sanitize_email($part);
        if (!is_email($e)) {
            return null;
        }
        $out[strtolower($e)] = $e;
    }
    return count($out) > $max ? null : array_values($out);
}

add_action('admin_post_tfqb_email_quote', static function (): void {
    $id = (int)($_POST['id'] ?? 0);
    if (!current_user_can(tfqb_cap())) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_email_quote_' . $id);
    $rec = tfqb_user_can_view_quote($id) ? tfqb_get_quote($id) : null;
    if (!$rec) {
        wp_die('Quote not found', 404);
    }
    $return = wp_validate_redirect(esc_url_raw(wp_unslash($_POST['tfqb_return'] ?? '')), tfqb_admin_url('tfqb-view', ['id' => $id]));
    $back = static function (array $args) use ($return): void {
        wp_safe_redirect(add_query_arg($args, $return));
        exit;
    };
    if (!tfqb_email_allowed($rec)) {
        $back(['tfqb_err' => rawurlencode('This quote is ' . $rec['status'] . ', so it can\'t be emailed. Copy it to a new quote first.')]);
    }

    $to = tfqb_email_parse_list((string)wp_unslash($_POST['to'] ?? ''));
    $cc = tfqb_email_parse_list((string)wp_unslash($_POST['cc'] ?? ''));
    $subject = trim(sanitize_text_field(wp_unslash((string)($_POST['subject'] ?? ''))));
    $message = trim(sanitize_textarea_field(wp_unslash((string)($_POST['message'] ?? ''))));
    if (!$to || $cc === null) {
        $back(['tfqb_err' => rawurlencode('Check the email addresses (up to 5, separated by commas). Nothing was sent.')]);
    }
    if ($subject === '' || $message === '') {
        $back(['tfqb_err' => rawurlencode('Add a subject and a message. Nothing was sent.')]);
    }

    $rep = tfqb_email_sender($rec);
    $asRep = (bool)tfqb_email_setting('email_send_as_rep') && is_email($rep['email']);
    $headers = ['Content-Type: text/plain; charset=UTF-8'];
    $fromName = str_replace(['"', "\r", "\n"], '', $rep['name']);
    if (is_email($rep['email'])) {
        $headers[] = 'Reply-To: "' . $fromName . '" <' . $rep['email'] . '>';
    }
    if ($asRep) {
        $headers[] = 'From: "' . $fromName . '" <' . $rep['email'] . '>';
    }
    foreach ($cc as $c) {
        $headers[] = 'Cc: ' . $c;
    }
    if (!empty($_POST['copy_me']) && is_email($rep['email'])) {
        $headers[] = 'Bcc: ' . $rep['email'];
    }
    // Site-address mode: keep the site's From address, but show the rep's name on it.
    $nameFilter = static fn() => $fromName . ' (Trash Flow)';
    if (!$asRep) {
        add_filter('wp_mail_from_name', $nameFilter, 99);
    }

    $file = '';
    $why = '';
    $catch = static function ($err) use (&$why): void {
        if (is_wp_error($err)) {
            $why = $err->get_error_message();
        }
    };
    try {
        [$pdfBytes, $pdfName] = tfqb_customer_pdf($rec); // proposal package (or plain quote)
        $file = tfqb_pdf_temp_file($pdfBytes, $pdfName);
        add_action('wp_mail_failed', $catch);
        $ok = wp_mail($to, $subject, $message, $headers, [$file]);
        remove_action('wp_mail_failed', $catch);
    } catch (\Throwable $e) {
        $ok = false;
        $why = $e->getMessage();
    }
    tfqb_pdf_temp_cleanup($file);
    if (!$asRep) {
        remove_filter('wp_mail_from_name', $nameFilter, 99);
    }

    $log = tfqb_email_log($id);
    $log[] = [
        'at'    => current_time('mysql'),
        'by'    => get_current_user_id(),
        'to'    => implode(', ', $to),
        'cc'    => implode(', ', $cc),
        'from'  => $asRep ? $rep['email'] : 'site address',
        'ok'    => $ok ? 1 : 0,
        'error' => $ok ? '' : $why,
    ];
    update_post_meta($id, TFQB_EMAIL_LOG_META, array_slice($log, -20));

    if (!$ok) {
        $back(['tfqb_err' => rawurlencode('The email did not go out' . ($why !== '' ? ': ' . $why : '.') . ' If it says the sender isn\'t allowed, turn off "Send as the salesperson" in Quote Settings.')]);
    }
    $back(['tfqb_msg' => 'emailed', 'tfqb_to' => rawurlencode(implode(', ', $to))]);
});
