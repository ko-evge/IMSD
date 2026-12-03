<?php
/**
 * Inventory Count Sheet — лист для физической инвентаризации склада.
 *
 * Слепой пересчёт (blind count): показывает список товара по складу БЕЗ
 * текущего количества (вместо него — прочерк на печати), чтобы кладовщик
 * реально считал товар на полке, а не переписывал цифру из системы. Дальше
 * с этим листом обходят склад, вписывают факт от руки, потом вводят в
 * компьютер и сверяют с системным остатком — расхождения списываются
 * отдельным документом (Stock Correction).
 *
 * Раньше здесь был отчёт "Movement" (голый дамп ms_opr без группировки,
 * без параметров) — Operation Register делает то же самое, но правильно
 * (документ-группировка, mode, saved query), так что Movement был просто
 * более слабой копией. Пересобран под реальную задачу инвентаризации.
 *
 * Параметры: nm_sk (склад, ОБЯЗАТЕЛЕН), mode=short|full, show_location,
 * show_group (чекбоксы).
 *   mode=short — только строки с текущим остатком > 0 (обычный случай).
 *   mode=full  — вообще все строки склада (ms_skl), включая нулевые/
 *                отрицательные — на случай "может там что-то есть, а в
 *                системе давно 0".
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$nm_sk        = (int)($_REQUEST['nm_sk'] ?? 0);
$mode         = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';
$show_location = ($_REQUEST['show_location'] ?? '0') === '1';
$show_group    = ($_REQUEST['show_group'] ?? '0') === '1';

if (!$nm_sk) report_fail(400, 'nm_sk (warehouse) required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$whStmt = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?");
$whStmt->execute([$nm_sk]);
$whName = (string)($whStmt->fetchColumn() ?: "#$nm_sk");

$qtyHaving = $mode === 'short' ? 'HAVING SUM(t.kol_tk) > 0' : '';
$stmt = $conn->prepare("
    SELECT t.kd_im, t.kd_st, t.ed_iz, t.kd_lc, t.kd_tg,
           COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "t.kd_im") . ") AS item_name,
           COALESCE(tg.im_tg, '') AS group_name
    FROM ms_skl t
    LEFT JOIN sprim i  ON i.kd_im = t.kd_im
    LEFT JOIN sprtg tg ON tg.kd_tg = t.kd_tg
    WHERE t.nm_sk = ?
    GROUP BY t.kd_im, t.kd_st, t.ed_iz, t.kd_lc, t.kd_tg, i.im_tb, tg.im_tg
    $qtyHaving
    ORDER BY " . ($show_group ? 'group_name, ' : '') . "item_name
");
$stmt->execute([$nm_sk]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/movement.html');
$template = strtr($template, [
    '{$tr_title}'     => mb_strtoupper(tr($L, 'Inventory Count Sheet'), 'UTF-8'),
    '{$tr_num}'       => tr($L, '#'),
    '{$tr_item}'      => tr($L, 'Item'),
    '{$tr_partno}'    => tr($L, 'Part #'),
    '{$tr_location}'  => tr($L, 'Location'),
    '{$tr_unit}'      => tr($L, 'Unit'),
    '{$tr_count}'     => tr($L, 'Count'),
    '{$tr_totallines}'=> tr($L, 'Total lines'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads_full')) $gen->onStartPage($show_location ? 'colheads_full' : 'colheads_short');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Inventory Count Sheet</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'dt_tec' => date('Y-m-d'),
    'filters_summary' => tr($L, 'Warehouse') . ": $whName" . ($mode === 'full' ? '  ·  ' . tr($L, 'All lines (incl. zero)') : ''),
]);
echo $gen->renderBlock($show_location ? 'colheads_full' : 'colheads_short', []);

$lineN = 0;
$curGroup = null;
foreach ($rows as $row) {
    if ($show_group && $row['group_name'] !== $curGroup) {
        $curGroup = $row['group_name'];
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curGroup !== '' ? $curGroup : tr($L, '(No group)')]);
    }
    $gen->rowNumber++;
    $data = [
        'n' => ++$lineN, 'item_name' => $row['item_name'], 'kd_st' => $row['kd_st'],
        'ed_iz' => $row['ed_iz'],
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ];
    if ($show_location) $data['kd_lc'] = $row['kd_lc'];
    $gen->print($show_location ? 'data_full' : 'data_short', $data);
}

echo $gen->renderBlock('endReport', ['total' => $lineN]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
