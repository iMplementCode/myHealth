<?php

/**
 * ============================================================
 *  Clinical Visits & Triage Queue
 * ------------------------------------------------------------
 *  Active outpatient, emergency, pharmacy consult and inpatient
 *  encounters ordered by triage priority when viewing open
 *  visits, with rapid check-in and optional triage vitals.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/visits.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE, ROLE_LAB, ROLE_RECEPTIONIST, ROLE_SALES);

/* ── Open a new clinical visit ────────────────────────────── */
if (is_post() && ($_POST['_action'] ?? '') === 'create') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired. Reload and try again.');
        redirect('visits/index.php');
    }

    $res = visit_create($_POST);
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    if ($res['ok'] && $res['visit_id']) {
        redirect('visits/view.php?id=' . (int) $res['visit_id']);
    }
    redirect('visits/index.php');
}

/* ── Filters & list ───────────────────────────────────────── */
$status = (string) ($_GET['status'] ?? 'open');
if ($status === 'all') $status = '';
$type   = (string) ($_GET['visit_type'] ?? '');
$triage = (string) ($_GET['triage'] ?? '');
$search = trim((string) ($_GET['q'] ?? ''));

$filters = [
    'status'     => $status,
    'visit_type' => $type,
    'triage'     => $triage,
    'q'          => $search,
];

$counts = visit_queue_counts();
$pg     = paginate(visit_count($filters), PER_PAGE_DEFAULT);
$visits = visit_list($filters, $pg['per_page'], $pg['offset']);

$patients = db_all(
    "SELECT patient_id, patient_number, first_name, last_name, phone, allergies
       FROM patients WHERE is_active ORDER BY created_at DESC LIMIT 300"
);
$departments = table_exists('departments')
    ? db_all("SELECT department_id, name FROM departments WHERE is_active ORDER BY name")
    : [];
$clinicians = db_all(
    "SELECT user_id, TRIM(CONCAT(first_name, ' ', last_name)) AS full_name, email
       FROM users WHERE is_active ORDER BY first_name, last_name"
);

$prePatientId = input_int($_GET, 'patient_id');
$autoNew      = !empty($_GET['new']) || $prePatientId !== null;

$pageTitle    = 'Visits & Triage';
$pageSubtitle = 'Active outpatient, emergency and pharmacy encounters';
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Visits & Triage']];
require __DIR__ . '/../../includes/header.php';

$baseQuery = array_filter([
    'status'     => $status !== '' ? $status : 'all',
    'visit_type' => $type,
    'triage'     => $triage,
    'q'          => $search,
], fn($v) => $v !== '');
?>

<div class="toolbar">
    <form class="toolbar-search" method="GET" action="<?= e(url('visits/index.php')) ?>">
        <?= icon('search', 'toolbar-search-ic') ?>
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control"
               placeholder="Visit no., patient, or chief complaint&hellip;">
        <input type="hidden" name="status" value="<?= e($status !== '' ? $status : 'all') ?>">
        <select name="visit_type" class="form-control toolbar-select" data-autosubmit>
            <option value="">All visit types</option>
            <?php foreach (VISIT_TYPES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="triage" class="form-control toolbar-select" data-autosubmit>
            <option value="">All priorities</option>
            <?php foreach (TRIAGE_PRIORITIES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $triage === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
        <?= toolbar_apply('visits/index.php', ['status']) ?>
    </form>

    <button type="button" class="btn btn-primary"
            data-modal-open="tplNewVisit" data-modal-title="Start Clinical Visit &amp; Triage"
            data-modal-wide data-modal-auto>
        <?= icon('plus') ?> New Visit / Triage
    </button>
</div>

<div class="toolbar">
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php
        $chips = [
            'open'   => ['Open Queue', $counts['open']],
            'closed' => ['Closed',     $counts['closed']],
            'all'    => ['All Visits', $counts['all']],
        ];
        $curStatus = $status !== '' ? $status : 'all';
        foreach ($chips as $k => [$lbl, $cnt]):
            $q = array_filter(['status' => $k, 'visit_type' => $type, 'q' => $search], fn($v) => $v !== '');
        ?>
            <a class="chip<?= $curStatus === $k ? ' chip--on' : '' ?>"
               href="<?= e(url('visits/index.php?' . http_build_query($q))) ?>">
                <?= e($lbl) ?> (<?= (int) $cnt ?>)
            </a>
        <?php endforeach; ?>
        <?php if ($counts['emergency'] > 0): ?>
            <a class="badge badge--triage-emergency"
               href="<?= e(url('visits/index.php?status=open&triage=emergency')) ?>">
                <?= (int) $counts['emergency'] ?> Emergency
            </a>
        <?php endif; ?>
        <?php if ($counts['urgent'] > 0): ?>
            <a class="badge badge--triage-urgent"
               href="<?= e(url('visits/index.php?status=open&triage=urgent')) ?>">
                <?= (int) $counts['urgent'] ?> Urgent
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Visit</th>
                    <th>Patient</th>
                    <th>Triage / Type</th>
                    <th>Department &amp; Clinician</th>
                    <th>Chief Complaint / Diagnosis</th>
                    <th>Status</th>
                    <th class="ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$visits): ?>
                    <tr><td colspan="7" class="table-empty">
                        <?= $status === 'open'
                            ? 'No active visits in the queue right now.'
                            : 'No visits match those filters.' ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($visits as $v): ?>
                    <?php $tp = (string) ($v['triage_priority'] ?? 'routine'); ?>
                    <tr>
                        <td>
                            <a class="cell-title" href="<?= e(url('visits/view.php?id=' . (int) $v['visit_id'])) ?>">
                                <?= e($v['visit_number']) ?>
                            </a>
                            <span class="cell-sub"><?= e(date('d M Y, H:i', strtotime((string) $v['started_at']))) ?></span>
                        </td>
                        <td>
                            <a class="cell-title" href="<?= e(url('patients/view.php?id=' . (int) $v['patient_id'])) ?>">
                                <?= e(patient_name($v)) ?>
                            </a>
                            <span class="cell-sub">
                                <?= e($v['patient_number']) ?>
                                <?php if ($age = patient_age($v['date_of_birth'])): ?> &middot; <?= e($age) ?><?php endif; ?>
                            </span>
                            <?php if (!empty($v['allergies'])): ?>
                                <span class="badge badge--danger" title="<?= e($v['allergies']) ?>">Allergy alert</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge--triage-<?= e($tp) ?>"><?= e(TRIAGE_PRIORITIES[$tp] ?? ucfirst($tp)) ?></span>
                            <span class="cell-sub" style="margin-top:4px;"><?= e(VISIT_TYPES[$v['visit_type']] ?? $v['visit_type']) ?></span>
                        </td>
                        <td>
                            <span class="cell-title"><?= e($v['department_name'] ?: 'General') ?></span>
                            <span class="cell-sub"><?= e($v['attending_name'] ?: 'Unassigned') ?></span>
                        </td>
                        <td>
                            <?php if (!empty($v['primary_diagnosis'])): ?>
                                <span class="cell-title"><?= e(mb_strimwidth($v['primary_diagnosis'], 0, 55, '…')) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($v['chief_complaint'])): ?>
                                <span class="cell-sub"><?= e(mb_strimwidth($v['chief_complaint'], 0, 65, '…')) ?></span>
                            <?php elseif (empty($v['primary_diagnosis'])): ?>
                                <span class="cell-muted">&mdash;</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge--<?= e($v['status']) ?>"><?= e(VISIT_STATUSES[$v['status']] ?? $v['status']) ?></span>
                            <?php if ((int) $v['rx_count'] > 0): ?>
                                <span class="cell-sub"><?= (int) $v['rx_count'] ?> Rx</span>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right">
                            <div class="row-actions">
                                <a class="btn btn-primary btn-sm"
                                   href="<?= e(url('visits/view.php?id=' . (int) $v['visit_id'])) ?>">
                                    Open Chart
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php pagination_nav($pg, $baseQuery, 'visit'); ?>
</div>

<template id="tplNewVisit">
    <form method="POST" action="<?= e(url('visits/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="create">

        <div class="form-group">
            <label class="form-label">Patient <span class="req">*</span></label>
            <select name="patient_id" class="form-control" required data-searchable>
                <option value="">&mdash; Select registered patient &mdash;</option>
                <?php foreach ($patients as $p): ?>
                    <option value="<?= (int) $p['patient_id'] ?>"
                        <?= $prePatientId === (int) $p['patient_id'] ? 'selected' : '' ?>>
                        <?= e(patient_name($p) . ' · ' . $p['patient_number'] . ($p['phone'] ? ' · ' . $p['phone'] : '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="hint">Patient not listed? <a class="panel-link" href="<?= e(url('patients/index.php?new=1')) ?>">Register a new patient first</a>.</span>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Visit type</label>
                <select name="visit_type" class="form-control">
                    <?php foreach (VISIT_TYPES as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Triage priority</label>
                <select name="triage_priority" class="form-control">
                    <?php foreach (TRIAGE_PRIORITIES as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-control">
                    <option value="">&mdash; Select department &mdash;</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['department_id'] ?>"><?= e($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Attending clinician</label>
                <select name="attending_by" class="form-control">
                    <?php $meId = (int) (current_user()['id'] ?? 0); ?>
                    <?php foreach ($clinicians as $c): ?>
                        <option value="<?= (int) $c['user_id'] ?>" <?= (int) $c['user_id'] === $meId ? 'selected' : '' ?>>
                            <?= e($c['full_name'] ?: $c['email']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Referred by <span class="opt">(external doctor)</span></label>
                <input type="text" name="referred_by" class="form-control" maxlength="160" placeholder="Dr. …">
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Chief complaint / Reason for visit</label>
            <textarea name="chief_complaint" class="form-control" rows="2"
                      placeholder="Presenting symptoms, duration, or medication review reason&hellip;"></textarea>
        </div>

        <fieldset class="form-fieldset">
            <legend class="form-legend">Initial Triage Vitals (optional)</legend>
            <div class="form-grid-3">
                <div class="form-group">
                    <label class="form-label">Temp (°C)</label>
                    <input type="number" step="0.1" name="temperature_c" class="form-control" placeholder="36.8">
                </div>
                <div class="form-group">
                    <label class="form-label">BP Systolic</label>
                    <input type="number" name="bp_systolic" class="form-control" placeholder="120">
                </div>
                <div class="form-group">
                    <label class="form-label">BP Diastolic</label>
                    <input type="number" name="bp_diastolic" class="form-control" placeholder="80">
                </div>
                <div class="form-group">
                    <label class="form-label">Pulse (bpm)</label>
                    <input type="number" name="pulse_bpm" class="form-control" placeholder="76">
                </div>
                <div class="form-group">
                    <label class="form-label">SpO2 (%)</label>
                    <input type="number" name="spo2_pct" class="form-control" placeholder="98">
                </div>
                <div class="form-group">
                    <label class="form-label">Weight (kg)</label>
                    <input type="number" step="0.1" name="weight_kg" class="form-control" placeholder="68.5">
                </div>
            </div>
        </fieldset>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Open Visit</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
