<?php
/**
 * HTML quote sheet -- ported from the Hauler Portal (includes/portal-quote-html.php).
 */
if (!defined('ABSPATH')) {
    exit;
}

function tfqb_status_label(string $status): string {
    return match ($status) {
        'active'     => 'Active',
        'superseded' => 'Superseded',
        'expired'    => 'Expired',
        'accepted'   => 'Accepted',
        'preview'    => 'Preview',
        default      => 'Quote',
    };
}

/**
 * Split quote lines into [software, services] for display. Services = the
 * monthly service columns (Teleroute, AVS, Cloud, Route Optimization).
 */
function tfqb_split_lines(array $lines): array {
    $svcCols = tfqb_saas_separate_columns();
    $software = [];
    $services = [];
    foreach ($lines as $l) {
        if (in_array((string)($l['column'] ?? ''), $svcCols, true)) {
            $services[] = $l;
        } else {
            $software[] = $l;
        }
    }
    return [$software, $services];
}


/** Tax rate stored in hundredths of a percent: 625 -> "6.25%", 600 -> "6%". */
function tfqb_tax_pct(int $rate): string {
    return rtrim(rtrim(number_format($rate / 100, 2, '.', ''), '0'), '.') . '%';
}

/** $1,175 for whole dollars, $37.50 otherwise (software table style). */
function tfqb_money_short(int $cents): string {
    return preg_replace('/\.00$/', '', tfqb_money($cents));
}

function tfqb_plural(int $n, string $one, string $many): string {
    return $n . ' ' . ($n === 1 ? $one : $many);
}

/** Catalog row by column. */
function tfqb_catalog_item(string $col): ?array {
    foreach (tfqb_catalog() as $item) {
        if ($item['column'] === $col) {
            return $item;
        }
    }
    return null;
}

/**
 * "Value of included services": free months of each service.
 * Selected services use their quoted monthly price; Route Optimization is
 * always offered as a trial, priced at the quote's station count.
 *
 * @return array{rows: list<array{name:string,note:string,cents:int}>, total:int}
 */
function tfqb_included_value(array $meta, array $quote): array {
    $defaults = tfqb_free_month_defaults(!empty($quote['is_saas']));
    $free = is_array($meta['free_months'] ?? null) ? $meta['free_months'] : $defaults;
    $byCol = [];
    foreach ($quote['lines'] ?? [] as $l) {
        $byCol[(string)($l['column'] ?? '')] = $l;
    }
    $stations = (int)($quote['stations'] ?? 1);
    $rows = [];
    $total = 0;
    // Data transfer -- every new quote (not add-ons: they're already on Trash Flow).
    $dt = tfqb_data_transfer_cents();
    if (empty($quote['is_addon']) && $dt > 0) {
        $rows[] = ['name' => 'Data transfer', 'note' => 'from spreadsheets or QuickBooks', 'cents' => $dt];
        $total += $dt;
    }
    // Free service contract months -- Full Price new sales only (not SaaS, not add-ons).
    $support = (int)($meta['support_months'] ?? 0);
    $svcMonthly = (int)($quote['service_monthly_cents'] ?? 0);
    if (empty($quote['is_saas']) && empty($quote['is_addon']) && $support > 0 && $svcMonthly > 0) {
        $rows[] = ['name' => 'Service & support', 'note' => 'first ' . tfqb_plural($support, 'month', 'months'), 'cents' => $svcMonthly * $support];
        $total += $svcMonthly * $support;
    }
    foreach ($defaults as $col => $default) {
        $months = (int)($free[$col] ?? $default);
        $item = tfqb_catalog_item($col);
        if ($months <= 0 || !$item) {
            continue;
        }
        if (isset($byCol[$col])) {
            $monthly = (int)$byCol[$col]['line_cents'];
            $note = $col === 'alic_route_op'
                ? $months . '-month trial'
                : 'first ' . tfqb_plural($months, 'month', 'months');
        } elseif ($col === 'alic_route_op') {
            $monthly = (int)tfqb_price_catalog_item($item, 0, $stations)['line_cents'];
            $note = $months . '-month trial, when you’re ready';
        } else {
            continue;
        }
        $cents = $monthly * $months;
        $rows[] = ['name' => tfqb_quote_name($item), 'note' => $note, 'cents' => $cents];
        $total += $cents;
    }
    return ['rows' => $rows, 'total' => $total];
}

/** Format a stored date ("Oct 23, 2026 8:50pm" / timestamp) as "October 23, 2026". */
function tfqb_long_date($ts, string $fallback): string {
    $ts = (int)$ts ?: (int)strtotime($fallback);
    return $ts > 0 ? date('F j, Y', $ts) : $fallback;
}

/**
 * Render the quote sheet (on screen and in the print/PDF page).
 * Layout is plain tables so it prints the same in every browser.
 *
 * @param array  $meta   header fields from tfqb_inputs_to_meta()
 * @param array  $quote  output of tfqb_lines_from_license()
 * @param string $status active | superseded | expired | accepted | preview
 * @param array  $opts   doc_title (instead of "Quote"), subline (instead of the number/date lines),
 *                       after_html (extra HTML at the end of page 1, e.g. a signature line) — used by E-Sign's purchase agreement
 */
function tfqb_render_quote_html(array $meta, array $quote, string $status = 'active', array $opts = []): string {
    $e = static fn($s): string => esc_html((string)$s);
    $m = static fn(int $c): string => esc_html(tfqb_money($c));
    $ms = static fn(int $c): string => esc_html(tfqb_money_short($c));

    $isSaas = !empty($quote['is_saas']);
    $invalid = in_array($status, ['expired', 'superseded'], true);
    $stations = max(1, (int)($quote['stations'] ?? 1));
    $lines = array_values(array_filter($quote['lines'] ?? [], static fn($l) => empty($l['is_service'])));
    $package = null;
    foreach ($lines as $i => $l) {
        if (!empty($l['is_saas_package'])) {
            $package = $l;
            unset($lines[$i]);
        }
    }
    [$softwareLines, $serviceLines] = tfqb_split_lines(array_values($lines));

    $once = (int)($quote['once_cents'] ?? 0);
    $svcMonthly = (int)($quote['service_monthly_cents'] ?? 0);
    $monthlyTotal = $isSaas
        ? (int)($quote['monthly_total_cents'] ?? 0)
        : (int)($quote['monthly_with_service_cents'] ?? 0);
    $value = tfqb_included_value($meta, $quote);
    $taxCents = (int)($quote['tax_cents'] ?? 0);
    $supportMonths = (int)($meta['support_months'] ?? tfqb_support_months());

    $business = (string)($meta['business_name'] ?? 'Customer');
    $contact = (string)($meta['contact_name'] ?? '');
    $address = array_filter(array_map('trim', preg_split("/\r\n|\n|\r/", (string)($meta['address'] ?? ''))));
    $salesperson = (string)($meta['salesperson'] ?? '');
    $salesTitle = (string)($meta['sales_title'] ?? 'Sales Consultant');
    $salesPhone = trim((string)($meta['sales_phone'] ?? ''));
    $salesEmail = trim((string)($meta['sales_email'] ?? ''));
    $message = trim((string)($meta['message'] ?? ''));
    $quoteNo = (string)($meta['quote_no'] ?? '');
    $created = tfqb_long_date($meta['created_ts'] ?? 0, (string)($meta['generated_at'] ?? ''));
    $expires = tfqb_long_date($meta['expires_ts'] ?? 0, (string)($meta['expires_label'] ?? ''));

    // Software table columns depend on the station count.
    $addlLabel = '';
    if ($stations === 2) {
        $addlLabel = 'License 2 (50%)';
    } elseif ($stations > 2) {
        $addlLabel = 'Licenses 2–' . $stations . ($stations >= 9 ? ' (50% / 25%)' : ' (50%)');
    }
    $softwareRows = [];
    foreach ($softwareLines as $l) {
        $name = (string)$l['name'];
        $first = (int)$l['unit_cents'];
        $addl = null;
        if (!empty($l['network_pricing'])) {
            $tiers = $l['tier_breakdown'] ?? [];
            $first = (int)($tiers[0]['cents'] ?? $l['unit_cents']);
            $addl = (int)$l['line_cents'] - $first;
        } elseif ((int)($l['qty'] ?? 1) > 1) {
            $name .= ' × ' . (int)$l['qty'];
        }
        $softwareRows[] = ['name' => $name, 'first' => $first, 'addl' => $addl, 'total' => (int)$l['line_cents']];
    }
    if ($isSaas) {
        // SaaS folds software into the subscription, so list what's included (no prices).
        foreach ($quote['product_columns'] ?? [] as $col) {
            $item = tfqb_catalog_item((string)$col);
            if ($item && !in_array($col, tfqb_saas_separate_columns(), true)) {
                $softwareRows[] = ['name' => tfqb_quote_name($item), 'first' => 0, 'addl' => $item['structure'] === 'network' ? 0 : null, 'total' => 0];
            }
        }
    }

    // Monthly table rows.
    $monthlyRows = [];
    if ($isSaas && $package) {
        $monthlyRows[] = ['name' => 'Trash Flow subscription', 'basis' => 'Software + service & support · ' . tfqb_plural($stations, 'user license', 'user licenses'), 'cents' => (int)$package['line_cents']];
    } elseif (!$isSaas && $svcMonthly > 0) {
        $monthlyRows[] = ['name' => 'Service & support', 'basis' => '1% of ' . tfqb_money($once) . ' software' . ($supportMonths > 0 ? ' · from month ' . ($supportMonths + 1) : ''), 'cents' => $svcMonthly, 'free' => max(0, $supportMonths)];
    }
    $freeMonths = is_array($meta['free_months'] ?? null) ? $meta['free_months'] : tfqb_free_month_defaults($isSaas);
    $freeDefaults = tfqb_free_month_defaults($isSaas);
    foreach ($serviceLines as $l) {
        $basis = ($l['structure'] ?? '') === 'each'
            ? tfqb_plural((int)$l['qty'], 'truck', 'trucks')
            : tfqb_plural((int)$l['qty'], 'license', 'licenses');
        // Cloud starts free for every customer: say so on its line.
        $cloudFree = ($l['column'] ?? '') === 'alic_cloud' ? max(0, (int)($freeMonths['alic_cloud'] ?? 0)) : 0;
        if ($cloudFree > 0) {
            $basis = 'Free for the first ' . tfqb_plural($cloudFree, 'month', 'months') . ' (' . ($cloudFree * 30) . ' days), then ' . tfqb_money((int)$l['line_cents']) . '/month';
        }
        // Free months (same numbers as "Value of included services"): when this line's billing starts.
        $col = (string)($l['column'] ?? '');
        $free = array_key_exists($col, $freeDefaults) ? max(0, (int)($freeMonths[$col] ?? $freeDefaults[$col])) : 0;
        if ($free > 0 && $cloudFree === 0) {
            $basis .= ' · first ' . tfqb_plural($free, 'month', 'months') . ' included, billed from month ' . ($free + 1);
        }
        $monthlyRows[] = ['name' => (string)$l['name'], 'basis' => $basis, 'cents' => (int)$l['line_cents'], 'free' => $free];
    }
    // What they actually pay each month while free months run out: [[from, to|null, cents], ...].
    $monthlySchedule = [];
    $stops = array_values(array_unique(array_filter(array_map(static fn($r) => (int)($r['free'] ?? 0), $monthlyRows))));
    sort($stops);
    if ($stops) {
        $from = 1;
        foreach ($stops as $stop) {
            $cents = 0;
            foreach ($monthlyRows as $r) {
                if ((int)($r['free'] ?? 0) < $from) {
                    $cents += (int)$r['cents'];
                }
            }
            $monthlySchedule[] = [$from, $stop, $cents];
            $from = $stop + 1;
        }
        $monthlySchedule[] = [$from, null, $monthlyTotal];
    }
    $fullFrom = $monthlySchedule ? (int)end($monthlySchedule)[0] : 1;

    $summary = [];
    if (!$isSaas) {
        $summary[] = ['One-time investment', $once, false, 'Software, paid once'];
    }
    $firstMonths = $monthlySchedule[0] ?? null;
    $summary[] = $fullFrom > 1
        ? ['Monthly from month ' . $fullFrom, $monthlyTotal, false, ($firstMonths[0] === $firstMonths[1] ? 'Month ' . $firstMonths[0] : 'Months ' . $firstMonths[0] . '–' . $firstMonths[1]) . ': ' . tfqb_money((int)$firstMonths[2]) . '/month']
        : ['Monthly, ongoing', $monthlyTotal, false, ''];


    // Per-quote text (saved with the quote); older quotes fall back to the current Settings.
    $sheet = (is_array($meta['sheet'] ?? null) ? $meta['sheet'] : []) + tfqb_sheet_defaults($isSaas);
    $included = tfqb_pipe_rows((string)$sheet['included_items']);
    $payment = tfqb_pipe_rows((string)$sheet['payment_rows']);
    $paymentNote = trim((string)$sheet['payment_note']);
    $terms = array_filter(array_map('trim', preg_split("/\r\n|\n|\r/", (string)$sheet['terms'])));
    $hasSoftware = (bool)$softwareRows;

    ob_start();
    ?>
<div class="tfqb-sheet tq<?php echo $invalid ? ' is-invalid' : ''; ?>">
  <div class="tq-page">
  <?php if ($invalid): ?>
  <div class="tq-banner"><?php echo $e(tfqb_status_label($status)); ?> &mdash; this quote is no longer valid.</div>
  <?php endif; ?>

  <table class="tq-head"><tr>
    <td class="tq-logo"><img src="<?php echo esc_url(tfqb_sheet_logo_url()); ?>" alt="Trash Flow"></td>
    <td class="tq-title">
      <?php if (!empty($opts['doc_title'])): ?>
      <div class="tq-h-quote"><?php echo $e($opts['doc_title']); ?></div>
      <div class="tq-small"><?php echo $e($opts['subline'] ?? ''); ?></div>
      <?php else: ?>
      <div class="tq-h-quote"><?php echo !empty($quote['is_addon']) ? 'Add-on Quote' : 'Quote'; ?></div>
      <div class="tq-small"><?php echo $quoteNo !== '' ? $e($quoteNo) : 'Draft (not saved yet)'; ?></div>
      <div class="tq-small"><?php echo $e($created); ?> &middot; Valid until <?php echo $e($expires); ?></div>
      <?php endif; ?>
    </td>
  </tr></table>

  <table class="tq-parties"><tr>
    <td>
      <div class="tq-label">Prepared for</div>
      <div class="tq-strong"><?php echo $e($business); ?></div>
      <?php if ($contact !== ''): ?><div><?php echo $e($contact); ?></div><?php endif; ?>
      <?php foreach ($address as $a): ?><div class="tq-muted"><?php echo $e($a); ?></div><?php endforeach; ?>
    </td>
    <td>
      <div class="tq-label">Prepared by</div>
      <div><span class="tq-strong"><?php echo $e($salesperson); ?></span><?php echo $salesperson !== '' ? ', ' : ''; ?><?php echo $e($salesTitle); ?></div>
      <?php if ($salesPhone !== ''): ?><div><?php echo $e($salesPhone); ?></div><?php endif; ?>
      <?php if ($salesEmail !== ''): ?><div class="tq-strong"><?php echo $e($salesEmail); ?></div><?php endif; ?>
    </td>
  </tr></table>

  <?php if ($message !== ''): ?>
  <div class="tq-message"><?php echo nl2br($e($message)); ?></div>
  <?php endif; ?>

  <?php if (!empty($quote['is_addon'])): ?>
  <?php echo tfqb_addon_body_html($quote, $value); // phpcs:ignore -- escaped inside ?>
  <?php elseif (!$softwareRows && !$monthlyRows): ?>
  <p class="tq-muted tq-empty">No modules selected yet.</p>
  <?php else: ?>

  <table class="tq-summary"><tr>
    <?php foreach ($summary as [$label, $cents, $green, $sub]): ?>
    <td style="width:<?php echo round(100 / count($summary), 2); ?>%">
      <div class="tq-label"><?php echo $e($label); ?></div>
      <div class="tq-big<?php echo $green ? ' tq-green' : ''; ?>"><?php echo $m($cents); ?></div>
      <?php if ($sub !== ''): ?><div class="tq-small"><?php echo $e($sub); ?></div><?php endif; ?>
    </td>
    <?php endforeach; ?>
  </tr></table>

  <?php if ($hasSoftware): ?>
  <table class="tq-section-head"><tr>
    <td><h3><?php echo $isSaas ? 'Included software' : 'Software'; ?></h3></td>
    <td class="tq-right tq-muted">Trash Flow Base &middot; <?php echo $e(tfqb_plural($stations, 'user license', 'user licenses')); ?> &middot; <?php echo $isSaas ? 'in your subscription' : 'one-time'; ?></td>
  </tr></table>
  <table class="tq-table">
    <thead><tr>
      <th>Item</th>
      <?php if ($isSaas): ?>
      <th class="tq-num">Licenses</th>
      <?php else: ?>
      <th class="tq-num">License 1</th>
      <?php if ($addlLabel !== ''): ?><th class="tq-num"><?php echo $e($addlLabel); ?></th><?php endif; ?>
      <th class="tq-num">Total</th>
      <?php endif; ?>
    </tr></thead>
    <tbody>
    <?php foreach ($softwareRows as $r): ?>
      <tr>
        <td><?php echo $e($r['name']); ?></td>
        <?php if ($isSaas): ?>
        <td class="tq-num tq-muted"><?php echo $r['addl'] !== null ? $e(tfqb_plural($stations, 'license', 'licenses')) : 'Included'; ?></td>
        <?php else: ?>
        <td class="tq-num"><?php echo $m($r['first']); ?></td>
        <?php if ($addlLabel !== ''): ?><td class="tq-num"><?php echo $r['addl'] !== null ? $m($r['addl']) : '<span class="tq-muted">&mdash;</span>'; ?></td><?php endif; ?>
        <td class="tq-num"><?php echo $m($r['total']); ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <?php if (!$isSaas): ?>
    <?php
      // Column totals, so License 1 + the added licenses visibly add up to the one-time total.
      $sumFirst = array_sum(array_map(static fn($r) => (int)$r['first'], $softwareRows));
      $sumAddl = array_sum(array_map(static fn($r) => (int)($r['addl'] ?? 0), $softwareRows));
    ?>
    <tfoot>
    <?php if ($addlLabel !== ''): ?>
    <tr class="tq-subtotal"><td>Column totals</td><td class="tq-num"><?php echo $m($sumFirst); ?></td><td class="tq-num"><?php echo $m($sumAddl); ?></td><td class="tq-num"><?php echo $m($sumFirst + $sumAddl); ?></td></tr>
    <?php endif; ?>
    <tr class="tq-total">
      <td colspan="<?php echo $addlLabel !== '' ? 3 : 2; ?>">Total one-time investment</td>
      <td class="tq-num"><?php echo $m($once); ?></td>
    </tr>
    <?php if ($taxCents > 0): ?>
    <tr class="tq-tax"><td colspan="<?php echo $addlLabel !== '' ? 3 : 2; ?>">Estimated sales tax (<?php echo $e(tfqb_tax_pct((int)$quote['tax_rate'])); ?>)</td><td class="tq-num"><?php echo $m($taxCents); ?></td></tr>
    <tr class="tq-total"><td colspan="<?php echo $addlLabel !== '' ? 3 : 2; ?>">Total with estimated tax</td><td class="tq-num"><?php echo $m($once + $taxCents); ?></td></tr>
    <?php endif; ?>
    </tfoot>
    <?php endif; ?>
  </table>
  <?php if (!$isSaas && $addlLabel !== '' && $stations <= 8): ?>
  <p class="tq-fine tq-table-note">Each added user license is 50% of the License 1 price (<?php echo $e($softwareRows[0]['name'] ?? ''); ?>: <?php echo $m((int)($softwareRows[0]['first'] ?? 0)); ?> + <?php echo $m((int)($softwareRows[0]['addl'] ?? 0)); ?> = <?php echo $m((int)($softwareRows[0]['total'] ?? 0)); ?>).</p>
  <?php endif; ?>
  <?php endif; ?>

  <?php if ($monthlyRows): ?>
  <table class="tq-section-head"><tr>
    <td><h3>Monthly</h3></td>
    <td class="tq-right tq-muted"><?php echo $isSaas ? 'Billed monthly' : 'No contract &middot; change anytime'; ?></td>
  </tr></table>
  <table class="tq-table">
    <thead><tr><th style="width:30%">Item</th><th>Basis</th><th class="tq-num">Monthly</th></tr></thead>
    <tbody>
    <?php foreach ($monthlyRows as $r): ?>
      <tr><td><?php echo $e($r['name']); ?></td><td class="tq-muted"><?php echo $e($r['basis']); ?></td><td class="tq-num"><?php echo $m($r['cents']); ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <tfoot>
    <?php if (count($monthlySchedule) > 1): ?>
    <?php foreach ($monthlySchedule as [$from, $to, $cents]): ?>
    <tr class="tq-total<?php echo $to !== null ? ' tq-total-step' : ''; ?>"><td colspan="2">Total monthly, <?php echo $e($to === null ? 'month ' . $from . ' on' : ($from === $to ? 'month ' . $from : 'months ' . $from . '–' . $to)); ?></td><td class="tq-num"><?php echo $m((int)$cents); ?></td></tr>
    <?php endforeach; ?>
    <?php else: ?>
    <tr class="tq-total"><td colspan="2">Total monthly</td><td class="tq-num"><?php echo $m($monthlyTotal); ?></td></tr>
    <?php endif; ?>
    </tfoot>
  </table>
  <?php endif; ?>

  <?php endif; ?>

  <?php if (!empty($quote['is_addon']) || $softwareRows || $monthlyRows): ?>
  <?php $incItems = !empty($quote['is_addon']) ? [] : $included; // add-on quotes: value only ?>
  <?php // Order: Software, Monthly, one box with what's included + its value, Terms, then the customers' payment fees on their own. ?>
  <?php if ($incItems || $value['rows']): ?>
  <div class="tq-included">
    <table class="tq-section-head"><tr>
      <td><h3><?php echo !empty($quote['is_addon']) ? 'Included' : 'Included with your purchase'; ?></h3></td>
      <td class="tq-right tq-green tq-strong tq-smallish"><?php echo $incItems ? $e($sheet['included_tagline']) : ''; ?></td>
    </tr></table>
    <table class="tq-inc-cols"><tr>
      <?php if ($incItems): ?>
      <td class="tq-inc-items">
        <?php foreach ($incItems as $it): ?>
        <div class="tq-inc-item"><span class="tq-strong"><?php echo $e($it[0]); ?></span><?php if ($it[1] !== ''): ?><br><span class="tq-muted"><?php echo $e($it[1]); ?></span><?php endif; ?></div>
        <?php endforeach; ?>
      </td>
      <?php endif; ?>
      <?php if ($value['rows']): ?>
      <td class="tq-inc-value">
        <div class="tq-label">Value of included services</div>
        <div class="tq-small tq-inc-explain">What these would cost on their own. None of it is billed: that’s what “<?php echo $e($sheet['included_tagline']); ?>” means.</div>
        <table class="tq-inc-vt">
          <?php foreach ($value['rows'] as $r): ?>
          <tr><td><?php echo $e($r['name']); ?> <span class="tq-muted">&middot; <?php echo $e($r['note']); ?></span></td><td class="tq-num"><?php echo $m($r['cents']); ?></td></tr>
          <?php endforeach; ?>
          <tr class="tq-inc-total"><td>Total value included</td><td class="tq-num"><?php echo $m($value['total']); ?></td></tr>
        </table>
      </td>
      <?php endif; ?>
    </tr></table>
  </div>
  <?php endif; ?>
  <?php if ($terms): ?>
  <div class="tq-terms">
    <div class="tq-label">Terms</div>
    <div class="tq-fine"><?php echo $e(implode('  ', $terms)); // one paragraph across the page ?></div>
  </div>
  <?php endif; ?>
  <?php if ($payment && empty($opts['hide_payment'])): // in the proposal package these fees sit in the Payment processing section instead ?>
  <?php // Last and on its own: the fee on the customer's own customers' online payments, not the price of Trash Flow. ?>
  <table class="tq-pay"><tr>
    <td class="tq-pay-text">
      <div class="tq-label tq-pay-h">When your customers pay you online</div>
      <div class="tq-fine">Through TrashBilling.com: a fee on each payment your customers make to you. Not part of your Trash Flow price.<?php echo $paymentNote !== '' ? ' ' . $e($paymentNote) : ''; ?></div>
    </td>
    <td class="tq-pay-rates">
      <?php foreach ($payment as $p): ?><div><?php echo $e($p[0]); ?> <span class="tq-strong"><?php echo $e($p[1]); ?></span></div><?php endforeach; ?>
    </td>
  </tr></table>
  <?php endif; ?>
  <?php endif; ?>
  <?php if (!empty($opts['after_html'])) echo $opts['after_html']; // phpcs:ignore -- built and escaped by the caller ?>
  </div>
</div>
    <?php
    return (string)ob_get_clean();
}

/**
 * Body of an add-on quote (customer already owns software and is adding more).
 * Layout "Before -> After": monthly today -> after, one-time payment box, then
 * the added software and the monthly lines side by side.
 */
function tfqb_addon_body_html(array $q, array $value): string {
    $e = static fn($s): string => esc_html((string)$s);
    $m = static fn(int $c): string => esc_html(tfqb_money($c));
    $isSaas = !empty($q['is_saas']);
    $onContract = !empty($q['on_contract']);
    $stBefore = (int)($q['stations_before'] ?? 1);
    $stAfter = (int)($q['stations'] ?? $stBefore);
    $current = (int)($q['current_monthly_cents'] ?? 0);
    $new = (int)($q['monthly_total_cents'] ?? 0);
    $once = (int)($q['once_cents'] ?? 0);
    $softRows = $q['software_rows'] ?? [];
    $svcRows = $q['service_rows'] ?? [];
    $hasAdditions = !empty($q['lines']);
    $diff = $new - $current;
    $tax = (int)($q['tax_cents'] ?? 0);

    // One-line description of what the one-time payment buys.
    $parts = [];
    $addedSt = $stAfter - $stBefore;
    if ($addedSt > 0) {
        $ownedMods = count(array_filter($softRows, static fn($r) => !empty($r['owned'])));
        $parts[] = tfqb_plural($addedSt, 'additional user license', 'additional user licenses')
            . ($ownedMods ? ' for the ' . tfqb_plural($ownedMods, 'module', 'modules') . ' you own' : '');
    }
    foreach ($softRows as $r) {
        if (!empty($r['upgrade'])) {
            $parts[] = 'Upgrade to ' . $r['name'];
        } elseif (empty($r['owned'])) {
            $parts[] = $r['name'];
        } elseif (!empty($r['each_added'])) {
            $parts[] = '+' . (int)$r['each_added'] . ' ' . $r['name'];
        }
    }
    $onceDesc = implode(' · ', $parts);

    // Monthly rows: [name, now, after]
    $rows = [];
    if ($isSaas) {
        $rows[] = ['Trash Flow subscription', (int)$q['package_before_cents'], (int)$q['package_after_cents']];
    } elseif ($onContract) {
        $rows[] = ['Service & support', (int)$q['sc_before_cents'], (int)$q['sc_after_cents']];
    }
    foreach ($svcRows as $r) {
        $name = $r['name'] . (str_contains((string)$r['basis'], 'truck') ? ' · ' . $r['basis'] : '');
        $rows[] = [$name, (int)$r['before'], (int)$r['after']];
    }

    ob_start();
    ?>
  <table class="tq-a-hero"><tr>
    <td>
      <div class="tq-label">Your current monthly price</div>
      <div class="tq-a-big"><?php echo $m($current); ?><span class="tq-a-per">/mo</span></div>
    </td>
    <td class="tq-a-arrow">&rarr;</td>
    <td>
      <div class="tq-label">After this add-on</div>
      <div class="tq-a-big"><?php echo $m($new); ?><span class="tq-a-per">/mo</span></div>
      <div class="tq-a-diff"><?php echo $diff > 0 ? '+' . $m($diff) . ' per month' : 'No change per month'; ?></div>
    </td>
  </tr></table>

  <?php if (!$hasAdditions): ?>
  <p class="tq-muted tq-empty">No additions yet.</p>
  <?php else: ?>

  <?php if (!$isSaas && $once > 0): ?>
  <table class="tq-a-once"><tr>
    <td><div class="tq-label">One-time payment</div><div class="tq-muted tq-a-desc"><?php echo $e($onceDesc); ?></div></td>
    <td class="tq-right"><div class="tq-a-big"><?php echo $m($once); ?></div>
      <?php if ($tax > 0): ?><div class="tq-small">+ <?php echo $m($tax); ?> estimated sales tax</div><?php endif; ?></td>
  </tr></table>
  <?php elseif ($isSaas && $softRows): ?>
  <table class="tq-a-once"><tr>
    <td><div class="tq-label">Added to your subscription</div><div class="tq-muted tq-a-desc"><?php echo $e($onceDesc); ?></div></td>
    <td class="tq-right"><div class="tq-a-big">No upfront cost</div></td>
  </tr></table>
  <?php endif; ?>

  <table class="tq-a-cols"><tr>
    <?php if ($softRows): ?>
    <td class="tq-a-col">
      <table class="tq-section-head"><tr>
        <td><h3>Software</h3></td>
        <td class="tq-right tq-muted"><?php echo $stAfter > $stBefore ? $e($stBefore . ' → ' . tfqb_plural($stAfter, 'user license', 'user licenses')) : $e(tfqb_plural($stAfter, 'user license', 'user licenses')); ?></td>
      </tr></table>
      <table class="tq-table">
        <thead><tr><th>Module</th><th class="tq-num"><?php echo $isSaas ? '' : 'Price'; ?></th></tr></thead>
        <tbody>
        <?php foreach ($softRows as $r): ?>
          <tr><td><?php echo $e($r['name']); ?> <span class="tq-muted">&middot; <?php echo $e($r['note']); ?></span></td>
            <td class="tq-num"><?php echo $isSaas ? '<span class="tq-muted">Included</span>' : $m((int)$r['cents']); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <?php if (!$isSaas): ?>
        <tfoot><tr class="tq-total"><td>One-time total</td><td class="tq-num"><?php echo $m($once); ?></td></tr>
        <?php if ($tax > 0): ?>
        <tr class="tq-tax"><td>Estimated sales tax (<?php echo $e(tfqb_tax_pct((int)$q['tax_rate'])); ?>)</td><td class="tq-num"><?php echo $m($tax); ?></td></tr>
        <tr class="tq-total"><td>Total with estimated tax</td><td class="tq-num"><?php echo $m($once + $tax); ?></td></tr>
        <?php endif; ?>
        </tfoot>
        <?php endif; ?>
      </table>
    </td>
    <?php endif; ?>
    <?php if ($rows): ?>
    <td class="tq-a-col">
      <table class="tq-section-head"><tr><td><h3>Monthly</h3></td></tr></table>
      <table class="tq-table">
        <thead><tr><th>Item</th><th class="tq-num">Today</th><th class="tq-num">After</th></tr></thead>
        <tbody>
        <?php foreach ($rows as [$name, $before, $after]): $d = $after - $before; ?>
          <tr><td><?php echo $e($name); ?></td>
            <td class="tq-num tq-muted"><?php echo $before > 0 ? $m($before) : '&mdash;'; ?></td>
            <td class="tq-num"><?php echo $m($after); ?><?php if ($d > 0): ?> <span class="tq-a-chip">+<?php echo $e(number_format($d / 100, 2)); ?></span><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr class="tq-total"><td>Total</td><td class="tq-num tq-muted"><?php echo $m($current); ?></td><td class="tq-num"><?php echo $m($new); ?></td></tr></tfoot>
      </table>
    </td>
    <?php endif; ?>
  </tr></table>
  <?php endif; ?>

  <?php if (!$isSaas && !$onContract && (int)$q['sc_after_cents'] > 0): ?>
  <p class="tq-sc-note"><span class="tq-strong">Service &amp; support (not currently active):</span> <?php echo $m((int)$q['sc_after_cents']); ?>/month &mdash; 1% of your total software value. Not included in the totals above.</p>
  <?php endif; ?>
  <p class="tq-fine tq-a-foot"><?php echo $isSaas
      ? 'Your subscription covers software plus service &amp; support. Per-license services go up with added licenses.'
      : 'Service &amp; support is 1% of your total software value per month. Per-license services go up with added licenses.'; ?></p>
    <?php
    return (string)ob_get_clean();
}