<?php

/**
 * ============================================================
 *  Laboratory & Diagnostics — Worklist & Order Intake
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/lab.php';

require_role(ROLE_MANAGER, ROLE_CLINICIAN, ROLE_LAB, ROLE_NURSE, ROLE_PHARMACIST);

if (is_post() && ($_POST['_action'] ?? '') === 'create') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('lab/index.php');
    }
    $res = lab_order_create($_POST, (array) ($_POST['test_ids'] ?? []));
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    if ($res['ok'] && $res['order_id']) {
        redirect('lab/order.php?id=' . (int) $res['order_id']);
    }
    redirect('lab/index.php');
}

$status = (string) ($_GET['status'] ?? 'pending');
if ($status === 'all') $status = '';
$search = trim((string) ($_GET['q'] ?? ''));

$filters = ['status' => $status, 'q' => $search];
$counts  = lab_status_counts();
$pg      = paginate(lab_order_count($filters), PER_PAGE_DEFAULT);
$orders  = lab_order_list($filters, $pg['per_page'], $pg['offset']);

$patients = db_all("SELECT patient_id, patient_number, first_name, last_name FROM patients WHERE is_active ORDER BY created_at DESC LIMIT 300");
$tests    = db_all("SELECT * FROM lab_tests WHERE is_active ORDER BY category, name");
$testsByCat = [];
foreach ($tests as $t) {
    $testsByCat[$t['category']][] = $t;
}

$prePatientId = input_int($_GET, 'patient_id');
$preVisitId   = input_int($_GET, 'visit_id');

$pageTitle    = 'Laboratory & Diagnostics';
$pageSubtitle = 'Sample queue, diagnostic results & imaging worklist';
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Laboratory']];
require __DIR__ . '/../../includes/header.php';
$baseQuery = array_filter(['status' => $status !== '' ? $status : 'all', 'q' => $search], fn($v) => $v !== '');
?>

<div class="toolbar">
    <form class="toolbar-search" method="GET" action="<?= e(url('lab/index.php')) ?>">
        <?= icon('search', 'toolbar-search-ic') ?>
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control"
               placeholder="Order no. or patient name&hellip;">
        <input type="hidden" name="status" value="<?= e($status !== '' ? $status : 'all') ?>">
        <?= toolbar_apply('lab/index.php', ['status']) ?>
    </form>
    <div class="u-flex u-gap">
        <a class="btn btn-ghost" href="<?= e(url('lab/catalog.php')) ?>">Test Catalog</a>
        <button type="button" class="btn btn-primary"
                data-modal-open="tplLabOrder" data-modal-title="Order Laboratory / Imaging Tests" data-modal-wide data-modal-auto>
            <?= icon('plus') ?> New Lab Order
        </button>
    </div>
</div>

<div class="toolbar">
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php
        $chips = [
            'pending'   => ['Pending Worklist', $counts['pending']],
            'completed' => ['Completed',        $counts['completed']],
            'all'       => ['All Orders',       $counts['all']],
        ];
        $cur = $status !== '' ? $status : 'all';
        foreach ($chips as $k => [$lbl, $cnt]):
            $q = array_filter(['status' => $k, 'q' => $search], fn($v) => $v !== '');
        ?>
            <a class="chip<?= $cur === $k ? ' chip--on' : '' ?>"
               href="<?= e(url('lab/index.php?' . http_build_query($q))) ?>">
                <?= e($lbl) ?> (<?= (int) $cnt ?>)
            </a>
        <?php endforeach; ?>
        <?php if ($counts['stat'] > 0): ?>
            <span class="badge badge--triage-emergency"><?= (int) $counts['stat'] ?> STAT pending</span>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Order</th>
                    <th>Patient</th>
                    <th>Priority</th>
                    <th>Requested Tests</th>
                    <th class="ta-right">Fee</th>
                    <th>Status</th>
                    <th class="ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$orders): ?>
                    <tr><td colspan="7" class="table-empty">No lab orders in this queue.</td></tr>
                <?php endif; ?>
                <?php foreach ($orders as $o):
                    $priTone = $o['priority'] === 'stat' ? 'triage-emergency' : ($o['priority'] === 'urgent' ? 'triage-urgent' : 'triage-routine');
                ?>
                    <tr>
                        <td>
                            <a class="cell-title" href="<?= e(url('lab/order.php?id=' . (int) $o['order_id'])) ?>"><?= e($o['order_number']) ?></a>
                            <span class="cell-sub"><?= e(date('d M Y, H:i', strtotime((string) $o['ordered_at']))) ?></span>
                        </td>
                        <td>
                            <a class="cell-title" href="<?= e(url('patients/view.php?id=' . (int) $o['patient_id'])) ?>"><?= e(patient_name($o)) ?></a>
                            <span class="cell-sub"><?= e($o['patient_number']) ?><?= $o['visit_number'] ? ' · ' . e($o['visit_number']) : '' ?></span>
                        </td>
                        <td><span class="badge badge--<?= e($priTone) ?>"><?= e(LAB_PRIORITIES[$o['priority']] ?? $o['priority']) ?></span></td>
                        <td>
                            <span class="cell-title"><?= e(mb_strimwidth((string) ($o['test_summary'] ?: '—'), 0, 75, '…')) ?></span>
                            <?php if ((int) $o['critical_count'] > 0): ?>
                                <span class="badge badge--triage-emergency">CRITICAL RESULT</span>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right"><?= e(money($o['total_price'])) ?></td>
                        <td><span class="badge badge--<?= e($o['status']) ?>"><?= e(LAB_STATUSES[$o['status']] ?? $o['status']) ?></span></td>
                        <td class="ta-right">
                            <a class="btn btn-primary btn-sm" href="<?= e(url('lab/order.php?id=' . (int) $o['order_id'])) ?>">
                                <?= $o['status'] === 'completed' ? 'View Report' : 'Enter Results' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php pagination_nav($pg, $baseQuery, 'order'); ?>
</div>

<template id="tplLabOrder">
    <form method="POST" action="<?= e(url('lab/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="create">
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
                <label class="form-label">Priority</label>
                <select name="priority" class="form-control">
                    <?php foreach (LAB_PRIORITIES as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group" style="margin-top:10px;">
            <label class="form-label">Clinical Indication / Notes</label>
            <input type="text" name="clinical_notes" class="form-control" placeholder="Suspected malaria, pre-op workup, renal monitoring&hellip;">
        </div>

        <div style="margin-top:12px;">
            <label class="form-label">Select Diagnostic Tests <span class="req">*</span></label>
            <div style="max-height:260px; overflow-y:auto; border:1px solid var(--border); border-radius:var(--radius); padding:12px; background:var(--panel2); display:flex; flex-direction:column; gap:12px;">
                <?php foreach ($testsByCat as $cat => $list): ?>
                    <div>
                        <div style="font-size:11px; font-weight:700; text-transform:uppercase; color:var(--primary); margin-bottom:6px;"><?= e($cat) ?></div>
                        <div class="form-grid-2" style="gap:8px;">
                            <?php foreach ($list as $t): ?>
                                <label class="checkbox" style="align-items:flex-start; background:var(--panel); padding:8px 10px; border:1px solid var(--border); border-radius:var(--radius-sm);">
                                    <input type="checkbox" name="test_ids[]" value="<?= (int) $t['test_id'] ?>">
                                    <span style="line-height:1.25;">
                                        <strong style="color:var(--ink); display:block;"><?= e($t['name']) ?></strong>
                                        <small class="hint"><?= e($t['code']) ?> &middot; <?= e(money($t['price'])) ?></small>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Submit Lab Order</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
