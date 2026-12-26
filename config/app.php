<?php
/**
 * تنظیمات پایه برنامه. برای تغییر مسیر پایگاه‌داده می‌توان متغیر محیطی HAIR_DB_PATH را استفاده کرد.
 */
$root = dirname(__DIR__);
return [
    'root' => $root,
    'db_path' => getenv('HAIR_DB_PATH') ?: $root . '/storage/app.sqlite',
    'timezone' => 'Asia/Tehran',
    'payment_window_minutes' => 15,
    'upload_path' => $root . '/public/uploads',
    'backup_path' => $root . '/storage/backups',
    'session_path' => $root . '/storage/sessions',
    'log_path' => $root . '/storage/logs',
];
