<?php

final class PaymentGateway
{
    public static function create(array $booking): array
    {
        // مبلغ و وضعیت همیشه از پایگاه‌داده خوانده می‌شوند، نه از آرایه ورودی کنترلر.
        $booking = BookingService::byId((int) ($booking['id'] ?? 0));
        if (!$booking) {
            throw new RuntimeException('نوبت یافت نشد.');
        }
        if (!BookingService::canPay($booking)) {
            throw new RuntimeException('این نوبت امکان پرداخت ندارد یا منقضی شده است.');
        }
        $mode = setting('payment_mode', 'test') === 'live' ? 'live' : 'test';
        $authority = bin2hex(random_bytes(24));
        $pdo = Database::connect();
        $stmt = $pdo->prepare('INSERT INTO payments (booking_id, authority, amount, status, gateway) VALUES (?, ?, ?, \'pending\', ?)');
        $stmt->execute([$booking['id'], $authority, (int) $booking['amount'], $mode]);
        $paymentId = (int) $pdo->lastInsertId();
        if ($mode === 'test') {
            return ['authority' => $authority, 'url' => url('mock-pay', ['authority' => $authority]), 'mode' => 'test'];
        }
        $merchant = trim((string) setting('payment_merchant_id', ''));
        if ($merchant === '') {
            throw new RuntimeException('مرچنت‌کد درگاه پرداخت تنظیم نشده است.');
        }
        if (trim((string) setting('site_url', '')) === '') {
            throw new RuntimeException('برای پرداخت واقعی، نشانی سایت (site_url) را در تنظیمات وارد کنید.');
        }
        if (!preg_match('#^https://#i', (string) setting('site_url', ''))) {
            throw new RuntimeException('برای پرداخت واقعی، site_url باید HTTPS باشد.');
        }
        $callback = absolute_url(url('payment/callback'));
        $response = HttpClient::postJson('https://api.zarinpal.com/pg/v4/payment/request.json', [
            'merchant_id' => $merchant,
            'amount' => (int) $booking['amount'] * 10, // زرین‌پال ریال؛ مبالغ داخلی تومان
            'description' => 'پرداخت نوبت ' . $booking['tracking_code'],
            'callback_url' => $callback,
            'metadata' => ['tracking_code' => $booking['tracking_code']],
        ]);
        if ((int) ($response['data']['code'] ?? 0) !== 100) {
            $pdo->prepare("UPDATE payments SET status='failed', response=? WHERE authority=?")->execute([json_encode($response, JSON_UNESCAPED_UNICODE), $authority]);
            throw new RuntimeException('درگاه پرداخت خطا داد: ' . ($response['errors']['message'] ?? $response['message'] ?? 'خطای ناشناخته'));
        }
        $gatewayAuthority = (string) $response['data']['authority'];
        $pdo->prepare('UPDATE payments SET authority=? WHERE id=?')->execute([$gatewayAuthority, $paymentId]);
        // authority محلی با authority صادرشده از درگاه جایگزین می‌شود.
        return ['authority' => $gatewayAuthority, 'url' => 'https://www.zarinpal.com/pg/startPay/' . rawurlencode($gatewayAuthority), 'mode' => 'live'];
    }

    public static function callback(string $authority, string $status): array
    {
        $payment = self::payment($authority);
        if (!$payment) {
            throw new RuntimeException('تراکنش یافت نشد.');
        }
        if ($payment['status'] === 'success') {
            return BookingService::byId((int) $payment['booking_id']);
        }
        if ($payment['status'] !== 'pending') {
            throw new RuntimeException('این تراکنش دیگر در انتظار پرداخت نیست.');
        }
        if ($status !== 'OK') {
            Database::connect()->prepare("UPDATE payments SET status='failed', response=? WHERE authority=?")->execute(['callback:' . $status, $authority]);
            throw new RuntimeException('پرداخت توسط کاربر لغو یا ناموفق بود.');
        }
        if ($payment['gateway'] !== 'live') {
            throw new RuntimeException('این لینک برای پرداخت آزمایشی است و باید از صفحه تأیید استفاده شود.');
        }
        $merchant = trim((string) setting('payment_merchant_id', ''));
        $response = HttpClient::postJson('https://api.zarinpal.com/pg/v4/payment/verify.json', [
            'merchant_id' => $merchant,
            'amount' => (int) $payment['amount'] * 10,
            'authority' => $authority,
        ]);
        if ((int) ($response['data']['code'] ?? 0) !== 100) {
            Database::connect()->prepare("UPDATE payments SET status='failed', response=? WHERE authority=?")->execute([json_encode($response, JSON_UNESCAPED_UNICODE), $authority]);
            throw new RuntimeException('تأیید پرداخت در درگاه انجام نشد.');
        }
        return self::markPaid($authority, (string) ($response['data']['ref_id'] ?? ''), json_encode($response, JSON_UNESCAPED_UNICODE));
    }

    /** تأیید پرداخت آزمایشی فقط با جلسه امن یا موبایل + کد رهگیری. */
    public static function completeMock(string $authority, string $mobile, string $code): array
    {
        $booking = BookingService::byCredentials($mobile, $code);
        $payment = self::payment($authority);
        if (!$booking || !$payment || (int) $payment['booking_id'] !== (int) $booking['id'] || $payment['gateway'] !== 'test') {
            throw new RuntimeException('اطلاعات پرداخت با نوبت مطابقت ندارد.');
        }
        return self::markPaid($authority, 'MOCK-' . strtoupper(bin2hex(random_bytes(6))), 'mock-confirmation');
    }

    public static function markPaid(string $authority, string $reference, string $response): array
    {
        $result = Database::immediateTransaction(function (PDO $pdo) use ($authority, $reference, $response): array {
            $stmt = $pdo->prepare('SELECT * FROM payments WHERE authority=?');
            $stmt->execute([$authority]);
            $payment = $stmt->fetch();
            if (!$payment) {
                throw new RuntimeException('تراکنش یافت نشد.');
            }
            if ($payment['status'] === 'success') {
                $booking = BookingService::byId((int) $payment['booking_id']);
                return $booking;
            }
            if ($payment['status'] !== 'pending') {
                throw new RuntimeException('این تراکنش دیگر در انتظار پرداخت نیست.');
            }
            $booking = BookingService::byId((int) $payment['booking_id']);
            if (!$booking || (int) $booking['amount'] !== (int) $payment['amount']) {
                throw new RuntimeException('مبلغ تراکنش با نوبت مطابقت ندارد.');
            }
            if (!BookingService::canPay($booking)) {
                throw new RuntimeException('زمان نوبت گذشته است؛ پرداخت جدید ثبت نشد.');
            }
            if ($booking['status'] !== 'pending') {
                throw new RuntimeException('وضعیت نوبت تغییر کرده است؛ پرداخت ثبت نشد.');
            }
            $receipt = 'RC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $now = Jalali::now()->format('Y-m-d H:i:s');
            $paymentUpdate = $pdo->prepare("UPDATE payments SET status='success', reference_id=?, response=?, paid_at=? WHERE authority=? AND status='pending'");
            $paymentUpdate->execute([$reference, $response, $now, $authority]);
            if ($paymentUpdate->rowCount() !== 1) {
                throw new RuntimeException('وضعیت تراکنش هم‌زمان تغییر کرده است.');
            }
            $bookingUpdate = $pdo->prepare("UPDATE bookings SET status='paid', paid_at=?, receipt_number=? WHERE id=? AND status='pending'");
            $bookingUpdate->execute([$now, $receipt, $booking['id']]);
            if ($bookingUpdate->rowCount() !== 1) {
                throw new RuntimeException('وضعیت نوبت هم‌زمان تغییر کرده است.');
            }
            $pdo->prepare("UPDATE payments SET status='failed', response='superseded' WHERE booking_id=? AND status='pending' AND authority<>?")->execute([$booking['id'], $authority]);
            return BookingService::byId((int) $booking['id']);
        });
        try {
            SmsService::send($result['mobile'], SmsService::paidMessage($result));
        } catch (Throwable $e) {
            // پرداخت موفق نباید به‌خاطر خطای پیامک rollback شود؛ خطا در لاگ ثبت می‌شود.
            error_log('SMS payment: ' . $e->getMessage());
        }
        return $result;
    }

    public static function payment(string $authority): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $authority)) {
            return null;
        }
        $stmt = Database::connect()->prepare('SELECT * FROM payments WHERE authority=?');
        $stmt->execute([$authority]);
        return $stmt->fetch() ?: null;
    }

}
