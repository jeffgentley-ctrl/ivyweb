<?php
/**
 * Proposal package: which sections go in a quote's package, in what order,
 * with which tag, notes and extra lines. Pure function of the saved quote
 * record + the package text — no output here (see package-html.php).
 *
 * Order (proposal boards 6-9): cover, the quote (page 2), "About Trash Flow"
 * (group 'about': who we are + what is Trash Flow, with the 'included' items
 * Tech support and Offsite Backup inside it), "what you're
 * getting" (quoted modules, catalog order, half a page each), TrashBilling.com
 * as 'payments' (Payment processing, its own section), then 'addon' (suggested, not included).
 * Add-on quotes (existing customers) get cover, quote, the added modules and
 * the relevant add-ons only.
 *
 * Every block carries one tag saying which of the four it is.
 */
if (!defined('ABSPATH')) {
    exit;
}

const TFQB_PKG_TAG_QUOTED   = 'In your quote';
const TFQB_PKG_TAG_ADDON    = 'Suggested add-on · not included';
const TFQB_PKG_TAG_SEPARATE = 'Separate service · not included';
const TFQB_PKG_TAG_INCLUDED = 'Included with Trash Flow';
const TFQB_PKG_TAG_PAYMENTS = 'Add-on service';
const TFQB_PKG_TAG_SERVICE  = 'Included with your Service Contract';
const TFQB_PKG_TAG_SUB      = 'Included with your subscription';
const TFQB_PKG_TAG_NEEDS_SC = 'With a Service Contract';
const TFQB_PKG_LITE_LINE    = 'Trash Flow Lite: up to 600 customers';

/** Catalog column → package section. Columns not listed get no section. */
function tfqb_package_column_sections(): array {
    return [
        'alic_billing_sm'       => 'trashflow',
        'alic_base'             => 'trashflow',
        'alic_com_billing'      => 'advanced_billing',
        'alic_routing'          => 'routing',
        'alic_con_tracking'     => 'container_tracking',
        'alic_mattrack'         => 'material_tracking',
        'alic_landfill'         => 'tipticket',
        'alic_scales'           => 'tipticket',
        'alic_scale_interfaces' => 'tipticket',
        'alic_tr'               => 'teleroute',
        'alic_avs'              => 'avs',
        'alic_route_op'         => 'route_optimization',
        'alic_cloud'            => 'cloud',
    ];
}

/**
 * @return list<array{key:string,group:string,tag:string,extra:list<string>,notes:list<string>,section:array}>
 */
function tfqb_package_plan(array $rec): array {
    $quote = (array)($rec['quote'] ?? []);
    $meta = (array)($rec['meta'] ?? []);
    $inputs = (array)($rec['inputs'] ?? []);
    $isAddon = !empty($quote['is_addon']);
    $isSaas = !empty($quote['is_saas']);
    $sections = tfqb_package_sections();
    $colMap = tfqb_package_column_sections();

    $quoted = tfqb_package_quoted_columns($quote, $inputs);
    $owned = [];
    foreach ((array)($inputs['owned'] ?? []) as $col => $q) {
        if ((int)$q > 0) {
            $owned[] = (string)$col;
        }
    }
    $have = array_values(array_unique(array_merge($quoted, $owned)));
    $isLite = in_array('alic_billing_sm', $quoted, true)
        || ($isAddon && in_array('alic_billing_sm', $owned, true) && !in_array('alic_base', $quoted, true));
    $hasService = $isSaas || in_array('service_contract', array_column((array)($quote['lines'] ?? []), 'column'), true);
    $free = is_array($meta['free_months'] ?? null) ? $meta['free_months'] : tfqb_free_month_defaults($isSaas);

    $plan = [];
    $add = static function (string $key, string $group, string $tag = '', array $extra = []) use (&$plan, $sections, $have, $isLite, $quoted, $owned): void {
        $s = $sections[$key] ?? null;
        if (!$s || empty($s['enabled'])) {
            return;
        }
        $resolved = tfqb_package_resolve_section($s, $isLite);
        if ($key === 'trashflow' && $resolved['icon'] === 'icon-trashflow.svg') {
            $resolved['icon'] = 'icon-trashflow-lite.svg'; // the plain Trash Flow icon, without the floating "+"
        }
        if ($group !== 'cover' && trim((string)$resolved['intro']) === '' && !$resolved['groups']) {
            return; // nothing to print
        }
        $plan[] = [
            'key'     => $key,
            'group'   => $group,
            'tag'     => $tag,
            'extra'   => array_values(array_filter($extra, static fn($l) => $l !== '')),
            'notes'   => tfqb_package_notes((array)($s['notes'] ?? []), $have, array_values(array_diff($quoted, $owned))),
            'section' => $resolved,
        ];
    };

    $add('cover', 'cover');
    // The price comes straight after the cover.
    $plan[] = ['key' => 'quote', 'group' => 'quote', 'tag' => '', 'extra' => [], 'notes' => [], 'section' => []];

    if (!$isAddon) {
        // About Trash Flow: who we are, what Trash Flow is, and what comes with it at no extra cost.
        $add('overview', 'about');
        $add('trashflow', 'about', TFQB_PKG_TAG_QUOTED, tfqb_package_extra_lines('trashflow', $quote, $free, $isLite, true, $meta));
        $add('support', 'included', $isSaas ? TFQB_PKG_TAG_SUB : ($hasService ? TFQB_PKG_TAG_SERVICE : TFQB_PKG_TAG_NEEDS_SC),
            tfqb_package_extra_lines('support', $quote, $free, $isLite, $hasService, $meta));
        if ($hasService) {
            $add('offsite_backup', 'included', $isSaas ? TFQB_PKG_TAG_SUB : TFQB_PKG_TAG_SERVICE);
        }
    }

    // What you're getting: quoted modules in catalog order, half a page each.
    $done = [];
    foreach (tfqb_catalog() as $item) {
        $col = $item['column'];
        $key = $colMap[$col] ?? '';
        if ($key === '' || isset($done[$key]) || !in_array($col, $quoted, true)) {
            continue;
        }
        if ($key === 'trashflow' && !$isAddon) {
            continue; // new quotes: Trash Flow is on the About page
        }
        $done[$key] = true;
        $add($key, 'getting', TFQB_PKG_TAG_QUOTED, tfqb_package_extra_lines($key, $quote, $free, $isLite, true, $meta));
    }

    // Payment processing (TrashBilling.com): an add-on service with its own fees, in its own section.
    if (!$isAddon) {
        $add('payment_processing', 'payments', TFQB_PKG_TAG_PAYMENTS);
    }

    // Add-ons: routing services when they have Routing; Cloud if a new quote left it off.
    if (in_array('alic_routing', $have, true)) {
        foreach (['alic_avs' => 'avs', 'alic_tr' => 'teleroute', 'alic_route_op' => 'route_optimization'] as $col => $key) {
            if (!in_array($col, $have, true)) {
                $add($key, 'addon', TFQB_PKG_TAG_ADDON, tfqb_package_extra_lines($key, $quote, $free, $isLite, false, $meta));
            }
        }
    }
    if (!$isAddon && !in_array('alic_cloud', $quoted, true)) {
        $add('cloud', 'addon', TFQB_PKG_TAG_ADDON);
    }

    return $plan;
}

/** Columns being quoted: the form's modules when stored, else the engine's product columns. */
function tfqb_package_quoted_columns(array $quote, array $inputs): array {
    $cols = [];
    if (is_array($inputs['modules'] ?? null)) {
        foreach ($inputs['modules'] as $col => $q) {
            if ((int)$q > 0) {
                $cols[] = (string)$col;
            }
        }
        return $cols;
    }
    return array_values(array_map('strval', (array)($quote['product_columns'] ?? [])));
}

/** Section with Lite-only bullets handled and empty groups dropped. */
function tfqb_package_resolve_section(array $s, bool $isLite): array {
    $groups = [];
    foreach ((array)($s['groups'] ?? []) as $g) {
        $items = [];
        foreach ((array)($g['items'] ?? []) as $it) {
            $it = trim((string)$it);
            if ($it === '') {
                continue;
            }
            if (str_ends_with($it, TFQB_PKG_LITE_ONLY)) {
                if (!$isLite) {
                    continue;
                }
                $it = trim(substr($it, 0, -strlen(TFQB_PKG_LITE_ONLY)));
            }
            if (str_ends_with($it, TFQB_PKG_NOT_LITE)) {
                if ($isLite) {
                    continue;
                }
                $it = trim(substr($it, 0, -strlen(TFQB_PKG_NOT_LITE)));
            }
            $items[] = $it;
        }
        if ($items) {
            $groups[] = ['head' => trim((string)($g['head'] ?? '')), 'items' => $items];
        }
    }
    return [
        'title' => trim((string)($s['title'] ?? '')),
        'what'  => trim((string)($s['what'] ?? '')),
        'intro' => trim((string)($s['intro'] ?? '')),
        'groups' => $groups,
        'icon'  => (string)($s['icon'] ?? ''),
    ];
}

/** Connection notes: "requires" until they have every required module; "pair" = works-with text when they have it, pitch when not. */
function tfqb_package_notes(array $notes, array $have, array $newOnQuote = []): array {
    $out = [];
    foreach ($notes as $n) {
        $type = (string)($n['type'] ?? '');
        $mod = (string)($n['module'] ?? '');
        if ($type === 'pair' && $mod !== '') {
            $line = in_array($mod, $have, true) ? (string)($n['works'] ?? '') : (string)($n['text'] ?? '');
            // Both on this quote: say so, so "your X" doesn't read like something they already own.
            if (in_array($mod, $newOnQuote, true) && trim($line) !== '') {
                $line = rtrim(trim($line), '.') . '. Both are on this quote.';
            }
        } elseif ($type === 'requires' && $mod !== '') {
            $need = array_filter(array_map('trim', explode(',', $mod)));
            $line = array_diff($need, $have) ? (string)($n['text'] ?? '') : '';
        } else {
            $line = (string)($n['text'] ?? '');
        }
        $line = trim($line);
        if ($line !== '') {
            $out[] = $line;
        }
    }
    return $out;
}

/**
 * Quote-specific lines under a section's title: Lite limit, free months, support terms.
 * $included = the section is on the quote (vs. offered as an add-on).
 */
function tfqb_package_extra_lines(string $key, array $quote, array $free, bool $isLite, bool $included, array $meta): array {
    $months = static fn(string $col): int => max(0, (int)($free[$col] ?? 0));
    switch ($key) {
        case 'trashflow':
            return []; // the Lite limit is a bullet in the Customer Management list
        case 'cloud':
            if (!$included) {
                return [];
            }
            $price = tfqb_money(tfqb_package_monthly_cents('alic_cloud', $quote));
            $n = $months('alic_cloud');
            $diff = 'Unlike Offsite Backup (a scheduled copy of the data on your computers), Cloud Database runs your live database on our servers.';
            return $n > 0
                ? ['Free for the first ' . tfqb_plural($n, 'month', 'months') . ' (' . ($n * 30) . ' days), then ' . $price . '/month. You can choose not to continue after that.', $diff]
                : [$price . '/month.', $diff];
        case 'avs':
        case 'teleroute':
            $n = $months($key === 'avs' ? 'alic_avs' : 'alic_tr');
            return $included && $n > 0 ? ['First ' . tfqb_plural($n, 'month', 'months') . ' included.'] : [];
        case 'route_optimization':
            $n = $months('alic_route_op');
            if ($n <= 0) {
                return [];
            }
            return $included ? [tfqb_plural($n, 'month', 'months') . ' free trial included.'] : ['Try it free for ' . tfqb_plural($n, 'month', 'months') . '.'];
        case 'offsite_backup':
            return ['Offsite Backup copies the Trash Flow data on your own computers to our servers on a schedule. Cloud Database is different: your live database runs on our servers.'];
        case 'support':
            if (!empty($quote['is_saas'])) {
                return ['Around-the-clock support is part of your Trash Flow subscription.'];
            }
            $sm = max(0, (int)($meta['support_months'] ?? 0));
            return $sm > 0
                ? ['Your first ' . tfqb_plural($sm, 'month', 'months') . ' of around-the-clock support are included. After that, continue with an active Service Contract.']
                : ['Continue receiving on-call technical support with an active Service Contract.'];
    }
    return [];
}

/** Monthly price of a service on this quote (its line), else its catalog price at the quote's stations. */
function tfqb_package_monthly_cents(string $col, array $quote): int {
    foreach ((array)($quote['lines'] ?? []) as $l) {
        if (($l['column'] ?? '') === $col && empty($quote['is_addon'])) {
            return (int)$l['line_cents'];
        }
    }
    $item = tfqb_catalog_item($col);
    return $item ? (int)tfqb_price_catalog_item($item, 1, max(1, (int)($quote['stations'] ?? 1)))['line_cents'] : 0;
}
