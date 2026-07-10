<?php

/** @var array|null $patient @var array $patients @var string $page @var array $metricFilters */

use Registry\Auth;
use Registry\Csrf;
use Registry\Database;
use Registry\Form;
use Registry\Metrics;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$readonly = !Auth::canEdit();
$f        = $metricFilters;

$total     = Metrics::totalPatients($f);
$breakdown = Metrics::recurrenceBreakdown($f);
$anyRecurrence = Metrics::recurrenceRate($f);

$all = Database::all(
    'SELECT r.*, p.mrn, p.id AS patient_id
     FROM recurrences r JOIN patients p ON p.id = r.patient_id
     ORDER BY r.date_diagnosed DESC
     LIMIT 25'
);
?>
<div class="page-title">
  <div>
    <h2>Recurrence Tracking</h2>
    <p>Local, regional and distant recurrence monitoring with date, site, diagnostic method and subsequent treatment.</p>
  </div>
</div>

<div class="grid four">
  <div class="metric">
    <div class="metric-label">No recurrence</div>
    <div class="metric-value"><?= $anyRecurrence === null ? '—' : (int) (100 - $anyRecurrence) . '%' ?></div>
    <div class="metric-note">Disease-free during the current follow-up period.</div>
  </div>
  <?php foreach (Vocabulary::RECURRENCE_TYPES as $type):
      $count = $breakdown[$type];
      $pct   = Support::percent($count, max(1, $total));
  ?>
    <div class="metric">
      <div class="metric-label"><?= Support::e($type) ?> recurrence</div>
      <div class="metric-value"><?= (int) $pct ?>%</div>
      <div class="metric-note"><?= (int) $count ?> patient(s) of <?= (int) $total ?>.</div>
    </div>
  <?php endforeach; ?>
</div>

<div style="height:16px"></div>

<?php if ($patient && !$readonly): ?>
  <?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

  <div class="card pad">
    <h3>Record a Recurrence — <?= Support::e($patient['mrn']) ?></h3>
    <p>Each recurrence event is stored separately, so a patient may have more than one.</p>
    <div style="height:14px"></div>

    <form method="post" action="<?= Support::e(Support::url('recurrence', ['action' => 'add'])) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">

      <div class="form-grid">
        <?= Form::select('recurrence_type', 'Recurrence type *', Vocabulary::RECURRENCE_TYPES, '', ['required' => true]) ?>
        <?= Form::date('date_diagnosed', 'Date diagnosed') ?>
        <?= Form::text('site', 'Site', '', ['placeholder' => 'e.g. Flap margin, Level II neck, Lung']) ?>
        <?= Form::select('diagnostic_method', 'Diagnostic method', Vocabulary::DIAGNOSTIC_METHODS) ?>
        <?= Form::text('treatment', 'Subsequent treatment', '', ['placeholder' => 'Salvage surgery, palliative systemic therapy…']) ?>
        <?= Form::select('status', 'Status', ['Active', 'Under treatment', 'Controlled', 'Deceased']) ?>
      </div>

      <div class="form-actions"><button type="submit" class="button primary">Add recurrence</button></div>
    </form>
  </div>

  <div style="height:16px"></div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><div><h3>Recurrence Register</h3><p>All recorded recurrence events, most recent first.</p></div></div>

  <?php if ($all === []): ?>
    <div class="empty-state"><strong>No recurrences recorded</strong>The registry shows no local, regional or distant recurrence.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Type</th><th>Date diagnosed</th><th>Site</th><th>Diagnostic method</th><th>Treatment</th><th>Status</th><?= $readonly ? '' : '<th></th>' ?></tr></thead>
        <tbody>
          <?php foreach ($all as $row):
              $badge = match ($row['recurrence_type']) {
                  'Local'    => 'badge red',
                  'Regional' => 'badge orange',
                  default    => 'badge purple',
              };
          ?>
            <tr>
              <td><a class="linkish" href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $row['patient_id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
              <td><span class="<?= Support::e($badge) ?>"><?= Support::e($row['recurrence_type']) ?></span></td>
              <td><?= Support::date($row['date_diagnosed']) ?></td>
              <td><?= Support::show($row['site']) ?></td>
              <td><?= Support::show($row['diagnostic_method']) ?></td>
              <td><?= Support::show($row['treatment']) ?></td>
              <td><?= Support::show($row['status']) ?></td>
              <?php if (!$readonly): ?>
                <td>
                  <form method="post" action="<?= Support::e(Support::url('recurrence', ['action' => 'delete'])) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="patient_id" value="<?= (int) $row['patient_id'] ?>">
                    <input type="hidden" name="recurrence_id" value="<?= (int) $row['id'] ?>">
                    <button type="submit" class="button small danger"
                            data-confirm="Remove this recurrence record for <?= Support::e($row['mrn']) ?>?">Remove</button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
