<?php

/** @var array $metricFilters */

use Registry\Auth;
use Registry\Metrics;
use Registry\PatientRepository;
use Registry\Support;

$f = $metricFilters;

$total     = Metrics::totalPatients($f);
$newCases  = Metrics::newCases($f);
$intervals = Metrics::allIntervals($f);

$marginPositivity = Metrics::marginPositivity($f);
$recurrenceRate   = Metrics::recurrenceRate($f);
$survival         = Metrics::survival(12, $f);
$survival3        = Metrics::survival(36, $f);
$completeness     = Metrics::completeness($f);

$stages = Metrics::stageDistribution($f);
$sites  = Metrics::siteDistribution($f);
$lanes  = Metrics::worklist($f);
$alerts = Metrics::alerts();

// Registry-wide outcomes (relocated here from the per-patient Outcomes page).
$rtf          = Metrics::returnToFunction($f);
$rtfComposite = Metrics::returnToFunctionComposite($f);
$diseaseFree  = $recurrenceRate === null ? null : 100 - $recurrenceRate;

// Operational worklists (relocated here from the individual Patient Care pages).
$treatmentDue = PatientRepository::treatmentWorklist(8);
$surveillance = PatientRepository::followupsDue(30);
$adjuvantQ    = PatientRepository::adjuvantQueue(8);
$mdtTarget    = \Registry\Vocabulary::QUALITY_TARGETS['mdt_to_treatment'][1];

// Build the donut's conic-gradient from the real stage split.
$stageColours = [
    'I'       => 'var(--brand)',
    'II'      => 'var(--blue)',
    'III'     => 'var(--accent)',
    'IV'      => 'var(--purple)',
    'Pending' => '#b3aec4',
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
    ? '#e6e3ef 0 100%'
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
        <div class="donut-stage" data-donut>
          <div class="donut" style="background: conic-gradient(<?= $donut ?>)" role="img"
               aria-label="Stage distribution: <?= Support::e(implode(', ', array_map(fn($k, $v) => "$k: $v", array_keys($stages), $stages))) ?>"></div>
          <div class="donut-hl" aria-hidden="true"></div>
          <div class="donut-center" aria-hidden="true">
            <strong data-donut-value><?= (int) $stageTotal ?></strong>
            <span data-donut-label>staged</span>
          </div>
        </div>
        <div class="legend">
          <?php
          $swatchClass = ['I' => '', 'II' => 'blue', 'III' => 'orange', 'IV' => 'purple', 'Pending' => 'gray'];
          $legendCursor = 0.0;
          foreach ($stages as $stage => $count):
              $pct   = Support::percent($count, max(1, $stageTotal));
              $slice = ($count / max(1, $stageTotal)) * 100;
              $from  = $legendCursor;
              $legendCursor += $slice;
              $href  = $stage === 'Pending' ? '' : Support::url('patients', array_filter(['stage' => $stage, 'year' => $f['year'] ?? '', 'site' => $f['site'] ?? '']));
          ?>
            <<?= $href !== '' && $count > 0 ? 'a href="' . Support::e($href) . '"' : 'div' ?> class="legend-row"
                 data-segment data-from="<?= round($from, 3) ?>" data-to="<?= round($legendCursor, 3) ?>"
                 data-count="<?= (int) $count ?>" data-pct="<?= (int) $pct ?>"
                 data-label="<?= $stage === 'Pending' ? 'Pending' : 'Stage ' . Support::e($stage) ?>">
              <span class="legend-key">
                <span class="swatch <?= Support::e($swatchClass[$stage]) ?>"></span>
                <?= $stage === 'Pending' ? 'Pending' : 'Stage ' . Support::e($stage) ?>
              </span>
              <strong><?= (int) $pct ?>% <span style="color:var(--muted); font-weight:600">(<?= (int) $count ?>)</span></strong>
            </<?= $href !== '' && $count > 0 ? 'a' : 'div' ?>>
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
          <a class="bar-row" href="<?= Support::e(Support::url('patients', array_filter(['site' => $site, 'year' => $f['year'] ?? '', 'stage' => $f['stage'] ?? '']))) ?>"
             title="Show <?= (int) $count ?> patient<?= $count === 1 ? '' : 's' ?> with <?= Support::e($site) ?>">
            <span><?= Support::e($site) ?></span>
            <div class="bar-track">
              <div class="bar-fill" style="width: <?= Support::barWidth(($count / $siteMax) * 100) ?>%"></div>
            </div>
            <strong><?= (int) $count ?></strong>
          </a>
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
    <?php
    // Each lane drops patients into one care status. "Treatment due" also
    // holds "Surgery planned"; moving a card within its own lane changes nothing.
    $laneStatus = [
        'Awaiting biopsy' => 'Awaiting biopsy',
        'MDT pending'     => 'MDT pending',
        'Treatment due'   => 'Treatment due',
        'Follow-up due'   => 'Surveillance',
    ];
    $canMove = Auth::canEdit();
    ?>
    <div class="card-body kanban"
         <?php if ($canMove): ?>
           data-flow-board
           data-endpoint="<?= Support::e(Support::url('patients', ['action' => 'move-status'])) ?>"
           data-csrf="<?= Support::e(\Registry\Csrf::token()) ?>"
         <?php endif; ?>>
      <?php foreach ($lanes as $laneName => $laneRows): ?>
        <div class="lane" data-lane-status="<?= Support::e($laneStatus[$laneName] ?? '') ?>" data-lane-name="<?= Support::e($laneName) ?>">
          <h4><?= Support::e($laneName) ?> (<span class="lane-count"><?= count($laneRows) ?></span>)</h4>
          <p class="lane-empty" <?= $laneRows === [] ? '' : 'hidden' ?>>No patients.</p>
          <?php foreach (array_slice($laneRows, 0, 5) as $row): ?>
            <a class="patient-mini"
               href="<?= Support::e(Support::url('summary', ['patient_id' => $row['id']])) ?>"
               data-patient-id="<?= (int) $row['id'] ?>"
               data-status="<?= Support::e($row['care_status']) ?>"
               data-mrn="<?= Support::e($row['mrn']) ?>"
               <?= $canMove ? 'aria-roledescription="draggable patient card" aria-describedby="flow-help"' : '' ?>>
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
            <p class="lane-more">+<?= count($laneRows) - 5 ?> more</p>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if ($canMove): ?>
      <p class="flow-help" id="flow-help">
        Drag a patient to another column to change their care status. With a keyboard,
        focus a card, press Space to pick it up, use ← → to choose a column, then Space to drop.
      </p>
    <?php endif; ?>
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

<div style="height:16px"></div>

<h3 style="margin:0 0 12px; letter-spacing:-0.02em">Action worklists</h3>

<div class="grid two">
  <div class="card">
    <div class="card-header">
      <div><h3>Treatment Planning Due</h3><p>Discussed at MDT, treatment not yet started.</p></div>
      <span class="badge green">Target &lt;<?= (int) $mdtTarget ?>d</span>
    </div>
    <?php if ($treatmentDue === []): ?>
      <div class="empty-state">Every patient discussed at MDT has a treatment start recorded.</div>
    <?php else: ?>
      <div class="card-body table-wrap">
        <table style="min-width:0">
          <thead><tr><th>MRN</th><th>MDT date</th><th>Days since MDT</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($treatmentDue as $row):
                $waiting = Support::daysBetween($row['mdt_date'], date('Y-m-d'));
                [$badge, $text] = match (true) {
                    $waiting === null                 => ['badge', 'Unknown'],
                    $waiting > $mdtTarget             => ['badge red', 'Escalate'],
                    empty($row['planned_start_date']) => ['badge orange', 'Date needed'],
                    default                           => ['badge green', 'On track'],
                };
            ?>
              <tr>
                <td><a class="linkish" href="<?= Support::e(Support::url('summary', ['patient_id' => $row['id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
                <td><?= Support::date($row['mdt_date']) ?></td>
                <td><?= $waiting === null ? '—' : (int) $waiting ?></td>
                <td><span class="<?= Support::e($badge) ?>"><?= Support::e($text) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Surveillance Due</h3><p>Incomplete follow-ups due within 30 days.</p></div>
      <span class="badge blue"><?= count($surveillance) ?> due</span>
    </div>
    <?php if ($surveillance === []): ?>
      <div class="empty-state">No outstanding follow-up appointments in the next 30 days.</div>
    <?php else: ?>
      <div class="card-body table-wrap">
        <table style="min-width:0">
          <thead><tr><th>MRN</th><th>Timepoint</th><th>Due date</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach (array_slice($surveillance, 0, 8) as $row): ?>
              <tr>
                <td><a class="linkish" href="<?= Support::e(Support::url('survivorship', ['patient_id' => $row['patient_id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
                <td><?= Support::e($row['timepoint']) ?></td>
                <td><?= Support::date($row['due_date']) ?></td>
                <td><span class="badge <?= $row['due_date'] < date('Y-m-d') ? 'orange' : 'blue' ?>"><?= Support::e($row['status']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div><h3>Adjuvant Therapy Queue</h3><p>Patients referred for oncology handover.</p></div>
  </div>
  <?php if ($adjuvantQ === []): ?>
    <div class="empty-state">Nothing has been referred for adjuvant therapy yet.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Indication</th><th>RT start</th><th>Chemo regimen</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($adjuvantQ as $row):
              $badge = match ($row['rt_status']) {
                  'Completed' => 'badge green',
                  'Ongoing'   => 'badge blue',
                  'Delayed'   => 'badge red',
                  'Planned'   => 'badge orange',
                  default     => 'badge',
              };
          ?>
            <tr>
              <td><a class="linkish" href="<?= Support::e(Support::url('summary', ['patient_id' => $row['id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
              <td><?= Support::show($row['indication']) ?></td>
              <td><?= Support::date($row['rt_start'], 'Pending') ?></td>
              <td><?= Support::show($row['chemo_regimen'], 'Not planned') ?></td>
              <td><span class="<?= Support::e($badge) ?>"><?= Support::show($row['rt_status'], 'Not set') ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div style="height:16px"></div>

<div class="page-title" style="margin-bottom:12px">
  <div><h3 style="margin:0; letter-spacing:-0.02em">Registry outcomes</h3></div>
  <a class="button ghost" href="<?= Support::e(Support::url('export', $f)) ?>">Export Research Dataset (CSV)</a>
</div>

<div class="grid four">
  <div class="metric">
    <div class="metric-label">Disease-free</div>
    <div class="metric-value <?= $diseaseFree === null ? 'muted' : '' ?>"><?= $diseaseFree === null ? 'No data' : (int) $diseaseFree . '%' ?></div>
    <div class="metric-note">Patients with no recorded recurrence event.</div>
  </div>
  <div class="metric">
    <div class="metric-label">1-year survival</div>
    <div class="metric-value <?= $survival['percent'] === null ? 'muted' : '' ?>"><?= $survival['percent'] === null ? 'No data' : (int) $survival['percent'] . '%' ?></div>
    <div class="metric-note"><?= $survival['eligible'] ?> patient(s) past the milestone.</div>
  </div>
  <div class="metric">
    <div class="metric-label">3-year survival</div>
    <div class="metric-value <?= $survival3['percent'] === null ? 'muted' : '' ?>"><?= $survival3['percent'] === null ? 'No data' : (int) $survival3['percent'] . '%' ?></div>
    <div class="metric-note"><?= $survival3['eligible'] ?> patient(s) past the milestone.</div>
  </div>
  <div class="metric">
    <div class="metric-label">Return to function</div>
    <div class="metric-value <?= $rtfComposite === null ? 'muted' : '' ?>"><?= $rtfComposite === null ? 'No data' : (int) $rtfComposite . '%' ?></div>
    <div class="metric-note">Composite across employment, nutrition, smoking cessation and reintegration.</div>
  </div>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header"><div><h3>Return to Normal Function</h3><p>Survivorship goals beyond disease control.</p></div></div>
  <div class="card-body chart-bars">
    <?php foreach ($rtf as $domain => $percent): ?>
      <div class="bar-row">
        <span><?= Support::e($domain) ?></span>
        <div class="bar-track"><div class="bar-fill" style="width: <?= Support::barWidth($percent) ?>%"></div></div>
        <strong><?= $percent === null ? '—' : (int) $percent . '%' ?></strong>
      </div>
    <?php endforeach; ?>
  </div>
</div>
