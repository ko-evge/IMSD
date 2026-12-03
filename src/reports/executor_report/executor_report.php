<?php
/**
 * Executor Report (FmQRIsp) — отчёт по исполнителям за период.
 * Кто что делал: из ms_rab (привязка исполнителей к документам, диалог
 * [531] PersonalDialog.js). Поля — как в форме назначения исполнителя:
 * Person (kd_kl → sprkl), Department (kd_pd → sprpd), Quantity (kl_op).
 *
 * mode=short — одна строка на исполнителя (кол-во документов + сумма Qty).
 * mode=full  — под каждым исполнителем раскрываются сами документы
 *              (дата, номер, тип, qty, комментарий).
 *
 * Параметры: date_from, date_to (ОБЯЗАТЕЛЬНЫ), kd_kl (исполнитель,
 * опционально), mode=short|full.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$kd_kl     = (int)($_REQUEST['kd_kl'] ?? 0);
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$where = "d.dt_dk BETWEEN ? AND ? AND (r.pr_dl IS NULL OR r.pr_dl != '1')";
$params = [$date_from, $date_to];
if ($kd_kl) { $where .= " AND r.kd_kl = ?"; $params[] = $kd_kl; }

$stmt = $conn->prepare("
    SELECT r.kd_kl, COALESCE(k.im_kl, " . sql_cat($conn, "'Person #'", "r.kd_kl") . ") AS executor,
           COALESCE(pd.im_pd, '') AS department,
           r.dt_dk, r.kd_dk, r.kd_op, r.kl_op, COALESCE(r.text, '') AS comment
    FROM ms_rab r
    JOIN ms_dok d ON d.nm_zp = r.nm_zpd
    LEFT JOIN sprkl k  ON k.kd_kl  = r.kd_kl
    LEFT JOIN sprpd pd ON pd.kd_pd = r.kd_pd
    WHERE $where
    ORDER BY k.im_kl, r.dt_dk, r.kd_dk
");
$stmt->execute($params);
$allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$opLabel = [
    '1' => tr($L, 'Receiving'), '2' => tr($L, 'Expenditure'), '3' => tr($L, 'Cash'),
    '4' => tr($L, 'Order'), '5' => tr($L, 'Sale'), '7' => tr($L, 'Manufacture'), '9' => tr($L, 'Discount'),
];

// Группировка по исполнителю (не по документу).
$executors = [];
foreach ($allRows as $r) {
    $key = $r['executor'];
    if (!isset($executors[$key])) $executors[$key] = ['department' => $r['department'], 'lines' => []];
    $executors[$key]['lines'][] = $r;
}

$filterParts = [];
if ($kd_kl) {
    $s = $conn->prepare("SELECT im_kl FROM sprkl WHERE kd_kl = ?"); $s->execute([$kd_kl]);
    $filterParts[] = tr($L, 'Person') . ': ' . ($s->fetchColumn() ?: "#$kd_kl");
}
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки статичны, а onStartPage авто-повторяет colheads БЕЗ vars —
// подставляем перевод строковой заменой ДО компиляции шаблона.
$template = file_get_contents(__DIR__ . '/executor_report.html');
$template = strtr($template, [
    'EXECUTOR REPORT' => mb_strtoupper(tr($L, 'Executor Report'), 'UTF-8'),
    '>#<'          => '>' . tr($L, '#') . '<',
    '>Person<'     => '>' . tr($L, 'Person') . '<',
    '>Department<' => '>' . tr($L, 'Department') . '<',
    '>Documents<'  => '>' . tr($L, 'Documents') . '<',
    '>Quantity<'   => '>' . tr($L, 'Quantity') . '<',
    'Documents: {$docs}' => tr($L, 'Documents') . ': {$docs}',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Executor Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandDocs = 0; $grandQty = 0.0;
$lineN = 0;
foreach ($executors as $executor => $info) {
    $docCount = count($info['lines']);
    $qtyTotal = 0.0;
    foreach ($info['lines'] as $l) { $qtyTotal += (float)$l['kl_op']; }

    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN, 'nm_im' => $executor, 'ps_name' => $info['department'],
        'kol_op' => $docCount, 'amount' => round($qtyTotal, 2),
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $grandDocs += $docCount; $grandQty += $qtyTotal;

    if ($mode === 'full') {
        foreach ($info['lines'] as $l) {
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $l['dt_dk'] . '  ' . $l['kd_dk'] . '  ' . ($opLabel[$l['kd_op']] ?? $l['kd_op'])
                    . ($l['comment'] !== '' ? '  ' . $l['comment'] : ''),
                'amount' => round((float)$l['kl_op'], 2),
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}

echo $gen->renderBlock('endReport', ['docs' => $grandDocs, 'amount' => round($grandQty, 2)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
