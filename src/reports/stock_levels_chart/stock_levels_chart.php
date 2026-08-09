<?php
/**
 * Stock Levels (Chart) — стоимость остатка по товарным группам, горизонтальная
 * столбчатая диаграмма (ранжирование по величине — см. dataviz skill
 * choosing-a-form: сравнение категорий → horizontal bar, длинные подписи
 * категорий читаются лучше горизонтально).
 *
 * Один ряд (стоимость остатка) — один акцентный цвет, легенда не нужна.
 * Значение — SUM(kol_tk * sm_tk) по товарной группе (kd_tg → sprtg),
 * та же складская себестоимость, что в Stock Summary/Inventory.
 *
 * Параметры: nm_sk (склад, 0 = все).
 */
declare(strict_types=1);
require_once __DIR__ . '/../../services/DBConnection.php';
require_once __DIR__ . '/../_auth_guard.php';
require_once __DIR__ . '/../_report_errors.php';
require_once __DIR__ . '/../report_branding.php';
require_once __DIR__ . '/../_lang.php';

$nm_sk = (int)($_REQUEST['nm_sk'] ?? 0);
$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

$where = "s.kol_tk > 0 AND (s.pr_dl IS NULL OR s.pr_dl != '1')";
$params = [];
if ($nm_sk) { $where .= " AND s.nm_sk = ?"; $params[] = $nm_sk; }

$stmt = $conn->prepare("
    SELECT COALESCE(tg.im_tg, ?) AS group_name, SUM(s.kol_tk * s.sm_tk) AS value
    FROM ms_skl s
    LEFT JOIN sprtg tg ON tg.kd_tg = s.kd_tg
    WHERE $where
    GROUP BY group_name
    ORDER BY value DESC
    LIMIT 15
");
$stmt->execute(array_merge([tr($L, '(No group)')], $params));
$rows = array_map(fn($r) => ['label' => $r['group_name'], 'value' => round((float)$r['value'], 2)], $stmt->fetchAll(PDO::FETCH_ASSOC));

$whName = tr($L, 'All Warehouses');
if ($nm_sk) {
    $s = $conn->prepare("SELECT im_sk FROM sprsk WHERE nm_sk = ?"); $s->execute([$nm_sk]);
    $whName = tr($L, 'Warehouse') . ': ' . ($s->fetchColumn() ?: "#$nm_sk");
}

$total = array_sum(array_column($rows, 'value'));
$branding = get_report_branding($conn);
$maxVal = max(1.0, max(array_column($rows, 'value') ?: [1]));

$W = 760; $rowH = 34; $barMaxW = 480; $padL = 190; $padR = 90;
$H = max(1, count($rows)) * $rowH + 10;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title><?= htmlspecialchars(tr($L, 'Stock Levels')) ?></title>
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
  .bar-label { width:<?= $padL ?>px; flex-shrink:0; font-size:12px; color:var(--text-secondary); padding-right:12px; text-align:right; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .bar-track { flex:1; position:relative; height:20px; }
  .bar-fill { position:absolute; left:0; top:0; height:20px; background:var(--series-1); border-radius:0 4px 4px 0; transition:filter .1s; }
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
  <h1><?= htmlspecialchars(tr($L, 'Stock Levels by Group')) ?></h1>
  <p class="subtitle"><?= htmlspecialchars($whName) ?></p>

  <div class="hero-row">
    <span class="hero-value"><?= number_format($total, 2) ?></span>
    <span class="hero-label"><?= htmlspecialchars(tr($L, 'total stock value')) ?></span>
  </div>

  <div class="bars">
    <?php foreach ($rows as $r): $w = $maxVal > 0 ? ($r['value'] / $maxVal) * $barMaxW : 0; ?>
    <div class="bar-row">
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
    <thead><tr><th><?= htmlspecialchars(tr($L, 'Group')) ?></th><th><?= htmlspecialchars(tr($L, 'Stock Value')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr><td><?= htmlspecialchars($r['label']) ?></td><td><?= number_format($r['value'], 2) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
</body>
</html>
