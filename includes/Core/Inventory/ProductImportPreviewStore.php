<?php

/**
 * ============================================================
 *  ProductImportPreviewStore — Bounded Temp-File Preview Store
 * ------------------------------------------------------------
 *  Replaces storing 400 KB+ parsed CSV payloads inside $_SESSION
 *  (which bloated the PostgreSQL sessions table on every request).
 *
 *  Security invariants:
 *    • Cryptographically random 32-char hex token (128-bit)
 *    • Strictly bound to the owning user_id (anti-IDOR)
 *    • Token regex-validated before any filesystem path join
 *    • Private directory (0700) and owner-only files (0600)
 *    • Hard 30-minute TTL with automatic expired-file GC
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Inventory;

use MyHealth\Core\Security\SecurityGuard;
use RuntimeException;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class ProductImportPreviewStore
{
    public const DEFAULT_TTL_SECONDS = 1800; // 30 minutes

    private string $dir;
    private int $ttl;

    public function __construct(?string $dir = null, int $ttl = self::DEFAULT_TTL_SECONDS)
    {
        $this->dir = rtrim($dir ?? (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'myhealth_import_previews'), '/\\');
        $this->ttl = max(60, $ttl);
    }

    /**
     * Persist a parsed preview for $userId and return its opaque token.
     *
     * @param array<string, mixed> $payload
     */
    public function save(int $userId, array $payload): string
    {
        if ($userId <= 0) {
            throw new RuntimeException('Preview store requires an authenticated user.');
        }

        $this->ensureDirectory();
        $this->gc();

        $token = SecurityGuard::secureRandomToken(16); // 32 hex chars
        $record = [
            'token'      => $token,
            'user_id'    => $userId,
            'expires_at' => time() + $this->ttl,
            'payload'    => $payload,
        ];

        $json = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Failed to serialize import preview.');
        }

        $path = $this->pathForToken($token);
        if (@file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException('Failed to write import preview to temporary storage.');
        }
        @chmod($path, 0600);

        return $token;
    }

    /**
     * Load a preview strictly verifying token format, expiry, and owner $userId.
     *
     * @return array<string, mixed>|null
     */
    public function load(string $token, int $userId): ?array
    {
        if ($userId <= 0 || !$this->isValidToken($token)) {
            return null;
        }

        $path = $this->pathForToken($token);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $record = json_decode($raw, true);
        if (!is_array($record)) {
            @unlink($path);
            return null;
        }

        $expiresAt = (int) ($record['expires_at'] ?? 0);
        if ($expiresAt < time()) {
            @unlink($path);
            return null;
        }

        // Strict horizontal access control: never serve another user's preview.
        if ((int) ($record['user_id'] ?? 0) !== $userId) {
            return null;
        }

        $storedToken = (string) ($record['token'] ?? '');
        if (!SecurityGuard::timingSafeEquals($storedToken, $token)) {
            return null;
        }

        return is_array($record['payload'] ?? null) ? $record['payload'] : null;
    }

    /** Remove a stored preview after commit or reset. */
    public function delete(string $token, int $userId): void
    {
        if (!$this->isValidToken($token) || $userId <= 0) {
            return;
        }
        // Verify ownership before unlinking.
        if ($this->load($token, $userId) !== null) {
            @unlink($this->pathForToken($token));
        }
    }

    /** Remove expired preview files from the temp directory. */
    public function gc(): int
    {
        if (!is_dir($this->dir)) {
            return 0;
        }
        $removed = 0;
        $cutoff  = time() - $this->ttl;
        foreach (glob($this->dir . DIRECTORY_SEPARATOR . 'prev_*.json') ?: [] as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $cutoff) {
                if (@unlink($file)) {
                    $removed++;
                }
            }
        }
        return $removed;
    }

    public function directory(): string
    {
        return $this->dir;
    }

    private function isValidToken(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9]{24,64}$/', $token);
    }

    private function pathForToken(string $token): string
    {
        return $this->dir . DIRECTORY_SEPARATOR . 'prev_' . $token . '.json';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->dir)) {
            if (!@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
                throw new RuntimeException('Could not create import preview directory.');
            }
        }
        @chmod($this->dir, 0700);
    }
}
