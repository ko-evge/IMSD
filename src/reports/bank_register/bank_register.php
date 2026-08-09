<?php
/**
 * Bank Operations Register — реестр операций по кассе/банку (kd_op=3) за период.
 *
 * Три независимых уровня (см. общий паттерн реестров в проекте):
 *   group_by — верхняя группировка (none | company), опционально
 *   документ — ВСЕГДА, с промежуточным итогом
 *   строки операций — только в mode=full
 *
 * Параметры: date_from, date_to, mode=short|full, group_by=none|company, kd_ps.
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
$groupBy   = in_array($_REQUEST['group_by'] ?? 'none', ['none', 'company'], true) ? ($_REQUEST['group_by'] ?? 'none') : 'none';
$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 'o');

// Группировка — только порядок сортировки, сама разбивка на группы/документы
// происходит в PHP при переборе уже отсортированной выборки (одна строка на
// операцию), без пересортировки в памяти и без второго запроса.
$orderGroup = $groupBy === 'company' ? 'ps.im_ps' : '(SELECT 1)';

$where = "o.kd_op = '3' AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') {$qf['sql']}";
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($kd_ps) { $where .= " AND o.kd_ps = ?"; $params[] = $kd_ps; }

$stmt = $conn->prepare("
    SELECT o.nm_zpd, d.kd_dk, d.dt_dk, o.kol_op, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS nm_im,
           COALESCE(o.kd_st, '') AS kd_st,
           COALESCE(ps.im_ps, '') AS ps_name
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprim i  ON i.kd_im = o.kd_im
    LEFT JOIN sprps ps ON ps.kd_ps = o.kd_ps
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
if ($groupBy !== 'none') $filterParts[] = tr($L, 'Group By') . ': ' . tr($L, 'Company');
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filterParts[] = tr($L, ['totals' => 'Totals only', 'short' => 'Documents', 'full' => 'Full'][$mode]);
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/bank_register.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Bank Operations Register'), 'UTF-8'),
    '{$tr_docnum}'   => tr($L, 'Doc #'),
    '{$tr_date}'     => tr($L, 'Date'),
    '{$tr_company}'  => tr($L, 'Company'),
    '{$tr_qty}'      => tr($L, 'Qty'),
    '{$tr_amount}'   => tr($L, 'Amount'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_code}'     => tr($L, 'Code'),
    '{$tr_item}'     => tr($L, 'Item'),
    '{$tr_total}'    => tr($L, 'Total'),
    '{$tr_subtotal}' => tr($L, 'Subtotal'),
    '{$tr_documents}'=> tr($L, 'Documents'),
    '{$tr_lines}'    => tr($L, 'Lines'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
if (($_REQUEST['debug'] ?? '') === '1') $gen->enableDebugRemainingSpace(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
$pageQty = 0.0; $pageAmount = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageAmount) {
    if ($pageQty > 0 || $pageAmount > 0) {
        echo $gen->renderBlock('page_footer', ['kol_op' => $pageQty, 'amount' => $pageAmount]);
    }
    $pageQty = 0.0; $pageAmount = 0.0;
}, 'page_footer');
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Bank Operations Register</title>'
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

$grandQty = 0.0; $grandAmount = 0.0; $docCount = 0; $lineCount = 0;
$curGroup = null; $curDoc = null; $docDate = ''; $docCompany = '';
$docQty = 0.0; $docAmount = 0.0; $lineN = 0;
$groupQty = 0.0; $groupAmount = 0.0;

$flushDoc = function () use ($gen, $mode, &$curDoc, &$docDate, &$docCompany, &$docQty, &$docAmount, &$groupQty, &$groupAmount, &$grandQty, &$grandAmount, &$docCount, &$pageQty, &$pageAmount) {
    if ($curDoc === null) return;
    if ($mode !== 'totals') {
        $gen->rowNumber++;
        $gen->print($mode === 'short' ? 'doc_short' : 'doc_subtotal', [
            'kd_dk' => $curDoc, 'dt_dk' => $docDate, 'ps_name' => $docCompany,
            'kol_op' => $docQty, 'amount' => $docAmount,
        ]);
    }
    if ($mode !== 'full') {
        $pageQty += $docQty; $pageAmount += $docAmount;
    }
    $groupQty += $docQty; $groupAmount += $docAmount;
    $grandQty += $docQty; $grandAmount += $docAmount;
    $docCount++;
};

$flushGroup = function () use ($gen, $groupBy, &$curGroup, &$groupQty, &$groupAmount) {
    if ($groupBy === 'none' || $curGroup === null) return;
    if ($gen->hasBlock('group_subtotal')) {
        $gen->print('group_subtotal', ['group_name' => $curGroup ?: '—', 'kol_op' => $groupQty, 'amount' => $groupAmount]);
    }
    $groupQty = 0.0; $groupAmount = 0.0;
};

foreach ($rows as $row) {
    $groupKey = $groupBy === 'company' ? ($row['ps_name'] ?: '—') : null;
    if ($groupBy !== 'none' && $groupKey !== $curGroup) {
        $flushDoc(); $curDoc = null;
        $flushGroup();
        $curGroup = $groupKey;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curGroup]);
    }

    if ($row['kd_dk'] !== $curDoc) {
        $flushDoc();
        $curDoc = $row['kd_dk']; $docDate = $row['dt_dk']; $docCompany = $row['ps_name'];
        $docQty = 0.0; $docAmount = 0.0; $lineN = 0;
        if ($mode === 'full' && $gen->hasBlock('doc_header')) {
            $gen->print('doc_header', ['kd_dk' => $curDoc, 'dt_dk' => $docDate, 'ps_name' => $docCompany]);
        }
    }

    // Касса не использует kol_op (у денег нет количества, см. add_kas_line/
    // database/core.php — kol_op всегда NULL на кассовых строках) и не
    // использует pr_op (тоже никогда не заполняется). Направление — пара
    // sm_op/sm_op1: sm_op1 = CREDIT (пришло), sm_op = DEBIT (ушло). Раньше
    // здесь было kol_op*sm_op1 — kol_op=NULL давал 0 всегда, отчёт был
    // полностью сломан (все суммы нулевые).
    $amount = (float)$row['sm_op1'] - (float)$row['sm_op'];
    $docAmount += $amount;
    $lineCount++;

    if ($mode === 'full') {
        $gen->rowNumber++;
        $gen->print('data', [
            'n' => ++$lineN, 'kd_st' => $row['kd_st'], 'nm_im' => $row['nm_im'],
            'kol_op' => (float)$row['kol_op'], 'amount' => $amount,
        ]);
        $pageQty += (float)$row['kol_op']; $pageAmount += $amount;
    }
}
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageAmount > 0)) {
    echo $gen->renderBlock('page_footer', ['kol_op' => $pageQty, 'amount' => $pageAmount]);
}
$flushDoc();
$flushGroup();

echo $gen->renderBlock($mode === 'full' ? 'endReport_full' : 'endReport_short', [
    'docs' => $docCount, 'lines' => $lineCount, 'kol_op' => $grandQty, 'amount' => $grandAmount,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
