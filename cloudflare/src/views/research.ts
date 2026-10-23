// Port of views/research.php
import type { ViewData } from '../lib/View';
import { html, raw, type Raw } from '../lib/Html';
import { Metrics, type MetricFilters } from '../lib/Metrics';
import { Support } from '../lib/Support';
import { intval, phpStr, round } from '../lib/Php';

export default async function view(d: ViewData): Promise<Raw> {
  const metricFilters: MetricFilters = d.metricFilters;

  const f = metricFilters;

  const overall    = await Metrics.survivalCurve(f);
  const byStage    = await Metrics.survivalCurvesByStage(f);
  const byStageOut = await Metrics.outcomeByStage(f);
  const riskDist   = await Metrics.riskDistribution(f);
  const riskTotal  = Object.values(riskDist).reduce((a, b) => a + b, 0);

  const stageColours: Record<string, string> = { I: '#16a34a', II: '#2563eb', III: '#f97316', IV: '#dc2626' };

  /**
   * Render a Kaplan–Meier step chart as inline SVG.
   * @param series Array<{label, color, points}>
   */
  const kmChart = (series: Array<{ label: string; color: string; points: Array<[number, number]> }>, maxMonth: number): Raw => {
    const w = 640, h = 300;
    const ml = 46, mr = 16, mt = 14, mb = 34;
    const pw = w - ml - mr;
    const ph = h - mt - mb;
    maxMonth = Math.max(6.0, maxMonth);

    const x = (m: number): number => ml + (m / maxMonth) * pw;
    const y = (s: number): number => mt + (1 - s) * ph;
    const r1 = (v: number): string => phpStr(round(v, 1));

    let svg = '<svg viewBox="0 0 ' + w + ' ' + h + '" class="km-chart" role="img" aria-label="Kaplan-Meier survival curve">';

    // Y gridlines at 0,25,50,75,100%.
    for (const pct of [0, 25, 50, 75, 100]) {
      const yy = y(pct / 100);
      svg += '<line x1="' + ml + '" y1="' + r1(yy) + '" x2="' + (w - mr) + '" y2="' + r1(yy) + '" class="km-grid"/>';
      svg += '<text x="' + (ml - 8) + '" y="' + r1(yy + 4) + '" class="km-axis" text-anchor="end">' + pct + '%</text>';
    }
    // X ticks every ~12 months.
    for (let m = 0; m <= maxMonth; m += 12) {
      const xx = x(m);
      svg += '<line x1="' + r1(xx) + '" y1="' + mt + '" x2="' + r1(xx) + '" y2="' + (mt + ph) + '" class="km-grid"/>';
      svg += '<text x="' + r1(xx) + '" y="' + (h - 12) + '" class="km-axis" text-anchor="middle">' + m + 'm</text>';
    }

    for (const s of series) {
      if (s.points.length === 0) {
        continue;
      }
      // Build a stepped path: hold survival, then drop at each event time.
      let dPath = '';
      let prevY: string | null = null;
      s.points.forEach(([m, surv], i) => {
        const px = r1(x(m));
        const py = r1(y(surv));
        if (i === 0) {
          dPath += `M ${px} ${py}`;
        } else {
          dPath += ` L ${px} ${prevY} L ${px} ${py}`;
        }
        prevY = py;
      });
      // Extend the last step flat to the right edge.
      dPath += ' L ' + r1(x(maxMonth)) + ` ${prevY}`;
      svg += '<path d="' + dPath + '" fill="none" stroke="' + s.color + '" stroke-width="2.5" stroke-linejoin="round"/>';
    }

    return raw(svg + '</svg>');
  };

  const bandColour: Record<string, string> = { Low: 'green', Moderate: 'orange', High: 'red' };

  return html`<div class="page-title">
  <div>
    <h2>Research &amp; Forecasting</h2>
    <p>Descriptive analytics computed from this registry's own follow-up data, for research, teaching and cohort benchmarking.</p>
  </div>
  <a class="button primary" href="${Support.e(Support.url('export', f))}">Export Research Dataset (CSV)</a>
</div>

<div class="flash error" style="margin-bottom:16px; align-items:flex-start">
  <strong style="white-space:nowrap">Not a prediction model.</strong>
  <span style="font-weight:600">
    These figures describe outcomes already observed in the registry. With a small cohort they carry wide uncertainty,
    are not risk-adjusted, and must not be used to predict an individual patient's outcome or to guide clinical
    decisions. A validated predictive model would need a larger dataset, external validation and clinical governance.
  </span>
</div>

<div class="grid two">
  <div class="card">
    <div class="card-header">
      <div><h3>Overall Survival (Kaplan–Meier)</h3><p>From confirmed diagnosis; deaths are events, others censored at last contact.</p></div>
      <span class="badge blue">${intval(overall.n)} patients · ${intval(overall.events)} deaths</span>
    </div>
    <div class="card-body">
      ${overall.n === 0 ? html`
        <div class="empty-state" style="padding-top:0"><strong>No survival data</strong>Diagnosis and follow-up dates are needed.</div>
      ` : html`
        ${kmChart([{ label: 'Overall', color: '#0f766e', points: overall.points }], overall.maxMonth)}
      `}
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Survival by Clinical Stage</h3><p>Stage IV groups IVA–IVC. Small groups move in large steps.</p></div>
    </div>
    <div class="card-body">
      ${Object.keys(byStage).length === 0 ? html`
        <div class="empty-state" style="padding-top:0"><strong>No staged survival data</strong></div>
      ` : (() => {
        let maxM = 6.0;
        const series: Array<{ label: string; color: string; points: Array<[number, number]> }> = [];
        for (const [group, curve] of Object.entries(byStage)) {
          maxM = Math.max(maxM, curve.maxMonth);
          series.push({ label: 'Stage ' + group, color: stageColours[group] ?? '#64748b', points: curve.points });
        }
        return html`
        ${kmChart(series, maxM)}
        <div class="tl-legend" style="border:0; margin-top:8px; padding:0">
          ${Object.entries(byStage).map(([group, curve]) => html`
            <span class="tl-legend-item">
              <span class="tl-swatch" style="background: ${Support.e(stageColours[group] ?? '#64748b')}"></span>
              Stage ${Support.e(group)} (n=${intval(curve.n)})
            </span>
          `)}
        </div>
      `;
      })()}
    </div>
  </div>
</div>

<div style="height:16px"></div>

<div class="grid two">
  <div class="card">
    <div class="card-header"><div><h3>Observed Outcomes by Stage</h3><p>Crude recurrence and survival within the registry.</p></div></div>
    <div class="card-body table-wrap">
      <table>
        <thead><tr><th>Stage</th><th>Patients</th><th>Recurrence</th><th>Deaths</th><th>Alive</th></tr></thead>
        <tbody>
          ${byStageOut.map((r) => html`
            <tr>
              <td><strong>${Support.e(r.group)}</strong></td>
              <td>${intval(r.n)}</td>
              <td>${r.recurrence === null ? '—' : intval(r.recurrence) + '%'}</td>
              <td>${intval(r.deaths)}</td>
              <td>${r.survival === null ? '—' : intval(r.survival) + '%'}</td>
            </tr>
          `)}
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <div><h3>Prognostic Risk Distribution</h3><p>Rule-based stratification from known adverse features.</p></div>
      <span class="badge teal">${intval(riskTotal)} patients</span>
    </div>
    <div class="card-body">
      ${Object.entries(riskDist).map(([band, count]) => {
        const pct = Support.percent(count, Math.max(1, riskTotal));
        return html`
        <div class="bar-row">
          <span><span class="badge ${Support.e(bandColour[band])}">${Support.e(band)}</span></span>
          <div class="bar-track"><div class="bar-fill" style="width: ${Support.barWidth(pct)}%; background: var(--${band === 'High' ? 'danger' : (band === 'Moderate' ? 'accent' : 'success')})"></div></div>
          <strong>${intval(count)}</strong>
        </div>
      `;
      })}
      <p style="color:var(--muted); font-size:12px; line-height:1.5; margin-top:12px">
        Points: stage (0–3), positive/close margin (1–2), extranodal extension (2), perineural invasion (1),
        lymphovascular invasion (1), depth of invasion &gt; 10 mm (1). Low ≤ 2, Moderate 3–4, High ≥ 5.
        Each patient's breakdown appears on their Summary page.
      </p>
    </div>
  </div>
</div>
`;
}
