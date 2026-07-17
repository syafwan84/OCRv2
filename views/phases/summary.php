<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Form;
use Registry\Metrics;
use Registry\PatientRepository;
use Registry\Support;
use Registry\View;

if (!$patient) {
    View::partial('partials/no_patient');
    return;
}

$detection = $patient['detection'];
$diagnosis = $patient['diagnosis'];
$staging   = $patient['staging'];
$plan      = $patient['treatment_plan'];
$surgery   = $patient['surgery'];
$adjuvant  = $patient['adjuvant'];
$outcomes  = $patient['outcomes'];

// Flatten the phase rows for the completeness helper, which expects the joined shape.
$flat = array_merge($detection, $diagnosis, $staging, $plan, $surgery, $outcomes);
$completeness = Metrics::completenessFor($flat);

$timeline    = PatientRepository::timeline($patient);
$tlMetrics   = PatientRepository::timelineSummary($patient, $timeline);

// Dot colour: recurrence and death always stand out; future events go grey;
// otherwise colour by the care phase the event belongs to.
$dotClass = static function (array $event): string {
    if ($event['phase'] === 'recurrence') {
        return 'alert';
    }
    if ($event['phase'] === 'death') {
        return 'death';
    }
    if ($event['future']) {
        return 'future';
    }
    return 'ph-' . $event['phase'];
};

// Legend: phase → readable label (only the phases actually present are shown).
$phaseLabels = [
    'detection'    => 'Detection',
    'diagnosis'    => 'Diagnosis',
    'staging'      => 'Staging & MDT',
    'treatment'    => 'Treatment',
    'surgery'      => 'Surgery',
    'adjuvant'     => 'Adjuvant',
    'anthropometry' => 'Anthropometry',
    'survivorship' => 'Survivorship',
    'recurrence'   => 'Recurrence',
];
$phasesPresent = array_values(array_unique(array_column(
    array_filter($timeline, static fn ($e) => !$e['future'] && isset($phaseLabels[$e['phase']])),
    'phase'
)));

$phaseLinks = [
    'detection'    => 'Detection & Referral',
    'diagnosis'    => 'Diagnostic Pathway',
    'staging'      => 'Staging & MDT',
    'treatment'    => 'Treatment Planning',
    'surgery'      => 'Surgery',
    'adjuvant'     => 'Adjuvant Therapy',
    'rehab'        => 'Rehabilitation',
    'survivorship' => 'Survivorship',
    'recurrence'   => 'Recurrence',
    'outcomes'     => 'Outcomes',
];
?>
<div class="page-title">
  <div>
    <h2><?= Support::e($patient['mrn']) ?> — <?= Support::e($patient['name']) ?></h2>
    <p>
      <span class="badge <?= Support::e(Support::statusColour($patient['care_status'])) ?>"><?= Support::e($patient['care_status']) ?></span>
      <span class="badge"><?= Support::e($patient['vital_status']) ?></span>
      <span class="badge purple"><?= (int) $completeness ?>% complete</span>
    </p>
  </div>
  <div style="display:flex; gap:8px">
    <?php if (Auth::canEdit()): ?>
      <a class="button primary" href="<?= Support::e(Support::url('patients', ['action' => 'edit', 'id' => $patient['id']])) ?>">Edit patient</a>
    <?php endif; ?>
    <a class="button ghost" href="<?= Support::e(Support::url('patients')) ?>">Back to registry</a>
  </div>
</div>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<div class="subnav">
  <?php foreach ($phaseLinks as $slug => $label): ?>
    <a class="badge teal" style="text-decoration:none"
       href="<?= Support::e(Support::url($slug, ['patient_id' => $patient['id']])) ?>">
      <?= Support::e($label) ?>
    </a>
  <?php endforeach; ?>
</div>

<div class="split">
  <div class="stack">
    <div class="card">
      <div class="card-header">
        <div><h3>Care Timeline</h3><p>Every recorded event for this patient, in sequence and relative to today.</p></div>
        <span class="badge blue"><?= count($timeline) ?> event<?= count($timeline) === 1 ? '' : 's' ?></span>
      </div>
      <div class="card-body">
        <?php if ($timeline === []): ?>
          <div class="empty-state" style="padding-top:0">
            <strong>No dated events yet</strong>
            Record detection, diagnosis or treatment dates and they will appear here as a timeline.
          </div>
        <?php else: ?>

          <?php if ($tlMetrics !== []): ?>
            <div class="tl-metrics">
              <?php foreach ($tlMetrics as $m): ?>
                <div class="tl-metric">
                  <span class="tl-metric-label"><?= Support::e($m['label']) ?></span>
                  <strong><?= Support::e($m['value']) ?></strong>
                  <span class="tl-metric-note"><?= Support::e($m['note']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($phasesPresent !== []): ?>
            <div class="tl-legend">
              <?php foreach ($phasesPresent as $ph): ?>
                <span class="tl-legend-item"><span class="tl-swatch ph-<?= Support::e($ph) ?>"></span><?= Support::e($phaseLabels[$ph]) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div class="tl">
            <?php $todayShown = false; ?>
            <?php foreach ($timeline as $event): ?>
              <?php if (!$todayShown && $event['future']): ?>
                <div class="tl-today"><span>Today — <?= Support::date(date('Y-m-d')) ?></span></div>
                <?php $todayShown = true; ?>
              <?php endif; ?>
              <div class="tl-item <?= $event['future'] ? 'is-future' : '' ?>">
                <div class="tl-dot <?= Support::e($dotClass($event)) ?>" aria-hidden="true"><?= Support::e($event['icon']) ?></div>
                <div class="tl-body">
                  <h4><?= Support::e($event['label']) ?></h4>
                  <p>
                    <?= $event['detail'] !== '' ? Support::e($event['detail']) . ' · ' : '' ?>
                    Day <?= (int) $event['day'] ?> of the pathway
                    <?= $event['future'] ? ' · upcoming' : '' ?>
                  </p>
                  <?php if (!empty($event['target'])): ?>
                    <span class="tl-target <?= $event['target']['met'] ? 'ok' : 'over' ?>">
                      <?= $event['target']['met'] ? '✓' : '!' ?>
                      <?= (int) $event['target']['days'] ?>d vs &lt;<?= (int) $event['target']['limit'] ?>d target
                    </span>
                  <?php endif; ?>
                </div>
                <div class="tl-meta">
                  <span class="date"><?= Support::date($event['date']) ?></span>
                  <span class="rel"><?= Support::e($event['relative']) ?></span>
                  <?php if ($event['gap'] !== null && $event['gap'] > 0): ?>
                    <span class="gap">+<?= (int) $event['gap'] ?>d</span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><div><h3>Recurrences</h3><p>All recorded recurrence events.</p></div></div>
      <?php if ($patient['recurrences'] === []): ?>
        <div class="empty-state">No recurrence recorded for this patient.</div>
      <?php else: ?>
        <div class="card-body table-wrap">
          <table>
            <thead><tr><th>Type</th><th>Diagnosed</th><th>Site</th><th>Method</th><th>Treatment</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($patient['recurrences'] as $recurrence): ?>
                <tr>
                  <td><span class="badge red"><?= Support::e($recurrence['recurrence_type']) ?></span></td>
                  <td><?= Support::date($recurrence['date_diagnosed']) ?></td>
                  <td><?= Support::show($recurrence['site']) ?></td>
                  <td><?= Support::show($recurrence['diagnostic_method']) ?></td>
                  <td><?= Support::show($recurrence['treatment']) ?></td>
                  <td><?= Support::show($recurrence['status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="stack">
    <?php $risk = Metrics::riskProfile($patient); ?>
    <div class="card pad">
      <div class="risk-head">
        <div class="risk-score risk-<?= Support::e($risk['band']) ?>">
          <?= (int) $risk['score'] ?><small>/<?= (int) $risk['max'] ?></small>
        </div>
        <div>
          <h3 style="margin:0">Prognostic Risk: <span class="risk-band-<?= Support::e($risk['band']) ?>"><?= Support::e($risk['band']) ?></span></h3>
          <p style="margin:4px 0 0; color:var(--muted); font-size:12px; line-height:1.4">
            Descriptive stratification from known adverse features — <strong>not a prediction</strong>, not for clinical decisions.
          </p>
        </div>
      </div>

      <?php if ($risk['factors'] !== []): ?>
        <div class="risk-factors">
          <?php foreach ($risk['factors'] as $factor): ?>
            <div class="risk-factor <?= $factor['present'] ? 'on' : '' ?>">
              <span><?= Support::e($factor['label']) ?></span>
              <span class="pts">+<?= (int) $factor['points'] ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($risk['missing'] !== []): ?>
        <p style="color:var(--muted); font-size:12px; margin:10px 0 0">
          Not scored (data missing): <?= Support::e(implode(', ', $risk['missing'])) ?>.
        </p>
      <?php endif; ?>
    </div>

    <div class="card pad">
      <h3>Demographics</h3>
      <div style="height:12px"></div>
      <div class="form-grid">
        <?= Form::readonly('IC / Passport', $patient['ic_passport']) ?>
        <?= Form::readonly('Age', $patient['age']) ?>
        <?= Form::readonly('Sex', $patient['sex']) ?>
        <?= Form::readonly('Ethnicity', $patient['ethnicity']) ?>
        <?= Form::readonly('Occupation', $patient['occupation']) ?>
        <?= Form::readonly('Contact', $patient['phone']) ?>
      </div>

      <div style="height:16px"></div>
      <h3>Risk Profile</h3>
      <div style="height:10px"></div>
      <?php if ($patient['risk_factors'] === []): ?>
        <p style="color:var(--muted); font-size:13px; margin:0">No risk factors recorded.</p>
      <?php else: ?>
        <div class="chips">
          <?php foreach ($patient['risk_factors'] as $factor): ?>
            <span class="chip selected"><?= Support::e($factor) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card pad">
      <h3>Clinical Snapshot</h3>
      <div style="height:12px"></div>
      <div class="form-grid">
        <?= Form::readonly('Lesion site', $diagnosis['lesion_site'] ?? null) ?>
        <?= Form::readonly('Histology', $diagnosis['histology_type'] ?? null) ?>
        <?= Form::readonly('Clinical stage', $staging['clinical_stage'] ?? null) ?>
        <?= Form::readonly('cTNM', trim(($staging['ct_category'] ?? '') . ' ' . ($staging['cn_category'] ?? '') . ' ' . ($staging['cm_category'] ?? ''))) ?>
        <?= Form::readonly('Margins', $diagnosis['margins'] ?? null) ?>
        <?= Form::readonly('ENE', $diagnosis['ene'] ?? null) ?>
        <?= Form::readonly('Intent', $plan['intent'] ?? null) ?>
        <?= Form::readonly('Modalities', $plan['modalities'] ?? null) ?>
        <?= Form::readonly('Procedure', $surgery['procedure_name'] ?? null) ?>
        <?= Form::readonly('Radiotherapy', $adjuvant['rt_dose'] ?? null) ?>
      </div>
    </div>
  </div>
</div>
