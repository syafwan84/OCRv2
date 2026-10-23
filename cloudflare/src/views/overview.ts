// Port of views/overview.php
import type { ViewData } from '../lib/View';
import { html, raw, type Raw } from '../lib/Html';
import { Auth } from '../lib/Auth';
import { Metrics, type Interval, type MetricFilters } from '../lib/Metrics';
import { PatientRepository } from '../lib/PatientRepository';
import { Support } from '../lib/Support';
import { Vocabulary } from '../lib/Vocabulary';
import { empty, intval, round, today } from '../lib/Php';

export default async function view(d: ViewData): Promise<Raw> {
  const metricFilters: MetricFilters = d.metricFilters;

  const f = metricFilters;

  const total     = await Metrics.totalPatients(f);
  const newCases  = await Metrics.newCases(f);
  const intervals = await Metrics.allIntervals(f);

  const marginPositivity = await Metrics.marginPositivity(f);
  const recurrenceRate   = await Metrics.recurrenceRate(f);
  const survival         = await Metrics.survival(12, f);
  const survival3        = await Metrics.survival(36, f);
  const completeness     = await Metrics.completeness(f);

  const stages = await Metrics.stageDistribution(f);
  const sites  = await Metrics.siteDistribution(f);
  const lanes  = await Metrics.worklist(f);
  const alerts = await Metrics.alerts();

  // Registry-wide outcomes (relocated here from the per-patient Outcomes page).
  const rtf          = await Metrics.returnToFunction(f);
  const rtfComposite = await Metrics.returnToFunctionComposite(f);
  const diseaseFree  = recurrenceRate === null ? null : 100 - recurrenceRate;

  // Operational worklists (relocated here from the individual Patient Care pages).
  const treatmentDue = await PatientRepository.treatmentWorklist(8);
  const surveillance = await PatientRepository.followupsDue(30);
  const adjuvantQ    = await PatientRepository.adjuvantQueue(8);
  const mdtTarget    = Vocabulary.QUALITY_TARGETS['mdt_to_treatment']![1];

  // Build the donut's conic-gradient from the real stage split.
  const stageColours: Record<string, string> = {
    I:       'var(--brand)',
    II:      'var(--blue)',
    III:     'var(--accent)',
    IV:      'var(--purple)',
    Pending: '#94a3b8',
  };
  const stageTotal = Object.values(stages).reduce((a, b) => a + b, 0);
  const segments: string[] = [];
  let cursor = 0.0;

  for (const [stage, count] of Object.entries(stages)) {
    if (count === 0) {
      continue;
    }
    const slice = (count / Math.max(1, stageTotal)) * 100;
    segments.push(`${stageColours[stage]} ${cursor.toFixed(2)}% ${(cursor + slice).toFixed(2)}%`);
    cursor += slice;
  }
  const donut = segments.length === 0
    ? '#e2e8f0 0 100%'
    : segments.join(', ');

  const siteValues = Object.values(sites);
  const siteMax = siteValues.length === 0 ? 1 : Math.max(...siteValues);

  /** Render one KPI card for a care-pathway interval. */
  const intervalCard = (interval: Interval, note: string): Raw => {
    const median = interval.median;
    const badge  = Support.intervalBadge(median, interval.target);
    const width  = median === null ? 0 : Support.barWidth(100 - ((median / Math.max(1, interval.target)) * 50));
    return html`
    <div class="metric">
      <div class="metric-top">
        <div class="metric-label">${Support.e(note)}</div>
        <span class="${Support.e(badge)}">Target &lt;${intval(interval.target)}d</span>
      </div>
      <div class="metric-value ${median === null ? 'muted' : ''}">
        ${median === null ? 'No data' : html`${Support.e(round(median))}d`}
      </div>
      <div class="metric-note">
        Median across ${intval(interval.n)} patient(s).
        ${interval.exceptions > 0 ? interval.exceptions + ' beyond target.' : 'All within target.'}
      </div>
      <div class="progress"><div class="bar" style="width: ${width}%"></div></div>
    </div>
    `;
  };

  const swatchClass: Record<string, string> = { I: '', II: 'blue', III: 'orange', IV: 'purple', Pending: 'gray' };

  return html`
<div class="hero">
  <div class="hero-content">
    <span class="eyebrow">SASMEC Oral Cancer Care Continuum</span>
    <h2>Executive dashboard for detection, diagnosis, treatment, rehabilitation, survivorship and outcomes.</h2>
    <p>
      Every figure below is computed live from the registry database
      (${intval(total)} patient record${total === 1 ? '' : 's'} in the current view).
    </p>
    <div class="hero-actions">
      ${Auth.canEdit() ? html`
        <a class="button" href="${Support.e(Support.url('patients', { action: 'new' }))}">Add Patient</a>
      ` : ''}
      <a class="button" href="${Support.e(Support.url('quality', f))}">Open Quality KPIs</a>
      <a class="button" href="${Support.e(Support.url('survivorship'))}">Follow-up Due List</a>
    </div>
  </div>
</div>

<div class="grid four">
  <div class="metric">
    <div class="metric-top">
      <div class="metric-label">New cases</div>
      <span class="badge blue">Case volume</span>
    </div>
    <div class="metric-value">${intval(newCases)}</div>
    <div class="metric-note">Patients with a confirmed diagnosis date${empty(f.year) ? ' across all years' : html` in ${Support.e(f.year)}`}.</div>
    <div class="progress"><div class="bar blue" style="width: ${Support.barWidth(Support.percent(newCases, Math.max(1, total)))}%"></div></div>
  </div>

  ${intervalCard(intervals['referral_to_consult']!, 'Referral to first consult')}
  ${intervalCard(intervals['diagnosis_to_mdt']!, 'Diagnosis to MDT')}
  ${intervalCard(intervals['mdt_to_treatment']!, 'MDT to treatment')}
</div>

<div style="height:16px"></div>

<div class="grid four">
  <div class="metric">
    <div class="metric-top"><div class="metric-label">Margin positivity</div><span class="badge yellow">Surgical KPI</span></div>
    <div class="metric-value ${marginPositivity === null ? 'muted' : ''}">
      ${marginPositivity === null ? 'No data' : intval(marginPositivity) + '%'}
    </div>
    <div class="metric-note">Positive margins as a share of all reported resection margins.</div>
  </div>

  <div class="metric">
    <div class="metric-top"><div class="metric-label">Recurrence rate</div><span class="badge red">Outcome</span></div>
    <div class="metric-value ${recurrenceRate === null ? 'muted' : ''}">
      ${recurrenceRate === null ? 'No data' : intval(recurrenceRate) + '%'}
    </div>
    <div class="metric-note">Patients with at least one local, regional or distant recurrence.</div>
  </div>

  <div class="metric">
    <div class="metric-top"><div class="metric-label">1-year survival</div><span class="badge teal">Oncology</span></div>
    <div class="metric-value ${survival.percent === null ? 'muted' : ''}">
      ${survival.percent === null ? 'No data' : intval(survival.percent) + '%'}
    </div>
    <div class="metric-note">
      ${survival.eligible === 0
        ? 'No patient has yet reached the 1-year milestone.'
        : raw(survival.alive + ' of ' + survival.eligible + ' patients past the 1-year milestone.')}
    </div>
  </div>

  <div class="metric">
    <div class="metric-top"><div class="metric-label">Registry completeness</div><span class="badge purple">Data quality</span></div>
    <div class="metric-value ${completeness === null ? 'muted' : ''}">
      ${completeness === null ? 'No data' : intval(completeness) + '%'}
    </div>
    <div class="metric-note">Core pathway fields populated across demographics, staging, MDT and treatment.</div>
    <div class="progress"><div class="bar purple" style="width: ${Support.barWidth(completeness)}%"></div></div>
  </div>
</div>

<div style="height:16px"></div>

<div class="grid two">
  <div class="card">
    <div class="card-header">
      <div><h3>Stage Distribution</h3><p>Clinical stage at diagnosis. Stage IV groups IVA–IVC.</p></div>
      <span class="badge blue">${intval(stageTotal)} patients</span>
    </div>
    <div class="card-body donut-wrap">
      ${stageTotal === 0 ? html`
        <div class="empty-state"><strong>No staged patients</strong>Stage data will appear once staging records exist.</div>
      ` : html`
        <div class="donut" style="background: conic-gradient(${raw(donut)})" role="img"
             aria-label="Stage distribution: ${Support.e(Object.entries(stages).map(([k, v]) => `${k}: ${v}`).join(', '))}"></div>
        <div class="legend">
          ${Object.entries(stages).map(([stage, count]) => {
            const pct = Support.percent(count, Math.max(1, stageTotal));
            return html`
            <div class="legend-row">
              <span class="legend-key">
                <span class="swatch ${Support.e(swatchClass[stage])}"></span>
                ${stage === 'Pending' ? 'Pending' : html`Stage ${Support.e(stage)}`}
              </span>
              <strong>${intval(pct)}% <span style="color:var(--muted); font-weight:600">(${intval(count)})</span></strong>
            </div>
          `;
          })}
        </div>
      `}
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Tumour Site Volume</h3><p>Cases by primary oral cavity site.</p></div>
      <span class="badge teal">Top sites</span>
    </div>
    <div class="card-body chart-bars">
      ${siteValues.length === 0 ? html`
        <div class="empty-state"><strong>No lesion sites recorded</strong>Add a diagnostic record to populate this chart.</div>
      ` : html`
        ${Object.entries(sites).slice(0, 7).map(([site, count]) => html`
          <div class="bar-row">
            <span>${Support.e(site)}</span>
            <div class="bar-track">
              <div class="bar-fill" style="width: ${Support.barWidth((count / siteMax) * 100)}%"></div>
            </div>
            <strong>${intval(count)}</strong>
          </div>
        `)}
      `}
    </div>
  </div>
</div>

<div style="height:16px"></div>

<div class="split">
  <div class="card">
    <div class="card-header">
      <div><h3>Active Patient Flow</h3><p>Worklist grouped by the patient's current care status.</p></div>
      <span class="badge purple">Live worklist</span>
    </div>
    <div class="card-body kanban">
      ${Object.entries(lanes).map(([laneName, laneRows]) => html`
        <div class="lane">
          <h4>${Support.e(laneName)} (${laneRows.length})</h4>
          ${laneRows.length === 0 ? html`
            <p style="color:var(--muted); font-size:12px; margin:0">No patients.</p>
          ` : ''}
          ${laneRows.slice(0, 5).map((row) => html`
            <a class="patient-mini" style="display:block; text-decoration:none; color:inherit"
               href="${Support.e(Support.url('summary', { patient_id: row.id }))}">
              <strong>${Support.e(row.mrn)}</strong>
              <span>
                ${Support.show(row.lesion_site, 'Site not recorded')}${!empty(row.clinical_stage) ? html` · Stage ${Support.e(row.clinical_stage)}` : ''}              </span>
            </a>
          `)}
          ${laneRows.length > 5 ? html`
            <p style="color:var(--muted); font-size:12px; margin:0">+${laneRows.length - 5} more</p>
          ` : ''}
        </div>
      `)}
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Priority Alerts</h3><p>Generated from the current data, not hard-coded.</p></div>
    </div>
    <div class="card-body alert-list">
      ${alerts.map((alert) => html`
        <a class="alert" style="text-decoration:none; color:inherit"
           href="${Support.e(Support.url(alert.page))}">
          <div class="alert-icon">${Support.e(alert.icon)}</div>
          <div>
            <h4>${Support.e(alert.title)}</h4>
            <p>${Support.e(alert.detail)}</p>
          </div>
          <span class="${Support.e(alert.badge)}">Review</span>
        </a>
      `)}
    </div>
  </div>
</div>

<div style="height:16px"></div>

<h3 style="margin:0 0 12px; letter-spacing:-0.02em">Action worklists</h3>

<div class="grid two">
  <div class="card">
    <div class="card-header">
      <div><h3>Treatment Planning Due</h3><p>Discussed at MDT, treatment not yet started.</p></div>
      <span class="badge green">Target &lt;${intval(mdtTarget)}d</span>
    </div>
    ${treatmentDue.length === 0 ? html`
      <div class="empty-state">Every patient discussed at MDT has a treatment start recorded.</div>
    ` : html`
      <div class="card-body table-wrap">
        <table style="min-width:0">
          <thead><tr><th>MRN</th><th>MDT date</th><th>Days since MDT</th><th>Status</th></tr></thead>
          <tbody>
            ${treatmentDue.map((row) => {
              const waiting = Support.daysBetween(row.mdt_date, today());
              const [badge, text] =
                waiting === null                ? ['badge', 'Unknown'] :
                waiting > mdtTarget             ? ['badge red', 'Escalate'] :
                empty(row.planned_start_date)   ? ['badge orange', 'Date needed'] :
                                                  ['badge green', 'On track'];
              return html`
              <tr>
                <td><a class="linkish" href="${Support.e(Support.url('summary', { patient_id: row.id }))}">${Support.e(row.mrn)}</a></td>
                <td>${Support.date(row.mdt_date)}</td>
                <td>${waiting === null ? '—' : intval(waiting)}</td>
                <td><span class="${Support.e(badge)}">${Support.e(text)}</span></td>
              </tr>
            `;
            })}
          </tbody>
        </table>
      </div>
    `}
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Surveillance Due</h3><p>Incomplete follow-ups due within 30 days.</p></div>
      <span class="badge blue">${surveillance.length} due</span>
    </div>
    ${surveillance.length === 0 ? html`
      <div class="empty-state">No outstanding follow-up appointments in the next 30 days.</div>
    ` : html`
      <div class="card-body table-wrap">
        <table style="min-width:0">
          <thead><tr><th>MRN</th><th>Timepoint</th><th>Due date</th><th>Status</th></tr></thead>
          <tbody>
            ${surveillance.slice(0, 8).map((row) => html`
              <tr>
                <td><a class="linkish" href="${Support.e(Support.url('survivorship', { patient_id: row.patient_id }))}">${Support.e(row.mrn)}</a></td>
                <td>${Support.e(row.timepoint)}</td>
                <td>${Support.date(row.due_date)}</td>
                <td><span class="badge ${String(row.due_date ?? '') < today() ? 'orange' : 'blue'}">${Support.e(row.status)}</span></td>
              </tr>
            `)}
          </tbody>
        </table>
      </div>
    `}
  </div>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div><h3>Adjuvant Therapy Queue</h3><p>Patients referred for oncology handover.</p></div>
  </div>
  ${adjuvantQ.length === 0 ? html`
    <div class="empty-state">Nothing has been referred for adjuvant therapy yet.</div>
  ` : html`
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>MRN</th><th>Indication</th><th>RT start</th><th>Chemo regimen</th><th>Status</th></tr></thead>
        <tbody>
          ${adjuvantQ.map((row) => {
            const badge = ({
              Completed: 'badge green',
              Ongoing:   'badge blue',
              Delayed:   'badge red',
              Planned:   'badge orange',
            } as Record<string, string>)[row.rt_status as string] ?? 'badge';
            return html`
            <tr>
              <td><a class="linkish" href="${Support.e(Support.url('summary', { patient_id: row.id }))}">${Support.e(row.mrn)}</a></td>
              <td>${Support.show(row.indication)}</td>
              <td>${Support.date(row.rt_start, 'Pending')}</td>
              <td>${Support.show(row.chemo_regimen, 'Not planned')}</td>
              <td><span class="${Support.e(badge)}">${Support.show(row.rt_status, 'Not set')}</span></td>
            </tr>
          `;
          })}
        </tbody>
      </table>
    </div>
  `}
</div>

<div style="height:16px"></div>

<div class="page-title" style="margin-bottom:12px">
  <div><h3 style="margin:0; letter-spacing:-0.02em">Registry outcomes</h3></div>
  <a class="button ghost" href="${Support.e(Support.url('export', f))}">Export Research Dataset (CSV)</a>
</div>

<div class="grid four">
  <div class="metric">
    <div class="metric-label">Disease-free</div>
    <div class="metric-value ${diseaseFree === null ? 'muted' : ''}">${diseaseFree === null ? 'No data' : intval(diseaseFree) + '%'}</div>
    <div class="metric-note">Patients with no recorded recurrence event.</div>
  </div>
  <div class="metric">
    <div class="metric-label">1-year survival</div>
    <div class="metric-value ${survival.percent === null ? 'muted' : ''}">${survival.percent === null ? 'No data' : intval(survival.percent) + '%'}</div>
    <div class="metric-note">${survival.eligible} patient(s) past the milestone.</div>
  </div>
  <div class="metric">
    <div class="metric-label">3-year survival</div>
    <div class="metric-value ${survival3.percent === null ? 'muted' : ''}">${survival3.percent === null ? 'No data' : intval(survival3.percent) + '%'}</div>
    <div class="metric-note">${survival3.eligible} patient(s) past the milestone.</div>
  </div>
  <div class="metric">
    <div class="metric-label">Return to function</div>
    <div class="metric-value ${rtfComposite === null ? 'muted' : ''}">${rtfComposite === null ? 'No data' : intval(rtfComposite) + '%'}</div>
    <div class="metric-note">Composite across employment, nutrition, smoking cessation and reintegration.</div>
  </div>
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header"><div><h3>Return to Normal Function</h3><p>Survivorship goals beyond disease control.</p></div></div>
  <div class="card-body chart-bars">
    ${Object.entries(rtf).map(([domain, percent]) => html`
      <div class="bar-row">
        <span>${Support.e(domain)}</span>
        <div class="bar-track"><div class="bar-fill" style="width: ${Support.barWidth(percent)}%"></div></div>
        <strong>${percent === null ? '—' : intval(percent) + '%'}</strong>
      </div>
    `)}
  </div>
</div>
`;
}
