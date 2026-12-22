<?php

/**
 * ============================================================
 *  Insurance, SHA & Corporate Medical Claims
 * ------------------------------------------------------------
 *  Tracks hospital & pharmacy insurance claims from draft
 *  through submission, pre-authorisation, approval, partial
 *  approval, settlement and rejection (migration 072).
 * ============================================================
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/patients.php';
require_once __DIR__ . '/documents.php';

const INSURER_TYPES = [
    'sha'       => 'SHA (Social Health Authority)',
    'private'   => 'Private Health Insurance',
    'corporate' => 'Corporate Medical Scheme',
    'ngo'       => 'NGO / Sponsored Program',
];

const CLAIM_STATUSES = [
    'draft'              => 'Draft',
    'submitted'          => 'Submitted',
    'approved'           => 'Approved',
    'partially_approved' => 'Partially Approved',
    'paid'               => 'Settled / Paid',
    'rejected'           => 'Rejected',
];

function claim_next_number(): string
{
    if (function_exists('next_document_number') && table_exists('document_sequences')) {
        return next_document_number('insurance_claims', 'claim_number', 'CLM');
    }
    $year = date('Y');
    $n = (int) db_value(
        "SELECT COALESCE(MAX(NULLIF(regexp_replace(claim_number, '^CLM-\\d{4}-', ''), '')::INT), 0)
           FROM insurance_claims WHERE claim_number LIKE :p",
        [':p' => 'CLM-' . $year . '-%']
    );
    return sprintf('CLM-%s-%04d', $year, $n + 1);
}

/** Add an insurance / SHA / corporate payer. */
function insurer_create(array $in): array
{
    $name = trim((string) ($in['name'] ?? ''));
    if ($name === '') return ['ok' => false, 'message' => 'Insurer name is required.'];
    $type = array_key_exists((string) ($in['provider_type'] ?? ''), INSURER_TYPES)
        ? (string) $in['provider_type'] : 'private';
    try {
        db_run(
            'INSERT INTO insurance_providers (name, provider_type, contact_phone, contact_email)
             VALUES (:n, :t, :p, :e)',
            [
                ':n' => mb_substr($name, 0, 140),
                ':t' => $type,
                ':p' => mb_substr(trim((string) ($in['contact_phone'] ?? '')), 0, 40) ?: null,
                ':e' => mb_substr(trim((string) ($in['contact_email'] ?? '')), 0, 160) ?: null,
            ]
        );
        return ['ok' => true, 'message' => "Insurer $name added."];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Could not add insurer (name may already exist).'];
    }
}

/** Create a new insurance / SHA claim. */
function claim_create(array $in): array
{
    $providerId = (int) ($in['provider_id'] ?? 0);
    $patientId  = (int) ($in['patient_id'] ?? 0);
    $memberNo   = trim((string) ($in['member_number'] ?? ''));
    $claimed    = round((float) ($in['claimed_amount'] ?? 0), 2);
    $copay      = max(0.0, round((float) ($in['patient_copay'] ?? 0), 2));

    if ($providerId <= 0) return ['ok' => false, 'message' => 'Select an insurer / SHA scheme.'];
    if ($patientId <= 0 || !patient_get($patientId)) return ['ok' => false, 'message' => 'Select a registered patient.'];
    if ($memberNo === '') return ['ok' => false, 'message' => 'Member / SHA number is required.'];
    if ($claimed <= 0) return ['ok' => false, 'message' => 'Claimed amount must be greater than zero.'];

    $serviceDate = trim((string) ($in['service_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $serviceDate)) $serviceDate = date('Y-m-d');

    $status = ($in['status'] ?? 'submitted') === 'draft' ? 'draft' : 'submitted';
    $subAt  = $status === 'submitted' ? 'NOW()' : 'NULL';
    $num    = claim_next_number();

    try {
        $cid = (int) db_value(
            "INSERT INTO insurance_claims
                (claim_number, provider_id, patient_id, visit_id, invoice_id,
                 member_number, preauth_code, service_date, claimed_amount,
                 patient_copay, status, submitted_at, notes, created_by)
             VALUES
                (:num, :prov, :pid, :vid, :iid,
                 :mem, :pre, :dt, :amt,
                 :copay, :st, $subAt, :notes, :by)
             RETURNING claim_id",
            [
                ':num'   => $num,
                ':prov'  => $providerId,
                ':pid'   => $patientId,
                ':vid'   => (int) ($in['visit_id'] ?? 0) ?: null,
                ':iid'   => (int) ($in['invoice_id'] ?? 0) ?: null,
                ':mem'   => mb_substr($memberNo, 0, 60),
                ':pre'   => mb_substr(trim((string) ($in['preauth_code'] ?? '')), 0, 60) ?: null,
                ':dt'    => $serviceDate,
                ':amt'   => $claimed,
                ':copay' => $copay,
                ':st'    => $status,
                ':notes' => trim((string) ($in['notes'] ?? '')) ?: null,
                ':by'    => current_user()['id'] ?? null,
            ]
        );
        if (function_exists('audit_log')) {
            audit_log('claim_created', 'insurance_claim', $cid);
        }
        return ['ok' => true, 'message' => "Claim $num recorded.", 'claim_id' => $cid];
    } catch (Throwable $e) {
        error_log('[CLAIMS] create failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Could not save insurance claim.'];
    }
}

/** Update claim adjudication status, approved amount or rejection reason. */
function claim_update_status(int $claimId, array $in): array
{
    $status = (string) ($in['status'] ?? '');
    if (!array_key_exists($status, CLAIM_STATUSES)) {
        return ['ok' => false, 'message' => 'Invalid claim status.'];
    }
    $claim = db_one('SELECT * FROM insurance_claims WHERE claim_id = :id', [':id' => $claimId]);
    if (!$claim) return ['ok' => false, 'message' => 'Claim not found.'];

    $approved = isset($in['approved_amount']) && trim((string) $in['approved_amount']) !== ''
        ? max(0.0, round((float) $in['approved_amount'], 2))
        : ($status === 'approved' || $status === 'paid' ? (float) ($claim['approved_amount'] ?? $claim['claimed_amount']) : $claim['approved_amount']);

    $reason = mb_substr(trim((string) ($in['rejection_reason'] ?? $claim['rejection_reason'] ?? '')), 0, 255) ?: null;
    $subSql = $status === 'submitted' ? 'COALESCE(submitted_at, NOW())' : 'submitted_at';
    $setSql = $status === 'paid' ? 'COALESCE(settled_at, NOW())' : 'settled_at';

    db_run(
        "UPDATE insurance_claims
            SET status = :s, approved_amount = :app, rejection_reason = :rej,
                submitted_at = $subSql, settled_at = $setSql, updated_at = NOW()
          WHERE claim_id = :id",
        [':s' => $status, ':app' => $approved, ':rej' => $reason, ':id' => $claimId]
    );
    if (function_exists('audit_log')) {
        audit_log('claim_' . $status, 'insurance_claim', $claimId);
    }
    return ['ok' => true, 'message' => 'Claim ' . $claim['claim_number'] . ' updated to ' . CLAIM_STATUSES[$status] . '.'];
}

/** Aggregate headline KPIs for the Insurance & SHA Claims module. */
function claims_summary(): array
{
    $empty = ['total_claims' => 0, 'pending_amount' => 0.0, 'approved_unpaid' => 0.0, 'paid_amount' => 0.0, 'rejected_count' => 0];
    if (!table_exists('insurance_claims')) return $empty;
    $r = db_one(
        "SELECT COUNT(*) AS total_claims,
                COALESCE(SUM(claimed_amount) FILTER (WHERE status IN ('draft', 'submitted')), 0) AS pending_amt,
                COALESCE(SUM(COALESCE(approved_amount, claimed_amount)) FILTER (WHERE status IN ('approved', 'partially_approved')), 0) AS app_unpaid,
                COALESCE(SUM(COALESCE(approved_amount, claimed_amount)) FILTER (WHERE status = 'paid'), 0) AS paid_amt,
                COUNT(*) FILTER (WHERE status = 'rejected') AS rej_cnt
           FROM insurance_claims"
    );
    return [
        'total_claims'    => (int) ($r['total_claims'] ?? 0),
        'pending_amount'  => (float) ($r['pending_amt'] ?? 0),
        'approved_unpaid' => (float) ($r['app_unpaid'] ?? 0),
        'paid_amount'     => (float) ($r['paid_amt'] ?? 0),
        'rejected_count'  => (int) ($r['rej_cnt'] ?? 0),
    ];
}
