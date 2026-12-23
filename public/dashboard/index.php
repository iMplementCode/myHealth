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

// Alerts & notifications (preloaded so the category bar can show the unread count)
$hasNotifications = function_exists('notifications_ready') && notifications_ready();
$dashNotes        = $hasNotifications ? notifications_list(5, false) : [];
$dashSummary      = $hasNotifications ? notifications_summary() : ['unread' => 0];
$unreadAlerts     = (int) ($dashSummary['unread'] ?? 0);

// Categorized Clinical & Pharmacy KPI Cards
$expiryCount = $c['expired_batches'] + $c['expiring_batches'];

$clinicalCards = [
    [
        'stethoscope', 'Active Visits / Triage', num($c['open_visits']),
        $c['emergency_visits'] > 0
            ? $c['emergency_visits'] . ' emergency · ' . $c['urgent_visits'] . ' urgent'
            : num($c['today_visits']) . ' visit' . ($c['today_visits'] === 1 ? '' : 's') . ' today',
        $c['emergency_visits'] > 0 ? 'red' : 'blue', 'visits/index.php?status=open',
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
];

$pharmacyCards = [
    [
        'pill', 'Today\'s Dispensing', money($s['today_sales']),
        num($c['today_dispenses']) . ' dispense' . ($c['today_dispenses'] === 1 ? '' : 's') . ' today',
        'primary', 'invoices/index.php?from=' . $today . '&to=' . $today,
    ],
    [
        'rx', 'Pending Prescriptions', num($c['pending_rx']),
        num($c['today_rx']) . ' issued today',
        $c['pending_rx'] > 0 ? 'gold' : 'green', 'prescriptions/index.php?status=active',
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
];

$claimsCard = [
    'shield', 'Insurance & SHA Claims', money($c['pending_claims_amount']),
    num($c['pending_claims']) . ' pending · ' . num($c['controlled_month']) . ' controlled dispenses',
    $c['pending_claims'] > 0 ? 'gold' : 'blue', 'claims/index.php',
];

// Category summary badges for the interactive filter bar
$clinicalActiveCount = (int) $c['open_visits'] + (int) $c['pending_labs'];
$clinicalUrgent      = ((int) $c['emergency_visits'] + (int) $c['stat_labs']) > 0;
$pharmacyAlertCount  = (int) $c['pending_rx'] + (int) $expiryCount + (int) $s['low_stock'] + (int) $s['out_of_stock'];
$pharmacyUrgent      = ((int) $s['out_of_stock'] + (int) $c['expired_batches']) > 0;
$financePendingCount = (int) $c['pending_claims'];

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

<!-- Interactive Category Filter Bar -->
<nav class="dash-cat-bar" aria-label="Dashboard categories">
    <div class="dash-cat-pills" role="tablist" aria-label="Filter dashboard sections">
        <button type="button" class="dash-cat-btn is-active" data-dash-filter="all" aria-pressed="true">
            <?= icon('grid', 'dash-cat-ic') ?>
            <span>All Categories</span>
        </button>
        <button type="button" class="dash-cat-btn dash-cat-btn--clinical" data-dash-filter="clinical" aria-pressed="false">
            <span class="dash-cat-dot" aria-hidden="true"></span>
            <span>Clinical &amp; Patient Care</span>
            <?php if ($clinicalActiveCount > 0): ?>
                <span class="dash-cat-badge<?= $clinicalUrgent ? ' is-alert' : '' ?>"><?= e(num($clinicalActiveCount)) ?></span>
            <?php endif; ?>
        </button>
        <button type="button" class="dash-cat-btn dash-cat-btn--pharmacy" data-dash-filter="pharmacy" aria-pressed="false">
            <span class="dash-cat-dot" aria-hidden="true"></span>
            <span>Pharmacy &amp; Inventory</span>
            <?php if ($pharmacyAlertCount > 0): ?>
                <span class="dash-cat-badge<?= $pharmacyUrgent ? ' is-alert' : '' ?>"><?= e(num($pharmacyAlertCount)) ?></span>
            <?php endif; ?>
        </button>
        <?php if ($hasNotifications): ?>
            <button type="button" class="dash-cat-btn dash-cat-btn--alerts" data-dash-filter="alerts" aria-pressed="false">
                <span class="dash-cat-dot" aria-hidden="true"></span>
                <span>Alerts</span>
                <?php if ($unreadAlerts > 0): ?>
                    <span class="dash-cat-badge is-alert"><?= e(num($unreadAlerts)) ?></span>
                <?php endif; ?>
            </button>
        <?php endif; ?>
        <button type="button" class="dash-cat-btn dash-cat-btn--finance" data-dash-filter="finance" aria-pressed="false">
            <span class="dash-cat-dot" aria-hidden="true"></span>
            <span>Finance &amp; Analytics</span>
            <?php if ($financePendingCount > 0): ?>
                <span class="dash-cat-badge"><?= e(num($financePendingCount)) ?></span>
            <?php endif; ?>
        </button>
    </div>
    <button type="button" class="dash-cat-toggle-all" data-dash-toggle-all aria-label="Collapse or expand all sections">
        Collapse all
    </button>
</nav>

<!-- ═══════════════════════════════════════════════════════════
     CATEGORY 1: CLINICAL & PATIENT CARE
     ═══════════════════════════════════════════════════════════ -->
<section class="dash-section dash-section--clinical" data-dash-cat="clinical">
    <header class="dash-section-head">
        <div class="dash-section-lead">
            <span class="dash-section-ic" aria-hidden="true"><?= icon('stethoscope') ?></span>
            <div>
                <h2 class="dash-section-title">Clinical &amp; Patient Care</h2>
                <p class="dash-section-sub">OPD triage queue, inpatient bed occupancy, lab orders &amp; today's schedule</p>
            </div>
        </div>
        <div class="dash-section-tools">
            <span class="dash-section-pill">
                <?= (int) $c['open_visits'] ?> active · <?= (int) $c['today_appointments'] ?> today
            </span>
            <button type="button" class="dash-collapse-btn" data-dash-collapse aria-expanded="true" aria-label="Toggle Clinical & Patient Care">
                <?= icon('chevron', 'dash-collapse-ic') ?>
            </button>
        </div>
    </header>

    <div class="dash-section-collapse">
        <div class="dash-section-body">
            <!-- Clinical KPI Cards -->
            <div class="stat-grid stat-grid--3">
                <?php foreach ($clinicalCards as [$ic, $label, $value, $sub, $tone, $href]): ?>
                    <a class="stat-card stat-card--<?= e($tone) ?>" href="<?= e(url($href)) ?>">
                        <div class="stat-ic"><?= icon($ic) ?></div>
                        <div class="stat-body">
                            <span class="stat-label"><?= e($label) ?></span>
                            <span class="stat-value"><?= e($value) ?></span>
                            <span class="stat-sub"><?= e($sub) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Clinical Queues -->
            <div class="activity-row">
                <!-- Active Visits / Triage Queue -->
                <div class="panel">
                    <div class="panel-head">
                        <h3 class="panel-title"><?= icon('stethoscope') ?> Active Visits &amp; Triage Queue</h3>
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

                <!-- Today's Appointments -->
                <div class="panel">
                    <div class="panel-head">
                        <h3 class="panel-title"><?= icon('calendar') ?> Today's Appointments</h3>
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
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════
     CATEGORY 2: PHARMACY & INVENTORY
     ═══════════════════════════════════════════════════════════ -->
<section class="dash-section dash-section--pharmacy" data-dash-cat="pharmacy">
    <header class="dash-section-head">
        <div class="dash-section-lead">
            <span class="dash-section-ic" aria-hidden="true"><?= icon('pill') ?></span>
            <div>
                <h2 class="dash-section-title">Pharmacy &amp; Inventory</h2>
                <p class="dash-section-sub">Counter dispensing, pending e-prescriptions, FEFO expiry watch &amp; shelf stock</p>
            </div>
        </div>
        <div class="dash-section-tools">
            <span class="dash-section-pill<?= $pharmacyUrgent ? ' is-alert' : '' ?>">
                <?= (int) $c['pending_rx'] ?> pending Rx · <?= e(num($s['low_stock'] + $s['out_of_stock'])) ?> stock alerts
            </span>
            <button type="button" class="dash-collapse-btn" data-dash-collapse aria-expanded="true" aria-label="Toggle Pharmacy & Inventory">
                <?= icon('chevron', 'dash-collapse-ic') ?>
            </button>
        </div>
    </header>

    <div class="dash-section-collapse">
        <div class="dash-section-body">
            <!-- Pharmacy KPI Cards -->
            <div class="stat-grid">
                <?php foreach ($pharmacyCards as [$ic, $label, $value, $sub, $tone, $href]): ?>
                    <a class="stat-card stat-card--<?= e($tone) ?>" href="<?= e(url($href)) ?>">
                        <div class="stat-ic"><?= icon($ic) ?></div>
                        <div class="stat-body">
                            <span class="stat-label"><?= e($label) ?></span>
                            <span class="stat-value"><?= e($value) ?></span>
                            <span class="stat-sub"><?= e($sub) ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Pharmacy Queues & Watchlists -->
            <div class="activity-row">
                <!-- Pending Prescriptions Queue -->
                <div class="panel">
                    <div class="panel-head">
                        <h3 class="panel-title"><?= icon('rx') ?> Pending Prescriptions</h3>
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
                        <h3 class="panel-title"><?= icon('clock') ?> Expiry Watchlist (Next 90 Days)</h3>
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
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════════
     CATEGORY 3: ALERTS & NOTIFICATIONS
     ═══════════════════════════════════════════════════════════ -->
<?php if ($hasNotifications): ?>
<section class="dash-section dash-section--alerts" data-dash-cat="alerts">
    <header class="dash-section-head">
        <div class="dash-section-lead">
            <span class="dash-section-ic" aria-hidden="true"><?= icon('bell') ?></span>
            <div>
                <h2 class="dash-section-title">Alerts &amp; Notifications</h2>
                <p class="dash-section-sub">Stockouts, expiring lots, overdue balances &amp; compliance flags requiring review</p>
            </div>
        </div>
        <div class="dash-section-tools">
            <span class="dash-section-pill<?= $unreadAlerts > 0 ? ' is-alert' : '' ?>">
                <?= $unreadAlerts > 0 ? $unreadAlerts . ' unread' : 'All clear' ?>
            </span>
            <button type="button" class="dash-collapse-btn" data-dash-collapse aria-expanded="true" aria-label="Toggle Alerts & Notifications">
                <?= icon('chevron', 'dash-collapse-ic') ?>
            </button>
        </div>
    </header>

    <div class="dash-section-collapse">
        <div class="dash-section-body">
            <div class="panel">
                <div class="panel-head">
                    <h3 class="panel-title">
                        <?= icon('bell') ?> Needs Attention
                        <?php if ($unreadAlerts): ?>
                            <span class="badge badge--pending"><?= $unreadAlerts ?> unread</span>
                        <?php endif; ?>
                    </h3>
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
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════
     CATEGORY 4: FINANCE, CLAIMS & ANALYTICS
     ═══════════════════════════════════════════════════════════ -->
<section class="dash-section dash-section--finance" data-dash-cat="finance">
    <header class="dash-section-head">
        <div class="dash-section-lead">
            <span class="dash-section-ic" aria-hidden="true"><?= icon('trend') ?></span>
            <div>
                <h2 class="dash-section-title">Finance, Claims &amp; Analytics</h2>
                <p class="dash-section-sub">Insurance &amp; SHA claims, IFRS statements, revenue trends &amp; dispensing receipts</p>
            </div>
        </div>
        <div class="dash-section-tools">
            <span class="dash-section-pill">
                <?= e(money($c['pending_claims_amount'])) ?> pending claims
            </span>
            <button type="button" class="dash-collapse-btn" data-dash-collapse aria-expanded="true" aria-label="Toggle Finance, Claims & Analytics">
                <?= icon('chevron', 'dash-collapse-ic') ?>
            </button>
        </div>
    </header>

    <div class="dash-section-collapse">
        <div class="dash-section-body">
            <!-- Featured Insurance & SHA Claims Banner Card -->
            <?php [$ic, $label, $value, $sub, $tone, $href] = $claimsCard; ?>
            <a class="stat-card stat-card--wide stat-card--<?= e($tone) ?>" href="<?= e(url($href)) ?>">
                <div class="stat-card-wide-left">
                    <div class="stat-ic"><?= icon($ic) ?></div>
                    <div class="stat-body">
                        <span class="stat-label"><?= e($label) ?></span>
                        <span class="stat-value"><?= e($value) ?></span>
                        <span class="stat-sub"><?= e($sub) ?></span>
                    </div>
                </div>
                <span class="stat-card-cta">Open claims queue &rarr;</span>
            </a>

            <?php if ($isMgr): ?>
                <!-- Financial & Stock Valuation Snapshot (Managers & Administrators) -->
                <div class="mini-grid">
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
                </div>
            <?php endif; ?>

            <!-- Charts -->
            <div class="chart-row">
                <div class="panel chart-panel">
                    <div class="panel-head">
                        <h3 class="panel-title">Dispensing Revenue vs Expenses</h3>
                        <span class="panel-sub">Last 12 months</span>
                    </div>
                    <div class="chart-wrap">
                        <canvas id="chartMonthlySales" height="120"></canvas>
                        <p class="chart-empty" data-chart-empty hidden>No dispensing revenue data yet.</p>
                    </div>
                </div>
                <div class="panel chart-panel">
                    <div class="panel-head">
                        <h3 class="panel-title">Top Dispensed Medicines</h3>
                        <span class="panel-sub">By quantity</span>
                    </div>
                    <div class="chart-wrap">
                        <canvas id="chartTopProducts" height="120"></canvas>
                        <p class="chart-empty" data-chart-empty hidden>No dispensed medicine data yet.</p>
                    </div>
                </div>
            </div>

            <!-- Recent Dispensing Receipts -->
            <div class="panel">
                <div class="panel-head">
                    <h3 class="panel-title"><?= icon('invoice') ?> Recent Dispensing Receipts &amp; Invoices</h3>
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
            </div>
        </div>
    </div>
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
