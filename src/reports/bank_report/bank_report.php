<?php
/**
 * Bank Report — обороты + сальдо по банкам/кассам за период.
 * Группировка по sprka (касса/банк): sm_op1 (CREDIT, деньги пришли, In) vs
 * sm_op (DEBIT, деньги ушли, Out).
 *
 * Раньше здесь была пара IF(o.pr_op='+'/'-', o.sm_op, ...) — pr_op НИКОГДА
 * не заполняется на кассовых строках (add_kas_line его не пишет, см.
 * database/core.php), поэтому received/paid всегда были 0.00. Найдено и
 * исправлено при построении expense_by_reason (тот же баг скопирован туда
 * же, тоже исправлен) — направление на кассовых строках кодируется парой
 * sm_op/sm_op1 (см. докблок DokKasDialog.js), не pr_op.
 *
 * Параметры — те же поля, что в форме создания документа (DokKasDialog.js):
 * Account (nm_ka), Operation (kd_opk → spropk), Company (kd_ps → sprps).
 *
 * Входящий/исходящий остаток: sprka.dt_os + os_sm — входящий остаток счёта,
 * заданный вручную компанией на конкретную дату (тот же принцип, что и
 * sprps.dt_os/sm_os для клиентов, см. debt_report.php). Опорная точка не
 * привязана к периоду отчёта, поэтому остаток на date_from досчитывается
 * от опорной даты движением по ms_opr (get_account_opening_balance ниже).
 * Если dt_os не задан (счёт без введённого стартового остатка) — опорная
 * сумма считается 0, а остаток строится по всей истории операций до
 * date_from (тот же fallback, что и в stock-отчётах без явного "начала").
 * Фильтры Operation/Company влияют только на колонки In/Out (аналитический
 * срез периода) — на Opening/Closing не влияют, это реальный баланс счёта.
 *
 * mode=full — под каждым счётом раскрываются сами операции периода (дата,
 * номер документа, операция) вместо только суммы, как в Stock Document
 * Turnover/Stock Turnover.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? '2000-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$nm_ka     = (int)($_REQUEST['nm_ka'] ?? 0);
$kd_opk    = (int)($_REQUEST['kd_opk'] ?? 0);
$kd_ps     = (int)($_REQUEST['kd_ps'] ?? 0);
$mode      = in_array($_REQUEST['mode'] ?? 'short', ['short', 'full'], true) ? ($_REQUEST['mode'] ?? 'short') : 'short';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

// Остаток счёта на date_from = опорная сумма (os_sm на дату dt_os) + чистое
// движение между опорной датой и date_from. Если опорная дата не задана —
// опорная сумма 0, остаток строится по всей истории до date_from.
//
// Раньше это была функция на ОДИН счёт (2 запроса на вызов, N+1 в сумме на
// весь отчёт при N счетах). Теперь — один batch-запрос на все счета сразу
// (LEFT JOIN от sprka, чтобы попали и счета без единой операции): считаем
// движение "до date_from" и "до dt_os" одним GROUP BY через CASE, сравнивая
// o.dt_dk с ka.dt_os ЭТОЙ ЖЕ строки (join уже даёт нужный dt_os на строку).
function get_account_opening_balances(PDO $conn, string $date_from, int $onlyNmKa = 0): array {
    $where = "(ka.pr_dl IS NULL OR ka.pr_dl != '1')";
    $params = [$date_from];
    if ($onlyNmKa) { $where .= " AND ka.nm_ka = ?"; $params[] = $onlyNmKa; }
    $stmt = $conn->prepare("
        SELECT ka.nm_ka, ka.im_ka, ka.dt_os, COALESCE(ka.os_sm, 0) AS os_sm,
               COALESCE(SUM(CASE WHEN o.nm_zp IS NOT NULL AND o.dt_dk < ?
                    THEN COALESCE(o.sm_op1,0) - COALESCE(o.sm_op,0) ELSE 0 END), 0) AS net_before_period,
               COALESCE(SUM(CASE WHEN o.nm_zp IS NOT NULL AND ka.dt_os IS NOT NULL AND o.dt_dk < ka.dt_os
                    THEN COALESCE(o.sm_op1,0) - COALESCE(o.sm_op,0) ELSE 0 END), 0) AS net_before_anchor
        FROM sprka ka
        LEFT JOIN ms_dok d ON d.nm_ka = ka.nm_ka AND d.kd_op = '3'
        LEFT JOIN ms_opr o ON o.nm_zpd = d.nm_zp AND o.st_dk = '0' AND (o.pr_dl IS NULL OR o.pr_dl != '1')
        WHERE $where
        GROUP BY ka.nm_ka, ka.im_ka, ka.dt_os, ka.os_sm
    ");
    $stmt->execute($params);

    $result = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $anchorDate = $r['dt_os'];
        $anchorSum  = (float)$r['os_sm'];
        $netBeforePeriod = (float)$r['net_before_period'];
        $netBeforeAnchor = (float)$r['net_before_anchor'];
        if ($anchorDate === null) {
            $opening = $netBeforePeriod;
        } elseif ($anchorDate < $date_from) {
            $opening = $anchorSum + ($netBeforePeriod - $netBeforeAnchor);
        } else {
            $opening = $anchorSum - ($netBeforeAnchor - $netBeforePeriod);
        }
        $result[(int)$r['nm_ka']] = $opening;
    }
    return $result;
}

// Осиротевшие nm_ka (движение есть в ms_opr, но счёта уже нет в sprka) —
// исключение, не правило (счёт удалён), одиночный запрос как раньше вместо
// усложнения общего batch-запроса ради редкого края.
function get_orphan_opening_balance(PDO $conn, int $nm_ka, string $date_from): float {
    $netStmt = $conn->prepare("
        SELECT COALESCE(SUM(o.sm_op1), 0) - COALESCE(SUM(o.sm_op), 0) AS net
        FROM ms_opr o JOIN ms_dok d ON d.nm_zp = o.nm_zpd
        WHERE d.kd_op = '3' AND o.st_dk = '0' AND d.nm_ka = ?
          AND o.dt_dk < ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
    ");
    $netStmt->execute([$nm_ka, $date_from]);
    return (float)$netStmt->fetchColumn();
}

$where = "d.kd_op = '3' AND o.st_dk = '0' AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')";
$params = [$date_from, $date_to];
if ($nm_ka)  { $where .= " AND d.nm_ka = ?";  $params[] = $nm_ka; }
if ($kd_opk) { $where .= " AND o.kd_opk = ?"; $params[] = $kd_opk; }
if ($kd_ps)  { $where .= " AND d.kd_ps = ?";  $params[] = $kd_ps; }

$stmt = $conn->prepare("
    SELECT d.nm_ka, COALESCE(ka.im_ka, " . sql_cat($conn, "'Bank #'", "d.nm_ka") . ") AS bank_name,
           SUM(COALESCE(o.sm_op1, 0)) AS received,
           SUM(COALESCE(o.sm_op, 0)) AS paid
    FROM ms_opr o
    JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    LEFT JOIN sprka ka ON ka.nm_ka = d.nm_ka
    WHERE $where
    GROUP BY d.nm_ka, ka.im_ka
    ORDER BY ka.im_ka
");
$stmt->execute($params);
$movement = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $movement[(int)$r['nm_ka']] = $r; }

// Список счетов: все (или конкретный, если задан фильтр Account) — чтобы
// показать Opening/Closing и для счетов без движения в периоде тоже.
$accWhere = "(pr_dl IS NULL OR pr_dl != '1')";
$accParams = [];
if ($nm_ka) { $accWhere .= " AND nm_ka = ?"; $accParams[] = $nm_ka; }
$accStmt = $conn->prepare("SELECT nm_ka, im_ka FROM sprka WHERE $accWhere ORDER BY im_ka");
$accStmt->execute($accParams);
$accounts = [];
foreach ($accStmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $accounts[(int)$r['nm_ka']] = $r['im_ka']; }
// Плюс счета с движением, но отсутствующие/удалённые в sprka (осиротевшие nm_ka).
$orphanKa = [];
foreach ($movement as $ka => $r) { if (!isset($accounts[$ka])) { $accounts[$ka] = $r['bank_name']; $orphanKa[] = $ka; } }
asort($accounts);

// Один batch-запрос на остатки всех реальных (не осиротевших) счетов сразу —
// вместо запроса на каждый счёт по отдельности.
$openings = get_account_opening_balances($conn, $date_from, $nm_ka);
foreach ($orphanKa as $ka) { $openings[$ka] = get_orphan_opening_balance($conn, $ka, $date_from); }

$rows = [];
foreach ($accounts as $ka => $name) {
    $recv = isset($movement[$ka]) ? (float)$movement[$ka]['received'] : 0.0;
    $paid = isset($movement[$ka]) ? (float)$movement[$ka]['paid'] : 0.0;
    $opening = $openings[$ka] ?? 0.0;
    if ($opening == 0 && $recv == 0 && $paid == 0) continue;
    $rows[] = [
        'nm_ka' => $ka, 'bank_name' => $name, 'opening' => $opening,
        'received' => $recv, 'paid' => $paid,
        'closing' => $opening + $recv - $paid,
    ];
}

// Строки операций для mode=full — те же фильтры, что и сводка, сгруппированы
// в PHP по счёту, чтобы печатать под соответствующей строкой сводки.
$linesByAccount = [];
if ($mode === 'full') {
    $lineStmt = $conn->prepare("
        SELECT d.nm_ka, o.dt_dk, d.kd_dk, o.sm_op, o.sm_op1,
               COALESCE(opk.im_op, '(No reason)') AS op_name
        FROM ms_opr o
        JOIN ms_dok d ON d.nm_zp = o.nm_zpd
        LEFT JOIN spropk opk ON opk.kd_opk = o.kd_opk
        WHERE $where
        ORDER BY d.nm_ka, o.dt_dk, d.kd_dk
    ");
    $lineStmt->execute($params);
    foreach ($lineStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $linesByAccount[(int)$r['nm_ka']][] = $r;
    }
}

$filterParts = [];
if ($nm_ka) {
    $s = $conn->prepare("SELECT im_ka FROM sprka WHERE nm_ka = ?"); $s->execute([$nm_ka]);
    $filterParts[] = tr($L, 'Account') . ': ' . ($s->fetchColumn() ?: "#$nm_ka");
}
if ($kd_opk) {
    $s = $conn->prepare("SELECT im_op FROM spropk WHERE kd_opk = ?"); $s->execute([$kd_opk]);
    $filterParts[] = tr($L, 'Operation') . ': ' . ($s->fetchColumn() ?: "#$kd_opk");
}
if ($kd_ps) {
    $s = $conn->prepare("SELECT im_ps FROM sprps WHERE kd_ps = ?"); $s->execute([$kd_ps]);
    $filterParts[] = tr($L, 'Company') . ': ' . ($s->fetchColumn() ?: "#$kd_ps");
}
$filtersSummary = implode('  ·  ', $filterParts);

$branding = get_report_branding($conn);
$gen = new ReportEngine();
$template = file_get_contents(__DIR__ . '/bank_report.html');
$template = strtr($template, [
    '{$tr_title}'    => mb_strtoupper(tr($L, 'Bank Report'), 'UTF-8'),
    '{$tr_cashbank}' => tr($L, 'Cash/Bank'),
    '{$tr_opening}'  => tr($L, 'Opening'),
    '{$tr_in}'       => tr($L, 'In'),
    '{$tr_out}'      => tr($L, 'Out'),
    '{$tr_closing}'  => tr($L, 'Closing'),
    '{$tr_total}'    => tr($L, 'Total'),
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Bank Report</title><style>body{margin:0;padding:0;background:#e0e0e0}.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();

echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'date_from' => $date_from, 'date_to' => $date_to, 'filters_summary' => $filtersSummary,
]);
echo $gen->renderBlock('colheads', []);
$lineN = 0;
foreach ($rows as $row) {
    $gen->rowNumber++;
    $gen->print('data', [
        'bank_name' => $row['bank_name'],
        'opening' => $row['opening'],
        'received' => $row['received'], 'paid' => $row['paid'],
        'closing' => $row['closing'],
        'rowbg' => $lineN++ % 2 === 1 ? 'background-color:#f7f7f7;' : '',
    ]);

    if ($mode === 'full' && !empty($linesByAccount[$row['nm_ka']])) {
        foreach ($linesByAccount[$row['nm_ka']] as $op) {
            $gen->rowNumber++;
            $gen->print('data_line', [
                'label' => $op['dt_dk'] . '  ' . $op['kd_dk'] . '  ' . $op['op_name'],
                'received' => (float)$op['sm_op1'], 'paid' => (float)$op['sm_op'],
                'rowbg' => $gen->rowNumber % 2 === 0 ? 'background-color:#f7f7f7;' : '',
            ]);
        }
    }
}
echo $gen->renderBlock('endReport', []);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
