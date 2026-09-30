-- SASMEC @ IIUM Oral Cancer Registry — SQLite schema.
-- The database file is created automatically by bin/migrate.php.

CREATE TABLE IF NOT EXISTS users (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  username      TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  full_name     TEXT NOT NULL,
  role          TEXT NOT NULL DEFAULT 'viewer',
  failed_logins INTEGER NOT NULL DEFAULT 0,
  locked_until  TEXT,
  created_at    TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS patients (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  mrn          TEXT NOT NULL UNIQUE,
  name         TEXT NOT NULL,
  ic_passport  TEXT,
  age          INTEGER,
  sex          TEXT,
  ethnicity    TEXT,
  occupation   TEXT,
  phone        TEXT,
  address      TEXT,
  care_status  TEXT NOT NULL DEFAULT 'Registered',
  vital_status TEXT NOT NULL DEFAULT 'Alive',
  created_at   TEXT NOT NULL,
  updated_at   TEXT NOT NULL,
  deleted_at   TEXT,
  deleted_by   TEXT
);

CREATE TABLE IF NOT EXISTS patient_risk_factors (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id INTEGER NOT NULL REFERENCES patients(id) ON DELETE CASCADE,
  factor     TEXT NOT NULL,
  UNIQUE (patient_id, factor)
);

CREATE TABLE IF NOT EXISTS detection (
  id                     INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id             INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  date_detected          TEXT,
  detected_by            TEXT,
  referral_source        TEXT,
  referral_date          TEXT,
  referral_received_date TEXT,
  first_appointment_date TEXT,
  notes                  TEXT
);

CREATE TABLE IF NOT EXISTS diagnosis (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id       INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  lesion_site      TEXT,
  lesion_size_cm   REAL,
  appearance       TEXT,
  pain             TEXT,
  node_involvement TEXT,
  biopsy_date      TEXT,
  histopath_date   TEXT,
  diagnosis_date   TEXT,
  histology_type   TEXT,
  grade            TEXT,
  doi_mm           REAL,
  pni              TEXT,
  lvi              TEXT,
  margins          TEXT,
  margin_mm        REAL,
  ene              TEXT,
  report_reference TEXT,
  notes            TEXT
);

CREATE TABLE IF NOT EXISTS staging (
  id                 INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id         INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  ct_category        TEXT,
  cn_category        TEXT,
  cm_category        TEXT,
  clinical_stage     TEXT,
  imaging            TEXT,
  mdt_date           TEXT,
  mdt_recommendation TEXT,
  intent             TEXT,
  coordinator        TEXT
);

CREATE TABLE IF NOT EXISTS treatment_plan (
  id                 INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id         INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  intent             TEXT,
  modalities         TEXT,
  planned_start_date TEXT,
  actual_start_date  TEXT,
  notes              TEXT
);

CREATE TABLE IF NOT EXISTS surgery (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id       INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  surgery_date     TEXT,
  procedure_name   TEXT,
  surgeon          TEXT,
  reconstruction   TEXT,
  icu_days         INTEGER,
  hospital_days    INTEGER,
  complications    TEXT,
  discharge_status TEXT
);

CREATE TABLE IF NOT EXISTS adjuvant (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id       INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  indication       TEXT,
  rt_start         TEXT,
  rt_end           TEXT,
  rt_dose          TEXT,
  rt_status        TEXT,
  chemo_regimen    TEXT,
  cycles_planned   INTEGER,
  cycles_completed INTEGER,
  toxicity_notes   TEXT
);

CREATE TABLE IF NOT EXISTS rehab_assessments (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id INTEGER NOT NULL REFERENCES patients(id) ON DELETE CASCADE,
  parameter  TEXT NOT NULL,
  baseline   TEXT,
  months_6   TEXT,
  months_12  TEXT,
  service    TEXT,
  status     TEXT,
  UNIQUE (patient_id, parameter)
);

CREATE TABLE IF NOT EXISTS followups (
  id                 INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id         INTEGER NOT NULL REFERENCES patients(id) ON DELETE CASCADE,
  timepoint          TEXT NOT NULL,
  due_date           TEXT,
  completed_date     TEXT,
  clinical_exam      TEXT,
  imaging            TEXT,
  recurrence_concern TEXT,
  status             TEXT NOT NULL DEFAULT 'Scheduled',
  UNIQUE (patient_id, timepoint)
);

CREATE TABLE IF NOT EXISTS anthropometry (
  id               INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id       INTEGER NOT NULL REFERENCES patients(id) ON DELETE CASCADE,
  timepoint        TEXT NOT NULL,
  measured_date    TEXT,
  mouth_opening_mm REAL,
  bizygomatic_mm   REAL,
  lower_face_mm    REAL,
  neck_circ_cm     REAL,
  submental_mm     REAL,
  weight_kg        REAL,
  height_cm        REAL,
  muac_cm          REAL,
  notes            TEXT,
  UNIQUE (patient_id, timepoint)
);

CREATE TABLE IF NOT EXISTS recurrences (
  id                INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id        INTEGER NOT NULL REFERENCES patients(id) ON DELETE CASCADE,
  recurrence_type   TEXT NOT NULL,
  date_diagnosed    TEXT,
  site              TEXT,
  diagnostic_method TEXT,
  treatment         TEXT,
  status            TEXT,
  deleted_at        TEXT,
  deleted_by        TEXT
);

CREATE TABLE IF NOT EXISTS outcomes (
  id                   INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id           INTEGER NOT NULL UNIQUE REFERENCES patients(id) ON DELETE CASCADE,
  last_followup_date   TEXT,
  date_of_death        TEXT,
  cause_of_death       TEXT,
  employment_status    TEXT,
  smoking_cessation    TEXT,
  nutritional_recovery TEXT,
  social_reintegration TEXT,
  qlq_c30_score        REAL,
  hn35_score           REAL,
  uwqol_score          REAL,
  ohip14_score         REAL
);

CREATE TABLE IF NOT EXISTS audit_log (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER,
  username   TEXT,
  action     TEXT NOT NULL,
  entity     TEXT NOT NULL,
  entity_id  INTEGER,
  details    TEXT,
  changes    TEXT,
  ip_address TEXT,
  created_at TEXT NOT NULL
);

-- Every saved state of a patient's record, one section at a time, so earlier
-- values can be viewed and restored. data is a JSON snapshot (NULL = no record).
CREATE TABLE IF NOT EXISTS record_versions (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  patient_id INTEGER NOT NULL,
  section    TEXT NOT NULL,
  version    INTEGER NOT NULL,
  data       TEXT,
  note       TEXT,
  user_id    INTEGER,
  username   TEXT,
  created_at TEXT NOT NULL
);

-- patients.mrn and users.username are already indexed by their UNIQUE constraints.
CREATE INDEX IF NOT EXISTS idx_diagnosis_date ON diagnosis (diagnosis_date);
CREATE INDEX IF NOT EXISTS idx_followups_due ON followups (due_date);
CREATE INDEX IF NOT EXISTS idx_audit_created ON audit_log (created_at);
CREATE INDEX IF NOT EXISTS idx_versions_record ON record_versions (patient_id, section, version);
