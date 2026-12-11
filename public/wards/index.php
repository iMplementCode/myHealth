<?php

/**
 * ============================================================
 *  Wards, Bed Occupancy Board & Inpatient Admissions (IPD)
 * ------------------------------------------------------------
 *  Live visual hospital bed board grouped by ward with instant
 *  patient admission, cleaning turnover, and ward management.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/wards.php';

require_role(ROLE_MANAGER, ROLE_CLINICIAN, ROLE_NURSE, ROLE_PHARMACIST, ROLE_RECEPTIONIST);

if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('wards/index.php');
    }

    $action = (string) ($_POST['_action'] ?? '');
    if ($action === 'admit') {
        $res = admission_admit($_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        if ($res['ok'] && $res['admission_id']) {
            redirect('wards/admission.php?id=' . (int) $res['admission_id']);
        }
    } elseif ($action === 'bed_status') {
        $res = bed_set_status((int) ($_POST['bed_id'] ?? 0), (string) ($_POST['status'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'add_ward') {
        require_role(ROLE_MANAGER);
        $res = ward_create($_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'add_bed') {
        require_role(ROLE_MANAGER);
        $res = bed_add((int) ($_POST['ward_id'] ?? 0), (string) ($_POST['bed_number'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    redirect('wards/index.php');
}

$wards   = wards_with_beds();
$summary = wards_occupancy_summary();

$availableBeds = db_all(
    "SELECT b.bed_id, b.bed_number, w.name AS ward_name, w.daily_bed_rate
       FROM beds b JOIN wards w ON w.ward_id = b.ward_id
      WHERE b.status = 'available' AND w.is_active
      ORDER BY w.name, b.bed_number"
);
$patients = db_all(
    "SELECT patient_id, patient_number, first_name, last_name, phone
       FROM patients WHERE is_active ORDER BY created_at DESC LIMIT 300"
);
$doctors = db_all(
    "SELECT user_id, TRIM(CONCAT(first_name, ' ', last_name)) AS full_name, email
       FROM users WHERE is_active ORDER BY first_name, last_name"
);
$recentDischarges = db_all(
    "SELECT a.admission_id, a.admission_number, a.admitted_at, a.discharged_at, a.status,
            p.patient_number, p.first_name, p.last_name, w.name AS ward_name, b.bed_number
       FROM admissions a
       JOIN patients p ON p.patient_id = a.patient_id
       JOIN wards w    ON w.ward_id = a.ward_id
       JOIN beds b     ON b.bed_id = a.bed_id
      WHERE a.status <> 'admitted'
      ORDER BY a.discharged_at DESC NULLS LAST
      LIMIT 15"
);

$prePatientId = input_int($_GET, 'patient_id');
$preVisitId   = input_int($_GET, 'visit_id');
$isMgr        = is_admin() || user_has_role(ROLE_MANAGER);

$pageTitle    = 'Wards & Beds (IPD)';
$pageSubtitle = 'Hospital bed occupancy board & inpatient admissions';
$pageStyles   = ['forms.css', 'dashboard.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Wards & Beds']];
require __DIR__ . '/../../includes/header.php';
?>

<div class="toolbar">
    <div>
        <h2 style="font-size:17px; font-weight:800;">Live Inpatient Bed Board</h2>
        <p class="hint">Click an occupied bed to open the inpatient nursing &amp; MAR chart, or mark a cleaning bed ready.</p>
    </div>
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <button type="button" class="btn btn-primary"
                data-modal-open="tplAdmit" data-modal-title="Admit Patient to Ward" data-modal-wide data-modal-auto>
            <?= icon('plus') ?> Admit Patient
        </button>
        <?php if ($isMgr): ?>
            <button type="button" class="btn btn-ghost"
                    data-modal-open="tplAddWard" data-modal-title="Add Hospital Ward">
                <?= icon('hospital') ?> Add Ward
            </button>
            <button type="button" class="btn btn-ghost"
                    data-modal-open="tplAddBed" data-modal-title="Add Bed to Ward">
                <?= icon('plus') ?> Add Bed
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Occupancy KPIs -->
<section class="stat-grid">
    <div class="stat-card stat-card--primary">
        <div class="stat-ic"><?= icon('hospital') ?></div>
        <div class="stat-body">
            <span class="stat-label">Occupancy Rate</span>
            <span class="stat-value"><?= e(num($summary['occupancy_pct'], 1)) ?>%</span>
            <span class="stat-sub"><?= (int) $summary['occupied'] ?> of <?= (int) $summary['total_beds'] ?> beds occupied</span>
        </div>
    </div>
    <div class="stat-card stat-card--green">
        <div class="stat-ic"><?= icon('check') ?></div>
        <div class="stat-body">
            <span class="stat-label">Available Beds</span>
            <span class="stat-value"><?= (int) $summary['available'] ?></span>
            <span class="stat-sub">Ready for admission</span>
        </div>
    </div>
    <div class="stat-card stat-card--gold">
        <div class="stat-ic"><?= icon('clock') ?></div>
        <div class="stat-body">
            <span class="stat-label">Cleaning / Turnover</span>
            <span class="stat-value"><?= (int) $summary['cleaning'] ?></span>
            <span class="stat-sub">Post-discharge sanitization</span>
        </div>
    </div>
    <div class="stat-card stat-card--blue">
        <div class="stat-ic"><?= icon('layers') ?></div>
        <div class="stat-body">
            <span class="stat-label">Active Wards</span>
            <span class="stat-value"><?= (int) $summary['wards'] ?></span>
            <span class="stat-sub"><?= (int) $summary['maintenance'] ?> in maintenance</span>
        </div>
    </div>
</section>

<!-- Visual Ward & Bed Grid -->
<?php foreach ($wards as $w): ?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">
                <?= e($w['name']) ?>
                <span class="badge badge--info" style="margin-left:6px;"><?= e(WARD_TYPES[$w['ward_type']] ?? $w['ward_type']) ?></span>
            </h2>
            <span class="panel-sub">
                Rate: <?= e(money($w['daily_bed_rate'])) ?>/day &middot;
                <?= (int) $w['occupied'] ?>/<?= (int) $w['total_beds'] ?> occupied (<?= e(num($w['occupancy_pct'], 0)) ?>%)
            </span>
        </div>
        <span class="badge badge--<?= $w['available'] > 0 ? 'active' : 'warn' ?>">
            <?= (int) $w['available'] ?> available
        </span>
    </div>

    <div class="bed-grid">
        <?php foreach ($w['beds'] as $b): ?>
            <?php if ($b['status'] === 'occupied' && !empty($b['admission_id'])):
                $days = admission_days((string) $b['admitted_at']);
            ?>
                <a class="bed-card bed-card--occupied" href="<?= e(url('wards/admission.php?id=' . (int) $b['admission_id'])) ?>">
                    <div class="bed-card-top">
                        <strong><?= e($b['bed_number']) ?></strong>
                        <span class="badge badge--open">Day <?= (int) $days ?></span>
                    </div>
                    <div class="bed-patient"><?= e(patient_name($b)) ?></div>
                    <div class="bed-sub"><?= e($b['patient_number']) ?></div>
                    <?php if (!empty($b['allergies'])): ?>
                        <span class="badge badge--danger" style="margin-top:4px;">Allergies</span>
                    <?php endif; ?>
                </a>
            <?php elseif ($b['status'] === 'available'): ?>
                <div class="bed-card bed-card--available">
                    <div class="bed-card-top">
                        <strong><?= e($b['bed_number']) ?></strong>
                        <span class="badge badge--active">Ready</span>
                    </div>
                    <div class="bed-sub">Available for admission</div>
                </div>
            <?php else: ?>
                <div class="bed-card bed-card--<?= e($b['status']) ?>">
                    <div class="bed-card-top">
                        <strong><?= e($b['bed_number']) ?></strong>
                        <span class="badge badge--<?= $b['status'] === 'cleaning' ? 'warn' : 'danger' ?>">
                            <?= e(BED_STATUSES[$b['status']] ?? $b['status']) ?>
                        </span>
                    </div>
                    <form method="POST" action="<?= e(url('wards/index.php')) ?>" style="margin-top:8px;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="_action" value="bed_status">
                        <input type="hidden" name="bed_id" value="<?= (int) $b['bed_id'] ?>">
                        <input type="hidden" name="status" value="available">
                        <button type="submit" class="btn btn-ghost btn-sm">Mark Clean &amp; Ready</button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>

<?php if ($recentDischarges): ?>
<section class="panel">
    <div class="panel-head"><h2 class="panel-title">Recent Discharges &amp; Completed Admissions</h2></div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Admission</th>
                    <th>Patient</th>
                    <th>Ward / Bed</th>
                    <th>Admitted</th>
                    <th>Discharged</th>
                    <th>Status</th>
                    <th class="ta-right">Chart</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentDischarges as $d): ?>
                    <tr>
                        <td><strong><?= e($d['admission_number']) ?></strong></td>
                        <td><?= e(patient_name($d)) ?> <span class="cell-muted">(<?= e($d['patient_number']) ?>)</span></td>
                        <td><?= e($d['ward_name'] . ' · ' . $d['bed_number']) ?></td>
                        <td class="cell-muted"><?= e(fmt_date($d['admitted_at'])) ?></td>
                        <td class="cell-muted"><?= $d['discharged_at'] ? e(fmt_date($d['discharged_at'])) : '—' ?></td>
                        <td><span class="badge badge--<?= e($d['status']) ?>"><?= e(ADMISSION_STATUSES[$d['status']] ?? $d['status']) ?></span></td>
                        <td class="ta-right">
                            <a class="btn btn-ghost btn-sm" href="<?= e(url('wards/admission.php?id=' . (int) $d['admission_id'])) ?>">View</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<!-- Admit Patient Modal -->
<template id="tplAdmit">
    <form method="POST" action="<?= e(url('wards/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="admit">
        <?php if ($preVisitId): ?><input type="hidden" name="visit_id" value="<?= (int) $preVisitId ?>"><?php endif; ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Patient <span class="req">*</span></label>
                <select name="patient_id" class="form-control" required data-searchable>
                    <option value="">&mdash; Select patient &mdash;</option>
                    <?php foreach ($patients as $p): ?>
                        <option value="<?= (int) $p['patient_id'] ?>" <?= $prePatientId === (int) $p['patient_id'] ? 'selected' : '' ?>>
                            <?= e(patient_name($p) . ' · ' . $p['patient_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Available Bed <span class="req">*</span></label>
                <select name="bed_id" class="form-control" required>
                    <option value="">&mdash; Choose ward &amp; bed &mdash;</option>
                    <?php foreach ($availableBeds as $ab): ?>
                        <option value="<?= (int) $ab['bed_id'] ?>">
                            <?= e($ab['ward_name'] . ' · ' . $ab['bed_number'] . ' (' . money($ab['daily_bed_rate']) . '/day)') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Admitting Doctor</label>
                <select name="admitting_doctor_id" class="form-control">
                    <?php $meId = (int) (current_user()['id'] ?? 0); ?>
                    <?php foreach ($doctors as $doc): ?>
                        <option value="<?= (int) $doc['user_id'] ?>" <?= (int) $doc['user_id'] === $meId ? 'selected' : '' ?>>
                            <?= e($doc['full_name'] ?: $doc['email']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Expected Discharge</label>
                <input type="date" name="expected_discharge_date" class="form-control">
            </div>
            <div class="form-group">
                <label class="form-label">Custom Daily Rate <span class="opt">(blank = ward rate)</span></label>
                <input type="number" step="0.01" min="0" name="daily_rate" class="form-control" placeholder="Auto from ward">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Admission Diagnosis / Indication</label>
            <textarea name="admission_diagnosis" class="form-control" rows="2" placeholder="Reason for inpatient admission&hellip;"></textarea>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Confirm Admission</button>
        </div>
    </form>
</template>

<!-- Add Ward Modal -->
<template id="tplAddWard">
    <form method="POST" action="<?= e(url('wards/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="add_ward">
        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Ward Code <span class="req">*</span></label>
                <input type="text" name="code" class="form-control" required maxlength="20" placeholder="SURG">
            </div>
            <div class="form-group">
                <label class="form-label">Ward Name <span class="req">*</span></label>
                <input type="text" name="name" class="form-control" required maxlength="120" placeholder="Surgical Ward">
            </div>
        </div>
        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Type</label>
                <select name="ward_type" class="form-control">
                    <?php foreach (WARD_TYPES as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Daily Bed Rate</label>
                <input type="number" step="0.01" min="0" name="daily_bed_rate" class="form-control" value="4000">
            </div>
            <div class="form-group">
                <label class="form-label">Initial Beds</label>
                <input type="number" min="0" max="60" name="initial_beds" class="form-control" value="4">
            </div>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Create Ward</button>
        </div>
    </form>
</template>

<!-- Add Bed Modal -->
<template id="tplAddBed">
    <form method="POST" action="<?= e(url('wards/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="add_bed">
        <div class="form-group">
            <label class="form-label">Ward <span class="req">*</span></label>
            <select name="ward_id" class="form-control" required>
                <?php foreach ($wards as $w): ?>
                    <option value="<?= (int) $w['ward_id'] ?>"><?= e($w['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Bed Number <span class="req">*</span></label>
            <input type="text" name="bed_number" class="form-control" required maxlength="30" placeholder="GMW-07">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Add Bed</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
