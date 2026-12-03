<?php
/**
 * Stock Card — складская карточка (движение одного товара за период).
 *
 * Остаток на начало (кол-во + складская себестоимость) → каждая операция
 * (приход/расход, с ценой операции) → нарастающий баланс → остаток на конец
 * (кол-во + себестоимость).
 * Параметры: date_from, date_to, kd_im (товар), nm_sk (склад, 0=все).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_stock_helper.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? '2026-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$kd_im     = (int)($_REQUEST['kd_im'] ?? 0);
$nm_sk     = (int)($_REQUEST['nm_sk'] ?? 0);

if (!$kd_im) report_fail(400, 'kd_im required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
require_once __DIR__ . '/../report_query_helper.php';
$qf = get_query_filter($conn, 'o');

// Название товара
$imStmt = $conn->prepare("SELECT im_tb FROM sprim WHERE kd_im = ?");
$imStmt->execute([$kd_im]);
$item_name = $imStmt->fetchColumn() ?: "Item #$kd_im";
$imStmt->closeCursor();   // недочитанная выборка блокирует DROP/DELETE временной таблицы в SQLite (A4-07)

$whName = '';
if ($nm_sk) {
    $s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
    $whName = (string)($s->fetchColumn() ?: "#$nm_sk");
    $s->closeCursor();
}

// Остаток на начало (кол-во + средняя складская себестоимость AVG(sm_tk),
// как в Stock Summary/Stock Turnover).
$day_before = date('Y-m-d', strtotime($date_from . ' -1 day'));
create_historical_stock($conn, $day_before, $nm_sk);
$openStmt = $conn->prepare("SELECT COALESCE(SUM(kol_tk), 0) AS qty, AVG(sm_tk) AS price FROM tmp_skl WHERE kd_im = ? AND kol_tk > 0" . ($nm_sk ? " AND nm_sk = $nm_sk" : ""));
$openStmt->execute([$kd_im]);
$openRow = $openStmt->fetch(PDO::FETCH_ASSOC);
$balance = round((float)$openRow['qty'], 4);
$opening_qty = $balance;
$opening_price = (float)($openRow['price'] ?? 0);
$openStmt->closeCursor();

// Остаток на конец (для сверки себестоимости в итоговой строке).
create_historical_stock($conn, $date_to, $nm_sk);
$closeStmt = $conn->prepare("SELECT AVG(sm_tk) AS price FROM tmp_skl WHERE kd_im = ? AND kol_tk > 0" . ($nm_sk ? " AND nm_sk = $nm_sk" : ""));
$closeStmt->execute([$kd_im]);
$closing_price = (float)($closeStmt->fetchColumn() ?: 0);

// Операции за период (sm_op — цена операции, себестоимость прихода/расхода).
$where = "o.st_dk = '0' AND o.kd_im = ? AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      {$qf['sql']}";
$params = array_merge([$kd_im, $date_from, $date_to], $qf['params']);
if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }

$stmt = $conn->prepare("
    SELECT o.dt_dk, o.kd_dk, o.pr_op, o.kol_op, o.sm_op,
           COALESCE(ch.im_ch, '') AS op_name
    FROM ms_opr o
    LEFT JOIN sprchk ch ON ch.pr_ch = o.pr_ch
    WHERE $where
    ORDER BY o.dt_dk, o.nm_zp
");
$stmt->execute($params);
$ops = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Рендер
$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/stock_card.html');
$template = strtr($template, [
    '{$tr_title}'     => mb_strtoupper(tr($L, 'Stock Card'), 'UTF-8'),
    '{$tr_date}'      => tr($L, 'Date'),
    '{$tr_docnum}'    => tr($L, 'Doc<br>#'),
    '{$tr_operation}' => tr($L, 'Operation'),
    '{$tr_in}'        => tr($L, 'In'),
    '{$tr_out}'       => tr($L, 'Out'),
    '{$tr_price}'     => tr($L, 'Price'),
    '{$tr_balance}'   => tr($L, 'Balance'),
    '{$tr_opening}'   => tr($L, 'Opening Balance'),
    '{$tr_closing}'   => tr($L, 'Closing Balance'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Stock Card — ' . htmlspecialchars($item_name) . '</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to,
    'item_name' => $item_name,
    'filters_summary' => $whName !== '' ? tr($L, 'Warehouse') . ": $whName" : tr($L, 'All Warehouses'),
]);
echo $gen->renderBlock('colheads', []);
echo $gen->renderBlock('opening', ['price' => $opening_price, 'balance' => $opening_qty]);

$lineN = 0;
foreach ($ops as $op) {
    $gen->rowNumber++;
    $kol = round((float)$op['kol_op'], 4);
    $qty_in = $op['pr_op'] === '+' ? $kol : 0;
    $qty_out = $op['pr_op'] === '-' ? $kol : 0;
    $balance += $qty_in - $qty_out;

    $gen->print('data', [
        'dt_dk'   => $op['dt_dk'],
        'kd_dk'   => $op['kd_dk'],
        'op_name' => $op['op_name'],
        'qty_in'  => $qty_in,
        'qty_out' => $qty_out,
        'price'   => (float)$op['sm_op'],
        'balance' => round($balance, 4),
        'rowbg'   => $lineN++ % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
}

echo $gen->renderBlock('endReport', ['price' => $closing_price, 'balance' => round($balance, 4)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
