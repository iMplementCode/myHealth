<?php

/**
 * ============================================================
 *  Laboratory & Diagnostics — Orders, Results & Catalog
 * ------------------------------------------------------------
 *  Manages diagnostic test catalogs, STAT/Urgent/Routine lab
 *  orders, sample tracking, abnormal/critical result flags,
 *  report verification, and automatic clinical visit billing.
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/patients.php';
require_once __DIR__ . '/documents.php';

const LAB_PRIORITIES = [
    'routine' => 'Routine',
    'urgent'  => 'Urgent',
    'stat'    => 'STAT (Immediate)',
];

const LAB_STATUSES = [
    'ordered'          => 'Ordered',
    'sample_collected' => 'Sample Collected',
    'in_progress'      => 'In Progress',
    'completed'        => 'Verified / Completed',
    'cancelled'        => 'Cancelled',
];

const LAB_ABNORMAL_FLAGS = [
    'normal'   => 'Normal',
    'high'     => 'High (H)',
    'low'      => 'Low (L)',
    'critical' => 'CRITICAL',
];

const LAB_CATEGORIES = [
    'Haematology', 'Biochemistry', 'Microbiology', 'Parasitology',
    'Serology', 'Urinalysis', 'Histopathology', 'Imaging', 'General',
];

function lab_next_number(): string
{
    if (function_exists('next_document_number') && table_exists('document_sequences')) {
        return next_document_number('lab_orders', 'order_number', 'LAB');
    }
    $year = date('Y');
    $n = (int) db_value(
        "SELECT COALESCE(MAX(NULLIF(regexp_replace(order_number, '^LAB-\\d{4}-', ''), '')::INT), 0)
           FROM lab_orders WHERE order_number LIKE :p",
        [':p' => 'LAB-' . $year . '-%']
    );
    return sprintf('LAB-%s-%04d', $year, $n + 1);
}

/** Create a lab order with one or more diagnostic tests. */
function lab_order_create(array $in, array $testIds): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m, 'order_id' => null];

    $patientId = (int) ($in['patient_id'] ?? 0);
    if ($patientId <= 0 || !patient_get($patientId)) {
        return $fail('Select a registered patient.');
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', $testIds), fn($v) => $v > 0)));
    if (!$ids) {
        return $fail('Select at least one laboratory or imaging test.');
    }

    $inSql = implode(',', $ids);
    $tests = db_all("SELECT * FROM lab_tests WHERE test_id IN ($inSql) AND is_active ORDER BY category, name");
    if (!$tests) {
        return $fail('None of the selected tests are active.');
    }

    $priority = (string) ($in['priority'] ?? 'routine');
    if (!array_key_exists($priority, LAB_PRIORITIES)) $priority = 'routine';

    $visitId = (int) ($in['visit_id'] ?? 0) ?: null;
    $notes   = trim((string) ($in['clinical_notes'] ?? '')) ?: null;
    $uid     = current_user()['id'] ?? null;

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $num = lab_next_number();
        $orderId = (int) db_value(
            "INSERT INTO lab_orders (order_number, patient_id, visit_id, ordered_by, priority, status, clinical_notes)
             VALUES (:num, :pid, :vid, :by, :pri, 'ordered', :notes)
             RETURNING order_id",
            [
                ':num'   => $num,
                ':pid'   => $patientId,
                ':vid'   => $visitId,
                ':by'    => $uid,
                ':pri'   => $priority,
                ':notes' => $notes,
            ]
        );

        $itemStmt = $pdo->prepare(
            "INSERT INTO lab_order_items (order_id, test_id, test_name, price, unit, reference_range)
             VALUES (:oid, :tid, :name, :price, :unit, :ref)"
        );
        foreach ($tests as $t) {
            $itemStmt->execute([
                ':oid'   => $orderId,
                ':tid'   => (int) $t['test_id'],
                ':name'  => $t['name'],
                ':price' => (float) $t['price'],
                ':unit'  => $t['unit'],
                ':ref'   => $t['reference_range'],
            ]);

            // Auto-post lab / imaging test fee onto the linked clinical visit bill
            if ($visitId && (float) $t['price'] > 0 && table_exists('visit_charges')) {
                $cType = strtolower((string) $t['category']) === 'imaging' ? 'imaging' : 'laboratory';
                db_run(
                    "INSERT INTO visit_charges
                        (visit_id, patient_id, charge_type, description, quantity, unit_price, source_table, source_id, recorded_by)
                     VALUES (:v, :p, :ct, :d, 1, :pr, 'lab_orders', :oid, :u)",
                    [
                        ':v'   => $visitId,
                        ':p'   => $patientId,
                        ':ct'  => $cType,
                        ':d'   => $t['name'] . ' (' . $num . ')',
                        ':pr'  => (float) $t['price'],
                        ':oid' => $orderId,
                        ':u'   => $uid,
                    ]
                );
            }
        }

        $pdo->commit();
        if (function_exists('audit_log')) {
            audit_log('lab_order_created', 'lab_order', $orderId);
        }
        return ['ok' => true, 'message' => "Lab order $num created (" . count($tests) . ' test' . (count($tests) === 1 ? '' : 's') . ').', 'order_id' => $orderId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[LAB] order failed: ' . $e->getMessage());
        return $fail('Could not create lab order.');
    }
}

/** Fetch one lab order with patient, visit and test items. */
function lab_order_get(int $id): ?array
{
    if (!table_exists('lab_orders')) return null;
    $order = db_one(
        "SELECT lo.*,
                p.patient_number, p.first_name, p.last_name, p.date_of_birth,
                p.sex, p.phone AS patient_phone, p.blood_group, p.sha_number, p.allergies,
                v.visit_number,
                TRIM(CONCAT(uo.first_name, ' ', uo.last_name)) AS ordered_by_name,
                TRIM(CONCAT(uv.first_name, ' ', uv.last_name)) AS verified_by_name
           FROM lab_orders lo
           JOIN patients p ON p.patient_id = lo.patient_id
           LEFT JOIN visits v ON v.visit_id = lo.visit_id
           LEFT JOIN users uo ON uo.user_id = lo.ordered_by
           LEFT JOIN users uv ON uv.user_id = lo.verified_by
          WHERE lo.order_id = :id",
        [':id' => $id]
    );
    if (!$order) return null;

    $order['items'] = db_all(
        "SELECT li.*, lt.code AS test_code, lt.category, lt.sample_type,
                TRIM(CONCAT(ur.first_name, ' ', ur.last_name)) AS resulted_by_name
           FROM lab_order_items li
           LEFT JOIN lab_tests lt ON lt.test_id = li.test_id
           LEFT JOIN users ur ON ur.user_id = li.resulted_by
          WHERE li.order_id = :id
          ORDER BY li.order_item_id",
        [':id' => $id]
    );
    $order['total_price'] = array_sum(array_map(fn($x) => (float) $x['price'], $order['items']));
    return $order;
}

/** Advance order status (sample collection, in progress, cancelled). */
function lab_order_set_status(int $orderId, string $status): array
{
    if (!array_key_exists($status, LAB_STATUSES)) {
        return ['ok' => false, 'message' => 'Invalid lab status.'];
    }
    $uid = current_user()['id'] ?? null;
    $extra = '';
    $bind = [':s' => $status, ':id' => $orderId];
    if ($status === 'sample_collected') {
        $extra = ', sample_collected_at = COALESCE(sample_collected_at, NOW())';
    } elseif ($status === 'completed') {
        $extra = ', verified_by = :u, verified_at = NOW()';
        $bind[':u'] = $uid;
    }
    db_run("UPDATE lab_orders SET status = :s, updated_at = NOW()$extra WHERE order_id = :id", $bind);
    return ['ok' => true, 'message' => 'Lab order marked ' . LAB_STATUSES[$status] . '.'];
}

/** Save test results and optionally verify & release the full report. */
function lab_order_save_results(int $orderId, array $itemsInput, bool $verifyComplete = false): array
{
    $uid = current_user()['id'] ?? null;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $anyResult = false;
        foreach ($itemsInput as $itemId => $row) {
            if (!is_array($row)) continue;
            $val  = trim((string) ($row['result_value'] ?? ''));
            $flag = (string) ($row['abnormal_flag'] ?? 'normal');
            if (!array_key_exists($flag, LAB_ABNORMAL_FLAGS)) $flag = 'normal';
            $rem  = mb_substr(trim((string) ($row['remarks'] ?? '')), 0, 255) ?: null;

            if ($val !== '') {
                $anyResult = true;
                db_run(
                    "UPDATE lab_order_items
                        SET result_value  = :val,
                            abnormal_flag = :flag,
                            remarks       = :rem,
                            resulted_by   = :u,
                            resulted_at   = COALESCE(resulted_at, NOW())
                      WHERE order_item_id = :iid AND order_id = :oid",
                    [
                        ':val'  => mb_substr($val, 0, 255),
                        ':flag' => $flag,
                        ':rem'  => $rem,
                        ':u'    => $uid,
                        ':iid'  => (int) $itemId,
                        ':oid'  => $orderId,
                    ]
                );
            } else {
                db_run(
                    "UPDATE lab_order_items
                        SET result_value  = NULL,
                            abnormal_flag = :flag,
                            remarks       = :rem
                      WHERE order_item_id = :iid AND order_id = :oid",
                    [
                        ':flag' => $flag,
                        ':rem'  => $rem,
                        ':iid'  => (int) $itemId,
                        ':oid'  => $orderId,
                    ]
                );
            }
        }

        if ($verifyComplete) {
            db_run(
                "UPDATE lab_orders
                    SET status = 'completed', verified_by = :u, verified_at = NOW(), updated_at = NOW()
                  WHERE order_id = :oid",
                [':u' => $uid, ':oid' => $orderId]
            );
        } elseif ($anyResult) {
            db_run(
                "UPDATE lab_orders
                    SET status = CASE WHEN status IN ('ordered', 'sample_collected') THEN 'in_progress' ELSE status END,
                        updated_at = NOW()
                  WHERE order_id = :oid",
                [':oid' => $orderId]
            );
        }

        $pdo->commit();
        return ['ok' => true, 'message' => $verifyComplete ? 'Results verified and released.' : 'Lab results saved.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[LAB] save results failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not save lab results.'];
    }
}

/** Add or edit a lab test in the diagnostic catalog. */
function lab_test_save(?int $id, array $in): array
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', trim((string) ($in['code'] ?? ''))));
    $name = trim((string) ($in['name'] ?? ''));
    if ($code === '' || $name === '') {
        return ['ok' => false, 'message' => 'Test code and name are required.'];
    }
    $fields = [
        ':code'   => substr($code, 0, 30),
        ':name'   => mb_substr($name, 0, 160),
        ':cat'    => mb_substr(trim((string) ($in['category'] ?? 'General')) ?: 'General', 0, 60),
        ':sample' => mb_substr(trim((string) ($in['sample_type'] ?? '')), 0, 60) ?: null,
        ':unit'   => mb_substr(trim((string) ($in['unit'] ?? '')), 0, 40) ?: null,
        ':ref'    => mb_substr(trim((string) ($in['reference_range'] ?? '')), 0, 120) ?: null,
        ':price'  => max(0.0, (float) ($in['price'] ?? 0)),
        ':tat'    => max(0, (int) ($in['turnaround_hours'] ?? 2)),
    ];
    try {
        if ($id === null) {
            db_run(
                'INSERT INTO lab_tests (code, name, category, sample_type, unit, reference_range, price, turnaround_hours)
                 VALUES (:code, :name, :cat, :sample, :unit, :ref, :price, :tat)',
                $fields
            );
            return ['ok' => true, 'message' => "Lab test $code added to catalog."];
        }
        db_run(
            'UPDATE lab_tests
                SET code = :code, name = :name, category = :cat, sample_type = :sample,
                    unit = :unit, reference_range = :ref, price = :price, turnaround_hours = :tat
              WHERE test_id = :id',
            $fields + [':id' => $id]
        );
        return ['ok' => true, 'message' => "Lab test $code updated."];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Could not save test (check if code already exists).'];
    }
}

function lab_where(array $filters, array &$params): string
{
    $where = [];
    if (!empty($filters['status'])) {
        if ($filters['status'] === 'pending') {
            $where[] = "lo.status IN ('ordered', 'sample_collected', 'in_progress')";
        } elseif (array_key_exists($filters['status'], LAB_STATUSES)) {
            $where[] = 'lo.status = :st';
            $params[':st'] = $filters['status'];
        }
    }
    if (!empty($filters['q'])) {
        $q = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtolower(trim((string) $filters['q']))) . '%';
        $where[] = "(LOWER(lo.order_number) LIKE :q
                  OR LOWER(p.first_name) LIKE :q
                  OR LOWER(COALESCE(p.last_name, '')) LIKE :q
                  OR LOWER(p.patient_number) LIKE :q)";
        $params[':q'] = $q;
    }
    return $where ? 'WHERE ' . implode(' AND ', $where) : '';
}

function lab_order_count(array $filters = []): int
{
    if (!table_exists('lab_orders')) return 0;
    $params = [];
    $w = lab_where($filters, $params);
    return (int) db_value("SELECT COUNT(*) FROM lab_orders lo JOIN patients p ON p.patient_id = lo.patient_id $w", $params);
}

function lab_order_list(array $filters = [], int $limit = 25, int $offset = 0): array
{
    if (!table_exists('lab_orders')) return [];
    $params = [];
    $w = lab_where($filters, $params);
    $order = ($filters['status'] ?? '') === 'pending'
        ? "CASE lo.priority WHEN 'stat' THEN 0 WHEN 'urgent' THEN 1 ELSE 2 END, lo.ordered_at ASC"
        : 'lo.ordered_at DESC';

    return db_all(
        "SELECT lo.*,
                p.patient_number, p.first_name, p.last_name,
                v.visit_number,
                (SELECT STRING_AGG(li.test_name, ', ' ORDER BY li.order_item_id)
                   FROM lab_order_items li WHERE li.order_id = lo.order_id) AS test_summary,
                (SELECT COUNT(*) FROM lab_order_items li WHERE li.order_id = lo.order_id AND li.abnormal_flag = 'critical') AS critical_count,
                (SELECT COALESCE(SUM(li.price), 0) FROM lab_order_items li WHERE li.order_id = lo.order_id) AS total_price
           FROM lab_orders lo
           JOIN patients p ON p.patient_id = lo.patient_id
           LEFT JOIN visits v ON v.visit_id = lo.visit_id
           $w
          ORDER BY $order
          LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset),
        $params
    );
}

function lab_status_counts(): array
{
    $empty = ['pending' => 0, 'stat' => 0, 'completed' => 0, 'all' => 0];
    if (!table_exists('lab_orders')) return $empty;
    $r = db_one(
        "SELECT COUNT(*) AS all_cnt,
                COUNT(*) FILTER (WHERE status IN ('ordered', 'sample_collected', 'in_progress')) AS pend_cnt,
                COUNT(*) FILTER (WHERE status IN ('ordered', 'sample_collected', 'in_progress') AND priority = 'stat') AS stat_cnt,
                COUNT(*) FILTER (WHERE status = 'completed') AS comp_cnt
           FROM lab_orders"
    );
    return [
        'pending'   => (int) ($r['pend_cnt'] ?? 0),
        'stat'      => (int) ($r['stat_cnt'] ?? 0),
        'completed' => (int) ($r['comp_cnt'] ?? 0),
        'all'       => (int) ($r['all_cnt'] ?? 0),
    ];
}
