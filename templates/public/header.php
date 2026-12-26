<?php
$theme = setting('theme', 'midnight');
$themes = ['midnight', 'emerald', 'gold', 'ocean', 'rose', 'violet', 'sunset', 'forest', 'slate', 'copper'];
if (!in_array($theme, $themes, true)) { $theme = 'midnight'; }
$flashItems = consume_flash();
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#111827">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="<?= e(setting('shop_name', 'آریا')) ?>">
    <title><?= e($title ?? setting('seo_title', 'آریا')) ?></title>
    <meta name="description" content="<?= e($description ?? '') ?>">
    <meta name="keywords" content="<?= e($keywords ?? '') ?>">
    <link rel="manifest" href="<?= e(base_path() . '/manifest.webmanifest') ?>">
    <link rel="icon" href="<?= e(asset('img/icon-192.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('img/icon-192.png')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.rtl.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/themes.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('vendor/jquery/jquery.min.js')) ?>"></script>
    <script defer src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
    <script defer src="<?= e(asset('js/booking.js')) ?>"></script>
    <script defer src="<?= e(asset('js/pwa.js')) ?>"></script>
</head>
<body class="theme-<?= e($theme) ?>">
<header class="site-header">
    <nav class="navbar navbar-expand-lg" aria-label="منوی اصلی">
        <div class="container">
            <a class="navbar-brand brand" href="<?= e(url('home')) ?>"><span class="brand-mark">A</span><span><strong><?= e(setting('shop_name', 'آریا')) ?></strong><small><?= e(setting('shop_tagline', 'هنر پیرایش')) ?></small></span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="باز کردن منو"><i class="bi bi-list"></i></button>
            <div class="collapse navbar-collapse" id="mainNav">
                <ul class="navbar-nav mx-auto">
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('home')) ?>">خانه</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('booking')) ?>">رزرو نوبت</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('portfolio')) ?>">نمونه‌کارها</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('blog')) ?>">وبلاگ و آموزش</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('contact')) ?>">تماس با ما</a></li>
                </ul>
                <div class="d-flex gap-2 header-actions">
                    <a class="btn btn-outline-light btn-sm" href="<?= e(url('track')) ?>"><i class="bi bi-search"></i> پیگیری نوبت</a>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('booking')) ?>">رزرو سریع</a>
                </div>
            </div>
        </div>
    </nav>
</header>
<main>
<?php foreach ($flashItems as $item): ?><div class="container flash-wrap"><div class="alert alert-<?= $item['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible"><?= e($item['message']) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="بستن"></button></div></div><?php endforeach; ?>
