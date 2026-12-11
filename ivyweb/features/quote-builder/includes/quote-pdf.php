<?php
/**
 * Real PDF files for quotes (and E-Sign's purchase agreements).
 *
 * "Download PDF" builds the PDF on the server with dompdf (bundled in
 * ivyweb/vendor/dompdf) and sends it as a download, so it lands in the
 * browser's Downloads folder named like
 *   "Jeff's Junk - Trash Flow Quote TF-261208-67695.pdf"
 * No print dialog. Text stays real text, which BoldSign needs to find its
 * hidden text tags on the agreement.
 *
 * The PDF uses the same template (tfqb_render_quote_html) and the same
 * stylesheet as the on-screen quote, plus a few PDF-only tweaks below,
 * because dompdf doesn't read CSS variables or flexbox.
 *
 * If the library is missing or a PDF can't be built, the old print page
 * (tfqb_print_page_html) is shown instead so nobody is stuck.
 */
if (!defined('ABSPATH')) {
    exit;
}

/** Path of dompdf's loader inside IvyWeb. */
function tfqb_pdf_lib_file(): string {
    return (defined('IVYWEB_PATH') ? IVYWEB_PATH : dirname(TFQB_DIR, 2) . '/') . 'vendor/dompdf/autoload.inc.php';
}

function tfqb_pdf_available(): bool {
    return class_exists('\Dompdf\Dompdf') || is_readable(tfqb_pdf_lib_file());
}

/** Writable folder for dompdf's font cache (the plugin folder may be read-only). */
function tfqb_pdf_cache_dir(): string {
    $dir = trailingslashit(wp_upload_dir(null, false)['basedir']) . 'ivyweb-pdf-cache';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
        @file_put_contents($dir . '/index.html', '');
    }
    return $dir;
}

/**
 * Turn a full HTML document into PDF bytes.
 * $afterRender(Dompdf) runs after layout, before output (e.g. page footers).
 * @throws \Throwable when the library is missing or dompdf fails
 */
function tfqb_pdf_render(string $html, ?callable $afterRender = null): string {
    if (!class_exists('\Dompdf\Dompdf')) {
        if (!is_readable(tfqb_pdf_lib_file())) {
            throw new \RuntimeException('The PDF library (ivyweb/vendor/dompdf) is missing.');
        }
        require_once tfqb_pdf_lib_file();
    }
    $cache = tfqb_pdf_cache_dir();
    $options = new \Dompdf\Options();
    $options->setIsRemoteEnabled(false);          // everything is embedded; never fetch URLs
    $options->setIsPhpEnabled(false);
    $options->setIsJavascriptEnabled(false);
    $options->setDefaultMediaType('print');
    $options->setDefaultPaperSize('letter');
    $options->setDefaultFont('helvetica');
    $options->setDpi(96);                         // 1 CSS px = 1/96 in, same as the browser
    $options->setFontDir($cache);
    $options->setFontCache($cache);
    $options->setTempDir($cache);
    $options->setChroot([TFQB_DIR, $cache]);
    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('letter', 'portrait');
    $dompdf->render();
    if ($afterRender) {
        $afterRender($dompdf);
    }
    return (string)$dompdf->output();
}

/**
 * The quote stylesheet, made readable for dompdf: fonts from files on disk,
 * CSS variables replaced with their values, and screen-only frame removed.
 */
function tfqb_pdf_sheet_css(): string {
    $css = (string)@file_get_contents(TFQB_DIR . 'assets/quote-sheet.css');

    // CSS variables -> values.
    $vars = [];
    if (preg_match_all('/(--tq-[a-z0-9-]+)\s*:\s*([^;]+);/i', $css, $m, PREG_SET_ORDER)) {
        foreach ($m as $v) {
            $vars[$v[1]] = trim($v[2]);
        }
    }
    $css = preg_replace_callback('/var\(\s*(--tq-[a-z0-9-]+)\s*\)/i', static fn($v) => $vars[$v[1]] ?? '#000', $css);

    // Fonts: dompdf matches weights exactly (600 is not "bold"), so register
    // each weight the stylesheet uses, all pointing at the files on disk.
    $css = preg_replace('/@font-face\s*\{[^}]*\}/i', '', $css);
    $faces = '';
    $fonts = [
        'TQ Inter'  => ['400' => 'Inter-Regular.ttf', '500' => 'Inter-Regular.ttf', '600' => 'Inter-SemiBold.ttf', '700' => 'Inter-SemiBold.ttf'],
        'TQ Outfit' => ['400' => 'Outfit-Medium.ttf', '500' => 'Outfit-Medium.ttf', '600' => 'Outfit-SemiBold.ttf', '700' => 'Outfit-SemiBold.ttf'],
    ];
    foreach ($fonts as $family => $weights) {
        foreach ($weights as $weight => $file) {
            $faces .= '@font-face{font-family:"' . $family . '";font-style:normal;font-weight:' . $weight
                . ';src:url("' . TFQB_DIR . 'assets/fonts/' . $file . '") format("truetype");}';
        }
    }

    $css = tfqb_pdf_line_heights($css);

    // PDF-only: no card frame, page margins, letter size.
    $pdf = '
@page { size: letter; margin: .35in 0 .3in; }
@page :first { margin-top: 0; }
/* No margin on html: dompdf would use it instead of the @page margins. */
body { margin: 0; padding: 0; background: #fff; }
.tfqb-sheet.tq { position: static; max-width: none; margin: 0; border: 0; border-radius: 0; box-shadow: none; overflow: visible; }
.tfqb-sheet.tq .tq-page { padding: .38in .55in 0; }
.tfqb-sheet.tq .tq-table tr, .tfqb-sheet.tq .tq-included, .tfqb-sheet.tq .tq-summary, .tfqb-sheet.tq .tq-terms { page-break-inside: avoid; }
/* Keep a full quote on one page */
.tfqb-sheet.tq .tq-head td { padding-bottom: 10px; }
.tfqb-sheet.tq .tq-head { margin-bottom: 10px !important; }
.tfqb-sheet.tq .tq-parties td { padding-bottom: 10px; }
.tfqb-sheet.tq .tq-summary td { padding: 9px 14px; }
.tfqb-sheet.tq .tq-table tbody td { padding: 4px 0; }
.tfqb-sheet.tq .tq-table th { padding: 2px 0 4px; }
.tfqb-sheet.tq .tq-table .tq-total td { padding: 5px 0 1px; }
.tfqb-sheet.tq .tq-table .tq-subtotal td { padding: 4px 0 1px; }
.tfqb-sheet.tq .tq-table { margin-bottom: 9px !important; }
.tfqb-sheet.tq .tq-included { padding: 7px 14px 6px; }
.tfqb-sheet.tq .tq-inc-item { margin: 0 0 3px; }
';
    return $faces . $css . $pdf;
}

/**
 * dompdf spaces lines about 1.3x wider than browsers do with these fonts
 * (it multiplies line-height by the font's own line height). Divide every
 * unitless line-height so the PDF matches the screen.
 */
function tfqb_pdf_line_heights(string $css): string {
    return (string)preg_replace_callback('/line-height\s*:\s*([0-9.]+)\s*(;|\}|!)/i', static function ($m) {
        return 'line-height: ' . round((float)$m[1] / 1.3, 3) . $m[2];
    }, $css);
}

/**
 * Swap image URLs for embedded data (dompdf never fetches URLs here).
 * Handles the site's uploads folder and anything inside IvyWeb.
 */
function tfqb_pdf_embed_images(string $html): string {
    $uploads = wp_upload_dir(null, false);
    $map = [];
    if (!empty($uploads['baseurl'])) {
        $map[$uploads['baseurl']] = $uploads['basedir'];
        $map[set_url_scheme($uploads['baseurl'], 'http')] = $uploads['basedir'];
        $map[set_url_scheme($uploads['baseurl'], 'https')] = $uploads['basedir'];
    }
    if (defined('IVYWEB_URL') && defined('IVYWEB_PATH')) {
        $map[IVYWEB_URL] = IVYWEB_PATH;
        $map[set_url_scheme(IVYWEB_URL, 'http')] = IVYWEB_PATH;
        $map[set_url_scheme(IVYWEB_URL, 'https')] = IVYWEB_PATH;
    }
    $map[TFQB_URL] = TFQB_DIR;
    return (string)preg_replace_callback('/(<img\b[^>]*\bsrc=)(["\'])([^"\']+)\2/i', static function ($m) use ($map) {
        $url = html_entity_decode($m[3], ENT_QUOTES);
        if (str_starts_with($url, 'data:')) {
            return $m[0];
        }
        $url = preg_replace('/[?#].*$/', '', $url);
        foreach ($map as $base => $dir) {
            $base = rtrim((string)$base, '/');
            if ($base !== '' && str_starts_with($url, $base . '/')) {
                $path = rtrim((string)$dir, '/\\') . '/' . rawurldecode(substr($url, strlen($base) + 1));
                if (is_readable($path) && !str_contains($path, '..')) {
                    [$type, $bytes] = tfqb_pdf_image_data($path);
                    return $bytes === '' ? $m[1] . $m[2] . $m[2]
                        : $m[1] . $m[2] . 'data:' . $type . ';base64,' . base64_encode($bytes) . $m[2];
                }
            }
        }
        return $m[1] . $m[2] . $m[2]; // unknown image: leave it out rather than fetch it
    }, $html);
}

/**
 * Image bytes dompdf can use. dompdf needs PHP's GD extension for PNG files
 * (JPEGs work without it). When GD is missing, a PNG is turned into a JPEG
 * with Imagick if the server has it; failing that, the quote logo uses the
 * bundled copy assets/pdf-logo.jpg (the Trash Flow logo with address).
 *
 * @return array{0:string,1:string} [mime type, bytes] — bytes '' = leave the image out
 */
function tfqb_pdf_image_data(string $path): array {
    $type = wp_check_filetype($path)['type'] ?: 'image/png';
    $bytes = (string)file_get_contents($path);
    if ($type !== 'image/png' || function_exists('imagecreatefrompng')) {
        return [$type, $bytes];
    }
    if (class_exists('Imagick')) {
        try {
            $im = new \Imagick();
            $im->readImageBlob($bytes);
            $im->setImageBackgroundColor('white');
            $im = $im->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(92);
            return ['image/jpeg', (string)$im->getImageBlob()];
        } catch (\Throwable $e) {
            // fall through to the bundled logo
        }
    }
    $fallback = TFQB_DIR . 'assets/pdf-logo.jpg';
    return is_readable($fallback) ? ['image/jpeg', (string)file_get_contents($fallback)] : ['', ''];
}

/** Wrap body HTML in a document with the sheet styles (+ any extra CSS) for dompdf. */
function tfqb_pdf_document(string $bodyHtml, string $title, string $extraCss = ''): string {
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . esc_html($title) . '</title>'
        . '<style>' . tfqb_pdf_sheet_css() . $extraCss . '</style></head><body>'
        . tfqb_pdf_embed_images($bodyHtml) . '</body></html>';
}

/** File name Windows/Mac accept: "Jeff's Junk - Trash Flow Quote TF-261208-67695.pdf". */
function tfqb_pdf_filename(string $business, string $kind, string $number = ''): string {
    $name = trim(($business !== '' ? $business : 'Customer') . ' - Trash Flow ' . $kind . ($number !== '' ? ' ' . $number : ''));
    $name = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/', '', $name);
    $name = trim(preg_replace('/\s+/', ' ', (string)$name), ' .');
    return ($name !== '' ? mb_substr($name, 0, 150) : 'Trash Flow ' . $kind) . '.pdf';
}

/** Send PDF bytes to the browser and stop: a download, or $inline to show it in the page (preview). */
function tfqb_pdf_send_download(string $bytes, string $filename, bool $inline = false): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    nocache_headers();
    // Plain name only. (The encoded "filename*" form made some browsers save
    // the name with %20 in place of spaces.) Accents become plain letters.
    $name = function_exists('remove_accents') ? remove_accents($filename) : $filename;
    $name = trim((string)preg_replace('/[^\x20-\x7E]/', '', str_replace(['"', '%'], '', $name)));
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . ($name !== '' && $name !== '.pdf' ? $name : 'Trash Flow.pdf') . '"');
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    echo $bytes; // phpcs:ignore -- binary PDF
    exit;
}

/** PDF bytes for a saved quote record (from tfqb_get_quote). @throws \Throwable */
function tfqb_quote_pdf(array $rec): string {
    $meta = $rec['meta'];
    $title = tfqb_pdf_filename((string)($meta['business_name'] ?? ''), 'Quote', (string)($meta['quote_no'] ?? ''));
    return tfqb_pdf_render(tfqb_pdf_document(tfqb_render_quote_html($meta, $rec['quote'], $rec['status']), substr($title, 0, -4)));
}

function tfqb_quote_pdf_filename(array $rec): string {
    return tfqb_pdf_filename((string)($rec['meta']['business_name'] ?? ''), 'Quote', (string)($rec['meta']['quote_no'] ?? ''));
}

/**
 * Write PDF bytes to a private temp folder for an email attachment.
 * Returns the file path; call tfqb_pdf_temp_cleanup() after sending.
 */
function tfqb_pdf_temp_file(string $bytes, string $filename): string {
    $dir = trailingslashit(wp_upload_dir()['basedir']) . 'tfqb-send/' . wp_generate_password(16, false);
    if (!wp_mkdir_p($dir)) {
        throw new \RuntimeException('Could not create a temporary file for the attachment.');
    }
    $file = $dir . '/' . $filename;
    if (file_put_contents($file, $bytes) === false) {
        throw new \RuntimeException('Could not write the PDF attachment.');
    }
    return $file;
}

function tfqb_pdf_temp_cleanup(string $file): void {
    if ($file !== '' && str_contains($file, '/tfqb-send/')) {
        @unlink($file);
        @rmdir(dirname($file));
    }
}

/**
 * Fallback only: a print-ready page that opens the browser's print dialog
 * (what "Download PDF" did before the PDF library was added).
 */
function tfqb_print_page_html(array $meta, array $quote, string $status, string $notice = ''): string {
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
  .tq-notice { max-width: 816px; margin: 16px auto 0; padding: 10px 14px; border-radius: 6px; background: #fef3c7; color: #92400e; font: 14px/1.4 "Segoe UI", Arial, sans-serif; }
  .tq-wrap { max-width: 816px; margin: 0 auto 30px; }
  .tq-wrap .tfqb-sheet.tq { margin: 0; }
  @page { size: letter; margin: .45in 0 .4in; }
  @page :first { margin-top: 0; }
  @media print {
    html, body { background: #fff; }
    .tq-toolbar, .tq-notice { display: none; }
    .tq-wrap { max-width: none; margin: 0; }
    .tq-wrap .tfqb-sheet.tq .tq-page { padding: .4in .55in 0; }
  }
</style>
</head>
<body>
  <?php if ($notice !== ''): ?><div class="tq-notice"><?php echo esc_html($notice); ?></div><?php endif; ?>
  <div class="tq-toolbar">
    <button type="button" onclick="window.print()">Save as PDF</button>
    <span>In the print window, set <strong>Destination</strong> to <strong>Save as PDF</strong>.</span>
  </div>
  <div class="tq-wrap">
    <?php echo tfqb_render_quote_html($meta, $quote, $status); // phpcs:ignore -- escaped inside ?>
  </div>
</body>
</html>
    <?php
    return (string)ob_get_clean();
}
