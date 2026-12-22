<?php

/**
 * ============================================================
 *  UserCredentialGenerator — OOP Username & Password Generator
 * ------------------------------------------------------------
 *  Provides collision-free username derivation (from email or
 *  first + last name) and CSPRNG policy-compliant password
 *  generation for user provisioning.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Auth;

use MyHealth\Core\Database\Repository;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class UserCredentialGenerator extends Repository
{
    private const LOWER  = 'abcdefghjkmnpqrstuvwxyz';
    private const UPPER  = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const DIGITS = '23456789';
    private const SYMBOL = '!@#$%&*?-';

    protected function table(): string
    {
        return 'users';
    }

    protected function primaryKey(): string
    {
        return 'user_id';
    }

    /**
     * Build a clean, allowed base username (3–45 chars, [a-z0-9._-]) from
     * either email local-part or first + last name.
     */
    public static function deriveBaseUsername(
        string $source,
        string $firstName = '',
        string $lastName = '',
        string $email = ''
    ): string {
        $source = strtolower(trim($source));
        $raw = '';

        if ($source === 'email') {
            $local = explode('@', trim($email), 2)[0] ?? '';
            $raw   = $local;
        } else {
            $first = self::slugPart($firstName);
            $last  = self::slugPart($lastName);
            if ($first !== '' && $last !== '') {
                $raw = $first . '.' . $last;
            } else {
                $raw = $first !== '' ? $first : $last;
            }
        }

        $clean = strtolower($raw);
        // Transliterate accented characters where iconv is available
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $clean);
            if (is_string($ascii) && $ascii !== '') {
                $clean = strtolower($ascii);
            }
        }
        $clean = preg_replace('/[^a-z0-9._-]+/', '.', $clean) ?? '';
        $clean = preg_replace('/[._-]{2,}/', '.', $clean) ?? $clean;
        $clean = trim($clean, '._-');

        if (strlen($clean) > 42) {
            $clean = rtrim(substr($clean, 0, 42), '._-');
        }
        if ($clean !== '' && strlen($clean) < 3) {
            $clean .= str_repeat('0', 3 - strlen($clean));
        }

        return $clean;
    }

    /**
     * Suggest a unique username against the users table, appending a numeric
     * suffix (2, 3, ...) if the base candidate is already taken.
     */
    public function suggestUniqueUsername(
        string $source,
        string $firstName = '',
        string $lastName = '',
        string $email = '',
        ?int $excludeUserId = null
    ): string {
        $base = self::deriveBaseUsername($source, $firstName, $lastName, $email);
        if ($base === '') {
            return '';
        }

        $candidate = $base;
        for ($n = 2; $n <= 999; $n++) {
            if (!$this->usernameExists($candidate, $excludeUserId)) {
                return $candidate;
            }
            $suffix    = (string) $n;
            $candidate = rtrim(substr($base, 0, 50 - strlen($suffix)), '._-') . $suffix;
        }

        return substr($base, 0, 42) . '_' . bin2hex(random_bytes(3));
    }

    /**
     * Generate a cryptographically random password satisfying the app's
     * password_policy_check() (length >= PASSWORD_MIN_LENGTH, mixed classes,
     * no ambiguous glyphs, no personal hints).
     *
     * @param list<string> $personalHints
     */
    public static function generatePassword(int $length = 16, array $personalHints = []): string
    {
        $minLen = defined('PASSWORD_MIN_LENGTH') ? (int) PASSWORD_MIN_LENGTH : 12;
        $length = max($minLen, min(64, $length));
        $pool   = self::LOWER . self::UPPER . self::DIGITS . self::SYMBOL;
        $poolMax = strlen($pool) - 1;

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $chars = [
                self::LOWER[random_int(0, strlen(self::LOWER) - 1)],
                self::LOWER[random_int(0, strlen(self::LOWER) - 1)],
                self::UPPER[random_int(0, strlen(self::UPPER) - 1)],
                self::UPPER[random_int(0, strlen(self::UPPER) - 1)],
                self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
                self::DIGITS[random_int(0, strlen(self::DIGITS) - 1)],
                self::SYMBOL[random_int(0, strlen(self::SYMBOL) - 1)],
            ];
            while (count($chars) < $length) {
                $chars[] = $pool[random_int(0, $poolMax)];
            }

            // Fisher-Yates shuffle using CSPRNG
            for ($i = count($chars) - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
            }
            $pwd = implode('', $chars);

            if (!function_exists('password_policy_check')
                || password_policy_check($pwd, $personalHints) === null) {
                return $pwd;
            }
        }

        return bin2hex(random_bytes(10)) . '!A9';
    }

    private function usernameExists(string $username, ?int $excludeUserId): bool
    {
        if ($excludeUserId !== null && $excludeUserId > 0) {
            return (bool) $this->fetchValue(
                'SELECT 1 FROM users WHERE LOWER(username) = :u AND user_id <> :id LIMIT 1',
                [':u' => strtolower($username), ':id' => $excludeUserId]
            );
        }
        return (bool) $this->fetchValue(
            'SELECT 1 FROM users WHERE LOWER(username) = :u LIMIT 1',
            [':u' => strtolower($username)]
        );
    }

    private static function slugPart(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if (is_string($ascii) && $ascii !== '') {
                $text = $ascii;
            }
        }
        $clean = preg_replace('/[^a-zA-Z0-9]+/', '', $text) ?? '';
        return strtolower($clean);
    }
}
