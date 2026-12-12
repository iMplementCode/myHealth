<?php

/**
 * ============================================================
 *  UserRepository — OOP Repository for Auth & Account State
 * ------------------------------------------------------------
 *  Concrete Repository subclass used for live session
 *  revalidation (instant deactivation & role-demotion sync)
 *  and atomic credential revocation.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Auth;

use MyHealth\Core\Database\Repository;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class UserRepository extends Repository
{
    protected function table(): string
    {
        return 'users';
    }

    protected function primaryKey(): string
    {
        return 'user_id';
    }

    /**
     * Fetch the live activation and role state for a user by primary key.
     *
     * @return array{user_id:int, is_active:bool, role_id:?int, role_name:?string}|null
     */
    public function findLiveAuthState(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $row = $this->fetchOne(
            "SELECT u.user_id, u.is_active, u.role_id, r.name AS role_name
               FROM users u
               LEFT JOIN roles r ON r.role_id = u.role_id
              WHERE u.user_id = :id
              LIMIT 1",
            [':id' => $userId]
        );
        if (!$row) {
            return null;
        }
        return [
            'user_id'   => (int) $row['user_id'],
            'is_active' => (bool) $row['is_active'],
            'role_id'   => $row['role_id'] !== null ? (int) $row['role_id'] : null,
            'role_name' => $row['role_name'] !== null ? (string) $row['role_name'] : null,
        ];
    }

    /**
     * Atomically revoke all active sessions, remember-me tokens, and pending 2FA
     * codes for a user (e.g. on deactivation, role demotion, or password reset).
     */
    public function revokeAllCredentials(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        $this->transaction(function () use ($userId): void {
            if (function_exists('table_exists') && table_exists('sessions')) {
                $this->execute('DELETE FROM sessions WHERE user_id = :u', [':u' => $userId]);
            }
            if (function_exists('table_exists') && table_exists('remember_tokens')) {
                $this->execute('DELETE FROM remember_tokens WHERE user_id = :u', [':u' => $userId]);
            }
            if (function_exists('table_exists') && table_exists('login_codes')) {
                $this->execute(
                    'UPDATE login_codes SET consumed_at = NOW() WHERE user_id = :u AND consumed_at IS NULL',
                    [':u' => $userId]
                );
            }
        });
    }
}
