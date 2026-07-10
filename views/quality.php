<?php

/** @var array $metricFilters */

use Registry\Metrics;
use Registry\Support;

$f         = $metricFilters;
$intervals = Metrics::allIntervals($f);
$adherence = Metrics::followupAdherence();
$margin    = Metrics::marginPositivity($f);

// ENE documentation completeness: of patients with a diagnosis, how many have ENE recorded.
$rows      = Metrics::rows($f);
$diagnosed = array_filter($rows, static fn (array $r): bool => !empty($r['diagnosis_date']));
$eneDone   = array_filter($diagnosed, static fn (array $r): bool => !empty($r['ene']));
$enePct    = Support::percent(count($eneDone), count($diagnosed));

/** Status badge from a measured value against its target. */
$statusBadge = static function (?float $value, float $target): array {
    if ($value === null) {
        return ['badge', 'No data'];
    }
    if ($value <= $target) {
        return ['badge green', 'On target'];
    }
    if ($value <= $target * 1.2) {
        return ['badge orange', 'Watch'];
    }

    return ['badge red', 'Action'];
};
?>

<div class="page-title">
  <div>
    <h2>MSQH Quality Board</h2>
    <p>Care-pathway indicators with target thresholds, live performance, breach counts and accountable owners.</p>
  </div>
  <a class="button primary" href="<?= Support::e(Support::url('export', $f)) ?>">Export Quality Report (CSV)</a>
</div>

<div class="grid four">
  <?php foreach (['referral_to_consult', 'consult_to_biopsy', 'biopsy_to_histopath', 'mdt_to_treatment'] as $key):
      $interval = $intervals[$key];
      $median   = $interval['median'];
      $width    = $median === null ? 0 : Support::barWidth(100 - (($median / max(1, $interval['target'])) * 50));
  ?>
    <div class="metric">
      <div class="metric-label"><?= Support::e($interval['label']) ?></div>
      <div class="metric-value <?= $median === null ? 'muted' : '' ?>">
        <?= $median === null ? 'No data' : (int) round($median) . 'd' ?>
      </div>
      <div class="metric-note">Target: &lt;<?= (int) $interval['target'] ?> days · n = <?= (int) $interval['n'] ?></div>
      <div class="progress"><div class="bar" style="width: <?= $width ?>%"></div></div>
    </div>
  <?php endforeach; ?>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div>
      <h3>Quality Indicator Table</h3>
      <p>Targets from the SASMEC oral cancer registry framework, measured against current records.</p>
    </div>
    <span class="badge teal"><?= count($rows) ?> patients in scope</span>
  </div>
  <div class="card-body table-wrap">
    <table>
      <thead>
        <tr>
          <th>Indicator</th><th>Target</th><th>Current</th><th>Sample</th>
          <th>Breaches</th><th>Owner</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($intervals as $interval):
            [$badgeClass, $badgeText] = $statusBadge($interval['median'], (float) $interval['target']);
        ?>
          <tr>
            <td><?= Support::e($interval['label']) ?></td>
            <td>&lt;<?= (int) $interval['target'] ?> days</td>
            <td><?= $interval['median'] === null ? '—' : round($interval['median'], 1) . ' days' ?></td>
            <td><?= (int) $interval['n'] ?></td>
            <td><?= (int) $interval['exceptions'] ?></td>
            <td><?= Support::e($interval['owner']) ?></td>
            <td><span class="<?= Support::e($badgeClass) ?>"><?= Support::e($badgeText) ?></span></td>
          </tr>
        <?php endforeach; ?>

        <?php [$marginBadge, $marginText] = $statusBadge($margin, 10.0); ?>
        <tr>
          <td>Margin positivity rate</td>
          <td>Monitor (&lt;10%)</td>
          <td><?= $margin === null ? '—' : $margin . '%' ?></td>
          <td><?= count(array_filter($rows, static fn ($r) => !empty($r['margins']) && $r['margins'] !== 'Not reported')) ?></td>
          <td>—</td>
          <td>Surgical audit</td>
          <td><span class="<?= Support::e($marginBadge) ?>"><?= Support::e($marginText) ?></span></td>
        </tr>

        <tr>
          <td>ENE documentation completeness</td>
          <td>100%</td>
          <td><?= $enePct === null ? '—' : $enePct . '%' ?></td>
          <td><?= count($diagnosed) ?></td>
          <td><?= count($diagnosed) - count($eneDone) ?></td>
          <td>Pathology / Registry</td>
          <td>
            <span class="<?= $enePct !== null && $enePct >= 100 ? 'badge green' : 'badge yellow' ?>">
              <?= $enePct !== null && $enePct >= 100 ? 'Complete' : 'Complete fields' ?>
            </span>
          </td>
        </tr>

        <tr>
          <td>Survivorship follow-up adherence</td>
          <td>&gt;90%</td>
          <td><?= $adherence === null ? '—' : $adherence . '%' ?></td>
          <td>All due appointments</td>
          <td><?= count(Registry\PatientRepository::followupsDue(0)) ?></td>
          <td>Clinic coordinator</td>
          <td>
            <span class="<?= $adherence !== null && $adherence >= 90 ? 'badge green' : 'badge red' ?>">
              <?= $adherence !== null && $adherence >= 90 ? 'On target' : 'Action' ?>
            </span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</div>
