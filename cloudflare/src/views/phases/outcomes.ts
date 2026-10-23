// Port of views/phases/outcomes.php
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

  const o: Record<string, any> = patient?.outcomes ?? {};
  const readonly = !Auth.canEdit();
  const ro: Record<string, unknown> = readonly ? { disabled: true } : {};

  return html`<div class="page-title">
  <div>
    <h2>Outcomes &amp; Research</h2>
    <p>Oncological outcome status, return to function and patient-reported outcomes for the selected patient. Registry-wide outcomes are on the Overview Dashboard.</p>
  </div>
</div>

${!patient ? html`  ${await View.partial('partials/no_patient')}
` : html`
${await View.partial('partials/patient_picker', { patients, patient, page })}
<form method="post" action="${Support.e(Support.url('outcomes', { action: 'save' }))}">
  ${Csrf.field()}
  <input type="hidden" name="patient_id" value="${intval(patient.id)}">

  <div class="grid two">
    <div class="card pad">
      <h3>Outcome Status — ${Support.e(patient.mrn)}</h3>
      <p>Vital status is recorded on the patient record; dates and causes are captured here.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.date('last_followup_date', 'Last follow-up date', o.last_followup_date ?? '', ro)}
        ${Form.date('date_of_death', 'Date of death', o.date_of_death ?? '', ro)}
        ${Form.text('cause_of_death', 'Cause of death', o.cause_of_death ?? '', ro)}
      </div>

      <div style="height:16px"></div>
      <h3>Return to Function</h3>
      <div style="height:10px"></div>
      <div class="form-grid">
        ${Form.select('employment_status', 'Employment', Vocabulary.FUNCTION_STATUS, o.employment_status ?? '', ro)}
        ${Form.select('smoking_cessation', 'Smoking cessation', Vocabulary.FUNCTION_STATUS, o.smoking_cessation ?? '', ro)}
        ${Form.select('nutritional_recovery', 'Nutritional recovery', Vocabulary.FUNCTION_STATUS, o.nutritional_recovery ?? '', ro)}
        ${Form.select('social_reintegration', 'Social reintegration', Vocabulary.FUNCTION_STATUS, o.social_reintegration ?? '', ro)}
      </div>
    </div>

    <div class="card pad">
      <h3>Patient Reported Outcomes</h3>
      <p>Validated instruments for survivorship and quality-of-life monitoring. Scores are 0–100.</p>
      <div style="height:14px"></div>
      <div class="form-grid">
        ${Form.number('qlq_c30_score', 'EORTC QLQ-C30', o.qlq_c30_score ?? '', { ...ro, step: '0.1', min: 0, max: 100 })}
        ${Form.number('hn35_score', 'EORTC H&N35', o.hn35_score ?? '', { ...ro, step: '0.1', min: 0, max: 100 })}
        ${Form.number('uwqol_score', 'UW-QOL', o.uwqol_score ?? '', { ...ro, step: '0.1', min: 0, max: 100 })}
        ${Form.number('ohip14_score', 'OHIP-14', o.ohip14_score ?? '', { ...ro, step: '0.1', min: 0, max: 100 })}
      </div>

      ${!readonly ? html`        <div class="form-actions"><button type="submit" class="button primary">Save outcome record</button></div>
      ` : ''}    </div>
  </div>
</form>

`}`;
}
