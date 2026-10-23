// Port of views/phases/recurrence.php
import type { ViewData } from '../../lib/View';
import { View } from '../../lib/View';
import { html, raw, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Form } from '../../lib/Form';
import { Support } from '../../lib/Support';
import { Vocabulary } from '../../lib/Vocabulary';
import { intval } from '../../lib/Php';

/** @var array|null $patient @var array $patients @var string $page */

export default async function view(d: ViewData): Promise<Raw> {
  const { patient, patients, page } = d;

  const readonly = !Auth.canEdit();

  const head = html`<div class="page-title">
  <div>
    <h2>Recurrence Tracking</h2>
    <p>Local, regional and distant recurrence monitoring with date, site, diagnostic method and subsequent treatment.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  ${await View.partial('partials/no_patient')}
`;
  }

  const recurrences: Array<Record<string, any>> = patient.recurrences ?? [];

  return html`${head}
${await View.partial('partials/patient_picker', { patients, patient, page })}
${!readonly ? html`  <div class="card pad">
    <h3>Record a Recurrence — ${Support.e(patient.mrn)}</h3>
    <p>Each recurrence event is stored separately, so a patient may have more than one.</p>
    <div style="height:14px"></div>

    <form method="post" action="${Support.e(Support.url('recurrence', { action: 'add' }))}">
      ${Csrf.field()}
      <input type="hidden" name="patient_id" value="${intval(patient.id)}">

      <div class="form-grid">
        ${Form.select('recurrence_type', 'Recurrence type *', Vocabulary.RECURRENCE_TYPES, '', { required: true })}
        ${Form.date('date_diagnosed', 'Date diagnosed')}
        ${Form.text('site', 'Site', '', { placeholder: 'e.g. Flap margin, Level II neck, Lung' })}
        ${Form.select('diagnostic_method', 'Diagnostic method', Vocabulary.DIAGNOSTIC_METHODS)}
        ${Form.text('treatment', 'Subsequent treatment', '', { placeholder: 'Salvage surgery, palliative systemic therapy…' })}
        ${Form.select('status', 'Status', ['Active', 'Under treatment', 'Controlled', 'Deceased'])}
      </div>

      <div class="form-actions"><button type="submit" class="button primary">Add recurrence</button></div>
    </form>
  </div>

  <div style="height:16px"></div>
` : ''}
<div class="card">
  <div class="card-header">
    <div><h3>Recurrence History — ${Support.e(patient.mrn)}</h3><p>All recurrence events recorded for this patient.</p></div>
    <span class="badge ${recurrences.length === 0 ? 'green' : 'red'}">
      ${recurrences.length} event${recurrences.length === 1 ? '' : 's'}
    </span>
  </div>

  ${recurrences.length === 0 ? html`    <div class="empty-state"><strong>No recurrence recorded</strong>This patient is disease-free in the registry.</div>
  ` : html`    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Type</th><th>Date diagnosed</th><th>Site</th><th>Diagnostic method</th><th>Treatment</th><th>Status</th>${raw(readonly ? '' : '<th></th>')}</tr></thead>
        <tbody>
          ${recurrences.map((row) => {
            let badge: string;
            switch (row.recurrence_type) {
              case 'Local':    badge = 'badge red'; break;
              case 'Regional': badge = 'badge orange'; break;
              default:         badge = 'badge purple';
            }
            return html`            <tr>
              <td><span class="${Support.e(badge)}">${Support.e(row.recurrence_type)}</span></td>
              <td>${Support.date(row.date_diagnosed)}</td>
              <td>${Support.show(row.site)}</td>
              <td>${Support.show(row.diagnostic_method)}</td>
              <td>${Support.show(row.treatment)}</td>
              <td>${Support.show(row.status)}</td>
              ${!readonly ? html`                <td>
                  <form method="post" action="${Support.e(Support.url('recurrence', { action: 'delete' }))}">
                    ${Csrf.field()}
                    <input type="hidden" name="patient_id" value="${intval(patient.id)}">
                    <input type="hidden" name="recurrence_id" value="${intval(row.id)}">
                    <button type="submit" class="button small danger"
                            data-confirm="Remove this recurrence record for ${Support.e(patient.mrn)}?">Remove</button>
                  </form>
                </td>
              ` : ''}            </tr>
          `;
          })}        </tbody>
      </table>
    </div>
  `}</div>

`;
}
