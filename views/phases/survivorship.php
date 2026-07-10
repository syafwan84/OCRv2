<?php

/** @var array|null $patient @var array $patients @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Metrics;
use Registry\PatientRepository;
use Registry\Support;
use Registry\View;
use Registry\Vocabulary;

$readonly  = !Auth::canEdit();
$adherence = Metrics::followupAdherence();
$dueList   = PatientRepository::followupsDue(30);

$followups = [];
foreach ($patient['followups'] ?? [] as $row) {
    $followups[$row['timepoint']] = $row;
}

// A sensible anchor for generating the schedule: treatment start, else surgery.
$anchor = $patient['treatment_plan']['actual_start_date']
    ?? ($patient['surgery']['surgery_date'] ?? '');

$badgeFor = static fn (array $row): string => match (true) {
    !empty($row['completed_date'])   => 'badge green',
    $row['status'] === 'Missed'      => 'badge red',
    $row['status'] === 'Urgent'      => 'badge red',
    !empty($row['due_date']) && $row['due_date'] < date('Y-m-d') => 'badge orange',
    default                          => 'badge blue',
};
?>
<div class="page-title">
  <div>
    <h2>Survivorship Programme</h2>
    <p>Long-term surveillance, imaging, recurrence detection and survivorship clinic coordination.</p>
  </div>
  <span class="badge <?= $adherence !== null && $adherence >= 90 ? 'green' : 'orange' ?>">
    <?= $adherence === null ? 'No due appointments' : (int) $adherence . '% adherence' ?>
  </span>
</div>

<div class="card">
  <div class="card-header">
    <div><h3>Surveillance Due List</h3><p>Every incomplete follow-up due within the next 30 days, across the registry.</p></div>
    <span class="badge blue"><?= count($dueList) ?> due</span>
  </div>

  <?php if ($dueList === []): ?>
    <div class="empty-state"><strong>Nothing due</strong>No outstanding follow-up appointments in the next 30 days.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Patient</th><th>Timepoint</th><th>Due date</th><th>Clinical exam</th><th>Imaging</th><th>Recurrence concern</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach (array_slice($dueList, 0, 20) as $row): ?>
            <tr>
              <td><a class="linkish" href="<?= Support::e(Support::url('survivorship', ['patient_id' => $row['patient_id']])) ?>"><?= Support::e($row['mrn']) ?></a></td>
              <td><?= Support::e($row['name']) ?></td>
              <td><?= Support::e($row['timepoint']) ?></td>
              <td><?= Support::date($row['due_date']) ?></td>
              <td><?= Support::show($row['clinical_exam'], 'Due') ?></td>
              <td><?= Support::show($row['imaging'], 'Not indicated') ?></td>
              <td><?= Support::show($row['recurrence_concern'], 'None reported') ?></td>
              <td><span class="<?= Support::e($badgeFor($row)) ?>"><?= Support::e($row['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div style="height:16px"></div>

<?php if (!$patient): ?>
  <div class="card"><div class="empty-state"><strong>No patients in the registry yet</strong>Add a patient first.</div></div>
<?php else: ?>

<?php View::partial('partials/patient_picker', compact('patients', 'patient', 'page')); ?>

<div class="card">
  <div class="card-header">
    <div><h3>Follow-up Schedule — <?= Support::e($patient['mrn']) ?></h3><p>Standard timepoints from 2 weeks to 60 months.</p></div>
    <span class="badge teal"><?= count($followups) ?> / <?= count(Vocabulary::FOLLOWUP_TIMEPOINTS) ?> scheduled</span>
  </div>

  <div class="card-body">
    <?php if ($followups === []): ?>
      <div class="empty-state" style="padding-top:0">
        <strong>No schedule generated</strong>
        Generate the standard 2-week to 60-month schedule from a treatment anchor date.
      </div>
    <?php else: ?>
      <div class="grid auto">
        <?php foreach (Vocabulary::FOLLOWUP_TIMEPOINTS as $timepoint => $months):
            $row = $followups[$timepoint] ?? null;
        ?>
          <div class="status-tile">
            <strong><?= Support::e($timepoint) ?></strong>
            <span><?= $row ? 'Due ' . Support::date($row['due_date']) : 'Not scheduled' ?></span>
            <?php if ($row): ?>
              <span class="<?= Support::e($badgeFor($row)) ?>"><?= Support::e($row['status']) ?></span>
            <?php else: ?>
              <span class="badge">—</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (!$readonly): ?>
      <div style="height:16px"></div>
      <form method="post" action="<?= Support::e(Support::url('survivorship', ['action' => 'generate'])) ?>"
            style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap">
        <?= Csrf::field() ?>
        <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
        <div class="field" style="margin:0; min-width:220px">
          <label for="anchor_date">Anchor date (treatment or surgery start)</label>
          <input type="date" id="anchor_date" name="anchor_date" class="input" value="<?= Support::e($anchor) ?>" required>
        </div>
        <button type="submit" class="button primary">Generate missing timepoints</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($followups !== [] && !$readonly): ?>
  <div style="height:16px"></div>
  <div class="card">
    <div class="card-header"><div><h3>Record a Follow-up Visit</h3><p>Update one timepoint at a time.</p></div></div>
    <?php
    // A <form> cannot be a child of <tr>, so each row's form lives outside the
    // table and the controls bind to it by id via the HTML5 `form` attribute.
    foreach ($patient['followups'] as $row): ?>
      <form id="followup-<?= (int) $row['id'] ?>" method="post"
            action="<?= Support::e(Support::url('survivorship', ['action' => 'save'])) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="patient_id" value="<?= (int) $patient['id'] ?>">
        <input type="hidden" name="followup_id" value="<?= (int) $row['id'] ?>">
      </form>
    <?php endforeach; ?>

    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Timepoint</th><th>Due date</th><th>Completed</th><th>Clinical exam</th><th>Imaging</th><th>Recurrence concern</th><th>Status</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($patient['followups'] as $row): $fid = 'followup-' . (int) $row['id']; ?>
            <tr>
              <td><strong><?= Support::e($row['timepoint']) ?></strong></td>
              <td><input type="date" class="input" form="<?= $fid ?>" name="due_date" value="<?= Support::e($row['due_date']) ?>"></td>
              <td><input type="date" class="input" form="<?= $fid ?>" name="completed_date" value="<?= Support::e($row['completed_date']) ?>"></td>
              <td><input class="input" form="<?= $fid ?>" name="clinical_exam" value="<?= Support::e($row['clinical_exam']) ?>"></td>
              <td><input class="input" form="<?= $fid ?>" name="imaging" value="<?= Support::e($row['imaging']) ?>"></td>
              <td><input class="input" form="<?= $fid ?>" name="recurrence_concern" value="<?= Support::e($row['recurrence_concern']) ?>"></td>
              <td>
                <select class="input" form="<?= $fid ?>" name="status">
                  <?php foreach (Vocabulary::FOLLOWUP_STATUS as $status): ?>
                    <option value="<?= Support::e($status) ?>" <?= $row['status'] === $status ? 'selected' : '' ?>><?= Support::e($status) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><button type="submit" form="<?= $fid ?>" class="button small primary">Save</button></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<?php endif; ?>
