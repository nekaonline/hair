<?php

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    if (preg_match('#^(.*)/admin/index\.php$#', $script, $m)) {
        return $m[1] === '/' ? '' : $m[1];
    }
    if (preg_match('#^(.*)/(?:index|install)\.php$#', $script, $m)) {
        return $m[1] === '/' ? '' : $m[1];
    }
    return '';
}

function url(string $route = 'home', array $params = []): string
{
    $query = array_merge(['r' => $route], $params);
    return base_path() . '/index.php?' . http_build_query($query);
}

function admin_url(string $route = 'dashboard', array $params = []): string
{
    $query = array_merge(['r' => $route], $params);
    return base_path() . '/admin/index.php?' . http_build_query($query);
}

function asset(string $path): string
{
    return base_path() . '/assets/' . ltrim($path, '/');
}

/**
 * ساخت URL مطلق برای callback، sitemap و robots.
 * site_url می‌تواند فقط origin یا شامل مسیر نصب برنامه باشد.
 */
function absolute_url(string $relative): string
{
    $relative = '/' . ltrim($relative, '/');
    $configured = trim((string) setting('site_url', ''));
    if ($configured !== '') {
        $parts = parse_url($configured);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? (string) ($parts['host'] ?? '') : '';
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || preg_match('/[^A-Za-z0-9.\-:\[\]]/', $host) || !empty($parts['user']) || !empty($parts['pass']) || !empty($parts['query']) || !empty($parts['fragment'])) {
            throw new RuntimeException('site_url باید یک نشانی http/https معتبر و بدون userinfo، query و fragment باشد.');
        }
        $configuredBase = rtrim((string) ($parts['path'] ?? ''), '/');
        $appBase = rtrim(base_path(), '/');
        if ($appBase !== '' && ($configuredBase === $appBase || str_starts_with($configuredBase, $appBase . '/'))) {
            $relative = substr($relative, strlen($appBase)) ?: '/';
        }
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        return $scheme . '://' . $host . $port . $configuredBase . $relative;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.-]+(?::\d+)?$/', $host)) {
        throw new RuntimeException('میزبان درخواست معتبر نیست؛ site_url را تنظیم کنید.');
    }
    return ($https ? 'https' : 'http') . '://' . $host . $relative;
}

function upload_url(string $path): string
{
    $path = ltrim($path, '/');
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return base_path() . '/' . $path;
}

function redirect(string $location): void
{
    header('Location: ' . $location, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }
}

function consume_flash(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && hash_equals($_SESSION['csrf'] ?? '', $token);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(419);
        throw new RuntimeException('نشانه امنیتی فرم منقضی شده است. صفحه را refresh و دوباره تلاش کنید.');
    }
}

function &settings_cache(): array
{
    static $cache = [];
    return $cache;
}

function setting(string $key, $default = null)
{
    $cache = &settings_cache();
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    if (!Database::isInstalled()) {
        return $default;
    }
    try {
        $stmt = Database::connect()->prepare('SELECT value FROM settings WHERE key = ?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        $cache[$key] = $value === false ? $default : $value;
        return $cache[$key];
    } catch (Throwable $e) {
        return $default;
    }
}

function clear_settings_cache(): void
{
    $cache = &settings_cache();
    $cache = [];
}

function normalize_mobile(string $mobile): string
{
    $mobile = Jalali::normalizeDigits($mobile);
    $mobile = preg_replace('/[\s\-()]/', '', $mobile);
    if (str_starts_with($mobile, '+98')) {
        $mobile = '0' . substr($mobile, 3);
    } elseif (str_starts_with($mobile, '0098')) {
        $mobile = '0' . substr($mobile, 4);
    } elseif (strlen($mobile) === 10 && str_starts_with($mobile, '9')) {
        $mobile = '0' . $mobile;
    }
    return $mobile;
}

function valid_mobile(string $mobile): bool
{
    return (bool) preg_match('/^09\d{9}$/', normalize_mobile($mobile));
}

function fa_digits($value): string
{
    return strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
}

function format_price($amount): string
{
    return fa_digits(number_format((float) $amount)) . ' تومان';
}

function format_jalali(string $date, bool $weekday = false): string
{
    return fa_digits(Jalali::format($date, $weekday));
}

function render(string $template, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $path = dirname(__DIR__) . '/templates/' . $template . '.php';
    if (!is_file($path)) {
        throw new RuntimeException('قالب یافت نشد: ' . $template);
    }
    require $path;
}

function security_headers(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    if ($https) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    $csp = "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; media-src 'self' blob:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'";
    header("Content-Security-Policy: $csp");
}

function client_ip(): string
{
    // تنها وقتی پروکسی معتبر جلوی برنامه است از هدرهای پروکسی استفاده می‌کنیم.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 100);
}
