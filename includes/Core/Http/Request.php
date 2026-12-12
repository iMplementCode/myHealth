<?php

/**
 * ============================================================
 *  Request — Typed, Bounded HTTP Input Accessor
 * ------------------------------------------------------------
 *  Eliminates ad-hoc superglobal casting and enforces bounded
 *  string lengths, finite numeric ranges, strict ISO dates,
 *  and whitelisted enum values.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Http;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class Request
{
    private array $query;
    private array $post;
    private array $server;

    public function __construct(?array $query = null, ?array $post = null, ?array $server = null)
    {
        $this->query  = $query ?? $_GET;
        $this->post   = $post ?? $_POST;
        $this->server = $server ?? $_SERVER;
    }

    public static function capture(): self
    {
        return new self();
    }

    public function method(): string
    {
        return strtoupper((string) ($this->server['REQUEST_METHOD'] ?? 'GET'));
    }

    public function isPost(): bool
    {
        return $this->method() === 'POST';
    }

    public function wantsJson(): bool
    {
        $xhr    = strtolower((string) ($this->server['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $accept = strtolower((string) ($this->server['HTTP_ACCEPT'] ?? ''));
        return $xhr || str_contains($accept, 'application/json');
    }

    public function string(string $key, string $default = '', int $maxLen = 2000, string $source = 'post'): string
    {
        $bag = $source === 'query' ? $this->query : $this->post;
        if (!isset($bag[$key]) || is_array($bag[$key])) {
            return $default;
        }
        $val = trim((string) $bag[$key]);
        if ($maxLen > 0 && mb_strlen($val) > $maxLen) {
            $val = mb_substr($val, 0, $maxLen);
        }
        return $val;
    }

    public function int(string $key, ?int $default = null, ?int $min = null, ?int $max = null, string $source = 'post'): ?int
    {
        $bag = $source === 'query' ? $this->query : $this->post;
        if (!isset($bag[$key]) || is_array($bag[$key]) || $bag[$key] === '') {
            return $default;
        }
        $filtered = filter_var($bag[$key], FILTER_VALIDATE_INT);
        if ($filtered === false) {
            return $default;
        }
        $val = (int) $filtered;
        if ($min !== null && $val < $min) {
            return $default;
        }
        if ($max !== null && $val > $max) {
            return $default;
        }
        return $val;
    }

    public function float(string $key, ?float $default = null, ?float $min = null, ?float $max = null, string $source = 'post'): ?float
    {
        $bag = $source === 'query' ? $this->query : $this->post;
        if (!isset($bag[$key]) || is_array($bag[$key]) || $bag[$key] === '') {
            return $default;
        }
        if (!is_numeric($bag[$key])) {
            return $default;
        }
        $val = (float) $bag[$key];
        if (!is_finite($val)) {
            return $default;
        }
        if ($min !== null && $val < $min) {
            return $default;
        }
        if ($max !== null && $val > $max) {
            return $default;
        }
        return $val;
    }

    public function bool(string $key, string $source = 'post'): bool
    {
        $bag = $source === 'query' ? $this->query : $this->post;
        return !empty($bag[$key]) && !in_array(strtolower((string) $bag[$key]), ['0', 'false', 'f', 'no'], true);
    }

    public function date(string $key, ?string $default = null, string $source = 'query'): ?string
    {
        $raw = $this->string($key, '', 16, $source);
        if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $default;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $raw));
        return checkdate($m, $d, $y) ? $raw : $default;
    }

    /** @param list<string> $allowed */
    public function enum(string $key, array $allowed, string $default = '', string $source = 'post'): string
    {
        $val = $this->string($key, '', 120, $source);
        return in_array($val, $allowed, true) ? $val : $default;
    }

    public function csrfToken(): ?string
    {
        $token = $this->post['csrf_token'] ?? ($this->server['HTTP_X_CSRF_TOKEN'] ?? null);
        return is_string($token) ? $token : null;
    }
}
