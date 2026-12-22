<?php

/**
 * ============================================================
 *  Image uploads
 * ------------------------------------------------------------
 *  Shared, validated handling for user-supplied images. Files
 *  are checked by real MIME type (via finfo) rather than by the
 *  extension the browser claims, given a generated name so a
 *  caller can never influence the path, and written under
 *  UPLOAD_PATH.
 *
 *  Used by the product form; written generically so future
 *  modules (customer logos, GRN evidence) can reuse it.
 * ============================================================
 */

declare(strict_types=1);

// Not a page: refuse to run when requested directly over HTTP.
// CLI tools (migrations, cron) legitimately include this file, so the
// guard only applies to web requests.
if (PHP_SAPI !== 'cli' && !defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}


const IMAGE_MAX_BYTES  = 5 * 1024 * 1024;   // 5 MB per image
const IMAGE_MAX_COUNT  = 8;                 // per product
const IMAGE_MIME_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];

/**
 * Store an uploaded-image field.
 *
 * @param array  $files  One entry of $_FILES (the multi-file shape).
 * @param string $folder Sub-folder of UPLOAD_PATH, e.g. 'products'.
 * @return array{files: array<int, array{url:string, filename:string}>, errors: string[]}
 */
function store_uploaded_images(array $files, string $folder = 'products'): array
{
    $uploaded = [];
    $errors   = [];

    // Nothing selected — not an error, just nothing to do.
    if (empty($files['name']) || (is_array($files['name']) && $files['name'][0] === '')) {
        return ['files' => [], 'errors' => []];
    }

    // Normalise the single-file shape into the multi-file one.
    if (!is_array($files['name'])) {
        foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $k) {
            $files[$k] = [$files[$k]];
        }
    }

    $folder = preg_replace('/[^a-z0-9_-]/i', '', $folder) ?: 'products';
    $dir = rtrim(UPLOAD_PATH, '/') . '/' . $folder . '/';
    if ($why = upload_dir_problem($dir)) {
        return ['files' => [], 'errors' => [$why]];
    }

    $count = count($files['name']);
    if ($count > IMAGE_MAX_COUNT) {
        return ['files' => [], 'errors' => ['A maximum of ' . IMAGE_MAX_COUNT . ' images is allowed.']];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    for ($i = 0; $i < $count; $i++) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $label = 'Image ' . ($i + 1);

        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            $errors[] = "$label could not be uploaded.";
            continue;
        }
        if (($files['size'][$i] ?? 0) > IMAGE_MAX_BYTES) {
            $errors[] = "$label is larger than 5 MB.";
            continue;
        }
        // Only trust a file the server itself identifies as an image
        // with valid pixel dimensions, and only from a real HTTP upload.
        if (!is_uploaded_file($files['tmp_name'][$i])) {
            $errors[] = "$label was not a valid upload.";
            continue;
        }
        $check = \MyHealth\Core\Security\SecurityGuard::validateImageFile(
            $files['tmp_name'][$i],
            IMAGE_MAX_BYTES,
            IMAGE_MIME_TYPES
        );
        if (!$check['ok']) {
            $errors[] = "$label: " . ($check['error'] ?? 'must be a JPEG, PNG, WebP or GIF.');
            continue;
        }

        // Cryptographically random stored name — never user-supplied or timestamp-predictable.
        $filename = 'img_' . \MyHealth\Core\Security\SecurityGuard::secureRandomToken(16) . '.' . $check['ext'];
        if (!move_uploaded_file($files['tmp_name'][$i], $dir . $filename)) {
            $errors[] = "$label: " . (upload_dir_problem($dir) ?? "could not be saved to $dir.");
            continue;
        }
        @chmod($dir . $filename, 0640);

        $uploaded[] = [
            'url'      => rtrim(UPLOAD_URL, '/') . '/' . $folder . '/' . $filename,
            'filename' => $filename,
        ];
    }

    return ['files' => $uploaded, 'errors' => $errors];
}

/** Proof of payment is a photo or a PDF, and only ever one file. */
const DOCUMENT_MIME_TYPES = IMAGE_MIME_TYPES + ['application/pdf' => 'pdf'];

/**
 * Store a single supporting document — a payment slip, a bank
 * statement, a signed agreement.
 *
 * Same guarantees as the image path: the type is taken from the
 * file itself rather than its name, and the stored name is
 * generated so a caller can never influence the path.
 *
 * @param array  $file   One entry of $_FILES (single-file shape).
 * @param string $folder Sub-folder of UPLOAD_PATH, e.g. 'payments'.
 * @return array{file: ?array{url:string, filename:string}, error: ?string}
 */
function store_uploaded_document(array $file, string $folder = 'documents'): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['file' => null, 'error' => null];   // nothing chosen
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['file' => null, 'error' => 'The file could not be uploaded.'];
    }
    if (($file['size'] ?? 0) > IMAGE_MAX_BYTES) {
        return ['file' => null, 'error' => 'The file is larger than 5 MB.'];
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        return ['file' => null, 'error' => 'That was not a valid upload.'];
    }

    $check = \MyHealth\Core\Security\SecurityGuard::validateDocumentFile(
        $file['tmp_name'],
        IMAGE_MAX_BYTES,
        DOCUMENT_MIME_TYPES
    );
    if (!$check['ok']) {
        return ['file' => null, 'error' => $check['error'] ?? 'Attach a JPEG, PNG, WebP, GIF or PDF.'];
    }

    $folder = preg_replace('/[^a-z0-9_-]/i', '', $folder) ?: 'documents';
    $dir    = rtrim(UPLOAD_PATH, '/') . '/' . $folder . '/';
    if ($why = upload_dir_problem($dir)) {
        return ['file' => null, 'error' => $why];
    }

    $filename = 'doc_' . \MyHealth\Core\Security\SecurityGuard::secureRandomToken(16) . '.' . $check['ext'];
    if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
        return ['file' => null, 'error' =>
            upload_dir_problem($dir) ?? 'The file could not be saved to ' . $dir . '.'];
    }
    @chmod($dir . $filename, 0640);

    return [
        'file'  => [
            'url'      => rtrim(UPLOAD_URL, '/') . '/' . $folder . '/' . $filename,
            'filename' => $filename,
        ],
        'error' => null,
    ];
}

/**
 * Attach stored images to a product, making the first one primary
 * when the product has no primary image yet.
 */
function attach_product_images(int $productId, array $stored): void
{
    if (!$stored) {
        return;
    }
    $hasPrimary = (bool) db_value(
        "SELECT 1 FROM product_images WHERE product_id = :id AND is_primary",
        [':id' => $productId]
    );
    $nextOrder = (int) db_value(
        "SELECT COALESCE(MAX(sort_order), -1) + 1 FROM product_images WHERE product_id = :id",
        [':id' => $productId]
    );

    foreach ($stored as $img) {
        db_run(
            "INSERT INTO product_images (product_id, image_url, is_primary, sort_order)
             VALUES (:pid, :url, :primary, :ord)",
            [
                ':pid'     => $productId,
                ':url'     => $img['url'],
                ':primary' => $hasPrimary ? 'f' : 't',
                ':ord'     => $nextOrder++,
            ]
        );
        $hasPrimary = true;
    }
}

/**
 * Make sure an upload folder exists and can be written to, and say
 * precisely what is wrong when it cannot.
 *
 * ── Why this is worth its own function ──────────────────────────
 *  "Failed to save logo to server" is a true statement and a
 *  useless one. It does not say which folder, whether it exists,
 *  or that the cure is one chmod. That message cost a round trip.
 *
 *  There are only a few reasons `move_uploaded_file()` fails, and
 *  the application can tell them apart:
 *
 *    the folder is missing and cannot be created  → the PARENT is
 *                                                    not writable
 *    the folder exists but is not writable        → it belongs to
 *                                                    another user
 *    the disk is full                             → free space
 *
 *  Each of those has a different fix, so each gets a different
 *  sentence.
 *
 * ── It tries before it complains ────────────────────────────────
 *  A folder that exists but is not writable is worth one attempt
 *  at chmod: where the web server owns the parent, or shares its
 *  group, that quietly fixes it. Where it does not, nothing is
 *  lost and the message below is still accurate.
 *
 * @return string|null null when the folder is ready, otherwise why not.
 */
function upload_dir_problem(string $dir): ?string
{
    $dir    = rtrim($dir, '/\\') . '/';
    $parent = dirname(rtrim($dir, '/\\'));

    $me = function_exists('posix_geteuid') && function_exists('posix_getpwuid')
        ? (@posix_getpwuid(posix_geteuid())['name'] ?? 'the web server') : 'the web server';

    $ownerOf = static function (string $path): ?string {
        if (!function_exists('posix_getpwuid')) {
            return null;
        }
        $st = @stat($path);
        if (!$st) {
            return null;
        }
        return (string) (@posix_getpwuid($st['uid'])['name'] ?? $st['uid']);
    };

    $fixHint = static function (string $path) use ($me, $ownerOf): string {
        $owner = $ownerOf($path);
        $clean = rtrim($path, '/\\');
        if ($owner !== null && $owner !== $me && $me !== 'the web server') {
            return "It is owned by $owner, while the web server runs as $me (so chmod 775 alone will not grant write access). "
                 . "Run: setfacl -R -m u:$me:rwx $clean && setfacl -R -d -m u:$me:rwx $clean  "
                 . "(or: sudo chown -R $me:$me $clean)";
        }
        return "Run: chmod 775 $clean";
    };

    if (!is_dir($dir)) {
        if (!is_dir($parent)) {
            return "The uploads folder is missing entirely ($parent). "
                 . "Create it and give the web server ($me) permission to write to it.";
        }
        if (!is_writable($parent)) {
            return "The web server ($me) cannot create $dir because it cannot write to $parent. "
                 . $fixHint($parent);
        }
        if (!@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return "Could not create $dir. " . $fixHint($parent);
        }
    }

    if (!is_writable($dir)) {
        // One attempt, then the truth.
        @chmod($dir, 0775);
        clearstatcache(true, $dir);
    }

    if (!is_writable($dir)) {
        return "The folder $dir is not writable by $me. " . $fixHint($dir);
    }

    // A full disk fails the same way and needs saying differently.
    $free = @disk_free_space($dir);
    if ($free !== false && $free < 1024 * 1024) {
        return "There is no space left on the disk holding $dir.";
    }

    return null;
}

/**
 * Reduce a stored document path to the "folder/name" the private
 * document endpoint speaks in.
 *
 * What is actually in the database is not one shape, after several
 * years of the application: an absolute URL from when UPLOAD_URL
 * was baked in, a rooted "/uploads/payments/doc_x.pdf", or a bare
 * "payments/doc_x.pdf". All of them reduce to the last two
 * segments, which is all the endpoint wants.
 *
 * This is the ONE place that reduction happens. It used to be
 * inline in private_document_url() while public/documents/view.php
 * decided ownership with its own LIKE '%/leave/<name>' — and that
 * pattern needs a slash before the folder, which the bare shape
 * has not got. So the link rendered, the employee clicked it, and
 * their own sick note came back 404. Two readings of one format is
 * the bug; one function is the fix.
 *
 * @param  ?string $stored  proof_url / agreement_url as recorded
 * @return ?string          "folder/name", or null if there is no document
 */
function private_document_ref(?string $stored): ?string
{
    $stored = trim((string) $stored);
    if ($stored === '') {
        return null;
    }

    // Drop any scheme and host, then take the folder and filename.
    $path  = parse_url($stored, PHP_URL_PATH) ?: $stored;
    $parts = array_values(array_filter(explode('/', str_replace('\\', '/', $path)),
        static fn($p) => $p !== '' && $p !== '.' && $p !== '..'));

    if (count($parts) < 2) {
        return null;
    }
    $name   = array_pop($parts);
    $folder = array_pop($parts);

    return $folder . '/' . $name;
}

/**
 * The link to a private uploaded document.
 *
 * @param  ?string $stored  proof_url / agreement_url as recorded
 * @return ?string          a URL to follow, or null if there is no document
 */
function private_document_url(?string $stored, bool $download = false): ?string
{
    $ref = private_document_ref($stored);
    if ($ref === null) {
        return null;
    }

    [$folder, $name] = explode('/', $ref, 2);

    return url('documents/view.php?f=' . rawurlencode($folder) . '/' . rawurlencode($name)
        . ($download ? '&dl=1' : ''));
}
