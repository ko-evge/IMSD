<?php
/**
 * Discount Register — реестр уценок/переоценок (kd_op=9) за период.
 *
 * Как и Correction — внутреннее действие на складе, поставщика/получателя
 * тут по смыслу нет — верхняя группировка и фильтр по СКЛАДУ, не по компании.
 *
 * Параметры: date_from, date_to, mode=short|full, group_by=none|warehouse, nm_sk.
 *
 * Обе цены (см. память operation_data_model — универсальная схема "цена
 * ДО/цена ПОСЛЕ" у любой операции): для уценки/переоценки sm_op = New price
 * (новая цена, введённая пользователем), sm_op1 = Old price (прежняя цена,
 * см. DokRasDialog.js discount-режим). Показываем ОБЕ.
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

$where = "o.kd_op = '9' AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') {$qf['sql']}";
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }
if ($kd_pd) { $where .= " AND sk.kd_pd = ?"; $params[] = $kd_pd; }

$stmt = $conn->prepare("
    SELECT o.nm_zpd, d.kd_dk, d.dt_dk, o.kol_op, o.sm_op, o.sm_op1,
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
$template = file_get_contents(__DIR__ . '/discount_register.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Discount Register'), 'UTF-8'),
    '{$tr_docnum}'   => tr($L, 'Doc #'),
    '{$tr_date}'     => tr($L, 'Date'),
    '{$tr_warehouse}'=> tr($L, 'Warehouse'),
    '{$tr_qty}'      => tr($L, 'Qty'),
    '{$tr_priceold}' => tr($L, 'Old price'),
    '{$tr_pricenew}' => tr($L, 'New price'),
    '{$tr_amtold}'   => tr($L, 'Old Amount'),
    '{$tr_amtnew}'   => tr($L, 'New Amount'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_code}'     => tr($L, 'Code'),
    '{$tr_item}'     => tr($L, 'Item'),
    '{$tr_total}'    => tr($L, 'Total'),
    '{$tr_subtotal}' => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_documents}'  => tr($L, 'Documents'),
    '{$tr_lines}'      => tr($L, 'Lines'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
if (($_REQUEST['debug'] ?? '') === '1') $gen->enableDebugRemainingSpace(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
$pageQty = 0.0; $pageAmountOld = 0.0; $pageAmountNew = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageAmountOld, &$pageAmountNew) {
    if ($pageQty > 0 || $pageAmountOld > 0 || $pageAmountNew > 0) {
        echo $gen->renderBlock('page_footer', [
            'kol_op' => $pageQty, 'amount_old' => $pageAmountOld, 'amount_new' => $pageAmountNew,
        ]);
    }
    $pageQty = 0.0; $pageAmountOld = 0.0; $pageAmountNew = 0.0;
}, 'page_footer');
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>DISCOUNT REGISTER</title>'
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

$grandQty = 0.0; $grandAmountOld = 0.0; $grandAmountNew = 0.0; $docCount = 0; $lineCount = 0;
$curGroup = null; $curDoc = null; $docDate = ''; $docWarehouse = '';
$docQty = 0.0; $docAmountOld = 0.0; $docAmountNew = 0.0; $lineN = 0;
$groupQty = 0.0; $groupAmountOld = 0.0; $groupAmountNew = 0.0;

$flushDoc = function () use ($gen, $mode, &$curDoc, &$docDate, &$docWarehouse, &$docQty, &$docAmountOld, &$docAmountNew, &$groupQty, &$groupAmountOld, &$groupAmountNew, &$grandQty, &$grandAmountOld, &$grandAmountNew, &$docCount, &$pageQty, &$pageAmountOld, &$pageAmountNew) {
    if ($curDoc === null) return;
    if ($mode !== 'totals') {
        $gen->rowNumber++;
    $gen->print($mode === 'short' ? 'doc_short' : 'doc_subtotal', [
        'kd_dk' => $curDoc, 'dt_dk' => $docDate, 'sk_name' => $docWarehouse,
        'kol_op' => $docQty, 'amount_old' => $docAmountOld, 'amount_new' => $docAmountNew,
    ]);
    }
    if ($mode !== 'full') {
        $pageQty += $docQty; $pageAmountOld += $docAmountOld; $pageAmountNew += $docAmountNew;
    }
    $groupQty += $docQty; $groupAmountOld += $docAmountOld; $groupAmountNew += $docAmountNew;
    $grandQty += $docQty; $grandAmountOld += $docAmountOld; $grandAmountNew += $docAmountNew;
    $docCount++;
};

$flushGroup = function () use ($gen, $groupBy, &$curGroup, &$groupQty, &$groupAmountOld, &$groupAmountNew) {
    if ($groupBy === 'none' || $curGroup === null) return;
    if ($gen->hasBlock('group_subtotal')) {
        $gen->print('group_subtotal', ['group_name' => $curGroup ?: '—', 'kol_op' => $groupQty, 'amount_old' => $groupAmountOld, 'amount_new' => $groupAmountNew]);
    }
    $groupQty = 0.0; $groupAmountOld = 0.0; $groupAmountNew = 0.0;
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
        $docQty = 0.0; $docAmountOld = 0.0; $docAmountNew = 0.0; $lineN = 0;
        if ($mode === 'full' && $gen->hasBlock('doc_header')) {
            $gen->print('doc_header', ['kd_dk' => $curDoc, 'dt_dk' => $docDate, 'sk_name' => $docWarehouse]);
        }
    }

    // Discount (kd_op=9): sm_op = New price, sm_op1 = Old price (см. DokRasDialog.js discount-режим) —
    // обратный порядок относительно приход/расход, где sm_op идёт первым по смыслу "до".
    $priceOld = (float)$row['sm_op1'];
    $priceNew = (float)$row['sm_op'];
    $qty = (float)$row['kol_op'];
    $amountOld = $qty * $priceOld;
    $amountNew = $qty * $priceNew;
    $docQty += $qty; $docAmountOld += $amountOld; $docAmountNew += $amountNew;
    $lineCount++;

    if ($mode === 'full') {
        $gen->rowNumber++;
        $gen->print('data', [
            'n' => ++$lineN, 'kd_st' => $row['kd_st'], 'nm_im' => $row['nm_im'],
            'kol_op' => $qty, 'price_old' => $priceOld, 'price_new' => $priceNew,
            'amount_old' => $amountOld, 'amount_new' => $amountNew,
        ]);
        $pageQty += $qty; $pageAmountOld += $amountOld; $pageAmountNew += $amountNew;
    }
}
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageAmountOld > 0 || $pageAmountNew > 0)) {
    echo $gen->renderBlock('page_footer', [
        'kol_op' => $pageQty, 'amount_old' => $pageAmountOld, 'amount_new' => $pageAmountNew,
    ]);
}
$flushDoc();
$flushGroup();

echo $gen->renderBlock($mode === 'full' ? 'endReport_full' : 'endReport_short', [
    'docs' => $docCount, 'lines' => $lineCount, 'kol_op' => $grandQty,
    'amount_old' => $grandAmountOld, 'amount_new' => $grandAmountNew,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
