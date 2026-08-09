<?php
/**
 * Orders Reference — справка по заказам (Orders/F3, ms_zak).
 * Сводка по всем заказам: заказано/отгружено, статус.
 * Параметр st_zak (опционально): '1' = только открытые, '0' = только закрытые,
 * пусто/не задан = все.
 * Параметр kd_ps (опционально): конкретный заказчик, выбирается через Combo
 * (справочник sprps) на форме параметров — точное совпадение, не подстрока.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$st_zak = trim($_REQUEST['st_zak'] ?? '');
$kd_ps  = trim($_REQUEST['kd_ps'] ?? '');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$where = "(z.pr_dl IS NULL OR z.pr_dl != '1')";
$params = [];
$filterLabel = tr($L, 'All orders');
if ($st_zak === '1') { $where .= " AND z.st_zak = '1'"; $filterLabel = tr($L, 'Open only'); }
if ($st_zak === '0') { $where .= " AND z.st_zak = '0'"; $filterLabel = tr($L, 'Closed only'); }
if ($kd_ps !== '') {
    $where .= " AND z.kd_ps = ?";
    $params[] = (int)$kd_ps;
    $custName = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?");
    $custName->execute([(int)$kd_ps]);
    $filterLabel .= ' — ' . tr($L, 'Customer') . ': ' . ($custName->fetchColumn() ?: $kd_ps);
}

$stmt = $conn->prepare("
    SELECT z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak,
           COALESCE(ps.im_ps, '') AS customer,
           COALESCE(SUM(o.kl_zk), 0) AS qty_ordered,
           COALESCE(SUM(o.kl_sk), 0) AS qty_shipped
    FROM ms_zak z
    LEFT JOIN sprps ps ON ps.kd_ps = z.kd_ps
    LEFT JOIN ms_opz o ON o.nm_zak = z.nm_zak AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    WHERE $where
    GROUP BY z.nm_zak, z.dt_dks, z.dt_dke, z.st_zak, ps.im_ps
    ORDER BY z.nm_zak DESC
");
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);

$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/orders_reference.html');
$template = strtr($template, [
    '{$tr_tel}'      => tr($L, 'Tel'),
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Orders Reference'), 'UTF-8'),
    '{$tr_filter}'   => tr($L, 'Filter'),
    '{$tr_date}'     => tr($L, 'Date'),
    '{$tr_ordernum}' => tr($L, 'Order #'),
    '{$tr_customer}' => tr($L, 'Customer'),
    '{$tr_start}'    => tr($L, 'Start'),
    '{$tr_end}'      => tr($L, 'End'),
    '{$tr_ordered}'  => tr($L, 'Ordered'),
    '{$tr_shipped}'  => tr($L, 'Shipped'),
    '{$tr_status}'   => tr($L, 'Status'),
    '{$tr_total}'    => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Orders Reference</title>'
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
    'filter_label'    => $filterLabel,
]);

echo $gen->renderBlock('colheads', []);

foreach ($orders as $o) {
    $gen->rowNumber++;
    $closed = $o['st_zak'] === '0';
    $statusHtml = $closed
        ? '<span style="color:#2e7d32;font-weight:bold">&#10003; ' . mb_strtoupper(tr($L, 'Closed'), 'UTF-8') . '</span>'
        : '<span style="color:#888">' . tr($L, 'Open (status)') . '</span>';

    $gen->print('data', [
        'order_num'    => $o['nm_zak'],
        'customer'     => $o['customer'],
        'date_start'   => $o['dt_dks'] ?? '',
        'date_end'     => $o['dt_dke'] ?? '',
        'qty_ordered'  => (float)$o['qty_ordered'],
        'qty_shipped'  => (float)$o['qty_shipped'],
        'status_html'  => $statusHtml,
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
