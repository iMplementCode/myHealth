<?php

/**
 * ============================================================
 *  Laboratory Result Entry & Printable Diagnostic Report
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/lab.php';
require_once __DIR__ . '/../../includes/company.php';

require_role(ROLE_MANAGER, ROLE_CLINICIAN, ROLE_LAB, ROLE_NURSE, ROLE_PHARMACIST);

$id = input_int($_GET, 'id') ?? input_int($_POST, 'order_id');
if (!$id) {
    flash('error', 'No lab order specified.');
    redirect('lab/index.php');
}

if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('lab/order.php?id=' . $id);
    }
    $action = (string) ($_POST['_action'] ?? '');
    if ($action === 'set_status') {
        $res = lab_order_set_status($id, (string) ($_POST['status'] ?? ''));
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'save_results') {
        $verify = !empty($_POST['verify_complete']);
        $res = lab_order_save_results($id, (array) ($_POST['item'] ?? []), $verify);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    redirect('lab/order.php?id=' . $id);
}

$order = lab_order_get($id);
if (!$order) {
    http_response_code(404);
    $pageTitle = 'Lab order not found';
    require __DIR__ . '/../../includes/header.php';
    echo '<div class="alert alert--error"><span>Lab order not found.</span></div>';
    require __DIR__ . '/../../includes/footer.php';
    exit;
}

$company     = company_settings();
$patientFull = patient_name($order);
$age         = patient_age($order['date_of_birth']);
$isClosed    = in_array($order['status'], ['completed', 'cancelled'], true);

$pageTitle    = 'Lab Report ' . $order['order_number'];
$pageSubtitle = $patientFull . ' · ' . (LAB_STATUSES[$order['status']] ?? $order['status']);
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Laboratory', 'href' => 'lab/index.php'],
    ['label' => $order['order_number']],
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="toolbar no-print">
    <a class="btn btn-ghost" href="<?= e(url('lab/index.php')) ?>">&larr; Lab Worklist</a>
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php if ($order['status'] === 'ordered'): ?>
            <form method="POST" action="<?= e(url('lab/order.php?id=' . $id)) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="set_status">
                <input type="hidden" name="order_id" value="<?= $id ?>">
                <input type="hidden" name="status" value="sample_collected">
                <button type="submit" class="btn btn-primary btn-sm">Mark Sample Collected</button>
            </form>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost btn-sm" data-print><?= icon('printer') ?> Print Lab Report</button>
        <?php if (!$isClosed): ?>
            <form method="POST" action="<?= e(url('lab/order.php?id=' . $id)) ?>" class="inline-form"
                  data-confirm="Cancel lab order <?= e($order['order_number']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="set_status">
                <input type="hidden" name="order_id" value="<?= $id ?>">
                <input type="hidden" name="status" value="cancelled">
                <button type="submit" class="btn btn-danger btn-sm">Cancel Order</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<section class="panel doc-sheet">
    <div class="doc-head">
        <div>
            <div class="doc-company"><?= e($company['company_name'] ?: APP_NAME . ' Hospital Laboratory') ?></div>
            <?php if (!empty($company['location'])): ?><div class="doc-line"><?= e($company['location']) ?></div><?php endif; ?>
            <?php if (!empty($company['mobile'])): ?><div class="doc-line">Tel: <?= e($company['mobile']) ?></div><?php endif; ?>
        </div>
        <div class="doc-meta">
            <div class="doc-title">DIAGNOSTIC LAB REPORT</div>
            <table class="doc-meta-table">
                <tr><td>Order No:</td><td><strong><?= e($order['order_number']) ?></strong></td></tr>
                <tr><td>Ordered:</td><td><?= e(date('d M Y, H:i', strtotime((string) $order['ordered_at']))) ?></td></tr>
                <?php if (!empty($order['verified_at'])): ?>
                    <tr><td>Verified:</td><td><?= e(date('d M Y, H:i', strtotime((string) $order['verified_at']))) ?></td></tr>
                <?php endif; ?>
                <tr><td>Status:</td><td><span class="badge badge--<?= e($order['status']) ?>"><?= e(LAB_STATUSES[$order['status']] ?? $order['status']) ?></span></td></tr>
            </table>
        </div>
    </div>

    <div class="form-grid-2" style="padding:14px 16px; background:var(--panel2); border-radius:var(--radius); border:1px solid var(--border);">
        <div>
            <span class="doc-label">Patient</span>
            <div class="doc-customer">
                <a href="<?= e(url('patients/view.php?id=' . (int) $order['patient_id'])) ?>"><?= e($patientFull) ?></a>
            </div>
            <div class="doc-line">
                <?= e($order['patient_number']) ?>
                <?php if ($age): ?> &middot; <?= e($age) ?><?php endif; ?>
                <?php if (!empty($order['sex'])): ?> &middot; <?= e(PATIENT_SEXES[$order['sex']] ?? $order['sex']) ?><?php endif; ?>
            </div>
        </div>
        <div>
            <span class="doc-label">Clinical Context</span>
            <div class="doc-line">Ordered by: <strong><?= e($order['ordered_by_name'] ?: 'Clinician') ?></strong></div>
            <?php if (!empty($order['visit_id'])): ?>
                <div class="doc-line">Visit: <a class="panel-link" href="<?= e(url('visits/view.php?id=' . (int) $order['visit_id'])) ?>"><?= e($order['visit_number']) ?></a></div>
            <?php endif; ?>
            <?php if (!empty($order['clinical_notes'])): ?>
                <div class="doc-line">Indication: <?= e($order['clinical_notes']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <form method="POST" action="<?= e(url('lab/order.php?id=' . $id)) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save_results">
        <input type="hidden" name="order_id" value="<?= $id ?>">

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Test</th>
                        <th>Result</th>
                        <th>Units</th>
                        <th>Reference Range</th>
                        <th>Flag</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($order['items'] as $it):
                        $iid = (int) $it['order_item_id'];
                        $flagTone = $it['abnormal_flag'] === 'critical' ? 'triage-emergency' : ($it['abnormal_flag'] === 'normal' ? 'active' : 'warn');
                    ?>
                        <tr>
                            <td>
                                <span class="cell-title"><?= e($it['test_name']) ?></span>
                                <span class="cell-sub"><?= e(($it['category'] ?? '') . ($it['sample_type'] ? ' · ' . $it['sample_type'] : '')) ?></span>
                            </td>
                            <td>
                                <?php if ($isClosed): ?>
                                    <strong><?= e($it['result_value'] ?: 'Pending') ?></strong>
                                <?php else: ?>
                                    <input type="text" name="item[<?= $iid ?>][result_value]" class="form-control"
                                           value="<?= e($it['result_value'] ?? '') ?>" placeholder="Enter result&hellip;">
                                <?php endif; ?>
                            </td>
                            <td class="cell-muted"><?= e($it['unit'] ?: '—') ?></td>
                            <td class="cell-muted"><?= e($it['reference_range'] ?: '—') ?></td>
                            <td>
                                <?php if ($isClosed): ?>
                                    <span class="badge badge--<?= e($flagTone) ?>"><?= e(LAB_ABNORMAL_FLAGS[$it['abnormal_flag']] ?? $it['abnormal_flag']) ?></span>
                                <?php else: ?>
                                    <select name="item[<?= $iid ?>][abnormal_flag]" class="form-control">
                                        <?php foreach (LAB_ABNORMAL_FLAGS as $fk => $flbl): ?>
                                            <option value="<?= e($fk) ?>" <?= $it['abnormal_flag'] === $fk ? 'selected' : '' ?>><?= e($flbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isClosed): ?>
                                    <?= e($it['remarks'] ?: '—') ?>
                                <?php else: ?>
                                    <input type="text" name="item[<?= $iid ?>][remarks]" class="form-control"
                                           value="<?= e($it['remarks'] ?? '') ?>" placeholder="Comment">
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$isClosed): ?>
            <div class="form-actions no-print" style="margin-top:14px;">
                <button type="submit" class="btn btn-ghost">Save Draft Results</button>
                <button type="submit" name="verify_complete" value="1" class="btn btn-primary">Verify &amp; Release Final Report</button>
            </div>
        <?php endif; ?>
    </form>

    <div class="doc-foot">
        Verified by: <?= e($order['verified_by_name'] ?: '_________________________') ?>
        &nbsp;&nbsp;&middot;&nbsp;&nbsp; Total Diagnostic Fee: <strong><?= e(money($order['total_price'])) ?></strong>
    </div>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
