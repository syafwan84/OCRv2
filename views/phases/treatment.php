<?php

/** @var array|null $patient @var array $patients @var string $page @var array $metricFilters */

use Registry\Auth;
use Registry\Csrf;
use Registry\Database;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$t        = $patient['treatment_plan'] ?? [];
$s        = $patient['staging'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];

$target = Vocabulary::QUALITY_TARGETS['mdt_to_treatment'][1];

// Everyone sitting between an MDT recommendation and a treatment start.
$worklist = Database::all(
    'SELECT p.id, p.mrn, dg.diagnosis_date, st.mdt_date, st.mdt_recommendation,
            tp.planned_start_date, tp.actual_start_date, sg.surgery_date
     FROM patients p
     JOIN staging st ON st.patient_id = p.id
     LEFT JOIN diagnosis dg ON dg.patient_id = p.id
     LEFT JOIN treatment_plan tp ON tp.patient_id = p.id
     LEFT JOIN surgery sg ON sg.patient_id = p.id
     WHERE st.mdt_date IS NOT NULL
       AND tp.actual_start_date IS NULL
       AND sg.surgery_date IS NULL
     ORDER BY st.mdt_date'
);
?>
<div class="page-title">
  <div>
    <h2>Treatment Planning</h2>
    <p>Planned modality, treatment intent and the interval from MDT recommendation to treatment initiation.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state"><strong>No patients in the registry yet</strong>Add a patient first.</div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('treatment', ['action' => 'save'])) ?>">
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="grid two">
    <div class="card pad">
      <h3>Treatment Intent</h3>
      <p>Curative and palliative pathways are tracked separately.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::select('intent', 'Intent', Vocabulary::TREATMENT_INTENT, $t['intent'] ?? ($s['intent'] ?? ''), $ro) ?>
        <?= Form::date('planned_start_date', 'Planned start date', $t['planned_start_date'] ?? '', $ro) ?>
        <?= Form::date('actual_start_date', 'Actual start date', $t['actual_start_date'] ?? '', $ro) ?>
      </div>
    </div>

    <div class="card pad">
      <h3>Planned Modalities</h3>
      <p>Supports single or multimodality treatment plans.</p>
      <div style="height:12px"></div>
      <?= Form::chips('modalities', Vocabulary::MODALITIES, Support::fromCsv($t['modalities'] ?? null), $readonly) ?>

      <div style="height:14px"></div>
      <?= Form::textarea('notes', 'Planning notes', $t['notes'] ?? '', $ro) ?>

      <?php if (!$readonly): ?>
        <div class="form-actions"><button type="submit" class="button primary">Save treatment plan</button></div>
      <?php endif; ?>
    </div>
  </div>
</form>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div><h3>Treatment Planning Worklist</h3><p>Patients discussed at MDT whose treatment has not yet started.</p></div>
    <span class="badge green">Target &lt;<?= (int) $target ?> days</span>
  </div>

  <?php if ($worklist === []): ?>
    <div class="empty-state"><strong>Nothing pending</strong>Every patient discussed at MDT has a treatment start recorded.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead>
          <tr><th>MRN</th><th>Diagnosis</th><th>MDT date</th><th>Recommendation</th><th>Planned start</th><th>Days since MDT</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($worklist as $row):
              $waiting = Support::daysBetween($row['mdt_date'], date('Y-m-d'));
              [$badge, $text] = match (true) {
                  $waiting === null      => ['badge', 'Unknown'],
                  $waiting > $target     => ['badge red', 'Escalate'],
                  empty($row['planned_start_date']) => ['badge orange', 'Date needed'],
                  default                => ['badge green', 'On track'],
              };
          ?>
            <tr>
              <td><a class="linkish" href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $row['id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
              <td><?= Support::date($row['diagnosis_date']) ?></td>
              <td><?= Support::date($row['mdt_date']) ?></td>
              <td><?= Support::show($row['mdt_recommendation']) ?></td>
              <td><?= Support::date($row['planned_start_date'], 'Pending') ?></td>
              <td><?= $waiting === null ? '—' : (int) $waiting ?></td>
              <td><span class="<?= Support::e($badge) ?>"><?= Support::e($text) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>
