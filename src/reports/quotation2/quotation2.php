<?php
/**
 * Quotation — коммерческое предложение.
 * Данные из ms_zak (заказы) + ms_zkp (позиции заказа).
 * Вызывается из DokChDialog (kd_op=4).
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
    SELECT d.kd_dk, d.dt_dk, d.nm_zak, d.text,
           COALESCE(ps.im_ps, '') AS customer,
           COALESCE(ps.ad_ps, '') AS address,
           COALESCE(ps.kn_ps, '') AS attention
    FROM ms_dok d
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

// Lines from ms_opr (order items)
$stmt = $conn->prepare("
    SELECT o.kd_st, o.kol_op, o.sm_op, o.ed_iz,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);

$htmlFile = __DIR__ . '/quotation2.html';
$gen = new ReportEngine();
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    '{$tr_tel}'            => tr($L, 'Tel'),
    '{$tr_title}'          => mb_strtoupper(tr($L, 'Quotation (Multi-Currency)'), 'UTF-8'),
    '{$tr_quotenum}'       => tr($L, 'Quotation #'),
    '{$tr_date}'           => tr($L, 'Date'),
    '{$tr_company}'        => tr($L, 'Company'),
    '{$tr_address}'        => tr($L, 'Address'),
    '{$tr_attention}'      => tr($L, 'Attention'),
    '{$tr_comment}'        => tr($L, 'Comment'),
    '{$tr_itemsservices}'  => tr($L, 'Items / Services'),
    '{$tr_qty}'            => tr($L, 'Qty'),
    '{$tr_price}'          => tr($L, 'Price'),
    '{$tr_total}'          => tr($L, 'Total'),
    '{$tr_totalcaps}'      => mb_strtoupper(tr($L, 'Total'), 'UTF-8'),
    '{$tr_delivery}'       => tr($L, 'Delivery'),
    '{$tr_terms}'          => tr($L, 'Terms'),
    '{$tr_validfor30}'     => tr($L, 'Quotation valid for 30 days. Prices subject to change without notice.'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Quotation v2 ' . htmlspecialchars($doc['kd_dk'] ?? $doc['nm_zak'] ?? '') . '</title>'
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
    'logo'         => $branding['logo'] ?? '',
    'company_name' => $branding['company_name'] ?? '',
    'company_address' => $branding['company_address'] ?? '',
    'company_phone'    => $branding['company_phone'] ?? '',
    'doc_number'   => $doc['nm_zak'] ?: $doc['kd_dk'],
    'doc_date'     => $doc['dt_dk'],
    'customer'     => $doc['customer'],
    'address'      => $doc['address'],
    'attention'    => $doc['attention'],
    'comment'      => $doc['text'] ?? '',
]);

echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $qty   = (float)$line['kol_op'];
    $price = (float)$line['sm_op'];
    $gen->print('data', [
        'description' => $line['description'] ?: '',
        'qty'         => $qty,
        'price'       => $price,
        'total'       => $qty * $price,
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
