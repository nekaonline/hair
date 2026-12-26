<?php

final class SmsService
{
    public static function send(string $mobile, string $message): bool
    {
        $mobile = normalize_mobile($mobile);
        if (!valid_mobile($mobile)) {
            return false;
        }
        $mode = setting('sms_mode', 'test');
        if ($mode === 'test') {
            $config = require dirname(__DIR__) . '/config/app.php';
            $line = json_encode(['to' => $mobile, 'message' => $message, 'mode' => 'test', 'at' => date('c')], JSON_UNESCAPED_UNICODE) . PHP_EOL;
            file_put_contents($config['log_path'] . '/sms.log', $line, FILE_APPEND | LOCK_EX);
            return true;
        }
        $apiKey = trim((string) setting('sms_api_key', ''));
        if ($apiKey === '') {
            throw new RuntimeException('کلید API سامانه پیامک تنظیم نشده است.');
        }
        $url = 'https://api.kavenegar.com/v1/' . rawurlencode($apiKey) . '/sms/send.json';
        $response = HttpClient::postForm($url, ['receptor' => $mobile, 'message' => $message, 'sender' => setting('sms_sender', '')]);
        if ((int) ($response['return']['status'] ?? 0) !== 200) {
            throw new RuntimeException('ارسال پیامک ناموفق بود: ' . ($response['return']['message'] ?? 'خطای ناشناخته'));
        }
        return true;
    }

    public static function bookingMessage(array $booking): string
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        $message = (string) setting('sms_template_booking', 'کد رهگیری {code} ثبت شد. {shop}');
        return strtr($message, [
            '{code}' => $booking['tracking_code'],
            '{name}' => $booking['first_name'] . ' ' . $booking['last_name'],
            '{date}' => format_jalali($booking['booking_date']),
            '{time}' => fa_digits($booking['booking_time']),
            '{deadline}' => fa_digits((new DateTimeImmutable($booking['payment_deadline']))->format('H:i')),
            '{shop}' => setting('shop_name', 'پیرایشگاه'),
        ]);
    }

    public static function paidMessage(array $booking): string
    {
        $message = (string) setting('sms_template_paid', 'پرداخت {code} موفق بود. {date} ساعت {time}. {shop}');
        return strtr($message, [
            '{code}' => $booking['tracking_code'],
            '{name}' => $booking['first_name'] . ' ' . $booking['last_name'],
            '{date}' => format_jalali($booking['booking_date']),
            '{time}' => fa_digits($booking['booking_time']),
            '{receipt}' => $booking['receipt_number'] ?? '',
            '{shop}' => setting('shop_name', 'پیرایشگاه'),
        ]);
    }
}
