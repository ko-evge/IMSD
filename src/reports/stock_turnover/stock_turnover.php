<?php
/**
 * Stock Turnover — оборотная ведомость по складу за период (бухгалтерия/аналитика).
 *
 * Отличие от Stock Summary (тот — для завсклада, простой остаток на
 * начало/конец): здесь разбивка на приход/расход за период + суммы —
 * данные для сверки и анализа, а не только "сколько сейчас на полке".
 *
 * Для каждого товара:
 *   Qty Open  = остаток на начало периода (create_historical_stock, date_from-1)
 *   Qty In    = приход за период (ms_opr, pr_op='+')
 *   Qty Out   = расход за период (ms_opr, pr_op='-')
 *   Qty Close = Qty Open + Qty In - Qty Out (сверяется с реальным остатком
 *               на date_to — если разошлось, где-то пропущена операция)
 *   Price     = складская себестоимость на конец периода (AVG(sm_tk) по
 *               оставшимся партиям, как в Stock Summary)
 *   Sum Open / Sum Close — стоимость остатка на начало/конец
 *
 * Поля товара — как в Inventory (Item, Part #).
 *
 * Параметры: nm_sk (склад, ОБЯЗАТЕЛЕН), date_from, date_to (ОБЯЗАТЕЛЬНЫ),
 * kd_ps (поставщик, опционально), kd_im (товар, опционально),
 * kd_tg (группа товара, опционально), mode=short|full.
 *
 * mode=full — под каждым товаром раскрываются все документы, давшие его
 * приход/расход за период (те же колонки, но вместо наименования товара —
 * дата/номер/тип документа), чтобы сверить движение "вручную", документ за
 * документом (как data_line в Stock Document Turnover, только сгруппировано
 * по товару, а не по документу).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_stock_helper.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$nm_sk     = (int)($_REQUEST['nm_sk'] ?? 0);
$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);
$kd_im     = (int)($_REQUEST['kd_im'] ?? 0);
$kd_tg     = (int)($_REQUEST['kd_tg'] ?? 0);
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

if (!$nm_sk) report_fail(400, 'nm_sk (warehouse) required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$whName = '';
$s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
$whName = (string)($s->fetchColumn() ?: "#$nm_sk");
// closeCursor — fetchColumn() не гарантированно финализирует statement в SQLite
// (в отличие от MySQL), а ниже DROP TABLE tmp_skl падает с "database table
// is locked", если на соединении висит хоть один незакрытый statement.
$s->closeCursor();

$extraWhere = '';
$extraParams = [];
if ($kd_ps) { $extraWhere .= " AND t.kd_ps = ?"; $extraParams[] = $kd_ps; }
if ($kd_im) { $extraWhere .= " AND t.kd_im = ?"; $extraParams[] = $kd_im; }
if ($kd_tg) { $extraWhere .= " AND t.kd_tg = ?"; $extraParams[] = $kd_tg; }

$SEP = "\x01"; // ключ группировки kd_im+kd_st (Part # обязан отображаться всегда)

// Остаток на начало периода.
$dayBefore = date('Y-m-d', strtotime($date_from . ' -1 day'));
create_historical_stock($conn, $dayBefore, $nm_sk);
// COALESCE(kd_st,'') — kd_st хранится то NULL, то '' в зависимости от пути
// создания партии (например, партия-приёмник перемещения получает NULL, см.
// core.php add_opr_line/insert_dok, а старые партии часто ''); без COALESCE
// в GROUP BY это два разных ключа в SQL, которые ключ $SEP в PHP ниже
// (kd_st ?? '') считает ОДНИМ — вторая группа молча перезаписывала первую
// вместо суммирования (нашли на живом тесте перемещения — Qty Close терял
// весь остаток, кроме только что прибывшей партии).
$openStmt = $conn->prepare("
    SELECT t.kd_im, COALESCE(t.kd_st,'') AS kd_st, SUM(t.kol_tk) AS qty, AVG(t.sm_tk) AS price
    FROM tmp_skl t WHERE t.nm_sk = ? AND t.kol_tk > 0 $extraWhere
    GROUP BY t.kd_im, COALESCE(t.kd_st,'')
");
$openStmt->execute(array_merge([$nm_sk], $extraParams));
$opening = [];
foreach ($openStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '');
    $opening[$key] = ['qty' => round((float)$r['qty'], 4), 'price' => (float)$r['price']];
}
// closeCursor — SQLite не разрешает DROP TABLE, пока по временной таблице
// висит незакрытый PDOStatement (следующий create_historical_stock() ниже
// делает DROP TABLE tmp_skl и упадёт с "database table is locked" без этого).
$openStmt->closeCursor();

// Остаток на конец периода.
create_historical_stock($conn, $date_to, $nm_sk);
$closeStmt = $conn->prepare("
    SELECT t.kd_im, COALESCE(t.kd_st,'') AS kd_st, SUM(t.kol_tk) AS qty, AVG(t.sm_tk) AS price
    FROM tmp_skl t WHERE t.nm_sk = ? AND t.kol_tk > 0 $extraWhere
    GROUP BY t.kd_im, COALESCE(t.kd_st,'')
");
$closeStmt->execute(array_merge([$nm_sk], $extraParams));
$closing = [];
foreach ($closeStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '');
    $closing[$key] = ['qty' => round((float)$r['qty'], 4), 'price' => (float)$r['price']];
}

// Обороты за период (приход/расход), та же группировка kd_im+kd_st.
$opWhere = "o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') AND o.nm_sk = ?";
$opParams = [$date_from, $date_to, $nm_sk];
if ($kd_ps) { $opWhere .= " AND o.kd_ps = ?"; $opParams[] = $kd_ps; }
if ($kd_im) { $opWhere .= " AND o.kd_im = ?"; $opParams[] = $kd_im; }
if ($kd_tg) { $opWhere .= " AND o.kd_tg = ?"; $opParams[] = $kd_tg; }
$turnStmt = $conn->prepare("
    SELECT o.kd_im, COALESCE(o.kd_st,'') AS kd_st,
           SUM(CASE WHEN o.pr_op='+' THEN o.kol_op ELSE 0 END) AS in_qty,
           SUM(CASE WHEN o.pr_op='-' THEN o.kol_op ELSE 0 END) AS out_qty,
           SUM(CASE WHEN o.pr_op='+' THEN o.kol_op * o.sm_op ELSE 0 END) AS in_sum,
           SUM(CASE WHEN o.pr_op='+' THEN o.kol_op ELSE 0 END) AS in_qty_for_price
    FROM ms_opr o
    WHERE $opWhere
    GROUP BY o.kd_im, COALESCE(o.kd_st,'')
");
$turnStmt->execute($opParams);
$turnover = [];
foreach ($turnStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $key = (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '');
    $inQtyForPrice = (float)$r['in_qty_for_price'];
    $turnover[$key] = [
        'in_qty' => round((float)$r['in_qty'], 4), 'out_qty' => round((float)$r['out_qty'], 4),
        'in_price' => $inQtyForPrice > 0 ? (float)$r['in_sum'] / $inQtyForPrice : 0.0,
    ];
}

$allKeys = array_unique(array_merge(array_keys($opening), array_keys($closing), array_keys($turnover)));
sort($allKeys);

$itemIds = [];
foreach ($allKeys as $key) { $itemIds[] = (int)explode($SEP, $key)[0]; }
$itemIds = array_unique($itemIds);
$names = [];
if ($itemIds) {
    $in = implode(',', $itemIds);
    foreach ($conn->query("SELECT kd_im, im_tb FROM sprim WHERE kd_im IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $names[(int)$r['kd_im']] = $r['im_tb'];
    }
}

$rows = [];
foreach ($allKeys as $key) {
    [$itemId, $kdSt] = explode($SEP, $key);
    $o = $opening[$key] ?? ['qty' => 0.0, 'price' => 0.0];
    $c = $closing[$key] ?? ['qty' => 0.0, 'price' => 0.0];
    $t = $turnover[$key] ?? ['in_qty' => 0.0, 'out_qty' => 0.0, 'in_price' => 0.0];
    if ($o['qty'] == 0 && $c['qty'] == 0 && $t['in_qty'] == 0 && $t['out_qty'] == 0) continue;
    // Цена: остаток на конец -> остаток на начало -> цена прихода за период
    // (если товар полностью выбыл за период — открытие и закрытие оба 0,
    // последний известный ориентир — по какой цене он приходовался).
    $price = $c['price'] ?: ($o['price'] ?: ($t['in_price'] ?? 0.0));
    $rows[] = [
        'key' => $key,
        'nm_im' => $names[(int)$itemId] ?? "Item #$itemId", 'kd_st' => $kdSt,
        'q_open' => $o['qty'], 'q_in' => $t['in_qty'], 'q_out' => $t['out_qty'], 'q_close' => $c['qty'],
        'price' => $price,
        'sum_open' => round($o['qty'] * $o['price'], 2), 'sum_close' => round($c['qty'] * $c['price'], 2),
    ];
}
usort($rows, fn($a, $b) => strcasecmp($a['nm_im'], $b['nm_im']));

// Подпись документа — как в Stock Document Turnover (turnoverDocLabel), для
// расшифровки каждой строки движения в mode=full.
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

// Документы, давшие движение по каждой позиции (для mode=full) — один запрос
// на все товары периода, сгруппирован в PHP по kd_im+kd_st.
$linesByItem = [];
if ($mode === 'full' && $rows) {
    $docOpWhere = "o.st_dk = '0' AND o.nm_sk = ? AND d.st_dk = '0' AND d.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')";
    $docOpParams = [$nm_sk, $date_from, $date_to];
    if ($kd_ps) { $docOpWhere .= " AND o.kd_ps = ?"; $docOpParams[] = $kd_ps; }
    if ($kd_im) { $docOpWhere .= " AND o.kd_im = ?"; $docOpParams[] = $kd_im; }
    if ($kd_tg) { $docOpWhere .= " AND o.kd_tg = ?"; $docOpParams[] = $kd_tg; }
    $docStmt = $conn->prepare("
        SELECT o.kd_im, o.kd_st, o.pr_op, o.kol_op, o.sm_op,
               d.kd_dk, d.dt_dk, d.kd_op, d.kd_ps, d.ou_sk, d.nm_sk AS src_sk,
               COALESCE(ps.im_ps, '') AS ps_name,
               COALESCE(sk_dest.im_sk, '') AS ou_sk_name,
               COALESCE(sk_src.im_sk, '') AS src_sk_name
        FROM ms_opr o
        JOIN ms_dok d ON d.nm_zp = o.nm_zpd
        LEFT JOIN sprps ps      ON ps.kd_ps      = d.kd_ps
        LEFT JOIN sprsk sk_dest ON sk_dest.nm_sk  = d.ou_sk
        LEFT JOIN sprsk sk_src  ON sk_src.nm_sk   = d.nm_sk
        WHERE $docOpWhere
        ORDER BY o.kd_im, o.kd_st, d.dt_dk, d.kd_op, d.nm_zp
    ");
    $docStmt->execute($docOpParams);
    foreach ($docStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $key = (int)$r['kd_im'] . $SEP . ($r['kd_st'] ?? '');
        $linesByItem[$key][] = $r;
    }
}

$filterParts = [tr($L, 'Warehouse') . ": $whName"];
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Supplier') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
if ($kd_im) { $filterParts[] = tr($L, 'Item') . ': ' . ($names[$kd_im] ?? "#$kd_im"); }
if ($kd_tg) {
    $s = $conn->prepare("SELECT im_tg FROM sprtg WHERE kd_tg = ?"); $s->execute([$kd_tg]);
    $filterParts[] = tr($L, 'Group') . ': ' . ($s->fetchColumn() ?: "#$kd_tg");
}
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/stock_turnover.html');
$template = strtr($template, [
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Stock Turnover'), 'UTF-8'),
    '{$tr_num}'         => tr($L, '#'),
    '{$tr_item}'        => tr($L, 'Item'),
    '{$tr_part}'        => tr($L, 'Part #'),
    '{$tr_qty_open}'    => tr($L, 'Qty<br>Open'),
    '{$tr_qty_in}'      => tr($L, 'Qty<br>In'),
    '{$tr_qty_out}'     => tr($L, 'Qty<br>Out'),
    '{$tr_qty_close}'   => tr($L, 'Qty<br>Close'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_sum_open}'    => tr($L, 'Sum<br>Open'),
    '{$tr_sum_close}'   => tr($L, 'Sum<br>Close'),
    '{$tr_page_total}'  => tr($L, 'Page Total'),
    '{$tr_grand_total}' => tr($L, 'Grand Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if (($_REQUEST['debug'] ?? '') === '1') $gen->enableDebugRemainingSpace(true);

$pageOpen = 0.0; $pageIn = 0.0; $pageOut = 0.0; $pageClose = 0.0; $pageSumOpen = 0.0; $pageSumClose = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageOpen, &$pageIn, &$pageOut, &$pageClose, &$pageSumOpen, &$pageSumClose) {
    if ($pageOpen > 0 || $pageIn > 0 || $pageOut > 0 || $pageClose > 0) {
        echo $gen->renderBlock('page_footer', [
            'q_open' => $pageOpen, 'q_in' => $pageIn, 'q_out' => $pageOut, 'q_close' => $pageClose,
            'sum_open' => $pageSumOpen, 'sum_close' => $pageSumClose,
        ]);
    }
    $pageOpen = 0.0; $pageIn = 0.0; $pageOut = 0.0; $pageClose = 0.0; $pageSumOpen = 0.0; $pageSumClose = 0.0;
}, 'page_footer');
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Stock Turnover</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandOpen = 0.0; $grandIn = 0.0; $grandOut = 0.0; $grandClose = 0.0; $grandSumOpen = 0.0; $grandSumClose = 0.0;
$lineN = 0;
foreach ($rows as $row) {
    $gen->rowNumber++;
    $rowbg = $lineN % 2 === 1 ? 'background-color:#f7f7f7;' : '';
    $gen->print('data', ['n' => ++$lineN, 'rowbg' => $rowbg] + $row);
    $grandOpen += $row['q_open']; $grandIn += $row['q_in']; $grandOut += $row['q_out']; $grandClose += $row['q_close'];
    $grandSumOpen += $row['sum_open']; $grandSumClose += $row['sum_close'];
    $pageOpen += $row['q_open']; $pageIn += $row['q_in']; $pageOut += $row['q_out']; $pageClose += $row['q_close'];
    $pageSumOpen += $row['sum_open']; $pageSumClose += $row['sum_close'];

    if ($mode === 'full' && !empty($linesByItem[$row['key']])) {
        foreach ($linesByItem[$row['key']] as $doc) {
            $qty = (float)$doc['kol_op'];
            $price = (float)$doc['sm_op'];
            $isOut = $doc['pr_op'] === '-';
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $doc['dt_dk'] . '  ' . $doc['kd_dk'] . '  ' . turnoverDocLabel($doc, $nm_sk, $L),
                'q_in' => $isOut ? '' : $qty, 'q_out' => $isOut ? $qty : '',
                'price' => $price,
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}
if ($gen->hasBlock('page_footer') && ($pageOpen > 0 || $pageIn > 0 || $pageOut > 0 || $pageClose > 0)) {
    echo $gen->renderBlock('page_footer', [
        'q_open' => $pageOpen, 'q_in' => $pageIn, 'q_out' => $pageOut, 'q_close' => $pageClose,
        'sum_open' => $pageSumOpen, 'sum_close' => $pageSumClose,
    ]);
}

echo $gen->renderBlock('endReport', [
    'q_open' => $grandOpen, 'q_in' => $grandIn, 'q_out' => $grandOut, 'q_close' => $grandClose,
    'sum_open' => $grandSumOpen, 'sum_close' => $grandSumClose,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
