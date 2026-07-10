<?php

/** @var array $entries */

use Registry\Support;
?>
<div class="page-title">
  <div>
    <h2>Audit Trail</h2>
    <p>Append-only record of every login, create, update, delete and export. Entries are never modified or removed.</p>
  </div>
  <span class="badge purple">Last <?= count($entries) ?> entries</span>
</div>

<div class="card">
  <div class="card-header"><div><h3>Recent Activity</h3><p>Most recent first.</p></div></div>

  <?php if ($entries === []): ?>
    <div class="empty-state"><strong>No activity recorded</strong>The audit trail is empty.</div>
  <?php else: ?>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Record</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
          <?php foreach ($entries as $entry):
              $badge = match ($entry['action']) {
                  'create'   => 'badge green',
                  'update'   => 'badge blue',
                  'delete'   => 'badge red',
                  'login'    => 'badge teal',
                  'logout'   => 'badge',
                  'export'   => 'badge purple',
                  default    => 'badge yellow',
              };
          ?>
            <tr>
              <td style="white-space:nowrap"><?= Support::e(date('d M Y H:i', strtotime($entry['created_at']))) ?></td>
              <td><?= Support::show($entry['username'], 'system') ?></td>
              <td><span class="<?= Support::e($badge) ?>"><?= Support::e($entry['action']) ?></span></td>
              <td><?= Support::e($entry['entity']) ?></td>
              <td><?= Support::show($entry['entity_id']) ?></td>
              <td><?= Support::show($entry['details']) ?></td>
              <td><?= Support::show($entry['ip_address']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
