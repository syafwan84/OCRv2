<?php

/** @var array $rows @var int $total @var int $pageNumber @var int $perPage @var array $filters */

use Registry\Auth;
use Registry\PatientRepository;
use Registry\Support;

$lastPage    = max(1, (int) ceil($total / $perPage));
$currentSort = isset(PatientRepository::SORTS[$filters['sort'] ?? ''])
    ? $filters['sort']
    : PatientRepository::DEFAULT_SORT;

// Filters to carry through the sort form (everything except sort itself).
$carry = array_diff_key($filters, ['sort' => null]);
?>
<div class="page-title">
  <div>
    <h2>Patient Registry</h2>
    <p>Master registry with demographics, risk factors, lesion details, stage, treatment status and outcome status.</p>
  </div>
  <?php if (Auth::canEdit()): ?>
    <a class="button primary" href="<?= Support::e(Support::url('patients', ['action' => 'new'])) ?>">Add New Patient</a>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-header">
    <div>
      <h3>Registry List</h3>
      <p>
        <?php if ($filters !== []): ?>
          Filtered view — <?= (int) $total ?> matching record<?= $total === 1 ? '' : 's' ?>.
          <a class="linkish" href="<?= Support::e(Support::url('patients')) ?>">Clear filters</a>
        <?php else: ?>
          Searchable patient table for clinical and research use.
        <?php endif; ?>
      </p>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap">
      <form method="get" action="index.php" style="display:flex; align-items:center; gap:8px">
        <input type="hidden" name="page" value="patients">
        <?php foreach ($carry as $key => $value): ?>
          <input type="hidden" name="<?= Support::e($key) ?>" value="<?= Support::e($value) ?>">
        <?php endforeach; ?>
        <label for="sort" style="font-size:12px; font-weight:800; color:var(--muted); text-transform:uppercase; letter-spacing:0.06em">Sort</label>
        <select id="sort" name="sort" class="select" onchange="this.form.submit()">
          <?php foreach (PatientRepository::SORTS as $key => [$label, $_clause]): ?>
            <option value="<?= Support::e($key) ?>" <?= $currentSort === $key ? 'selected' : '' ?>>
              <?= Support::e($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="button small">Apply</button></noscript>
      </form>
      <span class="badge blue"><?= (int) $total ?> total records</span>
    </div>
  </div>

  <?php if ($rows === []): ?>
    <div class="empty-state">
      <strong>No patients match this view</strong>
      <?= $filters !== [] ? 'Try clearing the search or filters.' : 'Add the first patient to begin.' ?>
    </div>
  <?php else: ?>
    <div class="card-body table-wrap" style="padding-bottom:0">
      <table>
        <thead>
          <tr>
            <th>MRN</th><th>Name</th><th>Age/Sex</th><th>IC/Passport</th>
            <th>Ethnicity</th><th>Risk factors</th><th>Primary site</th>
            <th>Stage</th><th>Status</th><th>Last seen</th><th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <td>
                <a class="linkish" href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $row['id']])) ?>">
                  <?= Support::e($row['mrn']) ?>
                </a>
              </td>
              <td><?= Support::e($row['name']) ?></td>
              <td><?= Support::show($row['age'], '?') ?>/<?= Support::e(substr((string) $row['sex'], 0, 1) ?: '?') ?></td>
              <td><?= Support::show($row['ic_passport']) ?></td>
              <td><?= Support::show($row['ethnicity']) ?></td>
              <td><?= $row['risk_factors'] ? Support::e(implode(', ', $row['risk_factors'])) : '—' ?></td>
              <td><?= Support::show($row['lesion_site']) ?></td>
              <td>
                <?php
                $tnm = trim(($row['ct_category'] ?? '') . ($row['cn_category'] ?? '') . ($row['cm_category'] ?? ''));
                if ($row['clinical_stage']) {
                    echo Support::e($tnm !== '' ? "{$tnm} / {$row['clinical_stage']}" : $row['clinical_stage']);
                } else {
                    echo '<span class="badge yellow">Pending</span>';
                }
                ?>
              </td>
              <td><span class="badge <?= Support::e(Support::statusColour($row['care_status'])) ?>"><?= Support::e($row['care_status']) ?></span></td>
              <td><?= Support::date($row['last_seen'] ?? null) ?></td>
              <td>
                <div class="row-actions">
                  <?php if (Auth::canEdit()): ?>
                    <a class="button small ghost" href="<?= Support::e(Support::url('patients', ['action' => 'edit', 'id' => $row['id']])) ?>">Edit</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($lastPage > 1): ?>
      <div class="pagination">
        <?php
        $link = static function (int $target) use ($filters): string {
            return Support::url('patients', $filters + ['p' => $target]);
        };
        ?>
        <?php if ($pageNumber > 1): ?>
          <a href="<?= Support::e($link($pageNumber - 1)) ?>">Prev</a>
        <?php endif; ?>

        <?php for ($i = 1; $i <= $lastPage; $i++): ?>
          <?php if ($i === 1 || $i === $lastPage || abs($i - $pageNumber) <= 2): ?>
            <?php if ($i === $pageNumber): ?>
              <span class="current"><?= $i ?></span>
            <?php else: ?>
              <a href="<?= Support::e($link($i)) ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php elseif (abs($i - $pageNumber) === 3): ?>
            <span class="gap">…</span>
          <?php endif; ?>
        <?php endfor; ?>

        <?php if ($pageNumber < $lastPage): ?>
          <a href="<?= Support::e($link($pageNumber + 1)) ?>">Next</a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
