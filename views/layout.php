<?php

/**
 * @var string $content   Rendered page body.
 * @var string $page      Active page key, for nav highlighting.
 * @var string $title     Browser title.
 */

use Registry\Auth;
use Registry\Support;
use Registry\View;

$title = $title ?? 'Dashboard';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#221b45">
  <meta name="color-scheme" content="light">
  <title><?= Support::e($title) ?> — SASMEC @ IIUM Oral Cancer Registry</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&family=Newsreader:ital,opsz,wght@0,6..72,300..800;1,6..72,300..800&display=swap">
  <link rel="stylesheet" href="<?= Support::e(Support::asset('app.css')) ?>">
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <div class="app">
    <?php View::partial('partials/sidebar', ['page' => $page]); ?>
    <div class="nav-scrim" data-nav-close aria-hidden="true"></div>

    <main class="main" id="main">
      <?php View::partial('partials/topbar', ['page' => $page, 'filters' => $filters ?? []]); ?>

      <?php $flashes = Registry\Flash::take(); ?>
      <?php if ($flashes !== []): ?>
        <div class="flash-stack" role="status" aria-live="polite">
          <?php foreach ($flashes as $flash): ?>
            <div class="flash <?= Support::e($flash['type']) ?>">
              <?= Support::e($flash['message']) ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <section class="section">
        <?= $content ?>
      </section>

      <div class="footer-note">
        SASMEC @ IIUM Oral Cancer Registry ·
        Signed in as <?= Support::e(Auth::user()['full_name'] ?? 'Guest') ?>
        (<?= Support::e(Auth::role()) ?>) ·
        Data shown is live from the registry database.
      </div>
    </main>
  </div>

  <script src="<?= Support::e(Support::asset('app.js')) ?>"></script>
</body>
</html>
