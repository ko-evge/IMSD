<?php
/**
 * Purchase Order — заказ поставщику (kd_op=4).
 * Shipping (sm3), Handling (sm4) берутся из ms_dok.
 * Tax считается как % от subtotal (из sprchk.kd_n1 или по умолчанию 0).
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

// Document header
$stmt = $conn->prepare("
    SELECT d.kd_dk, d.dt_dk, d.nm_zak, d.text, d.sm3, d.sm4,
           COALESCE(ps.im_ps, '') AS supplier,
           COALESCE(ps.ad_ps, '') AS supplier_addr,
           COALESCE(ps.kn_ps, '') AS attention,
           COALESCE(ps.in_ps, '') AS supplier_phone,
           COALESCE(sk.im_sk, '') AS warehouse,
           COALESCE(ch.kd_n1, 0) AS tax_rate
    FROM ms_dok d
    LEFT JOIN sprps  ps ON ps.kd_ps = d.kd_ps
    LEFT JOIN sprsk  sk ON sk.nm_sk = d.nm_sk
    LEFT JOIN sprchk ch ON ch.pr_ch = d.pr_ch
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

// Lines
$stmt = $conn->prepare("
    SELECT o.kd_st, o.kol_op, o.sm_op, o.ed_iz, o.textp,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Branding
$branding = get_report_branding($conn);

// Render
$htmlFile = __DIR__ . '/purchase_order.html';
$gen = new ReportEngine();
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    '{$tr_tel}'         => tr($L, 'Tel'),
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Purchase Order'), 'UTF-8'),
    '{$tr_ordernum}'    => tr($L, 'Order #'),
    '{$tr_date}'        => tr($L, 'Date'),
    '{$tr_issuedto}'    => tr($L, 'Issued to'),
    '{$tr_address}'     => tr($L, 'Address'),
    '{$tr_attention}'   => tr($L, 'Attention'),
    '{$tr_shipto}'      => tr($L, 'Ship To'),
    '{$tr_comment}'     => tr($L, 'Comment'),
    '{$tr_partno}'      => tr($L, 'Part #'),
    '{$tr_description}' => tr($L, 'Description'),
    '{$tr_qty}'         => tr($L, 'Qty'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_total}'       => tr($L, 'Total'),
    '{$tr_subtotal}'    => tr($L, 'Subtotal'),
    '{$tr_shipping}'    => tr($L, 'Shipping'),
    '{$tr_handling}'    => tr($L, 'Handling'),
    '{$tr_tax}'         => tr($L, 'Tax'),
    '{$tr_totalcaps}'   => mb_strtoupper(tr($L, 'Total'), 'UTF-8'),
    '{$tr_authorizedby}'=> tr($L, 'Authorized by'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Purchase Order ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>'
   . 'body{margin:0;padding:0;background:#e0e0e0}'
   . '.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}'
   . '@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}'
   . '</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();


echo $gen->renderBlock('header', [
    'logo'          => $branding['logo'] ?? '',
    'company_name'  => $branding['company_name'] ?? '',
    'company_address' => $branding['company_address'] ?? '',
    'company_phone'    => $branding['company_phone'] ?? '',
    'doc_number'    => $doc['kd_dk'],
    'doc_date'      => $doc['dt_dk'],
    'supplier'      => $doc['supplier'],
    'supplier_addr' => $doc['supplier_addr'],
    'attention'     => $doc['attention'],
    'ship_to'       => $doc['warehouse'],
    'order_num'     => $doc['nm_zak'] ?? '',
    'comment'       => $doc['text'] ?? '',
]);

echo $gen->renderBlock('colheads', []);

$subtotal = 0;
foreach ($lines as $line) {
    $gen->rowNumber++;
    $qty   = (float)$line['kol_op'];
    $price = (float)$line['sm_op'];
    $total = $qty * $price;
    $subtotal += $total;

    $gen->print('data', [
        'part_no'     => $line['kd_st'] ?: '',
        'description' => $line['description'] ?: '',
        'qty'         => $qty,
        'price'       => $price,
        'total'       => $total,
    ]);
}

$shipping    = (float)($doc['sm3'] ?? 0);
$handling    = (float)($doc['sm4'] ?? 0);
$tax_rate    = (float)($doc['tax_rate'] ?? 0);
$tax         = round(($subtotal + $shipping + $handling) * $tax_rate / 100, 2);
$grand_total = $subtotal + $shipping + $handling + $tax;

echo $gen->renderBlock('endReport', [
    'shipping'    => $shipping,
    'handling'    => $handling,
    'tax'         => $tax,
    'grand_total' => $grand_total,
]);

report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
