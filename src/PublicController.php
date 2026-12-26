<?php

final class PublicController
{
    public function home(): void
    {
        BookingService::expirePastBookings();
        $pdo = Database::connect();
        $data = [
            'title' => setting('seo_title', 'پیرایشگاه مردانه'),
            'barbers' => $pdo->query('SELECT * FROM barbers WHERE active=1 ORDER BY sort_order, id')->fetchAll(),
            'services' => $pdo->query('SELECT * FROM services WHERE active=1 ORDER BY id')->fetchAll(),
            'models' => $pdo->query('SELECT * FROM models WHERE active=1 ORDER BY sort_order, id LIMIT 6')->fetchAll(),
            'posts' => $pdo->query("SELECT p.*, c.name AS category_name FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='published' ORDER BY p.published_at DESC LIMIT 3")->fetchAll(),
        ];
        $this->page('home', $data);
    }

    public function booking(): void
    {
        BookingService::expirePastBookings();
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $mobile = normalize_mobile((string) ($_POST['mobile'] ?? ''));
                if (!RateLimiter::hit('booking_ip', client_ip(), 20, 300) || !RateLimiter::hit('booking', client_ip() . '|' . $mobile, 5, 300)) {
                    throw new RuntimeException('تعداد درخواست‌های رزرو زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                }
                $booking = BookingService::create($_POST);
                $_SESSION['booking_access'][$booking['tracking_code']] = ['mobile' => $booking['mobile'], 'expires' => time() + 900];
                try {
                    SmsService::send($booking['mobile'], SmsService::bookingMessage($booking));
                } catch (Throwable $e) {
                    error_log('SMS booking: ' . $e->getMessage());
                }
                flash('success', 'نوبت شما ثبت شد. کد رهگیری و لینک پرداخت در صفحه زیر است.');
                redirect(url('pay', ['code' => $booking['tracking_code']]));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $pdo = Database::connect();
        $data = [
            'title' => 'رزرو آنلاین نوبت',
            'error' => $error,
            'barbers' => $pdo->query('SELECT * FROM barbers WHERE active=1 ORDER BY sort_order, id')->fetchAll(),
            'services' => $pdo->query('SELECT * FROM services WHERE active=1 ORDER BY id')->fetchAll(),
            'defaultDate' => Jalali::format(Jalali::now()->modify('+1 day')->format('Y-m-d')),
            'quickDates' => array_map(function (int $days): array {
                $date = Jalali::now()->modify("+$days days")->format('Y-m-d');
                return ['value' => Jalali::format($date), 'label' => format_jalali($date, true)];
            }, range(1, 7)),
        ];
        $this->page('booking', $data);
    }

    public function slots(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        try {
            $barberId = (int) ($_GET['barber_id'] ?? 0);
            $serviceId = (int) ($_GET['service_id'] ?? 0);
            $date = Jalali::parse((string) ($_GET['date_jalali'] ?? ''));
            $stmt = Database::connect()->prepare('SELECT duration_minutes FROM services WHERE id=? AND active=1');
            $stmt->execute([$serviceId]);
            $duration = (int) $stmt->fetchColumn();
            if (!$duration) {
                throw new InvalidArgumentException('سرویس معتبر نیست.');
            }
            $slots = BookingService::slots($barberId, $date, $duration);
            echo json_encode(['ok' => true, 'date' => $date, 'slots' => $slots], JSON_UNESCAPED_UNICODE);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function pay(): void
    {
        $code = Jalali::normalizeDigits(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
        $error = '';
        $booking = null;
        $authorized = false;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $mobile = normalize_mobile((string) ($_POST['mobile'] ?? ''));
                if (!RateLimiter::hit('payment_credentials_ip', client_ip(), 20, 300)) {
                    throw new RuntimeException('تعداد تلاش‌های پرداخت زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                }
                $booking = BookingService::byCredentials($mobile, $code);
                if (!$booking) {
                    throw new RuntimeException('موبایل یا کد رهگیری صحیح نیست.');
                }
                if (!RateLimiter::hit('payment_start', client_ip() . '|' . $booking['id'], 8, 300)) {
                    throw new RuntimeException('تعداد تلاش‌های پرداخت زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                }
                $_SESSION['booking_access'][$code] = ['mobile' => $booking['mobile'], 'expires' => time() + 900];
                $payment = PaymentGateway::create($booking);
                if ($payment['mode'] === 'test') {
                    $_SESSION['payment_access'][$payment['authority']] = ['expires' => time() + 900];
                    redirect($payment['url']);
                }
                redirect($payment['url']);
            } catch (Throwable $e) {
                $error = $e->getMessage();
                $booking = BookingService::byCredentials(normalize_mobile((string) ($_POST['mobile'] ?? '')), $code);
            }
        } elseif ($code !== '') {
            $access = $_SESSION['booking_access'][$code] ?? null;
            if ($access && ($access['expires'] ?? 0) >= time()) {
                $booking = BookingService::byCredentials($access['mobile'], $code);
                $authorized = (bool) $booking;
            }
        }
        $data = [
            'title' => 'پرداخت نوبت',
            'booking' => $booking,
            'code' => $code,
            'authorized' => $authorized || $booking !== null,
            'error' => $error,
        ];
        $this->page('pay', $data);
    }

    public function mockPay(): void
    {
        $authority = (string) ($_GET['authority'] ?? $_POST['authority'] ?? '');
        $payment = PaymentGateway::payment($authority);
        $error = '';
        $booking = null;
        $paymentAccess = $_SESSION['payment_access'][$authority] ?? null;
        $authorized = is_array($paymentAccess) && (int) ($paymentAccess['expires'] ?? 0) >= time();
        if ($payment && $authorized) {
            $stmt = Database::connect()->prepare('SELECT b.*, s.name AS service_name, br.name AS barber_name FROM bookings b JOIN services s ON s.id=b.service_id JOIN barbers br ON br.id=b.barber_id WHERE b.id=?');
            $stmt->execute([$payment['booking_id']]);
            $booking = $stmt->fetch() ?: null;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                if (!$payment) {
                    throw new RuntimeException('تراکنش یافت نشد.');
                }
                if (!$authorized) {
                    if (!RateLimiter::hit('mock_credentials_ip', client_ip(), 10, 300)) {
                        throw new RuntimeException('تعداد تلاش‌های تأیید پرداخت زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                    }
                    $credentialBooking = BookingService::byCredentials((string) ($_POST['mobile'] ?? ''), (string) ($_POST['code'] ?? ''));
                    if (!$credentialBooking || (int) $credentialBooking['id'] !== (int) $payment['booking_id']) {
                        throw new RuntimeException('برای تأیید پرداخت، موبایل و کد رهگیری صحیح را وارد کنید.');
                    }
                    $_SESSION['payment_access'][$authority] = ['expires' => time() + 900];
                    $_SESSION['booking_access'][$credentialBooking['tracking_code']] = ['mobile' => $credentialBooking['mobile'], 'expires' => time() + 900];
                    $booking = $credentialBooking;
                    $authorized = true;
                } elseif (!$booking) {
                    $stmt = Database::connect()->prepare('SELECT b.*, s.name AS service_name, br.name AS barber_name FROM bookings b JOIN services s ON s.id=b.service_id JOIN barbers br ON br.id=b.barber_id WHERE b.id=?');
                    $stmt->execute([$payment['booking_id']]);
                    $booking = $stmt->fetch() ?: null;
                }
                if (!$booking) throw new RuntimeException('نوبت مرتبط با تراکنش یافت نشد.');
                $booking = PaymentGateway::completeMock($authority, $booking['mobile'], $booking['tracking_code']);
                unset($_SESSION['payment_access'][$authority]);
                $_SESSION['booking_access'][$booking['tracking_code']] = ['mobile' => $booking['mobile'], 'expires' => time() + 900];
                redirect(url('receipt', ['code' => $booking['tracking_code']]));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $data = ['title' => 'تأیید پرداخت آزمایشی', 'payment' => $payment, 'booking' => $booking, 'authority' => $authority, 'authorized' => $authorized, 'error' => $error];
        $this->page('mock_pay', $data);
    }

    public function paymentCallback(): void
    {
        try {
            $booking = PaymentGateway::callback((string) ($_GET['authority'] ?? ''), (string) ($_GET['status'] ?? ''));
            $_SESSION['booking_access'][$booking['tracking_code']] = ['mobile' => $booking['mobile'], 'expires' => time() + 900];
            redirect(url('receipt', ['code' => $booking['tracking_code']]));
        } catch (Throwable $e) {
            http_response_code(400);
            $this->page('error', ['title' => 'خطای پرداخت', 'message' => $e->getMessage()]);
        }
    }

    public function receipt(): void
    {
        $code = Jalali::normalizeDigits(trim((string) ($_GET['code'] ?? $_POST['code'] ?? '')));
        $booking = null;
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                if (!RateLimiter::hit('receipt_credentials_ip', client_ip(), 10, 300)) {
                    throw new RuntimeException('تعداد تلاش‌های بازیابی رسید زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                }
                $booking = BookingService::byCredentials((string) ($_POST['mobile'] ?? ''), $code);
                if (!$booking) {
                    throw new RuntimeException('موبایل یا کد رهگیری صحیح نیست.');
                }
                $_SESSION['booking_access'][$code] = ['mobile' => $booking['mobile'], 'expires' => time() + 900];
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        } elseif ($code !== '') {
            $access = $_SESSION['booking_access'][$code] ?? null;
            if ($access && ($access['expires'] ?? 0) >= time()) {
                $booking = BookingService::byCredentials($access['mobile'], $code);
            }
        }
        if (!$booking && $error === '') {
            $error = 'برای دیدن رسید، موبایل و کد رهگیری را وارد کنید.';
        }
        $this->page('receipt', ['title' => 'رسید و نوبت', 'booking' => $booking, 'code' => $code, 'error' => $error]);
    }

    public function track(): void
    {
        $booking = null;
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $mobile = normalize_mobile((string) ($_POST['mobile'] ?? ''));
                if (!RateLimiter::hit('tracking_ip', client_ip(), 20, 300) || !RateLimiter::hit('tracking', client_ip() . '|' . $mobile, 10, 300)) {
                    throw new RuntimeException('تعداد تلاش‌های پیگیری زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                }
                $booking = BookingService::byCredentials($mobile, (string) ($_POST['code'] ?? ''));
                if (!$booking) {
                    throw new RuntimeException('نوبتی با این موبایل و کد رهگیری پیدا نشد.');
                }
                $_SESSION['booking_access'][$booking['tracking_code']] = ['mobile' => $booking['mobile'], 'expires' => time() + 900];
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $this->page('track', ['title' => 'پیگیری نوبت', 'booking' => $booking, 'error' => $error]);
    }

    public function blog(): void
    {
        $posts = Database::connect()->query("SELECT p.*, c.name AS category_name FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='published' ORDER BY p.published_at DESC")->fetchAll();
        $this->page('blog', ['title' => 'وبلاگ و آموزش', 'posts' => $posts]);
    }

    public function article(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $slug = trim((string) ($_GET['slug'] ?? ''));
        $stmt = Database::connect()->prepare("SELECT p.*, c.name AS category_name FROM posts p LEFT JOIN categories c ON c.id=p.category_id WHERE p.status='published' AND (p.id=? OR p.slug=?) LIMIT 1");
        $stmt->execute([$id, $slug]);
        $post = $stmt->fetch();
        if (!$post) {
            $this->notFound();
            return;
        }
        $this->page('article', ['title' => $post['meta_title'] ?: $post['title'], 'post' => $post, 'description' => $post['meta_description']]);
    }

    public function portfolio(): void
    {
        $pdo = Database::connect();
        $this->page('portfolio', [
            'title' => 'نمونه‌کارها و گالری',
            'models' => $pdo->query('SELECT * FROM models WHERE active=1 ORDER BY sort_order, id')->fetchAll(),
            'gallery' => $pdo->query('SELECT * FROM gallery WHERE active=1 ORDER BY sort_order, id')->fetchAll(),
        ]);
    }

    public function contact(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                if (setting('contact_form_enabled', '1') !== '1') {
                    throw new RuntimeException('فرم تماس فعلاً غیرفعال است.');
                }
                if (!RateLimiter::hit('contact_ip', client_ip(), 10, 300)) {
                    throw new RuntimeException('تعداد پیام‌های ارسالی زیاد بود؛ چند دقیقه بعد تلاش کنید.');
                }
                $name = trim((string) ($_POST['name'] ?? ''));
                $body = trim((string) ($_POST['body'] ?? ''));
                $mobile = normalize_mobile((string) ($_POST['mobile'] ?? ''));
                $email = trim((string) ($_POST['email'] ?? ''));
                if (mb_strlen($name) < 2 || mb_strlen($body) < 5 || ($mobile !== '' && !valid_mobile($mobile)) || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                    throw new InvalidArgumentException('نام، پیام و اطلاعات تماس معتبر را وارد کنید.');
                }
                $stmt = Database::connect()->prepare('INSERT INTO messages (name, mobile, email, body) VALUES (?, ?, ?, ?)');
                $stmt->execute([$name, $mobile, $email, $body]);
                flash('success', 'پیام شما ثبت شد؛ به‌زودی با شما تماس می‌گیریم.');
                redirect(url('contact'));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $this->page('contact', ['title' => 'ارتباط با ما', 'error' => $error]);
    }

    public function sitemap(): void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $urls = [absolute_url(url('home')), absolute_url(url('booking')), absolute_url(url('blog')), absolute_url(url('portfolio')), absolute_url(url('contact'))];
        $posts = Database::connect()->query("SELECT slug FROM posts WHERE status='published'")->fetchAll();
        foreach ($posts as $post) {
            $urls[] = absolute_url(url('article', ['slug' => $post['slug']]));
        }
        echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            echo '<url><loc>' . e($url) . '</loc></url>';
        }
        echo '</urlset>';
    }

    public function robots(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        $base = base_path();
        echo "User-agent: *\nAllow: /\nDisallow: $base/admin/\nDisallow: $base/uploads/\nSitemap: " . absolute_url(url('sitemap')) . "\n";
    }

    public function notFound(): void
    {
        http_response_code(404);
        $this->page('error', ['title' => 'صفحه پیدا نشد', 'message' => 'صفحه‌ای که دنبال آن بودید وجود ندارد یا منتشر نشده است.']);
    }

    public function pageForError(string $message): void
    {
        $this->page('error', ['title' => 'خطای برنامه', 'message' => getenv('HAIR_DEBUG') === '1' ? $message : 'خطای غیرمنتظره‌ای رخ داد. لطفاً دوباره تلاش کنید.']);
    }

    private function page(string $template, array $data): void
    {
        $data += ['description' => setting('seo_description', ''), 'keywords' => setting('seo_keywords', '')];
        render('public/header', $data);
        render('public/' . $template, $data);
        render('public/footer', $data);
    }
}
