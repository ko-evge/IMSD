<?php
/**
 * Project Cost Report — разложение проекта (ms_prj/ms_prjp) по компонентам.
 *
 * Адаптация reports/order_bom_matrix для Projects (F4). Отличия от Orders:
 *  - строки берутся из ms_prjp, а не ms_opr — нет ms_dok, есть ms_prj (шапка:
 *    dt_dks/dt_dke вместо одной даты, нет компании/kd_ps);
 *  - "needed" считается от ОСТАТКА (kl_zk - kl_sk), а не от полного плана —
 *    то, что уже сделано (kl_sk), компонентов больше не требует (та же
 *    формула, что в database/projects.php::get_project_components);
 *  - позиции без спецификации (spriz) пропускаются целиком (в отличие от
 *    Orders, где сырой товар без BOM подставляется сам себе как компонент) —
 *    так же, как в get_project_components (комментарий "нет спецификации —
 *    пропускаем").
 *
 * Группировка компонентов — по kd_im (без kd_st: остаток проекта считается
 * по товару, партии здесь ещё не при делах, склад один общий пул).
 *
 * Режимы вызова (кнопка "Cost Report" стоит и на списке проектов, и на
 * карточке одного проекта — см. ProjectsDialog.js):
 *  - nm_prj задан  — один проект (как раньше);
 *  - nm_prj пустой — ВСЕ открытые проекты разом (все ms_prjp с остатком по
 *    всем незакрытым ms_prj), название позиции в шапке/used-in дополняется
 *    номером проекта, иначе "Product A" из двух разных проектов было бы не
 *    различить в списке "Products".
 *
 * Параметры: completeness ('summary'|'full'), kd_im (точечная проверка —
 * форсирует full, см. ниже).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_prj       = trim($_REQUEST['nm_prj'] ?? '');
$completeness = $_REQUEST['completeness'] ?? 'summary';
$kdImFilter   = (int)($_REQUEST['kd_im'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$allProjects = ($nm_prj === '');

if (!$allProjects) {
    $stmt = $conn->prepare("SELECT * FROM ms_prj WHERE nm_prj = ?");
    $stmt->execute([$nm_prj]);
    $prj = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$prj) report_fail(404, 'Project not found');

    // Открытые позиции проекта — только то, что ещё осталось сделать (remaining > 0),
    // как в get_project_components (уже сделанное новых компонентов не требует).
    $stmt = $conn->prepare("
        SELECT l.nm_zp, l.kd_im, l.kl_zk, l.kl_sk, ROUND(l.kl_zk - l.kl_sk, 4) AS remaining,
               COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "l.kd_im") . ") AS nm_im
        FROM ms_prjp l
        LEFT JOIN sprim i ON i.kd_im = l.kd_im
        WHERE l.nm_prj = ? AND (l.pr_dl IS NULL OR l.pr_dl != '1') AND (l.kl_zk - l.kl_sk) > 0.0001
        ORDER BY l.nm_zp
    ");
    $stmt->execute([$nm_prj]);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($products)) die('No open positions in project');
} else {
    // Все открытые позиции всех незакрытых проектов сразу.
    $stmt = $conn->query("
        SELECT l.nm_zp, l.nm_prj, l.kd_im, l.kl_zk, l.kl_sk, ROUND(l.kl_zk - l.kl_sk, 4) AS remaining,
               " . sql_cat($conn, "COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "l.kd_im") . ")", "' (Prj #'", "l.nm_prj", "')'") . " AS nm_im
        FROM ms_prjp l
        JOIN ms_prj p ON p.nm_prj = l.nm_prj
        LEFT JOIN sprim i ON i.kd_im = l.kd_im
        WHERE (l.pr_dl IS NULL OR l.pr_dl != '1') AND (p.pr_dl IS NULL OR p.pr_dl != '1')
          AND p.st_prj = '1' AND (l.kl_zk - l.kl_sk) > 0.0001
        ORDER BY l.nm_prj, l.nm_zp
    ");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($products)) die('No open positions in any project');
}

$productNameByLine = [];
foreach ($products as $p) $productNameByLine[(int)$p['nm_zp']] = $p['nm_im'];

// BOM каждой позиции; позиции без spriz пропускаются (see docblock).
$assemblyByLine = [];
foreach ($products as $p) {
    $iz = $conn->prepare("SELECT nm_zp FROM spriz WHERE kd_im = ? AND (pr_dl IS NULL OR pr_dl != '1') LIMIT 1");
    $iz->execute([(int)$p['kd_im']]);
    $izRow = $iz->fetch(PDO::FETCH_ASSOC);
    $assemblyByLine[(int)$p['nm_zp']] = $izRow ? (int)$izRow['nm_zp'] : null;
}

// Группировка по товару (kd_im) — общий складской пул, партии не различаем.
$groups = []; // kd_im => ['kd_im'=>, 'nm_im'=>, 'needed'=>, 'byProduct'=>]
function addNeed(array &$groups, int $kdIm, string $nmIm, float $qty, int $lineNmZp): void
{
    if (!isset($groups[$kdIm])) {
        $groups[$kdIm] = ['kd_im' => $kdIm, 'nm_im' => $nmIm, 'needed' => 0.0, 'byProduct' => []];
    }
    $groups[$kdIm]['needed'] += $qty;
    $groups[$kdIm]['byProduct'][$lineNmZp] = ($groups[$kdIm]['byProduct'][$lineNmZp] ?? 0) + $qty;
}

foreach ($products as $p) {
    $line  = (int)$p['nm_zp'];
    $qty   = (float)$p['remaining'];
    $nmZpi = $assemblyByLine[$line];
    if ($nmZpi === null) continue; // без BOM — пропускаем целиком

    $comps = $conn->prepare("
        SELECT c.kd_im, c.kl_iz, COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "c.kd_im") . ") AS nm_im
        FROM ms_izd c LEFT JOIN sprim i ON i.kd_im = c.kd_im
        WHERE c.nm_zpi = ? AND (c.pr_dl IS NULL OR c.pr_dl != '1')
    ");
    $comps->execute([$nmZpi]);
    foreach ($comps->fetchAll(PDO::FETCH_ASSOC) as $c) {
        addNeed($groups, (int)$c['kd_im'], $c['nm_im'], round((float)$c['kl_iz'] * $qty, 4), $line);
    }
}

if (empty($groups)) die('No components (all positions without BOM)');

if ($kdImFilter > 0) {
    $groups = array_filter($groups, fn($g) => $g['kd_im'] === $kdImFilter);
    $completeness = 'full';
}

// Остатки и средняя цена компонентов на складе.
$stockQty = [];
$compPrice = [];
if (!empty($groups)) {
    $ids = implode(',', array_unique(array_map(fn($g) => $g['kd_im'], $groups)));
    foreach ($conn->query("SELECT kd_im, SUM(kol_tk) AS qty, AVG(sm_tk) AS price FROM ms_skl WHERE kd_im IN ($ids) AND kol_tk > 0 AND (pr_dl IS NULL OR pr_dl != '1') GROUP BY kd_im")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $stockQty[(int)$r['kd_im']]  = round((float)$r['qty'], 4);
        $compPrice[(int)$r['kd_im']] = (float)$r['price'];
    }
}

function usedInRows(array $group, array $products, array $productNameByLine): array
{
    $out = [];
    foreach ($products as $p) {
        $nmZp = (int)$p['nm_zp'];
        $need = $group['byProduct'][$nmZp] ?? 0.0;
        if ($need <= 0) continue;
        $out[] = [
            'used_in_product' => $productNameByLine[$nmZp] ?? ('#' . $nmZp),
            'used_in_needed'  => $need,
        ];
    }
    return $out;
}

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/project_cost_report.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Project Cost Report'), 'UTF-8'),
    '{$tr_projnum}'  => tr($L, 'Project #'),
    '{$tr_start}'    => tr($L, 'Start'),
    '{$tr_end}'      => tr($L, 'End'),
    '{$tr_products}' => tr($L, 'Products (remaining to make)'),
    '{$tr_qty}'      => tr($L, 'Qty'),
    '{$tr_num}'      => tr($L, '#'),
    '{$tr_component}'=> tr($L, 'Component'),
    '{$tr_needed}'   => tr($L, 'Needed'),
    '{$tr_instock}'  => tr($L, 'In Stock'),
    '{$tr_toorder}'  => tr($L, 'To Order'),
    '{$tr_cost}'     => tr($L, 'Cost'),
    '{$tr_totalcost}'=> mb_strtoupper(tr($L, 'TOTAL COST (all needed)'), 'UTF-8'),
    '{$tr_toordercost}' => mb_strtoupper(tr($L, 'TO ORDER (cost of shortage)'), 'UTF-8'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if (in_array('colheads', $gen->getBlockNames())) $gen->onStartPage('colheads');

if ($completeness === 'full') {
    $gen->onSub('data', '', 'subdata', function ($vars) use ($groups, $products, $productNameByLine) {
        $key = $vars['__groupkey__'] ?? null;
        return isset($groups[$key]) ? usedInRows($groups[$key], $products, $productNameByLine) : [];
    });
}

$titleNum = $allProjects ? 'ALL' : $nm_prj;
echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Project Cost Report ' . htmlspecialchars($titleNum) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $allProjects ? tr($L, 'All open projects') : $nm_prj,
    'dt_start'   => $allProjects ? '' : $prj['dt_dks'],
    'dt_end'     => $allProjects ? '' : ($prj['dt_dke'] ?: ''),
]);

echo $gen->renderBlock('products_colheads', []);
foreach ($products as $p) {
    $gen->print('products_data', [
        'prod_name' => $p['nm_im'],
        'prod_qty'  => (float)$p['remaining'],
    ]);
}

echo $gen->renderBlock('colheads', []);

// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

$rowNum = 0;
$totalGroups = count($groups);
foreach ($groups as $key => $g) {
    $rowNum++;
    $gen->rowNumber = $rowNum;
    $stock   = $stockQty[$g['kd_im']] ?? 0;
    $price   = $compPrice[$g['kd_im']] ?? 0;
    $toOrder = max(0, $g['needed'] - $stock);
    $gen->print('data', [
        '__groupkey__' => $key,
        'component'    => $g['nm_im'],
        'needed'       => $g['needed'],
        'in_stock'     => $stock,
        'to_order'      => $toOrder,
        'to_order_cost' => round($toOrder * $price, 4),
        'cost'          => round($g['needed'] * $price, 4),
        'rowbg'        => $rowNum % 2 === 0 ? 'background-color:#f7f7f7;' : '',
    ]);
    if ($rowNum % 20 === 0) report_progress_tick($rowNum, $totalGroups);
}
report_progress_done();

echo $gen->renderBlock('endReport', []);
echo $gen->endDocument();
echo '</div></body></html>';
