<?php
/**
 * Work Order — наряд-заказ (kd_op=4).
 * Основная страница: позиции заказа с ценами.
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
           COALESCE(ps.kn_ps, '') AS contact,
           COALESCE(z.dt_dks, d.dt_dk) AS date_start,
           COALESCE(z.dt_dke, '') AS date_end
    FROM ms_dok d
    LEFT JOIN sprps  ps ON ps.kd_ps = d.kd_ps
    LEFT JOIN ms_zak z  ON z.nm_zak = d.nm_zak
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

// Lines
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

$htmlFile = __DIR__ . '/work_order2.html';
$gen = new ReportEngine();
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    '{$tr_tel}'         => tr($L, 'Tel'),
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Work Order (Detailed)'), 'UTF-8'),
    '{$tr_order}'       => tr($L, 'Order #'),
    '{$tr_start}'       => tr($L, 'Start'),
    '{$tr_company}'     => tr($L, 'Company'),
    '{$tr_end}'         => tr($L, 'End'),
    '{$tr_address}'     => tr($L, 'Address'),
    '{$tr_contact}'     => tr($L, 'Contact'),
    '{$tr_comment}'     => tr($L, 'Comment'),
    '{$tr_num}'         => tr($L, '#'),
    '{$tr_code}'        => tr($L, 'Code'),
    '{$tr_description}' => tr($L, 'Description'),
    '{$tr_qty}'         => tr($L, 'Qty'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_total_col}'   => tr($L, 'Total'),
    '{$tr_total}'       => mb_strtoupper(tr($L, 'Total'), 'UTF-8'),
    '{$tr_authorized}'  => tr($L, 'Authorized by') . ':',
    '{$tr_date}'        => tr($L, 'Date'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Work Order v2 ' . htmlspecialchars($doc['nm_zak'] ?? $doc['kd_dk'] ?? '') . '</title>'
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
    'date_start'   => $doc['date_start'] ?? '',
    'date_end'     => $doc['date_end'] ?? '',
    'customer'     => $doc['customer'],
    'address'      => $doc['address'],
    'contact'      => $doc['contact'],
    'comment'      => $doc['text'] ?? '',
]);

echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $qty   = (float)$line['kol_op'];
    $price = (float)$line['sm_op'];
    $gen->print('data', [
        'part_no'     => $line['kd_st'] ?: '',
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
