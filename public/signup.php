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

// Reachable without a session: part of the sign-in flow (stateless read-only page).
define('APP_PUBLIC_PAGE', true);
define('APP_PUBLIC_STATELESS', true);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/public_ui.php';

if (auth_check()) {
    redirect(default_landing_page());
}

public_auth_portal_open('Request access', 'signup');
?>
                    <h1 class="mh-portal-title">Request staff access</h1>
                    <p class="mh-portal-lead">
                        To protect clinical charts, controlled medicines and financial ledgers,
                        <?= e(APP_NAME) ?> accounts are provisioned directly by your Facility Administrator.
                    </p>

                    <!-- Interactive Role Scope Explorer -->
                    <div class="mh-role-explorer" data-role-explorer>
                        <span class="mh-role-picker-lbl">Preview role permissions</span>
                        <div class="mh-role-tabs" role="tablist" aria-label="Hospital and pharmacy roles">
                            <button type="button" class="mh-role-btn is-active" data-role-key="clinician" role="tab" aria-selected="true">Clinician</button>
                            <button type="button" class="mh-role-btn" data-role-key="pharmacist" role="tab" aria-selected="false">Pharmacist</button>
                            <button type="button" class="mh-role-btn" data-role-key="nurse" role="tab" aria-selected="false">Nurse</button>
                            <button type="button" class="mh-role-btn" data-role-key="lab" role="tab" aria-selected="false">Lab Tech</button>
                            <button type="button" class="mh-role-btn" data-role-key="reception" role="tab" aria-selected="false">Reception</button>
                            <button type="button" class="mh-role-btn" data-role-key="manager" role="tab" aria-selected="false">Manager</button>
                        </div>
                        <div class="mh-role-stage">
                            <div class="mh-role-detail is-active" data-role-panel="clinician" role="tabpanel" aria-hidden="false">
                                <strong>Clinician / Doctor</strong>
                                OPD consultations &amp; triage, patient charts, e-prescriptions, IPD ward admissions, laboratory orders and appointment schedules.
                            </div>
                            <div class="mh-role-detail" data-role-panel="pharmacist" role="tabpanel" aria-hidden="true">
                                <strong>Pharmacist</strong>
                                Dispensing counter, FEFO batch &amp; expiry control, prescriptions fulfillment, controlled drugs register, procurement GRNs and SHA billing.
                            </div>
                            <div class="mh-role-detail" data-role-panel="nurse" role="tabpanel" aria-hidden="true">
                                <strong>Nurse</strong>
                                Triage vitals, allergy capture, IPD ward &amp; bed management, inpatient progress notes, lab tracking and medication reviews.
                            </div>
                            <div class="mh-role-detail" data-role-panel="lab" role="tabpanel" aria-hidden="true">
                                <strong>Laboratory Technician</strong>
                                Lab test catalog, incoming clinical lab orders, result verification and printable A4 diagnostic reports linked to visits.
                            </div>
                            <div class="mh-role-detail" data-role-panel="reception" role="tabpanel" aria-hidden="true">
                                <strong>Receptionist</strong>
                                Patient registration (National ID &amp; SHA), appointments, visit check-in, ward bed availability and counter invoicing/claims.
                            </div>
                            <div class="mh-role-detail" data-role-panel="manager" role="tabpanel" aria-hidden="true">
                                <strong>Facility Manager</strong>
                                Full clinical oversight plus Cash Book, Daily Position, IFRS Balance Sheet, Profit &amp; Loss, Cash Flow, Hospital Analytics and HR/Leave.
                            </div>
                        </div>
                    </div>

                    <ol class="mh-access-steps">
                        <li>
                            <span class="mh-step-dot-num">1</span>
                            <div>
                                <strong>Contact your Facility Administrator</strong>
                                Provide your full name, work email and assigned clinical or finance role.
                            </div>
                        </li>
                        <li>
                            <span class="mh-step-dot-num">2</span>
                            <div>
                                <strong>Provisioned under Users &rarr; Add User</strong>
                                Your administrator issues scoped credentials and enables optional email 2FA.
                            </div>
                        </li>
                        <li>
                            <span class="mh-step-dot-num">3</span>
                            <div>
                                <strong>Sign in to your role workspace</strong>
                                Land directly on the screens built for your daily shift.
                            </div>
                        </li>
                    </ol>

                    <div class="mh-stack-btns">
                        <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Back to sign in</a>
                        <a class="mh-btn mh-btn--glass mh-btn--block" href="<?= e(url('index.php')) ?>#modules">Explore clinical modules</a>
                    </div>
<?php
public_auth_portal_close();
