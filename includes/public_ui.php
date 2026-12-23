<?php

/**
 * ============================================================
 *  Public UI Components — myHealth Clinical OS
 * ------------------------------------------------------------
 *  Original healthcare design primitives for the public
 *  landing page and split-canvas authentication portal.
 *
 *  All telemetry figures shown here are illustrative samples —
 *  no tenant database records are ever queried on public pages.
 *  100% self-contained SVGs, zero external CDNs, strict CSP.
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
         . '<rect x="2" y="2" width="44" height="44" rx="14" fill="#061317" stroke="#2dd4bf" stroke-width="3"/>'
         . '<path d="M20 12h8v8h8v8h-8v8h-8v-8h-8v-8h8z" fill="#14b8a6" opacity="0.28"/>'
         . '<path d="M10 24h7l2.6-6 4 12 2.8-6H38" fill="none" stroke="#5eead4" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>'
         . '</svg>';
    return '<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,' . rawurlencode($svg) . '">';
}

/**
 * Nonced early theme bootstrapper matching myHealth's myhealth-theme preference.
 * Defaults to Night-Shift dark mode for dramatic landing impact; honors Clinical Day if chosen.
 */
function public_theme_bootstrap_script(): string
{
    $nonce = function_exists('csp_nonce') ? csp_nonce() : '';
    $attr  = $nonce !== '' ? ' nonce="' . e($nonce) . '"' : '';
    return '<script' . $attr . '>(function(){try{var t=localStorage.getItem("myhealth-public-theme");if(t==="light"){document.documentElement.setAttribute("data-theme","light");}else{document.documentElement.setAttribute("data-theme","dark");}}catch(e){}})();</script>';
}

/**
 * Render the custom myHealth emblem & wordmark.
 */
function public_brand_mark(string $size = 'sm', string $subtitle = 'Hospital & Pharmacy OS'): string
{
    $uid = 'mh' . bin2hex(random_bytes(3));
    $cls = 'mh-brand mh-brand--' . e($size);

    $svg = '<svg class="mh-brand-emblem" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
         . '<defs>'
         . '<linearGradient id="' . $uid . 'bg" x1="2" y1="2" x2="46" y2="46" gradientUnits="userSpaceOnUse">'
         . '<stop offset="0%" stop-color="#0d2a30"/>'
         . '<stop offset="100%" stop-color="#07161c"/>'
         . '</linearGradient>'
         . '<linearGradient id="' . $uid . 'stroke" x1="4" y1="4" x2="44" y2="44" gradientUnits="userSpaceOnUse">'
         . '<stop offset="0%" stop-color="#2dd4bf"/>'
         . '<stop offset="60%" stop-color="#38bdf8"/>'
         . '<stop offset="100%" stop-color="#0d9488"/>'
         . '</linearGradient>'
         . '</defs>'
         . '<rect x="2" y="2" width="44" height="44" rx="14" fill="url(#' . $uid . 'bg)" stroke="url(#' . $uid . 'stroke)" stroke-width="1.8"/>'
         . '<path d="M20.5 12.5h7v8h8v7h-8v8h-7v-8h-8v-7h8v-8z" fill="#2dd4bf" opacity="0.16"/>'
         . '<path d="M21 13h6v8h8v6h-8v8h-6v-8h-8v-6h8v-8z" stroke="url(#' . $uid . 'stroke)" stroke-width="1.6" stroke-linejoin="round"/>'
         . '<path class="mh-brand-ecg" d="M11 24h6.5l2.3-5.2 3.8 10.4 2.5-5.2H37" stroke="#f0fdfa" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>'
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
 * Crisp inline icons tailored to clinical, pharmacy, lab, ward and security UI.
 */
function public_icon(string $name, string $class = 'mh-ic'): string
{
    $paths = [
        'arrow-right' => '<line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>',
        'arrow-left'  => '<line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>',
        'check'       => '<polyline points="20 6 9 17 4 12"/>',
        'sparkles'    => '<path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/><path d="M19 3l.7 1.8L21.5 5.5l-1.8.7L19 8l-.7-1.8-1.8-.7 1.8-.7L19 3z"/>',
        'sun'         => '<circle cx="12" cy="12" r="4.5"/><line x1="12" y1="2" x2="12" y2="4"/><line x1="12" y1="20" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="6.34" y2="6.34"/><line x1="17.66" y1="17.66" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="4" y2="12"/><line x1="20" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="6.34" y2="17.66"/><line x1="17.66" y1="6.34" x2="19.07" y2="4.93"/>',
        'moon'        => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
        'pill'        => '<path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><line x1="8.5" y1="8.5" x2="15.5" y2="15.5"/>',
        'activity'    => '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'heart-pulse' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M3.22 12H9.5l1.5-3 2 6 1.5-3h6.28"/>',
        'stethoscope' => '<path d="M4.8 2.3A.3.3 0 1 0 5 2H4a2 2 0 0 0-2 2v5a6 6 0 0 0 6 6 6 6 0 0 0 6-6V4a2 2 0 0 0-2-2h-1a.2.2 0 1 0 .3.3"/><path d="M8 15v1a6 6 0 0 0 6 6 6 6 0 0 0 6-6v-4"/><circle cx="20" cy="10" r="2"/>',
        'bed'         => '<path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/>',
        'flask'       => '<path d="M9 3h6"/><path d="M10 3v6.5L4.5 19a2 2 0 0 0 1.7 3h11.6a2 2 0 0 0 1.7-3L14 9.5V3"/><path d="M7.5 15h9"/>',
        'batches'     => '<path d="M21 8V16a2 2 0 0 1-1 1.73l-7 4a2 2 0 0 1-2 0l-7-4A2 2 0 0 1 3 16V8a2 2 0 0 1 1-1.73l7-4a2 2 0 0 1 2 0l7 4A2 2 0 0 1 21 8z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
        'ledger'      => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/><circle cx="16.5" cy="14.5" r="1.5"/>',
        'hospital'    => '<path d="M3 21h18"/><path d="M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"/><path d="M12 7v6"/><path d="M9 10h6"/><path d="M9 21v-4h6v4"/>',
        'shield'      => '<path d="M12 2 4 5.5v6c0 4.6 3.4 8.8 8 10.5 4.6-1.7 8-5.9 8-10.5v-6L12 2z"/><polyline points="9 12 11.2 14.2 15.5 9.8"/>',
        'lock'        => '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'database'    => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'file-check'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><polyline points="9 15 11 17 15 13"/>',
        'clock'       => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/>',
        'key'         => '<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/>',
        'menu'        => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'alert'       => '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'users'       => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'thermometer' => '<path d="M14 14.76V3.5a2.5 2.5 0 0 0-5 0v11.26a4.5 4.5 0 1 0 5 0z"/>',
        'calendar'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    ];

    $body = $paths[$name] ?? $paths['activity'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/**
 * Day / Night Shift theme toggle button.
 */
function public_theme_toggle_btn(): string
{
    return '<button type="button" class="mh-theme-btn" data-public-theme-toggle aria-label="Switch between Night Shift and Clinical Day theme" title="Toggle Night Shift / Clinical Day">'
         . '<span class="mh-theme-ic mh-theme-ic--sun">' . public_icon('sun', 'mh-ic mh-ic--sm') . '</span>'
         . '<span class="mh-theme-ic mh-theme-ic--moon">' . public_icon('moon', 'mh-ic mh-ic--sm') . '</span>'
         . '</button>';
}

/**
 * Animated continuous ECG heartbeat wave SVG (used in Hero telemetry & Auth canvas).
 */
function public_ecg_wave_svg(string $id = 'ecgMain', string $class = 'mh-ecg-svg'): string
{
    $uid = e($id);
    $d   = 'M0 32 L54 32 L66 32 L74 23 L82 32 L95 32 L102 38 L112 7 L122 54 L130 32 L144 32 L154 25 L164 32 L240 32 L252 24 L260 32 L273 32 L280 38 L290 8 L300 53 L308 32 L322 32 L332 25 L342 32 L420 32';

    return '<svg class="' . e($class) . '" viewBox="0 0 420 64" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
         . '<defs>'
         . '<linearGradient id="' . $uid . 'Grad" x1="0%" y1="0%" x2="100%" y2="0%">'
         . '<stop offset="0%" stop-color="#2dd4bf" stop-opacity="0.12"/>'
         . '<stop offset="55%" stop-color="#2dd4bf" stop-opacity="0.95"/>'
         . '<stop offset="85%" stop-color="#38bdf8" stop-opacity="1"/>'
         . '<stop offset="100%" stop-color="#5eead4" stop-opacity="0.25"/>'
         . '</linearGradient>'
         . '</defs>'
         . '<path class="mh-ecg-base" d="' . $d . '" fill="none" stroke="rgba(45,212,191,0.16)" stroke-width="1.5"/>'
         . '<path class="mh-ecg-pulse" d="' . $d . '" fill="none" stroke="url(#' . $uid . 'Grad)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>'
         . '</svg>';
}

/**
 * Smooth clinical spline area chart (pure SVG, draw-in animated) for Revenue & Claims lens.
 */
function public_clinical_spline_svg(string $prefix = 'hero'): string
{
    $p = e($prefix);
    return '<svg class="mh-spline-svg" viewBox="0 0 380 148" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Sample clinical and pharmacy revenue trend">'
         . '<defs>'
         . '<linearGradient id="' . $p . 'AreaFill" x1="0" y1="0" x2="0" y2="1">'
         . '<stop offset="0%" stop-color="#2dd4bf" stop-opacity="0.34"/>'
         . '<stop offset="100%" stop-color="#2dd4bf" stop-opacity="0"/>'
         . '</linearGradient>'
         . '<linearGradient id="' . $p . 'LineStroke" x1="0" y1="0" x2="1" y2="0">'
         . '<stop offset="0%" stop-color="#14b8a6"/>'
         . '<stop offset="55%" stop-color="#2dd4bf"/>'
         . '<stop offset="100%" stop-color="#38bdf8"/>'
         . '</linearGradient>'
         . '</defs>'
         . '<line x1="34" y1="24" x2="366" y2="24" class="mh-grid-line"/>'
         . '<line x1="34" y1="58" x2="366" y2="58" class="mh-grid-line"/>'
         . '<line x1="34" y1="92" x2="366" y2="92" class="mh-grid-line"/>'
         . '<line x1="34" y1="126" x2="366" y2="126" class="mh-grid-line"/>'
         . '<text x="26" y="27" text-anchor="end" class="mh-axis-lbl">6M</text>'
         . '<text x="26" y="61" text-anchor="end" class="mh-axis-lbl">4M</text>'
         . '<text x="26" y="95" text-anchor="end" class="mh-axis-lbl">2M</text>'
         . '<text x="26" y="129" text-anchor="end" class="mh-axis-lbl">0</text>'
         // SHA claims dashed secondary line
         . '<path class="mh-spline-secondary" d="M44 102 C88 98, 118 89, 154 84 C190 79, 226 83, 260 72 C294 61, 326 56, 356 49" fill="none" stroke="#38bdf8" stroke-width="1.8" stroke-dasharray="4 4" opacity="0.72"/>'
         // Main revenue area + animated line
         . '<path d="M44 86 C86 78, 114 66, 154 68 C194 70, 224 52, 260 47 C296 42, 326 36, 356 27 L356 126 L44 126 Z" fill="url(#' . $p . 'AreaFill)"/>'
         . '<path class="mh-spline-line" d="M44 86 C86 78, 114 66, 154 68 C194 70, 224 52, 260 47 C296 42, 326 36, 356 27" fill="none" stroke="url(#' . $p . 'LineStroke)" stroke-width="2.8" stroke-linecap="round"/>'
         // Data points
         . '<circle cx="44" cy="86" r="3.5" fill="#14b8a6"/>'
         . '<circle cx="154" cy="68" r="3.5" fill="#2dd4bf"/>'
         . '<circle cx="260" cy="47" r="3.5" fill="#2dd4bf"/>'
         . '<circle cx="356" cy="27" r="6" fill="rgba(56,189,248,0.28)" class="mh-pulse-ring"/>'
         . '<circle cx="356" cy="27" r="4" fill="#38bdf8" stroke="#061317" stroke-width="1.5"/>'
         . '<text x="354" y="16" text-anchor="end" class="mh-peak-lbl">KES 4.92M</text>'
         . '<text x="44" y="142" text-anchor="middle" class="mh-axis-lbl">Jul</text>'
         . '<text x="106" y="142" text-anchor="middle" class="mh-axis-lbl">Aug</text>'
         . '<text x="169" y="142" text-anchor="middle" class="mh-axis-lbl">Sep</text>'
         . '<text x="231" y="142" text-anchor="middle" class="mh-axis-lbl">Oct</text>'
         . '<text x="294" y="142" text-anchor="middle" class="mh-axis-lbl">Nov</text>'
         . '<text x="356" y="142" text-anchor="middle" class="mh-axis-lbl">Dec</text>'
         . '</svg>';
}

/**
 * Open the original 2-panel Asymmetric Split-Canvas Auth Portal (login.php & signup.php).
 *
 * Left panel : Living Clinical Spotlight (animated ECG, drifting bio-aurora, interactive 3-slide
 *              carousel for Vitals & Triage, Wards & Lab, and FEFO Pharmacy & IFRS).
 * Right panel: Crisp, focused auth workspace with Day/Night Shift toggle and smooth entrance.
 */
function public_auth_portal_open(string $pageTitle, string $activeMode = 'login'): void
{
    $modeLabel = $activeMode === 'signup' ? 'Request access' : 'Sign in';
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#040b0e">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <?= public_favicon_tag() ?>
    <?= public_theme_bootstrap_script() ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/forms.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/public.css')) ?>">
</head>

<body class="mh-public mh-portal-body">
    <div class="mh-aurora" aria-hidden="true">
        <span class="mh-orb mh-orb--1"></span>
        <span class="mh-orb mh-orb--2"></span>
        <span class="mh-orb mh-orb--3"></span>
    </div>

    <div class="mh-portal-split">

        <!-- ══════════ Left Canvas: Living Hospital Stage ══════════ -->
        <aside class="mh-portal-visual" aria-label="Interactive clinical system preview">
            <div class="mh-portal-visual-top">
                <a href="<?= e(url('index.php')) ?>" aria-label="<?= e(APP_NAME) ?> home">
                    <?= public_brand_mark('sm', 'Hospital & Pharmacy OS') ?>
                </a>
                <span class="mh-status-pill">
                    <span class="mh-live-dot" aria-hidden="true"></span>
                    <span>Clinical OS Ready</span>
                </span>
            </div>

            <div class="mh-portal-hero">
                <div class="mh-portal-ecg-wrap" aria-hidden="true">
                    <?= public_ecg_wave_svg('portalEcg', 'mh-ecg-svg') ?>
                </div>
                <h2 class="mh-portal-tagline">
                    Precision care, <span class="mh-gradient-word">zero handoff friction.</span>
                </h2>
                <p class="mh-portal-sub">
                    Uniting OPD triage, inpatient wards, clinical laboratory, FEFO batch dispensing,
                    SHA claims and IFRS books in one role-secured hospital platform.
                </p>
            </div>

            <!-- Interactive 3-Slide Clinical Spotlight Carousel -->
            <div class="mh-carousel" data-carousel data-carousel-ms="5500">
                <div class="mh-carousel-stage">

                    <!-- Slide 1: Live Vitals & Allergy Safety -->
                    <article class="mh-slide is-active" data-slide="0" aria-label="Vitals and patient safety preview">
                        <div class="mh-slide-head">
                            <span class="mh-slide-badge mh-slide-badge--teal">
                                <?= public_icon('heart-pulse', 'mh-ic mh-ic--xs') ?> OPD Triage &amp; Patient Safety
                            </span>
                            <span class="mh-slide-meta">Visit VST-0914 · Live</span>
                        </div>

                        <div class="mh-patient-banner">
                            <div class="mh-patient-id">
                                <span class="mh-patient-avatar">AW</span>
                                <div>
                                    <strong>Amina Wanjiku</strong>
                                    <span>PT-01842 · 34F · SHA Verified</span>
                                </div>
                            </div>
                            <span class="mh-allergy-alert">
                                <?= public_icon('alert', 'mh-ic mh-ic--xs') ?> Allergy: Sulfa
                            </span>
                        </div>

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
                                <span class="mh-vital-lbl">Blood Pressure</span>
                                <strong class="mh-vital-val">118/76</strong>
                            </div>
                            <div class="mh-vital-tile">
                                <span class="mh-vital-lbl">Temp</span>
                                <strong class="mh-vital-val">36.8<small>&deg;C</small></strong>
                            </div>
                        </div>

                        <div class="mh-slide-foot">
                            <span>Assigned to <strong>Dr. W. Kamau</strong> · Room 04</span>
                            <span class="mh-chip-ok">Chart synced</span>
                        </div>
                    </article>

                    <!-- Slide 2: IPD Wards & Clinical Lab -->
                    <article class="mh-slide" data-slide="1" aria-label="Wards and laboratory preview">
                        <div class="mh-slide-head">
                            <span class="mh-slide-badge mh-slide-badge--sky">
                                <?= public_icon('bed', 'mh-ic mh-ic--xs') ?> IPD Wards &amp; Lab Queue
                            </span>
                            <span class="mh-slide-meta">22 Beds · 4 Ready</span>
                        </div>

                        <div class="mh-ward-split">
                            <div class="mh-bed-matrix" aria-label="Sample ward bed occupancy">
                                <span class="mh-bed is-occ" title="Occupied">W1</span>
                                <span class="mh-bed is-occ">W2</span>
                                <span class="mh-bed is-occ">W3</span>
                                <span class="mh-bed is-free">W4</span>
                                <span class="mh-bed is-occ">W5</span>
                                <span class="mh-bed is-occ">W6</span>
                                <span class="mh-bed is-occ">M1</span>
                                <span class="mh-bed is-free">M2</span>
                                <span class="mh-bed is-occ">P1</span>
                                <span class="mh-bed is-occ">P2</span>
                                <span class="mh-bed is-prep">H1</span>
                                <span class="mh-bed is-free">H2</span>
                            </div>
                            <ul class="mh-mini-queue">
                                <li>
                                    <span>Complete Blood Count</span>
                                    <em class="mh-state-ok">Verified</em>
                                </li>
                                <li>
                                    <span>Malaria RDT &amp; Smear</span>
                                    <em class="mh-state-ok">Verified</em>
                                </li>
                                <li>
                                    <span>HbA1c Panel</span>
                                    <em class="mh-state-run">Running</em>
                                </li>
                            </ul>
                        </div>

                        <div class="mh-slide-foot">
                            <span>Bed occupancy <strong>82%</strong> · Avg lab TAT <strong>18m</strong></span>
                            <span class="mh-chip-ok">A4 PDFs ready</span>
                        </div>
                    </article>

                    <!-- Slide 3: FEFO Pharmacy & IFRS Ledger -->
                    <article class="mh-slide" data-slide="2" aria-label="FEFO pharmacy and IFRS accounting preview">
                        <div class="mh-slide-head">
                            <span class="mh-slide-badge mh-slide-badge--mint">
                                <?= public_icon('batches', 'mh-ic mh-ic--xs') ?> FEFO Batches &amp; IFRS Ledger
                            </span>
                            <span class="mh-slide-meta">Auto-allocated</span>
                        </div>

                        <div class="mh-fefo-list">
                            <div class="mh-fefo-row is-pick">
                                <div>
                                    <strong>Amoxicillin 500mg cap</strong>
                                    <span>Lot AMX-24B · Exp Oct 2027 · 48 left</span>
                                </div>
                                <span class="mh-fefo-tag mh-fefo-tag--pick">FEFO Next</span>
                            </div>
                            <div class="mh-fefo-row">
                                <div>
                                    <strong>Insulin Glargine 2–8&deg;C</strong>
                                    <span>Lot INS-08C · Cold Chain 4.2&deg;C</span>
                                </div>
                                <span class="mh-fefo-tag mh-fefo-tag--cold">Cold OK</span>
                            </div>
                            <div class="mh-fefo-row is-blocked">
                                <div>
                                    <strong>Paracetamol 500mg tab</strong>
                                    <span>Lot PCM-11A · Expired · Quarantined</span>
                                </div>
                                <span class="mh-fefo-tag mh-fefo-tag--block">Blocked</span>
                            </div>
                        </div>

                        <div class="mh-slide-foot">
                            <span>SHA + M-Pesa posted to <strong>General Ledger</strong></span>
                            <span class="mh-chip-ok">0.00 variance</span>
                        </div>
                    </article>

                </div>

                <!-- Carousel Interactive Progress Tabs -->
                <div class="mh-carousel-nav" role="tablist" aria-label="Preview highlights">
                    <button type="button" class="mh-carousel-tab is-active" data-slide-to="0" role="tab" aria-selected="true">
                        <span class="mh-carousel-tab-label">Vitals &amp; Triage</span>
                        <span class="mh-carousel-bar"><i></i></span>
                    </button>
                    <button type="button" class="mh-carousel-tab" data-slide-to="1" role="tab" aria-selected="false">
                        <span class="mh-carousel-tab-label">Wards &amp; Lab</span>
                        <span class="mh-carousel-bar"><i></i></span>
                    </button>
                    <button type="button" class="mh-carousel-tab" data-slide-to="2" role="tab" aria-selected="false">
                        <span class="mh-carousel-tab-label">FEFO &amp; IFRS</span>
                        <span class="mh-carousel-bar"><i></i></span>
                    </button>
                </div>
                <p class="mh-sample-caption">Illustrative clinical workflow preview · Sample figures.</p>
            </div>

            <div class="mh-portal-visual-foot">
                <span>9 Clinical &amp; Finance Roles</span>
                <span aria-hidden="true">&middot;</span>
                <span>2FA &amp; Immutable Audit Trail</span>
                <span aria-hidden="true">&middot;</span>
                <span>Powered by iMplenet Technologies</span>
            </div>
        </aside>

        <!-- ══════════ Right Canvas: Focused Auth Workspace ══════════ -->
        <main class="mh-portal-form-pane" aria-label="<?= e($modeLabel) ?> panel">
            <div class="mh-portal-form-top">
                <a href="<?= e(url('index.php')) ?>" class="mh-back-link">
                    <?= public_icon('arrow-left', 'mh-ic mh-ic--sm') ?>
                    <span>Overview</span>
                </a>
                <div class="mh-portal-top-right">
                    <?= public_theme_toggle_btn() ?>
                    <?php if ($activeMode === 'signup'): ?>
                        <a href="<?= e(url('login.php')) ?>" class="mh-top-pill">Sign in</a>
                    <?php else: ?>
                        <a href="<?= e(url('signup.php')) ?>" class="mh-top-pill">Request access</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mh-portal-card-wrap">
                <div class="mh-portal-card">
                    <a href="<?= e(url('index.php')) ?>" class="mh-portal-mobile-brand" aria-label="<?= e(APP_NAME) ?> home">
                        <?= public_brand_mark('md', 'Hospital & Pharmacy OS') ?>
                    </a>
    <?php
}

/**
 * Close the Split-Canvas Auth Portal.
 */
function public_auth_portal_close(): void
{
    $year = date('Y');
    ?>
                </div>
            </div>

            <footer class="mh-portal-form-foot">
                &copy; <?= e($year) ?> <?= e(APP_NAME) ?> &middot; Hospital &amp; Pharmacy Management &middot; All rights reserved
            </footer>
        </main>

    </div>

    <script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
    <script src="<?= e(asset('assets/js/public.js')) ?>" defer></script>
</body>

</html>
    <?php
}
