<?php
/**
 * Company Turnover — оборот по контрагенту за период (FmQROtObPs analogue).
 *
 * Та же структура, что и Document Turnover (In Qty/In Amount/Out Qty/Out
 * Amount, документ — базовая единица, документная строка печатается ВСЕГДА,
 * в mode=full раскрывается до строк-позиций без повтора даты/номера/типа,
 * mode=short — только строки-документы) — единственная разница: привязка
 * к компании (kd_ps), а не к складу.
 *
 * Направление движения:
 *   kd_op=1 (приход, pr_op='+') → In; kd_op=2/5 (расход/продажа, pr_op='-')
 *   → Out — как в Document Turnover.
 *   kd_op=3 (касса) — своя пара полей, не pr_op (см. DokKasDialog.js):
 *   sm_op = DEBIT (деньги уходят) → Out, sm_op1 = CREDIT (деньги приходят)
 *   → In. У денег нет количества (qty), только сумма.
 *
 * Цены — sm_op/sm_op1 (закупочная/отпускная, то что реально написано в
 * накладной контрагенту), НЕ складская себестоимость (в отличие от
 * Document Turnover, где используется smou через rassumd).
 *
 * Без входящего остатка (для компании это уже задолженность, не складская
 * величина — см. Client Turnover).
 *
 * Параметры: kd_ps (компания, 0=все), date_from, date_to, mode=short|full.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_query_helper.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../report_ledger_direction_helper.php';
require_once __DIR__ . '/../_lang.php';

$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);
$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 'o');

$psWhere = $kd_ps ? " AND o.kd_ps = ?" : '';
$stmt = $conn->prepare("
    SELECT o.nm_zpd, o.dt_dk, o.kd_op, o.kd_dk, o.kd_st, o.ed_iz, o.pr_op,
           o.kol_op, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS item_name,
           o.kd_ps, COALESCE(ps.im_ps, " . sql_cat($conn, "'Company #'", "o.kd_ps") . ") AS ps_name
    FROM ms_opr o
    LEFT JOIN sprim i  ON i.kd_im = o.kd_im
    LEFT JOIN sprps ps ON ps.kd_ps = o.kd_ps
    WHERE o.st_dk = '0'
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND o.kd_ps > 0
      AND o.kd_op IN ('1','2','3','5')
      AND o.dt_dk BETWEEN ? AND ?
      {$qf['sql']}{$psWhere}
    ORDER BY ps.im_ps, o.dt_dk, o.kd_dk, o.nm_zpd, o.nm_zp
");
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($kd_ps) { $params[] = $kd_ps; }
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$opLabel = ['1' => tr($L, 'Receipt'), '2' => tr($L, 'Shipment'), '3' => tr($L, 'Cash'), '5' => tr($L, 'Sale')];

// Сгруппировать построчную выборку в документы: компания → документ → строки.
$companies = [];
foreach ($rows as $row) {
    $co = $row['ps_name'];
    $docId = $row['nm_zpd'];
    if (!isset($companies[$co])) $companies[$co] = [];
    if (!isset($companies[$co][$docId])) {
        $companies[$co][$docId] = ['dt_dk' => $row['dt_dk'], 'kd_dk' => $row['kd_dk'], 'kd_op' => $row['kd_op'], 'lines' => []];
    }
    $companies[$co][$docId]['lines'][] = $row;
}

// Строка → {in_qty, in_sum, out_qty, out_sum} по направлению — общая с
// client_turnover.php, см. report_ledger_direction_helper.php.

$filterParts = [];
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Company') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filtersSummary = implode('  ·  ', $filterParts) ?: tr($L, 'All Companies');

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/company_turnover.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Company Turnover'), 'UTF-8'),
    '{$tr_date}'       => tr($L, 'Date'),
    '{$tr_docnum}'     => tr($L, 'Doc<br>#'),
    '{$tr_operation}'  => tr($L, 'Operation'),
    '{$tr_in_qty}'     => tr($L, 'In<br>Qty'),
    '{$tr_in_price}'   => tr($L, 'In<br>Price'),
    '{$tr_in_amount}'  => tr($L, 'In<br>Amount'),
    '{$tr_out_qty}'    => tr($L, 'Out<br>Qty'),
    '{$tr_out_price}'  => tr($L, 'Out<br>Price'),
    '{$tr_out_amount}' => tr($L, 'Out<br>Amount'),
    '{$tr_subtotal}'   => tr($L, 'Subtotal'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_grand_total}'=> tr($L, 'Grand Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);

$pageInQty = 0.0; $pageInSum = 0.0; $pageOutQty = 0.0; $pageOutSum = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageInQty, &$pageInSum, &$pageOutQty, &$pageOutSum) {
    if ($pageInQty > 0 || $pageOutQty > 0) {
        echo $gen->renderBlock('page_footer', [
            'in_qty' => $pageInQty, 'in_sum' => $pageInSum, 'out_qty' => $pageOutQty, 'out_sum' => $pageOutSum,
        ]);
    }
    $pageInQty = 0.0; $pageInSum = 0.0; $pageOutQty = 0.0; $pageOutSum = 0.0;
}, 'page_footer');
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Company Turnover</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandInQty = 0.0; $grandInSum = 0.0; $grandOutQty = 0.0; $grandOutSum = 0.0;
$docIdx = 0;

foreach ($companies as $coName => $docs) {
    if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $coName]);
    $coInQty = 0.0; $coInSum = 0.0; $coOutQty = 0.0; $coOutSum = 0.0;

    foreach ($docs as $doc) {
        $docInQty = 0.0; $docInSum = 0.0; $docOutQty = 0.0; $docOutSum = 0.0;
        foreach ($doc['lines'] as $line) {
            $d = ctDirection($line);
            $docInQty += $d['in_qty']; $docInSum += $d['in_sum'];
            $docOutQty += $d['out_qty']; $docOutSum += $d['out_sum'];
        }

        $gen->rowNumber++;
        $gen->print('data', [
            'dt_dk' => $doc['dt_dk'], 'kd_dk' => $doc['kd_dk'] ?? '',
            'op_label' => $opLabel[$doc['kd_op']] ?? $doc['kd_op'],
            'in_qty' => $docInQty ?: '', 'in_sum' => $docInSum ?: '',
            'out_qty' => $docOutQty ?: '', 'out_sum' => $docOutSum ?: '',
            'rowbg' => $docIdx++ % 2 === 1 ? 'background-color:#f7f7f7;' : '',
        ]);

        // Накопить в итоги ДО цикла по строкам-позициям — разрыв страницы
        // может случиться посреди этого цикла (см. PForm2 breakBeforeIfWontFit),
        // и до этого места сумма документа иначе не попадёт в "Page Total".
        $coInQty += $docInQty; $coInSum += $docInSum; $coOutQty += $docOutQty; $coOutSum += $docOutSum;
        $pageInQty += $docInQty; $pageInSum += $docInSum; $pageOutQty += $docOutQty; $pageOutSum += $docOutSum;

        if ($mode === 'full') {
            $lineN = 0;
            foreach ($doc['lines'] as $line) {
                $d = ctDirection($line);
                $gen->rowNumber++;
                $gen->print('data_line', [
                    'n' => ++$lineN, 'item_name' => $line['item_name'],
                    'in_qty' => $d['in_qty'] ?: '', 'in_price' => $d['in_price'] ?: '', 'in_sum' => $d['in_sum'] ?: '',
                    'out_qty' => $d['out_qty'] ?: '', 'out_price' => $d['out_price'] ?: '', 'out_sum' => $d['out_sum'] ?: '',
                    'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
                ]);
            }
        }
    }

    if ($gen->hasBlock('company_subtotal')) {
        $gen->print('company_subtotal', [
            'company_name' => $coName, 'in_qty' => $coInQty, 'in_sum' => $coInSum,
            'out_qty' => $coOutQty, 'out_sum' => $coOutSum,
        ]);
    }
    $grandInQty += $coInQty; $grandInSum += $coInSum; $grandOutQty += $coOutQty; $grandOutSum += $coOutSum;
}
if ($gen->hasBlock('page_footer') && ($pageInQty > 0 || $pageOutQty > 0)) {
    echo $gen->renderBlock('page_footer', [
        'in_qty' => $pageInQty, 'in_sum' => $pageInSum, 'out_qty' => $pageOutQty, 'out_sum' => $pageOutSum,
    ]);
}

echo $gen->renderBlock('endReport', [
    'in_qty' => $grandInQty, 'in_sum' => $grandInSum, 'out_qty' => $grandOutQty, 'out_sum' => $grandOutSum,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
