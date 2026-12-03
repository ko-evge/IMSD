<?php
/**
 * Shipment Company Invoice — счёт на отгрузку (kd_op=2/5).
 * С ценами и итогами.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zpd = (int)($_REQUEST['nm_zpd'] ?? 0);
if (!$nm_zpd) report_fail(400, 'nm_zpd required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT d.kd_dk, d.dt_dk, d.nm_zak, d.text,
           COALESCE(ps.im_ps, '') AS customer,
           COALESCE(sk.im_sk, '') AS warehouse
    FROM ms_dok d
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    LEFT JOIN sprsk sk ON sk.nm_sk = d.nm_sk
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

$stmt = $conn->prepare("
    SELECT o.kd_st, o.kol_op, o.sm_op,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND NOT (o.kd_op = '2' AND o.pr_op = '+') -- зеркальная строка перемещения
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Изделия (ms_obp), привязанные к документу через Options→Products —
// печатаем отдельным блоком, только если они реально есть у этого документа.
$stmt = $conn->prepare("
    SELECT p.kl_iz,
           COALESCE(i.im_tb, '') AS description,
           COALESCE((SELECT s.ed_iz FROM ms_skl s WHERE s.kd_im = p.kd_im AND s.ed_iz IS NOT NULL AND s.ed_iz != '' LIMIT 1), '') AS ed_iz
    FROM ms_obp p
    LEFT JOIN sprim i ON i.kd_im = p.kd_im
    WHERE p.nm_zpd = ? AND (p.pr_dl IS NULL OR p.pr_dl != '1')
    ORDER BY p.nm_zp
");
$stmt->execute([$nm_zpd]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/shipment_company.html');
$template = strtr($template, [
    '{$tr_tel}'         => tr($L, 'Tel'),
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Shipment Invoice'), 'UTF-8'),
    '{$tr_invoicenum}'  => tr($L, 'Invoice #'),
    '{$tr_date}'        => tr($L, 'Date'),
    '{$tr_customer}'    => tr($L, 'Customer'),
    '{$tr_ordernum}'    => tr($L, 'Order #'),
    '{$tr_warehouse}'   => tr($L, 'Warehouse'),
    '{$tr_comment}'     => tr($L, 'Comment'),
    '{$tr_partno}'      => tr($L, 'Part #'),
    '{$tr_description}' => tr($L, 'Description'),
    '{$tr_qty}'         => tr($L, 'Qty'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_total}'       => tr($L, 'Total'),
    '{$tr_products}'    => tr($L, 'Products'),
    '{$tr_product}'     => tr($L, 'Product'),
    '{$tr_unit}'        => tr($L, 'Unit'),
    '{$tr_shippedby}'   => tr($L, 'Shipped by'),
    '{$tr_receivedby}'  => tr($L, 'Received by'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Shipment Invoice ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'company_address' => $branding['company_address'] ?? '', 'company_phone' => $branding['company_phone'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'customer' => $doc['customer'], 'warehouse' => $doc['warehouse'],
    'order_num' => $doc['nm_zak'] ?? '', 'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $qty = (float)$line['kol_op']; $price = (float)$line['sm_op'];
    $gen->print('data', [
        'part_no' => $line['kd_st'] ?: '', 'description' => $line['description'],
        'qty' => $qty, 'price' => $price, 'total' => $qty * $price,
    ]);
}

if ($products) {
    echo $gen->renderBlock('products_header', []);
    foreach ($products as $p) {
        $gen->print('products_data', [
            'product_name' => $p['description'] ?: '',
            'product_qty'  => (float)$p['kl_iz'],
            'product_unit' => $p['ed_iz'] ?: '',
        ]);
    }
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
