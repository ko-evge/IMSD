<?php
/**
 * Product List — каталог изделий из spriz (BOM/сборки, см. [[bom_assembly_concept]]),
 * НЕ sprim (весь каталог товаров/материалов) — это разные вещи: sprim — все
 * позиции склада, spriz — только собираемые изделия.
 *
 * Price — последняя известная цена из ms_prs (та же таблица, что и Price
 * List), без привязки к конкретному прайс-листу/клиенту — самая свежая по
 * дате запись на изделие (dt_prs DESC, NULL-дата — самый старый вариант,
 * в конец).
 *
 * Сортировка — группа (spriz.kd_tg → sprtg) + наименование внутри группы.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT sp.kd_im, sp.kd_st, COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "sp.kd_im") . ") AS nm_im,
           COALESCE(tg.im_tg, '(No group)') AS group_name
    FROM spriz sp
    LEFT JOIN sprim i  ON i.kd_im = sp.kd_im
    LEFT JOIN sprtg tg ON tg.kd_tg = sp.kd_tg
    WHERE (sp.pr_dl IS NULL OR sp.pr_dl != '1')
    ORDER BY group_name, nm_im
");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Последняя цена по изделию (любой поставщик/прайс-лист) — один запрос
// на все изделия сразу, не в цикле.
$prices = [];
if ($rows) {
    $ids = array_unique(array_column($rows, 'kd_im'));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $pStmt = $conn->prepare("
        SELECT p.kd_im, p.sm_sp
        FROM ms_prs p
        INNER JOIN (
            SELECT kd_im, MAX(COALESCE(dt_prs, '0000-01-01')) AS max_dt
            FROM ms_prs WHERE kd_im IN ($in)
            GROUP BY kd_im
        ) latest ON latest.kd_im = p.kd_im AND COALESCE(p.dt_prs, '0000-01-01') = latest.max_dt
        WHERE p.kd_im IN ($in)
    ");
    $pStmt->execute(array_merge($ids, $ids));
    foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $prices[(int)$r['kd_im']] = (float)$r['sm_sp'];
    }
}

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/product_list.html');
$template = strtr($template, [
    '{$tr_title}' => mb_strtoupper(tr($L, 'Product List'), 'UTF-8'),
    '{$tr_num}'   => tr($L, '#'),
    '{$tr_partno}'=> tr($L, 'Part #'),
    '{$tr_item}'  => tr($L, 'Item'),
    '{$tr_price}' => tr($L, 'Price'),
    '{$tr_totalitems}' => tr($L, 'Total items'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Product List</title>'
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
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'dt_tec' => date('Y-m-d'),
]);
echo $gen->renderBlock('colheads', []);

$currentGroup = null;
$lineN = 0;
foreach ($rows as $row) {
    if ($row['group_name'] !== $currentGroup) {
        $currentGroup = $row['group_name'];
        if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => tr($L, $currentGroup)]);
        $lineN = 0;
    }
    $gen->rowNumber++;
    $gen->print('data', [
        'kd_st' => $row['kd_st'], 'nm_im' => $row['nm_im'],
        'price' => $prices[(int)$row['kd_im']] ?? 0.0,
        'rowbg' => $lineN++ % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
}

echo $gen->renderBlock('endReport', ['total_items' => count($rows)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
