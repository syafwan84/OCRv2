<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Database;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$a        = $patient['adjuvant'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];

$queue = Database::all(
    'SELECT p.id, p.mrn, a.indication, a.rt_start, a.rt_end, a.rt_dose,
            a.rt_status, a.chemo_regimen, a.cycles_planned, a.cycles_completed
     FROM adjuvant a JOIN patients p ON p.id = a.patient_id
     ORDER BY CASE WHEN a.rt_start IS NULL THEN 0 ELSE 1 END, a.rt_start DESC
     LIMIT 15'
);
?>
<div class="page-title">
  <div>
    <h2>Adjuvant Therapy</h2>
    <p>Radiotherapy, chemotherapy and immunotherapy following surgery, or as the primary oncological treatment.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state"><strong>No patients in the registry yet</strong>Add a patient first.</div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('adjuvant', ['action' => 'save'])) ?>">
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="grid two">
    <div class="card pad">
      <h3>Radiotherapy</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::text('indication', 'Indication', $a['indication'] ?? '', $ro + ['placeholder' => 'e.g. positive margin, ENE']) ?>
        <?= Form::select('rt_status', 'RT status', Vocabulary::RT_STATUS, $a['rt_status'] ?? '', $ro) ?>
        <?= Form::date('rt_start', 'RT started', $a['rt_start'] ?? '', $ro) ?>
        <?= Form::date('rt_end', 'RT completed', $a['rt_end'] ?? '', $ro) ?>
        <?= Form::text('rt_dose', 'Dose / fractions', $a['rt_dose'] ?? '', $ro + ['placeholder' => '60 Gy / 30 fractions']) ?>
      </div>

      <?php $rtDays = Support::daysBetween($a['rt_start'] ?? null, $a['rt_end'] ?? null); ?>
      <?php if ($rtDays !== null): ?>
        <div style="height:10px"></div>
        <span class="badge blue">Radiotherapy course: <?= (int) $rtDays ?> days</span>
      <?php endif; ?>
    </div>

    <div class="card pad">
      <h3>Chemotherapy</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::text('chemo_regimen', 'Regimen', $a['chemo_regimen'] ?? '', $ro + ['placeholder' => 'Cisplatin-based']) ?>
        <?= Form::number('cycles_planned', 'Cycles planned', $a['cycles_planned'] ?? '', $ro + ['min' => 0, 'max' => 20]) ?>
        <?= Form::number('cycles_completed', 'Cycles completed', $a['cycles_completed'] ?? '', $ro + ['min' => 0, 'max' => 20]) ?>
      </div>

      <div style="height:12px"></div>
      <?= Form::textarea('toxicity_notes', 'Toxicity notes', $a['toxicity_notes'] ?? '', $ro) ?>

      <?php if (!$readonly): ?>
        <div class="form-actions"><button type="submit" class="button primary">Save adjuvant record</button></div>
      <?php endif; ?>
    </div>
  </div>
</form>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header"><div><h3>Adjuvant Therapy Queue</h3><p>Patients requiring oncology handover based on final pathology and the MDT decision.</p></div></div>

  <?php if ($queue === []): ?>
    <div class="empty-state"><strong>No adjuvant records</strong>Nothing has been referred for adjuvant therapy yet.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Indication</th><th>RT start</th><th>RT completion</th><th>Dose</th><th>Chemo regimen</th><th>Cycles</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($queue as $row):
              $badge = match ($row['rt_status']) {
                  'Completed' => 'badge green',
                  'Ongoing'   => 'badge blue',
                  'Delayed'   => 'badge red',
                  'Planned'   => 'badge orange',
                  default     => 'badge',
              };
          ?>
            <tr>
              <td><a class="linkish" href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $row['id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
              <td><?= Support::show($row['indication']) ?></td>
              <td><?= Support::date($row['rt_start'], 'Pending') ?></td>
              <td><?= Support::date($row['rt_end'], 'Pending') ?></td>
              <td><?= Support::show($row['rt_dose'], 'Pending') ?></td>
              <td><?= Support::show($row['chemo_regimen'], 'Not planned') ?></td>
              <td>
                <?= $row['cycles_planned'] === null
                      ? '—'
                      : Support::e(($row['cycles_completed'] ?? 0) . ' / ' . $row['cycles_planned']) ?>
              </td>
              <td><span class="<?= Support::e($badge) ?>"><?= Support::show($row['rt_status'], 'Not set') ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php endif; ?>
