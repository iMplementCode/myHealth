<?php

/**
 * ============================================================
 *  Request access
 * ------------------------------------------------------------
 *  Placeholder. The link exists on the sign-in page so the
 *  journey is visible, but the flow itself is a later phase —
 *  accounts are created by an administrator rather than
 *  self-registered, since this is internal business software.
 *
 *  Deliberately does NOT reveal whether an account exists, and
 *  performs no action, so nothing here can be probed.
 * ============================================================
 */

// Reachable without a session: part of the sign-in flow.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';

if (auth_check()) {
    redirect(default_landing_page());
}

$year = date('Y');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f766e">
    <title>Request access · <?= e(APP_NAME) ?></title>
    <script nonce="<?= csp_nonce() ?>">(function(){try{if(localStorage.getItem('myhealth-theme')==='dark'){document.documentElement.setAttribute('data-theme','dark');}}catch(e){}})();</script>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/forms.css')) ?>">
</head>

<body class="auth-body">
    <div class="auth-wrap">
        <div class="auth-card">
            <div class="auth-brand">
                <span class="brand-mark brand-mark--lg" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6v6h6v6h-6v6H9v-6H3V9h6V3z"/></svg>
                </span>
                <span class="auth-brand-text">
                    <span class="auth-brand-name">my<span class="brand-accent">Health</span></span>
                    <span class="auth-brand-sub">Pharmacy &amp; Hospital Management</span>
                </span>
            </div>

            <h1 class="auth-title">Request access</h1>
            <p class="auth-lead">Accounts for this system are created by an administrator.</p>

            <div class="alert alert--info" role="status">
                <span>This is internal clinical software, so there is no public
                sign-up. Ask an administrator to create an account for you &mdash;
                they can do it from <strong>Users &rarr; Add User</strong>.</span>
            </div>

            <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Back to sign in</a>
        </div>

        <p class="auth-foot">&copy; <?= $year ?> <?= e(APP_NAME) ?> · All rights reserved</p>
    </div>
</body>

</html>
