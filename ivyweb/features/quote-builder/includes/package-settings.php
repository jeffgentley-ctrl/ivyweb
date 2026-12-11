<?php
/**
 * Proposal package: admin screen for the sell-sheet text (Office → TF Proposal Package).
 *
 * manage_options only — reps never see this, so every customer gets the same
 * message. Saved in the 'tfqb_package_text' option (only sections someone
 * changed); 'tfqb_package_on' switches the package off (plain quote PDF).
 *
 * Key Features are edited as plain text:
 *   ## Group heading
 *   - bullet
 *   - bullet
 */
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', static function (): void {
    add_submenu_page('ivyweb-office', 'TF Proposal Package', 'TF Proposal Package', 'manage_options', 'tfqb-package', 'tfqb_page_package');
}, 13);

/** Key Features groups → editable text. */
function tfqb_package_groups_to_text(array $groups): string {
    $out = [];
    foreach ($groups as $g) {
        $out[] = '## ' . trim((string)($g['head'] ?? ''));
        foreach ((array)($g['items'] ?? []) as $it) {
            $out[] = '- ' . $it;
        }
        $out[] = '';
    }
    return rtrim(implode("\n", $out));
}

/** Editable text → Key Features groups. Bullets before any heading go in a group with no heading. */
function tfqb_package_text_to_groups(string $text): array {
    $groups = [];
    $cur = null;
    foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (str_starts_with($line, '##')) {
            if ($cur !== null) {
                $groups[] = $cur;
            }
            $cur = ['head' => trim(substr($line, 2)), 'items' => []];
            continue;
        }
        $item = trim(preg_replace('/^[-•*]\s*/u', '', $line) ?? '');
        if ($item === '') {
            continue;
        }
        if ($cur === null) {
            $cur = ['head' => '', 'items' => []];
        }
        $cur['items'][] = mb_substr($item, 0, 300);
    }
    if ($cur !== null) {
        $groups[] = $cur;
    }
    return array_values(array_filter($groups, static fn($g) => $g['items'] || $g['head'] !== ''));
}

/** Icons that can be picked for a section (files in assets/package/). */
function tfqb_package_icon_files(): array {
    $files = glob(TFQB_DIR . 'assets/package/icon-*.svg') ?: [];
    return array_map('basename', $files);
}

function tfqb_page_package(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed', 403);
    }
    $sections = tfqb_package_sections();
    $defaults = tfqb_package_default_sections();
    $saved = get_option('tfqb_package_text', []);
    $saved = is_array($saved) ? $saved : [];
    $labels = [
        'cover' => 'Cover page', 'overview' => 'Overview', 'trashflow' => 'Trash Flow (Lite / Base)',
        'advanced_billing' => 'Advanced Billing', 'payment_processing' => 'Payment processing (TrashBilling.com) — every new quote', 'routing' => 'Routing',
        'container_tracking' => 'Container Tracking', 'material_tracking' => 'Material Tracking',
        'tipticket' => 'TipTicket (Tip Ticket, Scale House, Scale Interface)',
        'offsite_backup' => 'Offsite Backup — with a service contract', 'cloud' => 'Cloud Database — every quote',
        'avs' => 'AVS — add-on when they have Routing', 'teleroute' => 'TeleRoute — add-on when they have Routing',
        'route_optimization' => 'Route Optimization — add-on when they have Routing', 'support' => 'Tech Support / Service Contract — every quote',
    ];
    $icons = tfqb_package_icon_files();
    $msg = sanitize_key($_GET['tfqb_pkg'] ?? '');
    ?>
    <div class="wrap tfqb-wrap">
      <h1>TF Proposal Package</h1>
      <p style="max-width:780px">The pages customers get with every quote (Download PDF and Email to customer): cover, overview, the quote, then the feature pages for what they're buying, what's included, and add-ons worth knowing about. The wording here is the same for every rep and every customer. Each rep's own message goes on the cover from the quote.</p>
      <?php if ($msg === 'saved'): ?><div class="notice notice-success"><p>Saved.</p></div><?php endif; ?>
      <?php if ($msg === 'restored'): ?><div class="notice notice-success"><p>Restored the original packet text for that section.</p></div><?php endif; ?>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="tfqb_package_save">
        <?php wp_nonce_field('tfqb_package_save'); ?>
        <p><label><input type="checkbox" name="package_on" value="1"<?php checked(tfqb_package_enabled()); ?>> <strong>Send the proposal package</strong> with quotes. Untick to send the plain quote PDF, as before.</label></p>
        <p class="description">Key Features: a line starting with <code>##</code> is a heading, each <code>-</code> line is a bullet. A bullet ending in <code><?php echo esc_html(TFQB_PKG_NOT_LITE); ?></code> is left off Trash Flow Lite quotes. Quote-specific lines (free months, the Lite 600-customer limit, the "Included with…" and "Available add-on" tags) are added automatically.</p>
        <?php foreach ($sections as $key => $s): ?>
          <?php $changed = isset($saved[$key]); ?>
          <details style="background:#fff;border:1px solid #dcdcde;border-radius:6px;margin:8px 0;padding:10px 14px;max-width:900px">
            <summary style="cursor:pointer;font-weight:600"><?php echo esc_html($labels[$key] ?? $key); ?><?php echo empty($s['enabled']) ? ' <span style="color:#b32d2e">(off)</span>' : ''; ?><?php echo $changed ? ' <span style="color:#646970;font-weight:400">— edited</span>' : ''; ?></summary>
            <table class="form-table" role="presentation">
              <tr><th>Show this section</th><td><label><input type="checkbox" name="pkg[<?php echo esc_attr($key); ?>][enabled]" value="1"<?php checked(!empty($s['enabled'])); ?>> On</label></td></tr>
              <tr><th><?php echo $key === 'cover' ? 'Label above the business name' : 'Title (lime bar)'; ?></th><td><input class="regular-text" name="pkg[<?php echo esc_attr($key); ?>][title]" value="<?php echo esc_attr($s['title']); ?>"></td></tr>
              <?php if ($key !== 'cover'): ?>
              <tr><th>Heading</th><td><input class="large-text" name="pkg[<?php echo esc_attr($key); ?>][what]" value="<?php echo esc_attr($s['what']); ?>"></td></tr>
              <?php endif; ?>
              <tr><th>Text</th><td><textarea class="large-text" rows="<?php echo $key === 'overview' ? 10 : 4; ?>" name="pkg[<?php echo esc_attr($key); ?>][intro]"><?php echo esc_textarea($s['intro']); ?></textarea><p class="description">Blank line = new paragraph.</p></td></tr>
              <?php foreach ((array)$s['notes'] as $i => $n): ?>
              <tr><th>Note <?php echo (int)$i + 1; ?><br><span style="font-weight:400;color:#646970"><?php
                  $mods = array_filter(array_map('trim', explode(',', (string)($n['module'] ?? ''))));
                  $names = array_map(static fn($c) => ($it = tfqb_catalog_item($c)) ? $it['name'] : $c, $mods);
                  echo esc_html(($n['type'] ?? '') === 'pair' ? 'about ' . implode(', ', $names) : 'until they have ' . implode(' + ', $names));
              ?></span></th><td>
                <input class="large-text" name="pkg[<?php echo esc_attr($key); ?>][notes][<?php echo (int)$i; ?>][text]" value="<?php echo esc_attr($n['text'] ?? ''); ?>" placeholder="When they don't have it">
                <?php if (($n['type'] ?? '') === 'pair'): ?>
                <input class="large-text" style="margin-top:4px" name="pkg[<?php echo esc_attr($key); ?>][notes][<?php echo (int)$i; ?>][works]" value="<?php echo esc_attr($n['works'] ?? ''); ?>" placeholder="When it's on the quote or they own it">
                <p class="description">First line: they don't have it. Second line: it's on the quote or they own it. Blank = no note.</p>
                <?php endif; ?>
              </td></tr>
              <?php endforeach; ?>
              <?php if (!in_array($key, ['cover', 'overview'], true)): ?>
              <tr><th>Key Features</th><td><textarea class="large-text code" rows="10" name="pkg[<?php echo esc_attr($key); ?>][groups]"><?php echo esc_textarea(tfqb_package_groups_to_text((array)$s['groups'])); ?></textarea></td></tr>
              <tr><th>Icon</th><td><select name="pkg[<?php echo esc_attr($key); ?>][icon]">
                <?php foreach ($icons as $f): ?><option value="<?php echo esc_attr($f); ?>"<?php selected($s['icon'], $f); ?>><?php echo esc_html(ucwords(str_replace(['icon-', '.svg', '-'], ['', '', ' '], $f))); ?></option><?php endforeach; ?>
              </select></td></tr>
              <?php endif; ?>
            </table>
            <?php if ($changed): ?>
              <p><button type="submit" class="button-link" name="restore" value="<?php echo esc_attr($key); ?>" onclick="return confirm('Put back the original packet text for this section?');">Restore the original text for this section</button></p>
            <?php endif; ?>
          </details>
        <?php endforeach; ?>
        <?php submit_button('Save package text'); ?>
      </form>
    </div>
    <?php
}

add_action('admin_post_tfqb_package_save', static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('Not allowed', 403);
    }
    check_admin_referer('tfqb_package_save');
    $back = admin_url('admin.php?page=tfqb-package');
    $saved = get_option('tfqb_package_text', []);
    $saved = is_array($saved) ? $saved : [];

    $restore = sanitize_key(wp_unslash($_POST['restore'] ?? ''));
    if ($restore !== '') {
        unset($saved[$restore]);
        update_option('tfqb_package_text', $saved, false);
        wp_safe_redirect(add_query_arg('tfqb_pkg', 'restored', $back));
        exit;
    }

    update_option('tfqb_package_on', !empty($_POST['package_on']) ? 1 : 0, false);
    $defaults = tfqb_package_default_sections();
    $icons = tfqb_package_icon_files();
    $in = is_array($_POST['pkg'] ?? null) ? wp_unslash($_POST['pkg']) : [];
    foreach ($defaults as $key => $def) {
        $row = is_array($in[$key] ?? null) ? $in[$key] : [];
        $sec = [
            'enabled' => !empty($row['enabled']),
            'title'   => mb_substr(sanitize_text_field((string)($row['title'] ?? '')), 0, 120),
            'what'    => mb_substr(sanitize_text_field((string)($row['what'] ?? $def['what'])), 0, 200),
            'intro'   => mb_substr(sanitize_textarea_field((string)($row['intro'] ?? '')), 0, 4000),
            'notes'   => $def['notes'],
            'groups'  => isset($row['groups']) ? tfqb_package_text_to_groups(sanitize_textarea_field((string)$row['groups'])) : $def['groups'],
            'icon'    => in_array((string)($row['icon'] ?? ''), $icons, true) ? (string)$row['icon'] : $def['icon'],
        ];
        // Notes keep their type and module (set in code); only the wording is editable.
        foreach ($sec['notes'] as $i => $n) {
            $sec['notes'][$i]['text'] = mb_substr(sanitize_text_field((string)($row['notes'][$i]['text'] ?? $n['text'])), 0, 300);
            if (($n['type'] ?? '') === 'pair') {
                $sec['notes'][$i]['works'] = mb_substr(sanitize_text_field((string)($row['notes'][$i]['works'] ?? $n['works'])), 0, 300);
            }
        }
        // Store only sections that differ from the packet, so later default fixes still reach the rest.
        $cmp = $def;
        $cmp['enabled'] = !empty($def['enabled']);
        if ($sec == $cmp) {
            unset($saved[$key]);
        } else {
            $saved[$key] = $sec;
        }
    }
    update_option('tfqb_package_text', $saved, false);
    wp_safe_redirect(add_query_arg('tfqb_pkg', 'saved', $back));
    exit;
});
