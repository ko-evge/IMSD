<?php
/**
 * Discount document (kd_op=9, уценка/переоценка) — печатная форма.
 *
 * НЕ счёт на отгрузку (это была ошибка в старой версии — запрашивала только
 * sm_op1 и считала qty×price как обычный инвойс). Уценка не продаёт товар —
 * меняет учётную цену партии. Печатаем: Qty, Old price (sm_op1 — цена
 * партии ДО), New price (sm_op — цена ПОСЛЕ), Markdown (qty×(old−new): при
 * уценке > 0, при наценке — отрицательное число, помечено визуально).
 * Итог — сумма Markdown по всем строкам (не сумма Qty, как раньше).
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
    SELECT o.kd_st, o.kol_op, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS description
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') AND o.pr_op = '+'
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/discount.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Discount'), 'UTF-8'),
    '{$tr_invoice}'  => tr($L, 'Invoice #'),
    '{$tr_date}'     => tr($L, 'Date'),
    '{$tr_company}'  => tr($L, 'Company'),
    '{$tr_ordernum}' => tr($L, 'Order #'),
    '{$tr_warehouse}'=> tr($L, 'Warehouse'),
    '{$tr_comment}'  => tr($L, 'Comment'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_partno}'   => tr($L, 'Part #'),
    '{$tr_desc}'     => tr($L, 'Description'),
    '{$tr_qty}'      => tr($L, 'Qty'),
    '{$tr_oldprice}' => tr($L, 'Old price'),
    '{$tr_newprice}' => tr($L, 'New price'),
    '{$tr_valchange}'=> tr($L, 'Value change'),
    '{$tr_totalvalchange}' => tr($L, 'Total value change') . ':',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Discount ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'],
    'customer' => $doc['customer'], 'warehouse' => $doc['warehouse'],
    'order_num' => $doc['nm_zak'] ?? '', 'comment' => $doc['text'] ?? '',
]);
echo $gen->renderBlock('colheads', []);

foreach ($lines as $line) {
    $gen->rowNumber++;
    $qty      = (float)$line['kol_op'];
    $oldPrice = (float)$line['sm_op1'];  // цена партии ДО (складская)
    $newPrice = (float)$line['sm_op'];   // цена ПОСЛЕ (введена при уценке)
    // Бухгалтерский знак: наценка увеличивает активы (+), уценка уменьшает (-).
    // markdown > 0 — наценка (new > old), < 0 — уценка (old > new).
    $markdown = round($qty * ($newPrice - $oldPrice), 2);
    $gen->print('data', [
        'part_no' => $line['kd_st'] ?: '', 'description' => $line['description'],
        'qty' => $qty, 'old_price' => $oldPrice, 'new_price' => $newPrice,
        'markdown' => $markdown,
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
