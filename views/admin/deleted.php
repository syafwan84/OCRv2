<?php

/**
 * @var array $patients    Deleted patients.
 * @var array $recurrences Deleted recurrences of active patients.
 */

use Registry\Csrf;
use Registry\Support;
?>
<div class="page-title">
  <div>
    <h2>Deleted Records</h2>
    <p>Deleting never erases data. Deleted patients and recurrences are kept here, with every linked record, until an administrator restores them.</p>
  </div>
  <span class="badge red"><?= count($patients) + count($recurrences) ?> deleted</span>
</div>

<div class="card">
  <div class="card-header">
    <div><h3>Patients</h3><p>Hidden from the registry, dashboards, worklists and exports.</p></div>
  </div>
  <?php if ($patients === []): ?>
    <div class="empty-state"><strong>No deleted patients</strong>Patients deleted from their edit page appear here.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Name</th><th>Care status</th><th>Deleted</th><th>By</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($patients as $row): ?>
            <tr>
              <td><?= Support::e($row['mrn']) ?></td>
              <td><?= Support::e($row['name']) ?></td>
              <td><?= Support::show($row['care_status']) ?></td>
              <td><?= Support::e(date('d M Y, H:i', strtotime($row['deleted_at']))) ?></td>
              <td><?= Support::show($row['deleted_by'], 'unknown') ?></td>
              <td>
                <form method="post" action="<?= Support::e(Support::url('deleted', ['action' => 'restore-patient'])) ?>">
                  <?= Csrf::field() ?>
                  <input type="hidden" name="patient_id" value="<?= (int) $row['id'] ?>">
                  <button type="submit" class="button small primary">Restore patient</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div><h3>Recurrences</h3><p>Removed from a patient's Recurrence page.</p></div>
  </div>
  <?php if ($recurrences === []): ?>
    <div class="empty-state"><strong>No deleted recurrences</strong>Recurrences removed from a patient appear here.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Type</th><th>Date diagnosed</th><th>Site</th><th>Deleted</th><th>By</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($recurrences as $row): ?>
            <tr>
              <td><?= Support::e($row['mrn']) ?></td>
              <td><?= Support::e($row['recurrence_type']) ?></td>
              <td><?= Support::show($row['date_diagnosed'] ? Support::date($row['date_diagnosed']) : null) ?></td>
              <td><?= Support::show($row['site']) ?></td>
              <td><?= Support::e(date('d M Y, H:i', strtotime($row['deleted_at']))) ?></td>
              <td><?= Support::show($row['deleted_by'], 'unknown') ?></td>
              <td>
                <form method="post" action="<?= Support::e(Support::url('deleted', ['action' => 'restore-recurrence'])) ?>">
                  <?= Csrf::field() ?>
                  <input type="hidden" name="recurrence_id" value="<?= (int) $row['id'] ?>">
                  <button type="submit" class="button small primary">Restore</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
