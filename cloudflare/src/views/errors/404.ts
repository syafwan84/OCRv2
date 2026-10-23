// Port of views/errors/404.php

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Support } from '../../lib/Support';

export default async function view(_d: ViewData): Promise<Raw> {
  return html`
<div class="card">
  <div class="empty-state">
    <strong>404 — Page not found</strong>
    That registry page does not exist.
    <div style="height:16px"></div>
    <a class="button primary" href="${Support.url('overview')}">Back to the dashboard</a>
  </div>
</div>
`;
}
