<?php

/**
 * ============================================================
 *  Login
 * ------------------------------------------------------------
 *  Public page. Authenticates a user and starts a secure
 *  session. Already-authenticated users are redirected to their
 *  default landing page. CSRF-protected; login attempts are
 *  throttled.
 * ============================================================
 */

// Reachable without a session: this is the sign-in flow itself.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/public_ui.php';

// Already signed in? Go straight to the user's landing page.
if (auth_check()) {
    redirect(default_landing_page());
}

$errors = [];
$email  = '';

if (is_post()) {
    csrf_check();

    // A ceiling on how fast this form can be submitted at all,
    // whatever is typed into it. The account lockout in
    // auth_attempt() counts wrong passwords; this counts requests,
    // and so also covers someone hammering the form to make the
    // server hash passwords until it falls over.
    rate_limit_or_stop('login:' . client_ip(), 30, 300, 'sign-in attempts');

    $email    = input($_POST, 'email');
    $password = (string) ($_POST['password'] ?? '');
    $remember = isset($_POST['remember']);

    if ($email === '' || $password === '') {
        $errors[] = 'Please enter both your email and password.';
    } else {
        $result = auth_attempt($email, $password, $remember);

        /*  The password was right and a code is on its way. There is
         *  no session yet — see auth_attempt() — so this is not a
         *  signed-in person being sent somewhere, it is a stranger
         *  being sent to the one page their pending state can use. */
        if (!empty($result['two_factor'])) {
            redirect('verify.php');
        }

        if ($result['success']) {
            $target = $_SESSION['intended'] ?? default_landing_page();
            unset($_SESSION['intended']);
            $target = login_safe_target($target);
            flash('success', 'Welcome back!');
            redirect($target);
        }
        $errors[] = $result['message'];
    }
}

$flashes = flash_pull();

public_auth_portal_open('Sign in', 'login');
?>
                    <h1 class="mh-portal-title">Welcome back</h1>
                    <p class="mh-portal-lead">Sign in to access patient charts, wards, laboratory, FEFO dispensing and facility operations.</p>

                    <?php foreach ($flashes as $f): ?>
                        <div class="alert alert--<?= e($f['type']) ?>" role="status">
                            <span><?= e($f['message']) ?></span>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($errors): ?>
                        <div class="alert alert--error" role="alert">
                            <span><?= e(implode(' ', $errors)) ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="<?= e(url('login.php')) ?>" novalidate class="auth-form" autocomplete="on">
                        <?= csrf_field() ?>

                        <div class="form-group">
                            <label for="email" class="form-label">Email or username</label>
                            <input type="text" id="email" name="email" class="form-control"
                                   value="<?= e($email) ?>" required autofocus autocomplete="username"
                                   placeholder="you@facility.org or username">
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Password</label>
                            <div class="input-affix">
                                <input type="password" id="password" name="password" class="form-control"
                                       required autocomplete="current-password" placeholder="Enter your password">
                                <button type="button" class="affix-btn" data-toggle-password="password" aria-label="Show password">Show</button>
                            </div>
                        </div>

                        <div class="form-inline-between">
                            <label class="checkbox">
                                <input type="checkbox" name="remember" value="1">
                                <span>Keep me signed in</span>
                            </label>
                            <a class="auth-link" href="<?= e(url('forgot_password.php')) ?>">Forgot password?</a>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block">Sign in to portal</button>
                    </form>

                    <p class="auth-alt">
                        New to the facility?
                        <a class="auth-link" href="<?= e(url('signup.php')) ?>">Request staff access</a>
                    </p>
<?php
public_auth_portal_close();
