-- ============================================================
--  073 — Security & Performance Hardening Indexes
-- ------------------------------------------------------------
--  Adds targeted B-tree, functional (LOWER / varchar_pattern_ops),
--  and partial indexes for the highest-traffic clinical, pharmacy,
--  IFRS ledger, and authentication/security paths:
--    • Auth login & brute-force lockout (users, login_attempts,
--      remember_tokens, password_resets, login_codes)
--    • Clinical search & queues (patients, lab_orders,
--      lab_order_items, admissions, visit_charges)
--    • Pharmacy catalog & billing (products, invoices,
--      insurance_claims, journal_lines)
--
--  Strictly idempotent (IF NOT EXISTS) so repeated migrate.php
--  runs report "Everything already up to date."
-- ============================================================

-- ── Authentication & Security Hot Paths ─────────────────────
CREATE INDEX IF NOT EXISTS idx_users_email_lower
    ON users (LOWER(email));

CREATE INDEX IF NOT EXISTS idx_users_username_lower
    ON users (LOWER(username))
    WHERE username IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_login_attempts_failed_identifier
    ON login_attempts (identifier, attempted_at DESC)
    WHERE NOT successful;

CREATE INDEX IF NOT EXISTS idx_login_attempts_failed_ip
    ON login_attempts (ip_address, attempted_at DESC)
    WHERE NOT successful;

CREATE INDEX IF NOT EXISTS idx_remember_tokens_user_id
    ON remember_tokens (user_id);

CREATE INDEX IF NOT EXISTS idx_remember_tokens_expires_at
    ON remember_tokens (expires_at);

CREATE INDEX IF NOT EXISTS idx_password_resets_user_id
    ON password_resets (user_id);

CREATE INDEX IF NOT EXISTS idx_password_resets_expires_at
    ON password_resets (expires_at);

CREATE INDEX IF NOT EXISTS idx_login_codes_user_active
    ON login_codes (user_id, expires_at DESC)
    WHERE consumed_at IS NULL;

-- ── Pharmacy Catalog & Dispensing Search ────────────────────
CREATE INDEX IF NOT EXISTS idx_products_active_type_stock
    ON products (is_active, product_type, stock_quantity);

CREATE INDEX IF NOT EXISTS idx_products_sku_lower
    ON products (LOWER(sku) varchar_pattern_ops)
    WHERE sku IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_products_name_lower
    ON products (LOWER(name) varchar_pattern_ops);

-- ── Clinical & Hospital Queues ──────────────────────────────
CREATE INDEX IF NOT EXISTS idx_patients_first_name_lower
    ON patients (LOWER(first_name) varchar_pattern_ops);

CREATE INDEX IF NOT EXISTS idx_patients_last_name_lower
    ON patients (LOWER(last_name) varchar_pattern_ops);

CREATE INDEX IF NOT EXISTS idx_patients_phone
    ON patients (phone)
    WHERE phone IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_patients_sha_number
    ON patients (sha_number)
    WHERE sha_number IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_lab_orders_queue
    ON lab_orders (status, priority, ordered_at DESC);

CREATE INDEX IF NOT EXISTS idx_lab_order_items_abnormal
    ON lab_order_items (abnormal_flag, order_id)
    WHERE abnormal_flag <> 'normal';

CREATE INDEX IF NOT EXISTS idx_admissions_ward_admitted
    ON admissions (ward_id, admitted_at DESC);

CREATE INDEX IF NOT EXISTS idx_admissions_ward_discharged
    ON admissions (ward_id, discharged_at DESC)
    WHERE discharged_at IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_visit_charges_recorded_at
    ON visit_charges (recorded_at DESC);

CREATE INDEX IF NOT EXISTS idx_visit_charges_patient_id
    ON visit_charges (patient_id);

-- ── Billing, Claims & IFRS General Ledger ───────────────────
CREATE INDEX IF NOT EXISTS idx_invoices_patient_id
    ON invoices (patient_id)
    WHERE patient_id IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_invoices_visit_id
    ON invoices (visit_id)
    WHERE visit_id IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_insurance_claims_open_service_date
    ON insurance_claims (service_date)
    WHERE status IN ('draft', 'submitted', 'approved', 'partially_approved');

CREATE INDEX IF NOT EXISTS idx_journal_lines_account_entry
    ON journal_lines (account_id, entry_id);
