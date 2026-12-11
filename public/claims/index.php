<?php

/**
 * ============================================================
 *  Insurance, SHA & Corporate Claims Register
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/claims.php';
require_once __DIR__ . '/../../includes/export.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_RECEPTIONIST, ROLE_CLINICIAN);

if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('claims/index.php');
    }
    $action = (string) ($_POST['_action'] ?? '');
    if ($action === 'create_claim') {
        $res = claim_create($_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'update_claim') {
        require_role(ROLE_MANAGER, ROLE_PHARMACIST);
        $res = claim_update_status((int) ($_POST['claim_id'] ?? 0), $_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    } elseif ($action === 'add_insurer') {
        require_role(ROLE_MANAGER);
        $res = insurer_create($_POST);
        flash($res['ok'] ? 'success' : 'error', $res['message']);
    }
    redirect('claims/index.php');
}

$status     = (string) ($_GET['status'] ?? '');
$providerId = input_int($_GET, 'provider_id');
$search     = trim((string) ($_GET['q'] ?? ''));

$where  = [];
$params = [];
if ($status !== '' && array_key_exists($status, CLAIM_STATUSES)) {
    $where[] = 'c.status = :st';
    $params[':st'] = $status;
}
if ($providerId) {
    $where[] = 'c.provider_id = :pr';
    $params[':pr'] = $providerId;
}
if ($search !== '') {
    $where[] = "(LOWER(c.claim_number) LIKE :q OR LOWER(c.member_number) LIKE :q
              OR LOWER(p.first_name) LIKE :q OR LOWER(COALESCE(p.last_name, '')) LIKE :q)";
    $params[':q'] = '%' . mb_strtolower($search) . '%';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$summary = claims_summary();
$total   = (int) db_value("SELECT COUNT(*) FROM insurance_claims c JOIN patients p ON p.patient_id = c.patient_id $whereSql", $params);
$pg      = paginate($total, PER_PAGE_DEFAULT);

$claims = db_all(
    "SELECT c.*, ip.name AS provider_name, ip.provider_type,
            p.patient_number, p.first_name, p.last_name,
            v.visit_number, inv.invoice_number
       FROM insurance_claims c
       JOIN insurance_providers ip ON ip.provider_id = c.provider_id
       JOIN patients p ON p.patient_id = c.patient_id
       LEFT JOIN visits v ON v.visit_id = c.visit_id
       LEFT JOIN invoices inv ON inv.invoice_id = c.invoice_id
       $whereSql
      ORDER BY c.service_date DESC, c.claim_id DESC
      LIMIT {$pg['per_page']} OFFSET {$pg['offset']}",
    $params
);

if (wants_export()) {
    export_deliver(export_filename('insurance-claims'), [[
        'name'  => 'Claims',
        'title' => 'Insurance & SHA Claims Batch',
        'meta'  => export_meta(['Exported' => fmt_date(date('Y-m-d')), 'Count' => (string) count($claims)]),
        'columns' => [
            ['label' => 'Claim No', 'key' => 'claim_number'],
            ['label' => 'Date', 'key' => 'service_date'],
            ['label' => 'Insurer / Scheme', 'key' => 'provider_name'],
            ['label' => 'Patient', 'key' => 'patient'],
            ['label' => 'Member / SHA No', 'key' => 'member_number'],
            ['label' => 'Pre-Auth', 'key' => 'preauth_code'],
            ['label' => 'Claimed', 'key' => 'claimed_amount', 'type' => 'money'],
            ['label' => 'Approved', 'key' => 'approved_amount', 'type' => 'money'],
            ['label' => 'Copay', 'key' => 'patient_copay', 'type' => 'money'],
            ['label' => 'Status', 'key' => 'status'],
        ],
        'rows' => array_map(static fn(array $r): array => [
            'claim_number'    => $r['claim_number'],
            'service_date'    => fmt_date($r['service_date']),
            'provider_name'   => $r['provider_name'],
            'patient'         => patient_name($r),
            'member_number'   => $r['member_number'],
            'preauth_code'    => $r['preauth_code'] ?? '',
            'claimed_amount'  => (float) $r['claimed_amount'],
            'approved_amount' => $r['approved_amount'] !== null ? (float) $r['approved_amount'] : null,
            'patient_copay'   => (float) $r['patient_copay'],
            'status'          => CLAIM_STATUSES[$r['status']] ?? $r['status'],
        ], $claims),
    ]]);
}

$providers = db_all('SELECT * FROM insurance_providers WHERE is_active ORDER BY name');
$patients  = db_all('SELECT patient_id, patient_number, first_name, last_name, sha_number FROM patients WHERE is_active ORDER BY created_at DESC LIMIT 300');

$prePatientId = input_int($_GET, 'patient_id');
$preVisitId   = input_int($_GET, 'visit_id');
$preAmount    = trim((string) ($_GET['amount'] ?? ''));

$pageTitle    = 'Insurance & SHA Claims';
$pageSubtitle = 'Pre-authorisations, SHA submissions, adjudication & payouts';
$pageStyles   = ['forms.css', 'dashboard.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Insurance & SHA Claims']];
require __DIR__ . '/../../includes/header.php';
$baseQuery = array_filter(['status' => $status, 'provider_id' => $providerId, 'q' => $search], fn($v) => $v !== '' && $v !== null);
?>

<section class="stat-grid">
    <div class="stat-card stat-card--gold">
        <div class="stat-ic"><?= icon('clock') ?></div>
        <div class="stat-body">
            <span class="stat-label">Pending / Submitted</span>
            <span class="stat-value"><?= e(money($summary['pending_amount'])) ?></span>
            <span class="stat-sub">Awaiting insurer adjudication</span>
        </div>
    </div>
    <div class="stat-card stat-card--blue">
        <div class="stat-ic"><?= icon('shield') ?></div>
        <div class="stat-body">
            <span class="stat-label">Approved, Unpaid</span>
            <span class="stat-value"><?= e(money($summary['approved_unpaid'])) ?></span>
            <span class="stat-sub">Receivable from insurers</span>
        </div>
    </div>
    <div class="stat-card stat-card--green">
        <div class="stat-ic"><?= icon('money') ?></div>
        <div class="stat-body">
            <span class="stat-label">Settled / Paid</span>
            <span class="stat-value"><?= e(money($summary['paid_amount'])) ?></span>
            <span class="stat-sub"><?= (int) $summary['total_claims'] ?> total claims</span>
        </div>
    </div>
    <div class="stat-card stat-card--<?= $summary['rejected_count'] > 0 ? 'red' : 'primary' ?>">
        <div class="stat-ic"><?= icon('alert') ?></div>
        <div class="stat-body">
            <span class="stat-label">Rejected Claims</span>
            <span class="stat-value"><?= (int) $summary['rejected_count'] ?></span>
            <span class="stat-sub">Require resubmission / review</span>
        </div>
    </div>
</section>

<div class="toolbar">
    <form class="toolbar-search" method="GET" action="<?= e(url('claims/index.php')) ?>">
        <?= icon('search', 'toolbar-search-ic') ?>
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control" placeholder="Claim no., member/SHA no., patient&hellip;">
        <select name="provider_id" class="form-control toolbar-select" data-autosubmit>
            <option value="">All insurers / SHA</option>
            <?php foreach ($providers as $pr): ?>
                <option value="<?= (int) $pr['provider_id'] ?>" <?= $providerId === (int) $pr['provider_id'] ? 'selected' : '' ?>>
                    <?= e($pr['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="status" class="form-control toolbar-select" data-autosubmit>
            <option value="">All statuses</option>
            <?php foreach (CLAIM_STATUSES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
        </select>
        <?= toolbar_apply('claims/index.php') ?>
    </form>
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?= export_button('claims/index.php', $baseQuery) ?>
        <?php if (is_admin() || user_has_role(ROLE_MANAGER)): ?>
            <button type="button" class="btn btn-ghost" data-modal-open="tplAddInsurer" data-modal-title="Add Insurance / Corporate Scheme">
                <?= icon('building') ?> Add Insurer
            </button>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" data-modal-open="tplNewClaim" data-modal-title="File Insurance / SHA Claim" data-modal-wide data-modal-auto>
            <?= icon('plus') ?> File Claim
        </button>
    </div>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Claim</th>
                    <th>Insurer &amp; Member</th>
                    <th>Patient</th>
                    <th class="ta-right">Claimed</th>
                    <th class="ta-right">Approved</th>
                    <th>Status</th>
                    <th class="ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$claims): ?>
                    <tr><td colspan="7" class="table-empty">No insurance or SHA claims recorded yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($claims as $c):
                    $preEdit = json_encode([
                        'claim_id'         => $c['claim_id'],
                        'status'           => $c['status'],
                        'approved_amount'  => $c['approved_amount'] ?? $c['claimed_amount'],
                        'rejection_reason' => $c['rejection_reason'] ?? '',
                    ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                    <tr>
                        <td>
                            <span class="cell-title"><?= e($c['claim_number']) ?></span>
                            <span class="cell-sub"><?= e(fmt_date($c['service_date'])) ?><?= $c['preauth_code'] ? ' · Pre-auth ' . e($c['preauth_code']) : '' ?></span>
                        </td>
                        <td>
                            <span class="cell-title"><?= e($c['provider_name']) ?></span>
                            <span class="cell-sub">Member: <?= e($c['member_number']) ?></span>
                        </td>
                        <td>
                            <a class="cell-title" href="<?= e(url('patients/view.php?id=' . (int) $c['patient_id'])) ?>"><?= e(patient_name($c)) ?></a>
                            <span class="cell-sub"><?= e($c['patient_number']) ?><?= $c['visit_number'] ? ' · ' . e($c['visit_number']) : '' ?></span>
                        </td>
                        <td class="ta-right">
                            <strong><?= e(money($c['claimed_amount'])) ?></strong>
                            <?php if ((float) $c['patient_copay'] > 0): ?>
                                <span class="cell-sub">Copay <?= e(money($c['patient_copay'])) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right">
                            <?= $c['approved_amount'] !== null ? e(money($c['approved_amount'])) : '<span class="cell-muted">—</span>' ?>
                        </td>
                        <td>
                            <span class="badge badge--<?= e($c['status'] === 'paid' ? 'active' : ($c['status'] === 'rejected' ? 'rejected' : ($c['status'] === 'approved' ? 'completed' : 'pending'))) ?>">
                                <?= e(CLAIM_STATUSES[$c['status']] ?? $c['status']) ?>
                            </span>
                            <?php if (!empty($c['rejection_reason'])): ?>
                                <span class="cell-sub" style="color:var(--red);"><?= e($c['rejection_reason']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right">
                            <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_PHARMACIST)): ?>
                                <button type="button" class="btn btn-ghost btn-sm"
                                        data-modal-open="tplUpdateClaim" data-modal-title="Adjudicate / Update <?= e($c['claim_number']) ?>"
                                        data-prefill="<?= e($preEdit) ?>">Update</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php pagination_nav($pg, $baseQuery, 'claim'); ?>
</div>

<template id="tplNewClaim">
    <form method="POST" action="<?= e(url('claims/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="create_claim">
        <?php if ($preVisitId): ?><input type="hidden" name="visit_id" value="<?= (int) $preVisitId ?>"><?php endif; ?>

        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Insurer / SHA Scheme <span class="req">*</span></label>
                <select name="provider_id" class="form-control" required>
                    <?php foreach ($providers as $pr): ?>
                        <option value="<?= (int) $pr['provider_id'] ?>"><?= e($pr['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Patient <span class="req">*</span></label>
                <select name="patient_id" class="form-control" required data-searchable>
                    <option value="">&mdash; Select patient &mdash;</option>
                    <?php foreach ($patients as $p): ?>
                        <option value="<?= (int) $p['patient_id'] ?>" <?= $prePatientId === (int) $p['patient_id'] ? 'selected' : '' ?>>
                            <?= e(patient_name($p) . ' · ' . $p['patient_number'] . ($p['sha_number'] ? ' · SHA ' . $p['sha_number'] : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Member / SHA Number <span class="req">*</span></label>
                <input type="text" name="member_number" class="form-control" required maxlength="60" placeholder="SHA / Policy number">
            </div>
            <div class="form-group">
                <label class="form-label">Pre-Auth Code</label>
                <input type="text" name="preauth_code" class="form-control" maxlength="60" placeholder="Optional approval ref">
            </div>
            <div class="form-group">
                <label class="form-label">Service Date</label>
                <input type="date" name="service_date" class="form-control" value="<?= e(date('Y-m-d')) ?>">
            </div>
        </div>
        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Claimed Amount <span class="req">*</span></label>
                <input type="number" step="0.01" min="0.01" name="claimed_amount" class="form-control" required value="<?= e($preAmount) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Patient Copay</label>
                <input type="number" step="0.01" min="0" name="patient_copay" class="form-control" value="0">
            </div>
            <div class="form-group">
                <label class="form-label">Initial Status</label>
                <select name="status" class="form-control">
                    <option value="submitted">Submitted</option>
                    <option value="draft">Save as Draft</option>
                </select>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Notes</label>
            <textarea name="notes" class="form-control" rows="2"></textarea>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Save Claim</button>
        </div>
    </form>
</template>

<template id="tplUpdateClaim">
    <form method="POST" action="<?= e(url('claims/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="update_claim">
        <input type="hidden" name="claim_id" value="">
        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Claim Status</label>
                <select name="status" class="form-control" required>
                    <?php foreach (CLAIM_STATUSES as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Approved / Settled Amount</label>
                <input type="number" step="0.01" min="0" name="approved_amount" class="form-control">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Rejection / Adjustment Reason</label>
            <input type="text" name="rejection_reason" class="form-control" maxlength="255" placeholder="Only if rejected or partially approved">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Update Claim</button>
        </div>
    </form>
</template>

<template id="tplAddInsurer">
    <form method="POST" action="<?= e(url('claims/index.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="add_insurer">
        <div class="form-group">
            <label class="form-label">Insurer / Corporate Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control" required maxlength="140" placeholder="e.g. Old Mutual Medical">
        </div>
        <div class="form-group">
            <label class="form-label">Scheme Type</label>
            <select name="provider_type" class="form-control">
                <?php foreach (INSURER_TYPES as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Phone</label>
                <input type="tel" name="contact_phone" class="form-control" maxlength="40">
            </div>
            <div class="form-group">
                <label class="form-label">Email</label>
                <input type="email" name="contact_email" class="form-control" maxlength="160">
            </div>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Add Insurer</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
