-- ساختار آماده برای نسخه ۲؛ این فایل به‌صورت خودکار در نسخه ۱ بارگذاری نمی‌شود.
-- ویدئوها باید با توکن یک‌بارمصرف و بررسی مالکیت enrollments پخش شوند، نه با URL مستقیم.
CREATE TABLE IF NOT EXISTS educational_packages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    slug TEXT NOT NULL UNIQUE,
    description TEXT NOT NULL DEFAULT '',
    price INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS classes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    package_id INTEGER NOT NULL REFERENCES educational_packages(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    instructor TEXT NOT NULL DEFAULT '',
    starts_at TEXT NOT NULL,
    active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS course_videos (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    class_id INTEGER NOT NULL REFERENCES classes(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    storage_key TEXT NOT NULL UNIQUE,
    duration_seconds INTEGER NOT NULL DEFAULT 0,
    active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS enrollments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users(id),
    package_id INTEGER NOT NULL REFERENCES educational_packages(id),
    class_id INTEGER REFERENCES classes(id),
    status TEXT NOT NULL DEFAULT 'pending',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at TEXT
);
CREATE TABLE IF NOT EXISTS package_payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    enrollment_id INTEGER NOT NULL REFERENCES enrollments(id) ON DELETE CASCADE,
    authority TEXT NOT NULL UNIQUE,
    amount INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',
    paid_at TEXT
);
CREATE TABLE IF NOT EXISTS video_access_tokens (
    token_hash TEXT PRIMARY KEY,
    video_id INTEGER NOT NULL REFERENCES course_videos(id) ON DELETE CASCADE,
    user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    expires_at INTEGER NOT NULL,
    used_at TEXT
);
