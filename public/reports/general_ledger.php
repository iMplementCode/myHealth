<?php

/**
 * ============================================================
 *  General Ledger — Account-by-Account Running Ledger
 * ------------------------------------------------------------
 *  Inspect every debit, credit and running balance for any GL
 *  account in the Chart of Accounts, with Excel export and
 *  source journal entry links.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/reports.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/export.php';
require_once __DIR__ . '/../../includes/icons.php';

require_role(ROLE_MANAGER);

['from' => $from, 'to' => $to] = report_period($_GET);
$accounts  = accounts_postable();
$accountId = input_int($_GET, 'account_id');
if (!$accountId && $accounts) {
    $accountId = (int) $accounts[0]['account_id'];
}

$ledger = $accountId ? account_ledger($accountId, $from, $to, 500, 0) : null;
$acc    = $ledger['account'] ?? null;

if ($acc && wants_export()) {
    export_deliver(export_filename('general-ledger-' . $acc['code']), [[
        'name'  => 'Ledger ' . $acc['code'],
        'title' => 'General Ledger — ' . $acc['code'] . ' ' . $acc['name'],
        'meta'  => export_meta([
            'Account'         => $acc['code'] . ' — ' . $acc['name'],
            'Type'            => ucfirst((string) $acc['type']),
            'Period'          => report_period_label($from, $to),
            'Opening Balance' => money($ledger['opening']),
            'Closing Balance' => money($ledger['closing']),
        ]),
        'columns' => [
            ['label' => 'Date',      'key' => 'date'],
            ['label' => 'Entry',     'key' => 'entry'],
            ['label' => 'Narration', 'key' => 'memo'],
            ['label' => 'Debit',     'key' => 'debit',   'type' => 'money'],
            ['label' => 'Credit',    'key' => 'credit',  'type' => 'money'],
            ['label' => 'Balance',   'key' => 'balance', 'type' => 'money'],
        ],
        'rows' => array_map(static fn(array $r): array => [
            'date'    => fmt_date($r['entry_date']),
            'entry'   => $r['entry_number'],
            'memo'    => $r['line_memo'] ?: $r['entry_memo'] ?: '—',
            'debit'   => (float) $r['debit'] ?: null,
            'credit'  => (float) $r['credit'] ?: null,
            'balance' => (float) $r['balance'],
        ], $ledger['rows']),
    ]]);
}

$pageTitle    = 'General Ledger';
$pageSubtitle = $acc ? ($acc['code'] . ' ' . $acc['name'] . ' · ' . report_period_label($from, $to)) : report_period_label($from, $to);
$pageStyles   = ['forms.css', 'dashboard.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Reports', 'href' => 'reports/index.php'],
    ['label' => 'General Ledger'],
];
require __DIR__ . '/../../includes/header.php';
?>

<form class="filter-bar no-print" method="GET" action="<?= e(url('reports/general_ledger.php')) ?>">
    <div class="filter-row filter-row--fields">
        <label class="filter-field" style="min-width:260px;">
            <span class="filter-label">Account</span>
            <select name="account_id" class="form-control" data-autosubmit>
                <?php foreach ($accounts as $a): ?>
                    <option value="<?= (int) $a['account_id'] ?>" <?= (int) $a['account_id'] === $accountId ? 'selected' : '' ?>>
                        <?= e($a['code'] . ' — ' . $a['name'] . ' (' . ucfirst($a['type']) . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="filter-field">
            <span class="filter-label">From</span>
            <input type="date" name="from" value="<?= e($from) ?>" class="form-control">
        </label>
        <label class="filter-field">
            <span class="filter-label">To</span>
            <input type="date" name="to" value="<?= e($to) ?>" class="form-control">
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> View Ledger</button>
            <?php if ($acc): ?>
                <?= export_button('reports/general_ledger.php', ['account_id' => $accountId, 'from' => $from, 'to' => $to]) ?>
            <?php endif; ?>
            <button type="button" class="btn btn-ghost" data-print><?= icon('printer') ?> Print</button>
        </div>
    </div>
</form>

<?php if ($acc): ?>
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><?= e($acc['code'] . ' · ' . $acc['name']) ?></h2>
            <span class="panel-sub">
                <?= e(ucfirst((string) $acc['type'])) ?> account &middot;
                Normal <?= account_is_debit_normal((string) $acc['type']) ? 'Debit' : 'Credit' ?> balance &middot;
                <?= (int) $ledger['total'] ?> movement<?= (int) $ledger['total'] === 1 ? '' : 's' ?>
            </span>
        </div>
        <a class="btn btn-ghost btn-sm no-print" href="<?= e(url('reports/balance_sheet.php?as_of=' . urlencode($to))) ?>">Balance Sheet</a>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Journal Entry</th>
                    <th>Narration / Source</th>
                    <th class="ta-right">Debit</th>
                    <th class="ta-right">Credit</th>
                    <th class="ta-right">Running Balance</th>
                </tr>
            </thead>
            <tbody>
                <tr style="background:var(--panel2);">
                    <td colspan="5"><em>Opening balance brought forward (before <?= e(fmt_date($from)) ?>)</em></td>
                    <td class="ta-right"><strong><?= e(money($ledger['opening'])) ?></strong></td>
                </tr>
                <?php if (!$ledger['rows']): ?>
                    <tr><td colspan="6" class="table-empty">No journal postings on this account in the selected period.</td></tr>
                <?php endif; ?>
                <?php foreach ($ledger['rows'] as $row): ?>
                    <tr>
                        <td><?= e(fmt_date($row['entry_date'])) ?></td>
                        <td>
                            <a class="panel-link" href="<?= e(url('finance/journal.php?entry_id=' . (int) $row['entry_id'])) ?>">
                                <?= e($row['entry_number']) ?>
                            </a>
                        </td>
                        <td>
                            <?= e($row['line_memo'] ?: $row['entry_memo'] ?: '—') ?>
                            <?php if (!empty($row['source_table'])): ?>
                                <span class="hint"> &middot; <?= e($row['source_table']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="ta-right"><?= (float) $row['debit'] > 0 ? e(money($row['debit'])) : '' ?></td>
                        <td class="ta-right"><?= (float) $row['credit'] > 0 ? e(money($row['credit'])) : '' ?></td>
                        <td class="ta-right"><strong><?= e(money($row['balance'])) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="border-top:2px solid var(--primary);">
                    <th colspan="5" class="ta-right">Closing Balance as of <?= e(fmt_date($to)) ?></th>
                    <th class="ta-right" style="color:var(--primary); font-size:15px;"><?= e(money($ledger['closing'])) ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
