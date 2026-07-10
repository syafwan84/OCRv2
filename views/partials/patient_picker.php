<?php

/**
 * Patient selector shown at the top of every phase page.
 *
 * @var array      $patients Minimal id/mrn/name list.
 * @var array|null $patient  Currently selected patient.
 * @var string     $page     Page to reload on change.
 */

use Registry\Support;
?>
<form method="get" action="index.php" class="card pad" style="margin-bottom:16px">
  <input type="hidden" name="page" value="<?= Support::e($page) ?>">
  <div style="display:flex; gap:14px; align-items:flex-end; flex-wrap:wrap">
    <div class="field" style="flex:1; min-width:260px; margin:0">
      <label for="patient_id">Patient record</label>
      <select id="patient_id" name="patient_id" class="input" data-patient-switcher>
        <?php foreach ($patients as $option): ?>
          <option value="<?= (int) $option['id'] ?>"
            <?= ($patient && (int) $patient['id'] === (int) $option['id']) ? 'selected' : '' ?>>
            <?= Support::e($option['mrn']) ?> — <?= Support::e($option['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <noscript><button type="submit" class="button">Load patient</button></noscript>
    <?php if ($patient): ?>
      <a class="button ghost" href="<?= Support::e(Support::url('patients', ['action' => 'show', 'id' => $patient['id']])) ?>">
        Open full record
      </a>
    <?php endif; ?>
  </div>
</form>
