// Port of views/phases/detection.php
/** @var patient FullPatient|null, patients array, page string */

import type { ViewData } from '../../lib/View';
import { View } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Form } from '../../lib/Form';
import { Support } from '../../lib/Support';
import { Vocabulary } from '../../lib/Vocabulary';
import { intval } from '../../lib/Php';

export default async function view(data: ViewData): Promise<Raw> {
  const { patients, patient, page } = data;

  const d: Record<string, any> = patient?.detection ?? {};
  const readonly = !Auth.canEdit();

  const head = html`<div class="page-title">
  <div>
    <h2>Detection &amp; Referral</h2>
    <p>Captures the first point of suspicion, the referral source and how quickly the patient reached specialist care.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  <div class="card"><div class="empty-state">
    <strong>No patients in the registry yet</strong>
    Add a patient before recording detection and referral details.
  </div></div>
`;
  }

  // Timeline is anchored on the detection date; each step shows elapsed days.
  const anchor = d.date_detected ?? null;
  const steps: Array<[string, string, unknown, string | null]> = [
    ['1', 'Lesion first detected', 'Patient or provider identifies a suspicious oral lesion', d.date_detected ?? null],
    ['2', 'Referral generated', Support.show(d.referral_source ?? null, 'Source not recorded'), d.referral_date ?? null],
    ['3', 'Referral received', 'Registry opens the diagnostic pathway', d.referral_received_date ?? null],
    ['4', 'First specialist appointment', 'Clinical assessment and biopsy decision', d.first_appointment_date ?? null],
  ];

  const waitDays = Support.daysBetween(d.referral_received_date ?? null, d.first_appointment_date ?? null);
  const target   = Vocabulary.QUALITY_TARGETS['referral_to_consult']![1];

  const ro = readonly ? { disabled: true } : {};

  return html`${head}
${await View.partial('partials/patient_picker', { patients, patient, page })}
<div class="grid two">
  <form class="card pad" method="post" action="${Support.url('detection', { action: 'save' })}">
    ${Csrf.field()}
    <input type="hidden" name="patient_id" value="${intval(patient.id)}">

    <h3>Initial Detection</h3>
    <p>Lesion tracking from community, primary care, dental or self-detection.</p>
    <div style="height:14px"></div>

    <div class="form-grid">
      ${Form.date('date_detected', 'Date lesion first detected', d.date_detected ?? '', ro)}
      ${Form.select('detected_by', 'Detected by', Vocabulary.DETECTED_BY, d.detected_by ?? '', ro)}
      ${Form.select('referral_source', 'Referral source', Vocabulary.REFERRAL_SOURCE, d.referral_source ?? '', ro)}
      ${Form.date('referral_date', 'Referral date', d.referral_date ?? '', ro)}
      ${Form.date('referral_received_date', 'Referral received date', d.referral_received_date ?? '', ro)}
      ${Form.date('first_appointment_date', 'First specialist appointment', d.first_appointment_date ?? '', ro)}
    </div>

    <div style="height:12px"></div>
    ${Form.textarea('notes', 'Notes', d.notes ?? '', ro)}

    ${!readonly ? html`<div class="form-actions">
        <button type="submit" class="button primary">Save detection record</button>
      </div>
    ` : ''}</form>

  <div class="card">
    <div class="card-header">
      <div><h3>Access Timeline</h3><p>Days elapsed from first detection.</p></div>
      <span class="${Support.intervalBadge(waitDays === null ? null : waitDays, target)}">
        ${waitDays === null ? 'Incomplete' : `Referral → consult: ${waitDays}d`}
      </span>
    </div>
    <div class="card-body timeline">
      ${steps.map(([number, heading, subtitle, date]) => {
        const elapsed = Support.daysBetween(anchor, date);
        return html`<div class="timeline-item">
          <div class="dot">${number}</div>
          <div>
            <h4>${heading}</h4>
            <span>${Support.show(subtitle)} · ${Support.date(date, 'date not recorded')}</span>
          </div>
          <strong>
            ${elapsed === null ? '—' : 'Day ' + elapsed}
          </strong>
        </div>
      `;
      })}</div>
  </div>
</div>

`;
}
