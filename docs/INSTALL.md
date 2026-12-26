# راهنمای کامل نصب و راه‌اندازی

## ۱. پیش‌نیازهای سرور

| Component | نسخه پیشنهادی | توضیح |
|---|---|---|
| PHP | 8.2 یا 8.3 | برنامه از تایپ‌های PHP 8 استفاده می‌کند |
| PDO SQLite | فعال | پایگاه‌داده محلی بدون نیاز به MySQL |
| mbstring | فعال | پردازش صحیح متن فارسی |
| fileinfo | فعال | بررسی MIME فایل آپلود |
| cURL | فعال | ارتباط با زرین‌پال و کاوه‌نگار |
| DOM/XML | فعال | پالایش امن HTML غنی |
| ZipArchive | فعال | ساخت و بازگردانی پشتیبان |
| GD | اختیاری | برای پردازش تصویر در سرور |

در Ubuntu/Debian معمولاً بسته‌های `php-cli php-sqlite3 php-mbstring php-curl php-xml php-zip` لازم هستند. نام بسته‌ها بسته به توزیع متفاوت است.

## ۲. آماده‌سازی فایل‌ها

1. مخزن را روی هاست قرار دهید.
2. document root را روی پوشه `public/` تنظیم کنید؛ پوشه‌های `src/`، `storage/`، `config/` و `database/` نباید از وب در دسترس باشند.
3. مالکیت و مجوز نوشتن را به کاربر PHP بدهید:

```bash
chown -R www-data:www-data storage public/uploads
find storage public/uploads -type d -exec chmod 775 {} \;
find storage public/uploads -type f -exec chmod 664 {} \;
```

4. اگر از Apache استفاده می‌کنید `AllowOverride All` را برای document root فعال کنید تا `public/.htaccess` اعمال شود.

## ۳. اجرا با Built-in Server (فقط توسعه)

```bash
cd /path/to/hair
php -S 0.0.0.0:8000 -t public router.php
```

آدرس نصب: `http://localhost:8000/install.php`.

## ۴. Apache

نمونه VirtualHost:

```apache
<VirtualHost *:443>
    ServerName barber.example.com
    DocumentRoot /var/www/hair/public
    <Directory /var/www/hair/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    SSLEngine on
    SSLCertificateFile /path/fullchain.pem
    SSLCertificateKeyFile /path/privkey.pem
</VirtualHost>
```

مدول `mod_rewrite` و `mod_ssl` باید فعال باشند. برای HTTP، ریدایرکت اجباری HTTPS در production توصیه می‌شود.

## ۵. Nginx + PHP-FPM

```nginx
server {
    listen 443 ssl;
    server_name barber.example.com;
    root /var/www/hair/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

برای مسیرهای `/admin/index.php` و `/install.php` فایل واقعی وجود دارد و توسط بلوک PHP اجرا می‌شود.

## ۶. نصب اولیه

1. آدرس `/install.php` را باز کنید.
2. نام پیرایشگاه، نام مدیر، ایمیل و رمز عبور حداقل ۸ کاراکتری را وارد کنید.
3. پایگاه‌داده `storage/app.sqlite` و داده‌های اولیه (خدمات، آرایشگران، ساعت کاری، مقالات و نمونه‌کارها) ساخته می‌شود.
4. وارد `/admin/index.php?r=login` شوید. پس از نصب، نصب‌کننده قفل می‌شود.
5. در تنظیمات، `site_url` را با HTTPS کامل تنظیم کنید و تم دلخواه را انتخاب کنید.

اگر می‌خواهید مسیر SQLite را عوض کنید، متغیر محیطی `HAIR_DB_PATH` را تنظیم کنید. `HAIR_DEBUG=1` فقط برای توسعه است و خطاها را نمایش می‌دهد؛ در production آن را فعال نکنید.

## ۷. پرداخت زرین‌پال

در پنل → تنظیمات → درگاه پرداخت و پیامک:

- `payment_mode=test`: پرداخت mock، بدون دریافت واقعی.
- `payment_mode=live`: اتصال به `api.zarinpal.com`.
- `payment_merchant_id`: مرچنت‌کد واقعی.
- `site_url`: مثلاً `https://barber.example.com` (بدون slash پایان).
- مبالغ داخلی به تومان ذخیره می‌شوند و برای زرین‌پال به ریال ضرب می‌شوند.
- Callback server-side با `authority` و مبلغ تأیید می‌شود؛ هیچ مقدار مبلغی از مرورگر پذیرفته نمی‌شود.

قبل از live، جریان را در staging با کارت تست درگاه تست کنید. تست واقعی در این مخزن بدون Credentials انجام نشده است.

## ۸. سامانه پیامک کاوه‌نگار

- `sms_mode=test`: پیامک واقعی ارسال نمی‌شود؛ متن در `storage/logs/sms.log` ثبت می‌شود.
- `sms_mode=live`: کلید API کاوه‌نگار و نام فرستنده را وارد کنید.
- Placeholderهای `{code}`, `{name}`, `{date}`, `{time}`, `{deadline}`, `{receipt}`, `{shop}` قابل استفاده در قالب‌ها هستند.

## ۹. Cron و پشتیبان خودکار

برای انقضای نوبت‌های گذشته و پشتیبان روزانه:

```cron
0 * * * * php /var/www/hair/tools/cron.php >> /var/log/hair-cron.log 2>&1
```

همچنین می‌توانید هر روز یک پشتیبان کامل بسازید:

```cron
30 2 * * * php /var/www/hair/tools/cron.php >> /var/log/hair-cron.log 2>&1
```

`BackupService::autoIfDue()` یک بار در روز پشتیبان می‌سازد. پشتیبان دستی از پنل → پشتیبان قابل دریافت و بازگردانی است. قبل از بازگردانی از وضعیت فعلی یک نسخه جدید بگیرید.

## ۱۰. PWA و نصب روی گوشی

- manifest در `/manifest.webmanifest` و service worker در `/sw.js` است.
- برای نصب واقعی از HTTPS استفاده کنید.
- اندروید: Chrome → Install app / Add to Home screen.
- آیفون Safari: Share → Add to Home Screen.
- service worker فقط shell و assets ثابت را کش می‌کند؛ صفحات نوبت و پرداخت شبکه‌محور باقی می‌مانند.

## ۱۱. عیب‌یابی

| مشکل | راه‌حل |
|---|---|
| صفحه نصب دائماً باز می‌شود | مجوز نوشتن `storage/` و وجود `pdo_sqlite` را بررسی کنید |
| خطای `could not find driver` | افزونه `php-sqlite3` نصب نیست |
| CSS/JS لود نمی‌شود | document root باید `public` باشد، نه ریشه مخزن |
| 404 روی مسیرهای تمیز | rewrite و router را بررسی کنید |
| پرداخت واقعی callback نمی‌گیرد | `site_url` و HTTPS و دسترسی outbound درگاه را بررسی کنید |
| پیامک در تست دیده نمی‌شود | `storage/logs/sms.log` و حالت `sms_mode` را بررسی کنید |
| پشتیبان ساخته نمی‌شود | افزونه `zip` و مجوز `storage/backups` را بررسی کنید |

## ۱۲. چک‌لیست production

- HTTPS و HSTS فعال.
- `HAIR_DEBUG` غیرفعال.
- رمز مدیر قوی و نقش‌ها حداقل دسترسی.
- Cron و پشتیبان خارج از هاست نیز نگهداری شود.
- staging برای تست پرداخت/پیامک.
- مانیتورینگ لاگ `storage/logs/php-error.log`.
- به‌روزرسانی Bootstrap/jQuery/font در صورت نیاز و بررسی licenseهای دارایی‌ها.
