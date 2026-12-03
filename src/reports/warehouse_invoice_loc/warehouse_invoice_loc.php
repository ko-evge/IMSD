<?php
declare(strict_types=1);

require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zpd     = (int)($_REQUEST['nm_zpd']     ?? 0);
$showSerial = (int)($_REQUEST['show_serial'] ?? 0);
$bgcolor    = (int)($_REQUEST['bgcolor']     ?? 0);

if (!$nm_zpd) { report_fail(400, 'Parameter nm_zpd required'); }

$htmlFile = __DIR__ . '/warehouse_invoice_loc.html';
if (!file_exists($htmlFile)) {
    die('<h2>Template not found</h2>'
      . '<p>File <b>reports/warehouse_invoice_loc/warehouse_invoice_loc.html</b> is missing.</p>'
      . '<p>Open <b>warehouse_invoice.xlsx</b> in LibreOffice → File → Save As → Web Page HTML.</p>');
}

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT d.nm_zp, d.kd_dk, d.dt_dk, d.nm_sk, d.nm_zak, d.text,
           p.im_ps AS supplier_name,
           s.im_sk AS warehouse_name
    FROM ms_dok d
    LEFT JOIN sprps p ON p.kd_ps = d.kd_ps
    LEFT JOIN sprsk s ON s.nm_sk  = d.nm_sk
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) { report_fail(404, 'Document not found'); }

$stmt = $conn->prepare("
    SELECT o.nm_zp, o.kd_st, o.ed_iz, o.kol_op, o.sm_op, o.bs_iz,
           o.kol_op * o.sm_op AS total_price,
           o.kol_op * o.bs_iz AS total_cost,
           i.im_tb  AS item_name,
           i.im_tb2 AS item_name2
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ?
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$snStmt = $showSerial
    ? $conn->prepare("SELECT nm_ser, nm_srp FROM sprser WHERE nm_zpo = ? AND st_dk = '0'")
    : null;

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Warehouse Invoice</title>'
   . '<style>'
   . 'body{margin:0;padding:0;background:#e0e0e0}'
   . '.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}'
   . '@media print{body{background:#fff}.page{margin:0;padding:15mm 15mm;width:auto;box-shadow:none}}'
   . '@media print{'
   . ($bgcolor ? '*{-webkit-print-color-adjust:exact;print-color-adjust:exact}' : '')
   . 'td,th{-webkit-box-decoration-break:clone;box-decoration-break:clone}'
   . 'table{border-collapse:collapse}'
   . 'td[style*="border"]{border-width:1pt!important}'
   . '}'
   . '</style></head><body><div class="page">';

$gen = new ReportEngine();
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Warehouse Invoice'), 'UTF-8'),
    '{$tr_docnum}'      => tr($L, 'Document #'),
    '{$tr_date}'        => tr($L, 'Date'),
    '{$tr_supplier}'    => tr($L, 'Supplier'),
    '{$tr_warehouse}'   => tr($L, 'Warehouse'),
    '{$tr_order}'       => tr($L, 'Order #'),
    '{$tr_comment}'     => tr($L, 'Comment'),
    '{$tr_num}'         => tr($L, '#'),
    '{$tr_part}'        => tr($L, 'Part №'),
    '{$tr_description}' => tr($L, 'Description'),
    '{$tr_qty}'         => tr($L, 'Qty'),
    '{$tr_unit}'        => tr($L, 'Unit'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_total_col}'   => tr($L, 'Total'),
    '{$tr_total}'       => tr($L, 'Total'),
    '{$tr_received}'    => tr($L, 'Received by') . ':',
    '{$tr_authorized}'  => tr($L, 'Authorized by') . ':',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if (in_array('colheads', $gen->getBlockNames())) $gen->onStartPage('colheads');

if ($snStmt) {
    $gen->onSub('data', 'subcolheads', 'subdata', function($row) use ($snStmt, $L) {
        $snStmt->execute([$row['nm_zp']]);
        return array_map(fn($r) => [
            'serial_no' => $r['nm_ser'],
            'part_no_s' => $r['nm_srp'] ? tr($L, 'P/N') . ': ' . $r['nm_srp'] : '',
        ], $snStmt->fetchAll(PDO::FETCH_ASSOC));
    });
}

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();


$branding = get_report_branding($conn);
echo $gen->renderBlock('header', array_merge($branding, [
    'doc_number' => $doc['kd_dk'] ?: $doc['nm_zp'],
    'doc_date'   => $doc['dt_dk'],
    'supplier'   => $doc['supplier_name'] ?: '—',
    'warehouse'  => $doc['warehouse_name'] ?: '—',
    'order_num'  => $doc['nm_zak'] ?: '—',
    'comment'    => $doc['text'] ?: '',
]));

// onStartPage() выше регистрирует colheads только для повторной печати НА СЛЕДУЮЩИХ
// страницах — на первой странице блок нужно напечатать явно (иначе таблица уходит
// без заголовков колонок).
echo $gen->renderBlock('colheads', []);

$totalQty = $totalSum = 0;

foreach ($lines as $line) {
    $qty   = (float)($line['kol_op']      ?? 0);
    $price = (float)($line['sm_op']       ?? 0);
    $cost  = (float)($line['bs_iz']       ?? 0);
    $total = round((float)($line['total_price'] ?? 0), 2);   // строка выводится округлённой — итог копим от того же значения (A4-09)
    $totalQty += $qty;
    $totalSum += $total;

    $gen->print('data', [
        'nm_zp'       => $line['nm_zp'],
        'part_no'     => $line['kd_st'] ?: '—',
        'description' => $line['item_name'] ?: $line['item_name2'] ?: '—',
        'qty'         => $qty,
        'unit'        => $line['ed_iz'] ?: '',
        'price'       => $price,
        'cost'        => $cost,
        'total'       => $total,
    ]);
}

echo $gen->renderBlock('endreport', [
    'total_qty' => $totalQty,
    'total_sum' => $totalSum,
]);

report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
