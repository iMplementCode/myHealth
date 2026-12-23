<?php

/**
 * ============================================================
 *  Forgot your password — ask for a link
 * ------------------------------------------------------------
 *  Takes an email address and, if it belongs to an active
 *  account, emails a single-use link. See includes/password_reset.php
 *  for why every path out of here says the same thing.
 *
 *  Reachable without a session, obviously — somebody who could
 *  sign in would not be here.
 * ============================================================
 */

// Reachable without a session: part of the sign-in flow.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/password_reset.php';
require_once __DIR__ . '/../includes/public_ui.php';

if (auth_check()) {
    redirect(default_landing_page());
}

$message   = null;
$isError   = false;
$available = password_reset_available();

if (is_post()) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $message = 'That form had gone stale. Please try again.';
        $isError = true;
    } else {
        $result  = password_reset_request((string) ($_POST['email'] ?? ''));
        $message = $result['message'];
        $isError = !$result['ok'];
    }
}

$year = date('Y');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#040b0e">
    <title>Reset your password · <?= e(APP_NAME) ?></title>
    <?= public_favicon_tag() ?>
    <?= public_theme_bootstrap_script() ?>
    <link rel="stylesheet" href="<?= e(asset('assets/css/style.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/forms.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/public.css')) ?>">
</head>

<body class="mh-public mh-centered-auth">
    <div class="mh-aurora" aria-hidden="true">
        <span class="mh-orb mh-orb--1"></span>
        <span class="mh-orb mh-orb--2"></span>
    </div>

    <div class="mh-centered-top">
        <a href="<?= e(url('login.php')) ?>" class="mh-back-link">
            <?= public_icon('arrow-left', 'mh-ic mh-ic--sm') ?>
            <span>Back to sign in</span>
        </a>
        <?= public_theme_toggle_btn() ?>
    </div>

    <main class="mh-centered-main">
        <div class="mh-portal-card">
            <a href="<?= e(url('index.php')) ?>" class="mh-centered-brand" aria-label="<?= e(APP_NAME) ?> home">
                <?= public_brand_mark('lg', 'Hospital & Pharmacy OS') ?>
            </a>

            <h1 class="mh-portal-title">Reset your password</h1>

            <?php if ($message !== null): ?>
                <div class="alert alert--<?= $isError ? 'error' : 'success' ?>" role="status">
                    <span><?= e($message) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!$available): ?>

                <p class="auth-lead">Password reset by email is not switched on for this system.</p>
                <div class="alert alert--info" role="status">
                    <span>Ask an administrator to set a new password for you from
                    <strong>Users &rarr; Manage Users</strong>.</span>
                </div>

            <?php else: ?>

                <p class="auth-lead">
                    Type the email address on your account and we will send you a link
                    to set a new one. The link works once and lasts an hour.
                </p>

                <form method="POST" autocomplete="on" class="auth-form">
                    <?= csrf_field() ?>
                    <div class="form-group">
                        <label class="form-label" for="email">Email address</label>
                        <input type="email" id="email" name="email" class="form-control"
                               autocomplete="username" required autofocus
                               value="<?= e((string) ($_POST['email'] ?? '')) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Send me a link</button>
                </form>

            <?php endif; ?>

            <p class="auth-alt">
                <a class="auth-link" href="<?= e(url('login.php')) ?>">Back to sign in</a>
            </p>
        </div>
    </main>

    <footer class="mh-portal-form-foot" style="padding: 0 24px 20px; position: relative; z-index: 2;">
        &copy; <?= $year ?> <?= e(APP_NAME) ?> &middot; Hospital &amp; Pharmacy Management &middot; All rights reserved
    </footer>

    <script src="<?= e(asset('assets/js/public.js')) ?>" defer></script>
</body>

</html>
