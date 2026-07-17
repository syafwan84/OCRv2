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
  <meta name="theme-color" content="#f4f7fb">
  <meta name="color-scheme" content="light">
  <title>Sign in — SASMEC @ IIUM Oral Cancer Registry</title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <div class="auth-shell">
    <div class="auth-card">
      <div class="logo">OC</div>
      <h1>Oral Cancer Registry</h1>
      <p class="sub">SASMEC @ IIUM · Care Continuum Dashboard</p>

      <?php foreach (Registry\Flash::take() as $flash): ?>
        <div class="flash <?= Support::e($flash['type']) ?>" style="margin-bottom:14px">
          <?= Support::e($flash['message']) ?>
        </div>
      <?php endforeach; ?>

      <?php if (!empty($error)): ?>
        <div class="flash error" role="alert" style="margin-bottom:14px"><?= Support::e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= Support::e(Support::url('login')) ?>">
        <?= Csrf::field() ?>
        <?= Form::text('username', 'Username', $username ?? '', ['required' => true, 'autofocus' => true, 'autocomplete' => 'username']) ?>
        <?= Form::password('password', 'Password', ['required' => true, 'autocomplete' => 'current-password']) ?>
        <button type="submit" class="button primary">Sign in</button>
      </form>

      <?php if (!empty($showDemoHint)): ?>
        <div class="auth-hint">
          <strong>Demo accounts</strong><br>
          <code>admin</code> — full access (password shown by <code>bin/migrate.php</code>)<br>
          <code>clinician</code> / <code>clinician123</code> — create and edit records<br>
          <code>viewer</code> / <code>viewer123</code> — read-only
        </div>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
