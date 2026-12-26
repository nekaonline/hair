<?php
require dirname(__DIR__, 2) . '/src/bootstrap.php';

$route = (string) ($_GET['r'] ?? 'dashboard');
if (!Database::isInstalled()) {
    redirect(base_path() . '/install.php');
}
$controller = new AdminController();
if ($route === 'login') {
    $controller->login();
    return;
}
if (!Auth::user()) {
    redirect(admin_url('login'));
}
$permissions = [
    'dashboard' => 'dashboard', 'content' => 'content', 'barbers' => 'barbers', 'services' => 'finance',
    'hours' => 'barbers', 'bookings' => 'bookings', 'finance' => 'finance', 'gallery' => 'gallery',
    'users' => 'users', 'roles' => 'roles', 'settings' => 'settings', 'backups' => 'backups', 'messages' => 'messages',
];
if ($route === 'logout') {
    $controller->logout();
    return;
}
if (!isset($permissions[$route]) || !Auth::can($permissions[$route])) {
    http_response_code(403);
    $user = Auth::user();
    render('admin/header', ['title' => 'دسترسی مجاز نیست', 'user' => $user, 'route' => $route]);
    render('admin/error', ['message' => 'شما برای این بخش دسترسی ندارید.']);
    render('admin/footer', []);
    return;
}
BackupService::autoIfDue();
try {
    switch ($route) {
        case 'dashboard': $controller->dashboard(); break;
        case 'content': $controller->content(); break;
        case 'barbers': $controller->barbers(); break;
        case 'services': $controller->services(); break;
        case 'hours': $controller->hours(); break;
        case 'bookings': $controller->bookings(); break;
        case 'finance': $controller->finance(); break;
        case 'gallery': $controller->gallery(); break;
        case 'users': $controller->users(); break;
        case 'roles': $controller->roles(); break;
        case 'settings': $controller->settings(); break;
        case 'backups': $controller->backups(); break;
        case 'messages': $controller->messages(); break;
        default: throw new RuntimeException('مسیر مدیریت یافت نشد.');
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    $user = Auth::user();
    render('admin/header', ['title' => 'خطا', 'user' => $user, 'route' => $route]);
    render('admin/error', ['message' => getenv('HAIR_DEBUG') === '1' ? $e->getMessage() : 'خطای غیرمنتظره‌ای رخ داد.']);
    render('admin/footer', []);
}
