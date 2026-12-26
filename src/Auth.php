<?php

final class Auth
{
    public static function attempt(string $identifier, string $password): bool
    {
        $identifier = trim($identifier);
        $mobile = normalize_mobile($identifier);
        $key = client_ip() . '|' . ($mobile !== '' ? $mobile : $identifier);
        if (!RateLimiter::hit('admin_login_ip', client_ip(), 20, 300) || !RateLimiter::hit('admin_login', $key, 5, 300)) {
            throw new RuntimeException('تعداد تلاش‌های ورود زیاد بود. چند دقیقه بعد دوباره تلاش کنید.');
        }
        $stmt = Database::connect()->prepare('SELECT u.*, r.permissions FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND (u.email = ? OR u.mobile = ?) LIMIT 1');
        $stmt->execute([$identifier, $mobile]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $update = Database::connect()->prepare('UPDATE users SET password_hash=? WHERE id=?');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        return true;
    }

    public static function user(): ?array
    {
        if (empty($_SESSION['user_id']) || !Database::isInstalled()) {
            return null;
        }
        $stmt = Database::connect()->prepare('SELECT u.id, u.name, u.email, u.mobile, u.role_id, r.slug AS role_slug, r.permissions FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.active=1');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) {
            unset($_SESSION['user_id']);
            return null;
        }
        $user['permissions'] = json_decode($user['permissions'] ?? '[]', true) ?: [];
        return $user;
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if (!$user) {
            return false;
        }
        return in_array('*', $user['permissions'], true) || in_array($permission, $user['permissions'], true);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}
