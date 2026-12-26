# امنیت و گزارش آزمون نفوذ

تاریخ آزمون: ۲۶ دسامبر ۲۰۲۶ — محیط توسعه PHP-WASM 8.3 با SQLite.

## کنترل‌های پیاده‌شده

| لایه | کنترل |
|---|---|
| SQL | Prepared Statement برای ورودی‌ها؛ whitelist برای جدول/ستون‌های dynamic |
| XSS | escaping خروجی با `e()` و allowlist پالایش HTML غنی |
| CSRF | توکن تصادفی جلسه و `require_csrf()` در تمام POSTهای حساس |
| ورود | password_hash/verify، session_regenerate_id و rate limit |
| رزرو | `BEGIN IMMEDIATE` + بررسی تداخل + unique index partial |
| پرداخت | مبلغ از DB، verify server-side، authority یکتا، idempotency و عدم تغییر وضعیت با GET mock |
| دسترسی | نقش‌ها و permission در front controller admin |
| آپلود | MIME + extension + حجم + نام تصادفی + مسیر محدود |
| فایل/پشتیبان | storage خارج از public، بررسی path traversal، allowlist رسانه و integrity check پایگاه‌داده قبل از restore |
| هدرهای HTTP | CSP، X-Frame-Options، nosniff، Referrer-Policy، HSTS روی HTTPS |
| نرخ درخواست | rate limit per-IP و per-customer برای login، booking، payment، receipt/tracking و contact؛ انقضای ۱۵ دقیقه‌ای access mock |

## نتایج آزمون‌های اجرا‌شده

| Test | نتیجه |
|---|---|
| ۱۵ آزمون واحد `tests/run.php` | ۱۵/۱۵ موفق |
| رزرو هم‌زمان همان slot | رد شد و رکورد تکراری ساخته نشد |
| تغییر مبلغ در ورودی پرداخت | مبلغ واقعی از DB خوانده شد |
| Callback mock با GET | HTTP 400 و وضعیت همچنان pending |
| لینک mock بدون موبایل/کد | جزئیات نوبت نمایش داده نشد |
| POST بدون CSRF | HTTP 419 |
| SQL Injection در موبایل/کد | نتیجه‌ای برنگشت |
| XSS در rich text | script/event/javascript حذف شد |
| دسترسی anonymous به admin | redirect به login |
| Path traversal در پیش‌نما | HTTP 404 و عدم دسترسی به config |
| آپلود تصویر واقعی | موفق و حذف از طریق admin تست شد |
| تنظیمات کامل، CRUD، پیام تماس و restore | جریان‌های HTTP موفق |
| دانلود پشتیبان از admin | HTTP 200 با payload معتبر ZIP |
| ZIP حاوی `uploads/shell.php` | رد شد؛ فایل استخراج نشد و پایگاه‌داده سالم ماند |
| Cron در CLI و SQLite موقت | نوبت گذشته expired شد؛ نوبت آینده/paid تغییر نکرد و backup خودکار ساخته شد |
| Guards وضعیت نوبت | paid/unpaid/completed/cancelled/expired در unit و HTTP بررسی شدند |
| sitemap و robots با site_url رسمی | host رسمی استفاده شد و setting اصلی بازگردانی شد |
| dotfile و sensitive-file probes | `.htaccess`، `.gitkeep`، SQLite و مسیرهای خارج از public مسدود شدند |
| Brute-force بازیابی رسید | rate limit per-IP در تلاش ۱۱ فعال شد |

## موارد نیازمند تست staging قبل از production

- درخواست واقعی request/verify زرین‌پال با merchant test و کارت تست.
- ارسال واقعی کاوه‌نگار با sender تأییدشده.
- تست هم‌زمان چند Request در سرور production و رفتار SQLite WAL/lock.
- تست backup restore روی نسخه staging، نه فقط توسعه.
- اسکن dependencyها و هاست، WAF، rate limit در سطح وب‌سرور و مانیتورینگ لاگ.

این گزارش ادعا نمی‌کند که تست نفوذ production یا تضمین absolute security انجام شده است. پرداخت/پیامک واقعی بدون Credentials تست نشده‌اند.

## توصیه‌های تکمیلی

1. همیشه HTTPS و `site_url` رسمی استفاده کنید.
2. backups را علاوه بر هاست، روی storage خارجی هم نگه دارید.
3. دسترسی SSH/PHP-FPM را محدود و به‌روزرسانی امنیتی انجام دهید.
4. برای V2 ویدئو، authorization و توکن کوتاه‌مدت را قبل از انتشار تست کنید.
