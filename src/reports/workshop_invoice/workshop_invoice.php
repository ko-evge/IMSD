<?php
/**
 * Workshop Invoice — простой инвойс по документу производства (kd_op=7, pr_ch=71).
 * Изначально — только "пришло / ушло" (Qty In/Out), без цен и расчётов;
 * подробный расчёт себестоимости был только в reports/workshop_cost_matrix.
 *
 * 2026-07: добавлены Component cost / Charges / Total Full (см. ниже) — по
 * прямому запросу пользователя, который явно отметил, что это противоречит
 * исходной идее "без цен" ("если в документе нет цен, то и итога не может
 * быть, но оставим так"). Решение сознательно оставлено как есть — не
 * пытаться снова "починить" эту непоследовательность без нового запроса.
 *
 * Total quantity (из endReport) — это СУММА КОЛИЧЕСТВ (шт/кг/...), не денег;
 * реальная сумма в валюте — Component cost + Charges = Total Full. Их нельзя
 * складывать друг с другом (Qty и Cost — разные величины) — отсюда и была
 * путаница "700+500=1200, а получили 2460" (на самом деле 1960+500=2460,
 * просто Component cost нигде не показывался).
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
    SELECT d.kd_dk, d.dt_dk, d.text,
           COALESCE(sk.im_sk, '') AS warehouse
    FROM ms_dok d
    LEFT JOIN sprsk sk ON sk.nm_sk = d.nm_sk
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

$stmt = $conn->prepare("
    SELECT o.kd_st, o.ed_iz, o.kol_op, o.pr_op,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.pr_op DESC, o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$chargesStmt = $conn->prepare("
    SELECT COALESCE(SUM(sm_op), 0) FROM ms_sum
    WHERE nm_zpd = ? AND pr_sum = 0 AND (pr_dl IS NULL OR pr_dl != '1')
");
$chargesStmt->execute([$nm_zpd]);
$charges = (float)$chargesStmt->fetchColumn();

// Total Full — полная себестоимость партии (компоненты + Charges), та же
// сумма, что и TOTAL COST в reports/workshop_cost_matrix — оба отчёта
// должны сходиться, иначе цифры по одному документу расходятся между печатными формами.
$componentCostStmt = $conn->prepare("
    SELECT COALESCE(SUM(kol_op * sm_op1), 0) FROM ms_opr
    WHERE nm_zpd = ? AND pr_op = '-' AND (pr_dl IS NULL OR pr_dl != '1')
      AND kd_st NOT IN ('Delete', 'Not found')
");
$componentCostStmt->execute([$nm_zpd]);
$componentCost = (float)$componentCostStmt->fetchColumn();
$totalFull = $componentCost + $charges;

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/workshop_invoice.html');
$template = strtr($template, [
    '{$tr_title}'           => mb_strtoupper(tr($L, 'Workshop Invoice'), 'UTF-8'),
    '{$tr_docnum}'          => tr($L, 'Document #'),
    '{$tr_date}'            => tr($L, 'Date'),
    '{$tr_warehouse}'       => tr($L, 'Warehouse'),
    '{$tr_comment}'         => tr($L, 'Comment'),
    '{$tr_num}'             => tr($L, '#'),
    '{$tr_part}'            => tr($L, 'Part #'),
    '{$tr_description}'     => tr($L, 'Description'),
    '{$tr_unit}'            => tr($L, 'Unit'),
    '{$tr_in}'              => tr($L, 'In'),
    '{$tr_out}'             => tr($L, 'Out'),
    '{$tr_total_qty}'       => tr($L, 'Total quantity'),
    '{$tr_component_cost}'  => tr($L, 'Component cost'),
    '{$tr_charges}'         => tr($L, 'Charges (labor/services)'),
    '{$tr_total_full}'      => tr($L, 'Total Full (components + charges)'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Workshop Invoice ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'warehouse' => $doc['warehouse'], 'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $qty = (float)$line['kol_op'];
    // Зебра — каждая строка данных рендерится отдельной <table> (см.
    // setBlockTables(true) выше), поэтому CSS nth-child не сработает
    // (строки не сиблинги в одной таблице): цвет передаётся построчно.
    $rowbg = $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '';
    $gen->print('data', [
        'part_no'     => $line['kd_st'] ?: '',
        'description' => $line['description'],
        'ed_iz'       => $line['ed_iz'] ?: '',
        'qty_in'      => $line['pr_op'] === '+' ? $qty : 0,
        'qty_out'     => $line['pr_op'] === '-' ? $qty : 0,
        'rowbg'       => $rowbg,
    ]);
}

echo $gen->renderBlock('endReport', []);
// "Total quantity" выше — сумма количеств (шт/кг/...), не денег; отдельно
// показываем реальную стоимость компонентов, иначе Component cost+Charges=
// Total Full не сходится на глаз (Qty и Cost — разные величины, их нельзя
// складывать, хотя оба фигурируют в отчёте).
if ($componentCost > 0) {
    echo $gen->renderBlock('component_cost_line', ['component_cost' => $componentCost]);
}
if ($charges > 0) {
    echo $gen->renderBlock('charges_line', ['charges' => $charges]);
}
if ($componentCost > 0 || $charges > 0) {
    echo $gen->renderBlock('total_full_line', ['total_full' => $totalFull]);
}
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
