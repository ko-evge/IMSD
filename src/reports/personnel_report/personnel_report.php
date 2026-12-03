<?php
/**
 * Personnel Report (FmQRSvPer) — активность пользователей за период: кто
 * создавал документы и кто вводил строки операций.
 *
 * Тонкость: ms_dok.pr_us (создал документ) и ms_opr.pr_us (ввёл конкретную
 * строку) — НЕЗАВИСИМЫЕ поля. Один человек может создать шапку документа,
 * другой — дозаполнить/добавить строки в него позже (в текущих данных
 * такого расхождения нет, но механизм это допускает). Смешивать их в один
 * счётчик — терять эту разницу, поэтому две отдельные колонки:
 *   Docs Created  = документы, где этот юзер — d.pr_us
 *   Lines Entered = строки операций, где этот юзер — o.pr_us (может
 *                   включать строки в документах, созданных ДРУГИМ юзером)
 *
 * mode=full — под каждым пользователем раскрываются документы, которые он
 *             создал (дата, номер, тип).
 *
 * Параметры: date_from, date_to (ОБЯЗАТЕЛЬНЫ), kd_us (пользователь,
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
$kd_us     = (int)($_REQUEST['kd_us'] ?? 0);
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$opLabel = [
    '1' => tr($L, 'Receiving'), '2' => tr($L, 'Expenditure'), '3' => tr($L, 'Cash/Bank'),
    '4' => tr($L, 'Orders'), '5' => tr($L, 'Selling'), '7' => tr($L, 'Workshop'), '9' => tr($L, 'Discount'),
];

// Документы, созданные каждым пользователем — для Docs Created и для
// full-режима (раскрытие до документа).
$docWhere = "d.st_dk = '0' AND d.dt_ob BETWEEN ? AND ? AND (d.pr_dl IS NULL OR d.pr_dl != '1') AND d.pr_us > 0";
$docParams = [$date_from, $date_to];
if ($kd_us) { $docWhere .= " AND d.pr_us = ?"; $docParams[] = $kd_us; }
$docStmt = $conn->prepare("
    SELECT d.pr_us, COALESCE(u.im_p, " . sql_cat($conn, "'User #'", "d.pr_us") . ") AS user_name,
           d.nm_zp, d.kd_dk, d.dt_ob, d.kd_op
    FROM ms_dok d
    LEFT JOIN sprus u ON u.kd_p = d.pr_us
    WHERE $docWhere
    ORDER BY u.im_p, d.dt_ob, d.kd_dk
");
$docStmt->execute($docParams);
$docRows = $docStmt->fetchAll(PDO::FETCH_ASSOC);

$byUser = [];
foreach ($docRows as $r) {
    $key = $r['user_name'];
    if (!isset($byUser[$key])) $byUser[$key] = ['docs' => [], 'lines' => 0];
    $byUser[$key]['docs'][] = $r;
}

// Строки операций, введённые каждым пользователем (o.pr_us) — отдельно от
// того, кто создал документ (см. докблок выше).
$lineWhere = "o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') AND o.pr_us > 0";
$lineParams = [$date_from, $date_to];
if ($kd_us) { $lineWhere .= " AND o.pr_us = ?"; $lineParams[] = $kd_us; }
$lineStmt = $conn->prepare("
    SELECT o.pr_us, COALESCE(u.im_p, " . sql_cat($conn, "'User #'", "o.pr_us") . ") AS user_name, COUNT(*) AS line_count
    FROM ms_opr o
    LEFT JOIN sprus u ON u.kd_p = o.pr_us
    WHERE $lineWhere
    GROUP BY o.pr_us, u.im_p
");
$lineStmt->execute($lineParams);
foreach ($lineStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = $r['user_name'];
    if (!isset($byUser[$key])) $byUser[$key] = ['docs' => [], 'lines' => 0];
    $byUser[$key]['lines'] = (int)$r['line_count'];
}
ksort($byUser);

$filterParts = [];
if ($kd_us) {
    $s = $conn->prepare("SELECT im_p FROM sprus WHERE kd_p = ?"); $s->execute([$kd_us]);
    $filterParts[] = tr($L, 'User') . ': ' . ($s->fetchColumn() ?: "#$kd_us");
}
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/personnel_report.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Personnel Report'), 'UTF-8'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_user}'     => tr($L, 'User'),
    '{$tr_docs}'     => tr($L, 'Docs Created'),
    '{$tr_lines}'    => tr($L, 'Lines Entered'),
    '{$tr_total}'    => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Personnel Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandDocs = 0; $grandLines = 0;
$lineN = 0;
foreach ($byUser as $userName => $info) {
    $docCount = count($info['docs']);
    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN, 'user_name' => $userName,
        'docs' => $docCount, 'lines' => $info['lines'],
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $grandDocs += $docCount; $grandLines += $info['lines'];

    if ($mode === 'full') {
        foreach ($info['docs'] as $d) {
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $d['dt_ob'] . '  ' . $d['kd_dk'] . '  ' . ($opLabel[$d['kd_op']] ?? "Op #{$d['kd_op']}"),
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}

echo $gen->renderBlock('endReport', ['docs' => $grandDocs, 'lines' => $grandLines]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
