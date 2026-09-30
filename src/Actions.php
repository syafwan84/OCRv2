<?php

namespace Registry;

/**
 * POST handlers. Each one validates, writes, flashes a message and redirects,
 * so a refresh never resubmits the form.
 */
final class Actions
{
    /** Redirect and stop. */
    private static function back(string $page, array $params = []): never
    {
        header('Location: ' . Support::url($page, $params));
        exit;
    }

    private static function patientId(): int
    {
        $id = Support::intOrNull($_POST['patient_id'] ?? $_GET['patient_id'] ?? null);

        if ($id === null || PatientRepository::find($id) === null) {
            Flash::error('That patient record could not be found.');
            self::back('patients');
        }

        return $id;
    }

    // ---------------------------------------------------------------- patients

    /**
     * Change one patient's care status from the Patient Flow board (drag and
     * drop). Answers in JSON so the board can update in place.
     */
    public static function moveStatus(): never
    {
        header('Content-Type: application/json');

        $id     = Support::intOrNull($_POST['patient_id'] ?? null);
        $status = (string) ($_POST['care_status'] ?? '');
        $patient = $id === null ? null : PatientRepository::find($id);

        if ($patient === null) {
            http_response_code(404);
            exit(json_encode(['ok' => false, 'error' => 'That patient record could not be found.']));
        }

        if (!in_array($status, Vocabulary::CARE_STATUS, true)) {
            http_response_code(422);
            exit(json_encode(['ok' => false, 'error' => 'That care status is not recognised.']));
        }

        $previous = (string) $patient['care_status'];

        if ($previous !== $status) {
            History::track('patient', $id, static function () use ($id, $status): void {
                Database::update('patients', [
                    'care_status' => $status,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ], 'id', $id);
            }, [
                'note'    => 'Moved on the patient flow board',
                'details' => "MRN {$patient['mrn']} · care status {$previous} → {$status} (patient flow board)",
            ]);
        }

        exit(json_encode([
            'ok'       => true,
            'id'       => $id,
            'mrn'      => $patient['mrn'],
            'status'   => $status,
            'previous' => $previous,
        ]));
    }

    public static function savePatient(): never
    {
        $id = Support::intOrNull($_POST['id'] ?? null);

        $mrn  = trim((string) ($_POST['mrn'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));

        $errors = [];
        if ($mrn === '') {
            $errors[] = 'MRN is required.';
        }
        if ($name === '') {
            $errors[] = 'Patient name is required.';
        }

        // MRN must stay unique; the DB enforces it too, but a clean message is better.
        $clash = PatientRepository::findByMrn($mrn);
        if ($clash && (int) $clash['id'] !== $id) {
            $errors[] = $clash['deleted_at'] !== null
                ? "MRN {$mrn} belongs to a deleted patient record. An administrator can restore it from Deleted Records."
                : "MRN {$mrn} is already used by another patient.";
        }

        $age = Support::intOrNull($_POST['age'] ?? null);
        if ($age !== null && ($age < 0 || $age > 120)) {
            $errors[] = 'Age must be between 0 and 120.';
        }

        if ($errors !== []) {
            Flash::error(implode(' ', $errors));
            self::back('patients', $id ? ['action' => 'edit', 'id' => $id] : ['action' => 'new']);
        }

        $data = [
            'mrn'          => $mrn,
            'name'         => $name,
            'ic_passport'  => Support::nullIfBlank($_POST['ic_passport'] ?? null),
            'age'          => $age,
            'sex'          => Support::nullIfBlank($_POST['sex'] ?? null),
            'ethnicity'    => Support::nullIfBlank($_POST['ethnicity'] ?? null),
            'occupation'   => Support::nullIfBlank($_POST['occupation'] ?? null),
            'phone'        => Support::nullIfBlank($_POST['phone'] ?? null),
            'address'      => Support::nullIfBlank($_POST['address'] ?? null),
            'care_status'  => Support::nullIfBlank($_POST['care_status'] ?? null) ?? 'Registered',
            'vital_status' => Support::nullIfBlank($_POST['vital_status'] ?? null) ?? 'Alive',
        ];

        $riskFactors = array_map('strval', (array) ($_POST['risk_factors'] ?? []));

        if ($id === null) {
            $id = PatientRepository::create($data, $riskFactors);
            Flash::success("Patient {$mrn} created.");
        } else {
            PatientRepository::updatePatient($id, $data, $riskFactors);
            Flash::success("Patient {$mrn} updated.");
        }

        self::back('summary', ['patient_id' => $id]);
    }

    public static function deletePatient(): never
    {
        Auth::requireAdmin();

        $id      = self::patientId();
        $patient = PatientRepository::find($id);

        PatientRepository::delete($id);
        Flash::success("Patient {$patient['mrn']} was moved to Deleted Records. An administrator can restore it there.");

        self::back('patients');
    }

    // ------------------------------------------------------------ phase tables

    /**
     * Sanitisers for each one-to-one phase table. Anything not listed here is
     * never written, so a crafted POST cannot reach unexpected columns.
     */
    private static function phaseData(string $table): array
    {
        $p = $_POST;

        return match ($table) {
            'detection' => [
                'date_detected'          => Support::dateOrNull($p['date_detected'] ?? null),
                'detected_by'            => Support::nullIfBlank($p['detected_by'] ?? null),
                'referral_source'        => Support::nullIfBlank($p['referral_source'] ?? null),
                'referral_date'          => Support::dateOrNull($p['referral_date'] ?? null),
                'referral_received_date' => Support::dateOrNull($p['referral_received_date'] ?? null),
                'first_appointment_date' => Support::dateOrNull($p['first_appointment_date'] ?? null),
                'notes'                  => Support::nullIfBlank($p['notes'] ?? null),
            ],
            'diagnosis' => [
                'lesion_site'      => Support::nullIfBlank($p['lesion_site'] ?? null),
                'lesion_size_cm'   => Support::floatOrNull($p['lesion_size_cm'] ?? null),
                'appearance'       => Support::nullIfBlank($p['appearance'] ?? null),
                'pain'             => Support::nullIfBlank($p['pain'] ?? null),
                'node_involvement' => Support::nullIfBlank($p['node_involvement'] ?? null),
                'biopsy_date'      => Support::dateOrNull($p['biopsy_date'] ?? null),
                'histopath_date'   => Support::dateOrNull($p['histopath_date'] ?? null),
                'diagnosis_date'   => Support::dateOrNull($p['diagnosis_date'] ?? null),
                'histology_type'   => Support::nullIfBlank($p['histology_type'] ?? null),
                'grade'            => Support::nullIfBlank($p['grade'] ?? null),
                'doi_mm'           => Support::floatOrNull($p['doi_mm'] ?? null),
                'pni'              => Support::nullIfBlank($p['pni'] ?? null),
                'lvi'              => Support::nullIfBlank($p['lvi'] ?? null),
                'margins'          => Support::nullIfBlank($p['margins'] ?? null),
                'margin_mm'        => Support::floatOrNull($p['margin_mm'] ?? null),
                'ene'              => Support::nullIfBlank($p['ene'] ?? null),
                'report_reference' => Support::nullIfBlank($p['report_reference'] ?? null),
                'notes'            => Support::nullIfBlank($p['notes'] ?? null),
            ],
            'staging' => [
                'ct_category'        => Support::nullIfBlank($p['ct_category'] ?? null),
                'cn_category'        => Support::nullIfBlank($p['cn_category'] ?? null),
                'cm_category'        => Support::nullIfBlank($p['cm_category'] ?? null),
                'clinical_stage'     => Support::nullIfBlank($p['clinical_stage'] ?? null),
                'imaging'            => Support::toCsv((array) ($p['imaging'] ?? [])),
                'mdt_date'           => Support::dateOrNull($p['mdt_date'] ?? null),
                'mdt_recommendation' => Support::nullIfBlank($p['mdt_recommendation'] ?? null),
                'intent'             => Support::nullIfBlank($p['intent'] ?? null),
                'coordinator'        => Support::nullIfBlank($p['coordinator'] ?? null),
            ],
            'treatment_plan' => [
                'intent'             => Support::nullIfBlank($p['intent'] ?? null),
                'modalities'         => Support::toCsv((array) ($p['modalities'] ?? [])),
                'planned_start_date' => Support::dateOrNull($p['planned_start_date'] ?? null),
                'actual_start_date'  => Support::dateOrNull($p['actual_start_date'] ?? null),
                'notes'              => Support::nullIfBlank($p['notes'] ?? null),
            ],
            'surgery' => [
                'surgery_date'     => Support::dateOrNull($p['surgery_date'] ?? null),
                'procedure_name'   => Support::nullIfBlank($p['procedure_name'] ?? null),
                'surgeon'          => Support::nullIfBlank($p['surgeon'] ?? null),
                'reconstruction'   => Support::nullIfBlank($p['reconstruction'] ?? null),
                'icu_days'         => Support::intOrNull($p['icu_days'] ?? null),
                'hospital_days'    => Support::intOrNull($p['hospital_days'] ?? null),
                'complications'    => Support::nullIfBlank($p['complications'] ?? null),
                'discharge_status' => Support::nullIfBlank($p['discharge_status'] ?? null),
            ],
            'adjuvant' => [
                'indication'       => Support::nullIfBlank($p['indication'] ?? null),
                'rt_start'         => Support::dateOrNull($p['rt_start'] ?? null),
                'rt_end'           => Support::dateOrNull($p['rt_end'] ?? null),
                'rt_dose'          => Support::nullIfBlank($p['rt_dose'] ?? null),
                'rt_status'        => Support::nullIfBlank($p['rt_status'] ?? null),
                'chemo_regimen'    => Support::nullIfBlank($p['chemo_regimen'] ?? null),
                'cycles_planned'   => Support::intOrNull($p['cycles_planned'] ?? null),
                'cycles_completed' => Support::intOrNull($p['cycles_completed'] ?? null),
                'toxicity_notes'   => Support::nullIfBlank($p['toxicity_notes'] ?? null),
            ],
            'outcomes' => [
                'last_followup_date'   => Support::dateOrNull($p['last_followup_date'] ?? null),
                'date_of_death'        => Support::dateOrNull($p['date_of_death'] ?? null),
                'cause_of_death'       => Support::nullIfBlank($p['cause_of_death'] ?? null),
                'employment_status'    => Support::nullIfBlank($p['employment_status'] ?? null),
                'smoking_cessation'    => Support::nullIfBlank($p['smoking_cessation'] ?? null),
                'nutritional_recovery' => Support::nullIfBlank($p['nutritional_recovery'] ?? null),
                'social_reintegration' => Support::nullIfBlank($p['social_reintegration'] ?? null),
                'qlq_c30_score'        => Support::floatOrNull($p['qlq_c30_score'] ?? null),
                'hn35_score'           => Support::floatOrNull($p['hn35_score'] ?? null),
                'uwqol_score'          => Support::floatOrNull($p['uwqol_score'] ?? null),
                'ohip14_score'         => Support::floatOrNull($p['ohip14_score'] ?? null),
            ],
            default => throw new \InvalidArgumentException("Unknown phase: {$table}"),
        };
    }

    /** Map a phase table back to the page that edits it. */
    private const PHASE_PAGES = [
        'detection'      => 'detection',
        'diagnosis'      => 'diagnosis',
        'staging'        => 'staging',
        'treatment_plan' => 'treatment',
        'surgery'        => 'surgery',
        'adjuvant'       => 'adjuvant',
        'outcomes'       => 'outcomes',
    ];

    public static function savePhase(string $table): never
    {
        $patientId = self::patientId();
        $page      = self::PHASE_PAGES[$table] ?? 'overview';

        $data = self::phaseData($table);

        // Chronology check: dates in a care pathway must move forward.
        $errors = self::validateChronology($table, $data);
        if ($errors !== []) {
            Flash::error(implode(' ', $errors));
            self::back($page, ['patient_id' => $patientId]);
        }

        PatientRepository::savePhase($table, $patientId, $data);
        Flash::success('Record saved.');

        self::back($page, ['patient_id' => $patientId]);
    }

    /** @return array<int, string> */
    private static function validateChronology(string $table, array $data): array
    {
        $sequences = [
            'detection' => [
                ['date_detected', 'referral_date', 'Referral date cannot precede the date the lesion was detected.'],
                ['referral_date', 'referral_received_date', 'Referral received date cannot precede the referral date.'],
                ['referral_received_date', 'first_appointment_date', 'First appointment cannot precede the referral received date.'],
            ],
            'diagnosis' => [
                ['biopsy_date', 'histopath_date', 'Histopathology date cannot precede the biopsy date.'],
                ['histopath_date', 'diagnosis_date', 'Diagnosis date cannot precede the histopathology date.'],
            ],
            'adjuvant' => [
                ['rt_start', 'rt_end', 'Radiotherapy completion cannot precede its start date.'],
            ],
        ];

        $errors = [];
        foreach ($sequences[$table] ?? [] as [$earlier, $later, $message]) {
            if (!empty($data[$earlier]) && !empty($data[$later]) && $data[$later] < $data[$earlier]) {
                $errors[] = $message;
            }
        }

        if ($table === 'adjuvant'
            && $data['cycles_planned'] !== null
            && $data['cycles_completed'] !== null
            && $data['cycles_completed'] > $data['cycles_planned']) {
            $errors[] = 'Completed chemotherapy cycles cannot exceed the planned cycles.';
        }

        return $errors;
    }

    // ------------------------------------------------------------- rehab

    public static function saveRehab(): never
    {
        $patientId = self::patientId();
        $rows      = (array) ($_POST['rehab'] ?? []);

        History::track('rehab_assessments', $patientId, static function () use ($patientId, $rows): void {
            foreach ($rows as $parameter => $values) {
                if (!in_array($parameter, Vocabulary::REHAB_PARAMETERS, true)) {
                    continue;
                }

                $data = [
                    'baseline'  => Support::nullIfBlank($values['baseline'] ?? null),
                    'months_6'  => Support::nullIfBlank($values['months_6'] ?? null),
                    'months_12' => Support::nullIfBlank($values['months_12'] ?? null),
                    'service'   => Support::nullIfBlank($values['service'] ?? null),
                    'status'    => Support::nullIfBlank($values['status'] ?? null),
                ];

                // Skip parameters left entirely blank rather than storing empty rows.
                if (array_filter($data, static fn ($v) => $v !== null) === []) {
                    Database::run(
                        'DELETE FROM rehab_assessments WHERE patient_id = ? AND parameter = ?',
                        [$patientId, $parameter]
                    );
                    continue;
                }

                $existing = Database::value(
                    'SELECT id FROM rehab_assessments WHERE patient_id = ? AND parameter = ?',
                    [$patientId, $parameter]
                );

                if ($existing === null) {
                    Database::insert('rehab_assessments', $data + ['patient_id' => $patientId, 'parameter' => $parameter]);
                } else {
                    Database::update('rehab_assessments', $data, 'id', $existing);
                }
            }

        });

        Flash::success('Rehabilitation assessments saved.');
        self::back('rehab', ['patient_id' => $patientId]);
    }

    // ------------------------------------------------------- anthropometry

    public static function saveAnthropometry(): never
    {
        $patientId = self::patientId();
        $rows      = (array) ($_POST['anthro'] ?? []);

        History::track('anthropometry', $patientId, static function () use ($patientId, $rows): void {
            foreach ($rows as $timepoint => $values) {
                if (!in_array($timepoint, Vocabulary::ANTHRO_TIMEPOINTS, true)) {
                    continue;
                }

                $data = ['measured_date' => Support::dateOrNull($values['measured_date'] ?? null)];
                foreach (array_keys(Vocabulary::ANTHRO_FIELDS) as $field) {
                    $data[$field] = Support::floatOrNull($values[$field] ?? null);
                }

                // A row with no date and no measurement is removed rather than stored empty.
                if (array_filter($data, static fn ($v) => $v !== null) === []) {
                    Database::run('DELETE FROM anthropometry WHERE patient_id = ? AND timepoint = ?', [$patientId, $timepoint]);
                    continue;
                }

                $existing = Database::value('SELECT id FROM anthropometry WHERE patient_id = ? AND timepoint = ?', [$patientId, $timepoint]);
                if ($existing === null) {
                    Database::insert('anthropometry', $data + ['patient_id' => $patientId, 'timepoint' => $timepoint]);
                } else {
                    Database::update('anthropometry', $data, 'id', $existing);
                }
            }

        });

        Flash::success('Anthropometric measurements saved.');
        self::back('rehab', ['patient_id' => $patientId]);
    }

    // ------------------------------------------------------- survivorship

    public static function generateFollowups(): never
    {
        $patientId = self::patientId();
        $anchor    = Support::dateOrNull($_POST['anchor_date'] ?? null);

        if ($anchor === null) {
            Flash::error('Provide a valid anchor date (usually the treatment start or surgery date).');
            self::back('survivorship', ['patient_id' => $patientId]);
        }

        $created = History::track('followups', $patientId, static fn () => PatientRepository::generateFollowupSchedule($patientId, $anchor), [
            'note'   => 'Follow-up schedule generated from ' . $anchor,
            'action' => 'generate',
        ]);

        if ($created === 0) {
            Flash::error('Every follow-up timepoint already exists for this patient.');
        } else {
            Flash::success("{$created} follow-up timepoint(s) scheduled from " . Support::date($anchor) . '.');
        }

        self::back('survivorship', ['patient_id' => $patientId]);
    }

    public static function saveFollowup(): never
    {
        $patientId  = self::patientId();
        $followupId = Support::intOrNull($_POST['followup_id'] ?? null);

        $owner = Database::value('SELECT patient_id FROM followups WHERE id = ?', [$followupId]);
        if ($owner === null || (int) $owner !== $patientId) {
            Flash::error('That follow-up does not belong to this patient.');
            self::back('survivorship', ['patient_id' => $patientId]);
        }

        History::track('followups', $patientId, static fn () => Database::update('followups', [
            'due_date'           => Support::dateOrNull($_POST['due_date'] ?? null),
            'completed_date'     => Support::dateOrNull($_POST['completed_date'] ?? null),
            'clinical_exam'      => Support::nullIfBlank($_POST['clinical_exam'] ?? null),
            'imaging'            => Support::nullIfBlank($_POST['imaging'] ?? null),
            'recurrence_concern' => Support::nullIfBlank($_POST['recurrence_concern'] ?? null),
            'status'             => Support::nullIfBlank($_POST['status'] ?? null) ?? 'Scheduled',
        ], 'id', $followupId));
        Flash::success('Follow-up updated.');

        self::back('survivorship', ['patient_id' => $patientId]);
    }

    // --------------------------------------------------------- recurrence

    public static function addRecurrence(): never
    {
        $patientId = self::patientId();
        $type      = (string) ($_POST['recurrence_type'] ?? '');

        if (!in_array($type, Vocabulary::RECURRENCE_TYPES, true)) {
            Flash::error('Select a valid recurrence type.');
            self::back('recurrence', ['patient_id' => $patientId]);
        }

        $values = [
            'patient_id'        => $patientId,
            'recurrence_type'   => $type,
            'date_diagnosed'    => Support::dateOrNull($_POST['date_diagnosed'] ?? null),
            'site'              => Support::nullIfBlank($_POST['site'] ?? null),
            'diagnostic_method' => Support::nullIfBlank($_POST['diagnostic_method'] ?? null),
            'treatment'         => Support::nullIfBlank($_POST['treatment'] ?? null),
            'status'            => Support::nullIfBlank($_POST['status'] ?? null),
        ];
        $id = Database::insert('recurrences', $values);

        Audit::record('create', 'recurrences', $id, "patient {$patientId}", History::diff(null, array_diff_key($values, ['patient_id' => true])));
        Flash::success('Recurrence recorded.');

        self::back('recurrence', ['patient_id' => $patientId]);
    }

    public static function deleteRecurrence(): never
    {
        $patientId = self::patientId();
        $id        = Support::intOrNull($_POST['recurrence_id'] ?? null);

        $row = Database::one('SELECT * FROM recurrences WHERE id = ? AND deleted_at IS NULL', [$id]);
        if ($row === null || (int) $row['patient_id'] !== $patientId) {
            Flash::error('That recurrence does not belong to this patient.');
            self::back('recurrence', ['patient_id' => $patientId]);
        }

        // Kept, not erased: an administrator can restore it from Deleted Records.
        Database::update('recurrences', [
            'deleted_at' => date('Y-m-d H:i:s'),
            'deleted_by' => Auth::user()['username'] ?? null,
        ], 'id', $id);
        Audit::record('delete', 'recurrences', $id, "patient {$patientId} · moved to Deleted records",
            History::diff(array_diff_key($row, array_flip(['id', 'patient_id', 'deleted_at', 'deleted_by'])), null));
        Flash::success('Recurrence removed. An administrator can restore it from Deleted Records.');

        self::back('recurrence', ['patient_id' => $patientId]);
    }

    // ------------------------------------------------------------ history

    public static function restoreVersion(): never
    {
        $versionId = Support::intOrNull($_POST['version_id'] ?? null);
        $version   = $versionId === null ? null : Database::one('SELECT * FROM record_versions WHERE id = ?', [$versionId]);

        if ($version === null || PatientRepository::find((int) $version['patient_id']) === null) {
            Flash::error('That version could not be found.');
            self::back('patients');
        }

        $back = ['patient_id' => (int) $version['patient_id'], 'section' => $version['section']];

        try {
            History::restore($versionId);
            Flash::success(History::label($version['section']) . " restored to version {$version['version']}. The previous state is kept as a new version.");
        } catch (\PDOException $e) {
            // e.g. restoring an MRN that another patient now uses.
            Flash::error('That version could not be restored because it conflicts with another record (' . $e->getCode() . ').');
        }

        self::back('history', $back);
    }

    // ---------------------------------------------------- deleted records

    public static function restorePatient(): never
    {
        Auth::requireAdmin();

        $patient = PatientRepository::restore((int) ($_POST['patient_id'] ?? 0));
        if ($patient === null) {
            Flash::error('That deleted patient could not be found.');
        } else {
            Flash::success("Patient {$patient['mrn']} restored with all linked records.");
        }

        self::back('deleted');
    }

    public static function restoreRecurrence(): never
    {
        Auth::requireAdmin();

        $id  = Support::intOrNull($_POST['recurrence_id'] ?? null);
        $row = $id === null ? null : Database::one('SELECT * FROM recurrences WHERE id = ? AND deleted_at IS NOT NULL', [$id]);

        if ($row === null) {
            Flash::error('That deleted recurrence could not be found.');
        } else {
            Database::update('recurrences', ['deleted_at' => null, 'deleted_by' => null], 'id', $id);
            Audit::record('restore', 'recurrences', $id, "patient {$row['patient_id']} · restored from Deleted records");
            Flash::success('Recurrence restored.');
        }

        self::back('deleted');
    }

    // -------------------------------------------------------------- users

    public static function saveUser(): never
    {
        Auth::requireAdmin();

        $id       = Support::intOrNull($_POST['id'] ?? null);
        $username = trim((string) ($_POST['username'] ?? ''));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $role     = (string) ($_POST['role'] ?? 'viewer');
        $password = (string) ($_POST['password'] ?? '');

        $errors = [];
        if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $username)) {
            $errors[] = 'Username must be 3–64 characters (letters, digits, dot, underscore, hyphen).';
        }
        if ($fullName === '') {
            $errors[] = 'Full name is required.';
        }
        if (!in_array($role, Auth::ROLES, true)) {
            $errors[] = 'Select a valid role.';
        }
        if ($id === null && strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        }
        if ($id !== null && $password !== '' && strlen($password) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        }

        $clash = Database::one('SELECT id FROM users WHERE username = ?', [$username]);
        if ($clash && (int) $clash['id'] !== $id) {
            $errors[] = 'That username is already taken.';
        }

        if ($errors !== []) {
            Flash::error(implode(' ', $errors));
            self::back('users');
        }

        if ($id === null) {
            $newId = Database::insert('users', [
                'username'      => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'full_name'     => $fullName,
                'role'          => $role,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
            Audit::record('create', 'user', $newId, $username);
            Flash::success("User {$username} created.");
            self::back('users');
        }

        // Never let an admin strip the last admin role or lock themselves out.
        if ($role !== 'admin' && self::isLastAdmin($id)) {
            Flash::error('This is the only administrator account — its role cannot be changed.');
            self::back('users');
        }

        $data = ['username' => $username, 'full_name' => $fullName, 'role' => $role];
        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            // A password change clears any active lockout.
            $data['failed_logins'] = 0;
            $data['locked_until']  = null;
        }

        Database::update('users', $data, 'id', $id);
        Audit::record('update', 'user', $id, $username);
        Flash::success("User {$username} updated.");

        self::back('users');
    }

    public static function deleteUser(): never
    {
        Auth::requireAdmin();

        $id = Support::intOrNull($_POST['id'] ?? null);
        if ($id === null) {
            self::back('users');
        }

        if ($id === (Auth::user()['id'] ?? null)) {
            Flash::error('You cannot delete the account you are signed in with.');
            self::back('users');
        }

        if (self::isLastAdmin($id)) {
            Flash::error('The only administrator account cannot be deleted.');
            self::back('users');
        }

        $user = Database::one('SELECT username FROM users WHERE id = ?', [$id]);
        Database::run('DELETE FROM users WHERE id = ?', [$id]);
        Audit::record('delete', 'user', $id, $user['username'] ?? '');
        Flash::success('User deleted.');

        self::back('users');
    }

    private static function isLastAdmin(int $userId): bool
    {
        $user = Database::one('SELECT role FROM users WHERE id = ?', [$userId]);
        if (!$user || $user['role'] !== 'admin') {
            return false;
        }

        return (int) Database::value("SELECT COUNT(*) FROM users WHERE role = 'admin'") <= 1;
    }

    // ------------------------------------------------------------- export

    /** Stream the research dataset as CSV. */
    public static function exportCsv(array $filters): never
    {
        $rows = Metrics::rows($filters);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="oral-cancer-registry-' . date('Ymd') . '.csv"');

        $out = fopen('php://output', 'wb');

        $columns = [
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
        $derived = ['days_referral_to_consult', 'days_consult_to_biopsy', 'days_biopsy_to_histopath', 'days_diagnosis_to_mdt', 'completeness_percent'];

        // $escape must be passed explicitly: PHP 8.4 deprecates relying on the
        // default, and the notice would otherwise be written into the CSV body.
        $writeRow = static fn (array $fields) => fputcsv($out, $fields, ',', '"', '');

        $writeRow(array_merge($columns, $derived));

        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $column) {
                $line[] = $row[$column] ?? '';
            }

            $line[] = Support::daysBetween($row['referral_received_date'], $row['first_appointment_date']) ?? '';
            $line[] = Support::daysBetween($row['first_appointment_date'], $row['biopsy_date']) ?? '';
            $line[] = Support::daysBetween($row['biopsy_date'], $row['histopath_date']) ?? '';
            $line[] = Support::daysBetween($row['diagnosis_date'], $row['mdt_date']) ?? '';
            $line[] = Metrics::completenessFor($row);

            $writeRow($line);
        }

        fclose($out);

        Audit::record('export', 'registry', null, count($rows) . ' rows');
        exit;
    }
}
