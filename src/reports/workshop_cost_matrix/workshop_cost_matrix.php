<?php
/**
 * Workshop Cost Report — себестоимость изделий документа производства
 * (kd_op=7, pr_ch=71), разбор по компонентам.
 *
 * Раньше был матрицей (строки=компоненты, колонки=изделия) — не масштабируется:
 * party-заказ ресторана на 30-50 изделий дал бы 30-50 колонок, что не влезает
 * ни на один лист. Теперь отчёт растёт ВНИЗ, а не вширь:
 *   - основной список: Component | Qty | Price | Cost (просуммировано по всему
 *     документу, одна строка на партию — см. группировку ниже);
 *   - для каждой строки, если запрошено, вложенный под-блок "used in" —
 *     в какие изделия и сколько этого компонента ушло (onSub(), тот же
 *     механизм, что и в reports/location для локаций).
 *
 * Параметры (sysprn_params, kd_prn=10058):
 *   completeness — 'summary' (по умолчанию, без под-блоков) | 'full' (под-блок
 *     на каждую строку — тяжело при большом документе, только когда реально нужно).
 *   kd_im — точечная проверка ОДНОГО компонента: если задан, список сжимается
 *     до одной строки (это изделие) и всегда показывает под-блок целиком,
 *     независимо от completeness — не нужно печатать весь документ, чтобы
 *     проверить один ингредиент.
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
$completeness = $_REQUEST['completeness'] ?? 'summary';
$kdImFilter   = (int)($_REQUEST['kd_im'] ?? 0);
if (!$nm_zpd) report_fail(400, 'nm_zpd required');

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->prepare("
    SELECT d.kd_dk, d.dt_dk, d.text, COALESCE(sk.im_sk, '') AS warehouse
    FROM ms_dok d LEFT JOIN sprsk sk ON sk.nm_sk = d.nm_sk
    WHERE d.nm_zp = ?
");
$stmt->execute([$nm_zpd]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc) report_fail(404, 'Document not found');

$stmt = $conn->prepare("
    SELECT o.nm_zp, o.pr_op, o.kd_im, o.kd_st, o.kol_op, o.sm_op, o.sm_op1, o.kd_iz, o.nm_zps,
           COALESCE(i.im_tb, " . sql_cat($conn, "'Item #'", "o.kd_im") . ") AS nm_im
    FROM ms_opr o
    LEFT JOIN sprim i ON i.kd_im = o.kd_im
    WHERE o.nm_zpd = ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND NOT (o.pr_op = '-' AND o.kd_st IN ('Delete', 'Not found'))
    ORDER BY o.nm_zp
");
$stmt->execute([$nm_zpd]);
$lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

$products   = array_values(array_filter($lines, fn($l) => $l['pr_op'] === '+'));
$components = array_values(array_filter($lines, fn($l) => $l['pr_op'] === '-'));
if (empty($products)) die('No produced (+) lines in this document');

$totalQty = array_sum(array_map(fn($p) => (float)$p['kol_op'], $products));

$chargesStmt = $conn->prepare("
    SELECT COALESCE(SUM(sm_op), 0) FROM ms_sum
    WHERE nm_zpd = ? AND pr_sum = 0 AND (pr_dl IS NULL OR pr_dl != '1')
");
$chargesStmt->execute([$nm_zpd]);
$charges = (float)$chargesStmt->fetchColumn();

// nm_zp изделия => имя, для подписи в под-блоке "used in".
$productNameByLine = [];
foreach ($products as $p) $productNameByLine[(int)$p['nm_zp']] = $p['nm_im'];

// "Нужно было" (по рецепту BOM) отличается от "забрали" (реально списано,
// см. usedInRows ниже, kol_op из ms_opr) — при нехватке на складе система не
// блокирует, а просто списывает сколько было (см. [[core_principle_no_blocking]]),
// поэтому эти две цифры могут не совпадать. "Нужно" = kl_iz (BOM ratio) ×
// количество произведённого изделия. Изделие без этого компонента в рецепте
// (напр. BOARD 002 без данного ингредиента) — "нужно" = 0, ровно как и "забрали".
$productKdIms = array_values(array_unique(array_map(fn($p) => (int)$p['kd_im'], $products)));
$assemblyByProductKdIm = []; // kd_im изделия => nm_zpi (рецепт в spriz)
if ($productKdIms) {
    $ph = implode(',', array_fill(0, count($productKdIms), '?'));
    $stmt = $conn->prepare("SELECT kd_im, nm_zp FROM spriz WHERE kd_im IN ($ph)");
    $stmt->execute($productKdIms);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $assemblyByProductKdIm[(int)$r['kd_im']] = (int)$r['nm_zp'];
}
$bomRatio = []; // "nm_zpi|kd_im|kd_st" => kl_iz
$assemblyIds = array_values(array_unique($assemblyByProductKdIm));
if ($assemblyIds) {
    $ph = implode(',', array_fill(0, count($assemblyIds), '?'));
    $stmt = $conn->prepare("
        SELECT nm_zpi, kd_im, kd_st, kl_iz FROM ms_izd
        WHERE nm_zpi IN ($ph) AND (pr_dl IS NULL OR pr_dl != '1')
    ");
    $stmt->execute($assemblyIds);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $bomRatio[$r['nm_zpi'] . '|' . $r['kd_im'] . '|' . ($r['kd_st'] ?? '')] = (float)$r['kl_iz'];
    }
}

// Для компонента (kd_im/kd_st) и изделия — сколько нужно было по рецепту.
function neededQty(array $product, int $compKdIm, ?string $compKdSt, array $assemblyByProductKdIm, array $bomRatio): float
{
    $nmZpi = $assemblyByProductKdIm[(int)$product['kd_im']] ?? null;
    if ($nmZpi === null) return 0.0;
    $ratio = $bomRatio[$nmZpi . '|' . $compKdIm . '|' . ($compKdSt ?? '')] ?? 0.0;
    return $ratio * (float)$product['kol_op'];
}

// Группировка по ТОВАРУ (kd_im+kd_st), НЕ по конкретной партии (nm_zps).
// В отличие от DokStoDialog._groupByComponent (UI-таблица документа, где
// важно различать, с какой партии реально списано) — здесь цель показать,
// используется ли ингредиент в нескольких изделиях. Один и тот же товар
// почти наверняка лежит в РАЗНЫХ партиях склада (при реальном ассортименте
// на 30-50 блюд это обычное дело), и expand_bom может выбрать РАЗНЫЕ nm_zps
// для разных изделий даже для одного и того же товара — группировка по
// nm_zps тогда считала бы их разными строками, и общие компоненты между
// изделиями попросту не находились бы. Цена партий может отличаться —
// показываем средневзвешенную (cost/qty), а не цену первой попавшейся партии.
$groups = [];
foreach ($components as $c) {
    $key = $c['kd_im'] . '|' . ($c['kd_st'] ?? '');
    if (!isset($groups[$key])) {
        $groups[$key] = [
            'kd_im' => (int)$c['kd_im'], 'nm_im' => $c['nm_im'], 'kd_st' => $c['kd_st'],
            'qty' => 0.0, 'cost' => 0.0, 'rows' => [],
        ];
    }
    $groups[$key]['cost'] += round((float)$c['kol_op'] * (float)$c['sm_op1'], 4);
    $groups[$key]['qty'] += (float)$c['kol_op'];
    $groups[$key]['rows'][] = $c;
}

if ($kdImFilter > 0) {
    $groups = array_filter($groups, fn($g) => $g['kd_im'] === $kdImFilter);
    $completeness = 'full'; // точечная проверка — всегда с разбивкой по изделиям
}

// Для каждой группы — разбивка "used in" по ВСЕМ изделиям документа, включая
// те, что этот конкретный компонент вообще не используют (0/0 — видно явно,
// а не пропущено, чтобы разбивка читалась как полная матрица, просто
// построчно, а не колонками). Компонент привязан к изделию через kd_iz —
// вся его стоимость туда; не привязан (ручной Consume) — общий пул,
// пропорционально количеству произведённого (как и в calculate_workshop_cost).
function usedInRows(array $group, array $products, array $productNameByLine, float $totalQty, array $assemblyByProductKdIm, array $bomRatio): array
{
    // Инициализируем нулём КАЖДОЕ изделие документа — иначе изделие, которое
    // не использует этот компонент, просто не появится в списке. "needed"
    // (по BOM) считается сразу для всех, независимо от того, что реально
    // списано — см. neededQty().
    $byProduct = [];
    foreach ($products as $p) {
        $byProduct[(int)$p['nm_zp']] = [
            'qty'    => 0.0,
            'cost'   => 0.0,
            'needed' => neededQty($p, $group['kd_im'], $group['kd_st'], $assemblyByProductKdIm, $bomRatio),
        ];
    }

    foreach ($group['rows'] as $c) {
        $rowQty  = (float)$c['kol_op'];
        $rowCost = round($rowQty * (float)$c['sm_op1'], 4);
        $kdIz    = (int)($c['kd_iz'] ?? 0);
        if ($kdIz > 0 && isset($byProduct[$kdIz])) {
            $byProduct[$kdIz]['qty']  += $rowQty;
            $byProduct[$kdIz]['cost'] += $rowCost;
        } else {
            // Не привязан к изделию (ручной Consume) — общий пул документа,
            // делится пропорционально количеству произведённого.
            foreach ($products as $p) {
                $nmZp  = (int)$p['nm_zp'];
                $share = $totalQty > 0 ? (float)$p['kol_op'] / $totalQty : 0;
                $byProduct[$nmZp]['qty']  += $rowQty * $share;
                $byProduct[$nmZp]['cost'] += $rowCost * $share;
            }
        }
    }

    $out = [];
    foreach ($byProduct as $nmZp => $v) {
        // Изделие, в рецепт которого этот компонент вообще не входит (needed=0)
        // и которое по факту тоже ничего не забрало (напр. общий компонент из
        // другого изделия не мог сюда попасть) — не показываем: "его там не
        // может быть". Но если компонент ЕСТЬ в рецепте (needed>0), показываем
        // ВСЕГДА, даже при needed>0 и taken=0 (нехватка на складе — важно видеть).
        if ($v['needed'] <= 0 && $v['qty'] <= 0 && $v['cost'] <= 0) continue;
        $out[] = [
            'used_in_product' => $productNameByLine[$nmZp] ?? ('#' . $nmZp),
            'used_in_needed'  => $v['needed'],
            'used_in_qty'     => $v['qty'],
            'used_in_cost'    => $v['cost'],
        ];
    }
    return $out;
}

// Charges — общий пул документа (не привязан ни к одному компоненту, и не
// участвует в BOM), делится между ВСЕМИ изделиями пропорционально количеству
// произведённого — та же логика, что и unowned-ветка выше. "needed" здесь
// не имеет смысла (Charges — не компонент, не считается по рецепту).
function chargesUsedInRows(float $charges, array $products, array $productNameByLine, float $totalQty): array
{
    $out = [];
    foreach ($products as $p) {
        $nmZp  = (int)$p['nm_zp'];
        $share = $totalQty > 0 ? (float)$p['kol_op'] / $totalQty : 0;
        $out[] = [
            'used_in_product' => $productNameByLine[$nmZp] ?? ('#' . $nmZp),
            'used_in_needed'  => 0,
            'used_in_qty'     => 0,
            'used_in_cost'    => $charges * $share,
        ];
    }
    return $out;
}

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/workshop_cost_matrix.html');
$template = strtr($template, [
    '{$tr_title}'          => mb_strtoupper(tr($L, 'Workshop Cost Report'), 'UTF-8'),
    '{$tr_docnum}'         => tr($L, 'Document #'),
    '{$tr_date}'           => tr($L, 'Date'),
    '{$tr_warehouse}'      => tr($L, 'Warehouse'),
    '{$tr_products_batch}' => tr($L, 'Products in this batch'),
    '{$tr_qty}'            => tr($L, 'Qty'),
    '{$tr_components}'     => tr($L, 'Components'),
    '{$tr_charges}'        => tr($L, 'Charges'),
    '{$tr_unit_cost}'      => tr($L, 'Unit cost'),
    '{$tr_num}'            => tr($L, '#'),
    '{$tr_component}'      => tr($L, 'Component'),
    '{$tr_price}'          => tr($L, 'Price'),
    '{$tr_cost}'           => tr($L, 'Cost'),
    '{$tr_total_cost}'     => mb_strtoupper(tr($L, 'Total Cost'), 'UTF-8'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(0); // один документ — сплошной поток, без принудительных разрывов (2026-07-22, по просьбе пользователя)
if (in_array('colheads', $gen->getBlockNames())) $gen->onStartPage('colheads');

if ($completeness === 'full') {
    // subHdr = '' — заголовок "used in / qty / cost share" не печатаем
    // (компонент сам по себе достаточно ясно вводит разбивку, лишняя
    // подпись только загромождает при 30-50 изделиях в документе).
    $gen->onSub('data', '', 'subdata', function ($vars) use ($groups, $products, $productNameByLine, $totalQty, $charges, $assemblyByProductKdIm, $bomRatio) {
        $key = $vars['__groupkey__'] ?? null;
        if ($key === 'charges') {
            return chargesUsedInRows($charges, $products, $productNameByLine, $totalQty);
        }
        return isset($groups[$key])
            ? usedInRows($groups[$key], $products, $productNameByLine, $totalQty, $assemblyByProductKdIm, $bomRatio)
            : [];
    });
}

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Workshop Cost Report ' . htmlspecialchars($doc['kd_dk']) . '</title>'
   . '<style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'doc_number' => $doc['kd_dk'], 'doc_date' => $doc['dt_dk'], 'warehouse' => $doc['warehouse'],
]);

// Разбивка Unit Cost на составляющие — иначе неясно, как получилась итоговая
// цена изделия (та же путаница, что была с Total Full в workshop_invoice:
// цифра есть, а из чего она сложена — не видно). Логика та же, что и в
// calculate_workshop_cost (database/documents.php): свои компоненты (kd_iz)
// идут в изделие напрямую, неприкреплённые компоненты + Charges — общий пул,
// делится пропорционально количеству произведённого.
$ownComponentCost = []; // nm_zp изделия => стоимость его собственных компонентов
$unownedComponentCost = 0.0;
foreach ($components as $c) {
    $cost = (float)$c['kol_op'] * (float)$c['sm_op1'];
    $kdIz = (int)($c['kd_iz'] ?? 0);
    if ($kdIz > 0 && isset($productNameByLine[$kdIz])) {
        $ownComponentCost[$kdIz] = ($ownComponentCost[$kdIz] ?? 0) + $cost;
    } else {
        $unownedComponentCost += $cost;
    }
}

echo $gen->renderBlock('products_colheads', []);
foreach ($products as $p) {
    $nmZp = (int)$p['nm_zp'];
    $qty  = (float)$p['kol_op'];
    $qtyShare = $totalQty > 0 ? $qty / $totalQty : 0;
    $componentPart = ($ownComponentCost[$nmZp] ?? 0) + $unownedComponentCost * $qtyShare;
    $chargesPart   = $charges * $qtyShare;
    $gen->print('products_data', [
        'prod_name'         => $p['nm_im'],
        'prod_qty'          => $qty,
        'prod_component_cost' => $qty > 0 ? $componentPart / $qty : 0,
        'prod_charges_cost'   => $qty > 0 ? $chargesPart / $qty : 0,
        'prod_unit_cost'    => (float)$p['sm_op'],
    ]);
}

echo $gen->renderBlock('colheads', []);

$rowNum = 0;
foreach ($groups as $key => $g) {
    $rowNum++;
    $gen->rowNumber = $rowNum;
    // Цена — средневзвешенная (cost/qty), не цена первой попавшейся партии:
    // товар может лежать в нескольких партиях по разной цене (см. группировку выше).
    $avgPrice = $g['qty'] > 0 ? $g['cost'] / $g['qty'] : 0;
    $gen->print('data', [
        '__groupkey__' => $key, // не печатается — только для onSub-колбэка выше
        'component'    => $g['nm_im'] . ($g['kd_st'] ? ' (' . $g['kd_st'] . ')' : ''),
        'qty'          => $g['qty'],
        'price'        => $avgPrice,
        'cost'         => $g['cost'],
        'rowbg'        => $rowNum % 2 === 0 ? 'background-color:#f7f7f7;' : '',
    ]);
}

if ($charges > 0 && $kdImFilter === 0) {
    $rowNum++;
    $gen->rowNumber = $rowNum;
    $gen->print('data', [
        '__groupkey__' => 'charges', // спец-ключ для onSub-колбэка выше
        'component'    => tr($L, 'Charges (labor/services)'),
        'qty'          => 0,
        'price'        => 0,
        'cost'         => $charges,
        'rowbg'        => $rowNum % 2 === 0 ? 'background-color:#f7f7f7;' : '',
    ]);
}

// Изделие могло быть добавлено без разворота BOM (напр. кнопкой Project —
// см. DokStoDialog._onProject, добавляет только "+" строку без компонентов)
// — список тогда пуст не из-за ошибки, а потому что компоненты просто не
// были списаны. Явно объясняем, а не оставляем таблицу молча пустой.
if (empty($groups) && $charges <= 0) {
    $gen->print('data', [
        'component' => tr($L, 'No components consumed for this batch'),
        'qty'       => 0,
        'price'     => 0,
        'cost'      => 0,
        'rowbg'     => '',
    ]);
}

echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
