<?php

/**
 * Populate the registry with a realistic demonstration cohort so the dashboard
 * has something to compute. Safe to re-run: it clears patient data first, but
 * never touches the users table.
 *
 * Usage:  php bin/seed.php [--patients=40]
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script must be run from the command line.\n");
}

require __DIR__ . '/../src/bootstrap.php';

use Registry\Database;
use Registry\PatientRepository;
use Registry\Vocabulary;

$count = 40;
foreach ($argv as $arg) {
    if (preg_match('/^--patients=(\d+)$/', $arg, $m)) {
        $count = max(1, (int) $m[1]);
    }
}

mt_srand(20260710); // deterministic cohort

/** Pick a random element. */
function pick(array $items): mixed
{
    return $items[array_rand($items)];
}

/** Pick with weights: ['a' => 3, 'b' => 1]. */
function weighted(array $weights): string
{
    $total = array_sum($weights);
    $roll  = mt_rand(1, $total);
    foreach ($weights as $key => $weight) {
        $roll -= $weight;
        if ($roll <= 0) {
            return (string) $key;
        }
    }

    return (string) array_key_first($weights);
}

function addDays(string $date, int $min, int $max): string
{
    return date('Y-m-d', strtotime($date . ' +' . mt_rand($min, $max) . ' days'));
}

/** Never let a generated date land in the future. */
function capToday(string $date): string
{
    $today = date('Y-m-d');

    return $date > $today ? $today : $date;
}

echo "Clearing existing patient data...\n";

Database::transaction(static function (): void {
    // patients cascades to every child table.
    Database::run('DELETE FROM patients');
    Database::run("DELETE FROM audit_log WHERE entity <> 'user'");
});

// Seed a clinician and a viewer alongside the admin created by migrate.php.
$demoUsers = [
    ['clinician', 'Dr. Clinical User', 'clinician'],
    ['viewer', 'Registry Viewer', 'viewer'],
];

foreach ($demoUsers as [$username, $fullName, $role]) {
    $exists = Database::value('SELECT id FROM users WHERE username = ?', [$username]);
    if ($exists === null) {
        Database::insert('users', [
            'username'      => $username,
            'password_hash' => password_hash($username . '123', PASSWORD_DEFAULT),
            'full_name'     => $fullName,
            'role'          => $role,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
        echo "Created demo user '{$username}' (password: {$username}123)\n";
    }
}

echo "Seeding {$count} patients...\n";

$surgeons = ['Prof. Dr. Rahman', 'Dr. Lim W.K.', 'Dr. Nurul Aina', 'Dr. Chandran'];
$firstNames = ['Ahmad', 'Siti', 'Wei Ming', 'Kumar', 'Fatimah', 'Lee', 'Muthu', 'Aisyah', 'Zainal', 'Mei Ling', 'Ravi', 'Noraini'];
$lastNames  = ['bin Abdullah', 'binti Hassan', 'Tan', 'Subramaniam', 'Wong', 'Ibrahim', 'Pillai', 'Yusof'];

$created = 0;

for ($i = 1; $i <= $count; $i++) {
    // Spread diagnoses across 2023–2026 so survival and year filters have data.
    $year = weighted(['2023' => 2, '2024' => 3, '2025' => 4, '2026' => 5]);
    $mrn  = sprintf('OC-%s-%03d', $year, $i);

    // --- Care pathway dates -------------------------------------------------
    // Most intervals land inside target, with a realistic tail of breaches.
    $detected  = date('Y-m-d', mt_rand(strtotime("{$year}-01-05"), strtotime("{$year}-11-20")));
    $referral  = addDays($detected, 3, 20);
    $received  = addDays($referral, 1, 4);
    $consult   = addDays($received, 4, 17);      // target <14
    $biopsy    = addDays($consult, 1, 10);       // target <7
    $histopath = addDays($biopsy, 5, 17);        // target <14
    $diagnosis = addDays($histopath, 0, 2);

    // Every 12th patient is still waiting on a biopsy result, so the
    // "Awaiting biopsy" lane and the overdue-biopsy alert always have data.
    $preBiopsy = $i % 12 === 0;

    // ~15% of the remainder have not reached MDT yet.
    $hasMdt = !$preBiopsy && mt_rand(1, 100) > 12;
    $mdt    = $hasMdt ? addDays($diagnosis, 4, 20) : null;

    $hasTreatment = $hasMdt && mt_rand(1, 100) > 12;
    $treatStart   = $hasTreatment ? addDays($mdt, 8, 40) : null;

    $stage  = weighted(['I' => 30, 'II' => 22, 'III' => 24, 'IVA' => 16, 'IVB' => 5, 'IVC' => 3]);
    $site   = weighted([
        'Lateral tongue' => 26, 'Buccal mucosa' => 22, 'Floor of mouth' => 15,
        'Lower alveolus' => 12, 'Anterior tongue' => 8, 'Hard palate' => 5,
        'Soft palate' => 4, 'Retromolar trigone' => 4, 'Lip' => 4,
    ]);

    $isAdvanced = in_array($stage, ['III', 'IVA', 'IVB', 'IVC'], true);

    // --- Patient ------------------------------------------------------------
    $careStatus = match (true) {
        $preBiopsy      => 'Awaiting biopsy',
        !$hasMdt        => 'MDT pending',
        !$hasTreatment  => weighted(['Treatment due' => 2, 'Surgery planned' => 2]),
        default         => weighted(['Surveillance' => 6, 'Adjuvant therapy' => 2, 'Recurrence' => 1, 'Palliative' => 1]),
    };

    // Mortality tracks stage, not care status: long-term survivors can still die.
    $died = $hasTreatment && mt_rand(1, 100) <= ($isAdvanced ? 22 : 6);
    $lost = !$died && mt_rand(1, 100) <= 5;

    $patientId = PatientRepository::create(
        [
            'mrn'          => $mrn,
            'name'         => pick($firstNames) . ' ' . pick($lastNames),
            'ic_passport'  => sprintf('%06d-%02d-%04d', mt_rand(450101, 751231), mt_rand(1, 14), mt_rand(1000, 9999)),
            'age'          => mt_rand(38, 79),
            'sex'          => weighted(['Male' => 6, 'Female' => 4]),
            'ethnicity'    => weighted(['Malay' => 5, 'Chinese' => 3, 'Indian' => 3, 'Non-citizen' => 1, 'Other' => 1]),
            'occupation'   => pick(['Retired', 'Farmer', 'Driver', 'Teacher', 'Labourer', 'Homemaker', 'Trader']),
            'phone'        => '01' . mt_rand(1, 9) . '-' . mt_rand(1000000, 9999999),
            'address'      => pick(['Kuantan, Pahang', 'Kuala Lumpur', 'Temerloh, Pahang', 'Gambang, Pahang', 'Pekan, Pahang']),
            'care_status'  => $died ? 'Deceased' : $careStatus,
            'vital_status' => $died ? 'Deceased' : ($lost ? 'Lost to follow-up' : 'Alive'),
        ],
        array_values(array_filter([
            mt_rand(1, 100) <= 62 ? 'Smoking' : null,
            mt_rand(1, 100) <= 34 ? 'Betel quid' : null,
            mt_rand(1, 100) <= 20 ? 'Smokeless tobacco' : null,
            mt_rand(1, 100) <= 38 ? 'Alcohol' : null,
            mt_rand(1, 100) <= 12 ? 'HPV positive' : null,
            mt_rand(1, 100) <= 18 ? 'Previous OPMD' : null,
            mt_rand(1, 100) <= 9 ? 'Family history' : null,
        ]))
    );

    // --- Phase 1: detection & referral --------------------------------------
    Database::insert('detection', [
        'patient_id'             => $patientId,
        'date_detected'          => $detected,
        'detected_by'            => weighted(['General dental practitioner' => 4, 'Medical officer' => 3, 'Self' => 2, 'Specialist' => 2, 'Screening programme' => 1]),
        'referral_source'        => pick(Vocabulary::REFERRAL_SOURCE),
        'referral_date'          => $referral,
        'referral_received_date' => $received,
        'first_appointment_date' => $consult,
    ]);

    // --- Phase 2: diagnostic pathway ----------------------------------------
    $margins = $hasTreatment
        ? weighted(['Clear' => 70, 'Close' => 20, 'Positive' => 10])
        : null;

    Database::insert('diagnosis', [
        'patient_id'       => $patientId,
        'lesion_site'      => $site,
        'lesion_size_cm'   => round(mt_rand(8, 55) / 10, 1),
        'appearance'       => pick(Vocabulary::APPEARANCE),
        'pain'             => weighted(['Present' => 3, 'Absent' => 2]),
        'node_involvement' => $isAdvanced ? weighted(['Clinically palpable' => 3, 'Fixed nodes' => 1]) : 'Not palpable',
        // Patients still awaiting a biopsy result have only the clinical assessment.
        'biopsy_date'      => $preBiopsy ? null : $biopsy,
        'histopath_date'   => $preBiopsy ? null : $histopath,
        'diagnosis_date'   => $preBiopsy ? null : $diagnosis,
        'histology_type'   => $preBiopsy ? null : weighted(['Squamous cell carcinoma' => 88, 'Verrucous carcinoma' => 5, 'Salivary gland malignancy' => 4, 'Sarcoma' => 2, 'Other malignancy' => 1]),
        'grade'            => $preBiopsy ? null : weighted(['Well differentiated' => 3, 'Moderately differentiated' => 5, 'Poorly differentiated' => 2]),
        'doi_mm'           => $preBiopsy ? null : round(mt_rand(15, 180) / 10, 1),
        'pni'              => $preBiopsy ? null : weighted(['Absent' => 6, 'Present' => 3, 'Not reported' => 1]),
        'lvi'              => $preBiopsy ? null : weighted(['Absent' => 7, 'Present' => 2, 'Not reported' => 1]),
        'margins'          => $margins,
        'margin_mm'        => $margins ? round(mt_rand(1, 90) / 10, 1) : null,
        'ene'              => $preBiopsy ? null : ($isAdvanced ? weighted(['Present' => 3, 'Absent' => 6, 'Not reported' => 1]) : 'Absent'),
    ]);

    // --- Phase 3: staging & MDT ---------------------------------------------
    Database::insert('staging', [
        'patient_id'         => $patientId,
        'ct_category'        => $preBiopsy ? null : match ($stage) { 'I' => 'T1', 'II' => 'T2', 'III' => 'T3', default => pick(['T4a', 'T4b']) },
        'cn_category'        => $preBiopsy ? null : ($isAdvanced ? pick(['N1', 'N2a', 'N2b', 'N2c']) : 'N0'),
        'cm_category'        => $preBiopsy ? null : ($stage === 'IVC' ? 'M1' : 'M0'),
        'clinical_stage'     => $preBiopsy ? null : $stage,
        'imaging'            => \Registry\Support::toCsv(array_slice(Vocabulary::IMAGING, 0, mt_rand(2, 4))),
        'mdt_date'           => $mdt,
        'mdt_recommendation' => $hasMdt
            ? ($isAdvanced ? 'Surgery with neck dissection followed by adjuvant radiotherapy' : 'Wide local excision with clear margins')
            : null,
        'intent'             => $hasMdt ? ($stage === 'IVC' ? 'Palliative' : 'Curative') : null,
        'coordinator'        => 'MDT Coordinator',
    ]);

    if (!$hasMdt) {
        $created++;
        continue; // pathway stops here for these patients
    }

    // --- Phase 4: treatment planning ----------------------------------------
    $modalities = $isAdvanced ? ['Surgery', 'Radiotherapy'] : ['Surgery'];
    if ($stage === 'IVC') {
        $modalities = ['Chemotherapy', 'Radiotherapy'];
    }
    if ($isAdvanced && mt_rand(1, 100) > 60) {
        $modalities[] = 'Chemotherapy';
    }

    Database::insert('treatment_plan', [
        'patient_id'         => $patientId,
        'intent'             => $stage === 'IVC' ? 'Palliative' : 'Curative',
        'modalities'         => \Registry\Support::toCsv($modalities),
        'planned_start_date' => $hasTreatment ? $treatStart : addDays($mdt, 10, 35),
        'actual_start_date'  => $treatStart,
    ]);

    if (!$hasTreatment) {
        $created++;
        continue;
    }

    // --- Phase 5: surgery ----------------------------------------------------
    $hadSurgery = in_array('Surgery', $modalities, true);
    if ($hadSurgery) {
        $recon = $isAdvanced
            ? pick(['Fibula free flap', 'Radial forearm free flap', 'ALT free flap', 'Regional flap'])
            : pick(['Primary closure', 'Local flap']);

        $complication = mt_rand(1, 100) <= 22
            ? pick(['Wound infection', 'Flap congestion', 'Orocutaneous fistula', 'Chest infection'])
            : 'None';

        Database::insert('surgery', [
            'patient_id'       => $patientId,
            'surgery_date'     => $treatStart,
            'procedure_name'   => $isAdvanced
                ? pick(['Composite resection + neck dissection', 'Mandibulectomy + neck dissection', 'Hemiglossectomy + neck dissection'])
                : pick(['Wide local excision', 'Partial glossectomy', 'Marginal mandibulectomy']),
            'surgeon'          => pick($surgeons),
            'reconstruction'   => $recon,
            'icu_days'         => $isAdvanced ? mt_rand(1, 4) : 0,
            'hospital_days'    => $isAdvanced ? mt_rand(7, 21) : mt_rand(2, 6),
            'complications'    => $complication,
            'discharge_status' => $died ? pick(['Discharged', 'Died in hospital']) : 'Discharged',
        ]);
    }

    // --- Phase 6: adjuvant therapy ------------------------------------------
    $needsAdjuvant = $isAdvanced || $margins === 'Positive' || $margins === 'Close';
    if ($needsAdjuvant) {
        $rtStart    = addDays($treatStart, 30, 60);
        $rtDone     = mt_rand(1, 100) > 20;
        $chemoGiven = in_array('Chemotherapy', $modalities, true);

        Database::insert('adjuvant', [
            'patient_id'       => $patientId,
            'indication'       => $margins === 'Positive' ? 'Positive margin' : ($isAdvanced ? 'Advanced stage / nodal disease' : 'Close margin'),
            'rt_start'         => $rtStart,
            'rt_end'           => $rtDone ? addDays($rtStart, 38, 48) : null,
            'rt_dose'          => $margins === 'Positive' ? '66 Gy / 33 fractions' : '60 Gy / 30 fractions',
            'rt_status'        => $rtDone ? 'Completed' : pick(['Ongoing', 'Planned', 'Delayed']),
            'chemo_regimen'    => $chemoGiven ? 'Cisplatin-based' : null,
            'cycles_planned'   => $chemoGiven ? 6 : null,
            'cycles_completed' => $chemoGiven ? mt_rand(3, 6) : null,
            'toxicity_notes'   => $chemoGiven ? pick(['Grade 2 mucositis', 'Mild nephrotoxicity', 'Haematological toxicity', 'None significant']) : null,
        ]);
    }

    // --- Phase 7: rehabilitation --------------------------------------------
    if ($hadSurgery && mt_rand(1, 100) > 25) {
        $rehab = [
            ['Speech', 'Clear', pick(['Mild dysarthria', 'Clear']), pick(['Clear', 'Mild dysarthria', '']), 'Speech therapy'],
            ['Swallowing', 'Normal', pick(['Soft diet', 'Normal']), pick(['Normal', 'Soft diet', '']), 'Speech/swallow team'],
            ['Mouth opening', mt_rand(35, 45) . ' mm', mt_rand(25, 40) . ' mm', '', 'Dental/rehab'],
            ['Diet consistency', 'Normal', pick(['Soft diet', 'Normal']), '', 'Dietitian'],
            ['Weight / BMI', mt_rand(55, 78) . ' kg', mt_rand(50, 72) . ' kg', '', 'Dietitian'],
        ];

        foreach ($rehab as [$param, $base, $m6, $m12, $service]) {
            Database::insert('rehab_assessments', [
                'patient_id' => $patientId,
                'parameter'  => $param,
                'baseline'   => $base,
                'months_6'   => $m6,
                'months_12'  => $m12 ?: null,
                'service'    => $service,
                'status'     => $m12 ? 'Completed' : 'Due',
            ]);
        }

        // Serial face & neck anthropometry. Mouth opening dips post-op (trismus)
        // then partly recovers; weight drops then rebounds; neck swells briefly.
        $height   = mt_rand(150, 178);
        $baseMO   = mt_rand(38, 47);        // pre-op interincisal opening
        $baseWt   = mt_rand(55, 80);
        $baseNeck = mt_rand(34, 40);
        $baseMuac = mt_rand(24, 30);
        $baseBizy = mt_rand(125, 142);
        $baseFace = mt_rand(60, 72);
        $baseSub  = mt_rand(8, 13);

        // [timepoint, day offset from surgery, mouth mult, weight delta, neck delta, submental delta]
        $visits = [
            ['Pre-op',    -mt_rand(2, 10), 1.00,  0,               0,             0],
            ['Post-op',    mt_rand(12, 18), 0.62, -mt_rand(3, 6),  mt_rand(1, 3),  mt_rand(2, 5)],
            ['3 months',   92,             0.78, -mt_rand(2, 4),  mt_rand(0, 1),  mt_rand(1, 3)],
            ['6 months',   183,            0.88, -mt_rand(0, 2),  0,             mt_rand(0, 1)],
        ];
        if ($year <= '2024') {
            $visits[] = ['12 months', 365, 0.94, mt_rand(0, 3), 0, 0];
        }

        foreach ($visits as [$tp, $off, $moMult, $wtD, $neckD, $subD]) {
            $when = capToday(date('Y-m-d', strtotime($treatStart . " +{$off} days")));
            Database::insert('anthropometry', [
                'patient_id'       => $patientId,
                'timepoint'        => $tp,
                'measured_date'    => $when,
                'mouth_opening_mm' => round($baseMO * $moMult, 1),
                'bizygomatic_mm'   => $baseBizy,
                'lower_face_mm'    => $baseFace,
                'neck_circ_cm'     => $baseNeck + $neckD,
                'submental_mm'     => $baseSub + $subD,
                'weight_kg'        => max(40, $baseWt + $wtD),
                'height_cm'        => $height,
                'muac_cm'          => round(max(18, $baseMuac + $wtD * 0.3), 1),
            ]);
        }
    }

    // --- Phase 8: survivorship follow-up ------------------------------------
    PatientRepository::generateFollowupSchedule($patientId, $treatStart);

    // Mark past timepoints as attended (or missed).
    $followups = Database::all('SELECT * FROM followups WHERE patient_id = ?', [$patientId]);
    foreach ($followups as $followup) {
        if ($followup['due_date'] >= date('Y-m-d')) {
            continue;
        }

        if (mt_rand(1, 100) <= 87) {
            Database::update('followups', [
                'completed_date'     => addDays($followup['due_date'], 0, 6),
                'clinical_exam'      => 'Performed',
                'imaging'            => mt_rand(1, 100) > 60 ? pick(['CT', 'MRI', 'Not indicated']) : 'Not indicated',
                'recurrence_concern' => 'None',
                'status'             => 'Completed',
            ], 'id', $followup['id']);
        } else {
            Database::update('followups', ['status' => 'Missed'], 'id', $followup['id']);
        }
    }

    // --- Phase 9: recurrence -------------------------------------------------
    $recurrenceChance = $isAdvanced ? 26 : 9;
    if (mt_rand(1, 100) <= $recurrenceChance) {
        $type = weighted(['Local' => 5, 'Regional' => 3, 'Distant' => 2]);
        Database::insert('recurrences', [
            'patient_id'        => $patientId,
            'recurrence_type'   => $type,
            'date_diagnosed'    => addDays($treatStart, 180, 900),
            'site'              => match ($type) {
                'Local'    => pick(['Primary site', 'Flap margin', 'Surgical bed']),
                'Regional' => pick(['Level I neck', 'Level II neck', 'Level III neck']),
                default    => pick(['Lung', 'Bone', 'Liver']),
            },
            'diagnostic_method' => pick(Vocabulary::DIAGNOSTIC_METHODS),
            'treatment'         => $type === 'Distant' ? 'Palliative systemic therapy' : 'Salvage surgery',
            'status'            => pick(['Active', 'Under treatment', 'Controlled']),
        ]);
    }

    // --- Phase 10: outcomes ---------------------------------------------------
    Database::insert('outcomes', [
        'patient_id'           => $patientId,
        'last_followup_date'   => capToday(addDays($treatStart, 120, 800)),
        // Deaths spread from shortly after treatment onward, so 1-year survival
        // is a real number rather than a rounding artefact.
        'date_of_death'        => $died ? capToday(addDays($treatStart, 20, 780)) : null,
        'cause_of_death'       => $died ? pick(['Disease progression', 'Second primary', 'Non-cancer cause']) : null,
        'employment_status'    => weighted(['Achieved' => 6, 'Partial' => 2, 'Not achieved' => 2]),
        'smoking_cessation'    => weighted(['Achieved' => 7, 'Partial' => 2, 'Not achieved' => 1]),
        'nutritional_recovery' => weighted(['Achieved' => 6, 'Partial' => 3, 'Not achieved' => 1]),
        'social_reintegration' => weighted(['Achieved' => 5, 'Partial' => 3, 'Not achieved' => 2]),
        'qlq_c30_score'        => mt_rand(500, 900) / 10,
        'hn35_score'           => mt_rand(400, 850) / 10,
        'uwqol_score'          => mt_rand(550, 950) / 10,
        'ohip14_score'         => mt_rand(300, 800) / 10,
    ]);

    $created++;
}

echo "Seeded {$created} patients.\n";
echo "Patients:    " . Database::value('SELECT COUNT(*) FROM patients') . "\n";
echo "Follow-ups:  " . Database::value('SELECT COUNT(*) FROM followups') . "\n";
echo "Recurrences: " . Database::value('SELECT COUNT(*) FROM recurrences') . "\n";
