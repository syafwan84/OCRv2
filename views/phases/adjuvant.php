<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$a        = $patient['adjuvant'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];
?>
<div class="page-title">
  <div>
    <h2>Adjuvant Therapy</h2>
    <p>Radiotherapy, chemotherapy and immunotherapy following surgery, or as the primary oncological treatment.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <?php View::partial('partials/no_patient'); ?>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('adjuvant', ['action' => 'save'])) ?>"<?= Form::lockable(!empty($patient['adjuvant'])) ?>>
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

<?php endif; ?>
