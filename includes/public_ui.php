<?php

/**
 * ============================================================
 *  Public UI Components — Landing & Auth Showcase
 * ------------------------------------------------------------
 *  Shared visual primitives for public-facing pages (landing,
 *  sign-in, request-access, password reset and 2FA).
 *
 *  All charts and cards rendered here carry illustrative sample
 *  data only — no tenant database rows are ever read on public
 *  pages. Every SVG is self-contained and CSP-compliant (zero
 *  external fonts, zero inline event handlers).
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

/**
 * Render the myHealth brand lockup (emblem + wordmark).
 *
 * @param string $size     'sm' (navbar) | 'md' (cards) | 'lg' (centered auth header)
 * @param string $subtitle Optional tagline shown beneath the wordmark
 */
function public_brand_mark(string $size = 'sm', string $subtitle = 'Hospital & Pharmacy ERP'): string
{
    $uid = 'mh' . bin2hex(random_bytes(3));
    $cls = 'mh-brand mh-brand--' . e($size);

    $svg = '<svg class="mh-brand-emblem" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
         . '<defs>'
         . '<linearGradient id="' . $uid . 'ring" x1="4" y1="6" x2="44" y2="42" gradientUnits="userSpaceOnUse">'
         . '<stop offset="0%" stop-color="#29c5f0"/>'
         . '<stop offset="55%" stop-color="#38bdf8"/>'
         . '<stop offset="100%" stop-color="#f0b429"/>'
         . '</linearGradient>'
         . '<linearGradient id="' . $uid . 'cross" x1="16" y1="14" x2="34" y2="34" gradientUnits="userSpaceOnUse">'
         . '<stop offset="0%" stop-color="#38d4ff"/>'
         . '<stop offset="100%" stop-color="#f0b429"/>'
         . '</linearGradient>'
         . '</defs>'
         . '<rect x="2" y="2" width="44" height="44" rx="13" fill="#0d1524" stroke="url(#' . $uid . 'ring)" stroke-width="2"/>'
         . '<circle cx="24" cy="24" r="16.5" stroke="rgba(41,197,240,0.22)" stroke-width="1" stroke-dasharray="3 3"/>'
         . '<path d="M21 13.5h6v7.5h7.5v6H27v7.5h-6V27h-7.5v-6H21v-7.5z" fill="url(#' . $uid . 'cross)" opacity="0.18"/>'
         . '<path d="M21.5 14h5v7.5H34v5h-7.5V34h-5v-7.5H14v-5h7.5V14z" stroke="url(#' . $uid . 'cross)" stroke-width="2" stroke-linejoin="round"/>'
         . '<path d="M12.5 24h5.5l2.2-4.5 3.6 9 2.4-4.5h9.3" stroke="#eceef5" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/>'
         . '</svg>';

    $subHtml = $subtitle !== ''
        ? '<span class="mh-brand-sub">' . e($subtitle) . '</span>'
        : '';

    return '<span class="' . $cls . '">'
         . $svg
         . '<span class="mh-brand-copy">'
         . '<span class="mh-brand-name">my<span class="mh-brand-accent">Health</span></span>'
         . $subHtml
         . '</span>'
         . '</span>';
}

/**
 * Render a clean, self-contained inline icon for public sections.
 */
function public_icon(string $name, string $class = 'mh-ic'): string
{
    $paths = [
        'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'arrow-left'  => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'check'       => '<polyline points="20 6 9 17 4 12"/>',
        'pill'        => '<path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><line x1="8.5" y1="8.5" x2="15.5" y2="15.5"/>',
        'activity'    => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'heart-pulse' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l1.5-3 2 6 1.5-3h6.28"/>',
        'counter'     => '<rect x="2" y="4" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><line x1="6" y1="14" x2="10" y2="14"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="18" x2="12" y2="21"/>',
        'batches'     => '<path d="M21 8V16a2 2 0 0 1-1 1.73l-7 4a2 2 0 0 1-2 0l-7-4A2 2 0 0 1 3 16V8a2 2 0 0 1 1-1.73l7-4a2 2 0 0 1 2 0l7 4A2 2 0 0 1 21 8z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'patients'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/>',
        'truck'       => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
        'ledger'      => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><circle cx="16.5" cy="14.5" r="1.5"/>',
        'hospital'    => '<path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"/><path d="M12 7v6"/><path d="M9 10h6"/><path d="M9 21v-4h6v4"/>',
        'shield'      => '<path d="M12 2 4 5.5v6c0 4.6 3.4 8.8 8 10.5 4.6-1.7 8-5.9 8-10.5v-6L12 2z"/><polyline points="9 12 11.2 14.2 15.5 9.8"/>',
        'lock'        => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'database'    => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'file-check'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><polyline points="9 15 11 17 15 13"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/>',
        'key'         => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
        'menu'        => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'x'           => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'receipt'     => '<path d="M6 2h12a1 1 0 0 1 1 1v18l-3-2-3 2-3-2-3 2V3a1 1 0 0 1 1-1z"/><line x1="9" y1="7" x2="15" y2="7"/><line x1="9" y1="11" x2="15" y2="11"/><line x1="9" y1="15" x2="13" y2="15"/>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ];

    $body = $paths[$name] ?? $paths['activity'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/**
 * Grouped bar chart (Sales vs Purchases, Jul–Dec) in pure SVG.
 * Uses illustrative sample figures — never queries tenant data.
 */
function public_sales_purchases_chart_svg(string $prefix = 'hero'): string
{
    $p = e($prefix);
    // Months and illustrative heights on a 0..6M KES scale (chart top y=24, baseline y=156 -> 132px span)
    $bars = [
        ['m' => 'Jul', 'sales' => 2.55, 'purch' => 2.10],
        ['m' => 'Aug', 'sales' => 2.82, 'purch' => 2.96],
        ['m' => 'Sep', 'sales' => 2.74, 'purch' => 2.38],
        ['m' => 'Oct', 'sales' => 3.05, 'purch' => 2.70],
        ['m' => 'Nov', 'sales' => 3.07, 'purch' => 3.35],
        ['m' => 'Dec', 'sales' => 3.42, 'purch' => 2.86, 'peak' => '3.42M'],
    ];
    $maxVal = 4.5; // 4.5M top line gives clean visual balance (0, 1.5M, 3M, 4.5M)
    $baseY  = 152;
    $spanY  = 124;

    $gridLines = [
        ['label' => '4.5M', 'y' => 28],
        ['label' => '3M',   'y' => 69.3],
        ['label' => '1.5M', 'y' => 110.7],
        ['label' => '0',    'y' => 152],
    ];

    $svg = '<svg class="mh-chart-svg" viewBox="0 0 360 176" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Sample dispensary sales versus supplier purchases from July to December">'
         . '<defs>'
         . '<linearGradient id="' . $p . 'BarSales" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0%" stop-color="#38d4ff"/>'
         . '<stop offset="100%" stop-color="#0ea5e9"/>'
         . '</linearGradient>'
         . '<linearGradient id="' . $p . 'BarPurch" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0%" stop-color="#fb923c"/>'
         . '<stop offset="100%" stop-color="#ea580c"/>'
         . '</linearGradient>'
         . '</defs>';

    foreach ($gridLines as $g) {
        $svg .= '<line x1="34" y1="' . $g['y'] . '" x2="352" y2="' . $g['y'] . '" stroke="rgba(148,163,184,0.12)" stroke-width="1"/>'
              . '<text x="28" y="' . ($g['y'] + 3.5) . '" text-anchor="end" fill="#64748b" font-size="9.5" font-family="inherit">' . $g['label'] . '</text>';
    }

    $colStart = 50;
    $colStep  = 51;
    foreach ($bars as $i => $b) {
        $x = $colStart + ($i * $colStep);
        $hSales = round(($b['sales'] / $maxVal) * $spanY, 1);
        $hPurch = round(($b['purch'] / $maxVal) * $spanY, 1);
        $ySales = round($baseY - $hSales, 1);
        $yPurch = round($baseY - $hPurch, 1);

        $svg .= '<g class="mh-bar-group">'
              . '<rect x="' . $x . '" y="' . $ySales . '" width="13" height="' . $hSales . '" rx="3" fill="url(#' . $p . 'BarSales)"/>'
              . '<rect x="' . ($x + 15) . '" y="' . $yPurch . '" width="13" height="' . $hPurch . '" rx="3" fill="url(#' . $p . 'BarPurch)"/>'
              . '<text x="' . ($x + 14) . '" y="168" text-anchor="middle" fill="#8b95a8" font-size="10" font-family="inherit">' . $b['m'] . '</text>';

        if (!empty($b['peak'])) {
            $svg .= '<text x="' . ($x + 14) . '" y="' . ($ySales - 7) . '" text-anchor="middle" fill="#f4f7fb" font-size="10.5" font-weight="700" font-family="inherit">' . e($b['peak']) . '</text>';
        }
        $svg .= '</g>';
    }

    $svg .= '</svg>';
    return $svg;
}

/**
 * Donut chart showing illustrative monthly dispensing mix by category.
 */
function public_dispensing_mix_donut_svg(): string
{
    // r = 38 => circumference = 2 * pi * 38 = 238.76
    $c = 238.76;
    $segments = [
        ['pct' => 48, 'color' => '#29c5f0', 'label' => 'Prescription (Rx)'],
        ['pct' => 31, 'color' => '#f97316', 'label' => 'Over-the-Counter'],
        ['pct' => 14, 'color' => '#8b5cf6', 'label' => 'Chronic & Repeat'],
        ['pct' => 7,  'color' => '#f0b429', 'label' => 'Cold-Chain & Injectables'],
    ];

    $svg = '<svg class="mh-donut-svg" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Sample dispensing volume breakdown">'
         . '<circle cx="50" cy="50" r="38" fill="none" stroke="rgba(148,163,184,0.12)" stroke-width="11"/>';

    $offset = 0.0;
    foreach ($segments as $seg) {
        $len = round(($seg['pct'] / 100) * $c, 2);
        $gap = 2.2;
        $dash = max(1, $len - $gap);
        $svg .= '<circle cx="50" cy="50" r="38" fill="none" stroke="' . $seg['color'] . '" stroke-width="11"'
              . ' stroke-dasharray="' . $dash . ' ' . round($c - $dash, 2) . '"'
              . ' stroke-dashoffset="' . round(-$offset, 2) . '"'
              . ' transform="rotate(-90 50 50)"/>';
        $offset += $len;
    }

    $svg .= '<text x="50" y="48" text-anchor="middle" fill="#f4f7fb" font-size="13.5" font-weight="700" font-family="inherit">24.6k</text>'
          . '<text x="50" y="60" text-anchor="middle" fill="#8b95a8" font-size="8.2" font-family="inherit">units dispensed</text>'
          . '</svg>';

    $legend = '<ul class="mh-donut-legend">';
    foreach ($segments as $seg) {
        $legend .= '<li>'
                 . '<span class="mh-dot" style="background:' . $seg['color'] . '"></span>'
                 . '<span class="mh-donut-label">' . e($seg['label']) . '</span>'
                 . '<strong class="mh-donut-val">' . (int) $seg['pct'] . '%</strong>'
                 . '</li>';
    }
    $legend .= '</ul>';

    return '<div class="mh-donut-wrap">' . $svg . $legend . '</div>';
}

/**
 * Open the 3-column dark showcase shell shared by login.php and signup.php.
 *
 * Left column  : Facility overview (sample KPIs, bar chart, dispensing mix).
 * Center column: The auth card (rendered by the calling page).
 * Right column : Clinical workflow pills + stacked document preview cards.
 */
function public_auth_showcase_open(string $pageTitle, string $activeMode = 'login'): void
{
    $modeLabel = $activeMode === 'signup' ? 'Request access' : 'Sign in';
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#060911">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/forms.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/public.css')) ?>">
</head>

<body class="mh-public mh-auth-page">
    <div class="mh-auth-topbar">
        <a href="<?= e(url('index.php')) ?>" class="mh-back-link">
            <?= public_icon('arrow-left', 'mh-ic mh-ic--sm') ?>
            <span>Back to overview</span>
        </a>
        <div class="mh-auth-topbar-actions">
            <?php if ($activeMode === 'signup'): ?>
                <a href="<?= e(url('login.php')) ?>" class="mh-top-pill">Sign in</a>
            <?php else: ?>
                <a href="<?= e(url('signup.php')) ?>" class="mh-top-pill">Request access</a>
            <?php endif; ?>
        </div>
    </div>

    <main class="mh-auth-stage" aria-label="<?= e($modeLabel) ?> workspace preview">

        <!-- ══════════ Left Column: Facility Overview ══════════ -->
        <aside class="mh-showcase-col mh-showcase-left" aria-label="Sample facility analytics">
            <div class="mh-eyebrow">
                <?= public_icon('hospital', 'mh-ic mh-ic--xs') ?>
                <span>CLINICAL &amp; DISPENSARY</span>
            </div>
            <h2 class="mh-showcase-heading">Your facility at a glance</h2>
            <p class="mh-showcase-lead">Dispensary sales, patient volume and batch stock value, updated on every transaction.</p>

            <div class="mh-kpi-row">
                <div class="mh-kpi-card">
                    <span class="mh-kpi-label">Dispensary sales · Dec</span>
                    <strong class="mh-kpi-value">KES 3.42M</strong>
                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 11.4% vs Nov</span>
                </div>
                <div class="mh-kpi-card">
                    <span class="mh-kpi-label">Prescriptions · Dec</span>
                    <strong class="mh-kpi-value">1,840</strong>
                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 8.2% vs Nov</span>
                </div>
                <div class="mh-kpi-card">
                    <span class="mh-kpi-label">Batch stock value</span>
                    <strong class="mh-kpi-value">KES 5.18M</strong>
                    <span class="mh-kpi-delta mh-kpi-delta--warn">142 batches · 3 expiring</span>
                </div>
            </div>

            <div class="mh-viz-card">
                <div class="mh-viz-head">
                    <div>
                        <h3 class="mh-viz-title">Sales vs Purchases</h3>
                        <div class="mh-viz-legend">
                            <span><i class="mh-swatch mh-swatch--cyan"></i>Dispensary sales</span>
                            <span><i class="mh-swatch mh-swatch--orange"></i>Supplier purchases</span>
                        </div>
                    </div>
                    <span class="mh-viz-meta">Jul – Dec · KES</span>
                </div>
                <?= public_sales_purchases_chart_svg('auth') ?>
            </div>

            <div class="mh-viz-card">
                <div class="mh-viz-head">
                    <h3 class="mh-viz-title">Dispensing mix</h3>
                    <span class="mh-viz-meta">Units · December</span>
                </div>
                <?= public_dispensing_mix_donut_svg() ?>
            </div>

            <p class="mh-sample-note">Sample figures.</p>
        </aside>

        <!-- ══════════ Center Column: Auth Card ══════════ -->
        <section class="mh-auth-center">
            <div class="mh-auth-card">
                <a href="<?= e(url('index.php')) ?>" class="mh-auth-brand-link" aria-label="<?= e(APP_NAME) ?> home">
                    <?= public_brand_mark('lg', 'Hospital & Pharmacy ERP') ?>
                </a>
    <?php
}

/**
 * Close the 3-column showcase shell with the right-hand clinical workflow deck and footer.
 */
function public_auth_showcase_close(): void
{
    $year = date('Y');
    ?>
            </div>
        </section>

        <!-- ══════════ Right Column: Clinical Workflow Stack ══════════ -->
        <aside class="mh-showcase-col mh-showcase-right" aria-label="Sample clinical dispensing workflow">
            <div class="mh-eyebrow">
                <?= public_icon('receipt', 'mh-ic mh-ic--xs') ?>
                <span>COUNTER &amp; BILLING</span>
            </div>
            <h2 class="mh-showcase-heading">Counter to receipt in a few clicks</h2>
            <p class="mh-showcase-lead">Patient allergy checks, FEFO batch dispensing and multi-channel payment settle together. Print thermal or PDF slips.</p>

            <div class="mh-step-pills" role="tablist" aria-label="Dispensing workflow steps">
                <button type="button" class="mh-step-pill" data-deck-step="patient" role="tab" aria-selected="false">
                    <span class="mh-step-dot"></span>Patient
                </button>
                <span class="mh-step-arrow" aria-hidden="true">&rsaquo;</span>
                <button type="button" class="mh-step-pill" data-deck-step="batch" role="tab" aria-selected="false">
                    <span class="mh-step-dot"></span>FEFO Batch
                </button>
                <span class="mh-step-arrow" aria-hidden="true">&rsaquo;</span>
                <button type="button" class="mh-step-pill" data-deck-step="rx" role="tab" aria-selected="false">
                    <span class="mh-step-dot"></span>Rx Check
                </button>
                <span class="mh-step-arrow" aria-hidden="true">&rsaquo;</span>
                <button type="button" class="mh-step-pill is-active" data-deck-step="receipt" role="tab" aria-selected="true">
                    <span class="mh-step-dot"></span>Receipt
                </button>
            </div>

            <div class="mh-doc-deck" data-doc-deck>
                <!-- Floating upper-right callout -->
                <div class="mh-float-badge mh-float-badge--top">
                    <span class="mh-float-ic mh-float-ic--cyan"><?= public_icon('pill', 'mh-ic mh-ic--sm') ?></span>
                    <div>
                        <strong class="mh-float-title">FEFO batch allocated</strong>
                        <span class="mh-float-sub">Lot AMX-24B · Exp Oct 2027 · allergy safe</span>
                    </div>
                </div>

                <!-- Stacked background sheet labels -->
                <div class="mh-doc-sheet mh-doc-sheet--back3" data-deck-layer="patient">
                    <span class="mh-doc-tab">PATIENT RECORD</span>
                </div>
                <div class="mh-doc-sheet mh-doc-sheet--back2" data-deck-layer="batch">
                    <span class="mh-doc-tab">FEFO BATCH SHEET</span>
                </div>
                <div class="mh-doc-sheet mh-doc-sheet--back1" data-deck-layer="rx">
                    <span class="mh-doc-tab">PRESCRIPTION LOG</span>
                </div>

                <!-- Front document: Dispensing Receipt -->
                <div class="mh-doc-sheet mh-doc-sheet--front is-highlighted" data-deck-layer="receipt">
                    <div class="mh-doc-top">
                        <div class="mh-doc-brand">
                            <span class="mh-doc-mini-mark">mH</span>
                            <div>
                                <strong class="mh-doc-title">DISPENSING RECEIPT</strong>
                                <span class="mh-doc-sub">Main Dispensary · Till 01 · Morning shift</span>
                            </div>
                        </div>
                        <div class="mh-doc-ref">
                            <strong>INV-2026-0418</strong>
                            <span>18 Dec 2026</span>
                        </div>
                    </div>

                    <div class="mh-doc-patient-bar">
                        <span>Patient: <strong>A. Wanjiku (PT-01842)</strong></span>
                        <span class="mh-allergy-chip">Allergy: Sulfa</span>
                    </div>

                    <table class="mh-doc-table" aria-label="Sample dispensed items">
                        <thead>
                            <tr>
                                <th>MEDICINE &amp; BATCH</th>
                                <th class="ta-right">QTY</th>
                                <th class="ta-right">AMOUNT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Amoxicillin 500mg cap <small>AMX-24B</small></td>
                                <td class="ta-right">21</td>
                                <td class="ta-right">1,260.00</td>
                            </tr>
                            <tr>
                                <td>Paracetamol 500mg tab <small>PCM-19A</small></td>
                                <td class="ta-right">20</td>
                                <td class="ta-right">300.00</td>
                            </tr>
                            <tr>
                                <td>Insulin Glargine 2–8°C <small>INS-08C</small></td>
                                <td class="ta-right">1</td>
                                <td class="ta-right">3,450.00</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total (KES)</td>
                                <td class="ta-right">42 units</td>
                                <td class="ta-right">5,010.00</td>
                            </tr>
                        </tfoot>
                    </table>

                    <div class="mh-doc-payments">
                        <div><span>Cash</span><strong>1,560.00</strong></div>
                        <div><span>M-Pesa</span><strong>3,450.00</strong></div>
                        <div><span>Card</span><strong>0.00</strong></div>
                        <div><span>SHA Ref</span><strong>Recorded</strong></div>
                    </div>

                    <div class="mh-doc-foot">
                        <span class="mh-doc-variance">Expired units dispensed: <strong>0</strong></span>
                        <span class="mh-stamp">VERIFIED</span>
                    </div>
                </div>

                <!-- Floating lower-left callout -->
                <div class="mh-float-badge mh-float-badge--bottom">
                    <span class="mh-float-ic mh-float-ic--green"><?= public_icon('check', 'mh-ic mh-ic--sm') ?></span>
                    <div>
                        <strong class="mh-float-title">Counter till balanced</strong>
                        <span class="mh-float-sub">KES 184,650.00 · M-Pesa &amp; cash reconciled</span>
                    </div>
                </div>
            </div>

            <p class="mh-sample-note mh-sample-note--deck">Sample figures.</p>
        </aside>
    </main>

    <footer class="mh-auth-footer">
        &copy; <?= e($year) ?> <?= e(APP_NAME) ?> &middot; Hospital &amp; Pharmacy Management &middot; Powered by iMplenet Technologies &middot; All rights reserved
    </footer>

    <script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
    <script src="<?= e(asset('assets/js/public.js')) ?>" defer></script>
</body>

</html>
    <?php
}
