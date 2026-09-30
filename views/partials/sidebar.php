<?php

/** @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Database;
use Registry\Support;

// The Patient Care pages act on the patient selected in the registry, remembered
// in the session. Load their MRN so the nav can show who is in context and carry
// the id through every Patient Care link.
$activeId = $_SESSION['active_patient_id'] ?? null;
$active   = $activeId !== null
    ? Database::one('SELECT id, mrn, name FROM patients WHERE id = ? AND deleted_at IS NULL', [$activeId])
    : null;

// Care-page links carry the active patient id; other links never do.
$careParams = $active ? ['patient_id' => (int) $active['id']] : [];

// Only the ten care-continuum phases are numbered (01–10); Summary and the
// Executive / Patient Registry / Administration entries carry a neutral dot.
$groups = [
    'Executive' => [
        'overview' => ['', 'Overview Dashboard'],
        'quality'  => ['', 'MSQH Quality Board'],
        'research' => ['', 'Research & Forecasting'],
    ],
    'Patient Registry' => [
        'patients' => ['', 'Patient Registry'],
    ],
    'Patient Care' => [
        'summary'      => ['', 'Summary'],
        'detection'    => ['01', 'Detection & Referral'],
        'diagnosis'    => ['02', 'Diagnostic Pathway'],
        'staging'      => ['03', 'Staging & MDT'],
        'treatment'    => ['04', 'Treatment Planning'],
        'surgery'      => ['05', 'Surgery'],
        'adjuvant'     => ['06', 'Adjuvant Therapy'],
        'rehab'        => ['07', 'Rehabilitation'],
        'survivorship' => ['08', 'Survivorship'],
        'recurrence'   => ['09', 'Recurrence'],
        'outcomes'     => ['10', 'Outcomes & Research'],
    ],
];

if (Auth::isAdmin()) {
    $groups['Administration'] = [
        'users' => ['', 'User Accounts'],
        'audit' => ['', 'Audit Trail'],
        'deleted' => ['', 'Deleted Records'],
    ];
}

$user = Auth::user();
?>
<aside class="sidebar" id="sidebar" aria-label="Registry navigation">
  <div class="sidebar-stain" aria-hidden="true"><span></span><span></span></div>

  <div class="brand-block">
    <div class="logo">OC</div>
    <div>
      <h1>SASMEC @ IIUM<br>Oral Cancer Registry</h1>
      <p>Care Continuum Dashboard</p>
    </div>
  </div>

  <nav class="nav-area">
    <?php foreach ($groups as $groupTitle => $items): ?>
      <div class="nav-group">
      <div class="nav-title"><?= Support::e($groupTitle) ?></div>

      <?php if ($groupTitle === 'Patient Care'): ?>
        <div class="nav-context">
          <?php if ($active): ?>
            <span class="nav-context-label">Selected patient</span>
            <strong><?= Support::e($active['mrn']) ?></strong>
            <span><?= Support::e($active['name']) ?></span>
          <?php else: ?>
            <span class="nav-context-label">No patient selected</span>
            <span>Pick one from the Patient Registry.</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php
      // Patient Care links carry the selected patient; all other links do not.
      $params = $groupTitle === 'Patient Care' ? $careParams : [];
      foreach ($items as $key => [$number, $label]):
          // Numbered care phases are joined by a rail; mark its two ends.
          $phaseClass = '';
          if ($number !== '') {
              $phaseClass = ' phase' . ($number === '01' ? ' first' : '') . ($number === '10' ? ' last' : '');
          }
      ?>
        <a class="nav-button<?= $phaseClass ?> <?= $page === $key ? 'active' : '' ?>"
           href="<?= Support::e(Support::url($key, $params)) ?>"
           <?= $page === $key ? 'aria-current="page"' : '' ?>>
          <?php if ($number !== ''): ?>
            <span class="nav-icon"><?= Support::e($number) ?></span>
          <?php else: ?>
            <span class="nav-icon dot" aria-hidden="true"></span>
          <?php endif; ?>
          <?= Support::e($label) ?>
        </a>
      <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-user">
    <?php $displayName = $user['full_name'] ?? 'Guest'; ?>
    <span class="user-chip">
      <span class="user-avatar" aria-hidden="true"><?= Support::e(mb_strtoupper(mb_substr($displayName, 0, 1))) ?></span>
      <span>
        <?= Support::e($displayName) ?>
        <small><?= Support::e(Auth::role()) ?></small>
      </span>
    </span>
    <form method="post" action="<?= Support::e(Support::url('logout')) ?>">
      <?= Csrf::field() ?>
      <button type="submit" class="button">Sign out</button>
    </form>
  </div>

  <div class="sidebar-foot">
    Registry purpose: clinical governance, MDT coordination, quality monitoring,
    survivorship management, research, teaching, and future AI prediction modelling.
  </div>
</aside>
