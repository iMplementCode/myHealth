<?php

/**
 * ============================================================
 *  Application Entry Point & Public Landing Page
 * ------------------------------------------------------------
 *  Authenticated staff go straight to the dashboard. Visitors
 *  without a session see the myHealth overview, with clear
 *  paths to sign in or request facility access.
 *
 *  All figures displayed in the preview panels are illustrative
 *  samples — no database rows are queried on this page.
 * ============================================================
 */

// Reachable without a session: the public entry and overview page.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/public_ui.php';

if (auth_check()) {
    redirect('dashboard/index.php');
}

$year = date('Y');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#060911">
    <meta name="description" content="myHealth — Pharmacy and hospital management platform for FEFO batch dispensing, patient records, procurement, and audited clinical finance.">
    <title><?= e(APP_NAME) ?> · Hospital &amp; Pharmacy Management System</title>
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
                            Built for modern pharmacies and growing hospitals: FEFO batch-tracked
                            dispensing, patient allergy &amp; visit records, counter billing across
                            M-Pesa, card, cash and bank, supplier procurement, and audit-ready
                            financial reports.
                        </p>

                        <div class="mh-hero-actions">
                            <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary">
                                <span>Sign in to clinic dashboard</span>
                                <?= public_icon('arrow-right', 'mh-ic mh-ic--sm') ?>
                            </a>
                            <a href="#features" class="mh-btn mh-btn--outline">Explore features</a>
                        </div>

                        <ul class="mh-hero-trust">
                            <li>
                                <span class="mh-trust-check"><?= public_icon('check', 'mh-ic mh-ic--xs') ?></span>
                                <span>FEFO batch &amp; expiry control</span>
                            </li>
                            <li>
                                <span class="mh-trust-check"><?= public_icon('check', 'mh-ic mh-ic--xs') ?></span>
                                <span>Allergy-aware counter dispensing</span>
                            </li>
                            <li>
                                <span class="mh-trust-check"><?= public_icon('check', 'mh-ic mh-ic--xs') ?></span>
                                <span>Audited books &amp; daily backups</span>
                            </li>
                        </ul>
                    </div>

                    <!-- Stylized Dashboard Preview Window -->
                    <div class="mh-preview-wrap" aria-label="Sample myHealth dashboard preview">
                        <div class="mh-float-badge mh-float-badge--top">
                            <span class="mh-float-ic mh-float-ic--cyan"><?= public_icon('pill', 'mh-ic mh-ic--sm') ?></span>
                            <div>
                                <strong class="mh-float-title">FEFO batch allocated</strong>
                                <span class="mh-float-sub">Amoxicillin 500mg &middot; Exp Oct 2027 &middot; 48 left</span>
                            </div>
                        </div>

                        <div class="mh-preview-window">
                            <div class="mh-window-chrome">
                                <span class="mh-window-dots" aria-hidden="true"><span></span><span></span><span></span></span>
                                <span class="mh-window-title">Dashboard &middot; Main Facility</span>
                            </div>

                            <div class="mh-kpi-row">
                                <div class="mh-kpi-card">
                                    <span class="mh-kpi-label">Dispensary sales &middot; Dec</span>
                                    <strong class="mh-kpi-value">KES 3.42M</strong>
                                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 11.4% vs Nov</span>
                                </div>
                                <div class="mh-kpi-card">
                                    <span class="mh-kpi-label">Prescriptions &middot; Dec</span>
                                    <strong class="mh-kpi-value">1,840</strong>
                                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 8.2% vs Nov</span>
                                </div>
                                <div class="mh-kpi-card">
                                    <span class="mh-kpi-label">Batch stock value</span>
                                    <strong class="mh-kpi-value">KES 5.18M</strong>
                                    <span class="mh-kpi-delta mh-kpi-delta--warn">142 batches &middot; 3 expiring</span>
                                </div>
                            </div>

                            <div class="mh-preview-body">
                                <div class="mh-viz-card">
                                    <div class="mh-viz-head">
                                        <div>
                                            <h2 class="mh-viz-title">Sales vs Purchases</h2>
                                            <div class="mh-viz-legend">
                                                <span><i class="mh-swatch mh-swatch--cyan"></i>Dispensary sales</span>
                                                <span><i class="mh-swatch mh-swatch--orange"></i>Supplier purchases</span>
                                            </div>
                                        </div>
                                        <span class="mh-viz-meta">Jul – Dec &middot; KES</span>
                                    </div>
                                    <?= public_sales_purchases_chart_svg('hero') ?>
                                </div>

                                <div class="mh-viz-card">
                                    <div class="mh-viz-head">
                                        <h2 class="mh-viz-title">Shelf health</h2>
                                        <span class="mh-viz-meta">FEFO stock</span>
                                    </div>
                                    <div class="mh-gauges">
                                        <div class="mh-gauge">
                                            <div class="mh-gauge-track">
                                                <div class="mh-gauge-fill mh-gauge-fill--cyan" style="height: 78%;"></div>
                                            </div>
                                            <span class="mh-gauge-pct">78%</span>
                                            <span class="mh-gauge-name">Essential</span>
                                        </div>
                                        <div class="mh-gauge">
                                            <div class="mh-gauge-track">
                                                <div class="mh-gauge-fill mh-gauge-fill--teal" style="height: 54%;"></div>
                                            </div>
                                            <span class="mh-gauge-pct">54%</span>
                                            <span class="mh-gauge-name">2–8&deg;C Cold</span>
                                        </div>
                                        <div class="mh-gauge">
                                            <div class="mh-gauge-track">
                                                <div class="mh-gauge-fill mh-gauge-fill--gold" style="height: 18%;"></div>
                                            </div>
                                            <span class="mh-gauge-pct">18%</span>
                                            <span class="mh-gauge-name mh-gauge-name--warn">&lt;30d Low</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mh-float-badge mh-float-badge--bottom">
                            <span class="mh-float-ic mh-float-ic--green"><?= public_icon('check', 'mh-ic mh-ic--sm') ?></span>
                            <div>
                                <strong class="mh-float-title">Counter till balanced</strong>
                                <span class="mh-float-sub">KES 184,650.00 &middot; cash variance 0.00</span>
                            </div>
                        </div>

                        <p class="mh-sample-note mh-sample-note--right">Sample figures.</p>
                    </div>

                </div>
            </div>
        </section>

        <!-- ══════════ 4-Column Highlight Strip ══════════ -->
        <section class="mh-strip-section" aria-label="Core platform highlights">
            <div class="mh-container">
                <div class="mh-strip-card">
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">4 payment channels</h2>
                        <p class="mh-strip-desc">M-Pesa, card, cash and bank transfer posted directly to your counter tills and cash book.</p>
                    </div>
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">FEFO batch control</h2>
                        <p class="mh-strip-desc">Dispenses oldest expiry first, blocks expired shelves and keeps full lot traceability.</p>
                    </div>
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">Hospital-ready core</h2>
                        <p class="mh-strip-desc">Patients, allergies, SHA details and visits structured to grow into wards and labs.</p>
                    </div>
                    <div class="mh-strip-item">
                        <h2 class="mh-strip-title">Audited security</h2>
                        <p class="mh-strip-desc">Default-deny pages, optional email 2FA, role guards and a read-only audit trail.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- ══════════ Features ══════════ -->
        <section class="mh-section" id="features">
            <div class="mh-container">
                <div class="mh-section-head">
                    <span class="mh-eyebrow mh-eyebrow--center">FEATURES</span>
                    <h2 class="mh-section-title">Everything the clinic &amp; pharmacy run on</h2>
                    <p class="mh-section-lead">
                        One coherent system for patients, medicines, batches, purchasing and accounting —
                        from the first morning prescription to the monthly profit and loss statement.
                    </p>
                </div>

                <div class="mh-feature-grid">
                    <article class="mh-feature-card">
                        <div class="mh-feature-ic"><?= public_icon('counter', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">One-Screen Dispensing Counter</h3>
                        <p class="mh-feature-desc">
                            Search by brand name, generic name or SKU — typing Panadol or Hedex finds
                            Paracetamol instantly. Shows live dispensable stock, requires prescriber
                            details for Rx drugs, and prints 80mm/58mm thermal slips or A4 invoices.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Generic search</span>
                            <span class="mh-tag">Rx guard</span>
                            <span class="mh-tag">Thermal receipts</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--gold"><?= public_icon('batches', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">FEFO Batch &amp; Cold-Chain Stock</h3>
                        <p class="mh-feature-desc">
                            Track every medicine by strength, dosage form, route, storage tier
                            (room, cool, 2–8&deg;C refrigerated, frozen), batch number and expiry date.
                            Oldest expiry dispenses first; expired units are automatically refused.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Oldest-expiry-first</span>
                            <span class="mh-tag">Cold chain</span>
                            <span class="mh-tag">Expiry alerts</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--green"><?= public_icon('patients', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Patient &amp; Allergy Records</h3>
                        <p class="mh-feature-desc">
                            Keep clinical patients cleanly separated from billing accounts. Record
                            date of birth, blood group, SHA number, chronic conditions, next of kin
                            and display recorded allergies in high-contrast red before handover.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Allergy alerts</span>
                            <span class="mh-tag">SHA ready</span>
                            <span class="mh-tag">Visit history</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic"><?= public_icon('truck', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Purchasing &amp; Supplier Control</h3>
                        <p class="mh-feature-desc">
                            Manage pharmaceutical suppliers, purchase orders, batch-aware goods
                            received notes (GRNs), receipt reconciliation, supplier prepayments,
                            debit notes and full supplier statements.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Batch GRNs</span>
                            <span class="mh-tag">Payables</span>
                            <span class="mh-tag">Debit notes</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--green"><?= public_icon('ledger', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Finance, Cash Book &amp; Reports</h3>
                        <p class="mh-feature-desc">
                            Track daily financial position, multi-till cash book, physical cash
                            counts, expenses, credit notes, goods returns, VAT summaries, aged
                            receivables, stock valuation and monthly P&amp;L — exportable to Excel or PDF.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Daily position</span>
                            <span class="mh-tag">VAT &amp; P&amp;L</span>
                            <span class="mh-tag">Cash count</span>
                        </div>
                    </article>

                    <article class="mh-feature-card">
                        <div class="mh-feature-ic mh-feature-ic--gold"><?= public_icon('hospital', 'mh-ic mh-ic--lg') ?></div>
                        <h3 class="mh-feature-title">Architected to Grow Into a Hospital</h3>
                        <p class="mh-feature-desc">
                            Start with a fast, battle-tested pharmacy today without painting yourself
                            into a corner. Patients and visits sit on a multi-tenant PostgreSQL core
                            ready to extend smoothly into outpatient clinics, wards and lab orders.
                        </p>
                        <div class="mh-feature-tags">
                            <span class="mh-tag">Multi-tenant</span>
                            <span class="mh-tag">Visit model</span>
                            <span class="mh-tag">Zero rewrite</span>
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
                    <h2 class="mh-section-title">From shelf intake to balanced books</h2>
                    <p class="mh-section-lead">
                        Every step locks into the next inside a single atomic transaction — no split
                        spreadsheets, no missing batches, no silent till drift.
                    </p>
                </div>

                <div class="mh-steps-grid">
                    <div class="mh-step-card">
                        <span class="mh-step-num">01</span>
                        <h3>Receive into batches</h3>
                        <p>Book supplier GRNs with batch numbers, expiry dates, storage conditions and exact unit costs.</p>
                    </div>
                    <div class="mh-step-card">
                        <span class="mh-step-num">02</span>
                        <h3>Attach patient &amp; screen</h3>
                        <p>Look up a patient by name, phone or SHA number so allergies and history sit right in front of the pharmacist.</p>
                    </div>
                    <div class="mh-step-card">
                        <span class="mh-step-num">03</span>
                        <h3>Dispense at the counter</h3>
                        <p>Oldest-expiry batches allocate automatically, Rx prescribers are enforced and payment posts to the chosen till.</p>
                    </div>
                    <div class="mh-step-card">
                        <span class="mh-step-num">04</span>
                        <h3>Print, reconcile &amp; report</h3>
                        <p>Hand over a clean thermal slip or A4 invoice while stock ledger, cash book, VAT and P&amp;L update together.</p>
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
                        Hardened from the first request to the database row — tested against real
                        attack scenarios, not bolted on after launch.
                    </p>
                </div>

                <div class="mh-security-grid">
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('shield') ?></span>
                        <div>
                            <h3>Default-Deny &amp; Role Guards</h3>
                            <p>Every route is private by default. Administrators, Managers and Dispensary Staff only access pages and actions granted to their role.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('lock') ?></span>
                        <div>
                            <h3>2FA, Lockout &amp; Strong Passwords</h3>
                            <p>Optional 6-digit email codes, constant-time sign-in, database-backed brute-force lockout and 12-character NIST password policy.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('clock') ?></span>
                        <div>
                            <h3>Unattended Till Protection</h3>
                            <p>Database-backed sessions with browser fingerprinting, 30-minute idle auto-lock across tabs and instant admin session revocation.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('file-check') ?></span>
                        <div>
                            <h3>Read-Only Audit Trail</h3>
                            <p>Every sign-in, counter sale, batch movement, credit note, role change and blocked request is logged with user and IP.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('database') ?></span>
                        <div>
                            <h3>Concurrent-Safe Atomic Sales</h3>
                            <p>Row-level batch locks stop two tills from dispensing the last box twice; any failed check rolls back cleanly with zero gaps.</p>
                        </div>
                    </div>
                    <div class="mh-sec-card">
                        <span class="mh-sec-ic"><?= public_icon('key') ?></span>
                        <div>
                            <h3>Strict Browser &amp; Tenant Isolation</h3>
                            <p>Per-response CSP nonces, CSRF tokens on every form, private document gating and one isolated PostgreSQL database per facility.</p>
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
                        Sign in to your clinic workspace to open the counter, review expiring batches
                        and track today&rsquo;s financial position — or request staff credentials from
                        your Facility Administrator.
                    </p>
                    <div class="mh-cta-actions">
                        <a href="<?= e(url('login.php')) ?>" class="mh-btn mh-btn--primary">
                            <span>Sign in to dashboard</span>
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
