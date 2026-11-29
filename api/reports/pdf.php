<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/pdf_template.php';
require_once __DIR__ . '/../lib/pdf_filepdf.php';
require_once __DIR__ . '/../lib/ratelimit.php';
require_once __DIR__ . '/../lib/report_model.php';

/**
 * POST /api/reports/pdf.php  { model: <report model> }
 * Renders the one-page Board report to PDF using File_PDF when available.
 *
 * If File_PDF is not available (class not on the include path / not configured),
 * it returns the same report as a print-ready HTML document with a banner, so
 * the feature degrades gracefully. No browser automation is used.
 */
brig_apply_headers();
brig_require_method('POST');

if (!brig_counter_hit('pdf:' . brig_client_ip(), (int) (brig_config()['governor']['report_pdf_per_ip_per_hour'] ?? 20), 3600)) {
    brig_error('PDF rendering limit reached for this hour. Please try again later.', 429, 'pdf_rate_limited');
}

$body = brig_read_json_input(brig_request_limit('report', 1048576));
$model = $body['model'] ?? null;
if (!is_array($model)) {
    brig_error('A valid report model is required.', 400, 'invalid_model');
}
if (brig_validate_report_analysis_model($model) !== null) {
    brig_error('The report model is invalid or unsupported.', 400, 'invalid_model');
}

$safe = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($model['profile']['organisationLabel'] ?? 'board'))) ?: 'board';
$period = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) ($model['profile']['reportingPeriod'] ?? '')));
$filename = trim('ciso-board-report-' . $safe . '-' . $period, '-') . '.pdf';

$pdfBytes = brig_render_report_pdf_filepdf($model);
if (is_string($pdfBytes) && strlen($pdfBytes) > 4) {
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo $pdfBytes;
    exit;
}

// Fallback: printable HTML (browser Print -> Save as PDF). The styling class
// (.pdf-banner) lives in api/lib/print.css — the printable window inherits
// the site CSP, which forbids inline style="" attributes.
$html = brig_render_report_html($model);
$banner = '<div class="pdf-banner">'
    . 'File_PDF is not available on the server; showing the print-ready report. Use your browser Print &rarr; Save as PDF, '
    . 'or install the File_PDF class (or set pdf.file_pdf_path) to enable server-side PDF.</div>';
$htmlWithBanner = str_replace('<body>', '<body>' . $banner, $html);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
echo $htmlWithBanner;
