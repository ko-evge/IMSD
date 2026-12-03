<?php
/**
 * Sales by Month — линейный график выручки за последние N месяцев.
 *
 * Первый из графических отчётов (см. dataviz skill) — эталон для
 * остальных: SVG вместо PForm2/print-таблиц, hover crosshair+tooltip,
 * табличное представление тех же данных ниже графика (skill требует,
 * чтобы у любого графика был доступен table view).
 *
 * Выручка — kd_op IN (2,5) (Expenditure/Selling), pr_op='-' (списание со
 * склада клиенту), сумма kol_op*sm_op — та же конвенция, что в
 * Income Report/Company Turnover.
 *
 * Параметры: date_from, date_to (период, по умолчанию — последние 12 мес.).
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

$conn = DBConnection::getInstance()->connect();
$L = load_report_lang_for_user($conn, $auth['user_id'] ?? null);

// (d.ou_sk IS NULL OR d.ou_sk = 0) — без перемещений между складами: это не выручка, и реестр продаж
// (sale_register) их тоже исключает, иначе итоги графика и реестра расходятся (аудит A4-05)
$stmt = $conn->prepare("
    SELECT " . sql_ym($conn, 'o.dt_dk') . " AS ym, SUM(o.kol_op * o.sm_op) AS revenue
    FROM ms_opr o JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    WHERE o.kd_op IN ('2','5') AND o.pr_op = '-' AND o.st_dk = '0'
      AND o.dt_dk BETWEEN ? AND ?
      AND (o.pr_dl IS NULL OR o.pr_dl != '1') AND (d.ou_sk IS NULL OR d.ou_sk = 0)
    GROUP BY ym
    ORDER BY ym
");
$stmt->execute([$date_from, $date_to]);
$byMonth = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $byMonth[$r['ym']] = (float)$r['revenue']; }

// Заполнить месяцы без продаж нулями — иначе на графике будут "дыры",
// а не ровная линия по нулю.
$points = [];
$cursor = new DateTime(date('Y-m-01', strtotime($date_from)));
$end = new DateTime(date('Y-m-01', strtotime($date_to)));
while ($cursor <= $end) {
    $ym = $cursor->format('Y-m');
    $points[] = ['ym' => $ym, 'label' => $cursor->format('M Y'), 'value' => round($byMonth[$ym] ?? 0.0, 2)];
    $cursor->modify('+1 month');
}

// Hero-число: сумма за период + дельта к предыдущему периоду той же длины
// (тот же приём, что у Stripe/Linear — крупная цифра над графиком, см.
// dataviz skill "figures — hero figure").
$totalRevenue = array_sum(array_column($points, 'value'));
$periodDays = (int)((strtotime($date_to) - strtotime($date_from)) / 86400) + 1;
$priorTo = date('Y-m-d', strtotime($date_from . ' -1 day'));
$priorFrom = date('Y-m-d', strtotime($priorTo . " -$periodDays days +1 day"));
$priorStmt = $conn->prepare("
    SELECT COALESCE(SUM(kol_op * sm_op), 0) AS revenue
    FROM ms_opr
    WHERE kd_op IN ('2','5') AND pr_op = '-' AND st_dk = '0'
      AND dt_dk BETWEEN ? AND ?
      AND (pr_dl IS NULL OR pr_dl != '1')
");
$priorStmt->execute([$priorFrom, $priorTo]);
$priorRevenue = (float)$priorStmt->fetchColumn();
$delta = $priorRevenue > 0 ? (($totalRevenue - $priorRevenue) / $priorRevenue) * 100 : null;

$branding = get_report_branding($conn);
$maxVal = max(1.0, max(array_column($points, 'value')));
// Шаг сетки — "круглое" число (skill: "round to clean numbers")
$step = pow(10, floor(log10($maxVal)));
if ($maxVal / $step < 2) $step /= 2;
$gridMax = ceil($maxVal / $step) * $step;

$W = 760; $H = 320; $padL = 60; $padR = 20; $padT = 20; $padB = 40;
$plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
$n = count($points);
$xStep = $n > 1 ? $plotW / ($n - 1) : 0;

function svgX($i, $padL, $xStep) { return $padL + $i * $xStep; }
function svgY($v, $padT, $plotH, $gridMax) { return $padT + $plotH - ($gridMax > 0 ? ($v / $gridMax) * $plotH : 0); }

$linePoints = [];
foreach ($points as $i => $p) {
    $linePoints[] = svgX($i, $padL, $xStep) . ',' . round(svgY($p['value'], $padT, $plotH, $gridMax), 1);
}

$gridLines = 4;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title><?= htmlspecialchars(tr($L, 'Sales by Month')) ?></title>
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
    --baseline:       #c3c2b7;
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
  .hero-delta { font-size:13px; font-weight:600; padding:2px 8px; border-radius:10px; }
  .hero-delta.up { color:#006300; background:rgba(12,163,12,.12); }
  .hero-delta.down { color:#8a1f1f; background:rgba(208,59,59,.12); }
  .chart-wrap { position:relative; }
  svg { display:block; overflow:visible; }
  .gridline { stroke:var(--gridline); stroke-width:1; }
  .axis-text { fill:var(--text-muted); font-size:11px; }
  .area-fill { fill:url(#areaGradient); stroke:none; }
  .line-path { fill:none; stroke:var(--series-1); stroke-width:2; stroke-linejoin:round; stroke-linecap:round; }
  .end-dot { fill:var(--series-1); stroke:var(--surface-1); stroke-width:2; }
  .end-label { fill:var(--text-primary); font-size:12px; font-weight:600; }
  .crosshair { stroke:var(--baseline); stroke-width:1; stroke-dasharray:3,3; opacity:0; pointer-events:none; }
  .hover-dot { fill:var(--series-1); stroke:var(--surface-1); stroke-width:2; opacity:0; pointer-events:none; }
  .hit-area { fill:transparent; }
  .tooltip { position:absolute; background:var(--text-primary); color:#fff; font-size:12px; padding:6px 10px; border-radius:5px; pointer-events:none; opacity:0; transform:translate(-50%,-115%); white-space:nowrap; transition:opacity .08s; }
  table.data-table { width:100%; border-collapse:collapse; margin-top:18px; font-size:12px; }
  table.data-table caption { text-align:left; font-size:11px; color:var(--text-muted); margin-bottom:6px; cursor:pointer; }
  table.data-table th, table.data-table td { padding:5px 8px; border-bottom:1px solid var(--gridline); text-align:right; }
  table.data-table th:first-child, table.data-table td:first-child { text-align:left; }
  table.data-table th { color:var(--text-secondary); font-weight:600; }
  table.data-table td { color:var(--text-primary); font-variant-numeric:tabular-nums; }
  .toggle-table { display:none; }
  .toggle-table:target { display:table; }
</style>
</head>
<body>
<div class="page viz-root">
  <div style="margin-bottom:12px;"><?= $branding['logo'] ?? '' ?><span style="display:inline-block;vertical-align:middle;margin-left:10px;"><?= $branding['company_name'] ?? '' ?></span></div>
  <h1><?= htmlspecialchars(tr($L, 'Sales by Month')) ?></h1>
  <p class="subtitle"><?= htmlspecialchars($date_from) ?> — <?= htmlspecialchars($date_to) ?></p>

  <div class="hero-row">
    <span class="hero-value"><?= number_format($totalRevenue, 2) ?></span>
    <span class="hero-label"><?= htmlspecialchars(tr($L, 'total revenue')) ?></span>
    <?php if ($delta !== null): ?>
      <span class="hero-delta <?= $delta >= 0 ? 'up' : 'down' ?>"><?= $delta >= 0 ? '▲' : '▼' ?> <?= number_format(abs($delta), 1) ?>%</span>
    <?php endif; ?>
  </div>

  <div class="chart-wrap">
    <svg id="chart" viewBox="0 0 <?= $W ?> <?= $H ?>" width="100%" height="<?= $H ?>">
      <defs>
        <linearGradient id="areaGradient" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0%" stop-color="#2a78d6" stop-opacity="0.12"></stop>
          <stop offset="100%" stop-color="#2a78d6" stop-opacity="0"></stop>
        </linearGradient>
      </defs>
      <?php for ($g = 0; $g <= $gridLines; $g++):
          $gv = $gridMax * $g / $gridLines;
          $gy = svgY($gv, $padT, $plotH, $gridMax); ?>
        <line class="gridline" x1="<?= $padL ?>" y1="<?= round($gy,1) ?>" x2="<?= $W - $padR ?>" y2="<?= round($gy,1) ?>"></line>
        <text class="axis-text" x="<?= $padL - 8 ?>" y="<?= round($gy,1) + 4 ?>" text-anchor="end"><?= number_format($gv, 0) ?></text>
      <?php endfor; ?>

      <?php foreach ($points as $i => $p):
          if ($i % max(1, intdiv($n, 8)) !== 0 && $i !== $n - 1) continue;
          $x = svgX($i, $padL, $xStep); ?>
        <text class="axis-text" x="<?= round($x,1) ?>" y="<?= $H - $padB + 16 ?>" text-anchor="middle"><?= htmlspecialchars($p['label']) ?></text>
      <?php endforeach; ?>

      <?php
      $baselineY = round(svgY(0, $padT, $plotH, $gridMax), 1);
      $areaPath = 'M ' . $linePoints[0] . ' L ' . implode(' L ', array_slice($linePoints, 1))
          . " L " . svgX($n - 1, $padL, $xStep) . ",$baselineY L " . svgX(0, $padL, $xStep) . ",$baselineY Z";
      ?>
      <path class="area-fill" d="<?= $areaPath ?>"></path>
      <polyline class="line-path" points="<?= implode(' ', $linePoints) ?>"></polyline>

      <?php foreach ($points as $i => $p):
          $x = svgX($i, $padL, $xStep); $y = svgY($p['value'], $padT, $plotH, $gridMax); ?>
        <rect class="hit-area" x="<?= round($x - $xStep/2, 1) ?>" y="<?= $padT ?>" width="<?= round($xStep ?: $plotW, 1) ?>" height="<?= $plotH ?>"
              data-x="<?= round($x,1) ?>" data-y="<?= round($y,1) ?>" data-label="<?= htmlspecialchars($p['label']) ?>" data-value="<?= number_format($p['value'], 2) ?>"></rect>
      <?php endforeach; ?>

      <?php $lastI = $n - 1; $lastX = svgX($lastI, $padL, $xStep); $lastY = svgY($points[$lastI]['value'], $padT, $plotH, $gridMax); ?>
      <circle class="end-dot" cx="<?= round($lastX,1) ?>" cy="<?= round($lastY,1) ?>" r="4"></circle>
      <text class="end-label" x="<?= round($lastX,1) - 6 ?>" y="<?= round($lastY,1) - 12 ?>" text-anchor="end"><?= number_format($points[$lastI]['value'], 2) ?></text>

      <line class="crosshair" id="crosshair" x1="0" y1="<?= $padT ?>" x2="0" y2="<?= $H - $padB ?>"></line>
      <circle class="hover-dot" id="hoverDot" r="5"></circle>
    </svg>
    <div class="tooltip" id="tooltip"></div>
  </div>

  <table class="data-table">
    <caption><a href="#" onclick="return false" style="color:inherit;text-decoration:underline;"><?= htmlspecialchars(tr($L, 'Table view')) ?></a></caption>
    <thead><tr><th><?= htmlspecialchars(tr($L, 'Month')) ?></th><th><?= htmlspecialchars(tr($L, 'Revenue')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($points as $p): ?>
      <tr><td><?= htmlspecialchars($p['label']) ?></td><td><?= number_format($p['value'], 2) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<script>
(function() {
  const svg = document.getElementById('chart');
  const tooltip = document.getElementById('tooltip');
  const crosshair = document.getElementById('crosshair');
  const hoverDot = document.getElementById('hoverDot');
  const wrap = svg.parentElement;
  svg.querySelectorAll('.hit-area').forEach(function(area) {
    area.addEventListener('mouseenter', function() { crosshair.style.opacity = 1; hoverDot.style.opacity = 1; tooltip.style.opacity = 1; });
    area.addEventListener('mouseleave', function() { crosshair.style.opacity = 0; hoverDot.style.opacity = 0; tooltip.style.opacity = 0; });
    area.addEventListener('mousemove', function() {
      const x = area.getAttribute('data-x'), y = area.getAttribute('data-y');
      crosshair.setAttribute('x1', x); crosshair.setAttribute('x2', x);
      hoverDot.setAttribute('cx', x); hoverDot.setAttribute('cy', y);
      const rect = svg.getBoundingClientRect();
      const scale = rect.width / <?= $W ?>;
      tooltip.style.left = (parseFloat(x) * scale) + 'px';
      tooltip.style.top = (parseFloat(y) * scale) + 'px';
      tooltip.textContent = area.getAttribute('data-label') + ': ' + area.getAttribute('data-value');
    });
  });
})();
</script>
</body>
</html>
