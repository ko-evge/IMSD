<?php
/**
 * Top 10 (Chart) — рейтинг клиентов ИЛИ товаров по выручке за период,
 * горизонтальная столбчатая диаграмма (тот же паттерн, что Stock Levels
 * Chart — сравнение категорий по величине, один акцентный цвет).
 *
 * Выручка — kd_op IN (2,5), pr_op='-', sum(kol_op*sm_op) — та же
 * конвенция, что в Sales by Month/Company Turnover.
 *
 * Параметры: date_from, date_to (период), dimension=company|item.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_sql_helpers.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$date_to   = $_REQUEST['date_to']   ?? date('Y-m-d');
$date_from = $_REQUEST['date_from'] ?? date('Y-m-d', strtotime($date_to . ' -11 months'));
$dimension = in_array($_REQUEST['dimension'] ?? 'company', ['company', 'item'], true) ? ($_REQUEST['dimension'] ?? 'company') : 'company';

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

// Группируем по коду, а не по подписи: два контрагента/товара с одинаковым названием раньше сливались
// в одну строку. Перемещения между складами не выручка (аудит A4-05) — как в sale_register.
if ($dimension === 'company') {
    $sql = "SELECT o.kd_ps AS id, MAX(ps.im_ps) AS label, SUM(o.kol_op * o.sm_op) AS value
            FROM ms_opr o JOIN ms_dok d ON d.nm_zp = o.nm_zpd LEFT JOIN sprps ps ON ps.kd_ps = o.kd_ps
            WHERE o.kd_op IN ('2','5') AND o.pr_op = '-' AND o.st_dk = '0'
              AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
              AND (d.ou_sk IS NULL OR d.ou_sk = 0)
            GROUP BY o.kd_ps ORDER BY value DESC LIMIT 10";
} else {
    $sql = "SELECT o.kd_im AS id, MAX(i.im_tb) AS label, SUM(o.kol_op * o.sm_op) AS value
            FROM ms_opr o JOIN ms_dok d ON d.nm_zp = o.nm_zpd LEFT JOIN sprim i ON i.kd_im = o.kd_im
            WHERE o.kd_op IN ('2','5') AND o.pr_op = '-' AND o.st_dk = '0'
              AND o.dt_dk BETWEEN ? AND ? AND (o.pr_dl IS NULL OR o.pr_dl != '1')
              AND (d.ou_sk IS NULL OR d.ou_sk = 0)
            GROUP BY o.kd_im ORDER BY value DESC LIMIT 10";
}
$stmt = $conn->prepare($sql);
$stmt->execute([$date_from, $date_to]);
$rows = array_map(fn($r) => ['label' => trim(preg_replace('/\s+/', ' ', (string)($r['label'] ?? '') !== '' ? $r['label'] : ($dimension === 'company' ? ($r['id'] ? 'Company #' . $r['id'] : tr($L, '(No company)')) : 'Item #' . $r['id']))), 'value' => round((float)$r['value'], 2)], $stmt->fetchAll(PDO::FETCH_ASSOC));

$total = array_sum(array_column($rows, 'value'));
$branding = get_report_branding($conn);
$maxVal = max(1.0, max(array_column($rows, 'value') ?: [1]));
$dimLabel = $dimension === 'company' ? tr($L, 'Company') : tr($L, 'Item');
$dimLabelPlural = $dimension === 'company' ? tr($L, 'Companies') : tr($L, 'Items');

$rowH = 34; $barMaxW = 460; $padL = 220;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title><?= htmlspecialchars(tr($L, 'Top 10')) ?> <?= htmlspecialchars($dimLabelPlural) ?></title>
<style>
  .viz-root {
    color-scheme: light;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
    --surface-1:      #fcfcfb;
    --page-plane:     #f9f9f7;
    --text-primary:   #0b0b0b;
    --text-secondary: #52514e;
    --text-muted:     #898781;
    --gridline:       #e1e0d9;
    --series-1:       #2a78d6;
  }
  body { margin:0; padding:0; background:var(--page-plane); font-family: system-ui,-apple-system,"Segoe UI",sans-serif; }
  @media print { body { background:#fff !important; } .page { box-shadow:none !important; margin:0 !important; } *,*::before,*::after { -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; } }
  .page { max-width:900px; margin:24px auto; padding:24px 28px; background:var(--surface-1); border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,.08); box-sizing:border-box; }
  h1 { font-size:18px; font-weight:600; color:var(--text-primary); margin:0 0 2px; }
  .subtitle { font-size:12px; color:var(--text-secondary); margin:0 0 20px; }
  .hero-row { display:flex; align-items:baseline; gap:14px; margin:4px 0 22px; }
  .hero-value { font-size:40px; font-weight:600; color:var(--text-primary); line-height:1; letter-spacing:-0.02em; }
  .hero-label { font-size:12px; color:var(--text-secondary); }
  .bar-row { display:flex; align-items:center; height:<?= $rowH ?>px; }
  .bar-rank { width:22px; flex-shrink:0; font-size:11px; color:var(--text-muted); text-align:right; margin-right:8px; font-variant-numeric:tabular-nums; }
  .bar-label { width:<?= $padL ?>px; flex-shrink:0; font-size:12px; color:var(--text-secondary); padding-right:12px; text-align:right; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .bar-track { flex:1; position:relative; height:20px; }
  .bar-fill { position:absolute; left:0; top:0; height:20px; background:var(--series-1); border-radius:0 4px 4px 0; }
  .bar-fill:hover { filter:brightness(1.08); }
  .bar-value { font-size:12px; font-weight:600; color:var(--text-primary); margin-left:10px; white-space:nowrap; }
  table.data-table { width:100%; border-collapse:collapse; margin-top:22px; font-size:12px; }
  table.data-table caption { text-align:left; font-size:11px; color:var(--text-muted); margin-bottom:6px; }
  table.data-table th, table.data-table td { padding:5px 8px; border-bottom:1px solid var(--gridline); text-align:right; }
  table.data-table th:first-child, table.data-table td:first-child { text-align:left; }
  table.data-table th { color:var(--text-secondary); font-weight:600; }
  table.data-table td { color:var(--text-primary); font-variant-numeric:tabular-nums; }
</style>
</head>
<body>
<div class="page viz-root">
  <div style="margin-bottom:12px;"><?= $branding['logo'] ?? '' ?><span style="display:inline-block;vertical-align:middle;margin-left:10px;"><?= $branding['company_name'] ?? '' ?></span></div>
  <h1><?= htmlspecialchars(tr($L, 'Top 10')) ?> <?= htmlspecialchars($dimLabelPlural) ?> <?= htmlspecialchars(tr($L, 'by Revenue')) ?></h1>
  <p class="subtitle"><?= htmlspecialchars($date_from) ?> — <?= htmlspecialchars($date_to) ?></p>

  <div class="hero-row">
    <span class="hero-value"><?= number_format($total, 2) ?></span>
    <span class="hero-label"><?= htmlspecialchars(tr($L, 'top 10 combined revenue')) ?></span>
  </div>

  <div class="bars">
    <?php foreach ($rows as $i => $r): $w = $maxVal > 0 ? ($r['value'] / $maxVal) * $barMaxW : 0; ?>
    <div class="bar-row">
      <div class="bar-rank">#<?= $i + 1 ?></div>
      <div class="bar-label" title="<?= htmlspecialchars($r['label']) ?>"><?= htmlspecialchars($r['label']) ?></div>
      <div class="bar-track">
        <div class="bar-fill" style="width:<?= round($w,1) ?>px"></div>
      </div>
      <div class="bar-value"><?= number_format($r['value'], 2) ?></div>
    </div>
    <?php endforeach; ?>
  </div>

  <table class="data-table">
    <caption><?= htmlspecialchars(tr($L, 'Table view')) ?></caption>
    <thead><tr><th><?= htmlspecialchars($dimLabel) ?></th><th><?= htmlspecialchars(tr($L, 'Revenue')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr><td><?= htmlspecialchars($r['label']) ?></td><td><?= number_format($r['value'], 2) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
</body>
</html>
