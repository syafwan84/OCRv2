// Port of views/layout.php

/**
 * @var content   Rendered page body.
 * @var page      Active page key, for nav highlighting.
 * @var title     Browser title.
 */

import type { ViewData } from '../lib/View';
import { View } from '../lib/View';
import { html, type Raw } from '../lib/Html';
import { Auth } from '../lib/Auth';
import { Flash } from '../lib/Flash';

export default async function view(d: ViewData): Promise<Raw> {
  const { content, page, filters } = d;
  const title = d.title ?? 'Dashboard';

  const sidebar = await View.partial('partials/sidebar', { page });
  const topbar = await View.partial('partials/topbar', { page, filters: filters ?? {} });
  const flashes = Flash.take();

  return html`<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#f4f7fb">
  <meta name="color-scheme" content="light">
  <title>${title} — SASMEC @ IIUM Oral Cancer Registry</title>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <div class="app">
    ${sidebar}

    <main class="main" id="main">
      ${topbar}

      ${flashes.length > 0 ? html`
        <div class="flash-stack" role="status" aria-live="polite">
          ${flashes.map((flash) => html`
            <div class="flash ${flash.type}">
              ${flash.message}
            </div>
          `)}
        </div>
      ` : ''}

      <section class="section">
        ${content}
      </section>

      <div class="footer-note">
        SASMEC @ IIUM Oral Cancer Registry ·
        Signed in as ${Auth.user()?.full_name ?? 'Guest'}
        (${Auth.role()}) ·
        Data shown is live from the registry database.
      </div>
    </main>
  </div>

  <script src="assets/app.js"></script>
</body>
</html>
`;
}
