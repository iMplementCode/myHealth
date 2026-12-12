<?php

/**
 * ============================================================
 *  SecurityGuard — Reusable OWASP ASVS Security Service
 * ------------------------------------------------------------
 *  Centralizes cryptographic primitives, spreadsheet formula
 *  injection neutralization (CWE-1236), open-redirect defense,
 *  Fetch Metadata CSRF defense-in-depth, secure cookie options,
 *  and file-upload content/dimension validation.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Security;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class SecurityGuard
{
    /** Default ceiling for image pixel dimensions (anti image-bomb DoS). */
    public const DEFAULT_MAX_IMAGE_DIMENSION = 8000;

    /**
     * Neutralize spreadsheet formula injection (CWE-1236 / CSV & XLSX injection).
     *
     * Any string cell whose first non-space/control character is '=', '+', '-',
     * '@' or starts with tab/CR/LF can be interpreted by Microsoft Excel or
     * LibreOffice Calc as an executable formula (=CMD|..., @SUM, +1+1).
     *
     * Pure signed numbers (e.g. "-45.50") are preserved so legitimate
     * numeric strings remain readable while formulas are prefixed with "'".
     */
    public static function neutralizeSpreadsheetCell(string $value): string
    {
        if ($value === '') {
            return '';
        }

        // Strip NUL bytes that could confuse parsers.
        $value = str_replace("\0", '', $value);

        // Leading tab, CR, or LF can smuggle formulas past naive checks.
        $firstChar = $value[0];
        if ($firstChar === "\t" || $firstChar === "\r" || $firstChar === "\n") {
            return "'" . $value;
        }

        $trimmed = ltrim($value, " \t\r\n");
        if ($trimmed === '') {
            return $value;
        }

        $lead = $trimmed[0];
        if ($lead === '=' || $lead === '@' || $lead === '+' || $lead === '-') {
            // Preserve pure signed numbers (e.g. -125.50 or +10) that contain
            // no operators, function calls, or cell references.
            if (($lead === '+' || $lead === '-') && preg_match('/^[+-]\d+(?:\.\d+)?$/', $trimmed)) {
                return $value;
            }
            return "'" . $value;
        }

        return $value;
    }

    /**
     * Validate and normalize an internal redirect target.
     *
     * Refuses CRLF header injection, backslashes (WHATWG "//host" bypass),
     * URI schemes (http:, https:, javascript:, data:), protocol-relative URLs
     * ("//evil.example"), and directory traversal ("..").
     */
    public static function safeRedirectPath(string $target, string $fallback, string $appUrl = ''): string
    {
        if ($target === '' || str_contains($target, "\n") || str_contains($target, "\r") || str_contains($target, "\0")) {
            return $fallback;
        }

        $normalized = str_replace('\\', '/', trim($target));

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $normalized) || str_starts_with($normalized, '//')) {
            return $fallback;
        }
        if (str_contains($normalized, '..')) {
            return $fallback;
        }

        $path = ltrim((string) parse_url($normalized, PHP_URL_PATH), '/');
        $appUrl = rtrim($appUrl, '/');
        if ($appUrl !== '' && str_starts_with('/' . $path, $appUrl . '/')) {
            $path = ltrim(substr('/' . $path, strlen($appUrl)), '/');
        }
        if ($path === '' || !str_ends_with($path, '.php')) {
            return $fallback;
        }

        $query = parse_url($normalized, PHP_URL_QUERY);
        return $path . ($query ? '?' . $query : '');
    }

    /**
     * Fetch Metadata CSRF defense-in-depth (W3C Fetch Metadata / OWASP ASVS).
     *
     * Returns true when a modern browser declares that a state-changing request
     * (POST, PUT, PATCH, DELETE) originated from a cross-site context.
     * Requests from non-browser clients (no Sec-Fetch-Site header) or same-origin
     * / same-site navigations are not flagged here and remain protected by CSRF tokens.
     */
    public static function isCrossSiteStateChange(
        ?string $method = null,
        ?string $fetchSite = null,
        ?string $fetchMode = null
    ): bool {
        $method    = strtoupper($method ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $fetchSite = strtolower(trim($fetchSite ?? (string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));
        $fetchMode = strtolower(trim($fetchMode ?? (string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '')));

        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        if ($fetchSite === '' || $fetchSite === 'same-origin' || $fetchSite === 'same-site' || $fetchSite === 'none') {
            return false;
        }

        // Cross-site state mutations (forms, fetch, XHR, beacons) are never legitimate
        // on authenticated interactive application endpoints.
        return $fetchSite === 'cross-site' && ($fetchMode !== '' || $method !== 'GET');
    }

    /** Generate a cryptographically secure lowercase hex token. */
    public static function secureRandomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes(max(8, $bytes)));
    }

    /** Constant-time string comparison. */
    public static function timingSafeEquals(string $known, string $given): bool
    {
        return $known !== '' && hash_equals($known, $given);
    }

    /**
     * Build consistent hardened cookie options (for both setting and clearing).
     *
     * @return array{expires:int, path:string, httponly:bool, secure:bool, samesite:string}
     */
    public static function cookieOptions(int $expires, bool $isHttps, string $sameSite = 'Lax', string $path = '/'): array
    {
        return [
            'expires'  => $expires,
            'path'     => $path,
            'httponly' => true,
            'secure'   => $isHttps,
            'samesite' => $sameSite,
        ];
    }

    /**
     * Validate an uploaded image file by size, real finfo MIME, and pixel dimensions.
     *
     * @param  array<string, string> $allowedMimes map of mime => extension
     * @return array{ok:bool, mime:string, ext:string, width:int, height:int, error:?string}
     */
    public static function validateImageFile(
        string $tmpPath,
        int $maxBytes,
        array $allowedMimes,
        int $maxDimension = self::DEFAULT_MAX_IMAGE_DIMENSION
    ): array {
        $fail = static fn(string $msg): array => [
            'ok' => false, 'mime' => '', 'ext' => '', 'width' => 0, 'height' => 0, 'error' => $msg,
        ];

        if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
            return $fail('Uploaded image could not be read.');
        }

        $size = @filesize($tmpPath);
        if ($size === false || $size <= 0) {
            return $fail('Uploaded image is empty.');
        }
        if ($size > $maxBytes) {
            return $fail('Image exceeds the maximum allowed size.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) ($finfo->file($tmpPath) ?: '');
        if (!isset($allowedMimes[$mime])) {
            return $fail('File must be a valid JPEG, PNG, WebP or GIF image.');
        }

        $info = @getimagesize($tmpPath);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            return $fail('File is not a valid or readable image.');
        }

        $w = (int) $info[0];
        $h = (int) $info[1];
        if ($w <= 0 || $h <= 0 || $w > $maxDimension || $h > $maxDimension) {
            return $fail(sprintf('Image dimensions exceed the %d×%d pixel safety limit.', $maxDimension, $maxDimension));
        }

        return [
            'ok'     => true,
            'mime'   => $mime,
            'ext'    => $allowedMimes[$mime],
            'width'  => $w,
            'height' => $h,
            'error'  => null,
        ];
    }

    /**
     * Validate an uploaded supporting document (image or PDF).
     *
     * @param  array<string, string> $allowedMimes map of mime => extension
     * @return array{ok:bool, mime:string, ext:string, error:?string}
     */
    public static function validateDocumentFile(
        string $tmpPath,
        int $maxBytes,
        array $allowedMimes,
        int $maxDimension = self::DEFAULT_MAX_IMAGE_DIMENSION
    ): array {
        $fail = static fn(string $msg): array => [
            'ok' => false, 'mime' => '', 'ext' => '', 'error' => $msg,
        ];

        if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath)) {
            return $fail('Uploaded document could not be read.');
        }

        $size = @filesize($tmpPath);
        if ($size === false || $size <= 0) {
            return $fail('Uploaded file is empty.');
        }
        if ($size > $maxBytes) {
            return $fail('File exceeds the maximum allowed size.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime  = (string) ($finfo->file($tmpPath) ?: '');
        if (!isset($allowedMimes[$mime])) {
            return $fail('Attach a valid JPEG, PNG, WebP, GIF or PDF.');
        }

        if ($mime === 'application/pdf') {
            $fh = @fopen($tmpPath, 'rb');
            $head = $fh ? (string) fread($fh, 5) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($head !== '%PDF-') {
                return $fail('The uploaded file is not a valid PDF document.');
            }
            return ['ok' => true, 'mime' => $mime, 'ext' => $allowedMimes[$mime], 'error' => null];
        }

        // Image document — run full dimension + image structure verification.
        $img = self::validateImageFile($tmpPath, $maxBytes, $allowedMimes, $maxDimension);
        return ['ok' => $img['ok'], 'mime' => $img['mime'], 'ext' => $img['ext'], 'error' => $img['error']];
    }
}
