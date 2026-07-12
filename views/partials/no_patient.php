<?php

/** Shown on a Patient Care page when no patient has been selected yet. */

use Registry\Support;
?>
<div class="card">
  <div class="empty-state">
    <strong>No patient selected</strong>
    Choose a patient from the Patient Registry to view and edit their care record.
    <div style="height:16px"></div>
    <a class="button primary" href="<?= Support::e(Support::url('patients')) ?>">Go to Patient Registry</a>
  </div>
</div>
