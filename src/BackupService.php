<?php

final class BackupService
{
    public static function create(string $note = 'manual'): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('افزونه Zip برای پشتیبان‌گیری لازم است.');
        }
        $config = require dirname(__DIR__) . '/config/app.php';
        if (!is_dir($config['backup_path'])) {
            mkdir($config['backup_path'], 0775, true);
        }
        Database::connect()->exec('PRAGMA wal_checkpoint(FULL)');
        $filename = 'hair-backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $path = $config['backup_path'] . '/' . $filename;
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('ایجاد فایل پشتیبان ممکن نبود.');
        }
        $zip->addFile($config['db_path'], 'database/app.sqlite');
        $zip->addFromString('README.txt', "پشتیبان آریا\n" . $note . "\n" . date('c') . "\n");
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($config['upload_path'], FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $extension = strtolower($file->getExtension());
            if ($file->isFile() && in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'webm'], true)) {
                $zip->addFile($file->getPathname(), 'uploads/' . $iterator->getSubPathname());
            }
        }
        $zip->close();
        $stmt = Database::connect()->prepare('INSERT INTO backups (filename, size, status) VALUES (?, ?, \'ready\')');
        $stmt->execute([$filename, filesize($path)]);
        Database::connect()->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (\'backup_last_at\', ?)')->execute([date('Y-m-d H:i:s')]);
        return $path;
    }

    public static function autoIfDue(): void
    {
        if (!Database::isInstalled() || setting('auto_backup', '1') !== '1') {
            return;
        }
        $last = (string) setting('backup_last_at', '');
        if ($last === '' || strtotime($last) < time() - 86400) {
            try {
                self::create('automatic');
            } catch (Throwable $e) {
                error_log('Automatic backup: ' . $e->getMessage());
            }
        }
    }

    public static function restore(string $filename): void
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        $base = realpath($config['backup_path']);
        $path = realpath($base . '/' . basename($filename));
        if (!$base || !$path || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) {
            throw new RuntimeException('فایل پشتیبان معتبر نیست.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('فایل ZIP خوانده نشد.');
        }
        $databaseEntry = $zip->getFromName('database/app.sqlite');
        if ($databaseEntry === false || strlen($databaseEntry) < 16) {
            $zip->close();
            throw new RuntimeException('database/app.sqlite در پشتیبان وجود ندارد.');
        }
        // قبل از جایگزینی، ساختار ورودی‌ها را برای مسیرهای خطرناک بررسی می‌کنیم.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_starts_with($name, '/') || str_contains($name, '..') || !preg_match('#^(database/app\.sqlite|uploads/[A-Za-z0-9_./-]+|README\.txt)$#', $name)) {
                $zip->close();
                throw new RuntimeException('مسیر ناامن در فایل پشتیبان شناسایی شد.');
            }
            if ($name === 'uploads/.gitkeep') {
                // compatibility با پشتیبان‌های نسخه قبلی؛ فایل خالی و بی‌خطر است.
                continue;
            }
            if (str_starts_with($name, 'uploads/')) {
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'webm'], true)) {
                    $zip->close();
                    throw new RuntimeException('نوع فایل در پشتیبان مجاز نیست.');
                }
            }
        }
        $temp = $config['db_path'] . '.restore-' . bin2hex(random_bytes(4));
        try {
            $written = file_put_contents($temp, $databaseEntry);
            if ($written === false || $written < 16) {
                throw new RuntimeException('بازنویسی پایگاه‌داده ممکن نبود.');
            }
            $check = new PDO('sqlite:' . $temp, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $integrity = $check->query('PRAGMA integrity_check')->fetchColumn();
            $tables = (int) $check->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name IN ('users','bookings','settings')")->fetchColumn();
            $check = null;
            if ($integrity !== 'ok' || $tables !== 3) {
                throw new RuntimeException('فایل پایگاه‌داده در پشتیبان معتبر نیست.');
            }
        } catch (Throwable $e) {
            if (is_file($temp)) @unlink($temp);
            $zip->close();
            throw $e;
        }
        Database::disconnect();
        if (!rename($temp, $config['db_path'])) {
            throw new RuntimeException('جایگزینی پایگاه‌داده ممکن نبود.');
        }
        // فایل‌های آپلود موجود در پشتیبان، بدون اجازه نوشتن خارج از پوشه آپلود استخراج می‌شوند.
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (str_starts_with($name, 'uploads/')) {
                $target = $config['upload_path'] . '/' . substr($name, 7);
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0775, true);
                }
                file_put_contents($target, $zip->getFromIndex($i));
            }
        }
        $zip->close();
    }
}
