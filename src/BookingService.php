<?php

final class BookingService
{
    public static function slots(int $barberId, string $gregorianDate, int $durationMinutes): array
    {
        $date = new DateTimeImmutable($gregorianDate);
        $day = (int) $date->format('N');
        $pdo = Database::connect();
        $stmt = $pdo->prepare('SELECT start_time, end_time, slot_interval FROM working_hours WHERE barber_id=? AND day_of_week=? AND active=1 ORDER BY start_time');
        $stmt->execute([$barberId, $day]);
        $hours = $stmt->fetchAll();
        $stmt = $pdo->prepare("SELECT booking_time, duration_minutes FROM bookings WHERE barber_id=? AND booking_date=? AND status IN ('pending','paid','completed')");
        $stmt->execute([$barberId, $gregorianDate]);
        $reserved = $stmt->fetchAll();
        $now = Jalali::now();
        $slots = [];
        foreach ($hours as $hour) {
            $start = self::minutes($hour['start_time']);
            $end = self::minutes($hour['end_time']);
            $interval = max(5, (int) $hour['slot_interval']);
            for ($candidate = $start; $candidate + $durationMinutes <= $end; $candidate += $interval) {
                $time = sprintf('%02d:%02d', intdiv($candidate, 60), $candidate % 60);
                $slotDate = new DateTimeImmutable($gregorianDate . ' ' . $time);
                if ($slotDate <= $now->modify('+15 minutes')) {
                    continue;
                }
                $overlap = false;
                foreach ($reserved as $booking) {
                    $bookedStart = self::minutes($booking['booking_time']);
                    $bookedEnd = $bookedStart + max(5, (int) $booking['duration_minutes']);
                    if ($candidate < $bookedEnd && $bookedStart < $candidate + $durationMinutes) {
                        $overlap = true;
                        break;
                    }
                }
                if (!$overlap) {
                    $slots[$time] = $time;
                }
            }
        }
        ksort($slots);
        return array_values($slots);
    }

    public static function create(array $input): array
    {
        $mobile = normalize_mobile((string) ($input['mobile'] ?? ''));
        $firstName = trim((string) ($input['first_name'] ?? ''));
        $lastName = trim((string) ($input['last_name'] ?? ''));
        $barberId = (int) ($input['barber_id'] ?? 0);
        $serviceId = (int) ($input['service_id'] ?? 0);
        if (!valid_mobile($mobile)) {
            throw new InvalidArgumentException('شماره موبایل معتبر نیست.');
        }
        if (mb_strlen($firstName) < 2 || mb_strlen($lastName) < 2) {
            throw new InvalidArgumentException('نام و نام خانوادگی را کامل وارد کنید.');
        }
        $pdo = Database::connect();
        $serviceStmt = $pdo->prepare('SELECT * FROM services WHERE id=? AND active=1');
        $serviceStmt->execute([$serviceId]);
        $service = $serviceStmt->fetch();
        $barberStmt = $pdo->prepare('SELECT * FROM barbers WHERE id=? AND active=1');
        $barberStmt->execute([$barberId]);
        $barber = $barberStmt->fetch();
        if (!$service || !$barber) {
            throw new InvalidArgumentException('سرویس یا آرایشگر انتخاب‌شده فعال نیست.');
        }
        $date = Jalali::parse((string) ($input['date_jalali'] ?? ''));
        $time = (string) ($input['time'] ?? '');
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            throw new InvalidArgumentException('ساعت نوبت معتبر نیست.');
        }
        $appointment = new DateTimeImmutable($date . ' ' . $time);
        if ($appointment <= Jalali::now()->modify('+15 minutes')) {
            throw new InvalidArgumentException('برای نوبت جدید باید حداقل ۱۵ دقیقه بعد از اکنون انتخاب کنید.');
        }
        $duration = max(5, (int) $service['duration_minutes']);
        $amount = max(0, (int) $service['price']);
        $config = require dirname(__DIR__) . '/config/app.php';
        $notes = trim((string) ($input['notes'] ?? ''));
        return Database::immediateTransaction(function (PDO $pdo) use ($mobile, $firstName, $lastName, $barberId, $serviceId, $date, $time, $duration, $amount, $config, $notes): array {
            // بررسی مجدد داخل تراکنش، شرط رقابت بین دو درخواست را می‌بندد.
            $slots = self::slots($barberId, $date, $duration);
            if (!in_array($time, $slots, true)) {
                throw new RuntimeException('این ساعت قبلاً رزرو شده یا در ساعت کاری آرایشگر نیست.');
            }
            $code = (string) random_int(10000000, 99999999);
            $check = $pdo->prepare('SELECT id FROM bookings WHERE tracking_code=?');
            while (true) {
                $check->execute([$code]);
                if (!$check->fetchColumn()) {
                    break;
                }
                $code = (string) random_int(10000000, 99999999);
            }
            $deadline = Jalali::now()->modify('+' . (int) $config['payment_window_minutes'] . ' minutes')->format('Y-m-d H:i:s');
            $stmt = $pdo->prepare('INSERT INTO bookings (tracking_code, mobile, first_name, last_name, barber_id, service_id, booking_date, booking_time, duration_minutes, amount, status, payment_deadline, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?)');
            $stmt->execute([$code, $mobile, $firstName, $lastName, $barberId, $serviceId, $date, $time, $duration, $amount, $deadline, $notes]);
            $id = (int) $pdo->lastInsertId();
            $booking = $pdo->query('SELECT b.*, s.name AS service_name, s.price AS service_price, br.name AS barber_name FROM bookings b JOIN services s ON s.id=b.service_id JOIN barbers br ON br.id=b.barber_id WHERE b.id=' . $id)->fetch();
            return $booking;
        });
    }

    public static function byCredentials(string $mobile, string $code): ?array
    {
        $mobile = normalize_mobile($mobile);
        $code = Jalali::normalizeDigits(trim($code));
        if (!valid_mobile($mobile) || !preg_match('/^\d{8}$/', $code)) {
            return null;
        }
        $stmt = Database::connect()->prepare('SELECT b.*, s.name AS service_name, br.name AS barber_name, br.photo AS barber_photo FROM bookings b JOIN services s ON s.id=b.service_id JOIN barbers br ON br.id=b.barber_id WHERE b.mobile=? AND b.tracking_code=? LIMIT 1');
        $stmt->execute([$mobile, $code]);
        $booking = $stmt->fetch();
        return $booking ?: null;
    }

    public static function byId(int $id): ?array
    {
        $stmt = Database::connect()->prepare('SELECT b.*, s.name AS service_name, br.name AS barber_name, br.photo AS barber_photo FROM bookings b JOIN services s ON s.id=b.service_id JOIN barbers br ON br.id=b.barber_id WHERE b.id=?');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function canPay(array $booking): bool
    {
        if (($booking['status'] ?? '') !== 'pending') {
            return false;
        }
        $appointment = new DateTimeImmutable($booking['booking_date'] . ' ' . $booking['booking_time']);
        return $appointment > Jalali::now();
    }

    public static function changeStatus(int $id, string $status): array
    {
        if (!in_array($status, ['pending', 'cancelled', 'expired', 'completed'], true)) {
            throw new InvalidArgumentException('وضعیت انتخاب‌شده مجاز نیست.');
        }
        return Database::immediateTransaction(function (PDO $pdo) use ($id, $status): array {
            $stmt = $pdo->prepare('SELECT * FROM bookings WHERE id=?');
            $stmt->execute([$id]);
            $booking = $stmt->fetch();
            if (!$booking) {
                throw new RuntimeException('نوبت یافت نشد.');
            }
            $current = (string) $booking['status'];
            if ($current === $status) {
                return self::byId($id);
            }
            if ($status === 'completed' && $current !== 'paid') {
                throw new RuntimeException('ابتدا پرداخت نوبت باید موفق باشد.');
            }
            if ($current === 'paid' && !in_array($status, ['completed', 'cancelled'], true)) {
                throw new RuntimeException('نوبت پرداخت‌شده را نمی‌توان به وضعیت پرداخت‌نشده برگرداند.');
            }
            if ($current === 'completed' && $status !== 'completed') {
                throw new RuntimeException('نوبت انجام‌شده قابل تغییر وضعیت نیست.');
            }
            if (in_array($current, ['cancelled', 'expired', 'failed'], true)) {
                throw new RuntimeException('نوبت بسته‌شده را نمی‌توان مستقیم فعال کرد.');
            }
            $update = $pdo->prepare('UPDATE bookings SET status=? WHERE id=? AND status=?');
            $update->execute([$status, $id, $current]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('وضعیت نوبت هم‌زمان تغییر کرده است.');
            }
            return self::byId($id);
        });
    }

    public static function statusLabel(string $status): string
    {
        return ['pending' => 'در انتظار پرداخت', 'paid' => 'پرداخت‌شده', 'cancelled' => 'لغو شده', 'expired' => 'منقضی', 'completed' => 'انجام شده', 'failed' => 'پرداخت ناموفق'][$status] ?? $status;
    }

    public static function expirePastBookings(): void
    {
        if (!Database::isInstalled()) {
            return;
        }
        $now = Jalali::now()->format('Y-m-d H:i:s');
        $stmt = Database::connect()->prepare("SELECT id, booking_date, booking_time FROM bookings WHERE status='pending'");
        $stmt->execute();
        $update = Database::connect()->prepare("UPDATE bookings SET status='expired' WHERE id=? AND status='pending'");
        foreach ($stmt->fetchAll() as $booking) {
            if ($booking['booking_date'] . ' ' . $booking['booking_time'] < $now) {
                $update->execute([$booking['id']]);
            }
        }
    }

    private static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));
        return $hours * 60 + $minutes;
    }
}
