<?php

/**
 * ============================================================
 *  Clinical Visit Chart — Vitals, Diagnoses, Notes & Rx
 * ------------------------------------------------------------
 *  Full consultation view for one patient encounter. Captures
 *  triage vitals (with abnormal flags & BMI), ICD-10 diagnoses,
 *  consultation notes, disposition and linked prescriptions.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/visits.php';
require_once __DIR__ . '/../../includes/prescriptions.php';
require_once __DIR__ . '/../../includes/lab.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE, ROLE_LAB, ROLE_RECEPTIONIST, ROLE_SALES);

$id = input_int($_GET, 'id') ?? input_int($_POST, 'visit_id');
if (!$id) {
    flash('error', 'No visit specified.');
    redirect('visits/index.php');
}

/* ── Handle clinical actions ──────────────────────────────── */
if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired. Reload and try again.');
        redirect('visits/view.php?id=' . $id);
    }

    $action = (string) ($_POST['_action'] ?? '');
    if ($action === 'update_clinical') {
        $res = visit_update_clinical($id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'add_vitals') {
        $res = visit_add_vitals($id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'add_diagnosis') {
        $res = visit_add_diagnosis($id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'delete_diagnosis') {
        visit_delete_diagnosis((int) ($_POST['diagnosis_id'] ?? 0), $id);
        flash('success', 'Diagnosis removed.');
    } elseif ($action === 'add_charge') {
        $res = visit_add_charge($id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'delete_charge') {
        visit_delete_charge((int) ($_POST['charge_id'] ?? 0), $id);
        flash('success', 'Charge removed.');
    } elseif ($action === 'bill_visit') {
        $res = visit_bill_charges_to_invoice($id);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        if ($res['ok'] && $res['invoice_id']) {
            redirect('invoices/view.php?id=' . (int) $res['invoice_id']);
        }
    }
    redirect('visits/view.php?id=' . $id);
}

$visit = visit_get($id);
if (!$visit) {
    http_response_code(404);
    $pageTitle = 'Visit not found';
    require __DIR__ . '/../../includes/header.php';
    echo '<div class="alert alert--error"><span>That visit record does not exist.</span></div>';
    require __DIR__ . '/../../includes/footer.php';
    exit;
}

$vitals    = visit_vitals_list($id);
$latestV   = $vitals[0] ?? null;
$vFlags    = $latestV ? vitals_flags($latestV) : [];
$diagnoses = visit_diagnoses_list($id);

$prescriptions = table_exists('prescriptions')
    ? db_all(
        "SELECT rx.*,
                (SELECT STRING_AGG(ri.drug_name, ', ' ORDER BY ri.rx_item_id)
                   FROM prescription_items ri WHERE ri.prescription_id = rx.prescription_id) AS drugs
           FROM prescriptions rx
          WHERE rx.visit_id = :vid
          ORDER BY rx.prescribed_at DESC",
        [':vid' => $id]
    )
    : [];

$invoices = db_all(
    "SELECT invoice_id, invoice_number, issue_date, total_amount, status
       FROM invoices
      WHERE visit_id = :vid
      ORDER BY invoice_id DESC",
    [':vid' => $id]
);

$labOrders = table_exists('lab_orders')
    ? db_all(
        "SELECT lo.order_id, lo.order_number, lo.status, lo.priority, lo.ordered_at,
                (SELECT STRING_AGG(li.test_name, ', ' ORDER BY li.order_item_id)
                   FROM lab_order_items li WHERE li.order_id = lo.order_id) AS tests
           FROM lab_orders lo
          WHERE lo.visit_id = :vid
          ORDER BY lo.ordered_at DESC",
        [':vid' => $id]
    )
    : [];

$charges = visit_charges_list($id);
$unbilledTotal = array_sum(array_map(
    static fn(array $ch): float => empty($ch['invoice_id']) ? (float) $ch['amount'] : 0.0,
    $charges
));

$activeAdmission = table_exists('admissions')
    ? db_one(
        "SELECT a.admission_id, a.admission_number, w.name AS ward_name, b.bed_number
           FROM admissions a
           JOIN wards w ON w.ward_id = a.ward_id
           JOIN beds b  ON b.bed_id = a.bed_id
          WHERE a.visit_id = :vid AND a.status = 'admitted' LIMIT 1",
        [':vid' => $id]
    )
    : null;

$departments = table_exists('departments')
    ? db_all("SELECT department_id, name FROM departments WHERE is_active ORDER BY name")
    : [];
$clinicians = db_all(
    "SELECT user_id, TRIM(CONCAT(first_name, ' ', last_name)) AS full_name, email
       FROM users WHERE is_active ORDER BY first_name, last_name"
);

$tp = (string) ($visit['triage_priority'] ?? 'routine');
$patientFull = patient_name($visit);
$age = patient_age($visit['date_of_birth']);

$pageTitle    = $visit['visit_number'] . ' · ' . $patientFull;
$pageSubtitle = (VISIT_TYPES[$visit['visit_type']] ?? $visit['visit_type']) . ' · Started ' . date('d M Y, H:i', strtotime((string) $visit['started_at']));
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Visits & Triage', 'href' => 'visits/index.php'],
    ['label' => $visit['visit_number']],
];
require __DIR__ . '/../../includes/header.php';
?>

<!-- Patient & Visit Clinical Banner -->
<section class="patient-banner">
    <div class="patient-banner-id">
        <span class="patient-avatar"><?= e(initials($patientFull)) ?></span>
        <div>
            <div class="u-flex u-gap" style="align-items:center; flex-wrap:wrap;">
                <a href="<?= e(url('patients/view.php?id=' . (int) $visit['patient_id'])) ?>" style="font-size:18px; font-weight:800;">
                    <?= e($patientFull) ?>
                </a>
                <span class="badge badge--triage-<?= e($tp) ?>"><?= e(TRIAGE_PRIORITIES[$tp] ?? ucfirst($tp)) ?></span>
                <span class="badge badge--<?= e($visit['status']) ?>"><?= e(VISIT_STATUSES[$visit['status']] ?? $visit['status']) ?></span>
                <?php if (!empty($visit['blood_group'])): ?>
                    <span class="badge badge--blood"><?= e($visit['blood_group']) ?></span>
                <?php endif; ?>
            </div>
            <div class="patient-meta-row">
                <span><strong><?= e($visit['patient_number']) ?></strong></span>
                <?php if ($age): ?><span><?= e($age) ?></span><?php endif; ?>
                <?php if (!empty($visit['sex'])): ?><span><?= e(PATIENT_SEXES[$visit['sex']] ?? $visit['sex']) ?></span><?php endif; ?>
                <?php if (!empty($visit['sha_number'])): ?><span>SHA: <strong><?= e($visit['sha_number']) ?></strong></span><?php endif; ?>
                <?php if (!empty($visit['patient_phone'])): ?><span><?= e($visit['patient_phone']) ?></span><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="patient-banner-actions">
        <a class="btn btn-primary btn-sm"
           href="<?= e(url('prescriptions/index.php?new=1&patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id)) ?>">
            <?= icon('rx') ?> Write Rx
        </a>
        <a class="btn btn-ghost btn-sm"
           href="<?= e(url('lab/index.php?new=1&patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id)) ?>">
            <?= icon('flask') ?> Order Lab
        </a>
        <?php if ($activeAdmission): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('wards/admission.php?id=' . (int) $activeAdmission['admission_id'])) ?>">
                <?= icon('hospital') ?> <?= e($activeAdmission['ward_name'] . ' · ' . $activeAdmission['bed_number']) ?>
            </a>
        <?php else: ?>
            <a class="btn btn-ghost btn-sm"
               href="<?= e(url('wards/index.php?new=1&patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id)) ?>">
                <?= icon('hospital') ?> Admit to Ward
            </a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm"
           href="<?= e(url('counter/index.php?patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id)) ?>">
            <?= icon('pill') ?> Dispense
        </a>
        <a class="btn btn-ghost btn-sm"
           href="<?= e(url('claims/index.php?new=1&patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id . ($unbilledTotal > 0 ? '&amount=' . $unbilledTotal : ''))) ?>">
            <?= icon('shield') ?> File Claim
        </a>
    </div>
</section>

<?php if (!empty($visit['allergies'])): ?>
    <div class="allergy-banner" role="alert">
        <?= icon('alert') ?>
        <div>
            <strong>Recorded Allergies:</strong> <?= e($visit['allergies']) ?>
            <?php if (!empty($visit['chronic_conditions'])): ?>
                <div style="margin-top:3px; opacity:.9;"><strong>Chronic conditions:</strong> <?= e($visit['chronic_conditions']) ?></div>
            <?php endif; ?>
        </div>
    </div>
<?php elseif (!empty($visit['chronic_conditions'])): ?>
    <div class="alert alert--info" role="status">
        <span><strong>Chronic conditions:</strong> <?= e($visit['chronic_conditions']) ?> &middot; No allergies recorded.</span>
    </div>
<?php endif; ?>

<!-- Latest Vitals Telemetry Strip -->
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('heart-pulse') ?> Vital Signs</h2>
        <div class="panel-actions">
            <?php if ($latestV): ?>
                <span class="panel-sub">Last recorded <?= e(date('d M, H:i', strtotime((string) $latestV['recorded_at']))) ?></span>
            <?php endif; ?>
            <button type="button" class="btn btn-primary btn-sm"
                    data-modal-open="tplVitals" data-modal-title="Record Vital Signs" data-modal-wide>
                <?= icon('plus') ?> Record Vitals
            </button>
        </div>
    </div>

    <?php if ($latestV):
        $bmi = vitals_bmi(
            $latestV['weight_kg'] !== null ? (float) $latestV['weight_kg'] : null,
            $latestV['height_cm'] !== null ? (float) $latestV['height_cm'] : null
        );
    ?>
        <div class="vitals-grid">
            <div class="vital-tile <?= $vFlags['temp'] ? 'vital-tile--' . e($vFlags['temp']) : '' ?>">
                <span class="vital-label">Temperature</span>
                <span class="vital-val"><?= $latestV['temperature_c'] !== null ? e($latestV['temperature_c']) . ' <span class="vital-unit">°C</span>' : '—' ?></span>
            </div>
            <div class="vital-tile <?= $vFlags['bp'] ? 'vital-tile--' . e($vFlags['bp']) : '' ?>">
                <span class="vital-label">Blood Pressure</span>
                <span class="vital-val">
                    <?= ($latestV['bp_systolic'] || $latestV['bp_diastolic'])
                        ? e(($latestV['bp_systolic'] ?? '?') . '/' . ($latestV['bp_diastolic'] ?? '?')) . ' <span class="vital-unit">mmHg</span>'
                        : '—' ?>
                </span>
            </div>
            <div class="vital-tile <?= $vFlags['pulse'] ? 'vital-tile--' . e($vFlags['pulse']) : '' ?>">
                <span class="vital-label">Pulse</span>
                <span class="vital-val"><?= $latestV['pulse_bpm'] !== null ? e($latestV['pulse_bpm']) . ' <span class="vital-unit">bpm</span>' : '—' ?></span>
            </div>
            <div class="vital-tile <?= $vFlags['spo2'] ? 'vital-tile--' . e($vFlags['spo2']) : '' ?>">
                <span class="vital-label">SpO2</span>
                <span class="vital-val"><?= $latestV['spo2_pct'] !== null ? e($latestV['spo2_pct']) . ' <span class="vital-unit">%</span>' : '—' ?></span>
            </div>
            <div class="vital-tile <?= $vFlags['rr'] ? 'vital-tile--' . e($vFlags['rr']) : '' ?>">
                <span class="vital-label">Resp. Rate</span>
                <span class="vital-val"><?= $latestV['respiratory_rate'] !== null ? e($latestV['respiratory_rate']) . ' <span class="vital-unit">/min</span>' : '—' ?></span>
            </div>
            <div class="vital-tile">
                <span class="vital-label">Weight / Height</span>
                <span class="vital-val">
                    <?= $latestV['weight_kg'] !== null ? e($latestV['weight_kg']) . ' <span class="vital-unit">kg</span>' : '—' ?>
                    <?php if ($bmi !== null): ?><span class="vital-unit">· BMI <?= e((string) $bmi) ?></span><?php endif; ?>
                </span>
            </div>
            <div class="vital-tile <?= $vFlags['glucose'] ? 'vital-tile--' . e($vFlags['glucose']) : '' ?>">
                <span class="vital-label">Blood Glucose</span>
                <span class="vital-val"><?= $latestV['blood_glucose'] !== null ? e($latestV['blood_glucose']) . ' <span class="vital-unit">mmol/L</span>' : '—' ?></span>
            </div>
        </div>
    <?php else: ?>
        <p class="feed-empty" style="padding:20px;">No vitals recorded for this visit yet.</p>
    <?php endif; ?>
</section>

<div class="clinical-grid-2">
    <!-- Left: Consultation Notes & Disposition -->
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('stethoscope') ?> Consultation &amp; Disposition</h2>
        </div>
        <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>" class="u-pad">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="update_clinical">
            <input type="hidden" name="visit_id" value="<?= $id ?>">

            <div class="form-grid-3">
                <div class="form-group">
                    <label class="form-label">Visit Type</label>
                    <select name="visit_type" class="form-control">
                        <?php foreach (VISIT_TYPES as $k => $lbl): ?>
                            <option value="<?= e($k) ?>" <?= $visit['visit_type'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Triage Priority</label>
                    <select name="triage_priority" class="form-control">
                        <?php foreach (TRIAGE_PRIORITIES as $k => $lbl): ?>
                            <option value="<?= e($k) ?>" <?= $tp === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <?php foreach (VISIT_STATUSES as $k => $lbl): ?>
                            <option value="<?= e($k) ?>" <?= $visit['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-grid-2" style="margin-top:10px;">
                <div class="form-group">
                    <label class="form-label">Department</label>
                    <select name="department_id" class="form-control">
                        <option value="">&mdash; None &mdash;</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= (int) $d['department_id'] ?>"
                                <?= (int) $visit['department_id'] === (int) $d['department_id'] ? 'selected' : '' ?>>
                                <?= e($d['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Attending Clinician</label>
                    <select name="attending_by" class="form-control">
                        <option value="">&mdash; Unassigned &mdash;</option>
                        <?php foreach ($clinicians as $c): ?>
                            <option value="<?= (int) $c['user_id'] ?>"
                                <?= (int) $visit['attending_by'] === (int) $c['user_id'] ? 'selected' : '' ?>>
                                <?= e($c['full_name'] ?: $c['email']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group" style="margin-top:10px;">
                <label class="form-label">Chief Complaint</label>
                <textarea name="chief_complaint" class="form-control" rows="2"><?= e($visit['chief_complaint'] ?? '') ?></textarea>
            </div>

            <div class="form-group" style="margin-top:10px;">
                <label class="form-label">Clinical Findings &amp; Examination Notes</label>
                <textarea name="clinical_notes" class="form-control" rows="4"
                          placeholder="History of presenting illness, physical findings, treatment plan&hellip;"><?= e($visit['clinical_notes'] ?? '') ?></textarea>
            </div>

            <div class="form-grid-2" style="margin-top:10px;">
                <div class="form-group">
                    <label class="form-label">Disposition</label>
                    <select name="disposition" class="form-control">
                        <option value="">&mdash; Not set &mdash;</option>
                        <?php foreach (VISIT_DISPOSITIONS as $k => $lbl): ?>
                            <option value="<?= e($k) ?>" <?= ($visit['disposition'] ?? '') === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Follow-up Date</label>
                    <input type="date" name="follow_up_date" class="form-control"
                           value="<?= e($visit['follow_up_date'] ?? '') ?>">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Clinical Chart</button>
            </div>
        </form>
    </section>

    <!-- Right: Diagnoses, Prescriptions & Dispensing -->
    <div style="display:flex; flex-direction:column; gap:20px;">
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Diagnoses (ICD-10)</h2>
            </div>
            <div class="u-pad">
                <?php if ($diagnoses): ?>
                    <ul class="feed" style="margin:-16px -20px 14px;">
                        <?php foreach ($diagnoses as $dx): ?>
                            <li class="feed-item">
                                <div class="feed-main">
                                    <span class="feed-title">
                                        <?php if (!empty($dx['code'])): ?>
                                            <span class="tag-inline" style="margin:0 6px 0 0;"><?= e($dx['code']) ?></span>
                                        <?php endif; ?>
                                        <?= e($dx['description']) ?>
                                    </span>
                                    <span class="feed-sub">
                                        <?= $dx['is_primary'] ? 'Primary diagnosis' : 'Secondary' ?>
                                        <?php if (!empty($dx['recorded_by_name'])): ?> &middot; <?= e($dx['recorded_by_name']) ?><?php endif; ?>
                                    </span>
                                </div>
                                <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>" class="inline-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="_action" value="delete_diagnosis">
                                    <input type="hidden" name="visit_id" value="<?= $id ?>">
                                    <input type="hidden" name="diagnosis_id" value="<?= (int) $dx['diagnosis_id'] ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm" title="Remove diagnosis">&times;</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="hint" style="margin-bottom:12px;">No diagnoses recorded for this visit yet.</p>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="add_diagnosis">
                    <input type="hidden" name="visit_id" value="<?= $id ?>">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label">ICD-10 Code <span class="opt">(optional)</span></label>
                            <input type="text" name="code" class="form-control" maxlength="20" placeholder="e.g. J06.9, I10, E11">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Diagnosis <span class="req">*</span></label>
                            <input type="text" name="description" class="form-control" required maxlength="255" placeholder="Acute upper respiratory infection">
                        </div>
                    </div>
                    <div class="form-inline-between" style="margin-top:8px;">
                        <label class="checkbox">
                            <input type="checkbox" name="is_primary" value="1" <?= !$diagnoses ? 'checked' : '' ?>>
                            <span>Primary diagnosis</span>
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm"><?= icon('plus') ?> Add Diagnosis</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('rx') ?> Visit Prescriptions</h2>
                <a class="panel-link" href="<?= e(url('prescriptions/index.php?new=1&patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id)) ?>">
                    + Issue Rx
                </a>
            </div>
            <?php if ($prescriptions): ?>
                <ul class="feed">
                    <?php foreach ($prescriptions as $rx): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <a class="feed-title" href="<?= e(url('prescriptions/view.php?id=' . (int) $rx['prescription_id'])) ?>">
                                    <?= e($rx['rx_number']) ?> &middot; <?= e($rx['prescriber_name']) ?>
                                </a>
                                <span class="feed-sub"><?= e($rx['drugs'] ?: '—') ?></span>
                            </div>
                            <div class="feed-meta">
                                <span class="badge badge--<?= e($rx['status']) ?>"><?= e(RX_STATUSES[$rx['status']] ?? $rx['status']) ?></span>
                                <?php if (in_array($rx['status'], ['pending', 'partially_dispensed'], true)): ?>
                                    <a class="btn btn-primary btn-sm"
                                       href="<?= e(url('counter/index.php?rx_id=' . (int) $rx['prescription_id'])) ?>">Dispense</a>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty" style="padding:20px;">No prescriptions issued on this visit.</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('flask') ?> Lab &amp; Imaging Orders (<?= count($labOrders) ?>)</h2>
                <a class="panel-link" href="<?= e(url('lab/index.php?new=1&patient_id=' . (int) $visit['patient_id'] . '&visit_id=' . $id)) ?>">+ Order Lab</a>
            </div>
            <?php if ($labOrders): ?>
                <ul class="feed">
                    <?php foreach ($labOrders as $lo): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <a class="feed-title" href="<?= e(url('lab/order.php?id=' . (int) $lo['order_id'])) ?>"><?= e($lo['order_number']) ?></a>
                                <span class="feed-sub"><?= e(mb_strimwidth((string) ($lo['tests'] ?: '—'), 0, 60, '…')) ?></span>
                            </div>
                            <span class="badge badge--<?= e($lo['status']) ?>"><?= e(LAB_STATUSES[$lo['status']] ?? $lo['status']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty" style="padding:18px;">No laboratory or imaging orders on this visit.</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><?= icon('invoice') ?> Clinical Visit Charges &amp; Billing</h2>
                <?php if ($unbilledTotal > 0.005): ?>
                    <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="bill_visit">
                        <input type="hidden" name="visit_id" value="<?= $id ?>">
                        <button type="submit" class="btn btn-primary btn-sm">Generate Invoice (<?= e(money($unbilledTotal)) ?>)</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="u-pad">
                <?php if ($charges): ?>
                    <ul class="feed" style="margin:-16px -20px 14px;">
                        <?php foreach ($charges as $ch): ?>
                            <li class="feed-item">
                                <div class="feed-main">
                                    <span class="feed-title"><?= e($ch['description']) ?></span>
                                    <span class="feed-sub">
                                        <?= e(VISIT_CHARGE_TYPES[$ch['charge_type']] ?? $ch['charge_type']) ?>
                                        &middot; <?= e(num($ch['quantity'], 2)) ?> &times; <?= e(money($ch['unit_price'])) ?>
                                        <?php if (!empty($ch['invoice_number'])): ?>
                                            &middot; <span class="badge badge--active">Billed <?= e($ch['invoice_number']) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                                <div class="feed-meta">
                                    <span class="feed-amount"><?= e(money($ch['amount'])) ?></span>
                                    <?php if (empty($ch['invoice_id'])): ?>
                                        <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="_action" value="delete_charge">
                                            <input type="hidden" name="visit_id" value="<?= $id ?>">
                                            <input type="hidden" name="charge_id" value="<?= (int) $ch['charge_id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm" title="Remove charge">&times;</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="hint" style="margin-bottom:10px;">Add consultation, procedure, dressing or bed fees here to consolidate into a hospital invoice.</p>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="add_charge">
                    <input type="hidden" name="visit_id" value="<?= $id ?>">
                    <div class="form-grid-3">
                        <div class="form-group">
                            <label class="form-label">Type</label>
                            <select name="charge_type" class="form-control">
                                <?php foreach (VISIT_CHARGE_TYPES as $ck => $clbl): ?>
                                    <option value="<?= e($ck) ?>"><?= e($clbl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Qty</label>
                            <input type="number" step="0.5" min="0.5" name="quantity" class="form-control" value="1">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Fee</label>
                            <input type="number" step="0.01" min="0" name="unit_price" class="form-control" required placeholder="1500">
                        </div>
                    </div>
                    <div class="form-inline" style="margin-top:8px;">
                        <input type="text" name="description" class="form-control" maxlength="255" placeholder="Description (e.g. Specialist consultation, Wound dressing)">
                        <button type="submit" class="btn btn-ghost btn-sm"><?= icon('plus') ?> Add Charge</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Billing &amp; Dispensing Receipts</h2>
            </div>
            <?php if ($invoices): ?>
                <ul class="feed">
                    <?php foreach ($invoices as $inv): ?>
                        <li class="feed-item">
                            <div class="feed-main">
                                <a class="feed-title" href="<?= e(url('invoices/view.php?id=' . (int) $inv['invoice_id'])) ?>">
                                    <?= e($inv['invoice_number']) ?>
                                </a>
                                <span class="feed-sub"><?= e(fmt_date($inv['issue_date'])) ?></span>
                            </div>
                            <div class="feed-meta">
                                <span class="feed-amount"><?= e(money($inv['total_amount'])) ?></span>
                                <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener"
                                   href="<?= e(url('invoices/receipt.php?id=' . (int) $inv['invoice_id'])) ?>">Receipt</a>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="feed-empty" style="padding:20px;">No invoices linked to this visit yet.</p>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php if (count($vitals) > 1): ?>
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Vitals History (<?= count($vitals) ?> readings)</h2></div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Temp (°C)</th>
                    <th>BP (mmHg)</th>
                    <th>Pulse</th>
                    <th>SpO2</th>
                    <th>RR</th>
                    <th>Weight</th>
                    <th>Glucose</th>
                    <th>Recorded by</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($vitals as $vr): ?>
                    <tr>
                        <td><?= e(date('d M Y, H:i', strtotime((string) $vr['recorded_at']))) ?></td>
                        <td><?= $vr['temperature_c'] !== null ? e($vr['temperature_c']) : '—' ?></td>
                        <td><?= ($vr['bp_systolic'] || $vr['bp_diastolic']) ? e(($vr['bp_systolic'] ?? '?') . '/' . ($vr['bp_diastolic'] ?? '?')) : '—' ?></td>
                        <td><?= $vr['pulse_bpm'] !== null ? e($vr['pulse_bpm']) : '—' ?></td>
                        <td><?= $vr['spo2_pct'] !== null ? e($vr['spo2_pct']) . '%' : '—' ?></td>
                        <td><?= $vr['respiratory_rate'] !== null ? e($vr['respiratory_rate']) : '—' ?></td>
                        <td><?= $vr['weight_kg'] !== null ? e($vr['weight_kg']) . ' kg' : '—' ?></td>
                        <td><?= $vr['blood_glucose'] !== null ? e($vr['blood_glucose']) : '—' ?></td>
                        <td class="cell-muted"><?= e($vr['recorded_by_name'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<template id="tplVitals">
    <form method="POST" action="<?= e(url('visits/view.php?id=' . $id)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="add_vitals">
        <input type="hidden" name="visit_id" value="<?= $id ?>">

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Temperature (°C)</label>
                <input type="number" step="0.1" name="temperature_c" class="form-control" placeholder="36.8">
            </div>
            <div class="form-group">
                <label class="form-label">BP Systolic (mmHg)</label>
                <input type="number" name="bp_systolic" class="form-control" placeholder="120">
            </div>
            <div class="form-group">
                <label class="form-label">BP Diastolic (mmHg)</label>
                <input type="number" name="bp_diastolic" class="form-control" placeholder="80">
            </div>
            <div class="form-group">
                <label class="form-label">Pulse (bpm)</label>
                <input type="number" name="pulse_bpm" class="form-control" placeholder="76">
            </div>
            <div class="form-group">
                <label class="form-label">Respiratory Rate (/min)</label>
                <input type="number" name="respiratory_rate" class="form-control" placeholder="16">
            </div>
            <div class="form-group">
                <label class="form-label">SpO2 (%)</label>
                <input type="number" name="spo2_pct" class="form-control" placeholder="98">
            </div>
            <div class="form-group">
                <label class="form-label">Weight (kg)</label>
                <input type="number" step="0.1" name="weight_kg" class="form-control" placeholder="68.5">
            </div>
            <div class="form-group">
                <label class="form-label">Height (cm)</label>
                <input type="number" step="0.1" name="height_cm" class="form-control" placeholder="172">
            </div>
            <div class="form-group">
                <label class="form-label">Blood Glucose (mmol/L)</label>
                <input type="number" step="0.1" name="blood_glucose" class="form-control" placeholder="5.4">
            </div>
        </div>

        <div class="form-group" style="margin-top:8px;">
            <label class="form-label">Notes</label>
            <input type="text" name="vital_notes" class="form-control" maxlength="255" placeholder="Fasting / post-prandial / on room air&hellip;">
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Save Vitals</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
