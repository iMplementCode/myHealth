<?php

/**
 * ============================================================
 *  Response — Hardened HTTP Response Helpers
 * ------------------------------------------------------------
 *  Uniform JSON, CSV download, and cache-control emitters with
 *  mandatory nosniff and safe filename sanitization.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core\Http;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class Response
{
    public static function noStore(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }
    }

    public static function json(array $payload, int $status = 200): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        self::noStore();
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function csvDownload(string $filename, string $csvContent): never
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'export.csv';
        $safe = trim($safe, '-');
        if (!str_ends_with(strtolower($safe), '.csv')) {
            $safe .= '.csv';
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $safe . '"');
        header('Content-Length: ' . strlen($csvContent));
        header('X-Content-Type-Options: nosniff');
        self::noStore();
        echo $csvContent;
        exit;
    }
}
