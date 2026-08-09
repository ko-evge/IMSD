<?php
/**
 * Products Register — реестр изделий (spriz), PForm2.
 *
 * mode=short — одна строка на изделие (без компонентов).
 * mode=full  — изделие + под ним состав (ms_izd), как pos_sales_register
 *              short/full — тот же приём (colheads/product/component блоки).
 *
 * Вызывается из Tools → Products → Options → Print Register.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$mode = in_array($_REQUEST['mode'] ?? 'short', ['totals','short','full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$stmt = $conn->query("
    SELECT z.nm_zp, z.kd_im, z.km_iz, z.st_izs, z.sb_izs,
           COALESCE(i.im_tb, '') AS im_iz
    FROM spriz z
    LEFT JOIN sprim i ON i.kd_im = z.kd_im
    WHERE (z.pr_dl IS NULL OR z.pr_dl != '1')
    ORDER BY i.im_tb
");
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/products_register.html');
$template = strtr($template, [
    '{$tr_title}'   => mb_strtoupper(tr($L, 'Products Register'), 'UTF-8'),
    '{$tr_date}'    => tr($L, 'Date'),
    '{$tr_num}'     => tr($L, '#'),
    '{$tr_product}' => tr($L, 'Product'),
    '{$tr_code}'    => tr($L, 'Code'),
    '{$tr_sellprice}' => tr($L, 'Sell Price'),
    '{$tr_cost}'    => tr($L, 'Cost'),
    '{$tr_sell}'    => tr($L, 'Sell'),
    '{$tr_products}' => tr($L, 'Products'),
    '{$tr_complines}' => tr($L, 'Component lines'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($mode === 'short' && $gen->hasBlock('colheads_short')) $gen->onStartPage('colheads_short');
if ($mode === 'full'  && $gen->hasBlock('colheads_full'))  $gen->onStartPage('colheads_full');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Products Register</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'today' => date('Y-m-d'),
]);

$compCount = 0;
// Порядковый номер — только у изделий, компоненты его не сдвигают (не
// используем общий $gen->rowNumber для обоих, иначе нумерация изделий
// съезжала бы на количество строк компонентов предыдущих изделий).
$seq = 0;

// Зебра — чередование фона по чётности порядкового номера строки (не по
// значению данных), обычный приём читаемости длинных таблиц.
$zebra = fn(int $n) => $n % 2 === 0 ? '#f5f6fa' : '#ffffff';

if ($mode === 'short') {
    echo $gen->renderBlock('colheads_short', []);
    foreach ($products as $p) {
        $seq++;
        $gen->print('product_short', [
            'seq' => $seq, 'im_iz' => $p['im_iz'], 'km_iz' => $p['km_iz'] ?: '',
            'st_izs' => (float)$p['st_izs'], 'sb_izs' => (float)$p['sb_izs'],
            'rowbg' => $zebra($seq),
        ]);
    }
} elseif ($mode === 'full') {
    echo $gen->renderBlock('colheads_full', []);

    // Компоненты ВСЕХ изделий одним запросом (WHERE nm_zpi IN (...)) вместо
    // отдельного SELECT на каждое изделие внутри цикла — группировка по
    // изделию в PHP, порядок внутри группы сохраняется сортировкой в SQL.
    $compsByProduct = [];
    if ($products) {
        $productIds = array_column($products, 'nm_zp');
        $ph = implode(',', array_fill(0, count($productIds), '?'));
        $compStmt = $conn->prepare("
            SELECT c.nm_zpi, c.kl_iz, c.st_izs, COALESCE(i.im_tb, '') AS nm_im, COALESCE(i.kd_st, '') AS kd_st
            FROM ms_izd c
            LEFT JOIN sprim i ON i.kd_im = c.kd_im
            WHERE c.nm_zpi IN ($ph) AND (c.pr_dl IS NULL OR c.pr_dl != '1')
            ORDER BY c.nm_zpi, i.im_tb
        ");
        $compStmt->execute($productIds);
        foreach ($compStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $compsByProduct[(int)$c['nm_zpi']][] = $c;
        }
    }

    foreach ($products as $p) {
        $seq++;
        $gen->print('product_full', [
            'seq' => $seq, 'im_iz' => $p['im_iz'], 'km_iz' => $p['km_iz'] ?: '',
            'st_izs' => (float)$p['st_izs'], 'sb_izs' => (float)$p['sb_izs'],
        ]);

        $compSeq = 0;
        foreach ($compsByProduct[(int)$p['nm_zp']] ?? [] as $c) {
            $compSeq++;
            $gen->print('component_row', [
                'comp_seq' => $compSeq, 'comp_name' => $c['nm_im'], 'comp_code' => $c['kd_st'],
                'comp_qty'  => (float)$c['kl_iz'], 'comp_cost' => (float)$c['kl_iz'] * (float)$c['st_izs'],
                'rowbg' => $zebra($compSeq),
            ]);
            $compCount++;
        }
    }
}

if ($mode === 'full') {
    echo $gen->renderBlock('endReport_full', ['count' => count($products), 'comp_count' => $compCount]);
} else {
    echo $gen->renderBlock('endReport_short', ['count' => count($products)]);
}
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
