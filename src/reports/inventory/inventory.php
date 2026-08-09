<?php
/**
 * Inventory — текущие остатки на складе.
 *
 * Параметры: nm_sk (склад, 0=все), kd_im (товар), kd_st (партия/лот, LIKE),
 * kd_ps (поставщик), kd_pd (департамент), expiry_from/to (годность),
 * mode=full|short (по партиям / агрегат по товару), kd_zp (сохранённый запрос).
 *
 * При печати по нескольким складам (nm_sk не задан, в выборке >1 склада) —
 * группировка по складу с подытогом + грандтотал, единый паттерн с
 * реестрами (см. sale_register.php).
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
$qf = get_query_filter($conn, 's');

$where = "s.kol_tk > 0 AND (s.pr_dl IS NULL OR s.pr_dl != '1') {$qf['sql']}";
$params = $qf['params'];
if ($nm_sk)             { $where .= " AND s.nm_sk = ?";     $params[] = $nm_sk; }
if ($kd_im)             { $where .= " AND s.kd_im = ?";     $params[] = $kd_im; }
if ($kd_st !== '')      { $where .= " AND s.kd_st LIKE ?";  $params[] = "%$kd_st%"; }
if ($kd_ps)             { $where .= " AND s.kd_ps = ?";     $params[] = $kd_ps; }
if ($kd_pd)             { $where .= " AND s.kd_pd = ?";     $params[] = $kd_pd; }
if ($expiry_from !== '') { $where .= " AND s.dt_god >= ?";  $params[] = $expiry_from; }
if ($expiry_to !== '')   { $where .= " AND s.dt_god <= ?";  $params[] = $expiry_to; }

if ($mode === 'short') {
    // Агрегат по товару+партии (kd_st) внутри склада — без разбивки по
    // дате годности. kd_st (Part #) — свободное поле пользователя
    // (штрихкод/внутренний номер), обязано отображаться всегда наравне
    // с наименованием товара, поэтому остаётся в группировке.
    $stmt = $conn->prepare("
        SELECT s.nm_sk, COALESCE(sk.im_sk,'') AS sk_name, s.kd_im, s.kd_st,
               COALESCE(i.im_tb,'') AS nm_im,
               SUM(s.kol_tk) AS kol_tk, SUM(s.kol_tk * s.sm_tk) AS value
        FROM ms_skl s
        LEFT JOIN sprim i  ON i.kd_im  = s.kd_im
        LEFT JOIN sprsk sk ON sk.nm_sk = s.nm_sk
        WHERE $where
        GROUP BY s.nm_sk, sk.im_sk, s.kd_im, s.kd_st, i.im_tb
        ORDER BY sk.im_sk, i.im_tb, s.kd_st
    ");
} else {
    $stmt = $conn->prepare("
        SELECT s.nm_sk, COALESCE(sk.im_sk,'') AS sk_name, s.kd_st, s.kol_tk, s.sm_tk, s.dt_god, s.dt_prs,
               COALESCE(i.im_tb,'') AS nm_im
        FROM ms_skl s
        LEFT JOIN sprim i  ON i.kd_im  = s.kd_im
        LEFT JOIN sprsk sk ON sk.nm_sk = s.nm_sk
        WHERE $where
        ORDER BY sk.im_sk, i.im_tb, s.kd_st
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
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки/подписи статичны на весь рендер отчёта (не per-row), а
// onStartPage/onPageEnd авто-повторяют блок БЕЗ vars — подставляем перевод
// строковой заменой ДО компиляции шаблона, а не через renderBlock-данные.
$template = file_get_contents(__DIR__ . '/inventory.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Inventory'), 'UTF-8'),
    '{$tr_num}'        => tr($L, '#'),
    '{$tr_partno}'     => tr($L, 'Part #'),
    '{$tr_item}'       => tr($L, 'Item'),
    '{$tr_qty}'        => tr($L, 'Qty'),
    '{$tr_value}'      => tr($L, 'Value'),
    '{$tr_expiry}'     => tr($L, 'Expiry'),
    '{$tr_arrived}'    => tr($L, 'Arrived'),
    '{$tr_subtotal}'   => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_total}'      => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);

// onPageEnd — сразу после setPageSize, до первого renderBlock (иначе резерв
// под футер не действует на первую страницу, см. sale_register.php).
$pageQty = 0.0; $pageValue = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageValue) {
    if ($pageQty > 0 || $pageValue > 0) {
        echo $gen->renderBlock('page_footer', ['kol_tk' => $pageQty, 'value' => $pageValue]);
    }
    $pageQty = 0.0; $pageValue = 0.0;
}, 'page_footer');
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Inventory</title>'
   . '<style>'
   . 'body{margin:0;padding:0;background:#e0e0e0}'
   . '.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}'
   . '@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}'
   . '</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'filters_summary' => $filtersSummary, 'dt_tec' => date('d.m.Y'),
]);
echo $gen->renderBlock($mode === 'short' ? 'colheads_short' : 'colheads_full', []);

$grandQty = 0.0; $grandValue = 0.0;
$curWh = null; $whQty = 0.0; $whValue = 0.0; $lineN = 0;
$multiWarehouse = count(array_unique(array_column($rows, 'sk_name'))) > 1;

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

    $kol = (float)$row['kol_tk'];
    $n = ++$lineN;
    if ($mode === 'short') {
        $value = (float)$row['value'];
        $gen->rowNumber++;
        $gen->print('data_short', [
            'n' => $n, 'kd_st' => $row['kd_st'] ?: '', 'nm_im' => $row['nm_im'],
            'kol_tk' => $kol, 'value' => $value,
        ]);
    } else {
        $value = $kol * (float)$row['sm_tk'];
        $gen->rowNumber++;
        $gen->print('data_full', [
            'n' => $n, 'kd_st' => $row['kd_st'] ?: '', 'nm_im' => $row['nm_im'],
            'kol_tk' => $kol, 'value' => $value, 'dt_god' => $row['dt_god'] ?: '',
            'dt_prs' => $row['dt_prs'] ?: '',
        ]);
    }
    $whQty += $kol; $whValue += $value;
    $grandQty += $kol; $grandValue += $value;
    $pageQty += $kol; $pageValue += $value;
}
// Итого по последней странице — onPageEnd срабатывает только на
// принудительных разрывах, у последней страницы разрыва нет.
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageValue > 0)) {
    echo $gen->renderBlock('page_footer', ['kol_tk' => $pageQty, 'value' => $pageValue]);
}
$flushWarehouse();

echo $gen->renderBlock('endReport', ['kol_tk' => $grandQty, 'value' => $grandValue]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
