<?php

/**
 * ============================================================
 *  Prescription Detail & Printable Clinical Rx Sheet
 * ------------------------------------------------------------
 *  Displays patient allergies, line-by-line dosage instructions,
 *  live stock availability, dispensing progress, linked invoices,
 *  print view, and one-click loading into the Dispensing Counter.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/prescriptions.php';
require_once __DIR__ . '/../../includes/company.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE);

$id = input_int($_GET, 'id') ?? input_int($_POST, 'prescription_id');
if (!$id) {
    flash('error', 'No prescription specified.');
    redirect('prescriptions/index.php');
}

if (is_post() && ($_POST['_action'] ?? '') === 'cancel') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('prescriptions/view.php?id=' . $id);
    }
    $res = rx_cancel($id);
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('prescriptions/view.php?id=' . $id);
}

$rx = rx_get($id);
if (!$rx) {
    http_response_code(404);
    $pageTitle = 'Prescription not found';
    require __DIR__ . '/../../includes/header.php';
    echo '<div class="alert alert--error"><span>That prescription does not exist.</span></div>';
    require __DIR__ . '/../../includes/footer.php';
    exit;
}

$company     = company_settings();
$patientFull = patient_name($rx);
$age         = patient_age($rx['date_of_birth']);
$canDispense = in_array($rx['status'], ['pending', 'partially_dispensed'], true);

$pageTitle    = 'Prescription ' . $rx['rx_number'];
$pageSubtitle = $patientFull . ' · Prescribed by ' . $rx['prescriber_name'];
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Prescriptions', 'href' => 'prescriptions/index.php'],
    ['label' => $rx['rx_number']],
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="toolbar no-print">
    <a class="btn btn-ghost" href="<?= e(url('prescriptions/index.php')) ?>">&larr; All Prescriptions</a>
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php if ($canDispense): ?>
            <a class="btn btn-primary" href="<?= e(url('counter/index.php?rx_id=' . $id)) ?>">
                <?= icon('pill') ?> Dispense at Counter
            </a>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost" data-print>
            <?= icon('printer') ?> Print Rx
        </button>
        <?php if ($canDispense): ?>
            <form method="POST" action="<?= e(url('prescriptions/view.php?id=' . $id)) ?>" class="inline-form"
                  data-confirm="Cancel prescription <?= e($rx['rx_number']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="cancel">
                <input type="hidden" name="prescription_id" value="<?= $id ?>">
                <button type="submit" class="btn btn-danger">Cancel Rx</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($rx['allergies'])): ?>
    <div class="allergy-banner" role="alert">
        <?= icon('alert') ?>
        <div><strong>Patient Allergies:</strong> <?= e($rx['allergies']) ?></div>
    </div>
<?php endif; ?>

<section class="panel doc-sheet">
    <div class="doc-head">
        <div>
            <div class="doc-company"><?= e($company['company_name'] ?: APP_NAME . ' Pharmacy & Hospital') ?></div>
            <?php if (!empty($company['location'])): ?><div class="doc-line"><?= e($company['location']) ?></div><?php endif; ?>
            <?php if (!empty($company['mobile'])): ?><div class="doc-line">Tel: <?= e($company['mobile']) ?></div><?php endif; ?>
        </div>
        <div class="doc-meta">
            <div class="doc-title">PRESCRIPTION (Rx)</div>
            <table class="doc-meta-table">
                <tr><td>Rx No:</td><td><strong><?= e($rx['rx_number']) ?></strong></td></tr>
                <tr><td>Issued:</td><td><?= e(date('d M Y, H:i', strtotime((string) $rx['prescribed_at']))) ?></td></tr>
                <?php if (!empty($rx['valid_until'])): ?>
                    <tr><td>Valid until:</td><td><?= e(fmt_date($rx['valid_until'])) ?></td></tr>
                <?php endif; ?>
                <tr><td>Status:</td><td><span class="badge badge--<?= e($rx['status']) ?>"><?= e(RX_STATUSES[$rx['status']] ?? $rx['status']) ?></span></td></tr>
            </table>
        </div>
    </div>

    <div class="form-grid-2" style="padding:14px 16px; background:var(--panel2); border-radius:var(--radius); border:1px solid var(--border);">
        <div>
            <span class="doc-label">Patient</span>
            <div class="doc-customer">
                <a href="<?= e(url('patients/view.php?id=' . (int) $rx['patient_id'])) ?>"><?= e($patientFull) ?></a>
            </div>
            <div class="doc-line">
                <?= e($rx['patient_number']) ?>
                <?php if ($age): ?> &middot; <?= e($age) ?><?php endif; ?>
                <?php if (!empty($rx['sex'])): ?> &middot; <?= e(PATIENT_SEXES[$rx['sex']] ?? $rx['sex']) ?><?php endif; ?>
                <?php if (!empty($rx['blood_group'])): ?> &middot; Blood <?= e($rx['blood_group']) ?><?php endif; ?>
            </div>
            <?php if (!empty($rx['sha_number'])): ?>
                <div class="doc-line">SHA: <?= e($rx['sha_number']) ?></div>
            <?php endif; ?>
        </div>
        <div>
            <span class="doc-label">Prescriber &amp; Encounter</span>
            <div class="doc-customer"><?= e($rx['prescriber_name']) ?></div>
            <?php if (!empty($rx['prescriber_reg_no'])): ?>
                <div class="doc-line">Reg. No: <?= e($rx['prescriber_reg_no']) ?></div>
            <?php endif; ?>
            <?php if (!empty($rx['visit_id'])): ?>
                <div class="doc-line">
                    Visit: <a class="panel-link" href="<?= e(url('visits/view.php?id=' . (int) $rx['visit_id'])) ?>"><?= e($rx['visit_number']) ?></a>
                </div>
            <?php endif; ?>
            <?php if (!empty($rx['diagnosis_summary'])): ?>
                <div class="doc-line">Indication: <?= e($rx['diagnosis_summary']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Medicine</th>
                    <th>Dosage &amp; Directions (Sig)</th>
                    <th class="ta-right">Prescribed</th>
                    <th class="ta-right">Dispensed</th>
                    <th class="ta-right no-print">In Stock</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rx['items'] as $it): ?>
                    <tr>
                        <td>
                            <span class="cell-title"><?= e($it['drug_name']) ?></span>
                            <div style="display:flex; gap:5px; flex-wrap:wrap; margin-top:4px;">
                                <?php if (!empty($it['requires_rx'])): ?><span class="badge badge--rx">Rx</span><?php endif; ?>
                                <?php if (!empty($it['controlled_schedule'])): ?><span class="badge badge--controlled"><?= e(CONTROLLED_SCHEDULES[$it['controlled_schedule']] ?? 'Controlled') ?></span><?php endif; ?>
                                <?php if (($it['storage'] ?? '') === 'cold' || ($it['storage'] ?? '') === 'frozen'): ?><span class="badge badge--cold">Cold Chain</span><?php endif; ?>
                                <?php if ((int) $it['refills_allowed'] > 0): ?><span class="badge badge--info"><?= (int) $it['refills_allowed'] ?> refills</span><?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <span><?= e($it['sig'] ?: 'As directed') ?></span>
                        </td>
                        <td class="ta-right"><?= e(num($it['quantity_prescribed'], 2)) ?> <?= e($it['uom_abbr'] ?: '') ?></td>
                        <td class="ta-right">
                            <strong><?= e(num($it['quantity_dispensed'], 2)) ?></strong>
                            <?php if ($it['quantity_remaining'] > 0.0005): ?>
                                <span class="cell-sub"><?= e(num($it['quantity_remaining'], 2)) ?> left</span>
                            <?php else: ?>
                                <span class="badge badge--dispensed">Complete</span>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right no-print">
                            <?php if (!empty($it['product_id'])): ?>
                                <span class="<?= $it['available'] < $it['quantity_remaining'] ? 'cell-danger' : '' ?>">
                                    <?= e(num($it['available'], 2)) ?> <?= e($it['uom_abbr'] ?: '') ?>
                                </span>
                                <?php if ($it['expired'] > 0): ?>
                                    <span class="cell-sub"><?= e(num($it['expired'], 2)) ?> expired</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="cell-muted">External / custom</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if (!empty($rx['clinical_notes'])): ?>
        <div class="doc-line">
            <span class="doc-label">Clinical / Pharmacist Notes</span>
            <?= nl2br(e($rx['clinical_notes'])) ?>
        </div>
    <?php endif; ?>

    <div class="doc-foot">
        Prescriber Signature: ____________________________ &nbsp;&nbsp;&nbsp; Dispensing Pharmacist: ____________________________
    </div>
</section>

<?php if (!empty($rx['invoices'])): ?>
<section class="panel no-print">
    <div class="panel-head"><h2 class="panel-title">Dispensing Receipts Linked to This Prescription</h2></div>
    <ul class="feed">
        <?php foreach ($rx['invoices'] as $inv): ?>
            <li class="feed-item">
                <div class="feed-main">
                    <a class="feed-title" href="<?= e(url('invoices/view.php?id=' . (int) $inv['invoice_id'])) ?>"><?= e($inv['invoice_number']) ?></a>
                    <span class="feed-sub"><?= e(fmt_date($inv['issue_date'])) ?></span>
                </div>
                <div class="feed-meta">
                    <span class="feed-amount"><?= e(money($inv['total_amount'])) ?></span>
                    <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener"
                       href="<?= e(url('invoices/receipt.php?id=' . (int) $inv['invoice_id'])) ?>">Print Receipt</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
