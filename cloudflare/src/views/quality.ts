// Port of views/quality.php
import type { ViewData } from '../lib/View';
import { html, type Raw } from '../lib/Html';
import { Metrics, type MetricFilters } from '../lib/Metrics';
import { PatientRepository } from '../lib/PatientRepository';
import { Support } from '../lib/Support';
import { empty, intval, round } from '../lib/Php';

export default async function view(d: ViewData): Promise<Raw> {
  const metricFilters: MetricFilters = d.metricFilters;

  const f         = metricFilters;
  const intervals = await Metrics.allIntervals(f);
  const adherence = await Metrics.followupAdherence();
  const margin    = await Metrics.marginPositivity(f);

  // ENE documentation completeness: of patients with a diagnosis, how many have ENE recorded.
  const rows      = await Metrics.rows(f);
  const diagnosed = rows.filter((r) => !empty(r.diagnosis_date));
  const eneDone   = diagnosed.filter((r) => !empty(r.ene));
  const enePct    = Support.percent(eneDone.length, diagnosed.length);

  /** Status badge from a measured value against its target. */
  const statusBadge = (value: number | null, target: number): [string, string] => {
    if (value === null) {
      return ['badge', 'No data'];
    }
    if (value <= target) {
      return ['badge green', 'On target'];
    }
    if (value <= target * 1.2) {
      return ['badge orange', 'Watch'];
    }

    return ['badge red', 'Action'];
  };

  const [marginBadge, marginText] = statusBadge(margin, 10.0);
  const followupsDueCount = (await PatientRepository.followupsDue(0)).length;

  return html`
<div class="page-title">
  <div>
    <h2>MSQH Quality Board</h2>
    <p>Care-pathway indicators with target thresholds, live performance, breach counts and accountable owners.</p>
  </div>
  <a class="button primary" href="${Support.e(Support.url('export', f))}">Export Quality Report (CSV)</a>
</div>

<div class="grid four">
  ${['referral_to_consult', 'consult_to_biopsy', 'biopsy_to_histopath', 'mdt_to_treatment'].map((key) => {
    const interval = intervals[key]!;
    const median   = interval.median;
    const width    = median === null ? 0 : Support.barWidth(100 - ((median / Math.max(1, interval.target)) * 50));
    return html`
    <div class="metric">
      <div class="metric-label">${Support.e(interval.label)}</div>
      <div class="metric-value ${median === null ? 'muted' : ''}">
        ${median === null ? 'No data' : intval(round(median)) + 'd'}
      </div>
      <div class="metric-note">Target: &lt;${intval(interval.target)} days · n = ${intval(interval.n)}</div>
      <div class="progress"><div class="bar" style="width: ${width}%"></div></div>
    </div>
  `;
  })}
</div>

<div style="height:16px"></div>

<div class="card">
  <div class="card-header">
    <div>
      <h3>Quality Indicator Table</h3>
      <p>Targets from the SASMEC oral cancer registry framework, measured against current records.</p>
    </div>
    <span class="badge teal">${rows.length} patients in scope</span>
  </div>
  <div class="card-body table-wrap">
    <table>
      <thead>
        <tr>
          <th>Indicator</th><th>Target</th><th>Current</th><th>Sample</th>
          <th>Breaches</th><th>Owner</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
        ${Object.values(intervals).map((interval) => {
          const [badgeClass, badgeText] = statusBadge(interval.median, interval.target);
          return html`
          <tr>
            <td>${Support.e(interval.label)}</td>
            <td>&lt;${intval(interval.target)} days</td>
            <td>${interval.median === null ? '—' : html`${round(interval.median, 1)} days`}</td>
            <td>${intval(interval.n)}</td>
            <td>${intval(interval.exceptions)}</td>
            <td>${Support.e(interval.owner)}</td>
            <td><span class="${Support.e(badgeClass)}">${Support.e(badgeText)}</span></td>
          </tr>
        `;
        })}

        <tr>
          <td>Margin positivity rate</td>
          <td>Monitor (&lt;10%)</td>
          <td>${margin === null ? '—' : html`${margin}%`}</td>
          <td>${rows.filter((r) => !empty(r.margins) && r.margins !== 'Not reported').length}</td>
          <td>—</td>
          <td>Surgical audit</td>
          <td><span class="${Support.e(marginBadge)}">${Support.e(marginText)}</span></td>
        </tr>

        <tr>
          <td>ENE documentation completeness</td>
          <td>100%</td>
          <td>${enePct === null ? '—' : html`${enePct}%`}</td>
          <td>${diagnosed.length}</td>
          <td>${diagnosed.length - eneDone.length}</td>
          <td>Pathology / Registry</td>
          <td>
            <span class="${enePct !== null && enePct >= 100 ? 'badge green' : 'badge yellow'}">
              ${enePct !== null && enePct >= 100 ? 'Complete' : 'Complete fields'}
            </span>
          </td>
        </tr>

        <tr>
          <td>Survivorship follow-up adherence</td>
          <td>&gt;90%</td>
          <td>${adherence === null ? '—' : html`${adherence}%`}</td>
          <td>All due appointments</td>
          <td>${followupsDueCount}</td>
          <td>Clinic coordinator</td>
          <td>
            <span class="${adherence !== null && adherence >= 90 ? 'badge green' : 'badge red'}">
              ${adherence !== null && adherence >= 90 ? 'On target' : 'Action'}
            </span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</div>
`;
}
