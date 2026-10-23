// Port of views/phases/surgery.php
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

  const s: Record<string, any> = patient?.surgery ?? {};
  const readonly = !Auth.canEdit();
  const ro: Record<string, unknown> = readonly ? { disabled: true } : {};

  const head = html`<div class="page-title">
  <div>
    <h2>Surgical Treatment</h2>
    <p>Operation details, reconstruction method and postoperative outcomes.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  ${await View.partial('partials/no_patient')}
`;
  }

  return html`${head}
${await View.partial('partials/patient_picker', { patients, patient, page })}
<form method="post" action="${Support.url('surgery', { action: 'save' })}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="grid two">
    <div class="card pad">
      <h3>Operation Details</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.date('surgery_date', 'Surgery date', s.surgery_date ?? '', ro)}
        ${Form.text('procedure_name', 'Procedure', s.procedure_name ?? '', ro)}
        ${Form.text('surgeon', 'Surgeon / team', s.surgeon ?? '', ro)}
        ${Form.select('reconstruction', 'Reconstruction', Vocabulary.RECONSTRUCTION, s.reconstruction ?? '', ro)}
      </div>
    </div>

    <div class="card pad">
      <h3>Postoperative Course</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.number('icu_days', 'ICU stay (days)', s.icu_days ?? '', { ...ro, min: 0 })}
        ${Form.number('hospital_days', 'Hospital stay (days)', s.hospital_days ?? '', { ...ro, min: 0 })}
        ${Form.text('complications', 'Complications', s.complications ?? '', { ...ro, placeholder: 'None' })}
        ${Form.select('discharge_status', 'Discharge status', Vocabulary.DISCHARGE_STATUS, s.discharge_status ?? '', ro)}
      </div>

      ${!readonly ? html`<div class="form-actions"><button type="submit" class="button primary">Save surgical record</button></div>
      ` : ''}</div>
  </div>
</form>

`;
}
