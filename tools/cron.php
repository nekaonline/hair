<?php
/**
 * Cron ساعت‌ی: انقضای نوبت‌های گذشته و پشتیبان خودکار روزانه.
 * مثال: 0 * * * * php /var/www/hair/tools/cron.php >> /var/log/hair-cron.log 2>&1
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/src/bootstrap.php';
if (!Database::isInstalled()) {
    fwrite(STDERR, "Program is not installed.\n");
    exit(1);
}
BookingService::expirePastBookings();
BackupService::autoIfDue();
echo date('c') . " Cron completed\n";
