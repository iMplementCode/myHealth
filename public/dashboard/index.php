<?php

/**
 * ============================================================
 *  Clinical Pharmacy & Hospital Dashboard
 * ------------------------------------------------------------
 *  Command center for daily clinical operations, dispensing,
 *  triage queue, pending prescriptions, expiry safety alerts,
 *  and (for managers/administrators) financial health.
 * ============================================================
 */

require_once __DIR__ . '/../../includes/bootstrap.php';
require_login();
require_once __DIR__ . '/../../includes/reporting.php';
require_once __DIR__ . '/../../includes/cashbook.php';
require_once __DIR__ . '/../../includes/reports.php';
require_once __DIR__ . '/../../includes/pharmacy.php';
require_once __DIR__ . '/../../includes/patients.php';
require_once __DIR__ . '/../../includes/dispensing.php';
require_once __DIR__ . '/../../includes/visits.php';
require_once __DIR__ . '/../../includes/prescriptions.php';
require_once __DIR__ . '/../../includes/appointments.php';

$s             = dashboard_summary();
$c             = dashboard_clinical_summary();
$salesChart    = sales_last_12_months();
$expensesChart = expenses_last_12_months();
$topChart      = top_selling_products(6);

$openVisits    = active_visits_feed(6);
$pendingRx     = pending_rx_feed(6);
$todayApts     = today_appointments_feed(6);
$expiringSoon  = expiring_batches_feed(6);
$recentSales   = recent_dispenses_feed(6);

$user          = current_user();
$isMgr         = is_admin() || user_has_role(ROLE_MANAGER);
$isPharmOrMgr  = $isMgr || user_has_role(ROLE_PHARMACIST);
$driftItems    = $isPharmOrMgr ? batch_drift() : [];

$today      = date('Y-m-d');
$weekStart  = date('Y-m-d', strtotime('monday this week'));
$monthStart = date('Y-m-01');
$netProfit  = $s['total_profit'] - $s['total_expenses'];

// Clinical & Pharmacy KPI Cards
$expiryCount = $c['expired_batches'] + $c['expiring_batches'];
$cards = [
    [
        'pill', 'Today\'s Dispensing', money($s['today_sales']),
        num($c['today_dispenses']) . ' dispense' . ($c['today_dispenses'] === 1 ? '' : 's') . ' today',
        'primary', 'invoices/index.php?from=' . $today . '&to=' . $today,
    ],
    [
        'stethoscope', 'Active Visits / Triage', num($c['open_visits']),
        $c['emergency_visits'] > 0
            ? $c['emergency_visits'] . ' emergency · ' . $c['urgent_visits'] . ' urgent'
            : num($c['today_visits']) . ' visit' . ($c['today_visits'] === 1 ? '' : 's') . ' today',
        $c['emergency_visits'] > 0 ? 'red' : 'blue', 'visits/index.php?status=open',
    ],
    [
        'rx', 'Pending Prescriptions', num($c['pending_rx']),
        num($c['today_rx']) . ' issued today',
        $c['pending_rx'] > 0 ? 'gold' : 'green', 'prescriptions/index.php?status=active',
    ],
    [
        'bed', 'Inpatient Bed Occupancy', num($c['occupancy_pct'], 0) . '%',
        num($c['beds_occupied']) . ' occupied · ' . num($c['beds_available']) . ' of ' . num($c['beds_total']) . ' ready',
        $c['occupancy_pct'] >= 85 ? 'red' : 'blue', 'wards/index.php',
    ],
    [
        'flask', 'Lab & Diagnostics Queue', num($c['pending_labs']),
        $c['stat_labs'] > 0
            ? $c['stat_labs'] . ' STAT urgent · ' . num($c['today_labs']) . ' ordered today'
            : num($c['today_labs']) . ' order' . ($c['today_labs'] === 1 ? '' : 's') . ' today',
        $c['stat_labs'] > 0 ? 'red' : ($c['pending_labs'] > 0 ? 'gold' : 'green'), 'lab/index.php',
    ],
    [
        'clock', 'Expiry Watchlist', num($expiryCount),
        $c['expired_batches'] > 0
            ? $c['expired_batches'] . ' expired · ' . $c['expiring_batches'] . ' ≤60d'
            : ($c['expiring_batches'] > 0 ? $c['expiring_batches'] . ' expiring within 60d' : 'All batches in date'),
        $c['expired_batches'] > 0 ? 'red' : ($c['expiring_batches'] > 0 ? 'gold' : 'green'),
        'modules/inventory/batches.php?state=' . ($c['expired_batches'] > 0 ? 'expired' : 'expiring'),
    ],
    [
        'box', 'Low / Out of Stock', num($s['low_stock'] + $s['out_of_stock']),
        num($s['out_of_stock']) . ' out · ' . num($s['low_stock']) . ' low of ' . num($s['total_products']),
        $s['out_of_stock'] > 0 ? 'red' : ($s['low_stock'] > 0 ? 'gold' : 'green'),
        'modules/inventory/view_products.php?filter=' . ($s['out_of_stock'] > 0 ? 'out' : 'low'),
    ],
    [
        'shield', 'Insurance & SHA Claims', money($c['pending_claims_amount']),
        num($c['pending_claims']) . ' pending · ' . num($c['controlled_month']) . ' controlled dispenses',
        $c['pending_claims'] > 0 ? 'gold' : 'blue', 'claims/index.php',
    ],
];

$pageTitle    = 'Clinical Dashboard';
$pageSubtitle = date('l, d F Y') . ' · ' . ($user['name'] ?: $user['email']);
$pageStyles   = ['dashboard.css'];
$pageScripts  = ['dashboard.js'];
$inlineData   = [
    'salesChart'    => $salesChart,
    'expensesChart' => $expensesChart,
    'topChart'      => $topChart,
];

require __DIR__ . '/../../includes/header.php';
?>

<!-- Clinical Command Hero Banner -->
<section class="clinical-hero">
    <div class="clinical-hero-main">
        <span class="clinical-hero-emblem" aria-hidden="true"><?= icon('hospital') ?></span>
        <div>
            <div class="clinical-hero-title">Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 17 ? 'afternoon' : 'evening') ?>, <?= e($user['name'] ?: $user['email']) ?></div>
            <div class="clinical-hero-sub">
                <?= (int) $c['open_visits'] ?> active visit<?= $c['open_visits'] === 1 ? '' : 's' ?>
                &middot; <?= (int) $c['beds_occupied'] ?>/<?= (int) $c['beds_total'] ?> beds occupied
                &middot; <?= (int) $c['pending_labs'] ?> lab<?= $c['pending_labs'] === 1 ? '' : 's' ?> pending
                &middot; <?= (int) $c['pending_rx'] ?> pending Rx
                &middot; <?= (int) $c['today_appointments'] ?> apt<?= $c['today_appointments'] === 1 ? '' : 's' ?> today
            </div>
        </div>
    </div>
    <div class="clinical-hero-actions">
        <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_RECEPTIONIST, ROLE_SALES)): ?>
            <a class="hero-btn hero-btn--solid" href="<?= e(url('counter/index.php')) ?>">
                <?= icon('pill') ?> Dispense at Counter
            </a>
        <?php endif; ?>
        <?php if (is_admin() || user_has_role(ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN)): ?>
            <a class="hero-btn" href="<?= e(url('prescriptions/index.php?new=1')) ?>">
                <?= icon('rx') ?> New Rx
            </a>
        <?php endif; ?>
        <a class="hero-btn" href="<?= e(url('visits/index.php?new=1')) ?>">
            <?= icon('stethoscope') ?> Start Visit
        </a>
        <a class="hero-btn" href="<?= e(url('wards/index.php')) ?>">
            <?= icon('bed') ?> Wards
        </a>
        <a class="hero-btn" href="<?= e(url('lab/index.php')) ?>">
            <?= icon('flask') ?> Lab
        </a>
        <a class="hero-btn" href="<?= e(url('patients/index.php?new=1')) ?>">
            <?= icon('user-plus') ?> Patient
        </a>
    </div>
</section>

<?php if ($driftItems): ?>
    <div class="alert alert--warning" role="alert">
        <span>
            <strong>Stock reconciliation needed:</strong>
            <?= count($driftItems) ?> medicine<?= count($driftItems) === 1 ? '' : 's' ?> have batch totals that differ from headline stock.
            <a class="panel-link" style="margin-left:6px; font-weight:700;" href="<?= e(url('modules/inventory/batches.php')) ?>">Review on Batches &amp; Expiry &rarr;</a>
        </span>
    </div>
<?php endif; ?>

<!-- Clinical & Pharmacy KPI Grid -->
<section class="stat-grid">
    <?php foreach ($cards as [$ic, $label, $value, $sub, $tone, $href]): ?>
        <a class="stat-card stat-card--<?= e($tone) ?>" href="<?= e(url($href)) ?>">
            <div class="stat-ic"><?= icon($ic) ?></div>
            <div class="stat-body">
                <span class="stat-label"><?= e($label) ?></span>
                <span class="stat-value"><?= e($value) ?></span>
                <span class="stat-sub"><?= e($sub) ?></span>
            </div>
        </a>
    <?php endforeach; ?>
</section>

<!-- Clinical Queues & Watchlists -->
<section class="activity-row">
    <!-- Active Visits / Triage Queue -->
    <div class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('stethoscope') ?> Active Visits &amp; Triage Queue</h2>
            <a class="panel-link" href="<?= e(url('visits/index.php?status=open')) ?>">View queue</a>
        </div>
        <?php if ($openVisits): ?>
            <ul class="feed">
                <?php foreach ($openVisits as $v):
                    $tp = (string) ($v['triage_priority'] ?? 'routine');
                ?>
                    <li class="feed-item">
                        <div class="feed-main">
                            <a class="feed-title" href="<?= e(url('visits/view.php?id=' . (int) $v['visit_id'])) ?>">
                                <?= e(patient_name($v)) ?> <span class="cell-muted">(<?= e($v['visit_number']) ?>)</span>
                            </a>
                            <span class="feed-sub">
                                <?= e($v['department_name'] ?: (VISIT_TYPES[$v['visit_type']] ?? $v['visit_type'])) ?>
                                <?= $v['chief_complaint'] ? ' · ' . e(mb_strimwidth($v['chief_complaint'], 0, 48, '…')) : '' ?>
                            </span>
                        </div>
                        <div class="feed-meta">
                            <span class="badge badge--triage-<?= e($tp) ?>"><?= e(TRIAGE_PRIORITIES[$tp] ?? $tp) ?></span>
                            <a class="btn btn-ghost btn-sm" href="<?= e(url('visits/view.php?id=' . (int) $v['visit_id'])) ?>">Chart</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">No open clinical visits right now.</p>
        <?php endif; ?>
    </div>

    <!-- Pending Prescriptions Queue -->
    <div class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('rx') ?> Pending Prescriptions</h2>
            <a class="panel-link" href="<?= e(url('prescriptions/index.php?status=active')) ?>">View all</a>
        </div>
        <?php if ($pendingRx): ?>
            <ul class="feed">
                <?php foreach ($pendingRx as $rx): ?>
                    <li class="feed-item">
                        <div class="feed-main">
                            <a class="feed-title" href="<?= e(url('prescriptions/view.php?id=' . (int) $rx['prescription_id'])) ?>">
                                <?= e($rx['rx_number']) ?> &middot; <?= e(patient_name($rx)) ?>
                            </a>
                            <span class="feed-sub">
                                <?= e($rx['prescriber_name']) ?> &middot; <?= e(mb_strimwidth((string) ($rx['drugs'] ?: '—'), 0, 48, '…')) ?>
                            </span>
                        </div>
                        <div class="feed-meta">
                            <a class="btn btn-primary btn-sm"
                               href="<?= e(url('counter/index.php?rx_id=' . (int) $rx['prescription_id'])) ?>">Dispense</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">All prescriptions have been dispensed.</p>
        <?php endif; ?>
    </div>

    <!-- Expiring Soon / Expired Batches -->
    <div class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('clock') ?> Expiry Watchlist (Next 90 Days)</h2>
            <a class="panel-link" href="<?= e(url('modules/inventory/batches.php')) ?>">Manage batches</a>
        </div>
        <?php if ($expiringSoon): ?>
            <ul class="feed">
                <?php foreach ($expiringSoon as $b):
                    $days = (int) $b['days_left'];
                    $expired = $days < 0;
                ?>
                    <li class="feed-item">
                        <div class="feed-main">
                            <a class="feed-title" href="<?= e(url('modules/inventory/batches.php?batch_id=' . (int) $b['batch_id'])) ?>">
                                <?= e(drug_label($b)) ?>
                            </a>
                            <span class="feed-sub">
                                Batch <?= e($b['batch_number']) ?> &middot; <?= e(num($b['quantity_remaining'], 2)) ?> <?= e($b['uom_abbr'] ?: 'units') ?> remaining
                            </span>
                        </div>
                        <div class="feed-meta">
                            <span class="badge badge--<?= $expired ? 'expired' : 'warn' ?>">
                                <?= $expired ? abs($days) . 'd expired' : $days . 'd left' ?>
                            </span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">No batches expiring within the next 90 days.</p>
        <?php endif; ?>
    </div>

    <!-- Today's Appointments -->
    <div class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('calendar') ?> Today's Appointments</h2>
            <a class="panel-link" href="<?= e(url('appointments/index.php?scope=today')) ?>">Schedule</a>
        </div>
        <?php if ($todayApts): ?>
            <ul class="feed">
                <?php foreach ($todayApts as $a): ?>
                    <li class="feed-item">
                        <div class="feed-main">
                            <a class="feed-title" href="<?= e(url('patients/view.php?id=' . (int) $a['patient_id'])) ?>">
                                <?= e(date('H:i', strtotime((string) $a['scheduled_at']))) ?> &middot; <?= e(patient_name($a)) ?>
                            </a>
                            <span class="feed-sub">
                                <?= e(APPOINTMENT_TYPES[$a['appointment_type']] ?? $a['appointment_type']) ?>
                                <?= $a['reason'] ? ' · ' . e(mb_strimwidth($a['reason'], 0, 45, '…')) : '' ?>
                            </span>
                        </div>
                        <div class="feed-meta">
                            <span class="badge badge--<?= e($a['status']) ?>"><?= e(APPOINTMENT_STATUSES[$a['status']] ?? $a['status']) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="feed-empty">No remaining appointments scheduled for today.</p>
        <?php endif; ?>
    </div>
</section>

<?php
/* ── Alerts & Notifications ───────────────────────────────── */
if (function_exists('notifications_ready') && notifications_ready()):
    $dashNotes   = notifications_list(5, false);
    $dashSummary = notifications_summary();
?>
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title">
            <?= icon('bell') ?> Needs Attention
            <?php if ($dashSummary['unread']): ?>
                <span class="badge badge--pending"><?= (int) $dashSummary['unread'] ?> unread</span>
            <?php endif; ?>
        </h2>
        <div class="panel-actions">
            <a class="panel-link" href="<?= e(url('notifications/index.php')) ?>">See all</a>
        </div>
    </div>

    <?php if (!$dashNotes): ?>
        <p class="notif-dash-empty">
            <?= icon('check') ?> All clear — no overdue invoices, empty shelves, or unhandled expiry alerts.
        </p>
    <?php else: ?>
        <ul class="notif-list">
            <?php foreach ($dashNotes as $n): ?>
                <li class="notif-row notif-row--<?= e(notification_tone($n['severity'])) ?><?= $n['is_read'] ? ' is-read' : '' ?>">
                    <span class="notif-row-dot" aria-hidden="true"></span>
                    <div class="notif-row-main">
                        <a class="notif-row-title"
                           href="<?= e(url('notifications/index.php?go=' . (int) $n['notification_id'])) ?>">
                            <?= e($n['title']) ?>
                        </a>
                        <?php if ($n['body']): ?>
                            <p class="notif-row-body"><?= e($n['body']) ?></p>
                        <?php endif; ?>
                    </div>
                    <span class="notif-row-meta"><?= e(notification_when($n['created_at'])) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($isMgr): ?>
<!-- Financial & Stock Valuation Snapshot (Managers & Administrators) -->
<section class="mini-grid">
    <a class="mini-card" href="<?= e(url('invoices/index.php?from=' . $monthStart . '&to=' . $today)) ?>">
        <span class="mini-label">This Month Revenue</span>
        <span class="mini-value"><?= e(money($s['month_sales'])) ?></span>
    </a>
    <a class="mini-card" href="<?= e(url('reports/stock_value.php')) ?>">
        <span class="mini-label">Pharmacy Stock Value</span>
        <span class="mini-value"><?= e(money($s['stock_value'])) ?></span>
    </a>
    <a class="mini-card <?= $netProfit < 0 ? 'mini-card--danger' : '' ?>" href="<?= e(url('reports/profit_loss.php')) ?>">
        <span class="mini-label">Net Profit (All-Time)</span>
        <span class="mini-value"><?= e(money($netProfit)) ?></span>
    </a>
    <a class="mini-card" href="<?= e(url('expenses/index.php?from=' . $monthStart)) ?>">
        <span class="mini-label">Monthly Expenses</span>
        <span class="mini-value"><?= e(money($s['month_expenses'])) ?></span>
    </a>
    <?php
    $payables = (table_exists('purchase_payments') && table_exists('grns')) ? finance_trade_payables($today) : 0.0;
    ?>
    <a class="mini-card <?= $payables > 0.005 ? 'mini-card--warn' : '' ?>" href="<?= e(url('reports/payables.php')) ?>">
        <span class="mini-label">Supplier Payables</span>
        <span class="mini-value"><?= e(money($payables)) ?></span>
    </a>
    <a class="mini-card" href="<?= e(url('reports/balance_sheet.php')) ?>">
        <span class="mini-label">Balance Sheet (IFRS)</span>
        <span class="mini-value">View Position &rarr;</span>
    </a>
    <a class="mini-card" href="<?= e(url('reports/cash_flow.php')) ?>">
        <span class="mini-label">Cash Flow Statement</span>
        <span class="mini-value">Open Report &rarr;</span>
    </a>
    <a class="mini-card" href="<?= e(url('reports/hospital_analytics.php')) ?>">
        <span class="mini-label">Hospital Analytics</span>
        <span class="mini-value">Morbidity &amp; KPIs &rarr;</span>
    </a>
</section>
<?php endif; ?>

<!-- Charts & Recent Dispensing -->
<section class="chart-row">
    <div class="panel chart-panel">
        <div class="panel-head">
            <h2 class="panel-title">Dispensing Revenue vs Expenses</h2>
            <span class="panel-sub">Last 12 months</span>
        </div>
        <div class="chart-wrap">
            <canvas id="chartMonthlySales" height="120"></canvas>
            <p class="chart-empty" data-chart-empty hidden>No dispensing revenue data yet.</p>
        </div>
    </div>
    <div class="panel chart-panel">
        <div class="panel-head">
            <h2 class="panel-title">Top Dispensed Medicines</h2>
            <span class="panel-sub">By quantity</span>
        </div>
        <div class="chart-wrap">
            <canvas id="chartTopProducts" height="120"></canvas>
            <p class="chart-empty" data-chart-empty hidden>No dispensed medicine data yet.</p>
        </div>
    </div>
</section>

<!-- Recent Dispensing Receipts -->
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('invoice') ?> Recent Dispensing Receipts &amp; Invoices</h2>
        <a class="panel-link" href="<?= e(url('invoices/index.php')) ?>">View all</a>
    </div>
    <?php if ($recentSales): ?>
        <ul class="feed">
            <?php foreach ($recentSales as $inv): ?>
                <li class="feed-item">
                    <div class="feed-main">
                        <a class="feed-title" href="<?= e(url('invoices/view.php?id=' . (int) $inv['invoice_id'])) ?>">
                            <?= e($inv['invoice_number']) ?> &middot; <?= e($inv['patient_name'] ?: $inv['customer']) ?>
                        </a>
                        <span class="feed-sub">
                            <?= e(fmt_date($inv['issue_date'])) ?>
                            <?= !empty($inv['prescriber']) ? ' · Prescribed by ' . e($inv['prescriber']) : '' ?>
                        </span>
                    </div>
                    <div class="feed-meta">
                        <span class="feed-amount"><?= e(money($inv['total_amount'])) ?></span>
                        <a class="btn btn-ghost btn-sm" target="_blank" rel="noopener"
                           href="<?= e(url('invoices/receipt.php?id=' . (int) $inv['invoice_id'])) ?>">Receipt</a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="feed-empty">No dispensing receipts recorded yet. Open the <a class="panel-link" href="<?= e(url('counter/index.php')) ?>">Dispensing Counter</a> to serve your first patient.</p>
    <?php endif; ?>
</section>

<?php
$chartLocal = PUBLIC_PATH . '/assets/vendor/chart.umd.min.js';
$chartSri   = trim((string) env('CHART_JS_SRI', ''));
?>
<?php if (is_file($chartLocal)): ?>
    <script src="<?= e(asset('assets/vendor/chart.umd.min.js')) ?>" defer></script>
<?php else: ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"
            <?= $chartSri !== '' ? 'integrity="' . e($chartSri) . '" crossorigin="anonymous"' : '' ?>
            referrerpolicy="no-referrer" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
