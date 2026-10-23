// Port of views/phases/adjuvant.php
import type { ViewData } from '../../lib/View';
import { View } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Csrf } from '../../lib/Csrf';
import { Form } from '../../lib/Form';
import { Support } from '../../lib/Support';
import { Vocabulary } from '../../lib/Vocabulary';
import { intval } from '../../lib/Php';

/** @var array|null $patient @var array $patients @var string $page */

export default async function view(d: ViewData): Promise<Raw> {
  const { patient, patients, page } = d;

  const a: Record<string, any> = patient?.adjuvant ?? {};
  const readonly = !Auth.canEdit();
  const ro: Record<string, unknown> = readonly ? { disabled: true } : {};

  const rtDays = patient ? Support.daysBetween(a.rt_start ?? null, a.rt_end ?? null) : null;

  return html`<div class="page-title">
  <div>
    <h2>Adjuvant Therapy</h2>
    <p>Radiotherapy, chemotherapy and immunotherapy following surgery, or as the primary oncological treatment.</p>
  </div>
</div>

${!patient ? html`  ${await View.partial('partials/no_patient')}
` : html`
${await View.partial('partials/patient_picker', { patients, patient, page })}
<form method="post" action="${Support.e(Support.url('adjuvant', { action: 'save' }))}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="grid two">
    <div class="card pad">
      <h3>Radiotherapy</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.text('indication', 'Indication', a.indication ?? '', { ...ro, placeholder: 'e.g. positive margin, ENE' })}
        ${Form.select('rt_status', 'RT status', Vocabulary.RT_STATUS, a.rt_status ?? '', ro)}
        ${Form.date('rt_start', 'RT started', a.rt_start ?? '', ro)}
        ${Form.date('rt_end', 'RT completed', a.rt_end ?? '', ro)}
        ${Form.text('rt_dose', 'Dose / fractions', a.rt_dose ?? '', { ...ro, placeholder: '60 Gy / 30 fractions' })}
      </div>

      ${rtDays !== null ? html`        <div style="height:10px"></div>
        <span class="badge blue">Radiotherapy course: ${intval(rtDays)} days</span>
      ` : ''}    </div>

    <div class="card pad">
      <h3>Chemotherapy</h3>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.text('chemo_regimen', 'Regimen', a.chemo_regimen ?? '', { ...ro, placeholder: 'Cisplatin-based' })}
        ${Form.number('cycles_planned', 'Cycles planned', a.cycles_planned ?? '', { ...ro, min: 0, max: 20 })}
        ${Form.number('cycles_completed', 'Cycles completed', a.cycles_completed ?? '', { ...ro, min: 0, max: 20 })}
      </div>

      <div style="height:12px"></div>
      ${Form.textarea('toxicity_notes', 'Toxicity notes', a.toxicity_notes ?? '', ro)}

      ${!readonly ? html`        <div class="form-actions"><button type="submit" class="button primary">Save adjuvant record</button></div>
      ` : ''}    </div>
  </div>
</form>

`}`;
}
