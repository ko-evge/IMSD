<?php
/**
 * Location List — местонахождения товаров на складе.
 *
 * Параметры: nm_sk (склад, 0=все), kd_im (товар), kd_st (партия/лот, LIKE),
 * mode=full|short, kd_zp (сохранённый запрос).
 *
 * Примечание: `ms_loc` не имеет колонок kd_ps/kd_pd/kd_tg/dt_god — поэтому,
 * в отличие от Inventory/Stock Summary/Stock on Date, здесь нет фильтров
 * Supplier/Department/Expiry (см. план редизайна Stock-отчётов 2026-07-26).
 *
 * При печати по нескольким складам сразу (nm_sk не задан, в выборке >1
 * склада) — группировка по складу с подытогом + грандтотал, разрыв
 * страницы с повтором шапки колонок — тот же паттерн, что у остальных 3
 * Stock-отчётов и у реестров (см. sale_register.php). Раньше это был сырой
 * PHP/HTML без ReportEngine и без пагинации — переписано полностью.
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

$nm_sk = (int)($_REQUEST['nm_sk'] ?? 0);
$kd_im = (int)($_REQUEST['kd_im'] ?? 0);
$kd_st = trim($_REQUEST['kd_st'] ?? '');
$mode  = in_array($_REQUEST['mode'] ?? 'full', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'full') : 'full';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 'l');

$where = "(l.pr_dl IS NULL OR l.pr_dl != '1') AND l.kol_lc > 0 {$qf['sql']}";
$params = $qf['params'];
if ($nm_sk)         { $where .= " AND l.nm_sk = ?";    $params[] = $nm_sk; }
if ($kd_im)         { $where .= " AND l.kd_im = ?";    $params[] = $kd_im; }
if ($kd_st !== '')  { $where .= " AND l.kd_st LIKE ?"; $params[] = "%$kd_st%"; }

$stmt = $conn->prepare("
    SELECT l.kd_lc, l.nm_sk, l.kd_im, l.kd_st, l.kol_lc, l.kol_bx, l.kol_ed,
           COALESCE(i.im_tb,'') AS item_name, COALESCE(sk.im_sk,'') AS sk_name, s.dt_prs
    FROM ms_loc l
    LEFT JOIN sprim i  ON i.kd_im  = l.kd_im
    LEFT JOIN sprsk sk ON sk.nm_sk = l.nm_sk
    LEFT JOIN ms_skl s ON s.nm_zp  = l.nm_zps
    WHERE $where
    ORDER BY sk.im_sk, l.kd_lc, i.im_tb
");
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
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filtersSummary = implode('  ·  ', $filterParts) ?: tr($L, 'All Warehouses');

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки/подписи статичны на весь рендер (не per-row), а
// onStartPage/onPageEnd авто-повторяют блок БЕЗ vars — подставляем перевод
// строковой заменой ДО компиляции шаблона, а не через renderBlock-данные
// (см. inventory.php).
$template = file_get_contents(__DIR__ . '/location_list.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Location List'), 'UTF-8'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_loc}'      => tr($L, 'Location'),
    '{$tr_item}'     => tr($L, 'Item'),
    '{$tr_partno}'   => tr($L, 'Part #'),
    '{$tr_arrived}'  => tr($L, 'Arrived'),
    '{$tr_qty}'      => tr($L, 'Qty'),
    '{$tr_boxqty}'   => tr($L, 'Box<br>Qty'),
    '{$tr_eachqty}'  => tr($L, 'Each<br>Qty'),
    '{$tr_subtotal}' => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_total_all}'  => tr($L, 'Total (all warehouses):'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);

$pageFooterBlock = $mode === 'short' ? 'page_footer_short' : 'page_footer_full';
$pageQty = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, $pageFooterBlock) {
    if ($pageQty > 0) echo $gen->renderBlock($pageFooterBlock, ['kol_lc' => $pageQty]);
    $pageQty = 0.0;
}, $pageFooterBlock);
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Location List</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'dt_tec' => date('d.m.Y'), 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock($mode === 'short' ? 'colheads_short' : 'colheads_full', []);

$grandQty = 0.0;
$curWh = null; $whQty = 0.0; $lineN = 0;
$multiWarehouse = count(array_unique(array_column($rows, 'sk_name'))) > 1;

$subtotalBlock = $mode === 'short' ? 'group_subtotal_short' : 'group_subtotal_full';
$flushWarehouse = function () use ($gen, &$curWh, &$whQty, $multiWarehouse, $subtotalBlock) {
    if (!$multiWarehouse || $curWh === null) return;
    if ($gen->hasBlock($subtotalBlock)) {
        $gen->print($subtotalBlock, ['group_name' => $curWh ?: '—', 'kol_lc' => $whQty]);
    }
    $whQty = 0.0;
};

foreach ($rows as $row) {
    if ($multiWarehouse && $row['sk_name'] !== $curWh) {
        $flushWarehouse();
        $curWh = $row['sk_name'];
        $lineN = 0;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curWh ?: '—']);
    }
    $kol = (float)$row['kol_lc'];
    $gen->rowNumber++;
    $gen->print($mode === 'short' ? 'data_short' : 'data_full', [
        'n' => ++$lineN, 'kd_lc' => $row['kd_lc'] ?? '', 'item_name' => $row['item_name'],
        'kd_st' => $row['kd_st'] ?? '', 'dt_prs' => $row['dt_prs'] ?? '', 'kol_lc' => $kol,
        'kol_bx' => (float)($row['kol_bx'] ?? 0),
        'kol_ed' => (float)($row['kol_ed'] ?? 0),
    ]);
    $whQty += $kol; $grandQty += $kol; $pageQty += $kol;
}
if ($gen->hasBlock($pageFooterBlock) && $pageQty > 0) {
    echo $gen->renderBlock($pageFooterBlock, ['kol_lc' => $pageQty]);
}
$flushWarehouse();

echo $gen->renderBlock($mode === 'short' ? 'endReport_short' : 'endReport_full', ['kol_lc' => $grandQty]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
