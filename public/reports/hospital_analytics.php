<?php

/**
 * ============================================================
 *  Hospital & Clinical Operations Analytics
 * ------------------------------------------------------------
 *  Executive hospital scorecard for a chosen period:
 *    - Outpatient, Inpatient, Emergency & Pharmacy visit volumes
 *    - Inpatient ward occupancy, admissions, discharges & ALOS
 *    - Top ICD-10 morbidity / disease surveillance (MOH-ready)
 *    - Laboratory & diagnostics throughput, TAT & critical alerts
 *    - Insurance / SHA claims performance by payer
 *    - Clinical revenue mix (dispensing, lab, ward, consults)
 *    - Multi-sheet Excel export & clean print view.
 * ============================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/reports.php';
require_once __DIR__ . '/../../includes/export.php';
require_once __DIR__ . '/../../includes/icons.php';
require_once __DIR__ . '/../../includes/visits.php';
require_once __DIR__ . '/../../includes/wards.php';
require_once __DIR__ . '/../../includes/lab.php';
require_once __DIR__ . '/../../includes/claims.php';

require_role(ROLE_MANAGER);

['from' => $from, 'to' => $to] = report_period($_GET);
$today = date('Y-m-d');
$periodLabel = report_period_label($from, $to);

/* ── 1. Clinical Visits Summary ───────────────────────────── */
$visitStats = table_exists('visits') ? (db_one(
    "SELECT COUNT(*) AS total,
            COUNT(*) FILTER (WHERE visit_type = 'outpatient') AS outpatient,
            COUNT(*) FILTER (WHERE visit_type = 'emergency')  AS emergency,
            COUNT(*) FILTER (WHERE visit_type = 'inpatient')  AS inpatient,
            COUNT(*) FILTER (WHERE visit_type = 'pharmacy')   AS pharmacy,
            COUNT(*) FILTER (WHERE triage_priority = 'emergency') AS triage_emergency,
            COUNT(*) FILTER (WHERE status = 'closed')         AS closed_count,
            COUNT(DISTINCT patient_id)                        AS unique_patients
       FROM visits
      WHERE started_at::date BETWEEN :from AND :to",
    [':from' => $from, ':to' => $to]
) ?: []) : [];

$newPatients = table_exists('patients') ? (int) db_value(
    "SELECT COUNT(*) FROM patients WHERE created_at::date BETWEEN :from AND :to",
    [':from' => $from, ':to' => $to]
) : 0;

/* ── 2. Ward Occupancy & Inpatient Utilization ────────────── */
$bedSummary = wards_occupancy_summary();
$wardRows = table_exists('wards') ? db_all(
    "SELECT w.ward_id, w.code, w.name, w.ward_type, w.daily_bed_rate,
            COUNT(DISTINCT b.bed_id) AS total_beds,
            COUNT(DISTINCT b.bed_id) FILTER (WHERE b.status = 'occupied') AS occupied_now,
            (SELECT COUNT(*) FROM admissions a
              WHERE a.ward_id = w.ward_id AND a.admitted_at::date BETWEEN :from1 AND :to1) AS admissions_period,
            (SELECT COUNT(*) FROM admissions a
              WHERE a.ward_id = w.ward_id AND a.discharged_at IS NOT NULL
                AND a.discharged_at::date BETWEEN :from2 AND :to2) AS discharges_period,
            (SELECT COALESCE(ROUND(AVG(
                GREATEST(1, CEIL(EXTRACT(EPOCH FROM (COALESCE(a.discharged_at, CURRENT_TIMESTAMP) - a.admitted_at)) / 86400.0))
             )::numeric, 1), 0)
               FROM admissions a
              WHERE a.ward_id = w.ward_id AND a.admitted_at::date BETWEEN :from3 AND :to3) AS avg_stay_days
       FROM wards w
       LEFT JOIN beds b ON b.ward_id = w.ward_id
      WHERE w.is_active
      GROUP BY w.ward_id
      ORDER BY w.name",
    [
        ':from1' => $from, ':to1' => $to,
        ':from2' => $from, ':to2' => $to,
        ':from3' => $from, ':to3' => $to,
    ]
) : [];

$ipdStats = table_exists('admissions') ? (db_one(
    "SELECT COUNT(*) AS admissions_period,
            COUNT(*) FILTER (WHERE status = 'discharged') AS discharged_period,
            COALESCE(ROUND(AVG(
                GREATEST(1, CEIL(EXTRACT(EPOCH FROM (COALESCE(discharged_at, CURRENT_TIMESTAMP) - admitted_at)) / 86400.0))
            )::numeric, 1), 0) AS alos_days
       FROM admissions
      WHERE admitted_at::date BETWEEN :from AND :to",
    [':from' => $from, ':to' => $to]
) ?: []) : [];

/* ── 3. Top Diagnoses / Disease Morbidity (ICD-10) ────────── */
$morbidity = table_exists('visit_diagnoses') ? db_all(
    "SELECT COALESCE(NULLIF(TRIM(vd.code), ''), 'UNSPEC') AS icd_code,
            vd.description,
            COUNT(*) AS cases,
            COUNT(*) FILTER (WHERE vd.is_primary) AS primary_cases
       FROM visit_diagnoses vd
       JOIN visits v ON v.visit_id = vd.visit_id
      WHERE v.started_at::date BETWEEN :from AND :to
      GROUP BY COALESCE(NULLIF(TRIM(vd.code), ''), 'UNSPEC'), vd.description
      ORDER BY cases DESC, vd.description ASC
      LIMIT 15",
    [':from' => $from, ':to' => $to]
) : [];
$totalDiagnoses = array_sum(array_map(static fn($r) => (int) $r['cases'], $morbidity));

/* ── 4. Laboratory & Diagnostics Analytics ────────────────── */
$labSummary = table_exists('lab_orders') ? (db_one(
    "SELECT COUNT(DISTINCT lo.order_id) AS total_orders,
            COUNT(DISTINCT lo.order_id) FILTER (WHERE lo.status = 'completed') AS completed_orders,
            COUNT(DISTINCT lo.order_id) FILTER (WHERE lo.priority = 'stat') AS stat_orders,
            COUNT(li.order_item_id) AS total_tests,
            COUNT(li.order_item_id) FILTER (WHERE li.abnormal_flag IN ('high', 'low')) AS abnormal_tests,
            COUNT(li.order_item_id) FILTER (WHERE li.abnormal_flag = 'critical') AS critical_tests,
            COALESCE(SUM(li.price), 0) AS lab_billed
       FROM lab_orders lo
       LEFT JOIN lab_order_items li ON li.order_id = lo.order_id
      WHERE lo.status <> 'cancelled'
        AND lo.ordered_at::date BETWEEN :from AND :to",
    [':from' => $from, ':to' => $to]
) ?: []) : [];

$topLabTests = table_exists('lab_order_items') ? db_all(
    "SELECT li.test_name,
            COUNT(*) AS test_count,
            COUNT(*) FILTER (WHERE li.abnormal_flag IN ('high', 'low')) AS abnormal_count,
            COUNT(*) FILTER (WHERE li.abnormal_flag = 'critical') AS critical_count,
            COALESCE(SUM(li.price), 0) AS revenue
       FROM lab_order_items li
       JOIN lab_orders lo ON lo.order_id = li.order_id
      WHERE lo.status <> 'cancelled'
        AND lo.ordered_at::date BETWEEN :from AND :to
      GROUP BY li.test_name
      ORDER BY test_count DESC, revenue DESC
      LIMIT 12",
    [':from' => $from, ':to' => $to]
) : [];

/* ── 5. Insurance & SHA Claims by Payer ───────────────────── */
$insByPayer = table_exists('insurance_claims') ? db_all(
    "SELECT ip.name AS provider_name, ip.provider_type,
            COUNT(ic.claim_id) AS claim_count,
            COALESCE(SUM(ic.claimed_amount), 0) AS total_claimed,
            COALESCE(SUM(COALESCE(ic.approved_amount, 0)) FILTER (WHERE ic.status IN ('approved','partially_approved','paid')), 0) AS total_approved,
            COALESCE(SUM(COALESCE(ic.approved_amount, ic.claimed_amount)) FILTER (WHERE ic.status = 'paid'), 0) AS total_paid,
            COALESCE(SUM(ic.claimed_amount) FILTER (WHERE ic.status = 'rejected'), 0) AS total_rejected
       FROM insurance_providers ip
       JOIN insurance_claims ic ON ic.provider_id = ip.provider_id
      WHERE ic.service_date BETWEEN :from AND :to
      GROUP BY ip.provider_id, ip.name, ip.provider_type
      ORDER BY total_claimed DESC",
    [':from' => $from, ':to' => $to]
) : [];

$claimsClaimed  = array_sum(array_map(static fn($r) => (float) $r['total_claimed'], $insByPayer));
$claimsApproved = array_sum(array_map(static fn($r) => (float) $r['total_approved'], $insByPayer));
$claimsPaid     = array_sum(array_map(static fn($r) => (float) $r['total_paid'], $insByPayer));
$approvalRate   = $claimsClaimed > 0.005 ? round(($claimsApproved / $claimsClaimed) * 100, 1) : 0.0;

/* ── 6. Clinical Revenue Streams Mix ──────────────────────── */
$chargeStreams = table_exists('visit_charges') ? db_all(
    "SELECT charge_type,
            COUNT(*) AS line_count,
            COALESCE(SUM(amount), 0) AS total_amount,
            COALESCE(SUM(amount) FILTER (WHERE invoice_id IS NOT NULL), 0) AS invoiced_amount,
            COALESCE(SUM(amount) FILTER (WHERE invoice_id IS NULL), 0) AS unbilled_amount
       FROM visit_charges
      WHERE recorded_at::date BETWEEN :from AND :to
      GROUP BY charge_type
      ORDER BY total_amount DESC",
    [':from' => $from, ':to' => $to]
) : [];

$plPeriod = report_profit_and_loss($from, $to);
$totalVisitsCount = (int) ($visitStats['total'] ?? 0);
$totalLabOrders   = (int) ($labSummary['total_orders'] ?? 0);
$labCompletionPct = $totalLabOrders > 0
    ? round(((int) ($labSummary['completed_orders'] ?? 0) / $totalLabOrders) * 100, 1)
    : 0.0;

/* ── Excel Export ─────────────────────────────────────────── */
if (wants_export()) {
    $sheets = [
        [
            'name'  => 'Executive Summary',
            'title' => 'Hospital Clinical Analytics — ' . $periodLabel,
            'meta'  => export_meta([
                'Period'            => $periodLabel,
                'Total Visits'      => (string) $totalVisitsCount,
                'Unique Patients'   => (string) (int) ($visitStats['unique_patients'] ?? 0),
                'New Registrations' => (string) $newPatients,
                'Bed Occupancy Now' => num($bedSummary['occupancy_pct'], 1) . '%',
                'Net Revenue'       => money($plPeriod['revenue']['net']),
            ]),
            'columns' => [
                ['label' => 'Metric', 'key' => 'metric'],
                ['label' => 'Value',  'key' => 'val'],
            ],
            'rows' => [
                ['metric' => 'Total Clinical Visits',        'val' => $totalVisitsCount],
                ['metric' => 'Outpatient Visits',            'val' => (int) ($visitStats['outpatient'] ?? 0)],
                ['metric' => 'Emergency Visits',             'val' => (int) ($visitStats['emergency'] ?? 0)],
                ['metric' => 'Inpatient Visits',             'val' => (int) ($visitStats['inpatient'] ?? 0)],
                ['metric' => 'Pharmacy Consults',            'val' => (int) ($visitStats['pharmacy'] ?? 0)],
                ['metric' => 'Inpatient Admissions (Period)','val' => (int) ($ipdStats['admissions_period'] ?? 0)],
                ['metric' => 'Average Length of Stay (Days)','val' => (float) ($ipdStats['alos_days'] ?? 0)],
                ['metric' => 'Lab Orders Placed',            'val' => $totalLabOrders],
                ['metric' => 'Lab Completion Rate (%)',      'val' => $labCompletionPct],
                ['metric' => 'Critical Lab Results',         'val' => (int) ($labSummary['critical_tests'] ?? 0)],
                ['metric' => 'Insurance/SHA Claims Value',   'val' => round($claimsClaimed, 2)],
                ['metric' => 'Insurance/SHA Paid Value',     'val' => round($claimsPaid, 2)],
                ['metric' => 'Net Hospital & Pharmacy Sales','val' => round((float) $plPeriod['revenue']['net'], 2)],
            ],
        ],
        [
            'name'    => 'Morbidity ICD-10',
            'title'   => 'Top Diagnoses — ' . $periodLabel,
            'columns' => [
                ['label' => 'ICD-10 Code',   'key' => 'icd_code'],
                ['label' => 'Diagnosis',     'key' => 'description'],
                ['label' => 'Cases',         'key' => 'cases', 'type' => 'int'],
                ['label' => 'Primary Cases', 'key' => 'primary_cases', 'type' => 'int'],
            ],
            'rows' => $morbidity,
        ],
        [
            'name'    => 'Ward Utilization',
            'title'   => 'Ward Utilization — ' . $periodLabel,
            'columns' => [
                ['label' => 'Ward',        'key' => 'name'],
                ['label' => 'Type',        'key' => 'ward_type'],
                ['label' => 'Beds',        'key' => 'total_beds', 'type' => 'int'],
                ['label' => 'Occupied Now','key' => 'occupied_now', 'type' => 'int'],
                ['label' => 'Admissions',  'key' => 'admissions_period', 'type' => 'int'],
                ['label' => 'Discharges',  'key' => 'discharges_period', 'type' => 'int'],
                ['label' => 'Avg Stay (d)','key' => 'avg_stay_days', 'type' => 'num'],
                ['label' => 'Daily Rate',  'key' => 'daily_bed_rate', 'type' => 'money'],
            ],
            'rows' => $wardRows,
        ],
        [
            'name'    => 'Insurance Claims',
            'title'   => 'Insurance & SHA Claims by Payer — ' . $periodLabel,
            'columns' => [
                ['label' => 'Provider', 'key' => 'provider_name'],
                ['label' => 'Claims',   'key' => 'claim_count', 'type' => 'int'],
                ['label' => 'Claimed',  'key' => 'total_claimed', 'type' => 'money'],
                ['label' => 'Approved', 'key' => 'total_approved', 'type' => 'money'],
                ['label' => 'Paid',     'key' => 'total_paid', 'type' => 'money'],
                ['label' => 'Rejected', 'key' => 'total_rejected', 'type' => 'money'],
            ],
            'rows' => $insByPayer,
        ],
    ];
    export_deliver(export_filename('hospital-analytics-' . $from . '-to-' . $to), $sheets);
}

$pageTitle    = 'Hospital Analytics';
$pageSubtitle = 'Clinical throughput, ward occupancy, ICD-10 morbidity, lab & SHA performance — ' . $periodLabel;
$pageStyles   = ['forms.css', 'dashboard.css', 'finance.css'];
$breadcrumbs  = [
    ['label' => 'Reports', 'href' => 'reports/index.php'],
    ['label' => 'Hospital Analytics'],
];
require __DIR__ . '/../../includes/header.php';
$q = ['from' => $from, 'to' => $to];
?>

<!-- Period Filter -->
<form class="filter-bar no-print" method="GET" action="<?= e(url('reports/hospital_analytics.php')) ?>">
    <div class="filter-row filter-row--fields">
        <label class="filter-field">
            <span class="filter-label">From</span>
            <input type="date" name="from" value="<?= e($from) ?>" class="form-control">
        </label>
        <label class="filter-field">
            <span class="filter-label">To</span>
            <input type="date" name="to" value="<?= e($to) ?>" class="form-control">
        </label>
        <div class="filter-actions">
            <button type="submit" class="btn btn-primary"><?= icon('search') ?> Apply</button>
            <a class="btn btn-ghost" href="<?= e(url('reports/hospital_analytics.php?from=' . date('Y-m-01') . '&to=' . $today)) ?>">This month</a>
            <a class="btn btn-ghost" href="<?= e(url('reports/hospital_analytics.php?from=' . date('Y-01-01') . '&to=' . $today)) ?>">Year to date</a>
            <a class="btn btn-ghost" href="<?= e(url('reports/hospital_analytics.php?' . http_build_query($q + ['export' => 'xlsx']))) ?>">
                <?= icon('download') ?> Excel
            </a>
            <button type="button" class="btn btn-ghost" data-print><?= icon('printer') ?> Print</button>
            <a class="btn btn-ghost" href="<?= e(url('reports/index.php?' . http_build_query($q))) ?>">All reports</a>
        </div>
    </div>
</form>

<!-- Executive Hospital KPIs -->
<section class="stat-grid">
    <div class="stat-card stat-card--primary">
        <div class="stat-ic"><?= icon('stethoscope') ?></div>
        <div class="stat-body">
            <span class="stat-label">Clinical Encounters</span>
            <span class="stat-value"><?= e(num($totalVisitsCount)) ?></span>
            <span class="stat-sub">
                <?= (int) ($visitStats['outpatient'] ?? 0) ?> OPD &middot;
                <?= (int) ($visitStats['emergency'] ?? 0) ?> ER &middot;
                <?= (int) ($visitStats['inpatient'] ?? 0) ?> IPD &middot;
                +<?= $newPatients ?> new patients
            </span>
        </div>
    </div>
    <div class="stat-card stat-card--blue">
        <div class="stat-ic"><?= icon('bed') ?></div>
        <div class="stat-body">
            <span class="stat-label">Bed Occupancy (Live)</span>
            <span class="stat-value"><?= e(num($bedSummary['occupancy_pct'], 1)) ?>%</span>
            <span class="stat-sub">
                <?= (int) $bedSummary['occupied'] ?>/<?= (int) $bedSummary['total_beds'] ?> beds &middot;
                ALOS <?= e(num($ipdStats['alos_days'] ?? 0, 1)) ?> days
            </span>
        </div>
    </div>
    <div class="stat-card <?= (int) ($labSummary['critical_tests'] ?? 0) > 0 ? 'stat-card--red' : 'stat-card--green' ?>">
        <div class="stat-ic"><?= icon('flask') ?></div>
        <div class="stat-body">
            <span class="stat-label">Lab &amp; Diagnostics</span>
            <span class="stat-value"><?= e(num($labSummary['total_tests'] ?? 0)) ?> tests</span>
            <span class="stat-sub">
                <?= e(num($labCompletionPct, 0)) ?>% completed &middot;
                <?= (int) ($labSummary['critical_tests'] ?? 0) ?> critical flags
            </span>
        </div>
    </div>
    <div class="stat-card stat-card--gold">
        <div class="stat-ic"><?= icon('shield') ?></div>
        <div class="stat-body">
            <span class="stat-label">Insurance / SHA Claims</span>
            <span class="stat-value"><?= e(money($claimsClaimed)) ?></span>
            <span class="stat-sub">
                <?= e(num($approvalRate, 1)) ?>% approved &middot; <?= e(money($claimsPaid)) ?> settled
            </span>
        </div>
    </div>
</section>

<!-- Two-Column Row: Morbidity Surveillance + Clinical Revenue Streams -->
<div class="clinical-grid-2">
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('heart-pulse') ?> Top Diagnoses &amp; Morbidity (ICD-10)</h2>
            <span class="panel-sub"><?= num($totalDiagnoses) ?> coded cases in period</span>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Diagnosis / Condition</th>
                        <th class="col-num">Cases</th>
                        <th class="col-num">Share</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$morbidity): ?>
                        <tr><td colspan="4" class="table-empty">No coded diagnoses recorded in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($morbidity as $m):
                            $pct = $totalDiagnoses > 0 ? round(((int) $m['cases'] / $totalDiagnoses) * 100, 1) : 0;
                        ?>
                            <tr>
                                <td><span class="badge badge--info"><?= e($m['icd_code']) ?></span></td>
                                <td><strong><?= e($m['description']) ?></strong></td>
                                <td class="col-num"><?= (int) $m['cases'] ?></td>
                                <td class="col-num"><?= e(num($pct, 1)) ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('money') ?> Clinical Service Revenue Streams</h2>
            <span class="panel-sub">Net invoiced total: <?= e(money($plPeriod['revenue']['net'])) ?></span>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Service Department</th>
                        <th class="col-num">Lines</th>
                        <th class="col-num">Billed</th>
                        <th class="col-num">Unbilled</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$chargeStreams): ?>
                        <tr><td colspan="4" class="table-empty">No clinical visit charges recorded in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($chargeStreams as $cs): ?>
                            <tr>
                                <td><strong><?= e(VISIT_CHARGE_TYPES[$cs['charge_type']] ?? ucfirst((string) $cs['charge_type'])) ?></strong></td>
                                <td class="col-num"><?= (int) $cs['line_count'] ?></td>
                                <td class="col-num"><?= e(money($cs['invoiced_amount'])) ?></td>
                                <td class="col-num <?= (float) $cs['unbilled_amount'] > 0.005 ? 'cell-danger' : 'cell-muted' ?>">
                                    <?= e(money($cs['unbilled_amount'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<!-- Ward Utilization Table -->
<section class="panel">
    <div class="panel-head">
        <h2 class="panel-title"><?= icon('bed') ?> Inpatient Ward Utilization &amp; Length of Stay</h2>
        <a class="panel-link no-print" href="<?= e(url('wards/index.php')) ?>">Open Bed Board &rarr;</a>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Ward</th>
                    <th>Type</th>
                    <th class="col-num">Total Beds</th>
                    <th class="col-num">Occupied Now</th>
                    <th class="col-num">Admissions</th>
                    <th class="col-num">Discharges</th>
                    <th class="col-num">Avg Stay</th>
                    <th class="col-num">Daily Rate</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$wardRows): ?>
                    <tr><td colspan="8" class="table-empty">No active wards configured.</td></tr>
                <?php else: ?>
                    <?php foreach ($wardRows as $w):
                        $occPct = (int) $w['total_beds'] > 0 ? round(((int) $w['occupied_now'] / (int) $w['total_beds']) * 100) : 0;
                    ?>
                        <tr>
                            <td><strong><?= e($w['name']) ?></strong> <span class="cell-muted">(<?= e($w['code']) ?>)</span></td>
                            <td><span class="badge badge--info"><?= e(WARD_TYPES[$w['ward_type']] ?? $w['ward_type']) ?></span></td>
                            <td class="col-num"><?= (int) $w['total_beds'] ?></td>
                            <td class="col-num">
                                <?= (int) $w['occupied_now'] ?>
                                <span class="cell-muted">(<?= $occPct ?>%)</span>
                            </td>
                            <td class="col-num"><?= (int) $w['admissions_period'] ?></td>
                            <td class="col-num"><?= (int) $w['discharges_period'] ?></td>
                            <td class="col-num"><?= e(num($w['avg_stay_days'], 1)) ?> d</td>
                            <td class="col-num"><?= e(money($w['daily_bed_rate'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Two-Column Row: Top Lab Tests + Insurance & SHA Breakdown -->
<div class="clinical-grid-2">
    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('flask') ?> Top Laboratory &amp; Imaging Tests</h2>
            <a class="panel-link no-print" href="<?= e(url('lab/index.php')) ?>">Open Lab Queue &rarr;</a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Test Name</th>
                        <th class="col-num">Tests</th>
                        <th class="col-num">Abnormal</th>
                        <th class="col-num">Critical</th>
                        <th class="col-num">Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$topLabTests): ?>
                        <tr><td colspan="5" class="table-empty">No laboratory tests ordered in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($topLabTests as $t): ?>
                            <tr>
                                <td><strong><?= e($t['test_name']) ?></strong></td>
                                <td class="col-num"><?= (int) $t['test_count'] ?></td>
                                <td class="col-num"><?= (int) $t['abnormal_count'] ?></td>
                                <td class="col-num">
                                    <?php if ((int) $t['critical_count'] > 0): ?>
                                        <span class="badge badge--danger"><?= (int) $t['critical_count'] ?></span>
                                    <?php else: ?>
                                        0
                                    <?php endif; ?>
                                </td>
                                <td class="col-num"><?= e(money($t['revenue'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2 class="panel-title"><?= icon('shield') ?> Insurance &amp; SHA Claims by Payer</h2>
            <a class="panel-link no-print" href="<?= e(url('claims/index.php')) ?>">Manage Claims &rarr;</a>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Insurer / Scheme</th>
                        <th class="col-num">Claims</th>
                        <th class="col-num">Claimed</th>
                        <th class="col-num">Paid</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$insByPayer): ?>
                        <tr><td colspan="4" class="table-empty">No insurance or SHA claims filed in this period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($insByPayer as $ip): ?>
                            <tr>
                                <td>
                                    <strong><?= e($ip['provider_name']) ?></strong>
                                    <div class="cell-muted"><?= e(INSURER_TYPES[$ip['provider_type']] ?? $ip['provider_type']) ?></div>
                                </td>
                                <td class="col-num"><?= (int) $ip['claim_count'] ?></td>
                                <td class="col-num"><?= e(money($ip['total_claimed'])) ?></td>
                                <td class="col-num"><?= e(money($ip['total_paid'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
