// Port of views/phases/treatment.php
/** @var patient FullPatient|null, patients array, page string, metricFilters array */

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

  const t: Record<string, any> = patient?.treatment_plan ?? {};
  const s: Record<string, any> = patient?.staging ?? {};
  const readonly = !Auth.canEdit();
  const ro: Record<string, unknown> = readonly ? { disabled: true } : {};

  const head = html`<div class="page-title">
  <div>
    <h2>Treatment Planning</h2>
    <p>Planned modality, treatment intent and the interval from MDT recommendation to treatment initiation.</p>
  </div>
</div>

`;

  if (!patient) {
    return html`${head}  ${await View.partial('partials/no_patient')}
`;
  }

  return html`${head}
${await View.partial('partials/patient_picker', { patients, patient, page })}
<form method="post" action="${Support.url('treatment', { action: 'save' })}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="grid two">
    <div class="card pad">
      <h3>Treatment Intent</h3>
      <p>Curative and palliative pathways are tracked separately.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.select('intent', 'Intent', Vocabulary.TREATMENT_INTENT, t.intent ?? (s.intent ?? ''), ro)}
        ${Form.date('planned_start_date', 'Planned start date', t.planned_start_date ?? '', ro)}
        ${Form.date('actual_start_date', 'Actual start date', t.actual_start_date ?? '', ro)}
      </div>
    </div>

    <div class="card pad">
      <h3>Planned Modalities</h3>
      <p>Supports single or multimodality treatment plans.</p>
      <div style="height:12px"></div>
      ${Form.chips('modalities', Vocabulary.MODALITIES, Support.fromCsv(t.modalities ?? null), readonly)}

      <div style="height:14px"></div>
      ${Form.textarea('notes', 'Planning notes', t.notes ?? '', ro)}

      ${!readonly ? html`<div class="form-actions"><button type="submit" class="button primary">Save treatment plan</button></div>
      ` : ''}</div>
  </div>
</form>

`;
}
