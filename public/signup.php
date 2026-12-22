<?php

/**
 * ============================================================
 *  Request staff access
 * ------------------------------------------------------------
 *  Accounts for this clinical & pharmacy system are created by
 *  an administrator rather than self-registered, so patient and
 *  financial records remain protected by explicit provisioning.
 *
 *  Deliberately does NOT reveal whether an account exists, and
 *  performs no unauthenticated state changes.
 * ============================================================
 */

// Reachable without a session: part of the sign-in flow.
define('APP_PUBLIC_PAGE', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/public_ui.php';

if (auth_check()) {
    redirect(default_landing_page());
}

public_auth_showcase_open('Request access', 'signup');
?>
                <h1 class="mh-auth-title">Request staff access</h1>
                <p class="mh-auth-lead">
                    Accounts for <?= e(APP_NAME) ?> are provisioned by your Facility Administrator
                    to keep patient charts, controlled stock and financial records protected.
                </p>

                <div class="mh-role-chips" aria-label="Supported hospital and pharmacy roles">
                    <span class="mh-role-chip">Clinician</span>
                    <span class="mh-role-chip">Pharmacist</span>
                    <span class="mh-role-chip">Nurse</span>
                    <span class="mh-role-chip">Lab Tech</span>
                    <span class="mh-role-chip">Reception</span>
                    <span class="mh-role-chip">Manager</span>
                </div>

                <ol class="mh-access-steps">
                    <li>
                        <span class="mh-access-num">1</span>
                        <div>
                            <strong>Contact your Facility Administrator</strong>
                            Share your full name, work email address and assigned clinical or administrative role.
                        </div>
                    </li>
                    <li>
                        <span class="mh-access-num">2</span>
                        <div>
                            <strong>Role-scoped provisioning</strong>
                            Your administrator creates your account under <strong>Users &rarr; Add User</strong> with least-privilege permissions.
                        </div>
                    </li>
                    <li>
                        <span class="mh-access-num">3</span>
                        <div>
                            <strong>Sign in to your clinical portal</strong>
                            Access visits, wards, lab orders, FEFO dispensing and reports with optional email 2FA.
                        </div>
                    </li>
                </ol>

                <div class="mh-auth-actions-stack">
                    <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Back to sign in</a>
                    <a class="mh-btn mh-btn--outline mh-btn--block" href="<?= e(url('index.php')) ?>#features">Explore hospital features</a>
                </div>
<?php
public_auth_showcase_close();
