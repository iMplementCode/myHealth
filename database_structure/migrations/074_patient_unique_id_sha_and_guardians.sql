-- ============================================================
--  074 — Patient National ID & SHA Uniqueness + Child Guardians
-- ------------------------------------------------------------
--  Enforces strict uniqueness on National ID and SHA numbers
--  across patients, with the sole clinical exception for a
--  minor child (< 18 years) registered by a Parent or Guardian:
--
--    1. No two primary (non-dependent) patients may ever share
--       the same normalized National ID or SHA number — enforced
--       at the database level by partial unique indexes AND a
--       BEFORE INSERT OR UPDATE trigger.
--    2. A dependent child (is_dependent = TRUE) MUST have:
--         • a date_of_birth proving age < 18 years
--         • guardian_relationship IN ('parent', 'guardian')
--         • a linked non-dependent guardian_patient_id OR a
--           non-empty guardian_name
--    3. A child may share a National ID / SHA number ONLY with
--       their own parent/guardian (and siblings under that same
--       parent/guardian) — never with an unrelated adult or
--       another guardian's dependant.
--
--  Strictly idempotent for repeated migrate.php runs.
-- ============================================================

BEGIN;

-- ── Guardian / Dependant columns ────────────────────────────
ALTER TABLE patients
    ADD COLUMN IF NOT EXISTS is_dependent          BOOLEAN NOT NULL DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS guardian_patient_id   INTEGER REFERENCES patients(patient_id) ON DELETE SET NULL,
    ADD COLUMN IF NOT EXISTS guardian_name         VARCHAR(160),
    ADD COLUMN IF NOT EXISTS guardian_relationship VARCHAR(20),
    ADD COLUMN IF NOT EXISTS guardian_phone        VARCHAR(30);

ALTER TABLE patients DROP CONSTRAINT IF EXISTS patients_guardian_rel_ck;
ALTER TABLE patients ADD CONSTRAINT patients_guardian_rel_ck CHECK (
    guardian_relationship IS NULL OR guardian_relationship IN ('parent', 'guardian')
);

ALTER TABLE patients DROP CONSTRAINT IF EXISTS patients_guardian_self_ck;
ALTER TABLE patients ADD CONSTRAINT patients_guardian_self_ck CHECK (
    guardian_patient_id IS NULL OR guardian_patient_id <> patient_id
);

ALTER TABLE patients DROP CONSTRAINT IF EXISTS patients_dependent_rules_ck;
ALTER TABLE patients ADD CONSTRAINT patients_dependent_rules_ck CHECK (
    NOT is_dependent OR (
        date_of_birth IS NOT NULL
        AND guardian_relationship IN ('parent', 'guardian')
        AND (
            guardian_patient_id IS NOT NULL
            OR (guardian_name IS NOT NULL AND BTRIM(guardian_name) <> '')
        )
    )
);

-- ── Partial unique indexes (primary / adult patients) ───────
-- Case-insensitive and whitespace-stripped so "2456 7890" and
-- "24567890", or "sha-123" and "SHA-123", collide reliably.
CREATE UNIQUE INDEX IF NOT EXISTS ux_patients_primary_national_id
    ON patients (UPPER(REGEXP_REPLACE(BTRIM(national_id), '\s+', '', 'g')))
    WHERE national_id IS NOT NULL AND BTRIM(national_id) <> '' AND NOT is_dependent;

CREATE UNIQUE INDEX IF NOT EXISTS ux_patients_primary_sha_number
    ON patients (UPPER(REGEXP_REPLACE(BTRIM(sha_number), '\s+', '', 'g')))
    WHERE sha_number IS NOT NULL AND BTRIM(sha_number) <> '' AND NOT is_dependent;

-- Supporting lookup indexes for fast normalized ID/SHA & guardian queries
CREATE INDEX IF NOT EXISTS idx_patients_national_id_norm
    ON patients (UPPER(REGEXP_REPLACE(BTRIM(national_id), '\s+', '', 'g')))
    WHERE national_id IS NOT NULL AND BTRIM(national_id) <> '';

CREATE INDEX IF NOT EXISTS idx_patients_sha_number_norm
    ON patients (UPPER(REGEXP_REPLACE(BTRIM(sha_number), '\s+', '', 'g')))
    WHERE sha_number IS NOT NULL AND BTRIM(sha_number) <> '';

CREATE INDEX IF NOT EXISTS idx_patients_guardian_id
    ON patients (guardian_patient_id)
    WHERE guardian_patient_id IS NOT NULL;

-- ── Trigger enforcing full identity + guardian invariants ───
CREATE OR REPLACE FUNCTION enforce_patient_identity_uniqueness()
RETURNS TRIGGER AS $$
DECLARE
    v_nid_norm      TEXT;
    v_sha_norm      TEXT;
    v_self_id       INTEGER := COALESCE(NEW.patient_id, -1);
    v_full_name     TEXT;
    v_g_row         RECORD;
    v_match_nid     RECORD;
    v_match_sha     RECORD;
    v_child_match   RECORD;
    v_check_age     BOOLEAN := FALSE;
BEGIN
    -- Normalize blank strings to NULL
    IF NEW.national_id IS NOT NULL AND BTRIM(NEW.national_id) = '' THEN
        NEW.national_id := NULL;
    END IF;
    IF NEW.sha_number IS NOT NULL AND BTRIM(NEW.sha_number) = '' THEN
        NEW.sha_number := NULL;
    END IF;
    IF NEW.guardian_name IS NOT NULL AND BTRIM(NEW.guardian_name) = '' THEN
        NEW.guardian_name := NULL;
    END IF;
    IF NEW.guardian_relationship IS NOT NULL AND BTRIM(NEW.guardian_relationship) = '' THEN
        NEW.guardian_relationship := NULL;
    END IF;
    IF NEW.guardian_phone IS NOT NULL AND BTRIM(NEW.guardian_phone) = '' THEN
        NEW.guardian_phone := NULL;
    END IF;

    v_nid_norm  := CASE WHEN NEW.national_id IS NOT NULL
                        THEN UPPER(REGEXP_REPLACE(BTRIM(NEW.national_id), '\s+', '', 'g'))
                        ELSE NULL END;
    v_sha_norm  := CASE WHEN NEW.sha_number IS NOT NULL
                        THEN UPPER(REGEXP_REPLACE(BTRIM(NEW.sha_number), '\s+', '', 'g'))
                        ELSE NULL END;
    v_full_name := LOWER(BTRIM(COALESCE(NEW.first_name, '') || ' ' || COALESCE(NEW.last_name, '')));

    IF NEW.is_dependent THEN
        -- Enforce < 18 years on INSERT, or whenever identity/dependent fields change on UPDATE
        IF TG_OP = 'INSERT' THEN
            v_check_age := TRUE;
        ELSIF (NEW.is_dependent IS DISTINCT FROM OLD.is_dependent)
           OR (NEW.date_of_birth IS DISTINCT FROM OLD.date_of_birth)
           OR (NEW.national_id IS DISTINCT FROM OLD.national_id)
           OR (NEW.sha_number IS DISTINCT FROM OLD.sha_number)
           OR (NEW.guardian_patient_id IS DISTINCT FROM OLD.guardian_patient_id) THEN
            v_check_age := TRUE;
        END IF;

        IF NEW.date_of_birth IS NULL THEN
            RAISE EXCEPTION 'A child dependant must have a date of birth on record.'
                USING ERRCODE = 'P0001';
        END IF;

        IF v_check_age AND NEW.date_of_birth <= (CURRENT_DATE - INTERVAL '18 years')::DATE THEN
            RAISE EXCEPTION 'Only children under 18 years old can be registered as a dependant sharing a parent or guardian ID/SHA number.'
                USING ERRCODE = 'P0001';
        END IF;

        IF NEW.guardian_relationship IS NULL OR NEW.guardian_relationship NOT IN ('parent', 'guardian') THEN
            RAISE EXCEPTION 'Please specify whether the person registering this child is a parent or guardian.'
                USING ERRCODE = 'P0001';
        END IF;

        IF NEW.guardian_patient_id IS NULL AND NEW.guardian_name IS NULL THEN
            RAISE EXCEPTION 'Provide the parent or guardian name (or link their patient record).'
                USING ERRCODE = 'P0001';
        END IF;

        -- Validate explicitly linked guardian
        IF NEW.guardian_patient_id IS NOT NULL THEN
            SELECT patient_id, is_dependent, first_name, last_name
              INTO v_g_row
              FROM patients
             WHERE patient_id = NEW.guardian_patient_id;

            IF NOT FOUND THEN
                RAISE EXCEPTION 'The selected parent or guardian patient record does not exist.'
                    USING ERRCODE = 'P0001';
            END IF;
            IF v_g_row.is_dependent THEN
                RAISE EXCEPTION 'A child dependant cannot be linked as the parent or guardian of another child.'
                    USING ERRCODE = 'P0001';
            END IF;
            IF NEW.guardian_name IS NULL THEN
                NEW.guardian_name := BTRIM(COALESCE(v_g_row.first_name, '') || ' ' || COALESCE(v_g_row.last_name, ''));
            END IF;
        END IF;

        -- Check National ID against primary (non-dependent) patients
        IF v_nid_norm IS NOT NULL THEN
            SELECT patient_id, first_name, last_name
              INTO v_match_nid
              FROM patients
             WHERE NOT is_dependent
               AND patient_id <> v_self_id
               AND national_id IS NOT NULL
               AND UPPER(REGEXP_REPLACE(BTRIM(national_id), '\s+', '', 'g')) = v_nid_norm
             LIMIT 1;

            IF FOUND THEN
                IF NEW.guardian_patient_id IS NOT NULL AND NEW.guardian_patient_id <> v_match_nid.patient_id THEN
                    RAISE EXCEPTION 'That National ID belongs to a different adult patient, not the selected parent or guardian.'
                        USING ERRCODE = 'P0001';
                END IF;
                NEW.guardian_patient_id := v_match_nid.patient_id;
                IF NEW.guardian_name IS NULL THEN
                    NEW.guardian_name := BTRIM(COALESCE(v_match_nid.first_name, '') || ' ' || COALESCE(v_match_nid.last_name, ''));
                END IF;
            END IF;
        END IF;

        -- Check SHA number against primary (non-dependent) patients
        IF v_sha_norm IS NOT NULL THEN
            SELECT patient_id, first_name, last_name
              INTO v_match_sha
              FROM patients
             WHERE NOT is_dependent
               AND patient_id <> v_self_id
               AND sha_number IS NOT NULL
               AND UPPER(REGEXP_REPLACE(BTRIM(sha_number), '\s+', '', 'g')) = v_sha_norm
             LIMIT 1;

            IF FOUND THEN
                IF NEW.guardian_patient_id IS NOT NULL AND NEW.guardian_patient_id <> v_match_sha.patient_id THEN
                    RAISE EXCEPTION 'That SHA number belongs to a different adult patient, not the selected parent or guardian.'
                        USING ERRCODE = 'P0001';
                END IF;
                NEW.guardian_patient_id := v_match_sha.patient_id;
                IF NEW.guardian_name IS NULL THEN
                    NEW.guardian_name := BTRIM(COALESCE(v_match_sha.first_name, '') || ' ' || COALESCE(v_match_sha.last_name, ''));
                END IF;
            END IF;
        END IF;

        -- Check against other child dependants: only siblings under the SAME guardian may share ID/SHA
        IF v_nid_norm IS NOT NULL THEN
            SELECT patient_id, guardian_patient_id, guardian_name
              INTO v_child_match
              FROM patients
             WHERE is_dependent
               AND patient_id <> v_self_id
               AND national_id IS NOT NULL
               AND UPPER(REGEXP_REPLACE(BTRIM(national_id), '\s+', '', 'g')) = v_nid_norm
             LIMIT 1;

            IF FOUND THEN
                IF NOT (
                    (NEW.guardian_patient_id IS NOT NULL AND v_child_match.guardian_patient_id = NEW.guardian_patient_id)
                    OR (NEW.guardian_patient_id IS NULL AND v_child_match.guardian_patient_id IS NULL
                        AND LOWER(BTRIM(COALESCE(NEW.guardian_name, ''))) = LOWER(BTRIM(COALESCE(v_child_match.guardian_name, ''))))
                ) THEN
                    RAISE EXCEPTION 'That National ID is already registered to a child under a different parent or guardian.'
                        USING ERRCODE = 'P0001';
                END IF;
            END IF;
        END IF;

        IF v_sha_norm IS NOT NULL THEN
            SELECT patient_id, guardian_patient_id, guardian_name
              INTO v_child_match
              FROM patients
             WHERE is_dependent
               AND patient_id <> v_self_id
               AND sha_number IS NOT NULL
               AND UPPER(REGEXP_REPLACE(BTRIM(sha_number), '\s+', '', 'g')) = v_sha_norm
             LIMIT 1;

            IF FOUND THEN
                IF NOT (
                    (NEW.guardian_patient_id IS NOT NULL AND v_child_match.guardian_patient_id = NEW.guardian_patient_id)
                    OR (NEW.guardian_patient_id IS NULL AND v_child_match.guardian_patient_id IS NULL
                        AND LOWER(BTRIM(COALESCE(NEW.guardian_name, ''))) = LOWER(BTRIM(COALESCE(v_child_match.guardian_name, ''))))
                ) THEN
                    RAISE EXCEPTION 'That SHA number is already registered to a child under a different parent or guardian.'
                        USING ERRCODE = 'P0001';
                END IF;
            END IF;
        END IF;

    ELSE
        -- Non-dependent (adult / primary) patient: National ID and SHA must be unique
        NEW.guardian_patient_id   := NULL;
        NEW.guardian_relationship := NULL;
        NEW.guardian_name         := NULL;
        NEW.guardian_phone        := NULL;

        IF v_nid_norm IS NOT NULL THEN
            IF EXISTS (
                SELECT 1 FROM patients
                 WHERE NOT is_dependent
                   AND patient_id <> v_self_id
                   AND national_id IS NOT NULL
                   AND UPPER(REGEXP_REPLACE(BTRIM(national_id), '\s+', '', 'g')) = v_nid_norm
            ) THEN
                RAISE EXCEPTION 'That National ID is already registered to another patient. Only a child registered by a parent or guardian may share an ID number.'
                    USING ERRCODE = 'P0001';
            END IF;

            -- Cannot take an ID already registered to an unrelated guardian's child
            SELECT patient_id, guardian_patient_id, guardian_name
              INTO v_child_match
              FROM patients
             WHERE is_dependent
               AND patient_id <> v_self_id
               AND national_id IS NOT NULL
               AND UPPER(REGEXP_REPLACE(BTRIM(national_id), '\s+', '', 'g')) = v_nid_norm
               AND (
                   (guardian_patient_id IS NOT NULL AND guardian_patient_id <> v_self_id)
                   OR (guardian_patient_id IS NULL AND LOWER(BTRIM(COALESCE(guardian_name, ''))) <> v_full_name)
               )
             LIMIT 1;

            IF FOUND THEN
                RAISE EXCEPTION 'That National ID is already in use by a dependent child registered under a different parent or guardian.'
                    USING ERRCODE = 'P0001';
            END IF;
        END IF;

        IF v_sha_norm IS NOT NULL THEN
            IF EXISTS (
                SELECT 1 FROM patients
                 WHERE NOT is_dependent
                   AND patient_id <> v_self_id
                   AND sha_number IS NOT NULL
                   AND UPPER(REGEXP_REPLACE(BTRIM(sha_number), '\s+', '', 'g')) = v_sha_norm
            ) THEN
                RAISE EXCEPTION 'That SHA number is already registered to another patient. Only a child registered by a parent or guardian may share a SHA number.'
                    USING ERRCODE = 'P0001';
            END IF;

            -- Cannot take a SHA number already registered to an unrelated guardian's child
            SELECT patient_id, guardian_patient_id, guardian_name
              INTO v_child_match
              FROM patients
             WHERE is_dependent
               AND patient_id <> v_self_id
               AND sha_number IS NOT NULL
               AND UPPER(REGEXP_REPLACE(BTRIM(sha_number), '\s+', '', 'g')) = v_sha_norm
               AND (
                   (guardian_patient_id IS NOT NULL AND guardian_patient_id <> v_self_id)
                   OR (guardian_patient_id IS NULL AND LOWER(BTRIM(COALESCE(guardian_name, ''))) <> v_full_name)
               )
             LIMIT 1;

            IF FOUND THEN
                RAISE EXCEPTION 'That SHA number is already in use by a dependent child registered under a different parent or guardian.'
                    USING ERRCODE = 'P0001';
            END IF;
        END IF;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_patients_enforce_identity_rules ON patients;
CREATE TRIGGER trg_patients_enforce_identity_rules
    BEFORE INSERT OR UPDATE ON patients
    FOR EACH ROW
    EXECUTE FUNCTION enforce_patient_identity_uniqueness();

COMMENT ON COLUMN patients.is_dependent IS
    'TRUE only for a minor child (<18) registered under a parent or guardian who may share the guardian National ID / SHA number.';
COMMENT ON COLUMN patients.guardian_patient_id IS
    'Optional link to the parent or guardian patient record when they are also registered as a patient.';
COMMENT ON COLUMN patients.guardian_relationship IS
    'Relationship of the person registering a child dependant: parent or guardian.';

COMMIT;
