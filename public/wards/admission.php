<?php

/**
 * ============================================================
 *  Inpatient Admission Chart — Nursing, MAR, Transfer & Discharge
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/wards.php';

require_role(ROLE_MANAGER, ROLE_CLINICIAN, ROLE_NURSE, ROLE_PHARMACIST, ROLE_RECEPTIONIST);

$id = input_int($_GET, 'id') ?? input_int($_POST, 'admission_id');
if (!$id) {
    flash('error', 'No admission specified.');
    redirect('wards/index.php');
}

if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('wards/admission.php?id=' . $id);
    }
    $action = (string) ($_POST['_action'] ?? '');
    if ($action === 'add_note') {
        $res = admission_add_note($id, (string) ($_POST['note_type'] ?? 'nursing'), (string) ($_POST['content'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'transfer') {
        $res = admission_transfer_bed($id, (int) ($_POST['new_bed_id'] ?? 0));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'discharge') {
        $res = admission_discharge($id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    redirect('wards/admission.php?id=' . $id);
}

$adm = admission_get($id);
if (!$adm) {
    http_response_code(404);
    $pageTitle = 'Admission not found';
    require __DIR__ . '/../../includes/header.php';
    echo '<div class="alert alert--error"><span>Admission record not found.</span></div>';
    require __DIR__ . '/../../includes/footer.php';
    exit;
}

$notes         = admission_notes_list($id);
$days          = admission_days((string) $adm['admitted_at'], $adm['discharged_at']);
$bedChargeEst  = $days * (float) $adm['daily_rate'];
$isAdmitted    = $adm['status'] === 'admitted';
$patientFull   = patient_name($adm);
$age           = patient_age($adm['date_of_birth']);

$availableBeds = $isAdmitted
    ? db_all(
        "SELECT b.bed_id, b.bed_number, w.name AS ward_name, w.daily_bed_rate
           FROM beds b JOIN wards w ON w.ward_id = b.ward_id
          WHERE b.status = 'available' AND w.is_active
          ORDER BY w.name, b.bed_number"
    )
    : [];

$pageTitle    = $adm['admission_number'] . ' · ' . $patientFull;
$pageSubtitle = $adm['ward_name'] . ' · Bed ' . $adm['bed_number'] . ' · Day ' . $days;
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Wards & Beds', 'href' => 'wards/index.php'],
    ['label' => $adm['admission_number']],
];
require __DIR__ . '/../../includes/header.php';
?>

<section class="patient-banner">
    <div class="patient-banner-id">
        <span class="patient-avatar"><?= e(initials($patientFull)) ?></span>
        <div>
            <div class="u-flex u-gap" style="align-items:center; flex-wrap:wrap;">
                <a href="<?= e(url('patients/view.php?id=' . (int) $adm['patient_id'])) ?>" style="font-size:18px; font-weight:800;">
                    <?= e($patientFull) ?>
                </a>
                <span class="badge badge--<?= e($adm['status']) ?>"><?= e(ADMISSION_STATUSES[$adm['status']] ?? $adm['status']) ?></span>
                <span class="badge badge--info"><?= e($adm['ward_name'] . ' · ' . $adm['bed_number']) ?></span>
                <?php if (!empty($adm['blood_group'])): ?>
                    <span class="badge badge--blood"><?= e($adm['blood_group']) ?></span>
                <?php endif; ?>
            </div>
            <div class="patient-meta-row">
                <span><strong><?= e($adm['patient_number']) ?></strong></span>
                <?php if ($age): ?><span><?= e($age) ?></span><?php endif; ?>
                <span>Admitted: <strong><?= e(date('d M Y, H:i', strtotime((string) $adm['admitted_at']))) ?></strong> (<?= (int) $days ?> day<?= $days === 1 ? '' : 's' ?>)</span>
                <span>Bed Accrual: <strong><?= e(money($bedChargeEst)) ?></strong> (<?= e(money($adm['daily_rate'])) ?>/day)</span>
                <?php if (!empty($adm['doctor_name'])): ?><span>Doctor: <?= e($adm['doctor_name']) ?></span><?php endif; ?>
            </div>
        </div>
    </div>

    <div class="patient-banner-actions">
        <?php if (!empty($adm['visit_id'])): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('visits/view.php?id=' . (int) $adm['visit_id'])) ?>">Clinical Visit &amp; Vitals</a>
        <?php endif; ?>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('lab/index.php?new=1&patient_id=' . (int) $adm['patient_id'] . ($adm['visit_id'] ? '&visit_id=' . (int) $adm['visit_id'] : ''))) ?>">Order Lab</a>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('prescriptions/index.php?new=1&patient_id=' . (int) $adm['patient_id'] . ($adm['visit_id'] ? '&visit_id=' . (int) $adm['visit_id'] : ''))) ?>">Write Rx</a>
    </div>
</section>

<?php if (!empty($adm['allergies'])): ?>
    <div class="allergy-banner" role="alert">
        <?= icon('alert') ?>
        <div><strong>Patient Allergies:</strong> <?= e($adm['allergies']) ?></div>
    </div>
<?php endif; ?>

<div class="clinical-grid-2">
    <!-- Left: Nursing Notes, Ward Rounds & MAR -->
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('edit') ?> Nursing Notes, Doctor Rounds &amp; MAR</h2>
            <span class="panel-sub"><?= count($notes) ?> entr<?= count($notes) === 1 ? 'y' : 'ies' ?></span>
        </div>

        <form method="POST" action="<?= e(url('wards/admission.php?id=' . $id)) ?>" class="u-pad" style="border-bottom:1px solid var(--border);">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="add_note">
            <input type="hidden" name="admission_id" value="<?= $id ?>">

            <div class="form-grid-2">
                <div class="form-group">
                    <label class="form-label">Entry Type</label>
                    <select name="note_type" class="form-control">
                        <?php foreach (NURSING_NOTE_TYPES as $k => $lbl): ?>
                            <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="justify-content:flex-end;">
                    <span class="hint">Timestamped and signed under your user profile automatically.</span>
                </div>
            </div>
            <div class="form-group" style="margin-top:8px;">
                <textarea name="content" class="form-control" rows="3" required
                          placeholder="IV Ceftriaxone 1g administered at 14:00 · Patient stable, afebrile, tolerating oral fluids&hellip;"></textarea>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-sm"><?= icon('plus') ?> Add Clinical Note</button>
            </div>
        </form>

        <?php if ($notes): ?>
            <ul class="feed">
                <?php foreach ($notes as $n): ?>
                    <li class="feed-item" style="align-items:flex-start;">
                        <div class="feed-main">
                            <div style="display:flex; gap:8px; align-items:center; margin-bottom:4px;">
                                <span class="badge badge--<?= $n['note_type'] === 'mar' ? 'rx' : ($n['note_type'] === 'doctor_round' ? 'info' : 'open') ?>">
                                    <?= e(NURSING_NOTE_TYPES[$n['note_type']] ?? $n['note_type']) ?>
                                </span>
                                <span class="hint"><?= e(date('d M Y, H:i', strtotime((string) $n['recorded_at']))) ?> &middot; <?= e($n['recorded_by_name'] ?: 'Staff') ?></span>
                            </div>
                            <div style="white-space:pre-line; font-size:13.5px;"><?= e($n['content']) ?></div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">No ward rounds or nursing notes recorded yet.</p>
        <?php endif; ?>
    </section>

    <!-- Right: Diagnosis, Bed Transfer & Discharge -->
    <div style="display:flex; flex-direction:column; gap:20px;">
        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Admission Summary</h2></div>
            <div class="u-pad">
                <div class="form-label">Admission Diagnosis</div>
                <p style="margin-bottom:12px;"><?= nl2br(e($adm['admission_diagnosis'] ?: 'Not specified')) ?></p>
                <?php if (!empty($adm['discharge_summary'])): ?>
                    <div class="form-label">Discharge Summary</div>
                    <p><?= nl2br(e($adm['discharge_summary'])) ?></p>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($isAdmitted): ?>
            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Transfer Bed / Ward</h2></div>
                <form method="POST" action="<?= e(url('wards/admission.php?id=' . $id)) ?>" class="u-pad">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="transfer">
                    <input type="hidden" name="admission_id" value="<?= $id ?>">
                    <div class="form-group">
                        <label class="form-label">Destination Available Bed</label>
                        <select name="new_bed_id" class="form-control" required>
                            <option value="">&mdash; Choose available bed &mdash;</option>
                            <?php foreach ($availableBeds as $ab): ?>
                                <option value="<?= (int) $ab['bed_id'] ?>">
                                    <?= e($ab['ward_name'] . ' · ' . $ab['bed_number'] . ' (' . money($ab['daily_bed_rate']) . '/day)') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-ghost btn-sm" style="margin-top:8px;">Transfer Patient</button>
                </form>
            </section>

            <section class="panel">
                <div class="panel-head"><h2 class="panel-title">Discharge Patient</h2></div>
                <form method="POST" action="<?= e(url('wards/admission.php?id=' . $id)) ?>" class="u-pad"
                      data-confirm="Discharge <?= e($patientFull) ?> from <?= e($adm['ward_name'] . ' · ' . $adm['bed_number']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="_action" value="discharge">
                    <input type="hidden" name="admission_id" value="<?= $id ?>">

                    <div class="form-group">
                        <label class="form-label">Outcome</label>
                        <select name="status" class="form-control">
                            <option value="discharged">Discharged</option>
                            <option value="deceased">Deceased</option>
                        </select>
                    </div>
                    <div class="form-group" style="margin-top:8px;">
                        <label class="form-label">Discharge Summary &amp; Take-Home Plan</label>
                        <textarea name="discharge_summary" class="form-control" rows="3"
                                  placeholder="Final diagnosis, hospital course, follow-up instructions, discharge medications&hellip;"></textarea>
                    </div>
                    <?php if (!empty($adm['visit_id']) && (float) $adm['daily_rate'] > 0): ?>
                        <label class="checkbox" style="margin:10px 0;">
                            <input type="checkbox" name="bill_bed_days" value="1" checked>
                            <span>Post <?= (int) $days ?> bed day(s) (<?= e(money($bedChargeEst)) ?>) to linked visit bill</span>
                        </label>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">Complete Discharge &amp; Free Bed</button>
                </form>
            </section>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
