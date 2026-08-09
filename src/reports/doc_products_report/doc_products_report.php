<?php
/**
 * Document Products Report (FmQRObp) — изделия в документах за период.
 * Какие изделия были привязаны к документам (ms_obp).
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
    SELECT d.kd_dk, d.dt_dk,
           COALESCE(i.im_tb, '') AS nm_im,
           p.kl_iz, p.st_izs,
           COALESCE(ps.im_ps, '') AS ps_name
    FROM ms_obp p
    JOIN ms_dok d ON d.nm_zp = p.nm_zpd
    LEFT JOIN sprim i ON i.kd_im = p.kd_im
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    WHERE d.dt_dk BETWEEN ? AND ?
      AND (p.pr_dl IS NULL OR p.pr_dl != '1')
    ORDER BY d.dt_dk, d.kd_dk
");
$stmt->execute([$date_from, $date_to]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$htmlFile = __DIR__ . '/doc_products_report.html';
if (!file_exists($htmlFile)) {
    $html = file_get_contents(__DIR__ . '/../receiving_register/receiving_register.html');
    $html = str_replace('RECEIVING REGISTER', 'DOCUMENT PRODUCTS REPORT', $html);
    $html = str_replace('Supplier', 'Company', $html);
    file_put_contents($htmlFile, $html);
}
// tr_* заголовки/подписи статичны на весь рендер отчёта (не per-row), а
// onStartPage авто-повторяет блок colheads БЕЗ vars — подставляем перевод
// строковой заменой ДО компиляции шаблона, а не через renderBlock-данные.
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    'DOCUMENT PRODUCTS REPORT' => mb_strtoupper(tr($L, 'Document Products Report'), 'UTF-8'),
    '>Doc #<'    => '>' . tr($L, 'Doc #') . '<',
    '>Date<'     => '>' . tr($L, 'Date') . '<',
    '>Item<'     => '>' . tr($L, 'Item') . '<',
    '>Qty<'      => '>' . tr($L, 'Qty') . '<',
    '>Amount<'   => '>' . tr($L, 'Amount') . '<',
    '>Company<'  => '>' . tr($L, 'Company') . '<',
    '>Total:<'   => '>' . tr($L, 'Total') . ':<',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Document Products</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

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
    $gen->print('data', [
        'kd_dk' => $row['kd_dk'], 'dt_dk' => $row['dt_dk'],
        'nm_im' => $row['nm_im'],
        'kol_op' => (float)$row['kl_iz'],
        'amount' => round((float)$row['kl_iz'] * (float)$row['st_izs'], 2),
        'ps_name' => $row['ps_name'],
    ]);
}
echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
