<?php

/**
 * ============================================================
 *  Prescriptions — Queue & Clinical Prescription Writer
 * ------------------------------------------------------------
 *  Lists pending, partially dispensed and completed prescriptions
 *  and provides an integrated multi-drug prescription builder
 *  with live allergy visibility and one-click counter dispensing.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/prescriptions.php';
require_once __DIR__ . '/../../includes/visits.php';

require_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE);

/* ── Issue a new prescription ─────────────────────────────── */
if (is_post() && ($_POST['_action'] ?? '') === 'create') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired. Reload and try again.');
        redirect('prescriptions/index.php');
    }

    $lines = [];
    foreach ((array) ($_POST['item'] ?? []) as $row) {
        if (is_array($row)) {
            $lines[] = $row;
        }
    }

    $res = rx_create($_POST, $lines);
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    if ($res['ok'] && $res['prescription_id']) {
        redirect('prescriptions/view.php?id=' . (int) $res['prescription_id']);
    }
    redirect('prescriptions/index.php?new=1');
}

/* ── Filters & list ───────────────────────────────────────── */
$status = (string) ($_GET['status'] ?? 'active');
if ($status === 'all') $status = '';
$search = trim((string) ($_GET['q'] ?? ''));

$filters = ['status' => $status, 'q' => $search];
$counts  = rx_status_counts();
$pg      = paginate(rx_count($filters), PER_PAGE_DEFAULT);
$list    = rx_list($filters, $pg['per_page'], $pg['offset']);

$prePatientId = input_int($_GET, 'patient_id');
$preVisitId   = input_int($_GET, 'visit_id');
$showForm     = !empty($_GET['new']) || $prePatientId !== null;

$patients = db_all(
    "SELECT patient_id, patient_number, first_name, last_name, phone, allergies
       FROM patients WHERE is_active ORDER BY created_at DESC LIMIT 300"
);
$products = db_all(
    "SELECT p.product_id, p.name, p.generic_name, p.strength, p.dosage_form, p.route,
            p.stock_quantity, p.requires_rx, p.controlled_schedule,
            u.abbreviation AS uom_abbr
       FROM products p
       LEFT JOIN units_of_measurement u ON u.uom_id = p.uom_id
      WHERE p.is_active AND " . goods_only_sql('p') . "
      ORDER BY p.name ASC LIMIT 600"
);

$patientAllergyMap = [];
foreach ($patients as $p) {
    $patientAllergyMap[(int) $p['patient_id']] = (string) ($p['allergies'] ?? '');
}

$me = current_user();
$defaultPrescriber = trim((string) ($me['name'] ?? ''));

$pageTitle    = 'Prescriptions';
$pageSubtitle = 'Clinical medication orders & pharmacy dispensing queue';
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Prescriptions']];
require __DIR__ . '/../../includes/header.php';

$baseQuery = array_filter([
    'status' => $status !== '' ? $status : 'all',
    'q'      => $search,
], fn($v) => $v !== '');
?>

<div class="toolbar">
    <form class="toolbar-search" method="GET" action="<?= e(url('prescriptions/index.php')) ?>">
        <?= icon('search', 'toolbar-search-ic') ?>
        <input type="search" name="q" value="<?= e($search) ?>" class="form-control"
               placeholder="Rx number, patient, prescriber or medicine&hellip;">
        <input type="hidden" name="status" value="<?= e($status !== '' ? $status : 'all') ?>">
        <?= toolbar_apply('prescriptions/index.php', ['status']) ?>
    </form>

    <button type="button" class="btn btn-primary" id="btnToggleRxForm">
        <?= icon('plus') ?> New Prescription
    </button>
</div>

<!-- Inline Prescription Builder (expanded via New Prescription or ?new=1) -->
<section class="panel" id="rxBuilderPanel" <?= $showForm ? '' : 'hidden' ?>>
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('rx') ?> Issue New Prescription</h2>
        <button type="button" class="btn btn-ghost btn-sm" id="btnCloseRxForm">&times; Close</button>
    </div>
    <form method="POST" action="<?= e(url('prescriptions/index.php')) ?>" class="u-pad" id="rxForm">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="create">
        <?php if ($preVisitId): ?>
            <input type="hidden" name="visit_id" value="<?= (int) $preVisitId ?>">
        <?php endif; ?>

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label" for="rx_patient_id">Patient <span class="req">*</span></label>
                <select id="rx_patient_id" name="patient_id" class="form-control" required data-searchable>
                    <option value="">&mdash; Select patient &mdash;</option>
                    <?php foreach ($patients as $p): ?>
                        <option value="<?= (int) $p['patient_id'] ?>"
                            <?= $prePatientId === (int) $p['patient_id'] ? 'selected' : '' ?>>
                            <?= e(patient_name($p) . ' · ' . $p['patient_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="prescriber_name">Prescriber <span class="req">*</span></label>
                <input type="text" id="prescriber_name" name="prescriber_name" class="form-control"
                       required maxlength="160" value="<?= e($defaultPrescriber ? 'Dr. / ' . $defaultPrescriber : '') ?>"
                       placeholder="Dr. Amina Ochieng">
            </div>
            <div class="form-group">
                <label class="form-label" for="prescriber_reg_no">Practitioner Reg. No. <span class="opt">(optional)</span></label>
                <input type="text" id="prescriber_reg_no" name="prescriber_reg_no" class="form-control"
                       maxlength="60" placeholder="KMPDC / PPB no.">
            </div>
        </div>

        <div id="rxAllergyAlert" class="allergy-banner" style="margin:12px 0;" hidden role="alert">
            <?= icon('alert') ?>
            <div><strong>Patient Allergies:</strong> <span id="rxAllergyText"></span></div>
        </div>

        <div class="form-grid-2" style="margin-top:10px;">
            <div class="form-group">
                <label class="form-label" for="diagnosis_summary">Indication / Diagnosis</label>
                <input type="text" id="diagnosis_summary" name="diagnosis_summary" class="form-control"
                       maxlength="255" placeholder="e.g. Community-acquired pneumonia">
            </div>
            <div class="form-group">
                <label class="form-label" for="valid_until">Valid Until</label>
                <input type="date" id="valid_until" name="valid_until" class="form-control"
                       value="<?= e(date('Y-m-d', strtotime('+30 days'))) ?>">
            </div>
        </div>

        <div style="margin-top:16px;">
            <div class="form-inline-between" style="margin-bottom:8px;">
                <label class="form-label" style="margin:0;">Prescribed Medicines <span class="req">*</span></label>
                <button type="button" class="btn btn-ghost btn-sm" id="btnAddRxLine"><?= icon('plus') ?> Add Medicine Line</button>
            </div>

            <div id="rxLines" style="display:flex; flex-direction:column; gap:10px;"></div>
        </div>

        <div class="form-group" style="margin-top:14px;">
            <label class="form-label" for="clinical_notes">Pharmacist / Clinical Notes</label>
            <textarea id="clinical_notes" name="clinical_notes" class="form-control" rows="2"
                      placeholder="Special counseling points, renal dose adjustments, review notes&hellip;"></textarea>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><?= icon('rx') ?> Issue Prescription</button>
        </div>
    </form>
</section>

<!-- Filter chips -->
<div class="toolbar">
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php
        $chips = [
            'active'              => ['To Dispense', $counts['active']],
            'pending'             => ['Pending',     $counts['pending']],
            'partially_dispensed' => ['Partial',     $counts['partially_dispensed']],
            'dispensed'           => ['Dispensed',   $counts['dispensed']],
            'cancelled'           => ['Cancelled',   $counts['cancelled']],
            'all'                 => ['All',         $counts['all']],
        ];
        $cur = $status !== '' ? $status : 'all';
        foreach ($chips as $k => [$lbl, $cnt]):
            $q = array_filter(['status' => $k, 'q' => $search], fn($v) => $v !== '');
        ?>
            <a class="chip<?= $cur === $k ? ' chip--on' : '' ?>"
               href="<?= e(url('prescriptions/index.php?' . http_build_query($q))) ?>">
                <?= e($lbl) ?> (<?= (int) $cnt ?>)
            </a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Queue Table -->
<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Rx Number</th>
                    <th>Patient</th>
                    <th>Prescriber</th>
                    <th>Medicines</th>
                    <th>Status</th>
                    <th class="ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list): ?>
                    <tr><td colspan="6" class="table-empty">
                        <?= $cur === 'active'
                            ? 'No pending prescriptions waiting for dispensing.'
                            : 'No prescriptions match that filter.' ?>
                    </td></tr>
                <?php endif; ?>
                <?php foreach ($list as $rx): ?>
                    <tr>
                        <td>
                            <a class="cell-title" href="<?= e(url('prescriptions/view.php?id=' . (int) $rx['prescription_id'])) ?>">
                                <?= e($rx['rx_number']) ?>
                            </a>
                            <span class="cell-sub"><?= e(date('d M Y, H:i', strtotime((string) $rx['prescribed_at']))) ?></span>
                        </td>
                        <td>
                            <a class="cell-title" href="<?= e(url('patients/view.php?id=' . (int) $rx['patient_id'])) ?>">
                                <?= e(patient_name($rx)) ?>
                            </a>
                            <span class="cell-sub"><?= e($rx['patient_number']) ?></span>
                            <?php if (!empty($rx['allergies'])): ?>
                                <span class="badge badge--danger" title="<?= e($rx['allergies']) ?>">Allergies</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="cell-title"><?= e($rx['prescriber_name']) ?></span>
                            <?php if (!empty($rx['visit_number'])): ?>
                                <span class="cell-sub">Visit <?= e($rx['visit_number']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="cell-title"><?= e(mb_strimwidth((string) ($rx['drug_summary'] ?: '—'), 0, 70, '…')) ?></span>
                            <span class="cell-sub"><?= (int) $rx['item_count'] ?> item<?= (int) $rx['item_count'] === 1 ? '' : 's' ?></span>
                        </td>
                        <td>
                            <span class="badge badge--<?= e($rx['status']) ?>">
                                <?= e(RX_STATUSES[$rx['status']] ?? $rx['status']) ?>
                            </span>
                        </td>
                        <td class="ta-right">
                            <div class="row-actions">
                                <?php if (in_array($rx['status'], ['pending', 'partially_dispensed'], true)): ?>
                                    <a class="btn btn-primary btn-sm"
                                       href="<?= e(url('counter/index.php?rx_id=' . (int) $rx['prescription_id'])) ?>">
                                        Dispense
                                    </a>
                                <?php endif; ?>
                                <a class="btn btn-ghost btn-sm"
                                   href="<?= e(url('prescriptions/view.php?id=' . (int) $rx['prescription_id'])) ?>">
                                    View
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php pagination_nav($pg, $baseQuery, 'prescription'); ?>
</div>

<?php
$productOptions = array_map(static fn(array $p): array => [
    'id'    => (int) $p['product_id'],
    'label' => drug_label($p) . ($p['generic_name'] ? ' (' . $p['generic_name'] . ')' : ''),
    'name'  => drug_label($p),
    'route' => (string) ($p['route'] ?? ''),
    'stock' => (float) $p['stock_quantity'],
    'uom'   => (string) ($p['uom_abbr'] ?? ''),
], $products);
?>
<script nonce="<?= csp_nonce() ?>">
(function () {
    'use strict';
    var panel = document.getElementById('rxBuilderPanel');
    var toggleBtn = document.getElementById('btnToggleRxForm');
    var closeBtn = document.getElementById('btnCloseRxForm');
    var linesWrap = document.getElementById('rxLines');
    var addLineBtn = document.getElementById('btnAddRxLine');
    var patientSel = document.getElementById('rx_patient_id');
    var allergyBox = document.getElementById('rxAllergyAlert');
    var allergyText = document.getElementById('rxAllergyText');

    var allergies = <?= json_encode($patientAllergyMap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var products = <?= json_encode($productOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var freqs = <?= json_encode(RX_FREQUENCIES, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var routes = <?= json_encode(ADMIN_ROUTES, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function updateAllergyBanner() {
        var pid = patientSel.value;
        var a = allergies[pid] || '';
        if (a.trim() !== '') {
            allergyText.textContent = a;
            allergyBox.hidden = false;
        } else {
            allergyBox.hidden = true;
        }
    }
    patientSel.addEventListener('change', updateAllergyBanner);
    updateAllergyBanner();

    toggleBtn.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        if (!panel.hidden && !linesWrap.children.length) addLine();
    });
    closeBtn.addEventListener('click', function () { panel.hidden = true; });

    var lineIdx = 0;
    function addLine() {
        var i = lineIdx++;
        var card = document.createElement('div');
        card.style.cssText = 'padding:14px;border:1px solid var(--border);border-radius:var(--radius);background:var(--panel2);';

        var prodOpts = '<option value="">— Select from pharmacy stock (or type custom below) —</option>';
        products.forEach(function (p) {
            prodOpts += '<option value="' + p.id + '" data-name="' + p.name.replace(/"/g, '&quot;') + '" data-route="' + p.route + '">'
                + p.label.replace(/</g, '&lt;') + ' · Stock: ' + p.stock + ' ' + p.uom + '</option>';
        });
        var freqOpts = '<option value="">Frequency</option>';
        Object.keys(freqs).forEach(function (k) {
            freqOpts += '<option value="' + k + '">' + freqs[k] + '</option>';
        });
        var routeOpts = '<option value="">Route</option>';
        Object.keys(routes).forEach(function (k) {
            routeOpts += '<option value="' + k + '">' + routes[k] + '</option>';
        });

        card.innerHTML =
            '<div class="form-grid-2">' +
                '<div class="form-group"><label class="form-label">Pharmacy Stock Medicine</label>' +
                    '<select name="item[' + i + '][product_id]" class="form-control rx-prod-sel">' + prodOpts + '</select></div>' +
                '<div class="form-group"><label class="form-label">Drug Name (printed on Rx) <span class="req">*</span></label>' +
                    '<input type="text" name="item[' + i + '][drug_name]" class="form-control rx-drug-name" required maxlength="200" placeholder="e.g. Amoxicillin 500mg capsule"></div>' +
            '</div>' +
            '<div class="form-grid-3" style="margin-top:8px;">' +
                '<div class="form-group"><label class="form-label">Dose</label>' +
                    '<input type="text" name="item[' + i + '][dose]" class="form-control" maxlength="80" placeholder="500 mg / 1 cap"></div>' +
                '<div class="form-group"><label class="form-label">Frequency</label>' +
                    '<select name="item[' + i + '][frequency]" class="form-control">' + freqOpts + '</select></div>' +
                '<div class="form-group"><label class="form-label">Route</label>' +
                    '<select name="item[' + i + '][route]" class="form-control rx-route-sel">' + routeOpts + '</select></div>' +
            '</div>' +
            '<div class="form-grid-3" style="margin-top:8px;">' +
                '<div class="form-group"><label class="form-label">Duration (days)</label>' +
                    '<input type="number" min="1" name="item[' + i + '][duration_days]" class="form-control" placeholder="7"></div>' +
                '<div class="form-group"><label class="form-label">Quantity <span class="req">*</span></label>' +
                    '<input type="number" min="0.001" step="any" name="item[' + i + '][quantity_prescribed]" class="form-control" required value="1"></div>' +
                '<div class="form-group"><label class="form-label">Refills allowed</label>' +
                    '<input type="number" min="0" name="item[' + i + '][refills_allowed]" class="form-control" value="0"></div>' +
            '</div>' +
            '<div class="form-inline" style="margin-top:8px;">' +
                '<input type="text" name="item[' + i + '][instructions]" class="form-control" placeholder="Patient directions (e.g. Take after meals. Complete the full course.)">' +
                '<button type="button" class="btn btn-ghost btn-sm rx-del-line" title="Remove line">&times;</button>' +
            '</div>';

        var sel = card.querySelector('.rx-prod-sel');
        var nameInput = card.querySelector('.rx-drug-name');
        var routeSel = card.querySelector('.rx-route-sel');
        sel.addEventListener('change', function () {
            var opt = sel.options[sel.selectedIndex];
            if (opt && opt.dataset.name) { nameInput.value = opt.dataset.name; }
            if (opt && opt.dataset.route) { routeSel.value = opt.dataset.route; }
        });
        card.querySelector('.rx-del-line').addEventListener('click', function () {
            if (linesWrap.children.length > 1) card.remove();
        });

        linesWrap.appendChild(card);
    }

    addLineBtn.addEventListener('click', addLine);
    addLine();
})();
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
