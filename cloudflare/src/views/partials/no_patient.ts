// Port of views/partials/no_patient.php

/** Shown on a Patient Care page when no patient has been selected yet. */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Support } from '../../lib/Support';

export default async function view(_d: ViewData): Promise<Raw> {
  return html`
<div class="card">
  <div class="empty-state">
    <strong>No patient selected</strong>
    Choose a patient from the Patient Registry to view and edit their care record.
    <div style="height:16px"></div>
    <a class="button primary" href="${Support.url('patients')}">Go to Patient Registry</a>
  </div>
</div>
`;
}
