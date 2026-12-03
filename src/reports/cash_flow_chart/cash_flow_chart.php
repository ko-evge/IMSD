<?php
/**
 * Cash Flow (Chart) — In/Out по кассе/банку за период, линейный график,
 * два ряда (см. dataviz skill: категориальные цвета slot 1/2, легенда
 * обязательна при ≥2 рядов). Тот же эталон оформления, что Sales by Month.
 *
 * Касса не использует pr_op — направление кодируется парой sm_op1(In)/
 * sm_op(Out), см. докблок DokKasDialog.js / Bank Report.
 *
 * Параметры: date_from, date_to (по умолчанию — последние 12 месяцев).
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

$stmt = $conn->prepare("
    SELECT " . sql_ym($conn, 'o.dt_dk') . " AS ym,
           SUM(COALESCE(o.sm_op1, 0)) AS in_sum, SUM(COALESCE(o.sm_op, 0)) AS out_sum
    FROM ms_opr o JOIN ms_dok d ON d.nm_zp = o.nm_zpd
    WHERE d.kd_op = '3' AND o.st_dk = '0' AND (o.pr_dl IS NULL OR o.pr_dl != '1')
      AND o.dt_dk BETWEEN ? AND ?
    GROUP BY ym ORDER BY ym
");
$stmt->execute([$date_from, $date_to]);
$byMonth = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) { $byMonth[$r['ym']] = ['in' => (float)$r['in_sum'], 'out' => (float)$r['out_sum']]; }

$points = [];
$cursor = new DateTime(date('Y-m-01', strtotime($date_from)));
$end = new DateTime(date('Y-m-01', strtotime($date_to)));
while ($cursor <= $end) {
    $ym = $cursor->format('Y-m');
    $points[] = [
        'ym' => $ym, 'label' => $cursor->format('M Y'),
        'in' => round($byMonth[$ym]['in'] ?? 0.0, 2), 'out' => round($byMonth[$ym]['out'] ?? 0.0, 2),
    ];
    $cursor->modify('+1 month');
}

$totalIn = array_sum(array_column($points, 'in'));
$totalOut = array_sum(array_column($points, 'out'));
$net = $totalIn - $totalOut;

$branding = get_report_branding($conn);
$maxVal = max(1.0, max(array_merge(array_column($points, 'in'), array_column($points, 'out'))));
$step = pow(10, floor(log10($maxVal)));
if ($maxVal / $step < 2) $step /= 2;
$gridMax = ceil($maxVal / $step) * $step;

$W = 760; $H = 320; $padL = 60; $padR = 20; $padT = 20; $padB = 40;
$plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
$n = count($points);
$xStep = $n > 1 ? $plotW / ($n - 1) : 0;

function svgX($i, $padL, $xStep) { return $padL + $i * $xStep; }
function svgY($v, $padT, $plotH, $gridMax) { return $padT + $plotH - ($gridMax > 0 ? ($v / $gridMax) * $plotH : 0); }

$inLine = []; $outLine = [];
foreach ($points as $i => $p) {
    $inLine[]  = svgX($i, $padL, $xStep) . ',' . round(svgY($p['in'], $padT, $plotH, $gridMax), 1);
    $outLine[] = svgX($i, $padL, $xStep) . ',' . round(svgY($p['out'], $padT, $plotH, $gridMax), 1);
}
$gridLines = 4;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title><?= htmlspecialchars(tr($L, 'Cash Flow')) ?></title>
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
    --series-2:       #eb6834;
  }
  body { margin:0; padding:0; background:var(--page-plane); font-family: system-ui,-apple-system,"Segoe UI",sans-serif; }
  @media print { body { background:#fff !important; } .page { box-shadow:none !important; margin:0 !important; } *,*::before,*::after { -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; } }
  .page { max-width:900px; margin:24px auto; padding:24px 28px; background:var(--surface-1); border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,.08); box-sizing:border-box; }
  h1 { font-size:18px; font-weight:600; color:var(--text-primary); margin:0 0 2px; }
  .subtitle { font-size:12px; color:var(--text-secondary); margin:0 0 20px; }
  .stat-row { display:flex; gap:28px; margin:4px 0 22px; }
  .stat-tile .stat-value { font-size:28px; font-weight:600; line-height:1; letter-spacing:-0.02em; }
  .stat-tile .stat-label { font-size:12px; color:var(--text-secondary); margin-top:4px; }
  .stat-tile.in .stat-value { color:var(--series-1); }
  .stat-tile.out .stat-value { color:var(--series-2); }
  .stat-tile.net .stat-value { color:var(--text-primary); }
  .legend { display:flex; gap:18px; margin-bottom:10px; font-size:12px; color:var(--text-secondary); }
  .legend-item { display:flex; align-items:center; gap:6px; }
  .legend-swatch { width:10px; height:10px; border-radius:2px; }
  .chart-wrap { position:relative; }
  svg { display:block; overflow:visible; }
  .gridline { stroke:var(--gridline); stroke-width:1; }
  .axis-text { fill:var(--text-muted); font-size:11px; }
  .line-in { fill:none; stroke:var(--series-1); stroke-width:2; stroke-linejoin:round; stroke-linecap:round; }
  .line-out { fill:none; stroke:var(--series-2); stroke-width:2; stroke-linejoin:round; stroke-linecap:round; }
  .end-dot-in { fill:var(--series-1); stroke:var(--surface-1); stroke-width:2; }
  .end-dot-out { fill:var(--series-2); stroke:var(--surface-1); stroke-width:2; }
  .end-label { font-size:12px; font-weight:600; }
  .crosshair { stroke:var(--baseline); stroke-width:1; stroke-dasharray:3,3; opacity:0; pointer-events:none; }
  .hit-area { fill:transparent; }
  .tooltip { position:absolute; background:var(--text-primary); color:#fff; font-size:12px; padding:6px 10px; border-radius:5px; pointer-events:none; opacity:0; transform:translate(-50%,-115%); white-space:nowrap; transition:opacity .08s; line-height:1.5; }
  table.data-table { width:100%; border-collapse:collapse; margin-top:18px; font-size:12px; }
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
  <h1><?= htmlspecialchars(tr($L, 'Cash Flow')) ?></h1>
  <p class="subtitle"><?= htmlspecialchars($date_from) ?> — <?= htmlspecialchars($date_to) ?></p>

  <div class="stat-row">
    <div class="stat-tile in"><div class="stat-value"><?= number_format($totalIn, 2) ?></div><div class="stat-label"><?= htmlspecialchars(tr($L, 'Total In')) ?></div></div>
    <div class="stat-tile out"><div class="stat-value"><?= number_format($totalOut, 2) ?></div><div class="stat-label"><?= htmlspecialchars(tr($L, 'Total Out')) ?></div></div>
    <div class="stat-tile net"><div class="stat-value"><?= number_format($net, 2) ?></div><div class="stat-label"><?= htmlspecialchars(tr($L, 'Net')) ?></div></div>
  </div>

  <div class="legend">
    <div class="legend-item"><span class="legend-swatch" style="background:var(--series-1)"></span><?= htmlspecialchars(tr($L, 'In')) ?></div>
    <div class="legend-item"><span class="legend-swatch" style="background:var(--series-2)"></span><?= htmlspecialchars(tr($L, 'Out')) ?></div>
  </div>

  <div class="chart-wrap">
    <svg id="chart" viewBox="0 0 <?= $W ?> <?= $H ?>" width="100%" height="<?= $H ?>">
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

      <polyline class="line-in" points="<?= implode(' ', $inLine) ?>"></polyline>
      <polyline class="line-out" points="<?= implode(' ', $outLine) ?>"></polyline>

      <?php foreach ($points as $i => $p):
          $x = svgX($i, $padL, $xStep); ?>
        <rect class="hit-area" x="<?= round($x - $xStep/2, 1) ?>" y="<?= $padT ?>" width="<?= round($xStep ?: $plotW, 1) ?>" height="<?= $plotH ?>"
              data-label="<?= htmlspecialchars($p['label']) ?>" data-in="<?= number_format($p['in'], 2) ?>" data-out="<?= number_format($p['out'], 2) ?>"
              data-x="<?= round($x,1) ?>" data-yin="<?= round(svgY($p['in'], $padT, $plotH, $gridMax),1) ?>" data-yout="<?= round(svgY($p['out'], $padT, $plotH, $gridMax),1) ?>"></rect>
      <?php endforeach; ?>

      <?php $lastI = $n - 1; $lastX = svgX($lastI, $padL, $xStep);
            $lastYIn = svgY($points[$lastI]['in'], $padT, $plotH, $gridMax);
            $lastYOut = svgY($points[$lastI]['out'], $padT, $plotH, $gridMax); ?>
      <circle class="end-dot-in" cx="<?= round($lastX,1) ?>" cy="<?= round($lastYIn,1) ?>" r="4"></circle>
      <circle class="end-dot-out" cx="<?= round($lastX,1) ?>" cy="<?= round($lastYOut,1) ?>" r="4"></circle>
      <?php if ($points[$lastI]['in'] != 0): ?>
      <text class="end-label" fill="var(--series-1)" x="<?= round($lastX,1) - 6 ?>" y="<?= round($lastYIn,1) - 10 ?>" text-anchor="end"><?= number_format($points[$lastI]['in'], 2) ?></text>
      <?php endif; ?>
      <?php if ($points[$lastI]['out'] != 0): ?>
      <text class="end-label" fill="var(--series-2)" x="<?= round($lastX,1) - 6 ?>" y="<?= round($lastYOut,1) + 16 ?>" text-anchor="end"><?= number_format($points[$lastI]['out'], 2) ?></text>
      <?php endif; ?>

      <line class="crosshair" id="crosshair" x1="0" y1="<?= $padT ?>" x2="0" y2="<?= $H - $padB ?>"></line>
      <circle class="end-dot-in" id="hoverIn" r="5" style="opacity:0"></circle>
      <circle class="end-dot-out" id="hoverOut" r="5" style="opacity:0"></circle>
    </svg>
    <div class="tooltip" id="tooltip"></div>
  </div>

  <table class="data-table">
    <caption><?= htmlspecialchars(tr($L, 'Table view')) ?></caption>
    <thead><tr><th><?= htmlspecialchars(tr($L, 'Month')) ?></th><th><?= htmlspecialchars(tr($L, 'In')) ?></th><th><?= htmlspecialchars(tr($L, 'Out')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($points as $p): ?>
      <tr><td><?= htmlspecialchars($p['label']) ?></td><td><?= number_format($p['in'], 2) ?></td><td><?= number_format($p['out'], 2) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<script>
(function() {
  const svg = document.getElementById('chart');
  const tooltip = document.getElementById('tooltip');
  const crosshair = document.getElementById('crosshair');
  const hoverIn = document.getElementById('hoverIn');
  const hoverOut = document.getElementById('hoverOut');
  svg.querySelectorAll('.hit-area').forEach(function(area) {
    area.addEventListener('mouseenter', function() { crosshair.style.opacity = 1; hoverIn.style.opacity = 1; hoverOut.style.opacity = 1; tooltip.style.opacity = 1; });
    area.addEventListener('mouseleave', function() { crosshair.style.opacity = 0; hoverIn.style.opacity = 0; hoverOut.style.opacity = 0; tooltip.style.opacity = 0; });
    area.addEventListener('mousemove', function() {
      const x = area.getAttribute('data-x');
      crosshair.setAttribute('x1', x); crosshair.setAttribute('x2', x);
      hoverIn.setAttribute('cx', x); hoverIn.setAttribute('cy', area.getAttribute('data-yin'));
      hoverOut.setAttribute('cx', x); hoverOut.setAttribute('cy', area.getAttribute('data-yout'));
      const rect = svg.getBoundingClientRect();
      const scale = rect.width / <?= $W ?>;
      tooltip.style.left = (parseFloat(x) * scale) + 'px';
      tooltip.style.top = (parseFloat(area.getAttribute('data-yin')) * scale) + 'px';
      tooltip.innerHTML = area.getAttribute('data-label') + '<br><?= addslashes(tr($L, 'In')) ?>: ' + area.getAttribute('data-in') + '<br><?= addslashes(tr($L, 'Out')) ?>: ' + area.getAttribute('data-out');
    });
  });
})();
</script>
</body>
</html>
