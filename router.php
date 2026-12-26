<?php
/**
 * Router برای دستور محلی:
 * php -S 0.0.0.0:8000 -t public router.php
 * فایل‌های موجود (assets و فایل‌های PHP) مستقیماً توسط سرور serving می‌شوند.
 */
$publicRoot = realpath(__DIR__ . '/public');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$decodedPath = rawurldecode($path);
$segments = explode('/', str_replace('\\', '/', $decodedPath));
if (str_contains($decodedPath, "\0") || in_array('..', $segments, true) || str_contains($decodedPath, '\\')) {
    http_response_code(404);
    return true;
}

$candidate = realpath($publicRoot . $decodedPath);
if ($candidate !== false && is_file($candidate)) {
    $insidePublic = str_starts_with($candidate, $publicRoot . DIRECTORY_SEPARATOR);
    $relative = ltrim(str_replace('\\', '/', substr($candidate, strlen($publicRoot))), '/');
    $hidden = false;
    foreach (explode('/', $relative) as $segment) {
        if (str_starts_with($segment, '.') && $segment !== '.well-known') {
            $hidden = true;
            break;
        }
    }
    $sensitive = (bool) preg_match('/\.(sqlite3?|db|log|env|ini|zip|sql)$/i', $candidate);
    if (!$insidePublic || $hidden || $sensitive) {
        http_response_code(404);
        return true;
    }
    return false;
}

if (str_starts_with($path, '/admin')) {
    require __DIR__ . '/public/admin/index.php';
} else {
    require __DIR__ . '/public/index.php';
}
