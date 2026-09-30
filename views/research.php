<?php

/** @var array $metricFilters */

use Registry\Metrics;
use Registry\Support;

$f = $metricFilters;

$overall   = Metrics::survivalCurve($f);
$byStage   = Metrics::survivalCurvesByStage($f);
$byStageOut = Metrics::outcomeByStage($f);
$riskDist  = Metrics::riskDistribution($f);
$riskTotal = array_sum($riskDist);

$stageColours = ['I' => '#2d8a66', 'II' => '#3a66c9', 'III' => '#d57a2c', 'IV' => '#c23d4d'];

/**
 * Render a Kaplan–Meier step chart as inline SVG.
 * @param array<int, array{label: string, color: string, points: array}> $series
 */
$kmChart = static function (array $series, float $maxMonth): string {
    $w = 640; $h = 300;
    $ml = 46; $mr = 16; $mt = 14; $mb = 34;
    $pw = $w - $ml - $mr;
    $ph = $h - $mt - $mb;
    $maxMonth = max(6.0, $maxMonth);

    $x = static fn (float $m): float => $ml + ($m / $maxMonth) * $pw;
    $y = static fn (float $s): float => $mt + (1 - $s) * $ph;

    $data = [
        'w' => $w, 'h' => $h, 'ml' => $ml, 'mr' => $mr, 'mt' => $mt, 'mb' => $mb, 'max' => $maxMonth,
        'series' => array_map(static fn ($s) => ['label' => $s['label'], 'color' => $s['color'], 'points' => $s['points']], $series),
    ];
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" class="km-chart" role="img" aria-label="Kaplan-Meier survival curve"'
         . ' data-km="' . htmlspecialchars(json_encode($data), ENT_QUOTES) . '">';

    // Y gridlines at 0,25,50,75,100%.
    foreach ([0, 25, 50, 75, 100] as $pct) {
        $yy = $y($pct / 100);
        $svg .= '<line x1="' . $ml . '" y1="' . round($yy, 1) . '" x2="' . ($w - $mr) . '" y2="' . round($yy, 1) . '" class="km-grid"/>';
        $svg .= '<text x="' . ($ml - 8) . '" y="' . round($yy + 4, 1) . '" class="km-axis" text-anchor="end">' . $pct . '%</text>';
    }
    // X ticks every ~12 months.
    for ($m = 0; $m <= $maxMonth; $m += 12) {
        $xx = $x((float) $m);
        $svg .= '<line x1="' . round($xx, 1) . '" y1="' . $mt . '" x2="' . round($xx, 1) . '" y2="' . ($mt + $ph) . '" class="km-grid"/>';
        $svg .= '<text x="' . round($xx, 1) . '" y="' . ($h - 12) . '" class="km-axis" text-anchor="middle">' . $m . 'm</text>';
    }

    foreach ($series as $index => $s) {
        if ($s['points'] === []) {
            continue;
        }
        // Build a stepped path: hold survival, then drop at each event time.
        $d = '';
        $prevY = null;
        foreach ($s['points'] as $i => [$m, $surv]) {
            $px = round($x((float) $m), 1);
            $py = round($y((float) $surv), 1);
            if ($i === 0) {
                $d .= "M {$px} {$py}";
            } else {
                $d .= " L {$px} {$prevY} L {$px} {$py}";
            }
            $prevY = $py;
        }
        // Extend the last step flat to the right edge.
        $d .= ' L ' . round($x($maxMonth), 1) . " {$prevY}";
        $svg .= '<path d="' . $d . '" fill="none" stroke="' . $s['color'] . '" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round" pathLength="1" class="km-line" data-series="' . $index . '"/>';
    }

    return $svg . '</svg>';
};
?>
<div class="page-title">
  <div>
    <h2>Research &amp; Forecasting</h2>
    <p>Descriptive analytics computed from this registry's own follow-up data, for research, teaching and cohort benchmarking.</p>
  </div>
  <a class="button primary" href="<?= Support::e(Support::url('export', $f)) ?>">Export Research Dataset (CSV)</a>
</div>

<div class="flash error" style="margin-bottom:16px; align-items:flex-start">
  <strong style="white-space:nowrap">Not a prediction model.</strong>
  <span style="font-weight:600">
    These figures describe outcomes already observed in the registry. With a small cohort they carry wide uncertainty,
    are not risk-adjusted, and must not be used to predict an individual patient's outcome or to guide clinical
    decisions. A validated predictive model would need a larger dataset, external validation and clinical governance.
  </span>
</div>

<div class="grid two">
  <div class="card">
    <div class="card-header">
      <div><h3>Overall Survival (Kaplan–Meier)</h3><p>From confirmed diagnosis; deaths are events, others censored at last contact.</p></div>
      <span class="badge blue"><?= (int) $overall['n'] ?> patients · <?= (int) $overall['events'] ?> deaths</span>
    </div>
    <div class="card-body">
      <?php if ($overall['n'] === 0): ?>
        <div class="empty-state" style="padding-top:0"><strong>No survival data</strong>Diagnosis and follow-up dates are needed.</div>
      <?php else: ?>
        <?= $kmChart([['label' => 'Overall', 'color' => '#4b3f9e', 'points' => $overall['points']]], $overall['maxMonth']) ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Survival by Clinical Stage</h3><p>Stage IV groups IVA–IVC. Small groups move in large steps.</p></div>
    </div>
    <div class="card-body">
      <?php if ($byStage === []): ?>
        <div class="empty-state" style="padding-top:0"><strong>No staged survival data</strong></div>
      <?php else: ?>
        <?php
        $maxM = 6.0;
        $series = [];
        foreach ($byStage as $group => $curve) {
            $maxM = max($maxM, $curve['maxMonth']);
            $series[] = ['label' => 'Stage ' . $group, 'color' => $stageColours[$group] ?? '#6a6580', 'points' => $curve['points']];
        }
        echo $kmChart($series, $maxM);
        ?>
        <div class="tl-legend km-legend" style="border:0; margin-top:8px; padding:0">
          <?php $seriesIndex = 0; foreach ($byStage as $group => $curve): ?>
            <button type="button" class="tl-legend-item" data-km-toggle="<?= $seriesIndex++ ?>" aria-pressed="true">
              <span class="tl-swatch" style="background: <?= Support::e($stageColours[$group] ?? '#6a6580') ?>"></span>
              Stage <?= Support::e($group) ?> (n=<?= (int) $curve['n'] ?>)
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div style="height:16px"></div>

<div class="grid two">
  <div class="card">
    <div class="card-header"><div><h3>Observed Outcomes by Stage</h3><p>Crude recurrence and survival within the registry.</p></div></div>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Stage</th><th>Patients</th><th>Recurrence</th><th>Deaths</th><th>Alive</th></tr></thead>
        <tbody>
          <?php foreach ($byStageOut as $r): ?>
            <tr>
              <td><strong><?= Support::e($r['group']) ?></strong></td>
              <td><?= (int) $r['n'] ?></td>
              <td><?= $r['recurrence'] === null ? '—' : (int) $r['recurrence'] . '%' ?></td>
              <td><?= (int) $r['deaths'] ?></td>
              <td><?= $r['survival'] === null ? '—' : (int) $r['survival'] . '%' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Prognostic Risk Distribution</h3><p>Rule-based stratification from known adverse features.</p></div>
      <span class="badge teal"><?= (int) $riskTotal ?> patients</span>
    </div>
    <div class="card-body">
      <?php
      $bandColour = ['Low' => 'green', 'Moderate' => 'orange', 'High' => 'red'];
      foreach ($riskDist as $band => $count):
          $pct = Support::percent($count, max(1, $riskTotal));
      ?>
        <div class="bar-row">
          <span><span class="badge <?= Support::e($bandColour[$band]) ?>"><?= Support::e($band) ?></span></span>
          <div class="bar-track"><div class="bar-fill" style="width: <?= Support::barWidth($pct) ?>%; background: var(--<?= $band === 'High' ? 'danger' : ($band === 'Moderate' ? 'accent' : 'success') ?>)"></div></div>
          <strong><?= (int) $count ?></strong>
        </div>
      <?php endforeach; ?>
      <p style="color:var(--muted); font-size:12px; line-height:1.5; margin-top:12px">
        Points: stage (0–3), positive/close margin (1–2), extranodal extension (2), perineural invasion (1),
        lymphovascular invasion (1), depth of invasion &gt; 10 mm (1). Low ≤ 2, Moderate 3–4, High ≥ 5.
        Each patient's breakdown appears on their Summary page.
      </p>
    </div>
  </div>
</div>
