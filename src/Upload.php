<?php

final class Upload
{
    public static function image(array $file, string $subfolder = ''): string
    {
        return self::store($file, ['image/jpeg', 'image/png', 'image/webp'], ['jpg', 'jpeg', 'png', 'webp'], 5 * 1024 * 1024, $subfolder);
    }

    public static function video(array $file): string
    {
        return self::store($file, ['video/mp4', 'video/webm'], ['mp4', 'webm'], 100 * 1024 * 1024, 'videos');
    }

    private static function store(array $file, array $mimes, array $extensions, int $maxSize, string $subfolder): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            throw new RuntimeException('فایل آپلود نشد.');
        }
        if (($file['size'] ?? 0) > $maxSize) {
            throw new RuntimeException('حجم فایل از حد مجاز بیشتر است.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $extension = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($mime, $mimes, true) || !in_array($extension, $extensions, true)) {
            throw new RuntimeException('نوع فایل مجاز نیست.');
        }
        $config = require dirname(__DIR__) . '/config/app.php';
        $directory = $config['upload_path'] . ($subfolder !== '' ? '/' . $subfolder : '');
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $name = bin2hex(random_bytes(20)) . '.' . $extension;
        $destination = $directory . '/' . $name;
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('ذخیره فایل ممکن نبود.');
        }
        chmod($destination, 0644);
        return 'uploads/' . ($subfolder !== '' ? $subfolder . '/' : '') . $name;
    }

    public static function delete(string $relativePath): void
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        $base = realpath($config['upload_path']);
        $path = realpath($config['root'] . '/public/' . ltrim($relativePath, '/'));
        if ($base && $path && str_starts_with($path, $base . DIRECTORY_SEPARATOR) && is_file($path)) {
            unlink($path);
        }
    }
}
