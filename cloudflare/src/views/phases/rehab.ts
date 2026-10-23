// Port of views/phases/rehab.php
import type { ViewData } from '../../lib/View';
import { View } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Support } from '../../lib/Support';
import { Vocabulary } from '../../lib/Vocabulary';
import { elvis, empty, intval } from '../../lib/Php';

/** @var array|null $patient @var array $patients @var string $page */

type Row = Record<string, any>;

export default async function view(d: ViewData): Promise<Raw> {
  const { patient, patients, page } = d;

  const readonly = !Auth.canEdit();

  // Index the stored rows by parameter so every vocabulary row renders, filled or not.
  const existing: Record<string, Row> = {};
  for (const row of (patient?.rehab ?? []) as Row[]) {
    existing[row.parameter] = row;
  }

  const services: Record<string, string> = {
    'Speech':                'Speech therapy',
    'Swallowing':            'Speech/swallow team',
    'Mouth opening':         'Dental/rehab',
    'Diet consistency':      'Dietitian',
    'Weight / BMI':          'Dietitian',
    'Feeding tube duration': 'Rehab/ward',
  };

  const statuses = ['Baseline', 'Due', 'In progress', 'Completed', 'Not applicable'];

  const head = html`<div class="page-title">
  <div>
    <h2>Rehabilitation</h2>
    <p>Speech, swallowing, nutrition and functional recovery — the metrics most often under-captured in cancer registries.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  ${await View.partial('partials/no_patient')}
`;
  }

  const recorded = Object.keys(existing).length;
  const complete = Object.values(existing).filter((r) => !empty(r.months_12)).length;

  const dis = readonly ? 'disabled' : '';

  // Index anthropometry rows by timepoint; carry the first recorded height forward
  // so BMI can be computed at later visits where only weight is re-measured.
  const anthro: Record<string, Row> = {};
  for (const row of (patient.anthropometry ?? []) as Row[]) {
    anthro[row.timepoint] = row;
  }
  let carriedHeight: unknown = null;
  for (const tp of Vocabulary.ANTHRO_TIMEPOINTS) {
    const h = anthro[tp]?.height_cm ?? null;
    if (h !== null && h !== '') { carriedHeight = h; break; }
  }

  return html`${head}
${await View.partial('partials/patient_picker', { patients, patient, page })}
<div class="grid three">
  <div class="card pad">
    <h3>Assessments recorded</h3>
    <p>Of ${Vocabulary.REHAB_PARAMETERS.length} tracked parameters.</p>
    <div style="height:12px"></div>
    <span class="badge ${recorded > 0 ? 'blue' : ''}">${recorded} recorded</span>
  </div>
  <div class="card pad">
    <h3>12-month outcomes</h3>
    <p>Parameters with a 12-month value captured.</p>
    <div style="height:12px"></div>
    <span class="badge ${complete > 0 ? 'green' : 'orange'}">${complete} complete</span>
  </div>
  <div class="card pad">
    <h3>Outstanding</h3>
    <p>Parameters still awaiting a 12-month result.</p>
    <div style="height:12px"></div>
    <span class="badge ${recorded - complete > 0 ? 'yellow' : 'green'}">${Math.max(0, recorded - complete)} due</span>
  </div>
</div>

<div style="height:16px"></div>

<form method="post" action="${Support.e(Support.url('rehab', { action: 'save' }))}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="card">
    <div class="card-header">
      <div><h3>Functional Outcome Tracker</h3><p>Baseline, 6-month and 12-month monitoring. Leave a row blank to remove it.</p></div>
    </div>
    <div class="card-body table-wrap">
      <table>
        <thead>
          <tr><th>Parameter</th><th>Baseline</th><th>6 months</th><th>12 months</th><th>Responsible service</th><th>Status</th></tr>
        </thead>
        <tbody>
          ${Vocabulary.REHAB_PARAMETERS.map((parameter) => {
            const row: Row = existing[parameter] ?? {};
            const base = 'rehab[' + parameter + ']';
            return html`            <tr>
              <td><strong>${Support.e(parameter)}</strong></td>
              <td><input class="input" name="${Support.e(base)}[baseline]" value="${Support.e(row.baseline ?? '')}" ${dis}></td>
              <td><input class="input" name="${Support.e(base)}[months_6]" value="${Support.e(row.months_6 ?? '')}" ${dis}></td>
              <td><input class="input" name="${Support.e(base)}[months_12]" value="${Support.e(row.months_12 ?? '')}" ${dis}></td>
              <td><input class="input" name="${Support.e(base)}[service]" value="${Support.e(row.service ?? services[parameter])}" ${dis}></td>
              <td>
                <select class="input" name="${Support.e(base)}[status]" ${dis}>
                  <option value="">—</option>
                  ${statuses.map((status) => html`                    <option value="${Support.e(status)}" ${(row.status ?? '') === status ? 'selected' : ''}>
                      ${Support.e(status)}
                    </option>
                  `)}                </select>
              </td>
            </tr>
          `;
          })}        </tbody>
      </table>
    </div>

    ${!readonly ? html`      <div class="card-body" style="padding-top:0">
        <div class="form-actions"><button type="submit" class="button primary">Save rehabilitation assessments</button></div>
      </div>
    ` : ''}  </div>
</form>

<div style="height:16px"></div>


<form method="post" action="${Support.e(Support.url('rehab', { action: 'save-anthro' }))}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="card">
    <div class="card-header">
      <div>
        <h3>Face &amp; Neck Anthropometry</h3>
        <p>Serial facial, neck and nutritional measurements from pre-op onward. BMI is computed automatically.</p>
      </div>
      <span class="badge teal">${Object.keys(anthro).length} / ${Vocabulary.ANTHRO_TIMEPOINTS.length} timepoints</span>
    </div>
    <div class="card-body table-wrap">
      <table>
        <thead>
          <tr>
            <th>Measurement</th>
            ${Vocabulary.ANTHRO_TIMEPOINTS.map((tp) => html`              <th>${Support.e(tp)}</th>
            `)}          </tr>
        </thead>
        <tbody>
          <tr>
            <td><strong>Date measured</strong></td>
            ${Vocabulary.ANTHRO_TIMEPOINTS.map((tp) => html`              <td><input type="date" class="input" name="anthro[${Support.e(tp)}][measured_date]"
                         value="${Support.e(anthro[tp]?.measured_date ?? '')}" ${dis}></td>
            `)}          </tr>

          ${Object.entries(Vocabulary.ANTHRO_FIELDS).map(([field, [label, unit]]) => html`            <tr>
              <td><strong>${Support.e(label)}</strong> <span style="color:var(--muted)">(${Support.e(unit)})</span></td>
              ${Vocabulary.ANTHRO_TIMEPOINTS.map((tp) => html`                <td><input type="number" step="0.1" min="0" inputmode="decimal" class="input"
                           name="anthro[${Support.e(tp)}][${Support.e(field)}]"
                           aria-label="${Support.e(label + ' at ' + tp)}"
                           value="${Support.e(anthro[tp]?.[field] ?? '')}" ${dis}></td>
              `)}            </tr>
          `)}
          <tr>
            <td><strong>BMI</strong> <span style="color:var(--muted)">(kg/m², computed)</span></td>
            ${Vocabulary.ANTHRO_TIMEPOINTS.map((tp) => {
              const bmi = Support.bmi(anthro[tp]?.weight_kg ?? null, elvis(anthro[tp]?.height_cm ?? null, carriedHeight));
              return html`              <td><span class="badge ${bmi === null ? '' : (bmi < 18.5 ? 'orange' : (bmi >= 30 ? 'yellow' : 'green'))}">
                ${bmi === null ? '—' : Support.e(bmi)}
              </span></td>
            `;
            })}          </tr>
        </tbody>
      </table>
    </div>

    ${!readonly ? html`      <div class="card-body" style="padding-top:0">
        <div class="form-actions"><button type="submit" class="button primary">Save anthropometry</button></div>
      </div>
    ` : ''}  </div>
</form>

`;
}
