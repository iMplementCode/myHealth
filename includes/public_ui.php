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
 * Inline SVG favicon so public pages never trigger /favicon.ico 404s.
 */
function public_favicon_tag(): string
{
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48">'
         . '<rect x="2" y="2" width="44" height="44" rx="13" fill="#0d1524" stroke="#29c5f0" stroke-width="3"/>'
         . '<path d="M21 13h6v8h8v6h-8v8h-6v-8h-8v-6h8z" fill="#29c5f0" opacity="0.25" stroke="#29c5f0" stroke-width="2"/>'
         . '<path d="M12 24h6l2.3-4.5 3.6 9 2.4-4.5H36" fill="none" stroke="#f0b429" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>'
         . '</svg>';
    return '<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,' . rawurlencode($svg) . '">';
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
        'stethoscope' => '<path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6 6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"/><path d="M8 15v1a6 6 0 0 0 6 6 6 6 0 0 0 6-6v-4"/><circle cx="20" cy="10" r="2"/>',
        'bed'         => '<path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/>',
        'flask'       => '<path d="M9 3h6"/><path d="M10 3v6.5L4.5 19a2 2 0 0 0 1.7 3h11.6a2 2 0 0 0 1.7-3L14 9.5V3"/><path d="M7.5 15h9"/>',
        'counter'     => '<rect x="2" y="4" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><line x1="6" y1="14" x2="10" y2="14"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="18" x2="12" y2="21"/>',
        'batches'     => '<path d="M21 8V16a2 2 0 0 1-1 1.73l-7 4a2 2 0 0 1-2 0l-7-4A2 2 0 0 1 3 16V8a2 2 0 0 1 1-1.73l7-4a2 2 0 0 1 2 0l7 4A2 2 0 0 1 21 8z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'patients'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/>',
        'ledger'      => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><circle cx="16.5" cy="14.5" r="1.5"/>',
        'hospital'    => '<path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"/><path d="M12 7v6"/><path d="M9 10h6"/><path d="M9 21v-4h6v4"/>',
        'shield'      => '<path d="M12 2 4 5.5v6c0 4.6 3.4 8.8 8 10.5 4.6-1.7 8-5.9 8-10.5v-6L12 2z"/><polyline points="9 12 11.2 14.2 15.5 9.8"/>',
        'lock'        => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'database'    => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'file-check'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><polyline points="9 15 11 17 15 13"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/>',
        'key'         => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
        'menu'        => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'receipt'     => '<path d="M6 2h12a1 1 0 0 1 1 1v18l-3-2-3 2-3-2-3 2V3a1 1 0 0 1 1-1z"/><line x1="9" y1="7" x2="15" y2="7"/><line x1="9" y1="11" x2="15" y2="11"/><line x1="9" y1="15" x2="13" y2="15"/>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ];

    $body = $paths[$name] ?? $paths['activity'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/**
 * Grouped bar chart (Clinical & Pharmacy Revenue vs Costs, Jul–Dec) in pure SVG.
 * Uses illustrative sample figures — never queries tenant data.
 */
function public_revenue_purchases_chart_svg(string $prefix = 'hero'): string
{
    $p = e($prefix);
    $bars = [
        ['m' => 'Jul', 'rev' => 3.65, 'cost' => 2.85],
        ['m' => 'Aug', 'rev' => 4.10, 'cost' => 3.55],
        ['m' => 'Sep', 'rev' => 3.92, 'cost' => 3.10],
        ['m' => 'Oct', 'rev' => 4.38, 'cost' => 3.45],
        ['m' => 'Nov', 'rev' => 4.46, 'cost' => 3.92],
        ['m' => 'Dec', 'rev' => 4.92, 'cost' => 3.58, 'peak' => '4.92M'],
    ];
    $maxVal = 6.0;
    $baseY  = 152;
    $spanY  = 124;

    $gridLines = [
        ['label' => '6M', 'y' => 28],
        ['label' => '4M', 'y' => 69.3],
        ['label' => '2M', 'y' => 110.7],
        ['label' => '0',  'y' => 152],
    ];

    $svg = '<svg class="mh-chart-svg" viewBox="0 0 360 176" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Sample hospital revenue versus procurement and operating costs from July to December">'
         . '<defs>'
         . '<linearGradient id="' . $p . 'BarRev" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0%" stop-color="#38d4ff"/>'
         . '<stop offset="100%" stop-color="#0ea5e9"/>'
         . '</linearGradient>'
         . '<linearGradient id="' . $p . 'BarCost" x1="0" y1="0" x2="0" y2="1">'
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
        $hRev  = round(($b['rev']  / $maxVal) * $spanY, 1);
        $hCost = round(($b['cost'] / $maxVal) * $spanY, 1);
        $yRev  = round($baseY - $hRev, 1);
        $yCost = round($baseY - $hCost, 1);

        $svg .= '<g class="mh-bar-group">'
              . '<rect x="' . $x . '" y="' . $yRev . '" width="13" height="' . $hRev . '" rx="3" fill="url(#' . $p . 'BarRev)"/>'
              . '<rect x="' . ($x + 15) . '" y="' . $yCost . '" width="13" height="' . $hCost . '" rx="3" fill="url(#' . $p . 'BarCost)"/>'
              . '<text x="' . ($x + 14) . '" y="168" text-anchor="middle" fill="#8b95a8" font-size="10" font-family="inherit">' . $b['m'] . '</text>';

        if (!empty($b['peak'])) {
            $svg .= '<text x="' . ($x + 14) . '" y="' . ($yRev - 7) . '" text-anchor="middle" fill="#f4f7fb" font-size="10.5" font-weight="700" font-family="inherit">' . e($b['peak']) . '</text>';
        }
        $svg .= '</g>';
    }

    $svg .= '</svg>';
    return $svg;
}

/**
 * Donut chart showing illustrative monthly hospital & pharmacy revenue mix.
 */
function public_department_mix_donut_svg(): string
{
    // r = 38 => circumference = 2 * pi * 38 = 238.76
    $c = 238.76;
    $segments = [
        ['pct' => 44, 'color' => '#29c5f0', 'label' => 'Pharmacy & FEFO Rx'],
        ['pct' => 27, 'color' => '#f97316', 'label' => 'OPD Visits & Triage'],
        ['pct' => 18, 'color' => '#8b5cf6', 'label' => 'Wards & Inpatient (IPD)'],
        ['pct' => 11, 'color' => '#f0b429', 'label' => 'Laboratory Diagnostics'],
    ];

    $svg = '<svg class="mh-donut-svg" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Sample clinical revenue breakdown by department">'
         . '<circle cx="50" cy="50" r="38" fill="none" stroke="rgba(148,163,184,0.12)" stroke-width="11"/>';

    $offset = 0.0;
    foreach ($segments as $seg) {
        $len  = round(($seg['pct'] / 100) * $c, 2);
        $gap  = 2.2;
        $dash = max(1, $len - $gap);
        $svg .= '<circle cx="50" cy="50" r="38" fill="none" stroke="' . $seg['color'] . '" stroke-width="11"'
              . ' stroke-dasharray="' . $dash . ' ' . round($c - $dash, 2) . '"'
              . ' stroke-dashoffset="' . round(-$offset, 2) . '"'
              . ' transform="rotate(-90 50 50)"/>';
        $offset += $len;
    }

    $svg .= '<text x="50" y="48" text-anchor="middle" fill="#f4f7fb" font-size="13.5" font-weight="700" font-family="inherit">2,480</text>'
          . '<text x="50" y="60" text-anchor="middle" fill="#8b95a8" font-size="8.2" font-family="inherit">visits · Dec</text>'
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
 * Left column  : Hospital & pharmacy overview (sample KPIs, revenue chart, department mix).
 * Center column: The auth card (rendered by the calling page).
 * Right column : Clinical care-to-billing workflow pills + stacked document preview cards.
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
    <?= public_favicon_tag() ?>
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

        <!-- ══════════ Left Column: Hospital Overview ══════════ -->
        <aside class="mh-showcase-col mh-showcase-left" aria-label="Sample hospital analytics">
            <div class="mh-eyebrow">
                <?= public_icon('hospital', 'mh-ic mh-ic--xs') ?>
                <span>CLINICAL &amp; HOSPITAL</span>
            </div>
            <h2 class="mh-showcase-heading">Your hospital at a glance</h2>
            <p class="mh-showcase-lead">OPD visits, IPD bed census, lab orders, pharmacy stock and SHA billing updated in real time.</p>

            <div class="mh-kpi-row">
                <div class="mh-kpi-card">
                    <span class="mh-kpi-label">Facility revenue · Dec</span>
                    <strong class="mh-kpi-value">KES 4.92M</strong>
                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 10.3% vs Nov</span>
                </div>
                <div class="mh-kpi-card">
                    <span class="mh-kpi-label">Patient visits · Dec</span>
                    <strong class="mh-kpi-value">2,480</strong>
                    <span class="mh-kpi-delta mh-kpi-delta--up">&#9650; 8.4% vs Nov</span>
                </div>
                <div class="mh-kpi-card">
                    <span class="mh-kpi-label">Pharmacy stock</span>
                    <strong class="mh-kpi-value">KES 5.18M</strong>
                    <span class="mh-kpi-delta mh-kpi-delta--warn">142 batches · 3 expiring</span>
                </div>
            </div>

            <div class="mh-viz-card">
                <div class="mh-viz-head">
                    <div>
                        <h3 class="mh-viz-title">Revenue vs Procurement</h3>
                        <div class="mh-viz-legend">
                            <span><i class="mh-swatch mh-swatch--cyan"></i>Clinical &amp; pharmacy</span>
                            <span><i class="mh-swatch mh-swatch--orange"></i>Supplies &amp; expenses</span>
                        </div>
                    </div>
                    <span class="mh-viz-meta">Jul – Dec · KES</span>
                </div>
                <?= public_revenue_purchases_chart_svg('auth') ?>
            </div>

            <div class="mh-viz-card">
                <div class="mh-viz-head">
                    <h3 class="mh-viz-title">Department mix</h3>
                    <span class="mh-viz-meta">Visits · December</span>
                </div>
                <?= public_department_mix_donut_svg() ?>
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
        <aside class="mh-showcase-col mh-showcase-right" aria-label="Sample clinical encounter and billing workflow">
            <div class="mh-eyebrow">
                <?= public_icon('receipt', 'mh-ic mh-ic--xs') ?>
                <span>CARE TO BILLING</span>
            </div>
            <h2 class="mh-showcase-heading">Triage to discharge in one chart</h2>
            <p class="mh-showcase-lead">Vitals, lab results, e-prescriptions, FEFO dispensing and SHA or cash billing settle from a single encounter.</p>

            <div class="mh-step-pills" role="tablist" aria-label="Hospital care workflow steps">
                <button type="button" class="mh-step-pill" data-deck-step="triage" role="tab" aria-selected="false">
                    <span class="mh-step-dot"></span>Triage
                </button>
                <span class="mh-step-arrow" aria-hidden="true">&rsaquo;</span>
                <button type="button" class="mh-step-pill" data-deck-step="lab" role="tab" aria-selected="false">
                    <span class="mh-step-dot"></span>Lab &amp; Rx
                </button>
                <span class="mh-step-arrow" aria-hidden="true">&rsaquo;</span>
                <button type="button" class="mh-step-pill" data-deck-step="ward" role="tab" aria-selected="false">
                    <span class="mh-step-dot"></span>Dispense
                </button>
                <span class="mh-step-arrow" aria-hidden="true">&rsaquo;</span>
                <button type="button" class="mh-step-pill is-active" data-deck-step="bill" role="tab" aria-selected="true">
                    <span class="mh-step-dot"></span>Invoice
                </button>
            </div>

            <div class="mh-doc-deck" data-doc-deck>
                <!-- Floating upper-right callout -->
                <div class="mh-float-badge mh-float-badge--top">
                    <span class="mh-float-ic mh-float-ic--cyan"><?= public_icon('pill', 'mh-ic mh-ic--sm') ?></span>
                    <div>
                        <strong class="mh-float-title">FEFO batch &amp; Rx verified</strong>
                        <span class="mh-float-sub">Lot AMX-24B · Exp Oct 2027 · allergy safe</span>
                    </div>
                </div>

                <!-- Stacked background sheet labels -->
                <div class="mh-doc-sheet mh-doc-sheet--back3" data-deck-layer="triage">
                    <span class="mh-doc-tab">TRIAGE &amp; VITALS SHEET</span>
                </div>
                <div class="mh-doc-sheet mh-doc-sheet--back2" data-deck-layer="lab">
                    <span class="mh-doc-tab">LAB RESULTS &amp; E-PRESCRIPTION</span>
                </div>
                <div class="mh-doc-sheet mh-doc-sheet--back1" data-deck-layer="ward">
                    <span class="mh-doc-tab">FEFO DISPENSING LOG</span>
                </div>

                <!-- Front document: Clinical Encounter Summary & Invoice -->
                <div class="mh-doc-sheet mh-doc-sheet--front is-highlighted" data-deck-layer="bill">
                    <div class="mh-doc-top">
                        <div class="mh-doc-brand">
                            <span class="mh-doc-mini-mark">mH</span>
                            <div>
                                <strong class="mh-doc-title">CLINICAL INVOICE</strong>
                                <span class="mh-doc-sub">OPD &amp; Dispensary · Dr. W. Kamau</span>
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

                    <table class="mh-doc-table" aria-label="Sample clinical invoice items">
                        <thead>
                            <tr>
                                <th>SERVICE / MEDICINE</th>
                                <th class="ta-right">QTY</th>
                                <th class="ta-right">AMOUNT</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>OPD Consultation &amp; Triage <small>VST-914</small></td>
                                <td class="ta-right">1</td>
                                <td class="ta-right">1,500.00</td>
                            </tr>
                            <tr>
                                <td>Complete Blood Count (CBC) <small>LAB-302</small></td>
                                <td class="ta-right">1</td>
                                <td class="ta-right">1,200.00</td>
                            </tr>
                            <tr>
                                <td>Amoxicillin 500mg cap <small>AMX-24B</small></td>
                                <td class="ta-right">21</td>
                                <td class="ta-right">1,260.00</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total (KES)</td>
                                <td class="ta-right">3 lines</td>
                                <td class="ta-right">3,960.00</td>
                            </tr>
                        </tfoot>
                    </table>

                    <div class="mh-doc-payments">
                        <div><span>SHA Claim</span><strong>2,460.00</strong></div>
                        <div><span>M-Pesa</span><strong>1,500.00</strong></div>
                        <div><span>Cash</span><strong>0.00</strong></div>
                        <div><span>Card</span><strong>0.00</strong></div>
                    </div>

                    <div class="mh-doc-foot">
                        <span class="mh-doc-variance">GL &amp; batch ledger: <strong>Balanced</strong></span>
                        <span class="mh-stamp">VERIFIED</span>
                    </div>
                </div>

                <!-- Floating lower-left callout -->
                <div class="mh-float-badge mh-float-badge--bottom">
                    <span class="mh-float-ic mh-float-ic--green"><?= public_icon('check', 'mh-ic mh-ic--sm') ?></span>
                    <div>
                        <strong class="mh-float-title">Shift &amp; SHA claims balanced</strong>
                        <span class="mh-float-sub">KES 214,650.00 · IFRS ledger posted</span>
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
