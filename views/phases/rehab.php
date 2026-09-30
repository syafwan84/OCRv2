<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$readonly = !Auth::canEdit();

// Index the stored rows by parameter so every vocabulary row renders, filled or not.
$existing = [];
foreach ($patient['rehab'] ?? [] as $row) {
    $existing[$row['parameter']] = $row;
}

$services = [
    'Speech'                => 'Speech therapy',
    'Swallowing'            => 'Speech/swallow team',
    'Mouth opening'         => 'Dental/rehab',
    'Diet consistency'      => 'Dietitian',
    'Weight / BMI'          => 'Dietitian',
    'Feeding tube duration' => 'Rehab/ward',
];

$statuses = ['Baseline', 'Due', 'In progress', 'Completed', 'Not applicable'];
?>
<div class="page-title">
  <div>
    <h2>Rehabilitation</h2>
    <p>Speech, swallowing, nutrition and functional recovery — the metrics most often under-captured in cancer registries.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <?php View::partial('partials/no_patient'); ?>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<?php
$recorded = count($existing);
$complete = count(array_filter($existing, static fn (array $r): bool => !empty($r['months_12'])));
?>
<div class="grid three">
  <div class="card pad">
    <h3>Assessments recorded</h3>
    <p>Of <?= count(Vocabulary::REHAB_PARAMETERS) ?> tracked parameters.</p>
    <div style="height:12px"></div>
    <span class="badge <?= $recorded > 0 ? 'blue' : '' ?>"><?= $recorded ?> recorded</span>
  </div>
  <div class="card pad">
    <h3>12-month outcomes</h3>
    <p>Parameters with a 12-month value captured.</p>
    <div style="height:12px"></div>
    <span class="badge <?= $complete > 0 ? 'green' : 'orange' ?>"><?= $complete ?> complete</span>
  </div>
  <div class="card pad">
    <h3>Outstanding</h3>
    <p>Parameters still awaiting a 12-month result.</p>
    <div style="height:12px"></div>
    <span class="badge <?= $recorded - $complete > 0 ? 'yellow' : 'green' ?>"><?= max(0, $recorded - $complete) ?> due</span>
  </div>
</div>

<div style="height:16px"></div>

<form method="post" action="<?= Support::e(Support::url('rehab', ['action' => 'save'])) ?>"<?= Form::lockable(!empty($patient['rehab'])) ?>>
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="card">
    <div class="card-header">
      <div><h3>Functional Outcome Tracker</h3><p>Baseline, 6-month and 12-month monitoring. Leave a row blank to remove it.</p></div>
    </div>
    <div class="card-body table-wrap">
      <table>
        <thead>
          <tr><th>Parameter</th><th>Baseline</th><th>6 months</th><th>12 months</th><th>Responsible service</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach (Vocabulary::REHAB_PARAMETERS as $parameter):
              $row  = $existing[$parameter] ?? [];
              $base = 'rehab[' . $parameter . ']';
          ?>
            <tr>
              <td><strong><?= Support::e($parameter) ?></strong></td>
              <td><input class="input" name="<?= Support::e($base) ?>[baseline]" value="<?= Support::e($row['baseline'] ?? '') ?>" <?= $readonly ? 'disabled' : '' ?>></td>
              <td><input class="input" name="<?= Support::e($base) ?>[months_6]" value="<?= Support::e($row['months_6'] ?? '') ?>" <?= $readonly ? 'disabled' : '' ?>></td>
              <td><input class="input" name="<?= Support::e($base) ?>[months_12]" value="<?= Support::e($row['months_12'] ?? '') ?>" <?= $readonly ? 'disabled' : '' ?>></td>
              <td><input class="input" name="<?= Support::e($base) ?>[service]" value="<?= Support::e($row['service'] ?? $services[$parameter]) ?>" <?= $readonly ? 'disabled' : '' ?>></td>
              <td>
                <select class="input" name="<?= Support::e($base) ?>[status]" <?= $readonly ? 'disabled' : '' ?>>
                  <option value="">—</option>
                  <?php foreach ($statuses as $status): ?>
                    <option value="<?= Support::e($status) ?>" <?= ($row['status'] ?? '') === $status ? 'selected' : '' ?>>
                      <?= Support::e($status) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if (!$readonly): ?>
      <div class="card-body" style="padding-top:0">
        <div class="form-actions"><button type="submit" class="button primary">Save rehabilitation assessments</button></div>
      </div>
    <?php endif; ?>
  </div>
</form>

<div style="height:16px"></div>

<?php
// Index anthropometry rows by timepoint; carry the first recorded height forward
// so BMI can be computed at later visits where only weight is re-measured.
$anthro = [];
foreach ($patient['anthropometry'] ?? [] as $row) {
    $anthro[$row['timepoint']] = $row;
}
$carriedHeight = null;
foreach (Vocabulary::ANTHRO_TIMEPOINTS as $tp) {
    $h = $anthro[$tp]['height_cm'] ?? null;
    if ($h !== null && $h !== '') { $carriedHeight = $h; break; }
}
?>

<form method="post" action="<?= Support::e(Support::url('rehab', ['action' => 'save-anthro'])) ?>"<?= Form::lockable(!empty($patient['anthropometry'])) ?>>
  <?= Csrf::field() ?>
  <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

  <div class="card">
    <div class="card-header">
      <div>
        <h3>Face &amp; Neck Anthropometry</h3>
        <p>Serial facial, neck and nutritional measurements from pre-op onward. BMI is computed automatically.</p>
      </div>
      <span class="badge teal"><?= count($anthro) ?> / <?= count(Vocabulary::ANTHRO_TIMEPOINTS) ?> timepoints</span>
    </div>
    <div class="card-body table-wrap">
      <table>
        <thead>
          <tr>
            <th>Measurement</th>
            <?php foreach (Vocabulary::ANTHRO_TIMEPOINTS as $tp): ?>
              <th><?= Support::e($tp) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><strong>Date measured</strong></td>
            <?php foreach (Vocabulary::ANTHRO_TIMEPOINTS as $tp): ?>
              <td><input type="date" class="input" name="anthro[<?= Support::e($tp) ?>][measured_date]"
                         value="<?= Support::e($anthro[$tp]['measured_date'] ?? '') ?>" <?= $readonly ? 'disabled' : '' ?>></td>
            <?php endforeach; ?>
          </tr>

          <?php foreach (Vocabulary::ANTHRO_FIELDS as $field => [$label, $unit]): ?>
            <tr>
              <td><strong><?= Support::e($label) ?></strong> <span style="color:var(--muted)">(<?= Support::e($unit) ?>)</span></td>
              <?php foreach (Vocabulary::ANTHRO_TIMEPOINTS as $tp): ?>
                <td><input type="number" step="0.1" min="0" inputmode="decimal" class="input"
                           name="anthro[<?= Support::e($tp) ?>][<?= Support::e($field) ?>]"
                           aria-label="<?= Support::e($label . ' at ' . $tp) ?>"
                           value="<?= Support::e($anthro[$tp][$field] ?? '') ?>" <?= $readonly ? 'disabled' : '' ?>></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>

          <tr>
            <td><strong>BMI</strong> <span style="color:var(--muted)">(kg/m², computed)</span></td>
            <?php foreach (Vocabulary::ANTHRO_TIMEPOINTS as $tp):
                $bmi = Support::bmi($anthro[$tp]['weight_kg'] ?? null, ($anthro[$tp]['height_cm'] ?? null) ?: $carriedHeight);
            ?>
              <td><span class="badge <?= $bmi === null ? '' : ($bmi < 18.5 ? 'orange' : ($bmi >= 30 ? 'yellow' : 'green')) ?>">
                <?= $bmi === null ? '—' : Support::e($bmi) ?>
              </span></td>
            <?php endforeach; ?>
          </tr>
        </tbody>
      </table>
    </div>

    <?php if (!$readonly): ?>
      <div class="card-body" style="padding-top:0">
        <div class="form-actions"><button type="submit" class="button primary">Save anthropometry</button></div>
      </div>
    <?php endif; ?>
  </div>
</form>

<?php endif; ?>
