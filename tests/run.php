<?php

declare(strict_types=1);

$database = sys_get_temp_dir() . '/aria-tests-' . bin2hex(random_bytes(4)) . '.sqlite';
putenv('HAIR_DB_PATH=' . $database);
require dirname(__DIR__) . '/src/bootstrap.php';

$tests = [];
function test(string $name, callable $callback): void
{
    global $tests;
    $tests[] = [$name, $callback];
}
function check(bool $condition, string $message = 'آزمون ناموفق بود'): void
{
    if (!$condition) throw new RuntimeException($message);
}
function checkThrows(callable $callback, string $contains = ''): void
{
    try {
        $callback();
    } catch (Throwable $e) {
        if ($contains !== '' && !str_contains($e->getMessage(), $contains)) throw new RuntimeException('خطای غیرمنتظره: ' . $e->getMessage());
        return;
    }
    throw new RuntimeException('انتظار خطا وجود داشت اما خطایی رخ نداد.');
}
function futureSlot(): array
{
    for ($i = 1; $i <= 20; $i++) {
        $date = Jalali::now()->modify("+$i days")->format('Y-m-d');
        $slots = BookingService::slots(1, $date, 30);
        if ($slots) return [$date, $slots[0]];
    }
    throw new RuntimeException('ساعت آزاد برای تست پیدا نشد.');
}

Installer::install([
    'shop_name' => 'آریا تست', 'admin_name' => 'مدیر تست', 'admin_email' => 'admin@test.local',
    'admin_mobile' => '09121234567', 'admin_password' => 'password123',
]);

test('تبدیل تاریخ شمسی و میلادی', function (): void {
    check(Jalali::fromGregorian('2024-03-20') === [1403, 1, 1]);
    check(Jalali::toGregorian(1405, 10, 5) === '2026-12-26');
    check(Jalali::parse('۱۴۰۵/۱۰/۰۵') === '2026-12-26');
    checkThrows(fn() => Jalali::toGregorian(1405, 12, 30));
});

test('نرمال‌سازی موبایل ایرانی', function (): void {
    check(normalize_mobile('+989121234567') === '09121234567');
    check(normalize_mobile('۰۹۱۲ ۱۲۳ ۴۵۶۷') === '09121234567');
    check(valid_mobile('09121234567'));
    check(!valid_mobile('12345'));
});

test('پالایش XSS در ویرایشگر غنی', function (): void {
    $clean = HtmlSanitizer::clean('<p onclick="bad()">سلام<script>alert(1)</script><a href="javascript:bad">لینک</a><img src="x" onerror="bad()"></p>');
    check(!str_contains(strtolower($clean), '<script'));
    check(!str_contains(strtolower($clean), 'onclick'));
    check(!str_contains(strtolower($clean), 'javascript:'));
    check(!str_contains(strtolower($clean), 'alert(1)'));
});

test('فقط ساعت آزاد نمایش داده می‌شود و رزرو هم‌زمان رد می‌شود', function (): void {
    [$date, $time] = futureSlot();
    $input = ['mobile' => '09121234567', 'first_name' => 'آزمون', 'last_name' => 'رزرو', 'barber_id' => 1, 'service_id' => 1, 'date_jalali' => Jalali::format($date), 'time' => $time];
    $booking = BookingService::create($input);
    check($booking['status'] === 'pending');
    check(!in_array($time, BookingService::slots(1, $date, 30), true), 'ساعت رزرو‌شده هنوز آزاد است');
    checkThrows(fn() => BookingService::create($input));
    $count = (int) Database::connect()->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
    check($count === 1, 'رزرو تکراری در پایگاه‌داده ثبت شد');
});

test('مبلغ پرداخت از سرور خوانده می‌شود', function (): void {
    $booking = BookingService::byCredentials('09121234567', Database::connect()->query('SELECT tracking_code FROM bookings LIMIT 1')->fetchColumn());
    $tampered = $booking;
    $tampered['amount'] = 1;
    $payment = PaymentGateway::create($tampered);
    check($payment['authority'] !== '');
    $row = PaymentGateway::payment($payment['authority']);
    check((int) $row['amount'] === (int) $booking['amount'], 'مبلغ ورودی دستکاری شد');
    $GLOBALS['testPayment'] = $payment;
    $GLOBALS['testBooking'] = $booking;
});

test('لینک callback آزمایشی وضعیت را تغییر نمی‌دهد', function (): void {
    $payment = $GLOBALS['testPayment'];
    checkThrows(fn() => PaymentGateway::callback($payment['authority'], 'OK'));
    check(PaymentGateway::payment($payment['authority'])['status'] === 'pending');
    checkThrows(fn() => PaymentGateway::completeMock($payment['authority'], '09999999999', '00000000'));
});

test('پرداخت موفق و idempotent', function (): void {
    $payment = $GLOBALS['testPayment']; $booking = $GLOBALS['testBooking'];
    $paid = PaymentGateway::completeMock($payment['authority'], $booking['mobile'], $booking['tracking_code']);
    check($paid['status'] === 'paid');
    check(!empty($paid['receipt_number']));
    $again = PaymentGateway::completeMock($payment['authority'], $booking['mobile'], $booking['tracking_code']);
    check($again['receipt_number'] === $paid['receipt_number']);
});

test('قواعد تغییر وضعیت نوبت از پرداخت و انجام‌شده محافظت می‌کند', function (): void {
    $booking = $GLOBALS['testBooking'];
    checkThrows(fn() => BookingService::changeStatus((int) $booking['id'], 'pending'));
    $completed = BookingService::changeStatus((int) $booking['id'], 'completed');
    check($completed['status'] === 'completed');
    checkThrows(fn() => BookingService::changeStatus((int) $booking['id'], 'cancelled'));
});

test('نوبت unpaid، cancelled و expired قابل بازگردانی مستقیم نیست', function (): void {
    $id = (int) $GLOBALS['testBooking']['id'];
    $pdo = Database::connect();
    $pdo->prepare('UPDATE bookings SET status=? WHERE id=?')->execute(['pending', $id]);
    checkThrows(fn() => BookingService::changeStatus($id, 'completed'));
    $pdo->prepare('UPDATE bookings SET status=? WHERE id=?')->execute(['cancelled', $id]);
    checkThrows(fn() => BookingService::changeStatus($id, 'pending'));
    $pdo->prepare('UPDATE bookings SET status=? WHERE id=?')->execute(['expired', $id]);
    checkThrows(fn() => BookingService::changeStatus($id, 'cancelled'));
    $pdo->prepare('UPDATE bookings SET status=? WHERE id=?')->execute(['completed', $id]);
});

test('تراکنش failed نمی‌تواند نوبت را paid کند', function (): void {
    [$date, $time] = futureSlot();
    $input = ['mobile' => '09121234568', 'first_name' => 'آزمون', 'last_name' => 'تراکنش', 'barber_id' => 1, 'service_id' => 1, 'date_jalali' => Jalali::format($date), 'time' => $time];
    $booking = BookingService::create($input);
    $payment = PaymentGateway::create($booking);
    Database::connect()->prepare("UPDATE payments SET status='failed' WHERE authority=?")->execute([$payment['authority']]);
    checkThrows(fn() => PaymentGateway::completeMock($payment['authority'], $booking['mobile'], $booking['tracking_code']));
    check(BookingService::byId((int) $booking['id'])['status'] === 'pending');
});

test('CSRF و SQL Injection', function (): void {
    $_SESSION = ['csrf' => 'known-token'];
    $_POST = ['csrf_token' => 'known-token'];
    check(verify_csrf());
    $_POST['csrf_token'] = 'wrong';
    check(!verify_csrf());
    check(BookingService::byCredentials("09121234567' OR 1=1 --", '12345678') === null);
});

test('محدودیت نرخ تلاش‌ها', function (): void {
    $scope = 'test-' . bin2hex(random_bytes(3));
    for ($i = 0; $i < 5; $i++) check(RateLimiter::hit($scope, '127.0.0.1', 5, 60));
    check(!RateLimiter::hit($scope, '127.0.0.1', 5, 60));
});

test('مسیر آپلود نمی‌تواند فایل خارج از پوشه را حذف کند', function (): void {
    $target = dirname(__DIR__) . '/config/app.php';
    Upload::delete('../config/app.php');
    check(is_file($target));
});

test('ساختار آماده نسخه ۲ موجود است', function (): void {
    $schema = file_get_contents(dirname(__DIR__) . '/database/v2_schema.sql');
    check(str_contains($schema, 'educational_packages'));
    check(str_contains($schema, 'video_access_tokens'));
});

test('URL رسمی sitemap و callback از site_url ساخته می‌شود', function (): void {
    $stmt = Database::connect()->prepare("INSERT INTO settings (key,value) VALUES ('site_url','https://barber.example.com/hair') ON CONFLICT(key) DO UPDATE SET value=excluded.value");
    $stmt->execute();
    clear_settings_cache();
    $_SERVER['SCRIPT_NAME'] = '/hair/index.php';
    $_SERVER['HTTP_HOST'] = 'untrusted.invalid';
    check(absolute_url(url('booking')) === 'https://barber.example.com/hair/index.php?r=booking');
    Database::connect()->prepare("UPDATE settings SET value='' WHERE key='site_url'")->execute();
    clear_settings_cache();
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['HTTP_HOST'] = 'localhost:8080';
    $_SERVER['HTTPS'] = 'off';
    check(absolute_url(url('booking')) === 'http://localhost:8080/index.php?r=booking');
});

$failed = 0;
foreach ($tests as [$name, $callback]) {
    try {
        $callback();
        echo "PASS  $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL  $name — {$e->getMessage()}\n";
    }
}
echo "\n" . (count($tests) - $failed) . '/' . count($tests) . " آزمون موفق بود.\n";
Database::disconnect();
foreach ([$database, $database . '-wal', $database . '-shm'] as $file) if (is_file($file)) @unlink($file);
exit($failed ? 1 : 0);
