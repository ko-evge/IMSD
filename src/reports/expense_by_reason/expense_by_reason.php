<?php
/**
 * Expense by Reason — сводка/реестр кассовых операций (kd_op=3) по причине
 * (kd_opk → spropk) за период. Полный аналог Service Report по идеологии
 * (см. [[ms_sum_business_logic]]/service_report.php) — только привязка
 * другая: причина кассовой операции (kd_opk), а не вид услуги (kd_sm).
 *
 * Решение пользователя 2026-07-11 — не делать отдельный Service-документ,
 * а вести причину операции полем kd_opk на обычной кассовой строке (см.
 * [[unimplemented_doc_types_2026_07_11]] в памяти).
 *
 * Касса не использует pr_op (не заполняется на кассовых строках, см.
 * add_kas_line/database/core.php) — направление кодируется парой полей:
 * sm_op1 = CREDIT (пришло) → In, sm_op = DEBIT (ушло) → Out.
 *
 * Строки без указанной причины (kd_opk IS NULL) собираются в "(No reason)" —
 * не пропускаются молча, иначе итог не сойдётся с Bank Report.
 *
 * mode=short — только суммы по причинам.
 * mode=full  — под каждой причиной раскрываются документы, давшие эту
 *              сумму (дата, номер, компания, In/Out).
 *
 * Параметры: date_from, date_to (ОБЯЗАТЕЛЬНЫ), kd_opk (причина,
 * опционально), mode=short|full.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$kd_opk    = (int)($_REQUEST['kd_opk'] ?? 0);
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$where = "d.kd_op = '3' AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')";
$params = [$date_from, $date_to];
if ($kd_opk) { $where .= " AND o.kd_opk = ?"; $params[] = $kd_opk; }

$stmt = $conn->prepare("
    SELECT COALESCE(opk.im_op, '(No reason)') AS reason_name,
           d.kd_dk, o.dt_dk, o.sm_op, o.sm_op1, COALESCE(ps.im_ps, '') AS ps_name
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN spropk opk ON opk.kd_opk = o.kd_opk
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    WHERE $where
    ORDER BY reason_name, o.dt_dk, d.kd_dk
");
$stmt->execute($params);
$allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Группировка по причине (не по документу) — общая сортировка по причинам.
$reasons = [];
foreach ($allRows as $r) {
    $key = $r['reason_name'];
    if (!isset($reasons[$key])) $reasons[$key] = [];
    $reasons[$key][] = $r;
}

$filterParts = [];
if ($kd_opk) {
    $s = $conn->prepare("SELECT im_op FROM spropk WHERE kd_opk = ?"); $s->execute([$kd_opk]);
    $filterParts[] = tr($L, 'Reason') . ': ' . ($s->fetchColumn() ?: "#$kd_opk");
}
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки статичны на весь рендер, а onStartPage авто-повторяет
// colheads БЕЗ vars — переводим строковой заменой ДО компиляции шаблона
// (см. inventory.php).
$template = file_get_contents(__DIR__ . '/expense_by_reason.html');
$template = strtr($template, [
    '{$tr_title}'   => mb_strtoupper(tr($L, 'Expense by Reason'), 'UTF-8'),
    '{$tr_num}'     => tr($L, '#'),
    '{$tr_reason}'  => tr($L, 'Reason'),
    '{$tr_docs}'    => tr($L, 'Docs'),
    '{$tr_in}'      => tr($L, 'In'),
    '{$tr_out}'     => tr($L, 'Out'),
    '{$tr_total}'   => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Expense by Reason</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandIn = 0.0; $grandOut = 0.0;
$lineN = 0;
foreach ($reasons as $reasonName => $lines) {
    $rIn = 0.0; $rOut = 0.0;
    foreach ($lines as $l) { $rIn += (float)$l['sm_op1']; $rOut += (float)$l['sm_op']; }
    $rIn = round($rIn, 2); $rOut = round($rOut, 2);

    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN, 'reason_name' => $reasonName,
        'docs' => count($lines), 'sum_in' => $rIn, 'sum_out' => $rOut, 'net' => $rIn - $rOut,
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $grandIn += $rIn; $grandOut += $rOut;

    if ($mode === 'full') {
        foreach ($lines as $l) {
            $in = round((float)$l['sm_op1'], 2); $out = round((float)$l['sm_op'], 2);
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $l['dt_dk'] . '  ' . $l['kd_dk'] . ($l['ps_name'] !== '' ? '  ' . $l['ps_name'] : ''),
                'sum_in' => $in, 'sum_out' => $out,
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}

echo $gen->renderBlock('endReport', ['sum_in' => round($grandIn, 2), 'sum_out' => round($grandOut, 2), 'net' => round($grandIn - $grandOut, 2)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
