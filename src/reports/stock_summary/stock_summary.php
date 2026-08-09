<?php
/**
 * Stock Summary — сводный отчёт: остаток на начало, остаток на конец, стоимость.
 *
 * Параметры: date_from/date_to, nm_sk (склад, 0=все), kd_im (товар),
 * kd_st (партия/лот, LIKE), kd_ps (поставщик), kd_pd (департамент),
 * expiry_from/to (годность), mode=full|short, kd_zp (сохранённый запрос).
 *
 * mode=full — разбивка по складам (группа+подытог, если складов >1 в выборке).
 * mode=short — один агрегат по товару без разбивки по складам (как было
 * раньше, до этого редизайна).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_stock_helper.php';
require_once __DIR__ . '/../report_query_helper.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$date_from   = $_REQUEST['date_from'] ?? '2026-01-01';
$date_to     = $_REQUEST['date_to']   ?? date('Y-m-d');
$nm_sk       = (int)($_REQUEST['nm_sk'] ?? 0);
$kd_im       = (int)($_REQUEST['kd_im'] ?? 0);
$kd_st       = trim($_REQUEST['kd_st'] ?? '');
$kd_ps       = (int)($_REQUEST['kd_ps'] ?? 0);
$kd_pd       = (int)($_REQUEST['kd_pd'] ?? 0);
$expiry_from = trim($_REQUEST['expiry_from'] ?? '');
$expiry_to   = trim($_REQUEST['expiry_to'] ?? '');
$mode        = in_array($_REQUEST['mode'] ?? 'full', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'full') : 'full';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 't');

$extraWhere = '';
$extraParams = [];
// nm_sk фильтрует только ОТКАТ операций внутри create_historical_stock() —
// tmp_skl всё равно содержит копию ms_skl по ВСЕМ складам, без этого условия
// short-режим (group по kd_im без nm_sk) суммирует по всем складам разом.
if ($nm_sk)              { $extraWhere .= " AND t.nm_sk = ?";   $extraParams[] = $nm_sk; }
if ($kd_im)             { $extraWhere .= " AND t.kd_im = ?";    $extraParams[] = $kd_im; }
if ($kd_st !== '')      { $extraWhere .= " AND t.kd_st LIKE ?"; $extraParams[] = "%$kd_st%"; }
if ($kd_ps)             { $extraWhere .= " AND t.kd_ps = ?";    $extraParams[] = $kd_ps; }
if ($kd_pd)             { $extraWhere .= " AND t.kd_pd = ?";    $extraParams[] = $kd_pd; }
if ($expiry_from !== '') { $extraWhere .= " AND t.dt_god >= ?"; $extraParams[] = $expiry_from; }
if ($expiry_to !== '')   { $extraWhere .= " AND t.dt_god <= ?"; $extraParams[] = $expiry_to; }
$extraWhere .= $qf['sql'];
$extraParams = array_merge($extraParams, $qf['params']);

// Ключ всегда включает kd_st (Part #) — это свободное поле пользователя
// (штрихкод/внутренний номер), обязано отображаться всегда наравне с
// наименованием товара, поэтому не схлопывается при агрегации даже в
// кратком режиме. Разделитель \x01 — непечатаемый, не встретится в kd_st.
$SEP = "\x01";

// Остаток на начало
$day_before = date('Y-m-d', strtotime($date_from . ' -1 day'));
create_historical_stock($conn, $day_before, $nm_sk);
$groupCols = $mode === 'full' ? 't.nm_sk, t.kd_im, t.kd_st' : 't.kd_im, t.kd_st';
$openStmt = $conn->prepare("SELECT $groupCols, SUM(t.kol_tk) AS qty FROM tmp_skl t WHERE t.kol_tk > 0 $extraWhere GROUP BY $groupCols");
$openStmt->execute($extraParams);
$opening = [];
foreach ($openStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = $mode === 'full'
        ? (int)$r['nm_sk'] . $SEP . (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '')
        : (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '');
    $opening[$key] = round((float)$r['qty'], 4);
}

// Остаток на конец
create_historical_stock($conn, $date_to, $nm_sk);
$closeStmt = $conn->prepare("SELECT $groupCols, SUM(t.kol_tk) AS qty, AVG(t.sm_tk) AS price, MIN(t.dt_prs) AS dt_prs FROM tmp_skl t WHERE t.kol_tk > 0 $extraWhere GROUP BY $groupCols");
$closeStmt->execute($extraParams);
$closing = [];
foreach ($closeStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = $mode === 'full'
        ? (int)$r['nm_sk'] . $SEP . (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '')
        : (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '');
    $closing[$key] = ['qty' => round((float)$r['qty'], 4), 'price' => (float)$r['price'], 'dt_prs' => $r['dt_prs'] ?? ''];
}

$allKeys = array_unique(array_merge(array_keys($opening), array_keys($closing)));
sort($allKeys);

$itemIds = [];
foreach ($allKeys as $key) {
    $parts = explode($SEP, $key);
    $itemIds[] = $mode === 'full' ? (int)$parts[1] : (int)$parts[0];
}
$itemIds = array_unique($itemIds);
$names = [];
if (!empty($itemIds)) {
    $in = implode(',', $itemIds);
    foreach ($conn->query("SELECT kd_im, im_tb FROM sprim WHERE kd_im IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $r)
        $names[(int)$r['kd_im']] = $r['im_tb'];
}
$whNames = [];
if ($mode === 'full') {
    foreach ($conn->query("SELECT nm_sk, im_sk FROM sprsk")->fetchAll(PDO::FETCH_ASSOC) as $r)
        $whNames[(int)$r['nm_sk']] = $r['im_sk'];
}

$rows = [];
foreach ($allKeys as $key) {
    $o = $opening[$key] ?? 0;
    $c = $closing[$key] ?? ['qty' => 0, 'price' => 0, 'dt_prs' => ''];
    if ($o == 0 && $c['qty'] == 0) continue;
    $parts = explode($SEP, $key);
    if ($mode === 'full') {
        [$whId, $itemId, $kdSt] = $parts;
        $rows[] = [
            'nm_sk' => (int)$whId, 'sk_name' => $whNames[(int)$whId] ?? "Warehouse $whId",
            'nm_im' => $names[(int)$itemId] ?? "Item #$itemId", 'kd_st' => $kdSt,
            'opening' => $o, 'closing' => $c['qty'], 'value' => round($c['qty'] * $c['price'], 2),
            'dt_prs' => $c['dt_prs'] ?? '',
        ];
    } else {
        [$itemId, $kdSt] = $parts;
        $rows[] = [
            'nm_sk' => 0, 'sk_name' => '',
            'nm_im' => $names[(int)$itemId] ?? "Item #$itemId", 'kd_st' => $kdSt,
            'opening' => $o, 'closing' => $c['qty'], 'value' => round($c['qty'] * $c['price'], 2),
            'dt_prs' => $c['dt_prs'] ?? '',
        ];
    }
}
usort($rows, fn($a, $b) => $mode === 'full'
    ? (strcasecmp($a['sk_name'], $b['sk_name']) ?: strcasecmp($a['nm_im'], $b['nm_im']))
    : strcasecmp($a['nm_im'], $b['nm_im']));

// Шапка — сводка активных фильтров.
$filterParts = [];
if ($nm_sk) {
    $s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
    $filterParts[] = tr($L, 'Warehouse') . ': ' . ($s->fetchColumn() ?: "#$nm_sk");
}
if ($kd_im) { $filterParts[] = tr($L, 'Item') . ': ' . ($names[$kd_im] ?? "#$kd_im"); }
if ($kd_st !== '') $filterParts[] = tr($L, 'Part #') . ': ' . $kd_st;
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Supplier') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
if ($kd_pd) {
    $s = $conn->prepare("SELECT im_pd FROM sprpd WHERE kd_pd = ?"); $s->execute([$kd_pd]);
    $filterParts[] = tr($L, 'Department') . ': ' . ($s->fetchColumn() ?: "#$kd_pd");
}
if ($expiry_from !== '' || $expiry_to !== '') $filterParts[] = tr($L, 'Expiry') . ': ' . ($expiry_from ?: '…') . ' — ' . ($expiry_to ?: '…');
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filtersSummary = implode('  ·  ', $filterParts) ?: tr($L, 'All Warehouses');

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* — статичные подписи, подставляются строковой заменой ДО компиляции
// шаблона (onStartPage/onPageEnd авто-повторяют блок без vars, см. inventory.php).
$template = file_get_contents(__DIR__ . '/stock_summary.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Stock Summary'), 'UTF-8'),
    '{$tr_num}'        => tr($L, '#'),
    '{$tr_item}'       => tr($L, 'Item'),
    '{$tr_partno}'     => tr($L, 'Part #'),
    '{$tr_open_qty}'   => tr($L, 'Opening<br>Qty'),
    '{$tr_close_qty}'  => tr($L, 'Closing<br>Qty'),
    '{$tr_close_value}' => tr($L, 'Closing<br>Value'),
    '{$tr_arrived}'    => tr($L, 'Arrived'),
    '{$tr_subtotal}'   => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_total}'      => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);

$pageOpening = 0.0; $pageClosing = 0.0; $pageValue = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageOpening, &$pageClosing, &$pageValue) {
    if ($pageOpening > 0 || $pageClosing > 0 || $pageValue > 0) {
        echo $gen->renderBlock('page_footer', ['opening' => $pageOpening, 'closing' => $pageClosing, 'value' => $pageValue]);
    }
    $pageOpening = 0.0; $pageClosing = 0.0; $pageValue = 0.0;
}, 'page_footer');
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Stock Summary</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandOpening = 0.0; $grandClosing = 0.0; $grandValue = 0.0;
$curWh = null; $whOpening = 0.0; $whClosing = 0.0; $whValue = 0.0; $lineN = 0;
$multiWarehouse = $mode === 'full' && count(array_unique(array_column($rows, 'sk_name'))) > 1;

$flushWarehouse = function () use ($gen, &$curWh, &$whOpening, &$whClosing, &$whValue, $multiWarehouse) {
    if (!$multiWarehouse || $curWh === null) return;
    if ($gen->hasBlock('group_subtotal')) {
        $gen->print('group_subtotal', ['group_name' => $curWh ?: '—', 'opening' => $whOpening, 'closing' => $whClosing, 'value' => $whValue]);
    }
    $whOpening = 0.0; $whClosing = 0.0; $whValue = 0.0;
};

foreach ($rows as $row) {
    if ($multiWarehouse && $row['sk_name'] !== $curWh) {
        $flushWarehouse();
        $curWh = $row['sk_name'];
        $lineN = 0;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curWh ?: '—']);
    }
    $gen->rowNumber++;
    $gen->print('data', ['n' => ++$lineN] + $row);
    $whOpening += $row['opening']; $whClosing += $row['closing']; $whValue += $row['value'];
    $grandOpening += $row['opening']; $grandClosing += $row['closing']; $grandValue += $row['value'];
    $pageOpening += $row['opening']; $pageClosing += $row['closing']; $pageValue += $row['value'];
}
if ($gen->hasBlock('page_footer') && ($pageOpening > 0 || $pageClosing > 0 || $pageValue > 0)) {
    echo $gen->renderBlock('page_footer', ['opening' => $pageOpening, 'closing' => $pageClosing, 'value' => $pageValue]);
}
$flushWarehouse();

echo $gen->renderBlock('endReport', ['opening' => $grandOpening, 'closing' => $grandClosing, 'value' => $grandValue]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
