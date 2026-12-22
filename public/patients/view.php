<?php

/**
 * ============================================================
 *  Patient Clinical Chart
 * ------------------------------------------------------------
 *  Complete clinical record for a single patient: demographics,
 *  SHA & blood group, prominent allergy banner, latest vitals
 *  telemetry, visits & diagnoses, prescriptions, full dispensing
 *  & batch history, and appointments.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/patients.php';
require_once __DIR__ . '/../../includes/visits.php';
require_once __DIR__ . '/../../includes/prescriptions.php';
require_once __DIR__ . '/../../includes/appointments.php';
require_once __DIR__ . '/../../includes/pharmacy.php';
require_once __DIR__ . '/../../includes/lab.php';
require_once __DIR__ . '/../../includes/wards.php';
require_once __DIR__ . '/../../includes/claims.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE, ROLE_LAB, ROLE_RECEPTIONIST, ROLE_SALES);

$id = input_int($_GET, 'id');
if (!$id) {
    flash('error', 'No patient specified.');
    redirect('patients/index.php');
}

$patient = patient_get($id);
if (!$patient) {
    http_response_code(404);
    $pageTitle = 'Patient not found';
    require __DIR__ . '/../../includes/header.php';
    echo '<div class="alert alert--error"><span>That patient record does not exist.</span></div>';
    require __DIR__ . '/../../includes/footer.php';
    exit;
}

$fullName = patient_name($patient);
$age      = patient_age($patient['date_of_birth']);
$latestV  = patient_latest_vitals($id);
$vFlags   = $latestV ? vitals_flags($latestV) : [];
$isDep    = !empty($patient['is_dependent']);
$guardian = ($isDep && !empty($patient['guardian_patient_id']))
    ? patient_get((int) $patient['guardian_patient_id'])
    : null;
$dependents = !$isDep ? patient_dependents($id) : [];

$visits = table_exists('visits')
    ? db_all(
        "SELECT v.*, d.name AS department_name,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS attending_name,
                (SELECT description FROM visit_diagnoses vd
                  WHERE vd.visit_id = v.visit_id
                  ORDER BY vd.is_primary DESC, vd.diagnosis_id ASC LIMIT 1) AS primary_dx
           FROM visits v
           LEFT JOIN departments d ON d.department_id = v.department_id
           LEFT JOIN users u ON u.user_id = v.attending_by
          WHERE v.patient_id = :pid
          ORDER BY v.started_at DESC
          LIMIT 25",
        [':pid' => $id]
    )
    : [];

$prescriptions = table_exists('prescriptions')
    ? db_all(
        "SELECT rx.*,
                (SELECT STRING_AGG(ri.drug_name, ', ' ORDER BY ri.rx_item_id)
                   FROM prescription_items ri WHERE ri.prescription_id = rx.prescription_id) AS drugs
           FROM prescriptions rx
          WHERE rx.patient_id = :pid
          ORDER BY rx.prescribed_at DESC
          LIMIT 25",
        [':pid' => $id]
    )
    : [];

$dispenses = db_all(
    "SELECT i.invoice_id, i.invoice_number, i.issue_date, i.prescriber, i.prescription_ref,
            ii.quantity, ii.unit_price, ii.subtotal,
            " . (column_exists('invoice_items', 'dosage_instructions') ? 'ii.dosage_instructions' : 'NULL::text AS dosage_instructions') . ",
            p.name, p.strength, p.dosage_form, u.abbreviation AS uom_abbr,
            (SELECT STRING_AGG(pb.batch_number || COALESCE(' (exp ' || TO_CHAR(pb.expiry_date, 'Mon YYYY') || ')', ''), ', ')
               FROM batch_allocations ba
               JOIN product_batches pb ON pb.batch_id = ba.batch_id
              WHERE ba.reference_table = 'invoices'
                AND ba.reference_id = i.invoice_id
                AND ba.product_id = ii.product_id
                AND ba.quantity > 0) AS batches
       FROM invoices i
       JOIN invoice_items ii ON ii.invoice_id = i.invoice_id
       JOIN products p ON p.product_id = ii.product_id
       LEFT JOIN units_of_measurement u ON u.uom_id = p.uom_id
      WHERE i.patient_id = :pid
        AND i.status <> 'cancelled'
      ORDER BY i.issue_date DESC, i.invoice_id DESC
      LIMIT 50",
    [':pid' => $id]
);

$appointments = table_exists('appointments')
    ? db_all(
        "SELECT a.*, d.name AS department_name,
                TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS clinician_name
           FROM appointments a
           LEFT JOIN departments d ON d.department_id = a.department_id
           LEFT JOIN users u ON u.user_id = a.clinician_id
          WHERE a.patient_id = :pid
          ORDER BY a.scheduled_at DESC
          LIMIT 15",
        [':pid' => $id]
    )
    : [];

$labOrders = table_exists('lab_orders')
    ? db_all(
        "SELECT lo.order_id, lo.order_number, lo.status, lo.ordered_at,
                (SELECT STRING_AGG(li.test_name, ', ' ORDER BY li.order_item_id)
                   FROM lab_order_items li WHERE li.order_id = lo.order_id) AS tests
           FROM lab_orders lo
          WHERE lo.patient_id = :pid
          ORDER BY lo.ordered_at DESC LIMIT 15",
        [':pid' => $id]
    )
    : [];

$admissions = table_exists('admissions')
    ? db_all(
        "SELECT a.admission_id, a.admission_number, a.status, a.admitted_at, a.discharged_at,
                w.name AS ward_name, b.bed_number
           FROM admissions a
           JOIN wards w ON w.ward_id = a.ward_id
           JOIN beds b  ON b.bed_id = a.bed_id
          WHERE a.patient_id = :pid
          ORDER BY a.admitted_at DESC LIMIT 10",
        [':pid' => $id]
    )
    : [];

$claims = table_exists('insurance_claims')
    ? db_all(
        "SELECT c.claim_number, c.service_date, c.claimed_amount, c.approved_amount, c.status, ip.name AS provider_name
           FROM insurance_claims c
           JOIN insurance_providers ip ON ip.provider_id = c.provider_id
          WHERE c.patient_id = :pid
          ORDER BY c.service_date DESC LIMIT 10",
        [':pid' => $id]
    )
    : [];

$pageTitle    = $fullName . ' · Patient Chart';
$pageSubtitle = $patient['patient_number'] . ($age ? ' · ' . $age : '') . ($patient['sha_number'] ? ' · SHA ' . $patient['sha_number'] : '');
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Patients', 'href' => 'patients/index.php'],
    ['label' => $fullName],
];
require __DIR__ . '/../../includes/header.php';
?>

<section class="patient-banner">
    <div class="patient-banner-id">
        <span class="patient-avatar"><?= e(initials($fullName)) ?></span>
        <div>
            <div class="u-flex u-gap" style="align-items:center; flex-wrap:wrap;">
                <h2 style="font-size:19px; font-weight:800;"><?= e($fullName) ?></h2>
                <span class="badge badge--info"><?= e($patient['patient_number']) ?></span>
                <?php if ($isDep): ?>
                    <span class="badge badge--warn">
                        Child Dependant (<?= e(PATIENT_GUARDIAN_RELATIONSHIPS[$patient['guardian_relationship'] ?? ''] ?? 'Guardian') ?>)
                    </span>
                <?php endif; ?>
                <?php if (!empty($patient['blood_group'])): ?>
                    <span class="badge badge--blood">Blood <?= e($patient['blood_group']) ?></span>
                <?php endif; ?>
            </div>
            <div class="patient-meta-row">
                <?php if ($age): ?><span>Age: <strong><?= e($age) ?></strong> (<?= e(fmt_date($patient['date_of_birth'])) ?>)</span><?php endif; ?>
                <?php if (!empty($patient['sex'])): ?><span>Sex: <strong><?= e(PATIENT_SEXES[$patient['sex']] ?? $patient['sex']) ?></strong></span><?php endif; ?>
                <?php if (!empty($patient['phone'])): ?><span>Phone: <strong><?= e($patient['phone']) ?></strong></span><?php endif; ?>
                <?php if (!empty($patient['sha_number'])): ?><span><?= $isDep ? 'Guardian SHA' : 'SHA' ?>: <strong><?= e($patient['sha_number']) ?></strong></span><?php endif; ?>
                <?php if (!empty($patient['national_id'])): ?><span><?= $isDep ? 'Guardian ID' : 'ID' ?>: <?= e($patient['national_id']) ?></span><?php endif; ?>
                <?php if ($isDep): ?>
                    <span>
                        <?= e(PATIENT_GUARDIAN_RELATIONSHIPS[$patient['guardian_relationship'] ?? ''] ?? 'Parent / Guardian') ?>:
                        <?php if ($guardian): ?>
                            <a href="<?= e(url('patients/view.php?id=' . (int) $guardian['patient_id'])) ?>" style="font-weight:700;">
                                <?= e(patient_name($guardian)) ?> (<?= e($guardian['patient_number']) ?>)
                            </a>
                        <?php else: ?>
                            <strong><?= e($patient['guardian_name'] ?: '—') ?></strong>
                        <?php endif; ?>
                        <?= !empty($patient['guardian_phone']) ? ' (' . e($patient['guardian_phone']) . ')' : '' ?>
                    </span>
                <?php elseif (!empty($patient['next_of_kin_name'])): ?>
                    <span>Next of kin: <?= e($patient['next_of_kin_name']) ?><?= $patient['next_of_kin_phone'] ? ' (' . e($patient['next_of_kin_phone']) . ')' : '' ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="patient-banner-actions">
        <a class="btn btn-primary btn-sm" href="<?= e(url('visits/index.php?new=1&patient_id=' . $id)) ?>">
            <?= icon('stethoscope') ?> Start Visit
        </a>
        <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN)): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('prescriptions/index.php?new=1&patient_id=' . $id)) ?>">
                <?= icon('rx') ?> New Rx
            </a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('lab/index.php?new=1&patient_id=' . $id)) ?>">
            <?= icon('flask') ?> Order Lab
        </a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('wards/index.php?new=1&patient_id=' . $id)) ?>">
            <?= icon('hospital') ?> Admit
        </a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('counter/index.php?patient_id=' . $id)) ?>">
            <?= icon('pill') ?> Dispense
        </a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('appointments/index.php?new=1&patient_id=' . $id)) ?>">
            <?= icon('calendar') ?> Book Apt
        </a>
        <?php if (!$isDep && patient_guardian_columns_ready()): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('patients/index.php?new=1&guardian_id=' . $id)) ?>">
                <?= icon('plus') ?> Register Child
            </a>
        <?php endif; ?>
    </div>
</section>

<?php if ($dependents): ?>
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('users') ?> Registered Child Dependants (<?= count($dependents) ?>)</h2>
        <a class="panel-link" href="<?= e(url('patients/index.php?new=1&guardian_id=' . $id)) ?>">+ Register Child</a>
    </div>
    <ul class="feed">
        <?php foreach ($dependents as $ch): ?>
            <li class="feed-item">
                <div class="feed-main">
                    <a class="feed-title" href="<?= e(url('patients/view.php?id=' . (int) $ch['patient_id'])) ?>">
                        <?= e(patient_name($ch)) ?> &middot; <?= e($ch['patient_number']) ?>
                    </a>
                    <span class="feed-sub">
                        <?= e(patient_age($ch['date_of_birth']) ?? 'DOB not set') ?>
                        <?= !empty($ch['sha_number']) ? ' · SHA ' . e($ch['sha_number']) : '' ?>
                    </span>
                </div>
                <span class="badge badge--info"><?= e(PATIENT_GUARDIAN_RELATIONSHIPS[$ch['guardian_relationship'] ?? ''] ?? 'Dependant') ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<!-- Allergies & Chronic Conditions -->
<?php if (!empty($patient['allergies'])): ?>
    <div class="allergy-banner" role="alert">
        <?= icon('alert') ?>
        <div>
            <strong>Recorded Allergies:</strong> <?= e($patient['allergies']) ?>
            <?php if (!empty($patient['chronic_conditions'])): ?>
                <div style="margin-top:4px;"><strong>Long-term conditions:</strong> <?= e($patient['chronic_conditions']) ?></div>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert--success" role="status">
        <span>
            No allergies recorded on file.
            <?php if (!empty($patient['chronic_conditions'])): ?>
                &middot; <strong>Long-term conditions:</strong> <?= e($patient['chronic_conditions']) ?>
            <?php endif; ?>
        </span>
    </div>
<?php endif; ?>

<!-- Latest Vitals Summary -->
<?php if ($latestV):
    $bmi = vitals_bmi(
        $latestV['weight_kg'] !== null ? (float) $latestV['weight_kg'] : null,
        $latestV['height_cm'] !== null ? (float) $latestV['height_cm'] : null
    );
?>
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('heart-pulse') ?> Latest Vitals</h2>
        <span class="panel-sub">
            Recorded <?= e(date('d M Y, H:i', strtotime((string) $latestV['recorded_at']))) ?>
            (<?= e($latestV['visit_number']) ?>)
        </span>
    </div>
    <div class="vitals-grid">
        <div class="vital-tile <?= $vFlags['temp'] ? 'vital-tile--' . e($vFlags['temp']) : '' ?>">
            <span class="vital-label">Temp</span>
            <span class="vital-val"><?= $latestV['temperature_c'] !== null ? e($latestV['temperature_c']) . ' <span class="vital-unit">°C</span>' : '—' ?></span>
        </div>
        <div class="vital-tile <?= $vFlags['bp'] ? 'vital-tile--' . e($vFlags['bp']) : '' ?>">
            <span class="vital-label">BP</span>
            <span class="vital-val"><?= ($latestV['bp_systolic'] || $latestV['bp_diastolic']) ? e(($latestV['bp_systolic'] ?? '?') . '/' . ($latestV['bp_diastolic'] ?? '?')) : '—' ?></span>
        </div>
        <div class="vital-tile <?= $vFlags['pulse'] ? 'vital-tile--' . e($vFlags['pulse']) : '' ?>">
            <span class="vital-label">Pulse</span>
            <span class="vital-val"><?= $latestV['pulse_bpm'] !== null ? e($latestV['pulse_bpm']) . ' <span class="vital-unit">bpm</span>' : '—' ?></span>
        </div>
        <div class="vital-tile <?= $vFlags['spo2'] ? 'vital-tile--' . e($vFlags['spo2']) : '' ?>">
            <span class="vital-label">SpO2</span>
            <span class="vital-val"><?= $latestV['spo2_pct'] !== null ? e($latestV['spo2_pct']) . '<span class="vital-unit">%</span>' : '—' ?></span>
        </div>
        <div class="vital-tile">
            <span class="vital-label">Weight / BMI</span>
            <span class="vital-val"><?= $latestV['weight_kg'] !== null ? e($latestV['weight_kg']) . ' <span class="vital-unit">kg</span>' : '—' ?><?= $bmi !== null ? ' <span class="vital-unit">(' . e((string) $bmi) . ')</span>' : '' ?></span>
        </div>
        <div class="vital-tile <?= $vFlags['glucose'] ? 'vital-tile--' . e($vFlags['glucose']) : '' ?>">
            <span class="vital-label">Glucose</span>
            <span class="vital-val"><?= $latestV['blood_glucose'] !== null ? e($latestV['blood_glucose']) . ' <span class="vital-unit">mmol/L</span>' : '—' ?></span>
        </div>
    </div>
</section>
<?php endif; ?>

<div class="clinical-grid-2">
    <!-- Clinical Visits -->
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('stethoscope') ?> Clinical Visits (<?= count($visits) ?>)</h2>
            <a class="panel-link" href="<?= e(url('visits/index.php?new=1&patient_id=' . $id)) ?>">+ Start Visit</a>
        </div>
        <?php if ($visits): ?>
            <ul class="feed">
                <?php foreach ($visits as $v): ?>
                    <li class="feed-item">
                        <div class="feed-main">
                            <a class="feed-title" href="<?= e(url('visits/view.php?id=' . (int) $v['visit_id'])) ?>">
                                <?= e($v['visit_number']) ?> &middot; <?= e(VISIT_TYPES[$v['visit_type']] ?? $v['visit_type']) ?>
                            </a>
                            <span class="feed-sub">
                                <?= e(date('d M Y, H:i', strtotime((string) $v['started_at']))) ?>
                                <?php if (!empty($v['primary_dx'])): ?> &middot; <?= e($v['primary_dx']) ?><?php elseif (!empty($v['chief_complaint'])): ?> &middot; <?= e(mb_strimwidth($v['chief_complaint'], 0, 50, '…')) ?><?php endif; ?>
                            </span>
                        </div>
                        <div class="feed-meta">
                            <span class="badge badge--<?= e($v['status']) ?>"><?= e(VISIT_STATUSES[$v['status']] ?? $v['status']) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">No clinical visits recorded yet.</p>
        <?php endif; ?>
    </section>

    <!-- Prescriptions & Appointments -->
    <div style="display:flex; flex-direction:column; gap:20px;">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('rx') ?> Prescriptions (<?= count($prescriptions) ?>)</h2>
                <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN)): ?>
                    <a class="panel-link" href="<?= e(url('prescriptions/index.php?new=1&patient_id=' . $id)) ?>">+ New Rx</a>
                <?php endif; ?>
            </div>
            <?php if ($prescriptions): ?>
                <ul class="feed">
                    <?php foreach ($prescriptions as $rx): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <a class="feed-title" href="<?= e(url('prescriptions/view.php?id=' . (int) $rx['prescription_id'])) ?>">
                                    <?= e($rx['rx_number']) ?> &middot; <?= e($rx['prescriber_name']) ?>
                                </a>
                                <span class="feed-sub"><?= e(mb_strimwidth((string) ($rx['drugs'] ?: '—'), 0, 65, '…')) ?></span>
                            </div>
                            <div class="feed-meta">
                                <span class="badge badge--<?= e($rx['status']) ?>"><?= e(RX_STATUSES[$rx['status']] ?? $rx['status']) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty">No prescriptions issued yet.</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('calendar') ?> Appointments (<?= count($appointments) ?>)</h2>
                <a class="panel-link" href="<?= e(url('appointments/index.php?new=1&patient_id=' . $id)) ?>">+ Book</a>
            </div>
            <?php if ($appointments): ?>
                <ul class="feed">
                    <?php foreach ($appointments as $a): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <span class="feed-title"><?= e(date('d M Y · H:i', strtotime((string) $a['scheduled_at']))) ?></span>
                                <span class="feed-sub"><?= e(APPOINTMENT_TYPES[$a['appointment_type']] ?? $a['appointment_type']) ?><?= $a['reason'] ? ' · ' . e($a['reason']) : '' ?></span>
                            </div>
                            <span class="badge badge--<?= e($a['status']) ?>"><?= e(APPOINTMENT_STATUSES[$a['status']] ?? $a['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty">No appointments booked.</p>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Laboratory Results, Inpatient Admissions & Insurance Claims -->
<div class="clinical-grid-2">
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('flask') ?> Lab &amp; Diagnostic History (<?= count($labOrders) ?>)</h2>
            <a class="panel-link" href="<?= e(url('lab/index.php?new=1&patient_id=' . $id)) ?>">+ Order Lab</a>
        </div>
        <?php if ($labOrders): ?>
            <ul class="feed">
                <?php foreach ($labOrders as $lo): ?>
                    <li class="feed-item">
                        <div class="feed-main">
                            <a class="feed-title" href="<?= e(url('lab/order.php?id=' . (int) $lo['order_id'])) ?>"><?= e($lo['order_number']) ?></a>
                            <span class="feed-sub"><?= e(fmt_date($lo['ordered_at'])) ?> &middot; <?= e(mb_strimwidth((string) ($lo['tests'] ?: '—'), 0, 55, '…')) ?></span>
                        </div>
                        <span class="badge badge--<?= e($lo['status']) ?>"><?= e(LAB_STATUSES[$lo['status']] ?? $lo['status']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">No lab or imaging orders recorded.</p>
        <?php endif; ?>
    </section>

    <div style="display:flex; flex-direction:column; gap:20px;">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('hospital') ?> Inpatient Admissions (<?= count($admissions) ?>)</h2>
                <a class="panel-link" href="<?= e(url('wards/index.php?new=1&patient_id=' . $id)) ?>">+ Admit</a>
            </div>
            <?php if ($admissions): ?>
                <ul class="feed">
                    <?php foreach ($admissions as $ad): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <a class="feed-title" href="<?= e(url('wards/admission.php?id=' . (int) $ad['admission_id'])) ?>">
                                    <?= e($ad['admission_number']) ?> &middot; <?= e($ad['ward_name'] . ' (' . $ad['bed_number'] . ')') ?>
                                </a>
                                <span class="feed-sub">Admitted <?= e(fmt_date($ad['admitted_at'])) ?><?= $ad['discharged_at'] ? ' · Discharged ' . e(fmt_date($ad['discharged_at'])) : '' ?></span>
                            </div>
                            <span class="badge badge--<?= e($ad['status']) ?>"><?= e(ADMISSION_STATUSES[$ad['status']] ?? $ad['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty">No inpatient admissions.</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('shield') ?> Insurance &amp; SHA Claims (<?= count($claims) ?>)</h2>
                <a class="panel-link" href="<?= e(url('claims/index.php?new=1&patient_id=' . $id)) ?>">+ File Claim</a>
            </div>
            <?php if ($claims): ?>
                <ul class="feed">
                    <?php foreach ($claims as $cl): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <span class="feed-title"><?= e($cl['claim_number']) ?> &middot; <?= e($cl['provider_name']) ?></span>
                                <span class="feed-sub"><?= e(fmt_date($cl['service_date'])) ?></span>
                            </div>
                            <div class="feed-meta">
                                <span class="feed-amount"><?= e(money($cl['claimed_amount'])) ?></span>
                                <span class="badge badge--<?= e($cl['status'] === 'paid' ? 'active' : 'pending') ?>"><?= e(CLAIM_STATUSES[$cl['status']] ?? $cl['status']) ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty">No insurance or SHA claims filed.</p>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Medication / Dispensing History -->
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('pill') ?> Medication &amp; Dispensing History</h2>
        <span class="panel-sub"><?= count($dispenses) ?> dispensed item<?= count($dispenses) === 1 ? '' : 's' ?></span>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Medicine</th>
                    <th>Batch &amp; Expiry</th>
                    <th>Dosage Instructions</th>
                    <th>Prescriber</th>
                    <th class="ta-right">Qty</th>
                    <th class="ta-right">Receipt</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$dispenses): ?>
                    <tr><td colspan="7" class="table-empty">No medicines dispensed to this patient yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($dispenses as $d): ?>
                    <tr>
                        <td><?= e(fmt_date($d['issue_date'])) ?></td>
                        <td><span class="cell-title"><?= e(drug_label($d)) ?></span></td>
                        <td class="cell-muted"><?= e($d['batches'] ?: '—') ?></td>
                        <td><?= e($d['dosage_instructions'] ?: '—') ?></td>
                        <td class="cell-muted"><?= e($d['prescriber'] ?: 'OTC / Self') ?></td>
                        <td class="ta-right"><?= e(num($d['quantity'], 2)) ?> <?= e($d['uom_abbr'] ?: '') ?></td>
                        <td class="ta-right">
                            <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener"
                               href="<?= e(url('invoices/receipt.php?id=' . (int) $d['invoice_id'])) ?>">
                                <?= e($d['invoice_number']) ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if (!empty($patient['notes'])): ?>
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">General Patient Notes</h2></div>
    <div class="u-pad"><?= nl2br(e($patient['notes'])) ?></div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
