<?php
/**
 * Service Report — сводка/реестр по услугам за период (ms_sum, pr_sum=0 —
 * см. [[ms_sum_business_logic]]: pr_sum=0 Services, доп. сумма к документу).
 *
 * Поля — как в форме ввода услуги (SumsDialog.js): Service (kd_sm → sprsm),
 * Amount (sm_op). Компания/дата/номер документа — из шапки документа
 * (ms_dok), к которому привязана услуга, не вводятся на самой строке.
 *
 * mode=short — только суммы по услугам (одна строка на kd_sm).
 * mode=full  — под каждой услугой раскрываются документы, давшие эту
 *              сумму (дата, номер, компания, сумма), сортировка — по
 *              услугам (не по документам).
 *
 * Параметры: date_from, date_to (ОБЯЗАТЕЛЬНЫ), kd_sm (услуга, опционально),
 * mode=short|full.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../report_pagination_config.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? date('Y-m-01');
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$kd_sm     = (int)($_REQUEST['kd_sm'] ?? 0);
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$where = "s.pr_sum = 0 AND d.st_dk = '0' AND (s.pr_dl IS NULL OR s.pr_dl != '1') AND d.dt_dk BETWEEN ? AND ?";
$params = [$date_from, $date_to];
if ($kd_sm) { $where .= " AND s.kd_sm = ?"; $params[] = $kd_sm; }

$stmt = $conn->prepare("
    SELECT s.kd_sm, COALESCE(sm.im_sm, 'Service') AS service_name,
           d.kd_dk, d.dt_dk, s.sm_op, COALESCE(ps.im_ps, '') AS ps_name
    FROM ms_sum s
    JOIN ms_dok d ON d.nm_zp = s.nm_zpd
    LEFT JOIN sprsm sm ON sm.kd_sm = s.kd_sm
    LEFT JOIN sprps ps ON ps.kd_ps = d.kd_ps
    WHERE $where
    ORDER BY sm.im_sm, d.dt_dk, d.kd_dk
");
$stmt->execute($params);
$allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Группировка по услуге (не по документу) — общая сортировка по услугам.
$services = [];
foreach ($allRows as $r) {
    $key = $r['service_name'];
    if (!isset($services[$key])) $services[$key] = [];
    $services[$key][] = $r;
}

$filterParts = [];
if ($kd_sm) {
    $s = $conn->prepare("SELECT im_sm FROM sprsm WHERE kd_sm = ?"); $s->execute([$kd_sm]);
    $filterParts[] = tr($L, 'Service') . ': ' . ($s->fetchColumn() ?: "#$kd_sm");
}
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/service_report.html');
$template = strtr($template, [
    '>SERVICE REPORT<' => '>' . mb_strtoupper(tr($L, 'Service Report'), 'UTF-8') . '<',
    '>#</td>'          => '>' . tr($L, '#') . '</td>',
    '>Service</td>'    => '>' . tr($L, 'Service') . '</td>',
    '>Amount</td>'     => '>' . tr($L, 'Amount') . '</td>',
    '>Grand Total:<'   => '>' . tr($L, 'Grand Total') . ':<',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
$gen->setPageSize(REGISTER_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Service Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);

$grandTotal = 0.0;
$lineN = 0;
foreach ($services as $serviceName => $lines) {
    $serviceTotal = 0.0;
    foreach ($lines as $l) { $serviceTotal += (float)$l['sm_op']; }

    $gen->rowNumber++;
    $gen->print('data', [
        'n' => ++$lineN, 'service_name' => $serviceName, 'amount' => round($serviceTotal, 2),
        'rowbg' => ($lineN - 1) % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);
    $grandTotal += $serviceTotal;

    if ($mode === 'full') {
        foreach ($lines as $l) {
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $l['dt_dk'] . '  ' . $l['kd_dk'] . ($l['ps_name'] !== '' ? '  ' . $l['ps_name'] : ''),
                'amount' => round((float)$l['sm_op'], 2),
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}

echo $gen->renderBlock('endReport', ['total' => round($grandTotal, 2)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
