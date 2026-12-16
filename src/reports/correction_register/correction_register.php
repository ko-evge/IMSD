<?php
/**
 * Correction Register — реестр корректировок остатков (kd_op=7, pr_ch=70) за период.
 * Не путать с Manufacture (тот же kd_op=7, но pr_ch=71) — раньше этот отчёт
 * по ошибке смотрел на kd_op=9 (Discount), показывая чужие данные.
 *
 * Корректировка — внутреннее действие на складе, поставщика/получателя тут
 * по смыслу нет (в отличие от Sale/Receiving) — верхняя группировка и фильтр
 * по СКЛАДУ, не по компании.
 *
 * Параметры: date_from, date_to, mode=short|full, group_by=none|warehouse, nm_sk.
 *
 * Универсальная схема операции (см. память operation_data_model): для
 * Correction важнее КОЛИЧЕСТВО до/после (kol_op — сколько скорректировано,
 * kol_op1 — остаток на складе после корректировки), чем цена — это
 * исправление остатка, не денежная операция. Показываем оба количества
 * ПЛЮС обе цены (sm_op/sm_op1) для единообразия со всеми реестрами.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_query_helper.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? '2000-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['totals','short','full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';
$groupBy   = in_array($_REQUEST['group_by'] ?? 'none', ['none', 'warehouse', 'department'], true) ? ($_REQUEST['group_by'] ?? 'none') : 'none';
$nm_sk     = (int)($_REQUEST['nm_sk'] ?? 0);
$kd_pd     = (int)($_REQUEST['kd_pd'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 'o');

$orderGroup = match ($groupBy) { 'warehouse' => 'sk.im_sk', 'department' => 'pd.im_pd', default => '(SELECT 1)' };

$where = "o.kd_op = '7' AND d.pr_ch = 70 AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') {$qf['sql']}";
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }
if ($kd_pd) { $where .= " AND sk.kd_pd = ?"; $params[] = $kd_pd; }

$stmt = $conn->prepare("
    SELECT o.nm_zpd, d.kd_dk, d.dt_dk, o.kol_op, o.kol_op1, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS nm_im,
           COALESCE(o.kd_st, '') AS kd_st,
           COALESCE(sk.im_sk, '') AS sk_name,
           COALESCE(pd.im_pd, '') AS pd_name
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprim i  ON i.kd_im = o.kd_im
    LEFT JOIN sprsk sk ON sk.nm_sk = o.nm_sk
    LEFT JOIN sprpd pd ON pd.kd_pd = sk.kd_pd
    WHERE $where
    ORDER BY $orderGroup, o.dt_dk, o.nm_zpd, o.nm_zp
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Параметры отчёта — обязательно в шапку.
$filterParts = [];
if ($nm_sk) {
    $s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
    $filterParts[] = tr($L, 'Warehouse') . ': ' . ($s->fetchColumn() ?: "#$nm_sk");
}
if ($kd_pd) {
    $s = $conn->prepare("SELECT im_pd FROM sprpd WHERE kd_pd = ?"); $s->execute([$kd_pd]);
    $filterParts[] = tr($L, 'Department') . ': ' . ($s->fetchColumn() ?: "#$kd_pd");
}
if ($groupBy !== 'none') $filterParts[] = tr($L, 'Group By') . ': ' . tr($L, $groupBy === 'department' ? 'Department' : 'Warehouse');
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filterParts[] = tr($L, ['totals' => 'Totals only', 'short' => 'Documents', 'full' => 'Full'][$mode]);
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/correction_register.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Correction Register'), 'UTF-8'),
    '{$tr_docnum}'     => tr($L, 'Doc #'),
    '{$tr_date}'       => tr($L, 'Date'),
    '{$tr_warehouse}'  => tr($L, 'Warehouse'),
    '{$tr_qty_before}' => tr($L, 'Qty (before)'),
    '{$tr_qty_after}'  => tr($L, 'Qty (after)'),
    '{$tr_amt_before}' => tr($L, 'Amount (before)'),
    '{$tr_amt_after}'  => tr($L, 'Amount (after)'),
    '{$tr_num}'        => tr($L, '#'),
    '{$tr_code}'       => tr($L, 'Code'),
    '{$tr_item}'       => tr($L, 'Item'),
    '{$tr_price_before}' => tr($L, 'Price (before)'),
    '{$tr_price_after}'  => tr($L, 'Price (after)'),
    '{$tr_total}'      => tr($L, 'Total'),
    '{$tr_subtotal}'   => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_documents}'  => tr($L, 'Documents'),
    '{$tr_lines}'      => tr($L, 'Lines'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
if (($_REQUEST['debug'] ?? '') === '1') $gen->enableDebugRemainingSpace(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
$pageQty = 0.0; $pageQtyAfter = 0.0; $pageAmountBefore = 0.0; $pageAmountAfter = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageQtyAfter, &$pageAmountBefore, &$pageAmountAfter) {
    if ($pageQty > 0 || $pageQtyAfter > 0 || $pageAmountBefore > 0 || $pageAmountAfter > 0) {
        echo $gen->renderBlock('page_footer', [
            'kol_op' => $pageQty, 'kol_op1' => $pageQtyAfter,
            'amount_before' => $pageAmountBefore, 'amount_after' => $pageAmountAfter,
        ]);
    }
    $pageQty = 0.0; $pageQtyAfter = 0.0; $pageAmountBefore = 0.0; $pageAmountAfter = 0.0;
}, 'page_footer');
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>CORRECTION REGISTER</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{@page{size:A4;margin:0}body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
if ($mode === 'short') echo $gen->renderBlock('colheads_short', []);
elseif ($mode === 'full') echo $gen->renderBlock('colheads_full', []);

$grandQty = 0.0; $grandQtyAfter = 0.0; $grandAmountBefore = 0.0; $grandAmountAfter = 0.0; $docCount = 0; $lineCount = 0;
$curGroup = null; $curDoc = null; $docDate = ''; $docWarehouse = '';
$docQty = 0.0; $docQtyAfter = 0.0; $docAmountBefore = 0.0; $docAmountAfter = 0.0; $lineN = 0;
$groupQty = 0.0; $groupQtyAfter = 0.0; $groupAmountBefore = 0.0; $groupAmountAfter = 0.0;

$flushDoc = function () use ($gen, $mode, &$curDoc, &$docDate, &$docWarehouse, &$docQty, &$docQtyAfter, &$docAmountBefore, &$docAmountAfter, &$groupQty, &$groupQtyAfter, &$groupAmountBefore, &$groupAmountAfter, &$grandQty, &$grandQtyAfter, &$grandAmountBefore, &$grandAmountAfter, &$docCount, &$pageQty, &$pageQtyAfter, &$pageAmountBefore, &$pageAmountAfter) {
    if ($curDoc === null) return;
    if ($mode !== 'totals') {
        $gen->rowNumber++;
    $gen->print($mode === 'short' ? 'doc_short' : 'doc_subtotal', [
        'kd_dk' => $curDoc, 'dt_dk' => $docDate, 'sk_name' => $docWarehouse,
        'kol_op' => $docQty, 'kol_op1' => $docQtyAfter, 'amount_before' => $docAmountBefore, 'amount_after' => $docAmountAfter,
    ]);
    }
    if ($mode !== 'full') {
        $pageQty += $docQty; $pageQtyAfter += $docQtyAfter; $pageAmountBefore += $docAmountBefore; $pageAmountAfter += $docAmountAfter;
    }
    $groupQty += $docQty; $groupQtyAfter += $docQtyAfter; $groupAmountBefore += $docAmountBefore; $groupAmountAfter += $docAmountAfter;
    $grandQty += $docQty; $grandQtyAfter += $docQtyAfter; $grandAmountBefore += $docAmountBefore; $grandAmountAfter += $docAmountAfter;
    $docCount++;
};

$flushGroup = function () use ($gen, $mode, $groupBy, &$curGroup, &$groupQty, &$groupQtyAfter, &$groupAmountBefore, &$groupAmountAfter) {
    if ($groupBy === 'none' || $curGroup === null) return;
    $gsBlock = $mode === 'full' ? 'group_subtotal' : 'group_subtotal_short';   // ширины колонок короткого и полного режима разные
    if ($gen->hasBlock($gsBlock)) {
        $gen->print($gsBlock, ['group_name' => $curGroup ?: '—', 'kol_op' => $groupQty, 'kol_op1' => $groupQtyAfter, 'amount_before' => $groupAmountBefore, 'amount_after' => $groupAmountAfter]);
    }
    $groupQty = 0.0; $groupQtyAfter = 0.0; $groupAmountBefore = 0.0; $groupAmountAfter = 0.0;
};

foreach ($rows as $row) {
    $groupKey = match ($groupBy) { 'warehouse' => ($row['sk_name'] ?: '—'), 'department' => ($row['pd_name'] ?: '—'), default => null };
    if ($groupBy !== 'none' && $groupKey !== $curGroup) {
        $flushDoc(); $curDoc = null;
        $flushGroup();
        $curGroup = $groupKey;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curGroup]);
    }

    if ($row['kd_dk'] !== $curDoc) {
        $flushDoc();
        $curDoc = $row['kd_dk']; $docDate = $row['dt_dk']; $docWarehouse = $row['sk_name'];
        $docQty = 0.0; $docQtyAfter = 0.0; $docAmountBefore = 0.0; $docAmountAfter = 0.0; $lineN = 0;
        if ($mode === 'full' && $gen->hasBlock('doc_header')) {
            $gen->print('doc_header', ['kd_dk' => $curDoc, 'dt_dk' => $docDate, 'sk_name' => $docWarehouse]);
        }
    }

    $priceBefore = (float)$row['sm_op'];
    $priceAfter  = (float)$row['sm_op1'];
    $qty = (float)$row['kol_op'];
    $qtyAfter = (float)$row['kol_op1'];
    $amountBefore = $qty * $priceBefore;
    $amountAfter  = $qty * $priceAfter;
    $docQty += $qty; $docQtyAfter += $qtyAfter; $docAmountBefore += $amountBefore; $docAmountAfter += $amountAfter;
    $lineCount++;

    if ($mode === 'full') {
        $gen->rowNumber++;
        $gen->print('data', [
            'n' => ++$lineN, 'kd_st' => $row['kd_st'], 'nm_im' => $row['nm_im'],
            'kol_op' => $qty, 'kol_op1' => $qtyAfter, 'price_before' => $priceBefore, 'price_after' => $priceAfter,
            'amount_before' => $amountBefore, 'amount_after' => $amountAfter,
        ]);
        $pageQty += $qty; $pageQtyAfter += $qtyAfter; $pageAmountBefore += $amountBefore; $pageAmountAfter += $amountAfter;
    }
}
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageQtyAfter > 0 || $pageAmountBefore > 0 || $pageAmountAfter > 0)) {
    echo $gen->renderBlock('page_footer', [
        'kol_op' => $pageQty, 'kol_op1' => $pageQtyAfter,
        'amount_before' => $pageAmountBefore, 'amount_after' => $pageAmountAfter,
    ]);
}
$flushDoc();
$flushGroup();

echo $gen->renderBlock($mode === 'full' ? 'endReport_full' : 'endReport_short', [
    'docs' => $docCount, 'lines' => $lineCount, 'kol_op' => $grandQty, 'kol_op1' => $grandQtyAfter,
    'amount_before' => $grandAmountBefore, 'amount_after' => $grandAmountAfter,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
