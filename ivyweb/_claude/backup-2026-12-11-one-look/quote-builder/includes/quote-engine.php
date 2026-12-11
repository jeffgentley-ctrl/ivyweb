<?php
/**
 * Quote pricing engine -- ported from the Hauler Portal (includes/portal-quote.php).
 *
 * Input is a "license" array shaped like a Hold List Customer_licenses row:
 *   alic_* columns = quantities, alic_stations / lic_stations = station count,
 *   is_saas = 1 for SaaS pricing, lic_id = license record (optional).
 * The builder form produces the same shape, so manual and Hold List quotes
 * run through identical math.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Quote catalog -- source of truth for quotes.
 * Prices in dollars; converted to cents in builders.
 * structure: network | each | flat
 * monthly: recurring module (not one-time software)
 *
 * Filter 'tfqb_catalog' to change prices without editing this file.
 *
 * @return list<array{column:string,name:string,price:float,structure:string,monthly:bool}>
 */
function tfqb_catalog(): array {
    $catalog = [
        // Billing is always included: Lite = $350 + $550 billing, Full = $1,800 base + $550 billing.
        ['column' => 'alic_billing_sm',       'name' => 'TF Lite (600 clients or less)', 'price' => 900,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_base',              'name' => 'TF Full',                       'price' => 2350, 'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_com_billing',       'name' => 'Advanced Billing',              'price' => 700,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_routing',           'name' => 'Routing',                       'price' => 550,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_con_tracking',      'name' => 'Container Tracking',            'price' => 550,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_mattrack',          'name' => 'Material Tracking',             'price' => 250,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_landfill',          'name' => 'Tip Ticket',                    'price' => 250,  'structure' => 'flat',    'monthly' => false],
        ['column' => 'alic_scales',            'name' => 'Scale Houses',                  'price' => 800,  'structure' => 'each',    'monthly' => false],
        ['column' => 'alic_scale_interfaces',  'name' => 'Scale Interface',               'price' => 400,  'structure' => 'each',    'monthly' => false],
        ['column' => 'alic_tr',                'name' => 'TeleRoute in-truck app',        'price' => 35,   'structure' => 'each',    'monthly' => true],
        ['column' => 'alic_avs',               'name' => 'Address Verification',          'price' => 25,   'structure' => 'network', 'monthly' => true],
        ['column' => 'alic_route_op',          'name' => 'Route Optimization',            'price' => 60,   'structure' => 'network', 'monthly' => true],
        ['column' => 'alic_accounting',        'name' => 'Accounting Link',               'price' => 250,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_nyreport',          'name' => 'State Reports',                 'price' => 800,  'structure' => 'network', 'monthly' => false],
        ['column' => 'alic_cloud',             'name' => 'Cloud Access',                  'price' => 40,   'structure' => 'network', 'monthly' => true],
    ];
    return function_exists('apply_filters') ? apply_filters('tfqb_catalog', $catalog) : $catalog;
}

/** Station count for network pricing -- purchased stations = alic_stations. */
function tfqb_station_count(array $license): int {
    $alic = (int)($license['alic_stations'] ?? 0);
    if ($alic > 0) {
        return $alic;
    }
    $lic = (int)($license['lic_stations'] ?? 0);
    return $lic > 0 ? $lic : 1;
}

/**
 * Network pricing tiers (full price = 100%):
 *   station 1    -> 100%
 *   stations 2-8 -> 50% each
 *   stations 9+  -> 25% each
 *
 * @return array{total_cents:int,breakdown:array<int,array{station:int,pct:float,cents:int}>}
 */
function tfqb_network_tier_total(int $fullUnitCents, int $stations): array {
    $stations = max(0, $stations);
    $breakdown = [];
    $total = 0;
    for ($i = 1; $i <= $stations; $i++) {
        if ($i === 1) {
            $pct = 1.0;
        } elseif ($i <= 8) {
            $pct = 0.5;
        } else {
            $pct = 0.25;
        }
        $cents = (int)round($fullUnitCents * $pct);
        $total += $cents;
        $breakdown[] = ['station' => $i, 'pct' => $pct, 'cents' => $cents];
    }
    return ['total_cents' => $total, 'breakdown' => $breakdown];
}

/** Price one catalog row given license qty and station count. */
function tfqb_price_catalog_item(array $item, int $qty, int $stations): array {
    $unitCents = (int)round(((float)$item['price']) * 100);
    $structure = $item['structure'];
    $isMonthly = !empty($item['monthly']);

    if ($structure === 'each') {
        $n = max(1, $qty);
        return [
            'unit_cents'      => $unitCents,
            'line_cents'      => $unitCents * $n,
            'qty_display'     => $n,
            'network_pricing' => false,
            'ladder_n'        => $n,
            'tier_breakdown'  => [],
            'pricing_note'    => "{$n} x unit (each)",
            'is_monthly'      => $isMonthly,
        ];
    }

    if ($structure === 'flat') {
        return [
            'unit_cents'      => $unitCents,
            'line_cents'      => $unitCents,
            'qty_display'     => 1,
            'network_pricing' => false,
            'ladder_n'        => 1,
            'tier_breakdown'  => [],
            'pricing_note'    => 'Flat price',
            'is_monthly'      => $isMonthly,
        ];
    }

    // network
    $n = max(1, $stations);
    $tiered = tfqb_network_tier_total($unitCents, $n);
    return [
        'unit_cents'      => $unitCents,
        'line_cents'      => $tiered['total_cents'],
        'qty_display'     => $n,
        'network_pricing' => true,
        'ladder_n'        => $n,
        'tier_breakdown'  => $tiered['breakdown'],
        'pricing_note'    => "Network tiers on {$n} station(s)",
        'is_monthly'      => $isMonthly,
    ];
}

/** SaaS "keep separate" services -- not folded into the /18 package. */
function tfqb_saas_separate_columns(): array {
    return ['alic_avs', 'alic_tr', 'alic_cloud', 'alic_route_op'];
}

function tfqb_is_saas(array $license): bool {
    return (int)($license['is_saas'] ?? 0) === 1;
}

/**
 * Build quote line items from a license array (alic_* values).
 *
 * Capital: module lines + service contract (12% annual / 1% monthly).
 * SaaS (is_saas=1): non-separate modules + service folded into one monthly package
 *   (software / 18 + 1% monthly service). AVS, TeleRoute, Cloud, Route Optimization
 *   stay as individual monthly lines.
 */
function tfqb_lines_from_license(array $license): array {
    $stations = tfqb_station_count($license);
    $isSaas = tfqb_is_saas($license);
    $saasSeparate = tfqb_saas_separate_columns();

    $lines = [];
    $productColumns = [];
    $once = 0;          // capital / SaaS package base (non-separate modules)
    $monthlyAddons = 0; // separate SaaS services OR capital monthly modules

    foreach (tfqb_catalog() as $item) {
        $col = $item['column'];
        $qty = (int)($license[$col] ?? 0);
        if ($qty <= 0) {
            continue;
        }
        $productColumns[] = $col;
        $priced = tfqb_price_catalog_item($item, $qty, $stations);
        $lineCents = (int)$priced['line_cents'];
        $isSeparate = $isSaas && in_array($col, $saasSeparate, true);

        if ($isSaas && !$isSeparate) {
            $once += $lineCents; // folded into SaaS package (capital value before /18)
            continue;
        }

        if ($isSeparate || !empty($priced['is_monthly'])) {
            $monthlyAddons += $lineCents;
            $isMonthlyLine = true;
        } else {
            $once += $lineCents;
            $isMonthlyLine = false;
        }

        $lines[] = [
            'column'          => $col,
            'name'            => tfqb_quote_name($item),
            'qty'             => (int)$priced['qty_display'],
            'raw_qty'         => $qty,
            'unit_cents'      => (int)$priced['unit_cents'],
            'line_cents'      => $lineCents,
            'is_monthly'      => $isMonthlyLine,
            'is_service'      => false,
            'is_saas_package' => false,
            'mapped'          => true,
            'structure'       => $item['structure'],
            'network_pricing' => !empty($priced['network_pricing']),
            'ladder_n'        => (int)$priced['ladder_n'],
            'pricing_note'    => (string)$priced['pricing_note'],
            'tier_breakdown'  => $priced['tier_breakdown'] ?? [],
        ];
    }

    // Service contract: 12% of one-time software annually (= 1% monthly)
    $serviceMonthly = (int)round($once * 0.01);
    $serviceAnnual = $serviceMonthly * 12;
    $saasPackageMonthly = 0;

    if ($isSaas) {
        if ($once > 0 || $serviceAnnual > 0) {
            // Software spread over 18 months, plus 1% service every month.
            $saasPackageMonthly = (int)round($once / 18) + $serviceMonthly;
            array_unshift($lines, [
                'column'             => 'saas_package',
                'name'               => 'Trash Flow SaaS (software + service)',
                'qty'                => 1,
                'raw_qty'            => 1,
                'unit_cents'         => $saasPackageMonthly,
                'line_cents'         => $saasPackageMonthly,
                'line_monthly_cents' => $saasPackageMonthly,
                'is_monthly'         => true,
                'is_service'         => false,
                'is_saas_package'    => true,
                'mapped'             => true,
                'structure'          => 'saas',
                'network_pricing'    => false,
                'ladder_n'           => 1,
                'pricing_note'       => 'Software over 18 months + 1% monthly service',
                'tier_breakdown'     => [],
                'saas_base_cents'    => $once,
                'saas_service_cents' => $serviceMonthly * 18,
            ]);
        }
    } elseif ($once > 0 && $serviceMonthly > 0) {
        $lines[] = [
            'column'             => 'service_contract',
            'name'               => 'Service Contract',
            'qty'                => 1,
            'raw_qty'            => 1,
            'unit_cents'         => $serviceAnnual,
            'line_cents'         => $serviceAnnual,
            'line_monthly_cents' => $serviceMonthly,
            'is_monthly'         => false,
            'is_service'         => true,
            'is_saas_package'    => false,
            'mapped'             => true,
            'structure'          => 'service',
            'network_pricing'    => false,
            'ladder_n'           => 1,
            'pricing_note'       => '12% of one-time total annually (1% monthly)',
            'tier_breakdown'     => [],
        ];
    }

    $monthlyTotal = $isSaas ? ($saasPackageMonthly + $monthlyAddons) : $monthlyAddons;

    return [
        'lines'                      => $lines,
        'product_columns'            => $productColumns,
        'is_saas'                    => $isSaas,
        'once_cents'                 => $isSaas ? 0 : $once,
        'saas_base_cents'            => $once,
        'monthly_cents'              => $monthlyAddons,
        'saas_package_cents'         => $saasPackageMonthly,
        'service_annual_cents'       => $serviceAnnual,
        'service_monthly_cents'      => $serviceMonthly,
        'monthly_with_service_cents' => $isSaas ? $monthlyTotal : ($monthlyAddons + $serviceMonthly),
        'monthly_total_cents'        => $isSaas ? $monthlyTotal : ($monthlyAddons + $serviceMonthly),
        'license'                    => $license,
        'stations'                   => $stations,
    ];
}

/** Module name as printed on the quote (the form keeps the short catalog names). */
function tfqb_quote_name(array $item): string {
    $names = ['alic_base' => 'Trash Flow', 'alic_billing_sm' => 'Trash Flow Lite'];
    return $names[$item['column'] ?? ''] ?? (string)$item['name'];
}

function tfqb_money(int $cents): string {
    return '$' . number_format($cents / 100, 2);
}

/** Keep validity between 1 and 365 days; fall back to the settings default. */
function tfqb_clamp_validity_days(?int $days): int {
    if ($days === null || $days <= 0) {
        $days = (int)tfqb_get_option('validity_days', 90);
    }
    return max(1, min(365, $days ?: 90));
}

function tfqb_format_address(array $row): string {
    $street = trim((string)($row['address_street'] ?? ''));
    $state = trim((string)($row['address_state'] ?? ''));
    $cityLine = trim(trim((string)($row['address_city'] ?? '')) . ($state !== '' ? ', ' . $state : '') . ' ' . trim((string)($row['address_zip'] ?? '')));
    return implode("\n", array_filter([$street, $cityLine], static fn($s) => $s !== '' && $s !== ','));
}

/* ------------------------------------------------------------------ */
/* Add-on quotes: customer already owns some software (lic_*) and is   */
/* adding more (alic_*). Added values are ON TOP of what they own.     */
/* ------------------------------------------------------------------ */

/** True when the owned list has anything in it. */
function tfqb_has_owned(array $owned): bool {
    foreach ($owned as $q) {
        if ((int)$q > 0) {
            return true;
        }
    }
    return false;
}

/**
 * Price an add-on: what they own now vs. what they'll own after.
 *
 * - Stations: after = owned + added. Every network module they own goes up for
 *   the added stations (priced at the stations' tier positions).
 * - TF Lite -> TF Full: they pay the difference.
 * - Service contract: 1% / month of ALL software (owned + added). Counted as
 *   "currently paying" only when $onContract.
 * - SaaS: software / 18 + 1% / month, plus services; the added part is added
 *   to their monthly.
 *
 * @param array $owned  [alic_col => qty] already owned (from lic_*)
 * @param array $added  [alic_col => qty] being added (from alic_*)
 */
function tfqb_addon_quote(array $owned, int $ownedStations, array $added, int $addedStations, bool $isSaas, bool $onContract): array {
    $stBefore = max(1, $ownedStations);
    $stAfter = $stBefore + max(0, $addedStations);
    $liteToFull = (int)($owned['alic_billing_sm'] ?? 0) > 0 && (int)($added['alic_base'] ?? 0) > 0;

    $ownedRows = [];
    $softRows = [];
    $svcRows = [];
    $lines = [];
    $softBefore = 0;
    $softAfter = 0;
    $svcBefore = 0;
    $svcAfter = 0;
    $liteBefore = 0;

    foreach (tfqb_catalog() as $item) {
        $col = $item['column'];
        $oq = max(0, (int)($owned[$col] ?? 0));
        $aq = max(0, (int)($added[$col] ?? 0));
        $each = $item['structure'] === 'each';
        $afterQty = $each ? $oq + $aq : (($oq > 0 || $aq > 0) ? 1 : 0);
        if ($col === 'alic_billing_sm' && $liteToFull) {
            $afterQty = 0; // replaced by TF Full
        }
        $before = $oq > 0 ? (int)tfqb_price_catalog_item($item, $oq, $stBefore)['line_cents'] : 0;
        $after = $afterQty > 0 ? (int)tfqb_price_catalog_item($item, $afterQty, $stAfter)['line_cents'] : 0;

        if ($oq > 0) {
            $ownedRows[] = tfqb_quote_name($item) . ($each ? ' × ' . $oq : '');
        }

        if (!empty($item['monthly'])) {
            $svcBefore += $before;
            $svcAfter += $after;
            if ($before > 0 || $after > 0) {
                $svcRows[] = [
                    'column' => $col,
                    'name'   => tfqb_quote_name($item),
                    'before' => $before,
                    'after'  => $after,
                    'basis'  => $each
                        ? tfqb_plural($afterQty, 'truck', 'trucks')
                        : tfqb_plural($stAfter, 'license', 'licenses'),
                    'is_new' => $oq === 0,
                ];
                if ($after > $before) {
                    $lines[] = ['column' => $col, 'name' => tfqb_quote_name($item), 'qty' => 1, 'unit_cents' => $after - $before, 'line_cents' => $after - $before, 'is_monthly' => true, 'is_service' => false, 'is_saas_package' => false, 'network_pricing' => false, 'tier_breakdown' => []];
                }
            }
            continue;
        }

        $softBefore += $before;
        $softAfter += $after;
        if ($col === 'alic_billing_sm' && $liteToFull) {
            $liteBefore = $before;
            continue;
        }
        $diff = $after - $before;
        if ($col === 'alic_base' && $liteToFull) {
            $diff -= $liteBefore;
        }
        if ($diff <= 0) {
            continue;
        }
        if ($col === 'alic_base' && $liteToFull) {
            $note = 'Upgrade from Trash Flow Lite · ' . tfqb_plural($stAfter, 'license', 'licenses');
        } elseif ($oq === 0) {
            $note = $each ? 'New · ' . $aq : ($item['structure'] === 'network' ? 'New · ' . tfqb_plural($stAfter, 'license', 'licenses') : 'New');
        } elseif ($each) {
            $note = '+' . $aq . ' (' . $afterQty . ' total)';
        } else {
            $note = $stAfter - $stBefore === 1 ? 'license #' . $stAfter : 'licenses #' . ($stBefore + 1) . '–' . $stAfter;
        }
        $softRows[] = [
            'column'     => $col,
            'name'       => tfqb_quote_name($item),
            'note'       => $note,
            'cents'      => $diff,
            'owned'      => $oq > 0 && !($col === 'alic_base' && $liteToFull),
            'each_added' => ($each && $oq > 0) ? $aq : 0,
            'upgrade'    => $col === 'alic_base' && $liteToFull,
        ];
        $lines[] = ['column' => $col, 'name' => tfqb_quote_name($item), 'qty' => 1, 'unit_cents' => $diff, 'line_cents' => $diff, 'is_monthly' => false, 'is_service' => false, 'is_saas_package' => false, 'network_pricing' => false, 'tier_breakdown' => []];
    }

    $scBefore = (int)round($softBefore * 0.01);
    $scAfter = (int)round($softAfter * 0.01);
    $once = $softAfter - $softBefore;

    if ($isSaas) {
        $pkgBefore = $softBefore > 0 ? (int)round($softBefore / 18) + $scBefore : 0;
        $pkgAfter = $softAfter > 0 ? (int)round($softAfter / 18) + $scAfter : 0;
        $current = $pkgBefore + $svcBefore;
        $new = $pkgAfter + $svcAfter;
    } else {
        $pkgBefore = $pkgAfter = 0;
        $current = ($onContract ? $scBefore : 0) + $svcBefore;
        $new = ($onContract ? $scAfter : 0) + $svcAfter;
    }

    return [
        'is_addon'                   => true,
        'is_saas'                    => $isSaas,
        'on_contract'                => $onContract,
        'stations_before'            => $stBefore,
        'stations'                   => $stAfter,
        'owned_rows'                 => $ownedRows,
        'software_rows'              => $softRows,
        'service_rows'               => $svcRows,
        'lines'                      => $lines,
        'product_columns'            => array_column($lines, 'column'),
        'software_before_cents'      => $softBefore,
        'software_after_cents'       => $softAfter,
        'sc_before_cents'            => $scBefore,
        'sc_after_cents'             => $scAfter,
        'package_before_cents'       => $pkgBefore,
        'package_after_cents'        => $pkgAfter,
        'current_monthly_cents'      => $current,
        'once_cents'                 => $isSaas ? 0 : max(0, $once),
        'monthly_total_cents'        => $new,
        'monthly_with_service_cents' => $new,
        'monthly_increase_cents'     => $new - $current,
    ];
}