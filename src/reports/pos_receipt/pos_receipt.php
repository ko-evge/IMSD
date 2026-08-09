<?php
/**
 * POS Receipt — PForm2, text mode (TextTemplateParser, для чекового/матричного
 * вывода) — не HTML-таблицы, как остальные отчёты, а фиксированная колоночная
 * печать, см. docblock TextTemplateParser.php и README.ru.md §"Текстовые шаблоны".
 *
 * Печатается сразу после продажи в POS (кнопка "Print Receipt") — открывается
 * напрямую с ?receipt_id=<pr_1> (сквозной номер чека, sprarm.nm_chk), без
 * общего каталога отчётов (Reports F5): параметр известен сразу после продажи.
 * Время продажи — отдельно, из pr_2 (см. docblock pos_sell_items()).
 *
 * Налог — ФАКТ из ms_sum (nm_skz = чек, см. docblock pos_sell_items() в
 * database/pos_cash.php), не пересчёт — продажа уже проведена, ms_sum —
 * источник истины (пересчёт остаётся только для превью ДО продажи и
 * explain-отчёта "как посчитан налог").
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$receipt_id = (int)($_REQUEST['receipt_id'] ?? 0);
if (!$receipt_id) { report_fail(400, 'receipt_id required'); }

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT O.dt_dk, O.kd_tg, O.kol_op, O.sm_op, O.pr_2 AS sale_time,
           COALESCE(IM.IM_TB, O.kd_st, '') AS im_name
    FROM ms_opr O
    LEFT JOIN ms_skl S ON O.nm_zps = S.nm_zp
    LEFT JOIN sprim IM ON S.kd_im  = IM.kd_im
    WHERE O.kd_op='5' AND O.pr_1 = ? AND O.st_dk='0'
    ORDER BY O.nm_zp
");
$stmt->execute([$receipt_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) { report_fail(404, 'Receipt not found'); }

// kd_op='5' обязателен — nm_skz не уникален по всей таблице ms_sum (у старых
// строк приход/производство тоже могут случайно иметь то же число), без
// фильтра по типу операции чек мог словить чужой налог с тем же nm_skz.
$taxStmt = $conn->prepare("
    SELECT text AS tax_name, sm_op AS tax_amount
    FROM ms_sum WHERE pr_sum=1 AND kd_op='5' AND nm_skz=? ORDER BY nm_zp
");
$taxStmt->execute([$receipt_id]);
$taxSteps = $taxStmt->fetchAll(PDO::FETCH_ASSOC);

$subtotal = round(array_sum(array_map(fn($r) => (float)$r['kol_op'] * (float)$r['sm_op'], $rows)), 2);
$taxTotal = round(array_sum(array_column($taxSteps, 'tax_amount')), 2);
$total    = round($subtotal + $taxTotal, 2);

// get_report_branding()['company_name'] — это <img> (логотип-картинка с именем
// компании), для текстового режима бесполезен. Настоящее текстовое имя — sprarm.im_m.
$companyRow = $conn->query("SELECT im_m FROM sprarm LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$companyName = $companyRow['im_m'] ?? '';

$gen = new ReportEngine();
$gen->read(__DIR__ . '/pos_receipt.txt');

$text = '';
$text .= $gen->renderBlock('header', [
    'company'    => $companyName,
    'receipt_no' => $receipt_id,
    'datetime'   => !empty($rows[0]['sale_time']) ? date('Y-m-d H:i:s', (int)$rows[0]['sale_time']) : $rows[0]['dt_dk'],
    'tr_receipt' => mb_strtoupper(tr($L, 'Receipt #'), 'UTF-8') . ' ',
]);
foreach ($rows as $row) {
    $text .= $gen->renderBlock('item', [
        'name'   => $row['im_name'] . ' x' . number_format((float)$row['kol_op'], 2),
        'amount' => number_format((float)$row['kol_op'] * (float)$row['sm_op'], 2),
    ]);
}
$text .= $gen->renderBlock('subtotal', ['subtotal' => number_format($subtotal, 2), 'tr_subtotal' => tr($L, 'Subtotal')]);
foreach ($taxSteps as $s) {
    $text .= $gen->renderBlock('tax', [
        'tax_name'   => $s['tax_name'],
        'tax_amount' => number_format((float)$s['tax_amount'], 2),
    ]);
}
$text .= $gen->renderBlock('total', [
    'total'  => number_format($total, 2),
    'thanks' => tr($L, 'Thank you!'),
    'tr_total' => mb_strtoupper(tr($L, 'Total'), 'UTF-8'),
]);

// Text mode — байты для матричного/чекового принтера (ESC-коды жирного и
// т.п., см. TextTemplateParser). Тут нет физического принтера — открываем
// как HTML-страницу в новой вкладке (как и все остальные отчёты, см.
// reports.js: window.open(url, '_blank')), <pre> с моноширинным шрифтом
// имитирует чек; управляющие ESC-байты браузер просто не отображает.
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Receipt #' . $receipt_id . '</title>'
   . '<style>body{margin:0;padding:20px;background:#e0e0e0}pre{background:#fff;width:320px;margin:0 auto;'
   . 'padding:16px;box-shadow:0 2px 8px rgba(0,0,0,.25);font-family:monospace;font-size:13px;white-space:pre-wrap}'
   . '@media print{body{background:#fff}pre{box-shadow:none;margin:0;width:auto}}</style></head><body>'
   . '<pre>' . htmlspecialchars($text) . '</pre></body></html>';
