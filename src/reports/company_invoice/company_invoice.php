<?php
/**
 * Company Invoice Report.
 * Шаблон: company_invoice.xlsx (редактируется в LibreOffice).
 * Вывод: HTML в браузер (просмотр + печать).
 * При изменении xlsx — автоматически перегенерирует template.html.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zpd     = (int)($_REQUEST['nm_zpd']     ?? 0);
$completeness = $_REQUEST['completeness'] ?? 'full';

if (!$nm_zpd) { report_fail(400, 'Parameter nm_zpd required'); }

// ── Шаблон ────────────────────────────────────────────────────────────────────
// Шаблон готовится в LibreOffice: редактируешь company_invoice.xlsx →
// Файл → Сохранить как → Веб-страница HTML → сохранить как template.html
$xlsxFile = __DIR__ . '/company_invoice.xlsx';
$htmlFile  = __DIR__ . '/company_invoice.html';

if (!file_exists($htmlFile)) {
    die('<h2>Template not found</h2>'
      . '<p>File <b>reports/company_invoice/company_invoice.html</b> is missing.</p>'
      . '<p>To create it: open <b>company_invoice.xlsx</b> in LibreOffice, '
      . 'then <b>File → Save As → Web Page HTML</b>. LibreOffice saves it as <b>company_invoice.html</b>.</p>');
}

// Предупреждение если xlsx новее html
$xlsxNewer = file_exists($xlsxFile) && filemtime($xlsxFile) > filemtime($htmlFile);
$xlsxTime  = $xlsxNewer ? date('d.m.Y H:i', filemtime($xlsxFile)) : '';
$htmlTime  = $xlsxNewer ? date('d.m.Y H:i', filemtime($htmlFile))  : '';

// ── БД ────────────────────────────────────────────────────────────────────────
$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT d.nm_zp, d.kd_dk, d.dt_dk, d.nm_sk, d.nm_zak, d.text,
           p.im_ps AS supplier_name,
           s.im_sk AS warehouse_name
    FROM ms_dok d
    LEFT JOIN sprps p ON p.kd_ps = d.kd_ps
    LEFT JOIN sprsk s ON s.nm_sk  = d.nm_sk
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) { report_fail(404, 'Document not found'); }

$stmt = $conn->prepare("
    SELECT o.nm_zp, o.kd_st, o.ed_iz, o.kol_op, o.sm_op, o.bs_iz,
           o.kol_op * o.sm_op AS total_price,
           o.kol_op * o.bs_iz AS total_cost,
           i.im_tb  AS item_name,
           i.im_tb2 AS item_name2
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ?
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$isFull = $completeness === 'full';
$snStmt = $isFull
    ? $conn->prepare("SELECT nm_ser, nm_srp FROM sprser WHERE nm_zpo = ? AND st_dk = '0'")
    : null;

$bgcolor = (int)($_REQUEST['bgcolor'] ?? 0);
echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Company Invoice</title>'
   . '<style>'
   . 'body{margin:0;padding:0;background:#e0e0e0}'
   . '.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}'
   . '@media print{body{background:#fff}.page{margin:0;padding:15mm 15mm;width:auto;box-shadow:none}}'
   . '@media print{'
   . ($bgcolor ? '*{-webkit-print-color-adjust:exact;print-color-adjust:exact}' : '')
   . 'td,th{-webkit-box-decoration-break:clone;box-decoration-break:clone}'
   . 'table{border-collapse:collapse}'
   . 'td[style*="border"]{border-width:1pt!important}'
   . '}'
   . '</style></head><body><div class="page">';

// ── ReportEngine ──────────────────────────────────────────────────────────────
$gen = new ReportEngine();
// tr_* — видимые токены перевода в самом .html (не литеральный текст) —
// подставляем перевод строковой заменой ДО компиляции шаблона.
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    '{$tr_title}'        => mb_strtoupper(tr($L, 'Company Invoice'), 'UTF-8'),
    '{$tr_invoicenum}'   => tr($L, 'Invoice #'),
    '{$tr_date}'         => tr($L, 'Date'),
    '{$tr_supplier}'     => tr($L, 'Supplier'),
    '{$tr_warehouse}'    => tr($L, 'Warehouse'),
    '{$tr_ordernum}'     => tr($L, 'Order #'),
    '{$tr_comment}'      => tr($L, 'Comment'),
    '{$tr_tel}'          => tr($L, 'Tel'),
    '{$tr_partno}'       => tr($L, 'Part №'),
    '{$tr_description}'  => tr($L, 'Description'),
    '{$tr_qty}'          => tr($L, 'Qty'),
    '{$tr_unit}'         => tr($L, 'Unit'),
    '{$tr_price}'        => tr($L, 'Price'),
    '{$tr_cost}'         => tr($L, 'Cost'),
    '{$tr_total}'        => tr($L, 'Total'),
    '{$tr_sernum}'       => tr($L, 'Ser.Number'),
    '{$tr_location}'     => tr($L, 'Location'),
    '{$tr_receivedby}'   => tr($L, 'Received by'),
    '{$tr_authorizedby}' => tr($L, 'Authorized by'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);

// Блоки приводятся к нижнему регистру внутри ReportEngine (strtolower при парсинге).
// Здесь используем строчные имена — не зависим от того как написал пользователь в xlsx.
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if (in_array('colheads', $gen->getBlockNames())) $gen->onStartPage('colheads');

// Serial numbers (только Full)
if ($snStmt) {
    $gen->onSub('data', '', 'serial', function($row) use ($snStmt) {
        $snStmt->execute([$row['nm_zp']]);
        $serials = $snStmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$serials) return [];
        $list = implode(', ', array_map(fn($r) => $r['nm_ser'], $serials));
        return [['part_no_s' => $list]];
    });
}

// Locations (только Full)
$locStmt = $isFull
    ? $conn->prepare("SELECT kd_lc FROM ms_loc WHERE nm_zpo = ? AND (pr_dl IS NULL OR pr_dl != '1')")
    : null;
if ($locStmt) {
    $gen->onSub('data', '', 'location', function($row) use ($locStmt) {
        $locStmt->execute([$row['nm_zp']]);
        $locs = $locStmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$locs) return [];
        $list = implode(', ', array_map(fn($r) => $r['kd_lc'], $locs));
        return [['location' => $list]];
    });
}

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();


if ($xlsxNewer) {
    echo '<div style="background:#fff3cd;border:1px solid #ffc107;padding:8px 14px;margin:8px 0;'
       . 'font-family:Arial,sans-serif;font-size:12px;border-radius:4px;'
       . '@media print{display:none}">'
       . '⚠️ Template mismatch: <b>company_invoice.xlsx</b> modified ' . $xlsxTime
       . ' is newer than <b>template.html</b> ' . $htmlTime . '. '
       . 'Re-export from LibreOffice: <i>File → Save As → Web Page HTML → template.html</i>'
       . '</div>';
}

$branding = get_report_branding($conn);
echo $gen->renderBlock('header', array_merge($branding, [
    'doc_number' => $doc['kd_dk'] ?: $doc['nm_zp'],
    'doc_date'   => $doc['dt_dk'],
    'supplier'   => $doc['supplier_name'] ?: '—',
    'warehouse'  => $doc['warehouse_name'] ?: '—',
    'order_num'  => $doc['nm_zak'] ?: '—',
    'comment'    => $doc['text'] ?: '',
]));

echo $gen->renderBlock('colheads', []);

$totalQty = $totalPrice = $totalCost = $totalSum = 0;

foreach ($lines as $line) {
    $qty   = (float)($line['kol_op']      ?? 0);
    $price = (float)($line['sm_op']       ?? 0);
    $cost  = (float)($line['bs_iz']       ?? 0);
    $total = round((float)($line['total_price'] ?? 0), 2);   // строка выводится округлённой — итог копим от того же значения (A4-09)
    $totalQty   += $qty;
    $totalPrice += $total;
    $totalCost  += round((float)($line['total_cost'] ?? 0), 2);
    $totalSum   += $total;

    $gen->rowNumber++;
    $gen->print('data', [
        'nm_zp'       => $line['nm_zp'],
        'part_no'     => $line['kd_st'] ?: '—',
        'description' => $line['item_name'] ?: $line['item_name2'] ?: '—',
        'qty'         => $qty,
        'unit'        => $line['ed_iz'] ?: '',
        'price'       => $price,
        'cost'        => $cost,
        'total'       => $total,
        'cborder'     => 'border:1px solid #ccc;',
    ]);
}

echo $gen->renderBlock('endreport', [
    'total_qty'   => $totalQty,
    'total_price' => $totalPrice,
    'total_cost'  => $totalCost,
    'total_sum'   => $totalSum,
]);

report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
