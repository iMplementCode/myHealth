<?php

/**
 * ============================================================
 *  PatientIdentityValidator — OOP Identity & Guardian Policy
 * ------------------------------------------------------------
 *  Enforces unique National ID and SHA numbers across patients,
 *  allowing shared ID/SHA ONLY when registering a minor child
 *  (< 18 years) under their Parent or Legal Guardian.
 *
 *  Mirrors the PostgreSQL partial unique indexes and trigger in
 *  migration 074 so users receive immediate, clear messages and
 *  concurrent writes stay race-condition safe.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Clinical;

use DateTimeImmutable;
use MyHealth\Core\Database\Repository;
use PDOException;
use Throwable;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class PatientIdentityValidator extends Repository
{
    public const CHILD_MAX_AGE_YEARS = 18;

    public const GUARDIAN_RELATIONSHIPS = [
        'parent'   => 'Parent',
        'guardian' => 'Legal Guardian',
    ];

    protected function table(): string
    {
        return 'patients';
    }

    protected function primaryKey(): string
    {
        return 'patient_id';
    }

    /** Normalize an ID / SHA value for duplicate comparison (strip spaces, uppercase). */
    public static function normalizeIdentifier(?string $value): ?string
    {
        $clean = trim((string) ($value ?? ''));
        if ($clean === '') {
            return null;
        }
        $compact = preg_replace('/\s+/', '', $clean) ?? $clean;
        return $compact === '' ? null : mb_strtoupper($compact);
    }

    /** Exact calendar age check (< 18 years). */
    public static function isMinor(?string $dob, ?DateTimeImmutable $asOf = null): bool
    {
        if ($dob === null || trim($dob) === '') {
            return false;
        }
        try {
            $born = new DateTimeImmutable($dob);
        } catch (Throwable) {
            return false;
        }
        $now = $asOf ?? new DateTimeImmutable('today');
        if ($born > $now) {
            return false;
        }
        return $born->diff($now)->y < self::CHILD_MAX_AGE_YEARS;
    }

    /**
     * Validate National ID, SHA number, and child/guardian rules.
     *
     * @param  array<string, mixed> $input
     * @return array{
     *     ok: bool,
     *     message: string,
     *     data: array{
     *         national_id: ?string,
     *         sha_number: ?string,
     *         is_dependent: bool,
     *         guardian_patient_id: ?int,
     *         guardian_name: ?string,
     *         guardian_relationship: ?string,
     *         guardian_phone: ?string,
     *         link_child_ids: list<int>
     *     }
     * }
     */
    public function validate(array $input, ?int $editingId = null): array
    {
        $fail = static fn(string $msg): array => ['ok' => false, 'message' => $msg, 'data' => []];

        $first = trim((string) ($input['first_name'] ?? ''));
        $last  = trim((string) ($input['last_name'] ?? ''));
        $fullNameNorm = mb_strtolower(trim($first . ' ' . $last));

        $dob       = trim((string) ($input['date_of_birth'] ?? '')) ?: null;
        $rawNid    = trim((string) ($input['national_id'] ?? '')) ?: null;
        $rawSha    = trim((string) ($input['sha_number'] ?? '')) ?: null;
        $nidNorm   = self::normalizeIdentifier($rawNid);
        $shaNorm   = self::normalizeIdentifier($rawSha);

        $rawDep = $input['is_dependent'] ?? false;
        $isDependent = is_bool($rawDep)
            ? $rawDep
            : in_array(strtolower(trim((string) $rawDep)), ['1', 'true', 't', 'yes', 'on'], true);

        $guardianIdRaw = $input['guardian_patient_id'] ?? null;
        $guardianId    = ($guardianIdRaw !== null && $guardianIdRaw !== '' && (int) $guardianIdRaw > 0)
            ? (int) $guardianIdRaw
            : null;
        $guardianRel   = strtolower(trim((string) ($input['guardian_relationship'] ?? ''))) ?: null;
        $guardianName  = trim((string) ($input['guardian_name'] ?? '')) ?: null;
        $guardianPhone = trim((string) ($input['guardian_phone'] ?? '')) ?: null;

        $selfId   = $editingId ?? -1;
        $existing = $editingId !== null ? $this->findById($editingId) : null;
        $linkChildIds = [];

        if ($isDependent) {
            if ($dob === null) {
                return $fail('Date of birth is required when registering a child dependant.');
            }

            // Re-check minor age on new registrations or whenever identity/guardian fields change.
            $needsAgeCheck = ($existing === null)
                || (!(bool) ($existing['is_dependent'] ?? false))
                || ((string) ($existing['date_of_birth'] ?? '') !== $dob)
                || (self::normalizeIdentifier($existing['national_id'] ?? null) !== $nidNorm)
                || (self::normalizeIdentifier($existing['sha_number'] ?? null) !== $shaNorm)
                || ((int) ($existing['guardian_patient_id'] ?? 0) !== (int) ($guardianId ?? 0));

            if ($needsAgeCheck && !self::isMinor($dob)) {
                return $fail('Only children under 18 years old can be registered as a dependant sharing a parent or guardian ID/SHA number.');
            }

            if ($guardianRel === null || !array_key_exists($guardianRel, self::GUARDIAN_RELATIONSHIPS)) {
                return $fail('Please select whether the person registering this child is a Parent or Legal Guardian.');
            }

            if ($guardianId !== null) {
                if ($editingId !== null && $guardianId === $editingId) {
                    return $fail('A patient cannot be linked as their own parent or guardian.');
                }
                $guardianRow = $this->findById($guardianId);
                if (!$guardianRow) {
                    return $fail('The selected parent or guardian patient record was not found.');
                }
                if (!empty($guardianRow['is_dependent'])) {
                    return $fail('A child dependant cannot be linked as a parent or guardian.');
                }
                if ($guardianName === null) {
                    $guardianName = trim(((string) ($guardianRow['first_name'] ?? '')) . ' ' . ((string) ($guardianRow['last_name'] ?? '')));
                }
                if ($guardianPhone === null && !empty($guardianRow['phone'])) {
                    $guardianPhone = (string) $guardianRow['phone'];
                }
            }

            if ($guardianId === null && $guardianName === null) {
                return $fail('Enter the parent or guardian full name, or link their existing patient record.');
            }

            // Match National ID against registered primary (adult) patients
            if ($nidNorm !== null) {
                $primaryNid = $this->findPrimaryByIdentifier('national_id', $nidNorm, $selfId);
                if ($primaryNid !== null) {
                    $ownerId = (int) $primaryNid['patient_id'];
                    if ($guardianId !== null && $guardianId !== $ownerId) {
                        return $fail(sprintf(
                            'National ID "%s" belongs to %s (%s), not the selected parent or guardian.',
                            $rawNid,
                            self::formatName($primaryNid),
                            $primaryNid['patient_number']
                        ));
                    }
                    $guardianId = $ownerId;
                    if ($guardianName === null) {
                        $guardianName = self::formatName($primaryNid);
                    }
                    if ($guardianPhone === null && !empty($primaryNid['phone'])) {
                        $guardianPhone = (string) $primaryNid['phone'];
                    }
                }
            }

            // Match SHA number against registered primary (adult) patients
            if ($shaNorm !== null) {
                $primarySha = $this->findPrimaryByIdentifier('sha_number', $shaNorm, $selfId);
                if ($primarySha !== null) {
                    $ownerId = (int) $primarySha['patient_id'];
                    if ($guardianId !== null && $guardianId !== $ownerId) {
                        return $fail(sprintf(
                            'SHA number "%s" belongs to %s (%s), not the selected parent or guardian.',
                            $rawSha,
                            self::formatName($primarySha),
                            $primarySha['patient_number']
                        ));
                    }
                    $guardianId = $ownerId;
                    if ($guardianName === null) {
                        $guardianName = self::formatName($primarySha);
                    }
                    if ($guardianPhone === null && !empty($primarySha['phone'])) {
                        $guardianPhone = (string) $primarySha['phone'];
                    }
                }
            }

            // Ensure sibling-only sharing when another dependent child already holds that ID/SHA
            foreach ([['national_id', $nidNorm, $rawNid, 'National ID'], ['sha_number', $shaNorm, $rawSha, 'SHA number']] as [$col, $norm, $raw, $label]) {
                if ($norm === null) {
                    continue;
                }
                $childMatch = $this->findDependentByIdentifier($col, $norm, $selfId);
                if ($childMatch === null) {
                    continue;
                }
                $otherGid  = $childMatch['guardian_patient_id'] !== null ? (int) $childMatch['guardian_patient_id'] : null;
                $otherName = mb_strtolower(trim((string) ($childMatch['guardian_name'] ?? '')));
                $thisName  = mb_strtolower(trim((string) ($guardianName ?? '')));

                $sameGuardian = ($guardianId !== null && $otherGid === $guardianId)
                    || ($guardianId === null && $otherGid === null && $thisName !== '' && $thisName === $otherName);

                if (!$sameGuardian) {
                    return $fail(sprintf(
                        '%s "%s" is already registered to a child dependant (%s) under a different parent or guardian.',
                        $label,
                        $raw,
                        $childMatch['patient_number']
                    ));
                }
            }
        } else {
            // Standard (non-dependent) patient: National ID and SHA must be unique
            $guardianId    = null;
            $guardianRel   = null;
            $guardianName  = null;
            $guardianPhone = null;

            foreach ([['national_id', $nidNorm, $rawNid, 'National ID'], ['sha_number', $shaNorm, $rawSha, 'SHA number']] as [$col, $norm, $raw, $label]) {
                if ($norm === null) {
                    continue;
                }

                $dupPrimary = $this->findPrimaryByIdentifier($col, $norm, $selfId);
                if ($dupPrimary !== null) {
                    return $fail(sprintf(
                        '%s "%s" is already registered to %s (%s). Two patients cannot share the same %s unless registering a child under a parent or guardian.',
                        $label,
                        $raw,
                        self::formatName($dupPrimary),
                        $dupPrimary['patient_number'],
                        $label
                    ));
                }

                // Check if any dependent child already uses this ID/SHA
                $depRows = $this->findAllDependentsByIdentifier($col, $norm, $selfId);
                foreach ($depRows as $dep) {
                    $depGid  = $dep['guardian_patient_id'] !== null ? (int) $dep['guardian_patient_id'] : null;
                    $depName = mb_strtolower(trim((string) ($dep['guardian_name'] ?? '')));
                    if ($depGid !== null && $depGid !== $selfId) {
                        return $fail(sprintf(
                            '%s "%s" is already linked to another parent or guardian\'s child (%s).',
                            $label,
                            $raw,
                            $dep['patient_number']
                        ));
                    }
                    if ($depGid === null) {
                        if ($depName === '' || $depName !== $fullNameNorm) {
                            return $fail(sprintf(
                                '%s "%s" is already registered under a child dependant (%s, guardian: %s). Verify the %s.',
                                $label,
                                $raw,
                                $dep['patient_number'],
                                $dep['guardian_name'] ?: 'unspecified',
                                $label
                            ));
                        }
                        // Same parent registering themselves after their child — link them on save!
                        $linkChildIds[] = (int) $dep['patient_id'];
                    }
                }
            }
        }

        return [
            'ok'      => true,
            'message' => '',
            'data'    => [
                'national_id'           => $rawNid,
                'sha_number'            => $rawSha,
                'is_dependent'          => $isDependent,
                'guardian_patient_id'   => $guardianId,
                'guardian_name'         => $guardianName,
                'guardian_relationship' => $guardianRel,
                'guardian_phone'        => $guardianPhone,
                'link_child_ids'        => array_values(array_unique($linkChildIds)),
            ],
        ];
    }

    /** Link unlinked dependent children to their newly registered parent record. */
    public function linkPendingDependents(int $parentPatientId, array $childIds): void
    {
        if ($parentPatientId <= 0 || !$childIds) {
            return;
        }
        foreach ($childIds as $cid) {
            $cid = (int) $cid;
            if ($cid <= 0 || $cid === $parentPatientId) {
                continue;
            }
            $this->execute(
                "UPDATE patients
                    SET guardian_patient_id = :gid, updated_at = NOW()
                  WHERE patient_id = :cid
                    AND is_dependent = TRUE
                    AND guardian_patient_id IS NULL",
                [':gid' => $parentPatientId, ':cid' => $cid]
            );
        }
    }

    /** Return all active child dependants linked to a parent/guardian patient. */
    public function findDependents(int $guardianPatientId): array
    {
        if ($guardianPatientId <= 0) {
            return [];
        }
        return $this->fetchAll(
            "SELECT patient_id, patient_number, first_name, last_name, date_of_birth,
                    sex, national_id, sha_number, guardian_relationship
               FROM patients
              WHERE guardian_patient_id = :gid AND is_active = TRUE
              ORDER BY date_of_birth DESC NULLS LAST, first_name",
            [':gid' => $guardianPatientId]
        );
    }

    /** Return non-dependent adult patients eligible to be selected as a parent/guardian. */
    public function listEligibleGuardians(int $limit = 300): array
    {
        $limit = max(1, min(500, $limit));
        return $this->fetchAll(
            "SELECT patient_id, patient_number, first_name, last_name, national_id, sha_number, phone
               FROM patients
              WHERE is_active = TRUE AND NOT is_dependent
              ORDER BY created_at DESC
              LIMIT {$limit}"
        );
    }

    /** Convert PostgreSQL uniqueness / trigger exceptions into clean clinical error copy. */
    public static function friendlyDbError(Throwable $e): string
    {
        if ($e instanceof PDOException) {
            $sqlState = (string) $e->getCode();
            $msg      = $e->getMessage();

            if ($sqlState === '23505') {
                if (str_contains($msg, 'ux_patients_primary_national_id')) {
                    return 'That National ID is already registered to another patient. Only a child registered by a parent or guardian may share an ID number.';
                }
                if (str_contains($msg, 'ux_patients_primary_sha_number')) {
                    return 'That SHA number is already registered to another patient. Only a child registered by a parent or guardian may share a SHA number.';
                }
            }

            if ($sqlState === 'P0001') {
                // Extract the clean RAISE EXCEPTION sentence without PostgreSQL CONTEXT trace.
                if (preg_match('/ERROR:\s*(.+?)(?:\n|CONTEXT:|$)/s', $msg, $m)) {
                    return trim($m[1]);
                }
            }
        }

        return 'The patient could not be saved. Please check the details and try again.';
    }

    private function findPrimaryByIdentifier(string $column, string $normalized, int $excludeId): ?array
    {
        $col = self::assertIdentifier($column);
        return $this->fetchOne(
            "SELECT patient_id, patient_number, first_name, last_name, phone
               FROM patients
              WHERE NOT is_dependent
                AND patient_id <> :self
                AND {$col} IS NOT NULL
                AND UPPER(REGEXP_REPLACE(BTRIM({$col}), '\\s+', '', 'g')) = :val
              LIMIT 1",
            [':self' => $excludeId, ':val' => $normalized]
        );
    }

    private function findDependentByIdentifier(string $column, string $normalized, int $excludeId): ?array
    {
        $col = self::assertIdentifier($column);
        return $this->fetchOne(
            "SELECT patient_id, patient_number, guardian_patient_id, guardian_name
               FROM patients
              WHERE is_dependent
                AND patient_id <> :self
                AND {$col} IS NOT NULL
                AND UPPER(REGEXP_REPLACE(BTRIM({$col}), '\\s+', '', 'g')) = :val
              LIMIT 1",
            [':self' => $excludeId, ':val' => $normalized]
        );
    }

    private function findAllDependentsByIdentifier(string $column, string $normalized, int $excludeId): array
    {
        $col = self::assertIdentifier($column);
        return $this->fetchAll(
            "SELECT patient_id, patient_number, guardian_patient_id, guardian_name
               FROM patients
              WHERE is_dependent
                AND patient_id <> :self
                AND {$col} IS NOT NULL
                AND UPPER(REGEXP_REPLACE(BTRIM({$col}), '\\s+', '', 'g')) = :val",
            [':self' => $excludeId, ':val' => $normalized]
        );
    }

    private static function formatName(array $row): string
    {
        return trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
    }
}
