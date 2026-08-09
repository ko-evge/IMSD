<?php
/**
 * Price List — печатная форма (sprprs + ms_prs), PForm2.
 * Аналог старого FPrnPrs, вызывается из Tools → Price List → Print.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$kd_prs = (int)($_REQUEST['kd_prs'] ?? 0);
if (!$kd_prs) report_fail(400, 'kd_prs required');
// sort=name (по умолчанию) — плоский список по имени. sort=group — сначала
// товарная группа (категория меню), внутри группы по имени — нужно, когда
// прайс-лист по сути каталог/меню с категориями, а не плоский список.
$sortByGroup = ($_REQUEST['sort'] ?? 'name') === 'group';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT p.im_prs, p.dt_prs, COALESCE(ps.im_ps, '') AS customer
    FROM sprprs p
    LEFT JOIN sprps ps ON ps.kd_ps = p.kd_ps
    WHERE p.kd_prs = ?
");
$stmt->execute([$kd_prs]);
$list = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$list) report_fail(404, 'Price list not found');

$orderBy = $sortByGroup ? 'g.im_tg, i.im_tb' : 'i.im_tb';
$stmt = $conn->prepare("
    SELECT r.kd_st, r.sm_sp, COALESCE(i.im_tb, '') AS description, COALESCE(g.im_tg, '') AS group_name
    FROM ms_prs r
    LEFT JOIN sprim i ON i.kd_im = r.kd_im
    LEFT JOIN sprtg g ON g.kd_tg = i.kd_tg
    WHERE r.kd_prs = ? AND (r.pr_dl IS NULL OR r.pr_dl != '1')
    ORDER BY $orderBy
");
$stmt->execute([$kd_prs]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/pricelist.html');
$template = strtr($template, [
    '{$tr_title}'       => mb_strtoupper(tr($L, 'Price List'), 'UTF-8'),
    '{$tr_partno}'      => tr($L, 'Part #'),
    '{$tr_description}' => tr($L, 'Description'),
    '{$tr_price}'       => tr($L, 'Price'),
    '{$tr_items}'       => tr($L, 'Items'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Price List ' . htmlspecialchars($list['im_prs']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

// Заголовок отчёта — просто название прайс-листа (im_prs), без клиента:
// хотя прайс-лист может быть привязан к клиенту (kd_ps), в шапке это
// избыточно/сбивает с толку — достаточно даты и сортировки.
$filtersSummary = tr($L, 'Sort') . ': ' . ($sortByGroup ? tr($L, 'By Group') : tr($L, 'By Name'));

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'im_prs' => $list['im_prs'], 'dt_prs' => $list['dt_prs'] ?? '',
    'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$currentGroup = null;
$lineN = 0;
foreach ($lines as $line) {
    if ($sortByGroup && $line['group_name'] !== $currentGroup) {
        $currentGroup = $line['group_name'];
        if ($gen->hasBlock('group_header')) {
            $gen->print('group_header', ['group_name' => $currentGroup ?: '—']);
        }
        $lineN = 0;
    }
    $gen->rowNumber++;
    $gen->print('data', [
        'part_no' => $line['kd_st'] ?: '', 'description' => $line['description'],
        'price' => (float)$line['sm_sp'],
        'rowbg' => $lineN++ % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
}

echo $gen->renderBlock('endReport', ['count' => count($lines)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
