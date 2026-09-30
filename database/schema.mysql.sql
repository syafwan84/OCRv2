-- SASMEC @ IIUM Oral Cancer Registry — MySQL / MariaDB schema.
-- Create the database first, e.g.
--   CREATE DATABASE sasmec_registry CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(64)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  role          VARCHAR(20)  NOT NULL DEFAULT 'viewer',
  failed_logins INT          NOT NULL DEFAULT 0,
  locked_until  DATETIME     NULL,
  created_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS patients (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  mrn          VARCHAR(32)  NOT NULL UNIQUE,
  name         VARCHAR(120) NOT NULL,
  ic_passport  VARCHAR(64)  NULL,
  age          INT          NULL,
  sex          VARCHAR(10)  NULL,
  ethnicity    VARCHAR(40)  NULL,
  occupation   VARCHAR(80)  NULL,
  phone        VARCHAR(40)  NULL,
  address      TEXT         NULL,
  care_status  VARCHAR(40)  NOT NULL DEFAULT 'Registered',
  vital_status VARCHAR(20)  NOT NULL DEFAULT 'Alive',
  created_at   DATETIME     NOT NULL,
  updated_at   DATETIME     NOT NULL,
  deleted_at   DATETIME     NULL,
  deleted_by   VARCHAR(64)  NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS patient_risk_factors (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT         NOT NULL,
  factor     VARCHAR(40) NOT NULL,
  UNIQUE KEY uq_patient_factor (patient_id, factor),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS detection (
  id                     INT AUTO_INCREMENT PRIMARY KEY,
  patient_id             INT NOT NULL UNIQUE,
  date_detected          DATE NULL,
  detected_by            VARCHAR(60) NULL,
  referral_source        VARCHAR(80) NULL,
  referral_date          DATE NULL,
  referral_received_date DATE NULL,
  first_appointment_date DATE NULL,
  notes                  TEXT NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS diagnosis (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  patient_id        INT NOT NULL UNIQUE,
  lesion_site       VARCHAR(80) NULL,
  lesion_size_cm    DECIMAL(5,2) NULL,
  appearance        VARCHAR(60) NULL,
  pain              VARCHAR(20) NULL,
  node_involvement  VARCHAR(40) NULL,
  biopsy_date       DATE NULL,
  histopath_date    DATE NULL,
  diagnosis_date    DATE NULL,
  histology_type    VARCHAR(60) NULL,
  grade             VARCHAR(40) NULL,
  doi_mm            DECIMAL(5,2) NULL,
  pni               VARCHAR(20) NULL,
  lvi               VARCHAR(20) NULL,
  margins           VARCHAR(20) NULL,
  margin_mm         DECIMAL(5,2) NULL,
  ene               VARCHAR(20) NULL,
  report_reference  VARCHAR(255) NULL,
  notes             TEXT NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staging (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  patient_id          INT NOT NULL UNIQUE,
  ct_category         VARCHAR(10) NULL,
  cn_category         VARCHAR(10) NULL,
  cm_category         VARCHAR(10) NULL,
  clinical_stage      VARCHAR(10) NULL,
  imaging             VARCHAR(255) NULL,
  mdt_date            DATE NULL,
  mdt_recommendation  TEXT NULL,
  intent              VARCHAR(40) NULL,
  coordinator         VARCHAR(80) NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS treatment_plan (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  patient_id          INT NOT NULL UNIQUE,
  intent              VARCHAR(40) NULL,
  modalities          VARCHAR(255) NULL,
  planned_start_date  DATE NULL,
  actual_start_date   DATE NULL,
  notes               TEXT NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS surgery (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  patient_id       INT NOT NULL UNIQUE,
  surgery_date     DATE NULL,
  procedure_name   VARCHAR(160) NULL,
  surgeon          VARCHAR(120) NULL,
  reconstruction   VARCHAR(120) NULL,
  icu_days         INT NULL,
  hospital_days    INT NULL,
  complications    VARCHAR(255) NULL,
  discharge_status VARCHAR(40) NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS adjuvant (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  patient_id       INT NOT NULL UNIQUE,
  indication       VARCHAR(160) NULL,
  rt_start         DATE NULL,
  rt_end           DATE NULL,
  rt_dose          VARCHAR(40) NULL,
  rt_status        VARCHAR(40) NULL,
  chemo_regimen    VARCHAR(80) NULL,
  cycles_planned   INT NULL,
  cycles_completed INT NULL,
  toxicity_notes   TEXT NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rehab_assessments (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  patient_id  INT NOT NULL,
  parameter   VARCHAR(60) NOT NULL,
  baseline    VARCHAR(80) NULL,
  months_6    VARCHAR(80) NULL,
  months_12   VARCHAR(80) NULL,
  service     VARCHAR(80) NULL,
  status      VARCHAR(40) NULL,
  UNIQUE KEY uq_patient_parameter (patient_id, parameter),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS followups (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  patient_id         INT NOT NULL,
  timepoint          VARCHAR(20) NOT NULL,
  due_date           DATE NULL,
  completed_date     DATE NULL,
  clinical_exam      VARCHAR(60) NULL,
  imaging            VARCHAR(60) NULL,
  recurrence_concern VARCHAR(160) NULL,
  status             VARCHAR(30) NOT NULL DEFAULT 'Scheduled',
  UNIQUE KEY uq_patient_timepoint (patient_id, timepoint),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS anthropometry (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  patient_id       INT NOT NULL,
  timepoint        VARCHAR(20) NOT NULL,
  measured_date    DATE NULL,
  mouth_opening_mm DECIMAL(5,1) NULL,
  bizygomatic_mm   DECIMAL(5,1) NULL,
  lower_face_mm    DECIMAL(5,1) NULL,
  neck_circ_cm     DECIMAL(5,1) NULL,
  submental_mm     DECIMAL(5,1) NULL,
  weight_kg        DECIMAL(5,1) NULL,
  height_cm        DECIMAL(5,1) NULL,
  muac_cm          DECIMAL(5,1) NULL,
  notes            TEXT NULL,
  UNIQUE KEY uq_patient_timepoint_anthro (patient_id, timepoint),
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS recurrences (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  patient_id        INT NOT NULL,
  recurrence_type   VARCHAR(20) NOT NULL,
  date_diagnosed    DATE NULL,
  site              VARCHAR(120) NULL,
  diagnostic_method VARCHAR(80) NULL,
  treatment         VARCHAR(160) NULL,
  status            VARCHAR(40) NULL,
  deleted_at        DATETIME NULL,
  deleted_by        VARCHAR(64) NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS outcomes (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  patient_id           INT NOT NULL UNIQUE,
  last_followup_date   DATE NULL,
  date_of_death        DATE NULL,
  cause_of_death       VARCHAR(120) NULL,
  employment_status    VARCHAR(40) NULL,
  smoking_cessation    VARCHAR(40) NULL,
  nutritional_recovery VARCHAR(40) NULL,
  social_reintegration VARCHAR(40) NULL,
  qlq_c30_score        DECIMAL(5,2) NULL,
  hn35_score           DECIMAL(5,2) NULL,
  uwqol_score          DECIMAL(5,2) NULL,
  ohip14_score         DECIMAL(5,2) NULL,
  FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NULL,
  username   VARCHAR(64) NULL,
  action     VARCHAR(40) NOT NULL,
  entity     VARCHAR(40) NOT NULL,
  entity_id  INT NULL,
  details    TEXT NULL,
  changes    MEDIUMTEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every saved state of a patient's record, one section at a time, so earlier
-- values can be viewed and restored. data is a JSON snapshot (NULL = no record).
CREATE TABLE IF NOT EXISTS record_versions (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL,
  section    VARCHAR(40) NOT NULL,
  version    INT NOT NULL,
  data       MEDIUMTEXT NULL,
  note       VARCHAR(255) NULL,
  user_id    INT NULL,
  username   VARCHAR(64) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- patients.mrn and users.username are already indexed by their UNIQUE constraints.
CREATE INDEX idx_diagnosis_date ON diagnosis (diagnosis_date);
CREATE INDEX idx_followups_due ON followups (due_date);
CREATE INDEX idx_audit_created ON audit_log (created_at);
CREATE INDEX idx_versions_record ON record_versions (patient_id, section, version);
