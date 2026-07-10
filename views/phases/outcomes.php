<?php

/** @var array|null $patient @var array $patients @var string $page @var array $metricFilters */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Metrics;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$o        = $patient['outcomes'] ?? [];
$readonly = !Auth::canEdit();
$ro       = $readonly ? ['disabled' => true] : [];
$f        = $metricFilters;

$survival1      = Metrics::survival(12, $f);
$survival3      = Metrics::survival(36, $f);
$recurrenceRate = Metrics::recurrenceRate($f);
$rtf            = Metrics::returnToFunction($f);
$rtfComposite   = Metrics::returnToFunctionComposite($f);

$diseaseFree = $recurrenceRate === null ? null : 100 - $recurrenceRate;
?>
<div class="page-title">
  <div>
    <h2>Outcomes &amp; Research</h2>
    <p>Oncological outcomes, patient-reported outcomes, return to function and dataset readiness for prediction modelling.</p>
  </div>
  <a class="button primary" href="<?= Support::e(Support::url('export', $f)) ?>">Export Research Dataset (CSV)</a>
</div>

<div class="grid four">
  <div class="metric">
    <div class="metric-label">Disease-free</div>
    <div class="metric-value <?= $diseaseFree === null ? 'muted' : '' ?>"><?= $diseaseFree === null ? 'No data' : (int) $diseaseFree . '%' ?></div>
    <div class="metric-note">Patients with no recorded recurrence event.</div>
  </div>
  <div class="metric">
    <div class="metric-label">1-year overall survival</div>
    <div class="metric-value <?= $survival1['percent'] === null ? 'muted' : '' ?>"><?= $survival1['percent'] === null ? 'No data' : (int) $survival1['percent'] . '%' ?></div>
    <div class="metric-note"><?= $survival1['eligible'] ?> patient(s) reached the milestone.</div>
  </div>
  <div class="metric">
    <div class="metric-label">3-year overall survival</div>
    <div class="metric-value <?= $survival3['percent'] === null ? 'muted' : '' ?>"><?= $survival3['percent'] === null ? 'No data' : (int) $survival3['percent'] . '%' ?></div>
    <div class="metric-note"><?= $survival3['eligible'] ?> patient(s) reached the milestone.</div>
  </div>
  <div class="metric">
    <div class="metric-label">Return to function</div>
    <div class="metric-value <?= $rtfComposite === null ? 'muted' : '' ?>"><?= $rtfComposite === null ? 'No data' : (int) $rtfComposite . '%' ?></div>
    <div class="metric-note">Composite of employment, nutrition, smoking cessation and social reintegration.</div>
  </div>
</div>

<div style="height:16px"></div>

<div class="grid two">
  <div class="card">
    <div class="card-header"><div><h3>Return to Normal Function</h3><p>Survivorship goals beyond disease control.</p></div></div>
    <div class="card-body chart-bars">
      <?php foreach ($rtf as $domain => $percent): ?>
        <div class="bar-row">
          <span><?= Support::e($domain) ?></span>
          <div class="bar-track"><div class="bar-fill" style="width: <?= Support::barWidth($percent) ?>%"></div></div>
          <strong><?= $percent === null ? '—' : (int) $percent . '%' ?></strong>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card pad">
    <h3>AI Prediction Modelling Readiness</h3>
    <p>The schema separates clean predictors from outcomes so the dataset can be exported directly for model development.</p>
    <div style="height:14px"></div>
    <div class="grid auto">
      <div class="status-tile"><strong>Predictors</strong><span>Age, sex, risk factors, tumour site, size, DOI, grade, PNI, LVI, margins, ENE, TNM and treatment.</span></div>
      <div class="status-tile"><strong>Outcomes</strong><span>Recurrence, disease-free survival, overall survival and patient-reported outcomes.</span></div>
      <div class="status-tile"><strong>Data quality</strong><span>Completeness score and timestamped care-pathway intervals per patient.</span></div>
      <div class="status-tile"><strong>Export</strong><span>CSV with derived interval columns, ready for Excel, REDCap, Power BI or R.</span></div>
    </div>
  </div>
</div>

<div style="height:16px"></div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state"><strong>No patients in the registry yet</strong>Add a patient first.</div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<form method="post" action="<?= Support::e(Support::url('outcomes', ['action' => 'save'])) ?>">
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="grid two">
    <div class="card pad">
      <h3>Outcome Status — <?= Support::e($patient['mrn']) ?></h3>
      <p>Vital status is recorded on the patient record; dates and causes are captured here.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::date('last_followup_date', 'Last follow-up date', $o['last_followup_date'] ?? '', $ro) ?>
        <?= Form::date('date_of_death', 'Date of death', $o['date_of_death'] ?? '', $ro) ?>
        <?= Form::text('cause_of_death', 'Cause of death', $o['cause_of_death'] ?? '', $ro) ?>
      </div>

      <div style="height:16px"></div>
      <h3>Return to Function</h3>
      <div style="height:10px"></div>
      <div class="form-grid">
        <?= Form::select('employment_status', 'Employment', Vocabulary::FUNCTION_STATUS, $o['employment_status'] ?? '', $ro) ?>
        <?= Form::select('smoking_cessation', 'Smoking cessation', Vocabulary::FUNCTION_STATUS, $o['smoking_cessation'] ?? '', $ro) ?>
        <?= Form::select('nutritional_recovery', 'Nutritional recovery', Vocabulary::FUNCTION_STATUS, $o['nutritional_recovery'] ?? '', $ro) ?>
        <?= Form::select('social_reintegration', 'Social reintegration', Vocabulary::FUNCTION_STATUS, $o['social_reintegration'] ?? '', $ro) ?>
      </div>
    </div>

    <div class="card pad">
      <h3>Patient Reported Outcomes</h3>
      <p>Validated instruments for survivorship and quality-of-life monitoring. Scores are 0–100.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        <?= Form::number('qlq_c30_score', 'EORTC QLQ-C30', $o['qlq_c30_score'] ?? '', $ro + ['step' => '0.1', 'min' => 0, 'max' => 100]) ?>
        <?= Form::number('hn35_score', 'EORTC H&N35', $o['hn35_score'] ?? '', $ro + ['step' => '0.1', 'min' => 0, 'max' => 100]) ?>
        <?= Form::number('uwqol_score', 'UW-QOL', $o['uwqol_score'] ?? '', $ro + ['step' => '0.1', 'min' => 0, 'max' => 100]) ?>
        <?= Form::number('ohip14_score', 'OHIP-14', $o['ohip14_score'] ?? '', $ro + ['step' => '0.1', 'min' => 0, 'max' => 100]) ?>
      </div>

      <?php if (!$readonly): ?>
        <div class="form-actions"><button type="submit" class="button primary">Save outcome record</button></div>
      <?php endif; ?>
    </div>
  </div>
</form>

<?php endif; ?>
