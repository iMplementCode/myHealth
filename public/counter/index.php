<?php

/**
 * ============================================================
 *  Dispensing Counter (Pharmacy POS)
 * ------------------------------------------------------------
 *  Search by brand, generic or SKU, load directly from a pending
 *  prescription (?rx_id=N), attach a patient with prominent
 *  allergy visibility, record dosage instructions & controlled-
 *  drug witness sign-off, calculate cash change, take payment
 *  and print the pharmacy dispensing receipt — all in one screen.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/counter.php';
require_once __DIR__ . '/../../includes/icons.php';

require_role(ROLE_SALES, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_RECEPTIONIST);

/* ── Search, as JSON, for the type-ahead ──────────────────── */
if (($_GET['find'] ?? '') !== '') {
    json_response([
        'success' => true,
        'results' => array_map(static function (array $r): array {
            return [
                'id'         => (int) $r['product_id'],
                'label'      => drug_label($r),
                'generic'    => drug_generic_note($r),
                'sku'        => $r['sku'],
                'price'      => (float) $r['selling_price'],
                'available'  => (float) $r['available'],
                'expired'    => (float) $r['expired'],
                'tracked'    => (bool) $r['tracked'],
                'rx'         => (bool) $r['requires_rx'],
                'controlled' => $r['controlled_schedule'],
                'uom'        => $r['uom_abbr'] ?: '',
                'storage'    => $r['storage'],
            ];
        }, counter_search((string) $_GET['find'])),
    ]);
}

/* ── Completing a sale ────────────────────────────────────── */
if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        json_response(['success' => false, 'message' => 'That form had gone stale. Reload and try again.'], 403);
    }

    $lines = [];
    foreach ((array) ($_POST['line'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $lines[] = [
            'product_id'          => (int) ($row['product_id'] ?? 0),
            'quantity'            => (float) ($row['quantity'] ?? 0),
            'unit_price'          => $row['unit_price'] ?? '',
            'dosage_instructions' => (string) ($row['dosage_instructions'] ?? ''),
        ];
    }

    $result = counter_complete($lines, [
        'method'           => (string) ($_POST['method'] ?? ''),
        'cash_account_id'  => (int) ($_POST['cash_account_id'] ?? 0),
        'customer_id'      => (int) ($_POST['customer_id'] ?? 0),
        'patient_id'       => (int) ($_POST['patient_id'] ?? 0),
        'visit_id'         => (int) ($_POST['visit_id'] ?? 0),
        'prescription_id'  => (int) ($_POST['prescription_id'] ?? 0),
        'prescriber'       => (string) ($_POST['prescriber'] ?? ''),
        'prescription_ref' => (string) ($_POST['prescription_ref'] ?? ''),
        'witnessed_by'     => (string) ($_POST['witnessed_by'] ?? ''),
    ]);

    json_response([
        'success'  => $result['ok'],
        'message'  => $result['message'],
        'invoice'  => $result['invoice_id'],
        'number'   => $result['invoice_number'],
        'receipt'  => $result['invoice_id']
            ? url('invoices/receipt.php?id=' . $result['invoice_id'])
            : null,
    ], $result['ok'] ? 200 : 422);
}

$tills = db_all(
    'SELECT cash_account_id, name FROM cash_accounts
      WHERE is_active ORDER BY sort_order NULLS LAST, name'
);
$walkIn = counter_walk_in_customer();

/* ── Preload from ?rx_id=N or ?patient_id=N&visit_id=M ────── */
$preload = [
    'patient'         => null,
    'visit_id'        => input_int($_GET, 'visit_id'),
    'prescription_id' => null,
    'rx_number'       => '',
    'prescriber'      => '',
    'items'           => [],
];

$rxId = input_int($_GET, 'rx_id');
if ($rxId && function_exists('rx_get')) {
    $rx = rx_get($rxId);
    if ($rx && in_array($rx['status'], ['pending', 'partially_dispensed'], true)) {
        $preload['prescription_id'] = (int) $rx['prescription_id'];
        $preload['rx_number']       = (string) $rx['rx_number'];
        $preload['prescriber']      = (string) $rx['prescriber_name'];
        $preload['visit_id']        = $rx['visit_id'] ? (int) $rx['visit_id'] : null;
        $preload['patient']         = [
            'id'        => (int) $rx['patient_id'],
            'number'    => (string) $rx['patient_number'],
            'name'      => patient_name($rx),
            'age'       => patient_age($rx['date_of_birth']),
            'phone'     => (string) ($rx['patient_phone'] ?? ''),
            'allergies' => (string) ($rx['allergies'] ?? ''),
        ];
        foreach ($rx['items'] as $it) {
            if (empty($it['product_id']) || $it['quantity_remaining'] <= 0.0005) {
                continue;
            }
            $preload['items'][] = [
                'id'         => (int) $it['product_id'],
                'label'      => $it['drug_name'],
                'price'      => (float) ($it['selling_price'] ?? 0),
                'qty'        => (float) $it['quantity_remaining'],
                'available'  => (float) $it['available'],
                'rx'         => !empty($it['requires_rx']),
                'controlled' => $it['controlled_schedule'] ?? null,
                'storage'    => $it['storage'] ?? null,
                'uom'        => (string) ($it['uom_abbr'] ?? ''),
                'sig'        => (string) ($it['sig'] ?? ''),
            ];
        }
    }
} elseif ($pid = input_int($_GET, 'patient_id')) {
    $p = patient_get($pid);
    if ($p) {
        $preload['patient'] = [
            'id'        => (int) $p['patient_id'],
            'number'    => (string) $p['patient_number'],
            'name'      => patient_name($p),
            'age'       => patient_age($p['date_of_birth']),
            'phone'     => (string) ($p['phone'] ?? ''),
            'allergies' => (string) ($p['allergies'] ?? ''),
        ];
    }
}

$pendingRxCount = function_exists('rx_status_counts') ? rx_status_counts()['active'] : 0;

$pageTitle    = 'Dispensing Counter';
$pageSubtitle = 'FEFO batch dispensing, clinical checks & receipts';
$pageStyles   = ['forms.css', 'finance.css'];
$breadcrumbs  = [['label' => 'Dispensing Counter']];
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 class="page-title"><?= icon('pill') ?> Dispensing Counter</h1>
        <p class="page-sub">Search by brand, generic name or SKU &middot; FEFO batch allocation &amp; safety alerts</p>
    </div>
    <div class="u-flex u-gap" style="flex-wrap:wrap;">
        <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN)): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('prescriptions/index.php?status=active')) ?>">
                <?= icon('rx') ?> Pending Rx
                <?php if ($pendingRxCount > 0): ?>
                    <span class="badge badge--pending"><?= (int) $pendingRxCount ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
        <button type="button" class="btn btn-ghost btn-sm"
                data-modal-open="tplQuickPatient" data-modal-title="Quick Register Patient">
            <?= icon('user-plus') ?> Quick Patient
        </button>
    </div>
</div>

<?php if (!$walkIn): ?>
    <div class="alert alert--error" role="status">
        <span>This facility has no walk-in customer record, so a sale cannot be
        invoiced. Ask an administrator to restore it.</span>
    </div>
<?php endif; ?>

<?php if ($preload['prescription_id']): ?>
    <div class="alert alert--info" role="status">
        <span>
            Loaded prescription <strong><?= e($preload['rx_number']) ?></strong>
            (prescribed by <?= e($preload['prescriber']) ?>).
            Completing payment will automatically update dispensed quantities on the prescription.
        </span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('counter/index.php')) ?>">Clear Rx</a>
    </div>
<?php endif; ?>

<div class="counter-grid">

    <?php /* ── Left: find and add ─────────────────────────── */ ?>
    <div class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('search') ?> Find Medicine</h2>
        </div>
        <div class="u-pad">
            <div class="form-group">
                <label class="form-label" for="find">Search by brand, generic name or SKU</label>
                <input type="search" id="find" class="form-control" autocomplete="off"
                       placeholder="e.g. Amoxicillin, Panadol, Paracetamol&hellip;" autofocus>
                <span class="hint">Matches brand name, INN generic name, and SKU. Always shows sellable (non-expired) stock.</span>
            </div>
            <div id="results" class="counter-results" role="listbox"></div>
        </div>
    </div>

    <?php /* ── Right: the dispensing basket ───────────────── */ ?>
    <div class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('cart') ?> Current Dispense</h2>
            <span class="panel-sub" id="basketCount">0 items</span>
        </div>

        <form id="sale" method="POST" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="visit_id" id="visit_id" value="<?= $preload['visit_id'] ? (int) $preload['visit_id'] : '' ?>">
            <input type="hidden" name="prescription_id" id="prescription_id" value="<?= $preload['prescription_id'] ? (int) $preload['prescription_id'] : '' ?>">

            <div class="u-pad" style="padding-bottom:0;">
                <div class="form-group">
                    <label class="form-label" for="patient">Patient <span class="opt">(recommended for Rx &amp; clinical history)</span></label>
                    <input type="search" id="patient" class="form-control" autocomplete="off"
                           placeholder="Search patient by name, MRN, phone or SHA&hellip;">
                    <input type="hidden" name="patient_id" id="patient_id" value="">
                    <div id="patient-hits" class="counter-results"></div>
                    <div id="patient-chosen" hidden></div>
                </div>
            </div>

            <div class="table-wrap">
                <table class="data-table counter-basket" id="basket">
                    <thead>
                        <tr>
                            <th>Medicine &amp; Directions</th>
                            <th class="ta-right">Qty</th>
                            <th class="ta-right">Price</th>
                            <th class="ta-right">Amount</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr data-empty>
                            <td colspan="5" class="table-empty">Search a medicine on the left to add it to this dispense.</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" class="ta-right">Total</th>
                            <th class="ta-right" id="total" style="font-size:17px; color:var(--primary);">0.00</th>
                            <th></th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="u-pad">
                <div class="form-grid-2" id="rx-block" hidden style="margin-bottom:10px;">
                    <div class="form-group">
                        <label class="form-label" for="prescriber">Prescribed by <span class="req">*</span></label>
                        <input type="text" id="prescriber" name="prescriber" class="form-control"
                               maxlength="160" placeholder="Dr. …" value="<?= e($preload['prescriber']) ?>">
                        <span class="hint">Required for prescription-only medicines.</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="prescription_ref">Prescription / Rx No.</label>
                        <input type="text" id="prescription_ref" name="prescription_ref"
                               class="form-control" maxlength="60" value="<?= e($preload['rx_number']) ?>">
                    </div>
                </div>

                <div class="form-group" id="controlled-block" hidden style="margin-bottom:10px;">
                    <label class="form-label" for="witnessed_by">Controlled Drug Witness <span class="opt">(recommended for register)</span></label>
                    <input type="text" id="witnessed_by" name="witnessed_by" class="form-control"
                           maxlength="160" placeholder="Name of second pharmacist / clinician witnessing dispense">
                    <span class="hint">Recorded directly alongside this dispense in the Controlled Drugs Register.</span>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label" for="method">Payment Method</label>
                        <select id="method" name="method" class="form-control">
                            <?php foreach (COUNTER_METHODS as $k => $label): ?>
                                <option value="<?= e($k) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="cash_account_id">Till / Account</label>
                        <select id="cash_account_id" name="cash_account_id" class="form-control">
                            <?php foreach ($tills as $t): ?>
                                <option value="<?= (int) $t['cash_account_id'] ?>"><?= e($t['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Cash tendered & change helper -->
                <div class="form-grid-2" id="cash-helper" style="margin-top:10px;">
                    <div class="form-group">
                        <label class="form-label" for="cash_tendered">Cash Received <span class="opt">(optional)</span></label>
                        <input type="number" id="cash_tendered" min="0" step="0.01" class="form-control" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Change Due</label>
                        <div id="cash_change" class="form-control" style="background:var(--panel2); font-weight:700; font-variant-numeric:tabular-nums;">0.00</div>
                    </div>
                </div>

                <div id="sale-message" style="margin-top:10px;"></div>

                <button type="submit" class="btn btn-primary btn-block" id="take-money" style="margin-top:12px;" disabled>
                    <?= icon('money') ?> Complete Dispense &amp; Print Receipt
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Quick Patient Registration Modal -->
<template id="tplQuickPatient">
    <form method="POST" action="<?= e(url('patients/index.php')) ?>" id="quickPatientForm">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="create">
        <div data-qp-error class="alert alert--error" hidden style="margin-bottom:12px;"></div>
        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">First Name <span class="req">*</span></label>
                <input type="text" name="first_name" class="form-control" required maxlength="80">
            </div>
            <div class="form-group">
                <label class="form-label">Last Name</label>
                <input type="text" name="last_name" class="form-control" maxlength="80">
            </div>
        </div>
        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">Phone</label>
                <input type="tel" name="phone" class="form-control" maxlength="30">
            </div>
            <div class="form-group">
                <label class="form-label">Date of Birth</label>
                <input type="date" name="date_of_birth" class="form-control" max="<?= e(date('Y-m-d')) ?>">
            </div>
        </div>
        <div class="form-grid-2">
            <div class="form-group">
                <label class="form-label">National ID</label>
                <input type="text" name="national_id" class="form-control" maxlength="30" placeholder="Unique ID">
            </div>
            <div class="form-group">
                <label class="form-label">SHA Number</label>
                <input type="text" name="sha_number" class="form-control" maxlength="40" placeholder="Unique SHA">
            </div>
        </div>
        <div class="form-group" style="padding:10px 12px; border:1px solid var(--border); border-radius:var(--radius-sm); background:var(--panel2);">
            <label class="checkbox" style="font-size:13px; font-weight:600;">
                <input type="checkbox" name="is_dependent" value="1" data-qp-dep>
                <span>Child (&lt; 18) registered by Parent / Guardian</span>
            </label>
            <div data-qp-guardian hidden style="margin-top:10px;">
                <div class="form-grid-2">
                    <div class="form-group">
                        <label class="form-label">Relationship <span class="req">*</span></label>
                        <select name="guardian_relationship" class="form-control">
                            <option value="">&mdash; Select &mdash;</option>
                            <option value="parent">Parent</option>
                            <option value="guardian">Legal Guardian</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Parent / Guardian Name <span class="req">*</span></label>
                        <input type="text" name="guardian_name" class="form-control" maxlength="160">
                    </div>
                </div>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Allergies</label>
            <input type="text" name="allergies" class="form-control" placeholder="Penicillin, Sulfa, NSAIDs&hellip;">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Register &amp; Select</button>
        </div>
    </form>
</template>

<script nonce="<?= csp_nonce() ?>">
(function () {
    'use strict';

    var find       = document.getElementById('find');
    var results    = document.getElementById('results');
    var body       = document.querySelector('#basket tbody');
    var totalEl    = document.getElementById('total');
    var countEl    = document.getElementById('basketCount');
    var rxBlock    = document.getElementById('rx-block');
    var ctrlBlock  = document.getElementById('controlled-block');
    var methodEl   = document.getElementById('method');
    var cashHelper = document.getElementById('cash-helper');
    var cashIn     = document.getElementById('cash_tendered');
    var cashChange = document.getElementById('cash_change');
    var button     = document.getElementById('take-money');
    var form       = document.getElementById('sale');
    var msg        = document.getElementById('sale-message');

    var preload = <?= json_encode($preload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var basket = [];
    var currentTotal = 0;

    function money(n) {
        return Number(n).toLocaleString(undefined, {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
    }

    function updateChange() {
        var isCash = methodEl.value === 'cash';
        cashHelper.hidden = !isCash;
        if (!isCash) return;
        var paid = parseFloat(cashIn.value) || 0;
        var diff = paid - currentTotal;
        cashChange.textContent = paid > 0 ? money(Math.max(0, diff)) : '0.00';
        cashChange.style.color = (paid > 0 && diff < -0.005) ? 'var(--red)' : 'var(--green)';
    }
    methodEl.addEventListener('change', updateChange);
    cashIn.addEventListener('input', updateChange);

    function alertBox(kind, text) {
        msg.innerHTML = '';
        if (!text) { return; }
        var d = document.createElement('div');
        d.className = 'alert alert--' + kind;
        d.setAttribute('role', 'status');
        var s = document.createElement('span');
        s.textContent = text;
        d.appendChild(s);
        msg.appendChild(d);
    }

    function render() {
        body.innerHTML = '';
        var total = 0;
        var needsRx = Boolean(document.getElementById('prescription_id').value);
        var hasCtrl = false;

        if (!basket.length) {
            var tr = document.createElement('tr');
            tr.setAttribute('data-empty', '');
            var td = document.createElement('td');
            td.colSpan = 5;
            td.className = 'table-empty';
            td.textContent = 'Search a medicine on the left to add it to this dispense.';
            tr.appendChild(td);
            body.appendChild(tr);
        }

        basket.forEach(function (item, i) {
            total += item.qty * item.price;
            if (item.rx) { needsRx = true; }
            if (item.controlled) { hasCtrl = true; needsRx = true; }

            var tr = document.createElement('tr');

            var name = document.createElement('td');
            var strong = document.createElement('span');
            strong.className = 'cell-title';
            strong.textContent = item.label;
            name.appendChild(strong);

            var tags = document.createElement('div');
            tags.style.cssText = 'display:flex;gap:5px;flex-wrap:wrap;margin-top:3px;';
            if (item.rx) {
                var tag = document.createElement('span');
                tag.className = 'badge badge--rx';
                tag.textContent = 'Rx';
                tags.appendChild(tag);
            }
            if (item.controlled) {
                var ct = document.createElement('span');
                ct.className = 'badge badge--controlled';
                ct.textContent = 'Controlled';
                tags.appendChild(ct);
            }
            if (item.storage === 'cold' || item.storage === 'frozen') {
                var st = document.createElement('span');
                st.className = 'badge badge--cold';
                st.textContent = item.storage === 'frozen' ? 'Frozen' : 'Cold Chain 2-8°C';
                tags.appendChild(st);
            }
            if (tags.children.length) name.appendChild(tags);

            if (item.qty > item.available) {
                var warn = document.createElement('span');
                warn.className = 'cell-sub';
                warn.style.color = 'var(--danger)';
                warn.textContent = 'Only ' + item.available + ' ' + (item.uom || '') + ' sellable';
                name.appendChild(warn);
            }

            var sig = document.createElement('input');
            sig.type = 'text';
            sig.className = 'form-control';
            sig.style.cssText = 'margin-top:6px;padding:5px 8px;font-size:12px;';
            sig.maxLength = 255;
            sig.placeholder = 'Dosage directions (e.g. 1 tab TDS x 5 days after meals)';
            sig.value = item.sig || '';
            sig.addEventListener('input', function () {
                basket[i].sig = sig.value;
                syncHidden();
            });
            name.appendChild(sig);
            tr.appendChild(name);

            var qtd = document.createElement('td');
            qtd.className = 'ta-right';
            var q = document.createElement('input');
            q.type = 'number'; q.min = '0.001'; q.step = 'any';
            q.className = 'form-control counter-num counter-qty';
            q.value = item.qty;
            q.setAttribute('aria-label', 'Quantity of ' + item.label);
            q.addEventListener('change', function () {
                basket[i].qty = parseFloat(q.value) || 0;
                render();
            });
            qtd.appendChild(q);
            tr.appendChild(qtd);

            var ptd = document.createElement('td');
            ptd.className = 'ta-right';
            var p = document.createElement('input');
            p.type = 'number'; p.min = '0'; p.step = '0.01';
            p.className = 'form-control counter-num counter-price';
            p.value = Number(item.price).toFixed(2);
            p.setAttribute('aria-label', 'Unit price of ' + item.label);
            p.addEventListener('change', function () {
                basket[i].price = parseFloat(p.value) || 0;
                render();
            });
            ptd.appendChild(p);
            tr.appendChild(ptd);

            var atd = document.createElement('td');
            atd.className = 'ta-right';
            atd.textContent = money(item.qty * item.price);
            tr.appendChild(atd);

            var xtd = document.createElement('td');
            xtd.className = 'ta-right';
            var x = document.createElement('button');
            x.type = 'button';
            x.className = 'btn btn-ghost btn-sm counter-remove';
            x.textContent = '\u00d7';
            x.title = 'Remove';
            x.setAttribute('aria-label', 'Remove ' + item.label);
            x.addEventListener('click', function () {
                basket.splice(i, 1);
                render();
            });
            xtd.appendChild(x);
            tr.appendChild(xtd);

            body.appendChild(tr);
        });

        currentTotal = total;
        totalEl.textContent = money(total);
        countEl.textContent = basket.length + ' item' + (basket.length === 1 ? '' : 's');
        rxBlock.hidden = !needsRx;
        ctrlBlock.hidden = !hasCtrl;
        button.disabled = basket.length === 0;

        syncHidden();
        updateChange();
    }

    function syncHidden() {
        Array.prototype.slice.call(form.querySelectorAll('[data-line]')).forEach(function (el) {
            el.parentNode.removeChild(el);
        });
        basket.forEach(function (item, i) {
            [
                ['product_id', item.id],
                ['quantity', item.qty],
                ['unit_price', item.price],
                ['dosage_instructions', item.sig || '']
            ].forEach(function (pair) {
                var h = document.createElement('input');
                h.type = 'hidden';
                h.setAttribute('data-line', '');
                h.name = 'line[' + i + '][' + pair[0] + ']';
                h.value = pair[1];
                form.appendChild(h);
            });
        });
    }

    function add(r) {
        var existing = null;
        basket.forEach(function (b) { if (b.id === r.id) { existing = b; } });
        if (existing) {
            existing.qty += 1;
        } else {
            basket.push({
                id: r.id, label: r.label, price: r.price, qty: 1,
                available: r.available, rx: r.rx, controlled: r.controlled,
                storage: r.storage, uom: r.uom, sig: ''
            });
        }
        find.value = '';
        results.innerHTML = '';
        find.focus();
        render();
    }

    var timer = null;
    find.addEventListener('input', function () {
        clearTimeout(timer);
        var term = find.value.trim();
        if (term.length < 2) { results.innerHTML = ''; return; }
        timer = setTimeout(function () {
            fetch(window.location.pathname + '?find=' + encodeURIComponent(term), {
                headers: { 'Accept': 'application/json' }
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                results.innerHTML = '';
                (data.results || []).forEach(function (r) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'counter-hit';
                    b.disabled = r.available <= 0;

                    var top = document.createElement('span');
                    top.className = 'counter-hit-name';
                    top.textContent = r.label;
                    b.appendChild(top);

                    var sub = document.createElement('span');
                    sub.className = 'counter-hit-sub';
                    var bits = [];
                    if (r.generic) { bits.push(r.generic); }
                    bits.push(money(r.price));
                    if (r.available > 0) {
                        bits.push(r.available + ' ' + (r.uom || '') + ' available');
                    } else {
                        bits.push('OUT OF STOCK');
                    }
                    if (r.expired > 0) { bits.push(r.expired + ' expired'); }
                    if (r.rx) { bits.push('Rx only'); }
                    if (r.controlled) { bits.push('CONTROLLED'); }
                    if (r.storage === 'cold' || r.storage === 'frozen') { bits.push('COLD CHAIN'); }
                    sub.textContent = bits.join(' · ');
                    b.appendChild(sub);

                    b.addEventListener('click', function () { add(r); });
                    results.appendChild(b);
                });
                if (!(data.results || []).length) {
                    var none = document.createElement('p');
                    none.className = 'table-empty';
                    none.textContent = 'No medicines match that search.';
                    results.appendChild(none);
                }
            })
            .catch(function () { alertBox('error', 'The search could not be reached.'); });
        }, 180);
    });

    /* ── Patient picker + allergy banner ──────────────────── */
    var patientBox    = document.getElementById('patient');
    var patientHits   = document.getElementById('patient-hits');
    var patientId     = document.getElementById('patient_id');
    var patientChosen = document.getElementById('patient-chosen');

    function clearPatient() {
        patientId.value = '';
        patientChosen.hidden = true;
        patientChosen.innerHTML = '';
        patientBox.hidden = false;
    }

    function choosePatient(p) {
        patientId.value = p.id;
        patientHits.innerHTML = '';
        patientBox.value = '';
        patientBox.hidden = true;
        patientChosen.hidden = false;
        patientChosen.innerHTML = '';

        var line = document.createElement('div');
        line.className = 'alert alert--info';
        line.setAttribute('role', 'status');
        var who = document.createElement('span');
        who.textContent = p.name + ' · ' + p.number + (p.age ? ' · ' + p.age : '');
        line.appendChild(who);
        var drop = document.createElement('button');
        drop.type = 'button';
        drop.className = 'btn btn-ghost btn-sm';
        drop.textContent = 'Change';
        drop.addEventListener('click', clearPatient);
        line.appendChild(drop);
        patientChosen.appendChild(line);

        if (p.allergies) {
            var warn = document.createElement('div');
            warn.className = 'allergy-banner';
            warn.style.marginTop = '8px';
            warn.setAttribute('role', 'alert');
            var t = document.createElement('span');
            t.textContent = 'ALLERGIES: ' + p.allergies;
            t.style.fontWeight = '700';
            warn.appendChild(t);
            patientChosen.appendChild(warn);
        }
    }

    var ptimer = null;
    patientBox.addEventListener('input', function () {
        clearTimeout(ptimer);
        var term = patientBox.value.trim();
        if (term.length < 2) { patientHits.innerHTML = ''; return; }
        ptimer = setTimeout(function () {
            fetch('<?= e(url('patients/index.php')) ?>?find=' + encodeURIComponent(term),
                  { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                patientHits.innerHTML = '';
                (data.results || []).forEach(function (p) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'counter-hit';
                    var n = document.createElement('span');
                    n.className = 'counter-hit-name';
                    n.textContent = p.name;
                    b.appendChild(n);
                    var sub = document.createElement('span');
                    sub.className = 'counter-hit-sub';
                    var bits = [p.number];
                    if (p.age) { bits.push(p.age); }
                    if (p.phone) { bits.push(p.phone); }
                    if (p.allergies) { bits.push('ALLERGIES RECORDED'); }
                    sub.textContent = bits.join(' · ');
                    b.appendChild(sub);
                    b.addEventListener('click', function () { choosePatient(p); });
                    patientHits.appendChild(b);
                });
            })
            .catch(function () {});
        }, 180);
    });

    /* ── Quick register patient modal toggle & submit ─────── */
    document.addEventListener('change', function (e) {
        var dep = e.target.closest('[data-qp-dep]');
        if (!dep) return;
        var qf = dep.closest('form');
        var box = qf && qf.querySelector('[data-qp-guardian]');
        if (box) box.hidden = !dep.checked;
        var dob = qf && qf.querySelector('[name="date_of_birth"]');
        var rel = qf && qf.querySelector('[name="guardian_relationship"]');
        var gn  = qf && qf.querySelector('[name="guardian_name"]');
        if (dob) dob.required = dep.checked;
        if (rel) rel.required = dep.checked;
        if (gn)  gn.required  = dep.checked;
    });

    document.addEventListener('submit', function (e) {
        var qf = e.target;
        if (!qf || qf.id !== 'quickPatientForm') return;
        e.preventDefault();
        var errBox = qf.querySelector('[data-qp-error]');
        if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
        var fd = new FormData(qf);
        fetch(qf.action, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) {
                    var msg = data.message || 'Could not register patient.';
                    if (errBox) { errBox.textContent = msg; errBox.hidden = false; }
                    alertBox('error', msg);
                    return;
                }
                choosePatient({
                    id: data.patient_id,
                    name: ((fd.get('first_name') || '') + ' ' + (fd.get('last_name') || '')).trim(),
                    number: 'Registered',
                    age: '',
                    allergies: (fd.get('allergies') || '').trim()
                });
                var closeBtn = qf.closest('.modal-overlay')?.querySelector('[data-modal-close]');
                if (closeBtn) closeBtn.click();
                alertBox('success', data.message);
            })
            .catch(function () {
                if (errBox) { errBox.textContent = 'Could not register patient.'; errBox.hidden = false; }
                alertBox('error', 'Could not register patient.');
            });
    });

    /* ── Preload Rx / Patient if arrived via query string ─── */
    if (preload.patient) {
        choosePatient(preload.patient);
    }
    if (preload.items && preload.items.length) {
        basket = preload.items;
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        button.disabled = true;
        alertBox('', '');

        fetch(window.location.pathname, { method: 'POST', body: new FormData(form) })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) {
                    alertBox('error', data.message || 'The dispense was refused.');
                    button.disabled = false;
                    return;
                }
                alertBox('success', data.message + ' ' + (data.number || ''));
                basket = [];
                cashIn.value = '';
                document.getElementById('prescription_id').value = '';
                document.getElementById('visit_id').value = '';
                clearPatient();
                render();
                if (data.receipt) { window.open(data.receipt, '_blank', 'noopener'); }
            })
            .catch(function () {
                alertBox('error', 'The dispense could not be sent. Check the connection and try again.');
                button.disabled = false;
            });
    });

    render();
})();
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
