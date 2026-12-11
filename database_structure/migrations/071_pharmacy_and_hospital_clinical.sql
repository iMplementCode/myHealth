-- ============================================================
--  Migration 071 — Clinical Pharmacy & Hospital Operations
-- ------------------------------------------------------------
--  Builds directly on migration 064 (patients, visits,
--  visit_diagnoses) to give myHealth full pharmacy & hospital
--  clinical workflows:
--
--    1. Clinical Visits & Triage — adds triage priority,
--       department, chief complaint, clinical notes, disposition
--       and follow-up date onto `visits`.
--    2. Patient Vitals (`visit_vitals`) — BP, temperature,
--       pulse, SpO2, respiratory rate, weight/height (BMI &
--       pediatric dosing) and blood glucose per visit.
--    3. Prescriptions (`prescriptions`, `prescription_items`) —
--       real prescription records linked to patients, visits and
--       dispensing invoices, tracking prescribed vs dispensed
--       quantities, dosage instructions, frequency, duration and
--       refills.
--    4. Appointments (`appointments`) — outpatient, follow-up,
--       immunization and pharmacy-review scheduling with
--       one-click check-in to a clinical visit.
--    5. Controlled-drug witness sign-off on `batch_allocations`
--       and patient dosage instructions on `invoice_items`.
--    6. Clinical roles (Pharmacist, Clinician, Receptionist),
--       pharmacy units of measurement, and starter hospital
--       departments & medicine categories (only when empty).
-- ============================================================

BEGIN;

-- ── 1. Extend visits for triage & consultation ───────────────
ALTER TABLE visits ADD COLUMN IF NOT EXISTS triage_priority VARCHAR(20) NOT NULL DEFAULT 'routine';
ALTER TABLE visits ADD COLUMN IF NOT EXISTS chief_complaint TEXT;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS clinical_notes  TEXT;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS department_id   INTEGER REFERENCES departments(department_id) ON DELETE SET NULL;
ALTER TABLE visits ADD COLUMN IF NOT EXISTS disposition     VARCHAR(30);
ALTER TABLE visits ADD COLUMN IF NOT EXISTS follow_up_date  DATE;

ALTER TABLE visits DROP CONSTRAINT IF EXISTS visits_triage_ck;
ALTER TABLE visits ADD CONSTRAINT visits_triage_ck CHECK (
    triage_priority IN ('routine', 'urgent', 'emergency')
);

ALTER TABLE visits DROP CONSTRAINT IF EXISTS visits_disposition_ck;
ALTER TABLE visits ADD CONSTRAINT visits_disposition_ck CHECK (
    disposition IS NULL OR disposition IN ('discharged', 'admitted', 'referred', 'follow_up', 'left_ama')
);

CREATE INDEX IF NOT EXISTS idx_visits_triage_open
    ON visits (triage_priority, started_at)
 WHERE status = 'open';

-- ── 2. Patient vitals per visit ──────────────────────────────
CREATE TABLE IF NOT EXISTS visit_vitals (
    vital_id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    visit_id         INTEGER NOT NULL REFERENCES visits(visit_id) ON DELETE CASCADE,
    patient_id       INTEGER NOT NULL REFERENCES patients(patient_id),

    temperature_c    NUMERIC(4,1),
    bp_systolic      SMALLINT,
    bp_diastolic     SMALLINT,
    pulse_bpm        SMALLINT,
    respiratory_rate SMALLINT,
    spo2_pct         SMALLINT,
    weight_kg        NUMERIC(5,2),
    height_cm        NUMERIC(5,1),
    blood_glucose    NUMERIC(5,2),

    notes            VARCHAR(255),
    recorded_by      INTEGER REFERENCES users(user_id),
    recorded_at      TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT visit_vitals_temp_ck   CHECK (temperature_c IS NULL OR (temperature_c >= 25.0 AND temperature_c <= 45.0)),
    CONSTRAINT visit_vitals_sys_ck    CHECK (bp_systolic IS NULL OR (bp_systolic >= 30 AND bp_systolic <= 300)),
    CONSTRAINT visit_vitals_dia_ck    CHECK (bp_diastolic IS NULL OR (bp_diastolic >= 20 AND bp_diastolic <= 200)),
    CONSTRAINT visit_vitals_pulse_ck  CHECK (pulse_bpm IS NULL OR (pulse_bpm >= 20 AND pulse_bpm <= 260)),
    CONSTRAINT visit_vitals_rr_ck     CHECK (respiratory_rate IS NULL OR (respiratory_rate >= 4 AND respiratory_rate <= 80)),
    CONSTRAINT visit_vitals_spo2_ck   CHECK (spo2_pct IS NULL OR (spo2_pct >= 30 AND spo2_pct <= 100)),
    CONSTRAINT visit_vitals_weight_ck CHECK (weight_kg IS NULL OR (weight_kg > 0 AND weight_kg <= 500)),
    CONSTRAINT visit_vitals_height_ck CHECK (height_cm IS NULL OR (height_cm > 0 AND height_cm <= 300)),
    CONSTRAINT visit_vitals_gluc_ck   CHECK (blood_glucose IS NULL OR (blood_glucose > 0 AND blood_glucose <= 100))
);

CREATE INDEX IF NOT EXISTS idx_visit_vitals_visit
    ON visit_vitals (visit_id, recorded_at DESC);
CREATE INDEX IF NOT EXISTS idx_visit_vitals_patient
    ON visit_vitals (patient_id, recorded_at DESC);

-- ── 3. Prescriptions & prescription items ────────────────────
CREATE TABLE IF NOT EXISTS prescriptions (
    prescription_id   INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    rx_number         VARCHAR(30) NOT NULL UNIQUE,

    patient_id        INTEGER NOT NULL REFERENCES patients(patient_id),
    visit_id          INTEGER REFERENCES visits(visit_id) ON DELETE SET NULL,

    prescriber_name   VARCHAR(160) NOT NULL,
    prescriber_reg_no VARCHAR(60),
    prescribed_by     INTEGER REFERENCES users(user_id),
    prescribed_at     TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    valid_until       DATE,

    status            VARCHAR(20) NOT NULL DEFAULT 'pending',
    diagnosis_summary VARCHAR(255),
    clinical_notes    TEXT,

    created_at        TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT prescriptions_status_ck CHECK (
        status IN ('pending', 'partially_dispensed', 'dispensed', 'cancelled', 'expired')
    )
);

CREATE INDEX IF NOT EXISTS idx_prescriptions_patient
    ON prescriptions (patient_id, prescribed_at DESC);
CREATE INDEX IF NOT EXISTS idx_prescriptions_status
    ON prescriptions (status, prescribed_at DESC);
CREATE INDEX IF NOT EXISTS idx_prescriptions_visit
    ON prescriptions (visit_id)
 WHERE visit_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS prescription_items (
    rx_item_id          INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    prescription_id     INTEGER NOT NULL REFERENCES prescriptions(prescription_id) ON DELETE CASCADE,
    product_id          INTEGER REFERENCES products(product_id) ON DELETE SET NULL,

    drug_name           VARCHAR(200) NOT NULL,
    dose                VARCHAR(80),
    frequency           VARCHAR(80),
    route               VARCHAR(30),
    duration_days       SMALLINT,

    quantity_prescribed NUMERIC(12,3) NOT NULL,
    quantity_dispensed  NUMERIC(12,3) NOT NULL DEFAULT 0,
    refills_allowed     SMALLINT NOT NULL DEFAULT 0,
    refills_used        SMALLINT NOT NULL DEFAULT 0,
    instructions        TEXT,

    CONSTRAINT rx_items_qty_ck      CHECK (quantity_prescribed > 0),
    CONSTRAINT rx_items_disp_ck     CHECK (quantity_dispensed >= 0),
    CONSTRAINT rx_items_dur_ck      CHECK (duration_days IS NULL OR duration_days > 0),
    CONSTRAINT rx_items_refills_ck  CHECK (refills_allowed >= 0 AND refills_used >= 0)
);

CREATE INDEX IF NOT EXISTS idx_rx_items_prescription
    ON prescription_items (prescription_id);
CREATE INDEX IF NOT EXISTS idx_rx_items_product
    ON prescription_items (product_id)
 WHERE product_id IS NOT NULL;

-- ── 4. Link dispensing invoices, instructions & witnesses ────
ALTER TABLE invoices
    ADD COLUMN IF NOT EXISTS prescription_id INTEGER REFERENCES prescriptions(prescription_id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_invoices_prescription
    ON invoices (prescription_id)
 WHERE prescription_id IS NOT NULL;

ALTER TABLE invoice_items
    ADD COLUMN IF NOT EXISTS dosage_instructions VARCHAR(255);

ALTER TABLE batch_allocations
    ADD COLUMN IF NOT EXISTS witnessed_by VARCHAR(160),
    ADD COLUMN IF NOT EXISTS witnessed_at TIMESTAMPTZ;

-- ── 5. Outpatient & pharmacy appointments ────────────────────
CREATE TABLE IF NOT EXISTS appointments (
    appointment_id     INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    appointment_number VARCHAR(30) NOT NULL UNIQUE,

    patient_id         INTEGER NOT NULL REFERENCES patients(patient_id),
    visit_id           INTEGER REFERENCES visits(visit_id) ON DELETE SET NULL,
    department_id      INTEGER REFERENCES departments(department_id) ON DELETE SET NULL,
    clinician_id       INTEGER REFERENCES users(user_id) ON DELETE SET NULL,

    scheduled_at       TIMESTAMPTZ NOT NULL,
    duration_minutes   SMALLINT NOT NULL DEFAULT 20,
    appointment_type   VARCHAR(30) NOT NULL DEFAULT 'consultation',
    status             VARCHAR(20) NOT NULL DEFAULT 'scheduled',

    reason             VARCHAR(255),
    notes              TEXT,
    created_by         INTEGER REFERENCES users(user_id),
    created_at         TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT appointments_dur_ck CHECK (duration_minutes > 0 AND duration_minutes <= 480),
    CONSTRAINT appointments_type_ck CHECK (
        appointment_type IN ('consultation', 'follow_up', 'pharmacy_review', 'immunization', 'lab_review', 'procedure')
    ),
    CONSTRAINT appointments_status_ck CHECK (
        status IN ('scheduled', 'checked_in', 'completed', 'cancelled', 'no_show')
    )
);

CREATE INDEX IF NOT EXISTS idx_appointments_schedule
    ON appointments (scheduled_at, status);
CREATE INDEX IF NOT EXISTS idx_appointments_patient
    ON appointments (patient_id, scheduled_at DESC);

-- ── 6. Clinical roles & pharmacy reference data ──────────────
INSERT INTO roles (name, description, is_system_role)
VALUES
    ('Pharmacist',   'Dispense medicines, manage prescriptions, batches, controlled drugs and patients', FALSE),
    ('Clinician',    'Manage patients, clinical visits, vitals, diagnoses, prescriptions and appointments', FALSE),
    ('Receptionist', 'Register patients, book appointments, check in visits and collect counter payments', FALSE)
ON CONFLICT (name) DO NOTHING;

INSERT INTO units_of_measurement (name, abbreviation, allow_decimals, description)
VALUES
    ('tablet',   'tab',   FALSE, 'Individual oral tablet'),
    ('capsule',  'cap',   FALSE, 'Individual oral capsule'),
    ('bottle',   'btl',   FALSE, 'Liquid bottle (syrup, suspension, drops)'),
    ('vial',     'vial',  FALSE, 'Injectable or multidose vial'),
    ('ampoule',  'amp',   FALSE, 'Single-dose sterile ampoule'),
    ('tube',     'tube',  FALSE, 'Topical cream, ointment or gel tube'),
    ('sachet',   'sach',  FALSE, 'Single-dose powder or granule sachet'),
    ('strip',    'strip', FALSE, 'Blister strip of tablets or capsules'),
    ('pack',     'pack',  FALSE, 'Dispensing pack or blister box'),
    ('syringe',  'syr',   FALSE, 'Pre-filled or sterile disposable syringe')
ON CONFLICT (name) DO NOTHING;

-- Seed clinical departments only if none have been set up yet.
INSERT INTO departments (name, description)
SELECT v.name, v.description
  FROM (VALUES
      ('Pharmacy & Dispensary', 'Outpatient and inpatient medication dispensing, inventory and compounding'),
      ('Outpatient (OPD)',      'General consultations, follow-ups and chronic care clinic'),
      ('Triage & Emergency',    'Patient intake, vital signs screening and urgent clinical care'),
      ('Laboratory',            'Diagnostic pathology, haematology and rapid clinical testing'),
      ('Administration',        'Hospital operations, billing, procurement and records')
  ) AS v(name, description)
 WHERE NOT EXISTS (SELECT 1 FROM departments)
ON CONFLICT (name) DO NOTHING;

-- Seed pharmacy medicine categories only if none exist yet.
INSERT INTO categories (name, slug, description, sort_order)
SELECT v.name, v.slug, v.description, v.sort_order
  FROM (VALUES
      ('Antibiotics',               'antibiotics',               'Antibacterial and antimicrobial formulations', 10),
      ('Analgesics & Antipyretics', 'analgesics-antipyretics',   'Pain relief and fever management medicines', 20),
      ('Cardiovascular',            'cardiovascular',            'Antihypertensives, statins and cardiac care', 30),
      ('Antidiabetics',             'antidiabetics',             'Oral hypoglycaemics and insulin therapy', 40),
      ('Respiratory',               'respiratory',               'Inhalers, bronchodilators and cough syrups', 50),
      ('Gastrointestinal',          'gastrointestinal',          'Antacids, PPIs, antiemetics and ORS', 60),
      ('Dermatology & Topicals',    'dermatology-topicals',      'Creams, ointments, antifungals and skin care', 70),
      ('Vitamins & Supplements',    'vitamins-supplements',      'Multivitamins, minerals and nutritional support', 80),
      ('Cold Chain & Vaccines',     'cold-chain-vaccines',       'Temperature-sensitive biologics and vaccines (2-8 C)', 90),
      ('Controlled Substances',     'controlled-substances',     'Narcotics and psychotropics requiring register tracking', 100),
      ('Medical Consumables',       'medical-consumables',       'Dressings, gloves, syringes, IV sets and diagnostics', 110)
  ) AS v(name, slug, description, sort_order)
 WHERE NOT EXISTS (SELECT 1 FROM categories)
ON CONFLICT (slug) DO NOTHING;

COMMENT ON TABLE visit_vitals IS
    'Point-in-time clinical vitals recorded during a visit. Weight and height support BMI and paediatric dosing.';
COMMENT ON TABLE prescriptions IS
    'Formal prescription orders issued for a patient, fulfilled through the counter with partial-fill tracking.';
COMMENT ON TABLE appointments IS
    'Scheduled outpatient, follow-up and pharmacy review visits with check-in to visits.';

COMMIT;
