// Port of views/phases/survivorship.php
import type { ViewData } from '../../lib/View';
import { View } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Support } from '../../lib/Support';
import { Vocabulary } from '../../lib/Vocabulary';
import { empty, intval, today } from '../../lib/Php';

/** @var array|null $patient @var array $patients @var string $page */

type Row = Record<string, any>;

export default async function view(d: ViewData): Promise<Raw> {
  const { patient, patients, page } = d;

  const readonly = !Auth.canEdit();

  const head = html`<div class="page-title">
  <div>
    <h2>Survivorship Programme</h2>
    <p>Long-term surveillance schedule, imaging and recurrence detection for the selected patient.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  ${await View.partial('partials/no_patient')}
`;
  }

  const followups: Record<string, Row> = {};
  for (const row of (patient.followups ?? []) as Row[]) {
    followups[row.timepoint] = row;
  }
  const followupCount = Object.keys(followups).length;
  const allFollowups: Row[] = patient.followups ?? [];

  // A sensible anchor for generating the schedule: treatment start, else surgery.
  const anchor = patient.treatment_plan?.actual_start_date
    ?? (patient.surgery?.surgery_date ?? '');

  const badgeFor = (row: Row): string => {
    if (!empty(row.completed_date)) return 'badge green';
    if (row.status === 'Missed') return 'badge red';
    if (row.status === 'Urgent') return 'badge red';
    if (!empty(row.due_date) && row.due_date < today()) return 'badge orange';
    return 'badge blue';
  };

  return html`${head}

${await View.partial('partials/patient_picker', { patients, patient, page })}
<div class="card">
  <div class="card-header">
    <div><h3>Follow-up Schedule — ${Support.e(patient.mrn)}</h3><p>Standard timepoints from 2 weeks to 60 months.</p></div>
    <span class="badge teal">${followupCount} / ${Object.keys(Vocabulary.FOLLOWUP_TIMEPOINTS).length} scheduled</span>
  </div>

  <div class="card-body">
    ${followupCount === 0 ? html`      <div class="empty-state" style="padding-top:0">
        <strong>No schedule generated</strong>
        Generate the standard 2-week to 60-month schedule from a treatment anchor date.
      </div>
    ` : html`      <div class="grid auto">
        ${Object.entries(Vocabulary.FOLLOWUP_TIMEPOINTS).map(([timepoint]) => {
          const row = followups[timepoint] ?? null;
          return html`          <div class="status-tile">
            <strong>${Support.e(timepoint)}</strong>
            <span>${row ? html`Due ${Support.date(row.due_date)}` : 'Not scheduled'}</span>
            ${row ? html`              <span class="${Support.e(badgeFor(row))}">${Support.e(row.status)}</span>
            ` : html`              <span class="badge">—</span>
            `}          </div>
        `;
        })}      </div>
    `}
    ${!readonly ? html`      <div style="height:16px"></div>
      <form method="post" action="${Support.e(Support.url('survivorship', { action: 'generate' }))}"
            style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap">
        ${Csrf.field()}
        <input type="hidden" name="patient_id" value="${intval(patient.id)}">
        <div class="field" style="margin:0; min-width:220px">
          <label for="anchor_date">Anchor date (treatment or surgery start)</label>
          <input type="date" id="anchor_date" name="anchor_date" class="input" value="${Support.e(anchor)}" required>
        </div>
        <button type="submit" class="button primary">Generate missing timepoints</button>
      </form>
    ` : ''}  </div>
</div>

${followupCount !== 0 && !readonly ? html`  <div style="height:16px"></div>
  <div class="card">
    <div class="card-header"><div><h3>Record a Follow-up Visit</h3><p>Update one timepoint at a time.</p></div></div>
    ${/* A <form> cannot be a child of <tr>, so each row's form lives outside the
         table and the controls bind to it by id via the HTML5 `form` attribute. */
    allFollowups.map((row) => html`      <form id="followup-${intval(row.id)}" method="post"
            action="${Support.e(Support.url('survivorship', { action: 'save' }))}">
        ${Csrf.field()}
        <input type="hidden" name="patient_id" value="${intval(patient.id)}">
        <input type="hidden" name="followup_id" value="${intval(row.id)}">
      </form>
    `)}
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Timepoint</th><th>Due date</th><th>Completed</th><th>Clinical exam</th><th>Imaging</th><th>Recurrence concern</th><th>Status</th><th></th></tr></thead>
        <tbody>
          ${allFollowups.map((row) => {
            const fid = 'followup-' + intval(row.id);
            return html`            <tr>
              <td><strong>${Support.e(row.timepoint)}</strong></td>
              <td><input type="date" class="input" form="${fid}" name="due_date" value="${Support.e(row.due_date)}"></td>
              <td><input type="date" class="input" form="${fid}" name="completed_date" value="${Support.e(row.completed_date)}"></td>
              <td><input class="input" form="${fid}" name="clinical_exam" value="${Support.e(row.clinical_exam)}"></td>
              <td><input class="input" form="${fid}" name="imaging" value="${Support.e(row.imaging)}"></td>
              <td><input class="input" form="${fid}" name="recurrence_concern" value="${Support.e(row.recurrence_concern)}"></td>
              <td>
                <select class="input" form="${fid}" name="status">
                  ${Vocabulary.FOLLOWUP_STATUS.map((status) => html`                    <option value="${Support.e(status)}" ${row.status === status ? 'selected' : ''}>${Support.e(status)}</option>
                  `)}                </select>
              </td>
              <td><button type="submit" form="${fid}" class="button small primary">Save</button></td>
            </tr>
          `;
          })}        </tbody>
      </table>
    </div>
  </div>
` : ''}
`;
}
