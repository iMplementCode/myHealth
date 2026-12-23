<?php

/**
 * ============================================================
 *  Router for PHP's built-in server
 * ------------------------------------------------------------
 *  The deployment runs `php -S 0.0.0.0:3000 -t public`, which
 *  reads neither deploy/nginx.conf nor public/uploads/.htaccess.
 *  Several rules that were only ever written in those two files
 *  therefore stopped applying the moment the application moved
 *  to this server, silently and with nothing to show for it.
 *
 *  The ones that matter:
 *
 *    /uploads/payments/    payment slips
 *    /uploads/refunds/     refund proofs
 *    /uploads/investments/ investor agreements
 *    /uploads/advances/    staff advance receipts
 *
 *  Those four are private. They are meant to be fetched through
 *  documents/view.php, which checks for a session first. Served
 *  straight off the disk they are readable by anyone holding the
 *  URL — and a URL leaks through a browser history, a proxy log,
 *  a Referer header, or a forwarded email, none of which is an
 *  attack.
 *
 *  A router script runs for every request the built-in server
 *  handles. Returning false means "serve it normally", which is
 *  what all but a handful of requests get.
 *
 *  This file is not a substitute for the web-server rules. It is
 *  the same rules in the one place that is true of every
 *  deployment: if the application is ever put back behind nginx,
 *  both sets apply and agree.
 * ============================================================
 */

declare(strict_types=1);

/** The requested path, decoded, with traversal collapsed. */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = urldecode($path);
$path = str_replace('\\', '/', $path);

// Collapse "." and ".." so a path cannot be dressed up to slip past
// the checks below. The built-in server refuses to serve outside the
// document root by itself; this is about the prefix match, not the
// file lookup.
$parts = [];
foreach (explode('/', $path) as $segment) {
    if ($segment === '' || $segment === '.') {
        continue;
    }
    if ($segment === '..') {
        array_pop($parts);
        continue;
    }
    $parts[] = $segment;
}
$clean = '/' . implode('/', $parts);
$lower = strtolower($clean);

/** Refuse, the same way a missing file is refused. */
$refuse = static function (): bool {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo "Not found.\n";
    return true;
};

// ── Private document folders ────────────────────────────────
//  The list is shared with documents/view.php rather than kept
//  here as well. Keeping a second copy is how the leave folder
//  came to be denied by nginx and served by this router.
require_once __DIR__ . '/../includes/private_folders.php';

foreach (PRIVATE_UPLOAD_FOLDERS as $private) {
    if (str_starts_with($lower, '/uploads/' . $private . '/')) {
        return $refuse();
    }
}

/*  Nothing under uploads/ is ever executed. Uploads are already
 *  checked by real MIME type and stored under a generated name with
 *  an extension taken from that type, so a .php cannot be written
 *  there in the first place — this is the second lock on the same
 *  door, and it is the lock that does not depend on the first one
 *  being perfect. */
if (str_starts_with($lower, '/uploads/')
    && preg_match('/\.(php\d*|phtml|phar|inc)$/i', $lower)) {
    return $refuse();
}

// ── Dotfiles ────────────────────────────────────────────────
// .htaccess, and anything else beginning with a dot that finds its
// way under the document root. The real secrets live above it and
// are unreachable either way.
foreach ($parts as $segment) {
    if ($segment !== '' && $segment[0] === '.') {
        return $refuse();
    }
}

// ── Default /favicon.ico fallback (prevents 404 worker churn) ──
if ($lower === '/favicon.ico' && !is_file(__DIR__ . '/favicon.ico')) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=604800');
    header('X-Content-Type-Options: nosniff');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><rect x="2" y="2" width="44" height="44" rx="14" fill="#061317" stroke="#2dd4bf" stroke-width="3"/><path d="M10 24h7l2.6-6 4 12 2.8-6H38" fill="none" stroke="#5eead4" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    }
    return true;
}

// ── Fast immutable caching & pre-cached gzip for /assets/* ──
// PHP's built-in server sends no Cache-Control or Content-Encoding
// of its own, forcing browsers to re-download uncompressed CSS/JS.
if (str_starts_with($lower, '/assets/')
    && preg_match('/\.(css|js|svg|png|jpe?g|webp|gif|ico|woff2?)$/i', $lower, $extMatch)) {
    $assetsRoot = realpath(__DIR__ . '/assets');
    $candidate  = realpath(__DIR__ . $clean);
    if ($assetsRoot !== false && $candidate !== false
        && str_starts_with($candidate, $assetsRoot . DIRECTORY_SEPARATOR)
        && is_file($candidate)) {
        $ext   = strtolower($extMatch[1]);
        $mimes = [
            'css'   => 'text/css; charset=utf-8',
            'js'    => 'application/javascript; charset=utf-8',
            'svg'   => 'image/svg+xml; charset=utf-8',
            'png'   => 'image/png',
            'jpg'   => 'image/jpeg',
            'jpeg'  => 'image/jpeg',
            'webp'  => 'image/webp',
            'gif'   => 'image/gif',
            'ico'   => 'image/x-icon',
            'woff'  => 'font/woff',
            'woff2' => 'font/woff2',
        ];
        $mtime = (int) filemtime($candidate);
        $size  = (int) filesize($candidate);
        $etag  = '"' . dechex($mtime) . '-' . dechex($size) . '"';
        $cache = !empty($_GET['v'])
            ? 'public, max-age=31536000, immutable'
            : 'public, max-age=3600';

        header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
        header('Cache-Control: ' . $cache);
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');

        $compressible = in_array($ext, ['css', 'js', 'svg'], true);
        if ($compressible) {
            header('Vary: Accept-Encoding');
        }

        $ifNoneMatch = (string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
        if ($ifNoneMatch !== '' && str_contains($ifNoneMatch, $etag)) {
            http_response_code(304);
            return true;
        }

        $isHead = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'HEAD';
        $acceptGzip = $compressible
            && function_exists('gzencode')
            && str_contains((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip');

        if ($acceptGzip) {
            $gzCache = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR
                     . 'myhealth_asset_' . md5($candidate . '|' . $mtime . '|' . $size) . '.gz';
            $gz = is_file($gzCache) ? @file_get_contents($gzCache) : false;
            if ($gz === false) {
                $raw = (string) file_get_contents($candidate);
                $gz  = gzencode($raw, 6);
                if (is_string($gz)) {
                    @file_put_contents($gzCache, $gz);
                }
            }
            if (is_string($gz)) {
                header('Content-Encoding: gzip');
                header('Content-Length: ' . strlen($gz));
                if (!$isHead) {
                    echo $gz;
                }
                return true;
            }
        }

        header('Content-Length: ' . $size);
        if (!$isHead) {
            readfile($candidate);
        }
        return true;
    }
}

// ── Everything else is served as it would be without a router ──
return false;
