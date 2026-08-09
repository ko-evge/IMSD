<?php
/**
 * Stock on Date — остатки склада на произвольную дату.
 *
 * Параметры: report_date, nm_sk (склад, 0=все), kd_im (товар), kd_st
 * (партия/лот, LIKE), kd_ps (поставщик), kd_pd (департамент),
 * expiry_from/to (годность), mode=full|short, kd_zp (сохранённый запрос).
 *
 * mode=full — по партиям, mode=short — агрегат по товару. При печати по
 * нескольким складам сразу (nm_sk не задан, в выборке >1 склада) —
 * группировка по складу с подытогом + грандтотал.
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

$report_date = $_REQUEST['report_date'] ?? $_REQUEST['date_to'] ?? date('Y-m-d');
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

// Откатить на дату
create_historical_stock($conn, $report_date, $nm_sk);

$qf = get_query_filter($conn, 't');
$where = "t.kol_tk > 0 {$qf['sql']}";
$params = $qf['params'];
// nm_sk фильтрует только ОТКАТ операций внутри create_historical_stock() —
// tmp_skl всё равно содержит копию ms_skl по ВСЕМ складам, без этого условия
// короткий и полный режим суммируют по всем складам, а не по выбранному.
if ($nm_sk)               { $where .= " AND t.nm_sk = ?";   $params[] = $nm_sk; }
if ($kd_im)              { $where .= " AND t.kd_im = ?";    $params[] = $kd_im; }
if ($kd_st !== '')       { $where .= " AND t.kd_st LIKE ?"; $params[] = "%$kd_st%"; }
if ($kd_ps)              { $where .= " AND t.kd_ps = ?";    $params[] = $kd_ps; }
if ($kd_pd)              { $where .= " AND t.kd_pd = ?";    $params[] = $kd_pd; }
if ($expiry_from !== '') { $where .= " AND t.dt_god >= ?";  $params[] = $expiry_from; }
if ($expiry_to !== '')   { $where .= " AND t.dt_god <= ?";  $params[] = $expiry_to; }

if ($mode === 'short') {
    // kd_st (Part #) — свободное поле пользователя (штрихкод/внутренний
    // номер), обязано отображаться всегда наравне с наименованием товара,
    // поэтому остаётся в группировке даже в кратком режиме.
    // COALESCE(kd_st,'') — kd_st хранится то NULL, то '' в зависимости от
    // пути создания партии (см. тот же фикс в stock_turnover.php); без
    // COALESCE в GROUP BY один и тот же товар без парт-номера расщепляется
    // на две строки отчёта вместо одной суммарной.
    $stmt = $conn->prepare("
        SELECT t.kd_im, COALESCE(t.kd_st,'') AS kd_st, '' AS sk_name, COALESCE(i.im_tb,'') AS nm_im,
               SUM(t.kol_tk) AS kol_tk, SUM(t.kol_tk * t.sm_tk) AS value, MIN(t.dt_prs) AS dt_prs
        FROM tmp_skl t
        LEFT JOIN sprim i ON i.kd_im = t.kd_im
        WHERE $where
        GROUP BY t.kd_im, COALESCE(t.kd_st,''), i.im_tb
        ORDER BY i.im_tb, COALESCE(t.kd_st,'')
    ");
} else {
    $stmt = $conn->prepare("
        SELECT t.nm_sk, COALESCE(sk.im_sk,'') AS sk_name, t.kd_im, t.kd_st,
               SUM(t.kol_tk) AS kol_tk, AVG(t.sm_tk) AS sm_tk, MIN(t.dt_prs) AS dt_prs,
               COALESCE(i.im_tb,'') AS nm_im
        FROM tmp_skl t
        LEFT JOIN sprim i  ON i.kd_im  = t.kd_im
        LEFT JOIN sprsk sk ON sk.nm_sk = t.nm_sk
        WHERE $where
        GROUP BY t.nm_sk, sk.im_sk, t.kd_im, t.kd_st, i.im_tb
        ORDER BY sk.im_sk, i.im_tb, t.kd_st
    ");
}
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Шапка — сводка активных фильтров.
$filterParts = [];
if ($nm_sk) {
    $s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
    $filterParts[] = tr($L, 'Warehouse') . ': ' . ($s->fetchColumn() ?: "#$nm_sk");
}
if ($kd_im) {
    $s = $conn->prepare("SELECT im_tb FROM sprim WHERE kd_im = ?"); $s->execute([$kd_im]);
    $filterParts[] = tr($L, 'Item') . ': ' . ($s->fetchColumn() ?: "#$kd_im");
}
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
$template = file_get_contents(__DIR__ . '/stock_on_date.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Stock on Date'), 'UTF-8'),
    '{$tr_num}'        => tr($L, '#'),
    '{$tr_partno}'     => tr($L, 'Part #'),
    '{$tr_item}'       => tr($L, 'Item'),
    '{$tr_qty}'        => tr($L, 'Qty'),
    '{$tr_value}'      => tr($L, 'Value'),
    '{$tr_arrived}'    => tr($L, 'Arrived'),
    '{$tr_subtotal}'   => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_total}'      => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);

$pageQty = 0.0; $pageValue = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageValue) {
    if ($pageQty > 0 || $pageValue > 0) {
        echo $gen->renderBlock('page_footer', ['kol_tk' => $pageQty, 'value' => $pageValue]);
    }
    $pageQty = 0.0; $pageValue = 0.0;
}, 'page_footer');
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Stock on ' . htmlspecialchars($report_date) . '</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'report_date' => $report_date, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandQty = 0.0; $grandValue = 0.0;
$curWh = null; $whQty = 0.0; $whValue = 0.0; $lineN = 0;
$multiWarehouse = $mode === 'full' && count(array_unique(array_column($rows, 'sk_name'))) > 1;

$flushWarehouse = function () use ($gen, &$curWh, &$whQty, &$whValue, $multiWarehouse) {
    if (!$multiWarehouse || $curWh === null) return;
    if ($gen->hasBlock('group_subtotal')) {
        $gen->print('group_subtotal', ['group_name' => $curWh ?: '—', 'kol_tk' => $whQty, 'value' => $whValue]);
    }
    $whQty = 0.0; $whValue = 0.0;
};

foreach ($rows as $row) {
    if ($multiWarehouse && $row['sk_name'] !== $curWh) {
        $flushWarehouse();
        $curWh = $row['sk_name'];
        $lineN = 0;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curWh ?: '—']);
    }

    $kol = round((float)$row['kol_tk'], 4);
    $value = $mode === 'short' ? (float)$row['value'] : round($kol * (float)$row['sm_tk'], 2);
    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN, 'kd_st' => $row['kd_st'] ?? '', 'nm_im' => $row['nm_im'],
        'kol_tk' => $kol, 'value' => $value, 'dt_prs' => $row['dt_prs'] ?? '',
    ]);
    $whQty += $kol; $whValue += $value;
    $grandQty += $kol; $grandValue += $value;
    $pageQty += $kol; $pageValue += $value;
}
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageValue > 0)) {
    echo $gen->renderBlock('page_footer', ['kol_tk' => $pageQty, 'value' => $pageValue]);
}
$flushWarehouse();

echo $gen->renderBlock('endReport', ['kol_tk' => $grandQty, 'value' => $grandValue]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
