<?php

/**
 * ============================================================
 *  Laboratory & Imaging Test Catalog
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/lab.php';

require_role(ROLE_MANAGER, ROLE_LAB, ROLE_CLINICIAN);

if (is_post() && ($_POST['_action'] ?? '') === 'save') {
    require_role(ROLE_MANAGER, ROLE_LAB);
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('lab/catalog.php');
    }
    $id = input_int($_POST, 'test_id');
    $res = lab_test_save($id, $_POST);
    flash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('lab/catalog.php');
}

$tests = db_all('SELECT * FROM lab_tests ORDER BY category, name');

$pageTitle    = 'Lab & Imaging Catalog';
$pageSubtitle = count($tests) . ' diagnostic test' . (count($tests) === 1 ? '' : 's') . ' configured';
$pageStyles   = ['forms.css'];
$breadcrumbs  = [
    ['label' => 'Laboratory', 'href' => 'lab/index.php'],
    ['label' => 'Test Catalog'],
];
require __DIR__ . '/../../includes/header.php';
?>

<div class="toolbar">
    <a class="btn btn-ghost" href="<?= e(url('lab/index.php')) ?>">&larr; Lab Worklist</a>
    <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_LAB)): ?>
        <button type="button" class="btn btn-primary"
                data-modal-open="tplLabTest" data-modal-title="Add Diagnostic Test" data-modal-wide
                data-prefill='<?= e(json_encode(['test_id' => '', 'turnaround_hours' => 2, 'price' => 500])) ?>'>
            <?= icon('plus') ?> Add Test
        </button>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Test Name</th>
                    <th>Category</th>
                    <th>Sample</th>
                    <th>Reference Range</th>
                    <th class="ta-right">TAT</th>
                    <th class="ta-right">Price</th>
                    <th class="ta-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tests as $t):
                    $pre = json_encode([
                        'test_id'          => $t['test_id'],
                        'code'             => $t['code'],
                        'name'             => $t['name'],
                        'category'         => $t['category'],
                        'sample_type'      => $t['sample_type'] ?? '',
                        'unit'             => $t['unit'] ?? '',
                        'reference_range'  => $t['reference_range'] ?? '',
                        'price'            => $t['price'],
                        'turnaround_hours' => $t['turnaround_hours'],
                    ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                    <tr>
                        <td><strong><?= e($t['code']) ?></strong></td>
                        <td><span class="cell-title"><?= e($t['name']) ?></span></td>
                        <td><span class="badge badge--info"><?= e($t['category']) ?></span></td>
                        <td class="cell-muted"><?= e($t['sample_type'] ?: '—') ?></td>
                        <td class="cell-muted"><?= e($t['reference_range'] ?: '—') ?><?= $t['unit'] ? ' (' . e($t['unit']) . ')' : '' ?></td>
                        <td class="ta-right cell-muted"><?= (int) $t['turnaround_hours'] ?>h</td>
                        <td class="ta-right"><strong><?= e(money($t['price'])) ?></strong></td>
                        <td class="ta-right">
                            <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_LAB)): ?>
                                <button type="button" class="icon-btn" title="Edit test"
                                        data-modal-open="tplLabTest" data-modal-title="Edit Diagnostic Test" data-modal-wide
                                        data-prefill="<?= e($pre) ?>"><?= icon('edit') ?></button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<template id="tplLabTest">
    <form method="POST" action="<?= e(url('lab/catalog.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="save">
        <input type="hidden" name="test_id" value="">

        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Code <span class="req">*</span></label>
                <input type="text" name="code" class="form-control" required maxlength="30" placeholder="CRP">
            </div>
            <div class="form-group">
                <label class="form-label">Category</label>
                <select name="category" class="form-control">
                    <?php foreach (LAB_CATEGORIES as $c): ?>
                        <option value="<?= e($c) ?>"><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Price</label>
                <input type="number" step="0.01" min="0" name="price" class="form-control" required>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Test Name <span class="req">*</span></label>
            <input type="text" name="name" class="form-control" required maxlength="160" placeholder="C-Reactive Protein (Quantitative)">
        </div>
        <div class="form-grid-3">
            <div class="form-group">
                <label class="form-label">Sample Type</label>
                <input type="text" name="sample_type" class="form-control" maxlength="60" placeholder="Serum">
            </div>
            <div class="form-group">
                <label class="form-label">Unit</label>
                <input type="text" name="unit" class="form-control" maxlength="40" placeholder="mg/L">
            </div>
            <div class="form-group">
                <label class="form-label">Turnaround (hours)</label>
                <input type="number" min="0" name="turnaround_hours" class="form-control" value="2">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Reference Range</label>
            <input type="text" name="reference_range" class="form-control" maxlength="120" placeholder="< 5.0 mg/L">
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancel</button>
            <button type="submit" class="btn btn-primary">Save Test</button>
        </div>
    </form>
</template>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
