<?php

/**
 * ============================================================
 *  Sign-in code
 * ------------------------------------------------------------
 *  The second half of signing in. Reachable without a session
 *  because there is no session yet — the password was accepted
 *  and nothing was granted for it.
 *
 *  What a visitor holds here is a pending state naming one user
 *  id. Without it this page is a redirect back to the sign-in
 *  form and nothing else: no code can be requested, none can be
 *  checked, and no account can be named from outside.
 * ============================================================
 */

// Reachable without a session: this is the sign-in flow itself.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/public_ui.php';

// Already through? Nothing to do here.
if (auth_check()) {
    redirect(default_landing_page());
}

/*  Two-factor switched off while somebody was part way through it.
 *
 *  This page used to ask only whether a pending sign-in existed,
 *  never whether a code was still being required. So turning
 *  two-factor off left anybody already at this box still at it,
 *  waiting for a code that nothing was going to send any more —
 *  and the state outlives a redeploy, because sessions are kept in
 *  the database rather than in the container.
 *
 *  The same applies when the mail configuration goes away:
 *  two_factor_required() reports false once SMTP is unset, and
 *  then holding somebody at a code box is asking them for
 *  something the application has decided it does not want.
 *
 *  Let the pending state go and send them back to sign in. The
 *  password alone is now enough, by the operator's own setting.  */
if (!two_factor_required()) {
    two_factor_abandon();
    flash('success', 'Two-step sign-in is switched off. Please sign in with your password.');
    redirect('login.php');
}

$pending = two_factor_pending();
if (!$pending) {
    flash('error', 'Please sign in again.');
    redirect('login.php');
}

$errors = [];
$notice = '';

if (is_post()) {
    csrf_check();

    /*  The same ceiling the sign-in form has. The per-code attempt
     *  limit stops one code being guessed; this stops a machine
     *  cycling password, code, password, code to get fresh codes to
     *  guess at. */
    rate_limit_or_stop('verify:' . client_ip(), 30, 300, 'code attempts');

    if (($_POST['_action'] ?? '') === 'resend') {
        $again = two_factor_resend();
        if ($again['sent']) {
            $notice = $again['message'];
            $pending = two_factor_pending();
        } else {
            $errors[] = $again['message'];
            if (!two_factor_pending()) {
                flash('error', $again['message']);
                redirect('login.php');
            }
        }
    } else {
        $result = two_factor_verify((string) ($_POST['code'] ?? ''));
        if ($result['success']) {
            $target = $_SESSION['intended'] ?? default_landing_page();
            unset($_SESSION['intended']);
            flash('success', $result['message']);
            redirect(login_safe_target($target));
        }
        $errors[] = $result['message'];
        // The pending state may have been torn up by that attempt.
        if (!two_factor_pending()) {
            flash('error', $result['message']);
            redirect('login.php');
        }
    }
}

// Which inbox to open, without printing the address in full on a
// page anybody who has the password can reach.
$sentTo = two_factor_mask((string) db_value(
    "SELECT email FROM users WHERE user_id = :id", [':id' => (int) $pending['user_id']]
));
$minutes = (int) ceil(TWO_FACTOR_CODE_TTL / 60);
$flashes = flash_pull();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#040b0e">
    <title>Sign-in code · <?= e(APP_NAME) ?></title>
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
        <a href="<?= e(url('logout.php')) ?>" class="mh-back-link">
            <?= public_icon('arrow-left', 'mh-ic mh-ic--sm') ?>
            <span>Start again</span>
        </a>
        <?= public_theme_toggle_btn() ?>
    </div>

    <main class="mh-centered-main">
        <div class="mh-portal-card">
            <a href="<?= e(url('index.php')) ?>" class="mh-centered-brand" aria-label="<?= e(APP_NAME) ?> home">
                <?= public_brand_mark('lg', 'Hospital & Pharmacy OS') ?>
            </a>

            <h1 class="mh-portal-title">Check your email</h1>
            <p class="mh-portal-lead">
                We sent a <?= (int) TWO_FACTOR_CODE_DIGITS ?>-digit code to
                <strong><?= e($sentTo) ?></strong>. It lasts <?= $minutes ?> minutes.
            </p>

            <?php foreach ($flashes as $f): ?>
                <div class="alert alert--<?= e($f['type']) ?>"><span><?= e($f['message']) ?></span></div>
            <?php endforeach; ?>

            <?php if ($notice !== ''): ?>
                <div class="alert alert--success"><span><?= e($notice) ?></span></div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert--error"><span><?= e(implode(' ', $errors)) ?></span></div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('verify.php')) ?>" novalidate class="auth-form">
                <?= csrf_field() ?>

                <div class="form-group">
                    <label for="code" class="form-label">Sign-in code</label>
                    <?php /*  inputmode numeric brings up the number pad on a
                              phone; autocomplete one-time-code lets iOS and
                              Android offer the code straight from the
                              notification, which is the difference between
                              this being a nuisance and being nothing.     */ ?>
                    <input type="text" id="code" name="code" class="form-control code-input"
                           required autofocus autocomplete="one-time-code"
                           inputmode="numeric" pattern="[0-9]*"
                           maxlength="<?= (int) TWO_FACTOR_CODE_DIGITS ?>"
                           placeholder="<?= str_repeat('0', (int) TWO_FACTOR_CODE_DIGITS) ?>">
                </div>

                <button type="submit" class="btn btn-primary btn-block">Sign in</button>
            </form>

            <form method="POST" action="<?= e(url('verify.php')) ?>" class="auth-form">
                <?= csrf_field() ?>
                <input type="hidden" name="_action" value="resend">
                <button type="submit" class="btn btn-ghost btn-block">Send another code</button>
            </form>

            <p class="auth-alt">
                Wrong account?
                <a class="auth-link" href="<?= e(url('logout.php')) ?>">Start again</a>
            </p>
        </div>
    </main>

    <footer class="mh-portal-form-foot" style="padding: 0 24px 20px; position: relative; z-index: 2;">
        &copy; <?= date('Y') ?> <?= e(APP_NAME) ?> &middot; Hospital &amp; Pharmacy Management &middot; All rights reserved
    </footer>

    <script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
    <script src="<?= e(asset('assets/js/public.js')) ?>" defer></script>
</body>

</html>
