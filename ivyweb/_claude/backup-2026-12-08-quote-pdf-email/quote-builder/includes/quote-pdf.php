<?php
/**
 * "Download PDF": a print-ready page of the quote that opens the browser's
 * print dialog, where the user picks "Save as PDF". Uses the same template
 * and stylesheet as the on-screen quote, so the PDF matches it exactly.
 * (Replaces the old hand-drawn PDF generator.)
 */
if (!defined('ABSPATH')) {
    exit;
}

function tfqb_print_page_html(array $meta, array $quote, string $status): string {
    $business = (string)($meta['business_name'] ?? 'Customer');
    $quoteNo = (string)($meta['quote_no'] ?? '');
    // Chrome/Edge use the page title as the suggested PDF file name.
    $title = trim($business . ' - Trash Flow Quote' . ($quoteNo !== '' ? ' ' . $quoteNo : ''));
    $css = add_query_arg('ver', TFQB_VERSION, TFQB_URL . 'assets/quote-sheet.css');
    ob_start();
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html($title); ?></title>
<link rel="stylesheet" href="<?php echo esc_url($css); ?>">
<style>
  html, body { margin: 0; background: #e5e7eb; }
  .tq-toolbar { max-width: 816px; margin: 16px auto 10px; display: flex; align-items: center; gap: 12px; font: 14px/1.4 "Segoe UI", Arial, sans-serif; color: #374151; }
  .tq-toolbar button { font: inherit; font-weight: 600; padding: 8px 16px; border: 0; border-radius: 6px; background: #82a71a; color: #fff; cursor: pointer; }
  .tq-wrap { max-width: 816px; margin: 0 auto 30px; }
  .tq-wrap .tfqb-sheet.tq { margin: 0; }
  /* Lime bar runs to the top edge of page 1; later pages get a normal top margin. */
  @page { size: letter; margin: .45in 0 .4in; }
  @page :first { margin-top: 0; }
  @media print {
    html, body { background: #fff; }
    .tq-toolbar { display: none; }
    .tq-wrap { max-width: none; margin: 0; }
    .tq-wrap .tfqb-sheet.tq .tq-page { padding: .4in .55in 0; }
  }
</style>
</head>
<body>
  <div class="tq-toolbar">
    <button type="button" onclick="window.print()">Save as PDF</button>
    <span>In the print window, set <strong>Destination</strong> to <strong>Save as PDF</strong>.</span>
  </div>
  <div class="tq-wrap">
    <?php echo tfqb_render_quote_html($meta, $quote, $status); // phpcs:ignore -- escaped inside ?>
  </div>
  <script>
    // Open the print dialog once fonts and the logo have loaded.
    window.addEventListener('load', function () {
      var go = function () { setTimeout(function () { window.print(); }, 150); };
      if (document.fonts && document.fonts.ready) { document.fonts.ready.then(go); } else { go(); }
    });
  </script>
</body>
</html>
    <?php
    return (string)ob_get_clean();
}
