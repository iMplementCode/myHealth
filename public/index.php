<?php

/**
 * ============================================================
 *  Application Entry Point & Public Landing Page
 * ------------------------------------------------------------
 *  Authenticated staff go straight to their role's landing
 *  page. Visitors without a session see the myHealth Hospital
 *  & Pharmacy overview, with direct paths to sign in or
 *  request staff access.
 *
 *  All figures shown in preview panels are illustrative
 *  samples — no tenant database rows are queried here.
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
    <meta name="theme-color" content="#060911">
    <meta name="description" content="myHealth — Complete hospital and pharmacy management platform for OPD triage, IPD wards, laboratory, FEFO dispensing, SHA claims and IFRS accounting.">
    <title><?= e(APP_NAME) ?> · Hospital &amp; Pharmacy Management System</title>
    <?= public_favicon_tag() ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/public.css')) ?>">
</head>

<body class="mh-public mh-landing">

    <!-- ══════════ Navigation ══════════ -->
    <header class="mh-nav" data-public-nav>
        <div class="mh-nav-inner">
            <a href="<?= e(url('index.php')) ?>" aria-label="<?= e(APP_NAME) ?> home">
                <?= public_brand_mark('sm', 'Hospital & Pharmacy ERP') ?>
            </a>

            <button type="button" class="mh-nav-toggle" data-nav-menu-toggle aria-label="Toggle navigation" aria-expanded="false">
                <?= public_icon('menu') ?>
            </button>

            <nav class="mh-nav-links" data-nav-menu aria-label="Primary">
                <a href="#features" class="mh-nav-link">Features</a>
                <a href="#how-it-works" class="mh-nav-link">How it works</a>
                <a href="#security" class="mh-nav-link">Security</a>
                <a href="<?= e(url('signup.php')) ?>" class="mh-nav-link">Request access</a>
                <a href="<?= e(url('login.php')) ?>" class="mh-nav-link mh-nav-link--signin">Sign in</a>
            </nav>
        </div>
    </header>

    <main>

        <!-- ══════════ Hero ══════════ -->
        <section class="mh-hero">
            <div class="mh-container">
                <div class="mh-hero-grid">

                    <div class="mh-hero-copy">
                        <div class="mh-pill-badge">
                            <span class="mh-live-dot" aria-hidden="true"></span>
                            <span>HOSPITAL &amp; PHARMACY ERP</span>
                        </div>

                        <h1 class="mh-hero-title">
                            Complete control over<br>
                            every <span class="mh-hero-accent">patient &amp; dose</span>
                        </h1>

                        <p class="mh-hero-lead">
                            Built for modern hospitals, clinics and pharmacies: OPD triage and
                            appointments, IPD wards and beds, clinical laboratory, FEFO batch
                            dispensing, SHA insurance claims, HR and IFRS financial statements.
                        </p>

                        <div class="mh-hero-actions">
                            <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary">
                                <span>Sign in to clinical portal</span>
                                <?= public_icon('arrow-right', 'mh-ic mh-ic--sm') ?>
                            </a>
                            <a href="#features" class="mh-btn mh-btn--outline">Explore features</a>
                        </div>

                        <ul class="mh-hero-trust">
                            <li>
                                <span class="mh-trust-check"><?= public_icon('check', 'mh-ic mh-ic--xs') ?></span>
                                <span>OPD, IPD wards &amp; laboratory</span>
                            </li>
                            <li>
                                <span class="mh-trust-check"><?= public_icon('check', 'mh-ic mh-ic--xs') ?></span>
                                <span>FEFO batch &amp; allergy safety</span>
                            </li>
                            <li>
                                <span class="mh-trust-check"><?= public_icon('check', 'mh-ic mh-ic--xs') ?></span>
                                <span>SHA claims &amp; IFRS books</span>
                            </li>
                        </ul>
                    </div>

                    <!-- Stylized Hospital Dashboard Preview Window -->
                    <div class="mh-preview-wrap" aria-label="Sample myHealth hospital dashboard preview">
                        <div class="mh-float-badge mh-float-badge--top">
                            <span class="mh-float-ic mh-float-ic--cyan"><?= public_icon('pill', 'mh-ic mh-ic--sm') ?></span>
                            <div>
                                <strong class="mh-float-title">FEFO batch &amp; Rx verified</strong>
                                <span class="mh-float-sub">Lot AMX-24B &middot; Exp Oct 2027 &middot; allergy safe</span>
                            </div>
                        </div>

                        <div class="mh-preview-window">
                            <div class="mh-window-chrome">
                                <span class="mh-window-dots" aria-hidden="true"><span></span><span></span><span></span></span>
                                <span class="mh-window-title">Dashboard &middot; Main Hospital</span>
                            </div>

                            <div class="mh-kpi-row">
                                <div class="mh-kpi-card">
                                    <span class="mh-kpi-label">Facility revenue &middot; Dec</span>
                                    <strong class="mh-kpi-value">KES 4.92M</strong>
                                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 10.3% vs Nov</span>
                                </div>
                                <div class="mh-kpi-card">
                                    <span class="mh-kpi-label">Patient visits &middot; Dec</span>
                                    <strong class="mh-kpi-value">2,480</strong>
                                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 8.4% vs Nov</span>
                                </div>
                                <div class="mh-kpi-card">
                                    <span class="mh-kpi-label">Pharmacy stock</span>
                                    <strong class="mh-kpi-value">KES 5.18M</strong>
                                    <span class="mh-kpi-delta mh-kpi-delta--warn">142 batches &middot; 3 expiring</span>
                                </div>
                            </div>

                            <div class="mh-preview-body">
                                <div class="mh-viz-card">
                                    <div class="mh-viz-head">
                                        <div>
                                            <h2 class="mh-viz-title">Revenue vs Procurement</h2>
                                            <div class="mh-viz-legend">
                                                <span><i class="mh-swatch mh-swatch--cyan"></i>Clinical &amp; pharmacy</span>
                                                <span><i class="mh-swatch mh-swatch--orange"></i>Supplies &amp; expenses</span>
                                            </div>
                                        </div>
                                        <span class="mh-viz-meta">Jul – Dec &middot; KES</span>
                                    </div>
                                    <?= public_revenue_purchases_chart_svg('hero') ?>
                                </div>

                                <div class="mh-viz-card">
                                    <div class="mh-viz-head">
                                        <h2 class="mh-viz-title">Facility status</h2>
                                        <span class="mh-viz-meta">Live ops</span>
                                    </div>
                                    <div class="mh-gauges">
                                        <div class="mh-gauge">
                                            <div class="mh-gauge-track">
                                                <div class="mh-gauge-fill mh-gauge-fill--cyan" style="height: 82%;"></div>
                                            </div>
                                            <span class="mh-gauge-pct">82%</span>
                                            <span class="mh-gauge-name">IPD Beds</span>
                                        </div>
                                        <div class="mh-gauge">
                                            <div class="mh-gauge-track">
                                                <div class="mh-gauge-fill mh-gauge-fill--teal" style="height: 64%;"></div>
                                            </div>
                                            <span class="mh-gauge-pct">64%</span>
                                            <span class="mh-gauge-name">Lab Done</span>
                                        </div>
                                        <div class="mh-gauge">
                                            <div class="mh-gauge-track">
                                                <div class="mh-gauge-fill mh-gauge-fill--gold" style="height: 18%;"></div>
                                            </div>
                                            <span class="mh-gauge-pct">18%</span>
                                            <span class="mh-gauge-name mh-gauge-name--warn">&lt;30d Stock</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mh-float-badge mh-float-badge--bottom">
                            <span class="mh-float-ic mh-float-ic--green"><?= public_icon('check', 'mh-ic mh-ic--sm') ?></span>
                            <div>
                                <strong class="mh-float-title">Shift &amp; SHA claims balanced</strong>
                                <span class="mh-float-sub">KES 214,650.00 &middot; cash variance 0.00</span>
                            </div>
                        </div>

                        <p class="mh-sample-note mh-sample-note--right">Sample figures.</p>
                    </div>

                </div>
            </div>
        </section>

        <!-- ══════════ 4-Column Highlight Strip ══════════ -->
        <section class="mh-strip-section" aria-label="Core hospital highlights">
            <div class="mh-container">
                <div class="mh-strip-card">
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">End-to-end clinical care</h2>
                        <p class="mh-strip-desc">OPD triage, appointments, IPD wards, lab orders and e-prescriptions linked to one patient chart.</p>
                    </div>
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">FEFO batch &amp; controlled Rx</h2>
                        <p class="mh-strip-desc">Dispenses oldest expiry first, blocks expired shelves and keeps a controlled-drugs register.</p>
                    </div>
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">SHA claims &amp; IFRS books</h2>
                        <p class="mh-strip-desc">M-Pesa, cash, card and SHA claims posted directly into General Ledger, Balance Sheet and P&amp;L.</p>
                    </div>
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">Role-scoped security</h2>
                        <p class="mh-strip-desc">9 clinical and finance roles, optional email 2FA, idle screen lock and a read-only audit trail.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Features ══════════ -->
        <section class="mh-section" id="features">
            <div class="mh-container">
                <div class="mh-section-head">
                    <span class="mh-eyebrow mh-eyebrow--center">FEATURES</span>
                    <h2 class="mh-section-title">Everything the hospital &amp; pharmacy run on</h2>
                    <p class="mh-section-lead">
                        One unified platform for patients, wards, diagnostics, dispensing,
                        procurement, HR and IFRS accounting — from triage to monthly financial close.
                    </p>
                </div>

                <div class="mh-feature-grid">
                    <article class="mh-feature-card">
                        <div class="mh-feature-ic"><?= public_icon('stethoscope', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">OPD Visits, Triage &amp; Appointments</h3>
                        <p class="mh-feature-desc">
                            Register patients with National ID and SHA checks (including child/guardian
                            records), capture triage vitals, schedule appointments, document clinical
                            notes and surface allergies prominently at every step.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Triage &amp; vitals</span>
                            <span class="mh-tag">Patient charts</span>
                            <span class="mh-tag">Appointments</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--green"><?= public_icon('bed', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Wards &amp; Inpatient Admissions (IPD)</h3>
                        <p class="mh-feature-desc">
                            Manage hospital wards, real-time bed occupancy, inpatient admissions,
                            clinical progress notes and discharge summaries — all tied directly into
                            the patient&rsquo;s encounter and consolidated billing ledger.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Bed census</span>
                            <span class="mh-tag">IPD admissions</span>
                            <span class="mh-tag">Discharge PDFs</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--gold"><?= public_icon('flask', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Clinical Laboratory &amp; E-Prescriptions</h3>
                        <p class="mh-feature-desc">
                            Maintain a structured lab test catalog, raise orders from consultations,
                            record verified lab results with printable A4 reports, and send electronic
                            prescriptions straight to the dispensing counter.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Lab catalog</span>
                            <span class="mh-tag">Lab reports</span>
                            <span class="mh-tag">E-Prescriptions</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic"><?= public_icon('batches', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">FEFO Dispensing &amp; Controlled Drugs</h3>
                        <p class="mh-feature-desc">
                            Search medicines by brand or generic name, allocate oldest-expiry batches
                            automatically, block expired stock, monitor 2–8&deg;C cold-chain storage,
                            maintain a controlled-drugs register and print 80mm/58mm thermal slips.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">FEFO batches</span>
                            <span class="mh-tag">Controlled register</span>
                            <span class="mh-tag">GRN &amp; purchasing</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--green"><?= public_icon('ledger', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">SHA Claims &amp; IFRS Accounting</h3>
                        <p class="mh-feature-desc">
                            Track Insurance &amp; SHA claims alongside cash, M-Pesa and card tills.
                            Built-in Chart of Accounts, Journal Entries, General Ledger, Trial Balance,
                            Balance Sheet, Profit &amp; Loss, Cash Flow and Hospital Analytics.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">SHA claims</span>
                            <span class="mh-tag">IFRS statements</span>
                            <span class="mh-tag">Hospital analytics</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--gold"><?= public_icon('users', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Staff Directory, Departments &amp; Leave</h3>
                        <p class="mh-feature-desc">
                            Organize clinical and support teams by department, track employee profiles
                            and manage staff leave balances and approvals with self-service leave
                            access scoped cleanly to each staff member.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Employees</span>
                            <span class="mh-tag">Departments</span>
                            <span class="mh-tag">Leave tracking</span>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- ══════════ How It Works ══════════ -->
        <section class="mh-section mh-section--alt" id="how-it-works">
            <div class="mh-container">
                <div class="mh-section-head">
                    <span class="mh-eyebrow mh-eyebrow--center">HOW IT WORKS</span>
                    <h2 class="mh-section-title">From patient arrival to balanced books</h2>
                    <p class="mh-section-lead">
                        Clinical care, batch inventory and accounting share one database transaction —
                        eliminating double entry between reception, wards, lab, pharmacy and finance.
                    </p>
                </div>

                <div class="mh-steps-grid">
                    <div class="mh-step-card">
                        <span class="mh-step-num">01</span>
                        <h3>Register &amp; triage</h3>
                        <p>Verify National ID or SHA details, flag allergies, record vitals and open an OPD visit or IPD ward admission.</p>
                    </div>
                    <div class="mh-step-card">
                        <span class="mh-step-num">02</span>
                        <h3>Diagnose &amp; prescribe</h3>
                        <p>Order lab tests from the catalog, review clinical findings and issue structured prescriptions straight to the dispensary.</p>
                    </div>
                    <div class="mh-step-card">
                        <span class="mh-step-num">03</span>
                        <h3>Dispense by FEFO</h3>
                        <p>Allocate oldest-expiry batches safely, enforce prescriber checks, log controlled drugs and print clean receipts.</p>
                    </div>
                    <div class="mh-step-card">
                        <span class="mh-step-num">04</span>
                        <h3>Settle &amp; report</h3>
                        <p>Bill cash, M-Pesa, card or SHA claims while Cash Book, General Ledger, Balance Sheet and P&amp;L stay balanced.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Security ══════════ -->
        <section class="mh-section" id="security">
            <div class="mh-container">
                <div class="mh-section-head">
                    <span class="mh-eyebrow mh-eyebrow--center">SECURITY &amp; GOVERNANCE</span>
                    <h2 class="mh-section-title">Built for clinical &amp; financial accountability</h2>
                    <p class="mh-section-lead">
                        Default-deny architecture hardened from HTTP headers down to row-level
                        database locks — designed for busy multi-user hospital environments.
                    </p>
                </div>

                <div class="mh-security-grid">
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('shield') ?></span>
                        <div>
                            <h3>9-Role Clinical &amp; Finance RBAC</h3>
                            <p>Every endpoint is guarded by role — Clinicians, Nurses, Pharmacists, Lab Techs, Reception, Managers and Admins only see what their duty permits.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('lock') ?></span>
                        <div>
                            <h3>2FA, Lockout &amp; Strong Passwords</h3>
                            <p>Optional 6-digit email verification, constant-time authentication, database-backed brute-force lockout and 12-character NIST password policy.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('clock') ?></span>
                        <div>
                            <h3>Unattended Workstation Protection</h3>
                            <p>PostgreSQL-backed sessions with browser fingerprinting, idle auto-lock across counter tabs and instant session revocation.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('file-check') ?></span>
                        <div>
                            <h3>Immutable Audit Trail</h3>
                            <p>Every sign-in, dispensing event, clinical record update, journal entry, role change and blocked request is logged with user and IP.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('database') ?></span>
                        <div>
                            <h3>Atomic Multi-Till Concurrency</h3>
                            <p>Row-level batch locks stop two counters dispensing the last box twice; failed checks roll back cleanly with zero invoice gaps.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('key') ?></span>
                        <div>
                            <h3>Strict CSP &amp; Tenant Isolation</h3>
                            <p>Per-response script nonces, CSRF tokens on every form, authenticated private document streaming and one isolated database per facility.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Bottom CTA ══════════ -->
        <section class="mh-cta-section">
            <div class="mh-container">
                <div class="mh-cta-box">
                    <h2>Ready to bring clarity to your facility?</h2>
                    <p>
                        Sign in to your clinical portal to manage visits, wards, lab orders,
                        FEFO pharmacy stock and SHA claims — or request staff credentials from
                        your Facility Administrator.
                    </p>
                    <div class="mh-cta-actions">
                        <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary">
                            <span>Sign in to clinical portal</span>
                            <?= public_icon('arrow-right', 'mh-ic mh-ic--sm') ?>
                        </a>
                        <a href="<?= e(url('signup.php')) ?>" class="mh-btn mh-btn--outline">
                            Request staff access
                        </a>
                    </div>
                </div>
            </div>
        </section>

    </main>

    <!-- ══════════ Footer ══════════ -->
    <footer class="mh-footer">
        <div class="mh-container mh-footer-inner">
            <div>
                <?= public_brand_mark('sm', '') ?>
            </div>
            <p class="mh-footer-copy">
                &copy; <?= e($year) ?> <?= e(APP_NAME) ?> &middot; Hospital &amp; Pharmacy Management &middot; Powered by iMplenet Technologies
            </p>
            <nav class="mh-footer-links" aria-label="Footer">
                <a href="#features">Features</a>
                <a href="#how-it-works">How it works</a>
                <a href="#security">Security</a>
                <a href="<?= e(url('login.php')) ?>">Sign in</a>
                <a href="<?= e(url('signup.php')) ?>">Request access</a>
            </nav>
        </div>
    </footer>

    <script src="<?= e(asset('assets/js/public.js')) ?>" defer></script>
</body>

</html>
