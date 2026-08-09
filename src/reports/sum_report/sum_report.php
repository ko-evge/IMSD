<?php
/**
 * Sum Report (FmQRSum) — сводка по типам документов за период (Receiving/
 * Expenditure/Cash-Bank/Orders/Selling/Workshop/Discount): кол-во
 * документов, кол-во/сумма прихода-расхода — "приборная панель" по всей
 * активности сразу, не открывая каждый отчёт по отдельности.
 *
 * kd_op=3 (касса) — своя пара полей, НЕ pr_op (см. докблок DokKasDialog.js):
 * sm_op = DEBIT (деньги уходят) → Out, sm_op1 = CREDIT (деньги приходят)
 * → In, без qty. Раньше здесь была общая для всех kd_op формула по pr_op —
 * pr_op НИКОГДА не заполняется на кассовых строках (add_kas_line его не
 * пишет), поэтому строка Cash/Bank всегда показывала 0/0 (тот же баг,
 * что чинили в bank_report.php/expense_by_reason.php).
 *
 * kd_op=7 — общий код для двух РАЗНЫХ по смыслу под-типов (см. DokDialog
 * доккомментарии, pr_ch на ms_dok): pr_ch=71 Manufacture (произвели изделие
 * — обычно только приход компонентов в минус / готового в плюс), pr_ch=70
 * Correction (ручная корректировка остатка — одним документом может и
 * прибавить, и убавить разные позиции, попадая СРАЗУ в обе колонки In/Out).
 * Раньше обе показывались одной строкой "Workshop" — теперь разделены.
 *
 * mode=short — только сводка по типам (одна строка на кажд. под-тип).
 * mode=full  — под каждым типом раскрываются документы, давшие эту сумму
 *              (дата, номер, компания, In/Out).
 *
 * Параметры: date_from, date_to (ОБЯЗАТЕЛЬНЫ), mode=short|full.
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
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$ops = [
    '1' => tr($L, 'Receiving'), '2' => tr($L, 'Expenditure'), '3' => tr($L, 'Cash/Bank'),
    '4' => tr($L, 'Orders'), '5' => tr($L, 'Selling'), '9' => tr($L, 'Discount'),
];
// kd_op=7 разбит по pr_ch (см. докблок выше) — отдельная карта под-типов.
$opsWorkshop = ['70' => tr($L, 'Correction'), '71' => tr($L, 'Manufacture')];

// Группировка по документу (не только по типу) — нужна и для сводки
// (doc_count), и для full-режима (раскрытие до документа), одним запросом.
// Ключ группировки — kd_op, а для kd_op=7 ещё и pr_ch (под-тип).
$stmt = $conn->prepare("
    SELECT o.kd_op, d.pr_ch, o.nm_zpd, d.kd_dk, d.dt_dk, COALESCE(ps.im_ps, '') AS ps_name,
           SUM(CASE WHEN o.kd_op = '3' THEN 0 WHEN o.pr_op='+' THEN o.kol_op ELSE 0 END) AS qty_in,
           SUM(CASE WHEN o.kd_op = '3' THEN 0 WHEN o.pr_op='-' THEN o.kol_op ELSE 0 END) AS qty_out,
           SUM(CASE WHEN o.kd_op = '3' THEN COALESCE(o.sm_op1,0)
                    WHEN o.pr_op='+' THEN o.kol_op * o.sm_op ELSE 0 END) AS sum_in,
           SUM(CASE WHEN o.kd_op = '3' THEN COALESCE(o.sm_op,0)
                    WHEN o.pr_op='-' THEN o.kol_op * o.sm_op ELSE 0 END) AS sum_out
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    WHERE o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    GROUP BY o.kd_op, d.pr_ch, o.nm_zpd, d.kd_dk, d.dt_dk, ps.im_ps
    ORDER BY o.kd_op, d.dt_dk, d.kd_dk
");
$stmt->execute([$date_from, $date_to]);
$docRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Сгруппировать построчную выборку по типу операции — kd_op=7 дробится по
// pr_ch (Correction/Manufacture), остальные — как есть.
$byOp = [];
foreach ($docRows as $r) {
    $key = $r['kd_op'] === '7' ? '7:' . $r['pr_ch'] : $r['kd_op'];
    $byOp[$key][] = $r;
}

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/sum_report.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Summary Report'), 'UTF-8'),
    '{$tr_num}'        => tr($L, '#'),
    '{$tr_operation}'  => tr($L, 'Operation'),
    '{$tr_docs}'       => tr($L, 'Docs'),
    '{$tr_in}'         => tr($L, 'In'),
    '{$tr_out}'        => tr($L, 'Out'),
    '{$tr_net}'        => tr($L, 'Net'),
    '{$tr_total_docs}' => tr($L, 'Total documents'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Summary Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to,
]);
echo $gen->renderBlock('colheads', []);

$lineN = 0;
$grandDocs = 0; $grandIn = 0.0; $grandOut = 0.0;
foreach ($byOp as $key => $docs) {
    $opIn = 0.0; $opOut = 0.0;
    foreach ($docs as $d) { $opIn += (float)$d['sum_in']; $opOut += (float)$d['sum_out']; }
    $opIn = round($opIn, 2); $opOut = round($opOut, 2);

    // PHP приводит числовые строковые ключи массива к int (иначе '7:70'
    // осталось бы строкой, а '1' стало бы int(1)) — приводим явно обратно.
    $keyStr = (string)$key;
    if (str_starts_with($keyStr, '7:')) {
        $prCh = substr($keyStr, 2);
        $opName = $opsWorkshop[$prCh] ?? "Workshop #$prCh";
    } else {
        $opName = $ops[$keyStr] ?? "Op #$keyStr";
    }

    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN,
        'op_name' => $opName,
        'docs' => count($docs),
        'sum_in' => $opIn, 'sum_out' => $opOut, 'net' => $opIn - $opOut,
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $grandDocs += count($docs); $grandIn += $opIn; $grandOut += $opOut;

    if ($mode === 'full') {
        foreach ($docs as $d) {
            $in = round((float)$d['sum_in'], 2); $out = round((float)$d['sum_out'], 2);
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $d['dt_dk'] . '  ' . $d['kd_dk'] . ($d['ps_name'] !== '' ? '  ' . $d['ps_name'] : ''),
                'sum_in' => $in, 'sum_out' => $out,
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}

echo $gen->renderBlock('endReport', ['docs' => $grandDocs, 'sum_in' => round($grandIn, 2), 'sum_out' => round($grandOut, 2), 'net' => round($grandIn - $grandOut, 2)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
