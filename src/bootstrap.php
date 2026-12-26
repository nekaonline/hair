<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$config = require $root . '/config/app.php';
date_default_timezone_set($config['timezone']);
// در محیط تست PHP-WASM، HTTPS به‌صورت پیش‌فرض روی on است؛ پرچم اختصاصی فقط برای پیش‌نمای محلی.
if (getenv('HAIR_WASM') === '1') {
    $_SERVER['HTTPS'] = 'off';
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';
}

spl_autoload_register(function (string $class) use ($root): void {
    $file = $root . '/src/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
require $root . '/src/functions.php';

foreach ([$config['session_path'], $config['backup_path'], $config['log_path'], $config['upload_path']] as $directory) {
    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }
}

if (PHP_SAPI !== 'cli') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('hair_session');
        session_save_path($config['session_path']);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => base_path() ?: '/',
            'httponly' => true,
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'samesite' => 'Lax',
        ]);
        session_start();
    }
    security_headers();
}

if (getenv('HAIR_DEBUG') !== '1') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $config['log_path'] . '/php-error.log');
}
