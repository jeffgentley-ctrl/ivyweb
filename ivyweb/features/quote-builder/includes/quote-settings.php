<?php
/**
 * Quote sheet settings: logo, company phone, salesperson contact, free months,
 * and the fixed text boxes (Included with your purchase, Payment processing, Terms).
 * Text values are edited under TF Quotes -> Settings.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Default free months per service (editable per quote in the "Free months" box).
 * Full Price and SaaS have their own defaults. Route Optimization = trial, off
 * unless the rep enters months.
 */
function tfqb_free_month_defaults(bool $isSaas = false): array {
    return $isSaas
        ? ['alic_tr' => 2, 'alic_avs' => 2, 'alic_cloud' => 2, 'alic_route_op' => 0]
        : ['alic_tr' => 2, 'alic_avs' => 2, 'alic_cloud' => 3, 'alic_route_op' => 0];
}

/** Months of support included with a Full Price purchase; Service & support starts the month after. SaaS gets none. */
function tfqb_support_months(): int {
    return max(0, min(24, (int)tfqb_get_option('support_months', 3)));
}

/** Value shown for the data transfer on new quotes (whole dollars; 0 = don't show). */
function tfqb_data_transfer_cents(): int {
    return max(0, (int)tfqb_get_option('data_transfer_value', 1500)) * 100;
}

/** Text settings with their defaults (from the approved quote mockup). */
function tfqb_text_defaults(): array {
    return [
        'company_phone'    => '800-852-5199',
        'included_tagline' => 'No setup, training or implementation fees',
        'included_items'   => "Onboarding & setup | Built around how you bill\nData transfer | From spreadsheets or QuickBooks\nTraining for any employee |\nFirst billing run, together | Plus 3 months of support",
        'included_items_saas' => "Onboarding & setup | Built around how you bill\nData transfer | From spreadsheets or QuickBooks\nTraining for any employee |\nFirst billing run, together |",
        'payment_rows'     => "Credit / debit card | 2.95% + $0.35\nACH bank transfer | $0.35",
        'payment_note'     => 'Per transaction. Rates drop at higher volume.',
        'terms'            => "Software is a one-time purchase. Add modules or licenses anytime.\nNo contract on monthly services. Onboarding takes 1–2 months.",
        'terms_saas'       => "Add modules or licenses anytime.\nOnboarding takes 1–2 months.",
    ];
}

function tfqb_text(string $key): string {
    $defaults = tfqb_text_defaults();
    return (string)tfqb_get_option($key, $defaults[$key] ?? '');
}

/** "Quote text & terms" fields a salesperson can save as their own defaults. */
function tfqb_rep_text_keys(): array {
    return ['included_tagline', 'included_items', 'payment_rows', 'payment_note', 'terms'];
}

/** User meta key holding a rep's saved wording for Full Price or SaaS quotes. */
function tfqb_rep_text_meta_key(bool $isSaas): string {
    return $isSaas ? 'tfqb_text_saas' : 'tfqb_text_full';
}

/** Company wording (TF Quotes -> Settings) for one quote type. */
function tfqb_company_sheet_text(bool $isSaas): array {
    return [
        'included_tagline' => tfqb_text('included_tagline'),
        'included_items'   => tfqb_text($isSaas ? 'included_items_saas' : 'included_items'),
        'payment_rows'     => tfqb_text('payment_rows'),
        'payment_note'     => tfqb_text('payment_note'),
        'terms'            => tfqb_text($isSaas ? 'terms_saas' : 'terms'),
    ];
}

/** A rep's saved wording for one quote type ([] if they haven't saved any). */
function tfqb_rep_text(int $userId, bool $isSaas): array {
    if ($userId <= 0 || !function_exists('get_user_meta')) {
        return [];
    }
    $saved = get_user_meta($userId, tfqb_rep_text_meta_key($isSaas), true);
    return is_array($saved) ? array_intersect_key($saved, array_flip(tfqb_rep_text_keys())) : [];
}

/** Wording a new quote starts with: the rep's saved version, else the company's. */
function tfqb_sheet_text(bool $isSaas, ?int $userId = null): array {
    $userId = $userId ?? (function_exists('get_current_user_id') ? (int)get_current_user_id() : 0);
    return array_merge(tfqb_company_sheet_text($isSaas), tfqb_rep_text($userId, $isSaas));
}

/** Clean one rep-wording field the same way the quote form does. */
function tfqb_clean_rep_text(string $key, $value): string {
    $v = wp_unslash((string)$value);
    return in_array($key, ['included_tagline', 'payment_note'], true)
        ? mb_substr(trim(sanitize_text_field($v)), 0, 200)
        : mb_substr(trim(sanitize_textarea_field($v)), 0, 2000);
}

/** Per-quote editable text (pre-filled from the rep's saved wording or Settings). */
function tfqb_sheet_defaults(bool $isSaas): array {
    return ['support_months' => $isSaas ? 0 : tfqb_support_months()] + tfqb_sheet_text($isSaas);
}

/** Clean the sheet[] fields from the form; anything not submitted falls back to the defaults. */
function tfqb_normalize_sheet($raw, bool $isSaas): array {
    $out = tfqb_sheet_defaults($isSaas);
    if (!is_array($raw)) {
        return $out;
    }
    foreach ($out as $k => $def) {
        if (!array_key_exists($k, $raw)) {
            continue;
        }
        $v = wp_unslash((string)$raw[$k]);
        $out[$k] = match ($k) {
            'support_months' => max(0, min(24, (int)$v)),
            'included_tagline', 'payment_note' => mb_substr(trim(sanitize_text_field($v)), 0, 200),
            default => mb_substr(trim(sanitize_textarea_field($v)), 0, 2000),
        };
    }
    if ($isSaas) {
        $out['support_months'] = 0; // SaaS: service is in the monthly price, no free service months
    }
    return $out;
}

/** "Title | description" lines -> [[title, description], ...] */
function tfqb_pipe_rows(string $text): array {
    $rows = [];
    foreach (preg_split("/\r\n|\n|\r/", $text) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $parts = array_map('trim', explode('|', $line, 2));
        $rows[] = [$parts[0], $parts[1] ?? ''];
    }
    return $rows;
}

/** Logo shown at the top of the quote: Settings pick, else the black Trash Flow logo in the Media Library, else the bundled one. */
function tfqb_sheet_logo_url(): string {
    $id = (int)tfqb_get_option('sheet_logo_id', 0);
    if ($id > 0 && ($url = wp_get_attachment_url($id))) {
        return (string)$url;
    }
    $uploads = wp_upload_dir(null, false);
    $rel = '2025/11/Black-Logo-with-Address.png';
    if (!empty($uploads['basedir']) && is_file(trailingslashit($uploads['basedir']) . $rel)) {
        return trailingslashit($uploads['baseurl']) . $rel;
    }
    return TFQB_URL . 'assets/pdf-logo.jpg'; // black Trash Flow logo with address (trashflow-logo.png is white lettering, for dark backgrounds)
}

/** Salesperson contact for "Prepared by" -- taken from the logged-in user when the quote is built. */
function tfqb_sales_contact(): array {
    $user = wp_get_current_user();
    $ext = $user && $user->exists() ? trim((string)get_user_meta($user->ID, 'tfqb_phone_ext', true)) : '';
    $phone = trim(tfqb_text('company_phone'));
    if ($phone !== '' && $ext !== '') {
        $phone .= ' ext. ' . $ext;
    }
    return [
        'title' => 'Sales Consultant',
        'phone' => $phone,
        'email' => $user && $user->exists() ? (string)$user->user_email : '',
    ];
}

/* ---------- "Quote phone extension" on the user profile screen ---------- */

$tfqbExtField = static function ($user): void {
    if (!user_can($user, tfqb_cap())) {
        return;
    }
    ?>
    <h2>Trash Flow quotes</h2>
    <table class="form-table" role="presentation">
      <tr>
        <th><label for="tfqb_phone_ext">Phone extension</label></th>
        <td>
          <input type="text" name="tfqb_phone_ext" id="tfqb_phone_ext" class="regular-text" style="max-width:120px" value="<?php echo esc_attr((string)get_user_meta($user->ID, 'tfqb_phone_ext', true)); ?>">
          <p class="description">Shown on quotes after the main number, e.g. <?php echo esc_html(tfqb_text('company_phone')); ?> ext. 610.</p>
        </td>
      </tr>
    </table>
    <?php
};
add_action('show_user_profile', $tfqbExtField);
add_action('edit_user_profile', $tfqbExtField);

$tfqbExtSave = static function (int $userId): void {
    if (!current_user_can('edit_user', $userId) || !isset($_POST['tfqb_phone_ext'])) {
        return;
    }
    $ext = preg_replace('/[^0-9A-Za-z\-]/', '', (string)wp_unslash($_POST['tfqb_phone_ext'])) ?? '';
    update_user_meta($userId, 'tfqb_phone_ext', substr($ext, 0, 10));
};
add_action('personal_options_update', $tfqbExtSave);
add_action('edit_user_profile_update', $tfqbExtSave);