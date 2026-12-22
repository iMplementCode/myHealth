<?php

/**
 * ============================================================
 *  Outpatient & Pharmacy Appointments
 * ------------------------------------------------------------
 *  Scheduling for consultations, chronic-care follow-ups,
 *  pharmacy medication reviews and immunisations (migration 071),
 *  with atomic check-in straight into a clinical visit.
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/patients.php';
require_once __DIR__ . '/visits.php';
require_once __DIR__ . '/documents.php';

const APPOINTMENT_TYPES = [
    'consultation'    => 'Consultation',
    'follow_up'       => 'Follow-up',
    'pharmacy_review' => 'Pharmacy Review / Refill',
    'immunization'    => 'Immunisation / Vaccine',
    'lab_review'      => 'Lab Review',
    'procedure'       => 'Procedure / Dressing',
];

const APPOINTMENT_STATUSES = [
    'scheduled'  => 'Scheduled',
    'checked_in' => 'Checked in',
    'completed'  => 'Completed',
    'cancelled'  => 'Cancelled',
    'no_show'    => 'No show',
];

function appointment_next_number(): string
{
    if (function_exists('next_document_number') && table_exists('document_sequences')) {
        return next_document_number('appointments', 'appointment_number', 'APT');
    }
    $year = date('Y');
    $n = (int) db_value(
        "SELECT COALESCE(MAX(NULLIF(regexp_replace(appointment_number, '^APT-\\d{4}-', ''), '')::INT), 0)
           FROM appointments WHERE appointment_number LIKE :p",
        [':p' => 'APT-' . $year . '-%']
    );
    return sprintf('APT-%s-%04d', $year, $n + 1);
}

/** Create or update an appointment. */
function appointment_save(?int $id, array $in): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m, 'appointment_id' => null];

    if (!table_exists('appointments')) {
        return $fail('Appointments table is not installed yet.');
    }

    $patientId = (int) ($in['patient_id'] ?? 0);
    if ($patientId <= 0 || !patient_get($patientId)) {
        return $fail('Select a registered patient.');
    }

    $date = trim((string) ($in['scheduled_date'] ?? ''));
    $time = trim((string) ($in['scheduled_time'] ?? '09:00'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}/', $time)) {
        return $fail('Enter a valid appointment date and time.');
    }
    $scheduledAt = $date . ' ' . substr($time, 0, 5) . ':00';

    $type = (string) ($in['appointment_type'] ?? 'consultation');
    if (!array_key_exists($type, APPOINTMENT_TYPES)) {
        $type = 'consultation';
    }

    $dur = max(5, min(480, (int) ($in['duration_minutes'] ?? 20)));
    $deptId = (int) ($in['department_id'] ?? 0) ?: null;
    $clinicianId = (int) ($in['clinician_id'] ?? 0) ?: null;
    $reason = mb_substr(trim((string) ($in['reason'] ?? '')), 0, 255) ?: null;
    $notes = trim((string) ($in['notes'] ?? '')) ?: null;

    $me = function_exists('current_user') ? current_user() : null;
    $uid = $me['id'] ?? null;

    try {
        if ($id === null) {
            $num = appointment_next_number();
            $newId = (int) db_value(
                "INSERT INTO appointments
                    (appointment_number, patient_id, department_id, clinician_id,
                     scheduled_at, duration_minutes, appointment_type, status,
                     reason, notes, created_by)
                 VALUES
                    (:num, :pid, :dept, :clin,
                     :sched, :dur, :type, 'scheduled',
                     :reason, :notes, :by)
                 RETURNING appointment_id",
                [
                    ':num'    => $num,
                    ':pid'    => $patientId,
                    ':dept'   => $deptId,
                    ':clin'   => $clinicianId,
                    ':sched'  => $scheduledAt,
                    ':dur'    => $dur,
                    ':type'   => $type,
                    ':reason' => $reason,
                    ':notes'  => $notes,
                    ':by'     => $uid,
                ]
            );
            if (function_exists('audit_log')) {
                audit_log('appointment_created', 'appointment', $newId);
            }
            return ['ok' => true, 'message' => 'Appointment ' . $num . ' booked.', 'appointment_id' => $newId];
        }

        db_run(
            "UPDATE appointments
                SET patient_id       = :pid,
                    department_id    = :dept,
                    clinician_id     = :clin,
                    scheduled_at     = :sched,
                    duration_minutes = :dur,
                    appointment_type = :type,
                    reason           = :reason,
                    notes            = :notes,
                    updated_at       = NOW()
              WHERE appointment_id = :id",
            [
                ':pid'    => $patientId,
                ':dept'   => $deptId,
                ':clin'   => $clinicianId,
                ':sched'  => $scheduledAt,
                ':dur'    => $dur,
                ':type'   => $type,
                ':reason' => $reason,
                ':notes'  => $notes,
                ':id'     => $id,
            ]
        );
        return ['ok' => true, 'message' => 'Appointment updated.', 'appointment_id' => $id];
    } catch (Throwable $e) {
        error_log('[APPOINTMENTS] save failed: ' . $e->getMessage());
        return $fail('Could not save appointment.');
    }
}

/** Transition appointment status. */
function appointment_set_status(int $id, string $status): array
{
    if (!array_key_exists($status, APPOINTMENT_STATUSES)) {
        return ['ok' => false, 'message' => 'Invalid status.'];
    }
    $apt = db_one('SELECT appointment_id, appointment_number FROM appointments WHERE appointment_id = :id', [':id' => $id]);
    if (!$apt) {
        return ['ok' => false, 'message' => 'Appointment not found.'];
    }
    db_run(
        'UPDATE appointments SET status = :s, updated_at = NOW() WHERE appointment_id = :id',
        [':s' => $status, ':id' => $id]
    );
    if (function_exists('audit_log')) {
        audit_log('appointment_' . $status, 'appointment', $id);
    }
    return ['ok' => true, 'message' => 'Appointment ' . $apt['appointment_number'] . ' marked ' . strtolower(APPOINTMENT_STATUSES[$status]) . '.'];
}

/**
 * Atomically check a patient in and open their clinical visit.
 *
 * @return array{ok: bool, message: string, visit_id: ?int}
 */
function appointment_check_in(int $id, string $triage = 'routine'): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $apt = db_one('SELECT * FROM appointments WHERE appointment_id = :id FOR UPDATE', [':id' => $id]);
        if (!$apt) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Appointment not found.', 'visit_id' => null];
        }
        if (!empty($apt['visit_id'])) {
            $pdo->commit();
            return ['ok' => true, 'message' => 'Already checked in.', 'visit_id' => (int) $apt['visit_id']];
        }
        if ($apt['status'] !== 'scheduled') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Only scheduled appointments can be checked in.', 'visit_id' => null];
        }

        $visitTypeMap = [
            'pharmacy_review' => 'pharmacy',
            'follow_up'       => 'review',
            'lab_review'      => 'review',
        ];
        $vType = $visitTypeMap[$apt['appointment_type']] ?? 'outpatient';

        $vRes = visit_create([
            'patient_id'      => (int) $apt['patient_id'],
            'visit_type'      => $vType,
            'triage_priority' => $triage,
            'department_id'   => $apt['department_id'],
            'attending_by'    => $apt['clinician_id'],
            'chief_complaint' => $apt['reason'],
            'notes'           => $apt['notes'],
        ]);
        if (!$vRes['ok']) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => $vRes['message'], 'visit_id' => null];
        }

        db_run(
            "UPDATE appointments
                SET status = 'checked_in', visit_id = :vid, updated_at = NOW()
              WHERE appointment_id = :id",
            [':vid' => $vRes['visit_id'], ':id' => $id]
        );

        $pdo->commit();
        return [
            'ok'       => true,
            'message'  => 'Patient checked in — ' . $vRes['visit_number'] . ' opened.',
            'visit_id' => $vRes['visit_id'],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[APPOINTMENTS] check-in failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not check in appointment.', 'visit_id' => null];
    }
}

function appointment_where(array $filters, array &$params): string
{
    $where = [];
    $scope = $filters['scope'] ?? 'today';
    if ($scope === 'today') {
        $where[] = 'a.scheduled_at::date = CURRENT_DATE';
    } elseif ($scope === 'upcoming') {
        $where[] = "a.scheduled_at >= date_trunc('day', CURRENT_TIMESTAMP) AND a.status IN ('scheduled', 'checked_in')";
    } elseif ($scope === 'past') {
        $where[] = 'a.scheduled_at::date < CURRENT_DATE';
    }

    if (!empty($filters['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date'])) {
        $where = array_filter($where, fn($w) => !str_contains($w, 'scheduled_at'));
        $where[] = 'a.scheduled_at::date = :dt';
        $params[':dt'] = $filters['date'];
    }
    if (!empty($filters['status']) && array_key_exists($filters['status'], APPOINTMENT_STATUSES)) {
        $where[] = 'a.status = :status';
        $params[':status'] = $filters['status'];
    }
    if (!empty($filters['q'])) {
        $q = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim((string) $filters['q']))) . '%';
        $where[] = "(LOWER(a.appointment_number) LIKE :q
                  OR LOWER(p.first_name) LIKE :q
                  OR LOWER(COALESCE(p.last_name, '')) LIKE :q
                  OR LOWER(p.patient_number) LIKE :q
                  OR LOWER(COALESCE(a.reason, '')) LIKE :q)";
        $params[':q'] = $q;
    }
    return $where ? 'WHERE ' . implode(' AND ', $where) : '';
}

function appointment_count(array $filters = []): int
{
    if (!table_exists('appointments')) return 0;
    $params = [];
    $w = appointment_where($filters, $params);
    return (int) db_value(
        "SELECT COUNT(*) FROM appointments a JOIN patients p ON p.patient_id = a.patient_id $w",
        $params
    );
}

function appointment_list(array $filters = [], int $limit = 30, int $offset = 0): array
{
    if (!table_exists('appointments')) return [];
    $params = [];
    $w = appointment_where($filters, $params);
    $order = ($filters['scope'] ?? 'today') === 'past' ? 'a.scheduled_at DESC' : 'a.scheduled_at ASC';

    return db_all(
        "SELECT a.*,
                p.patient_number, p.first_name, p.last_name, p.phone AS patient_phone, p.allergies,
                d.name AS department_name,
                v.visit_number,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS clinician_name
           FROM appointments a
           JOIN patients p ON p.patient_id = a.patient_id
           LEFT JOIN departments d ON d.department_id = a.department_id
           LEFT JOIN visits v ON v.visit_id = a.visit_id
           LEFT JOIN users u ON u.user_id = a.clinician_id
           $w
          ORDER BY $order
          LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
        $params
    );
}

function appointment_scope_counts(): array
{
    $empty = ['today' => 0, 'upcoming' => 0, 'past' => 0, 'all' => 0];
    if (!table_exists('appointments')) return $empty;
    $r = db_one(
        "SELECT COUNT(*) AS all_cnt,
                COUNT(*) FILTER (WHERE scheduled_at::date = CURRENT_DATE) AS today_cnt,
                COUNT(*) FILTER (WHERE scheduled_at >= date_trunc('day', CURRENT_TIMESTAMP)
                                   AND status IN ('scheduled', 'checked_in')) AS up_cnt,
                COUNT(*) FILTER (WHERE scheduled_at::date < CURRENT_DATE) AS past_cnt
           FROM appointments"
    );
    return [
        'today'    => (int) ($r['today_cnt'] ?? 0),
        'upcoming' => (int) ($r['up_cnt'] ?? 0),
        'past'     => (int) ($r['past_cnt'] ?? 0),
        'all'      => (int) ($r['all_cnt'] ?? 0),
    ];
}
