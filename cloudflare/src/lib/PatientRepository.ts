/**
 * Port of src/PatientRepository.php — all reads and writes against the patient
 * record and its phase tables.
 */

import { Audit } from './Audit';
import { Database, type Row } from './Database';
import { addDays, date, empty, now, round, strtotime, time, today } from './Php';
import { Support } from './Support';
import { Vocabulary } from './Vocabulary';

/** A patient row plus everything findFull() attaches to it. */
export type FullPatient = Row & {
  detection: Row;
  diagnosis: Row;
  staging: Row;
  treatment_plan: Row;
  surgery: Row;
  adjuvant: Row;
  outcomes: Row;
  risk_factors: string[];
  rehab: Row[];
  anthropometry: Row[];
  followups: Row[];
  recurrences: Row[];
};

export interface TimelineEvent {
  date: string;
  label: string;
  detail: string;
  icon: string;
  phase: string;
  day: number | null;
  gap: number | null;
  future: boolean;
  target: { days: number; limit: number; met: boolean } | null;
  relative: string;
}

export const PatientRepository = {
  /** Phase tables that hold exactly one row per patient. */
  PHASE_TABLES: ['detection', 'diagnosis', 'staging', 'treatment_plan', 'surgery', 'adjuvant', 'outcomes'],

  /**
   * Registry list sort options. The key is the ?sort= value; the value is a
   * label and a whitelisted ORDER BY clause (never built from user input).
   * "last_seen" is the alias computed in search().
   */
  SORTS: {
    mrn:       ['MRN (newest first)', 'p.mrn DESC'],
    last_seen: ['Last seen (recent first)', 'last_seen DESC, p.mrn DESC'],
    status:    ['Care status (A–Z)', 'p.care_status ASC, p.mrn DESC'],
  } as Record<string, [string, string]>,

  DEFAULT_SORT: 'mrn',

  async find(id: number): Promise<Row | null> {
    return Database.one('SELECT * FROM patients WHERE id = ?', [id]);
  },

  async findByMrn(mrn: string): Promise<Row | null> {
    return Database.one('SELECT * FROM patients WHERE mrn = ?', [mrn]);
  },

  /** Patient plus every phase record, risk factors, follow-ups and recurrences. */
  async findFull(id: number): Promise<FullPatient | null> {
    const patient = await PatientRepository.find(id);
    if (!patient) {
      return null;
    }

    for (const table of PatientRepository.PHASE_TABLES) {
      patient[table] = (await Database.one(`SELECT * FROM ${table} WHERE patient_id = ?`, [id])) ?? {};
    }

    patient.risk_factors = (await Database.all('SELECT factor FROM patient_risk_factors WHERE patient_id = ?', [id]))
      .map((r) => r.factor);
    patient.rehab = await Database.all('SELECT * FROM rehab_assessments WHERE patient_id = ? ORDER BY id', [id]);
    patient.anthropometry = await Database.all('SELECT * FROM anthropometry WHERE patient_id = ? ORDER BY measured_date, id', [id]);
    patient.followups = await Database.all('SELECT * FROM followups WHERE patient_id = ? ORDER BY due_date, id', [id]);
    patient.recurrences = await Database.all('SELECT * FROM recurrences WHERE patient_id = ? ORDER BY date_diagnosed DESC, id DESC', [id]);

    return patient as FullPatient;
  },

  /** Registry list with search and filters. Returns [rows, totalCount]. */
  async search(filters: Record<string, string>, page = 1, perPage = 25): Promise<[Row[], number]> {
    const where: string[] = [];
    const params: Record<string, unknown> = {};

    const q = (filters.q ?? '').trim();
    if (q !== '') {
      where.push('(p.mrn LIKE :q OR p.name LIKE :q OR p.ic_passport LIKE :q OR d.lesion_site LIKE :q OR s.clinical_stage LIKE :q OR sg.procedure_name LIKE :q)');
      params.q = '%' + q + '%';
    }

    if (!empty(filters.year)) {
      // Portable year match: diagnosis_date is stored as YYYY-MM-DD.
      where.push('d.diagnosis_date LIKE :year');
      params.year = filters.year + '-%';
    }

    if (!empty(filters.site)) {
      where.push('d.lesion_site = :site');
      params.site = filters.site;
    }

    if (!empty(filters.stage)) {
      where.push('s.clinical_stage = :stage');
      params.stage = filters.stage;
    }

    if (!empty(filters.status)) {
      where.push('p.care_status = :status');
      params.status = filters.status;
    }

    // "Last seen" is the most recent point of clinical contact: the latest
    // completed follow-up, else the recorded outcomes follow-up date, else the
    // surgery, first specialist appointment or diagnosis date. It deliberately
    // avoids updated_at, which reflects data entry rather than a real encounter.
    // Every added join is at most one row per patient, so COUNT stays correct.
    const from = `FROM patients p
                 LEFT JOIN detection dt ON dt.patient_id = p.id
                 LEFT JOIN diagnosis d ON d.patient_id = p.id
                 LEFT JOIN staging   s ON s.patient_id = p.id
                 LEFT JOIN surgery  sg ON sg.patient_id = p.id
                 LEFT JOIN outcomes  o ON o.patient_id = p.id
                 LEFT JOIN (
                     SELECT patient_id, MAX(completed_date) AS last_completed
                     FROM followups
                     WHERE completed_date IS NOT NULL
                     GROUP BY patient_id
                 ) fu ON fu.patient_id = p.id`;

    const lastSeenExpr = 'COALESCE(fu.last_completed, o.last_followup_date, '
                       + 'sg.surgery_date, dt.first_appointment_date, d.diagnosis_date)';

    const whereSql = where.length ? 'WHERE ' + where.join(' AND ') : '';

    const total = Number(await Database.value(`SELECT COUNT(*) ${from} ${whereSql}`, params));

    const sortKey = filters.sort && PatientRepository.SORTS[filters.sort] ? filters.sort : PatientRepository.DEFAULT_SORT;
    const orderBy = PatientRepository.SORTS[sortKey]![1];

    perPage = Math.max(1, Math.min(200, perPage));
    page = Math.max(1, page);
    const offset = (page - 1) * perPage;

    const rows = await Database.all(
      `SELECT p.*, d.lesion_site, d.diagnosis_date, s.clinical_stage,
              s.ct_category, s.cn_category, s.cm_category,
              ${lastSeenExpr} AS last_seen
       ${from} ${whereSql}
       ORDER BY ${orderBy}
       LIMIT ${perPage} OFFSET ${offset}`,
      params
    );

    for (const row of rows) {
      row.risk_factors = (await Database.all('SELECT factor FROM patient_risk_factors WHERE patient_id = ?', [row.id]))
        .map((r) => r.factor);
    }

    return [rows, total];
  },

  async create(data: Row, riskFactors: string[]): Promise<number> {
    return Database.transaction(async () => {
      const ts = now();
      const id = await Database.insert('patients', { ...data, created_at: ts, updated_at: ts });
      await PatientRepository.syncRiskFactors(id, riskFactors);
      await Audit.record('create', 'patient', id, 'MRN ' + data.mrn);
      return id;
    });
  },

  async updatePatient(id: number, data: Row, riskFactors: string[]): Promise<void> {
    await Database.transaction(async () => {
      await Database.update('patients', { ...data, updated_at: now() }, 'id', id);
      await PatientRepository.syncRiskFactors(id, riskFactors);
      await Audit.record('update', 'patient', id, 'MRN ' + (data.mrn ?? ''));
    });
  },

  async delete(id: number): Promise<void> {
    const patient = await PatientRepository.find(id);
    if (!patient) {
      return;
    }

    await Database.transaction(async () => {
      // D1 enforces foreign keys, so ON DELETE CASCADE removes the child rows.
      await Database.run('DELETE FROM patients WHERE id = ?', [id]);
      await Audit.record('delete', 'patient', id, 'MRN ' + patient.mrn);
    });
  },

  async syncRiskFactors(patientId: number, factors: string[]): Promise<void> {
    await Database.run('DELETE FROM patient_risk_factors WHERE patient_id = ?', [patientId]);

    for (const factor of [...new Set(factors)]) {
      if (Vocabulary.RISK_FACTORS.includes(factor)) {
        await Database.insert('patient_risk_factors', { patient_id: patientId, factor });
      }
    }
  },

  /** Write one of the one-to-one phase tables. */
  async savePhase(table: string, patientId: number, data: Row): Promise<void> {
    if (!PatientRepository.PHASE_TABLES.includes(table)) {
      throw new Error(`Unknown phase table: ${table}`);
    }

    await Database.upsertPhase(table, patientId, data);
    await Audit.record('update', table, patientId);
  },

  /**
   * Create the standard follow-up schedule from an anchor date (usually the
   * treatment start or surgery date). Existing timepoints are left untouched.
   */
  async generateFollowupSchedule(patientId: number, anchorDate: string): Promise<number> {
    let created = 0;

    for (const [label, months] of Object.entries(Vocabulary.FOLLOWUP_TIMEPOINTS)) {
      const exists = await Database.value(
        'SELECT id FROM followups WHERE patient_id = ? AND timepoint = ?',
        [patientId, label]
      );
      if (exists !== null) {
        continue;
      }

      const days = round(months * 30.44);
      const due = date('Y-m-d', addDays(strtotime(anchorDate)!, days));

      await Database.insert('followups', {
        patient_id: patientId,
        timepoint: label,
        due_date: due,
        status: 'Scheduled',
      });
      created++;
    }

    if (created > 0) {
      await Audit.record('generate', 'followups', patientId, `${created} timepoints from ${anchorDate}`);
    }

    return created;
  },

  /** Patients with a follow-up due or overdue. */
  async followupsDue(withinDays = 30): Promise<Row[]> {
    const cutoff = date('Y-m-d', addDays(time(), withinDays));

    return Database.all(
      `SELECT f.*, p.mrn, p.name
       FROM followups f
       JOIN patients p ON p.id = f.patient_id
       WHERE f.completed_date IS NULL
         AND f.due_date IS NOT NULL
         AND f.due_date <= ?
       ORDER BY f.due_date`,
      [cutoff]
    );
  },

  /** Minimal id/mrn/name list for the patient pickers on each phase page. */
  async pickerList(): Promise<Row[]> {
    return Database.all('SELECT id, mrn, name FROM patients ORDER BY mrn DESC');
  },

  /**
   * Every dated event for one patient, assembled from all phase records into a
   * single chronological list. Each event carries its date plus the intervals
   * that make the timeline readable: days since the first event, days since the
   * previous event, and how it relates to today.
   *
   * Expects the object returned by findFull(). Synchronous: no queries.
   */
  timeline(p: FullPatient): TimelineEvent[] {
    const todayStr = today();
    const events: TimelineEvent[] = [];

    const add = (dateValue: unknown, label: string, detail: unknown, icon: string, phase: string) => {
      const d = Support.dateOrNull(dateValue);
      if (d !== null) {
        events.push({
          date: d, label, detail: String(detail ?? '').trim(), icon, phase,
          day: null, gap: null, future: false, target: null, relative: '',
        });
      }
    };

    const d   = p.detection ?? {};
    const dg  = p.diagnosis ?? {};
    const s   = p.staging ?? {};
    const tp  = p.treatment_plan ?? {};
    const sg  = p.surgery ?? {};
    const adj = p.adjuvant ?? {};
    const o   = p.outcomes ?? {};

    add(d.date_detected, 'Lesion first detected', d.detected_by ?? '', 'L', 'detection');
    add(d.referral_date, 'Referral generated', d.referral_source ?? '', 'R', 'detection');
    add(d.referral_received_date, 'Referral received', 'Diagnostic pathway opened', 'R', 'detection');
    add(d.first_appointment_date, 'First specialist consultation', '', 'C', 'detection');

    add(dg.biopsy_date, 'Biopsy performed', '', 'B', 'diagnosis');
    add(dg.histopath_date, 'Histopathology result', dg.histology_type ?? '', 'H', 'diagnosis');
    add(dg.diagnosis_date, 'Diagnosis confirmed', dg.grade ?? '', 'D', 'diagnosis');

    add(s.mdt_date, 'MDT discussion', !empty(s.clinical_stage) ? 'Stage ' + s.clinical_stage : '', 'M', 'staging');

    // Treatment: the recorded actual start, or the planned start if it has not happened yet.
    if (!empty(tp.actual_start_date)) {
      add(tp.actual_start_date, 'Treatment started', tp.modalities ?? '', 'T', 'treatment');
    } else if (!empty(tp.planned_start_date)) {
      add(tp.planned_start_date, 'Treatment planned', tp.modalities ?? '', 'T', 'treatment');
    }

    add(sg.surgery_date, 'Surgery', sg.procedure_name ?? '', 'S', 'surgery');

    add(adj.rt_start, 'Radiotherapy started', adj.rt_dose ?? '', 'A', 'adjuvant');
    add(adj.rt_end, 'Radiotherapy completed', '', 'A', 'adjuvant');

    for (const f of p.followups ?? []) {
      if (!empty(f.completed_date)) {
        add(f.completed_date, 'Follow-up completed', f.timepoint ?? '', 'F', 'survivorship');
      } else if (!empty(f.due_date)) {
        add(f.due_date, 'Follow-up due', f.timepoint ?? '', 'F', 'survivorship');
      }
    }

    for (const a of p.anthropometry ?? []) {
      add(a.measured_date, 'Anthropometry recorded', a.timepoint ?? '', 'N', 'anthropometry');
    }

    for (const r of p.recurrences ?? []) {
      add(r.date_diagnosed, (r.recurrence_type ?? '') + ' recurrence detected', r.site ?? '', '!', 'recurrence');
    }

    add(o.date_of_death, 'Deceased', o.cause_of_death ?? '', '×', 'death');

    if (events.length === 0) {
      return [];
    }

    // Attach quality-target evaluation to the events that close a tracked
    // care-pathway interval, so the timeline shows on-target / breached gaps.
    const treatStart = tp.actual_start_date ?? sg.surgery_date ?? null;
    const targets: Record<string, [number | null, string]> = {
      'First specialist consultation': [Support.daysBetween(d.referral_received_date, d.first_appointment_date), 'referral_to_consult'],
      'Biopsy performed':              [Support.daysBetween(d.first_appointment_date, dg.biopsy_date), 'consult_to_biopsy'],
      'Histopathology result':         [Support.daysBetween(dg.biopsy_date, dg.histopath_date), 'biopsy_to_histopath'],
      'MDT discussion':                [Support.daysBetween(dg.diagnosis_date, s.mdt_date), 'diagnosis_to_mdt'],
      'Treatment started':             [Support.daysBetween(s.mdt_date, treatStart), 'mdt_to_treatment'],
    };

    // Sort ascending by date; equal dates keep pathway order via a stable sort.
    events.sort((a, b) => (a.date < b.date ? -1 : a.date > b.date ? 1 : 0));

    const first = events[0]!.date;
    let prev: string | null = null;

    for (const e of events) {
      e.day = Support.daysBetween(first, e.date);
      e.gap = prev === null ? null : Support.daysBetween(prev, e.date);
      e.future = e.date > todayStr;
      e.target = null;

      const t = targets[e.label];
      if (t && t[0] !== null) {
        const [days, key] = t;
        const limit = Vocabulary.QUALITY_TARGETS[key]![1];
        e.target = { days, limit, met: days <= limit };
      }

      if (e.date === todayStr) {
        e.relative = 'Today';
      } else if (e.date < todayStr) {
        const ago = Support.daysBetween(e.date, todayStr) ?? 0;
        e.relative = ago + ' day' + (ago === 1 ? '' : 's') + ' ago';
      } else {
        const ahead = Support.daysBetween(todayStr, e.date) ?? 0;
        e.relative = 'in ' + ahead + ' day' + (ahead === 1 ? '' : 's');
      }

      prev = e.date;
    }

    return events;
  },

  /**
   * Headline metrics derived from a patient's timeline, for the summary strip:
   * total pathway span, time since diagnosis, referral-to-treatment interval
   * and follow-up completion.
   */
  timelineSummary(p: FullPatient, timeline: TimelineEvent[]): Array<{ label: string; value: string; note: string }> {
    const todayStr = today();
    const past = timeline.filter((e) => !e.future);

    const out: Array<{ label: string; value: string; note: string }> = [];

    // Total pathway span: first recorded event to the last past event (or today).
    if (past.length > 0) {
      const span = Support.daysBetween(past[0]!.date, past[past.length - 1]!.date) ?? 0;
      out.push({
        label: 'Pathway span',
        value: span >= 60 ? round(span / 30.44, 1) + ' mo' : span + ' d',
        note: 'First event to most recent.',
      });
    }

    // Time since diagnosis.
    const dxDate = p.diagnosis?.diagnosis_date ?? null;
    if (dxDate) {
      const since = Support.daysBetween(dxDate, todayStr) ?? 0;
      out.push({
        label: 'Since diagnosis',
        value: since >= 60 ? round(since / 30.44, 1) + ' mo' : Math.max(0, since) + ' d',
        note: 'From confirmed diagnosis to today.',
      });
    }

    // Referral received to treatment start — the whole front-end pathway.
    const treatStart = p.treatment_plan?.actual_start_date ?? p.surgery?.surgery_date ?? null;
    const r2t = Support.daysBetween(p.detection?.referral_received_date ?? null, treatStart);
    if (r2t !== null) {
      out.push({
        label: 'Referral → treatment',
        value: r2t + ' d',
        note: 'Whole diagnostic-to-treatment interval.',
      });
    }

    // Follow-up completion.
    const followups = p.followups ?? [];
    if (followups.length > 0) {
      const done = followups.filter((f) => !empty(f.completed_date)).length;
      out.push({
        label: 'Follow-ups done',
        value: done + ' / ' + followups.length,
        note: 'Completed surveillance visits.',
      });
    }

    return out;
  },

  /**
   * Patients discussed at MDT whose treatment has not yet started — the
   * treatment-planning worklist shown on the Overview Dashboard.
   */
  async treatmentWorklist(limit = 20): Promise<Row[]> {
    limit = Math.max(1, Math.min(100, limit));

    return Database.all(
      `SELECT p.id, p.mrn, dg.diagnosis_date, st.mdt_date, st.mdt_recommendation,
              tp.planned_start_date
       FROM patients p
       JOIN staging st ON st.patient_id = p.id
       LEFT JOIN diagnosis dg ON dg.patient_id = p.id
       LEFT JOIN treatment_plan tp ON tp.patient_id = p.id
       LEFT JOIN surgery sg ON sg.patient_id = p.id
       WHERE st.mdt_date IS NOT NULL
         AND tp.actual_start_date IS NULL
         AND sg.surgery_date IS NULL
       ORDER BY st.mdt_date
       LIMIT ${limit}`
    );
  },

  /**
   * Patients referred for adjuvant therapy — the oncology handover queue shown
   * on the Overview Dashboard.
   */
  async adjuvantQueue(limit = 20): Promise<Row[]> {
    limit = Math.max(1, Math.min(100, limit));

    return Database.all(
      `SELECT p.id, p.mrn, a.indication, a.rt_start, a.rt_status, a.chemo_regimen
       FROM adjuvant a JOIN patients p ON p.id = a.patient_id
       ORDER BY CASE WHEN a.rt_start IS NULL THEN 0 ELSE 1 END, a.rt_start DESC
       LIMIT ${limit}`
    );
  },
};
