<?php
/**
 * Income Report — отчёт о доходах за период.
 * Прибыль = цена продажи (sm_op) - себестоимость партии (sm_op1) по каждому товару
 * (для kd_op=2/5 sm_op — цена продажи, sm_op1 — себестоимость; см. docs/database/db_fields.md).
 * Только расходные документы (kd_op=2/5), обработанные (st_dk=0).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? '2000-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT o.kd_im,
           COALESCE(i.im_tb, '') AS nm_im,
           SUM(o.kol_op * o.sm_op1) AS cost,
           SUM(o.kol_op * o.sm_op) AS revenue
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.kd_op IN ('2','5') AND o.pr_op = '-' AND o.st_dk = '0'
      AND o.dt_dk BETWEEN ? AND ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND (d.ou_sk IS NULL OR d.ou_sk = 0)   -- без перемещений между складами (A4-05)
      AND o.kd_st NOT IN ('Delete','Not found')
    GROUP BY o.kd_im, i.im_tb
    HAVING cost > 0 OR revenue > 0
    ORDER BY i.im_tb
");
$stmt->execute([$date_from, $date_to]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки статичны на весь рендер, а onStartPage авто-повторяет
// colheads БЕЗ vars — переводим строковой заменой ДО компиляции шаблона
// (см. inventory.php).
$template = file_get_contents(__DIR__ . '/income_report.html');
$template = strtr($template, [
    '{$tr_title}'   => mb_strtoupper(tr($L, 'Income Report'), 'UTF-8'),
    '{$tr_item}'    => tr($L, 'Item'),
    '{$tr_cost}'    => tr($L, 'Cost (Buy)'),
    '{$tr_revenue}' => tr($L, 'Revenue (Sell)'),
    '{$tr_profit}'  => tr($L, 'Profit'),
    '{$tr_total}'   => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Income Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to,
]);
echo $gen->renderBlock('colheads', []);
foreach ($rows as $row) {
    $gen->rowNumber++;
    $cost = round((float)$row['cost'], 2);
    $revenue = round((float)$row['revenue'], 2);
    $gen->print('data', [
        'nm_im' => $row['nm_im'],
        'cost' => $cost, 'revenue' => $revenue,
        'profit' => $revenue - $cost,
    ]);
}
echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
