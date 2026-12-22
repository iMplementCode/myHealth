<?php

/**
 * ============================================================
 *  PSR-4 Autoloader — MyHealth\Core\*
 * ------------------------------------------------------------
 *  Maps the MyHealth\Core namespace cleanly onto includes/Core/
 *  with zero external dependencies and path-traversal guards.
 * ============================================================
 */

declare(strict_types=1);

namespace MyHealth\Core;

if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

final class Autoloader
{
    private const PREFIX = 'MyHealth\\Core\\';

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        spl_autoload_register([self::class, 'load'], true, true);
        self::$registered = true;
    }

    public static function load(string $class): void
    {
        if (!str_starts_with($class, self::PREFIX)) {
            return;
        }

        $relative = substr($class, strlen(self::PREFIX));
        if ($relative === '' || !preg_match('/^[A-Za-z0-9_\\\\]+$/', $relative)) {
            return;
        }

        $file = __DIR__ . DIRECTORY_SEPARATOR
            . str_replace('\\', DIRECTORY_SEPARATOR, $relative)
            . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
}
