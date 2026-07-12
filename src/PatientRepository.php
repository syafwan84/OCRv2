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

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM patients WHERE id = ?', [$id]);
    }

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
        $patient['followups']   = Database::all('SELECT * FROM followups WHERE patient_id = ? ORDER BY due_date, id', [$id]);
        $patient['recurrences'] = Database::all('SELECT * FROM recurrences WHERE patient_id = ? ORDER BY date_diagnosed DESC, id DESC', [$id]);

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
        $where  = [];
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
            $where[] = 's.clinical_stage = :stage';
            $params['stage'] = $filters['stage'];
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
            Audit::record('create', 'patient', $id, 'MRN ' . $data['mrn']);

            return $id;
        });
    }

    public static function updatePatient(int $id, array $data, array $riskFactors): void
    {
        Database::transaction(static function () use ($id, $data, $riskFactors): void {
            Database::update('patients', $data + ['updated_at' => date('Y-m-d H:i:s')], 'id', $id);
            self::syncRiskFactors($id, $riskFactors);
            Audit::record('update', 'patient', $id, 'MRN ' . ($data['mrn'] ?? ''));
        });
    }

    public static function delete(int $id): void
    {
        $patient = self::find($id);
        if (!$patient) {
            return;
        }

        Database::transaction(static function () use ($id, $patient): void {
            // SQLite honours ON DELETE CASCADE only with the pragma set (it is);
            // MySQL InnoDB cascades natively. Child rows go with the parent.
            Database::run('DELETE FROM patients WHERE id = ?', [$id]);
            Audit::record('delete', 'patient', $id, 'MRN ' . $patient['mrn']);
        });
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

        Database::upsertPhase($table, $patientId, $data);
        Audit::record('update', $table, $patientId);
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

        if ($created > 0) {
            Audit::record('generate', 'followups', $patientId, "{$created} timepoints from {$anchorDate}");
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
             WHERE f.completed_date IS NULL
               AND f.due_date IS NOT NULL
               AND f.due_date <= ?
             ORDER BY f.due_date",
            [$cutoff]
        );
    }

    /** Minimal id/mrn/name list for the patient pickers on each phase page. */
    public static function pickerList(): array
    {
        return Database::all('SELECT id, mrn, name FROM patients ORDER BY mrn DESC');
    }
}
