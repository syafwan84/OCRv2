/**
 * Port of src/Actions.php — POST handlers. Each one validates, writes, flashes
 * a message and redirects, so a refresh never resubmits the form.
 */

import { $_GET, $_POST, type PhpArray, type PhpValue } from '../context';
import { redirect, send } from '../http';
import { Audit } from './Audit';
import { Auth } from './Auth';
import { Database, type Row } from './Database';
import { Flash } from './Flash';
import { Metrics, type MetricFilters } from './Metrics';
import { passwordHash } from './Password';
import { date, now } from './Php';
import { PatientRepository } from './PatientRepository';
import { Support } from './Support';
import { Vocabulary } from './Vocabulary';

/** Redirect and stop. */
function back(page: string, params: Record<string, unknown> = {}): never {
  redirect(Support.url(page, params));
}

/** (array) $value — a PHP array as a list of its values. */
function list(value: PhpValue | undefined): string[] {
  if (value === undefined) return [];
  if (typeof value === 'string') return [value];
  return Object.values(value).map((v) => (typeof v === 'string' ? v : ''));
}

/** (array) $value — a PHP array as key => sub-array. */
function map(value: PhpValue | undefined): Record<string, PhpArray> {
  if (value === undefined || typeof value === 'string') return {};
  const out: Record<string, PhpArray> = {};
  for (const [k, v] of Object.entries(value)) {
    out[k] = typeof v === 'string' ? {} : v;
  }
  return out;
}

const str = (value: PhpValue | undefined): string => (typeof value === 'string' ? value : '');

async function patientId(): Promise<number> {
  const id = Support.intOrNull($_POST().patient_id ?? $_GET().patient_id ?? null);

  if (id === null || (await PatientRepository.find(id)) === null) {
    Flash.error('That patient record could not be found.');
    back('patients');
  }

  return id;
}

/** Map a phase table back to the page that edits it. */
const PHASE_PAGES: Record<string, string> = {
  detection:      'detection',
  diagnosis:      'diagnosis',
  staging:        'staging',
  treatment_plan: 'treatment',
  surgery:        'surgery',
  adjuvant:       'adjuvant',
  outcomes:       'outcomes',
};

/**
 * Sanitisers for each one-to-one phase table. Anything not listed here is
 * never written, so a crafted POST cannot reach unexpected columns.
 */
function phaseData(table: string): Row {
  const p = $_POST();

  switch (table) {
    case 'detection': return {
      date_detected:          Support.dateOrNull(p.date_detected),
      detected_by:            Support.nullIfBlank(p.detected_by),
      referral_source:        Support.nullIfBlank(p.referral_source),
      referral_date:          Support.dateOrNull(p.referral_date),
      referral_received_date: Support.dateOrNull(p.referral_received_date),
      first_appointment_date: Support.dateOrNull(p.first_appointment_date),
      notes:                  Support.nullIfBlank(p.notes),
    };
    case 'diagnosis': return {
      lesion_site:      Support.nullIfBlank(p.lesion_site),
      lesion_size_cm:   Support.floatOrNull(p.lesion_size_cm),
      appearance:       Support.nullIfBlank(p.appearance),
      pain:             Support.nullIfBlank(p.pain),
      node_involvement: Support.nullIfBlank(p.node_involvement),
      biopsy_date:      Support.dateOrNull(p.biopsy_date),
      histopath_date:   Support.dateOrNull(p.histopath_date),
      diagnosis_date:   Support.dateOrNull(p.diagnosis_date),
      histology_type:   Support.nullIfBlank(p.histology_type),
      grade:            Support.nullIfBlank(p.grade),
      doi_mm:           Support.floatOrNull(p.doi_mm),
      pni:              Support.nullIfBlank(p.pni),
      lvi:              Support.nullIfBlank(p.lvi),
      margins:          Support.nullIfBlank(p.margins),
      margin_mm:        Support.floatOrNull(p.margin_mm),
      ene:              Support.nullIfBlank(p.ene),
      report_reference: Support.nullIfBlank(p.report_reference),
      notes:            Support.nullIfBlank(p.notes),
    };
    case 'staging': return {
      ct_category:        Support.nullIfBlank(p.ct_category),
      cn_category:        Support.nullIfBlank(p.cn_category),
      cm_category:        Support.nullIfBlank(p.cm_category),
      clinical_stage:     Support.nullIfBlank(p.clinical_stage),
      imaging:            Support.toCsv(list(p.imaging)),
      mdt_date:           Support.dateOrNull(p.mdt_date),
      mdt_recommendation: Support.nullIfBlank(p.mdt_recommendation),
      intent:             Support.nullIfBlank(p.intent),
      coordinator:        Support.nullIfBlank(p.coordinator),
    };
    case 'treatment_plan': return {
      intent:             Support.nullIfBlank(p.intent),
      modalities:         Support.toCsv(list(p.modalities)),
      planned_start_date: Support.dateOrNull(p.planned_start_date),
      actual_start_date:  Support.dateOrNull(p.actual_start_date),
      notes:              Support.nullIfBlank(p.notes),
    };
    case 'surgery': return {
      surgery_date:     Support.dateOrNull(p.surgery_date),
      procedure_name:   Support.nullIfBlank(p.procedure_name),
      surgeon:          Support.nullIfBlank(p.surgeon),
      reconstruction:   Support.nullIfBlank(p.reconstruction),
      icu_days:         Support.intOrNull(p.icu_days),
      hospital_days:    Support.intOrNull(p.hospital_days),
      complications:    Support.nullIfBlank(p.complications),
      discharge_status: Support.nullIfBlank(p.discharge_status),
    };
    case 'adjuvant': return {
      indication:       Support.nullIfBlank(p.indication),
      rt_start:         Support.dateOrNull(p.rt_start),
      rt_end:           Support.dateOrNull(p.rt_end),
      rt_dose:          Support.nullIfBlank(p.rt_dose),
      rt_status:        Support.nullIfBlank(p.rt_status),
      chemo_regimen:    Support.nullIfBlank(p.chemo_regimen),
      cycles_planned:   Support.intOrNull(p.cycles_planned),
      cycles_completed: Support.intOrNull(p.cycles_completed),
      toxicity_notes:   Support.nullIfBlank(p.toxicity_notes),
    };
    case 'outcomes': return {
      last_followup_date:   Support.dateOrNull(p.last_followup_date),
      date_of_death:        Support.dateOrNull(p.date_of_death),
      cause_of_death:       Support.nullIfBlank(p.cause_of_death),
      employment_status:    Support.nullIfBlank(p.employment_status),
      smoking_cessation:    Support.nullIfBlank(p.smoking_cessation),
      nutritional_recovery: Support.nullIfBlank(p.nutritional_recovery),
      social_reintegration: Support.nullIfBlank(p.social_reintegration),
      qlq_c30_score:        Support.floatOrNull(p.qlq_c30_score),
      hn35_score:           Support.floatOrNull(p.hn35_score),
      uwqol_score:          Support.floatOrNull(p.uwqol_score),
      ohip14_score:         Support.floatOrNull(p.ohip14_score),
    };
    default:
      throw new Error(`Unknown phase: ${table}`);
  }
}

function validateChronology(table: string, data: Row): string[] {
  const sequences: Record<string, Array<[string, string, string]>> = {
    detection: [
      ['date_detected', 'referral_date', 'Referral date cannot precede the date the lesion was detected.'],
      ['referral_date', 'referral_received_date', 'Referral received date cannot precede the referral date.'],
      ['referral_received_date', 'first_appointment_date', 'First appointment cannot precede the referral received date.'],
    ],
    diagnosis: [
      ['biopsy_date', 'histopath_date', 'Histopathology date cannot precede the biopsy date.'],
      ['histopath_date', 'diagnosis_date', 'Diagnosis date cannot precede the histopathology date.'],
    ],
    adjuvant: [
      ['rt_start', 'rt_end', 'Radiotherapy completion cannot precede its start date.'],
    ],
  };

  const errors: string[] = [];
  for (const [earlier, later, message] of sequences[table] ?? []) {
    if (data[earlier] && data[later] && data[later] < data[earlier]) {
      errors.push(message);
    }
  }

  if (table === 'adjuvant'
    && data.cycles_planned !== null
    && data.cycles_completed !== null
    && data.cycles_completed > data.cycles_planned) {
    errors.push('Completed chemotherapy cycles cannot exceed the planned cycles.');
  }

  return errors;
}

async function isLastAdmin(userId: number): Promise<boolean> {
  const user = await Database.one('SELECT role FROM users WHERE id = ?', [userId]);
  if (!user || user.role !== 'admin') {
    return false;
  }
  return Number(await Database.value("SELECT COUNT(*) FROM users WHERE role = 'admin'")) <= 1;
}

/** RFC 4180 field, matching fputcsv($out, $fields, ',', '"', ''). */
function csvField(value: unknown): string {
  const s = value === null || value === undefined ? '' : String(value);
  return /[",\n\r\t ]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
}

export const Actions = {
  // ---------------------------------------------------------------- patients

  async savePatient(): Promise<never> {
    const p = $_POST();
    const id = Support.intOrNull(p.id);

    const mrn = str(p.mrn).trim();
    const name = str(p.name).trim();

    const errors: string[] = [];
    if (mrn === '') {
      errors.push('MRN is required.');
    }
    if (name === '') {
      errors.push('Patient name is required.');
    }

    // MRN must stay unique; the DB enforces it too, but a clean message is better.
    const clash = await PatientRepository.findByMrn(mrn);
    if (clash && Number(clash.id) !== id) {
      errors.push(`MRN ${mrn} is already used by another patient.`);
    }

    const age = Support.intOrNull(p.age);
    if (age !== null && (age < 0 || age > 120)) {
      errors.push('Age must be between 0 and 120.');
    }

    if (errors.length > 0) {
      Flash.error(errors.join(' '));
      back('patients', id ? { action: 'edit', id } : { action: 'new' });
    }

    const data: Row = {
      mrn,
      name,
      ic_passport:  Support.nullIfBlank(p.ic_passport),
      age,
      sex:          Support.nullIfBlank(p.sex),
      ethnicity:    Support.nullIfBlank(p.ethnicity),
      occupation:   Support.nullIfBlank(p.occupation),
      phone:        Support.nullIfBlank(p.phone),
      address:      Support.nullIfBlank(p.address),
      care_status:  Support.nullIfBlank(p.care_status) ?? 'Registered',
      vital_status: Support.nullIfBlank(p.vital_status) ?? 'Alive',
    };

    const riskFactors = list(p.risk_factors);

    let savedId: number;
    if (id === null) {
      savedId = await PatientRepository.create(data, riskFactors);
      Flash.success(`Patient ${mrn} created.`);
    } else {
      await PatientRepository.updatePatient(id, data, riskFactors);
      savedId = id;
      Flash.success(`Patient ${mrn} updated.`);
    }

    back('summary', { patient_id: savedId });
  },

  async deletePatient(): Promise<never> {
    Auth.requireAdmin();

    const id = await patientId();
    const patient = await PatientRepository.find(id);

    await PatientRepository.delete(id);
    Flash.success(`Patient ${patient!.mrn} and all linked records were deleted.`);

    back('patients');
  },

  // ------------------------------------------------------------ phase tables

  async savePhase(table: string): Promise<never> {
    const id = await patientId();
    const page = PHASE_PAGES[table] ?? 'overview';

    const data = phaseData(table);

    // Chronology check: dates in a care pathway must move forward.
    const errors = validateChronology(table, data);
    if (errors.length > 0) {
      Flash.error(errors.join(' '));
      back(page, { patient_id: id });
    }

    await PatientRepository.savePhase(table, id, data);
    Flash.success('Record saved.');

    back(page, { patient_id: id });
  },

  // ------------------------------------------------------------- rehab

  async saveRehab(): Promise<never> {
    const id = await patientId();
    const rows = map($_POST().rehab);

    await Database.transaction(async () => {
      for (const [parameter, values] of Object.entries(rows)) {
        if (!Vocabulary.REHAB_PARAMETERS.includes(parameter)) {
          continue;
        }

        const data: Row = {
          baseline:  Support.nullIfBlank(values.baseline),
          months_6:  Support.nullIfBlank(values.months_6),
          months_12: Support.nullIfBlank(values.months_12),
          service:   Support.nullIfBlank(values.service),
          status:    Support.nullIfBlank(values.status),
        };

        // Skip parameters left entirely blank rather than storing empty rows.
        if (Object.values(data).every((v) => v === null)) {
          await Database.run(
            'DELETE FROM rehab_assessments WHERE patient_id = ? AND parameter = ?',
            [id, parameter]
          );
          continue;
        }

        const existing = await Database.value(
          'SELECT id FROM rehab_assessments WHERE patient_id = ? AND parameter = ?',
          [id, parameter]
        );

        if (existing === null) {
          await Database.insert('rehab_assessments', { ...data, patient_id: id, parameter });
        } else {
          await Database.update('rehab_assessments', data, 'id', existing);
        }
      }

      await Audit.record('update', 'rehab_assessments', id);
    });

    Flash.success('Rehabilitation assessments saved.');
    back('rehab', { patient_id: id });
  },

  // ------------------------------------------------------- anthropometry

  async saveAnthropometry(): Promise<never> {
    const id = await patientId();
    const rows = map($_POST().anthro);

    await Database.transaction(async () => {
      for (const [timepoint, values] of Object.entries(rows)) {
        if (!Vocabulary.ANTHRO_TIMEPOINTS.includes(timepoint)) {
          continue;
        }

        const data: Row = { measured_date: Support.dateOrNull(values.measured_date) };
        for (const field of Object.keys(Vocabulary.ANTHRO_FIELDS)) {
          data[field] = Support.floatOrNull(values[field]);
        }

        // A row with no date and no measurement is removed rather than stored empty.
        if (Object.values(data).every((v) => v === null)) {
          await Database.run('DELETE FROM anthropometry WHERE patient_id = ? AND timepoint = ?', [id, timepoint]);
          continue;
        }

        const existing = await Database.value('SELECT id FROM anthropometry WHERE patient_id = ? AND timepoint = ?', [id, timepoint]);
        if (existing === null) {
          await Database.insert('anthropometry', { ...data, patient_id: id, timepoint });
        } else {
          await Database.update('anthropometry', data, 'id', existing);
        }
      }

      await Audit.record('update', 'anthropometry', id);
    });

    Flash.success('Anthropometric measurements saved.');
    back('rehab', { patient_id: id });
  },

  // ------------------------------------------------------- survivorship

  async generateFollowups(): Promise<never> {
    const id = await patientId();
    const anchor = Support.dateOrNull($_POST().anchor_date);

    if (anchor === null) {
      Flash.error('Provide a valid anchor date (usually the treatment start or surgery date).');
      back('survivorship', { patient_id: id });
    }

    const created = await PatientRepository.generateFollowupSchedule(id, anchor);

    if (created === 0) {
      Flash.error('Every follow-up timepoint already exists for this patient.');
    } else {
      Flash.success(`${created} follow-up timepoint(s) scheduled from ${Support.date(anchor)}.`);
    }

    back('survivorship', { patient_id: id });
  },

  async saveFollowup(): Promise<never> {
    const p = $_POST();
    const id = await patientId();
    const followupId = Support.intOrNull(p.followup_id);

    const owner = await Database.value('SELECT patient_id FROM followups WHERE id = ?', [followupId]);
    if (owner === null || Number(owner) !== id) {
      Flash.error('That follow-up does not belong to this patient.');
      back('survivorship', { patient_id: id });
    }

    await Database.update('followups', {
      due_date:           Support.dateOrNull(p.due_date),
      completed_date:     Support.dateOrNull(p.completed_date),
      clinical_exam:      Support.nullIfBlank(p.clinical_exam),
      imaging:            Support.nullIfBlank(p.imaging),
      recurrence_concern: Support.nullIfBlank(p.recurrence_concern),
      status:             Support.nullIfBlank(p.status) ?? 'Scheduled',
    }, 'id', followupId);

    await Audit.record('update', 'followups', followupId);
    Flash.success('Follow-up updated.');

    back('survivorship', { patient_id: id });
  },

  // --------------------------------------------------------- recurrence

  async addRecurrence(): Promise<never> {
    const p = $_POST();
    const id = await patientId();
    const type = str(p.recurrence_type);

    if (!Vocabulary.RECURRENCE_TYPES.includes(type)) {
      Flash.error('Select a valid recurrence type.');
      back('recurrence', { patient_id: id });
    }

    const newId = await Database.insert('recurrences', {
      patient_id:        id,
      recurrence_type:   type,
      date_diagnosed:    Support.dateOrNull(p.date_diagnosed),
      site:              Support.nullIfBlank(p.site),
      diagnostic_method: Support.nullIfBlank(p.diagnostic_method),
      treatment:         Support.nullIfBlank(p.treatment),
      status:            Support.nullIfBlank(p.status),
    });

    await Audit.record('create', 'recurrences', newId, `patient ${id}`);
    Flash.success('Recurrence recorded.');

    back('recurrence', { patient_id: id });
  },

  async deleteRecurrence(): Promise<never> {
    const id = await patientId();
    const recurrenceId = Support.intOrNull($_POST().recurrence_id);

    const owner = await Database.value('SELECT patient_id FROM recurrences WHERE id = ?', [recurrenceId]);
    if (owner === null || Number(owner) !== id) {
      Flash.error('That recurrence does not belong to this patient.');
      back('recurrence', { patient_id: id });
    }

    await Database.run('DELETE FROM recurrences WHERE id = ?', [recurrenceId]);
    await Audit.record('delete', 'recurrences', recurrenceId, `patient ${id}`);
    Flash.success('Recurrence removed.');

    back('recurrence', { patient_id: id });
  },

  // -------------------------------------------------------------- users

  async saveUser(): Promise<never> {
    Auth.requireAdmin();

    const p = $_POST();
    const id = Support.intOrNull(p.id);
    const username = str(p.username).trim();
    const fullName = str(p.full_name).trim();
    const role = typeof p.role === 'string' ? p.role : 'viewer';
    const password = str(p.password);

    const errors: string[] = [];
    if (!/^[A-Za-z0-9._-]{3,64}$/.test(username)) {
      errors.push('Username must be 3–64 characters (letters, digits, dot, underscore, hyphen).');
    }
    if (fullName === '') {
      errors.push('Full name is required.');
    }
    if (!Auth.ROLES.includes(role)) {
      errors.push('Select a valid role.');
    }
    // strlen() counts bytes, not characters.
    const bytes = new TextEncoder().encode(password).length;
    if (id === null && bytes < 8) {
      errors.push('Password must be at least 8 characters.');
    }
    if (id !== null && password !== '' && bytes < 8) {
      errors.push('New password must be at least 8 characters.');
    }

    const clash = await Database.one('SELECT id FROM users WHERE username = ?', [username]);
    if (clash && Number(clash.id) !== id) {
      errors.push('That username is already taken.');
    }

    if (errors.length > 0) {
      Flash.error(errors.join(' '));
      back('users');
    }

    if (id === null) {
      const newId = await Database.insert('users', {
        username,
        password_hash: await passwordHash(password),
        full_name: fullName,
        role,
        created_at: now(),
      });
      await Audit.record('create', 'user', newId, username);
      Flash.success(`User ${username} created.`);
      back('users');
    }

    // Never let an admin strip the last admin role or lock themselves out.
    if (role !== 'admin' && (await isLastAdmin(id))) {
      Flash.error('This is the only administrator account — its role cannot be changed.');
      back('users');
    }

    const data: Row = { username, full_name: fullName, role };
    if (password !== '') {
      data.password_hash = await passwordHash(password);
      // A password change clears any active lockout.
      data.failed_logins = 0;
      data.locked_until = null;
    }

    await Database.update('users', data, 'id', id);
    await Audit.record('update', 'user', id, username);
    Flash.success(`User ${username} updated.`);

    back('users');
  },

  async deleteUser(): Promise<never> {
    Auth.requireAdmin();

    const id = Support.intOrNull($_POST().id);
    if (id === null) {
      back('users');
    }

    if (id === (Auth.user()?.id ?? null)) {
      Flash.error('You cannot delete the account you are signed in with.');
      back('users');
    }

    if (await isLastAdmin(id)) {
      Flash.error('The only administrator account cannot be deleted.');
      back('users');
    }

    const user = await Database.one('SELECT username FROM users WHERE id = ?', [id]);
    await Database.run('DELETE FROM users WHERE id = ?', [id]);
    await Audit.record('delete', 'user', id, user?.username ?? '');
    Flash.success('User deleted.');

    back('users');
  },

  // ------------------------------------------------------------- export

  /** Send the research dataset as CSV. */
  async exportCsv(filters: MetricFilters): Promise<never> {
    const rows = await Metrics.rows(filters);

    const columns = [
      'mrn', 'care_status', 'vital_status',
      'referral_received_date', 'first_appointment_date',
      'biopsy_date', 'histopath_date', 'diagnosis_date',
      'lesion_site', 'grade', 'doi_mm', 'pni', 'lvi', 'margins', 'ene',
      'ct_category', 'cn_category', 'cm_category', 'clinical_stage',
      'mdt_date', 'intent', 'planned_start_date', 'actual_start_date',
      'surgery_date', 'date_of_death', 'last_followup_date',
      'employment_status', 'smoking_cessation',
      'nutritional_recovery', 'social_reintegration',
    ];

    // Derived interval columns make the export usable for modelling directly.
    const derived = ['days_referral_to_consult', 'days_consult_to_biopsy', 'days_biopsy_to_histopath', 'days_diagnosis_to_mdt', 'completeness_percent'];

    const lines: string[] = [[...columns, ...derived].map(csvField).join(',')];

    for (const row of rows) {
      const line: unknown[] = columns.map((c) => row[c] ?? '');
      line.push(Support.daysBetween(row.referral_received_date, row.first_appointment_date) ?? '');
      line.push(Support.daysBetween(row.first_appointment_date, row.biopsy_date) ?? '');
      line.push(Support.daysBetween(row.biopsy_date, row.histopath_date) ?? '');
      line.push(Support.daysBetween(row.diagnosis_date, row.mdt_date) ?? '');
      line.push(Metrics.completenessFor(row));
      lines.push(line.map(csvField).join(','));
    }

    await Audit.record('export', 'registry', null, `${rows.length} rows`);

    send(new Response(lines.join('\n') + '\n', {
      headers: {
        'Content-Type': 'text/csv; charset=utf-8',
        'Content-Disposition': `attachment; filename="oral-cancer-registry-${date('Ymd')}.csv"`,
      },
    }));
  },
};
