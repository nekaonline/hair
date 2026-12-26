<?php

final class Installer
{
    public static function install(array $data): void
    {
        $path = Database::path();
        $existed = is_file($path) && filesize($path) > 0;
        try {
            self::doInstall($data);
        } catch (Throwable $e) {
            Database::disconnect();
            if (!$existed) {
                foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
                    if (is_file($file)) @unlink($file);
                }
            }
            throw $e;
        }
    }

    private static function doInstall(array $data): void
    {
        $pdo = Database::connect();
        $schema = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
        $pdo->exec($schema);
        Database::immediateTransaction(function (PDO $pdo) use ($data): void {
            $role = $pdo->prepare('INSERT INTO roles (name, slug, permissions) VALUES (?, ?, ?)');
            $role->execute(['مدیر ارشد', 'superadmin', json_encode(['*'], JSON_UNESCAPED_UNICODE)]);
            $superRole = (int) $pdo->lastInsertId();
            $role->execute(['مدیر محتوا', 'content_manager', json_encode(['dashboard', 'content', 'gallery', 'messages'], JSON_UNESCAPED_UNICODE)]);

            $user = $pdo->prepare('INSERT INTO users (name, email, mobile, password_hash, role_id, active) VALUES (?, ?, ?, ?, ?, 1)');
            $user->execute([
                $data['admin_name'] ?? 'مدیر پیرایشگاه',
                $data['admin_email'] ?? 'admin@example.com',
                $data['admin_mobile'] ?? '',
                password_hash($data['admin_password'], PASSWORD_DEFAULT),
                $superRole,
            ]);

            $settings = [
                'shop_name' => $data['shop_name'] ?? 'آریا پیرایشگاه مردانه',
                'shop_tagline' => 'هنر پیرایش، دقت در جزئیات',
                'shop_phone' => '021-00000000',
                'shop_address' => 'تهران، خیابان ولیعصر، پلاک ۱۲',
                'shop_about' => 'آریا با تیمی از پیرایشگران حرفه‌ای و آموزشگاه تخصصی مردانه، تجربه‌ای مدرن از مراقبت و پیرایش ارائه می‌دهد.',
                'shop_email' => 'info@example.com',
                'theme' => 'midnight',
                'social_instagram' => 'https://instagram.com/',
                'social_telegram' => 'https://t.me/',
                'social_whatsapp' => 'https://wa.me/',
                'social_aparat' => 'https://www.aparat.com/',
                'contact_email' => 'info@example.com',
                'contact_phone' => '021-00000000',
                'contact_form_enabled' => '1',
                'payment_mode' => 'test',
                'payment_merchant_id' => '',
                'sms_mode' => 'test',
                'sms_api_key' => '',
                'sms_sender' => 'AriaBarber',
                'sms_template_booking' => 'نوبت شما با کد {code} ثبت شد. تا {deadline} فرصت پرداخت دارید. {shop}',
                'sms_template_paid' => 'پرداخت نوبت {code} موفق بود. تاریخ {date} ساعت {time}. {shop}',
                'seo_title' => 'آریا | پیرایشگاه و آموزشگاه مردانه',
                'seo_description' => 'رزرو آنلاین نوبت پیرایشگاه مردانه، نمونه‌کارها و مقالات آموزشی مراقبت مو و صورت.',
                'seo_keywords' => 'پیرایشگاه مردانه، رزرو نوبت، آموزش آرایشگری',
                'seo_author' => 'آریا',
                'auto_backup' => '1',
                'backup_last_at' => '',
            ];
            $stmt = $pdo->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)');
            foreach ($settings as $key => $value) {
                $stmt->execute([$key, $value]);
            }

            $service = $pdo->prepare('INSERT INTO services (name, description, price, duration_minutes, active) VALUES (?, ?, ?, ?, 1)');
            foreach ([
                ['کوتاهی مو', 'مدل‌دهی و کوتاهی حرفه‌ای مو', 250000, 30],
                ['اصلاح صورت', 'اصلاح و پاکسازی پوست صورت', 150000, 20],
                ['رنگ و هایلایت', 'رنگ مو با مشاوره تخصصی', 600000, 90],
                ['مراقبت مو', 'ماسک و مراقبت عمیق مو', 350000, 45],
            ] as $row) {
                $service->execute($row);
            }

            $barber = $pdo->prepare('INSERT INTO barbers (name, slug, bio, photo, phone, active, sort_order) VALUES (?, ?, ?, ?, ?, 1, ?)');
            $barbers = [
                ['آرش محمدی', 'arash-mohammadi', 'متخصص کوتاهی و استایل کلاسیک', 'assets/img/barber-1.jpg', '09120000001', 1],
                ['سامان رضایی', 'saman-rezaei', 'تخصص در رنگ و هایلایت', 'assets/img/barber-2.jpg', '09120000002', 2],
                ['میلاد کریمی', 'milad-karimi', 'متخصص مراقبت مو و صورت', 'assets/img/barber-3.jpg', '09120000003', 3],
            ];
            foreach ($barbers as $row) {
                $barber->execute($row);
            }
            $hour = $pdo->prepare('INSERT INTO working_hours (barber_id, day_of_week, start_time, end_time, slot_interval, active) VALUES (?, ?, ?, ?, 15, 1)');
            for ($barberId = 1; $barberId <= 3; $barberId++) {
                foreach ([1, 2, 3, 4, 5, 6] as $day) {
                    $hour->execute([$barberId, $day, '09:00', '13:00']);
                    $hour->execute([$barberId, $day, '17:00', '21:00']);
                }
            }

            $category = $pdo->prepare('INSERT INTO categories (name, slug, parent_id, active, sort_order) VALUES (?, ?, NULL, 1, ?)');
            foreach ([['مراقبت مو', 'hair-care', 1], ['مراقبت صورت', 'face-care', 2], ['آموزش آرایشگری', 'education', 3]] as $row) {
                $category->execute($row);
            }
            $post = $pdo->prepare('INSERT INTO posts (category_id, title, slug, excerpt, content, cover_image, status, published_at, meta_title, meta_description) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $posts = [
                [1, 'چطور موهای خود را سالم نگه داریم؟', 'healthy-hair-guide', 'چند عادت ساده برای تقویت و زیبایی مو', '<p>شست‌وشوی منظم با شامپوی مناسب، خشک‌کردن اصولی و کوتاه‌کردن به‌موقع موها از مهم‌ترین قدم‌هاست.</p><h2>از حرارت زیاد دوری کنید</h2><p>استفاده مداوم از سشوار و اتو مو می‌تواند به ساقه مو آسیب بزند. قبل از استفاده از محصولات حرارتی، محافظ حرارتی بزنید.</p>', 'assets/img/blog-hair.jpg', 'published', Jalali::now()->format('Y-m-d H:i:s'), 'راهنمای سلامت مو', 'نکات علمی و عملی مراقبت از مو'],
                [2, 'پاکسازی صورت برای پوست مردانه', 'mens-face-cleansing', 'روال روزانه ساده برای پوست شفاف‌تر', '<p>پاکسازی صبح و شب، استفاده از مرطوب‌کننده و ضدآفتاب، پایه‌ی سلامت پوست است.</p><p>بعد از اصلاح، از محصول ملایم و بدون الکل استفاده کنید.</p>', 'assets/img/blog-face.jpg', 'published', Jalali::now()->format('Y-m-d H:i:s'), 'پاکسازی صورت مردانه', 'روال مراقبت از پوست آقایان'],
                [3, 'راهنمای انتخاب مدل مو', 'choose-hairstyle', 'مدل مو متناسب با فرم صورت', '<p>فرم صورت، ضخامت مو و سبک زندگی را در انتخاب مدل در نظر بگیرید.</p>', 'assets/img/blog-style.jpg', 'published', Jalali::now()->format('Y-m-d H:i:s'), 'انتخاب مدل مو', 'راهنمای انتخاب مدل مو مردانه'],
                [1, 'چرا کوتاهی منظم مو مهم است؟', 'regular-haircut', 'فواید کوتاهی منظم برای موهای سالم', '<p>کوتاهی منظم از موخوره جلوگیری می‌کند و فرم مو را زیباتر نگه می‌دارد.</p>', 'assets/img/blog-hair.jpg', 'published', Jalali::now()->format('Y-m-d H:i:s'), 'کوتاهی منظم مو', 'مزایای کوتاهی منظم مو'],
            ];
            foreach ($posts as $row) {
                $post->execute($row);
            }

            $model = $pdo->prepare('INSERT INTO models (name, slug, bio, image, category_id, active, sort_order) VALUES (?, ?, ?, ?, 1, 1, ?)');
            foreach (['کلاسیک کوتاه', 'هایلایت مدرن', 'استایل فری', 'مدل فید', 'مراقبت تخصصی', 'استایل رسمی'] as $i => $name) {
                $n = $i + 1;
                $model->execute([$name, 'model-' . $n, 'نمونه‌کار تخصصی تیم آریا', 'assets/img/model-' . $n . '.jpg', $n]);
            }

            $gallery = $pdo->prepare('INSERT INTO gallery (title, type, path, mime, active, sort_order) VALUES (?, ?, ?, ?, 1, ?)');
            foreach (['باربر شاپ مدرن', 'ابزار حرفه‌ای', 'آموزش عملی', 'نمونه کار مو', 'فضای پیرایشگاه', 'مراقبت صورت'] as $i => $title) {
                $n = $i + 1;
                $gallery->execute([$title, 'image', 'assets/img/gallery-' . $n . '.jpg', 'image/jpeg', $n]);
            }
        });
    }
}
