<?php
/**
 * Debt Report — отчёт по задолженностям на дату.
 *
 * Для каждой компании из sprps.sm_os (текущее сальдо):
 *   sm_os > 0 → они должны нам (They Owe Us)
 *   sm_os < 0 → мы должны им (We Owe Them)
 *   Net = sm_os
 *
 * Показывает только компании с ненулевым балансом.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$report_date = $_REQUEST['report_date'] ?? date('Y-m-d');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT ps.kd_ps, ps.im_ps, COALESCE(ps.sm_os, 0) AS sm_os
    FROM sprps ps
    WHERE (ps.pr_dl IS NULL OR ps.pr_dl != '1')
      AND COALESCE(ps.sm_os, 0) != 0
    ORDER BY ps.im_ps
");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/debt_report.html');
$template = strtr($template, [
    '{$tr_title}'   => mb_strtoupper(tr($L, 'Debt Report'), 'UTF-8'),
    '{$tr_asof}'    => tr($L, 'as of'),
    '{$tr_company}' => tr($L, 'Company'),
    '{$tr_theyowe}' => tr($L, 'They Owe Us'),
    '{$tr_weowe}'   => tr($L, 'We Owe Them'),
    '{$tr_net}'     => tr($L, 'Net Balance'),
    '{$tr_total}'   => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Debt Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'report_date' => $report_date,
]);
echo $gen->renderBlock('colheads', []);
foreach ($rows as $row) {
    $gen->rowNumber++;
    $sm = round((float)$row['sm_os'], 2);
    $gen->print('data', [
        'ps_name'  => $row['im_ps'],
        'they_owe' => $sm > 0 ? $sm : 0,
        'we_owe'   => $sm < 0 ? abs($sm) : 0,
        'net'      => $sm,
    ]);
}
echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
