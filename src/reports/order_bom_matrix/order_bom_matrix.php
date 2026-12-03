<?php
/**
 * Order Cost Report — разложение заказа/проекта (kd_op=4) по компонентам.
 *
 * Раньше был матрицей (строки=компоненты, колонки=изделия заказа) — та же
 * проблема масштабирования, что была у reports/workshop_cost_matrix: заказ
 * на 30-50 позиций дал бы 30-50 колонок, не влезающих на лист. Теперь растёт
 * ВНИЗ, тем же способом:
 *   - основной список: Component | Needed | In Stock | To Order | Price | Cost
 *     (просуммировано по всему заказу, одна строка на товар — группировка по
 *     kd_im+kd_st, НЕ по партии, см. комментарий в группировке ниже);
 *   - для каждой строки, если запрошено, вложенный под-блок "used in" —
 *     в какие изделия заказа и сколько этого компонента нужно (onSub()).
 *
 * В отличие от workshop_cost_matrix это отчёт ПЛАНИРОВАНИЯ, не факта
 * производства — нет понятия "реально забрали" (kd_iz/ownCost не при делах,
 * ничего ещё не списано со склада), только "нужно по рецепту" (needed) и
 * остаток на складе (in stock) → сколько докупить/произвести (to order).
 *
 * Параметры (sysprn_params, kd_prn=10055):
 *   completeness — 'summary' (по умолчанию) | 'full' (под-блок "used in" на
 *     каждую строку).
 *   kd_im — точечная проверка ОДНОГО компонента.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_zpd       = (int)($_REQUEST['nm_zpd'] ?? 0);
$nm_zak       = $_REQUEST['nm_zak'] ?? '';
$nm_sk        = (int)($_REQUEST['nm_sk'] ?? 0);
$completeness = $_REQUEST['completeness'] ?? 'summary';
$kdImFilter   = (int)($_REQUEST['kd_im'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

if ($nm_zpd) {
    $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zp = ?");
    $stmt->execute([$nm_zpd]);
} elseif ($nm_zak) {
    $stmt = $conn->prepare("SELECT * FROM ms_dok WHERE nm_zak = ? AND kd_op = '4' ORDER BY dt_dk DESC LIMIT 1");
    $stmt->execute([$nm_zak]);
} else {
    report_fail(400, 'nm_zpd or nm_zak required');
}
$dok = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$dok) report_fail(404, 'Order not found');
$nm_zpd = (int)$dok['nm_zp'];
if (!$nm_sk) $nm_sk = (int)($dok['nm_sk'] ?? 0);

$psStmt = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?");
$psStmt->execute([$dok['kd_ps'] ?? 0]);
$companyName = $psStmt->fetchColumn() ?: '';

// Позиции заказа (изделия) — обычные строки ms_opr документа kd_op=4.
$stmt = $conn->prepare("
    SELECT o.nm_zp, o.kd_im, o.kol_op,
           COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "o.kd_im") . ") AS nm_im
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (empty($products)) die('No items in order');

// nm_zp строки заказа => имя, для подписи в под-блоке "used in".
$productNameByLine = [];
foreach ($products as $p) $productNameByLine[(int)$p['nm_zp']] = $p['nm_im'];

// Для каждого изделия заказа — найти его BOM (spriz→ms_izd), если это
// изделие с рецептом; если нет (сырой товар без BOM) — сам товар как
// единственный "компонент" себя самого (как и в старой матрице).
$assemblyByOrderLine = []; // nm_zp строки заказа => nm_zpi (рецепт в spriz), null если сырой товар
foreach ($products as $p) {
    $iz = $conn->prepare("SELECT nm_zp FROM spriz WHERE kd_im = ? AND (pr_dl IS NULL OR pr_dl != '1') LIMIT 1");
    $iz->execute([(int)$p['kd_im']]);
    $izRow = $iz->fetch(PDO::FETCH_ASSOC);
    $assemblyByOrderLine[(int)$p['nm_zp']] = $izRow ? (int)$izRow['nm_zp'] : null;
}

// Группировка по товару (kd_im+kd_st), НЕ по партии — тот же принцип, что и
// в workshop_cost_matrix: цель найти общие компоненты между изделиями заказа,
// а не различать партии склада (для заказа-планирования партии ещё не выбраны).
$groups = []; // "kd_im|kd_st" => ['kd_im'=>, 'nm_im'=>, 'kd_st'=>, 'needed'=>0]
function addNeed(array &$groups, int $kdIm, ?string $kdSt, string $nmIm, float $qty, int $orderLineNmZp): void
{
    $key = $kdIm . '|' . ($kdSt ?? '');
    if (!isset($groups[$key])) {
        $groups[$key] = ['kd_im' => $kdIm, 'kd_st' => $kdSt, 'nm_im' => $nmIm, 'needed' => 0.0, 'byProduct' => []];
    }
    $groups[$key]['needed'] += $qty;
    $groups[$key]['byProduct'][$orderLineNmZp] = ($groups[$key]['byProduct'][$orderLineNmZp] ?? 0) + $qty;
}

foreach ($products as $p) {
    $orderLine = (int)$p['nm_zp'];
    $qty       = (float)$p['kol_op'];
    $nmZpi     = $assemblyByOrderLine[$orderLine];

    if ($nmZpi !== null) {
        $comps = $conn->prepare("
            SELECT c.kd_im, c.kd_st, c.kl_iz, COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "c.kd_im") . ") AS nm_im
            FROM ms_izd c LEFT JOIN sprim i ON i.kd_im = c.kd_im
            WHERE c.nm_zpi = ? AND (c.pr_dl IS NULL OR c.pr_dl != '1')
        ");
        $comps->execute([$nmZpi]);
        foreach ($comps->fetchAll(PDO::FETCH_ASSOC) as $c) {
            addNeed($groups, (int)$c['kd_im'], $c['kd_st'], $c['nm_im'], round((float)$c['kl_iz'] * $qty, 4), $orderLine);
        }
    } else {
        // Сырой товар без BOM — сам себе компонент.
        addNeed($groups, (int)$p['kd_im'], null, $p['nm_im'], $qty, $orderLine);
    }
}

if ($kdImFilter > 0) {
    $groups = array_filter($groups, fn($g) => $g['kd_im'] === $kdImFilter);
    $completeness = 'full';
}

// Остатки и средняя цена компонентов на складе (как в старой матрице).
$stockQty = [];
$compPrice = [];
if (!empty($groups)) {
    $ids = implode(',', array_unique(array_map(fn($g) => $g['kd_im'], $groups)));
    $where = "kd_im IN ($ids) AND kol_tk > 0 AND (pr_dl IS NULL OR pr_dl != '1')";
    if ($nm_sk) $where .= " AND nm_sk = $nm_sk";
    foreach ($conn->query("SELECT kd_im, SUM(kol_tk) AS qty, AVG(sm_tk) AS price FROM ms_skl WHERE $where GROUP BY kd_im")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $stockQty[(int)$r['kd_im']]  = round((float)$r['qty'], 4);
        $compPrice[(int)$r['kd_im']] = (float)$r['price'];
    }
}

// Разбивка "used in" — сколько компонента нужно на КАЖДОЕ изделие заказа,
// включая те, что этот компонент вообще не используют (0 — видно явно, "его
// там не может быть" пропускаем только если по всем изделиям 0, см. ниже).
function usedInRows(array $group, array $products, array $productNameByLine): array
{
    $out = [];
    foreach ($products as $p) {
        $nmZp = (int)$p['nm_zp'];
        $need = $group['byProduct'][$nmZp] ?? 0.0;
        if ($need <= 0) continue; // не входит в рецепт этого изделия — "его там не может быть"
        $out[] = [
            'used_in_product' => $productNameByLine[$nmZp] ?? ('#' . $nmZp),
            'used_in_needed'  => $need,
        ];
    }
    return $out;
}

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/order_bom_matrix.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Order Cost Report'), 'UTF-8'),
    '{$tr_ordernum}' => tr($L, 'Order #'),
    '{$tr_date}'     => tr($L, 'Date'),
    '{$tr_company}'  => tr($L, 'Company'),
    '{$tr_products}' => tr($L, 'Products in this order'),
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
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if (in_array('colheads', $gen->getBlockNames())) $gen->onStartPage('colheads');

if ($completeness === 'full') {
    $gen->onSub('data', '', 'subdata', function ($vars) use ($groups, $products, $productNameByLine) {
        $key = $vars['__groupkey__'] ?? null;
        return isset($groups[$key]) ? usedInRows($groups[$key], $products, $productNameByLine) : [];
    });
}

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Order Cost Report ' . htmlspecialchars($dok['nm_zak'] ?: $dok['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $dok['nm_zak'] ?: $dok['kd_dk'], 'doc_date' => $dok['dt_dk'], 'company' => $companyName,
]);

echo $gen->renderBlock('products_colheads', []);
foreach ($products as $p) {
    $gen->print('products_data', [
        'prod_name' => $p['nm_im'],
        'prod_qty'  => (float)$p['kol_op'],
    ]);
}

echo $gen->renderBlock('colheads', []);

$rowNum = 0;
foreach ($groups as $key => $g) {
    $rowNum++;
    $gen->rowNumber = $rowNum;
    $stock   = $stockQty[$g['kd_im']] ?? 0;
    $price   = $compPrice[$g['kd_im']] ?? 0;
    $toOrder = max(0, $g['needed'] - $stock);
    $gen->print('data', [
        '__groupkey__' => $key,
        'component'    => $g['nm_im'] . ($g['kd_st'] ? ' (' . $g['kd_st'] . ')' : ''),
        'needed'       => $g['needed'],
        'in_stock'     => $stock,
        'to_order'      => $toOrder,
        // Стоимость нехватки — отдельно от 'cost' (полной стоимости всего
        // needed). Складывать в футере сырое количество 'to_order' по всем
        // строкам бессмысленно (разные компоненты — разные единицы
        // измерения), поэтому в итоге суммируется именно стоимость дефицита
        // (см. {$to_order_cost:SUM(1)} — скрытый accumulator в шаблоне,
        // не показывается построчно, только в TO ORDER (cost) внизу).
        'to_order_cost' => round($toOrder * $price, 4),
        'cost'          => round($g['needed'] * $price, 4),
        'rowbg'        => $rowNum % 2 === 0 ? 'background-color:#f7f7f7;' : '',
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
