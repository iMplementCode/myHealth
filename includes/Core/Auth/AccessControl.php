<?php

/**
 * ============================================================
 *  AccessControl — Centralized OOP RBAC & Policy Engine
 * ------------------------------------------------------------
 *  Single source of truth for role-based capabilities, cost
 *  visibility, and object-ownership (anti-IDOR / BOLA) checks.
 *
 *  Fails closed on every unknown capability, missing role, or
 *  unauthenticated user, and writes an audit entry on denial.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Auth;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class AccessControl
{
    public const CAP_CLINICAL        = 'clinical';
    public const CAP_DISPENSING      = 'dispensing';
    public const CAP_BILLING         = 'billing';
    public const CAP_CORPORATE_SALES = 'corporate_sales';
    public const CAP_DELIVERY        = 'delivery';
    public const CAP_PRESCRIPTIONS   = 'prescriptions';
    public const CAP_IPD             = 'ipd';
    public const CAP_LAB             = 'lab';
    public const CAP_CLAIMS          = 'claims';
    public const CAP_STOCK_MANAGE    = 'stock_manage';
    public const CAP_COST_VISIBILITY = 'cost_visibility';
    public const CAP_FINANCE         = 'finance';
    public const CAP_ADMIN           = 'admin';

    /**
     * Canonical capability -> allowed role names map.
     *
     * Administrator implicitly holds every capability, and is also listed
     * explicitly here so matrix inspection is self-documenting.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        return [
            self::CAP_CLINICAL => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN,
                ROLE_NURSE, ROLE_LAB, ROLE_RECEPTIONIST, ROLE_SALES,
            ],
            self::CAP_DISPENSING => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_RECEPTIONIST, ROLE_SALES,
            ],
            self::CAP_BILLING => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_RECEPTIONIST, ROLE_SALES,
            ],
            self::CAP_CORPORATE_SALES => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_SALES,
            ],
            self::CAP_DELIVERY => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_SALES,
            ],
            self::CAP_PRESCRIPTIONS => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST, ROLE_CLINICIAN, ROLE_NURSE,
            ],
            self::CAP_IPD => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_CLINICIAN, ROLE_NURSE, ROLE_PHARMACIST, ROLE_RECEPTIONIST,
            ],
            self::CAP_LAB => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_LAB, ROLE_CLINICIAN, ROLE_NURSE, ROLE_PHARMACIST,
            ],
            self::CAP_CLAIMS => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_RECEPTIONIST, ROLE_PHARMACIST,
            ],
            self::CAP_STOCK_MANAGE => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST,
            ],
            self::CAP_COST_VISIBILITY => [
                ROLE_ADMIN, ROLE_MANAGER, ROLE_PHARMACIST,
            ],
            self::CAP_FINANCE => [
                ROLE_ADMIN, ROLE_MANAGER,
            ],
            self::CAP_ADMIN => [
                ROLE_ADMIN,
            ],
        ];
    }

    /**
     * Allowed roles for a capability. Fails closed (empty list) on unknown keys.
     *
     * @return list<string>
     */
    public static function rolesFor(string $capability): array
    {
        return self::matrix()[$capability] ?? [];
    }

    /** Whether the given (or current) role holds any of the listed roles. */
    public static function hasAnyRole(array $roles, ?string $role = null): bool
    {
        $actual = $role ?? (function_exists('current_role') ? current_role() : null);
        if ($actual === null || $actual === '') {
            return false;
        }
        if ($actual === ROLE_ADMIN) {
            return true;
        }
        return in_array($actual, $roles, true);
    }

    /** Whether the given (or current) role is granted the named capability. */
    public static function can(string $capability, ?string $role = null): bool
    {
        $allowed = self::rolesFor($capability);
        if (!$allowed) {
            return false;
        }
        return self::hasAnyRole($allowed, $role);
    }

    /** Whether the given (or current) role may view supplier/purchase cost & profit margins. */
    public static function canSeeCostPrices(?string $role = null): bool
    {
        return self::can(self::CAP_COST_VISIBILITY, $role);
    }

    /**
     * Object-level authorization (anti-IDOR / BOLA) check.
     *
     * True when the actor owns the resource or holds Administrator (or optional elevated roles).
     *
     * @param list<string> $elevatedRoles
     */
    public static function canAccessOwner(
        int $ownerId,
        ?int $actorId = null,
        ?string $actorRole = null,
        array $elevatedRoles = []
    ): bool {
        $uid  = $actorId ?? (int) (function_exists('current_user') ? (current_user()['id'] ?? 0) : 0);
        $role = $actorRole ?? (function_exists('current_role') ? current_role() : null);

        if ($uid <= 0 || $role === null) {
            return false;
        }
        if ($role === ROLE_ADMIN) {
            return true;
        }
        if ($elevatedRoles && in_array($role, $elevatedRoles, true)) {
            return true;
        }
        return $ownerId > 0 && $uid === $ownerId;
    }

    /** Enforce a named capability for the current HTTP request or terminate with 403. */
    public static function requireCapability(string $capability): void
    {
        require_login();
        if (self::can($capability)) {
            return;
        }

        $roles = self::rolesFor($capability);
        self::deny(
            'capability:' . $capability,
            $roles
                ? 'You do not have permission to access this area. Required role: ' . implode(' or ', $roles) . '.'
                : 'Access denied.'
        );
    }

    /** Enforce ownership (or Admin / elevated roles) for an object or terminate with 403. */
    public static function requireOwnerOrAdmin(int $ownerId, array $elevatedRoles = []): void
    {
        require_login();
        if (self::canAccessOwner($ownerId, null, null, $elevatedRoles)) {
            return;
        }
        self::deny('owner:' . $ownerId, 'You do not have permission to access that record.');
    }

    /** Uniform 403 denial with structured security audit logging. */
    public static function deny(string $resource, string $message = 'You do not have permission to do that.'): never
    {
        if (function_exists('audit_log')) {
            audit_log('security.access_denied', 'authz', null, [
                'resource' => $resource,
                'role'     => function_exists('current_role') ? current_role() : null,
                'path'     => substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 300),
                'method'   => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
                'ip'       => function_exists('client_ip') ? client_ip() : '',
            ]);
        }

        if (function_exists('wants_json') && wants_json()) {
            json_response(['success' => false, 'message' => $message], 403);
        }

        http_response_code(403);
        include BASE_PATH . '/includes/403.php';
        exit;
    }
}
