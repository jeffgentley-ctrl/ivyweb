<?php
/**
 * Admin screens: All Quotes, New Quote, View Quote, Settings.
 */
if (!defined('ABSPATH')) {
    exit;
}

// IvyWeb: lives under the Office menu (was its own "TF Quotes" top-level
// menu as a standalone plugin). Priority 12 so the Office menu (registered
// at 11 in core/settings.php) exists first and keeps its own landing page.
// Sales reps without access to the rest of Office still see these pages —
// WordPress shows them the menu row pointing at the first page they can open.
add_action('admin_menu', static function (): void {
    $cap = tfqb_cap();
    add_submenu_page('ivyweb-office', 'TF Quotes', 'TF Quotes', $cap, 'tfqb-quotes', 'tfqb_page_list');
    add_submenu_page('ivyweb-office', 'New Quote', 'New TF Quote', $cap, 'tfqb-new', 'tfqb_page_builder');
    // Admin team's queue: quotes accepted and waiting to be sent through BoldSign.
    if (current_user_can('ivy_esign_agreements')) {
        $ready = function_exists('ivy_esign_agreements_ready_count') ? ivy_esign_agreements_ready_count() : 0;
        $bubble = $ready ? ' <span class="awaiting-mod count-' . $ready . '"><span class="pending-count">' . $ready . '</span></span>' : '';
        add_submenu_page('ivyweb-office', 'Ready to send', 'Ready to send' . $bubble, $cap, 'admin.php?page=tfqb-quotes&tfqb_stage=accepted');
    }
    add_submenu_page('ivyweb-office', 'Quote Settings', 'TF Quote Settings', 'manage_options', 'tfqb-settings', 'tfqb_page_settings');
    add_submenu_page('', 'View Quote', 'View Quote', $cap, 'tfqb-view', 'tfqb_page_view'); // hidden
}, 12);

add_action('admin_enqueue_scripts', static function (): void {
    $page = sanitize_key($_GET['page'] ?? '');
    if (!str_starts_with($page, 'tfqb-')) {
        return;
    }
    tfqb_enqueue_assets(false);
    if ($page === 'tfqb-settings') {
        wp_enqueue_media();
    }
});

/* ---------- All Quotes ---------- */

function tfqb_page_list(): void {
    $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
    $paged = max(1, (int)($_GET['paged'] ?? 1));
    $stage = sanitize_key($_GET['tfqb_stage'] ?? '');
    if (!array_key_exists($stage, tfqb_deal_filters())) {
        $stage = '';
    }
    $args = [];
    if ($search !== '') {
        if (ctype_digit($search)) {
            $args['meta_query'] = [['key' => '_tfqb_hl_id', 'value' => $search]];
        } else {
            $args['s'] = $search;
        }
    }
    if (!tfqb_deal_sees_all()) {
        $args['author'] = get_current_user_id(); // Sales users only see their own quotes
    }
    $list = tfqb_deal_list($args, $stage, $paged, 30);
    $q = (object)['posts' => array_values(array_filter(array_map('get_post', $list['ids']))), 'max_num_pages' => $list['pages']];
    ?>
    <div class="wrap tfqb-wrap">
      <h1 class="wp-heading-inline">TF Quotes</h1>
      <a href="<?php echo esc_url(tfqb_admin_url('tfqb-new')); ?>" class="page-title-action">New Quote</a>
      <hr class="wp-header-end">
      <?php echo tfqb_notice_html(); // phpcs:ignore -- escaped inside ?>
      <form method="get" class="tfqb-search">
        <input type="hidden" name="page" value="tfqb-quotes">
        <input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="Business name or Hold List ID">
        <?php if ($stage !== ''): ?><input type="hidden" name="tfqb_stage" value="<?php echo esc_attr($stage); ?>"><?php endif; ?>
        <button class="button">Search</button>
      </form>
      <?php echo tfqb_deal_filter_chips_html($stage, $list['counts'], static fn(string $k): string => tfqb_admin_url('tfqb-quotes', array_filter(['tfqb_stage' => $k !== '' ? $k : false, 's' => $search !== '' ? $search : false]))); // phpcs:ignore -- escaped inside ?>
      <table class="widefat striped tfqb-list">
        <thead><tr>
          <th>Quote</th><th>Hold List ID</th><th>Type</th><th class="num">Due at purchase</th><th class="num">Monthly</th><th>Stage</th><th>Created</th><th></th>
        </tr></thead>
        <tbody>
        <?php if (!$q->posts): ?>
          <tr><td colspan="8">No quotes yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($q->posts as $p):
            $quote = (array)get_post_meta($p->ID, '_tfqb_quote', true);
            $dealStage = $list['stages'][(int)$p->ID] ?? 'quoted';
            $author = get_userdata((int)$p->post_author);
            $viewUrl = tfqb_admin_url('tfqb-view', ['id' => $p->ID]);
            ?>
          <tr>
            <td><a href="<?php echo esc_url($viewUrl); ?>"><strong><?php echo esc_html($p->post_title); ?></strong></a></td>
            <td><?php echo esc_html((string)get_post_meta($p->ID, '_tfqb_hl_id', true)); ?></td>
            <td><?php echo !empty($quote['is_saas']) ? 'SaaS' : 'Full Price'; ?></td>
            <td class="num"><?php echo esc_html(tfqb_money((int)($quote['once_cents'] ?? 0))); ?></td>
            <td class="num"><?php echo esc_html(tfqb_money((int)($quote['monthly_total_cents'] ?? 0))); ?></td>
            <td><span class="tfqb-status tfqb-status-<?php echo esc_attr($dealStage); ?>"><?php echo esc_html(tfqb_deal_stage_label($dealStage)); ?></span></td>
            <td><?php echo esc_html(get_the_date('M j, Y', $p)); ?><br><span class="description"><?php echo esc_html($author ? $author->display_name : ''); ?></span></td>
            <td class="tfqb-row-actions">
              <a href="<?php echo esc_url($viewUrl); ?>">View</a> |
              <a href="<?php echo esc_url(tfqb_pdf_url($p->ID)); ?>">PDF</a> |
              <a href="<?php echo esc_url(tfqb_admin_url('tfqb-new', ['from' => $p->ID])); ?>">Copy</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php
      if ($q->max_num_pages > 1) {
          echo '<div class="tablenav"><div class="tablenav-pages">';
          echo paginate_links(['base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $paged, 'total' => $q->max_num_pages]); // keeps tfqb_stage and s from the current URL
          echo '</div></div>';
      }
      ?>
    </div>
    <?php
}

/* ---------- New Quote ---------- */

function tfqb_page_builder(): void {
    ?>
    <div class="wrap tfqb-wrap">
      <h1>New Quote</h1>
      <?php echo tfqb_notice_html(); // phpcs:ignore -- escaped inside ?>
      <?php if ((int)($_GET['from'] ?? 0) > 0): ?>
        <div class="notice notice-info"><p>Started from an earlier quote. Generating creates a new quote; the original stays in history.</p></div>
      <?php endif; ?>
      <?php echo tfqb_builder_html(tfqb_builder_initial_inputs(), tfqb_admin_url('tfqb-new')); // phpcs:ignore -- escaped inside ?>
    </div>
    <?php
}

/* ---------- View ---------- */

function tfqb_page_view(): void {
    $id = (int)($_GET['id'] ?? 0);
    $rec = tfqb_user_can_view_quote($id) ? tfqb_get_quote($id) : null;
    if (!$rec) {
        echo '<div class="wrap"><h1>Quote not found</h1></div>';
        return;
    }
    $author = get_userdata((int)$rec['post']->post_author);
    ?>
    <div class="wrap tfqb-wrap">
      <h1 class="wp-heading-inline"><?php echo esc_html($rec['post']->post_title); ?></h1>
      <hr class="wp-header-end">
      <?php echo tfqb_notice_html(); // phpcs:ignore -- escaped inside ?>
      <?php echo tfqb_quote_view_html($id, tfqb_admin_url('tfqb-new'), tfqb_admin_url('tfqb-quotes')); // phpcs:ignore -- escaped inside ?>
      <p class="description">
        Created by <?php echo esc_html($author ? $author->display_name : 'unknown'); ?>.
      </p>
    </div>
    <?php
}

/* ---------- Settings ---------- */

function tfqb_page_settings(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    $logoId = (int)tfqb_get_option('sheet_logo_id', 0);
    $logoUrl = tfqb_sheet_logo_url();
    $logoDefault = (static function (): string {
        $u = wp_upload_dir(null, false);
        return is_file(trailingslashit($u['basedir']) . '2025/11/Black-Logo-with-Address.png')
            ? trailingslashit($u['baseurl']) . '2025/11/Black-Logo-with-Address.png'
            : TFQB_URL . 'assets/pdf-logo.jpg';
    })();
    $txt = static fn(string $k): string => esc_textarea(tfqb_text($k));
    ?>
    <div class="wrap tfqb-wrap">
      <h1>Quote Settings</h1>
      <?php echo tfqb_notice_html(); // phpcs:ignore -- escaped inside ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="tfqb_settings">
        <?php wp_nonce_field('tfqb_settings'); ?>
        <table class="form-table" role="presentation">
          <tr><th scope="row"><label for="tfqb-validity">Default validity (days)</label></th>
            <td><input type="number" id="tfqb-validity" name="validity_days" min="1" max="365" value="<?php echo (int)tfqb_get_option('validity_days', 90); ?>">
            <p class="description">Can be changed per quote.</p></td></tr>
          <tr><th scope="row">Quote logo</th>
            <td>
              <img id="tfqb-logo-preview" src="<?php echo esc_url($logoUrl); ?>" alt="" style="max-width:260px;max-height:80px;display:block;margin-bottom:8px;background:#fff;border:1px solid #dcdcde;padding:4px;">
              <input type="hidden" name="sheet_logo_id" id="tfqb-logo-id" value="<?php echo (int)$logoId; ?>">
              <button type="button" class="button" id="tfqb-logo-pick">Choose logo</button>
              <button type="button" class="button-link" id="tfqb-logo-reset" data-default="<?php echo esc_url($logoDefault); ?>">Use default</button>
              <p class="description">Top-left of every quote. Default: the black Trash Flow logo with address.</p>
            </td></tr>
          <tr><th scope="row"><label for="tfqb-phone">Company phone</label></th>
            <td><input type="text" id="tfqb-phone" name="company_phone" class="regular-text" value="<?php echo esc_attr(tfqb_text('company_phone')); ?>">
            <p class="description">Shown under "Prepared by". Each salesperson's extension is set on their user profile (Users &rarr; Profile &rarr; Phone extension).</p></td></tr>
          <tr><th scope="row"><label for="tfqb-support">Support months included</label></th>
            <td><input type="number" id="tfqb-support" name="support_months" min="0" max="24" value="<?php echo tfqb_support_months(); ?>">
            <p class="description">Full Price only. Service &amp; support (1% of software / month) starts the month after. SaaS quotes get none.</p></td></tr>
          <tr><th scope="row"><label for="tfqb-dt-value">Data transfer value</label></th>
            <td>$ <input type="number" id="tfqb-dt-value" name="data_transfer_value" min="0" max="100000" step="1" value="<?php echo (int)(tfqb_data_transfer_cents() / 100); ?>">
            <p class="description">Listed under &ldquo;Value of included services&rdquo; on new quotes (Full Price and SaaS). 0 = leave it off.</p></td></tr>
          <tr><th scope="row"></th>
            <td><p class="description"><strong>The settings below are company defaults.</strong> Each quote starts with them, and salespeople can change them for one quote under &ldquo;Quote text &amp; terms&rdquo; in the builder.</p></td></tr>
          <tr><th scope="row"><label for="tfqb-inc-tag">Included with your purchase</label></th>
            <td><input type="text" id="tfqb-inc-tag" name="included_tagline" class="large-text" value="<?php echo esc_attr(tfqb_text('included_tagline')); ?>">
            <textarea name="included_items" rows="4" class="large-text code"><?php echo $txt('included_items'); ?></textarea>
            <p class="description">Full Price quotes. First line: green tagline. Box: one item per line, <code>Title | short description</code>.</p>
            <textarea name="included_items_saas" rows="4" class="large-text code"><?php echo $txt('included_items_saas'); ?></textarea>
            <p class="description">SaaS quotes (no free support months).</p></td></tr>
          <tr><th scope="row"><label for="tfqb-pay">Payment processing</label></th>
            <td><textarea id="tfqb-pay" name="payment_rows" rows="3" class="large-text code"><?php echo $txt('payment_rows'); ?></textarea>
            <input type="text" name="payment_note" class="large-text" value="<?php echo esc_attr(tfqb_text('payment_note')); ?>">
            <p class="description">One rate per line, <code>Label | rate</code>; then the small note under it.</p></td></tr>
          <tr><th scope="row"><label for="tfqb-terms">Terms</label></th>
            <td><textarea id="tfqb-terms" name="terms" rows="3" class="large-text"><?php echo $txt('terms'); ?></textarea>
            <p class="description">Full Price quotes.</p>
            <textarea name="terms_saas" rows="3" class="large-text"><?php echo $txt('terms_saas'); ?></textarea>
            <p class="description">SaaS quotes.</p></td></tr>
          <tr><th scope="row">Emailing quotes</th>
            <td><label><input type="checkbox" name="email_send_as_rep" value="1" <?php checked((bool)tfqb_email_setting('email_send_as_rep')); ?>> Send as the salesperson (From: their name and email)</label>
            <p class="description">Turn this off if customer emails fail or land in spam. They'll come from the site's normal address with the rep's name on it, and replies still go to the rep.</p>
            <p style="margin-top:10px"><label for="tfqb-em-subj"><strong>Default subject</strong></label><br>
            <input type="text" id="tfqb-em-subj" name="email_subject" class="large-text" value="<?php echo esc_attr((string)tfqb_email_setting('email_subject')); ?>"></p>
            <p><label for="tfqb-em-msg"><strong>Default message</strong></label><br>
            <textarea id="tfqb-em-msg" name="email_message" rows="9" class="large-text"><?php echo esc_textarea((string)tfqb_email_setting('email_message')); ?></textarea></p>
            <p class="description">Filled in when a rep clicks &ldquo;Email to customer&rdquo;; they can change it before sending. Placeholders: <code>{first_name}</code> <code>{contact}</code> <code>{business}</code> <code>{quote_no}</code> <code>{valid_until}</code> <code>{rep_name}</code> <code>{rep_title}</code> <code>{rep_phone}</code> <code>{rep_email}</code></p></td></tr>
          <tr><th scope="row">Shortcode</th>
            <td><code>[tf_quote_builder]</code>
            <p class="description">Put this on any page to show the quote builder there. Only logged-in users who can edit posts can use it.</p></td></tr>
        </table>
        <?php submit_button('Save settings'); ?>
      </form>

      <?php
      // Reps who saved their own "Quote text & terms" wording.
      $reps = get_users([
          'fields'     => ['ID', 'display_name'],
          'orderby'    => 'display_name',
          'meta_query' => [
              'relation' => 'OR',
              ['key' => tfqb_rep_text_meta_key(false), 'compare' => 'EXISTS'],
              ['key' => tfqb_rep_text_meta_key(true), 'compare' => 'EXISTS'],
          ],
      ]);
      ?>
      <h2>Salesperson wording</h2>
      <p class="description">Reps can save their own &ldquo;Quote text &amp; terms&rdquo; from the builder. Their new quotes start with it instead of the company defaults above.</p>
      <?php if (!$reps): ?>
      <p>No one has saved their own wording yet.</p>
      <?php else: ?>
      <table class="widefat striped" style="max-width:620px">
        <thead><tr><th>Salesperson</th><th>Saved for</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($reps as $u):
            $types = array_filter([tfqb_rep_text((int)$u->ID, false) ? 'Full Price' : '', tfqb_rep_text((int)$u->ID, true) ? 'SaaS' : '']); ?>
          <tr>
            <td><?php echo esc_html($u->display_name); ?></td>
            <td><?php echo esc_html(implode(', ', $types)); ?></td>
            <td style="text-align:right">
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('Reset this rep\'s wording to the company defaults?');">
                <input type="hidden" name="action" value="tfqb_reset_rep_text">
                <input type="hidden" name="user_id" value="<?php echo (int)$u->ID; ?>">
                <?php wp_nonce_field('tfqb_reset_rep_text'); ?>
                <button type="submit" class="button-link button-link-delete">Reset</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
    <?php
}

/* ---------- Handlers ---------- */

add_action('admin_post_tfqb_reset_rep_text', static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_reset_rep_text');
    $uid = (int)($_POST['user_id'] ?? 0);
    if ($uid > 0) {
        delete_user_meta($uid, tfqb_rep_text_meta_key(false));
        delete_user_meta($uid, tfqb_rep_text_meta_key(true));
    }
    wp_safe_redirect(tfqb_admin_url('tfqb-settings', ['tfqb_msg' => 'rep_reset']));
    exit;
});

add_action('admin_post_tfqb_settings', static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_settings');
    $old = get_option('tfqb_settings', []);
    $txt = static fn(string $k): string => trim(sanitize_textarea_field(wp_unslash((string)($_POST[$k] ?? ''))));
    update_option('tfqb_settings', array_merge(is_array($old) ? $old : [], [
        'validity_days'    => max(1, min(365, (int)($_POST['validity_days'] ?? 90))),
        'sheet_logo_id'    => max(0, (int)($_POST['sheet_logo_id'] ?? 0)),
        'support_months'   => max(0, min(24, (int)($_POST['support_months'] ?? 3))),
        'data_transfer_value' => (string)max(0, min(100000, (int)($_POST['data_transfer_value'] ?? 1500))),
        'company_phone'    => sanitize_text_field(wp_unslash((string)($_POST['company_phone'] ?? ''))),
        'included_tagline' => sanitize_text_field(wp_unslash((string)($_POST['included_tagline'] ?? ''))),
        'included_items'   => $txt('included_items'),
        'included_items_saas' => $txt('included_items_saas'),
        'payment_rows'     => $txt('payment_rows'),
        'payment_note'     => sanitize_text_field(wp_unslash((string)($_POST['payment_note'] ?? ''))),
        'terms'            => $txt('terms'),
        'terms_saas'       => $txt('terms_saas'),
        'email_send_as_rep' => empty($_POST['email_send_as_rep']) ? 0 : 1,
        'email_subject'    => sanitize_text_field(wp_unslash((string)($_POST['email_subject'] ?? ''))),
        'email_message'    => $txt('email_message'),
    ]), false);
    wp_safe_redirect(tfqb_admin_url('tfqb-settings', ['tfqb_msg' => 'settings']));
    exit;
});