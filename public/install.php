<?php
require dirname(__DIR__) . '/src/bootstrap.php';

if (Database::isInstalled()) {
    redirect(url('home'));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        require_csrf();
        $shopName = trim((string) ($_POST['shop_name'] ?? ''));
        $adminName = trim((string) ($_POST['admin_name'] ?? ''));
        $email = trim((string) ($_POST['admin_email'] ?? ''));
        $mobile = normalize_mobile((string) ($_POST['admin_mobile'] ?? ''));
        $password = (string) ($_POST['admin_password'] ?? '');
        if ($shopName === '' || $adminName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('نام پیرایشگاه، نام مدیر و ایمیل معتبر را وارد کنید.');
        }
        if ($mobile !== '' && !valid_mobile($mobile)) {
            throw new RuntimeException('شماره موبایل معتبر نیست.');
        }
        if (strlen($password) < 8) {
            throw new RuntimeException('رمز عبور مدیر باید حداقل ۸ کاراکتر باشد.');
        }
        Installer::install(compact('shopName', 'adminName', 'email', 'mobile', 'password') + [
            'shop_name' => $shopName,
            'admin_name' => $adminName,
            'admin_email' => $email,
            'admin_mobile' => $mobile,
            'admin_password' => $password,
        ]);
        flash('success', 'نصب با موفقیت انجام شد. وارد پنل مدیریت شوید.');
        redirect(admin_url('login'));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نصب آریا</title>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.rtl.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="install-page">
<main class="install-card">
    <div class="brand-mark">A</div>
    <h1>نصب اولیه پیرایشگاه</h1>
    <p class="text-muted">این مرحله فقط یک‌بار انجام می‌شود. اطلاعات پایگاه‌داده به‌صورت خودکار آماده می‌شود.</p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="row g-3">
        <?= csrf_field() ?>
        <div class="col-md-6"><label class="form-label">نام پیرایشگاه</label><input class="form-control" name="shop_name" required value="<?= e($_POST['shop_name'] ?? 'آریا پیرایشگاه مردانه') ?>"></div>
        <div class="col-md-6"><label class="form-label">نام مدیر</label><input class="form-control" name="admin_name" required value="<?= e($_POST['admin_name'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label">ایمیل مدیر</label><input class="form-control" type="email" name="admin_email" required value="<?= e($_POST['admin_email'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label">موبایل مدیر (اختیاری)</label><input class="form-control" name="admin_mobile" value="<?= e($_POST['admin_mobile'] ?? '') ?>" placeholder="09121234567"></div>
        <div class="col-12"><label class="form-label">رمز عبور مدیر</label><input class="form-control" type="password" name="admin_password" minlength="8" required><small class="text-muted">حداقل ۸ کاراکتر؛ پس از نصب از بخش کاربران تغییر دهید.</small></div>
        <div class="col-12"><button class="btn btn-primary btn-lg w-100">نصب و راه‌اندازی</button></div>
    </form>
</main>
</body>
</html>
