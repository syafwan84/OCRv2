<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Database;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$s        = $patient['surgery'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];

$operated = Database::all(
    'SELECT p.id, p.mrn, s.procedure_name, s.reconstruction, s.icu_days,
            s.hospital_days, s.complications, s.discharge_status, s.surgery_date
     FROM surgery s JOIN patients p ON p.id = s.patient_id
     WHERE s.surgery_date IS NOT NULL
     ORDER BY s.surgery_date DESC
     LIMIT 15'
);
?>
<div class="page-title">
  <div>
    <h2>Surgical Treatment</h2>
    <p>Operation details, reconstruction method and postoperative outcomes.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state"><strong>No patients in the registry yet</strong>Add a patient first.</div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('surgery', ['action' => 'save'])) ?>">
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="grid two">
    <div class="card pad">
      <h3>Operation Details</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::date('surgery_date', 'Surgery date', $s['surgery_date'] ?? '', $ro) ?>
        <?= Form::text('procedure_name', 'Procedure', $s['procedure_name'] ?? '', $ro) ?>
        <?= Form::text('surgeon', 'Surgeon / team', $s['surgeon'] ?? '', $ro) ?>
        <?= Form::select('reconstruction', 'Reconstruction', Vocabulary::RECONSTRUCTION, $s['reconstruction'] ?? '', $ro) ?>
      </div>
    </div>

    <div class="card pad">
      <h3>Postoperative Course</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::number('icu_days', 'ICU stay (days)', $s['icu_days'] ?? '', $ro + ['min' => 0]) ?>
        <?= Form::number('hospital_days', 'Hospital stay (days)', $s['hospital_days'] ?? '', $ro + ['min' => 0]) ?>
        <?= Form::text('complications', 'Complications', $s['complications'] ?? '', $ro + ['placeholder' => 'None']) ?>
        <?= Form::select('discharge_status', 'Discharge status', Vocabulary::DISCHARGE_STATUS, $s['discharge_status'] ?? '', $ro) ?>
      </div>

      <?php if (!$readonly): ?>
        <div class="form-actions"><button type="submit" class="button primary">Save surgical record</button></div>
      <?php endif; ?>
    </div>
  </div>
</form>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header"><div><h3>Recent Operations</h3><p>ICU stay, hospital stay and complications across the registry.</p></div></div>

  <?php if ($operated === []): ?>
    <div class="empty-state"><strong>No operations recorded</strong>Surgical records will appear here once entered.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Date</th><th>Procedure</th><th>Reconstruction</th><th>ICU</th><th>Hospital</th><th>Complications</th><th>Discharge</th></tr></thead>
        <tbody>
          <?php foreach ($operated as $row): ?>
            <tr>
              <td><a class="linkish" href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $row['id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
              <td><?= Support::date($row['surgery_date']) ?></td>
              <td><?= Support::show($row['procedure_name']) ?></td>
              <td><?= Support::show($row['reconstruction']) ?></td>
              <td><?= Support::show($row['icu_days'], '—') ?> d</td>
              <td><?= Support::show($row['hospital_days'], '—') ?> d</td>
              <td>
                <?php $complication = $row['complications'] ?: 'None'; ?>
                <span class="badge <?= $complication === 'None' ? 'green' : 'orange' ?>"><?= Support::e($complication) ?></span>
              </td>
              <td><?= Support::show($row['discharge_status']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>
