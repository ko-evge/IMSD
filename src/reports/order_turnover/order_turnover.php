<?php
/**
 * Order Turnover — оборотка по заказу клиента (аналог Stock Turnover, только
 * ключ — заказ (ms_zak/nm_zak), а не склад).
 *
 * Читаем заказ (ms_zak) → для каждой позиции (ms_opz: заказано kl_zk) —
 * подтягиваем ВСЕ отгрузочные документы, которые когда-либо закрывали эту
 * строку заказа (ms_opr.nm_zpg → ms_opz.nm_zp, см. fulfill_order_line() в
 * database/orders.php), даже если отгружали несколькими документами.
 * В терминах In/Out:
 *   In  = Qty Ordered (kl_zk — сколько запросили)
 *   Out = Qty Shipped за период (сумма ms_opr.kol_op по документам с этим
 *         nm_zpg, dt_dk BETWEEN date_from/date_to)
 *   Remaining = Ordered - Shipped (сколько ещё должны отгрузить)
 *
 * Qty Shipped считается ПО ПЕРИОДУ (не берётся live-поле ms_opz.kl_sk
 * напрямую) — так период параметр реально на что-то влияет, как в
 * остальных Turnover-отчётах.
 *
 * Параметры: nm_zak (заказ, ОБЯЗАТЕЛЕН), date_from, date_to, mode=short|full.
 * mode=full — под каждой позицией раскрываются сами отгрузочные документы
 * (дата, номер, кол-во), закрывшие эту строку заказа.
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

$nm_zak    = trim($_REQUEST['nm_zak'] ?? '');
$date_from = $_REQUEST['date_from'] ?? '2000-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

if ($nm_zak === '') report_fail(400, 'nm_zak (order) required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

// Шапка заказа: клиент, период заказа, статус.
$zakStmt = $conn->prepare("
    SELECT z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak, COALESCE(ps.im_ps, '') AS customer
    FROM ms_zak z LEFT JOIN sprps ps ON ps.kd_ps = z.kd_ps
    WHERE z.nm_zak = ? AND (z.pr_dl IS NULL OR z.pr_dl != '1')
");
$zakStmt->execute([$nm_zak]);
$zak = $zakStmt->fetch(PDO::FETCH_ASSOC);
if (!$zak) report_fail(404, "Order \"$nm_zak\" not found");

// Позиции заказа: сколько запрошено (kl_zk), для каждой — item/Part#.
$lineStmt = $conn->prepare("
    SELECT o.nm_zp, o.kd_im, o.kd_st, o.kl_zk,
           COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "o.kd_im") . ") AS item_name
    FROM ms_opz o LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zak = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$lineStmt->execute([$nm_zak]);
$lines = $lineStmt->fetchAll(PDO::FETCH_ASSOC);

// Отгрузочные документы, закрывавшие эти строки заказа (nm_zpg → ms_opz.nm_zp),
// за период. Один запрос на все строки, группируется в PHP по nm_zpg.
$shipmentsByLine = [];
if ($lines) {
    $lineIds = array_column($lines, 'nm_zp');
    $in = implode(',', array_fill(0, count($lineIds), '?'));
    $shipStmt = $conn->prepare("
        SELECT o.nm_zpg, o.dt_dk, d.kd_dk, d.kd_op, o.kol_op
        FROM ms_opr o
        JOIN ms_dok d ON d.nm_zp = o.nm_zpd
        WHERE o.nm_zpg IN ($in) AND o.st_dk = '0' AND d.st_dk = '0'
          AND o.dt_dk BETWEEN ? AND ?
          AND (o.pr_dl IS NULL OR o.pr_dl != '1')
        ORDER BY o.nm_zpg, o.dt_dk, d.kd_dk
    ");
    $shipStmt->execute(array_merge($lineIds, [$date_from, $date_to]));
    foreach ($shipStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $shipmentsByLine[(int)$r['nm_zpg']][] = $r;
    }
}

$opLabel = ['1' => tr($L, 'Receiving'), '2' => tr($L, 'Shipment'), '5' => tr($L, 'Sale')];

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/order_turnover.html');
$template = strtr($template, [
    '{$tr_title}'     => mb_strtoupper(tr($L, 'Order Turnover'), 'UTF-8'),
    '{$tr_num}'       => tr($L, '#'),
    '{$tr_item}'      => tr($L, 'Item'),
    '{$tr_partno}'    => tr($L, 'Part #'),
    '{$tr_ordered}'   => tr($L, 'Qty<br>Ordered (In)'),
    '{$tr_shipped}'   => tr($L, 'Qty<br>Shipped (Out)'),
    '{$tr_remaining}' => tr($L, 'Qty<br>Remaining'),
    '{$tr_grandtotal}'=> tr($L, 'Grand Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Order Turnover</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

$filtersSummary = tr($L, 'Order') . ': ' . $zak['nm_zak'] . ($zak['customer'] !== '' ? '  ·  ' . tr($L, 'Customer') . ': ' . $zak['customer'] : '')
    . '  ·  ' . tr($L, 'Status') . ': ' . ($zak['st_zak'] === '1' ? tr($L, 'Open (status)') : tr($L, 'Closed'));

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandOrdered = 0.0; $grandShipped = 0.0;
$lineN = 0;
foreach ($lines as $line) {
    $ordered = round((float)$line['kl_zk'], 4);
    $shipped = 0.0;
    $docs = $shipmentsByLine[(int)$line['nm_zp']] ?? [];
    foreach ($docs as $d) { $shipped += (float)$d['kol_op']; }
    $shipped = round($shipped, 4);
    $remaining = round($ordered - $shipped, 4);

    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN, 'item_name' => $line['item_name'], 'kd_st' => $line['kd_st'],
        'ordered' => $ordered, 'shipped' => $shipped, 'remaining' => $remaining,
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $grandOrdered += $ordered; $grandShipped += $shipped;

    if ($mode === 'full' && $docs) {
        foreach ($docs as $doc) {
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $doc['dt_dk'] . '  ' . $doc['kd_dk'] . '  ' . ($opLabel[$doc['kd_op']] ?? $doc['kd_op']),
                'qty' => round((float)$doc['kol_op'], 4),
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}

echo $gen->renderBlock('endReport', [
    'ordered' => round($grandOrdered, 4), 'shipped' => round($grandShipped, 4),
    'remaining' => round($grandOrdered - $grandShipped, 4),
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
