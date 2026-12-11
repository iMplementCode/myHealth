<?php

/**
 * ============================================================
 *  Statement of Financial Position — Balance Sheet (IFRS)
 * ------------------------------------------------------------
 *  Presents Assets = Liabilities + Equity as of any date, with:
 *    - Double-Entry General Ledger Balance Sheet (with drilldown)
 *    - Live Operational Position Balance Sheet (Cash, Stock, AR,
 *      Insurance/SHA Claims, Fixed Assets NBV, AP, Loans, Capital)
 *    - Key Financial Ratios (Current, Quick, Working Capital, D/E)
 *    - One-click Document-to-Journal sync & Excel/Print export.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/reports.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/export.php';
require_once __DIR__ . '/../../includes/icons.php';

require_role(ROLE_MANAGER);

$asOf = trim((string) ($_GET['as_of'] ?? $_GET['to'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf)) {
    $asOf = date('Y-m-d');
}

/* ── Sync operational documents into double-entry journal ─── */
if (is_post() && ($_POST['_action'] ?? '') === 'sync_journal') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        flash('error', 'Security token expired.');
        redirect('reports/balance_sheet.php?as_of=' . urlencode($asOf));
    }
    $sync = journal_sync_documents(null, $asOf);
    flash(
        $sync['errors'] > 0 ? 'warning' : 'success',
        sprintf(
            'Journal sync complete: %d new entr%s posted, %d already posted%s.',
            $sync['posted'],
            $sync['posted'] === 1 ? 'y' : 'ies',
            $sync['skipped'],
            $sync['errors'] > 0 ? ', ' . $sync['errors'] . ' skipped with errors' : ''
        )
    );
    redirect('reports/balance_sheet.php?as_of=' . urlencode($asOf));
}

$view   = (string) ($_GET['view'] ?? 'both');
if (!in_array($view, ['both', 'operational', 'ledger'], true)) {
    $view = 'both';
}

$op     = balance_sheet_operational($asOf);
$ledger = balance_sheet_ledger($asOf);

if (wants_export()) {
    $rows = [];
    $pushSec = static function (string $sec, array $items, float $total) use (&$rows): void {
        foreach ($items as $it) {
            $rows[] = ['section' => $sec, 'account' => $it['name'], 'amount' => $it['amount']];
        }
        $rows[] = ['section' => $sec, 'account' => 'Total ' . $sec, 'amount' => $total];
    };
    $pushSec('Non-Current Assets',      $op['non_current_assets'],      $op['total_non_current_assets']);
    $pushSec('Current Assets',          $op['current_assets'],          $op['total_current_assets']);
    $rows[] = ['section' => 'SUMMARY', 'account' => 'TOTAL ASSETS', 'amount' => $op['total_assets']];
    $pushSec('Current Liabilities',     $op['current_liabilities'],     $op['total_current_liab']);
    $pushSec('Non-Current Liabilities', $op['non_current_liabilities'], $op['total_non_current_liab']);
    $rows[] = ['section' => 'SUMMARY', 'account' => 'TOTAL LIABILITIES', 'amount' => $op['total_liabilities']];
    $pushSec('Equity',                  $op['equity'],                  $op['total_equity']);
    $rows[] = ['section' => 'SUMMARY', 'account' => 'TOTAL LIABILITIES & EQUITY', 'amount' => $op['total_liab_and_equity']];

    export_deliver(export_filename('balance-sheet-' . $asOf), [[
        'name'  => 'Balance Sheet',
        'title' => 'Statement of Financial Position as of ' . fmt_date($asOf),
        'meta'  => export_meta([
            'As of'           => fmt_date($asOf),
            'Total Assets'    => money($op['total_assets']),
            'Total Liabilities' => money($op['total_liabilities']),
            'Total Equity'    => money($op['total_equity']),
            'Working Capital' => money($op['ratios']['working_capital']),
        ]),
        'columns' => [
            ['label' => 'Section', 'key' => 'section'],
            ['label' => 'Line Item', 'key' => 'account'],
            ['label' => 'Amount', 'key' => 'amount', 'type' => 'money'],
        ],
        'rows' => $rows,
    ]]);
}

$pageTitle    = 'Balance Sheet';
$pageSubtitle = 'Statement of Financial Position as of ' . fmt_date($asOf);
$pageStyles   = ['forms.css', 'dashboard.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Reports', 'href' => 'reports/index.php'],
    ['label' => 'Balance Sheet'],
];
require __DIR__ . '/../../includes/header.php';
$r = $op['ratios'];
?>

<!-- Date & View Controls -->
<form class="filter-bar no-print" method="GET" action="<?= e(url('reports/balance_sheet.php')) ?>">
    <div class="filter-row filter-row--fields">
        <label class="filter-field">
            <span class="filter-label">As of Date</span>
            <input type="date" name="as_of" value="<?= e($asOf) ?>" class="form-control">
        </label>
        <label class="filter-field">
            <span class="filter-label">Basis</span>
            <select name="view" class="form-control" data-autosubmit>
                <option value="both" <?= $view === 'both' ? 'selected' : '' ?>>Operational + IFRS Ledger</option>
                <option value="operational" <?= $view === 'operational' ? 'selected' : '' ?>>Live Operational Position</option>
                <option value="ledger" <?= $view === 'ledger' ? 'selected' : '' ?>>Double-Entry Ledger Only</option>
            </select>
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> Update</button>
            <a class="btn btn-ghost" href="<?= e(url('reports/balance_sheet.php?as_of=' . date('Y-m-d') . '&view=' . $view)) ?>">Today</a>
            <a class="btn btn-ghost" href="<?= e(url('reports/balance_sheet.php?as_of=' . date('Y-m-t', strtotime('last month')) . '&view=' . $view)) ?>">Last Month-End</a>
            <a class="btn btn-ghost" href="<?= e(url('reports/balance_sheet.php?as_of=' . (date('Y') - 1) . '-12-31&view=' . $view)) ?>">Last Year-End</a>
            <?= export_button('reports/balance_sheet.php', ['as_of' => $asOf, 'view' => $view]) ?>
            <button type="button" class="btn btn-ghost" data-print><?= icon('printer') ?> Print</button>
        </div>
    </div>
</form>

<!-- Key Balance Sheet Totals & IFRS Financial Ratios -->
<section class="stat-grid">
    <div class="stat-card stat-card--primary">
        <div class="stat-ic"><?= icon('wallet') ?></div>
        <div class="stat-body">
            <span class="stat-label">Total Assets</span>
            <span class="stat-value"><?= e(money($op['total_assets'])) ?></span>
            <span class="stat-sub">Current <?= e(money($op['total_current_assets'])) ?></span>
        </div>
    </div>
    <div class="stat-card stat-card--gold">
        <div class="stat-ic"><?= icon('invoice') ?></div>
        <div class="stat-body">
            <span class="stat-label">Total Liabilities</span>
            <span class="stat-value"><?= e(money($op['total_liabilities'])) ?></span>
            <span class="stat-sub">Current <?= e(money($op['total_current_liab'])) ?></span>
        </div>
    </div>
    <div class="stat-card stat-card--green">
        <div class="stat-ic"><?= icon('trend') ?></div>
        <div class="stat-body">
            <span class="stat-label">Net Worth / Equity</span>
            <span class="stat-value"><?= e(money($op['total_equity'])) ?></span>
            <span class="stat-sub">Assets &minus; Liabilities</span>
        </div>
    </div>
    <div class="stat-card stat-card--blue">
        <div class="stat-ic"><?= icon('calc') ?></div>
        <div class="stat-body">
            <span class="stat-label">Working Capital</span>
            <span class="stat-value"><?= e(money($r['working_capital'])) ?></span>
            <span class="stat-sub">
                Current Ratio: <?= $r['current_ratio'] !== null ? e(num($r['current_ratio'], 2)) . 'x' : '∞' ?>
                &middot; Quick: <?= $r['quick_ratio'] !== null ? e(num($r['quick_ratio'], 2)) . 'x' : '∞' ?>
            </span>
        </div>
    </div>
</section>

<!-- Sync Operational Documents to Double-Entry Journal Bar -->
<div class="alert alert--info no-print" role="status">
    <span>
        <strong>Double-Entry Reconciliation:</strong>
        Operational Assets = <strong><?= e(money($op['total_assets'])) ?></strong> &middot;
        GL Ledger Assets = <strong><?= e(money($ledger['total_assets'])) ?></strong>.
        Sync unposted invoices, receipts, expenses, supplier payouts and stock write-offs to keep the IFRS ledger balanced and current.
    </span>
    <form method="POST" action="<?= e(url('reports/balance_sheet.php?as_of=' . urlencode($asOf))) ?>" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="_action" value="sync_journal">
        <button type="submit" class="btn btn-primary btn-sm">Sync Docs to Journal</button>
    </form>
</div>

<?php if ($view === 'both' || $view === 'operational'): ?>
<!-- Live Operational Balance Sheet -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Statement of Financial Position — Live Operational Basis</h2>
            <span class="panel-sub">Computed directly from Cash Book, Inventory, Aged AR/AP, Insurance Claims &amp; Fixed Assets NBV as of <?= e(fmt_date($asOf)) ?></span>
        </div>
        <span class="badge badge--active">Balanced &check;</span>
    </div>
    <div class="clinical-grid-2" style="padding:20px;">
        <!-- ASSETS -->
        <div>
            <table class="data-table">
                <thead>
                    <tr><th colspan="2" style="color:var(--primary);">ASSETS</th></tr>
                </thead>
                <tbody>
                    <tr><td colspan="2" class="cell-muted" style="font-weight:700; text-transform:uppercase; font-size:11px;">Non-Current Assets</td></tr>
                    <?php foreach ($op['non_current_assets'] as $line): ?>
                        <tr>
                            <td><?= e($line['name']) ?></td>
                            <td class="ta-right"><?= e(money($line['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><strong>Total Non-Current Assets</strong></td>
                        <td class="ta-right"><strong><?= e(money($op['total_non_current_assets'])) ?></strong></td>
                    </tr>
                    <tr><td colspan="2" class="cell-muted" style="font-weight:700; text-transform:uppercase; font-size:11px; padding-top:16px;">Current Assets</td></tr>
                    <?php foreach ($op['current_assets'] as $line): ?>
                        <tr>
                            <td><?= e($line['name']) ?></td>
                            <td class="ta-right"><?= e(money($line['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><strong>Total Current Assets</strong></td>
                        <td class="ta-right"><strong><?= e(money($op['total_current_assets'])) ?></strong></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr style="border-top:2px solid var(--primary);">
                        <th>TOTAL ASSETS</th>
                        <th class="ta-right" style="font-size:16px; color:var(--primary);"><?= e(money($op['total_assets'])) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- LIABILITIES & EQUITY -->
        <div>
            <table class="data-table">
                <thead>
                    <tr><th colspan="2" style="color:var(--primary);">LIABILITIES &amp; EQUITY</th></tr>
                </thead>
                <tbody>
                    <tr><td colspan="2" class="cell-muted" style="font-weight:700; text-transform:uppercase; font-size:11px;">Current Liabilities</td></tr>
                    <?php foreach ($op['current_liabilities'] as $line): ?>
                        <tr>
                            <td><?= e($line['name']) ?></td>
                            <td class="ta-right"><?= e(money($line['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><strong>Total Current Liabilities</strong></td>
                        <td class="ta-right"><strong><?= e(money($op['total_current_liab'])) ?></strong></td>
                    </tr>

                    <tr><td colspan="2" class="cell-muted" style="font-weight:700; text-transform:uppercase; font-size:11px; padding-top:14px;">Non-Current Liabilities</td></tr>
                    <?php foreach ($op['non_current_liabilities'] as $line): ?>
                        <tr>
                            <td><?= e($line['name']) ?></td>
                            <td class="ta-right"><?= e(money($line['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><strong>Total Liabilities</strong></td>
                        <td class="ta-right"><strong><?= e(money($op['total_liabilities'])) ?></strong></td>
                    </tr>

                    <tr><td colspan="2" class="cell-muted" style="font-weight:700; text-transform:uppercase; font-size:11px; padding-top:14px;">Equity</td></tr>
                    <?php foreach ($op['equity'] as $line): ?>
                        <tr>
                            <td><?= e($line['name']) ?></td>
                            <td class="ta-right"><?= e(money($line['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td><strong>Total Equity</strong></td>
                        <td class="ta-right"><strong><?= e(money($op['total_equity'])) ?></strong></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr style="border-top:2px solid var(--primary);">
                        <th>TOTAL LIABILITIES &amp; EQUITY</th>
                        <th class="ta-right" style="font-size:16px; color:var(--primary);"><?= e(money($op['total_liab_and_equity'])) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($view === 'both' || $view === 'ledger'): ?>
<!-- Double-Entry General Ledger Balance Sheet -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title">Statement of Financial Position — Double-Entry General Ledger</h2>
            <span class="panel-sub">Derived strictly from balanced journal entries posted through <?= e(fmt_date($asOf)) ?></span>
        </div>
        <span class="badge badge--<?= $ledger['balanced'] ? 'active' : 'danger' ?>">
            <?= $ledger['balanced'] ? 'Ledger Balanced ✓' : 'Out by ' . money($ledger['difference']) ?>
        </span>
    </div>

    <?php if (!$ledger['has_entries']): ?>
        <div class="u-pad">
            <p class="hint">No journal entries have been posted up to <?= e(fmt_date($asOf)) ?> yet. Click <strong>Sync Docs to Journal</strong> above or post opening balances in <a class="panel-link" href="<?= e(url('finance/journal.php')) ?>">Finance &rarr; Journal</a>.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Account</th>
                        <th class="ta-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $sections = [
                        ['Non-Current Assets',      $ledger['non_current_assets'],      $ledger['total_non_current_assets']],
                        ['Current Assets',          $ledger['current_assets'],          $ledger['total_current_assets']],
                        ['Current Liabilities',     $ledger['current_liabilities'],     $ledger['total_current_liab']],
                        ['Non-Current Liabilities', $ledger['non_current_liabilities'], $ledger['total_non_current_liab']],
                        ['Equity',                  $ledger['equity'],                  $ledger['total_equity']],
                    ];
                    foreach ($sections as [$title, $items, $tot]):
                    ?>
                        <tr style="background:var(--panel2);">
                            <td colspan="2"><strong><?= e($title) ?></strong></td>
                            <td class="ta-right"><strong><?= e(money($tot)) ?></strong></td>
                        </tr>
                        <?php foreach ($items as $it): ?>
                            <tr>
                                <td class="cell-muted"><?= e($it['code']) ?></td>
                                <td>
                                    <?php if ($it['account_id']): ?>
                                        <a class="panel-link" href="<?= e(url('reports/general_ledger.php?account_id=' . (int) $it['account_id'] . '&to=' . urlencode($asOf))) ?>">
                                            <?= e($it['name']) ?>
                                        </a>
                                    <?php else: ?>
                                        <em><?= e($it['name']) ?></em>
                                    <?php endif; ?>
                                </td>
                                <td class="ta-right"><?= e(money($it['balance'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="2">Total Assets</th>
                        <th class="ta-right"><?= e(money($ledger['total_assets'])) ?></th>
                    </tr>
                    <tr>
                        <th colspan="2">Total Liabilities &amp; Equity</th>
                        <th class="ta-right"><?= e(money($ledger['total_liab_and_equity'])) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
