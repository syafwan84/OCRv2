<?php

namespace Registry;

/**
 * Every figure on the dashboard is derived here from live rows.
 *
 * Date arithmetic is done in PHP rather than SQL so the same code runs on both
 * MySQL and SQLite (DATEDIFF vs julianday would otherwise diverge).
 */
final class Metrics
{
    /** Cached join of every patient with the phase rows the metrics need. */
    private static ?array $rows = null;
    private static string $rowsKey = '';

    /**
     * @param array{year?: string, site?: string, stage?: string} $filters
     * @return array<int, array<string, mixed>>
     */
    public static function rows(array $filters = []): array
    {
        $key = serialize($filters);
        if (self::$rows !== null && self::$rowsKey === $key) {
            return self::$rows;
        }

        $where  = ['p.deleted_at IS NULL'];
        $params = [];

        if (!empty($filters['year'])) {
            $where[] = 'dg.diagnosis_date LIKE :year';
            $params['year'] = $filters['year'] . '-%';
        }
        if (!empty($filters['site'])) {
            $where[] = 'dg.lesion_site = :site';
            $params['site'] = $filters['site'];
        }
        if (!empty($filters['stage'])) {
            if ($filters['stage'] === 'IV') {
                $where[] = 'st.clinical_stage LIKE :stage';
                $params['stage'] = 'IV%';
            } else {
                $where[] = 'st.clinical_stage = :stage';
                $params['stage'] = $filters['stage'];
            }
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        self::$rows = Database::all(
            "SELECT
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
             {$whereSql}",
            $params
        );
        self::$rowsKey = $key;

        return self::$rows;
    }

    /**
     * The treatment start actually used for the MDT→treatment interval:
     * the recorded start, else the surgery date.
     */
    private static function treatmentStart(array $row): ?string
    {
        return $row['actual_start_date'] ?: ($row['surgery_date'] ?: null);
    }

    /** All measured values (in days) for one named care-pathway interval. */
    public static function intervalValues(string $key, array $filters = []): array
    {
        $values = [];

        foreach (self::rows($filters) as $row) {
            $days = match ($key) {
                'referral_to_consult' => Support::daysBetween($row['referral_received_date'], $row['first_appointment_date']),
                'consult_to_biopsy'   => Support::daysBetween($row['first_appointment_date'], $row['biopsy_date']),
                'biopsy_to_histopath' => Support::daysBetween($row['biopsy_date'], $row['histopath_date']),
                'diagnosis_to_mdt'    => Support::daysBetween($row['diagnosis_date'], $row['mdt_date']),
                'mdt_to_treatment'    => Support::daysBetween($row['mdt_date'], self::treatmentStart($row)),
                default               => null,
            };

            // Negative intervals mean the dates were entered out of order; exclude
            // them from the medians rather than let them drag the KPI down.
            if ($days !== null && $days >= 0) {
                $values[] = $days;
            }
        }

        return $values;
    }

    /**
     * Median, sample size and the count breaching target for one interval.
     *
     * @return array{median: ?float, n: int, exceptions: int, target: int, label: string, owner: string}
     */
    public static function interval(string $key, array $filters = []): array
    {
        [$label, $target, $owner] = Vocabulary::QUALITY_TARGETS[$key];

        $values     = self::intervalValues($key, $filters);
        $exceptions = count(array_filter($values, static fn (int $d): bool => $d > $target));

        return [
            'median'     => Support::median($values),
            'n'          => count($values),
            'exceptions' => $exceptions,
            'target'     => $target,
            'label'      => $label,
            'owner'      => $owner,
        ];
    }

    /** @return array<string, array{median: ?float, n: int, exceptions: int, target: int, label: string, owner: string}> */
    public static function allIntervals(array $filters = []): array
    {
        $out = [];
        foreach (array_keys(Vocabulary::QUALITY_TARGETS) as $key) {
            $out[$key] = self::interval($key, $filters);
        }

        return $out;
    }

    public static function totalPatients(array $filters = []): int
    {
        return count(self::rows($filters));
    }

    /** New cases in the given year (by confirmed diagnosis date). */
    public static function newCases(array $filters = []): int
    {
        return count(array_filter(self::rows($filters), static fn (array $r): bool => !empty($r['diagnosis_date'])));
    }

    /** Percentage of resected patients with a positive margin. */
    public static function marginPositivity(array $filters = []): ?float
    {
        $resected = array_filter(
            self::rows($filters),
            static fn (array $r): bool => !empty($r['margins']) && $r['margins'] !== 'Not reported'
        );
        $positive = array_filter($resected, static fn (array $r): bool => $r['margins'] === 'Positive');

        return Support::percent(count($positive), count($resected));
    }

    /** Percentage of patients with at least one recorded recurrence. */
    public static function recurrenceRate(array $filters = []): ?float
    {
        $rows = self::rows($filters);
        if ($rows === []) {
            return null;
        }

        $ids = array_column($rows, 'id');
        $withRecurrence = self::patientsWithRecurrence($ids);

        return Support::percent(count($withRecurrence), count($rows));
    }

    /** @return array<string, int> recurrence type => distinct patient count */
    public static function recurrenceBreakdown(array $filters = []): array
    {
        $ids = array_column(self::rows($filters), 'id');
        $out = array_fill_keys(Vocabulary::RECURRENCE_TYPES, 0);

        if ($ids === []) {
            return $out;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::all(
            "SELECT DISTINCT patient_id, recurrence_type FROM recurrences WHERE deleted_at IS NULL AND patient_id IN ({$placeholders})",
            $ids
        );

        foreach ($rows as $row) {
            if (isset($out[$row['recurrence_type']])) {
                $out[$row['recurrence_type']]++;
            }
        }

        return $out;
    }

    /** @param array<int, int> $patientIds @return array<int, int> */
    private static function patientsWithRecurrence(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($patientIds), '?'));

        return array_column(
            Database::all(
                "SELECT DISTINCT patient_id FROM recurrences WHERE deleted_at IS NULL AND patient_id IN ({$placeholders})",
                $patientIds
            ),
            'patient_id'
        );
    }

    /**
     * Overall survival at $months, over patients whose diagnosis is old enough
     * to have reached that milestone. Patients lost to follow-up are censored out.
     *
     * @return array{percent: ?float, eligible: int, alive: int}
     */
    public static function survival(int $months, array $filters = []): array
    {
        $eligible = 0;
        $alive    = 0;
        $cutoff   = strtotime("-{$months} months");

        foreach (self::rows($filters) as $row) {
            if (empty($row['diagnosis_date'])) {
                continue;
            }
            $dx = strtotime($row['diagnosis_date']);
            if ($dx === false || $dx > $cutoff) {
                continue; // not yet reached the milestone
            }

            $died = !empty($row['date_of_death']);
            if (!$died && $row['vital_status'] === 'Lost to follow-up') {
                continue; // censored
            }

            $eligible++;

            if (!$died) {
                $alive++;
                continue;
            }

            // Died — but did they survive past the milestone?
            $milestone = strtotime($row['diagnosis_date'] . " +{$months} months");
            if (strtotime($row['date_of_death']) >= $milestone) {
                $alive++;
            }
        }

        return [
            'percent'  => Support::percent($alive, $eligible),
            'eligible' => $eligible,
            'alive'    => $alive,
        ];
    }

    /**
     * Share of core registry fields that are populated. This is the data-quality
     * KPI: it tells the coordinator how much of the record is actually usable.
     */
    public static function completeness(array $filters = []): ?float
    {
        $coreFields = [
            'referral_received_date', 'first_appointment_date',
            'biopsy_date', 'histopath_date', 'diagnosis_date', 'lesion_site',
            'clinical_stage', 'ct_category', 'cn_category', 'cm_category',
            'mdt_date', 'margins', 'intent',
        ];

        $rows = self::rows($filters);
        if ($rows === []) {
            return null;
        }

        $filled = 0;
        $total  = count($rows) * count($coreFields);

        foreach ($rows as $row) {
            foreach ($coreFields as $field) {
                if (!empty($row[$field])) {
                    $filled++;
                }
            }
        }

        return Support::percent($filled, $total);
    }

    /** Per-patient completeness, for the data-quality drill-down. */
    public static function completenessFor(array $row): float
    {
        $coreFields = [
            'referral_received_date', 'first_appointment_date',
            'biopsy_date', 'histopath_date', 'diagnosis_date', 'lesion_site',
            'clinical_stage', 'ct_category', 'cn_category', 'cm_category',
            'mdt_date', 'margins', 'intent',
        ];

        $filled = 0;
        foreach ($coreFields as $field) {
            if (!empty($row[$field])) {
                $filled++;
            }
        }

        return (float) Support::percent($filled, count($coreFields));
    }

    /** @return array<string, int> stage => count, including a 'Pending' bucket */
    public static function stageDistribution(array $filters = []): array
    {
        $out = array_fill_keys(['I', 'II', 'III', 'IV'], 0);
        $out['Pending'] = 0;

        foreach (self::rows($filters) as $row) {
            $stage = $row['clinical_stage'] ?? '';
            if ($stage === '') {
                $out['Pending']++;
            } elseif (str_starts_with($stage, 'IV')) {
                $out['IV']++;   // IVA/IVB/IVC roll up for the headline chart
            } elseif (isset($out[$stage])) {
                $out[$stage]++;
            } else {
                $out['Pending']++;
            }
        }

        return $out;
    }

    /** @return array<string, int> tumour site => count, descending */
    public static function siteDistribution(array $filters = []): array
    {
        $out = [];
        foreach (self::rows($filters) as $row) {
            $site = $row['lesion_site'] ?: 'Not recorded';
            $out[$site] = ($out[$site] ?? 0) + 1;
        }
        arsort($out);

        return $out;
    }

    /** @return array<string, int> care status => count */
    public static function careStatusCounts(array $filters = []): array
    {
        $out = [];
        foreach (self::rows($filters) as $row) {
            $status = $row['care_status'] ?: 'Registered';
            $out[$status] = ($out[$status] ?? 0) + 1;
        }

        return $out;
    }

    /** Patients grouped into the four worklist lanes on the overview board. */
    public static function worklist(array $filters = []): array
    {
        $lanes = [
            'Awaiting biopsy' => [],
            'MDT pending'     => [],
            'Treatment due'   => [],
            'Follow-up due'   => [],
        ];

        foreach (self::rows($filters) as $row) {
            $status = $row['care_status'];
            if ($status === 'Awaiting biopsy') {
                $lanes['Awaiting biopsy'][] = $row;
            } elseif ($status === 'MDT pending') {
                $lanes['MDT pending'][] = $row;
            } elseif (in_array($status, ['Treatment due', 'Surgery planned'], true)) {
                $lanes['Treatment due'][] = $row;
            } elseif ($status === 'Surveillance') {
                $lanes['Follow-up due'][] = $row;
            }
        }

        return $lanes;
    }

    /**
     * Percentage of due follow-up appointments that were actually completed.
     */
    public static function followupAdherence(): ?float
    {
        $today = date('Y-m-d');
        $due   = (int) Database::value('SELECT COUNT(*) FROM followups f JOIN patients p ON p.id = f.patient_id WHERE p.deleted_at IS NULL AND f.due_date IS NOT NULL AND f.due_date <= ?', [$today]);
        $done  = (int) Database::value('SELECT COUNT(*) FROM followups f JOIN patients p ON p.id = f.patient_id WHERE p.deleted_at IS NULL AND f.completed_date IS NOT NULL AND f.due_date <= ?', [$today]);

        return Support::percent($done, $due);
    }

    /** @return array<string, ?float> return-to-function domain => percent achieved */
    public static function returnToFunction(array $filters = []): array
    {
        $domains = [
            'Employment'           => 'employment_status',
            'Smoking cessation'    => 'smoking_cessation',
            'Nutritional recovery' => 'nutritional_recovery',
            'Social reintegration' => 'social_reintegration',
        ];

        $rows = self::rows($filters);
        $out  = [];

        foreach ($domains as $label => $column) {
            $assessed = array_filter(
                $rows,
                static fn (array $r): bool => !empty($r[$column]) && $r[$column] !== 'Not assessed'
            );
            $achieved = array_filter($assessed, static fn (array $r): bool => $r[$column] === 'Achieved');
            $out[$label] = Support::percent(count($achieved), count($assessed));
        }

        return $out;
    }

    /** Composite return-to-function score across the four domains. */
    public static function returnToFunctionComposite(array $filters = []): ?float
    {
        $values = array_filter(self::returnToFunction($filters), static fn (?float $v): bool => $v !== null);

        return $values === [] ? null : round(array_sum($values) / count($values));
    }

    /**
     * Auto-generated safety and quality reminders for the overview page.
     *
     * @return array<int, array{icon: string, title: string, detail: string, badge: string, page: string}>
     */
    public static function alerts(): array
    {
        $alerts = [];
        $today  = date('Y-m-d');

        // Patients past the consult→biopsy target with no biopsy recorded.
        $overdueBiopsy = 0;
        foreach (self::rows() as $row) {
            if (empty($row['first_appointment_date']) || !empty($row['biopsy_date'])) {
                continue;
            }
            $waiting = Support::daysBetween($row['first_appointment_date'], $today);
            if ($waiting !== null && $waiting > Vocabulary::QUALITY_TARGETS['consult_to_biopsy'][1]) {
                $overdueBiopsy++;
            }
        }
        if ($overdueBiopsy > 0) {
            $alerts[] = [
                'icon'   => '!',
                'title'  => 'Biopsy interval exceeded',
                'detail' => "{$overdueBiopsy} patient(s) beyond the first consult to biopsy target.",
                'badge'  => 'badge red',
                'page'   => 'diagnosis',
            ];
        }

        // Confirmed diagnoses with no MDT date.
        $mdtPending = 0;
        foreach (self::rows() as $row) {
            if (!empty($row['diagnosis_date']) && empty($row['mdt_date'])) {
                $mdtPending++;
            }
        }
        if ($mdtPending > 0) {
            $alerts[] = [
                'icon'   => 'M',
                'title'  => 'MDT discussion pending',
                'detail' => "{$mdtPending} confirmed malignancy(ies) need an MDT slot.",
                'badge'  => 'badge orange',
                'page'   => 'staging',
            ];
        }

        $due = count(PatientRepository::followupsDue(30));
        if ($due > 0) {
            $alerts[] = [
                'icon'   => 'F',
                'title'  => 'Follow-up due',
                'detail' => "{$due} surveillance appointment(s) due within 30 days.",
                'badge'  => 'badge blue',
                'page'   => 'survivorship',
            ];
        }

        // Patients six months past surgery with no rehab outcome recorded.
        $rehabGap = (int) Database::value(
            'SELECT COUNT(*) FROM patients p
             JOIN surgery s ON s.patient_id = p.id
             LEFT JOIN rehab_assessments r ON r.patient_id = p.id
             WHERE p.deleted_at IS NULL AND s.surgery_date IS NOT NULL AND s.surgery_date <= ? AND r.id IS NULL',
            [date('Y-m-d', strtotime('-6 months'))]
        );
        if ($rehabGap > 0) {
            $alerts[] = [
                'icon'   => 'R',
                'title'  => 'Rehabilitation review gap',
                'detail' => "{$rehabGap} patient(s) past 6 months post-surgery with no rehab outcome recorded.",
                'badge'  => 'badge yellow',
                'page'   => 'rehab',
            ];
        }

        if ($alerts === []) {
            $alerts[] = [
                'icon'   => '✓',
                'title'  => 'No outstanding alerts',
                'detail' => 'Every tracked interval and follow-up is within target.',
                'badge'  => 'badge green',
                'page'   => 'overview',
            ];
        }

        return $alerts;
    }

    /** Distinct diagnosis years present in the data, newest first. */
    public static function availableYears(): array
    {
        $rows = Database::all('SELECT DISTINCT d.diagnosis_date FROM diagnosis d JOIN patients p ON p.id = d.patient_id WHERE p.deleted_at IS NULL AND d.diagnosis_date IS NOT NULL');

        $years = [];
        foreach ($rows as $row) {
            $years[substr($row['diagnosis_date'], 0, 4)] = true;
        }

        $years = array_keys($years);
        rsort($years);

        return $years;
    }

    // ====================================================================
    //  Descriptive research analytics — survival, risk, factor breakdowns.
    //  These summarise the registry's OWN observed data. They are not a
    //  validated prediction model and must not drive clinical decisions.
    // ====================================================================

    /** Roll a clinical stage string up to its headline group, or null. */
    public static function stageGroup(?string $stage): ?string
    {
        if ($stage === null || $stage === '') {
            return null;
        }
        if (str_starts_with($stage, 'IV')) {
            return 'IV';
        }

        return in_array($stage, ['I', 'II', 'III'], true) ? $stage : null;
    }

    /**
     * Kaplan–Meier overall-survival estimate from the registry's own follow-up.
     * Time is measured from confirmed diagnosis; death is the event, everyone
     * else is censored at their last known contact.
     *
     * @return array{points: array<int, array{0: float, 1: float}>, n: int, events: int, maxMonth: float}
     */
    public static function survivalCurve(array $filters = [], ?string $stageGroup = null): array
    {
        $today = time();
        $data  = [];

        foreach (self::rows($filters) as $row) {
            if (empty($row['diagnosis_date'])) {
                continue;
            }
            if ($stageGroup !== null && self::stageGroup($row['clinical_stage']) !== $stageGroup) {
                continue;
            }

            $start = strtotime($row['diagnosis_date']);
            if ($start === false) {
                continue;
            }

            $died     = !empty($row['date_of_death']) || $row['vital_status'] === 'Deceased';
            $endStr   = $died
                ? ($row['date_of_death'] ?: ($row['last_followup_date'] ?: date('Y-m-d')))
                : ($row['last_followup_date'] ?: date('Y-m-d'));
            $end      = strtotime($endStr) ?: $today;
            $end      = max($end, $start);
            $months   = ($end - $start) / (86400 * 30.44);

            $data[] = ['t' => $months, 'event' => $died ? 1 : 0];
        }

        if ($data === []) {
            return ['points' => [], 'n' => 0, 'events' => 0, 'maxMonth' => 0.0];
        }

        usort($data, static fn ($a, $b) => $a['t'] <=> $b['t']);

        $n        = count($data);
        $survival = 1.0;
        $points   = [[0.0, 1.0]];
        $events   = 0;
        $maxMonth = end($data)['t'];

        // Distinct event times; at each, drop S by the hazard d/atRisk.
        $eventTimes = [];
        foreach ($data as $d) {
            if ($d['event'] === 1) {
                $key = (string) round($d['t'], 4);
                $eventTimes[$key] = $d['t'];
            }
        }
        ksort($eventTimes, SORT_NUMERIC);

        foreach ($eventTimes as $t) {
            $atRisk = count(array_filter($data, static fn ($d) => $d['t'] >= $t - 1e-9));
            $deaths = count(array_filter($data, static fn ($d) => $d['event'] === 1 && abs($d['t'] - $t) < 1e-9));
            if ($atRisk > 0) {
                $survival *= (1 - $deaths / $atRisk);
                $events   += $deaths;
                $points[]  = [round($t, 2), round($survival, 4)];
            }
        }

        return ['points' => $points, 'n' => $n, 'events' => $events, 'maxMonth' => round($maxMonth, 1)];
    }

    /** @return array<string, array> KM curve per stage group that has patients. */
    public static function survivalCurvesByStage(array $filters = []): array
    {
        $out = [];
        foreach (['I', 'II', 'III', 'IV'] as $group) {
            $curve = self::survivalCurve($filters, $group);
            if ($curve['n'] > 0) {
                $out[$group] = $curve;
            }
        }

        return $out;
    }

    /**
     * Transparent, rule-based prognostic risk profile for one patient, built
     * only from established adverse pathological features. This is descriptive
     * risk stratification, NOT an individualised outcome prediction.
     *
     * @return array{score: int, max: int, band: string, factors: array<int, array{label: string, points: int, present: bool}>, missing: array<int, string>}
     */
    public static function riskProfile(array $patient): array
    {
        $dg = $patient['diagnosis'] ?? [];
        $st = $patient['staging'] ?? [];

        $factors = [];
        $missing  = [];

        // Stage (0–3).
        $group = self::stageGroup($st['clinical_stage'] ?? null);
        if ($group === null) {
            $missing[] = 'Clinical stage';
        } else {
            $pts = ['I' => 0, 'II' => 1, 'III' => 2, 'IV' => 3][$group];
            $factors[] = ['label' => "Stage {$group}", 'points' => $pts, 'present' => $pts > 0];
        }

        // Binary adverse features.
        $binary = [
            'Positive/close margin' => [in_array($dg['margins'] ?? '', ['Positive', 'Close'], true), ($dg['margins'] ?? '') === 'Positive' ? 2 : 1, empty($dg['margins']) || $dg['margins'] === 'Not reported'],
            'Extranodal extension'  => [($dg['ene'] ?? '') === 'Present', 2, in_array($dg['ene'] ?? '', ['', 'Not reported'], true)],
            'Perineural invasion'   => [($dg['pni'] ?? '') === 'Present', 1, in_array($dg['pni'] ?? '', ['', 'Not reported'], true)],
            'Lymphovascular invasion' => [($dg['lvi'] ?? '') === 'Present', 1, in_array($dg['lvi'] ?? '', ['', 'Not reported'], true)],
        ];
        foreach ($binary as $label => [$present, $pts, $unknown]) {
            if ($unknown) {
                $missing[] = $label;
                continue;
            }
            $factors[] = ['label' => $label, 'points' => $present ? $pts : 0, 'present' => $present];
        }

        // Depth of invasion > 10 mm (0–1).
        $doi = $dg['doi_mm'] ?? null;
        if ($doi === null || $doi === '') {
            $missing[] = 'Depth of invasion';
        } else {
            $factors[] = ['label' => 'Depth of invasion > 10 mm', 'points' => (float) $doi > 10 ? 1 : 0, 'present' => (float) $doi > 10];
        }

        $score = array_sum(array_column($factors, 'points'));
        $band  = $score <= 2 ? 'Low' : ($score <= 4 ? 'Moderate' : 'High');

        return ['score' => $score, 'max' => 10, 'band' => $band, 'factors' => $factors, 'missing' => $missing];
    }

    /** @return array<string, int> cohort count per risk band. */
    public static function riskDistribution(array $filters = []): array
    {
        $out = ['Low' => 0, 'Moderate' => 0, 'High' => 0];

        foreach (self::rows($filters) as $row) {
            $full = PatientRepository::findFull((int) $row['id']);
            if ($full === null) {
                continue;
            }
            $out[self::riskProfile($full)['band']]++;
        }

        return $out;
    }

    /**
     * Observed outcomes grouped by a prognostic factor, for the breakdown table.
     *
     * @return array<int, array{group: string, n: int, recurrence: ?float, deaths: int, survival: ?float}>
     */
    public static function outcomeByStage(array $filters = []): array
    {
        $groups = [];
        $rows   = self::rows($filters);
        $ids    = array_column($rows, 'id');

        // Which patients have a recurrence, in one query.
        $recurred = [];
        if ($ids !== []) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach (Database::all("SELECT DISTINCT patient_id FROM recurrences WHERE deleted_at IS NULL AND patient_id IN ({$ph})", $ids) as $r) {
                $recurred[(int) $r['patient_id']] = true;
            }
        }

        foreach ($rows as $row) {
            $g = self::stageGroup($row['clinical_stage']) ?? 'Unstaged';
            $groups[$g] ??= ['group' => $g, 'n' => 0, 'rec' => 0, 'deaths' => 0];
            $groups[$g]['n']++;
            if (isset($recurred[(int) $row['id']])) {
                $groups[$g]['rec']++;
            }
            if (!empty($row['date_of_death']) || $row['vital_status'] === 'Deceased') {
                $groups[$g]['deaths']++;
            }
        }

        $order = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'Unstaged' => 5];
        uasort($groups, static fn ($a, $b) => ($order[$a['group']] ?? 9) <=> ($order[$b['group']] ?? 9));

        $out = [];
        foreach ($groups as $g) {
            $out[] = [
                'group'      => $g['group'],
                'n'          => $g['n'],
                'recurrence' => Support::percent($g['rec'], $g['n']),
                'deaths'     => $g['deaths'],
                'survival'   => Support::percent($g['n'] - $g['deaths'], $g['n']),
            ];
        }

        return $out;
    }
}
