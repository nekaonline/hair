# راهنمای برنامه‌نویس و ایجنت هوش مصنوعی

## ۱. معماری کلی

برنامه MVC سبک و بدون framework است:

- `public/index.php`: front controller عمومی.
- `public/admin/index.php`: front controller مدیریت و بررسی نقش.
- `src/PublicController.php`: رزرو، پرداخت، پیگیری، وبلاگ و صفحات عمومی.
- `src/AdminController.php`: CRUD و گزارش‌های مدیریت.
- `src/BookingService.php`: ساعت‌های کاری، تداخل و رزرو تراکنشی.
- `src/PaymentGateway.php`: ساخت تراکنش، callback، verify و idempotency.
- `src/Database.php`: PDO SQLite و تراکنش `BEGIN IMMEDIATE`.
- `templates/`: قالب‌های PHP با escaping سراسری `e()`.
- `public/assets/`: Bootstrap RTL، jQuery، CSS و JS محلی.

درخواست‌ها با `?r=route` مسیریابی می‌شوند. `base_path()` از `SCRIPT_NAME` برای نصب در subfolder استفاده می‌کند. تاریخ‌های DB میلادی ISO هستند و تاریخ کاربر شمسی است.

## ۲. جریان رزرو

1. کاربر سرویس، آرایشگر و تاریخ شمسی را انتخاب می‌کند.
2. `GET index.php?r=slots` ساعت‌های آزاد را JSON برمی‌گرداند.
3. `BookingService::slots()` بازه‌های `working_hours` را با مدت سرویس و رزروهای `pending/paid/completed` مقایسه می‌کند؛ تداخل زمانی رد می‌شود.
4. `BookingService::create()` در `BEGIN IMMEDIATE` مجدداً آزاد بودن ساعت را چک می‌کند. ایندکس unique partial نیز از duplicate slot جلوگیری می‌کند.
5. نوبت با وضعیت `pending` و `payment_deadline = now + 15 minutes` ذخیره می‌شود. کد رهگیری تصادفی ۸ رقمی است.
6. پیامک رزرو ارسال/شبیه‌سازی می‌شود. جلسه موقت برای پرداخت اولیه ایجاد می‌شود.

**نکته محصول:** انقضای ۱۵ دقیقه‌ای لینک پرداخت اولیه است، نه حذف نوبت. نوبت pending تا زمان رسیدن نوبت یا لغو مدیر نگه داشته می‌شود تا پرداخت با تأخیر ممکن باشد. لغو مدیر ساعت را آزاد می‌کند.

## ۳. جریان پرداخت

- `PaymentGateway::create()` نوبت را دوباره از DB می‌خواند؛ مبلغ ورودی کاربر هرگز trust نمی‌شود.
- در test، authority تصادفی ساخته و صفحه mock فقط با جلسه یا موبایل + کد تأیید می‌شود.
- در live، request به زرین‌پال با مبلغ تومان×۱۰ و callback مبتنی بر `site_url` ارسال می‌شود.
- callback live با verify server-side بررسی می‌شود. callback test به‌تنهایی وضعیت را تغییر نمی‌دهد.
- `markPaid()` در تراکنش immediate، payment و booking را به‌صورت atomic و idempotent به‌روز می‌کند و سپس SMS پرداخت می‌فرستد.
- رسید فقط با جلسه معتبر یا موبایل + کد نمایش داده می‌شود.

وضعیت‌ها: `pending`, `paid`, `completed`, `cancelled`, `expired`؛ وضعیت payment: `pending`, `success`, `failed`.

## ۴. تاریخ شمسی

`src/Jalali.php` تبدیل دوطرفه بدون وابستگی به intl دارد. ورودی `YYYY/MM/DD` شمسی و خروجی DB `YYYY-MM-DD` میلادی است. برای تاریخ‌های جدید این کلاس را جایگزین نکنید؛ تست‌های تبدیل در `tests/run.php` را اجرا کنید.

## ۵. نقش‌ها و دسترسی

`roles.permissions` JSON است. `superadmin` مقدار `*` دارد. در `public/admin/index.php` نقشه route → permission تعریف شده است. برای بخش جدید:

1. permission را به `AdminController::PERMISSIONS` اضافه کنید.
2. نقشه route را در `public/admin/index.php` اضافه کنید.
3. لینک sidebar را در `templates/admin/header.php` اضافه کنید.
4. تست دسترسی anonymous و role محدود را بنویسید.

## ۶. افزودن resource

`AdminController::resourceConfig()` تعریف fields/table/label دارد. برای فیلد جدید:

- نام ستون و type را مشخص کنید (`text`, `textarea`, `rich`, `file`, `checkbox`, `number`, `category`, `status`).
- در صورت نیاز validation و تبدیل مقدار را در `resource()` اضافه کنید.
- نام جدول فقط از config ثابت خوانده می‌شود؛ نام ورودی کاربر هرگز در SQL استفاده نمی‌شود.
- برای HTML غنی از `HtmlSanitizer::clean()` استفاده کنید و خروجی را بدون escaping دوبل در template قرار ندهید.

## ۷. امنیت کدنویسی

- همه مقادیر خروجی با `e()` escape شوند؛ URLها با `url()`/`asset()` ساخته شوند.
- همه POSTهای تغییر وضعیت `require_csrf()` داشته باشند.
- Queryها prepared باشند و ORDER BY/table name از whitelist بیایند.
- رمزها با `password_hash()` و `password_verify()`.
- آپلود فقط MIME/extension مجاز، نام تصادفی و مسیر تحت `public/uploads`.
- قبل از پرداخت، مبلغ و وضعیت از سرور خوانده شود.
- هیچ routeای نباید با GET وضعیت مالی را تغییر دهد.
- لاگ‌ها و SQLite خارج از document root بمانند.

## ۸. تست

```bash
php tests/run.php
# یا
npm run test:wasm
```

تست‌ها شامل Jalali، موبایل، XSS، رزرو هم‌زمان، مبلغ دستکاری‌شده، callback mock، idempotency، قواعد تغییر وضعیت، تراکنش failed، CSRF، SQL Injection، rate limit، path traversal، URL رسمی و ساختار V2 هستند. برای HTTP می‌توان از پیش‌نما و سناریوهای مستند در `docs/SECURITY.md` استفاده کرد. `tools/cron.php` فقط با PHP CLI اجرا می‌شود و برای آزمایش باید از SQLite موقت استفاده کرد.

## ۹. یکپارچگی بین بخش‌ها

قبل از رفتن به بخش بعدی:

1. lint همه PHP و اجرای `tests/run.php`.
2. بررسی جریان booking → pay → receipt و tracking.
3. بررسی CRUD و permission هر صفحه admin.
4. بررسی لاگ `storage/logs/php-error.log` برای warnings.
5. اطمینان از اینکه schema و template جدید با نسخه ۱ سازگار است و V2 هنوز فعال نشده است.

## ۱۰. نسخه ۲

فایل `database/v2_schema.sql` و راهنمای `docs/V2.md` نقطه توسعه هستند. جدول‌ها به‌صورت خودکار در نسخه ۱ اجرا نمی‌شوند. برای ویدئو، storage key را در URL عمومی قرار ندهید؛ توکن کوتاه‌مدت، enrollment و streaming با range را پیاده کنید.
