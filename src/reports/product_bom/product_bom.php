<?php
/**
 * Product / BOM — печать одного изделия с составом (spriz + ms_izd), PForm2.
 * Вызывается из Tools → Products → Options → Print.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zp = (int)($_REQUEST['nm_zp'] ?? 0);
if (!$nm_zp) report_fail(400, 'nm_zp required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT z.km_iz, z.st_izs, z.sb_izs, COALESCE(i.im_tb, '') AS im_iz
    FROM spriz z
    LEFT JOIN sprim i ON i.kd_im = z.kd_im
    WHERE z.nm_zp = ?
");
$stmt->execute([$nm_zp]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$product) report_fail(404, 'Product not found');

$stmt = $conn->prepare("
    SELECT c.kl_iz, c.st_izs, COALESCE(i.im_tb, '') AS nm_im, COALESCE(i.kd_st, '') AS kd_st
    FROM ms_izd c
    LEFT JOIN sprim i ON i.kd_im = c.kd_im
    WHERE c.nm_zpi = ? AND (c.pr_dl IS NULL OR c.pr_dl != '1')
    ORDER BY i.im_tb
");
$stmt->execute([$nm_zp]);
$components = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/product_bom.html');
$template = strtr($template, [
    '{$tr_title}'     => mb_strtoupper(tr($L, 'Product / BOM'), 'UTF-8'),
    '{$tr_product}'   => tr($L, 'Product'),
    '{$tr_code}'      => tr($L, 'Code'),
    '{$tr_sellprice}' => tr($L, 'Sell Price'),
    '{$tr_cost}'      => tr($L, 'Cost'),
    '{$tr_component}' => tr($L, 'Component'),
    '{$tr_partno}'    => tr($L, 'Part #'),
    '{$tr_qty}'       => tr($L, 'Qty'),
    '{$tr_unitprice}' => tr($L, 'Unit Price'),
    '{$tr_components}' => tr($L, 'Components'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Product ' . htmlspecialchars($product['im_iz']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'im_iz' => $product['im_iz'], 'km_iz' => $product['km_iz'] ?: '',
    'st_izs' => (float)$product['st_izs'], 'sb_izs' => (float)$product['sb_izs'],
]);
echo $gen->renderBlock('colheads', []);

foreach ($components as $c) {
    $gen->rowNumber++;
    $gen->print('data', [
        'comp_seq' => $gen->rowNumber, 'comp_name' => $c['nm_im'], 'comp_code' => $c['kd_st'],
        'comp_qty' => (float)$c['kl_iz'], 'comp_price' => (float)$c['st_izs'],
        'comp_cost' => round((float)$c['kl_iz'] * (float)$c['st_izs'], 2),
        'rowbg' => $gen->rowNumber % 2 === 0 ? '#f5f6fa' : '#ffffff',
    ]);
}

echo $gen->renderBlock('endReport', ['count' => count($components)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
