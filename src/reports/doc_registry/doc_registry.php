<?php
/**
 * Document Registry Report — реестр документов за период. Здесь "документ" —
 * это уже сама единица отчёта (не операции внутри него), поэтому нет
 * деления short/full, как в остальных реестрах — есть только опциональная
 * группировка верхнего уровня.
 * Параметры: date_from, date_to, group_by=none|operation|company|warehouse|contract, mode=short|full, kd_dg.
 *
 * mode=short (по умолчанию) — только строки документов, как раньше.
 * mode=full — под каждым документом дополнительно печатаются его операции
 *             (ms_opr) через блок data_line — общее правило: любой отчёт
 *             должен давать возможность провалиться до операций.
 *
 * kd_dg (Contract) — контракт объединяет РАЗНОТИПНЫЕ документы (приход
 * компонентов, производство, отгрузка и т.д.) в одну сквозную сущность,
 * шире по смыслу, чем Order — поэтому фильтр/группировка по контракту
 * имеют смысл именно здесь (единственный реестр, показывающий все типы
 * документов вместе), а не в реестрах, ограниченных одним kd_op.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../_report_engine.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$date_from = $_REQUEST['date_from'] ?? '2000-01-01';
$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$groupBy   = in_array($_REQUEST['group_by'] ?? 'none', ['none', 'operation', 'company', 'warehouse', 'contract', 'department'], true)
    ? ($_REQUEST['group_by'] ?? 'none') : 'none';
$mode      = ($_REQUEST['mode'] ?? 'short') === 'full' ? 'full' : 'short';
$kd_dg     = (int)($_REQUEST['kd_dg'] ?? 0);
$kd_pd     = (int)($_REQUEST['kd_pd'] ?? 0);

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$orderGroup = match ($groupBy) {
    'operation'  => 'ch.im_ch',
    'company'    => 'ps.im_ps',
    'warehouse'  => 'sk.im_sk',
    'contract'   => 'dg.im_dg',
    'department' => 'pd.im_pd',
    default      => '(SELECT 1)',
};

$where = "(d.pr_dl IS NULL OR d.pr_dl != '1') AND d.st_dk != '0' AND d.dt_dk BETWEEN ? AND ?";
$params = [$date_from, $date_to];
if ($kd_dg) { $where .= " AND d.kd_dg = ?"; $params[] = $kd_dg; }
if ($kd_pd) { $where .= " AND sk.kd_pd = ?"; $params[] = $kd_pd; }

$stmt = $conn->prepare("
    SELECT d.nm_zp, d.dt_dk, d.kd_op, d.kd_dk, d.nm_zak, d.text,
           ps.im_ps AS company_name,
           sk.im_sk AS warehouse_name,
           ch.im_ch AS operation_name,
           dg.im_dg AS contract_name,
           pd.im_pd AS pd_name
    FROM ms_dok d
    LEFT JOIN sprps  ps ON ps.kd_ps = d.kd_ps
    LEFT JOIN sprsk  sk ON sk.nm_sk = d.nm_sk
    LEFT JOIN sprchk ch ON ch.pr_ch = d.pr_ch
    LEFT JOIN sprdg  dg ON dg.kd_dg = d.kd_dg
    LEFT JOIN sprpd  pd ON pd.kd_pd = sk.kd_pd
    WHERE $where
    ORDER BY $orderGroup, d.dt_dk, d.nm_zp
");
$stmt->execute($params);
$docs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Параметры отчёта — обязательно в шапку.
$filterParts = [];
if ($kd_dg) {
    $s = $conn->prepare("SELECT im_dg FROM sprdg WHERE kd_dg = ?"); $s->execute([$kd_dg]);
    $filterParts[] = tr($L, 'Contract') . ': ' . ($s->fetchColumn() ?: "#$kd_dg");
}
if ($kd_pd) {
    $s = $conn->prepare("SELECT im_pd FROM sprpd WHERE kd_pd = ?"); $s->execute([$kd_pd]);
    $filterParts[] = tr($L, 'Department') . ': ' . ($s->fetchColumn() ?: "#$kd_pd");
}
if ($groupBy !== 'none') {
    $filterParts[] = tr($L, 'Group By') . ': ' . tr($L, ['operation' => 'Operation', 'company' => 'Company', 'warehouse' => 'Warehouse', 'contract' => 'Contract', 'department' => 'Department'][$groupBy]);
}
$filterParts[] = tr($L, $mode === 'full' ? 'Full' : 'Short');
$filtersSummary = implode('  ·  ', $filterParts);

// mode=full — строки всех документов в реестре ОДНИМ запросом (WHERE
// nm_zpd IN (...)), группировка по документу в PHP — раньше был отдельный
// SELECT на каждый документ внутри цикла ниже (N+1 на весь реестр).
$opsByDoc = [];
if ($mode === 'full' && $docs) {
    $docIds = array_column($docs, 'nm_zp');
    $ph = implode(',', array_fill(0, count($docIds), '?'));
    $opStmt = $conn->prepare("
        SELECT o.nm_zpd, o.dt_dk, o.kd_im, i.im_tb AS item_name, o.kol_op, o.sm_op
        FROM ms_opr o
        LEFT JOIN sprim i ON i.kd_im = o.kd_im
        WHERE o.nm_zpd IN ($ph)
        ORDER BY o.nm_zpd, o.nm_zp
    ");
    $opStmt->execute($docIds);
    foreach ($opStmt->fetchAll(PDO::FETCH_ASSOC) as $op) {
        $opsByDoc[(int)$op['nm_zpd']][] = $op;
    }
}

// ── ReportEngine ──────────────────────────────────────────────────────────────
$htmlFile = __DIR__ . '/doc_registry.html';
$gen = new ReportEngine();
// tr_* заголовки статичны, а onStartPage авто-повторяет colheads БЕЗ vars —
// подставляем перевод строковой заменой ДО компиляции шаблона.
$template = file_get_contents($htmlFile);
$template = strtr($template, [
    'REPORT NOT ACTIVE DOCUMENTS' => mb_strtoupper(tr($L, 'Report Not Active Documents'), 'UTF-8'),
    '>DOCUMENT<'  => '>' . mb_strtoupper(tr($L, 'Document'), 'UTF-8') . '<',
    '>DATE<'      => '>' . mb_strtoupper(tr($L, 'Date'), 'UTF-8') . '<',
    '>ORDER<'     => '>' . mb_strtoupper(tr($L, 'Order'), 'UTF-8') . '<',
    '>OPERATION<' => '>' . mb_strtoupper(tr($L, 'Operation'), 'UTF-8') . '<',
    '>COMPANY<'   => '>' . mb_strtoupper(tr($L, 'Company'), 'UTF-8') . '<',
    '>WAREHOUSE<' => '>' . mb_strtoupper(tr($L, 'Warehouse'), 'UTF-8') . '<',
    '>COMMENT<'   => '>' . mb_strtoupper(tr($L, 'Comment'), 'UTF-8') . '<',
    'Documents: {$count}' => tr($L, 'Documents') . ': {$count}',
]);
$gen->loadFromHtml($template);
$gen->setBlockTables(true);
require_once __DIR__ . '/../report_pagination_config.php';
$gen->setPageSize(DOCUMENT_PAGE_SIZE);
if ($gen->hasBlock('colheads')) $gen->onStartPage('colheads');

echo '<!DOCTYPE html><html><head><meta charset="utf-8">'
   . '<title>Document Registry</title>'
   . '<style>'
   . 'body{margin:0;padding:0;background:#e0e0e0}'
   . '.page{background:#fff;width:800px;margin:20px auto;padding:30px 25px;box-shadow:0 2px 8px rgba(0,0,0,.25);box-sizing:border-box}'
   . '@media print{body{background:#fff}.page{margin:0;padding:15mm;width:auto;box-shadow:none}}'
   . '</style></head><body><div class="page">';

echo $gen->startDocument();
// Индикатор генерации — независим от PForm2/UIKit, см. report_progress_helper.php.
require_once __DIR__ . '/../report_progress_helper.php';
report_progress_start();


$branding = get_report_branding($conn);
echo $gen->renderBlock('header', [
    'logo' => $branding['logo'] ?? '', 'company_name' => $branding['company_name'] ?? '',
    'dt_tec' => date('d.m.Y'),
    'filters_summary' => $filtersSummary,
]);

echo $gen->renderBlock('colheads', []);

$groupField = ['operation' => 'operation_name', 'company' => 'company_name', 'warehouse' => 'warehouse_name', 'contract' => 'contract_name', 'department' => 'pd_name'][$groupBy] ?? null;
$curGroup = null;

foreach ($docs as $doc) {
    if ($groupField !== null) {
        $groupKey = $doc[$groupField] ?: '—';
        if ($groupKey !== $curGroup) {
            $curGroup = $groupKey;
            if ($gen->hasBlock('group_header')) $gen->print('group_header', ['group_name' => $curGroup]);
        }
    }

    $gen->rowNumber++;
    $gen->print('data', [
        'kd_dk'   => $doc['kd_dk'] ?: $doc['nm_zp'],
        'dt_dk'   => $doc['dt_dk'],
        'nm_zak'  => $doc['nm_zak'] ?: '',
        'prch'    => $doc['operation_name'] ?: '',
        'kdps'    => $doc['company_name'] ?: '',
        'nmsk'    => $doc['warehouse_name'] ?: '',
        'comment' => $doc['text'] ?: '',
    ]);

    if ($mode === 'full' && $gen->hasBlock('data_line')) {
        foreach ($opsByDoc[(int)$doc['nm_zp']] ?? [] as $op) {
            $gen->print('data_line', [
                'dt_dk'     => $op['dt_dk'],
                'item_name' => $op['item_name'] ?: '',
                'kol_op'    => (float)$op['kol_op'],
                'sm_op'     => (float)$op['sm_op'],
            ]);
        }
    }
}

echo $gen->renderBlock('pagefooter', ['count' => count($docs)]);
report_progress_done();
echo $gen->endDocument();
echo '</div></body></html>';
