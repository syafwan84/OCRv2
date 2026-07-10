<?php

/** @var array $metricFilters */

use Registry\Auth;
use Registry\Metrics;
use Registry\Support;

$f = $metricFilters;

$total     = Metrics::totalPatients($f);
$newCases  = Metrics::newCases($f);
$intervals = Metrics::allIntervals($f);

$marginPositivity = Metrics::marginPositivity($f);
$recurrenceRate   = Metrics::recurrenceRate($f);
$survival         = Metrics::survival(12, $f);
$completeness     = Metrics::completeness($f);

$stages = Metrics::stageDistribution($f);
$sites  = Metrics::siteDistribution($f);
$lanes  = Metrics::worklist($f);
$alerts = Metrics::alerts();

// Build the donut's conic-gradient from the real stage split.
$stageColours = [
    'I'       => 'var(--brand)',
    'II'      => 'var(--blue)',
    'III'     => 'var(--accent)',
    'IV'      => 'var(--purple)',
    'Pending' => '#94a3b8',
];
$stageTotal = array_sum($stages);
$segments   = [];
$cursor     = 0.0;

foreach ($stages as $stage => $count) {
    if ($count === 0) {
        continue;
    }
    $slice = ($count / max(1, $stageTotal)) * 100;
    $segments[] = sprintf('%s %.2f%% %.2f%%', $stageColours[$stage], $cursor, $cursor + $slice);
    $cursor += $slice;
}
$donut = $segments === []
    ? '#e2e8f0 0 100%'
    : implode(', ', $segments);

$siteMax = $sites === [] ? 1 : max($sites);

/** Render one KPI card for a care-pathway interval. */
$intervalCard = static function (array $interval, string $note) {
    $median = $interval['median'];
    $badge  = Support::intervalBadge($median, (float) $interval['target']);
    $width  = $median === null ? 0 : Support::barWidth(100 - (($median / max(1, $interval['target'])) * 50));
    ?>
    <div class="metric">
      <div class="metric-top">
        <div class="metric-label"><?= Support::e($note) ?></div>
        <span class="<?= Support::e($badge) ?>">Target &lt;<?= (int) $interval['target'] ?>d</span>
      </div>
      <div class="metric-value <?= $median === null ? 'muted' : '' ?>">
        <?= $median === null ? 'No data' : Support::e(round($median)) . 'd' ?>
      </div>
      <div class="metric-note">
        Median across <?= (int) $interval['n'] ?> patient(s).
        <?= $interval['exceptions'] > 0 ? $interval['exceptions'] . ' beyond target.' : 'All within target.' ?>
      </div>
      <div class="progress"><div class="bar" style="width: <?= $width ?>%"></div></div>
    </div>
    <?php
};
?>

<div class="hero">
  <div class="hero-content">
    <span class="eyebrow">SASMEC Oral Cancer Care Continuum</span>
    <h2>Executive dashboard for detection, diagnosis, treatment, rehabilitation, survivorship and outcomes.</h2>
    <p>
      Every figure below is computed live from the registry database
      (<?= (int) $total ?> patient record<?= $total === 1 ? '' : 's' ?> in the current view).
    </p>
    <div class="hero-actions">
      <?php if (Auth::canEdit()): ?>
        <a class="button" href="<?= Support::e(Support::url('patients', ['action' => 'new'])) ?>">Add Patient</a>
      <?php endif; ?>
      <a class="button" href="<?= Support::e(Support::url('quality', $f)) ?>">Open Quality KPIs</a>
      <a class="button" href="<?= Support::e(Support::url('survivorship')) ?>">Follow-up Due List</a>
    </div>
  </div>
</div>

<div class="grid four">
  <div class="metric">
    <div class="metric-top">
      <div class="metric-label">New cases</div>
      <span class="badge blue">Case volume</span>
    </div>
    <div class="metric-value"><?= (int) $newCases ?></div>
    <div class="metric-note">Patients with a confirmed diagnosis date<?= empty($f['year']) ? ' across all years' : ' in ' . Support::e($f['year']) ?>.</div>
    <div class="progress"><div class="bar blue" style="width: <?= Support::barWidth(Support::percent($newCases, max(1, $total))) ?>%"></div></div>
  </div>

  <?php $intervalCard($intervals['referral_to_consult'], 'Referral to first consult'); ?>
  <?php $intervalCard($intervals['diagnosis_to_mdt'], 'Diagnosis to MDT'); ?>
  <?php $intervalCard($intervals['mdt_to_treatment'], 'MDT to treatment'); ?>
</div>

<div style="height:16px"></div>

<div class="grid four">
  <div class="metric">
    <div class="metric-top"><div class="metric-label">Margin positivity</div><span class="badge yellow">Surgical KPI</span></div>
    <div class="metric-value <?= $marginPositivity === null ? 'muted' : '' ?>">
      <?= $marginPositivity === null ? 'No data' : (int) $marginPositivity . '%' ?>
    </div>
    <div class="metric-note">Positive margins as a share of all reported resection margins.</div>
  </div>

  <div class="metric">
    <div class="metric-top"><div class="metric-label">Recurrence rate</div><span class="badge red">Outcome</span></div>
    <div class="metric-value <?= $recurrenceRate === null ? 'muted' : '' ?>">
      <?= $recurrenceRate === null ? 'No data' : (int) $recurrenceRate . '%' ?>
    </div>
    <div class="metric-note">Patients with at least one local, regional or distant recurrence.</div>
  </div>

  <div class="metric">
    <div class="metric-top"><div class="metric-label">1-year survival</div><span class="badge teal">Oncology</span></div>
    <div class="metric-value <?= $survival['percent'] === null ? 'muted' : '' ?>">
      <?= $survival['percent'] === null ? 'No data' : (int) $survival['percent'] . '%' ?>
    </div>
    <div class="metric-note">
      <?= $survival['eligible'] === 0
            ? 'No patient has yet reached the 1-year milestone.'
            : $survival['alive'] . ' of ' . $survival['eligible'] . ' patients past the 1-year milestone.' ?>
    </div>
  </div>

  <div class="metric">
    <div class="metric-top"><div class="metric-label">Registry completeness</div><span class="badge purple">Data quality</span></div>
    <div class="metric-value <?= $completeness === null ? 'muted' : '' ?>">
      <?= $completeness === null ? 'No data' : (int) $completeness . '%' ?>
    </div>
    <div class="metric-note">Core pathway fields populated across demographics, staging, MDT and treatment.</div>
    <div class="progress"><div class="bar purple" style="width: <?= Support::barWidth($completeness) ?>%"></div></div>
  </div>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div>
      <h3>Care Continuum Map</h3>
      <p>End-to-end patient journey from first lesion detection to long-term survivorship.</p>
    </div>
    <span class="badge teal">10 registry phases</span>
  </div>
  <div class="card-body">
    <div class="continuum">
      <?php
      $steps = [
          ['detection', 'Detection & Referral', 'Lesion first detected, referral source, referral date, first specialist appointment.'],
          ['diagnosis', 'Diagnostic Pathway', 'Clinical assessment, lesion site, biopsy date, histopathology, diagnosis confirmation.'],
          ['staging', 'Staging & MDT', 'Clinical TNM, imaging, clinical stage, MDT discussion and recommendation.'],
          ['treatment', 'Treatment Planning', 'Curative or palliative intent; surgery, RT, chemotherapy or combination.'],
          ['surgery', 'Surgery', 'Procedure, surgeon, reconstruction, ICU stay, hospital stay and complications.'],
          ['adjuvant', 'Adjuvant Therapy', 'Radiotherapy start, completion and dose; chemotherapy regimen and cycles.'],
          ['rehab', 'Rehabilitation', 'Speech, swallowing, nutrition, feeding tube duration, mouth opening and diet.'],
          ['survivorship', 'Survivorship', '2-week to 60-month follow-up schedule, surveillance examination and imaging.'],
          ['recurrence', 'Recurrence', 'Local, regional and distant recurrence date, site and subsequent treatment.'],
          ['outcomes', 'Outcomes', 'Disease-free survival, overall survival, PROMs and return-to-function metrics.'],
      ];
      foreach ($steps as $index => [$slug, $heading, $description]): ?>
        <a class="step" href="<?= Support::e(Support::url($slug)) ?>" style="text-decoration:none; color:inherit">
          <div class="step-number"><?= $index + 1 ?></div>
          <h4><?= Support::e($heading) ?></h4>
          <p><?= Support::e($description) ?></p>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div style="height:16px"></div>

<div class="grid two">
  <div class="card">
    <div class="card-header">
      <div><h3>Stage Distribution</h3><p>Clinical stage at diagnosis. Stage IV groups IVA–IVC.</p></div>
      <span class="badge blue"><?= (int) $stageTotal ?> patients</span>
    </div>
    <div class="card-body donut-wrap">
      <?php if ($stageTotal === 0): ?>
        <div class="empty-state"><strong>No staged patients</strong>Stage data will appear once staging records exist.</div>
      <?php else: ?>
        <div class="donut" style="background: conic-gradient(<?= $donut ?>)" role="img"
             aria-label="Stage distribution: <?= Support::e(implode(', ', array_map(fn($k, $v) => "$k: $v", array_keys($stages), $stages))) ?>"></div>
        <div class="legend">
          <?php
          $swatchClass = ['I' => '', 'II' => 'blue', 'III' => 'orange', 'IV' => 'purple', 'Pending' => 'gray'];
          foreach ($stages as $stage => $count):
              $pct = Support::percent($count, max(1, $stageTotal));
          ?>
            <div class="legend-row">
              <span class="legend-key">
                <span class="swatch <?= Support::e($swatchClass[$stage]) ?>"></span>
                <?= $stage === 'Pending' ? 'Pending' : 'Stage ' . Support::e($stage) ?>
              </span>
              <strong><?= (int) $pct ?>% <span style="color:var(--muted); font-weight:600">(<?= (int) $count ?>)</span></strong>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Tumour Site Volume</h3><p>Cases by primary oral cavity site.</p></div>
      <span class="badge teal">Top sites</span>
    </div>
    <div class="card-body chart-bars">
      <?php if ($sites === []): ?>
        <div class="empty-state"><strong>No lesion sites recorded</strong>Add a diagnostic record to populate this chart.</div>
      <?php else: ?>
        <?php foreach (array_slice($sites, 0, 7, true) as $site => $count): ?>
          <div class="bar-row">
            <span><?= Support::e($site) ?></span>
            <div class="bar-track">
              <div class="bar-fill" style="width: <?= Support::barWidth(($count / $siteMax) * 100) ?>%"></div>
            </div>
            <strong><?= (int) $count ?></strong>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<div style="height:16px"></div>

<div class="split">
  <div class="card">
    <div class="card-header">
      <div><h3>Active Patient Flow</h3><p>Worklist grouped by the patient's current care status.</p></div>
      <span class="badge purple">Live worklist</span>
    </div>
    <div class="card-body kanban">
      <?php foreach ($lanes as $laneName => $laneRows): ?>
        <div class="lane">
          <h4><?= Support::e($laneName) ?> (<?= count($laneRows) ?>)</h4>
          <?php if ($laneRows === []): ?>
            <p style="color:var(--muted); font-size:12px; margin:0">No patients.</p>
          <?php endif; ?>
          <?php foreach (array_slice($laneRows, 0, 5) as $row): ?>
            <a class="patient-mini" style="display:block; text-decoration:none; color:inherit"
               href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $row['id']])) ?>">
              <strong><?= Support::e($row['mrn']) ?></strong>
              <span>
                <?= Support::show($row['lesion_site'], 'Site not recorded') ?><?php
                if (!empty($row['clinical_stage'])) {
                    echo ' · Stage ' . Support::e($row['clinical_stage']);
                }
                ?>
              </span>
            </a>
          <?php endforeach; ?>
          <?php if (count($laneRows) > 5): ?>
            <p style="color:var(--muted); font-size:12px; margin:0">+<?= count($laneRows) - 5 ?> more</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Priority Alerts</h3><p>Generated from the current data, not hard-coded.</p></div>
    </div>
    <div class="card-body alert-list">
      <?php foreach ($alerts as $alert): ?>
        <a class="alert" style="text-decoration:none; color:inherit"
           href="<?= Support::e(Support::url($alert['page'])) ?>">
          <div class="alert-icon"><?= Support::e($alert['icon']) ?></div>
          <div>
            <h4><?= Support::e($alert['title']) ?></h4>
            <p><?= Support::e($alert['detail']) ?></p>
          </div>
          <span class="<?= Support::e($alert['badge']) ?>">Review</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
