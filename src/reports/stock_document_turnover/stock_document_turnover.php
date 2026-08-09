<?php
/**
 * Stock Document Turnover (аналог FmQROtSkl1/FmQROtSkl2, старый Delphi-комплекс)
 * — оборот склада по документам за период, для проверки полноты операций
 * (в первую очередь прихода — не пропущен ли документ).
 *
 * Базовая единица — документ (не строка/не товар). Документы за период
 * сортируются по дате (как в старом отчёте — ORDER BY DT_DK, KD_OP, не по
 * типу отдельным блоком: хронологический порядок нагляднее показывает,
 * не пропущен ли приход перед расходом). Каждый документ печатает номер,
 * дату, тип операции/контрагента, кол-во и сумму — в колонку "Приход" или
 * "Расход" в зависимости от знака (`ms_opr.pr_op`). В mode=full документ
 * раскрывается до строк-позиций (как в operation_register).
 *
 * Суммы считаются через уже существующий rassumd() (database/locations_events.php,
 * порт FmOpr.pas) — поле smou* ("складская" цена, на базе o.sm_op), а не
 * smzk* (закупочная) и не smin* (инвойсная/отпускная) — именно это просил
 * пользователь: приход по цене прихода на склад, расход по складской цене,
 * не по цене покупки/продажи.
 *
 * Входящий остаток — через уже существующий create_historical_stock()
 * (report_stock_helper.php), на день перед date_from.
 *
 * Параметры: nm_sk (склад, обязателен — оборот по документам всегда
 * привязан к одному складу), date_from, date_to, mode=short|full.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_stock_helper.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../../database.php';
require_once __DIR__ . '/../_lang.php';

$nm_sk     = (int)($_REQUEST['nm_sk'] ?? 0);
$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

if (!$nm_sk) report_fail(400, 'nm_sk (warehouse) required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$whName = '';
$s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
$whName = (string)($s->fetchColumn() ?: "#$nm_sk");

// Входящий остаток — склад на конец дня перед началом периода.
$dayBefore = date('Y-m-d', strtotime($date_from . ' -1 day'));
create_historical_stock($conn, $dayBefore, $nm_sk);
$s = $conn->prepare("SELECT COALESCE(SUM(kol_tk),0) AS kol, COALESCE(SUM(kol_tk*sm_tk),0) AS sm FROM tmp_skl WHERE nm_sk = ?");
$s->execute([$nm_sk]);
$opening = $s->fetch(PDO::FETCH_ASSOC);
$openingQty = round((float)$opening['kol'], 4);
$openingSum = round((float)$opening['sm'], 2);

// Документы периода, затронувшие этот склад (хотя бы одна активная строка ms_opr.nm_sk = склад).
$stmt = $conn->prepare("
    SELECT d.nm_zp AS nm_zpd, d.kd_dk, d.dt_dk, d.kd_op, d.kd_ps, d.ou_sk, d.nm_sk AS src_sk,
           COALESCE(ps.im_ps, '') AS ps_name,
           COALESCE(sk_dest.im_sk, '') AS ou_sk_name,
           COALESCE(sk_src.im_sk, '') AS src_sk_name
    FROM ms_dok d
    LEFT JOIN sprps ps      ON ps.kd_ps      = d.kd_ps
    LEFT JOIN sprsk sk_dest ON sk_dest.nm_sk  = d.ou_sk
    LEFT JOIN sprsk sk_src  ON sk_src.nm_sk   = d.nm_sk
    WHERE d.st_dk = '0'
      AND d.dt_dk BETWEEN ? AND ?
      AND EXISTS (SELECT 1 FROM ms_opr o WHERE o.nm_zpd = d.nm_zp AND o.nm_sk = ? AND o.st_dk = '0')
    ORDER BY d.dt_dk, d.kd_op, d.nm_zp
");
$stmt->execute([$date_from, $date_to, $nm_sk]);
$docs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Строки операций (для mode=full) — одним запросом на все документы периода, сгруппированы в PHP по nm_zpd.
$linesByDoc = [];
if ($mode === 'full' && $docs) {
    $ids = array_column($docs, 'nm_zpd');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $conn->prepare("
        SELECT o.nm_zpd, o.pr_op, o.kol_op, o.sm_op, o.sm_op1,
               COALESCE(o.kd_st, '') AS kd_st, COALESCE(i.im_tb, '') AS nm_im
        FROM ms_opr o
        LEFT JOIN sprim i ON i.kd_im = o.kd_im
        WHERE o.nm_zpd IN ($in) AND o.nm_sk = ? AND o.st_dk = '0'
        ORDER BY o.nm_zpd, o.nm_zp
    ");
    $stmt->execute(array_merge($ids, [$nm_sk]));
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $line) {
        $linesByDoc[$line['nm_zpd']][] = $line;
    }
}

// Подпись документа — кто/что, по типу операции (аналог DetailBand1BeforePrint, FmQROtSkl1.pas).
function turnoverDocLabel(array $row, int $nm_sk, array $L): string {
    switch ($row['kd_op']) {
        case '1': return tr($L, 'Receiving') . ($row['ps_name'] !== '' ? ': ' . $row['ps_name'] : '');
        case '2':
            if ((int)$row['ou_sk'] === $nm_sk) {
                return tr($L, 'Transfer in') . ($row['src_sk_name'] !== '' ? ': ' . $row['src_sk_name'] : '');
            } elseif ((int)$row['ou_sk'] > 0) {
                return tr($L, 'Transfer out') . ': ' . $row['ou_sk_name'];
            } elseif ((int)$row['kd_ps'] > 0) {
                return tr($L, 'Return') . ': ' . $row['ps_name'];
            }
            return tr($L, 'Expenditure');
        case '5': return tr($L, 'Sale') . ($row['ps_name'] !== '' ? ': ' . $row['ps_name'] : '');
        case '7': return tr($L, 'Manufacture');
        case '9': return tr($L, 'Discount/Revaluation');
        default:  return tr($L, 'Doc #') . $row['kd_dk'];
    }
}

$filtersSummary = tr($L, 'Warehouse') . ": $whName";

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/stock_document_turnover.html');
$template = strtr($template, [
    '{$tr_title}'      => mb_strtoupper(tr($L, 'Stock Document Turnover'), 'UTF-8'),
    '{$tr_date}'       => tr($L, 'Date'),
    '{$tr_docnum}'     => tr($L, 'Doc<br>#'),
    '{$tr_operation}'  => tr($L, 'Operation'),
    '{$tr_in_qty}'     => tr($L, 'In<br>Qty'),
    '{$tr_in_price}'   => tr($L, 'In<br>Price'),
    '{$tr_in_amount}'  => tr($L, 'In<br>Amount'),
    '{$tr_out_qty}'    => tr($L, 'Out<br>Qty'),
    '{$tr_out_price}'  => tr($L, 'Out<br>Price'),
    '{$tr_out_amount}' => tr($L, 'Out<br>Amount'),
    '{$tr_opening}'    => tr($L, 'Opening Balance'),
    '{$tr_page_total}' => tr($L, 'Page Total'),
    '{$tr_total_in}'   => tr($L, 'Total In'),
    '{$tr_total_out}'  => tr($L, 'Total Out'),
    '{$tr_closing}'    => tr($L, 'Closing Balance'),
    '{$tr_docs}'       => tr($L, 'Docs'),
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

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Stock Document Turnover</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);
echo $gen->renderBlock('opening', ['qty' => $openingQty, 'amount' => $openingSum]);

$totalInQty = 0.0; $totalInSum = 0.0; $totalOutQty = 0.0; $totalOutSum = 0.0;
$docCount = 0; $lineN = 0;

foreach ($docs as $doc) {
    $sums = rassumd($conn, ['nm_zpd' => (int)$doc['nm_zpd'], 'nm_sk' => $nm_sk]);
    $d = $sums['success'] ? $sums['data'] : ['kolp' => 0, 'kolr' => 0, 'smoup' => 0, 'smour' => 0];
    $inQty  = (float)$d['kolp'];  $inSum  = (float)$d['smoup'];
    $outQty = (float)$d['kolr'];  $outSum = (float)$d['smour'];

    $gen->rowNumber++;
    $gen->print('data', [
        'kd_dk' => $doc['kd_dk'], 'dt_dk' => $doc['dt_dk'],
        'label' => turnoverDocLabel($doc, $nm_sk, $L),
        'in_qty' => $inQty ?: '', 'in_sum' => $inQty ? $inSum : '',
        'out_qty' => $outQty ?: '', 'out_sum' => $outQty ? $outSum : '',
        'rowbg' => $docCount % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $docCount++;
    $totalInQty += $inQty; $totalInSum += $inSum; $totalOutQty += $outQty; $totalOutSum += $outSum;
    $pageInQty += $inQty; $pageInSum += $inSum; $pageOutQty += $outQty; $pageOutSum += $outSum;

    if ($mode === 'full' && !empty($linesByDoc[$doc['nm_zpd']])) {
        foreach ($linesByDoc[$doc['nm_zpd']] as $line) {
            $qty = (float)$line['kol_op'];
            $price = (float)$line['sm_op'];
            $lineAmount = $qty * $price;
            $isOut = $line['pr_op'] === '-';
            $gen->rowNumber++;
            $gen->print('data_line', [
                'n' => ++$lineN, 'kd_st' => $line['kd_st'], 'nm_im' => $line['nm_im'],
                'in_qty' => $isOut ? '' : $qty, 'in_price' => $isOut ? '' : $price, 'in_sum' => $isOut ? '' : $lineAmount,
                'out_qty' => $isOut ? $qty : '', 'out_price' => $isOut ? $price : '', 'out_sum' => $isOut ? $lineAmount : '',
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}
if ($gen->hasBlock('page_footer') && ($pageInQty > 0 || $pageOutQty > 0)) {
    echo $gen->renderBlock('page_footer', [
        'in_qty' => $pageInQty, 'in_sum' => $pageInSum, 'out_qty' => $pageOutQty, 'out_sum' => $pageOutSum,
    ]);
}

$closingQty = $openingQty + $totalInQty - $totalOutQty;
$closingSum = $openingSum + $totalInSum - $totalOutSum;

echo $gen->renderBlock('endReport', [
    'in_qty' => $totalInQty, 'in_sum' => $totalInSum, 'out_qty' => $totalOutQty, 'out_sum' => $totalOutSum,
    'opening_qty' => $openingQty, 'opening_sum' => $openingSum,
    'closing_qty' => $closingQty, 'closing_sum' => $closingSum,
    'docs' => $docCount,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
