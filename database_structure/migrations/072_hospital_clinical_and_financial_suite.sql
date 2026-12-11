-- ============================================================
--  Migration 072 — Full Hospital Suite & IFRS Accounting Expansion
-- ------------------------------------------------------------
--  Adds the core inpatient, laboratory, insurance/SHA claims,
--  consolidated clinical visit billing, and hospital GL accounts
--  needed for a full-featured Pharmacy & Hospital system:
--
--    1. Wards, Beds, Admissions & Nursing / MAR Notes (IPD)
--    2. Laboratory Test Catalog, Lab Orders & Results
--    3. Insurance / SHA Providers & Claims Management
--    4. Clinical Visit Charges (consultation, lab, bed, procedure)
--    5. Clinical roles (Nurse, Lab Technician)
--    6. Hospital-specific Chart of Accounts lines (1210, 4300,
--       4400, 4500, 5400, 6150, 6350)
-- ============================================================

BEGIN;

-- ── 1. Wards, Beds, Inpatient Admissions & Nursing Notes ─────
CREATE TABLE IF NOT EXISTS wards (
    ward_id        INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code           VARCHAR(20)  NOT NULL UNIQUE,
    name           VARCHAR(120) NOT NULL UNIQUE,
    ward_type      VARCHAR(30)  NOT NULL DEFAULT 'general',
    department_id  INTEGER      REFERENCES departments(department_id) ON DELETE SET NULL,
    daily_bed_rate NUMERIC(12,2) NOT NULL DEFAULT 0,
    is_active      BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at     TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT wards_type_ck CHECK (
        ward_type IN ('general', 'maternity', 'pediatric', 'icu', 'surgical', 'isolation', 'private')
    ),
    CONSTRAINT wards_rate_ck CHECK (daily_bed_rate >= 0)
);

CREATE TABLE IF NOT EXISTS beds (
    bed_id      INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    ward_id     INTEGER     NOT NULL REFERENCES wards(ward_id) ON DELETE CASCADE,
    bed_number  VARCHAR(30) NOT NULL,
    status      VARCHAR(20) NOT NULL DEFAULT 'available',
    notes       VARCHAR(255),
    updated_at  TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT beds_ward_num_ux UNIQUE (ward_id, bed_number),
    CONSTRAINT beds_status_ck CHECK (
        status IN ('available', 'occupied', 'cleaning', 'maintenance')
    )
);

CREATE INDEX IF NOT EXISTS idx_beds_ward_status ON beds (ward_id, status);

CREATE TABLE IF NOT EXISTS admissions (
    admission_id            INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    admission_number        VARCHAR(30)   NOT NULL UNIQUE,
    patient_id              INTEGER       NOT NULL REFERENCES patients(patient_id),
    visit_id                INTEGER       REFERENCES visits(visit_id) ON DELETE SET NULL,
    ward_id                 INTEGER       NOT NULL REFERENCES wards(ward_id),
    bed_id                  INTEGER       NOT NULL REFERENCES beds(bed_id),
    admitting_doctor_id     INTEGER       REFERENCES users(user_id) ON DELETE SET NULL,

    admitted_at             TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expected_discharge_date DATE,
    discharged_at           TIMESTAMPTZ,
    status                  VARCHAR(20)   NOT NULL DEFAULT 'admitted',

    daily_rate              NUMERIC(12,2) NOT NULL DEFAULT 0,
    admission_diagnosis     TEXT,
    discharge_summary       TEXT,
    discharge_disposition   VARCHAR(30),

    created_by              INTEGER       REFERENCES users(user_id),
    created_at              TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT admissions_status_ck CHECK (
        status IN ('admitted', 'discharged', 'transferred', 'deceased')
    ),
    CONSTRAINT admissions_rate_ck CHECK (daily_rate >= 0),
    CONSTRAINT admissions_span_ck CHECK (discharged_at IS NULL OR discharged_at >= admitted_at)
);

CREATE INDEX IF NOT EXISTS idx_admissions_status  ON admissions (status, admitted_at DESC);
CREATE INDEX IF NOT EXISTS idx_admissions_patient ON admissions (patient_id, admitted_at DESC);
CREATE INDEX IF NOT EXISTS idx_admissions_bed     ON admissions (bed_id) WHERE status = 'admitted';

CREATE TABLE IF NOT EXISTS nursing_notes (
    note_id       INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    admission_id  INTEGER     NOT NULL REFERENCES admissions(admission_id) ON DELETE CASCADE,
    patient_id    INTEGER     NOT NULL REFERENCES patients(patient_id),
    note_type     VARCHAR(25) NOT NULL DEFAULT 'nursing',
    content       TEXT        NOT NULL,
    recorded_by   INTEGER     REFERENCES users(user_id),
    recorded_at   TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT nursing_notes_type_ck CHECK (
        note_type IN ('nursing', 'doctor_round', 'mar', 'progress', 'handover')
    )
);

CREATE INDEX IF NOT EXISTS idx_nursing_notes_adm ON nursing_notes (admission_id, recorded_at DESC);

-- ── 2. Laboratory & Diagnostics ──────────────────────────────
CREATE TABLE IF NOT EXISTS lab_tests (
    test_id          INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code             VARCHAR(30)   NOT NULL UNIQUE,
    name             VARCHAR(160)  NOT NULL,
    category         VARCHAR(60)   NOT NULL DEFAULT 'General',
    sample_type      VARCHAR(60),
    unit             VARCHAR(40),
    reference_range  VARCHAR(120),
    price            NUMERIC(12,2) NOT NULL DEFAULT 0,
    turnaround_hours SMALLINT      NOT NULL DEFAULT 2,
    is_active        BOOLEAN       NOT NULL DEFAULT TRUE,
    created_at       TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT lab_tests_price_ck CHECK (price >= 0),
    CONSTRAINT lab_tests_tat_ck   CHECK (turnaround_hours >= 0)
);

CREATE TABLE IF NOT EXISTS lab_orders (
    order_id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    order_number     VARCHAR(30) NOT NULL UNIQUE,
    patient_id       INTEGER     NOT NULL REFERENCES patients(patient_id),
    visit_id         INTEGER     REFERENCES visits(visit_id) ON DELETE SET NULL,
    ordered_by       INTEGER     REFERENCES users(user_id),
    ordered_at       TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    priority         VARCHAR(20) NOT NULL DEFAULT 'routine',
    status           VARCHAR(25) NOT NULL DEFAULT 'ordered',
    clinical_notes   TEXT,

    sample_collected_at TIMESTAMPTZ,
    verified_by      INTEGER     REFERENCES users(user_id),
    verified_at      TIMESTAMPTZ,
    invoice_id       INTEGER     REFERENCES invoices(invoice_id) ON DELETE SET NULL,

    updated_at       TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT lab_orders_priority_ck CHECK (priority IN ('routine', 'urgent', 'stat')),
    CONSTRAINT lab_orders_status_ck   CHECK (status IN ('ordered', 'sample_collected', 'in_progress', 'completed', 'cancelled'))
);

CREATE INDEX IF NOT EXISTS idx_lab_orders_status  ON lab_orders (status, ordered_at DESC);
CREATE INDEX IF NOT EXISTS idx_lab_orders_patient ON lab_orders (patient_id, ordered_at DESC);
CREATE INDEX IF NOT EXISTS idx_lab_orders_visit   ON lab_orders (visit_id) WHERE visit_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS lab_order_items (
    order_item_id   INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    order_id        INTEGER       NOT NULL REFERENCES lab_orders(order_id) ON DELETE CASCADE,
    test_id         INTEGER       REFERENCES lab_tests(test_id) ON DELETE SET NULL,
    test_name       VARCHAR(160)  NOT NULL,
    price           NUMERIC(12,2) NOT NULL DEFAULT 0,

    result_value    VARCHAR(255),
    unit            VARCHAR(40),
    reference_range VARCHAR(120),
    abnormal_flag   VARCHAR(20)   NOT NULL DEFAULT 'normal',
    remarks         VARCHAR(255),
    resulted_by     INTEGER       REFERENCES users(user_id),
    resulted_at     TIMESTAMPTZ,

    CONSTRAINT lab_items_price_ck CHECK (price >= 0),
    CONSTRAINT lab_items_flag_ck  CHECK (abnormal_flag IN ('normal', 'high', 'low', 'critical'))
);

CREATE INDEX IF NOT EXISTS idx_lab_order_items_order ON lab_order_items (order_id);

-- ── 3. Insurance, SHA & Corporate Claims ─────────────────────
CREATE TABLE IF NOT EXISTS insurance_providers (
    provider_id   INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name          VARCHAR(140) NOT NULL UNIQUE,
    provider_type VARCHAR(25)  NOT NULL DEFAULT 'private',
    contact_phone VARCHAR(40),
    contact_email VARCHAR(160),
    customer_id   INTEGER      REFERENCES customers(customer_id) ON DELETE SET NULL,
    is_active     BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT ins_provider_type_ck CHECK (provider_type IN ('sha', 'private', 'corporate', 'ngo'))
);

CREATE TABLE IF NOT EXISTS insurance_claims (
    claim_id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    claim_number     VARCHAR(30)   NOT NULL UNIQUE,
    provider_id      INTEGER       NOT NULL REFERENCES insurance_providers(provider_id),
    patient_id       INTEGER       NOT NULL REFERENCES patients(patient_id),
    visit_id         INTEGER       REFERENCES visits(visit_id) ON DELETE SET NULL,
    invoice_id       INTEGER       REFERENCES invoices(invoice_id) ON DELETE SET NULL,

    member_number    VARCHAR(60)   NOT NULL,
    preauth_code     VARCHAR(60),
    service_date     DATE          NOT NULL DEFAULT CURRENT_DATE,

    claimed_amount   NUMERIC(12,2) NOT NULL,
    approved_amount  NUMERIC(12,2),
    patient_copay    NUMERIC(12,2) NOT NULL DEFAULT 0,

    status           VARCHAR(25)   NOT NULL DEFAULT 'draft',
    submitted_at     TIMESTAMPTZ,
    settled_at       TIMESTAMPTZ,
    rejection_reason VARCHAR(255),
    notes            TEXT,

    created_by       INTEGER       REFERENCES users(user_id),
    created_at       TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT ins_claims_claimed_ck  CHECK (claimed_amount > 0),
    CONSTRAINT ins_claims_approved_ck CHECK (approved_amount IS NULL OR approved_amount >= 0),
    CONSTRAINT ins_claims_copay_ck    CHECK (patient_copay >= 0),
    CONSTRAINT ins_claims_status_ck   CHECK (
        status IN ('draft', 'submitted', 'approved', 'partially_approved', 'paid', 'rejected')
    )
);

CREATE INDEX IF NOT EXISTS idx_ins_claims_status   ON insurance_claims (status, service_date DESC);
CREATE INDEX IF NOT EXISTS idx_ins_claims_provider ON insurance_claims (provider_id, status);
CREATE INDEX IF NOT EXISTS idx_ins_claims_patient  ON insurance_claims (patient_id);

-- ── 4. Consolidated Clinical Visit Charges ───────────────────
CREATE TABLE IF NOT EXISTS visit_charges (
    charge_id    INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    visit_id     INTEGER       NOT NULL REFERENCES visits(visit_id) ON DELETE CASCADE,
    patient_id   INTEGER       NOT NULL REFERENCES patients(patient_id),
    charge_type  VARCHAR(25)   NOT NULL DEFAULT 'consultation',
    description  VARCHAR(255)  NOT NULL,
    quantity     NUMERIC(10,2) NOT NULL DEFAULT 1,
    unit_price   NUMERIC(12,2) NOT NULL DEFAULT 0,
    amount       NUMERIC(12,2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
    source_table VARCHAR(40),
    source_id    INTEGER,
    invoice_id   INTEGER       REFERENCES invoices(invoice_id) ON DELETE SET NULL,
    recorded_by  INTEGER       REFERENCES users(user_id),
    recorded_at  TIMESTAMPTZ   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT visit_charges_type_ck CHECK (
        charge_type IN ('consultation', 'laboratory', 'bed_ward', 'procedure', 'imaging', 'pharmacy', 'other')
    ),
    CONSTRAINT visit_charges_qty_ck   CHECK (quantity > 0),
    CONSTRAINT visit_charges_price_ck CHECK (unit_price >= 0)
);

CREATE INDEX IF NOT EXISTS idx_visit_charges_visit ON visit_charges (visit_id, invoice_id);

-- ── 5. Additional Hospital Clinical Roles ────────────────────
INSERT INTO roles (name, description, is_system_role)
VALUES
    ('Nurse',          'Manage triage, vitals, inpatient wards, bed board, nursing/MAR notes and appointments', FALSE),
    ('Lab Technician', 'Manage laboratory orders, sample collection, diagnostic results and test catalog', FALSE)
ON CONFLICT (name) DO NOTHING;

-- ── 6. Hospital Chart of Accounts Additions ──────────────────
INSERT INTO accounts (code, name, type, subtype, parent_id, is_header, is_system)
SELECT v.code, v.name, v.type, v.subtype, p.account_id, FALSE, TRUE
  FROM (VALUES
      ('1210', 'Insurance & SHA receivables',       'asset',   'receivable',    '1100'),
      ('4300', 'Laboratory & diagnostics revenue',  'income',  'trading',       '4000'),
      ('4400', 'Inpatient & ward bed revenue',      'income',  'trading',       '4000'),
      ('4500', 'Procedures & theatre revenue',      'income',  'trading',       '4000'),
      ('5400', 'Lab reagents & clinical supplies',  'expense', 'cost_of_sales', '5000'),
      ('6150', 'Locum & specialist doctor fees',    'expense', 'operating',     '6000'),
      ('6350', 'Medical waste disposal & safety',   'expense', 'operating',     '6000')
  ) AS v(code, name, type, subtype, parent_code)
  LEFT JOIN accounts p ON p.code = v.parent_code
ON CONFLICT (code) DO NOTHING;

-- ── 7. Seed Starter Wards & Beds (only when empty) ───────────
INSERT INTO wards (code, name, ward_type, daily_bed_rate)
SELECT v.code, v.name, v.ward_type, v.rate
  FROM (VALUES
      ('GMW', 'General Medical Ward', 'general',   3500.00),
      ('MAT', 'Maternity Ward',       'maternity', 4500.00),
      ('PED', 'Paediatric Ward',      'pediatric', 3500.00),
      ('PRV', 'Private Suite Ward',   'private',   8500.00),
      ('ICU', 'High Dependency / ICU','icu',       18000.00)
  ) AS v(code, name, ward_type, rate)
 WHERE NOT EXISTS (SELECT 1 FROM wards)
ON CONFLICT (code) DO NOTHING;

INSERT INTO beds (ward_id, bed_number, status)
SELECT w.ward_id, w.code || '-' || LPAD(gs::text, 2, '0'), 'available'
  FROM wards w
  CROSS JOIN LATERAL generate_series(1, CASE w.code
      WHEN 'GMW' THEN 6
      WHEN 'MAT' THEN 4
      WHEN 'PED' THEN 4
      WHEN 'PRV' THEN 2
      WHEN 'ICU' THEN 2
      ELSE 2 END) AS gs
 WHERE NOT EXISTS (SELECT 1 FROM beds)
ON CONFLICT (ward_id, bed_number) DO NOTHING;

-- ── 8. Seed Starter Lab & Imaging Catalog (only when empty) ──
INSERT INTO lab_tests (code, name, category, sample_type, unit, reference_range, price, turnaround_hours)
SELECT v.code, v.name, v.cat, v.sample, v.unit, v.ref, v.price, v.tat
  FROM (VALUES
      ('CBC',   'Full Haemogram (CBC)',         'Haematology',  'Whole Blood (EDTA)', 'g/dL / x10^9/L', 'Hb 12.0-16.5; WBC 4.0-11.0', 1200.00, 1),
      ('MP-RDT','Malaria RDT / Blood Smear',    'Parasitology', 'Whole Blood',        'Pos/Neg',        'Negative',                   500.00,  1),
      ('URINE', 'Urinalysis (Microscopy/Chem)', 'Urinalysis',   'Urine',              'Qualitative',    'Normal / Nil',               500.00,  1),
      ('FBS',   'Fasting Blood Glucose',        'Biochemistry', 'Fluoride Blood',     'mmol/L',         '3.9 - 5.6',                  400.00,  1),
      ('HBA1C', 'HbA1c (Glycated Haemoglobin)', 'Biochemistry', 'Whole Blood (EDTA)', '%',              '4.0 - 5.6%',                 1800.00, 4),
      ('UEC',   'Renal Function (UECs)',        'Biochemistry', 'Serum',              'mmol/L / umol/L','Cr 60-115; K 3.5-5.1',       2200.00, 3),
      ('LFT',   'Liver Function Panel (LFTs)',  'Biochemistry', 'Serum',              'U/L / umol/L',   'ALT <40; Bil <21',           2200.00, 3),
      ('LIPID', 'Fasting Lipid Profile',        'Biochemistry', 'Serum',              'mmol/L',         'TC <5.2; LDL <3.4',          2500.00, 4),
      ('HP-AG', 'H. Pylori Stool Antigen',      'Microbiology', 'Stool',              'Pos/Neg',        'Negative',                   1000.00, 1),
      ('HCG',   'Pregnancy Test (Urine hCG)',   'Serology',     'Urine',              'Pos/Neg',        'Negative',                   400.00,  1),
      ('HIV',   'HIV Rapid Screening',          'Serology',     'Whole Blood',        'Reactive/Non',   'Non-reactive',               400.00,  1),
      ('CXR',   'Chest X-Ray (PA View)',        'Imaging',      'Radiograph',         'Report',         'Clear lung fields',          2000.00, 2),
      ('US-ABD','Abdominal Ultrasound',         'Imaging',      'Ultrasound',         'Report',         'Normal sonography',          3500.00, 2)
  ) AS v(code, name, cat, sample, unit, ref, price, tat)
 WHERE NOT EXISTS (SELECT 1 FROM lab_tests)
ON CONFLICT (code) DO NOTHING;

-- ── 9. Seed Starter Insurance / SHA Providers (only if empty) ─
INSERT INTO insurance_providers (name, provider_type)
SELECT v.name, v.ptype
  FROM (VALUES
      ('SHA (Social Health Authority)', 'sha'),
      ('Jubilee Health Insurance',      'private'),
      ('AAR Insurance',                 'private'),
      ('Britam Health Insurance',       'private'),
      ('CIC Insurance',                 'private'),
      ('APA Insurance',                 'private'),
      ('Corporate Direct Account',      'corporate')
  ) AS v(name, ptype)
 WHERE NOT EXISTS (SELECT 1 FROM insurance_providers)
ON CONFLICT (name) DO NOTHING;

COMMIT;
