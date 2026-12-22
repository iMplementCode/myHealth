<?php

/**
 * ============================================================
 *  Statement of Cash Flows (IFRS Direct Method)
 * ------------------------------------------------------------
 *  Operating, Investing and Financing cash movements for a
 *  period, reconciled against Opening and Closing Cash & Bank
 *  balances in the Cash Book.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/reports.php';
require_once __DIR__ . '/../../includes/accounting.php';
require_once __DIR__ . '/../../includes/export.php';
require_once __DIR__ . '/../../includes/icons.php';

require_role(ROLE_MANAGER);

['from' => $from, 'to' => $to] = report_period($_GET);
$cf = cash_flow_statement($from, $to);

if (wants_export()) {
    $rows = [];
    foreach ([
        ['Operating Activities', $cf['operating'], $cf['net_operating']],
        ['Investing Activities', $cf['investing'], $cf['net_investing']],
        ['Financing Activities', $cf['financing'], $cf['net_financing']],
    ] as [$sec, $lines, $tot]) {
        foreach ($lines as $l) {
            $rows[] = ['section' => $sec, 'item' => $l['label'], 'amount' => $l['amount']];
        }
        $rows[] = ['section' => $sec, 'item' => 'Net Cash from ' . $sec, 'amount' => $tot];
    }
    $rows[] = ['section' => 'Reconciliation', 'item' => 'Opening Cash & Bank Balance', 'amount' => $cf['opening_cash']];
    $rows[] = ['section' => 'Reconciliation', 'item' => 'Net Increase / (Decrease) in Cash', 'amount' => $cf['net_change']];
    $rows[] = ['section' => 'Reconciliation', 'item' => 'Closing Cash & Bank Balance', 'amount' => $cf['closing_cash']];

    export_deliver(export_filename('cash-flow-' . $from . '-to-' . $to), [[
        'name'  => 'Cash Flow',
        'title' => 'Statement of Cash Flows — ' . report_period_label($from, $to),
        'meta'  => export_meta([
            'Period'       => report_period_label($from, $to),
            'Opening Cash' => money($cf['opening_cash']),
            'Net Change'   => money($cf['net_change']),
            'Closing Cash' => money($cf['closing_cash']),
        ]),
        'columns' => [
            ['label' => 'Activity', 'key' => 'section'],
            ['label' => 'Description', 'key' => 'item'],
            ['label' => 'Amount', 'key' => 'amount', 'type' => 'money'],
        ],
        'rows' => $rows,
    ]]);
}

$pageTitle    = 'Cash Flow Statement';
$pageSubtitle = report_period_label($from, $to);
$pageStyles   = ['forms.css', 'dashboard.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Reports', 'href' => 'reports/index.php'],
    ['label' => 'Cash Flow Statement'],
];
require __DIR__ . '/../../includes/header.php';
require __DIR__ . '/_period_bar.php';
?>

<section class="stat-grid">
    <div class="stat-card stat-card--primary">
        <div class="stat-ic"><?= icon('wallet') ?></div>
        <div class="stat-body">
            <span class="stat-label">Opening Cash &amp; Bank</span>
            <span class="stat-value"><?= e(money($cf['opening_cash'])) ?></span>
        </div>
    </div>
    <div class="stat-card stat-card--<?= $cf['net_operating'] >= 0 ? 'green' : 'red' ?>">
        <div class="stat-ic"><?= icon('trend') ?></div>
        <div class="stat-body">
            <span class="stat-label">Operating Cash Flow</span>
            <span class="stat-value"><?= e(money($cf['net_operating'])) ?></span>
        </div>
    </div>
    <div class="stat-card stat-card--<?= $cf['net_change'] >= 0 ? 'green' : 'gold' ?>">
        <div class="stat-ic"><?= icon('calc') ?></div>
        <div class="stat-body">
            <span class="stat-label">Net Cash Movement</span>
            <span class="stat-value"><?= e(money($cf['net_change'])) ?></span>
        </div>
    </div>
    <div class="stat-card stat-card--blue">
        <div class="stat-ic"><?= icon('money') ?></div>
        <div class="stat-body">
            <span class="stat-label">Closing Cash &amp; Bank</span>
            <span class="stat-value"><?= e(money($cf['closing_cash'])) ?></span>
        </div>
    </div>
</section>

<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">Statement of Cash Flows (Direct Method)</h2>
        <div class="panel-actions no-print">
            <?= export_button('reports/cash_flow.php', ['from' => $from, 'to' => $to]) ?>
            <button type="button" class="btn btn-ghost btn-sm" data-print><?= icon('printer') ?> Print</button>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Cash Flow Activity</th>
                    <th class="ta-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $blocks = [
                    ['Cash Flows from Operating Activities', $cf['operating'], $cf['net_operating']],
                    ['Cash Flows from Investing Activities', $cf['investing'], $cf['net_investing']],
                    ['Cash Flows from Financing Activities', $cf['financing'], $cf['net_financing']],
                ];
                foreach ($blocks as [$heading, $lines, $subtotal]):
                ?>
                    <tr style="background:var(--panel2);">
                        <td colspan="2"><strong><?= e($heading) ?></strong></td>
                    </tr>
                    <?php if (!$lines): ?>
                        <tr>
                            <td class="cell-muted" style="padding-left:28px;">No cash movements in this category for the period</td>
                            <td class="ta-right cell-muted"><?= e(money(0)) ?></td>
                        </tr>
                    <?php else: foreach ($lines as $l): ?>
                        <tr>
                            <td style="padding-left:28px;"><?= e($l['label']) ?></td>
                            <td class="ta-right <?= $l['amount'] < 0 ? 'cell-danger' : '' ?>"><?= e(money($l['amount'])) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    <tr>
                        <td><strong>Net <?= e($heading) ?></strong></td>
                        <td class="ta-right"><strong><?= e(money($subtotal)) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th>Net Increase / (Decrease) in Cash &amp; Equivalents</th>
                    <th class="ta-right"><?= e(money($cf['net_change'])) ?></th>
                </tr>
                <tr>
                    <th>Cash &amp; Bank at Start of Period (<?= e(fmt_date($from)) ?>)</th>
                    <th class="ta-right"><?= e(money($cf['opening_cash'])) ?></th>
                </tr>
                <tr style="border-top:2px solid var(--primary);">
                    <th style="font-size:15px;">Cash &amp; Bank at End of Period (<?= e(fmt_date($to)) ?>)</th>
                    <th class="ta-right" style="font-size:16px; color:var(--primary);"><?= e(money($cf['closing_cash'])) ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
