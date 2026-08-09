<?php
/**
 * Service Operation — дополнительные услуги документа (ms_sum, pr_sum=0).
 * См. sprsm (виды услуг) — ms_opr не хранит услуги, только складские операции.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zpd = (int)($_REQUEST['nm_zpd'] ?? 0);
if (!$nm_zpd) report_fail(400, 'nm_zpd required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT d.kd_dk, d.dt_dk, d.nm_zak, d.text,
           COALESCE(ps.im_ps, '') AS customer
    FROM ms_dok d
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

$stmt = $conn->prepare("
    SELECT s.sm_op, s.text,
           COALESCE(sm.im_sm, '') AS description
    FROM ms_sum s
    LEFT JOIN sprsm sm ON sm.kd_sm = s.kd_sm
    WHERE s.nm_zpd = ? AND s.pr_sum = 0
      AND (s.pr_dl IS NULL OR s.pr_dl != '1')
    ORDER BY s.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/service_operation.html');
$template = strtr($template, [
    '{$tr_title}'   => mb_strtoupper(tr($L, 'Service Operation'), 'UTF-8'),
    '{$tr_docnum}'  => tr($L, 'Document #'),
    '{$tr_date}'    => tr($L, 'Date'),
    '{$tr_company}' => tr($L, 'Company'),
    '{$tr_ordernum}'=> tr($L, 'Order #'),
    '{$tr_comment}' => tr($L, 'Comment'),
    '{$tr_num}'     => tr($L, '#'),
    '{$tr_service}' => tr($L, 'Service'),
    '{$tr_note}'    => tr($L, 'Note'),
    '{$tr_amount}'  => tr($L, 'Amount'),
    '{$tr_total}'   => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Service Operation ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'customer' => $doc['customer'], 'order_num' => $doc['nm_zak'] ?? '',
    'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $gen->print('data', [
        'description' => $line['description'],
        'note'        => $line['text'] ?? '',
        'amount'      => (float)$line['sm_op'],
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
