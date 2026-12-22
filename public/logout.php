<?php

/**
 * ============================================================
 *  Logout
 * ------------------------------------------------------------
 *  Destroys the session and any remember-me token, then sends
 *  the user back to the login page.
 * ============================================================
 */

// Reachable without a session: this is the sign-in flow itself.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';

// Protect authenticated users from cross-site logout CSRF (e.g.
// <img src="/logout.php"> on a third-party site). Signed-in logouts
// must arrive via POST with a valid CSRF token.
if (auth_check()) {
    if (!is_post() || !csrf_verify($_POST['csrf_token'] ?? null)) {
        audit_log('security.logout_csrf_blocked', 'users', current_user()['id'] ?? null, [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'ip'     => client_ip(),
        ]);
        flash('warning', 'Please use the Sign out button to end your session.');
        redirect(default_landing_page());
    }
}

// Why we are here decides what the sign-in page says. An idle
// sign-out is not something the user did, and telling them
// "you have been signed out" for it reads like a fault.
$idle = (($_POST['reason'] ?? $_GET['reason'] ?? '') === 'idle');

auth_logout();

// Start a fresh session so we can show a confirmation flash.
auth_start_session();
if ($idle) {
    flash('info', sprintf(
        'You were signed out after %d minutes without activity.',
        IDLE_TIMEOUT_MINUTES
    ));
} else {
    flash('success', 'You have been signed out.');
}

redirect('login.php');
