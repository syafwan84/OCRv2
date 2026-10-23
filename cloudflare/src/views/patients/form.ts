// Port of views/patients/form.php

/** @var patient  array|null */

import type { ViewData } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Form } from '../../lib/Form';
import { intval } from '../../lib/Php';
import { Support } from '../../lib/Support';
import { Vocabulary } from '../../lib/Vocabulary';

export default async function view(d: ViewData): Promise<Raw> {
  const patient: Record<string, any> | null = d.patient ?? null;

  const isEdit = patient !== null;

  return html`
<div class="page-title">
  <div>
    <h2>${isEdit ? 'Edit Patient' : 'New Patient'}</h2>
    <p>
      ${isEdit
        ? html`Update demographics, identifiers and risk profile for ${patient.mrn}.`
        : 'Register a new patient. Clinical phases are recorded from their own pages once the record exists.'}
    </p>
  </div>
  <a class="button ghost" href="${Support.url('patients')}">Back to registry</a>
</div>

<form method="post" action="${Support.url('patients', { action: 'save' })}">
  ${Csrf.field()}
  ${isEdit ? html`
    <input type="hidden" name="id" value="${intval(patient.id)}">
  ` : ''}

  <div class="card pad">
    <h3>Core Patient Fields</h3>
    <p>Demographics and identifiers used across every registry module.</p>
    <div style="height:14px"></div>

    <div class="form-grid">
      ${Form.text('mrn', 'MRN *', patient?.mrn ?? '', { required: true, placeholder: 'OC-2026-001' })}
      ${Form.text('name', 'Full name *', patient?.name ?? '', { required: true })}
      ${Form.text('ic_passport', 'IC / Passport', patient?.ic_passport ?? '')}
      ${Form.number('age', 'Age', patient?.age ?? '', { min: 0, max: 120 })}
      ${Form.select('sex', 'Sex', Vocabulary.SEX, patient?.sex ?? '')}
      ${Form.select('ethnicity', 'Ethnicity', Vocabulary.ETHNICITY, patient?.ethnicity ?? '')}
      ${Form.text('occupation', 'Occupation', patient?.occupation ?? '')}
      ${Form.text('phone', 'Contact number', patient?.phone ?? '')}
      ${Form.select('care_status', 'Care status', Vocabulary.CARE_STATUS, patient?.care_status ?? 'Registered')}
      ${Form.select('vital_status', 'Vital status', Vocabulary.VITAL_STATUS, patient?.vital_status ?? 'Alive')}
    </div>

    <div style="height:12px"></div>
    ${Form.textarea('address', 'Address', patient?.address ?? '')}
  </div>

  <div style="height:16px"></div>

  <div class="card pad">
    <h3>Risk Profile</h3>
    <p>Smoking, smokeless tobacco, betel quid, alcohol, HPV, previous OPMD and family history.</p>
    <div style="height:12px"></div>
    ${Form.chips('risk_factors', Vocabulary.RISK_FACTORS, patient?.risk_factors ?? [])}
  </div>

  <div class="form-actions">
    <button type="submit" class="button primary">${isEdit ? 'Save changes' : 'Create patient'}</button>
    <a class="button ghost" href="${Support.url('patients')}">Cancel</a>

    ${isEdit && Auth.isAdmin() ? html`
      <span style="flex:1"></span>
    ` : ''}
  </div>
</form>

${isEdit && Auth.isAdmin() ? html`
  <div style="height:16px"></div>
  <div class="card pad">
    <h3>Danger zone</h3>
    <p>Deleting a patient permanently removes every linked clinical record: detection, diagnosis, staging, treatment, surgery, adjuvant therapy, rehabilitation, follow-ups, recurrences and outcomes.</p>
    <form method="post" action="${Support.url('patients', { action: 'delete' })}" class="form-actions">
      ${Csrf.field()}
      <input type="hidden" name="patient_id" value="${intval(patient.id)}">
      <button type="submit" class="button danger"
              data-confirm="Permanently delete ${patient.mrn} and all linked clinical records? This cannot be undone.">
        Delete patient
      </button>
    </form>
  </div>
` : ''}
`;
}
