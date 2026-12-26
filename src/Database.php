<?php

final class Database
{
    private static ?PDO $pdo = null;
    private static ?string $connectedPath = null;

    public static function path(): string
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        return $config['db_path'];
    }

    public static function connect(?string $path = null): PDO
    {
        $path = $path ?? self::path();
        if (self::$pdo instanceof PDO && self::$connectedPath === $path) {
            return self::$pdo;
        }
        if ($path !== ':memory:') {
            $directory = dirname($path);
            if (!is_dir($directory)) {
                mkdir($directory, 0775, true);
            }
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        if ($path !== ':memory:') {
            $pdo->exec('PRAGMA journal_mode = WAL');
        }
        self::$pdo = $pdo;
        self::$connectedPath = $path;
        return $pdo;
    }

    public static function isInstalled(): bool
    {
        $path = self::path();
        if ($path === ':memory:' || !is_file($path) || filesize($path) === 0) {
            return false;
        }
        try {
            $pdo = self::connect($path);
            $table = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
            return $table === 'users';
        } catch (Throwable $e) {
            return false;
        }
    }

    /** تراکنش immediate برای جلوگیری از رزرو هم‌زمان دو کاربر. */
    public static function immediateTransaction(callable $callback)
    {
        $pdo = self::connect();
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $callback($pdo);
            $pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (Throwable $ignored) {
            }
            throw $e;
        }
    }

    public static function disconnect(): void
    {
        self::$pdo = null;
        self::$connectedPath = null;
    }
}
