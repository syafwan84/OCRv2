<?php

/** @var array|null $patient */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\Vocabulary;

$isEdit = $patient !== null;
?>
<div class="page-title">
  <div>
    <h2><?= $isEdit ? 'Edit Patient' : 'New Patient' ?></h2>
    <p>
      <?= $isEdit
            ? 'Update demographics, identifiers and risk profile for ' . Support::e($patient['mrn']) . '.'
            : 'Register a new patient. Clinical phases are recorded from their own pages once the record exists.' ?>
    </p>
  </div>
  <a class="button ghost" href="<?= Support::e(Support::url('patients')) ?>">Back to registry</a>
</div>

<form method="post" action="<?= Support::e(Support::url('patients', ['action' => 'save'])) ?>"<?= Form::lockable($isEdit) ?>>
  <?= Csrf::field() ?>
  <?php if ($isEdit): ?>
    <input type="hidden" name="id" value="<?= (int) $patient['id'] ?>">
  <?php endif; ?>

  <div class="card pad">
    <h3>Core Patient Fields</h3>
    <p>Demographics and identifiers used across every registry module.</p>
    <div style="height:14px"></div>

    <div class="form-grid">
      <?= Form::text('mrn', 'MRN *', $patient['mrn'] ?? '', ['required' => true, 'placeholder' => 'OC-2026-001']) ?>
      <?= Form::text('name', 'Full name *', $patient['name'] ?? '', ['required' => true]) ?>
      <?= Form::text('ic_passport', 'IC / Passport', $patient['ic_passport'] ?? '') ?>
      <?= Form::number('age', 'Age', $patient['age'] ?? '', ['min' => 0, 'max' => 120]) ?>
      <?= Form::select('sex', 'Sex', Vocabulary::SEX, $patient['sex'] ?? '') ?>
      <?= Form::select('ethnicity', 'Ethnicity', Vocabulary::ETHNICITY, $patient['ethnicity'] ?? '') ?>
      <?= Form::text('occupation', 'Occupation', $patient['occupation'] ?? '') ?>
      <?= Form::text('phone', 'Contact number', $patient['phone'] ?? '') ?>
      <?= Form::select('care_status', 'Care status', Vocabulary::CARE_STATUS, $patient['care_status'] ?? 'Registered') ?>
      <?= Form::select('vital_status', 'Vital status', Vocabulary::VITAL_STATUS, $patient['vital_status'] ?? 'Alive') ?>
    </div>

    <div style="height:12px"></div>
    <?= Form::textarea('address', 'Address', $patient['address'] ?? '') ?>
  </div>

  <div style="height:16px"></div>

  <div class="card pad">
    <h3>Risk Profile</h3>
    <p>Smoking, smokeless tobacco, betel quid, alcohol, HPV, previous OPMD and family history.</p>
    <div style="height:12px"></div>
    <?= Form::chips('risk_factors', Vocabulary::RISK_FACTORS, $patient['risk_factors'] ?? []) ?>
  </div>

  <div class="form-actions">
    <button type="submit" class="button primary"><?= $isEdit ? 'Save changes' : 'Create patient' ?></button>
    <a class="button ghost" href="<?= Support::e(Support::url('patients')) ?>">Cancel</a>

    <?php if ($isEdit && Auth::isAdmin()): ?>
      <span style="flex:1"></span>
    <?php endif; ?>
  </div>
</form>

<?php if ($isEdit && Auth::isAdmin()): ?>
  <div style="height:16px"></div>
  <div class="card pad">
    <h3>Danger zone</h3>
    <p>Deleting moves this patient and every linked clinical record to Deleted Records. Nothing is erased, and an administrator can restore the patient at any time.</p>
    <form method="post" action="<?= Support::e(Support::url('patients', ['action' => 'delete'])) ?>" class="form-actions">
      <?= Csrf::field() ?>
      <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
      <button type="submit" class="button danger"
              data-confirm="Move <?= Support::e($patient['mrn']) ?> to Deleted Records? It will be hidden from the registry and dashboards until an administrator restores it.">
        Delete patient
      </button>
    </form>
  </div>
<?php endif; ?>
