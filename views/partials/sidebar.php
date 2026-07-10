<?php

/** @var string $page */

use Registry\Auth;
use Registry\Csrf;
use Registry\Support;

$groups = [
    'Executive' => [
        'overview' => ['01', 'Overview Dashboard'],
        'quality'  => ['02', 'MSQH Quality Board'],
    ],
    'Clinical Registry' => [
        'patients'     => ['03', 'Patient Registry'],
        'detection'    => ['04', 'Detection & Referral'],
        'diagnosis'    => ['05', 'Diagnostic Pathway'],
        'staging'      => ['06', 'Staging & MDT'],
        'treatment'    => ['07', 'Treatment Planning'],
        'surgery'      => ['08', 'Surgery'],
        'adjuvant'     => ['09', 'Adjuvant Therapy'],
        'rehab'        => ['10', 'Rehabilitation'],
        'survivorship' => ['11', 'Survivorship'],
        'recurrence'   => ['12', 'Recurrence'],
        'outcomes'     => ['13', 'Outcomes & Research'],
    ],
];

if (Auth::isAdmin()) {
    $groups['Administration'] = [
        'users' => ['14', 'User Accounts'],
        'audit' => ['15', 'Audit Trail'],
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
          <span class="nav-icon"><?= Support::e($number) ?></span>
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
