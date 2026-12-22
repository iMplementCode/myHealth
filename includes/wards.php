<?php

/**
 * ============================================================
 *  Inpatient Wards, Beds, Admissions & Nursing / MAR Notes
 * ------------------------------------------------------------
 *  Manages hospital bed occupancy, atomic admissions and bed
 *  transfers, discharge summaries, and bedside nursing/doctor
 *  round/MAR notes (migration 072).
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/patients.php';
require_once __DIR__ . '/documents.php';

const WARD_TYPES = [
    'general'   => 'General Medical',
    'maternity' => 'Maternity',
    'pediatric' => 'Paediatric',
    'surgical'  => 'Surgical',
    'private'   => 'Private Suite',
    'icu'       => 'ICU / HDU',
    'isolation' => 'Isolation',
];

const BED_STATUSES = [
    'available'   => 'Available',
    'occupied'    => 'Occupied',
    'cleaning'    => 'Cleaning',
    'maintenance' => 'Maintenance',
];

const ADMISSION_STATUSES = [
    'admitted'    => 'Admitted',
    'discharged'  => 'Discharged',
    'transferred' => 'Transferred',
    'deceased'    => 'Deceased',
];

const NURSING_NOTE_TYPES = [
    'nursing'      => 'Nursing Note',
    'doctor_round' => 'Doctor Ward Round',
    'mar'          => 'Medication Admin (MAR)',
    'progress'     => 'Clinical Progress',
    'handover'     => 'Shift Handover',
];

function admission_next_number(): string
{
    if (function_exists('next_document_number') && table_exists('document_sequences')) {
        return next_document_number('admissions', 'admission_number', 'ADM');
    }
    $year = date('Y');
    $n = (int) db_value(
        "SELECT COALESCE(MAX(NULLIF(regexp_replace(admission_number, '^ADM-\\d{4}-', ''), '')::INT), 0)
           FROM admissions WHERE admission_number LIKE :p",
        [':p' => 'ADM-' . $year . '-%']
    );
    return sprintf('ADM-%s-%04d', $year, $n + 1);
}

/** Compute billable bed days (minimum 1 day once admitted). */
function admission_days(string $admittedAt, ?string $dischargedAt = null): int
{
    $start = strtotime($admittedAt) ?: time();
    $end   = $dischargedAt ? (strtotime($dischargedAt) ?: time()) : time();
    return max(1, (int) ceil(max(0, $end - $start) / 86400));
}

/** Return all active wards with their beds and current occupant details. */
function wards_with_beds(): array
{
    if (!table_exists('wards') || !table_exists('beds')) return [];

    $wards = db_all('SELECT * FROM wards WHERE is_active ORDER BY name');
    $beds  = db_all(
        "SELECT b.*,
                a.admission_id, a.admission_number, a.admitted_at, a.admission_diagnosis,
                p.patient_id, p.patient_number, p.first_name, p.last_name, p.allergies
           FROM beds b
           LEFT JOIN admissions a ON a.bed_id = b.bed_id AND a.status = 'admitted'
           LEFT JOIN patients p   ON p.patient_id = a.patient_id
          ORDER BY b.ward_id, b.bed_number"
    );

    $byWard = [];
    foreach ($beds as $b) {
        $byWard[(int) $b['ward_id']][] = $b;
    }

    foreach ($wards as &$w) {
        $wb = $byWard[(int) $w['ward_id']] ?? [];
        $tot = count($wb);
        $occ = count(array_filter($wb, fn($x) => $x['status'] === 'occupied'));
        $avl = count(array_filter($wb, fn($x) => $x['status'] === 'available'));
        $cln = count(array_filter($wb, fn($x) => $x['status'] === 'cleaning'));
        $w['beds']          = $wb;
        $w['total_beds']    = $tot;
        $w['occupied']      = $occ;
        $w['available']     = $avl;
        $w['cleaning']      = $cln;
        $w['occupancy_pct'] = $tot > 0 ? round(($occ / $tot) * 100, 1) : 0.0;
    }
    unset($w);

    return $wards;
}

/** Aggregate bed occupancy counts across the whole hospital. */
function wards_occupancy_summary(): array
{
    $empty = ['wards' => 0, 'total_beds' => 0, 'occupied' => 0, 'available' => 0, 'cleaning' => 0, 'maintenance' => 0, 'occupancy_pct' => 0.0];
    if (!table_exists('beds')) return $empty;

    $r = db_one(
        "SELECT COUNT(*) AS total_beds,
                COUNT(*) FILTER (WHERE status = 'occupied')    AS occ,
                COUNT(*) FILTER (WHERE status = 'available')   AS avl,
                COUNT(*) FILTER (WHERE status = 'cleaning')    AS cln,
                COUNT(*) FILTER (WHERE status = 'maintenance') AS mnt
           FROM beds"
    );
    $tot = (int) ($r['total_beds'] ?? 0);
    $occ = (int) ($r['occ'] ?? 0);
    return [
        'wards'         => (int) db_value('SELECT COUNT(*) FROM wards WHERE is_active'),
        'total_beds'    => $tot,
        'occupied'      => $occ,
        'available'     => (int) ($r['avl'] ?? 0),
        'cleaning'      => (int) ($r['cln'] ?? 0),
        'maintenance'   => (int) ($r['mnt'] ?? 0),
        'occupancy_pct' => $tot > 0 ? round(($occ / $tot) * 100, 1) : 0.0,
    ];
}

/** Create a new ward (optionally with an initial count of beds). */
function ward_create(array $in): array
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', trim((string) ($in['code'] ?? ''))));
    $name = trim((string) ($in['name'] ?? ''));
    $type = (string) ($in['ward_type'] ?? 'general');
    $rate = max(0.0, (float) ($in['daily_bed_rate'] ?? 0));
    $bedsCount = max(0, min(60, (int) ($in['initial_beds'] ?? 0)));

    if ($code === '' || $name === '') {
        return ['ok' => false, 'message' => 'Ward code and name are required.'];
    }
    if (!array_key_exists($type, WARD_TYPES)) $type = 'general';

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $wardId = (int) db_value(
            'INSERT INTO wards (code, name, ward_type, daily_bed_rate) VALUES (:c, :n, :t, :r) RETURNING ward_id',
            [':c' => substr($code, 0, 20), ':n' => substr($name, 0, 120), ':t' => $type, ':r' => $rate]
        );
        for ($i = 1; $i <= $bedsCount; $i++) {
            $bNum = sprintf('%s-%02d', $code, $i);
            db_run('INSERT INTO beds (ward_id, bed_number, status) VALUES (:w, :b, \'available\')', [':w' => $wardId, ':b' => $bNum]);
        }
        $pdo->commit();
        return ['ok' => true, 'message' => "Ward $name created" . ($bedsCount ? " with $bedsCount beds." : '.')];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[WARDS] create failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not create ward (check if code or name already exists).'];
    }
}

/** Add a bed to a ward. */
function bed_add(int $wardId, string $bedNumber): array
{
    $bedNumber = strtoupper(trim($bedNumber));
    if ($wardId <= 0 || $bedNumber === '') {
        return ['ok' => false, 'message' => 'Select a ward and enter a bed number.'];
    }
    try {
        db_run(
            "INSERT INTO beds (ward_id, bed_number, status) VALUES (:w, :b, 'available')",
            [':w' => $wardId, ':b' => substr($bedNumber, 0, 30)]
        );
        return ['ok' => true, 'message' => "Bed $bedNumber added."];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'That bed number already exists in this ward.'];
    }
}

/** Update non-occupied bed status (e.g. cleaning -> available or maintenance). */
function bed_set_status(int $bedId, string $status): array
{
    if (!in_array($status, ['available', 'cleaning', 'maintenance'], true)) {
        return ['ok' => false, 'message' => 'Invalid bed status.'];
    }
    $cur = db_value('SELECT status FROM beds WHERE bed_id = :b', [':b' => $bedId]);
    if ($cur === 'occupied') {
        return ['ok' => false, 'message' => 'Cannot change an occupied bed directly — discharge or transfer the patient first.'];
    }
    db_run('UPDATE beds SET status = :s, updated_at = NOW() WHERE bed_id = :b', [':s' => $status, ':b' => $bedId]);
    return ['ok' => true, 'message' => 'Bed marked ' . strtolower(BED_STATUSES[$status]) . '.'];
}

/** Atomically admit a patient to an available bed. */
function admission_admit(array $in): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m, 'admission_id' => null];

    $patientId = (int) ($in['patient_id'] ?? 0);
    $bedId     = (int) ($in['bed_id'] ?? 0);
    if ($patientId <= 0 || !patient_get($patientId)) {
        return $fail('Select a registered patient.');
    }
    if ($bedId <= 0) {
        return $fail('Select an available bed.');
    }

    // Prevent admitting a patient who is already admitted
    $already = db_value("SELECT admission_number FROM admissions WHERE patient_id = :p AND status = 'admitted' LIMIT 1", [':p' => $patientId]);
    if ($already) {
        return $fail("This patient is already admitted ($already). Transfer their bed instead.");
    }

    $visitId = (int) ($in['visit_id'] ?? 0) ?: null;
    $docId   = (int) ($in['admitting_doctor_id'] ?? 0) ?: (current_user()['id'] ?? null);
    $dx      = trim((string) ($in['admission_diagnosis'] ?? '')) ?: null;
    $expDate = trim((string) ($in['expected_discharge_date'] ?? ''));
    if ($expDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate)) {
        $expDate = '';
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $bed = db_one(
            'SELECT b.bed_id, b.ward_id, b.status, w.daily_bed_rate
               FROM beds b JOIN wards w ON w.ward_id = b.ward_id
              WHERE b.bed_id = :b FOR UPDATE',
            [':b' => $bedId]
        );
        if (!$bed) {
            $pdo->rollBack();
            return $fail('Selected bed not found.');
        }
        if ($bed['status'] !== 'available') {
            $pdo->rollBack();
            return $fail('That bed is no longer available. Choose another bed.');
        }

        $rate = isset($in['daily_rate']) && trim((string) $in['daily_rate']) !== ''
            ? max(0.0, (float) $in['daily_rate'])
            : (float) $bed['daily_bed_rate'];

        $num = admission_next_number();
        $uid = current_user()['id'] ?? null;

        $admId = (int) db_value(
            "INSERT INTO admissions
                (admission_number, patient_id, visit_id, ward_id, bed_id, admitting_doctor_id,
                 expected_discharge_date, status, daily_rate, admission_diagnosis, created_by)
             VALUES
                (:num, :pid, :vid, :wid, :bid, :doc,
                 :exp, 'admitted', :rate, :dx, :by)
             RETURNING admission_id",
            [
                ':num'  => $num,
                ':pid'  => $patientId,
                ':vid'  => $visitId,
                ':wid'  => (int) $bed['ward_id'],
                ':bid'  => $bedId,
                ':doc'  => $docId,
                ':exp'  => $expDate !== '' ? $expDate : null,
                ':rate' => $rate,
                ':dx'   => $dx,
                ':by'   => $uid,
            ]
        );

        db_run("UPDATE beds SET status = 'occupied', updated_at = NOW() WHERE bed_id = :b", [':b' => $bedId]);
        if ($visitId) {
            db_run("UPDATE visits SET visit_type = 'inpatient' WHERE visit_id = :v", [':v' => $visitId]);
        }

        $pdo->commit();
        if (function_exists('audit_log')) {
            audit_log('patient_admitted', 'admission', $admId);
        }
        return ['ok' => true, 'message' => "Patient admitted as $num.", 'admission_id' => $admId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[WARDS] admit failed: ' . $e->getMessage());
        return $fail('Could not complete admission.');
    }
}

/** Fetch one inpatient admission with patient, ward, bed and doctor details. */
function admission_get(int $id): ?array
{
    if (!table_exists('admissions')) return null;
    $row = db_one(
        "SELECT a.*,
                p.patient_number, p.first_name, p.last_name, p.date_of_birth,
                p.sex, p.phone AS patient_phone, p.blood_group, p.sha_number,
                p.allergies, p.chronic_conditions,
                w.name AS ward_name, w.code AS ward_code, w.ward_type,
                b.bed_number,
                v.visit_number,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS doctor_name
           FROM admissions a
           JOIN patients p ON p.patient_id = a.patient_id
           JOIN wards w    ON w.ward_id = a.ward_id
           JOIN beds b     ON b.bed_id = a.bed_id
           LEFT JOIN visits v ON v.visit_id = a.visit_id
           LEFT JOIN users u  ON u.user_id = a.admitting_doctor_id
          WHERE a.admission_id = :id",
        [':id' => $id]
    );
    return $row ?: null;
}

/** Transfer an admitted patient to a different available bed atomically. */
function admission_transfer_bed(int $admissionId, int $newBedId): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $adm = db_one('SELECT * FROM admissions WHERE admission_id = :id FOR UPDATE', [':id' => $admissionId]);
        if (!$adm || $adm['status'] !== 'admitted') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Only currently admitted patients can be transferred.'];
        }
        $oldBedId = (int) $adm['bed_id'];
        if ($oldBedId === $newBedId) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Patient is already in that bed.'];
        }

        // Lock both beds in ascending id order to avoid deadlocks
        $ids = [$oldBedId, $newBedId];
        sort($ids);
        foreach ($ids as $bid) {
            db_one('SELECT bed_id FROM beds WHERE bed_id = :b FOR UPDATE', [':b' => $bid]);
        }

        $newBed = db_one(
            'SELECT b.bed_id, b.ward_id, b.bed_number, b.status, w.name AS ward_name, w.daily_bed_rate
               FROM beds b JOIN wards w ON w.ward_id = b.ward_id
              WHERE b.bed_id = :b',
            [':b' => $newBedId]
        );
        if (!$newBed || $newBed['status'] !== 'available') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Destination bed is not available.'];
        }

        db_run("UPDATE beds SET status = 'cleaning', updated_at = NOW() WHERE bed_id = :b", [':b' => $oldBedId]);
        db_run("UPDATE beds SET status = 'occupied', updated_at = NOW() WHERE bed_id = :b", [':b' => $newBedId]);
        db_run(
            'UPDATE admissions SET ward_id = :w, bed_id = :b, daily_rate = :r, updated_at = NOW() WHERE admission_id = :id',
            [':w' => (int) $newBed['ward_id'], ':b' => $newBedId, ':r' => (float) $newBed['daily_bed_rate'], ':id' => $admissionId]
        );
        db_run(
            "INSERT INTO nursing_notes (admission_id, patient_id, note_type, content, recorded_by)
             VALUES (:a, :p, 'handover', :c, :u)",
            [
                ':a' => $admissionId,
                ':p' => (int) $adm['patient_id'],
                ':c' => 'Patient transferred to ' . $newBed['ward_name'] . ' · Bed ' . $newBed['bed_number'] . '.',
                ':u' => current_user()['id'] ?? null,
            ]
        );

        $pdo->commit();
        return ['ok' => true, 'message' => 'Transferred to ' . $newBed['ward_name'] . ' · Bed ' . $newBed['bed_number'] . '.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[WARDS] transfer failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Bed transfer failed.'];
    }
}

/** Discharge an inpatient, free the bed to cleaning, and optionally post bed days to visit charges. */
function admission_discharge(int $admissionId, array $in): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $adm = db_one(
            'SELECT a.*, w.name AS ward_name, b.bed_number
               FROM admissions a
               JOIN wards w ON w.ward_id = a.ward_id
               JOIN beds b ON b.bed_id = a.bed_id
              WHERE a.admission_id = :id FOR UPDATE',
            [':id' => $admissionId]
        );
        if (!$adm || $adm['status'] !== 'admitted') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This admission is not active.'];
        }

        $status  = ($in['status'] ?? 'discharged') === 'deceased' ? 'deceased' : 'discharged';
        $summary = trim((string) ($in['discharge_summary'] ?? '')) ?: null;
        $disp    = trim((string) ($in['discharge_disposition'] ?? 'discharged')) ?: 'discharged';

        db_run(
            "UPDATE admissions
                SET status = :s, discharged_at = NOW(), discharge_summary = :sum,
                    discharge_disposition = :disp, updated_at = NOW()
              WHERE admission_id = :id",
            [':s' => $status, ':sum' => $summary, ':disp' => substr($disp, 0, 30), ':id' => $admissionId]
        );
        db_run("UPDATE beds SET status = 'cleaning', updated_at = NOW() WHERE bed_id = :b", [':b' => (int) $adm['bed_id']]);

        // Optionally bill accumulated bed days onto the linked clinical visit
        if (!empty($in['bill_bed_days']) && !empty($adm['visit_id']) && table_exists('visit_charges')) {
            $days = admission_days((string) $adm['admitted_at'], date('Y-m-d H:i:s'));
            $rate = (float) $adm['daily_rate'];
            if ($rate > 0) {
                db_run(
                    "INSERT INTO visit_charges
                        (visit_id, patient_id, charge_type, description, quantity, unit_price, source_table, source_id, recorded_by)
                     VALUES (:v, :p, 'bed_ward', :d, :q, :r, 'admissions', :s, :u)",
                    [
                        ':v' => (int) $adm['visit_id'],
                        ':p' => (int) $adm['patient_id'],
                        ':d' => $adm['ward_name'] . ' (Bed ' . $adm['bed_number'] . ') — ' . $days . ' day(s)',
                        ':q' => $days,
                        ':r' => $rate,
                        ':s' => $admissionId,
                        ':u' => current_user()['id'] ?? null,
                    ]
                );
            }
        }

        $pdo->commit();
        if (function_exists('audit_log')) {
            audit_log('patient_discharged', 'admission', $admissionId);
        }
        return ['ok' => true, 'message' => 'Patient discharged and bed marked for cleaning.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[WARDS] discharge failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not complete discharge.'];
    }
}

/** Add a nursing note / doctor round / MAR entry. */
function admission_add_note(int $admissionId, string $noteType, string $content): array
{
    $content = trim($content);
    if ($content === '') {
        return ['ok' => false, 'message' => 'Note content cannot be empty.'];
    }
    if (!array_key_exists($noteType, NURSING_NOTE_TYPES)) {
        $noteType = 'nursing';
    }
    $pid = (int) db_value('SELECT patient_id FROM admissions WHERE admission_id = :id', [':id' => $admissionId]);
    if ($pid <= 0) {
        return ['ok' => false, 'message' => 'Admission not found.'];
    }
    db_run(
        'INSERT INTO nursing_notes (admission_id, patient_id, note_type, content, recorded_by)
         VALUES (:a, :p, :t, :c, :u)',
        [':a' => $admissionId, ':p' => $pid, ':t' => $noteType, ':c' => $content, ':u' => current_user()['id'] ?? null]
    );
    return ['ok' => true, 'message' => NURSING_NOTE_TYPES[$noteType] . ' recorded.'];
}

function admission_notes_list(int $admissionId): array
{
    if (!table_exists('nursing_notes')) return [];
    return db_all(
        "SELECT nn.*, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS recorded_by_name
           FROM nursing_notes nn
           LEFT JOIN users u ON u.user_id = nn.recorded_by
          WHERE nn.admission_id = :a
          ORDER BY nn.recorded_at DESC",
        [':a' => $admissionId]
    );
}
