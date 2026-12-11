<?php
/**
 * The quote builder form + live preview. Used by the admin "New Quote"
 * screen and the [tf_quote_builder] shortcode.
 */
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Starting values for the form: a draft restored after a failed save,
 * a copy of an earlier quote (?from=ID), or blank.
 */
function tfqb_builder_initial_inputs(): array {
    if (!empty($_GET['tfqb_draft'])) {
        $key = 'tfqb_draft_' . get_current_user_id();
        $draft = get_transient($key);
        if (is_array($draft)) {
            delete_transient($key);
            return $draft;
        }
    }
    $fromId = (int)($_GET['from'] ?? 0);
    if ($fromId > 0 && tfqb_user_can_view_quote($fromId) && ($existing = tfqb_get_quote($fromId))) {
        $in = tfqb_normalize_inputs(wp_slash($existing['inputs']));
        $in['validity_days'] = tfqb_clamp_validity_days(null); // fresh validity for the new quote
        return $in;
    }
    // New quotes start with Cloud ticked: every customer starts on Cloud (free months on the quote).
    return tfqb_normalize_inputs(['modules' => ['alic_cloud' => 1]]);
}

/**
 * @param string $returnUrl where to send the user after saving (the quote is shown there)
 */
function tfqb_builder_html(array $in, string $returnUrl): string {
    $built = tfqb_build($in);
    ob_start();
    ?>
    <?php
    $validDays = (int)$in['validity_days'];
    // Column 3: Modules (+ Scale Houses / Scale Interface, + Other). Column 4: Services.
    $mainGroups = [];
    $sideGroups = [];
    foreach (tfqb_form_module_order() as $item) {
        if ($item['group'] === 'Services (monthly)') {
            $sideGroups[$item['group']][] = $item;
        } else {
            $mainGroups[$item['group']][] = $item;
        }
    }
    $qty = static fn(string $col): int => (int)($in['modules'][$col] ?? 0);
    // Scale rows stay folded away unless Tip Ticket is picked or the license already has scales.
    $showScales = $qty('alic_landfill') > 0 || $qty('alic_scales') > 0 || $qty('alic_scale_interfaces') > 0;
    ?>
    <div class="tfqb-builder">
      <form id="tfqb-form" class="tfqb-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="tfqb_save">
        <input type="hidden" name="tfqb_return" value="<?php echo esc_url($returnUrl); ?>">
        <?php wp_nonce_field('tfqb_save'); ?>

        <div class="tfqb-top">
          <div class="tfqb-card">
            <h2>Customer</h2>
            <div class="tfqb-hl-row">
              <label>Hold List ID
                <input type="text" inputmode="numeric" name="customer_id" value="<?php echo esc_attr($in['customer_id']); ?>" autocomplete="off">
              </label>
              <button type="button" class="button tfqb-btn" id="tfqb-hl-load">Load from Hold List</button>
            </div>
            <div class="tfqb-hl-msg" id="tfqb-hl-msg" role="status"></div>
            <input type="hidden" name="lic_id" value="<?php echo (int)($in['lic_id'] ?? 0); ?>">
            <label>Business name <span class="tfqb-req">*</span>
              <input type="text" name="business_name" value="<?php echo esc_attr($in['business_name']); ?>" required>
            </label>
            <label>Contact
              <input type="text" name="contact_name" id="tfqb-contact" value="<?php echo esc_attr($in['contact_name']); ?>">
              <select id="tfqb-contact-pick" hidden disabled aria-label="Pick a contact"></select>
            </label>
            <label>Street
              <input type="text" name="addr_street" value="<?php echo esc_attr($in['addr_street'] ?? ''); ?>">
            </label>
            <div class="tfqb-addr-row">
              <label class="tfqb-addr-city">City
                <input type="text" name="addr_city" value="<?php echo esc_attr($in['addr_city'] ?? ''); ?>">
              </label>
              <label class="tfqb-addr-state">State
                <input type="text" name="addr_state" maxlength="2" value="<?php echo esc_attr($in['addr_state'] ?? ''); ?>">
              </label>
              <label class="tfqb-addr-zip">ZIP
                <input type="text" name="addr_zip" inputmode="numeric" maxlength="10" value="<?php echo esc_attr($in['addr_zip'] ?? ''); ?>">
              </label>
            </div>
            <?php
            $tq = $built['quote'];
            $zipNote = '';
            if (!empty($tq['tax_zip'])) {
                $zipNote = !empty($tq['tax_found'])
                    ? 'Sales tax for ' . $tq['tax_zip'] . ': ' . tfqb_tax_pct((int)$tq['tax_rate'])
                    : 'No sales tax rate found for ZIP ' . $tq['tax_zip'];
            }
            ?>
            <div class="tfqb-zip-note<?php echo ($zipNote !== '' && empty($tq['tax_found'])) ? ' is-error' : ''; ?>" id="tfqb-zip-note" role="status"><?php echo esc_html($zipNote); ?></div>
            <label>Salesperson
              <input type="text" name="salesperson" value="<?php echo esc_attr($in['salesperson'] !== '' ? $in['salesperson'] : wp_get_current_user()->display_name); ?>">
            </label>
          </div>

          <div class="tfqb-card tfqb-pricing">
            <h2>Pricing</h2>
            <?php $isAddon = tfqb_has_owned($in['owned'] ?? []); ?>
            <label><span id="tfqb-stations-label"><?php echo $isAddon ? 'Stations to add' : 'Stations'; ?></span>
              <input type="number" name="stations" min="0" max="999" value="<?php echo (int)$in['stations']; ?>">
            </label>
            <fieldset class="tfqb-type">
              <label><input type="radio" name="is_saas" value="0" <?php checked(!$in['is_saas']); ?>> Full Price</label>
              <label><input type="radio" name="is_saas" value="1" <?php checked((bool)$in['is_saas']); ?>> SaaS</label>
            </fieldset>
            <p class="tfqb-help tfqb-valid-text">Quote valid <input type="number" class="tfqb-valid-days" name="validity_days" min="1" max="365" value="<?php echo $validDays; ?>" aria-label="Quote valid for (days)"> days</p>
            <label>Message on quote
              <textarea name="message" rows="3" maxlength="1000" placeholder="Optional note to the customer"><?php echo esc_textarea($in['message'] ?? ''); ?></textarea>
            </label>
            <?php $hlTo = $in['customer_id'] !== '' ? $in['customer_id'] . '@hlivy.com' : ''; ?>
            <label class="tfqb-send-hl" id="tfqb-send-hl"<?php echo $hlTo === '' ? ' hidden' : ''; ?>>
              <input type="checkbox" name="send_hl" value="1" checked>
              <span>Send to Hold List <span class="tfqb-help" id="tfqb-send-hl-to"><?php echo esc_html($hlTo); ?></span></span>
            </label>
            <p class="tfqb-generate"><button type="submit" class="button button-primary button-large tfqb-btn tfqb-btn-primary">Generate quote</button></p>
          </div>

          <div class="tfqb-card">
            <?php foreach ($mainGroups as $label => $items): ?>
            <h2><?php echo esc_html($label === '' ? 'Modules' : $label); ?></h2>
            <?php
            $scaleRows = '';
            foreach ($items as $item) {
                $row = tfqb_module_row_html($item, $qty($item['column']));
                if (in_array($item['column'], ['alic_scales', 'alic_scale_interfaces'], true)) {
                    $scaleRows .= $row;
                    continue;
                }
                echo $row; // phpcs:ignore -- escaped inside
            }
            if ($scaleRows !== '') {
                // Scale Houses + Scale Interface side by side, right under Tip Ticket.
                echo '<div class="tfqb-scales" id="tfqb-scales"' . ($showScales ? '' : ' hidden') . '>' . $scaleRows . '</div>'; // phpcs:ignore -- escaped inside
            }
            ?>
            <?php endforeach; ?>
          </div>

          <div class="tfqb-card tfqb-services-card">
            <?php foreach ($sideGroups as $label => $items): ?>
            <h2><?php echo esc_html($label); ?></h2>
            <?php foreach ($items as $item) {
                echo tfqb_module_row_html($item, (int)($in['modules'][$item['column']] ?? 0)); // phpcs:ignore -- escaped inside
            } ?>
            <?php endforeach; ?>
            <?php echo tfqb_free_months_card_html($in); // phpcs:ignore -- escaped inside ?>
          </div>
        </div>

        <?php echo tfqb_owned_card_html($in); // phpcs:ignore -- escaped inside ?>

        <?php
        $isSaasNow = !empty($in['is_saas']);
        $sheet = $in['sheet'] ?? tfqb_sheet_defaults($isSaasNow);
        // Each field carries the Full Price and SaaS starting text (rep's saved wording, else company)
        // so switching the quote type swaps it in.
        $txtFull = tfqb_sheet_text(false);
        $txtSaas = tfqb_sheet_text(true);
        $uid = (int)get_current_user_id();
        $hasMine = tfqb_rep_text($uid, false) || tfqb_rep_text($uid, true);
        $dt = static fn(string $k): string => ' data-full="' . esc_attr($txtFull[$k]) . '" data-saas="' . esc_attr($txtSaas[$k]) . '"';
        ?>
        <details class="tfqb-card tfqb-sheet-text">
          <summary>Quote text &amp; terms <span class="tfqb-help" id="tfqb-text-source">&mdash; <?php echo $hasMine ? 'pre-filled with your saved wording' : 'pre-filled with the company defaults'; ?>; changes apply to this quote only unless you save them</span></summary>
          <div class="tfqb-sheet-grid">
            <div>
              <label>Included with your purchase &mdash; tagline
                <input type="text" name="sheet[included_tagline]"<?php echo $dt('included_tagline'); ?> value="<?php echo esc_attr($sheet['included_tagline']); ?>">
              </label>
              <label>Included items <span class="tfqb-help">one per line: <code>Title | short description</code></span>
                <textarea name="sheet[included_items]" id="tfqb-included" rows="4"<?php echo $dt('included_items'); ?>><?php echo esc_textarea($sheet['included_items']); ?></textarea>
              </label>
            </div>
            <div>
              <label>Payment processing <span class="tfqb-help">one per line: <code>Label | rate</code></span>
                <textarea name="sheet[payment_rows]" rows="2"<?php echo $dt('payment_rows'); ?>><?php echo esc_textarea($sheet['payment_rows']); ?></textarea>
              </label>
              <label>Payment note
                <input type="text" name="sheet[payment_note]"<?php echo $dt('payment_note'); ?> value="<?php echo esc_attr($sheet['payment_note']); ?>">
              </label>
              <label>Terms <span class="tfqb-help">one line each</span>
                <textarea name="sheet[terms]" id="tfqb-terms" rows="3"<?php echo $dt('terms'); ?>><?php echo esc_textarea($sheet['terms']); ?></textarea>
              </label>
            </div>
          </div>
          <div class="tfqb-my-text">
            <button type="button" class="button tfqb-btn" id="tfqb-text-save">Save as my <span class="tfqb-text-type"><?php echo $isSaasNow ? 'SaaS' : 'Full Price'; ?></span> defaults</button>
            <button type="button" class="button-link" id="tfqb-text-reset"<?php echo $hasMine ? '' : ' hidden'; ?>>Reset to company defaults</button>
            <span class="tfqb-help" id="tfqb-text-msg" role="status"></span>
          </div>
        </details>
      </form>

      <div class="tfqb-preview-col">
        <div class="tfqb-preview-head">
          <strong>Preview</strong>
          <span class="tfqb-help" id="tfqb-preview-state"></span>
        </div>
        <div id="tfqb-preview"><?php echo tfqb_render_quote_html($built['meta'], $built['quote'], 'preview'); // phpcs:ignore -- escaped inside ?></div>
      </div>
    </div>
    <?php
    return (string)ob_get_clean();
}

/**
 * "Already owns (add-on quote)": what the customer has today (lic_* in Hold List).
 * Collapsed by default. Anything above 0 turns the quote into an add-on quote, and
 * the module checkboxes / Stations then mean what's being ADDED.
 */
function tfqb_owned_card_html(array $in): string {
    $owned = is_array($in['owned'] ?? null) ? $in['owned'] : [];
    $count = count(array_filter($owned, static fn($q) => (int)$q > 0));
    $out = '<details class="tfqb-card tfqb-owned-card" id="tfqb-owned">'
        . '<summary>Already owns (add-on quote) <span class="tfqb-help" id="tfqb-owned-state">'
        . ($count ? '&mdash; add-on quote, ' . $count . ' item' . ($count === 1 ? '' : 's') . ' owned' : '&mdash; empty, so this is a new quote')
        . '</span></summary><div class="tfqb-owned-grid">'
        . '<label class="tfqb-owned-row"><span>Stations owned</span><input type="number" min="0" max="999" name="owned_stations" value="' . (int)($in['owned_stations'] ?? 0) . '"></label>'
        . '<label class="tfqb-owned-row tfqb-owned-check"><input type="checkbox" name="on_contract" value="1"' . (!empty($in['on_contract']) ? ' checked' : '') . '><span>On service contract</span></label>';
    foreach (tfqb_catalog() as $item) {
        $col = $item['column'];
        $short = ['alic_tr' => 'TeleRoute (trucks)', 'alic_billing_sm' => 'TF Lite'];
        $label = $short[$col] ?? $item['name'];
        $out .= '<label class="tfqb-owned-row"><span>' . esc_html($label) . '</span>'
            . '<input type="number" min="0" max="999" name="owned[' . esc_attr($col) . ']" value="' . (int)($owned[$col] ?? 0) . '" class="tfqb-owned-input"></label>';
    }
    return $out . '</div><p class="tfqb-help">Filled by Load from Hold List. Use 1 for modules they own, a count for trucks / scales. Leave everything at 0 for a new quote.</p></details>';
}

/**
 * "Free months" box: months of each service included free on this quote.
 * Defaults differ for Full Price and SaaS; the JS swaps them when the quote
 * type changes (unless the rep already changed a value).
 */
function tfqb_free_months_card_html(array $in): string {
    $isSaas = !empty($in['is_saas']);
    $full = tfqb_free_month_defaults(false);
    $saas = tfqb_free_month_defaults(true);
    $labels = ['alic_tr' => 'TeleRoute', 'alic_avs' => 'AVS', 'alic_cloud' => 'Cloud', 'alic_route_op' => 'Route trial'];
    // Free service-contract months: Full Price new sales only (hidden for SaaS and add-ons).
    $sheet = $in['sheet'] ?? tfqb_sheet_defaults($isSaas);
    $hideSupport = $isSaas || tfqb_has_owned($in['owned'] ?? []);
    $out = '<div class="tfqb-free-box" title="Months included free, shown on the quote as Value of included services. 0 = none.">'
        . '<div class="tfqb-free-head">Free months included</div><div class="tfqb-free-items">'
        . '<label class="tfqb-free-row tfqb-free-support" id="tfqb-support-row"' . ($hideSupport ? ' hidden' : '') . '><span class="tfqb-mod-name">Service contract</span>'
        . '<input type="number" name="sheet[support_months]" id="tfqb-support-months" min="0" max="24" value="' . (int)($sheet['support_months'] ?? 0) . '"'
        . ' data-default="' . (int)tfqb_support_months() . '" class="tfqb-free-input-sc"></label>';
    foreach ($labels as $col => $label) {
        $item = tfqb_catalog_item($col);
        if (!$item) {
            continue;
        }
        $val = (int)($in['free_months'][$col] ?? ($isSaas ? $saas[$col] : $full[$col]));
        $out .= '<label class="tfqb-free-row"><span class="tfqb-mod-name">' . esc_html($label) . '</span>'
            . '<input type="number" min="0" max="24" name="free_months[' . esc_attr($col) . ']" value="' . $val . '"'
            . ' data-full="' . (int)$full[$col] . '" data-saas="' . (int)$saas[$col] . '" class="tfqb-free-input"'
            . ' aria-label="' . esc_attr($item['name']) . ' free months">'
            . '</label>';
    }
    return $out . '</div></div>';
}

/**
 * One module row: checkbox (or -/+ quantity for "each" items), name, small list price.
 * $free = free months included (services only) -> small editable box.
 */
function tfqb_module_row_html(array $item, int $qty, ?int $free = null): string {
    $col = esc_attr($item['column']);
    // Shorter labels where the quote name is too long for the form column.
    $short = ['alic_tr' => 'TeleRoute'];
    $name = esc_html($short[$item['column']] ?? $item['name']);
    $price = tfqb_money((int)round($item['price'] * 100));
    $price = preg_replace('/\.00$/', '', $price) . ($item['monthly'] ? '/mo' : '') . ($item['structure'] === 'each' ? ' ea' : '');
    $price = '<span class="tfqb-price">' . esc_html($price) . '</span>';
    if ($free !== null) {
        $isTrial = $item['column'] === 'alic_route_op';
        // No room for the list price next to the free-months box; show it on hover over the name instead.
        $name = '<span title="' . esc_attr(strip_tags($price)) . '">' . $name . '</span>';
        $price = '<span class="tfqb-free" title="' . ($isTrial ? 'Free trial months shown on the quote' : 'Months included free with purchase') . '">'
            . '<input type="number" min="0" max="24" name="free_months[' . $col . ']" value="' . (int)$free . '" aria-label="' . esc_attr($item['name']) . ' free months">'
            . ($isTrial ? 'mo trial' : 'mo free') . '</span>';
    }
    if ($item['structure'] === 'each') {
        return '<div class="tfqb-mod">'
            . '<span class="tfqb-stepper">'
            . '<button type="button" class="tfqb-step" data-step="-1" aria-label="Fewer ' . esc_attr($item['name']) . '">&minus;</button>'
            . '<input type="number" min="0" max="999" name="modules[' . $col . ']" value="' . $qty . '" class="tfqb-qty" aria-label="' . esc_attr($item['name']) . ' quantity">'
            . '<button type="button" class="tfqb-step" data-step="1" aria-label="More ' . esc_attr($item['name']) . '">+</button>'
            . '</span><span class="tfqb-mod-name">' . $name . '</span>' . $price . '</div>';
    }
    return '<label class="tfqb-mod">'
        . '<input type="hidden" name="modules[' . $col . ']" value="0">'
        . '<input type="checkbox" name="modules[' . $col . ']" value="1"' . ($qty > 0 ? ' checked' : '') . '>'
        . '<span class="tfqb-mod-name">' . $name . '</span>' . $price . '</label>';
}

/**
 * Catalog rows in the order the builder form shows them, each tagged with a
 * group heading. Form only -- quote/PDF lines keep catalog order.
 * Columns not listed here (e.g. added via the tfqb_catalog filter) go in the first group.
 */
function tfqb_form_module_order(): array {
    $groups = [
        ''                    => ['alic_billing_sm', 'alic_base', 'alic_com_billing', 'alic_routing', 'alic_con_tracking', 'alic_landfill', 'alic_scales', 'alic_scale_interfaces'],
        'Services (monthly)'  => ['alic_tr', 'alic_avs', 'alic_cloud', 'alic_route_op'],
        'Other'               => ['alic_mattrack', 'alic_accounting', 'alic_nyreport'],
    ];
    $byCol = [];
    foreach (tfqb_catalog() as $item) {
        $byCol[$item['column']] = $item;
    }
    $out = [];
    foreach ($groups as $label => $cols) {
        foreach ($cols as $col) {
            if (isset($byCol[$col])) {
                $out[] = $byCol[$col] + ['group' => $label];
                unset($byCol[$col]);
            }
        }
        if ($label === '') {
            foreach ($byCol as $col => $item) {
                if (!in_array($col, array_merge(...array_values($groups)), true)) {
                    $out[] = $item + ['group' => ''];
                    unset($byCol[$col]);
                }
            }
        }
    }
    return $out;
}

/**
 * Saved quote as a deal: step bar, the one next step for where it is, then
 * Download PDF + a More menu, then the quote. $newUrl = "start a new quote"
 * link; $listUrl = where to go after deleting it.
 *
 * E-Sign adds to it through hooks: tfqb_quote_notices (one-line results),
 * tfqb_deal_next (Mark accepted / the agreement steps) and tfqb_deal_more.
 */
function tfqb_quote_view_html(int $id, string $newUrl, string $listUrl = ''): string {
    $rec = tfqb_user_can_view_quote($id) ? tfqb_get_quote($id) : null;
    if (!$rec) {
        return '<p>Quote not found.</p>';
    }
    $copyUrl = add_query_arg('from', $id, $newUrl);
    $stage = tfqb_deal_stage($id, $rec);
    ob_start();
    do_action('tfqb_deal_next', $id, $rec, $stage);
    $next = trim((string)ob_get_clean());
    ob_start();
    do_action('tfqb_deal_more', $id, $rec, $stage);
    $more = trim((string)ob_get_clean());
    ob_start();
    echo tfqb_deal_css(); // phpcs:ignore -- static CSS
    ?>
    <div class="tfqb-deal">
      <?php echo tfqb_deal_stepbar_html($stage, $id); // phpcs:ignore -- escaped inside ?>
      <?php do_action('tfqb_quote_notices', $id, $rec); ?>
      <div class="tfqb-deal-next">
        <?php if ($stage === 'quoted'): ?>
          <h3>Next: send the quote</h3>
          <p>Email it to the customer with the proposal attached. If they've already said yes, mark it accepted.</p>
        <?php elseif ($stage === 'sent'): ?>
          <h3>Waiting on the customer</h3>
          <p>When they say yes, mark it accepted and the admin team sends the agreement for signature.</p>
        <?php elseif (in_array($stage, ['expired', 'superseded'], true)): ?>
          <h3>This quote is <?php echo esc_html(strtolower(tfqb_deal_stage_label($stage))); ?></h3>
          <p>Copy it to a new quote to send updated prices.</p>
        <?php endif; ?>
        <div class="tfqb-deal-row">
          <?php if (in_array($stage, ['quoted', 'sent'], true)): ?>
            <?php echo tfqb_email_button_html($id, $rec, $stage === 'sent' ? 'Email again' : 'Email to customer', $stage === 'quoted'); // phpcs:ignore -- escaped inside ?>
            <?php do_action('tfqb_deal_buttons', $id, $rec, $stage); // E-Sign: Mark accepted ?>
          <?php elseif (in_array($stage, ['expired', 'superseded'], true)): ?>
            <a class="button button-primary tfqb-btn tfqb-btn-primary" href="<?php echo esc_url($copyUrl); ?>">Copy to new quote</a>
          <?php endif; ?>
        </div>
        <?php echo $next; // phpcs:ignore -- E-Sign escapes its own output ?>
        <?php if (in_array($stage, ['quoted', 'sent', 'accepted'], true)) echo tfqb_deal_message_form_html($id, $rec); // phpcs:ignore -- escaped inside ?>
      </div>
    </div>
    <div class="tfqb-view-actions">
      <a class="button tfqb-btn" href="<?php echo esc_url(tfqb_pdf_url($id)); ?>"<?php echo tfqb_package_enabled() ? ' title="The proposal package: cover, overview, this quote and the feature pages"' : ''; ?>>Download PDF</a>
      <details class="tfqb-more">
        <summary class="button tfqb-btn">More &#9662;</summary>
        <div class="tfqb-more-pop">
          <?php if (tfqb_package_enabled()): ?><a href="<?php echo esc_url(tfqb_pdf_url($id, 'quote')); ?>">Quote only PDF</a><?php endif; ?>
          <a href="<?php echo esc_url($copyUrl); ?>">Copy to new quote</a>
          <a href="<?php echo esc_url($newUrl); ?>">Start a blank quote</a>
          <?php echo $more; // phpcs:ignore -- E-Sign escapes its own output ?>
          <?php if (tfqb_user_can_delete_quote($id)): ?>
          <hr>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Permanently delete this quote? This cannot be undone.');">
            <input type="hidden" name="action" value="tfqb_delete">
            <input type="hidden" name="ids[]" value="<?php echo (int)$id; ?>">
            <input type="hidden" name="tfqb_return" value="<?php echo esc_url($listUrl !== '' ? $listUrl : $newUrl); ?>">
            <?php wp_nonce_field('tfqb_delete'); ?>
            <button type="submit" class="tfqb-more-danger">Delete quote</button>
          </form>
          <?php endif; ?>
        </div>
      </details>
    </div>
    <?php if (tfqb_package_enabled()): ?>
    <?php // The whole proposal package as the customer gets it (the same PDF as Download PDF / the email), with the quote sheet a tab away. ?>
    <div class="tfqb-view-tabs" role="tablist">
      <button type="button" class="tfqb-view-tab is-on" data-tfqb-view="pkg">Proposal package <span>(what the customer gets)</span></button>
      <button type="button" class="tfqb-view-tab" data-tfqb-view="sheet">Quote only</button>
    </div>
    <div class="tfqb-view-pkg" data-tfqb-pane="pkg">
      <p class="tfqb-view-pkg-wait">Building the proposal preview&hellip;</p>
      <iframe src="<?php echo esc_url(tfqb_pdf_url($id, '', true)); ?>#view=FitH" title="Proposal package preview"></iframe>
    </div>
    <div class="tfqb-view-sheet" data-tfqb-pane="sheet" hidden>
      <?php echo tfqb_render_quote_html($rec['meta'], $rec['quote'], $rec['status']); // phpcs:ignore -- escaped inside ?>
    </div>
    <style>
      .tfqb-view-tabs { display: flex; gap: 4px; max-width: 900px; margin: 18px auto 0; border-bottom: 1px solid #d5d9de; }
      .tfqb-view-tab { background: #f3f4f6; border: 1px solid #d5d9de; border-bottom: 0; border-radius: 6px 6px 0 0; padding: 7px 14px; font: inherit; font-weight: 600; color: #3b665c; cursor: pointer; margin-bottom: -1px; }
      .tfqb-view-tab span { font-weight: 400; color: #6b7280; font-size: .9em; }
      .tfqb-view-tab.is-on { background: #fff; color: #111; border-bottom: 1px solid #fff; }
      .tfqb-view-pkg { position: relative; max-width: 900px; margin: 0 auto; background: #e5e7eb; border: 1px solid #d5d9de; border-top: 0; }
      .tfqb-view-pkg[hidden], .tfqb-view-sheet[hidden] { display: none; }
      .tfqb-view-pkg iframe { position: relative; display: block; width: 100%; height: 85vh; min-height: 600px; border: 0; background: transparent; }
      .tfqb-view-pkg-wait { position: absolute; top: 40px; left: 0; right: 0; text-align: center; color: #6b7280; margin: 0; }
      .tfqb-view-tabs + .tfqb-view-pkg + .tfqb-view-sheet { margin-top: 0; }
    </style>
    <script>
    (function () {
      var tabs = document.querySelectorAll('.tfqb-view-tab');
      tabs.forEach(function (t) {
        t.addEventListener('click', function () {
          var v = t.getAttribute('data-tfqb-view');
          tabs.forEach(function (o) { o.classList.toggle('is-on', o === t); });
          document.querySelectorAll('[data-tfqb-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-tfqb-pane') !== v; });
        });
      });
    })();
    </script>
    <?php else: ?>
    <div class="tfqb-view-sheet">
      <?php echo tfqb_render_quote_html($rec['meta'], $rec['quote'], $rec['status']); // phpcs:ignore -- escaped inside ?>
    </div>
    <?php endif; ?>
    <?php
    return (string)ob_get_clean();
}

/** Download link: the customer PDF (proposal package), or $kind 'quote' for the quote sheet alone. $inline = show in the browser (preview). */
function tfqb_pdf_url(int $postId, string $kind = '', bool $inline = false): string {
    return wp_nonce_url(admin_url('admin-post.php?action=tfqb_pdf&id=' . $postId . ($kind === 'quote' ? '&kind=quote' : '') . ($inline ? '&inline=1' : '')), 'tfqb_pdf_' . $postId);
}

function tfqb_enqueue_assets(bool $front = false): void {
    wp_enqueue_style('tfqb-sheet', TFQB_URL . 'assets/quote-sheet.css', [], TFQB_VERSION);
    wp_enqueue_style('tfqb-builder', TFQB_URL . 'assets/admin.css', ['tfqb-sheet'], TFQB_VERSION);
    if ($front) {
        wp_enqueue_style('tfqb-front', TFQB_URL . 'assets/front.css', ['tfqb-builder'], TFQB_VERSION);
    }
    // One look for the deal screens (proposal colours/fonts, forms in the page). Last, so it wins.
    // Never styles the quote sheet or the proposal package.
    wp_enqueue_style('tf-ui', TFQB_URL . 'assets/tf-ui.css', [$front ? 'tfqb-front' : 'tfqb-builder'], TFQB_VERSION . '.' . (int)@filemtime(TFQB_DIR . 'assets/tf-ui.css'));
    wp_enqueue_script('tfqb-admin', TFQB_URL . 'assets/admin.js', [], TFQB_VERSION, true);
    wp_localize_script('tfqb-admin', 'TFQB', [
        'ajaxUrl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('tfqb_ajax'),
    ]);
}

/* ------------------------------------------------------------------ */
/* Handlers shared by admin and shortcode                              */
/* ------------------------------------------------------------------ */

add_action('admin_post_tfqb_save', static function (): void {
    if (!current_user_can(tfqb_cap())) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_save');
    $return = wp_validate_redirect(esc_url_raw(wp_unslash($_POST['tfqb_return'] ?? '')), tfqb_admin_url('tfqb-new'));
    $return = remove_query_arg(array_merge(tfqb_front_args(), ['id']), $return);
    $in = tfqb_normalize_inputs($_POST);
    $res = tfqb_save_quote($in);
    if (!$res['ok']) {
        // Keep their work: stash inputs briefly and return to the form.
        set_transient('tfqb_draft_' . get_current_user_id(), $in, 10 * MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg(['tfqb_draft' => 1, 'tfqb_err' => rawurlencode($res['error'])], $return));
        exit;
    }
    $args = ['tfqb_quote' => $res['post_id'], 'tfqb_msg' => 'saved', 'superseded' => $res['superseded']];
    // "Send to Hold List" (ticked by default): email the quote file to <Hold List ID>@hlivy.com.
    if (!empty($_POST['send_hl']) && $in['customer_id'] !== '') {
        $sent = tfqb_send_to_hold_list((int)$res['post_id']);
        if ($sent === true) {
            $args['tfqb_msg'] = 'saved_hl';
        } else {
            $args['tfqb_err'] = rawurlencode($sent);
        }
    }
    if (str_contains($return, 'page=tfqb-new')) {
        $return = tfqb_admin_url('tfqb-view', ['id' => $res['post_id']]);
        unset($args['tfqb_quote']);
    }
    wp_safe_redirect(add_query_arg($args, $return));
    exit;
});

/* ------------------------------------------------------------------ */
/* Send to Hold List: email the quote file to <Hold List ID>@hlivy.com */
/* ------------------------------------------------------------------ */

/**
 * The quote as one self-contained HTML file (styles inlined, logo embedded) that
 * opens in any browser and prints to PDF.
 */
function tfqb_quote_file_html(array $meta, array $quote, string $status): string {
    $css = (string)@file_get_contents(TFQB_DIR . 'assets/quote-sheet.css');
    $css = str_replace('url("fonts/', 'url("' . TFQB_URL . 'assets/fonts/', $css);
    $html = tfqb_render_quote_html($meta, $quote, $status);

    // Embed the logo so the file still shows it away from the site.
    $logoUrl = tfqb_sheet_logo_url();
    $logoPath = '';
    $uploads = wp_upload_dir(null, false);
    if (!empty($uploads['baseurl']) && str_starts_with($logoUrl, $uploads['baseurl'])) {
        $logoPath = $uploads['basedir'] . substr($logoUrl, strlen($uploads['baseurl']));
    } elseif (str_starts_with($logoUrl, TFQB_URL)) {
        $logoPath = TFQB_DIR . substr($logoUrl, strlen(TFQB_URL));
    }
    if ($logoPath !== '' && is_readable($logoPath)) {
        $type = wp_check_filetype($logoPath)['type'] ?: 'image/png';
        $data = 'data:' . $type . ';base64,' . base64_encode((string)file_get_contents($logoPath));
        $html = str_replace(esc_url($logoUrl), $data, $html);
    }

    $title = trim((string)($meta['business_name'] ?? 'Customer') . ' - Trash Flow Quote ' . (string)($meta['quote_no'] ?? ''));
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . esc_html($title) . '</title><style>' . $css
        . ' html,body{margin:0;background:#e5e7eb}.tq-wrap{max-width:816px;margin:20px auto}'
        . ' @page{size:letter;margin:.45in 0 .4in}@page :first{margin-top:0}'
        . ' @media print{html,body{background:#fff}.tq-wrap{max-width:none;margin:0}.tq-wrap .tfqb-sheet.tq .tq-page{padding:.4in .55in 0}}'
        . '</style></head><body><div class="tq-wrap">' . $html . '</div></body></html>';
}

/**
 * Email a saved quote to <Hold List ID>@hlivy.com as "Quote YYYY-MM-DD.html".
 * @return true|string true, or an error message
 */
function tfqb_send_to_hold_list(int $postId) {
    $rec = tfqb_get_quote($postId);
    if (!$rec) {
        return 'Quote saved, but it could not be sent to Hold List (quote not found).';
    }
    $hlId = preg_replace('/\D/', '', (string)($rec['inputs']['customer_id'] ?? ''));
    if ($hlId === '') {
        return 'Quote saved, but it has no Hold List ID to send to.';
    }
    $to = $hlId . '@hlivy.com';
    $name = 'Quote ' . date('Y-m-d', (int)($rec['meta']['created_ts'] ?? 0) ?: current_time('timestamp'));
    $dir = trailingslashit(wp_upload_dir()['basedir']) . 'tfqb-send/' . wp_generate_password(12, false);
    if (!wp_mkdir_p($dir)) {
        return 'Quote saved, but the file for Hold List could not be created.';
    }
    $file = $dir . '/' . $name . '.html';
    file_put_contents($file, tfqb_quote_file_html($rec['meta'], $rec['quote'], $rec['status']));
    // Short body: WordPress's mailer refuses to send a completely empty message.
    $body = 'Trash Flow quote ' . (string)($rec['meta']['quote_no'] ?? '') . ' for ' . (string)($rec['meta']['business_name'] ?? '') . ' is attached.';
    // Capture the mailer's own error so the message says why it failed.
    $why = '';
    $catch = static function ($err) use (&$why): void {
        if (is_wp_error($err)) {
            $why = $err->get_error_message();
        }
    };
    add_action('wp_mail_failed', $catch);
    $ok = wp_mail($to, $name, $body, ['Content-Type: text/plain; charset=UTF-8'], [$file]);
    remove_action('wp_mail_failed', $catch);
    @unlink($file);
    @rmdir($dir);
    return $ok ? true : 'Quote saved, but the email to ' . $to . ' failed to send' . ($why !== '' ? ': ' . $why : '.');
}

add_action('admin_post_tfqb_pdf', static function (): void {
    $id = (int)($_GET['id'] ?? 0);
    if (!current_user_can(tfqb_cap())) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_pdf_' . $id);
    $rec = tfqb_user_can_view_quote($id) ? tfqb_get_quote($id) : null;
    if (!$rec) {
        wp_die('Quote not found', 404);
    }
    // A real PDF file, straight to the browser's Downloads folder (see quote-pdf.php).
    $inline = !empty($_GET['inline']); // on-screen preview on the quote page
    try {
        if (($_GET['kind'] ?? '') === 'quote') {
            tfqb_pdf_send_download(tfqb_quote_pdf($rec), tfqb_quote_pdf_filename($rec), $inline);
        }
        [$bytes, $name] = tfqb_customer_pdf($rec);
        tfqb_pdf_send_download($bytes, $name, $inline);
    } catch (\Throwable $e) {
        // Couldn't build the file: fall back to the print page so nobody is stuck.
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        echo tfqb_print_page_html($rec['meta'], $rec['quote'], $rec['status'], 'The PDF file could not be created (' . $e->getMessage() . '). Use Save as PDF below instead.'); // phpcs:ignore -- escaped inside
        exit;
    }
});

/**
 * Permanently delete one or more quotes (row Delete link, bulk "Delete selected",
 * or the Delete button on a quote). Each quote is checked: admins any, Sales users only their own.
 */
add_action('admin_post_tfqb_delete', static function (): void {
    if (!current_user_can(tfqb_cap())) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_delete');
    $ids = isset($_POST['delete_one']) ? [(int)$_POST['delete_one']] : array_map('intval', (array)($_POST['ids'] ?? []));
    $ids = array_values(array_unique(array_filter($ids)));
    $deleted = 0;
    $skipped = 0;
    foreach ($ids as $id) {
        if (tfqb_user_can_delete_quote($id) && tfqb_get_quote($id)) {
            if (wp_delete_post($id, true)) {
                $deleted++;
            }
        } else {
            $skipped++;
        }
    }
    $return = wp_validate_redirect(esc_url_raw(wp_unslash($_POST['tfqb_return'] ?? '')), tfqb_admin_url('tfqb-quotes'));
    $return = remove_query_arg(['tfqb_quote', 'tfqb_msg', 'tfqb_count', 'tfqb_err', 'superseded'], $return);
    $args = ['tfqb_msg' => $deleted ? 'deleted' : null, 'tfqb_count' => $deleted ?: null];
    if (!$deleted) {
        $args['tfqb_err'] = rawurlencode($ids ? 'Nothing was deleted.' : 'Select at least one quote to delete.');
    } elseif ($skipped) {
        $args['tfqb_err'] = rawurlencode($skipped . ' quote' . ($skipped === 1 ? ' was' : 's were') . ' skipped (not yours or already gone).');
    }
    wp_safe_redirect(add_query_arg(array_filter($args), $return));
    exit;
});

add_action('wp_ajax_tfqb_preview', static function (): void {
    check_ajax_referer('tfqb_ajax');
    if (!current_user_can(tfqb_cap())) {
        wp_send_json_error(['message' => 'Not allowed'], 403);
    }
    $built = tfqb_build(tfqb_normalize_inputs($_POST));
    $q = $built['quote'];
    wp_send_json_success([
        'html' => tfqb_render_quote_html($built['meta'], $built['quote'], 'preview'),
        // For the note under ZIP: which rate the ZIP found.
        'tax'  => ['zip' => (string)($q['tax_zip'] ?? ''), 'found' => !empty($q['tax_found']), 'pct' => tfqb_tax_pct((int)($q['tax_rate'] ?? 0))],
    ]);
});

/* ------------------------------------------------------------------ */
/* Load from Hold List: customer, contacts and Trash Flow license      */
/* ------------------------------------------------------------------ */

/** Customer_licenses.program_id for Trash Flow -- other programs on the same customer are ignored. */
if (!defined('TFQB_HL_PROGRAM_ID')) {
    define('TFQB_HL_PROGRAM_ID', 1);
}
/** Hold List contacts table (contact_id, customer_id, name, title, status, deleted, isPrimaryUser, isOwner). */
if (!defined('TFQB_HL_CONTACTS_TABLE')) {
    define('TFQB_HL_CONTACTS_TABLE', 'Contacts');
}

/**
 * Connect to holdlist2 with the 'holdlist' entry of IVYWEB_DB_CREDENTIALS in wp-config.php.
 * @return mysqli|string connection, or an error message
 */
function tfqb_hl_connect() {
    $creds = (defined('IVYWEB_DB_CREDENTIALS') && is_array(IVYWEB_DB_CREDENTIALS)) ? (IVYWEB_DB_CREDENTIALS['holdlist'] ?? []) : [];
    $host = (string)($creds['host'] ?? '');
    $name = (string)($creds['db'] ?? '');
    $user = (string)($creds['user'] ?? '');
    $pass = (string)($creds['pass'] ?? '');
    if ($host === '' || $name === '' || $user === '') {
        return 'Hold List login not set in wp-config.php. Enter manually.';
    }
    $port = null;
    if (preg_match('/^(.+):(\d+)$/', $host, $m)) {
        [$host, $port] = [$m[1], (int)$m[2]];
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $db = mysqli_init();
    if (!$db) {
        return 'Can\'t reach Hold List. Enter manually.';
    }
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 5);
    if (!@$db->real_connect($host, $user, $pass, $name, $port)) {
        return 'Can\'t reach Hold List. Enter manually.';
    }
    $db->set_charset('utf8mb4');
    return $db;
}

/** Run a query and return all rows, or null if the query failed. Only call with integer values in $sql. */
function tfqb_hl_rows(mysqli $db, string $sql): ?array {
    $res = $db->query($sql);
    if (!$res) {
        return null;
    }
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    $res->free();
    return $rows;
}

/**
 * Everything the builder needs for one Hold List customer.
 * @return array{ok:bool,error?:string,customer?:array,contacts?:array,license?:?array,license_error?:string}
 */
function tfqb_hl_fetch(int $hlId): array {
    if ($hlId <= 0) {
        return ['ok' => false, 'error' => 'Enter a Hold List ID first.'];
    }
    $db = tfqb_hl_connect();
    if (is_string($db)) {
        return ['ok' => false, 'error' => $db];
    }
    $id = (int)$hlId;
    $customers = tfqb_hl_rows($db, 'SELECT customer_id, name, bill_addr_street, bill_addr_street2, bill_addr_city, bill_addr_state, bill_addr_zip, isEFT, scdate
        FROM Customers WHERE customer_id = ' . $id . ' LIMIT 1');
    $contacts = tfqb_hl_rows($db, 'SELECT contact_id, name, title FROM `' . TFQB_HL_CONTACTS_TABLE . '`
        WHERE customer_id = ' . $id . " AND (deleted = 0 OR deleted IS NULL)
          AND (status IS NULL OR status <> 'Left Company') AND TRIM(COALESCE(name, '')) <> ''
        ORDER BY isPrimaryUser DESC, isOwner DESC, name");
    $licenses = tfqb_hl_rows($db, 'SELECT * FROM Customer_licenses
        WHERE hl_id = ' . $id . ' AND program_id = ' . (int)TFQB_HL_PROGRAM_ID . '
        ORDER BY (CASE WHEN deleted = 0 OR deleted IS NULL THEN 0 ELSE 1 END), lic_id DESC
        LIMIT 1');
    $db->close();

    if ($customers === null) {
        return ['ok' => false, 'error' => 'Hold List lookup failed. Enter manually.'];
    }
    if (!$customers) {
        return ['ok' => false, 'error' => 'No customer with ID ' . $id . '. Enter manually.'];
    }
    $out = ['ok' => true, 'customer' => $customers[0], 'contacts' => $contacts ?? [], 'license' => null];
    if ($licenses === null) {
        $out['license_error'] = 'license lookup failed';
    } elseif (!$licenses) {
        $out['license_error'] = 'no license found';
    } else {
        $out['license'] = $licenses[0];
    }
    return $out;
}

/**
 * Sales tax rate for a 5-digit ZIP, in hundredths of a percent (625 = 6.25%):
 * state + county + city from TaxAreas, or -- if the ZIP isn't there -- the newest
 * rates in Tax_area_changes. Null when it can't be found. Cached for 12 hours.
 *
 * Rates show up at two scales: 6.25% as 625, and 4.85% as 48500 (100x larger).
 * Totals above 3000 are the larger scale and are divided by 100.
 */
function tfqb_tax_rate_for_zip(string $zip): ?int {
    if (!preg_match('/^\d{5}$/', $zip)) {
        return null;
    }
    $cacheKey = 'tfqb_tax2_' . $zip; // tax2: ignores rates cached before the scale fix
    $cached = function_exists('get_transient') ? get_transient($cacheKey) : false;
    if ($cached !== false) {
        return (int)$cached >= 0 ? (int)$cached : null;
    }
    $db = tfqb_hl_connect();
    if (is_string($db)) {
        return null; // can't reach Hold List: don't cache, try again next time
    }
    $z = $db->real_escape_string($zip);
    $rate = null;
    $rows = tfqb_hl_rows($db, "SELECT state_sales_tax, county_sales_tax, city_sales_tax FROM TaxAreas WHERE postal_code = '{$z}' LIMIT 1");
    if ($rows) {
        $r = $rows[0];
        $rate = (int)$r['state_sales_tax'] + (int)$r['county_sales_tax'] + (int)$r['city_sales_tax'];
    } else {
        $rows = tfqb_hl_rows($db, "SELECT new_state, new_county, new_city FROM Tax_area_changes WHERE postal_code = '{$z}' ORDER BY change_time DESC LIMIT 1");
        if ($rows) {
            $r = $rows[0];
            $rate = (int)$r['new_state'] + (int)$r['new_county'] + (int)$r['new_city'];
        }
    }
    $db->close();
    // Some rows are stored at the larger scale (7.15% as 71500). No real rate is over
    // 30%, so anything above 3000 is that scale -> bring it back to hundredths.
    if ($rate !== null && $rate > 3000) {
        $rate = (int)round($rate / 100);
    }
    if (function_exists('set_transient')) {
        // Found: keep 12 hours. Not found: only 1 hour, so a newly added ZIP shows up soon.
        set_transient($cacheKey, $rate ?? -1, ($rate === null ? 1 : 12) * HOUR_IN_SECONDS);
    }
    return $rate;
}

/** Billing ZIP from the address box: the last 5-digit number (ZIP+4 allowed). */
function tfqb_zip_from_address(string $address): string {
    return preg_match_all('/\b(\d{5})(?:-\d{4})?\b/', $address, $m) ? (string)end($m[1]) : '';
}

add_action('wp_ajax_tfqb_hl_load', static function (): void {
    check_ajax_referer('tfqb_ajax');
    if (!current_user_can(tfqb_cap())) {
        wp_send_json_error(['message' => 'Not allowed'], 403);
    }
    $hlId = (int)preg_replace('/\D/', '', (string)($_POST['hl_id'] ?? ''));
    $res = tfqb_hl_fetch($hlId);
    if (!$res['ok']) {
        wp_send_json_error(['message' => $res['error']]);
    }
    $c = $res['customer'];
    $t = static fn($v): string => trim((string)$v);
    $data = [
        'business_name' => $t($c['name']),
        'addr_street'   => trim($t($c['bill_addr_street']) . ' ' . $t($c['bill_addr_street2'])),
        'addr_city'     => $t($c['bill_addr_city']),
        'addr_state'    => $t($c['bill_addr_state']),
        'addr_zip'      => $t($c['bill_addr_zip']),
        'contacts'      => array_map(static fn($r) => [
            'name'  => $t($r['name']),
            'title' => $t($r['title'] ?? ''),
        ], $res['contacts']),
        'modules'       => null,
    ];

    // On a service contract: isEFT = 1 or an scdate other than the 1980-12-31 placeholder.
    $sc = substr($t($c['scdate'] ?? ''), 0, 10);
    $data['on_contract'] = ((int)($c['isEFT'] ?? 0) === 1 || ($sc !== '' && $sc !== '1980-12-31' && $sc !== '0000-00-00')) ? 1 : 0;

    // alic_* = what's being quoted; lic_* = what they already own.
    // Only alic_* -> new quote. Both -> add-on quote (alic_* added on top). Only lic_* -> nothing to quote.
    $lic = $res['license'];
    $licNote = $res['license_error'] ?? '';
    $data['owned'] = null;
    if ($lic) {
        $modules = [];
        $owned = [];
        $anyNew = false;
        $anyOwned = false;
        foreach (tfqb_catalog() as $item) {
            $col = $item['column'];
            $q = max(0, min(999, (int)($lic[$col] ?? 0)));
            $o = max(0, min(999, (int)($lic['lic_' . substr($col, 5)] ?? 0)));
            $modules[$col] = $q;
            $owned[$col] = $o;
            $anyNew = $anyNew || $q > 0;
            $anyOwned = $anyOwned || $o > 0;
        }
        $data['lic_id'] = (int)($lic['lic_id'] ?? 0);
        $data['is_saas'] = tfqb_is_saas($lic) ? 1 : 0;
        $data['owned'] = $anyOwned ? $owned : null;
        $data['owned_stations'] = $anyOwned ? max(0, (int)($lic['lic_stations'] ?? 0)) : 0;
        if ($anyNew || $anyOwned) {
            $data['modules'] = $modules;
            // Add-on: alic_stations = stations being added (can be 0). New quote: total stations.
            $data['stations'] = $anyOwned ? max(0, (int)($lic['alic_stations'] ?? 0)) : tfqb_station_count($lic);
        }
        if (!$anyNew) {
            $licNote = $anyOwned ? 'No Additions' : 'license #' . $data['lic_id'] . ' has no modules';
        }
    }
    $data['license_note'] = $licNote;
    wp_send_json_success($data);
});

/* ------------------------------------------------------------------ */
/* Per-rep "Quote text & terms" defaults                                */
/* ------------------------------------------------------------------ */

/** Both quote types' starting text for the current user, for the form's data-full / data-saas. */
function tfqb_rep_text_payload(): array {
    return ['full' => tfqb_sheet_text(false), 'saas' => tfqb_sheet_text(true)];
}

add_action('wp_ajax_tfqb_save_my_text', static function (): void {
    check_ajax_referer('tfqb_ajax');
    if (!current_user_can(tfqb_cap())) {
        wp_send_json_error(['message' => 'Not allowed'], 403);
    }
    $isSaas = !empty($_POST['is_saas']);
    $raw = is_array($_POST['sheet'] ?? null) ? $_POST['sheet'] : [];
    $save = [];
    foreach (tfqb_rep_text_keys() as $k) {
        $save[$k] = tfqb_clean_rep_text($k, $raw[$k] ?? '');
    }
    update_user_meta(get_current_user_id(), tfqb_rep_text_meta_key($isSaas), $save);
    wp_send_json_success(tfqb_rep_text_payload() + ['message' => 'Saved as your ' . ($isSaas ? 'SaaS' : 'Full Price') . ' defaults.']);
});

add_action('wp_ajax_tfqb_reset_my_text', static function (): void {
    check_ajax_referer('tfqb_ajax');
    if (!current_user_can(tfqb_cap())) {
        wp_send_json_error(['message' => 'Not allowed'], 403);
    }
    delete_user_meta(get_current_user_id(), tfqb_rep_text_meta_key(false));
    delete_user_meta(get_current_user_id(), tfqb_rep_text_meta_key(true));
    wp_send_json_success(tfqb_rep_text_payload() + ['message' => 'Back to the company defaults.']);
});

function tfqb_admin_url(string $page, array $args = []): string {
    return add_query_arg(array_merge(['page' => $page], $args), admin_url('admin.php'));
}

/** Success/error notice from the query string. */
function tfqb_notice_html(bool $front = false): string {
    $out = '';
    $cls = static fn(string $t) => $front ? 'tfqb-notice tfqb-notice-' . $t : 'notice notice-' . $t . ' is-dismissible';
    $map = [
        'saved'    => ['success', 'Quote generated.'],
        'saved_hl' => ['success', 'Quote generated and sent to Hold List.'],
        'deleted'  => ['success', 'Quote deleted.'],
        'settings' => ['success', 'Settings saved.'],
        'rep_reset' => ['success', 'Rep wording reset to the company defaults.'],
        'emailed'  => ['success', 'Quote emailed.'],
    ];
    $key = sanitize_key($_GET['tfqb_msg'] ?? '');
    if (isset($map[$key])) {
        [$type, $msg] = $map[$key];
        $sup = (int)($_GET['superseded'] ?? 0);
        $count = (int)($_GET['tfqb_count'] ?? 0);
        if ($key === 'emailed' && !empty($_GET['tfqb_to'])) {
            $msg = 'Quote emailed to ' . sanitize_text_field(wp_unslash($_GET['tfqb_to'])) . '.';
        }
        if ($key === 'deleted' && $count > 1) {
            $msg = $count . ' quotes deleted.';
        }
        if (($key === 'saved' || $key === 'saved_hl') && $sup > 0) {
            $msg .= ' ' . $sup . ' earlier quote' . ($sup === 1 ? ' for this Hold List ID was' : 's for this Hold List ID were') . ' marked superseded.';
        }
        $out .= sprintf('<div class="%s"><p>%s</p></div>', esc_attr($cls($type)), esc_html($msg));
    }
    $err = isset($_GET['tfqb_err']) ? sanitize_text_field(wp_unslash($_GET['tfqb_err'])) : '';
    if ($err !== '') {
        $out .= sprintf('<div class="%s"><p>%s</p></div>', esc_attr($front ? 'tfqb-notice tfqb-notice-error' : 'notice notice-error'), esc_html($err));
    }
    return $out;
}