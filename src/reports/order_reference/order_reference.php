<?php
/**
 * Order Reference — справка по заказу (Orders/F3, ms_zak/ms_opz).
 * По каждой позиции: заказано, отгружено, есть на складе, остаток,
 * закрытые позиции отмечены.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zak = trim($_REQUEST['nm_zak'] ?? '');
if ($nm_zak === '') report_fail(400, 'nm_zak required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak, z.text,
           COALESCE(ps.im_ps, '') AS customer
    FROM ms_zak z
    LEFT JOIN sprps ps ON ps.kd_ps = z.kd_ps
    WHERE z.nm_zak = ? AND (z.pr_dl IS NULL OR z.pr_dl != '1')
");
$stmt->execute([$nm_zak]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) report_fail(404, 'Order not found');

$stmt = $conn->prepare("
    SELECT o.nm_zp, o.kd_im, o.kd_st, o.kl_zk, o.kl_sk, o.st_iz,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opz o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zak = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zak]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Остаток на складе по товару (та же формула что и в остальной системе:
// сумма активных партий ms_skl, см. get_open_order_lines/obr_event)
$qStock = $conn->prepare("SELECT COALESCE(SUM(kol_tk), 0) FROM ms_skl WHERE kd_im = ? AND kol_tk > 0");

$branding = get_report_branding($conn);

$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/order_reference.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Order Reference'), 'UTF-8'),
    '{$tr_tel}'      => tr($L, 'Tel'),
    '{$tr_ordernum}' => tr($L, 'Order #'),
    '{$tr_status}'   => tr($L, 'Status'),
    '{$tr_customer}' => tr($L, 'Customer'),
    '{$tr_start}'    => tr($L, 'Start'),
    '{$tr_comment}'  => tr($L, 'Comment'),
    '{$tr_end}'      => tr($L, 'End'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_code}'     => tr($L, 'Code'),
    '{$tr_item}'     => tr($L, 'Item'),
    '{$tr_ordered}'  => tr($L, 'Ordered'),
    '{$tr_shipped}'  => tr($L, 'Shipped'),
    '{$tr_instock}'  => tr($L, 'In Stock'),
    '{$tr_remaining}'=> tr($L, 'Remaining'),
    '{$tr_statuscol}'=> tr($L, 'Status'),
    '{$tr_total}'    => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Order Reference #' . htmlspecialchars($nm_zak) . '</title>'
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
    'logo'            => $branding['logo'] ?? '',
    'company_name'    => $branding['company_name'] ?? '',
    'company_address' => $branding['company_address'] ?? '',
    'company_phone'   => $branding['company_phone'] ?? '',
    'doc_number'      => $order['nm_zak'],
    'status'          => $order['st_zak'] === '0' ? mb_strtoupper(tr($L, 'Closed'), 'UTF-8') : tr($L, 'Open (status)'),
    'customer'        => $order['customer'],
    'date_start'      => $order['dt_dks'] ?? '',
    'date_end'        => $order['dt_dke'] ?? '',
    'comment'         => $order['text'] ?? '',
]);

echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $qStock->execute([(int)$line['kd_im']]);
    $stock = (float)$qStock->fetchColumn();

    $ordered  = (float)$line['kl_zk'];
    $shipped  = (float)$line['kl_sk'];
    $closed   = $line['st_iz'] === '0';

    $statusHtml = $closed
        ? '<span style="color:#2e7d32;font-weight:bold">&#10003; ' . mb_strtoupper(tr($L, 'Closed'), 'UTF-8') . '</span>'
        : '<span style="color:#888">' . tr($L, 'Open (status)') . '</span>';

    $gen->print('data', [
        'part_no'       => $line['kd_st'] ?: '',
        'description'   => $line['description'] ?: '',
        'qty_ordered'   => $ordered,
        'qty_shipped'   => $shipped,
        'qty_stock'     => $stock,
        'qty_remaining' => round($ordered - $shipped, 4),
        'status_html'   => $statusHtml,
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
