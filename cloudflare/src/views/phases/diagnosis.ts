// Port of views/phases/diagnosis.php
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

  const d: Record<string, any>   = patient?.diagnosis ?? {};
  const det: Record<string, any> = patient?.detection ?? {};
  const readonly = !Auth.canEdit();
  const ro: Record<string, unknown> = readonly ? { disabled: true } : {};

  const head = html`<div class="page-title">
  <div>
    <h2>Diagnostic Pathway</h2>
    <p>Clinical assessment, biopsy timeline, histopathology and the high-risk histological features that drive adjuvant decisions.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  ${await View.partial('partials/no_patient')}
`;
  }

  const intervals: Array<[string, number | null, number]> = [
    ['First consult → biopsy', Support.daysBetween(det.first_appointment_date ?? null, d.biopsy_date ?? null), Vocabulary.QUALITY_TARGETS['consult_to_biopsy']![1]],
    ['Biopsy → histopathology', Support.daysBetween(d.biopsy_date ?? null, d.histopath_date ?? null), Vocabulary.QUALITY_TARGETS['biopsy_to_histopath']![1]],
  ];

  return html`${head}
${await View.partial('partials/patient_picker', { patients, patient, page })}
<form method="post" action="${Support.url('diagnosis', { action: 'save' })}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="grid two">
    <div class="card pad">
      <h3>Clinical Assessment</h3>
      <p>Primary lesion and nodal status at the first specialist assessment.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.select('lesion_site', 'Site of lesion', Vocabulary.TUMOUR_SITES, d.lesion_site ?? '', ro)}
        ${Form.number('lesion_size_cm', 'Size (cm)', d.lesion_size_cm ?? '', { ...ro, step: '0.1', min: 0 })}
        ${Form.select('appearance', 'Appearance', Vocabulary.APPEARANCE, d.appearance ?? '', ro)}
        ${Form.select('pain', 'Pain', ['Present', 'Absent'], d.pain ?? '', ro)}
        ${Form.select('node_involvement', 'Lymph node involvement', Vocabulary.NODE_INVOLVEMENT, d.node_involvement ?? '', ro)}
        ${Form.text('report_reference', 'Pathology report reference', d.report_reference ?? '', ro)}
      </div>
    </div>

    <div class="card pad">
      <h3>Diagnostic Timeline</h3>
      <p>Intervals are recalculated from these dates for the quality board.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.date('biopsy_date', 'Biopsy performed', d.biopsy_date ?? '', ro)}
        ${Form.date('histopath_date', 'Histopathology result', d.histopath_date ?? '', ro)}
        ${Form.date('diagnosis_date', 'Diagnosis confirmed', d.diagnosis_date ?? '', ro)}
      </div>

      <div style="height:14px"></div>
      <div class="alert-list">
        ${intervals.map(([label, days, target]) => html`<div class="alert">
            <div class="alert-icon">${days === null ? '?' : intval(days)}</div>
            <div><h4>${label}</h4><p>Target &lt;${intval(target)} days</p></div>
            <span class="${Support.intervalBadge(days === null ? null : days, target)}">
              ${days === null ? 'Incomplete' : days + ' days'}
            </span>
          </div>
        `)}</div>
    </div>
  </div>

  <div style="height:16px"></div>

  <div class="card">
    <div class="card-header">
      <div>
        <h3>Histopathology &amp; Histological Risk Features</h3>
        <p>These fields feed both the adjuvant-therapy decision and the future prediction model.</p>
      </div>
    </div>
    <div class="card-body">
      <div class="form-grid">
        ${Form.select('histology_type', 'Histopathology type', Vocabulary.HISTOLOGY_TYPES, d.histology_type ?? '', ro)}
        ${Form.select('grade', 'Grade', Vocabulary.GRADES, d.grade ?? '', ro)}
        ${Form.number('doi_mm', 'Depth of invasion (mm)', d.doi_mm ?? '', { ...ro, step: '0.1', min: 0 })}
        ${Form.select('pni', 'Perineural invasion (PNI)', Vocabulary.PRESENCE, d.pni ?? '', ro)}
        ${Form.select('lvi', 'Lymphovascular invasion (LVI)', Vocabulary.PRESENCE, d.lvi ?? '', ro)}
        ${Form.select('margins', 'Margins', Vocabulary.MARGINS, d.margins ?? '', ro)}
        ${Form.number('margin_mm', 'Margin distance (mm)', d.margin_mm ?? '', { ...ro, step: '0.1', min: 0 })}
        ${Form.select('ene', 'Extranodal extension (ENE)', Vocabulary.PRESENCE, d.ene ?? '', ro)}
      </div>

      <div style="height:12px"></div>
      ${Form.textarea('notes', 'Notes', d.notes ?? '', ro)}

      ${!readonly ? html`<div class="form-actions"><button type="submit" class="button primary">Save diagnostic record</button></div>
      ` : ''}</div>
  </div>
</form>

`;
}
