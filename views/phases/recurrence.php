<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Form;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$readonly = !Auth::canEdit();
?>
<div class="page-title">
  <div>
    <h2>Recurrence Tracking</h2>
    <p>Local, regional and distant recurrence monitoring with date, site, diagnostic method and subsequent treatment.</p>
  </div>
</div>

<?php if (!$patient): ?>
  <?php View::partial('partials/no_patient'); ?>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<?php if (!$readonly): ?>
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
  <div class="card-header">
    <div><h3>Recurrence History — <?= Support::e($patient['mrn']) ?></h3><p>All recurrence events recorded for this patient.</p></div>
    <span class="badge <?= $patient['recurrences'] === [] ? 'green' : 'red' ?>">
      <?= count($patient['recurrences']) ?> event<?= count($patient['recurrences']) === 1 ? '' : 's' ?>
    </span>
  </div>

  <?php if ($patient['recurrences'] === []): ?>
    <div class="empty-state"><strong>No recurrence recorded</strong>This patient is disease-free in the registry.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Type</th><th>Date diagnosed</th><th>Site</th><th>Diagnostic method</th><th>Treatment</th><th>Status</th><?= $readonly ? '' : '<th></th>' ?></tr></thead>
        <tbody>
          <?php foreach ($patient['recurrences'] as $row):
              $badge = match ($row['recurrence_type']) {
                  'Local'    => 'badge red',
                  'Regional' => 'badge orange',
                  default    => 'badge purple',
              };
          ?>
            <tr>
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
                    <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
                    <input type="hidden" name="recurrence_id" value="<?= (int) $row['id'] ?>">
                    <button type="submit" class="button small danger"
                            data-confirm="Remove this recurrence record for <?= Support::e($patient['mrn']) ?>?">Remove</button>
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

<?php endif; ?>
