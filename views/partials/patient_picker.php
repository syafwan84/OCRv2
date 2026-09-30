<?php

/**
 * Patient selector shown at the top of every phase page.
 *
 * @var array      $patients Minimal id/mrn/name list.
 * @var array|null $patient  Currently selected patient.
 * @var string     $page     Page to reload on change.
 */

use Registry\History;
use Registry\Support;

$historySections = $page === 'summary' ? ['patient'] : History::sectionsForPage($page);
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
      <?php if ($historySections !== []): ?>
        <a class="button ghost" href="<?= Support::e(Support::url('history', ['patient_id' => $patient['id'], 'section' => $page === 'summary' ? '' : $historySections[0]])) ?>">
          <svg class="btn-ico" viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M3.5 10a6.5 6.5 0 1 0 1.9-4.6M3.5 3.5v2.9h2.9M10 6.5V10l2.5 1.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
          History
        </a>
      <?php endif; ?>
      <?php if ($page !== 'summary'): ?>
        <a class="button ghost" href="<?= Support::e(Support::url('summary', ['patient_id' => $patient['id']])) ?>">
          Open summary
        </a>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</form>
