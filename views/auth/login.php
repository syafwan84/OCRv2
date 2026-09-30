<?php

/** @var string|null $error */

use Registry\Csrf;
use Registry\Form;
use Registry\Support;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#221b45">
  <meta name="color-scheme" content="light">
  <title>Sign in — SASMEC @ IIUM Oral Cancer Registry</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&family=Newsreader:ital,opsz,wght@0,6..72,300..800;1,6..72,300..800&display=swap">
  <link rel="stylesheet" href="<?= Support::e(Support::asset('app.css')) ?>">
</head>
<body>
  <div class="auth-shell">
    <aside class="auth-art">
      <span class="blob a" aria-hidden="true"></span>
      <span class="blob b" aria-hidden="true"></span>

      <div class="auth-brand">
        <div class="logo" aria-hidden="true">oc</div>
        <span>SASMEC @ IIUM</span>
      </div>

      <div>
        <h2>Every patient, followed from first lesion to <em>long&#8209;term survival.</em></h2>
        <p class="lede">
          The oral cancer registry for detection, diagnosis, treatment, rehabilitation
          and survivorship, with live quality indicators for the MDT.
        </p>
      </div>

      <ol class="auth-path" aria-label="Care continuum phases">
        <?php
        $phases = ['Detection', 'Diagnosis', 'Staging', 'Planning', 'Surgery',
                   'Adjuvant', 'Rehab', 'Survivorship', 'Recurrence', 'Outcomes'];
        foreach ($phases as $i => $phase): ?>
          <li style="--i: <?= $i ?>"><?= Support::e($phase) ?></li>
        <?php endforeach; ?>
      </ol>
    </aside>

    <main class="auth-panel">
      <div class="auth-card">
        <h1>Sign in</h1>
        <p class="sub">Oral Cancer Registry · Care Continuum Dashboard</p>

        <?php foreach (Registry\Flash::take() as $flash): ?>
          <div class="flash <?= Support::e($flash['type']) ?>">
            <?= Support::e($flash['message']) ?>
          </div>
        <?php endforeach; ?>

        <?php if (!empty($error)): ?>
          <div class="flash error" role="alert"><?= Support::e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= Support::e(Support::url('login')) ?>">
          <?= Csrf::field() ?>
          <?= Form::text('username', 'Username', $username ?? '', ['required' => true, 'autofocus' => true, 'autocomplete' => 'username']) ?>
          <?= Form::password('password', 'Password', ['required' => true, 'autocomplete' => 'current-password']) ?>
          <button type="submit" class="button primary">Sign in</button>
        </form>

        <?php if (!empty($showDemoHint)): ?>
          <div class="auth-hint">
            <strong>Demo accounts</strong>
            <code>admin</code> — full access (password shown by <code>bin/migrate.php</code>)<br>
            <code>clinician</code> / <code>clinician123</code> — create and edit records<br>
            <code>viewer</code> / <code>viewer123</code> — read-only
          </div>
        <?php endif; ?>
      </div>
    </main>
  </div>
</body>
</html>
