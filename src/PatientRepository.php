<?php

namespace Registry;

/**
 * All reads and writes against the patient record and its phase tables.
 */
final class PatientRepository
{
    /** Phase tables that hold exactly one row per patient. */
    public const PHASE_TABLES = [
        'detection',
        'diagnosis',
        'staging',
        'treatment_plan',
        'surgery',
        'adjuvant',
        'outcomes',
    ];

    /**
     * Registry list sort options. The key is the ?sort= value; the value is a
     * label and a whitelisted ORDER BY clause (never built from user input).
     * "last_seen" is the alias computed in search().
     */
    public const SORTS = [
        'mrn'       => ['MRN (newest first)', 'p.mrn DESC'],
        'last_seen' => ['Last seen (recent first)', 'last_seen DESC, p.mrn DESC'],
        'status'    => ['Care status (A–Z)', 'p.care_status ASC, p.mrn DESC'],
    ];

    public const DEFAULT_SORT = 'mrn';

    /** An active (not deleted) patient. */
    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM patients WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    /** Any patient with this MRN, including deleted ones (MRNs stay unique). */
    public static function findByMrn(string $mrn): ?array
    {
        return Database::one('SELECT * FROM patients WHERE mrn = ?', [$mrn]);
    }

    /**
     * Patient plus every phase record, risk factors, follow-ups and recurrences.
     */
    public static function findFull(int $id): ?array
    {
        $patient = self::find($id);
        if (!$patient) {
            return null;
        }

        foreach (self::PHASE_TABLES as $table) {
            $patient[$table] = Database::one("SELECT * FROM {$table} WHERE patient_id = ?", [$id]) ?? [];
        }

        $patient['risk_factors'] = array_column(
            Database::all('SELECT factor FROM patient_risk_factors WHERE patient_id = ?', [$id]),
            'factor'
        );
        $patient['rehab']       = Database::all('SELECT * FROM rehab_assessments WHERE patient_id = ? ORDER BY id', [$id]);
        $patient['anthropometry'] = Database::all('SELECT * FROM anthropometry WHERE patient_id = ? ORDER BY measured_date, id', [$id]);
        $patient['followups']   = Database::all('SELECT * FROM followups WHERE patient_id = ? ORDER BY due_date, id', [$id]);
        $patient['recurrences'] = Database::all('SELECT * FROM recurrences WHERE patient_id = ? AND deleted_at IS NULL ORDER BY date_diagnosed DESC, id DESC', [$id]);

        return $patient;
    }

    /**
     * Registry list with search and filters. Returns [rows, totalCount].
     *
     * @param array{q?: string, year?: string, site?: string, stage?: string, status?: string} $filters
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    public static function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $where  = ['p.deleted_at IS NULL'];
        $params = [];

        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $where[] = '(p.mrn LIKE :q OR p.name LIKE :q OR p.ic_passport LIKE :q OR d.lesion_site LIKE :q OR s.clinical_stage LIKE :q OR sg.procedure_name LIKE :q)';
            $params['q'] = '%' . $q . '%';
        }

        if (!empty($filters['year'])) {
            // Portable year match: diagnosis_date is stored as YYYY-MM-DD in both drivers.
            $where[] = 'd.diagnosis_date LIKE :year';
            $params['year'] = $filters['year'] . '-%';
        }

        if (!empty($filters['site'])) {
            $where[] = 'd.lesion_site = :site';
            $params['site'] = $filters['site'];
        }

        if (!empty($filters['stage'])) {
            if ($filters['stage'] === 'IV') {
                // The dashboards roll IVA–IVC up into "IV"; let that filter match them all.
                $where[] = 's.clinical_stage LIKE :stage';
                $params['stage'] = 'IV%';
            } else {
                $where[] = 's.clinical_stage = :stage';
                $params['stage'] = $filters['stage'];
            }
        }

        if (!empty($filters['status'])) {
            $where[] = 'p.care_status = :status';
            $params['status'] = $filters['status'];
        }

        // "Last seen" is the most recent point of clinical contact: the latest
        // completed follow-up, else the recorded outcomes follow-up date, else the
        // surgery, first specialist appointment or diagnosis date. It deliberately
        // avoids updated_at, which reflects data entry rather than a real encounter.
        // Every added join is at most one row per patient, so COUNT stays correct.
        $from = 'FROM patients p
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
                 ) fu ON fu.patient_id = p.id';

        $lastSeenExpr = 'COALESCE(fu.last_completed, o.last_followup_date, '
                      . 'sg.surgery_date, dt.first_appointment_date, d.diagnosis_date)';

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $total = (int) Database::value("SELECT COUNT(*) {$from} {$whereSql}", $params);

        $sortKey  = isset(self::SORTS[$filters['sort'] ?? '']) ? $filters['sort'] : self::DEFAULT_SORT;
        $orderBy  = self::SORTS[$sortKey][1];

        $perPage = max(1, min(200, $perPage));
        $page    = max(1, $page);
        $offset  = ($page - 1) * $perPage;

        $rows = Database::all(
            "SELECT p.*, d.lesion_site, d.diagnosis_date, s.clinical_stage,
                    s.ct_category, s.cn_category, s.cm_category,
                    {$lastSeenExpr} AS last_seen
             {$from} {$whereSql}
             ORDER BY {$orderBy}
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );

        foreach ($rows as &$row) {
            $row['risk_factors'] = array_column(
                Database::all('SELECT factor FROM patient_risk_factors WHERE patient_id = ?', [$row['id']]),
                'factor'
            );
        }

        return [$rows, $total];
    }

    public static function create(array $data, array $riskFactors): int
    {
        return Database::transaction(static function () use ($data, $riskFactors): int {
            $now = date('Y-m-d H:i:s');
            $id  = Database::insert('patients', $data + ['created_at' => $now, 'updated_at' => $now]);
            self::syncRiskFactors($id, $riskFactors);

            History::recordCreated('patient', $id, 'Patient created');
            Audit::record('create', 'patient', $id, 'MRN ' . $data['mrn'], History::diff(null, History::snapshot('patient', $id)));

            return $id;
        });
    }

    public static function updatePatient(int $id, array $data, array $riskFactors): void
    {
        History::track('patient', $id, static function () use ($id, $data, $riskFactors): void {
            Database::update('patients', $data + ['updated_at' => date('Y-m-d H:i:s')], 'id', $id);
            self::syncRiskFactors($id, $riskFactors);
        }, ['details' => 'MRN ' . ($data['mrn'] ?? '') . ' · Patient details']);
    }

    /**
     * Move a patient to Deleted records. Nothing is erased: every linked record
     * stays in place and an administrator can restore the patient.
     */
    public static function delete(int $id): void
    {
        $patient = self::find($id);
        if (!$patient) {
            return;
        }

        Database::update('patients', [
            'deleted_at' => date('Y-m-d H:i:s'),
            'deleted_by' => Auth::user()['username'] ?? null,
        ], 'id', $id);
        Audit::record('delete', 'patient', $id, 'MRN ' . $patient['mrn'] . ' moved to Deleted records');
    }

    public static function restore(int $id): ?array
    {
        $patient = Database::one('SELECT * FROM patients WHERE id = ? AND deleted_at IS NOT NULL', [$id]);
        if (!$patient) {
            return null;
        }

        Database::update('patients', ['deleted_at' => null, 'deleted_by' => null], 'id', $id);
        Audit::record('restore', 'patient', $id, 'MRN ' . $patient['mrn'] . ' restored from Deleted records');

        return $patient;
    }

    /** @return array<int, array<string, mixed>> */
    public static function deletedPatients(): array
    {
        return Database::all(
            'SELECT id, mrn, name, care_status, deleted_at, deleted_by FROM patients
             WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
        );
    }

    /** @return array<int, array<string, mixed>> recurrences deleted from active patients */
    public static function deletedRecurrences(): array
    {
        return Database::all(
            'SELECT r.*, p.mrn, p.name FROM recurrences r
             JOIN patients p ON p.id = r.patient_id
             WHERE r.deleted_at IS NOT NULL AND p.deleted_at IS NULL
             ORDER BY r.deleted_at DESC'
        );
    }

    /** @param array<int, string> $factors */
    private static function syncRiskFactors(int $patientId, array $factors): void
    {
        Database::run('DELETE FROM patient_risk_factors WHERE patient_id = ?', [$patientId]);

        foreach (array_unique($factors) as $factor) {
            if (in_array($factor, Vocabulary::RISK_FACTORS, true)) {
                Database::insert('patient_risk_factors', ['patient_id' => $patientId, 'factor' => $factor]);
            }
        }
    }

    /** Write one of the one-to-one phase tables. */
    public static function savePhase(string $table, int $patientId, array $data): void
    {
        if (!in_array($table, self::PHASE_TABLES, true)) {
            throw new \InvalidArgumentException("Unknown phase table: {$table}");
        }

        History::track($table, $patientId, static function () use ($table, $patientId, $data): void {
            Database::upsertPhase($table, $patientId, $data);
        });
    }

    /**
     * Create the standard follow-up schedule from an anchor date (usually the
     * treatment start or surgery date). Existing timepoints are left untouched.
     */
    public static function generateFollowupSchedule(int $patientId, string $anchorDate): int
    {
        $created = 0;

        foreach (Vocabulary::FOLLOWUP_TIMEPOINTS as $label => $months) {
            $exists = Database::value(
                'SELECT id FROM followups WHERE patient_id = ? AND timepoint = ?',
                [$patientId, $label]
            );
            if ($exists !== null) {
                continue;
            }

            $days = (int) round($months * 30.44);
            $due  = date('Y-m-d', strtotime($anchorDate . " +{$days} days"));

            Database::insert('followups', [
                'patient_id' => $patientId,
                'timepoint'  => $label,
                'due_date'   => $due,
                'status'     => 'Scheduled',
            ]);
            $created++;
        }

        return $created;
    }

    /** @return array<int, array<string, mixed>> patients with a follow-up due or overdue */
    public static function followupsDue(int $withinDays = 30): array
    {
        $cutoff = date('Y-m-d', strtotime("+{$withinDays} days"));

        return Database::all(
            "SELECT f.*, p.mrn, p.name
             FROM followups f
             JOIN patients p ON p.id = f.patient_id
             WHERE p.deleted_at IS NULL
               AND f.completed_date IS NULL
               AND f.due_date IS NOT NULL
               AND f.due_date <= ?
             ORDER BY f.due_date",
            [$cutoff]
        );
    }

    /** Minimal id/mrn/name list for the patient pickers on each phase page. */
    public static function pickerList(): array
    {
        return Database::all('SELECT id, mrn, name FROM patients WHERE deleted_at IS NULL ORDER BY mrn DESC');
    }

    /**
     * Every dated event for one patient, assembled from all phase records into a
     * single chronological list. Each event carries its date plus the intervals
     * that make the timeline readable: days since the first event, days since the
     * previous event, and how it relates to today.
     *
     * Expects the array returned by findFull().
     *
     * @return array<int, array<string, mixed>>
     */
    public static function timeline(array $p): array
    {
        $today  = date('Y-m-d');
        $events = [];

        $add = static function (?string $date, string $label, string $detail, string $icon, string $phase) use (&$events): void {
            $date = Support::dateOrNull($date);
            if ($date !== null) {
                $events[] = ['date' => $date, 'label' => $label, 'detail' => trim($detail), 'icon' => $icon, 'phase' => $phase];
            }
        };

        $d   = $p['detection'] ?? [];
        $dg  = $p['diagnosis'] ?? [];
        $s   = $p['staging'] ?? [];
        $tp  = $p['treatment_plan'] ?? [];
        $sg  = $p['surgery'] ?? [];
        $adj = $p['adjuvant'] ?? [];
        $o   = $p['outcomes'] ?? [];

        $add($d['date_detected'] ?? null, 'Lesion first detected', $d['detected_by'] ?? '', 'L', 'detection');
        $add($d['referral_date'] ?? null, 'Referral generated', $d['referral_source'] ?? '', 'R', 'detection');
        $add($d['referral_received_date'] ?? null, 'Referral received', 'Diagnostic pathway opened', 'R', 'detection');
        $add($d['first_appointment_date'] ?? null, 'First specialist consultation', '', 'C', 'detection');

        $add($dg['biopsy_date'] ?? null, 'Biopsy performed', '', 'B', 'diagnosis');
        $add($dg['histopath_date'] ?? null, 'Histopathology result', $dg['histology_type'] ?? '', 'H', 'diagnosis');
        $add($dg['diagnosis_date'] ?? null, 'Diagnosis confirmed', $dg['grade'] ?? '', 'D', 'diagnosis');

        $add($s['mdt_date'] ?? null, 'MDT discussion', !empty($s['clinical_stage']) ? 'Stage ' . $s['clinical_stage'] : '', 'M', 'staging');

        // Treatment: the recorded actual start, or the planned start if it has not happened yet.
        if (!empty($tp['actual_start_date'])) {
            $add($tp['actual_start_date'], 'Treatment started', $tp['modalities'] ?? '', 'T', 'treatment');
        } elseif (!empty($tp['planned_start_date'])) {
            $add($tp['planned_start_date'], 'Treatment planned', $tp['modalities'] ?? '', 'T', 'treatment');
        }

        $add($sg['surgery_date'] ?? null, 'Surgery', $sg['procedure_name'] ?? '', 'S', 'surgery');

        $add($adj['rt_start'] ?? null, 'Radiotherapy started', $adj['rt_dose'] ?? '', 'A', 'adjuvant');
        $add($adj['rt_end'] ?? null, 'Radiotherapy completed', '', 'A', 'adjuvant');

        foreach ($p['followups'] ?? [] as $f) {
            if (!empty($f['completed_date'])) {
                $add($f['completed_date'], 'Follow-up completed', $f['timepoint'] ?? '', 'F', 'survivorship');
            } elseif (!empty($f['due_date'])) {
                $add($f['due_date'], 'Follow-up due', $f['timepoint'] ?? '', 'F', 'survivorship');
            }
        }

        foreach ($p['anthropometry'] ?? [] as $a) {
            $add($a['measured_date'] ?? null, 'Anthropometry recorded', $a['timepoint'] ?? '', 'N', 'anthropometry');
        }

        foreach ($p['recurrences'] ?? [] as $r) {
            $add($r['date_diagnosed'] ?? null, ($r['recurrence_type'] ?? '') . ' recurrence detected', $r['site'] ?? '', '!', 'recurrence');
        }

        $add($o['date_of_death'] ?? null, 'Deceased', $o['cause_of_death'] ?? '', '×', 'death');

        if ($events === []) {
            return [];
        }

        // Attach quality-target evaluation to the events that close a tracked
        // care-pathway interval, so the timeline shows on-target / breached gaps.
        $treatStart = $tp['actual_start_date'] ?? ($sg['surgery_date'] ?? null);
        $targets = [
            'First specialist consultation' => [Support::daysBetween($d['referral_received_date'] ?? null, $d['first_appointment_date'] ?? null), 'referral_to_consult'],
            'Biopsy performed'              => [Support::daysBetween($d['first_appointment_date'] ?? null, $dg['biopsy_date'] ?? null), 'consult_to_biopsy'],
            'Histopathology result'         => [Support::daysBetween($dg['biopsy_date'] ?? null, $dg['histopath_date'] ?? null), 'biopsy_to_histopath'],
            'MDT discussion'                => [Support::daysBetween($dg['diagnosis_date'] ?? null, $s['mdt_date'] ?? null), 'diagnosis_to_mdt'],
            'Treatment started'             => [Support::daysBetween($s['mdt_date'] ?? null, $treatStart), 'mdt_to_treatment'],
        ];

        // Sort ascending by date; equal dates keep pathway order via a stable sort.
        usort($events, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);

        $first = $events[0]['date'];
        $prev  = null;

        foreach ($events as &$e) {
            $e['day']    = Support::daysBetween($first, $e['date']);
            $e['gap']    = $prev === null ? null : Support::daysBetween($prev, $e['date']);
            $e['future'] = $e['date'] > $today;
            $e['target'] = null;

            if (isset($targets[$e['label']]) && $targets[$e['label']][0] !== null) {
                [$days, $key] = $targets[$e['label']];
                $limit = Vocabulary::QUALITY_TARGETS[$key][1];
                $e['target'] = ['days' => (int) $days, 'limit' => $limit, 'met' => $days <= $limit];
            }

            if ($e['date'] === $today) {
                $e['relative'] = 'Today';
            } elseif ($e['date'] < $today) {
                $ago = (int) Support::daysBetween($e['date'], $today);
                $e['relative'] = $ago . ' day' . ($ago === 1 ? '' : 's') . ' ago';
            } else {
                $ahead = (int) Support::daysBetween($today, $e['date']);
                $e['relative'] = 'in ' . $ahead . ' day' . ($ahead === 1 ? '' : 's');
            }

            $prev = $e['date'];
        }
        unset($e);

        return $events;
    }

    /**
     * Headline metrics derived from a patient's timeline, for the summary strip:
     * total pathway span, time since diagnosis, referral-to-treatment interval
     * and follow-up completion.
     *
     * @param array<int, array<string, mixed>> $timeline  Output of timeline().
     * @return array<int, array{label: string, value: string, note: string}>
     */
    public static function timelineSummary(array $p, array $timeline): array
    {
        $today = date('Y-m-d');
        $past  = array_filter($timeline, static fn (array $e): bool => !$e['future']);

        $out = [];

        // Total pathway span: first recorded event to the last past event (or today).
        if ($past !== []) {
            $firstDate = reset($past)['date'];
            $lastDate  = end($past)['date'];
            $span      = (int) Support::daysBetween($firstDate, $lastDate);
            $out[] = [
                'label' => 'Pathway span',
                'value' => $span >= 60 ? round($span / 30.44, 1) . ' mo' : $span . ' d',
                'note'  => 'First event to most recent.',
            ];
        }

        // Time since diagnosis.
        $dxDate = $p['diagnosis']['diagnosis_date'] ?? null;
        if ($dxDate) {
            $since = (int) Support::daysBetween($dxDate, $today);
            $out[] = [
                'label' => 'Since diagnosis',
                'value' => $since >= 60 ? round($since / 30.44, 1) . ' mo' : max(0, $since) . ' d',
                'note'  => 'From confirmed diagnosis to today.',
            ];
        }

        // Referral received to treatment start — the whole front-end pathway.
        $treatStart = $p['treatment_plan']['actual_start_date'] ?? ($p['surgery']['surgery_date'] ?? null);
        $r2t = Support::daysBetween($p['detection']['referral_received_date'] ?? null, $treatStart);
        if ($r2t !== null) {
            $out[] = [
                'label' => 'Referral → treatment',
                'value' => (int) $r2t . ' d',
                'note'  => 'Whole diagnostic-to-treatment interval.',
            ];
        }

        // Follow-up completion.
        $followups = $p['followups'] ?? [];
        if ($followups !== []) {
            $done = count(array_filter($followups, static fn (array $f): bool => !empty($f['completed_date'])));
            $out[] = [
                'label' => 'Follow-ups done',
                'value' => $done . ' / ' . count($followups),
                'note'  => 'Completed surveillance visits.',
            ];
        }

        return $out;
    }

    /**
     * Patients discussed at MDT whose treatment has not yet started — the
     * treatment-planning worklist shown on the Overview Dashboard.
     */
    public static function treatmentWorklist(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));

        return Database::all(
            "SELECT p.id, p.mrn, dg.diagnosis_date, st.mdt_date, st.mdt_recommendation,
                    tp.planned_start_date
             FROM patients p
             JOIN staging st ON st.patient_id = p.id
             LEFT JOIN diagnosis dg ON dg.patient_id = p.id
             LEFT JOIN treatment_plan tp ON tp.patient_id = p.id
             LEFT JOIN surgery sg ON sg.patient_id = p.id
             WHERE p.deleted_at IS NULL
               AND st.mdt_date IS NOT NULL
               AND tp.actual_start_date IS NULL
               AND sg.surgery_date IS NULL
             ORDER BY st.mdt_date
             LIMIT {$limit}"
        );
    }

    /**
     * Patients referred for adjuvant therapy — the oncology handover queue shown
     * on the Overview Dashboard.
     */
    public static function adjuvantQueue(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));

        return Database::all(
            "SELECT p.id, p.mrn, a.indication, a.rt_start, a.rt_status, a.chemo_regimen
             FROM adjuvant a JOIN patients p ON p.id = a.patient_id
             WHERE p.deleted_at IS NULL
             ORDER BY CASE WHEN a.rt_start IS NULL THEN 0 ELSE 1 END, a.rt_start DESC
             LIMIT {$limit}"
        );
    }
}
