<?php

/**
 * ============================================================
 *  Application Entry Point & Public Landing Page
 * ------------------------------------------------------------
 *  Authenticated staff go straight to their role's landing
 *  page. Visitors without a session see the myHealth Hospital
 *  & Pharmacy OS overview, with an interactive clinical command
 *  preview and direct paths to sign in or request access.
 *
 *  All telemetry shown on this page is illustrative sample data.
 * ============================================================
 */

// Reachable without a session: the public entry and overview page.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/public_ui.php';

if (auth_check()) {
    redirect(default_landing_page());
}

$year = date('Y');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#040b0e">
    <meta name="description" content="myHealth — Modern Hospital & Pharmacy Operating System for OPD triage, IPD wards, clinical laboratory, FEFO batch dispensing, SHA claims and IFRS accounting.">
    <title><?= e(APP_NAME) ?> · Hospital &amp; Pharmacy Operating System</title>
    <?= public_favicon_tag() ?>
    <?= public_theme_bootstrap_script() ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/public.css')) ?>">
</head>

<body class="mh-public">

    <!-- Ambient drifting bio-aurora & subtle clinical dot-mesh -->
    <div class="mh-aurora" aria-hidden="true">
        <span class="mh-orb mh-orb--1"></span>
        <span class="mh-orb mh-orb--2"></span>
        <span class="mh-orb mh-orb--3"></span>
    </div>

    <!-- ══════════ Floating Glass Header ══════════ -->
    <div class="mh-header-wrap">
        <header class="mh-header" data-public-nav>
            <a href="<?= e(url('index.php')) ?>" aria-label="<?= e(APP_NAME) ?> home">
                <?= public_brand_mark('sm', 'Hospital & Pharmacy OS') ?>
            </a>

            <nav class="mh-nav-links" data-nav-menu aria-label="Primary">
                <a href="#modules" class="mh-nav-link">Clinical Suite</a>
                <a href="#journey" class="mh-nav-link">Care Journey</a>
                <a href="#security" class="mh-nav-link">Security</a>
                <a href="<?= e(url('signup.php')) ?>" class="mh-nav-link">Request access</a>
            </nav>

            <div class="mh-nav-right">
                <?= public_theme_toggle_btn() ?>
                <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary mh-btn--sm">
                    <span>Clinical Portal</span>
                    <?= public_icon('arrow-right', 'mh-ic mh-ic--xs mh-arrow-slide') ?>
                </a>
                <button type="button" class="mh-nav-toggle" data-nav-menu-toggle aria-label="Toggle navigation" aria-expanded="false">
                    <?= public_icon('menu') ?>
                </button>
            </div>
        </header>
    </div>

    <main>

        <!-- ══════════ Hero + Interactive Clinical Command Deck ══════════ -->
        <section class="mh-hero">
            <div class="mh-container">

                <div class="mh-hero-center">
                    <div class="mh-hero-badge mh-rise">
                        <span class="mh-live-dot" aria-hidden="true"></span>
                        <span>Hospital &amp; Pharmacy OS &middot; OPD &middot; IPD &middot; Lab &middot; FEFO &middot; IFRS</span>
                    </div>

                    <h1 class="mh-hero-title mh-rise mh-rise-1">
                        Care that flows without<br>
                        a single <span class="mh-gradient-word">broken handoff.</span>
                    </h1>

                    <p class="mh-hero-lead mh-rise mh-rise-2">
                        From first triage vitals and inpatient ward rounds to verified lab reports,
                        oldest-expiry FEFO dispensing, SHA claims and IFRS financial statements —
                        <strong><?= e(APP_NAME) ?></strong> runs your entire facility on one living patient chart.
                    </p>

                    <div class="mh-hero-cta-row mh-rise mh-rise-3">
                        <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary">
                            <span>Sign in to Clinical Portal</span>
                            <?= public_icon('arrow-right', 'mh-ic mh-ic--sm mh-arrow-slide') ?>
                        </a>
                        <a href="#modules" class="mh-btn mh-btn--glass">
                            <span>Explore Modules</span>
                        </a>
                    </div>

                    <ul class="mh-hero-pills mh-rise mh-rise-4">
                        <li><?= public_icon('check', 'mh-ic mh-ic--xs') ?> Allergy alerts at counter &amp; bedside</li>
                        <li><?= public_icon('check', 'mh-ic mh-ic--xs') ?> Expired stock hard-blocked by FEFO</li>
                        <li><?= public_icon('check', 'mh-ic mh-ic--xs') ?> Real-time SHA &amp; General Ledger posting</li>
                    </ul>
                </div>

                <!-- Interactive 4-Lens Hospital Command Stage -->
                <div class="mh-command-deck mh-rise mh-rise-4" data-command-deck>
                    <div class="mh-deck-chrome">
                        <div class="mh-deck-tabs" role="tablist" aria-label="Interactive hospital module previews">
                            <button type="button" class="mh-deck-tab is-active" data-deck-tab="triage" role="tab" aria-selected="true">
                                <?= public_icon('heart-pulse', 'mh-ic mh-ic--xs') ?>
                                <span>01 &middot; Triage &amp; OPD</span>
                            </button>
                            <button type="button" class="mh-deck-tab" data-deck-tab="wards" role="tab" aria-selected="false">
                                <?= public_icon('bed', 'mh-ic mh-ic--xs') ?>
                                <span>02 &middot; Wards &amp; IPD</span>
                            </button>
                            <button type="button" class="mh-deck-tab" data-deck-tab="pharmacy" role="tab" aria-selected="false">
                                <?= public_icon('batches', 'mh-ic mh-ic--xs') ?>
                                <span>03 &middot; FEFO Pharmacy</span>
                            </button>
                            <button type="button" class="mh-deck-tab" data-deck-tab="finance" role="tab" aria-selected="false">
                                <?= public_icon('ledger', 'mh-ic mh-ic--xs') ?>
                                <span>04 &middot; Lab, SHA &amp; IFRS</span>
                            </button>
                        </div>
                        <span class="mh-deck-live-pill">
                            <span class="mh-live-dot" aria-hidden="true"></span>
                            <span>Interactive shift preview</span>
                        </span>
                    </div>

                    <div class="mh-deck-panels">

                        <!-- Lens 1: Triage & OPD -->
                        <div class="mh-deck-panel is-active" data-deck-panel="triage" role="tabpanel">
                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Active Triage &amp; Telemetry</span>
                                    <span class="mh-subcard-meta">OPD Room 04 &middot; Dr. W. Kamau</span>
                                </div>

                                <div class="mh-patient-banner">
                                    <div class="mh-patient-id">
                                        <span class="mh-patient-avatar">AW</span>
                                        <div>
                                            <strong>Amina Wanjiku</strong>
                                            <span>PT-01842 &middot; 34F &middot; National ID &amp; SHA Verified</span>
                                        </div>
                                    </div>
                                    <span class="mh-allergy-alert">
                                        <?= public_icon('alert', 'mh-ic mh-ic--xs') ?> Allergy: Sulfa
                                    </span>
                                </div>

                                <?= public_ecg_wave_svg('heroEcg', 'mh-ecg-svg') ?>

                                <div class="mh-vitals-strip">
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">Heart Rate</span>
                                        <strong class="mh-vital-val">72 <small>bpm</small></strong>
                                    </div>
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">SpO<sub>2</sub></span>
                                        <strong class="mh-vital-val mh-vital-val--ok">98<small>%</small></strong>
                                    </div>
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">BP (mmHg)</span>
                                        <strong class="mh-vital-val">118/76</strong>
                                    </div>
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">Temp</span>
                                        <strong class="mh-vital-val">36.8<small>&deg;C</small></strong>
                                    </div>
                                </div>
                            </div>

                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Live OPD &amp; Appointments Queue</span>
                                    <span class="mh-subcard-meta">14 waiting</span>
                                </div>
                                <ul class="mh-queue-list">
                                    <li>
                                        <div>
                                            <strong>D. Ochieng &middot; PT-01845</strong>
                                            <span>Paediatrics (Guardian ID linked) &middot; Fever 38.9&deg;C</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--rose">Priority</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>A. Wanjiku &middot; PT-01842</strong>
                                            <span>General Consultation &middot; CBC ordered</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--teal">In Room</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>J. Mutua &middot; PT-01799</strong>
                                            <span>Hypertension review &middot; Repeat Rx queued</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--sky">Lab Ready</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>M. Chebet &middot; PT-01851</strong>
                                            <span>Antenatal clinic &middot; 10:30 appointment</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--amber">Checked In</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Lens 2: Wards & IPD -->
                        <div class="mh-deck-panel" data-deck-panel="wards" role="tabpanel">
                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Live Ward &amp; Bed Census</span>
                                    <span class="mh-subcard-meta">18 / 22 Occupied (82%)</span>
                                </div>
                                <div class="mh-bed-matrix mh-bed-matrix--wide" aria-label="Sample ward bed grid">
                                    <span class="mh-bed is-occ">G-01</span>
                                    <span class="mh-bed is-occ">G-02</span>
                                    <span class="mh-bed is-occ">G-03</span>
                                    <span class="mh-bed is-free">G-04</span>
                                    <span class="mh-bed is-occ">G-05</span>
                                    <span class="mh-bed is-occ">G-06</span>
                                    <span class="mh-bed is-occ">M-01</span>
                                    <span class="mh-bed is-occ">M-02</span>
                                    <span class="mh-bed is-free">M-03</span>
                                    <span class="mh-bed is-occ">M-04</span>
                                    <span class="mh-bed is-occ">P-01</span>
                                    <span class="mh-bed is-prep">P-02</span>
                                    <span class="mh-bed is-occ">P-03</span>
                                    <span class="mh-bed is-occ">P-04</span>
                                    <span class="mh-bed is-occ">H-01</span>
                                    <span class="mh-bed is-occ">H-02</span>
                                    <span class="mh-bed is-free">H-03</span>
                                    <span class="mh-bed is-free">H-04</span>
                                </div>
                                <div class="mh-bed-legend">
                                    <span><i class="mh-dot-sm mh-dot-sm--teal"></i>Occupied (14)</span>
                                    <span><i class="mh-dot-sm mh-dot-sm--amber"></i>Discharge prep (1)</span>
                                    <span><i class="mh-dot-sm mh-dot-sm--free"></i>Ready for admission (4)</span>
                                </div>
                            </div>

                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Active IPD Admissions</span>
                                    <span class="mh-subcard-meta">Ward rounds</span>
                                </div>
                                <ul class="mh-queue-list">
                                    <li>
                                        <div>
                                            <strong>Bed G-02 &middot; P. Njoroge</strong>
                                            <span>Day 2 &middot; Post-op monitoring &middot; IV Ceftriaxone</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--teal">Stable</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>Bed M-01 &middot; F. Achieng</strong>
                                            <span>Maternity &middot; SHA Inpatient pre-auth approved</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--sky">SHA Active</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>Bed P-02 &middot; Baby K. Kiprop</strong>
                                            <span>Paediatrics &middot; Discharge summary &amp; bill ready</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--amber">Discharging</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Lens 3: FEFO Pharmacy -->
                        <div class="mh-deck-panel" data-deck-panel="pharmacy" role="tabpanel">
                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">FEFO Batch Allocation &amp; Cold Chain</span>
                                    <span class="mh-subcard-meta">Oldest expiry first</span>
                                </div>
                                <div class="mh-fefo-list">
                                    <div class="mh-fefo-row is-pick">
                                        <div>
                                            <strong>Amoxicillin 500mg capsule</strong>
                                            <span>Lot AMX-24B &middot; Exp Oct 2027 &middot; 48 packs dispensable</span>
                                        </div>
                                        <span class="mh-fefo-tag mh-fefo-tag--pick">FEFO Next</span>
                                    </div>
                                    <div class="mh-fefo-row">
                                        <div>
                                            <strong>Insulin Glargine 100 IU/mL</strong>
                                            <span>Lot INS-08C &middot; Storage: 2–8&deg;C Refrigerated (4.2&deg;C)</span>
                                        </div>
                                        <span class="mh-fefo-tag mh-fefo-tag--cold">Cold Chain OK</span>
                                    </div>
                                    <div class="mh-fefo-row">
                                        <div>
                                            <strong>Morphine Sulfate 10mg (Controlled)</strong>
                                            <span>Lot MRP-04D &middot; Prescriber &amp; register log enforced</span>
                                        </div>
                                        <span class="mh-fefo-tag mh-fefo-tag--pick">Logged</span>
                                    </div>
                                    <div class="mh-fefo-row is-blocked">
                                        <div>
                                            <strong>Paracetamol 500mg tablet</strong>
                                            <span>Lot PCM-11A &middot; Expired &middot; Auto-excluded from counter</span>
                                        </div>
                                        <span class="mh-fefo-tag mh-fefo-tag--block">Blocked</span>
                                    </div>
                                </div>
                            </div>

                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Dispensary Safety &amp; Till Position</span>
                                    <span class="mh-subcard-meta">Main Counter</span>
                                </div>
                                <div class="mh-vitals-strip">
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">Stock Value</span>
                                        <strong class="mh-vital-val">5.18<small>M</small></strong>
                                    </div>
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">Active Lots</span>
                                        <strong class="mh-vital-val">142</strong>
                                    </div>
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">Expiring &lt;30d</span>
                                        <strong class="mh-vital-val">3</strong>
                                    </div>
                                    <div class="mh-vital-tile">
                                        <span class="mh-vital-lbl">Expired Sold</span>
                                        <strong class="mh-vital-val mh-vital-val--ok">0</strong>
                                    </div>
                                </div>
                                <ul class="mh-queue-list">
                                    <li>
                                        <div>
                                            <strong>Generic &amp; Brand Search</strong>
                                            <span>Searching Panadol, Hedex or Paracetamol maps cleanly</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--teal">Live</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>Row-Locked Multi-Till Safety</strong>
                                            <span>Concurrent tills can never double-dispense the last box</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--sky">Atomic</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Lens 4: Lab, SHA & IFRS -->
                        <div class="mh-deck-panel" data-deck-panel="finance" role="tabpanel">
                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Clinical Revenue &amp; SHA Claims Trend</span>
                                    <span class="mh-subcard-meta">Jul – Dec &middot; KES</span>
                                </div>
                                <?= public_clinical_spline_svg('heroSpline') ?>
                            </div>

                            <div class="mh-subcard">
                                <div class="mh-subcard-head">
                                    <span class="mh-subcard-title">Lab Turnaround &amp; IFRS Statements</span>
                                    <span class="mh-subcard-meta">Real-time ledger</span>
                                </div>
                                <ul class="mh-queue-list">
                                    <li>
                                        <div>
                                            <strong>Complete Blood Count (CBC)</strong>
                                            <span>LAB-302 &middot; A4 clinical report signed &amp; attached</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--teal">Verified</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>SHA &amp; Insurance Claims</strong>
                                            <span>Batched against encounter invoices &middot; 94% settled</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--sky">Reconciled</span>
                                    </li>
                                    <li>
                                        <div>
                                            <strong>Trial Balance &amp; Balance Sheet</strong>
                                            <span>Double-entry journal posted automatically per sale</span>
                                        </div>
                                        <span class="mh-tag-pill mh-tag-pill--teal">Balanced</span>
                                    </li>
                                </ul>
                            </div>
                        </div>

                    </div>

                    <div class="mh-deck-foot">
                        <span>Click any module tab above to inspect live workflow previews.</span>
                        <em>Sample figures shown for illustration.</em>
                    </div>
                </div>

            </div>
        </section>

        <!-- ══════════ Animated Telemetry Metrics Band ══════════ -->
        <section class="mh-metrics-band" aria-label="Platform architecture highlights">
            <div class="mh-container">
                <div class="mh-metrics-grid">
                    <div class="mh-metric-card" data-reveal>
                        <span class="mh-metric-num" data-count-to="9">9</span>
                        <span class="mh-metric-lbl">Clinical &amp; Finance Roles</span>
                        <p class="mh-metric-sub">Least-privilege portals for Clinicians, Nurses, Pharmacists, Lab Techs, Reception, Managers and Admins.</p>
                    </div>
                    <div class="mh-metric-card" data-reveal>
                        <span class="mh-metric-num" data-count-to="100" data-count-suffix="%">100%</span>
                        <span class="mh-metric-lbl">FEFO Batch Traceability</span>
                        <p class="mh-metric-sub">Every dispensed dose links back to supplier GRN, lot number, expiry date and patient encounter.</p>
                    </div>
                    <div class="mh-metric-card" data-reveal>
                        <span class="mh-metric-num" data-count-to="4" data-count-suffix="+">4+</span>
                        <span class="mh-metric-lbl">Settlement Channels</span>
                        <p class="mh-metric-sub">Cash, M-Pesa, Card, Bank Transfer and SHA / Insurance claims reconciled into one cash book.</p>
                    </div>
                    <div class="mh-metric-card" data-reveal>
                        <span class="mh-metric-num" data-count-to="74">74</span>
                        <span class="mh-metric-lbl">Self-Healing Migrations</span>
                        <p class="mh-metric-sub">Automated PostgreSQL schema upgrades covering OPD, IPD, Lab, Controlled Drugs, HR and IFRS.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Asymmetric Bento Grid — Clinical Suite ══════════ -->
        <section class="mh-section" id="modules">
            <div class="mh-container">
                <div class="mh-section-head" data-reveal>
                    <span class="mh-eyebrow">CLINICAL &amp; OPERATIONAL SUITE</span>
                    <h2 class="mh-section-title">Designed for every team on shift</h2>
                    <p class="mh-section-lead">
                        Each department gets a fast, focused interface built around real clinical handoffs —
                        while management gets live IFRS statements and hospital analytics with zero manual exports.
                    </p>
                </div>

                <div class="mh-bento">
                    <article class="mh-bento-card mh-bento--7" data-spotlight data-reveal>
                        <div class="mh-bento-ic"><?= public_icon('stethoscope', 'mh-ic mh-ic--lg') ?></div>
                        <h3>OPD Visits, Triage, Appointments &amp; Patient Charts</h3>
                        <p>
                            Register patients with unique National ID and SHA checks (with guardian support
                            for minors), capture triage vitals, schedule outpatient appointments and write
                            structured clinical notes. Recorded allergies surface in high-contrast crimson
                            before any medicine is prescribed or handed over.
                        </p>
                        <div class="mh-bento-mini">
                            <span class="mh-chip">Triage vitals</span>
                            <span class="mh-chip">Allergy alerts</span>
                            <span class="mh-chip">Guardian ID support</span>
                            <span class="mh-chip">Printable A4 summaries</span>
                        </div>
                    </article>

                    <article class="mh-bento-card mh-bento--5" data-spotlight data-reveal>
                        <div class="mh-bento-ic mh-bento-ic--sky"><?= public_icon('bed', 'mh-ic mh-ic--lg') ?></div>
                        <h3>Wards &amp; Inpatient Beds (IPD)</h3>
                        <p>
                            Monitor ward occupancy, admit patients to named beds, record nursing and ward-round
                            notes, and generate clean discharge bills tied directly to the patient&rsquo;s encounter.
                        </p>
                        <div class="mh-bento-mini">
                            <span class="mh-chip">Live bed census</span>
                            <span class="mh-chip">Admissions</span>
                            <span class="mh-chip">Discharge workflow</span>
                        </div>
                    </article>

                    <article class="mh-bento-card mh-bento--5" data-spotlight data-reveal>
                        <div class="mh-bento-ic mh-bento-ic--amber"><?= public_icon('flask', 'mh-ic mh-ic--lg') ?></div>
                        <h3>Clinical Laboratory &amp; E-Prescriptions</h3>
                        <p>
                            Order tests straight from a visit against your lab catalog, enter verified results
                            with crisp printable lab reports, and route e-prescriptions straight to pharmacy.
                        </p>
                        <div class="mh-bento-mini">
                            <span class="mh-chip">Test catalog</span>
                            <span class="mh-chip">Verified lab PDFs</span>
                            <span class="mh-chip">Direct Rx queue</span>
                        </div>
                    </article>

                    <article class="mh-bento-card mh-bento--7" data-spotlight data-reveal>
                        <div class="mh-bento-ic"><?= public_icon('batches', 'mh-ic mh-ic--lg') ?></div>
                        <h3>FEFO Pharmacy Counter, Cold Chain &amp; Controlled Register</h3>
                        <p>
                            Dispense from one rapid counter screen searching by brand or generic name. Stock is
                            allocated oldest-expiry-first from named batches, expired stock is automatically
                            refused, refrigerated (2–8&deg;C) and controlled narcotics are flagged and logged,
                            and 80mm/58mm thermal slips print instantly.
                        </p>
                        <div class="mh-bento-mini">
                            <span class="mh-chip">Oldest-expiry-first</span>
                            <span class="mh-chip">Controlled register</span>
                            <span class="mh-chip">Batch GRNs &amp; POs</span>
                            <span class="mh-chip">Thermal receipts</span>
                        </div>
                    </article>

                    <article class="mh-bento-card mh-bento--6" data-spotlight data-reveal>
                        <div class="mh-bento-ic mh-bento-ic--sky"><?= public_icon('ledger', 'mh-ic mh-ic--lg') ?></div>
                        <h3>SHA Insurance Claims &amp; IFRS Financial Statements</h3>
                        <p>
                            Track Insurance &amp; SHA claims alongside multi-till cash books, daily cash counts,
                            aged receivables and supplier payables. Full double-entry Chart of Accounts, Journal
                            Entries, General Ledger, Trial Balance, Balance Sheet, Profit &amp; Loss, Cash Flow
                            and Hospital Analytics built right in.
                        </p>
                        <div class="mh-bento-mini">
                            <span class="mh-chip">SHA claims</span>
                            <span class="mh-chip">Balance Sheet &amp; P&amp;L</span>
                            <span class="mh-chip">Cash Flow &amp; GL</span>
                        </div>
                    </article>

                    <article class="mh-bento-card mh-bento--6" data-spotlight data-reveal>
                        <div class="mh-bento-ic mh-bento-ic--rose"><?= public_icon('users', 'mh-ic mh-ic--lg') ?></div>
                        <h3>Staff Directory, Departments &amp; Leave Governance</h3>
                        <p>
                            Keep clinical and operational staff organized across hospital departments, manage
                            employee records and leave entitlements, and give every team member a dedicated
                            self-service leave portal isolated cleanly from administrative modules.
                        </p>
                        <div class="mh-bento-mini">
                            <span class="mh-chip">Employees &amp; HR</span>
                            <span class="mh-chip">Departments</span>
                            <span class="mh-chip">My Leave portal</span>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- ══════════ 5-Step Connected Care Journey ══════════ -->
        <section class="mh-section" id="journey">
            <div class="mh-container">
                <div class="mh-section-head" data-reveal>
                    <span class="mh-eyebrow">CARE JOURNEY</span>
                    <h2 class="mh-section-title">One atomic thread from arrival to discharge</h2>
                    <p class="mh-section-lead">
                        Every handoff writes straight to the same PostgreSQL source of truth — zero re-typing
                        patient details between reception, doctors, lab technicians, pharmacists and accounts.
                    </p>
                </div>

                <div class="mh-journey-track">
                    <div class="mh-journey-step" data-reveal>
                        <span class="mh-journey-node">01</span>
                        <h3>Check-In &amp; SHA</h3>
                        <p>Verify patient ID or guardian record, confirm SHA details and open an encounter.</p>
                    </div>
                    <div class="mh-journey-step" data-reveal>
                        <span class="mh-journey-node">02</span>
                        <h3>Triage &amp; Vitals</h3>
                        <p>Record vitals, allergies and chief complaint so clinicians see safety cues immediately.</p>
                    </div>
                    <div class="mh-journey-step" data-reveal>
                        <span class="mh-journey-node">03</span>
                        <h3>Consult, Ward &amp; Lab</h3>
                        <p>Order diagnostics, admit to IPD beds when needed and issue signed e-prescriptions.</p>
                    </div>
                    <div class="mh-journey-step" data-reveal>
                        <span class="mh-journey-node">04</span>
                        <h3>FEFO Dispensing</h3>
                        <p>Auto-allocate oldest-expiry lots, block expired stock and print thermal counter slips.</p>
                    </div>
                    <div class="mh-journey-step" data-reveal>
                        <span class="mh-journey-node">05</span>
                        <h3>Claim &amp; IFRS Close</h3>
                        <p>Settle M-Pesa, cash, card or SHA claims with automatic double-entry GL posting.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Security Split Showcase ══════════ -->
        <section class="mh-section" id="security">
            <div class="mh-container">
                <div class="mh-section-head" data-reveal>
                    <span class="mh-eyebrow">SECURITY &amp; GOVERNANCE</span>
                    <h2 class="mh-section-title">Hardened for real hospital traffic</h2>
                    <p class="mh-section-lead">
                        Every page is private by default, every write is audited, and every clinical role
                        is strictly bounded at both the navigation and server-handler layers.
                    </p>
                </div>

                <div class="mh-sec-layout">
                    <div class="mh-sec-radar" data-reveal>
                        <div class="mh-radar-rings" aria-hidden="true">
                            <span class="mh-ring mh-ring--1"></span>
                            <span class="mh-ring mh-ring--2"></span>
                            <span class="mh-ring mh-ring--3"></span>
                            <span class="mh-radar-core"><?= public_icon('shield', 'mh-ic mh-ic--lg') ?></span>
                        </div>
                        <h3 style="font-size:18px;font-weight:800;margin-bottom:8px;">Defense-in-Depth Architecture</h3>
                        <p style="font-size:13.5px;color:var(--pub-ink-soft);margin-bottom:18px;">
                            Layered controls from strict CSP script nonces down to row-level PostgreSQL batch locks.
                        </p>
                        <div class="mh-sec-layers">
                            <span class="mh-chip">CSP Nonces</span>
                            <span class="mh-chip">CSRF Tokens</span>
                            <span class="mh-chip">Email 2FA</span>
                            <span class="mh-chip">DB Sessions</span>
                            <span class="mh-chip">9-Role RBAC</span>
                            <span class="mh-chip">Audit Trail</span>
                        </div>
                    </div>

                    <div class="mh-sec-list">
                        <div class="mh-sec-item" data-reveal>
                            <div class="mh-sec-item-head">
                                <?= public_icon('shield') ?>
                                <h3>Default-Deny &amp; 9-Role RBAC</h3>
                            </div>
                            <p>Every endpoint requires login and checks role permissions server-side before returning HTML or JSON.</p>
                        </div>
                        <div class="mh-sec-item" data-reveal>
                            <div class="mh-sec-item-head">
                                <?= public_icon('lock') ?>
                                <h3>2FA &amp; Constant-Time Sign-In</h3>
                            </div>
                            <p>Optional 6-digit email verification, DB-backed brute-force lockout, and 12-character NIST password policy.</p>
                        </div>
                        <div class="mh-sec-item" data-reveal>
                            <div class="mh-sec-item-head">
                                <?= public_icon('clock') ?>
                                <h3>Idle Workstation Lockout</h3>
                            </div>
                            <p>Cross-tab idle timer locks unattended nursing stations and pharmacy tills, with instant admin session revocation.</p>
                        </div>
                        <div class="mh-sec-item" data-reveal>
                            <div class="mh-sec-item-head">
                                <?= public_icon('file-check') ?>
                                <h3>Read-Only Audit Trail</h3>
                            </div>
                            <p>Every login, dispensing action, clinical document, role change and blocked probe is logged with user and IP.</p>
                        </div>
                        <div class="mh-sec-item" data-reveal>
                            <div class="mh-sec-item-head">
                                <?= public_icon('database') ?>
                                <h3>Atomic Multi-Till Locks</h3>
                            </div>
                            <p>PostgreSQL row locks guarantee two concurrent counters can never sell the same final batch twice.</p>
                        </div>
                        <div class="mh-sec-item" data-reveal>
                            <div class="mh-sec-item-head">
                                <?= public_icon('key') ?>
                                <h3>Isolated Multi-Tenant Hosting</h3>
                            </div>
                            <p>One dedicated database per hospital or pharmacy group with private document streaming and automated migrations.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Closing CTA ══════════ -->
        <section class="mh-cta-section">
            <div class="mh-container">
                <div class="mh-cta-banner" data-reveal>
                    <div class="mh-cta-ecg" aria-hidden="true">
                        <?= public_ecg_wave_svg('ctaEcg', 'mh-ecg-svg') ?>
                    </div>
                    <h2>Ready to open your clinical workspace?</h2>
                    <p>
                        Sign in with your facility credentials to start triage, ward rounds, lab orders
                        or counter dispensing — or review how administrators provision new staff accounts.
                    </p>
                    <div class="mh-cta-actions">
                        <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary">
                            <span>Sign in to Clinical Portal</span>
                            <?= public_icon('arrow-right', 'mh-ic mh-ic--sm mh-arrow-slide') ?>
                        </a>
                        <a href="<?= e(url('signup.php')) ?>" class="mh-btn mh-btn--glass">
                            Request Staff Access
                        </a>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <!-- ══════════ Footer ══════════ -->
    <footer class="mh-footer">
        <div class="mh-container mh-footer-inner">
            <?= public_brand_mark('sm', '') ?>
            <p class="mh-footer-copy">
                &copy; <?= e($year) ?> <?= e(APP_NAME) ?> &middot; Hospital &amp; Pharmacy Operating System &middot; Powered by iMplenet Technologies
            </p>
            <nav class="mh-footer-links" aria-label="Footer">
                <a href="#modules">Clinical Suite</a>
                <a href="#journey">Care Journey</a>
                <a href="#security">Security</a>
                <a href="<?= e(url('login.php')) ?>">Sign in</a>
                <a href="<?= e(url('signup.php')) ?>">Request access</a>
            </nav>
        </div>
    </footer>

    <script src="<?= e(asset('assets/js/public.js')) ?>" defer></script>
</body>

</html>
