<?php
/**
 * Transfer Register — реестр перемещений между складами по ОДНОМУ складу,
 * с обеих сторон сразу: этот склад мог как ОТДАТЬ (склад-источник), так и
 * ПРИНЯТЬ (склад-приёмник) товар в разных документах за период — поэтому
 * две колонки (Qty/Amount Out — Qty/Amount In), а не два отдельных отчёта.
 *
 * Структура — как в stock_document_turnover.html (см. память
 * reports_transfer_receiving_shipping): одна строка {doc} на документ
 * (итог целиком, ВСЕГДА печатается первой — до расшифровки, не после),
 * mode=full добавляет под ней {data_line} на каждую позицию — мелкий
 * серый текст, без Doc#/Date (уже показаны в {doc} строкой выше). Обе
 * строки одного документа красятся ОДНИМ {$rowbg} — зебра группирует
 * документ целиком, а не построчно.
 *
 * mode=short — только {doc}, без {data_line}.
 * mode=full  — {doc} + {data_line} на каждую позицию.
 *
 * Источник строк — ms_opr, kd_op=2. Каждое перемещение — это ДВЕ строки
 * одного документа (nm_zpd общий): расходная (pr_op='-', на складе-
 * источнике) и зеркальная приходная (pr_op='+', создаётся сервером при
 * обработке, см. database/documents.php process_expenditure_doc). Строка
 * "видна" для этого отчёта, если её nm_sk = выбранный склад:
 *   pr_op='-' и nm_sk=выбранный склад → склад ОТДАЛ, встречный склад = d.ou_sk
 *   pr_op='+' и nm_sk=выбранный склад → склад ПРИНЯЛ, встречный склад = o.ou_sk
 * (у зеркальной строки own nm_sk=приёмник, ou_sk=источник — поля
 * перевёрнуты относительно шапки документа, см. mirror INSERT). Документ
 * целиком однонаправленный (либо весь отдал, либо весь принял — направление
 * задаётся шапкой), поэтому в строке {doc} заполнена только ОДНА из пар
 * колонок Out/In, вторая — нули (подавляются флагом :z).
 *
 * Условие d.ou_sk>0 / o.ou_sk>0 отсекает обычный расход/продажу (kd_op=2
 * без склада-приёмника) — это ТОЛЬКО перемещения.
 *
 * Параметры: nm_sk (склад, ОБЯЗАТЕЛЕН), date_from, date_to, mode=short|full.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$nm_sk     = (int)($_REQUEST['nm_sk'] ?? 0);
$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = ($_REQUEST['mode'] ?? 'short') === 'full' ? 'full' : 'short';

if (!$nm_sk) report_fail(400, 'nm_sk (warehouse) required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$whName = '';
$s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
$whName = (string)($s->fetchColumn() ?: "#$nm_sk");
$s->closeCursor();

$stmt = $conn->prepare("
    SELECT o.nm_zp, d.kd_dk, d.dt_dk, o.pr_op, o.kol_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS nm_im,
           COALESCE(o.kd_st, '') AS kd_st,
           CASE WHEN o.pr_op = '-' THEN d.ou_sk ELSE o.ou_sk END AS counterpart_sk,
           CASE WHEN o.pr_op = '-' THEN sk_dest.im_sk ELSE sk_src.im_sk END AS counterpart_name
    FROM ms_opr o
    JOIN ms_dok d           ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprim i       ON i.kd_im = o.kd_im
    LEFT JOIN sprsk sk_dest ON sk_dest.nm_sk = d.ou_sk
    LEFT JOIN sprsk sk_src  ON sk_src.nm_sk  = o.ou_sk
    WHERE o.kd_op = '2' AND o.st_dk = '0' AND o.nm_sk = ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND d.dt_dk BETWEEN ? AND ?
      AND (
            (o.pr_op = '-' AND d.ou_sk > 0)
         OR (o.pr_op = '+' AND o.ou_sk > 0)
      )
    ORDER BY d.dt_dk, d.kd_dk, o.nm_zp
");
$stmt->execute([$nm_sk, $date_from, $date_to]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/transfer_register.html');
$template = strtr($template, [
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Transfer Register'), 'UTF-8'),
    '{$tr_docnum}'      => tr($L, 'Doc #'),
    '{$tr_date}'        => tr($L, 'Date'),
    '{$tr_counterpart}' => tr($L, 'Warehouse'),
    '{$tr_qty_out}'     => tr($L, 'Qty<br>Out'),
    '{$tr_amount_out}'  => tr($L, 'Amount<br>Out'),
    '{$tr_qty_in}'      => tr($L, 'Qty<br>In'),
    '{$tr_amount_in}'   => tr($L, 'Amount<br>In'),
    '{$tr_page_total}'  => tr($L, 'Page Total'),
    '{$tr_documents}'   => tr($L, 'Documents'),
    '{$tr_num}'         => tr($L, '#'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Transfer Register — ' . htmlspecialchars($whName) . '</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to,
    'filters_summary' => tr($L, 'Warehouse') . ": $whName" . '  ·  ' . [ 'short' => tr($L, 'Documents'), 'full' => tr($L, 'Full') ][$mode],
]);
echo $gen->renderBlock('colheads', []);

$pageQtyOut = 0.0; $pageAmtOut = 0.0; $pageQtyIn = 0.0; $pageAmtIn = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQtyOut, &$pageAmtOut, &$pageQtyIn, &$pageAmtIn) {
    if ($pageQtyOut > 0 || $pageQtyIn > 0) {
        echo $gen->renderBlock('page_footer', [
            'qty_out' => $pageQtyOut, 'amount_out' => $pageAmtOut,
            'qty_in' => $pageQtyIn, 'amount_in' => $pageAmtIn,
        ]);
    }
    $pageQtyOut = 0.0; $pageAmtOut = 0.0; $pageQtyIn = 0.0; $pageAmtIn = 0.0;
}, 'page_footer');

$grandQtyOut = 0.0; $grandAmtOut = 0.0; $grandQtyIn = 0.0; $grandAmtIn = 0.0;
$docCount = 0;
// Построчная зебра — общий счётчик печатаемых строк (и {doc}, и
// {data_line} по очереди), НЕ сбрасывается по документу — иначе, если
// в документе нечётное число строк, следующий документ начинал бы с
// того же цвета, на котором остановился предыдущий (или наоборот, весь
// документ красился одним цветом целиком, что и выглядело как "зебра не
// работает" — см. память reports_transfer_receiving_shipping).
$printedRows = 0;

// Строки группируются по документу (порядок из ORDER BY уже гарантирует
// смежность), но {doc} должен печататься ДО своих {data_line} — поэтому
// сначала полностью собираем документ (лист позиций + сумма), потом
// печатаем: строка документа, затем расшифровка.
$docLines = [];
$curDoc = null; $docDate = ''; $docCounterpart = '';
$docQtyOut = 0.0; $docAmtOut = 0.0; $docQtyIn = 0.0; $docAmtIn = 0.0;

$flushDoc = function () use (
    $gen, $mode, &$curDoc, &$docDate, &$docCounterpart, &$docLines,
    &$docQtyOut, &$docAmtOut, &$docQtyIn, &$docAmtIn,
    &$grandQtyOut, &$grandAmtOut, &$grandQtyIn, &$grandAmtIn,
    &$pageQtyOut, &$pageAmtOut, &$pageQtyIn, &$pageAmtIn,
    &$docCount, &$printedRows
) {
    if ($curDoc === null) return;

    $gen->rowNumber++;
    $gen->print('doc', [
        'kd_dk' => $curDoc, 'dt_dk' => $docDate, 'counterpart' => $docCounterpart,
        'qty_out' => $docQtyOut, 'amount_out' => $docAmtOut,
        'qty_in' => $docQtyIn, 'amount_in' => $docAmtIn,
        'rowbg' => ($printedRows % 2 === 1) ? 'background-color:#f7f7f7;' : '',
    ]);
    $printedRows++;

    if ($mode === 'full') {
        $n = 0;
        foreach ($docLines as $line) {
            $gen->rowNumber++;
            $gen->print('data_line', $line + [
                'n' => ++$n,
                'rowbg' => ($printedRows % 2 === 1) ? 'background-color:#f7f7f7;' : '',
            ]);
            $printedRows++;
        }
    }

    $pageQtyOut += $docQtyOut; $pageAmtOut += $docAmtOut; $pageQtyIn += $docQtyIn; $pageAmtIn += $docAmtIn;
    $grandQtyOut += $docQtyOut; $grandAmtOut += $docAmtOut; $grandQtyIn += $docQtyIn; $grandAmtIn += $docAmtIn;
    $docCount++;
    $docLines = [];
};

foreach ($rows as $row) {
    if ($row['kd_dk'] !== $curDoc) {
        $flushDoc();
        $curDoc = $row['kd_dk']; $docDate = $row['dt_dk'];
        $docCounterpart = $row['counterpart_name'] ?: "#{$row['counterpart_sk']}";
        $docQtyOut = 0.0; $docAmtOut = 0.0; $docQtyIn = 0.0; $docAmtIn = 0.0;
    }

    $qty    = round((float)$row['kol_op'], 4);
    $amount = round($qty * (float)$row['sm_op1'], 2);
    $isOut  = $row['pr_op'] === '-';
    if ($isOut) { $docQtyOut += $qty; $docAmtOut += $amount; }
    else        { $docQtyIn  += $qty; $docAmtIn  += $amount; }

    $docLines[] = [
        'nm_im'      => $row['nm_im'],
        'qty_out'    => $isOut ? $qty : 0,
        'amount_out' => $isOut ? $amount : 0,
        'qty_in'     => $isOut ? 0 : $qty,
        'amount_in'  => $isOut ? 0 : $amount,
    ];
}
$flushDoc();

if ($gen->hasBlock('page_footer') && ($pageQtyOut > 0 || $pageQtyIn > 0)) {
    echo $gen->renderBlock('page_footer', [
        'qty_out' => $pageQtyOut, 'amount_out' => $pageAmtOut,
        'qty_in' => $pageQtyIn, 'amount_in' => $pageAmtIn,
    ]);
}

echo $gen->renderBlock('endReport', [
    'docs' => $docCount,
    'qty_out' => $grandQtyOut, 'amount_out' => $grandAmtOut,
    'qty_in' => $grandQtyIn, 'amount_in' => $grandAmtIn,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
