<?php
/**
 * Proposal package: HTML for the PDF (and the on-screen preview).
 *
 * One continuous document in the 2026 Full Packet's look: cover, overview,
 * the quote sheet, then feature sections. Each section is kept whole on a
 * page (page-break-inside: avoid) and starts on the next page only when it
 * doesn't fit in the space left. Artwork is SVG from assets/package/ (dompdf
 * draws SVG itself, so the server needs no image extension for it).
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Small SVG/PNG in assets/package/ as a data: URI ('' when missing). */
function tfqb_package_asset_uri(string $file): string {
    static $cache = [];
    $file = basename($file);
    if ($file === '') {
        return '';
    }
    if (!isset($cache[$file])) {
        $path = TFQB_DIR . 'assets/package/' . $file;
        $mime = str_ends_with($file, '.svg') ? 'image/svg+xml' : (str_ends_with($file, '.png') ? 'image/png' : 'image/jpeg');
        $cache[$file] = is_readable($path) ? 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($path)) : '';
    }
    return $cache[$file];
}

/**
 * Largest a module box may be, in CSS px (96 per inch): half a page.
 * Letter page 11in minus the .45in top and .6in bottom margins = 955px of content.
 * Boxes take their natural height; a long one gets smaller type rather than
 * growing past this, and a box never splits across pages.
 */
const TFQB_PKG_MOD_H   = 420; // "What you're getting": two always fit on a page, even under the section heading
const TFQB_PKG_ADDON_H = 420; // Suggested add-ons: same
const TFQB_PKG_PAGE_H  = 700; // Payment processing: its own page, under its heading

/** Body HTML of the whole package for a saved quote record. */
function tfqb_package_html(array $rec): string {
    $plan = tfqb_package_plan($rec);
    $meta = (array)($rec['meta'] ?? []);
    $isAddonQuote = !empty($rec['quote']['is_addon']);
    $byGroup = [];
    foreach ($plan as $item) {
        $byGroup[$item['group']][] = $item;
    }
    $out = '<div class="pkg">';
    foreach ($byGroup['cover'] ?? [] as $item) {
        $out .= tfqb_package_cover_html($item, $meta);
    }
    // Page 2: the price.
    $sheetMeta = $meta;
    $sheetMeta['message'] = ''; // the message is on the cover already
    // The online-payment fees go with the TrashBilling.com section, not on the quote page.
    $out .= '<div class="pkg-quote">' . tfqb_render_quote_html($sheetMeta, (array)$rec['quote'], (string)($rec['status'] ?? 'active'), ['hide_payment' => true]) . '</div>';
    $fees = tfqb_package_fees_html($meta, !empty($rec['quote']['is_saas']));

    if (!empty($byGroup['about'])) {
        $out .= tfqb_package_about_html($byGroup['about'], $byGroup['included'] ?? [], !empty($rec['quote']['is_saas']));
    }
    // What you're getting: the quoted modules, none taller than half a page.
    $mods = $byGroup['getting'] ?? [];
    if ($mods) {
        $out .= '<div class="pkg-newpage">' . tfqb_package_section_head_html($isAddonQuote ? 'What you’re adding' : 'What you’re getting', '', '')
            . '<div class="pkg-mods">';
        foreach ($mods as $item) {
            $out .= tfqb_package_module_html($item, TFQB_PKG_MOD_H);
        }
        $out .= '</div></div>';
    }
    // Payment processing (TrashBilling.com): its own section, with the online-payment fees.
    foreach ($byGroup['payments'] ?? [] as $item) {
        $item['fees_html'] = $fees;
        $out .= '<div class="pkg-newpage">' . tfqb_package_section_head_html('Payment processing', '', '')
            . '<div class="pkg-mods">' . tfqb_package_module_html($item, TFQB_PKG_PAGE_H) . '</div></div>';
    }
    if (!empty($byGroup['addon'])) {
        $out .= tfqb_package_addons_html($byGroup['addon'], $meta);
    }
    return $out . '</div>';
}

/**
 * About Trash Flow, one section: who we are, what Trash Flow is, and the
 * things that come with it at no extra cost (Tech support,
 * Offsite Backup) as small boxes.
 */
function tfqb_package_about_html(array $about, array $included, bool $isSaasQuote = false): string {
    // One pattern for every section: heading, text, bullets in the same two-column grid.
    $html = '<div class="pkg-newpage">' . tfqb_package_section_head_html('About Trash Flow', '', '') . '<div class="pkg-about pkg-about3">';
    $who = '';
    $bold = static fn(string $t): string => (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html($t));
    foreach ($about as $item) {
        $s = $item['section'];
        if ($item['key'] === 'overview') {
            $paras = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', trim($s['intro'])) ?: [])));
            $who .= '<div class="pkg-abar">' . esc_html($s['title'] !== '' ? $s['title'] : 'Who we are') . '</div>';
            foreach ($paras as $p) {
                $lines = preg_split('/\R/', $p) ?: [];
                if (count(array_filter($lines, static fn($l) => str_starts_with(trim($l), '- '))) === count($lines)) {
                    $half = (int)ceil(count($lines) / 2);
                    $who .= '<table class="pkg-grid"><tr>';
                    foreach ([array_slice($lines, 0, $half), array_slice($lines, $half)] as $col) {
                        $who .= '<td><ul class="pkg-list">';
                        foreach ($col as $l) {
                            $who .= '<li>' . $bold(substr(trim($l), 2)) . '</li>';
                        }
                        $who .= '</ul></td>';
                    }
                    $who .= '</tr></table>';
                } else {
                    $who .= '<p class="pkg-intro">' . $bold($p) . '</p>';
                }
            }
            continue;
        }
        $html .= '<div class="pkg-abar">What is Trash Flow</div>';
        $html .= tfqb_package_paragraphs($s['intro']);
        if ($s['groups']) {
            $html .= tfqb_package_features_html($s['groups'], false);
        }
        foreach ($item['notes'] as $line) {
            $html .= '<p class="pkg-closing"><span class="pkg-slant">' . esc_html($line) . '</span></p>';
        }
    }
    if ($included) {
        // One list: what the service contract (or subscription) includes.
        $html .= '<div class="pkg-keep"><div class="pkg-abar">' . esc_html($isSaasQuote ? 'Included with your subscription' : 'Included with your service contract') . '</div><ul class="pkg-list pkg-inc-list">';
        foreach ($included as $item) {
            foreach ($item['section']['groups'] as $g) {
                foreach ($g['items'] as $it) {
                    $html .= '<li>' . tfqb_package_bullet_html($it) . '</li>';
                }
            }
        }
        $html .= '</ul></div>';
    }
    return $html . ($who !== '' ? '<div class="pkg-who-box">' . $who . '</div>' : '') . '</div></div>';
}

/**
 * One module in a fixed half-page box. Long modules get a smaller type size
 * (pkg-d2, pkg-d3) instead of spilling onto a mostly blank page.
 */
function tfqb_package_module_html(array $item, int $height): string {
    $s = $item['section'];
    $kind = $item['group'] === 'addon' ? 'addon' : ($item['group'] === 'payments' ? 'pay' : 'get');
    $density = tfqb_package_density($item, $height);
    $icon = tfqb_package_asset_uri($s['icon']);
    $tagCls = ['get' => 'pkg-tag-get', 'pay' => 'pkg-tag-sep', 'addon' => 'pkg-tag-addon'][$kind];
    // The section heading already says what these are ("What you're getting", "Worth adding next", "Payment processing").
    $item['tag'] = '';
    // Natural height; $height is only the most it may take (see tfqb_package_density).
    $html = '<table class="pkg-mod pkg-mod-' . $kind . ' pkg-d' . $density . '"><tr><td class="pkg-mod-cell">';
    $html .= '<table class="pkg-mbar"><tr><td class="pkg-mbar-title">' . esc_html($s['title']) . '</td>'
        . ($item['tag'] !== '' ? '<td class="pkg-mbar-tag"><span class="pkg-tag ' . $tagCls . '">' . esc_html($item['tag']) . '</span></td>' : '')
        . ($icon !== '' ? '<td class="pkg-mbar-icon"><img src="' . $icon . '" alt=""></td>' : '')
        . '</tr></table>';
    $html .= '<div class="pkg-mbody">';
    if ($s['what'] !== '') {
        $html .= '<h2 class="pkg-what">' . esc_html($s['what']) . '</h2>';
    }
    $html .= tfqb_package_paragraphs($s['intro']);
    foreach (array_merge($item['extra'], $item['notes']) as $line) {
        $html .= '<div class="pkg-works">' . esc_html($line) . '</div>';
    }
    if ($s['groups']) {
        $html .= tfqb_package_features_html($s['groups']);
    }
    $html .= (string)($item['fees_html'] ?? '');
    return $html . '</div></td></tr></table>';
}

/**
 * "When your customers pay you online": the TrashBilling.com rates from the
 * quote's own text (Payment rows / note, same as the quote sheet used), for the
 * TrashBilling.com section. '' when there are no rates.
 */
function tfqb_package_fees_html(array $meta, bool $isSaas): string {
    $sheet = (is_array($meta['sheet'] ?? null) ? $meta['sheet'] : []) + tfqb_sheet_defaults($isSaas);
    $rows = tfqb_pipe_rows((string)$sheet['payment_rows']);
    if (!$rows) {
        return '';
    }
    $note = trim((string)$sheet['payment_note']);
    $html = '<div class="pkg-fees"><div class="pkg-fees-h">Processing fees: when your customers pay you online</div>'
        . '<table class="pkg-fees-t"><tr><th>Payment type</th><th class="pkg-num">Fee per transaction</th></tr>';
    foreach ($rows as $r) {
        $html .= '<tr><td>' . esc_html((string)$r[0]) . '</td><td class="pkg-num"><strong>' . esc_html((string)($r[1] ?? '')) . '</strong></td></tr>';
    }
    return $html . '</table><div class="pkg-fees-fine">Charged on each payment your customers make to you, not part of your Trash Flow price.'
        . ($note !== '' ? ' ' . esc_html($note) : '') . '</div></div>';
}

/** 1 = normal type, 2 = smaller, 3 = smallest: picked so the module fits its box. */
function tfqb_package_density(array $item, int $height): int {
    $s = $item['section'];
    $px = 0.0;
    foreach (preg_split('/\n\s*\n/', trim((string)$s['intro'])) ?: [] as $p) {
        $px += max(1, (int)ceil(mb_strlen(trim($p)) / 112)) * 16.5 + 5;
    }
    $px += count($item['extra']) * 22 + count($item['notes']) * 18;
    $px += !empty($item['fees_html']) ? 100 : 0; // processing fees table
    $cols = [0.0, 0.0];
    $groups = $s['groups'];
    if (count($groups) === 1) {
        $lines = 0;
        foreach ($groups[0]['items'] as $it) {
            $lines += max(1, (int)ceil(mb_strlen($it) / 50));
        }
        $cols[0] = ceil($lines / 2) * 14.4 + 20;
    } else {
        foreach ($groups as $g) {
            $h = 20.0;
            foreach ($g['items'] as $it) {
                $h += max(1, (int)ceil(mb_strlen($it) / 50)) * 14.4;
            }
            $c = $cols[0] <= $cols[1] ? 0 : 1;
            $cols[$c] += $h + 6;
        }
    }
    $px += max($cols) + 8;
    $room = $height - 100; // title row (80px icon) + spacing
    if ($px <= $room) {
        return 1;
    }
    return $px * 0.8 <= $room ? 2 : 3;
}

/** "Prepared for {business}" line for the section headings. */
function tfqb_package_prepared_for(array $meta): string {
    $business = trim((string)($meta['business_name'] ?? ''));
    return $business !== '' ? 'Prepared for ' . $business : 'Prepared for you';
}

/**
 * Section heading in the package's own look (like About Trash Flow): small
 * green label, big title, a line of explanation, lime rule underneath.
 */
function tfqb_package_section_head_html(string $title, string $label, string $sub, string $badge = '', string $badgeKind = 'in'): string {
    return '<div class="pkg-shead">'
        . ($label !== '' ? '<div class="pkg-shead-for">' . esc_html($label) . '</div>' : '')
        . '<table class="pkg-shead-t"><tr><td class="pkg-shead-h">' . esc_html($title) . '</td>'
        . ($badge !== '' ? '<td class="pkg-shead-badge"><span class="pkg-badge pkg-badge-' . esc_attr($badgeKind) . '">' . esc_html($badge) . '</span></td>' : '')
        . '</tr></table>'
        . ($sub !== '' ? '<div class="pkg-shead-sub">' . esc_html($sub) . '</div>' : '')
        . '</div>';
}

/** Suggested add-ons: their own page with a green header, dashed boxes. */
function tfqb_package_addons_html(array $addons, array $meta): string {
    $rep = trim((string)($meta['salesperson'] ?? ''));
    $html = '<div class="pkg-addons pkg-newpage">' . tfqb_package_section_head_html('Worth adding next', '',
        'Optional add-ons, not included in this quote. Each one works with what you’re getting. '
        . ($rep !== '' ? 'Ask ' . $rep . ' and we’ll add it to your quote.' : 'Ask us and we’ll add it to your quote.'));
    $html .= '<div class="pkg-addons-list">';
    foreach ($addons as $item) {
        $html .= tfqb_package_module_html($item, TFQB_PKG_ADDON_H);
    }
    return $html . '</div></div>';
}

function tfqb_package_cover_html(array $item, array $meta): string {
    $e = static fn($s): string => esc_html((string)$s);
    $s = $item['section'];
    $business = trim((string)($meta['business_name'] ?? ''));
    $rep = trim((string)($meta['salesperson'] ?? ''));
    $repTitle = trim((string)($meta['sales_title'] ?? ''));
    $phone = trim((string)($meta['sales_phone'] ?? '')) ?: '800-852-5199';
    $email = trim((string)($meta['sales_email'] ?? '')) ?: 'sales@trashflow.com';
    $message = trim((string)($meta['message'] ?? ''));
    $date = tfqb_long_date($meta['created_ts'] ?? 0, (string)($meta['generated_at'] ?? date('M j, Y')));
    $html = '<div class="pkg-cover">';
    $html .= '<img class="pkg-cover-logo" src="' . tfqb_package_asset_uri('cover-logo.svg') . '" alt="Trash Flow">';
    $html .= '<div class="pkg-cover-for">';
    $html .= '<div class="pkg-cover-label">' . $e($s['title'] ?: 'Prepared for') . '</div>';
    $html .= '<div class="pkg-cover-name">' . $e($business !== '' ? $business : 'Your business') . '</div>';
    $html .= '<div class="pkg-cover-date">' . $e($date) . '</div>';
    if ($s['intro'] !== '') {
        $html .= '<p class="pkg-cover-intro">' . nl2br($e($s['intro'])) . '</p>';
    }
    if ($message !== '') {
        $html .= '<p class="pkg-cover-msg">' . nl2br($e($message)) . '</p>';
    }
    $html .= '</div>';
    $html .= '<img class="pkg-cover-art" src="' . tfqb_package_asset_uri('cover-art.svg') . '" alt="">';
    $html .= '<div class="pkg-cover-contact">';
    if ($rep !== '') {
        $html .= '<strong>' . $e($rep) . '</strong>' . ($repTitle !== '' ? '<br>' . $e($repTitle) : '') . '<br>';
    }
    $html .= $e($phone) . '<br>' . $e($email) . '<br>www.trashflow.com</div>';
    return $html . '</div>';
}

function tfqb_package_overview_html(array $item, string $head = ''): string {
    $s = $item['section'];
    $html = '<div class="pkg-overview pkg-newpage">' . $head;
    $html .= '<div class="pkg-barwrap pkg-noicon"><div class="pkg-bar-title">' . esc_html($s['title']) . '</div></div>';
    if ($s['what'] !== '') {
        $html .= '<h2 class="pkg-what">' . esc_html($s['what']) . '</h2>';
    }
    $html .= tfqb_package_paragraphs($s['intro']);
    return $html . '</div>';
}

/** One module section: bar + icon, tag, "What is", intro, quote lines, notes, Key Features. */
function tfqb_package_section_html(array $item, string $groupHead = '', bool $newPage = false): string {
    $s = $item['section'];
    $isAddon = $item['group'] === 'addon';
    $cls = 'pkg-section' . ($isAddon ? ' pkg-addon' : '') . ($newPage ? ' pkg-newpage' : '');
    // One-cell table: dompdf keeps a table row together far more reliably than a div.
    $html = '<table class="' . $cls . '"><tr><td class="pkg-cell">' . $groupHead;
    $icon = tfqb_package_asset_uri($s['icon']);
    $html .= '<div class="pkg-barwrap"><div class="pkg-bar-title">' . esc_html($s['title']) . '</div>'
        . ($icon !== '' ? '<img class="pkg-bar-icon" src="' . $icon . '" alt="">' : '') . '</div>';
    if ($item['tag'] !== '') {
        $html .= '<div class="pkg-tag">' . esc_html($item['tag']) . '</div>';
    }
    if ($s['what'] !== '') {
        $html .= '<h2 class="pkg-what">' . esc_html($s['what']) . '</h2>';
    }
    $html .= tfqb_package_paragraphs($s['intro']);
    foreach ($item['extra'] as $line) {
        $html .= '<div class="pkg-extra">' . esc_html($line) . '</div>';
    }
    foreach ($item['notes'] as $line) {
        $html .= '<div class="pkg-note">' . esc_html($line) . '</div>';
    }
    if ($s['groups']) {
        $html .= '<h3 class="pkg-kf">Key Features</h3>' . tfqb_package_features_html($s['groups']);
    }
    return $html . '</td></tr></table>';
}

/** Paragraphs from text with blank lines between them. */
function tfqb_package_paragraphs(string $text): string {
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $p) {
        $p = trim($p);
        if ($p === '') {
            continue;
        }
        $lines = preg_split('/\R/', $p) ?: [];
        $bold = static fn(string $t): string => (string)preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', esc_html($t));
        if (count(array_filter($lines, static fn($l) => str_starts_with(trim($l), '- '))) === count($lines)) {
            // "- **Lead.** text" lines: a short scannable list
            $out .= '<ul class="pkg-points">';
            foreach ($lines as $l) {
                $out .= '<li>' . $bold(substr(trim($l), 2)) . '</li>';
            }
            $out .= '</ul>';
        } else {
            $out .= '<p class="pkg-intro">' . nl2br($bold($p)) . '</p>';
        }
    }
    return $out;
}

/**
 * Key Features in two columns. Groups go to whichever column is shorter so
 * the columns end close together; a single group spreads its bullets over both.
 */
/** Every bullet ends like a sentence: add a period unless it already ends with punctuation. */
function tfqb_package_bullet(string $text): string {
    $text = rtrim($text);
    return ($text === '' || preg_match('/[.!?:;]$/u', $text)) ? $text : $text . '.';
}

/** A feature bullet with a bold lead-in (the part before a colon, else the first three words) for scanning. */
function tfqb_package_bullet_html(string $text): string {
    $text = tfqb_package_bullet($text);
    $colon = mb_strpos($text, ':');
    if ($colon !== false && $colon <= 45) {
        return '<strong>' . esc_html(mb_substr($text, 0, $colon + 1)) . '</strong>' . esc_html(mb_substr($text, $colon + 1));
    }
    $words = preg_split('/\s+/u', $text) ?: [];
    if (count($words) <= 5) {
        return esc_html($text);
    }
    return '<strong>' . esc_html(implode(' ', array_slice($words, 0, 3))) . '</strong> ' . esc_html(implode(' ', array_slice($words, 3)));
}

/** A bullet as HTML: *text* in italics; otherwise the usual lead-in rule (or none). */
function tfqb_package_bullet_markup(string $it, bool $leadIns = true): string {
    $t = trim($it);
    if (preg_match('/^\*(.+)\*$/u', $t, $m)) {
        return '<em><span class="pkg-slant">' . esc_html(tfqb_package_bullet($m[1])) . '</span></em>';
    }
    return $leadIns ? tfqb_package_bullet_html($t) : esc_html(tfqb_package_bullet($t));
}

function tfqb_package_features_html(array $groups, bool $leadIns = true): string {
    $cols = [[], []];
    $height = [0, 0];
    if (count($groups) === 1) {
        $items = $groups[0]['items'];
        $half = (int)ceil(count($items) / 2);
        $cols[0][] = ['head' => $groups[0]['head'], 'items' => array_slice($items, 0, $half)];
        if (count($items) > $half) {
            $cols[1][] = ['head' => $groups[0]['head'] !== '' ? ' ' : '', 'items' => array_slice($items, $half)];
        }
    } else {
        foreach ($groups as $g) {
            $weight = 1.5;
            foreach ($g['items'] as $it) {
                $weight += 1 + intdiv(mb_strlen($it), 38);
            }
            $c = $height[0] <= $height[1] ? 0 : 1;
            $cols[$c][] = $g;
            $height[$c] += $weight;
        }
    }
    $html = '<table class="pkg-features"><tr>';
    foreach ($cols as $col) {
        $html .= '<td>';
        foreach ($col as $g) {
            $html .= '<div class="pkg-fgroup">';
            if (trim($g['head']) !== '') {
                $html .= '<div class="pkg-fhead">' . esc_html($g['head']) . '</div>';
            } elseif ($g['head'] === ' ') {
                $html .= '<div class="pkg-fhead">&nbsp;</div>';
            }
            $html .= '<ul>';
            foreach ($g['items'] as $it) {
                $html .= '<li>' . tfqb_package_bullet_markup($it, $leadIns) . '</li>';
            }
            $html .= '</ul></div>';
        }
        $html .= '</td>';
    }
    return $html . '</tr></table>';
}

/** Package styles: Catamaran faces (each weight registered for dompdf) + package.css. */
function tfqb_package_css(): string {
    $faces = '';
    foreach (['400' => 'Regular', '500' => 'Regular', '600' => 'SemiBold', '700' => 'Bold', '800' => 'ExtraBold', '900' => 'ExtraBold'] as $w => $f) {
        $faces .= '@font-face{font-family:"TF Catamaran";font-style:normal;font-weight:' . $w
            . ';src:url("' . TFQB_DIR . 'assets/fonts/Catamaran-' . $f . '.ttf") format("truetype");}';
    }
    return $faces . (string)@file_get_contents(TFQB_DIR . 'assets/package/package.css');
}

/** PDF bytes of the package for a saved quote record. @throws \Throwable */
function tfqb_package_pdf(array $rec): string {
    $title = substr(tfqb_package_pdf_filename($rec), 0, -4);
    $html = tfqb_pdf_document(tfqb_package_html($rec), $title, tfqb_package_css());
    return tfqb_pdf_render($html, 'tfqb_package_pdf_footer');
}

/** Package on/off (TF Quotes → Package). Off = customers get the plain quote PDF, as before. */
function tfqb_package_enabled(): bool {
    return (bool)get_option('tfqb_package_on', true);
}

/**
 * The PDF a customer gets for a quote: the proposal package, or the plain
 * quote when the package is switched off or can't be built.
 * @return array{0:string,1:string} [bytes, filename]
 * @throws \Throwable only when even the plain quote PDF fails
 */
function tfqb_customer_pdf(array $rec): array {
    if (tfqb_package_enabled()) {
        try {
            return [tfqb_package_pdf($rec), tfqb_package_pdf_filename($rec)];
        } catch (\Throwable $e) {
            // fall through to the plain quote
        }
    }
    return [tfqb_quote_pdf($rec), tfqb_quote_pdf_filename($rec)];
}

/** File name the customer will get (for the email pop-up's "Attached:" line). */
function tfqb_customer_pdf_filename(array $rec): string {
    return tfqb_package_enabled() ? tfqb_package_pdf_filename($rec) : tfqb_quote_pdf_filename($rec);
}

/** "Jeff's Junk - Trash Flow Proposal TF-261210-67705.pdf" */
function tfqb_package_pdf_filename(array $rec): string {
    return tfqb_pdf_filename((string)($rec['meta']['business_name'] ?? ''), 'Proposal', (string)($rec['meta']['quote_no'] ?? ''));
}

/** Footer on every page but the cover: contact line left, "Page X of Y" right. */
function tfqb_package_pdf_footer(\Dompdf\Dompdf $dompdf): void {
    $canvas = $dompdf->getCanvas();
    $metrics = $dompdf->getFontMetrics();
    $canvas->page_script(static function (int $num, int $count, $pdf, $fm) use ($metrics): void {
        if ($num === 1) {
            return;
        }
        $font = $metrics->getFont('TF Catamaran', 'normal') ?: $metrics->getFont('helvetica');
        $size = 7.5;
        $y = $pdf->get_height() - 26;
        $grey = [0.42, 0.45, 0.5];
        $pdf->line(40, $y - 6, $pdf->get_width() - 40, $y - 6, [0.71, 0.83, 0.2], 0.75);
        $pdf->text(40, $y, 'Trash Flow  ·  1-800-852-5199  ·  www.trashflow.com  ·  sales@trashflow.com', $font, $size, $grey);
        $label = 'Page ' . $num . ' of ' . $count;
        $w = $metrics->getTextWidth($label, $font, $size);
        $pdf->text($pdf->get_width() - 40 - $w, $y, $label, $font, $size, $grey);
    });
}
