<?php
/**
 * Delivery Slip — накладная доставки (kd_op=2/5).
 * Без цен — только наименование и количество.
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
           COALESCE(ps.ad_ps, '') AS customer_address,
           COALESCE(sk.im_sk, '') AS warehouse
    FROM ms_dok d
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    LEFT JOIN sprsk sk ON sk.nm_sk = d.nm_sk
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

// nm_zpg → ms_opz.nm_zp: если строка отгружена в счёт заказа (Orders/F3,
// кнопка "Order" в DokRasDialog), z.nm_zak — номер этого заказа для колонки Order.
$stmt = $conn->prepare("
    SELECT o.kd_st, o.kol_op,
           COALESCE(i.im_tb, '') AS description,
           COALESCE(z.nm_zak, '') AS line_order
    FROM ms_opr o
    LEFT JOIN sprim i  ON i.kd_im = o.kd_im
    LEFT JOIN ms_opz z ON z.nm_zp = o.nm_zpg
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND NOT (o.kd_op = '2' AND o.pr_op = '+') -- зеркальная строка перемещения
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки/подписи статичны на весь рендер — подставляем переводом
// строковой заменой ДО компиляции шаблона (см. inventory.php).
$template = file_get_contents(__DIR__ . '/delivery_slip.html');
$template = strtr($template, [
    '{$tr_title}'        => mb_strtoupper(tr($L, 'Delivery Slip'), 'UTF-8'),
    '{$tr_docnum}'       => tr($L, 'Document #') . ':',
    '{$tr_date}'         => tr($L, 'Date') . ':',
    '{$tr_customer}'     => tr($L, 'Customer') . ':',
    '{$tr_ordernum}'     => tr($L, 'Order #') . ':',
    '{$tr_deliverto}'    => tr($L, 'Deliver to') . ':',
    '{$tr_comment}'      => tr($L, 'Comment:'),
    '{$tr_num}'          => tr($L, '#'),
    '{$tr_partno}'       => tr($L, 'Part #'),
    '{$tr_desc}'         => tr($L, 'Description'),
    '{$tr_qty}'          => tr($L, 'Qty'),
    '{$tr_order}'        => tr($L, 'Order'),
    '{$tr_total}'        => tr($L, 'Total') . ':',
    '{$tr_deliveredby}'  => tr($L, 'Delivered by') . ':',
    '{$tr_receivedby}'   => tr($L, 'Received by') . ':',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Delivery Slip ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'customer' => $doc['customer'], 'customer_address' => $doc['customer_address'],
    'order_num' => $doc['nm_zak'] ?? '', 'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $gen->print('data', [
        'part_no' => $line['kd_st'] ?: '', 'description' => $line['description'],
        'qty' => (float)$line['kol_op'],
        'line_order' => $line['line_order'] ?: '',
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
