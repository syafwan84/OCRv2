<?php

use Registry\Support;
?>
<div class="card">
  <div class="empty-state">
    <strong>404 — Page not found</strong>
    That registry page does not exist.
    <div style="height:16px"></div>
    <a class="button primary" href="<?= Support::e(Support::url('overview')) ?>">Back to the dashboard</a>
  </div>
</div>
