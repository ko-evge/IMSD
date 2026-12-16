<?php
/**
 * RECEIVING REGISTER — реестр приходов (kd_op=1) за период.
 *
 * Три независимых уровня (см. общий паттерн реестров в проекте):
 *   group_by — верхняя группировка (none | company), опционально
 *   документ — ВСЕГДА, с промежуточным итогом
 *   строки операций — только в mode=full
 *
 * Плюс необязательные ФИЛЬТРЫ (сужают выборку, а не просто группируют):
 *   nm_sk — только операции по конкретному складу
 *   kd_ps — только операции по конкретному поставщику
 *   kd_pd — только операции по конкретному департаменту (через склад)
 *
 * Параметры: date_from, date_to, mode=short|full, group_by=none|company|warehouse|department, nm_sk, kd_ps, kd_pd.
 *
 * Обе цены (см. память operation_data_model — универсальная схема "цена
 * ДО/цена ПОСЛЕ" у любой операции): для прихода sm_op = себестоимость с
 * доп.расходами (наша учётная цена), sm_op1 = цена поставщика (реальные
 * деньги, сверяем по накладной). Показываем ОБЕ — разным людям важна разная.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_query_helper.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? '2000-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['totals','short','full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';
$groupBy   = in_array($_REQUEST['group_by'] ?? 'none', ['none', 'company', 'warehouse', 'department'], true) ? ($_REQUEST['group_by'] ?? 'none') : 'none';
$nm_sk     = (int)($_REQUEST['nm_sk'] ?? 0);
$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);
$kd_pd     = (int)($_REQUEST['kd_pd'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);
$qf = get_query_filter($conn, 'o');

// Группировка — только порядок сортировки, сама разбивка на группы/документы
// происходит в PHP при переборе уже отсортированной выборки (одна строка на
// операцию), без пересортировки в памяти и без второго запроса.
$orderGroup = match ($groupBy) { 'company' => 'ps.im_ps', 'warehouse' => 'sk.im_sk', 'department' => 'pd.im_pd', default => '(SELECT 1)' };

$where = "o.kd_op = '1' AND o.pr_op = '+' AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1') {$qf['sql']}";
$params = array_merge([$date_from, $date_to], $qf['params']);
if ($nm_sk) { $where .= " AND o.nm_sk = ?"; $params[] = $nm_sk; }
if ($kd_ps) { $where .= " AND o.kd_ps = ?"; $params[] = $kd_ps; }
if ($kd_pd) { $where .= " AND sk.kd_pd = ?"; $params[] = $kd_pd; }

$stmt = $conn->prepare("
    SELECT o.nm_zpd, d.kd_dk, d.dt_dk, o.kol_op, o.sm_op, o.sm_op1,
           COALESCE(i.im_tb, '') AS nm_im,
           COALESCE(o.kd_st, '') AS kd_st,
           COALESCE(ps.im_ps, '') AS ps_name,
           COALESCE(sk.im_sk, '') AS sk_name,
           COALESCE(pd.im_pd, '') AS pd_name
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprim i  ON i.kd_im = o.kd_im
    LEFT JOIN sprps ps ON ps.kd_ps = o.kd_ps
    LEFT JOIN sprsk sk ON sk.nm_sk = o.nm_sk
    LEFT JOIN sprpd pd ON pd.kd_pd = sk.kd_pd
    WHERE $where
    ORDER BY $orderGroup, o.dt_dk, o.nm_zpd, o.nm_zp
");
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Параметры отчёта — обязательно в шапку, иначе непонятно, что именно
// получили (какой склад/поставщик/группировка были выбраны при генерации).
$filterParts = [];
if ($nm_sk) {
    $s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
    $filterParts[] = tr($L, 'Warehouse') . ': ' . ($s->fetchColumn() ?: "#$nm_sk");
}
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Supplier') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
if ($kd_pd) {
    $s = $conn->prepare("SELECT im_pd FROM sprpd WHERE kd_pd = ?"); $s->execute([$kd_pd]);
    $filterParts[] = tr($L, 'Department') . ': ' . ($s->fetchColumn() ?: "#$kd_pd");
}
if ($groupBy !== 'none') $filterParts[] = tr($L, 'Grouped by') . ': ' . [ 'warehouse' => tr($L, 'Warehouse'), 'department' => tr($L, 'Department'), 'company' => tr($L, 'Supplier') ][$groupBy];
if ($qf['name']) $filterParts[] = tr($L, 'Query') . ': ' . $qf['name'];
$filterParts[] = [ 'totals' => tr($L, 'Totals only'), 'short' => tr($L, 'Documents'), 'full' => tr($L, 'Full') ][$mode];
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/receiving_register.html');
$template = strtr($template, [
    '{$tr_title}'            => mb_strtoupper(tr($L, 'Receiving Register'), 'UTF-8'),
    '{$tr_docnum}'           => tr($L, 'Doc #'),
    '{$tr_date}'             => tr($L, 'Date'),
    '{$tr_company}'          => tr($L, 'Company'),
    '{$tr_qty}'              => tr($L, 'Qty'),
    '{$tr_cost_amount}'      => tr($L, 'Cost Amount'),
    '{$tr_supplier_amount}'  => tr($L, 'Supplier Amount'),
    '{$tr_num}'              => tr($L, '#'),
    '{$tr_code}'             => tr($L, 'Code'),
    '{$tr_item}'             => tr($L, 'Item'),
    '{$tr_cost_price}'       => tr($L, 'Cost Price'),
    '{$tr_supplier_price}'   => tr($L, 'Supplier Price'),
    '{$tr_total}'            => tr($L, 'Total'),
    '{$tr_subtotal}'         => tr($L, 'Subtotal'),
    '{$tr_documents}'        => tr($L, 'Documents'),
    '{$tr_lines}'            => tr($L, 'Lines'),
    '{$tr_page_total}'       => tr($L, 'Page Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
// &debug=1 в URL — печатать после каждого блока остаток места на листе
// (калибровка setPageSize/резерва футера по реальной печати, см. ReportEngine::
// enableDebugRemainingSpace). Не влияет на обычный вывод отчёта.
if (($_REQUEST['debug'] ?? '') === '1') $gen->enableDebugRemainingSpace(true);
// 505px — откалибровано 2026-07-22 напрямую по РЕАЛЬНЫМ блокам отчёта
// (см. reports/_calibration/block_calibration.php + память
// report_pagination_px): исходная калибровка (H≈514px, см. историю ниже)
// была снята ДО исправления @page{margin:0} — т.е. с полями браузера по
// умолчанию, съедавшими примерно половину листа. 2026-07-22, после фикса
// @page{size:letter;margin:0} (реальные настройки принтера пользователя:
// scale 100%, US Letter, margins none), калибровка через
// reports/_calibration/page_break_marker_calibration.php (пунктирная линия
// на предсказанном конце страницы, распечатано/сверено в Chrome print
// preview) показала: на физический лист реально влезает 8 документов
// (доп.проверка: header 130 + 8×97 + doc_header девятого документа 32 =
// 938 модельных px), а не ~4-4.5, как давал старый порог 465 (505-40).
// Причина расхождения найдена: она была именно в полях страницы, а не в
// высоте блоков (те остаются точными) и не в размере бумаги (Letter vs A4
// даёт разницу всего ~6%). Первая грубая оценка (980) была основана на
// подсчёте по границам печатаемого предпросмотра (округление по
// документам). Уточнение по calibration-файлу БЕЗ принудительных разрывов
// (естественный разрыв браузера) показало реальный переход между листами
// на cum≈857 (после 7 полных документов + doc_header и item1 восьмого) —
// точнее, чем первая оценка. Порог: 905-40=865, чуть ниже измеренных 857.
// Временно занижался до 800 (2026-07-22) для наглядной проверки резерва под
// page_footer на реальной печати — проверка подтвердила, что резерв работает.
// Пользователь попросил не 905 (слишком впритык к реальному краю листа), а
// 850 — больше запаса на глаз при реальной печати.
$gen->setPageSize(REGISTER_PAGE_SIZE);
// onPageEnd регистрируется СРАЗУ после setPageSize, ДО первого renderBlock —
// резерв под футер (см. onPageEnd ниже) должен действовать с самого первого
// блока (header/colheads) на листе 1 так же, как на всех последующих листах.
// Раньше эта регистрация стояла ниже, уже ПОСЛЕ header/colheads_full — из-за
// этого лист 1 получал на 22px больше бюджета, чем лист 2+ (найдено 2026-07-22
// через enableDebugRemainingSpace: header показывал "осталось 648px" вместо
// ожидаемых 626px = 760-22 резерва - 112 высоты header).
$pageQty = 0.0; $pageAmountBefore = 0.0; $pageAmountAfter = 0.0;
$gen->onPageEnd(function () use ($gen, &$pageQty, &$pageAmountBefore, &$pageAmountAfter) {
    if ($pageQty > 0 || $pageAmountBefore > 0 || $pageAmountAfter > 0) {
        echo $gen->renderBlock('page_footer', [
            'kol_op' => $pageQty, 'amount_before' => $pageAmountBefore, 'amount_after' => $pageAmountAfter,
        ]);
    }
    $pageQty = 0.0; $pageAmountBefore = 0.0; $pageAmountAfter = 0.0;
}, 'page_footer');
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>RECEIVING REGISTER</title>'
   // @page{size:A4} — пользователь перешёл на A4 2026-07-22 (было US Letter).
   // margin:0 в @page по-прежнему соответствует "margins: none" в диалоге
   // печати — поля страницы делает НАША разметка (padding у .page), а не
   // браузер/принтер. ВАЖНО: setPageSize(905) ниже был откалиброван по
   // реальной печати на Letter (см. историю в комментарии там) — A4 выше
   // Letter примерно на 6.5% (297мм против 279мм используемой площади), то
   // есть реальная вместимость листа на A4 будет немного больше 905/865эфф.
   // Это не критично (разрыв случится чуть раньше, чем мог бы, — тратим
   // немного бумаги, не обрезаем контент), но для точной калибровки под A4
   // нужно заново прогнать reports/_calibration/page_break_marker_calibration.php.
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{@page{size:A4;margin:0}body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
if ($mode === 'short') echo $gen->renderBlock('colheads_short', []);
elseif ($mode === 'full') echo $gen->renderBlock('colheads_full', []);

// Универсальная схема операции (см. память operation_data_model): цена ДО
// (sm_op) и цена ПОСЛЕ (sm_op1) — для прихода ДО = себестоимость с
// доп.расходами (наша учётная цена), ПОСЛЕ = цена поставщика (реальные
// деньги, сверяем по накладной). Обе цифры важны для РАЗНЫХ людей —
// бухгалтерии важна одна, складу другая — поэтому показываем ОБЕ, не
// выбираем "главную".
$grandQty = 0.0; $grandAmountBefore = 0.0; $grandAmountAfter = 0.0; $docCount = 0; $lineCount = 0;
$curGroup = null; $curDoc = null; $docDate = ''; $docCompany = ''; $docWarehouse = '';
$docQty = 0.0; $docAmountBefore = 0.0; $docAmountAfter = 0.0; $lineN = 0;
$groupQty = 0.0; $groupAmountBefore = 0.0; $groupAmountAfter = 0.0;
// $pageQty/$pageAmountBefore/$pageAmountAfter и onPageEnd() — см. выше, сразу
// после setPageSize (перенесено 2026-07-22, чтобы резерв под футер работал
// одинаково на листе 1 и на всех последующих).
// 2-й аргумент 'page_footer' — движок зарезервирует под этот блок место в
// конце листа (высота блока × 1.2, запас +20%), чтобы "Итого по странице"
// гарантированно уместилось на текущей странице и не уехало на следующую
// (см. ReportEngine::onPageEnd).

$flushDoc = function () use ($gen, $mode, &$curDoc, &$docDate, &$docCompany, &$docWarehouse, &$docQty, &$docAmountBefore, &$docAmountAfter, &$groupQty, &$groupAmountBefore, &$groupAmountAfter, &$grandQty, &$grandAmountBefore, &$grandAmountAfter, &$docCount, &$pageQty, &$pageAmountBefore, &$pageAmountAfter) {
    if ($curDoc === null) return;
    if ($mode !== 'totals') {
        $gen->rowNumber++;
    $gen->print($mode === 'short' ? 'doc_short' : 'doc_subtotal', [
        'kd_dk' => $curDoc, 'dt_dk' => $docDate, 'ps_name' => $docCompany,
        'kol_op' => $docQty, 'amount_before' => $docAmountBefore, 'amount_after' => $docAmountAfter,
    ]);
    }
    // mode=short/totals: документ не разбит на отдельные строки — весь его
    // вклад в "итого по странице" копим здесь одним куском (безопасно, это
    // одна строка, разрыв внутри неё невозможен). mode=full копит построчно
    // ниже, в цикле по $rows — см. комментарий выше.
    if ($mode !== 'full') {
        $pageQty += $docQty; $pageAmountBefore += $docAmountBefore; $pageAmountAfter += $docAmountAfter;
    }
    $groupQty += $docQty; $groupAmountBefore += $docAmountBefore; $groupAmountAfter += $docAmountAfter;
    $grandQty += $docQty; $grandAmountBefore += $docAmountBefore; $grandAmountAfter += $docAmountAfter;
    // Итого по странице копится ПОЛИНЕЙНО (см. ниже, в цикле по $rows), а не
    // здесь — документ может начаться на одной странице и закончиться на
    // следующей (например D0001, 39 строк); если копить по документу целиком
    // в момент его завершения, все его строки ошибочно приписываются той
    // странице, где документ ЗАКОНЧИЛСЯ, хотя физически они разбросаны по
    // двум страницам. Раньше здесь стояло $pageQty += $docQty и т.д. — баг,
    // найден 2026-07-22 на реальной печати (D0001 давал 0 в итоге верной
    // страницы и задваивался на следующей).
    $docCount++;
};

$flushGroup = function () use ($gen, $mode, $groupBy, &$curGroup, &$groupQty, &$groupAmountBefore, &$groupAmountAfter) {
    if ($groupBy === 'none' || $curGroup === null) return;
    $gsBlock = $mode === 'full' ? 'group_subtotal' : 'group_subtotal_short';   // ширины колонок короткого и полного режима разные
    if ($gen->hasBlock($gsBlock)) {
        $gen->print($gsBlock, ['group_name' => $curGroup ?: '—', 'kol_op' => $groupQty, 'amount_before' => $groupAmountBefore, 'amount_after' => $groupAmountAfter]);
    }
    $groupQty = 0.0; $groupAmountBefore = 0.0; $groupAmountAfter = 0.0;
};

foreach ($rows as $row) {
    $groupKey = match ($groupBy) { 'company' => ($row['ps_name'] ?: '—'), 'warehouse' => ($row['sk_name'] ?: '—'), 'department' => ($row['pd_name'] ?: '—'), default => null };
    if ($groupBy !== 'none' && $groupKey !== $curGroup) {
        $flushDoc(); $curDoc = null;
        $flushGroup();
        $curGroup = $groupKey;
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curGroup]);
    }

    if ($row['kd_dk'] !== $curDoc) {
        $flushDoc();
        $curDoc = $row['kd_dk']; $docDate = $row['dt_dk']; $docCompany = $row['ps_name']; $docWarehouse = $row['sk_name'];
        $docQty = 0.0; $docAmountBefore = 0.0; $docAmountAfter = 0.0; $lineN = 0;
        if ($mode === 'full' && $gen->hasBlock('doc_header')) {
            $gen->print('doc_header', ['kd_dk' => $curDoc, 'dt_dk' => $docDate, 'ps_name' => $docCompany, 'sk_name' => $docWarehouse]);
        }
    }

    $priceBefore = (float)$row['sm_op'];
    $priceAfter  = (float)$row['sm_op1'];
    $qty = (float)$row['kol_op'];
    $amountBefore = $qty * $priceBefore;
    $amountAfter  = $qty * $priceAfter;
    $docQty += $qty; $docAmountBefore += $amountBefore; $docAmountAfter += $amountAfter;
    $lineCount++;

    if ($mode === 'full') {
        $gen->rowNumber++;
        $gen->print('data', [
            'n' => ++$lineN, 'kd_st' => $row['kd_st'], 'nm_im' => $row['nm_im'],
            'kol_op' => $qty, 'price_before' => $priceBefore, 'price_after' => $priceAfter,
            'amount_before' => $amountBefore, 'amount_after' => $amountAfter,
        ]);
        // Построчный вклад в "итого по странице" — см. комментарий в
        // $flushDoc про то, почему тут, а не по документу целиком.
        $pageQty += $qty; $pageAmountBefore += $amountBefore; $pageAmountAfter += $amountAfter;
    }
}
$flushDoc();
$flushGroup();

// Итого по последней странице — onPageEnd срабатывает только на
// ПРИНУДИТЕЛЬНЫХ разрывах (см. newPage()), а у последней страницы разрыва
// после неё уже не будет — печатаем её "итого по странице" явно.
if ($gen->hasBlock('page_footer') && ($pageQty > 0 || $pageAmountBefore > 0 || $pageAmountAfter > 0)) {
    echo $gen->renderBlock('page_footer', [
        'kol_op' => $pageQty, 'amount_before' => $pageAmountBefore, 'amount_after' => $pageAmountAfter,
    ]);
}

echo $gen->renderBlock($mode === 'full' ? 'endReport_full' : 'endReport_short', [
    'docs' => $docCount, 'lines' => $lineCount, 'kol_op' => $grandQty,
    'amount_before' => $grandAmountBefore, 'amount_after' => $grandAmountAfter,
]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
