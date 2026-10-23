// Port of views/phases/summary.php
/** @var patient FullPatient|null, patients array, page string */

import type { ViewData } from '../../lib/View';
import { View } from '../../lib/View';
import { html, type Raw } from '../../lib/Html';
import { Auth } from '../../lib/Auth';
import { Form } from '../../lib/Form';
import { Metrics } from '../../lib/Metrics';
import { PatientRepository, type FullPatient, type TimelineEvent } from '../../lib/PatientRepository';
import { Support } from '../../lib/Support';
import { empty, intval, today } from '../../lib/Php';

export default async function view(d: ViewData): Promise<Raw> {
  const { patients, page } = d;
  const patient = d.patient as FullPatient | null;

  if (!patient) {
    return View.partial('partials/no_patient');
  }

  const detection = patient.detection;
  const diagnosis = patient.diagnosis;
  const staging   = patient.staging;
  const plan      = patient.treatment_plan;
  const surgery   = patient.surgery;
  const adjuvant  = patient.adjuvant;
  const outcomes  = patient.outcomes;

  // Flatten the phase rows for the completeness helper, which expects the joined shape.
  const flat = { ...detection, ...diagnosis, ...staging, ...plan, ...surgery, ...outcomes };
  const completeness = Metrics.completenessFor(flat);

  const timeline  = PatientRepository.timeline(patient);
  const tlMetrics = PatientRepository.timelineSummary(patient, timeline);

  // Dot colour: recurrence and death always stand out; future events go grey;
  // otherwise colour by the care phase the event belongs to.
  const dotClass = (event: TimelineEvent): string => {
    if (event.phase === 'recurrence') {
      return 'alert';
    }
    if (event.phase === 'death') {
      return 'death';
    }
    if (event.future) {
      return 'future';
    }
    return 'ph-' + event.phase;
  };

  // Legend: phase → readable label (only the phases actually present are shown).
  const phaseLabels: Record<string, string> = {
    detection:     'Detection',
    diagnosis:     'Diagnosis',
    staging:       'Staging & MDT',
    treatment:     'Treatment',
    surgery:       'Surgery',
    adjuvant:      'Adjuvant',
    anthropometry: 'Anthropometry',
    survivorship:  'Survivorship',
    recurrence:    'Recurrence',
  };
  const phasesPresent = [...new Set(
    timeline
      .filter((e) => !e.future && phaseLabels[e.phase] !== undefined)
      .map((e) => e.phase)
  )];

  const phaseLinks: Record<string, string> = {
    detection:    'Detection & Referral',
    diagnosis:    'Diagnostic Pathway',
    staging:      'Staging & MDT',
    treatment:    'Treatment Planning',
    surgery:      'Surgery',
    adjuvant:     'Adjuvant Therapy',
    rehab:        'Rehabilitation',
    survivorship: 'Survivorship',
    recurrence:   'Recurrence',
    outcomes:     'Outcomes',
  };

  const risk = Metrics.riskProfile(patient);

  // Timeline items, with the "today" divider before the first future event.
  let todayShown = false;
  const timelineItems = timeline.map((event) => {
    let divider: Raw | '' = '';
    if (!todayShown && event.future) {
      divider = html`<div class="tl-today"><span>Today — ${Support.date(today())}</span></div>
                `;
      todayShown = true;
    }
    return html`${divider}<div class="tl-item ${event.future ? 'is-future' : ''}">
                <div class="tl-dot ${dotClass(event)}" aria-hidden="true">${event.icon}</div>
                <div class="tl-body">
                  <h4>${event.label}</h4>
                  <p>
                    ${event.detail !== '' ? html`${event.detail} · ` : ''}
                    Day ${intval(event.day)} of the pathway
                    ${event.future ? ' · upcoming' : ''}
                  </p>
                  ${!empty(event.target) ? html`<span class="tl-target ${event.target!.met ? 'ok' : 'over'}">
                      ${event.target!.met ? '✓' : '!'}
                      ${intval(event.target!.days)}d vs &lt;${intval(event.target!.limit)}d target
                    </span>
                  ` : ''}
                </div>
                <div class="tl-meta">
                  <span class="date">${Support.date(event.date)}</span>
                  <span class="rel">${event.relative}</span>
                  ${event.gap !== null && event.gap > 0 ? html`<span class="gap">+${intval(event.gap)}d</span>
                  ` : ''}
                </div>
              </div>
            `;
  });

  return html`<div class="page-title">
  <div>
    <h2>${patient.mrn} — ${patient.name}</h2>
    <p>
      <span class="badge ${Support.statusColour(patient.care_status)}">${patient.care_status}</span>
      <span class="badge">${patient.vital_status}</span>
      <span class="badge purple">${intval(completeness)}% complete</span>
    </p>
  </div>
  <div style="display:flex; gap:8px">
    ${Auth.canEdit() ? html`<a class="button primary" href="${Support.url('patients', { action: 'edit', id: patient.id })}">Edit patient</a>
    ` : ''}<a class="button ghost" href="${Support.url('patients')}">Back to registry</a>
  </div>
</div>

${await View.partial('partials/patient_picker', { patients, patient, page })}
<div class="subnav">
  ${Object.entries(phaseLinks).map(([slug, label]) => html`<a class="badge teal" style="text-decoration:none"
       href="${Support.url(slug, { patient_id: patient.id })}">
      ${label}
    </a>
  `)}</div>

<div class="split">
  <div class="stack">
    <div class="card">
      <div class="card-header">
        <div><h3>Care Timeline</h3><p>Every recorded event for this patient, in sequence and relative to today.</p></div>
        <span class="badge blue">${timeline.length} event${timeline.length === 1 ? '' : 's'}</span>
      </div>
      <div class="card-body">
        ${timeline.length === 0 ? html`<div class="empty-state" style="padding-top:0">
            <strong>No dated events yet</strong>
            Record detection, diagnosis or treatment dates and they will appear here as a timeline.
          </div>
        ` : html`
          ${tlMetrics.length !== 0 ? html`<div class="tl-metrics">
              ${tlMetrics.map((m) => html`<div class="tl-metric">
                  <span class="tl-metric-label">${m.label}</span>
                  <strong>${m.value}</strong>
                  <span class="tl-metric-note">${m.note}</span>
                </div>
              `)}</div>
          ` : ''}
          ${phasesPresent.length !== 0 ? html`<div class="tl-legend">
              ${phasesPresent.map((ph) => html`<span class="tl-legend-item"><span class="tl-swatch ph-${ph}"></span>${phaseLabels[ph]}</span>
              `)}</div>
          ` : ''}
          <div class="tl">
            ${timelineItems}</div>
        `}</div>
    </div>

    <div class="card">
      <div class="card-header"><div><h3>Recurrences</h3><p>All recorded recurrence events.</p></div></div>
      ${patient.recurrences.length === 0 ? html`<div class="empty-state">No recurrence recorded for this patient.</div>
      ` : html`<div class="card-body table-wrap">
          <table>
            <thead><tr><th>Type</th><th>Diagnosed</th><th>Site</th><th>Method</th><th>Treatment</th><th>Status</th></tr></thead>
            <tbody>
              ${patient.recurrences.map((recurrence) => html`<tr>
                  <td><span class="badge red">${recurrence.recurrence_type}</span></td>
                  <td>${Support.date(recurrence.date_diagnosed)}</td>
                  <td>${Support.show(recurrence.site)}</td>
                  <td>${Support.show(recurrence.diagnostic_method)}</td>
                  <td>${Support.show(recurrence.treatment)}</td>
                  <td>${Support.show(recurrence.status)}</td>
                </tr>
              `)}</tbody>
          </table>
        </div>
      `}</div>
  </div>

  <div class="stack">
    <div class="card pad">
      <div class="risk-head">
        <div class="risk-score risk-${risk.band}">
          ${intval(risk.score)}<small>/${intval(risk.max)}</small>
        </div>
        <div>
          <h3 style="margin:0">Prognostic Risk: <span class="risk-band-${risk.band}">${risk.band}</span></h3>
          <p style="margin:4px 0 0; color:var(--muted); font-size:12px; line-height:1.4">
            Descriptive stratification from known adverse features — <strong>not a prediction</strong>, not for clinical decisions.
          </p>
        </div>
      </div>

      ${risk.factors.length !== 0 ? html`<div class="risk-factors">
          ${risk.factors.map((factor) => html`<div class="risk-factor ${factor.present ? 'on' : ''}">
              <span>${factor.label}</span>
              <span class="pts">+${intval(factor.points)}</span>
            </div>
          `)}</div>
      ` : ''}
      ${risk.missing.length !== 0 ? html`<p style="color:var(--muted); font-size:12px; margin:10px 0 0">
          Not scored (data missing): ${risk.missing.join(', ')}.
        </p>
      ` : ''}</div>

    <div class="card pad">
      <h3>Demographics</h3>
      <div style="height:12px"></div>
      <div class="form-grid">
        ${Form.readonly('IC / Passport', patient.ic_passport)}
        ${Form.readonly('Age', patient.age)}
        ${Form.readonly('Sex', patient.sex)}
        ${Form.readonly('Ethnicity', patient.ethnicity)}
        ${Form.readonly('Occupation', patient.occupation)}
        ${Form.readonly('Contact', patient.phone)}
      </div>

      <div style="height:16px"></div>
      <h3>Risk Profile</h3>
      <div style="height:10px"></div>
      ${patient.risk_factors.length === 0 ? html`<p style="color:var(--muted); font-size:13px; margin:0">No risk factors recorded.</p>
      ` : html`<div class="chips">
          ${patient.risk_factors.map((factor) => html`<span class="chip selected">${factor}</span>
          `)}</div>
      `}</div>

    <div class="card pad">
      <h3>Clinical Snapshot</h3>
      <div style="height:12px"></div>
      <div class="form-grid">
        ${Form.readonly('Lesion site', diagnosis.lesion_site ?? null)}
        ${Form.readonly('Histology', diagnosis.histology_type ?? null)}
        ${Form.readonly('Clinical stage', staging.clinical_stage ?? null)}
        ${Form.readonly('cTNM', ((staging.ct_category ?? '') + ' ' + (staging.cn_category ?? '') + ' ' + (staging.cm_category ?? '')).trim())}
        ${Form.readonly('Margins', diagnosis.margins ?? null)}
        ${Form.readonly('ENE', diagnosis.ene ?? null)}
        ${Form.readonly('Intent', plan.intent ?? null)}
        ${Form.readonly('Modalities', plan.modalities ?? null)}
        ${Form.readonly('Procedure', surgery.procedure_name ?? null)}
        ${Form.readonly('Radiotherapy', adjuvant.rt_dose ?? null)}
      </div>
    </div>
  </div>
</div>
`;
}
