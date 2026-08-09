<?php
/**
 * Sale Receipt — печатная форма продажи (kd_op=5). Строки берутся из
 * ms_opr (реально списанный со склада товар), в отличие от Service
 * Operation (ms_sum, доп. услуги без товара).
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
    SELECT o.kol_op, o.sm_op, o.kol_op * o.sm_op AS total_price,
           COALESCE(i.im_tb, i.im_tb2, '') AS item_name
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Налог — факт из ms_sum (pr_sum=1, calculate_document_taxes() пишет его
// автоматически при проведении документа, см. process_expenditure_doc в
// database/documents.php), не пересчёт — документ уже проведён.
$taxStmt = $conn->prepare("
    SELECT text AS tax_name, sm_op AS tax_amount
    FROM ms_sum WHERE pr_sum=1 AND nm_zpd=? ORDER BY nm_zp
");
$taxStmt->execute([$nm_zpd]);
$taxSteps = $taxStmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/sale_receipt.html');
$template = strtr($template, [
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Sale Receipt'), 'UTF-8'),
    '{$tr_docnum}'      => tr($L, 'Document #'),
    '{$tr_date}'        => tr($L, 'Date'),
    '{$tr_customer}'    => tr($L, 'Customer'),
    '{$tr_warehouse}'   => tr($L, 'Warehouse'),
    '{$tr_ordernum}'    => tr($L, 'Order #'),
    '{$tr_comment}'     => tr($L, 'Comment'),
    '{$tr_item}'        => tr($L, 'Item'),
    '{$tr_qty}'         => tr($L, 'Qty'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_total}'       => tr($L, 'Total'),
    '{$tr_subtotal}'    => tr($L, 'Subtotal'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Sale Receipt ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'customer' => $doc['customer'], 'warehouse' => $doc['warehouse'],
    'order_num' => $doc['nm_zak'] ?? '', 'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

$subtotal = 0;
foreach ($lines as $line) {
    $gen->rowNumber++;
    $subtotal += (float)$line['total_price'];
    $gen->print('data', [
        'description' => $line['item_name'],
        'qty'         => (float)$line['kol_op'],
        'price'       => (float)$line['sm_op'],
        'total'       => (float)$line['total_price'],
    ]);
}

echo $gen->renderBlock('endreport', []);

foreach ($taxSteps as $t) {
    $gen->print('tax', [
        'tax_name'   => $t['tax_name'] ?: tr($L, 'Tax'),
        'tax_amount' => (float)$t['tax_amount'],
    ]);
}

$taxTotal = array_sum(array_column($taxSteps, 'tax_amount'));
echo $gen->renderBlock('grandtotal', ['grand_total' => $subtotal + $taxTotal]);

report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
