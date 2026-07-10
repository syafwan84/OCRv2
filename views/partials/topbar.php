<?php

/**
 * @var string $page
 * @var array  $filters  Currently applied year/site/stage/q filters.
 */

use Registry\Metrics;
use Registry\Support;
use Registry\Vocabulary;

$years = Metrics::availableYears();
?>
<div class="topbar">
  <form class="searchbox" method="get" action="index.php" role="search">
    <input type="hidden" name="page" value="patients">
    <strong>Search</strong>
    <input type="search" name="q"
           value="<?= Support::e($filters['q'] ?? '') ?>"
           placeholder="MRN, patient name, IC/passport, lesion site, stage, procedure…"
           aria-label="Search the registry">
  </form>

  <form class="filters" method="get" action="index.php" aria-label="Dashboard filters">
    <input type="hidden" name="page" value="<?= Support::e($page) ?>">
    <?php if (!empty($filters['q'])): ?>
      <input type="hidden" name="q" value="<?= Support::e($filters['q']) ?>">
    <?php endif; ?>

    <select class="select" name="year" aria-label="Year filter" onchange="this.form.submit()">
      <option value="">All years</option>
      <?php foreach ($years as $year): ?>
        <option value="<?= Support::e($year) ?>" <?= ($filters['year'] ?? '') === $year ? 'selected' : '' ?>>
          Year: <?= Support::e($year) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <select class="select" name="site" aria-label="Tumour site filter" onchange="this.form.submit()">
      <option value="">All tumour sites</option>
      <?php foreach (Vocabulary::TUMOUR_SITES as $site): ?>
        <option value="<?= Support::e($site) ?>" <?= ($filters['site'] ?? '') === $site ? 'selected' : '' ?>>
          <?= Support::e($site) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <select class="select" name="stage" aria-label="Stage filter" onchange="this.form.submit()">
      <option value="">All stages</option>
      <?php foreach (Vocabulary::STAGES as $stage): ?>
        <option value="<?= Support::e($stage) ?>" <?= ($filters['stage'] ?? '') === $stage ? 'selected' : '' ?>>
          Stage <?= Support::e($stage) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <noscript><button type="submit" class="button">Apply</button></noscript>
    <button type="button" class="button primary" onclick="window.print()">Print Board</button>
  </form>
</div>
