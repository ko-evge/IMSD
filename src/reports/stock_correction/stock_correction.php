<?php
/**
 * Stock Correction — печатная форма документа корректировки (kd_op=7, pr_ch=70).
 * Не путать с reports/correction (тот привязан к kd_op=9, Discount).
 *
 * Показывает "было / стало" по количеству и цене на каждую позицию —
 * ровно то, что хранит строка (kol_op/kol_op1, sm_op/sm_op1, см.
 * database/correction.php) — плюс кто и когда провёл документ.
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
    SELECT d.kd_dk, d.dt_dk, d.dt_ob, d.text, d.pr_us,
           COALESCE(sk.im_sk, '') AS warehouse,
           COALESCE(u.im_p, '') AS corrected_by
    FROM ms_dok d
    LEFT JOIN sprsk sk ON sk.nm_sk = d.nm_sk
    LEFT JOIN sprus u  ON u.kd_p = d.pr_us
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

$stmt = $conn->prepare("
    SELECT o.kd_st, o.ed_iz, o.kol_op, o.kol_op1, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/stock_correction.html');
$template = strtr($template, [
    '{$tr_title}'        => mb_strtoupper(tr($L, 'Stock Correction'), 'UTF-8'),
    '{$tr_docnum}'       => tr($L, 'Document #'),
    '{$tr_date}'         => tr($L, 'Date'),
    '{$tr_warehouse}'    => tr($L, 'Warehouse'),
    '{$tr_processed}'    => tr($L, 'Processed'),
    '{$tr_correctedby}'  => tr($L, 'Corrected by'),
    '{$tr_comment}'      => tr($L, 'Comment'),
    '{$tr_partno}'       => tr($L, 'Part #'),
    '{$tr_description}'  => tr($L, 'Description'),
    '{$tr_unit}'         => tr($L, 'Unit'),
    '{$tr_qtybefore}'    => tr($L, 'Qty before'),
    '{$tr_qtyafter}'     => tr($L, 'Qty after'),
    '{$tr_pricebefore}'  => tr($L, 'Price before'),
    '{$tr_priceafter}'   => tr($L, 'Price after'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Stock Correction ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'warehouse' => $doc['warehouse'], 'comment' => $doc['text'] ?? '',
    'corrected_by' => $doc['corrected_by'] ?: '', 'processed_date' => $doc['dt_ob'] ?: '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $gen->print('data', [
        'part_no'     => $line['kd_st'] ?: '',
        'description' => $line['description'],
        'ed_iz'       => $line['ed_iz'] ?: '',
        'qty_before'  => (float)$line['kol_op'],
        'qty_after'   => (float)$line['kol_op1'],
        'price_before'=> (float)$line['sm_op'],
        'price_after' => (float)$line['sm_op1'],
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
