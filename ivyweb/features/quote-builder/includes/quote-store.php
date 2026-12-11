<?php
/**
 * Saved quotes -- stored as a private custom post type (tf_quote).
 * Saving a new quote for a Hold List customer marks their earlier active
 * quotes "superseded" (same rule as the portal).
 */
if (!defined('ABSPATH')) {
    exit;
}

const TFQB_CPT = 'tf_quote';

add_action('init', static function (): void {
    register_post_type(TFQB_CPT, [
        'label'           => 'TF Quotes',
        'public'          => false,
        'show_ui'         => false,
        'show_in_rest'    => false,
        'supports'        => ['title', 'author'],
        'capability_type' => 'post',
        'rewrite'         => false,
        'query_var'       => false,
    ]);
});

/**
 * Clean the builder form input into one canonical array.
 * Stored with each quote so it can be re-opened as a new quote later.
 */
function tfqb_normalize_inputs(array $src): array {
    $modules = [];
    $owned = [];
    $raw = is_array($src['modules'] ?? null) ? $src['modules'] : [];
    $rawOwned = is_array($src['owned'] ?? null) ? $src['owned'] : [];
    foreach (tfqb_catalog() as $item) {
        $modules[$item['column']] = max(0, min(999, (int)($raw[$item['column']] ?? 0)));
        $owned[$item['column']] = max(0, min(999, (int)($rawOwned[$item['column']] ?? 0)));
    }
    // Trash Flow and Trash Flow Lite are one or the other.
    if ($modules['alic_base'] > 0 && $modules['alic_billing_sm'] > 0) {
        $modules['alic_billing_sm'] = 0;
    }
    if ($owned['alic_base'] > 0 && $owned['alic_billing_sm'] > 0) {
        $owned['alic_billing_sm'] = 0;
    }
    $clean = static fn($v, int $max = 200): string => mb_substr(trim(sanitize_text_field(wp_unslash((string)$v))), 0, $max);
    $address = mb_substr(trim(sanitize_textarea_field(wp_unslash((string)($src['address'] ?? '')))), 0, 500);
    $customerId = preg_replace('/\D/', '', (string)($src['customer_id'] ?? '')) ?? '';
    // Free months of each service included with the purchase (blank -> default).
    $rawFree = is_array($src['free_months'] ?? null) ? $src['free_months'] : [];
    $freeMonths = [];
    foreach (tfqb_free_month_defaults(!empty($src['is_saas'])) as $col => $def) {
        $v = $rawFree[$col] ?? '';
        $freeMonths[$col] = ($v === '' || $v === null) ? $def : max(0, min(24, (int)$v));
    }
    $message = mb_substr(trim(sanitize_textarea_field(wp_unslash((string)($src['message'] ?? '')))), 0, 1000);

    return [
        'customer_id'   => $customerId,
        'business_name' => $clean($src['business_name'] ?? ''),
        'contact_name'  => $clean($src['contact_name'] ?? ''),
        'address'       => $address,
        'message'       => $message,
        'salesperson'   => $clean($src['salesperson'] ?? '', 100),
        'lic_id'        => max(0, (int)($src['lic_id'] ?? 0)),
        // New quote: total stations (min 1). Add-on quote: stations being ADDED (can be 0).
        'stations'      => max(0, min(999, (int)($src['stations'] ?? 1))),
        'owned'         => $owned,
        'owned_stations' => max(0, min(999, (int)($src['owned_stations'] ?? 0))),
        'on_contract'   => !empty($src['on_contract']) ? 1 : 0,
        'is_saas'       => !empty($src['is_saas']) ? 1 : 0,
        'validity_days' => tfqb_clamp_validity_days((int)($src['validity_days'] ?? 0)),
        'modules'       => $modules,
        'free_months'   => $freeMonths,
        'sheet'         => tfqb_normalize_sheet($src['sheet'] ?? null, !empty($src['is_saas'])),
    ];
}

/** Turn normalized inputs into the license-row shape the engine expects. */
function tfqb_inputs_to_license(array $in): array {
    $license = $in['modules'];
    $license['alic_stations'] = (int)$in['stations'];
    $license['is_saas'] = (int)$in['is_saas'];
    $license['lic_id'] = (int)$in['lic_id'];
    return $license;
}

/** Header fields for the HTML/PDF sheet. */
function tfqb_inputs_to_meta(array $in, ?int $createdTs = null, ?int $expiresTs = null): array {
    $createdTs = $createdTs ?? current_time('timestamp');
    $expiresTs = $expiresTs ?? ($createdTs + (int)$in['validity_days'] * DAY_IN_SECONDS);
    $user = wp_get_current_user();
    $business = $in['business_name'] !== '' ? $in['business_name'] : 'Customer';
    $contact = tfqb_sales_contact();
    return [
        'title'         => $business . ' - Custom Quote',
        'business_name' => $business,
        'contact_name'  => $in['contact_name'],
        'customer_id'   => $in['customer_id'],
        'lic_id'        => (int)$in['lic_id'],
        'salesperson'   => $in['salesperson'],
        'address'       => $in['address'],
        'message'       => (string)($in['message'] ?? ''),
        'generated_at'  => date('M j, Y g:ia', $createdTs),
        'expires_at'    => date('Y-m-d H:i:s', $expiresTs),
        'expires_label' => date('M j, Y', $expiresTs),
        'created_by'    => $user && $user->exists() ? $user->display_name : '',
        'created_ts'    => $createdTs,
        'expires_ts'    => $expiresTs,
        'quote_no'      => '',
        'sales_title'   => $contact['title'],
        'sales_phone'   => $contact['phone'],
        'sales_email'   => $contact['email'],
        'free_months'   => $in['free_months'] ?? tfqb_free_month_defaults(!empty($in['is_saas'])),
        'sheet'         => $in['sheet'] ?? tfqb_sheet_defaults(!empty($in['is_saas'])),
        // No free service-contract months on SaaS or add-on quotes.
        'support_months' => (!empty($in['is_saas']) || tfqb_has_owned($in['owned'] ?? [])) ? 0 : (int)($in['sheet']['support_months'] ?? tfqb_support_months()),
    ];
}

/** Build quote + meta from inputs without saving (used for live preview). */
function tfqb_build(array $in): array {
    if (tfqb_has_owned($in['owned'] ?? [])) {
        // Already owns software -> add-on quote (modules = what's being added).
        $quote = tfqb_addon_quote(
            $in['owned'],
            (int)($in['owned_stations'] ?? 0),
            $in['modules'],
            (int)$in['stations'],
            !empty($in['is_saas']),
            !empty($in['on_contract'])
        );
        return ['meta' => tfqb_inputs_to_meta($in), 'quote' => tfqb_apply_tax($quote, $in)];
    }
    $quote = tfqb_lines_from_license(tfqb_inputs_to_license($in));
    unset($quote['license']);
    return ['meta' => tfqb_inputs_to_meta($in), 'quote' => tfqb_apply_tax($quote, $in)];
}

/**
 * Estimated sales tax on the one-time software only (not service, monthly
 * services or SaaS). Rate comes from the billing ZIP in the address box.
 */
function tfqb_apply_tax(array $quote, array $in): array {
    $once = (int)($quote['once_cents'] ?? 0);
    $quote['tax_rate'] = 0;
    $quote['tax_cents'] = 0;
    $quote['tax_zip'] = tfqb_zip_from_address((string)($in['address'] ?? ''));
    if ($once <= 0 || $quote['tax_zip'] === '' || !function_exists('tfqb_tax_rate_for_zip')) {
        return $quote;
    }
    $rate = tfqb_tax_rate_for_zip($quote['tax_zip']);
    if ($rate === null || $rate <= 0) {
        return $quote;
    }
    $quote['tax_rate'] = $rate;
    $quote['tax_cents'] = (int)round($once * $rate / 10000);
    return $quote;
}

/**
 * Save a quote.
 * @return array{ok:bool,error?:string,post_id?:int,superseded?:int}
 */
function tfqb_save_quote(array $in): array {
    $built = tfqb_build($in);
    $moduleLines = array_filter($built['quote']['lines'], static fn($l) => empty($l['is_service']));
    if (!$moduleLines) {
        return ['ok' => false, 'error' => !empty($built['quote']['is_addon']) ? 'No additions: pick what they are adding before saving.' : 'Pick at least one module before saving.'];
    }
    if ($in['business_name'] === '') {
        return ['ok' => false, 'error' => 'Business name is required.'];
    }

    $postId = wp_insert_post([
        'post_type'   => TFQB_CPT,
        'post_status' => 'publish',
        'post_title'  => $built['meta']['title'],
        'post_author' => get_current_user_id(),
    ], true);
    if (is_wp_error($postId)) {
        return ['ok' => false, 'error' => $postId->get_error_message()];
    }

    // Supersede earlier active quotes for the same Hold List customer.
    $superseded = 0;
    if ($in['customer_id'] !== '') {
        $older = get_posts([
            'post_type'      => TFQB_CPT,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'exclude'        => [$postId],
            'meta_query'     => [
                ['key' => '_tfqb_hl_id', 'value' => $in['customer_id']],
                ['key' => '_tfqb_status', 'value' => 'active'],
            ],
        ]);
        foreach ($older as $oldId) {
            update_post_meta($oldId, '_tfqb_status', 'superseded');
            $superseded++;
        }
    }

    $built['meta']['quote_no'] = tfqb_quote_number((int)$postId, (int)$built['meta']['created_ts']);
    update_post_meta($postId, '_tfqb_inputs', $in);
    update_post_meta($postId, '_tfqb_meta', $built['meta']);
    update_post_meta($postId, '_tfqb_quote', $built['quote']);
    update_post_meta($postId, '_tfqb_hl_id', $in['customer_id']);
    update_post_meta($postId, '_tfqb_expires_at', $built['meta']['expires_at']);
    update_post_meta($postId, '_tfqb_status', 'active');
    update_post_meta($postId, '_tfqb_type', $in['is_saas'] ? 'saas' : 'capital');

    return ['ok' => true, 'post_id' => (int)$postId, 'superseded' => $superseded];
}

/** @return array{post:WP_Post,inputs:array,meta:array,quote:array,status:string}|null */
function tfqb_get_quote(int $postId): ?array {
    $post = get_post($postId);
    if (!$post || $post->post_type !== TFQB_CPT) {
        return null;
    }
    $meta = (array)get_post_meta($postId, '_tfqb_meta', true);
    if (empty($meta['quote_no'])) { // quotes saved before quote numbers existed
        $meta['quote_no'] = tfqb_quote_number($postId, (int)strtotime($post->post_date));
    }
    return [
        'post'   => $post,
        'inputs' => (array)get_post_meta($postId, '_tfqb_inputs', true),
        'meta'   => $meta,
        'quote'  => (array)get_post_meta($postId, '_tfqb_quote', true),
        'status' => tfqb_effective_status($postId),
    ];
}

/** Admins and the admin team see every quote; everyone else only the quotes they created. */
function tfqb_user_can_view_quote(int $postId): bool {
    // Admins, and the admin team that sends agreements (ivy_esign_agreements), see every quote.
    if (current_user_can('manage_options') || current_user_can('ivy_esign_agreements')) {
        return true;
    }
    $post = get_post($postId);
    return $post && $post->post_type === TFQB_CPT && (int)$post->post_author === get_current_user_id();
}

/** Same rule for deleting: admins any quote, Sales users only their own. Deletes are permanent. */
function tfqb_user_can_delete_quote(int $postId): bool {
    if (current_user_can('manage_options')) {
        return true;
    }
    $post = get_post($postId);
    return $post && $post->post_type === TFQB_CPT && (int)$post->post_author === get_current_user_id();
}

/** Quote number like TF-261023-124 (date created + quote ID). */
function tfqb_quote_number(int $postId, int $createdTs): string {
    return 'TF-' . date('ymd', $createdTs ?: time()) . '-' . $postId;
}

/** active | superseded | expired */
function tfqb_effective_status(int $postId): string {
    $status = (string)get_post_meta($postId, '_tfqb_status', true) ?: 'active';
    if ($status === 'active') {
        $exp = strtotime((string)get_post_meta($postId, '_tfqb_expires_at', true));
        if ($exp !== false && $exp < current_time('timestamp')) {
            return 'expired';
        }
    }
    return $status;
}