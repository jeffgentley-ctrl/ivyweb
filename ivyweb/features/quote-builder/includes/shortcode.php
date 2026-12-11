<?php
/**
 * Shortcode: [tf_quote_builder]
 * Build a quote on any page. Logged-in Sales users and admins only (same
 * permission as the admin screens). Tabs: "New quote" and "My quotes".
 * After "Generate quote" the page shows the finished quote with a PDF download.
 */
if (!defined('ABSPATH')) {
    exit;
}

add_shortcode('tf_quote_builder', 'tfqb_shortcode');

/** Query args the front page uses; stripped to get the page's base URL. */
function tfqb_front_args(): array {
    return ['tfqb_quote', 'tfqb_draft', 'tfqb_err', 'tfqb_msg', 'superseded', 'from', 'tfqb_tab', 'tfqb_s', 'tfqb_rep', 'tfqb_pg', 'tfqb_stage', 'ive_agmsg', 'ive_accepted', 'ive_notified', 'ive_err'];
}

function tfqb_shortcode(): string {
    if (!is_user_logged_in()) {
        return '<div class="tfqb-front"><p>Please <a href="' . esc_url(wp_login_url(get_permalink())) . '">log in</a> to build quotes.</p></div>';
    }
    if (!current_user_can(tfqb_cap())) {
        return '<div class="tfqb-front"><p>Your account doesn\'t have access to the quote builder.</p></div>';
    }

    tfqb_enqueue_assets(true);
    $pageUrl = remove_query_arg(tfqb_front_args(), get_permalink() ?: home_url(add_query_arg([])));
    if (get_option('tfqb_front_url') !== $pageUrl) {
        update_option('tfqb_front_url', $pageUrl, false); // deal links in emails and E-Sign open quotes here
    }
    $tab = sanitize_key($_GET['tfqb_tab'] ?? '');
    $quoteId = (int)($_GET['tfqb_quote'] ?? 0);
    $active = ($tab === 'quotes' || $quoteId > 0) ? 'quotes' : 'new';

    $out = '<div class="tfqb-front">' . tfqb_front_nav($pageUrl, $active) . tfqb_notice_html(true);
    if ($quoteId > 0) {
        $out .= tfqb_quote_view_html($quoteId, $pageUrl, add_query_arg('tfqb_tab', 'quotes', $pageUrl));
    } elseif ($tab === 'quotes') {
        $out .= tfqb_my_quotes_html($pageUrl);
    } else {
        if ((int)($_GET['from'] ?? 0) > 0) {
            $out .= '<div class="tfqb-notice tfqb-notice-info"><p>Started from an earlier quote. Generating creates a new quote; the original stays in history.</p></div>';
        }
        $out .= tfqb_builder_html(tfqb_builder_initial_inputs(), $pageUrl);
    }
    return $out . '</div>';
}

function tfqb_front_nav(string $pageUrl, string $active): string {
    $tabs = [
        'new'    => ['New quote', $pageUrl],
        'quotes' => [tfqb_deal_sees_all() ? 'All quotes' : 'My quotes', add_query_arg('tfqb_tab', 'quotes', $pageUrl)],
    ];
    $out = '<nav class="tfqb-tabs">';
    foreach ($tabs as $key => [$label, $url]) {
        $out .= sprintf('<a href="%s" class="%s">%s</a>', esc_url($url), $key === $active ? 'is-active' : '', esc_html($label));
    }
    return $out . '</nav>';
}

/**
 * Past quotes. Sales users see only the quotes they created; admins see
 * everyone's, with a salesperson filter.
 */
function tfqb_my_quotes_html(string $pageUrl): string {
    $isAdmin = tfqb_deal_sees_all();
    $stage = sanitize_key($_GET['tfqb_stage'] ?? '');
    if (!array_key_exists($stage, tfqb_deal_filters())) {
        $stage = '';
    }
    $search = isset($_GET['tfqb_s']) ? sanitize_text_field(wp_unslash($_GET['tfqb_s'])) : '';
    $rep = $isAdmin ? (int)($_GET['tfqb_rep'] ?? 0) : get_current_user_id();
    $paged = max(1, (int)($_GET['tfqb_pg'] ?? 1));
    $listUrl = add_query_arg('tfqb_tab', 'quotes', $pageUrl);

    $args = [];
    if ($rep > 0) {
        $args['author'] = $rep;
    }
    if ($search !== '') {
        if (ctype_digit($search)) {
            $args['meta_query'] = [['key' => '_tfqb_hl_id', 'value' => $search]];
        } else {
            $args['s'] = $search;
        }
    }
    $list = tfqb_deal_list($args, $stage, $paged, 25);
    // Shaped like the WP_Query the table below was written for.
    $q = (object)['posts' => array_values(array_filter(array_map('get_post', $list['ids']))), 'max_num_pages' => $list['pages']];
    $q->have = (bool)$q->posts;

    // Salespeople who have quotes (admin filter).
    $reps = [];
    if ($isAdmin) {
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", TFQB_CPT));
        foreach ($ids as $uid) {
            if ($u = get_userdata((int)$uid)) {
                $reps[(int)$uid] = $u->display_name;
            }
        }
        asort($reps);
    }

    ob_start();
    ?>
    <form method="get" action="<?php echo esc_url($pageUrl); ?>" class="tfqb-list-filters">
      <?php // Keep the page's own query args (e.g. ?page_id=) when the permalink isn't pretty.
      wp_parse_str((string)wp_parse_url($pageUrl, PHP_URL_QUERY), $keep);
      foreach ($keep as $k => $v): ?>
      <input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr((string)$v); ?>">
      <?php endforeach; ?>
      <input type="hidden" name="tfqb_tab" value="quotes">
      <?php if ($stage !== ''): ?><input type="hidden" name="tfqb_stage" value="<?php echo esc_attr($stage); ?>"><?php endif; ?>
      <input type="search" name="tfqb_s" value="<?php echo esc_attr($search); ?>" placeholder="Business name or Hold List ID">
      <?php if ($isAdmin): ?>
      <select name="tfqb_rep">
        <option value="0">All salespeople</option>
        <?php foreach ($reps as $uid => $name): ?>
        <option value="<?php echo (int)$uid; ?>" <?php selected($rep, $uid); ?>><?php echo esc_html($name); ?></option>
        <?php endforeach; ?>
      </select>
      <?php endif; ?>
      <button class="tfqb-btn">Search</button>
      <?php if ($search !== '' || $rep > 0 && $isAdmin): ?><a href="<?php echo esc_url($listUrl); ?>">Clear</a><?php endif; ?>
    </form>

    <?php
    echo tfqb_deal_filter_chips_html($stage, $list['counts'], static fn(string $k): string => add_query_arg(array_filter([
        'tfqb_tab'   => 'quotes',
        'tfqb_stage' => $k !== '' ? $k : false,
        'tfqb_s'     => $search !== '' ? $search : false,
        'tfqb_rep'   => $isAdmin && $rep ? $rep : false,
    ]), $pageUrl)); // phpcs:ignore -- escaped inside
    // Return here after deleting (keeps the current search / filter / page).
    $returnUrl = add_query_arg(array_filter([
        'tfqb_tab'   => 'quotes',
        'tfqb_stage' => $stage !== '' ? $stage : false,
        'tfqb_s'     => $search !== '' ? $search : false,
        'tfqb_rep'   => $isAdmin && $rep ? $rep : false,
        'tfqb_pg'    => $paged > 1 ? $paged : false,
    ]), $pageUrl);
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="tfqb-bulk" class="tfqb-bulk">
    <input type="hidden" name="action" value="tfqb_delete">
    <input type="hidden" name="tfqb_return" value="<?php echo esc_url($returnUrl); ?>">
    <?php wp_nonce_field('tfqb_delete'); ?>
    <?php if ($q->have): ?>
    <div class="tfqb-bulk-bar">
      <button type="submit" class="tfqb-btn tfqb-btn-danger" id="tfqb-bulk-delete" disabled>Delete selected</button>
      <button type="button" class="tfqb-link" id="tfqb-select-old">Select expired &amp; superseded on this page</button>
      <span class="tfqb-help" id="tfqb-bulk-count"></span>
    </div>
    <?php endif; ?>
    <div class="tfqb-list-wrap">
    <table class="tfqb-list">
      <thead><tr>
        <th class="tfqb-check"><input type="checkbox" id="tfqb-check-all" aria-label="Select all quotes on this page"></th>
        <th>Quote</th><th>Customer</th><th>Type</th><th class="num">One-time</th><th class="num">Monthly</th><th>Stage</th><th>Created</th><th></th>
      </tr></thead>
      <tbody>
      <?php if (!$q->have): ?>
        <tr><td colspan="9" class="tfqb-empty"><?php echo $search !== '' ? 'No quotes match that search.' : 'No quotes yet.'; ?></td></tr>
      <?php endif; ?>
      <?php foreach ($q->posts as $p):
          $rec = tfqb_get_quote($p->ID);
          if (!$rec) {
              continue;
          }
          $quote = $rec['quote'];
          $meta = $rec['meta'];
          $isSaas = !empty($quote['is_saas']);
          $monthly = $isSaas ? (int)($quote['monthly_total_cents'] ?? 0) : (int)($quote['monthly_with_service_cents'] ?? ($quote['monthly_total_cents'] ?? 0));
          $status = $rec['status'];
          $dealStage = $list['stages'][(int)$p->ID] ?? tfqb_deal_stage((int)$p->ID, $rec);
          $author = get_userdata((int)$p->post_author);
          $viewUrl = add_query_arg('tfqb_quote', $p->ID, $pageUrl);
          ?>
        <tr>
          <td class="tfqb-check"><input type="checkbox" name="ids[]" value="<?php echo (int)$p->ID; ?>" data-status="<?php echo esc_attr($status); ?>" aria-label="Select quote <?php echo esc_attr((string)($meta['quote_no'] ?? '')); ?>"></td>
          <td><a href="<?php echo esc_url($viewUrl); ?>"><?php echo esc_html((string)($meta['quote_no'] ?? '')); ?></a></td>
          <td><strong><?php echo esc_html((string)($meta['business_name'] ?? $p->post_title)); ?></strong>
            <?php $hl = (string)get_post_meta($p->ID, '_tfqb_hl_id', true); if ($hl !== ''): ?><br><span class="tfqb-help">Hold List <?php echo esc_html($hl); ?></span><?php endif; ?></td>
          <td><?php echo $isSaas ? 'SaaS' : 'Full Price'; ?></td>
          <td class="num"><?php echo $isSaas ? '&mdash;' : esc_html(tfqb_money((int)($quote['once_cents'] ?? 0))); ?></td>
          <td class="num"><?php echo esc_html(tfqb_money($monthly)); ?></td>
          <td><span class="tfqb-status tfqb-status-<?php echo esc_attr($dealStage); ?>"><?php echo esc_html(tfqb_deal_stage_label($dealStage)); ?></span></td>
          <td><?php echo esc_html(get_the_date('M j, Y', $p)); ?><?php if ($isAdmin && $author): ?><br><span class="tfqb-help"><?php echo esc_html($author->display_name); ?></span><?php endif; ?></td>
          <td class="tfqb-row-actions">
            <a href="<?php echo esc_url($viewUrl); ?>">View</a> &middot;
            <a href="<?php echo esc_url(tfqb_pdf_url($p->ID)); ?>">PDF</a> &middot;
            <a href="<?php echo esc_url(add_query_arg('from', $p->ID, $pageUrl)); ?>">Copy</a> &middot;
            <button type="submit" name="delete_one" value="<?php echo (int)$p->ID; ?>" class="tfqb-link tfqb-link-delete" data-confirm="Permanently delete quote <?php echo esc_attr((string)($meta['quote_no'] ?? '')); ?> for <?php echo esc_attr((string)($meta['business_name'] ?? '')); ?>? This cannot be undone.">Delete</button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    </form>
    <?php if ($q->max_num_pages > 1): ?>
    <div class="tfqb-pages">
      <?php echo paginate_links([ // phpcs:ignore -- core escapes
          'base'    => add_query_arg('tfqb_pg', '%#%', add_query_arg(['tfqb_tab' => 'quotes', 'tfqb_stage' => $stage !== '' ? $stage : false, 'tfqb_s' => $search !== '' ? $search : false, 'tfqb_rep' => $isAdmin && $rep ? $rep : false], $pageUrl)),
          'format'  => '',
          'current' => $paged,
          'total'   => $q->max_num_pages,
      ]); ?>
    </div>
    <?php endif; ?>
    <?php
    return (string)ob_get_clean();
}
