<?php

/**
 * ============================================================
 *  Bulk Import Medicines & Stock (CSV / QuickBooks POS)
 * ------------------------------------------------------------
 *  Upload or paste either:
 *    - A myHealth Standard CSV file (template downloadable), OR
 *    - A raw QuickBooks POS "Item Detail" CSV export directly.
 *
 *  Provides a full preview with inferred categories, dosage
 *  forms, Rx/Controlled flags, pricing warnings, 1-click
 *  Download Cleaned CSV, and atomic transactional import with
 *  automatic opening batches in product_batches.
 * ============================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/../../../includes/bootstrap.php';
require_once __DIR__ . '/../../../includes/icons.php';
require_once __DIR__ . '/../../../includes/product_import.php';

\MyHealth\Core\Auth\AccessControl::requireCapability(\MyHealth\Core\Auth\AccessControl::CAP_STOCK_MANAGE);

/* ── Download starter CSV template ────────────────────────── */
if (($_GET['template'] ?? '') === '1') {
    \MyHealth\Core\Http\Response::csvDownload(
        'myhealth_medicines_template.csv',
        product_import_template_csv()
    );
}

$previewStore = new \MyHealth\Core\Inventory\ProductImportPreviewStore();
$uid          = (int) (current_user()['id'] ?? 0);
$preview      = null;
$token        = '';

if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired. Reload and try again.');
        redirect('modules/inventory/import_products.php');
    }

    $action = (string) ($_POST['_action'] ?? '');

    /* ── Step 1: Parse uploaded file or pasted CSV into preview ─ */
    if ($action === 'preview') {
        $raw = '';
        $sourceLabel = 'Pasted CSV';
        if (!empty($_FILES['csv_file']['tmp_name']) && is_uploaded_file($_FILES['csv_file']['tmp_name'])) {
            $size = (int) ($_FILES['csv_file']['size'] ?? 0);
            if ($size > 8 * 1024 * 1024) {
                flash('error', 'CSV file is larger than the 8 MB limit.');
                redirect('modules/inventory/import_products.php');
            }
            $raw = (string) file_get_contents($_FILES['csv_file']['tmp_name']);
            $sourceLabel = basename((string) ($_FILES['csv_file']['name'] ?? 'upload.csv'));
        } else {
            $raw = (string) ($_POST['csv_text'] ?? '');
        }

        $parsed = product_import_parse_csv($raw);
        if (!$parsed['ok']) {
            flash('error', $parsed['message']);
            redirect('modules/inventory/import_products.php');
        }

        $payload = [
            'source' => $sourceLabel,
            'parsed' => $parsed,
        ];
        // Persist parsed rows in owner-locked temp storage (0600, 30m TTL)
        // instead of $_SESSION so large imports never bloat the sessions table.
        $token   = $previewStore->save($uid, $payload);
        $preview = $payload;
    }

    /* ── Download rewritten clean myHealth CSV from preview ─── */
    elseif ($action === 'download_clean') {
        $reqToken = (string) ($_POST['import_token'] ?? '');
        $sess     = $previewStore->load($reqToken, $uid);
        if (!$sess) {
            flash('error', 'Preview session expired. Upload or paste the CSV again.');
            redirect('modules/inventory/import_products.php');
        }
        $csv   = product_import_to_clean_csv($sess['parsed']['rows']);
        $fname = 'myhealth_clean_import_' . date('Ymd_His') . '.csv';
        \MyHealth\Core\Http\Response::csvDownload($fname, $csv);
    }

    /* ── Step 2: Commit preview into PostgreSQL ─────────────── */
    elseif ($action === 'commit') {
        $reqToken = (string) ($_POST['import_token'] ?? '');
        $sess     = $previewStore->load($reqToken, $uid);
        if (!$sess) {
            flash('error', 'Preview session expired. Upload or paste the CSV again.');
            redirect('modules/inventory/import_products.php');
        }

        $res = product_import_commit($sess['parsed']['rows'], [
            'duplicate_mode' => (string) ($_POST['duplicate_mode'] ?? 'update_keep_stock'),
            'create_batches' => !empty($_POST['create_batches']),
            'skip_zero_qty'  => !empty($_POST['skip_zero_qty']),
            'batch_label'    => (string) ($_POST['batch_label'] ?? ('OPENING-' . date('Ymd'))),
        ]);

        if ($res['ok']) {
            $previewStore->delete($reqToken, $uid);
            flash('success', $res['message']);
            redirect('modules/inventory/view_products.php');
        } else {
            flash('error', $res['message']);
            $preview = $sess;
            $token   = $reqToken;
        }
    }
}

$pageTitle    = 'Import Medicines (CSV)';
$pageSubtitle = 'Bulk-load pharmacy stock from myHealth CSV or QuickBooks POS Item Detail exports';
$pageStyles   = ['forms.css', 'dashboard.css'];
$breadcrumbs  = [
    ['label' => 'Medicines & Stock', 'href' => 'modules/inventory/view_products.php'],
    ['label' => 'Import CSV'],
];
require __DIR__ . '/../../../includes/header.php';
?>

<div class="page-head">
    <div>
        <h2 class="page-title"><?= icon('in') ?> Bulk Medicine &amp; Stock Importer</h2>
        <p class="page-sub">Auto-detects standard myHealth CSV templates and raw QuickBooks POS Item Detail reports, infers dosage forms &amp; categories, and creates zero-drift opening stock batches.</p>
    </div>
    <div class="u-flex u-gap">
        <a href="<?= e(url('modules/inventory/import_products.php?template=1')) ?>" class="btn btn-ghost">
            <?= icon('download') ?> Download Template CSV
        </a>
        <a href="<?= e(url('modules/inventory/view_products.php')) ?>" class="btn btn-ghost">
            Back to Medicines
        </a>
    </div>
</div>

<?php if ($preview):
    $parsed   = $preview['parsed'];
    $stats    = $parsed['stats'];
    $rows     = $parsed['rows'];
    $warnings = $parsed['warnings'];
    $maxShow  = 120;
?>
    <!-- Preview KPIs -->
    <section class="stat-grid">
        <div class="stat-card stat-card--primary">
            <div class="stat-ic"><?= icon('pill') ?></div>
            <div class="stat-body">
                <span class="stat-label">Items Parsed</span>
                <span class="stat-value"><?= e(num($stats['total_items'])) ?></span>
                <span class="stat-sub">
                    <?= e($parsed['format'] === 'quickbooks_pos' ? 'QuickBooks POS format' : 'myHealth CSV format') ?>
                    &middot; <?= e($preview['source']) ?>
                </span>
            </div>
        </div>
        <div class="stat-card stat-card--green">
            <div class="stat-ic"><?= icon('box') ?></div>
            <div class="stat-body">
                <span class="stat-label">In Stock / Zero Stock</span>
                <span class="stat-value"><?= e(num($stats['in_stock'])) ?> / <?= e(num($stats['zero_stock'])) ?></span>
                <span class="stat-sub"><?= e(num($stats['total_units'], 0)) ?> total units on hand</span>
            </div>
        </div>
        <div class="stat-card stat-card--blue">
            <div class="stat-ic"><?= icon('wallet') ?></div>
            <div class="stat-body">
                <span class="stat-label">Stock Value (Cost)</span>
                <span class="stat-value"><?= e(money($stats['value_at_cost'])) ?></span>
                <span class="stat-sub">Retail value: <?= e(money($stats['value_at_price'])) ?></span>
            </div>
        </div>
        <div class="stat-card <?= count($warnings) > 0 ? 'stat-card--gold' : 'stat-card--green' ?>">
            <div class="stat-ic"><?= icon('shield') ?></div>
            <div class="stat-body">
                <span class="stat-label">Clinical Flags &amp; Checks</span>
                <span class="stat-value"><?= (int) $stats['rx_count'] ?> Rx · <?= (int) $stats['ctrl_count'] ?> Ctrl</span>
                <span class="stat-sub"><?= count($warnings) ?> pricing/data warning<?= count($warnings) === 1 ? '' : 's' ?></span>
            </div>
        </div>
    </section>

    <?php if ($warnings): ?>
        <section class="panel" style="border-left:4px solid var(--gold);">
            <div class="panel-head">
                <h3 class="panel-title"><?= icon('alert') ?> Pricing &amp; Data Quality Warnings (<?= count($warnings) ?>)</h3>
                <span class="panel-sub">Review before or after import — items still import safely so nothing is lost</span>
            </div>
            <div style="padding:14px 20px; max-height:190px; overflow-y:auto; font-size:13px;">
                <ul style="margin:0; padding-left:18px; display:flex; flex-direction:column; gap:4px;">
                    <?php foreach (array_slice($warnings, 0, 40) as $w): ?>
                        <li><?= e($w) ?></li>
                    <?php endforeach; ?>
                    <?php if (count($warnings) > 40): ?>
                        <li class="cell-muted">&hellip;and <?= count($warnings) - 40 ?> more warnings.</li>
                    <?php endif; ?>
                </ul>
            </div>
        </section>
    <?php endif; ?>

    <!-- Category Distribution & Commit Controls -->
    <section class="panel">
        <div class="panel-head">
            <h3 class="panel-title"><?= icon('check') ?> Confirm &amp; Import into myHealth</h3>
            <form method="POST" action="<?= e(url('modules/inventory/import_products.php')) ?>" data-submit-many>
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="download_clean">
                <input type="hidden" name="import_token" value="<?= e($token) ?>">
                <button type="submit" class="btn btn-ghost btn-sm">
                    <?= icon('download') ?> Download Cleaned myHealth CSV
                </button>
            </form>
        </div>

        <div style="padding:14px 20px 4px; display:flex; flex-wrap:wrap; gap:6px;">
            <?php foreach ($stats['categories'] as $catName => $cnt): ?>
                <span class="badge badge--info"><?= e($catName) ?>: <?= (int) $cnt ?></span>
            <?php endforeach; ?>
        </div>

        <form method="POST" action="<?= e(url('modules/inventory/import_products.php')) ?>" class="form-grid"
              data-confirm="Import <?= (int) $stats['total_items'] ?> medicines into the live pharmacy catalog?">
            <?= csrf_field() ?>
            <input type="hidden" name="_action" value="commit">
            <input type="hidden" name="import_token" value="<?= e($token) ?>">

            <div class="form-group">
                <label class="form-label">If a medicine (SKU or Name+Strength) already exists</label>
                <select name="duplicate_mode" class="form-control">
                    <option value="update_keep_stock" selected>Update prices &amp; details (keep existing stock qty)</option>
                    <option value="update_all">Update prices, details &amp; overwrite stock qty</option>
                    <option value="skip">Skip existing medicines (add new ones only)</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Opening Batch Reference</label>
                <input type="text" name="batch_label" class="form-control" value="OPENING-<?= e(date('Ymd')) ?>" maxlength="40">
                <span class="hint">Assigned to opening batches so FEFO &amp; Batch Drift stay aligned.</span>
            </div>

            <div class="form-group" style="justify-content:center;">
                <label class="check-inline">
                    <input type="checkbox" name="create_batches" value="1" checked>
                    <span>Create opening batches in <strong>Batches &amp; Expiry</strong> for in-stock items (Recommended)</span>
                </label>
                <label class="check-inline" style="margin-top:6px;">
                    <input type="checkbox" name="skip_zero_qty" value="1">
                    <span>Skip items with 0 on-hand quantity (import in-stock only)</span>
                </label>
            </div>

            <div class="form-actions form-group--wide">
                <a href="<?= e(url('modules/inventory/import_products.php')) ?>" class="btn btn-ghost">Start Over</a>
                <button type="submit" class="btn btn-primary" data-working-label="Importing medicines…">
                    <?= icon('check') ?> Import <?= e(num($stats['total_items'])) ?> Medicines Now
                </button>
            </div>
        </form>
    </section>

    <!-- Preview Table -->
    <section class="panel">
        <div class="panel-head">
            <div>
                <h3 class="panel-title">Parsed Preview</h3>
                <span class="panel-sub">
                    Showing <?= min(count($rows), $maxShow) ?> of <?= count($rows) ?> items
                    <?= count($rows) > $maxShow ? ' (all ' . count($rows) . ' will be imported &amp; included in Download Cleaned CSV)' : '' ?>
                </span>
            </div>
            <input type="search" class="form-control" style="max-width:260px;"
                   placeholder="Filter preview rows…" data-table-search="tblImportPreview">
        </div>
        <div class="table-wrap">
            <table class="data-table" id="tblImportPreview">
                <thead>
                    <tr>
                        <th>SKU</th>
                        <th>Medicine</th>
                        <th>Strength / Size</th>
                        <th>Category</th>
                        <th>Form / UoM</th>
                        <th class="ta-right">Cost</th>
                        <th class="ta-right">Price</th>
                        <th class="ta-right">Qty</th>
                        <th>Flags</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($rows, 0, $maxShow) as $r): ?>
                        <tr>
                            <td class="cell-muted"><code><?= e($r['sku']) ?></code></td>
                            <td>
                                <strong><?= e($r['name']) ?></strong>
                                <?php if ($r['description'] !== ''): ?>
                                    <div class="cell-muted" style="font-size:11.5px;"><?= e($r['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($r['strength'] ?: '—') ?></td>
                            <td><span class="badge badge--info"><?= e($r['category']) ?></span></td>
                            <td class="cell-muted"><?= e(DOSAGE_FORMS[$r['dosage_form']] ?? $r['dosage_form']) ?> / <?= e($r['uom']) ?></td>
                            <td class="ta-right cell-muted"><?= e(num($r['cost_price'], 2)) ?></td>
                            <td class="ta-right"><strong><?= e(num($r['selling_price'], 2)) ?></strong></td>
                            <td class="ta-right"><?= e(num($r['stock_quantity'], 0)) ?></td>
                            <td>
                                <?php if ($r['controlled_schedule'] !== ''): ?>
                                    <span class="badge badge--controlled"><?= e(ucfirst($r['controlled_schedule'])) ?></span>
                                <?php elseif ($r['requires_rx']): ?>
                                    <span class="badge badge--rx">Rx</span>
                                <?php endif; ?>
                                <?php if (in_array('negative_margin', $r['_flags'], true)): ?>
                                    <span class="badge badge--danger">Cost &gt; Price</span>
                                <?php elseif (in_array('zero_price', $r['_flags'], true)): ?>
                                    <span class="badge badge--warn">Price = 0</span>
                                <?php elseif (in_array('zero_cost', $r['_flags'], true)): ?>
                                    <span class="badge badge--warn">Cost = 0</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php else: ?>
    <!-- Step 1: Upload or Paste CSV -->
    <div class="clinical-grid-2">
        <section class="panel">
            <div class="panel-head">
                <h3 class="panel-title"><?= icon('in') ?> Upload or Paste Inventory CSV</h3>
            </div>
            <form method="POST" action="<?= e(url('modules/inventory/import_products.php')) ?>"
                  enctype="multipart/form-data" class="form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="preview">

                <div class="form-group form-group--wide">
                    <label class="form-label">Option A — Upload CSV File (.csv)</label>
                    <input type="file" name="csv_file" accept=".csv,text/csv,text/plain" class="form-control">
                    <span class="hint">Accepts QuickBooks POS <em>Item Detail</em> exports directly or the myHealth CSV template (max 8 MB).</span>
                </div>

                <div class="form-divider form-group--wide">OR</div>

                <div class="form-group form-group--wide">
                    <label class="form-label">Option B — Paste CSV Data Directly</label>
                    <textarea name="csv_text" class="form-control" rows="9"
                              placeholder="Paste rows from QuickBooks POS Item Detail CSV or myHealth template CSV here…"></textarea>
                </div>

                <div class="form-actions form-group--wide">
                    <button type="submit" class="btn btn-primary" data-working-label="Parsing CSV…">
                        <?= icon('search') ?> Parse &amp; Preview Import
                    </button>
                </div>
            </form>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h3 class="panel-title"><?= icon('clipboard') ?> Supported Formats &amp; Auto-Cleaning</h3>
            </div>
            <div style="padding:18px 20px; display:flex; flex-direction:column; gap:14px; font-size:13.5px; line-height:1.55;">
                <div>
                    <strong>1. QuickBooks POS Item Detail Exports (Direct)</strong>
                    <p class="cell-muted" style="margin:4px 0 0;">
                        Upload the customer's raw CSV export as-is. myHealth automatically strips banner headers, blank spacer columns (<code>,,</code>), and bottom summary rows, fixes Excel-corrupted suture gauges (e.g. <code>2000-03-01</code> &rarr; <code>3-0</code>), assigns pharmacy categories, Rx &amp; Controlled Substance flags, dosage forms, and unique SKUs.
                    </p>
                </div>
                <div>
                    <strong>2. myHealth Standard CSV Template</strong>
                    <p class="cell-muted" style="margin:4px 0 0;">
                        Use columns: <code>sku, name, strength, generic_name, dosage_form, route, category, uom, cost_price, selling_price, stock_quantity, low_quantity_threshold, requires_rx, controlled_schedule, storage, barcode, description</code>.
                    </p>
                </div>
                <div>
                    <strong>3. Zero Batch Drift Guarantee</strong>
                    <p class="cell-muted" style="margin:4px 0 0;">
                        Every in-stock medicine imported automatically receives an opening batch record in <strong>Batches &amp; Expiry</strong> matching its on-hand quantity, so the Dispensing Counter FEFO engine and Stock Valuation work immediately.
                    </p>
                </div>
            </div>
        </section>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
