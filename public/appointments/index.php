<?php

/**
 * ============================================================
 *  Appointments & Outpatient Scheduling
 * ------------------------------------------------------------
 *  Manage clinic consultations, chronic follow-ups, vaccine
 *  bookings and pharmacy reviews, with atomic one-click check-in
 *  into an active clinical visit.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/appointments.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE, ROLE_LAB, ROLE_RECEPTIONIST, ROLE_SALES);

/* ── Actions ──────────────────────────────────────────────── */
if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired. Reload and try again.');
        redirect('appointments/index.php');
    }

    $action = (string) ($_POST['_action'] ?? '');
    if ($action === 'save') {
        $id = input_int($_POST, 'appointment_id');
        $res = appointment_save($id, $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('appointments/index.php');
    } elseif ($action === 'check_in') {
        $res = appointment_check_in((int) ($_POST['appointment_id'] ?? 0));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        if ($res['ok'] && $res['visit_id']) {
            redirect('visits/view.php?id=' . (int) $res['visit_id']);
        }
        redirect('appointments/index.php');
    } elseif ($action === 'set_status') {
        $res = appointment_set_status((int) ($_POST['appointment_id'] ?? 0), (string) ($_POST['status'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('appointments/index.php');
    }
}

/* ── Filters & list ───────────────────────────────────────── */
$scope  = (string) ($_GET['scope'] ?? 'today');
$date   = trim((string) ($_GET['date'] ?? ''));
$status = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['q'] ?? ''));

$filters = [
    'scope'  => $scope,
    'date'   => $date,
    'status' => $status,
    'q'      => $search,
];

$counts = appointment_scope_counts();
$pg     = paginate(appointment_count($filters), PER_PAGE_DEFAULT);
$rows   = appointment_list($filters, $pg['per_page'], $pg['offset']);

$patients = db_all(
    "SELECT patient_id, patient_number, first_name, last_name, phone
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

$pageTitle    = 'Appointments';
$pageSubtitle = 'Outpatient consultations, refills & follow-up schedule';
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Appointments']];
require __DIR__ . '/../../includes/header.php';

$baseQuery = array_filter(['scope' => $scope, 'date' => $date, 'status' => $status, 'q' => $search], fn($v) => $v !== '');
?>

<div class="toolbar">
    <form class="toolbar-search" method="GET" action="<?= e(url('appointments/index.php')) ?>">
        <?= icon('search', 'toolbar-search-ic') ?>
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control"
               placeholder="Appointment no., patient or reason&hellip;">
        <input type="hidden" name="scope" value="<?= e($scope) ?>">
        <input type="date" name="date" value="<?= e($date) ?>" class="form-control toolbar-select" data-autosubmit>
        <select name="status" class="form-control toolbar-select" data-autosubmit>
            <option value="">All statuses</option>
            <?php foreach (APPOINTMENT_STATUSES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
        <?= toolbar_apply('appointments/index.php', ['scope']) ?>
    </form>

    <button type="button" class="btn btn-primary"
            data-modal-open="tplAppointment" data-modal-title="Book Appointment"
            data-modal-wide data-modal-auto>
        <?= icon('plus') ?> Book Appointment
    </button>
</div>

<div class="toolbar">
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php
        $chips = [
            'today'    => ['Today',    $counts['today']],
            'upcoming' => ['Upcoming', $counts['upcoming']],
            'past'     => ['Past',     $counts['past']],
            'all'      => ['All',      $counts['all']],
        ];
        foreach ($chips as $k => [$lbl, $cnt]):
            $q = array_filter(['scope' => $k, 'q' => $search], fn($v) => $v !== '');
        ?>
            <a class="chip<?= ($date === '' && $scope === $k) ? ' chip--on' : '' ?>"
               href="<?= e(url('appointments/index.php?' . http_build_query($q))) ?>">
                <?= e($lbl) ?> (<?= (int) $cnt ?>)
            </a>
        <?php endforeach; ?>
    </div>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date &amp; Time</th>
                    <th>Patient</th>
                    <th>Type &amp; Department</th>
                    <th>Clinician</th>
                    <th>Reason</th>
                    <th>Status</th>
                    <th class="ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7" class="table-empty">No appointments scheduled for this view.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $a): ?>
                    <tr>
                        <td>
                            <span class="cell-title"><?= e(date('d M Y · H:i', strtotime((string) $a['scheduled_at']))) ?></span>
                            <span class="cell-sub"><?= e($a['appointment_number']) ?> &middot; <?= (int) $a['duration_minutes'] ?> min</span>
                        </td>
                        <td>
                            <a class="cell-title" href="<?= e(url('patients/view.php?id=' . (int) $a['patient_id'])) ?>">
                                <?= e(patient_name($a)) ?>
                            </a>
                            <span class="cell-sub"><?= e($a['patient_number']) ?><?= $a['patient_phone'] ? ' · ' . e($a['patient_phone']) : '' ?></span>
                        </td>
                        <td>
                            <span class="cell-title"><?= e(APPOINTMENT_TYPES[$a['appointment_type']] ?? $a['appointment_type']) ?></span>
                            <span class="cell-sub"><?= e($a['department_name'] ?: 'General') ?></span>
                        </td>
                        <td class="cell-muted"><?= e($a['clinician_name'] ?: 'Any clinician') ?></td>
                        <td><?= e($a['reason'] ?: '—') ?></td>
                        <td>
                            <span class="badge badge--<?= e($a['status']) ?>">
                                <?= e(APPOINTMENT_STATUSES[$a['status']] ?? $a['status']) ?>
                            </span>
                            <?php if (!empty($a['visit_id'])): ?>
                                <div class="cell-sub">
                                    <a class="panel-link" href="<?= e(url('visits/view.php?id=' . (int) $a['visit_id'])) ?>">
                                        <?= e($a['visit_number']) ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right">
                            <div class="row-actions">
                                <?php if ($a['status'] === 'scheduled'): ?>
                                    <form method="POST" action="<?= e(url('appointments/index.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_action" value="check_in">
                                        <input type="hidden" name="appointment_id" value="<?= (int) $a['appointment_id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm">Check In</button>
                                    </form>
                                    <form method="POST" action="<?= e(url('appointments/index.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_action" value="set_status">
                                        <input type="hidden" name="appointment_id" value="<?= (int) $a['appointment_id'] ?>">
                                        <input type="hidden" name="status" value="no_show">
                                        <button type="submit" class="btn btn-ghost btn-sm">No Show</button>
                                    </form>
                                    <form method="POST" action="<?= e(url('appointments/index.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_action" value="set_status">
                                        <input type="hidden" name="appointment_id" value="<?= (int) $a['appointment_id'] ?>">
                                        <input type="hidden" name="status" value="cancelled">
                                        <button type="submit" class="btn btn-ghost btn-sm">Cancel</button>
                                    </form>
                                <?php elseif ($a['status'] === 'checked_in'): ?>
                                    <?php if (!empty($a['visit_id'])): ?>
                                        <a class="btn btn-primary btn-sm"
                                           href="<?= e(url('visits/view.php?id=' . (int) $a['visit_id'])) ?>">Open Visit</a>
                                    <?php endif; ?>
                                    <form method="POST" action="<?= e(url('appointments/index.php')) ?>" class="inline-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="_action" value="set_status">
                                        <input type="hidden" name="appointment_id" value="<?= (int) $a['appointment_id'] ?>">
                                        <input type="hidden" name="status" value="completed">
                                        <button type="submit" class="btn btn-ghost btn-sm">Complete</button>
                                    </form>
                                <?php else: ?>
                                    <span class="cell-muted">&mdash;</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php pagination_nav($pg, $baseQuery, 'appointment'); ?>
</div>

<template id="tplAppointment">
    <form method="POST" action="<?= e(url('appointments/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save">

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
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Date <span class="req">*</span></label>
                <input type="date" name="scheduled_date" class="form-control" required value="<?= e(date('Y-m-d')) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Time <span class="req">*</span></label>
                <input type="time" name="scheduled_time" class="form-control" required value="09:00">
            </div>
            <div class="form-group">
                <label class="form-label">Duration (min)</label>
                <input type="number" name="duration_minutes" class="form-control" min="5" max="240" value="20">
            </div>
        </div>

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Type</label>
                <select name="appointment_type" class="form-control">
                    <?php foreach (APPOINTMENT_TYPES as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-control">
                    <option value="">&mdash; Select &mdash;</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['department_id'] ?>"><?= e($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Clinician</label>
                <select name="clinician_id" class="form-control">
                    <option value="">&mdash; Any clinician &mdash;</option>
                    <?php foreach ($clinicians as $c): ?>
                        <option value="<?= (int) $c['user_id'] ?>"><?= e($c['full_name'] ?: $c['email']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label class="form-label">Reason for appointment</label>
            <input type="text" name="reason" class="form-control" maxlength="255" placeholder="BP review, diabetes refill, child vaccination&hellip;">
        </div>

        <div class="form-group">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" rows="2"></textarea>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Book Appointment</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
