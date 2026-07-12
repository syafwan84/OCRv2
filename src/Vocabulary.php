<?php

namespace Registry;

/**
 * Controlled vocabularies for registry fields. Keeping them in one place keeps
 * the data clean enough for audit, export and later prediction modelling.
 */
final class Vocabulary
{
    public const RISK_FACTORS = [
        'Smoking',
        'Smokeless tobacco',
        'Betel quid',
        'Alcohol',
        'HPV positive',
        'Previous OPMD',
        'Family history',
    ];

    public const SEX = ['Male', 'Female'];

    public const ETHNICITY = ['Malay', 'Chinese', 'Indian', 'Bumiputera Sabah/Sarawak', 'Non-citizen', 'Other'];

    public const CARE_STATUS = [
        'Registered',
        'Awaiting biopsy',
        'MDT pending',
        'Treatment due',
        'Surgery planned',
        'Adjuvant therapy',
        'Surveillance',
        'Recurrence',
        'Palliative',
        'Deceased',
    ];

    public const VITAL_STATUS = ['Alive', 'Deceased', 'Lost to follow-up'];

    public const DETECTED_BY = ['Self', 'General dental practitioner', 'Medical officer', 'Specialist', 'Screening programme'];

    public const REFERRAL_SOURCE = ['Klinik Kesihatan', 'Private clinic', 'Hospital', 'Internal department', 'Self-referral'];

    public const TUMOUR_SITES = [
        'Lateral tongue',
        'Anterior tongue',
        'Buccal mucosa',
        'Floor of mouth',
        'Lower alveolus',
        'Upper alveolus',
        'Hard palate',
        'Soft palate',
        'Retromolar trigone',
        'Lip',
        'Other',
    ];

    public const APPEARANCE = ['Ulcerative', 'Ulceroproliferative', 'Proliferative', 'Infiltrative', 'Leukoplakic', 'Erythroplakic'];

    public const PRESENCE = ['Present', 'Absent', 'Not reported'];

    public const NODE_INVOLVEMENT = ['Not palpable', 'Clinically palpable', 'Fixed nodes'];

    public const HISTOLOGY_TYPES = [
        'Squamous cell carcinoma',
        'Verrucous carcinoma',
        'Salivary gland malignancy',
        'Sarcoma',
        'Lymphoma',
        'Other malignancy',
    ];

    public const GRADES = ['Well differentiated', 'Moderately differentiated', 'Poorly differentiated', 'Not reported'];

    public const MARGINS = ['Clear', 'Close', 'Positive', 'Not reported'];

    public const T_CATEGORIES = ['Tis', 'T1', 'T2', 'T3', 'T4a', 'T4b', 'TX'];
    public const N_CATEGORIES = ['N0', 'N1', 'N2a', 'N2b', 'N2c', 'N3a', 'N3b', 'NX'];
    public const M_CATEGORIES = ['M0', 'M1', 'MX'];
    public const STAGES       = ['0', 'I', 'II', 'III', 'IVA', 'IVB', 'IVC'];

    public const IMAGING = ['CT', 'MRI', 'PET-CT', 'Ultrasound', 'Chest imaging', 'OPG'];

    public const TREATMENT_INTENT = ['Curative', 'Palliative', 'Best supportive care', 'Clinical trial'];

    public const MODALITIES = ['Surgery', 'Radiotherapy', 'Chemotherapy', 'Immunotherapy'];

    public const RECONSTRUCTION = [
        'Primary closure',
        'Local flap',
        'Regional flap',
        'Fibula free flap',
        'Radial forearm free flap',
        'ALT free flap',
        'None',
    ];

    public const DISCHARGE_STATUS = ['Discharged', 'Discharged with review', 'Transferred', 'Inpatient', 'Died in hospital'];

    public const RT_STATUS = ['Not indicated', 'Planned', 'Ongoing', 'Completed', 'Delayed', 'Abandoned'];

    public const REHAB_PARAMETERS = [
        'Speech',
        'Swallowing',
        'Mouth opening',
        'Diet consistency',
        'Weight / BMI',
        'Feeding tube duration',
    ];

    /** Follow-up timepoints in months; 0.5 months stands in for the 2-week visit. */
    public const FOLLOWUP_TIMEPOINTS = [
        '2 weeks'  => 0.5,
        '6 weeks'  => 1.5,
        '3 months' => 3,
        '6 months' => 6,
        '12 months' => 12,
        '18 months' => 18,
        '24 months' => 24,
        '36 months' => 36,
        '48 months' => 48,
        '60 months' => 60,
    ];

    public const FOLLOWUP_STATUS = ['Scheduled', 'Booked', 'Due', 'Completed', 'Missed', 'Urgent'];

    /** Timepoints for serial anthropometric measurement (pre-op onward). */
    public const ANTHRO_TIMEPOINTS = ['Pre-op', 'Post-op', '3 months', '6 months', '12 months', '24 months'];

    /**
     * Face & neck anthropometry fields: column => [label, unit].
     * BMI is derived from weight and height, not stored.
     */
    public const ANTHRO_FIELDS = [
        'mouth_opening_mm' => ['Mouth opening (interincisal)', 'mm'],
        'bizygomatic_mm'   => ['Bizygomatic width', 'mm'],
        'lower_face_mm'    => ['Lower facial height', 'mm'],
        'neck_circ_cm'     => ['Neck circumference', 'cm'],
        'submental_mm'     => ['Submental thickness', 'mm'],
        'weight_kg'        => ['Weight', 'kg'],
        'height_cm'        => ['Height', 'cm'],
        'muac_cm'          => ['Mid-upper-arm circumference', 'cm'],
    ];

    public const RECURRENCE_TYPES = ['Local', 'Regional', 'Distant'];

    public const DIAGNOSTIC_METHODS = ['Clinical examination', 'Biopsy', 'US-guided FNAC', 'CT', 'MRI', 'PET-CT'];

    public const FUNCTION_STATUS = ['Achieved', 'Partial', 'Not achieved', 'Not assessed'];

    /**
     * Care-pathway interval targets, in days. These drive the MSQH quality board.
     * Key => [label, target days, owner].
     */
    public const QUALITY_TARGETS = [
        'referral_to_consult' => ['Referral received to first specialist consultation', 14, 'Oral Maxillofacial Surgery clinic'],
        'consult_to_biopsy'   => ['First consultation to biopsy', 7, 'Clinical team'],
        'biopsy_to_histopath' => ['Biopsy to histopathology result', 14, 'Pathology'],
        'diagnosis_to_mdt'    => ['Diagnosis confirmation to MDT discussion', 14, 'MDT coordinator'],
        'mdt_to_treatment'    => ['MDT recommendation to treatment initiation', 30, 'Surgery / Oncology'],
    ];
}
