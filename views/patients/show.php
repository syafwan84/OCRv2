<?php

/** @var array $patient */

use Registry\Auth;
use Registry\Form;
use Registry\Metrics;
use Registry\Support;

$detection = $patient['detection'];
$diagnosis = $patient['diagnosis'];
$staging   = $patient['staging'];
$plan      = $patient['treatment_plan'];
$surgery   = $patient['surgery'];
$adjuvant  = $patient['adjuvant'];
$outcomes  = $patient['outcomes'];

// Flatten for the completeness helper, which expects the joined-row shape.
$flat = array_merge($detection, $diagnosis, $staging, $plan, $surgery, $outcomes);
$completeness = Metrics::completenessFor($flat);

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
    <div class="card pad">
      <h3>Demographics</h3>
      <div style="height:12px"></div>
      <div class="form-grid">
        <?= Form::readonly('MRN', $patient['mrn']) ?>
        <?= Form::readonly('IC / Passport', $patient['ic_passport']) ?>
        <?= Form::readonly('Age', $patient['age']) ?>
        <?= Form::readonly('Sex', $patient['sex']) ?>
        <?= Form::readonly('Ethnicity', $patient['ethnicity']) ?>
        <?= Form::readonly('Occupation', $patient['occupation']) ?>
        <?= Form::readonly('Contact number', $patient['phone']) ?>
        <?= Form::readonly('Address', $patient['address']) ?>
      </div>

      <div style="height:16px"></div>
      <h3>Risk Profile</h3>
      <div style="height:10px"></div>
      <?php if ($patient['risk_factors'] === []): ?>
        <p>No risk factors recorded.</p>
      <?php else: ?>
        <div class="chips">
          <?php foreach ($patient['risk_factors'] as $factor): ?>
            <span class="chip selected"><?= Support::e($factor) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-header"><div><h3>Clinical Summary</h3><p>Key values across the care continuum.</p></div></div>
      <div class="card-body">
        <div class="form-grid">
          <?= Form::readonly('Lesion site', $diagnosis['lesion_site'] ?? null) ?>
          <?= Form::readonly('Histology', $diagnosis['histology_type'] ?? null) ?>
          <?= Form::readonly('Clinical stage', $staging['clinical_stage'] ?? null) ?>
          <?= Form::readonly('cTNM', trim(($staging['ct_category'] ?? '') . ' ' . ($staging['cn_category'] ?? '') . ' ' . ($staging['cm_category'] ?? ''))) ?>
          <?= Form::readonly('Margins', $diagnosis['margins'] ?? null) ?>
          <?= Form::readonly('ENE', $diagnosis['ene'] ?? null) ?>
          <?= Form::readonly('Treatment intent', $plan['intent'] ?? null) ?>
          <?= Form::readonly('Modalities', $plan['modalities'] ?? null) ?>
          <?= Form::readonly('Procedure', $surgery['procedure_name'] ?? null) ?>
          <?= Form::readonly('Reconstruction', $surgery['reconstruction'] ?? null) ?>
          <?= Form::readonly('Radiotherapy', $adjuvant['rt_dose'] ?? null) ?>
          <?= Form::readonly('Chemotherapy', $adjuvant['chemo_regimen'] ?? null) ?>
        </div>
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
    <div class="card">
      <div class="card-header"><div><h3>Care Pathway</h3><p>Recorded milestone dates.</p></div></div>
      <div class="card-body timeline">
        <?php
        $milestones = [
            ['D', 'Lesion detected', $detection['date_detected'] ?? null],
            ['R', 'Referral received', $detection['referral_received_date'] ?? null],
            ['C', 'First consultation', $detection['first_appointment_date'] ?? null],
            ['B', 'Biopsy', $diagnosis['biopsy_date'] ?? null],
            ['H', 'Histopathology', $diagnosis['histopath_date'] ?? null],
            ['X', 'Diagnosis confirmed', $diagnosis['diagnosis_date'] ?? null],
            ['M', 'MDT discussion', $staging['mdt_date'] ?? null],
            ['T', 'Treatment start', $plan['actual_start_date'] ?? ($surgery['surgery_date'] ?? null)],
        ];
        foreach ($milestones as [$letter, $label, $date]): ?>
          <div class="timeline-item">
            <div class="dot"><?= Support::e($letter) ?></div>
            <div><h4><?= Support::e($label) ?></h4><span><?= $date ? Support::date($date) : 'Not recorded' ?></span></div>
            <strong><?= $date ? '✓' : '—' ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><div><h3>Follow-up Schedule</h3><p><?= count($patient['followups']) ?> timepoint(s).</p></div></div>
      <?php if ($patient['followups'] === []): ?>
        <div class="empty-state">No follow-up schedule generated yet.</div>
      <?php else: ?>
        <div class="card-body table-wrap">
          <table style="min-width:0">
            <thead><tr><th>Timepoint</th><th>Due</th><th>Status</th></tr></thead>
            <tbody>
              <?php foreach ($patient['followups'] as $followup): ?>
                <tr>
                  <td><?= Support::e($followup['timepoint']) ?></td>
                  <td><?= Support::date($followup['due_date']) ?></td>
                  <td>
                    <span class="badge <?= $followup['status'] === 'Completed' ? 'green' : ($followup['status'] === 'Missed' ? 'red' : 'blue') ?>">
                      <?= Support::e($followup['status']) ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
