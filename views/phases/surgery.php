<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$s        = $patient['surgery'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];
?>
<div class="page-title">
  <div>
    <h2>Surgical Treatment</h2>
    <p>Operation details, reconstruction method and postoperative outcomes.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <?php View::partial('partials/no_patient'); ?>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('surgery', ['action' => 'save'])) ?>"<?= Form::lockable(!empty($patient['surgery'])) ?>>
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

<?php endif; ?>
