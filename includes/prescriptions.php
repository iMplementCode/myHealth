<?php

/**
 * ============================================================
 *  Prescriptions — Clinical Orders & Dispensing Fulfilment
 * ------------------------------------------------------------
 *  Formal prescription records linked to patients, visits and
 *  counter dispenses (migration 071). Supports multi-drug
 *  prescriptions with dose, frequency, route, duration, refills
 *  and partial-fill tracking.
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/patients.php';
require_once __DIR__ . '/pharmacy.php';
require_once __DIR__ . '/dispensing.php';
require_once __DIR__ . '/documents.php';

const RX_STATUSES = [
    'pending'             => 'Pending dispense',
    'partially_dispensed' => 'Partially dispensed',
    'dispensed'           => 'Dispensed',
    'cancelled'           => 'Cancelled',
    'expired'             => 'Expired',
];

const RX_FREQUENCIES = [
    'OD'     => 'OD — Once daily',
    'BD'     => 'BD — Twice daily',
    'TDS'    => 'TDS — Three times daily',
    'QID'    => 'QID — Four times daily',
    'Q6H'    => 'Q6H — Every 6 hours',
    'Q8H'    => 'Q8H — Every 8 hours',
    'Q12H'   => 'Q12H — Every 12 hours',
    'STAT'   => 'STAT — Immediately (single dose)',
    'PRN'    => 'PRN — When needed',
    'Nocte'  => 'Nocte — At night',
    'Mane'   => 'Mane — In the morning',
    'Weekly' => 'Weekly — Once a week',
];

/** Next prescription number: "RX-2026-0001". */
function rx_next_number(): string
{
    if (function_exists('next_document_number') && table_exists('document_sequences')) {
        return next_document_number('prescriptions', 'rx_number', 'RX');
    }
    $year = date('Y');
    $n = (int) db_value(
        "SELECT COALESCE(MAX(NULLIF(regexp_replace(rx_number, '^RX-\\d{4}-', ''), '')::INT), 0)
           FROM prescriptions WHERE rx_number LIKE :p",
        [':p' => 'RX-' . $year . '-%']
    );
    return sprintf('RX-%s-%04d', $year, $n + 1);
}

/**
 * Compose human-readable patient instructions for a dispensing label / receipt.
 */
function rx_item_sig(array $item): string
{
    $parts = [];
    if (!empty($item['dose'])) $parts[] = trim((string) $item['dose']);
    if (!empty($item['frequency'])) $parts[] = trim((string) $item['frequency']);
    if (!empty($item['route']) && isset(ADMIN_ROUTES[$item['route']])) {
        $parts[] = strtolower(ADMIN_ROUTES[$item['route']]);
    }
    if (!empty($item['duration_days'])) {
        $d = (int) $item['duration_days'];
        $parts[] = 'for ' . $d . ' day' . ($d === 1 ? '' : 's');
    }
    $base = implode(' · ', $parts);
    $extra = trim((string) ($item['instructions'] ?? ''));
    if ($base !== '' && $extra !== '') {
        return $base . ' — ' . $extra;
    }
    return $extra !== '' ? $extra : $base;
}

/**
 * Create a new prescription with one or more medication lines.
 *
 * @return array{ok: bool, message: string, prescription_id: ?int, rx_number: ?string}
 */
function rx_create(array $header, array $lines): array
{
    $fail = static fn(string $m): array => [
        'ok' => false, 'message' => $m, 'prescription_id' => null, 'rx_number' => null,
    ];

    if (!table_exists('prescriptions')) {
        return $fail('Prescriptions table is not installed yet. Run database migrations.');
    }

    $patientId = (int) ($header['patient_id'] ?? 0);
    if ($patientId <= 0 || !patient_get($patientId)) {
        return $fail('Select a registered patient.');
    }

    $visitId = (int) ($header['visit_id'] ?? 0) ?: null;
    if ($visitId !== null) {
        $vPatient = (int) db_value('SELECT patient_id FROM visits WHERE visit_id = :v', [':v' => $visitId]);
        if ($vPatient !== $patientId) {
            return $fail('Selected visit does not belong to this patient.');
        }
    }

    $prescriber = trim((string) ($header['prescriber_name'] ?? ''));
    if ($prescriber === '') {
        return $fail('Prescriber name is required.');
    }

    $validUntil = trim((string) ($header['valid_until'] ?? ''));
    if ($validUntil !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil) || strtotime($validUntil) === false)) {
        return $fail('Valid-until date is not a valid date.');
    }

    $clean = [];
    foreach ($lines as $idx => $line) {
        if (!is_array($line)) continue;
        $pid = (int) ($line['product_id'] ?? 0) ?: null;
        $drugName = trim((string) ($line['drug_name'] ?? ''));
        $qty = qty_round((float) ($line['quantity_prescribed'] ?? 0));

        if ($pid === null && $drugName === '') {
            continue;
        }
        if ($pid !== null) {
            $p = db_one('SELECT name, strength, dosage_form, route FROM products WHERE product_id = :p', [':p' => $pid]);
            if (!$p) {
                return $fail('Medicine on line ' . ($idx + 1) . ' no longer exists.');
            }
            if ($drugName === '') {
                $drugName = drug_label($p);
            }
            if (empty($line['route']) && !empty($p['route'])) {
                $line['route'] = $p['route'];
            }
        }
        if ($drugName === '') {
            return $fail('Line ' . ($idx + 1) . ' is missing a medicine name.');
        }
        if ($qty <= 0) {
            return $fail('Line ' . ($idx + 1) . ' (' . $drugName . ') needs a quantity greater than zero.');
        }

        $dur = isset($line['duration_days']) && trim((string) $line['duration_days']) !== ''
            ? max(1, (int) $line['duration_days'])
            : null;
        $refills = max(0, (int) ($line['refills_allowed'] ?? 0));

        $clean[] = [
            'product_id'          => $pid,
            'drug_name'           => mb_substr($drugName, 0, 200),
            'dose'                => mb_substr(trim((string) ($line['dose'] ?? '')), 0, 80) ?: null,
            'frequency'           => mb_substr(trim((string) ($line['frequency'] ?? '')), 0, 80) ?: null,
            'route'               => pharmacy_valid(ADMIN_ROUTES, $line['route'] ?? null),
            'duration_days'       => $dur,
            'quantity_prescribed' => $qty,
            'refills_allowed'     => $refills,
            'instructions'        => trim((string) ($line['instructions'] ?? '')) ?: null,
        ];
    }

    if (!$clean) {
        return $fail('Add at least one medicine to the prescription.');
    }

    $me = function_exists('current_user') ? current_user() : null;
    $uid = $me['id'] ?? null;

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $rxNumber = rx_next_number();
        $rxId = (int) db_value(
            "INSERT INTO prescriptions
                (rx_number, patient_id, visit_id, prescriber_name, prescriber_reg_no,
                 prescribed_by, valid_until, status, diagnosis_summary, clinical_notes)
             VALUES
                (:num, :pid, :vid, :presc, :reg,
                 :by, :valid, 'pending', :diag, :notes)
             RETURNING prescription_id",
            [
                ':num'   => $rxNumber,
                ':pid'   => $patientId,
                ':vid'   => $visitId,
                ':presc' => mb_substr($prescriber, 0, 160),
                ':reg'   => mb_substr(trim((string) ($header['prescriber_reg_no'] ?? '')), 0, 60) ?: null,
                ':by'    => $uid,
                ':valid' => $validUntil !== '' ? $validUntil : date('Y-m-d', strtotime('+30 days')),
                ':diag'  => mb_substr(trim((string) ($header['diagnosis_summary'] ?? '')), 0, 255) ?: null,
                ':notes' => trim((string) ($header['clinical_notes'] ?? '')) ?: null,
            ]
        );

        $stmt = $pdo->prepare(
            "INSERT INTO prescription_items
                (prescription_id, product_id, drug_name, dose, frequency, route,
                 duration_days, quantity_prescribed, refills_allowed, instructions)
             VALUES
                (:rx, :p, :name, :dose, :freq, :route,
                 :dur, :qty, :refills, :inst)"
        );
        foreach ($clean as $item) {
            $stmt->execute([
                ':rx'      => $rxId,
                ':p'       => $item['product_id'],
                ':name'    => $item['drug_name'],
                ':dose'    => $item['dose'],
                ':freq'    => $item['frequency'],
                ':route'   => $item['route'],
                ':dur'     => $item['duration_days'],
                ':qty'     => $item['quantity_prescribed'],
                ':refills' => $item['refills_allowed'],
                ':inst'    => $item['instructions'],
            ]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[RX] create failed: ' . $e->getMessage());
        return $fail('Could not save the prescription. Please try again.');
    }

    if (function_exists('audit_log')) {
        audit_log('prescription_created', 'prescription', $rxId);
    }

    return [
        'ok'              => true,
        'message'         => 'Prescription ' . $rxNumber . ' issued.',
        'prescription_id' => $rxId,
        'rx_number'       => $rxNumber,
    ];
}

/** Fetch one prescription with patient, visit, items (plus live stock) and linked invoices. */
function rx_get(int $id): ?array
{
    if (!table_exists('prescriptions')) return null;

    $rx = db_one(
        "SELECT rx.*,
                p.patient_number, p.first_name, p.last_name, p.date_of_birth,
                p.sex, p.phone AS patient_phone, p.sha_number, p.blood_group,
                p.allergies, p.chronic_conditions,
                v.visit_number,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS prescribed_by_name
           FROM prescriptions rx
           JOIN patients p ON p.patient_id = rx.patient_id
           LEFT JOIN visits v ON v.visit_id = rx.visit_id
           LEFT JOIN users u ON u.user_id = rx.prescribed_by
          WHERE rx.prescription_id = :id",
        [':id' => $id]
    );
    if (!$rx) return null;

    $items = db_all(
        "SELECT ri.*, p.name AS product_name, p.generic_name, p.strength, p.dosage_form,
                p.selling_price, p.stock_quantity, p.requires_rx, p.controlled_schedule,
                p.storage, u.abbreviation AS uom_abbr
           FROM prescription_items ri
           LEFT JOIN products p ON p.product_id = ri.product_id
           LEFT JOIN units_of_measurement u ON u.uom_id = p.uom_id
          WHERE ri.prescription_id = :id
          ORDER BY ri.rx_item_id",
        [':id' => $id]
    );

    foreach ($items as &$it) {
        $remaining = max(0.0, (float) $it['quantity_prescribed'] - (float) $it['quantity_dispensed']);
        $it['quantity_remaining'] = $remaining;
        $it['sig'] = rx_item_sig($it);
        if (!empty($it['product_id'])) {
            $pid = (int) $it['product_id'];
            if (batch_tracked($pid)) {
                $it['available'] = batch_available($pid);
                $it['expired']   = batch_expired_quantity($pid);
            } else {
                $it['available'] = (float) ($it['stock_quantity'] ?? 0);
                $it['expired']   = 0.0;
            }
        } else {
            $it['available'] = 0.0;
            $it['expired']   = 0.0;
        }
    }
    unset($it);

    $rx['items'] = $items;
    $rx['invoices'] = column_exists('invoices', 'prescription_id')
        ? db_all(
            "SELECT invoice_id, invoice_number, issue_date, total_amount, status
               FROM invoices
              WHERE prescription_id = :id
              ORDER BY invoice_id DESC",
            [':id' => $id]
        )
        : [];

    return $rx;
}

/** Cancel a pending prescription. */
function rx_cancel(int $id): array
{
    $rx = db_one('SELECT prescription_id, status, rx_number FROM prescriptions WHERE prescription_id = :id', [':id' => $id]);
    if (!$rx) {
        return ['ok' => false, 'message' => 'Prescription not found.'];
    }
    if ($rx['status'] === 'dispensed') {
        return ['ok' => false, 'message' => 'A fully dispensed prescription cannot be cancelled.'];
    }
    db_run(
        "UPDATE prescriptions SET status = 'cancelled', updated_at = NOW() WHERE prescription_id = :id",
        [':id' => $id]
    );
    if (function_exists('audit_log')) {
        audit_log('prescription_cancelled', 'prescription', $id);
    }
    return ['ok' => true, 'message' => 'Prescription ' . $rx['rx_number'] . ' cancelled.'];
}

/**
 * Record dispensed quantities against a prescription inside an active transaction.
 *
 * @param array<int, float> $dispensedByProduct product_id => quantity dispensed
 */
function rx_record_dispense(int $rxId, array $dispensedByProduct): void
{
    if (!table_exists('prescriptions') || !$dispensedByProduct) {
        return;
    }

    $items = db_all(
        'SELECT rx_item_id, product_id, quantity_prescribed, quantity_dispensed
           FROM prescription_items
          WHERE prescription_id = :rx
          ORDER BY rx_item_id
            FOR UPDATE',
        [':rx' => $rxId]
    );
    if (!$items) {
        return;
    }

    $remainingMap = $dispensedByProduct;
    foreach ($items as $it) {
        $pid = (int) ($it['product_id'] ?? 0);
        if ($pid <= 0 || empty($remainingMap[$pid]) || $remainingMap[$pid] <= 0) {
            continue;
        }
        $need = max(0.0, (float) $it['quantity_prescribed'] - (float) $it['quantity_dispensed']);
        $apply = $need > 0 ? min($need, (float) $remainingMap[$pid]) : (float) $remainingMap[$pid];
        if ($apply <= 0) continue;

        db_run(
            'UPDATE prescription_items
                SET quantity_dispensed = quantity_dispensed + :q
              WHERE rx_item_id = :id',
            [':q' => $apply, ':id' => $it['rx_item_id']]
        );
        $remainingMap[$pid] -= $apply;
    }

    // Recompute overall prescription status
    $totals = db_one(
        "SELECT COUNT(*) AS total_lines,
                COUNT(*) FILTER (WHERE quantity_dispensed + 0.0005 >= quantity_prescribed) AS full_lines,
                COALESCE(SUM(quantity_dispensed), 0) AS total_dispensed
           FROM prescription_items
          WHERE prescription_id = :rx",
        [':rx' => $rxId]
    );

    $newStatus = 'pending';
    if ($totals && (int) $totals['total_lines'] > 0 && (int) $totals['full_lines'] === (int) $totals['total_lines']) {
        $newStatus = 'dispensed';
    } elseif ($totals && (float) $totals['total_dispensed'] > 0.0005) {
        $newStatus = 'partially_dispensed';
    }

    db_run(
        'UPDATE prescriptions SET status = :s, updated_at = NOW() WHERE prescription_id = :rx',
        [':s' => $newStatus, ':rx' => $rxId]
    );
}

function rx_where(array $filters, array &$params): string
{
    $where = [];
    if (!empty($filters['status'])) {
        if ($filters['status'] === 'active') {
            $where[] = "rx.status IN ('pending', 'partially_dispensed')";
        } elseif (array_key_exists($filters['status'], RX_STATUSES)) {
            $where[] = 'rx.status = :status';
            $params[':status'] = $filters['status'];
        }
    }
    if (!empty($filters['q'])) {
        $q = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim((string) $filters['q']))) . '%';
        $where[] = "(LOWER(rx.rx_number) LIKE :q
                  OR LOWER(rx.prescriber_name) LIKE :q
                  OR LOWER(p.first_name) LIKE :q
                  OR LOWER(COALESCE(p.last_name, '')) LIKE :q
                  OR LOWER(p.patient_number) LIKE :q
                  OR EXISTS (SELECT 1 FROM prescription_items ri WHERE ri.prescription_id = rx.prescription_id AND LOWER(ri.drug_name) LIKE :q))";
        $params[':q'] = $q;
    }
    return $where ? 'WHERE ' . implode(' AND ', $where) : '';
}

function rx_count(array $filters = []): int
{
    if (!table_exists('prescriptions')) return 0;
    $params = [];
    $w = rx_where($filters, $params);
    return (int) db_value(
        "SELECT COUNT(*) FROM prescriptions rx JOIN patients p ON p.patient_id = rx.patient_id $w",
        $params
    );
}

function rx_list(array $filters = [], int $limit = 25, int $offset = 0): array
{
    if (!table_exists('prescriptions')) return [];
    $params = [];
    $w = rx_where($filters, $params);
    return db_all(
        "SELECT rx.*,
                p.patient_number, p.first_name, p.last_name, p.allergies,
                v.visit_number,
                (SELECT COUNT(*) FROM prescription_items ri WHERE ri.prescription_id = rx.prescription_id) AS item_count,
                (SELECT STRING_AGG(ri.drug_name, ', ' ORDER BY ri.rx_item_id)
                   FROM prescription_items ri WHERE ri.prescription_id = rx.prescription_id) AS drug_summary
           FROM prescriptions rx
           JOIN patients p ON p.patient_id = rx.patient_id
           LEFT JOIN visits v ON v.visit_id = rx.visit_id
           $w
          ORDER BY rx.prescribed_at DESC
          LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
        $params
    );
}

function rx_status_counts(): array
{
    $empty = ['active' => 0, 'pending' => 0, 'partially_dispensed' => 0, 'dispensed' => 0, 'cancelled' => 0, 'all' => 0];
    if (!table_exists('prescriptions')) return $empty;
    $r = db_one(
        "SELECT COUNT(*) AS all_cnt,
                COUNT(*) FILTER (WHERE status = 'pending')             AS pending_cnt,
                COUNT(*) FILTER (WHERE status = 'partially_dispensed') AS partial_cnt,
                COUNT(*) FILTER (WHERE status = 'dispensed')           AS dispensed_cnt,
                COUNT(*) FILTER (WHERE status = 'cancelled')           AS cancelled_cnt
           FROM prescriptions"
    );
    $pending = (int) ($r['pending_cnt'] ?? 0);
    $partial = (int) ($r['partial_cnt'] ?? 0);
    return [
        'active'              => $pending + $partial,
        'pending'             => $pending,
        'partially_dispensed' => $partial,
        'dispensed'           => (int) ($r['dispensed_cnt'] ?? 0),
        'cancelled'           => (int) ($r['cancelled_cnt'] ?? 0),
        'all'                 => (int) ($r['all_cnt'] ?? 0),
    ];
}
