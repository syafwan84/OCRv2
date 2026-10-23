/**
 * Port of src/Metrics.php — every figure on the dashboard is derived here from
 * live rows. Date arithmetic is done in code, as in the PHP original.
 */

import { ctx } from '../context';
import { Database, type Row } from './Database';
import { addDays, addMonths, date, elvis, empty, round, strtotime, time, today } from './Php';
import { PatientRepository, type FullPatient } from './PatientRepository';
import { Support } from './Support';
import { Vocabulary } from './Vocabulary';

export type MetricFilters = { year?: string; site?: string; stage?: string };

export interface Interval {
  median: number | null;
  n: number;
  exceptions: number;
  target: number;
  label: string;
  owner: string;
}

export interface Alert {
  icon: string;
  title: string;
  detail: string;
  badge: string;
  page: string;
}

export interface SurvivalCurve {
  points: Array<[number, number]>;
  n: number;
  events: number;
  maxMonth: number;
}

export interface RiskProfile {
  score: number;
  max: number;
  band: string;
  factors: Array<{ label: string; points: number; present: boolean }>;
  missing: string[];
}

const CORE_FIELDS = [
  'referral_received_date', 'first_appointment_date',
  'biopsy_date', 'histopath_date', 'diagnosis_date', 'lesion_site',
  'clinical_stage', 'ct_category', 'cn_category', 'cm_category',
  'mdt_date', 'margins', 'intent',
];

const placeholders = (n: number) => Array(n).fill('?').join(',');

export const Metrics = {
  /** Join of every patient with the phase rows the metrics need, cached per request. */
  async rows(filters: MetricFilters = {}): Promise<Row[]> {
    const key = 'metrics.rows:' + JSON.stringify([filters.year ?? null, filters.site ?? null, filters.stage ?? null]);
    const cache = ctx().cache;
    if (cache.has(key)) {
      return cache.get(key) as Row[];
    }

    const where: string[] = [];
    const params: Record<string, unknown> = {};

    if (!empty(filters.year)) {
      where.push('dg.diagnosis_date LIKE :year');
      params.year = filters.year + '-%';
    }
    if (!empty(filters.site)) {
      where.push('dg.lesion_site = :site');
      params.site = filters.site;
    }
    if (!empty(filters.stage)) {
      where.push('st.clinical_stage = :stage');
      params.stage = filters.stage;
    }

    const whereSql = where.length ? 'WHERE ' + where.join(' AND ') : '';

    const rows = await Database.all(
      `SELECT
          p.id, p.mrn, p.name, p.care_status, p.vital_status,
          dt.referral_received_date, dt.first_appointment_date,
          dg.biopsy_date, dg.histopath_date, dg.diagnosis_date,
          dg.lesion_site, dg.margins, dg.doi_mm, dg.pni, dg.lvi, dg.ene, dg.grade,
          st.clinical_stage, st.mdt_date, st.ct_category, st.cn_category, st.cm_category,
          tp.planned_start_date, tp.actual_start_date, tp.intent,
          sg.surgery_date,
          oc.date_of_death, oc.last_followup_date,
          oc.employment_status, oc.smoking_cessation,
          oc.nutritional_recovery, oc.social_reintegration
       FROM patients p
       LEFT JOIN detection      dt ON dt.patient_id = p.id
       LEFT JOIN diagnosis      dg ON dg.patient_id = p.id
       LEFT JOIN staging        st ON st.patient_id = p.id
       LEFT JOIN treatment_plan tp ON tp.patient_id = p.id
       LEFT JOIN surgery        sg ON sg.patient_id = p.id
       LEFT JOIN outcomes       oc ON oc.patient_id = p.id
       ${whereSql}`,
      params
    );

    cache.set(key, rows);
    return rows;
  },

  /**
   * The treatment start actually used for the MDT→treatment interval:
   * the recorded start, else the surgery date.
   */
  treatmentStart(row: Row): string | null {
    return elvis(row.actual_start_date, elvis(row.surgery_date, null));
  },

  /** All measured values (in days) for one named care-pathway interval. */
  async intervalValues(key: string, filters: MetricFilters = {}): Promise<number[]> {
    const values: number[] = [];

    for (const row of await Metrics.rows(filters)) {
      let days: number | null;
      switch (key) {
        case 'referral_to_consult': days = Support.daysBetween(row.referral_received_date, row.first_appointment_date); break;
        case 'consult_to_biopsy':   days = Support.daysBetween(row.first_appointment_date, row.biopsy_date); break;
        case 'biopsy_to_histopath': days = Support.daysBetween(row.biopsy_date, row.histopath_date); break;
        case 'diagnosis_to_mdt':    days = Support.daysBetween(row.diagnosis_date, row.mdt_date); break;
        case 'mdt_to_treatment':    days = Support.daysBetween(row.mdt_date, Metrics.treatmentStart(row)); break;
        default:                    days = null;
      }

      // Negative intervals mean the dates were entered out of order; exclude
      // them from the medians rather than let them drag the KPI down.
      if (days !== null && days >= 0) {
        values.push(days);
      }
    }

    return values;
  },

  /** Median, sample size and the count breaching target for one interval. */
  async interval(key: string, filters: MetricFilters = {}): Promise<Interval> {
    const [label, target, owner] = Vocabulary.QUALITY_TARGETS[key]!;

    const values = await Metrics.intervalValues(key, filters);
    const exceptions = values.filter((d) => d > target).length;

    return {
      median: Support.median(values),
      n: values.length,
      exceptions,
      target,
      label,
      owner,
    };
  },

  async allIntervals(filters: MetricFilters = {}): Promise<Record<string, Interval>> {
    const out: Record<string, Interval> = {};
    for (const key of Object.keys(Vocabulary.QUALITY_TARGETS)) {
      out[key] = await Metrics.interval(key, filters);
    }
    return out;
  },

  async totalPatients(filters: MetricFilters = {}): Promise<number> {
    return (await Metrics.rows(filters)).length;
  },

  /** New cases in the given year (by confirmed diagnosis date). */
  async newCases(filters: MetricFilters = {}): Promise<number> {
    return (await Metrics.rows(filters)).filter((r) => !empty(r.diagnosis_date)).length;
  },

  /** Percentage of resected patients with a positive margin. */
  async marginPositivity(filters: MetricFilters = {}): Promise<number | null> {
    const resected = (await Metrics.rows(filters)).filter((r) => !empty(r.margins) && r.margins !== 'Not reported');
    const positive = resected.filter((r) => r.margins === 'Positive');
    return Support.percent(positive.length, resected.length);
  },

  /** Percentage of patients with at least one recorded recurrence. */
  async recurrenceRate(filters: MetricFilters = {}): Promise<number | null> {
    const rows = await Metrics.rows(filters);
    if (rows.length === 0) {
      return null;
    }

    const withRecurrence = await Metrics.patientsWithRecurrence(rows.map((r) => r.id));
    return Support.percent(withRecurrence.length, rows.length);
  },

  /** Recurrence type => distinct patient count. */
  async recurrenceBreakdown(filters: MetricFilters = {}): Promise<Record<string, number>> {
    const ids = (await Metrics.rows(filters)).map((r) => r.id);
    const out: Record<string, number> = Object.fromEntries(Vocabulary.RECURRENCE_TYPES.map((t) => [t, 0]));

    if (ids.length === 0) {
      return out;
    }

    const rows = await Database.all(
      `SELECT DISTINCT patient_id, recurrence_type FROM recurrences WHERE patient_id IN (${placeholders(ids.length)})`,
      ids
    );

    for (const row of rows) {
      if (Object.hasOwn(out, row.recurrence_type)) {
        out[row.recurrence_type]!++;
      }
    }

    return out;
  },

  async patientsWithRecurrence(patientIds: number[]): Promise<number[]> {
    if (patientIds.length === 0) {
      return [];
    }

    return (await Database.all(
      `SELECT DISTINCT patient_id FROM recurrences WHERE patient_id IN (${placeholders(patientIds.length)})`,
      patientIds
    )).map((r) => r.patient_id);
  },

  /**
   * Overall survival at `months`, over patients whose diagnosis is old enough
   * to have reached that milestone. Patients lost to follow-up are censored out.
   */
  async survival(months: number, filters: MetricFilters = {}): Promise<{ percent: number | null; eligible: number; alive: number }> {
    let eligible = 0;
    let alive = 0;
    const cutoff = addMonths(time(), -months);

    for (const row of await Metrics.rows(filters)) {
      if (empty(row.diagnosis_date)) {
        continue;
      }
      const dx = strtotime(row.diagnosis_date);
      if (dx === null || dx > cutoff) {
        continue; // not yet reached the milestone
      }

      const died = !empty(row.date_of_death);
      if (!died && row.vital_status === 'Lost to follow-up') {
        continue; // censored
      }

      eligible++;

      if (!died) {
        alive++;
        continue;
      }

      // Died — but did they survive past the milestone?
      const milestone = addMonths(dx, months);
      if ((strtotime(row.date_of_death) ?? 0) >= milestone) {
        alive++;
      }
    }

    return {
      percent: Support.percent(alive, eligible),
      eligible,
      alive,
    };
  },

  /**
   * Share of core registry fields that are populated. This is the data-quality
   * KPI: it tells the coordinator how much of the record is actually usable.
   */
  async completeness(filters: MetricFilters = {}): Promise<number | null> {
    const rows = await Metrics.rows(filters);
    if (rows.length === 0) {
      return null;
    }

    let filled = 0;
    const total = rows.length * CORE_FIELDS.length;

    for (const row of rows) {
      for (const field of CORE_FIELDS) {
        if (!empty(row[field])) {
          filled++;
        }
      }
    }

    return Support.percent(filled, total);
  },

  /** Per-patient completeness, for the data-quality drill-down. */
  completenessFor(row: Row): number {
    const filled = CORE_FIELDS.filter((field) => !empty(row[field])).length;
    return Support.percent(filled, CORE_FIELDS.length) ?? 0;
  },

  /** Stage => count, including a 'Pending' bucket. */
  async stageDistribution(filters: MetricFilters = {}): Promise<Record<string, number>> {
    const out: Record<string, number> = { I: 0, II: 0, III: 0, IV: 0, Pending: 0 };

    for (const row of await Metrics.rows(filters)) {
      const stage: string = row.clinical_stage ?? '';
      if (stage === '') {
        out.Pending!++;
      } else if (stage.startsWith('IV')) {
        out.IV!++; // IVA/IVB/IVC roll up for the headline chart
      } else if (Object.hasOwn(out, stage)) {
        out[stage]!++;
      } else {
        out.Pending!++;
      }
    }

    return out;
  },

  /** Tumour site => count, descending. */
  async siteDistribution(filters: MetricFilters = {}): Promise<Record<string, number>> {
    const counts = new Map<string, number>();
    for (const row of await Metrics.rows(filters)) {
      const site: string = elvis(row.lesion_site, 'Not recorded');
      counts.set(site, (counts.get(site) ?? 0) + 1);
    }
    // arsort(): stable, descending by count. Site names are never integer-like,
    // so the object keeps this order.
    return Object.fromEntries([...counts.entries()].sort((a, b) => b[1] - a[1]));
  },

  /** Care status => count. */
  async careStatusCounts(filters: MetricFilters = {}): Promise<Record<string, number>> {
    const out: Record<string, number> = {};
    for (const row of await Metrics.rows(filters)) {
      const status: string = elvis(row.care_status, 'Registered');
      out[status] = (out[status] ?? 0) + 1;
    }
    return out;
  },

  /** Patients grouped into the four worklist lanes on the overview board. */
  async worklist(filters: MetricFilters = {}): Promise<Record<string, Row[]>> {
    const lanes: Record<string, Row[]> = {
      'Awaiting biopsy': [],
      'MDT pending': [],
      'Treatment due': [],
      'Follow-up due': [],
    };

    for (const row of await Metrics.rows(filters)) {
      const status = row.care_status;
      if (status === 'Awaiting biopsy') {
        lanes['Awaiting biopsy']!.push(row);
      } else if (status === 'MDT pending') {
        lanes['MDT pending']!.push(row);
      } else if (status === 'Treatment due' || status === 'Surgery planned') {
        lanes['Treatment due']!.push(row);
      } else if (status === 'Surveillance') {
        lanes['Follow-up due']!.push(row);
      }
    }

    return lanes;
  },

  /** Percentage of due follow-up appointments that were actually completed. */
  async followupAdherence(): Promise<number | null> {
    const todayStr = today();
    const due = Number(await Database.value('SELECT COUNT(*) FROM followups WHERE due_date IS NOT NULL AND due_date <= ?', [todayStr]));
    const done = Number(await Database.value('SELECT COUNT(*) FROM followups WHERE completed_date IS NOT NULL AND due_date <= ?', [todayStr]));
    return Support.percent(done, due);
  },

  /** Return-to-function domain => percent achieved. */
  async returnToFunction(filters: MetricFilters = {}): Promise<Record<string, number | null>> {
    const domains: Record<string, string> = {
      'Employment':           'employment_status',
      'Smoking cessation':    'smoking_cessation',
      'Nutritional recovery': 'nutritional_recovery',
      'Social reintegration': 'social_reintegration',
    };

    const rows = await Metrics.rows(filters);
    const out: Record<string, number | null> = {};

    for (const [label, column] of Object.entries(domains)) {
      const assessed = rows.filter((r) => !empty(r[column]) && r[column] !== 'Not assessed');
      const achieved = assessed.filter((r) => r[column] === 'Achieved');
      out[label] = Support.percent(achieved.length, assessed.length);
    }

    return out;
  },

  /** Composite return-to-function score across the four domains. */
  async returnToFunctionComposite(filters: MetricFilters = {}): Promise<number | null> {
    const values = Object.values(await Metrics.returnToFunction(filters)).filter((v): v is number => v !== null);
    return values.length === 0 ? null : round(values.reduce((a, b) => a + b, 0) / values.length);
  },

  /** Auto-generated safety and quality reminders for the overview page. */
  async alerts(): Promise<Alert[]> {
    const alerts: Alert[] = [];
    const todayStr = today();
    const rows = await Metrics.rows();

    // Patients past the consult→biopsy target with no biopsy recorded.
    let overdueBiopsy = 0;
    for (const row of rows) {
      if (empty(row.first_appointment_date) || !empty(row.biopsy_date)) {
        continue;
      }
      const waiting = Support.daysBetween(row.first_appointment_date, todayStr);
      if (waiting !== null && waiting > Vocabulary.QUALITY_TARGETS.consult_to_biopsy![1]) {
        overdueBiopsy++;
      }
    }
    if (overdueBiopsy > 0) {
      alerts.push({
        icon: '!',
        title: 'Biopsy interval exceeded',
        detail: `${overdueBiopsy} patient(s) beyond the first consult to biopsy target.`,
        badge: 'badge red',
        page: 'diagnosis',
      });
    }

    // Confirmed diagnoses with no MDT date.
    let mdtPending = 0;
    for (const row of rows) {
      if (!empty(row.diagnosis_date) && empty(row.mdt_date)) {
        mdtPending++;
      }
    }
    if (mdtPending > 0) {
      alerts.push({
        icon: 'M',
        title: 'MDT discussion pending',
        detail: `${mdtPending} confirmed malignancy(ies) need an MDT slot.`,
        badge: 'badge orange',
        page: 'staging',
      });
    }

    const due = (await PatientRepository.followupsDue(30)).length;
    if (due > 0) {
      alerts.push({
        icon: 'F',
        title: 'Follow-up due',
        detail: `${due} surveillance appointment(s) due within 30 days.`,
        badge: 'badge blue',
        page: 'survivorship',
      });
    }

    // Patients six months past surgery with no rehab outcome recorded.
    const rehabGap = Number(await Database.value(
      `SELECT COUNT(*) FROM patients p
       JOIN surgery s ON s.patient_id = p.id
       LEFT JOIN rehab_assessments r ON r.patient_id = p.id
       WHERE s.surgery_date IS NOT NULL AND s.surgery_date <= ? AND r.id IS NULL`,
      [date('Y-m-d', addMonths(time(), -6))]
    ));
    if (rehabGap > 0) {
      alerts.push({
        icon: 'R',
        title: 'Rehabilitation review gap',
        detail: `${rehabGap} patient(s) past 6 months post-surgery with no rehab outcome recorded.`,
        badge: 'badge yellow',
        page: 'rehab',
      });
    }

    if (alerts.length === 0) {
      alerts.push({
        icon: '✓',
        title: 'No outstanding alerts',
        detail: 'Every tracked interval and follow-up is within target.',
        badge: 'badge green',
        page: 'overview',
      });
    }

    return alerts;
  },

  /** Distinct diagnosis years present in the data, newest first. */
  async availableYears(): Promise<string[]> {
    const rows = await Database.all('SELECT DISTINCT diagnosis_date FROM diagnosis WHERE diagnosis_date IS NOT NULL');
    const years = new Set(rows.map((r) => String(r.diagnosis_date).slice(0, 4)));
    return [...years].sort().reverse();
  },

  // ====================================================================
  //  Descriptive research analytics — survival, risk, factor breakdowns.
  //  These summarise the registry's OWN observed data. They are not a
  //  validated prediction model and must not drive clinical decisions.
  // ====================================================================

  /** Roll a clinical stage string up to its headline group, or null. */
  stageGroup(stage: string | null | undefined): string | null {
    if (stage === null || stage === undefined || stage === '') {
      return null;
    }
    if (stage.startsWith('IV')) {
      return 'IV';
    }
    return ['I', 'II', 'III'].includes(stage) ? stage : null;
  },

  /**
   * Kaplan–Meier overall-survival estimate from the registry's own follow-up.
   * Time is measured from confirmed diagnosis; death is the event, everyone
   * else is censored at their last known contact.
   */
  async survivalCurve(filters: MetricFilters = {}, stageGroup: string | null = null): Promise<SurvivalCurve> {
    const nowTs = time();
    const data: Array<{ t: number; event: number }> = [];

    for (const row of await Metrics.rows(filters)) {
      if (empty(row.diagnosis_date)) {
        continue;
      }
      if (stageGroup !== null && Metrics.stageGroup(row.clinical_stage) !== stageGroup) {
        continue;
      }

      const start = strtotime(row.diagnosis_date);
      if (start === null) {
        continue;
      }

      const died = !empty(row.date_of_death) || row.vital_status === 'Deceased';
      const endStr: string = died
        ? elvis(row.date_of_death, elvis(row.last_followup_date, today()))
        : elvis(row.last_followup_date, today());
      let end = elvis(strtotime(endStr), nowTs) as number;
      end = Math.max(end, start);
      const months = (end - start) / (86400 * 30.44);

      data.push({ t: months, event: died ? 1 : 0 });
    }

    if (data.length === 0) {
      return { points: [], n: 0, events: 0, maxMonth: 0 };
    }

    data.sort((a, b) => a.t - b.t);

    const n = data.length;
    let survival = 1.0;
    const points: Array<[number, number]> = [[0, 1]];
    let events = 0;
    const maxMonth = data[data.length - 1]!.t;

    // Distinct event times; at each, drop S by the hazard d/atRisk.
    const eventTimes = new Map<string, number>();
    for (const d of data) {
      if (d.event === 1) {
        eventTimes.set(String(round(d.t, 4)), d.t);
      }
    }
    const times = [...eventTimes.entries()].sort((a, b) => Number(a[0]) - Number(b[0])).map(([, t]) => t);

    for (const t of times) {
      const atRisk = data.filter((d) => d.t >= t - 1e-9).length;
      const deaths = data.filter((d) => d.event === 1 && Math.abs(d.t - t) < 1e-9).length;
      if (atRisk > 0) {
        survival *= (1 - deaths / atRisk);
        events += deaths;
        points.push([round(t, 2), round(survival, 4)]);
      }
    }

    return { points, n, events, maxMonth: round(maxMonth, 1) };
  },

  /** KM curve per stage group that has patients. */
  async survivalCurvesByStage(filters: MetricFilters = {}): Promise<Record<string, SurvivalCurve>> {
    const out: Record<string, SurvivalCurve> = {};
    for (const group of ['I', 'II', 'III', 'IV']) {
      const curve = await Metrics.survivalCurve(filters, group);
      if (curve.n > 0) {
        out[group] = curve;
      }
    }
    return out;
  },

  /**
   * Transparent, rule-based prognostic risk profile for one patient, built
   * only from established adverse pathological features. This is descriptive
   * risk stratification, NOT an individualised outcome prediction.
   */
  riskProfile(patient: FullPatient | Row): RiskProfile {
    const dg: Row = patient.diagnosis ?? {};
    const st: Row = patient.staging ?? {};

    const factors: RiskProfile['factors'] = [];
    const missing: string[] = [];

    // Stage (0–3).
    const group = Metrics.stageGroup(st.clinical_stage ?? null);
    if (group === null) {
      missing.push('Clinical stage');
    } else {
      const pts = ({ I: 0, II: 1, III: 2, IV: 3 } as Record<string, number>)[group]!;
      factors.push({ label: `Stage ${group}`, points: pts, present: pts > 0 });
    }

    // Binary adverse features: [present, points, unknown].
    const binary: Array<[string, boolean, number, boolean]> = [
      ['Positive/close margin', ['Positive', 'Close'].includes(dg.margins ?? ''), (dg.margins ?? '') === 'Positive' ? 2 : 1, empty(dg.margins) || dg.margins === 'Not reported'],
      ['Extranodal extension', (dg.ene ?? '') === 'Present', 2, ['', 'Not reported'].includes(dg.ene ?? '')],
      ['Perineural invasion', (dg.pni ?? '') === 'Present', 1, ['', 'Not reported'].includes(dg.pni ?? '')],
      ['Lymphovascular invasion', (dg.lvi ?? '') === 'Present', 1, ['', 'Not reported'].includes(dg.lvi ?? '')],
    ];
    for (const [label, present, pts, unknown] of binary) {
      if (unknown) {
        missing.push(label);
        continue;
      }
      factors.push({ label, points: present ? pts : 0, present });
    }

    // Depth of invasion > 10 mm (0–1).
    const doi = dg.doi_mm ?? null;
    if (doi === null || doi === '') {
      missing.push('Depth of invasion');
    } else {
      factors.push({ label: 'Depth of invasion > 10 mm', points: Number(doi) > 10 ? 1 : 0, present: Number(doi) > 10 });
    }

    const score = factors.reduce((sum, f) => sum + f.points, 0);
    const band = score <= 2 ? 'Low' : (score <= 4 ? 'Moderate' : 'High');

    return { score, max: 10, band, factors, missing };
  },

  /** Cohort count per risk band. */
  async riskDistribution(filters: MetricFilters = {}): Promise<Record<string, number>> {
    const out: Record<string, number> = { Low: 0, Moderate: 0, High: 0 };
    const rows = await Metrics.rows(filters);
    if (rows.length === 0) {
      return out;
    }

    // riskProfile() only reads diagnosis and staging, so load just those two
    // tables in bulk instead of one findFull() per patient (D1 round trips).
    const ids = rows.map((r) => r.id);
    const byId = async (table: string) => new Map(
      (await Database.all(`SELECT * FROM ${table} WHERE patient_id IN (${placeholders(ids.length)})`, ids))
        .map((r) => [r.patient_id, r])
    );
    const diagnosis = await byId('diagnosis');
    const staging = await byId('staging');

    for (const row of rows) {
      const profile = Metrics.riskProfile({ diagnosis: diagnosis.get(row.id) ?? {}, staging: staging.get(row.id) ?? {} });
      out[profile.band]!++;
    }

    return out;
  },

  /** Observed outcomes grouped by a prognostic factor, for the breakdown table. */
  async outcomeByStage(filters: MetricFilters = {}): Promise<Array<{ group: string; n: number; recurrence: number | null; deaths: number; survival: number | null }>> {
    const groups = new Map<string, { group: string; n: number; rec: number; deaths: number }>();
    const rows = await Metrics.rows(filters);
    const ids = rows.map((r) => r.id);

    // Which patients have a recurrence, in one query.
    const recurred = new Set<number>();
    if (ids.length > 0) {
      for (const r of await Database.all(`SELECT DISTINCT patient_id FROM recurrences WHERE patient_id IN (${placeholders(ids.length)})`, ids)) {
        recurred.add(Number(r.patient_id));
      }
    }

    for (const row of rows) {
      const g = Metrics.stageGroup(row.clinical_stage) ?? 'Unstaged';
      if (!groups.has(g)) {
        groups.set(g, { group: g, n: 0, rec: 0, deaths: 0 });
      }
      const entry = groups.get(g)!;
      entry.n++;
      if (recurred.has(Number(row.id))) {
        entry.rec++;
      }
      if (!empty(row.date_of_death) || row.vital_status === 'Deceased') {
        entry.deaths++;
      }
    }

    const order: Record<string, number> = { I: 1, II: 2, III: 3, IV: 4, Unstaged: 5 };
    const sorted = [...groups.values()].sort((a, b) => (order[a.group] ?? 9) - (order[b.group] ?? 9));

    return sorted.map((g) => ({
      group: g.group,
      n: g.n,
      recurrence: Support.percent(g.rec, g.n),
      deaths: g.deaths,
      survival: Support.percent(g.n - g.deaths, g.n),
    }));
  },
};
