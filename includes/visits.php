<?php

/**
 * ============================================================
 *  Clinical Visits, Triage, Vitals & Diagnoses
 * ------------------------------------------------------------
 *  The clinical encounter hub built on migration 064 (`visits`,
 *  `visit_diagnoses`) and migration 071 (`visit_vitals`,
 *  triage priority, chief complaint, clinical notes, disposition).
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/patients.php';
require_once __DIR__ . '/documents.php';

const VISIT_TYPES = [
    'outpatient' => 'Outpatient (OPD)',
    'pharmacy'   => 'Pharmacy Consult',
    'emergency'  => 'Emergency',
    'review'     => 'Follow-up Review',
    'inpatient'  => 'Inpatient / Ward',
];

const VISIT_STATUSES = [
    'open'      => 'Open / Active',
    'closed'    => 'Closed',
    'cancelled' => 'Cancelled',
];

const TRIAGE_PRIORITIES = [
    'routine'   => 'Routine',
    'urgent'    => 'Urgent',
    'emergency' => 'Emergency',
];

const VISIT_DISPOSITIONS = [
    'discharged' => 'Discharged home',
    'follow_up'  => 'Discharged with follow-up',
    'admitted'   => 'Admitted to ward',
    'referred'   => 'Referred to specialist / facility',
    'left_ama'   => 'Left against medical advice',
];

/** Next sequential visit number: "VIS-2026-0001". */
function visit_next_number(): string
{
    if (function_exists('next_document_number') && table_exists('document_sequences')) {
        return next_document_number('visits', 'visit_number', 'VIS');
    }
    $year = date('Y');
    $n = (int) db_value(
        "SELECT COALESCE(MAX(NULLIF(regexp_replace(visit_number, '^VIS-\\d{4}-', ''), '')::INT), 0)
           FROM visits WHERE visit_number LIKE :p",
        [':p' => 'VIS-' . $year . '-%']
    );
    return sprintf('VIS-%s-%04d', $year, $n + 1);
}

/** Calculate BMI (kg/m^2) when both weight and height are available. */
function vitals_bmi(?float $weightKg, ?float $heightCm): ?float
{
    if (!$weightKg || !$heightCm || $weightKg <= 0 || $heightCm <= 0) {
        return null;
    }
    $m = $heightCm / 100.0;
    return round($weightKg / ($m * $m), 1);
}

/**
 * Evaluate vital sign thresholds for visual clinical flags.
 * Returns map of metric => '' | 'warn' | 'danger'.
 */
function vitals_flags(array $v): array
{
    $flags = [
        'temp' => '', 'bp' => '', 'pulse' => '', 'rr' => '', 'spo2' => '', 'glucose' => '',
    ];

    if ($v['temperature_c'] !== null && $v['temperature_c'] !== '') {
        $t = (float) $v['temperature_c'];
        if ($t >= 39.0 || $t < 35.5) $flags['temp'] = 'danger';
        elseif ($t >= 37.8 || $t < 36.0) $flags['temp'] = 'warn';
    }
    if ($v['bp_systolic'] !== null || $v['bp_diastolic'] !== null) {
        $sys = (int) ($v['bp_systolic'] ?? 0);
        $dia = (int) ($v['bp_diastolic'] ?? 0);
        if (($sys >= 180 || ($sys > 0 && $sys < 90)) || ($dia >= 120 || ($dia > 0 && $dia < 60))) {
            $flags['bp'] = 'danger';
        } elseif ($sys >= 140 || $dia >= 90) {
            $flags['bp'] = 'warn';
        }
    }
    if ($v['pulse_bpm'] !== null && $v['pulse_bpm'] !== '') {
        $p = (int) $v['pulse_bpm'];
        if ($p > 120 || $p < 50) $flags['pulse'] = 'danger';
        elseif ($p > 100 || $p < 60) $flags['pulse'] = 'warn';
    }
    if ($v['respiratory_rate'] !== null && $v['respiratory_rate'] !== '') {
        $r = (int) $v['respiratory_rate'];
        if ($r > 28 || $r < 10) $flags['rr'] = 'danger';
        elseif ($r > 20 || $r < 12) $flags['rr'] = 'warn';
    }
    if ($v['spo2_pct'] !== null && $v['spo2_pct'] !== '') {
        $s = (int) $v['spo2_pct'];
        if ($s < 90) $flags['spo2'] = 'danger';
        elseif ($s < 95) $flags['spo2'] = 'warn';
    }
    if ($v['blood_glucose'] !== null && $v['blood_glucose'] !== '') {
        $g = (float) $v['blood_glucose'];
        if ($g < 3.9 || $g >= 14.0) $flags['glucose'] = 'danger';
        elseif ($g >= 11.1) $flags['glucose'] = 'warn';
    }

    return $flags;
}

/**
 * Create a new clinical visit, optionally recording initial triage vitals.
 *
 * @return array{ok: bool, message: string, visit_id: ?int, visit_number: ?string}
 */
function visit_create(array $in): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m, 'visit_id' => null, 'visit_number' => null];

    $patientId = (int) ($in['patient_id'] ?? 0);
    if ($patientId <= 0 || !patient_get($patientId)) {
        return $fail('Select a registered patient first.');
    }

    $type = (string) ($in['visit_type'] ?? 'outpatient');
    if (!array_key_exists($type, VISIT_TYPES)) {
        $type = 'outpatient';
    }

    $triage = (string) ($in['triage_priority'] ?? 'routine');
    if (!array_key_exists($triage, TRIAGE_PRIORITIES)) {
        $triage = 'routine';
    }

    $deptId = (int) ($in['department_id'] ?? 0) ?: null;
    $attendingId = (int) ($in['attending_by'] ?? 0) ?: null;
    $referredBy = trim((string) ($in['referred_by'] ?? '')) ?: null;
    $complaint = trim((string) ($in['chief_complaint'] ?? '')) ?: null;
    $notes = trim((string) ($in['notes'] ?? '')) ?: null;

    $me = function_exists('current_user') ? current_user() : null;
    $uid = $me['id'] ?? null;

    $pdo = db();
    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $number = visit_next_number();
        $visitId = (int) db_value(
            "INSERT INTO visits
                (visit_number, patient_id, visit_type, status, triage_priority,
                 department_id, attending_by, referred_by, chief_complaint, notes, created_by)
             VALUES
                (:num, :pid, :type, 'open', :triage,
                 :dept, :att, :ref, :cc, :notes, :by)
             RETURNING visit_id",
            [
                ':num'    => $number,
                ':pid'    => $patientId,
                ':type'   => $type,
                ':triage' => $triage,
                ':dept'   => $deptId,
                ':att'    => $attendingId ?: $uid,
                ':ref'    => $referredBy,
                ':cc'     => $complaint,
                ':notes'  => $notes,
                ':by'     => $uid,
            ]
        );

        // Optional initial triage vitals captured on check-in
        $hasVitals = false;
        foreach (['temperature_c', 'bp_systolic', 'bp_diastolic', 'pulse_bpm', 'respiratory_rate', 'spo2_pct', 'weight_kg', 'height_cm', 'blood_glucose'] as $vk) {
            if (isset($in[$vk]) && trim((string) $in[$vk]) !== '') {
                $hasVitals = true;
                break;
            }
        }
        if ($hasVitals && table_exists('visit_vitals')) {
            $vres = visit_add_vitals($visitId, $in);
            if (!$vres['ok']) {
                if ($startedTx) $pdo->rollBack();
                return $fail($vres['message']);
            }
        }

        if ($startedTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[VISITS] create failed: ' . $e->getMessage());
        return $fail('Could not create the clinical visit. Please try again.');
    }

    if (function_exists('audit_log')) {
        audit_log('visit_created', 'visit', $visitId);
    }

    return [
        'ok'           => true,
        'message'      => 'Visit ' . $number . ' opened.',
        'visit_id'     => $visitId,
        'visit_number' => $number,
    ];
}

/** Fetch one visit with patient, department and clinician context. */
function visit_get(int $id): ?array
{
    if (!table_exists('visits')) {
        return null;
    }
    $row = db_one(
        "SELECT v.*,
                p.patient_number, p.first_name, p.last_name, p.date_of_birth,
                p.sex, p.phone AS patient_phone, p.sha_number, p.blood_group,
                p.allergies, p.chronic_conditions,
                d.name AS department_name,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS attending_name
           FROM visits v
           JOIN patients p ON p.patient_id = v.patient_id
           LEFT JOIN departments d ON d.department_id = v.department_id
           LEFT JOIN users u ON u.user_id = v.attending_by
          WHERE v.visit_id = :id",
        [':id' => $id]
    );
    return $row ?: null;
}

/** Update clinical consultation details, triage or close/reopen visit. */
function visit_update_clinical(int $visitId, array $in): array
{
    $visit = visit_get($visitId);
    if (!$visit) {
        return ['ok' => false, 'message' => 'Visit not found.'];
    }

    $type = array_key_exists((string) ($in['visit_type'] ?? ''), VISIT_TYPES)
        ? (string) $in['visit_type']
        : (string) $visit['visit_type'];

    $triage = array_key_exists((string) ($in['triage_priority'] ?? ''), TRIAGE_PRIORITIES)
        ? (string) $in['triage_priority']
        : (string) ($visit['triage_priority'] ?? 'routine');

    $status = array_key_exists((string) ($in['status'] ?? ''), VISIT_STATUSES)
        ? (string) $in['status']
        : (string) $visit['status'];

    $disposition = trim((string) ($in['disposition'] ?? ''));
    if ($disposition !== '' && !array_key_exists($disposition, VISIT_DISPOSITIONS)) {
        $disposition = '';
    }

    $followUp = trim((string) ($in['follow_up_date'] ?? ''));
    if ($followUp !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $followUp) || strtotime($followUp) === false)) {
        return ['ok' => false, 'message' => 'Follow-up date is not a valid date.'];
    }

    $deptId = array_key_exists('department_id', $in)
        ? ((int) $in['department_id'] ?: null)
        : $visit['department_id'];

    $attendingId = array_key_exists('attending_by', $in)
        ? ((int) $in['attending_by'] ?: null)
        : $visit['attending_by'];

    $endedSql = $status === 'open' ? 'NULL' : 'COALESCE(ended_at, NOW())';

    try {
        db_run(
            "UPDATE visits
                SET visit_type      = :type,
                    triage_priority = :triage,
                    status          = :status,
                    department_id   = :dept,
                    attending_by    = :att,
                    referred_by     = :ref,
                    chief_complaint = :cc,
                    clinical_notes  = :cnotes,
                    notes           = :notes,
                    disposition     = :disp,
                    follow_up_date  = :fup,
                    ended_at        = $endedSql
              WHERE visit_id = :id",
            [
                ':type'   => $type,
                ':triage' => $triage,
                ':status' => $status,
                ':dept'   => $deptId,
                ':att'    => $attendingId,
                ':ref'    => trim((string) ($in['referred_by'] ?? $visit['referred_by'] ?? '')) ?: null,
                ':cc'     => trim((string) ($in['chief_complaint'] ?? $visit['chief_complaint'] ?? '')) ?: null,
                ':cnotes' => trim((string) ($in['clinical_notes'] ?? $visit['clinical_notes'] ?? '')) ?: null,
                ':notes'  => trim((string) ($in['notes'] ?? $visit['notes'] ?? '')) ?: null,
                ':disp'   => $disposition !== '' ? $disposition : null,
                ':fup'    => $followUp !== '' ? $followUp : null,
                ':id'     => $visitId,
            ]
        );
        if (function_exists('audit_log')) {
            audit_log('visit_updated', 'visit', $visitId);
        }
        return ['ok' => true, 'message' => 'Visit clinical chart updated.'];
    } catch (Throwable $e) {
        error_log('[VISITS] update failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not save visit changes.'];
    }
}

/** Record a set of patient vitals on a visit. */
function visit_add_vitals(int $visitId, array $in): array
{
    if (!table_exists('visit_vitals')) {
        return ['ok' => false, 'message' => 'Vitals table is not installed yet. Run database migrations.'];
    }

    $patientId = (int) db_value('SELECT patient_id FROM visits WHERE visit_id = :id', [':id' => $visitId]);
    if ($patientId <= 0) {
        return ['ok' => false, 'message' => 'Visit not found.'];
    }

    $numOrNull = static function (string $key, float $min, float $max, string $label) use ($in): array {
        $raw = trim((string) ($in[$key] ?? ''));
        if ($raw === '') {
            return ['ok' => true, 'val' => null];
        }
        if (!is_numeric($raw)) {
            return ['ok' => false, 'err' => "$label must be a number."];
        }
        $v = (float) $raw;
        if ($v < $min || $v > $max) {
            return ['ok' => false, 'err' => "$label must be between $min and $max."];
        }
        return ['ok' => true, 'val' => $v];
    };

    $specs = [
        'temperature_c'    => [25.0, 45.0, 'Temperature (°C)'],
        'bp_systolic'      => [30, 300, 'Systolic BP'],
        'bp_diastolic'     => [20, 200, 'Diastolic BP'],
        'pulse_bpm'        => [20, 260, 'Pulse (bpm)'],
        'respiratory_rate' => [4, 80, 'Respiratory rate'],
        'spo2_pct'         => [30, 100, 'SpO2 (%)'],
        'weight_kg'        => [0.1, 500, 'Weight (kg)'],
        'height_cm'        => [20, 300, 'Height (cm)'],
        'blood_glucose'    => [0.5, 100, 'Blood glucose'],
    ];

    $vals = [];
    $anyValue = false;
    foreach ($specs as $k => [$min, $max, $label]) {
        $chk = $numOrNull($k, (float) $min, (float) $max, $label);
        if (!$chk['ok']) {
            return ['ok' => false, 'message' => $chk['err']];
        }
        $vals[$k] = $chk['val'];
        if ($chk['val'] !== null) {
            $anyValue = true;
        }
    }

    if (!$anyValue) {
        return ['ok' => false, 'message' => 'Enter at least one vital sign measurement.'];
    }

    $me = function_exists('current_user') ? current_user() : null;
    $uid = $me['id'] ?? null;

    try {
        db_run(
            "INSERT INTO visit_vitals
                (visit_id, patient_id, temperature_c, bp_systolic, bp_diastolic,
                 pulse_bpm, respiratory_rate, spo2_pct, weight_kg, height_cm,
                 blood_glucose, notes, recorded_by)
             VALUES
                (:vid, :pid, :temp, :sys, :dia,
                 :pulse, :rr, :spo2, :wt, :ht,
                 :gluc, :notes, :by)",
            [
                ':vid'   => $visitId,
                ':pid'   => $patientId,
                ':temp'  => $vals['temperature_c'],
                ':sys'   => $vals['bp_systolic'] !== null ? (int) round($vals['bp_systolic']) : null,
                ':dia'   => $vals['bp_diastolic'] !== null ? (int) round($vals['bp_diastolic']) : null,
                ':pulse' => $vals['pulse_bpm'] !== null ? (int) round($vals['pulse_bpm']) : null,
                ':rr'    => $vals['respiratory_rate'] !== null ? (int) round($vals['respiratory_rate']) : null,
                ':spo2'  => $vals['spo2_pct'] !== null ? (int) round($vals['spo2_pct']) : null,
                ':wt'    => $vals['weight_kg'],
                ':ht'    => $vals['height_cm'],
                ':gluc'  => $vals['blood_glucose'],
                ':notes' => trim((string) ($in['vital_notes'] ?? $in['notes'] ?? '')) ?: null,
                ':by'    => $uid,
            ]
        );
        return ['ok' => true, 'message' => 'Vitals recorded.'];
    } catch (Throwable $e) {
        error_log('[VISITS] vitals failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not record vitals.'];
    }
}

/** Vitals history for a visit, newest first. */
function visit_vitals_list(int $visitId): array
{
    if (!table_exists('visit_vitals')) {
        return [];
    }
    return db_all(
        "SELECT vv.*, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS recorded_by_name
           FROM visit_vitals vv
           LEFT JOIN users u ON u.user_id = vv.recorded_by
          WHERE vv.visit_id = :vid
          ORDER BY vv.recorded_at DESC",
        [':vid' => $visitId]
    );
}

/** Latest vitals reading for a patient across all visits. */
function patient_latest_vitals(int $patientId): ?array
{
    if (!table_exists('visit_vitals')) {
        return null;
    }
    $row = db_one(
        "SELECT vv.*, v.visit_number,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS recorded_by_name
           FROM visit_vitals vv
           JOIN visits v ON v.visit_id = vv.visit_id
           LEFT JOIN users u ON u.user_id = vv.recorded_by
          WHERE vv.patient_id = :pid
          ORDER BY vv.recorded_at DESC
          LIMIT 1",
        [':pid' => $patientId]
    );
    return $row ?: null;
}

/** Add a coded or free-text diagnosis to a visit. */
function visit_add_diagnosis(int $visitId, array $in): array
{
    $desc = trim((string) ($in['description'] ?? ''));
    if ($desc === '') {
        return ['ok' => false, 'message' => 'Diagnosis description is required.'];
    }
    $code = trim((string) ($in['code'] ?? '')) ?: null;
    $system = trim((string) ($in['code_system'] ?? 'icd10')) ?: 'icd10';
    $isPrimary = !empty($in['is_primary']);

    $me = function_exists('current_user') ? current_user() : null;
    $uid = $me['id'] ?? null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($isPrimary) {
            db_run('UPDATE visit_diagnoses SET is_primary = FALSE WHERE visit_id = :vid AND is_primary', [':vid' => $visitId]);
        }
        db_run(
            "INSERT INTO visit_diagnoses (visit_id, code_system, code, description, is_primary, recorded_by)
             VALUES (:vid, :sys, :code, :desc, :prim, :by)",
            [
                ':vid'  => $visitId,
                ':sys'  => substr($system, 0, 20),
                ':code' => $code ? substr(strtoupper($code), 0, 20) : null,
                ':desc' => substr($desc, 0, 255),
                ':prim' => $isPrimary ? 't' : 'f',
                ':by'   => $uid,
            ]
        );
        $pdo->commit();
        return ['ok' => true, 'message' => 'Diagnosis added.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[VISITS] diagnosis failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not add diagnosis.'];
    }
}

/** Remove a diagnosis entry from a visit. */
function visit_delete_diagnosis(int $diagnosisId, int $visitId): bool
{
    db_run(
        'DELETE FROM visit_diagnoses WHERE diagnosis_id = :did AND visit_id = :vid',
        [':did' => $diagnosisId, ':vid' => $visitId]
    );
    return true;
}

/** Diagnoses for a visit, primary first. */
function visit_diagnoses_list(int $visitId): array
{
    if (!table_exists('visit_diagnoses')) {
        return [];
    }
    return db_all(
        "SELECT vd.*, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS recorded_by_name
           FROM visit_diagnoses vd
           LEFT JOIN users u ON u.user_id = vd.recorded_by
          WHERE vd.visit_id = :vid
          ORDER BY vd.is_primary DESC, vd.recorded_at ASC",
        [':vid' => $visitId]
    );
}

/** Build shared WHERE clause for visit list queries. */
function visit_where(array $filters, array &$params): string
{
    $where = [];
    if (!empty($filters['status']) && array_key_exists($filters['status'], VISIT_STATUSES)) {
        $where[] = 'v.status = :status';
        $params[':status'] = $filters['status'];
    }
    if (!empty($filters['visit_type']) && array_key_exists($filters['visit_type'], VISIT_TYPES)) {
        $where[] = 'v.visit_type = :vtype';
        $params[':vtype'] = $filters['visit_type'];
    }
    if (!empty($filters['triage']) && array_key_exists($filters['triage'], TRIAGE_PRIORITIES)) {
        $where[] = 'v.triage_priority = :triage';
        $params[':triage'] = $filters['triage'];
    }
    if (!empty($filters['q'])) {
        $q = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim((string) $filters['q']))) . '%';
        $where[] = "(LOWER(v.visit_number) LIKE :q
                  OR LOWER(p.first_name) LIKE :q
                  OR LOWER(COALESCE(p.last_name, '')) LIKE :q
                  OR LOWER(p.patient_number) LIKE :q
                  OR LOWER(COALESCE(v.chief_complaint, '')) LIKE :q)";
        $params[':q'] = $q;
    }
    return $where ? 'WHERE ' . implode(' AND ', $where) : '';
}

function visit_count(array $filters = []): int
{
    if (!table_exists('visits')) return 0;
    $params = [];
    $w = visit_where($filters, $params);
    return (int) db_value(
        "SELECT COUNT(*) FROM visits v JOIN patients p ON p.patient_id = v.patient_id $w",
        $params
    );
}

function visit_list(array $filters = [], int $limit = 25, int $offset = 0): array
{
    if (!table_exists('visits')) return [];
    $params = [];
    $w = visit_where($filters, $params);
    $order = ($filters['status'] ?? '') === 'open'
        ? "CASE v.triage_priority WHEN 'emergency' THEN 0 WHEN 'urgent' THEN 1 ELSE 2 END, v.started_at ASC"
        : 'v.started_at DESC';

    return db_all(
        "SELECT v.*,
                p.patient_number, p.first_name, p.last_name, p.date_of_birth, p.allergies,
                d.name AS department_name,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS attending_name,
                (SELECT description FROM visit_diagnoses vd
                  WHERE vd.visit_id = v.visit_id
                  ORDER BY vd.is_primary DESC, vd.diagnosis_id ASC LIMIT 1) AS primary_diagnosis,
                (SELECT COUNT(*) FROM prescriptions rx WHERE rx.visit_id = v.visit_id) AS rx_count
           FROM visits v
           JOIN patients p ON p.patient_id = v.patient_id
           LEFT JOIN departments d ON d.department_id = v.department_id
           LEFT JOIN users u ON u.user_id = v.attending_by
           $w
          ORDER BY $order
          LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
        $params
    );
}

/** Counts for the visit queue chips. */
function visit_queue_counts(): array
{
    $empty = ['open' => 0, 'emergency' => 0, 'urgent' => 0, 'today' => 0, 'closed' => 0, 'all' => 0];
    if (!table_exists('visits')) return $empty;
    $row = db_one(
        "SELECT COUNT(*)                                                              AS all_cnt,
                COUNT(*) FILTER (WHERE status = 'open')                               AS open_cnt,
                COUNT(*) FILTER (WHERE status = 'open' AND triage_priority = 'emergency') AS emerg_cnt,
                COUNT(*) FILTER (WHERE status = 'open' AND triage_priority = 'urgent')    AS urgent_cnt,
                COUNT(*) FILTER (WHERE started_at::date = CURRENT_DATE)               AS today_cnt,
                COUNT(*) FILTER (WHERE status = 'closed')                             AS closed_cnt
           FROM visits"
    );
    return [
        'open'      => (int) ($row['open_cnt'] ?? 0),
        'emergency' => (int) ($row['emerg_cnt'] ?? 0),
        'urgent'    => (int) ($row['urgent_cnt'] ?? 0),
        'today'     => (int) ($row['today_cnt'] ?? 0),
        'closed'    => (int) ($row['closed_cnt'] ?? 0),
        'all'       => (int) ($row['all_cnt'] ?? 0),
    ];
}

/* ─────────────────────────────────────────────────────────────
 *  Consolidated Clinical Visit Charges & Hospital Billing
 * ──────────────────────────────────────────────────────────── */

const VISIT_CHARGE_TYPES = [
    'consultation' => 'Consultation Fee',
    'laboratory'   => 'Laboratory Test',
    'imaging'      => 'Imaging / Radiology',
    'bed_ward'     => 'Ward / Bed Fee',
    'procedure'    => 'Clinical Procedure / Dressing',
    'pharmacy'     => 'Ward Medication',
    'other'        => 'Other Hospital Charge',
];

function visit_charges_list(int $visitId): array
{
    if (!table_exists('visit_charges')) return [];
    return db_all(
        "SELECT vc.*, inv.invoice_number
           FROM visit_charges vc
           LEFT JOIN invoices inv ON inv.invoice_id = vc.invoice_id
          WHERE vc.visit_id = :vid
          ORDER BY vc.recorded_at ASC, vc.charge_id ASC",
        [':vid' => $visitId]
    );
}

function visit_add_charge(int $visitId, array $in): array
{
    if (!table_exists('visit_charges')) {
        return ['ok' => false, 'message' => 'Visit charges table is not installed yet.'];
    }
    $pid = (int) db_value('SELECT patient_id FROM visits WHERE visit_id = :v', [':v' => $visitId]);
    if ($pid <= 0) return ['ok' => false, 'message' => 'Visit not found.'];

    $type = array_key_exists((string) ($in['charge_type'] ?? ''), VISIT_CHARGE_TYPES)
        ? (string) $in['charge_type'] : 'consultation';
    $desc = trim((string) ($in['description'] ?? ''));
    if ($desc === '') $desc = VISIT_CHARGE_TYPES[$type];
    $qty  = max(0.01, round((float) ($in['quantity'] ?? 1), 2));
    $unit = max(0.0, round((float) ($in['unit_price'] ?? 0), 2));

    db_run(
        "INSERT INTO visit_charges (visit_id, patient_id, charge_type, description, quantity, unit_price, recorded_by)
         VALUES (:v, :p, :t, :d, :q, :u, :by)",
        [
            ':v' => $visitId, ':p' => $pid, ':t' => $type,
            ':d' => mb_substr($desc, 0, 255), ':q' => $qty, ':u' => $unit,
            ':by' => current_user()['id'] ?? null,
        ]
    );
    return ['ok' => true, 'message' => 'Charge added to visit bill.'];
}

function visit_delete_charge(int $chargeId, int $visitId): bool
{
    db_run('DELETE FROM visit_charges WHERE charge_id = :c AND visit_id = :v AND invoice_id IS NULL', [':c' => $chargeId, ':v' => $visitId]);
    return true;
}

/**
 * Ensure a service-type product exists for a hospital charge category
 * so consolidated hospital bills create real, auditable invoices
 * without touching physical pharmacy stock.
 */
function visit_billing_service_product(string $chargeType): int
{
    $sku = 'HOSP-' . strtoupper($chargeType);
    $existing = db_value('SELECT product_id FROM products WHERE sku = :s LIMIT 1', [':s' => $sku]);
    if ($existing) {
        return (int) $existing;
    }
    $name = VISIT_CHARGE_TYPES[$chargeType] ?? 'Hospital Service';
    return (int) db_value(
        "INSERT INTO products (name, sku, product_type, cost_price, selling_price, stock_quantity, is_active)
         VALUES (:n, :s, 'service', 0, 0, 0, TRUE)
         RETURNING product_id",
        [':n' => $name, ':s' => $sku]
    );
}

/**
 * Consolidate all unbilled visit charges into one payable hospital invoice.
 *
 * @return array{ok: bool, message: string, invoice_id: ?int}
 */
function visit_bill_charges_to_invoice(int $visitId): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m, 'invoice_id' => null];
    $visit = visit_get($visitId);
    if (!$visit) return $fail('Visit not found.');

    $unbilled = db_all(
        'SELECT * FROM visit_charges WHERE visit_id = :v AND invoice_id IS NULL ORDER BY charge_id',
        [':v' => $visitId]
    );
    if (!$unbilled) {
        return $fail('There are no unbilled clinical charges on this visit.');
    }

    // Resolve billing customer: patient's linked customer or walk-in customer
    $customerId = (int) db_value('SELECT customer_id FROM patients WHERE patient_id = :p', [':p' => (int) $visit['patient_id']]);
    if (!$customerId && column_exists('customers', 'is_walk_in')) {
        $customerId = (int) db_value('SELECT customer_id FROM customers WHERE is_walk_in LIMIT 1');
    }
    if (!$customerId) {
        return $fail('No billing customer or walk-in customer is configured.');
    }

    // Group charges by charge_type so each maps to a unique service product_id (satisfying ux_invoice_items_product)
    $grouped = [];
    $grandTotal = 0.0;
    foreach ($unbilled as $ch) {
        $ct = (string) $ch['charge_type'];
        $amt = round((float) $ch['amount'], 2);
        $grandTotal += $amt;
        if (!isset($grouped[$ct])) {
            $grouped[$ct] = ['amount' => 0.0, 'notes' => []];
        }
        $grouped[$ct]['amount'] += $amt;
        $grouped[$ct]['notes'][] = $ch['description'] . ' (' . num($ch['quantity'], 2) . ' x ' . num($ch['unit_price'], 2) . ')';
    }
    $grandTotal = round($grandTotal, 2);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $num = next_document_number('invoices', 'invoice_number', 'INV');
        $uid = current_user()['id'] ?? null;

        $invId = (int) db_value(
            "INSERT INTO invoices
                (invoice_number, customer_id, issued_by, issue_date, due_date,
                 subtotal, discount_amount, tax_amount, tax_rate, total_amount,
                 status, patient_id, visit_id, notes)
             VALUES
                (:num, :cust, :u, CURRENT_DATE, CURRENT_DATE + :terms * INTERVAL '1 day',
                 :sub, 0, 0, 0, :tot,
                 'issued', :pid, :vid, :notes)
             RETURNING invoice_id",
            [
                ':num'   => $num,
                ':cust'  => $customerId,
                ':u'     => $uid,
                ':terms' => INVOICE_PAYMENT_TERMS_DAYS,
                ':sub'   => $grandTotal,
                ':tot'   => $grandTotal,
                ':pid'   => (int) $visit['patient_id'],
                ':vid'   => $visitId,
                ':notes' => 'Consolidated clinical bill for visit ' . $visit['visit_number'],
            ]
        );

        foreach ($grouped as $ct => $grp) {
            $svcProdId = visit_billing_service_product($ct);
            $noteStr   = mb_substr(implode('; ', $grp['notes']), 0, 500);
            db_run(
                'INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_price, discount, note)
                 VALUES (:inv, :p, 1, :u, 0, :note)',
                [':inv' => $invId, ':p' => $svcProdId, ':u' => round($grp['amount'], 2), ':note' => $noteStr]
            );
        }

        $chargeIds = implode(',', array_map(fn($c) => (int) $c['charge_id'], $unbilled));
        db_run("UPDATE visit_charges SET invoice_id = :inv WHERE charge_id IN ($chargeIds)", [':inv' => $invId]);

        $pdo->commit();
        if (function_exists('audit_log')) {
            audit_log('visit_billed', 'invoice', $invId);
        }
        return ['ok' => true, 'message' => "Hospital invoice $num generated for " . money($grandTotal) . '.', 'invoice_id' => $invId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[VISITS] billing failed: ' . $e->getMessage());
        return $fail('Could not generate hospital invoice.');
    }
}
