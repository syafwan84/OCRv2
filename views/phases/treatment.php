<?php

/** @var array|null $patient @var array $patients @var string $page @var array $metricFilters */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$t        = $patient['treatment_plan'] ?? [];
$s        = $patient['staging'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];
?>
<div class="page-title">
  <div>
    <h2>Treatment Planning</h2>
    <p>Planned modality, treatment intent and the interval from MDT recommendation to treatment initiation.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <?php View::partial('partials/no_patient'); ?>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('treatment', ['action' => 'save'])) ?>"<?= Form::lockable(!empty($patient['treatment_plan'])) ?>>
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

<?php endif; ?>
