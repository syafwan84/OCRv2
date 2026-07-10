<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$s        = $patient['staging'] ?? [];
$d        = $patient['diagnosis'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];

$mdtDays = Support::daysBetween($d['diagnosis_date'] ?? null, $s['mdt_date'] ?? null);
$target  = Vocabulary::QUALITY_TARGETS['diagnosis_to_mdt'][1];
?>
<div class="page-title">
  <div>
    <h2>Staging &amp; MDT</h2>
    <p>Clinical TNM, staging imaging, the multidisciplinary team discussion date and its recorded recommendation.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state"><strong>No patients in the registry yet</strong>Add a patient first.</div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<div class="grid four">
  <div class="metric"><div class="metric-label">cT</div><div class="metric-value"><?= Support::show($s['ct_category'] ?? null, '—') ?></div><div class="metric-note">Primary tumour clinical category.</div></div>
  <div class="metric"><div class="metric-label">cN</div><div class="metric-value"><?= Support::show($s['cn_category'] ?? null, '—') ?></div><div class="metric-note">Clinical nodal category.</div></div>
  <div class="metric"><div class="metric-label">cM</div><div class="metric-value"><?= Support::show($s['cm_category'] ?? null, '—') ?></div><div class="metric-note">Distant metastasis category.</div></div>
  <div class="metric">
    <div class="metric-label">Clinical stage</div>
    <div class="metric-value"><?= Support::show($s['clinical_stage'] ?? null, '—') ?></div>
    <div class="metric-note">
      <?php if ($mdtDays === null): ?>
        Diagnosis → MDT interval not yet measurable.
      <?php else: ?>
        Diagnosis → MDT: <?= (int) $mdtDays ?> days (target &lt;<?= (int) $target ?>).
      <?php endif; ?>
    </div>
  </div>
</div>

<div style="height:16px"></div>

<form method="post" action="<?= Support::e(Support::url('staging', ['action' => 'save'])) ?>">
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="grid two">
    <div class="card pad">
      <h3>Clinical TNM</h3>
      <p>Recorded from clinical examination and staging imaging.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::select('ct_category', 'cT category', Vocabulary::T_CATEGORIES, $s['ct_category'] ?? '', $ro) ?>
        <?= Form::select('cn_category', 'cN category', Vocabulary::N_CATEGORIES, $s['cn_category'] ?? '', $ro) ?>
        <?= Form::select('cm_category', 'cM category', Vocabulary::M_CATEGORIES, $s['cm_category'] ?? '', $ro) ?>
        <?= Form::select('clinical_stage', 'Clinical stage group', Vocabulary::STAGES, $s['clinical_stage'] ?? '', $ro) ?>
      </div>

      <div style="height:16px"></div>
      <h3>Imaging Checklist</h3>
      <p>Drives staging completeness and MDT readiness.</p>
      <div style="height:10px"></div>
      <?= Form::chips('imaging', Vocabulary::IMAGING, Support::fromCsv($s['imaging'] ?? null), $readonly) ?>
    </div>

    <div class="card pad">
      <h3>MDT Documentation</h3>
      <p>Date, recommendation, treatment intent and the responsible coordinator.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::date('mdt_date', 'MDT discussion date', $s['mdt_date'] ?? '', $ro) ?>
        <?= Form::select('intent', 'Treatment intent', Vocabulary::TREATMENT_INTENT, $s['intent'] ?? '', $ro) ?>
        <?= Form::text('coordinator', 'MDT coordinator', $s['coordinator'] ?? '', $ro) ?>
      </div>

      <div style="height:12px"></div>
      <?= Form::textarea('mdt_recommendation', 'MDT recommendation', $s['mdt_recommendation'] ?? '', $ro) ?>

      <?php if (!$readonly): ?>
        <div class="form-actions"><button type="submit" class="button primary">Save staging &amp; MDT</button></div>
      <?php endif; ?>
    </div>
  </div>
</form>

<?php endif; ?>
