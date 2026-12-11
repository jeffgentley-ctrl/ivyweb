<?php
/**
 * Deals: a quote and its purchase agreement as one thing with one status.
 *
 *   Quote ready → Emailed → Accepted → Out for signature → Signed
 *   (or closed: Expired, Superseded, Cancelled)
 *
 * The stage comes from what already exists — the quote's status, its email
 * log, and the agreement record E-Sign keeps on the quote (_tfqb_agreement) —
 * so there's nothing extra to keep in step.
 *
 * Who does what: the rep emails the quote and marks it accepted. The admin
 * team sends the agreement through BoldSign (the signed copy has payment
 * details, so it stays with them) and marks it sent and signed. The rep sees
 * the status and gets an email when it's signed, never the signed file.
 */
if (!defined('ABSPATH')) {
    exit;
}

const TFQB_AGREEMENT_META = '_tfqb_agreement';

/** Stages in order (the step bar), then closed states. */
function tfqb_deal_stages(): array {
    return [
        'quoted'  => 'Quote ready',
        'sent'    => 'Emailed',
        'accepted' => 'Accepted',
        'signing' => 'Out for signature',
        'signed'  => 'Signed',
    ];
}

function tfqb_deal_closed_stages(): array {
    return ['expired' => 'Expired', 'superseded' => 'Superseded', 'cancelled' => 'Cancelled'];
}

/** Label for a stage, as the lists show it. */
function tfqb_deal_stage_label(string $stage): string {
    if ($stage === 'accepted') {
        return 'Accepted · ready to send';
    }
    return tfqb_deal_stages()[$stage] ?? tfqb_deal_closed_stages()[$stage] ?? ucfirst($stage);
}

/**
 * Pure stage rule.
 * @param string     $quoteStatus active | accepted | expired | superseded
 * @param array|null $agreement   the agreement record, if the quote was accepted
 * @param int        $emailsSent  successful "Email to customer" sends
 */
function tfqb_deal_stage_from(string $quoteStatus, ?array $agreement, int $emailsSent): string {
    if ($agreement && !empty($agreement['status'])) {
        return [
            'ready'     => 'accepted',
            'sent'      => 'signing',
            'signed'    => 'signed',
            'cancelled' => 'cancelled',
        ][(string)$agreement['status']] ?? 'accepted';
    }
    if (in_array($quoteStatus, ['expired', 'superseded'], true)) {
        return $quoteStatus;
    }
    return $emailsSent > 0 ? 'sent' : 'quoted';
}

/** The agreement record on a quote, or null. */
function tfqb_deal_agreement(int $id): ?array {
    $a = get_post_meta($id, TFQB_AGREEMENT_META, true);
    return is_array($a) && !empty($a['status']) ? $a : null;
}

function tfqb_deal_emails_sent(int $id): int {
    $n = 0;
    foreach (tfqb_email_log($id) as $e) {
        if (!empty($e['ok'])) {
            $n++;
        }
    }
    return $n;
}

function tfqb_deal_stage(int $id, array $rec): string {
    return tfqb_deal_stage_from((string)$rec['status'], tfqb_deal_agreement($id), tfqb_deal_emails_sent($id));
}

/** Admin team: sends agreements through BoldSign, marks them sent/signed, sees every deal. */
function tfqb_deal_is_admin_team(): bool {
    return current_user_can('ivy_esign_agreements');
}

/** Where a quote opens: the front-end quote page once it's been used, else wp-admin. */
function tfqb_quote_url(int $id): string {
    $front = (string)get_option('tfqb_front_url', '');
    return $front !== '' ? add_query_arg('tfqb_quote', $id, $front) : tfqb_admin_url('tfqb-view', ['id' => $id]);
}

/** The quotes list, optionally filtered to one stage (e.g. 'accepted' = ready to send). */
function tfqb_deals_url(string $stage = ''): string {
    $front = (string)get_option('tfqb_front_url', '');
    $args = $stage !== '' ? ['tfqb_stage' => $stage] : [];
    return $front !== ''
        ? add_query_arg(['tfqb_tab' => 'quotes'] + $args, $front)
        : tfqb_admin_url('tfqb-quotes', $args);
}

/** Step bar for the top of a saved quote. */
function tfqb_deal_stepbar_html(string $stage, int $id): string {
    $closed = tfqb_deal_closed_stages();
    if (isset($closed[$stage])) {
        return '<div class="tfqb-steps tfqb-steps-closed"><span class="tfqb-status tfqb-status-' . esc_attr($stage) . '">' . esc_html($closed[$stage]) . '</span></div>';
    }
    $order = array_keys(tfqb_deal_stages());
    $at = (int)array_search($stage, $order, true);
    // Dates only for steps reached (a reopened agreement can carry old ones).
    $dates = array_intersect_key(tfqb_deal_dates($id), array_flip(array_slice($order, 0, $at + 1)));
    $out = '<ol class="tfqb-steps">';
    foreach (tfqb_deal_stages() as $key => $label) {
        $i = (int)array_search($key, $order, true);
        $cls = $i < $at ? 'is-done' : ($i === $at ? 'is-now' : '');
        $when = isset($dates[$key]) ? '<small>' . esc_html($dates[$key]) . '</small>' : '';
        $out .= '<li class="' . $cls . '"><span>' . esc_html($label) . '</span>' . $when . '</li>';
    }
    return $out . '</ol>';
}

/** "Dec 10" under each step that has happened. */
function tfqb_deal_dates(int $id): array {
    $fmt = static fn($d): string => ($t = strtotime((string)$d)) ? date('M j', $t) : '';
    $out = [];
    $post = get_post($id);
    if ($post) {
        $out['quoted'] = $fmt($post->post_date);
    }
    foreach (tfqb_email_log($id) as $e) {
        if (!empty($e['ok'])) {
            $out['sent'] = $fmt($e['at'] ?? '');
            break;
        }
    }
    $a = tfqb_deal_agreement($id);
    if ($a) {
        $out['accepted'] = $fmt($a['accepted_at'] ?? '');
        if (!empty($a['sent_at'])) {
            $out['signing'] = $fmt($a['sent_at']);
        }
        if (!empty($a['signed_at'])) {
            $out['signed'] = $fmt($a['signed_at']);
        }
    }
    return array_filter($out);
}

/** Styles for the step bar, the next-step area and the More menu. */
function tfqb_deal_css(): string {
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;
    return '<style>'
        . '.tfqb-deal{margin:12px 0 16px}.tfqb-front .tfqb-deal{max-width:900px;margin-left:auto;margin-right:auto}'
        . '.tfqb-steps{display:flex;list-style:none;margin:0 0 12px;padding:0;counter-reset:s;max-width:900px}'
        . '.tfqb-steps li{flex:1;position:relative;padding:22px 4px 0;text-align:center;font-size:12px;color:#9ca3af;counter-increment:s}'
        . '.tfqb-steps li:before{content:counter(s);position:absolute;top:0;left:50%;transform:translateX(-50%);width:18px;height:18px;line-height:18px;border-radius:50%;background:#e5e7eb;color:#6b7280;font-size:11px;font-weight:700;z-index:1}'
        . '.tfqb-steps li:after{content:"";position:absolute;top:8px;left:-50%;width:100%;height:2px;background:#e5e7eb}'
        . '.tfqb-steps li:first-child:after{display:none}'
        . '.tfqb-steps li.is-done,.tfqb-steps li.is-now{color:#111827}'
        . '.tfqb-steps li.is-done:before{content:"\2713";background:#82a71a;color:#fff}'
        . '.tfqb-steps li.is-now:before{background:#3b665c;color:#fff}'
        . '.tfqb-steps li.is-done:after,.tfqb-steps li.is-now:after{background:#82a71a}'
        . '.tfqb-steps li.is-now span{font-weight:700}'
        . '.tfqb-steps small{display:block;color:#6b7280;font-size:11px}'
        . '.tfqb-steps-closed{display:block}'
        . '.tfqb-deal-next{background:#f7faef;border:1px solid #dfe8c4;border-radius:8px;padding:12px 14px;max-width:900px;box-sizing:border-box}.tfqb-front .tfqb-deal-next{max-width:none}'
        . '.tfqb-deal-next h3{margin:0 0 6px;font-size:15px}'
        . '.tfqb-deal-next p{margin:0 0 8px;color:#374151}'
        . '.tfqb-deal-row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}'
        . '.tfqb-deal-row form{margin:0}'
        . '.tfqb-more{position:relative;display:inline-block}'
        . '.tfqb-more>summary{list-style:none;cursor:pointer}.tfqb-more>summary::-webkit-details-marker{display:none}'
        . '.tfqb-more-pop{position:absolute;z-index:60;top:calc(100% + 4px);left:0;min-width:220px;background:#fff;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:6px 0}'
        . '.tfqb-more-pop a,.tfqb-more-pop button{display:block;width:100%;text-align:left;padding:7px 14px;background:none;border:0;font:inherit;font-size:13px;color:#111827;text-decoration:none;cursor:pointer}'
        . '.tfqb-more-pop a:hover,.tfqb-more-pop button:hover{background:#f3f4f6}'
        . '.tfqb-more-pop form{margin:0}.tfqb-more-pop .tfqb-more-danger{color:#b32d2e}'
        . '.tfqb-more-pop hr{margin:4px 0;border:0;border-top:1px solid #e5e7eb}'
        . '</style>';
}

/**
 * Email the rep who made the quote that the agreement is signed.
 * No attachment and no link to the signed copy (it has payment details).
 */
function tfqb_deal_notify_signed(int $id): bool {
    $rec = tfqb_get_quote($id);
    $author = $rec ? get_userdata((int)$rec['post']->post_author) : null;
    if (!$rec || !$author || !is_email($author->user_email)) {
        return false;
    }
    $biz = (string)($rec['meta']['business_name'] ?? 'The customer');
    $body = $biz . ' signed the purchase agreement for quote ' . ($rec['meta']['quote_no'] ?? '') . ".\n\n"
        . "The signed copy has their payment details, so it stays with the admin team.\n\n"
        . 'Quote: ' . tfqb_quote_url($id) . "\n";
    return (bool)wp_mail($author->user_email, 'Signed: ' . $biz, $body, ['Content-Type: text/plain; charset=UTF-8']);
}

/* ------------------------------------------------------------------ */
/* The customer message: one per deal                                  */
/* ------------------------------------------------------------------ */

/** Longest message: it has to fit on the agreement's services page too. */
const TFQB_DEAL_MSG_MAX = 600;

/**
 * "Message to the customer" on a saved quote. One message, used on the
 * proposal cover, the quote and the purchase agreement.
 */
function tfqb_deal_message_form_html(int $id, array $rec): string {
    if (!tfqb_user_can_view_quote($id)) {
        return '';
    }
    $msg = trim((string)($rec['meta']['message'] ?? ''));
    $return = remove_query_arg(['tfqb_msg', 'tfqb_err', 'tfqb_to', 'superseded', 'ive_accepted', 'ive_notified', 'ive_agmsg'], wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
    ob_start();
    ?>
    <details class="tfqb-more tfqb-deal-msg" style="margin-top:8px">
      <summary class="tfqb-link" style="font-size:13px"><?php echo $msg !== '' ? 'Message to the customer: &ldquo;' . esc_html(wp_trim_words($msg, 12)) . '&rdquo; &middot; edit' : 'Add a message to the customer'; ?></summary>
      <div class="tfqb-more-pop" style="width:420px;padding:12px 14px">
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
          <input type="hidden" name="action" value="tfqb_deal_message">
          <input type="hidden" name="id" value="<?php echo (int)$id; ?>">
          <input type="hidden" name="tfqb_return" value="<?php echo esc_attr($return); ?>">
          <?php wp_nonce_field('tfqb_deal_message_' . $id); ?>
          <textarea name="message" rows="4" maxlength="<?php echo (int)TFQB_DEAL_MSG_MAX; ?>" style="width:100%;box-sizing:border-box" placeholder="e.g. Thanks for choosing Trash Flow! Joshua will call to schedule your onboarding once this is signed."><?php echo esc_textarea($msg); ?></textarea>
          <p style="margin:6px 0;color:#6b7280;font-size:12px">Printed on the proposal cover and the purchase agreement. Leave blank for none.</p>
          <button class="button button-primary tfqb-btn tfqb-btn-primary">Save message</button>
        </form>
      </div>
    </details>
    <?php
    return (string)ob_get_clean();
}

/** Clean a customer message: plain text, at most 600 characters and 6 lines. */
function tfqb_deal_clean_message($raw): string {
    $m = trim(sanitize_textarea_field(wp_unslash((string)$raw)));
    $m = (string)preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $m));
    $parts = explode("\n", $m);
    if (count($parts) > 6) {
        $m = implode("\n", array_slice($parts, 0, 5)) . ' ' . implode(' ', array_slice($parts, 5));
    }
    return mb_substr(trim($m), 0, TFQB_DEAL_MSG_MAX);
}

add_action('admin_post_tfqb_deal_message', static function (): void {
    $id = (int)($_POST['id'] ?? 0);
    check_admin_referer('tfqb_deal_message_' . $id);
    if (!tfqb_user_can_view_quote($id) || !tfqb_get_quote($id)) {
        wp_die('Not allowed', 403);
    }
    $a = tfqb_deal_agreement($id);
    if ($a && $a['status'] !== 'ready') {
        wp_die('The agreement has already gone out, so the message can\'t change now.', 400);
    }
    $meta = (array)get_post_meta($id, '_tfqb_meta', true);
    $meta['message'] = tfqb_deal_clean_message($_POST['message'] ?? '');
    update_post_meta($id, '_tfqb_meta', $meta);
    if ($a && ($a['customer_message'] ?? '') !== '') {
        $a['customer_message'] = ''; // the agreement uses the quote's message from now on
        update_post_meta($id, TFQB_AGREEMENT_META, $a);
    }
    $back = wp_validate_redirect(esc_url_raw(wp_unslash($_POST['tfqb_return'] ?? '')), tfqb_quote_url($id));
    wp_safe_redirect(add_query_arg('ive_agmsg', rawurlencode($meta['message'] !== '' ? 'Message saved.' : 'Message removed.'), $back));
    exit;
});

/* ------------------------------------------------------------------ */
/* Lists: one list of deals, filtered by stage                         */
/* ------------------------------------------------------------------ */

/** Stage filter chips (key => label). 'closed' = expired, superseded or cancelled. */
function tfqb_deal_filters(): array {
    return ['' => 'All', 'quoted' => 'Quote ready', 'sent' => 'Emailed', 'accepted' => 'Ready to send', 'signing' => 'Out for signature', 'signed' => 'Signed', 'closed' => 'Closed'];
}

function tfqb_deal_in_filter(string $stage, string $filter): bool {
    if ($filter === '') {
        return true;
    }
    if ($filter === 'closed') {
        return isset(tfqb_deal_closed_stages()[$stage]);
    }
    return $stage === $filter;
}

/** Who sees every quote in the lists (others see their own). */
function tfqb_deal_sees_all(): bool {
    return current_user_can('manage_options') || tfqb_deal_is_admin_team();
}

/**
 * Quotes for a list: WP_Query args (author/search) + a stage filter.
 * Stages aren't stored, so this reads every matching quote's stage, counts
 * them for the chips, filters and pages in PHP. Fine for thousands of quotes.
 *
 * @return array{ids: int[], pages: int, counts: array<string,int>, stages: array<int,string>}
 */
function tfqb_deal_list(array $args, string $filter, int $paged, int $perPage): array {
    $args = array_merge($args, ['post_type' => TFQB_CPT, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true]);
    unset($args['paged']);
    $counts = array_fill_keys(array_keys(tfqb_deal_filters()), 0);
    $keep = [];
    $stages = [];
    foreach (get_posts($args) as $id) {
        $id = (int)$id;
        $stage = tfqb_deal_stage_from(tfqb_effective_status($id), tfqb_deal_agreement($id), tfqb_deal_emails_sent($id));
        $stages[$id] = $stage;
        $bucket = isset(tfqb_deal_closed_stages()[$stage]) ? 'closed' : $stage;
        $counts['']++;
        $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
        if (tfqb_deal_in_filter($stage, $filter)) {
            $keep[] = $id;
        }
    }
    $pages = max(1, (int)ceil(count($keep) / $perPage));
    return ['ids' => array_slice($keep, ($paged - 1) * $perPage, $perPage), 'pages' => $pages, 'counts' => $counts, 'stages' => $stages];
}

/** The stage chips above a list. $urlFor(string $filter): string builds each link. */
function tfqb_deal_filter_chips_html(string $filter, array $counts, callable $urlFor): string {
    $out = '<nav class="tfqb-stages">';
    foreach (tfqb_deal_filters() as $key => $label) {
        $n = (int)($counts[$key] ?? 0);
        if ($key !== '' && $key !== 'accepted' && $n === 0 && $filter !== $key) {
            continue; // keep the row short: hide empty stages (Ready to send always shows)
        }
        $out .= '<a class="' . ($filter === $key ? 'is-active' : '') . '" href="' . esc_url($urlFor($key)) . '">' . esc_html($label) . ' (' . $n . ')</a>';
    }
    return $out . '</nav>';
}

/**
 * The admin team works the deals list and opens quotes to send agreements,
 * so whoever has ivy_esign_agreements can use the quote screens too.
 */
add_filter('user_has_cap', static function (array $all): array {
    if (!empty($all['ivy_esign_agreements']) && defined('TFQB_CAP')) {
        $all[TFQB_CAP] = true;
    }
    return $all;
});
