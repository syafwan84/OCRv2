// Port of views/partials/patient_picker.php

/**
 * Patient selector shown at the top of every phase page.
 *
 * @var patients Minimal id/mrn/name list.
 * @var patient  Currently selected patient, or null.
 * @var page     Page to reload on change.
 */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { intval } from '../../lib/Php';
import { Support } from '../../lib/Support';

export default async function view(d: ViewData): Promise<Raw> {
  const { patients, patient, page } = d;

  return html`
<form method="get" action="index.php" class="card pad" style="margin-bottom:16px">
  <input type="hidden" name="page" value="${page}">
  <div style="display:flex; gap:14px; align-items:flex-end; flex-wrap:wrap">
    <div class="field" style="flex:1; min-width:260px; margin:0">
      <label for="patient_id">Patient record</label>
      <select id="patient_id" name="patient_id" class="input" data-patient-switcher>
        ${(patients as Array<Record<string, any>>).map((option) => html`
          <option value="${intval(option.id)}"
            ${(patient && intval(patient.id) === intval(option.id)) ? 'selected' : ''}>
            ${option.mrn} — ${option.name}
          </option>
        `)}
      </select>
    </div>
    <noscript><button type="submit" class="button">Load patient</button></noscript>
    ${patient ? html`
      <a class="button ghost" href="${Support.url('summary', { patient_id: patient.id })}">
        Open summary
      </a>
    ` : ''}
  </div>
</form>
`;
}
