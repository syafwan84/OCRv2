<?php

/** @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Support;

// Only the ten care-continuum phases are numbered (01–10); the Executive,
// Patient Registry and Administration entries are navigation, not steps, so
// they carry a neutral dot marker instead of a number.
$groups = [
    'Executive' => [
        'overview' => ['', 'Overview Dashboard'],
        'quality'  => ['', 'MSQH Quality Board'],
    ],
    'Patient Registry' => [
        'patients' => ['', 'Patient Registry'],
    ],
    'Patient Care' => [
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
    ];
}

$user = Auth::user();
?>
<aside class="sidebar" aria-label="Registry navigation">
  <div class="brand-block">
    <div class="logo">OC</div>
    <div>
      <h1>SASMEC @ IIUM<br>Oral Cancer Registry</h1>
      <p>Care Continuum Dashboard</p>
    </div>
  </div>

  <nav class="nav-area">
    <?php foreach ($groups as $groupTitle => $items): ?>
      <div class="nav-title"><?= Support::e($groupTitle) ?></div>
      <?php foreach ($items as $key => [$number, $label]): ?>
        <a class="nav-button <?= $page === $key ? 'active' : '' ?>"
           href="<?= Support::e(Support::url($key)) ?>"
           <?= $page === $key ? 'aria-current="page"' : '' ?>>
          <?php if ($number !== ''): ?>
            <span class="nav-icon"><?= Support::e($number) ?></span>
          <?php else: ?>
            <span class="nav-icon dot" aria-hidden="true"></span>
          <?php endif; ?>
          <?= Support::e($label) ?>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-user">
    <span class="user-chip">
      <?= Support::e($user['full_name'] ?? 'Guest') ?> · <?= Support::e(Auth::role()) ?>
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
