<?php

/**
 * تبدیل تاریخ شمسی و میلادی بدون وابستگی به افزونه intl.
 * تاریخ‌های پایگاه‌داده همیشه میلادی ISO هستند؛ نمایش و ورودی کاربر شمسی است.
 */
final class Jalali
{
    private static array $jalaliToGregorianCache = [];
    private static array $monthNames = [1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];

    public static function now(): DateTimeImmutable
    {
        $config = require dirname(__DIR__) . '/config/app.php';
        return new DateTimeImmutable('now', new DateTimeZone($config['timezone']));
    }

    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $gdm = [0, 31, 59, 90, 120, 152, 181, 212, 243, 273, 304, 334];
        $jy = $gy <= 1599 ? 0 : 979;
        $gy -= $gy <= 1599 ? 0 : 1600;
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 365 * $gy + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) - 80 + $gd + $gdm[$gm - 1];
        $jy += 33 * intdiv($days, 12053);
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }
        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + $days % 31;
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + ($days - 186) % 30;
        }
        return [$jy, $jm, $jd];
    }

    public static function fromGregorian(string $date): array
    {
        $d = new DateTimeImmutable($date);
        return self::gregorianToJalali((int) $d->format('Y'), (int) $d->format('n'), (int) $d->format('j'));
    }

    public static function toGregorian(int $jy, int $jm, int $jd): string
    {
        if ($jm < 1 || $jm > 12 || $jd < 1 || $jd > 31) {
            throw new InvalidArgumentException('تاریخ شمسی معتبر نیست.');
        }
        $key = "$jy-$jm-$jd";
        if (isset(self::$jalaliToGregorianCache[$key])) {
            return self::$jalaliToGregorianCache[$key];
        }
        $approx = $jy + 621;
        $start = null;
        // نوروز حدود ۲۰ یا ۲۱ مارس است؛ با خود الگوریتم تبدیل، سال شروع را دقیق پیدا می‌کنیم.
        for ($gy = $approx - 1; $gy <= $approx + 1 && !$start; $gy++) {
            for ($day = 18; $day <= 22; $day++) {
                $candidate = new DateTimeImmutable(sprintf('%04d-03-%02d', $gy, $day));
                [$y, $m, $d] = self::gregorianToJalali($gy, 3, $day);
                if ($y === $jy && $m === 1 && $d === 1) {
                    $start = $candidate;
                    break;
                }
            }
        }
        if (!$start) {
            // برای سال‌های بسیار دور، جست‌وجوی یک‌ساله انجام می‌شود.
            for ($gy = $approx - 2; $gy <= $approx + 2 && !$start; $gy++) {
                for ($month = 1; $month <= 12 && !$start; $month++) {
                    $days = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $gy, $month)))->format('t');
                    for ($day = 1; $day <= $days; $day++) {
                        [$y, $m, $d] = self::gregorianToJalali($gy, $month, $day);
                        if ($y === $jy && $m === 1 && $d === 1) {
                            $start = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $gy, $month, $day));
                            break 2;
                        }
                    }
                }
            }
        }
        if (!$start) {
            throw new InvalidArgumentException('سال شمسی پیدا نشد.');
        }
        $lengths = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];
        if ($jd > $lengths[$jm - 1] && !($jm === 12 && $jd === 30)) {
            throw new InvalidArgumentException('روز تاریخ شمسی معتبر نیست.');
        }
        $offset = $jd - 1;
        for ($i = 0; $i < $jm - 1; $i++) {
            $offset += $lengths[$i];
        }
        // سال کبیسه شمسی در شش ماه آخر یک روز اضافه دارد؛ با تبدیل معکوس روز شروع اصلاح می‌شود.
        $result = $start->modify('+' . $offset . ' days')->format('Y-m-d');
        [$cy, $cm, $cd] = self::fromGregorian($result);
        $found = [$cy, $cm, $cd] === [$jy, $jm, $jd];
        if (!$found) {
            // در کبیسه، یک روز به ابتدای سال بعدی منتقل می‌شود؛ جست‌وجوی روز هدف امن‌ترین راه است.
            for ($i = 0; $i < 366; $i++) {
                $candidate = $start->modify('+' . $i . ' days');
                if (self::fromGregorian($candidate->format('Y-m-d')) === [$jy, $jm, $jd]) {
                    $result = $candidate->format('Y-m-d');
                    $found = true;
                    break;
                }
            }
        }
        if (!$found || self::fromGregorian($result) !== [$jy, $jm, $jd]) {
            throw new InvalidArgumentException('روز تاریخ شمسی معتبر نیست.');
        }
        self::$jalaliToGregorianCache[$key] = $result;
        return $result;
    }

    public static function parse(string $value): string
    {
        $value = self::normalizeDigits(trim($value));
        if (!preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})$/', $value, $m)) {
            throw new InvalidArgumentException('تاریخ را به صورت ۱۴۰۵/۱۰/۰۵ وارد کنید.');
        }
        return self::toGregorian((int) $m[1], (int) $m[2], (int) $m[3]);
    }

    public static function format(string $gregorian, bool $withWeekday = false): string
    {
        [$y, $m, $d] = self::fromGregorian($gregorian);
        $date = new DateTimeImmutable($gregorian);
        $result = sprintf('%04d/%02d/%02d', $y, $m, $d);
        if ($withWeekday) {
            $weekdays = [1 => 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه', 'یکشنبه'];
            $result = $weekdays[(int) $date->format('N')] . ' ' . $result;
        }
        return $result;
    }

    public static function monthName(int $month): string
    {
        return self::$monthNames[$month] ?? '';
    }

    public static function normalizeDigits(string $value): string
    {
        return strtr($value, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    }
}
