<?php
/**
 * Client Balance Summary — быстрая справка по клиенту/поставщику
 * (аналог "Customer Balance Summary" в стандартных ERP: Zoho Books,
 * Business Central и т.п. — см. память accounts_terminology_and_opening_balances).
 *
 * Одна строка на компанию, без документов — для этого есть Client Turnover/
 * Company Turnover (детальный реестр). Здесь только:
 *   Invoiced        = сумма продаж за период (kd_op=2/5, pr_op='-')
 *   Received        = кассовый приход от клиента за период (kd_op=3, sm_op1 —
 *                      CREDIT; sm_op/sm_op1 не по pr_op, см. докблок DokKasDialog.js)
 *   Closing Balance = текущее сальдо sprps.sm_os (тот же принцип, что в
 *                      Debt Report — живое поле, не пересчитывается на дату)
 *
 * Параметры: date_from, date_to (период для Invoiced/Received), kd_ps (0=все).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
require_once __DIR__ . '/../report_query_helper.php';
$qf = get_query_filter($conn, 'o');

$psWhere = $kd_ps ? " AND o.kd_ps = ?" : '';
$stmt = $conn->prepare("
    SELECT o.kd_ps,
           COALESCE(ps.im_ps, " . sql_cat($conn, "'Company #'", "o.kd_ps") . ") AS ps_name,
           SUM(CASE WHEN o.kd_op IN ('2','5') AND o.pr_op='-' THEN o.kol_op * o.sm_op1 ELSE 0 END) AS invoiced,
           SUM(CASE WHEN o.kd_op='3' THEN o.sm_op1 ELSE 0 END) AS received
    FROM ms_opr o
    LEFT JOIN sprps ps ON ps.kd_ps = o.kd_ps
    WHERE o.st_dk = '0' AND o.kd_ps > 0
      AND o.dt_dk BETWEEN ? AND ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      {$qf['sql']}{$psWhere}
    GROUP BY o.kd_ps, ps.im_ps
    HAVING invoiced > 0 OR received > 0
    ORDER BY ps.im_ps
");
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($kd_ps) { $params[] = $kd_ps; }
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Закрывающий баланс — живое поле sprps.sm_os (текущее сальдо, как в Debt
// Report), подтягивается отдельно, чтобы попасть в отчёт даже для компаний
// без движения за выбранный период (баланс есть, оборота нет).
$balances = [];
if ($rows) {
    $ids = array_column($rows, 'kd_ps');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $bStmt = $conn->prepare("SELECT kd_ps, COALESCE(sm_os, 0) AS sm_os FROM sprps WHERE kd_ps IN ($in)");
    $bStmt->execute($ids);
    foreach ($bStmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $balances[(int)$r['kd_ps']] = (float)$r['sm_os']; }
}

$filterParts = [];
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Company') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/client_balance_summary.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Client Balance Summary'), 'UTF-8'),
    '{$tr_company}'  => tr($L, 'Company'),
    '{$tr_invoiced}' => tr($L, 'Invoiced'),
    '{$tr_received}' => tr($L, 'Received'),
    '{$tr_closing}'  => tr($L, 'Closing Balance'),
    '{$tr_total}'    => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Client Balance Summary</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);
$lineN = 0;
foreach ($rows as $row) {
    $gen->rowNumber++;
    $gen->print('data', [
        'ps_name'  => $row['ps_name'],
        'invoiced' => round((float)$row['invoiced'], 2),
        'received' => round((float)$row['received'], 2),
        'closing'  => round($balances[(int)$row['kd_ps']] ?? 0.0, 2),
        'rowbg' => $lineN++ % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
}
echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
