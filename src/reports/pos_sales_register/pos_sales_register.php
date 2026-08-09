<?php
/**
 * Sales Register (POS) — реестр продаж за период, PForm2.
 *
 * Раньше был отдельным JS-диалогом внутри PosDialog.js (fetch + рисование
 * DOM) — не по стандарту (все остальные отчёты — PForm2, открываются через
 * window.open в новой вкладке). Перенесено сюда, PosDialog.js теперь просто
 * открывает эту страницу с параметрами (date_from/date_to/mode).
 *
 * mode=short — одна строка на чек: Date/Time/Subtotal + 3 колонки налогов
 *              (Tax 1/2/3, до 3 слотов kd_n1/kd_n2/kd_n3) + Total.
 * mode=full  — построчно, каждая позиция чека, плюс 3 строки налогов чека
 *              после его позиций (налог — факт по чеку целиком, не по строке).
 *
 * Налог — ФАКТ из ms_sum (nm_skz = чек, см. docblock pos_sell_items() в
 * database/pos_cash.php), не пересчёт — продажа уже проведена.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../../database/taxes.php';
require_once __DIR__ . '/../../database/pos_cash.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? date('Y-m-d');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['totals','short','full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$result = pos_period_register($conn, $date_from, $date_to);
if (!$result['success']) {
    die('Error: ' . htmlspecialchars($result['error']));
}

// Заголовки колонок налога — динамические: берём первое непустое имя по
// каждому слоту среди уже посчитанных чеков (обычно все чеки периода
// используют одну и ту же настройку налогов, так что имя стабильно).
$taxLabels = ['', '', ''];
foreach ($result['receipts'] as $rc) {
    for ($i = 0; $i < 3; $i++) {
        if ($taxLabels[$i] === '' && !empty($rc["tax{$i}_name"])) $taxLabels[$i] = $rc["tax{$i}_name"];
    }
}

$branding = get_report_branding($conn);
$gen = new ReportEngine();
// tr_* заголовки статичны на весь рендер, а onStartPage авто-повторяет
// colheads_* блоки БЕЗ vars — подставляем перевод строковой заменой ДО
// компиляции шаблона (см. inventory.php).
$template = file_get_contents(__DIR__ . '/pos_sales_register.html');
$template = strtr($template, [
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Sales Register'), 'UTF-8'),
    '{$tr_receipt_no}'  => tr($L, 'Receipt #'),
    '{$tr_date}'        => tr($L, 'Date'),
    '{$tr_time}'        => tr($L, 'Time'),
    '{$tr_subtotal}'    => tr($L, 'Subtotal'),
    '{$tr_total}'       => tr($L, 'Total'),
    '{$tr_item}'        => tr($L, 'Item'),
    '{$tr_qty}'         => tr($L, 'Qty'),
    '{$tr_amount}'      => tr($L, 'Amount'),
    '{$tr_taxes}'       => tr($L, 'Taxes'),
    '{$tr_receipts}'    => tr($L, 'Receipts'),
    '{$tr_lines}'       => tr($L, 'Lines'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Sales Register</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to,
]);

// До 3 налогов на чек (слоты kd_n1/kd_n2/kd_n3), см. pos_period_register().
$taxCols = fn($rc) => [
    'tax1_name' => $rc['tax0_name'], 'tax1_amount' => $rc['tax0_amount'],
    'tax2_name' => $rc['tax1_name'], 'tax2_amount' => $rc['tax1_amount'],
    'tax3_name' => $rc['tax2_name'], 'tax3_amount' => $rc['tax2_amount'],
];

if ($mode === 'short') {
    echo $gen->renderBlock('colheads_short', [
        'tax1_label' => $taxLabels[0] ?: ' ',
        'tax2_label' => $taxLabels[1] ?: ' ',
        'tax3_label' => $taxLabels[2] ?: ' ',
    ]);
    foreach ($result['receipts'] as $rc) {
        $gen->rowNumber++;
        $gen->print('receipt_short', array_merge([
            'receipt_no' => $rc['receipt_id'],
            'date'       => $rc['date'],
            'time'       => $rc['time'] ?? '#' . $rc['receipt_id'],
            'subtotal'   => $rc['subtotal'],
            'total'      => $rc['total'],
        ], $taxCols($rc)));
    }
} elseif ($mode === 'full') {
    echo $gen->renderBlock('colheads_full', []);
    $count = count($result['receipts']);
    $i = 0;
    foreach ($result['receipts'] as $rc) {
        $i++;
        // Подавление повторов — флаг :s в шаблоне, но сброшен явно на границе
        // чека (resetDup(), см. ReportEngine.php): без сброса подавление
        // глобальное на весь документ — если у ДВУХ РАЗНЫХ чеков дата
        // случайно совпадала, вторая гасилась бы тоже на первой строке.
        $gen->resetDup('receipt_no');
        $gen->resetDup('date');
        $gen->resetDup('time');
        foreach ($rc['rows'] as $row) {
            $gen->rowNumber++;
            $gen->print('item_full', [
                'receipt_no' => $rc['receipt_id'],
                'date'    => $rc['date'],
                'time'    => $rc['time'] ?? '#' . $rc['receipt_id'],
                'im_name' => $row['im_name'],
                'kol_op'  => (float)$row['kol_op'],
                'amount'  => round((float)$row['kol_op'] * (float)$row['sm_op'], 2),
            ]);
        }
        // Строка налога печатается только для слотов, реально сработавших
        // на этом чеке (не выводим "Tax 3: 0.00" для пустого слота).
        for ($j = 0; $j < 3; $j++) {
            if (empty($rc["tax{$j}_name"])) continue;
            $gen->print('receipt_tax_full', [
                'tax_label'  => $rc["tax{$j}_name"],
                'tax_amount' => $rc["tax{$j}_amount"],
            ]);
        }
        // Разделитель между чеками — не после последнего.
        if ($i < $count) echo $gen->renderBlock('receipt_sep_full', []);
    }
}

if ($mode === 'full') {
    echo $gen->renderBlock('endReport_full', [
        'receipts'       => count($result['receipts']),
        'lines'          => $result['lines'],
        'subtotal_total' => $result['subtotal'],
        'tax_total'      => $result['tax_total'],
    ]);
} else {
    echo $gen->renderBlock('endReport', [
        'receipts'       => count($result['receipts']),
        'lines'          => $result['lines'],
        'subtotal_total' => $result['subtotal'],
        'tax1_total'     => $result['tax_slots'][0] ?? 0,
        'tax2_total'     => $result['tax_slots'][1] ?? 0,
        'tax3_total'     => $result['tax_slots'][2] ?? 0,
        'grand_total'    => $result['total'],
    ]);
}
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
