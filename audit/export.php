<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../accounts/audit_functions.php';
start_session();
$user = require_login();
require_permission($user, 'audit.view');
try {
    $filters = audit_filters($_GET);
} catch (RuleViolation $e) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $e->getMessage();
    exit;
}
$result = audit_query(db(), $filters, 1, 100, false);
$autoload = __DIR__ . '/../vendor/autoload.php';
if (!is_file($autoload)) { throw new RuntimeException('PDF export dependency is missing. Run Composer install before using this report.'); }
require_once $autoload;
if (!class_exists(\Dompdf\Dompdf::class)) { throw new RuntimeException('The PDF export library is not available.'); }

$exportedAt = (new DateTimeImmutable('now', new DateTimeZone(APP_TIMEZONE)))->format('M j, Y g:i A');
$html = audit_report_html((string)$user['full_name'], $exportedAt, $result['rows'], $result['total']);
$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('isPhpEnabled', false);
$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$dompdf->stream('audit-history-' . date('Y-m-d') . '.pdf', ['Attachment' => true]);
exit;
