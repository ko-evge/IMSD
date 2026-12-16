<?php
/**
 * SALE REGISTER — реестр операций по кассе/банку (kd_op=3) за период.
 *
 * Три независимых уровня (см. общий паттерн реестров в проекте):
 *   group_by — верхняя группировка (none | company), опционально
 *   документ — ВСЕГДА, с промежуточным итогом
 *   строки операций — только в mode=full
 *
 * Параметры: date_from, date_to, mode=short|full, group_by=none|company.
 *
 * Обе цены (см. память operation_data_model — универсальная схема "цена
 * ДО/цена ПОСЛЕ" у любой операции): для продажи sm_op = цена продажи
 * (реальные деньги, что платит клиент), sm_op1 = складская себестоимость
 * (наш учёт). Показываем ОБЕ — разным людям важна разная.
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
$groupBy   = in_array($_REQUEST['group_by'] ?? 'none', ['none', 'company', 'warehouse', 'department'], true) ? ($_REQUEST['group_by'] ?? 'none') : 'none';
$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);
$kd_pd     = (int)($_REQUEST['kd_pd'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 'o');

// Группировка — только порядок сортировки, сама разбивка на группы/документы
// происходит в PHP при переборе уже отсортированной выборки (одна строка на
// операцию), без пересортировки в памяти и без второго запроса.
$orderGroup = match ($groupBy) { 'company' => 'ps.im_ps', 'warehouse' => 'sk.im_sk', 'department' => 'pd.im_pd', default => '(SELECT 1)' };

// (d.ou_sk IS NULL OR d.ou_sk=0) — исключает перемещения между складами
// (kd_op=2 с указанным складом-приёмником); kd_op=5 (Selling) это поле
// никогда не выставляет, условие для него — no-op.
$where = "o.kd_op IN ('2','5') AND o.pr_op = '-' AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1') AND (d.ou_sk IS NULL OR d.ou_sk = 0) {$qf['sql']}";
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($kd_ps) { $where .= " AND o.kd_ps = ?"; $params[] = $kd_ps; }
if ($kd_pd) { $where .= " AND sk.kd_pd = ?"; $params[] = $kd_pd; }

$stmt = $conn->prepare("
    SELECT o.nm_zpd, d.kd_dk, d.dt_dk, o.kol_op, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS nm_im,
           COALESCE(o.kd_st, '') AS kd_st,
           COALESCE(ps.im_ps, '') AS ps_name,
           COALESCE(sk.im_sk, '') AS sk_name,
           COALESCE(pd.im_pd, '') AS pd_name
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprim i  ON i.kd_im = o.kd_im
    LEFT JOIN sprps ps ON ps.kd_ps = o.kd_ps
    LEFT JOIN sprsk sk ON sk.nm_sk = o.nm_sk
    LEFT JOIN sprpd pd ON pd.kd_pd = sk.kd_pd
    WHERE $where
    ORDER BY $orderGroup, o.dt_dk, o.nm_zpd, o.nm_zp
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Параметры отчёта — обязательно в шапку.
$filterParts = [];
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Company') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
if ($kd_pd) {
    $s = $conn->prepare("SELECT im_pd FROM sprpd WHERE kd_pd = ?"); $s->execute([$kd_pd]);
    $filterParts[] = tr($L, 'Department') . ': ' . ($s->fetchColumn() ?: "#$kd_pd");
}
if ($groupBy !== 'none') $filterParts[] = tr($L, 'Grouped by') . ': ' . [ 'warehouse' => tr($L, 'Warehouse'), 'department' => tr($L, 'Department'), 'company' => tr($L, 'Company') ][$groupBy];
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filterParts[] = [ 'totals' => tr($L, 'Totals only'), 'short' => tr($L, 'Documents'), 'full' => tr($L, 'Full') ][$mode];
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/sale_register.html');
$template = strtr($template, [
    '{$tr_title}'              => mb_strtoupper(tr($L, 'Sale Register'), 'UTF-8'),
    '{$tr_docnum}'             => tr($L, 'Doc #'),
    '{$tr_date}'               => tr($L, 'Date'),
    '{$tr_company}'            => tr($L, 'Company'),
    '{$tr_qty}'                => tr($L, 'Qty'),
    '{$tr_sale_amount}'        => tr($L, 'Sale Amount'),
    '{$tr_warehouse_amount}'   => tr($L, 'Warehouse Amount'),
    '{$tr_num}'                => tr($L, '#'),
    '{$tr_code}'               => tr($L, 'Code'),
    '{$tr_item}'               => tr($L, 'Item'),
    '{$tr_sale_price}'         => tr($L, 'Sale price'),
    '{$tr_warehouse_cost}'     => tr($L, 'Warehouse Cost'),
    '{$tr_total}'              => tr($L, 'Total'),
    '{$tr_subtotal}'           => tr($L, 'Subtotal'),
    '{$tr_documents}'          => tr($L, 'Documents'),
    '{$tr_lines}'              => tr($L, 'Lines'),
    '{$tr_page_total}'         => tr($L, 'Page Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
if (($_REQUEST['debug'] ?? '') === '1') $gen->enableDebugRemainingSpace(true);
// 850 — то же калиброванное значение, что и в receiving_register (структура
// блоков и шрифты идентичны, см. память report_pagination_px). setPageSize(40)
// был старой "построчной" семантикой движка (унаследовано из PFORM 1992),
// несовместимо с текущей px-моделью — 40px не хватило бы даже на один блок.
$gen->setPageSize(REGISTER_PAGE_SIZE);
// onPageEnd — СРАЗУ после setPageSize, ДО первого renderBlock (см.
// receiving_register.php — резерв под футер иначе не действует на первый
// лист, найдено 2026-07-22).
$pageQty = 0.0; $pageAmountBefore = 0.0; $pageAmountAfter = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageAmountBefore, &$pageAmountAfter) {
    if ($pageQty > 0 || $pageAmountBefore > 0 || $pageAmountAfter > 0) {
        echo $gen->renderBlock('page_footer', [
            'kol_op' => $pageQty, 'amount_before' => $pageAmountBefore, 'amount_after' => $pageAmountAfter,
        ]);
    }
    $pageQty = 0.0; $pageAmountBefore = 0.0; $pageAmountAfter = 0.0;
}, 'page_footer');
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>SALE REGISTER</title>'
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

$grandQty = 0.0; $grandAmountBefore = 0.0; $grandAmountAfter = 0.0; $docCount = 0; $lineCount = 0;
$curGroup = null; $curDoc = null; $docDate = ''; $docCompany = ''; $docWarehouse = '';
$docQty = 0.0; $docAmountBefore = 0.0; $docAmountAfter = 0.0; $lineN = 0;
$groupQty = 0.0; $groupAmountBefore = 0.0; $groupAmountAfter = 0.0;

$flushDoc = function () use ($gen, $mode, &$curDoc, &$docDate, &$docCompany, &$docWarehouse, &$docQty, &$docAmountBefore, &$docAmountAfter, &$groupQty, &$groupAmountBefore, &$groupAmountAfter, &$grandQty, &$grandAmountBefore, &$grandAmountAfter, &$docCount, &$pageQty, &$pageAmountBefore, &$pageAmountAfter) {
    if ($curDoc === null) return;
    if ($mode !== 'totals') {
        $gen->rowNumber++;
    $gen->print($mode === 'short' ? 'doc_short' : 'doc_subtotal', [
        'kd_dk' => $curDoc, 'dt_dk' => $docDate, 'ps_name' => $docCompany,
        'kol_op' => $docQty, 'amount_before' => $docAmountBefore, 'amount_after' => $docAmountAfter,
    ]);
    }
    // mode=short/totals: документ — одна строка, копим "итого по странице"
    // здесь целиком (безопасно). mode=full копит построчно ниже, в цикле —
    // документ может начаться на одной странице и закончиться на следующей
    // (см. receiving_register.php, найдено 2026-07-22).
    if ($mode !== 'full') {
        $pageQty += $docQty; $pageAmountBefore += $docAmountBefore; $pageAmountAfter += $docAmountAfter;
    }
    $groupQty += $docQty; $groupAmountBefore += $docAmountBefore; $groupAmountAfter += $docAmountAfter;
    $grandQty += $docQty; $grandAmountBefore += $docAmountBefore; $grandAmountAfter += $docAmountAfter;
    $docCount++;
};

$flushGroup = function () use ($gen, $mode, $groupBy, &$curGroup, &$groupQty, &$groupAmountBefore, &$groupAmountAfter) {
    if ($groupBy === 'none' || $curGroup === null) return;
    $gsBlock = $mode === 'full' ? 'group_subtotal' : 'group_subtotal_short';   // ширины колонок короткого и полного режима разные
    if ($gen->hasBlock($gsBlock)) {
        $gen->print($gsBlock, ['group_name' => $curGroup ?: '—', 'kol_op' => $groupQty, 'amount_before' => $groupAmountBefore, 'amount_after' => $groupAmountAfter]);
    }
    $groupQty = 0.0; $groupAmountBefore = 0.0; $groupAmountAfter = 0.0;
};

foreach ($rows as $row) {
    $groupKey = match ($groupBy) { 'company' => ($row['ps_name'] ?: '—'), 'warehouse' => ($row['sk_name'] ?: '—'), 'department' => ($row['pd_name'] ?: '—'), default => null };
    if ($groupBy !== 'none' && $groupKey !== $curGroup) {
        $flushDoc(); $curDoc = null;
        $flushGroup();
        $curGroup = $groupKey;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curGroup]);
    }

    if ($row['kd_dk'] !== $curDoc) {
        $flushDoc();
        $curDoc = $row['kd_dk']; $docDate = $row['dt_dk']; $docCompany = $row['ps_name']; $docWarehouse = $row['sk_name'];
        $docQty = 0.0; $docAmountBefore = 0.0; $docAmountAfter = 0.0; $lineN = 0;
        if ($mode === 'full' && $gen->hasBlock('doc_header')) {
            $gen->print('doc_header', ['kd_dk' => $curDoc, 'dt_dk' => $docDate, 'ps_name' => $docCompany, 'sk_name' => $docWarehouse]);
        }
    }

    $priceBefore = (float)$row['sm_op'];
    $priceAfter  = (float)$row['sm_op1'];
    $qty = (float)$row['kol_op'];
    $amountBefore = $qty * $priceBefore;
    $amountAfter  = $qty * $priceAfter;
    $docQty += $qty; $docAmountBefore += $amountBefore; $docAmountAfter += $amountAfter;
    $lineCount++;

    if ($mode === 'full') {
        $gen->rowNumber++;
        $gen->print('data', [
            'n' => ++$lineN, 'kd_st' => $row['kd_st'], 'nm_im' => $row['nm_im'],
            'kol_op' => $qty, 'price_before' => $priceBefore, 'price_after' => $priceAfter,
            'amount_before' => $amountBefore, 'amount_after' => $amountAfter,
        ]);
        // Построчный вклад в "итого по странице" — см. комментарий в
        // $flushDoc про то, почему тут, а не по документу целиком.
        $pageQty += $qty; $pageAmountBefore += $amountBefore; $pageAmountAfter += $amountAfter;
    }
}
// Итого по последней странице — onPageEnd срабатывает только на
// ПРИНУДИТЕЛЬНЫХ разрывах (newPage()), у последней страницы разрыва нет.
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageAmountBefore > 0 || $pageAmountAfter > 0)) {
    echo $gen->renderBlock('page_footer', [
        'kol_op' => $pageQty, 'amount_before' => $pageAmountBefore, 'amount_after' => $pageAmountAfter,
    ]);
}
$flushDoc();
$flushGroup();

echo $gen->renderBlock($mode === 'full' ? 'endReport_full' : 'endReport_short', [
    'docs' => $docCount, 'lines' => $lineCount, 'kol_op' => $grandQty,
    'amount_before' => $grandAmountBefore, 'amount_after' => $grandAmountAfter,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
