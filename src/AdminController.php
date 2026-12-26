<?php

final class AdminController
{
    private const THEMES = ['midnight', 'emerald', 'gold', 'ocean', 'rose', 'violet', 'sunset', 'forest', 'slate', 'copper'];
    private const PERMISSIONS = ['dashboard', 'content', 'barbers', 'bookings', 'finance', 'gallery', 'users', 'roles', 'settings', 'backups', 'messages'];

    public function login(): void
    {
        if (Auth::user()) {
            redirect(admin_url('dashboard'));
        }
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                if (!Auth::attempt((string) ($_POST['identifier'] ?? ''), (string) ($_POST['password'] ?? ''))) {
                    throw new RuntimeException('ایمیل/موبایل یا رمز عبور صحیح نیست.');
                }
                redirect(admin_url('dashboard'));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        render('admin/login', ['title' => 'ورود مدیریت', 'error' => $error]);
    }

    public function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(admin_url('dashboard'));
        }
        require_csrf();
        Auth::logout();
        redirect(admin_url('login'));
    }

    public function dashboard(): void
    {
        $pdo = Database::connect();
        $today = Jalali::today();
        $stats = [
            'today' => (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_date=" . $pdo->quote($today) . " AND status IN ('paid','completed')")->fetchColumn(),
            'pending' => (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status='pending'")->fetchColumn(),
            'revenue' => (int) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM bookings WHERE status IN ('paid','completed')")->fetchColumn(),
            'barbers' => (int) $pdo->query('SELECT COUNT(*) FROM barbers WHERE active=1')->fetchColumn(),
        ];
        $recent = $pdo->query('SELECT b.*, br.name AS barber_name, s.name AS service_name FROM bookings b JOIN barbers br ON br.id=b.barber_id JOIN services s ON s.id=b.service_id ORDER BY b.created_at DESC LIMIT 7')->fetchAll();
        $upcoming = $pdo->query("SELECT b.*, br.name AS barber_name FROM bookings b JOIN barbers br ON br.id=b.barber_id WHERE b.status IN ('paid','pending') AND (b.booking_date > '" . $today . "' OR (b.booking_date='" . $today . "' AND b.booking_time >= '" . Jalali::now()->format('H:i') . "')) ORDER BY b.booking_date,b.booking_time LIMIT 6")->fetchAll();
        $chart = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Jalali::now()->modify("-$i days")->format('Y-m-d');
            $stmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM bookings WHERE booking_date=? AND status IN ('paid','completed')");
            $stmt->execute([$date]);
            $chart[] = ['label' => format_jalali($date), 'value' => (int) $stmt->fetchColumn()];
        }
        $this->page('dashboard', ['title' => 'داشبورد', 'stats' => $stats, 'recent' => $recent, 'upcoming' => $upcoming, 'chart' => $chart]);
    }

    public function content(): void
    {
        $type = (string) ($_GET['type'] ?? 'posts');
        if (!in_array($type, ['categories', 'posts', 'models'], true)) {
            $type = 'posts';
        }
        $this->resource($type);
    }

    public function barbers(): void
    {
        $this->resource('barbers');
    }

    public function services(): void
    {
        $this->resource('services');
    }

    public function hours(): void
    {
        $barberId = (int) ($_GET['id'] ?? $_POST['barber_id'] ?? 0);
        $barberStmt = Database::connect()->prepare('SELECT * FROM barbers WHERE id=?');
        $barberStmt->execute([$barberId]);
        $barber = $barberStmt->fetch();
        if (!$barber) {
            throw new RuntimeException('آرایشگر یافت نشد.');
        }
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $days = $_POST['day_of_week'] ?? [];
                $starts = $_POST['start_time'] ?? [];
                $ends = $_POST['end_time'] ?? [];
                $intervals = $_POST['slot_interval'] ?? [];
                $active = $_POST['hour_active'] ?? [];
                $rows = [];
                foreach ($days as $index => $day) {
                    $day = (int) $day;
                    $start = (string) ($starts[$index] ?? '');
                    $end = (string) ($ends[$index] ?? '');
                    if ($day < 1 || $day > 7 || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end) || self::minutes($start) >= self::minutes($end)) {
                        continue;
                    }
                    $rows[] = [$barberId, $day, $start, $end, max(5, (int) ($intervals[$index] ?? 15)), !empty($active[$index]) ? 1 : 0];
                }
                Database::immediateTransaction(function (PDO $pdo) use ($barberId, $rows): void {
                    $pdo->prepare('DELETE FROM working_hours WHERE barber_id=?')->execute([$barberId]);
                    $stmt = $pdo->prepare('INSERT INTO working_hours (barber_id,day_of_week,start_time,end_time,slot_interval,active) VALUES (?,?,?,?,?,?)');
                    foreach ($rows as $row) {
                        $stmt->execute($row);
                    }
                });
                flash('success', 'ساعت کاری آرایشگر به‌روز شد.');
                redirect(admin_url('hours', ['id' => $barberId]));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $stmt = Database::connect()->prepare('SELECT * FROM working_hours WHERE barber_id=? ORDER BY day_of_week,start_time');
        $stmt->execute([$barberId]);
        $this->page('hours', ['title' => 'ساعت کاری ' . $barber['name'], 'barber' => $barber, 'hours' => $stmt->fetchAll(), 'error' => $error, 'weekdays' => [1 => 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه', 'یکشنبه']]);
    }

    public function bookings(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $id = (int) ($_POST['id'] ?? 0);
                $status = (string) ($_POST['status'] ?? '');
                BookingService::changeStatus($id, $status);
                flash('success', 'وضعیت نوبت به‌روز شد.');
                redirect(admin_url('bookings'));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $where = [];
        $params = [];
        if (!empty($_GET['status'])) {
            $where[] = 'b.status=?'; $params[] = $_GET['status'];
        }
        if (!empty($_GET['barber_id'])) {
            $where[] = 'b.barber_id=?'; $params[] = (int) $_GET['barber_id'];
        }
        if (!empty($_GET['date_jalali'])) {
            try { $where[] = 'b.booking_date=?'; $params[] = Jalali::parse($_GET['date_jalali']); } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $sql = 'SELECT b.*, br.name AS barber_name, s.name AS service_name FROM bookings b JOIN barbers br ON br.id=b.barber_id JOIN services s ON s.id=b.service_id';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY b.booking_date DESC,b.booking_time DESC LIMIT 300';
        $stmt = Database::connect()->prepare($sql); $stmt->execute($params);
        $this->page('bookings', ['title' => 'مدیریت نوبت‌ها', 'bookings' => $stmt->fetchAll(), 'barbers' => Database::connect()->query('SELECT * FROM barbers ORDER BY name')->fetchAll(), 'error' => $error]);
    }

    public function finance(): void
    {
        $error = '';
        $where = []; $params = [];
        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            if (!empty($_GET[$key])) {
                try { $where[] = 'b.booking_date ' . $operator . ' ?'; $params[] = Jalali::parse($_GET[$key]); } catch (Throwable $e) { $error = $e->getMessage(); }
            }
        }
        $sql = 'SELECT p.*, b.tracking_code, b.mobile, b.first_name, b.last_name, b.booking_date, b.booking_time, br.name AS barber_name FROM payments p JOIN bookings b ON b.id=p.booking_id JOIN barbers br ON br.id=b.barber_id';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY p.created_at DESC LIMIT 300';
        $stmt = Database::connect()->prepare($sql); $stmt->execute($params);
        $payments = $stmt->fetchAll();
        $paid = array_sum(array_map(fn($p) => $p['status'] === 'success' ? (int) $p['amount'] : 0, $payments));
        $pending = array_sum(array_map(fn($p) => $p['status'] === 'pending' ? (int) $p['amount'] : 0, $payments));
        $this->page('finance', ['title' => 'مدیریت مالی', 'payments' => $payments, 'paid' => $paid, 'pending' => $pending, 'error' => $error]);
    }

    public function gallery(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $action = (string) ($_POST['action'] ?? '');
                if ($action === 'upload') {
                    $type = (string) ($_POST['type'] ?? 'image');
                    $file = $_FILES['file'] ?? null;
                    if (!$file) throw new RuntimeException('فایل را انتخاب کنید.');
                    $path = $type === 'video' ? Upload::video($file) : Upload::image($file);
                    $mime = (string) ($file['type'] ?? '');
                    $stmt = Database::connect()->prepare('INSERT INTO gallery (title,type,path,mime,active,sort_order) VALUES (?,?,?,?,1,?)');
                    $stmt->execute([trim((string) ($_POST['title'] ?? 'رسانه جدید')) ?: 'رسانه جدید', $type === 'video' ? 'video' : 'image', $path, $mime, (int) ($_POST['sort_order'] ?? 0)]);
                    flash('success', 'رسانه آپلود و به گالری اضافه شد.');
                } elseif ($action === 'delete') {
                    $id = (int) ($_POST['id'] ?? 0);
                    $stmt = Database::connect()->prepare('SELECT * FROM gallery WHERE id=?'); $stmt->execute([$id]); $item = $stmt->fetch();
                    if ($item) { Database::connect()->prepare('DELETE FROM gallery WHERE id=?')->execute([$id]); Upload::delete($item['path']); }
                    flash('success', 'رسانه حذف شد.');
                } elseif ($action === 'toggle') {
                    $id = (int) ($_POST['id'] ?? 0);
                    Database::connect()->prepare('UPDATE gallery SET active=1-active WHERE id=?')->execute([$id]);
                }
                redirect(admin_url('gallery'));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $items = Database::connect()->query('SELECT * FROM gallery ORDER BY sort_order,id DESC')->fetchAll();
        $this->page('gallery', ['title' => 'مدیریت گالری', 'items' => $items, 'error' => $error]);
    }

    public function users(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $action = (string) ($_POST['action'] ?? 'save');
                $id = (int) ($_POST['id'] ?? 0);
                if ($action === 'delete') {
                    if ($id === (int) Auth::user()['id']) throw new RuntimeException('نمی‌توانید حساب خودتان را حذف کنید.');
                    if ($this->isLastSuperadmin($id)) throw new RuntimeException('آخرین مدیر ارشد قابل حذف نیست.');
                    Database::connect()->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
                } else {
                    $name = trim((string) ($_POST['name'] ?? ''));
                    $email = trim((string) ($_POST['email'] ?? ''));
                    $mobile = normalize_mobile((string) ($_POST['mobile'] ?? ''));
                    $roleId = (int) ($_POST['role_id'] ?? 0);
                    $password = (string) ($_POST['password'] ?? '');
                    if ($name === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || ($mobile !== '' && !valid_mobile($mobile))) throw new InvalidArgumentException('اطلاعات کاربر معتبر نیست.');
                    if (!$id && strlen($password) < 8) throw new InvalidArgumentException('رمز عبور حداقل ۸ کاراکتر باشد.');
                    if ($id && $password !== '' && strlen($password) < 8) throw new InvalidArgumentException('رمز عبور حداقل ۸ کاراکتر باشد.');
                    if ($id && $this->isLastSuperadmin($id)) {
                        $superRole = Database::connect()->query("SELECT id FROM roles WHERE slug='superadmin'")->fetchColumn();
                        if (empty($_POST['active']) || (int) $roleId !== (int) $superRole) {
                            throw new RuntimeException('آخرین مدیر ارشد را نمی‌توانید غیرفعال یا از نقش آن حذف کنید.');
                        }
                    }
                    $values = ['name' => $name, 'email' => $email ?: null, 'mobile' => $mobile ?: null, 'role_id' => $roleId, 'active' => !empty($_POST['active']) ? 1 : 0];
                    if ($id) {
                        if ($password !== '') $values['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                        if ($id === (int) Auth::user()['id'] && empty($values['active'])) throw new RuntimeException('نمی‌توانید حساب خودتان را غیرفعال کنید.');
                        $sets = []; $params = [];
                        foreach ($values as $key => $value) { $sets[] = "$key=?"; $params[] = $value; }
                        $params[] = $id;
                        Database::connect()->prepare('UPDATE users SET ' . implode(',', $sets) . ' WHERE id=?')->execute($params);
                    } else {
                        $values['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                        $columns = array_keys($values);
                        Database::connect()->prepare('INSERT INTO users (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')')->execute(array_values($values));
                    }
                }
                flash('success', 'کاربر ذخیره شد.');
                redirect(admin_url('users'));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $editing = null;
        if (!empty($_GET['edit'])) {
            $stmt = Database::connect()->prepare('SELECT * FROM users WHERE id=?'); $stmt->execute([(int) $_GET['edit']]); $editing = $stmt->fetch();
        }
        $this->page('users', ['title' => 'مدیریت کاربران', 'users' => Database::connect()->query('SELECT u.*,r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id ORDER BY u.id DESC')->fetchAll(), 'roles' => Database::connect()->query('SELECT * FROM roles')->fetchAll(), 'editing' => $editing, 'error' => $error]);
    }

    public function roles(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $action = (string) ($_POST['action'] ?? 'save');
                $id = (int) ($_POST['id'] ?? 0);
                if ($action === 'delete') {
                    $roleCheck = Database::connect()->prepare('SELECT slug FROM roles WHERE id=?'); $roleCheck->execute([$id]);
                    if ($roleCheck->fetchColumn() === 'superadmin') throw new RuntimeException('نقش مدیر ارشد قابل حذف نیست.');
                    $count = Database::connect()->prepare('SELECT COUNT(*) FROM users WHERE role_id=?'); $count->execute([$id]);
                    if ((int) $count->fetchColumn() > 0) throw new RuntimeException('نقش دارای کاربر است و قابل حذف نیست.');
                    Database::connect()->prepare('DELETE FROM roles WHERE id=?')->execute([$id]);
                } else {
                    $name = trim((string) ($_POST['name'] ?? ''));
                    $slug = trim((string) ($_POST['slug'] ?? '')) ?: 'role-' . bin2hex(random_bytes(3));
                    $requestedPermissions = $_POST['permissions'] ?? [];
                    if (!is_array($requestedPermissions)) $requestedPermissions = [];
                    $permissions = array_values(array_intersect($requestedPermissions, self::PERMISSIONS));
                    if ($name === '') throw new InvalidArgumentException('نام نقش را وارد کنید.');
                    if ($id) {
                        $roleCheck = Database::connect()->prepare('SELECT slug FROM roles WHERE id=?'); $roleCheck->execute([$id]);
                        $currentRoleSlug = $roleCheck->fetchColumn();
                        if ($currentRoleSlug === 'superadmin') {
                            if ($slug !== 'superadmin') throw new RuntimeException('نامک نقش مدیر ارشد قابل تغییر نیست.');
                            $permissions = ['*'];
                        }
                    }
                    if ($id) {
                        Database::connect()->prepare('UPDATE roles SET name=?,slug=?,permissions=? WHERE id=?')->execute([$name, $slug, json_encode($permissions, JSON_UNESCAPED_UNICODE), $id]);
                    } else {
                        Database::connect()->prepare('INSERT INTO roles (name,slug,permissions) VALUES (?,?,?)')->execute([$name, $slug, json_encode($permissions, JSON_UNESCAPED_UNICODE)]);
                    }
                }
                flash('success', 'نقش ذخیره شد.');
                redirect(admin_url('roles'));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $editing = null;
        if (!empty($_GET['edit'])) {
            $stmt = Database::connect()->prepare('SELECT * FROM roles WHERE id=?'); $stmt->execute([(int) $_GET['edit']]); $editing = $stmt->fetch();
            $editing['permissions'] = json_decode($editing['permissions'] ?? '[]', true) ?: [];
        }
        $this->page('roles', ['title' => 'مدیریت نقش‌ها', 'roles' => Database::connect()->query('SELECT r.*,COUNT(u.id) AS user_count FROM roles r LEFT JOIN users u ON u.role_id=r.id GROUP BY r.id')->fetchAll(), 'editing' => $editing, 'permissionsList' => self::PERMISSIONS, 'error' => $error]);
    }

    public function settings(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $groups = $this->settingGroups();
                $values = [];
                foreach ($groups as $group) {
                    foreach ($group['fields'] as $field) {
                        $key = $field['name'];
                        $type = $field['type'] ?? 'text';
                        if ($type === 'checkbox') $values[$key] = !empty($_POST[$key]) ? '1' : '0';
                        else $values[$key] = trim((string) ($_POST[$key] ?? ''));
                    }
                }
                if (!in_array($values['theme'], self::THEMES, true)) throw new InvalidArgumentException('تم رنگی معتبر نیست.');
                if (!in_array($values['payment_mode'], ['test', 'live'], true) || !in_array($values['sms_mode'], ['test', 'live'], true)) throw new InvalidArgumentException('حالت پرداخت یا پیامک معتبر نیست.');
                foreach (['site_url', 'social_instagram', 'social_telegram', 'social_whatsapp', 'social_aparat'] as $key) {
                    if ($values[$key] !== '' && (!filter_var($values[$key], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $values[$key]))) throw new InvalidArgumentException('نشانی ' . $key . ' معتبر نیست؛ فقط http/https مجاز است.');
                }
                $stmt = Database::connect()->prepare('INSERT INTO settings (key,value) VALUES (?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
                foreach ($values as $key => $value) $stmt->execute([$key, $value]);
                flash('success', 'تنظیمات ذخیره شد.');
                redirect(admin_url('settings'));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $this->page('settings', ['title' => 'تنظیمات عمومی', 'groups' => $this->settingGroups(), 'error' => $error]);
    }

    public function backups(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $action = (string) ($_POST['action'] ?? '');
                if ($action === 'create') BackupService::create('manual');
                elseif ($action === 'restore') BackupService::restore((string) ($_POST['filename'] ?? ''));
                flash('success', $action === 'create' ? 'پشتیبان ایجاد شد.' : 'بازگردانی انجام شد.');
                redirect(admin_url('backups'));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        if (isset($_GET['download'])) {
            $config = require dirname(__DIR__) . '/config/app.php';
            $base = realpath($config['backup_path']);
            if (!$base) throw new RuntimeException('فایل یافت نشد.');
            $path = realpath($base . '/' . basename((string) $_GET['download']));
            if (!$path || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) throw new RuntimeException('فایل یافت نشد.');
            header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . basename($path) . '"'); header('Content-Length: ' . filesize($path)); readfile($path); return;
        }
        $this->page('backups', ['title' => 'پشتیبان‌گیری', 'backups' => Database::connect()->query('SELECT * FROM backups ORDER BY id DESC')->fetchAll(), 'error' => $error, 'autoBackup' => setting('auto_backup', '1')]);
    }

    public function messages(): void
    {
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $action = (string) ($_POST['action'] ?? ''); $id = (int) ($_POST['id'] ?? 0);
                if ($action === 'delete') Database::connect()->prepare('DELETE FROM messages WHERE id=?')->execute([$id]);
                elseif (in_array($action, ['new', 'read', 'replied'], true)) Database::connect()->prepare('UPDATE messages SET status=? WHERE id=?')->execute([$action, $id]);
                redirect(admin_url('messages'));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $this->page('messages', ['title' => 'پیام‌های تماس', 'messages' => Database::connect()->query('SELECT * FROM messages ORDER BY id DESC')->fetchAll(), 'error' => $error]);
    }

    private function resource(string $type): void
    {
        $config = $this->resourceConfig($type);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                require_csrf();
                $action = (string) ($_POST['action'] ?? 'save');
                $id = (int) ($_POST['id'] ?? 0);
                if ($action === 'delete') {
                    Database::connect()->prepare('DELETE FROM ' . $config['table'] . ' WHERE id=?')->execute([$id]);
                    flash('success', 'رکورد حذف شد.');
                    redirect(admin_url($type === 'categories' || $type === 'posts' || $type === 'models' ? 'content' : $type, ['type' => $type]));
                }
                $values = [];
                foreach ($config['fields'] as $field) {
                    $name = $field['name']; $fieldType = $field['type'] ?? 'text';
                    if ($fieldType === 'checkbox') $values[$name] = !empty($_POST[$name]) ? 1 : 0;
                    elseif ($fieldType === 'file') {
                        $file = $_FILES[$name] ?? null;
                        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $values[$name] = Upload::image($file);
                        else $values[$name] = (string) ($_POST[$name . '_existing'] ?? '');
                    } elseif ($fieldType === 'rich') $values[$name] = HtmlSanitizer::clean((string) ($_POST[$name] ?? ''));
                    else $values[$name] = trim((string) ($_POST[$name] ?? ''));
                }
                foreach ($config['fields'] as $field) {
                    if (!empty($field['required']) && $values[$field['name']] === '') throw new InvalidArgumentException('فیلد ' . $field['label'] . ' الزامی است.');
                }
                if (isset($config['slug']) && $values['slug'] === '') $values['slug'] = $this->makeSlug($values[$config['slug']], $config['table'], $id);
                if (isset($values['slug'])) $values['slug'] = $this->uniqueSlug($values['slug'], $config['table'], $id);
                foreach (['category_id', 'parent_id'] as $optionalInteger) {
                    if (array_key_exists($optionalInteger, $values) && $values[$optionalInteger] === '') $values[$optionalInteger] = null;
                }
                if (isset($values['sort_order'])) $values['sort_order'] = (int) $values['sort_order'];
                if ($type === 'services') {
                    $values['price'] = max(0, (int) $values['price']); $values['duration_minutes'] = max(5, (int) $values['duration_minutes']);
                }
                if ($type === 'posts' && $values['status'] === 'published' && empty($values['published_at'])) $values['published_at'] = Jalali::now()->format('Y-m-d H:i:s');
                if ($id) {
                    $sets = []; $params = [];
                    foreach ($values as $key => $value) { $sets[] = "$key=?"; $params[] = $value; }
                    $params[] = $id;
                    $updateTime = $type === 'posts' ? ',updated_at=CURRENT_TIMESTAMP' : '';
                    Database::connect()->prepare('UPDATE ' . $config['table'] . ' SET ' . implode(',', $sets) . $updateTime . ' WHERE id=?')->execute($params);
                } else {
                    $columns = array_keys($values);
                    Database::connect()->prepare('INSERT INTO ' . $config['table'] . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')')->execute(array_values($values));
                }
                flash('success', 'اطلاعات ذخیره شد.');
                redirect(admin_url($type === 'categories' || $type === 'posts' || $type === 'models' ? 'content' : $type, ['type' => $type]));
            } catch (Throwable $e) { $error = $e->getMessage(); }
        }
        $editing = null;
        if (!empty($_GET['edit'])) {
            $stmt = Database::connect()->prepare('SELECT * FROM ' . $config['table'] . ' WHERE id=?'); $stmt->execute([(int) $_GET['edit']]); $editing = $stmt->fetch();
        }
        $table = $config['table'];
        if (in_array($type, ['posts', 'models'], true)) {
            $rows = Database::connect()->query("SELECT r.*,c.name AS category_name FROM $table r LEFT JOIN categories c ON c.id=r.category_id ORDER BY r.id DESC LIMIT 300")->fetchAll();
        } else {
            $rows = Database::connect()->query("SELECT r.* FROM $table r ORDER BY r.id DESC LIMIT 300")->fetchAll();
        }
        $this->page('resource', ['title' => $config['label'], 'config' => $config, 'type' => $type, 'rows' => $rows, 'editing' => $editing, 'categories' => Database::connect()->query('SELECT * FROM categories ORDER BY name')->fetchAll(), 'error' => $error]);
    }

    private function resourceConfig(string $type): array
    {
        $categoryField = ['name' => 'category_id', 'label' => 'دسته‌بندی', 'type' => 'category'];
        $active = ['name' => 'active', 'label' => 'فعال', 'type' => 'checkbox'];
        $configs = [
            'categories' => ['table' => 'categories', 'label' => 'مدیریت دسته‌ها', 'slug' => 'name', 'fields' => [['name' => 'name', 'label' => 'نام دسته', 'required' => true], ['name' => 'slug', 'label' => 'نامک'], ['name' => 'parent_id', 'label' => 'دسته پدر', 'type' => 'category'], $active, ['name' => 'sort_order', 'label' => 'ترتیب', 'type' => 'number']]],
            'posts' => ['table' => 'posts', 'label' => 'مدیریت مقالات', 'slug' => 'title', 'fields' => [$categoryField, ['name' => 'title', 'label' => 'عنوان', 'required' => true], ['name' => 'slug', 'label' => 'نامک'], ['name' => 'excerpt', 'label' => 'خلاصه', 'type' => 'textarea'], ['name' => 'content', 'label' => 'متن مقاله', 'type' => 'rich'], ['name' => 'cover_image', 'label' => 'تصویر شاخص', 'type' => 'file'], ['name' => 'status', 'label' => 'وضعیت', 'type' => 'status'], ['name' => 'published_at', 'label' => 'تاریخ انتشار', 'type' => 'datetime'], ['name' => 'meta_title', 'label' => 'عنوان سئو'], ['name' => 'meta_description', 'label' => 'توضیحات سئو', 'type' => 'textarea']]],
            'models' => ['table' => 'models', 'label' => 'مدیریت مدل‌ها', 'slug' => 'name', 'fields' => [$categoryField, ['name' => 'name', 'label' => 'نام مدل', 'required' => true], ['name' => 'slug', 'label' => 'نامک'], ['name' => 'bio', 'label' => 'توضیحات', 'type' => 'textarea'], ['name' => 'image', 'label' => 'تصویر', 'type' => 'file'], $active, ['name' => 'sort_order', 'label' => 'ترتیب', 'type' => 'number']]],
            'barbers' => ['table' => 'barbers', 'label' => 'مدیریت آرایشگران', 'slug' => 'name', 'fields' => [['name' => 'name', 'label' => 'نام آرایشگر', 'required' => true], ['name' => 'slug', 'label' => 'نامک'], ['name' => 'bio', 'label' => 'درباره', 'type' => 'textarea'], ['name' => 'photo', 'label' => 'عکس', 'type' => 'file'], ['name' => 'phone', 'label' => 'موبایل'], $active, ['name' => 'sort_order', 'label' => 'ترتیب', 'type' => 'number']]],
            'services' => ['table' => 'services', 'label' => 'خدمات و قیمت‌ها', 'fields' => [['name' => 'name', 'label' => 'نام خدمت', 'required' => true], ['name' => 'description', 'label' => 'توضیحات', 'type' => 'textarea'], ['name' => 'price', 'label' => 'قیمت (تومان)', 'type' => 'number', 'required' => true], ['name' => 'duration_minutes', 'label' => 'مدت (دقیقه)', 'type' => 'number', 'required' => true], $active]],
        ];
        if (!isset($configs[$type])) throw new InvalidArgumentException('بخش مورد نظر وجود ندارد.');
        return $configs[$type];
    }

    private function settingGroups(): array
    {
        return [
            ['title' => 'اطلاعات پیرایشگاه', 'fields' => [
                ['name' => 'shop_name', 'label' => 'نام پیرایشگاه'], ['name' => 'shop_tagline', 'label' => 'شعار'], ['name' => 'shop_phone', 'label' => 'تلفن'], ['name' => 'shop_address', 'label' => 'نشانی', 'type' => 'textarea'], ['name' => 'shop_about', 'label' => 'درباره ما', 'type' => 'textarea'], ['name' => 'shop_email', 'label' => 'ایمیل'], ['name' => 'site_url', 'label' => 'نشانی سایت (https://...)'],
                ['name' => 'theme', 'label' => 'تم رنگی', 'type' => 'theme'],
            ]],
            ['title' => 'سوشال مدیا و تماس', 'fields' => [
                ['name' => 'social_instagram', 'label' => 'اینستاگرام'], ['name' => 'social_telegram', 'label' => 'تلگرام'], ['name' => 'social_whatsapp', 'label' => 'واتساپ'], ['name' => 'social_aparat', 'label' => 'آپارات'], ['name' => 'contact_email', 'label' => 'ایمیل تماس'], ['name' => 'contact_phone', 'label' => 'تلفن تماس'], ['name' => 'contact_form_enabled', 'label' => 'فعال بودن فرم تماس', 'type' => 'checkbox'],
            ]],
            ['title' => 'درگاه پرداخت و پیامک', 'fields' => [
                ['name' => 'payment_mode', 'label' => 'حالت پرداخت', 'type' => 'payment_mode'], ['name' => 'payment_merchant_id', 'label' => 'مرچنت‌کد زرین‌پال'], ['name' => 'sms_mode', 'label' => 'حالت پیامک', 'type' => 'sms_mode'], ['name' => 'sms_api_key', 'label' => 'کلید API کاوه‌نگار'], ['name' => 'sms_sender', 'label' => 'نام فرستنده'], ['name' => 'sms_template_booking', 'label' => 'متن پیامک رزرو', 'type' => 'textarea'], ['name' => 'sms_template_paid', 'label' => 'متن پیامک پرداخت', 'type' => 'textarea'],
            ]],
            ['title' => 'سئو و پشتیبان', 'fields' => [
                ['name' => 'seo_title', 'label' => 'عنوان سایت'], ['name' => 'seo_description', 'label' => 'توضیحات سایت', 'type' => 'textarea'], ['name' => 'seo_keywords', 'label' => 'کلمات کلیدی'], ['name' => 'seo_author', 'label' => 'نویسنده'], ['name' => 'auto_backup', 'label' => 'پشتیبان خودکار روزانه', 'type' => 'checkbox'],
            ]],
        ];
    }

    private function page(string $template, array $data): void
    {
        $data['user'] = Auth::user();
        $data['route'] = (string) ($_GET['r'] ?? 'dashboard');
        render('admin/header', $data);
        render('admin/' . $template, $data);
        render('admin/footer', $data);
    }

    private function isLastSuperadmin(int $userId): bool
    {
        $stmt = Database::connect()->prepare("SELECT u.id,u.active FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.slug='superadmin'");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user || empty($user['active'])) return false;
        $count = Database::connect()->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='superadmin' AND u.active=1")->fetchColumn();
        return (int) $count <= 1;
    }

    private function makeSlug(string $title, string $table, int $id): string
    {
        $slug = mb_strtolower(trim($title));
        $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $slug) ?: '';
        $slug = trim($slug, '-');
        return $slug !== '' ? $slug : 'item-' . bin2hex(random_bytes(3));
    }

    private function uniqueSlug(string $slug, string $table, int $id): string
    {
        $original = $slug; $counter = 2;
        $stmt = Database::connect()->prepare("SELECT id FROM $table WHERE slug=? AND id<>?");
        while (true) {
            $stmt->execute([$slug, $id]);
            if (!$stmt->fetchColumn()) return $slug;
            $slug = $original . '-' . $counter++;
        }
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time)); return $h * 60 + $m;
    }
}
