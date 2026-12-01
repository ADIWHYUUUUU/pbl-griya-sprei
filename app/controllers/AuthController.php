<?php

require_once __DIR__ . '/../services/RememberMeService.php';

class AuthController
{
    private const LOGIN_MAX_ATTEMPTS = 5;
    private const LOGIN_WINDOW_SECONDS = 900;
    private const LOGIN_BLOCK_SECONDS = 300;

    private $model;
    private $admin;

    public function __construct($connectDatabase = true)
    {
        if ($connectDatabase) {
            global $pdo;

            require_once __DIR__ . '/../config/database.php';
            require_once __DIR__ . '/../models/UserModel.php';
            require_once __DIR__ . '/../models/CartModel.php';

            $this->model = new UserModel($pdo);
        }
        $this->admin = [
            'email' => getenv('ADMIN_EMAIL') ?: '',
            'password_hash' => getenv('ADMIN_PASSWORD_HASH') ?: '',
        ];

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public function login()
    {
        header('Content-Type: application/json; charset=utf-8');

        $submittedEmail = $_POST['email'] ?? '';
        $email = is_string($submittedEmail) ? trim($submittedEmail) : '';
        $password = $_POST['password'] ?? '';

        if ($email === '' || !is_string($password) || $password === '') {
            echo json_encode([
                'success' => false,
                'message' => 'Email dan kata sandi wajib diisi.'
            ]);
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Email atau kata sandi salah.']);
            return;
        }

        global $pdo;
        [$user, $retryAfter] = $this->checkLoginAttempts('customer', $email, function () use ($email, $password) {
            $user = $this->model->findByEmail($email);
            return $user && $user['role'] === 'CUSTOMER' && password_verify($password, $user['password'])
                ? $user
                : null;
        });
        if ($retryAfter > 0) {
            $this->respondLoginBlocked($retryAfter);
            return;
        }

        if (!$user) {
            echo json_encode([
                'success' => false,
                'message' => 'Email atau kata sandi salah.'
            ]);
            return;
        }

        $pendingCart = $_SESSION['pending_cart'] ?? [];
        $pendingCart = is_array($pendingCart) ? $pendingCart : [];
        $sessionCart = $_SESSION['cart'] ?? [];
        $sessionCart = is_array($sessionCart) ? $sessionCart : [];

        $cartModel = new CartModel($pdo);
        $cart = array_replace(
            $cartModel->getCart((int) $user['id_user']),
            $sessionCart,
            $pendingCart
        );
        foreach ($cart as $itemId => $item) {
            if (is_string($itemId) && is_array($item)) {
                $cartModel->saveItem((int) $user['id_user'], $itemId, $item);
            }
        }

        $rememberMe = new RememberMeService($pdo);
        if ($this->rememberMeRequested()) {
            $rememberMe->issue('CUSTOMER', $user);
        } else {
            $rememberMe->clear('CUSTOMER');
        }

        // Simpan session customer
        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['login'] = true;
        $_SESSION['id_user'] = $user['id_user'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['no_hp'] = $user['no_hp'];
        $_SESSION['role'] = 'CUSTOMER';

        $redirect = '/?page=customer-home';
        if ($cart !== []) {
            $_SESSION['cart'] = $cart;
        }
        if ($pendingCart !== []) {
            $_SESSION['cart_message'] = 'Pesanan Anda berhasil ditambahkan ke keranjang.';
            $_SESSION['cart_message_type'] = 'success';
        }
        if ($cart !== []) {
            $redirect = '/?page=customer-cart';
        }

        echo json_encode([
            'success' => true,
            'message' => 'Login berhasil.',
            'role' => 'CUSTOMER',
            'redirect' => $redirect
        ]);

        return;
    }


    private function respondLoginBlocked(int $retryAfter): void
    {
        http_response_code(429);
        header('Retry-After: ' . $retryAfter);
        $minutes = intdiv($retryAfter, 60);
        $seconds = $retryAfter % 60;
        $wait = $minutes > 0 ? "{$minutes} menit" : "{$seconds} detik";
        if ($minutes > 0 && $seconds > 0) {
            $wait .= " {$seconds} detik";
        }
        echo json_encode([
            'success' => false,
            'message' => "Login diblokir sementara karena terlalu banyak percobaan gagal. Coba lagi dalam {$wait}.",
            'retry_after' => $retryAfter
        ]);
    }

    private function checkLoginAttempts(string $role, string $email, callable $authenticate): array
    {
        $key = hash('sha256', strtolower($email));
        $file = fopen(__DIR__ . "/../../storage/{$role}-login-{$key}.json", 'c+b');
        if ($file === false) {
            throw new RuntimeException('Penyimpanan percobaan login tidak tersedia.');
        }

        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Penyimpanan percobaan login tidak dapat dikunci.');
            }

            $contents = stream_get_contents($file);
            if ($contents === false) {
                throw new RuntimeException('Percobaan login tidak dapat dibaca.');
            }
            $state = $contents === '' ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            $attempts = (int) ($state['attempts'] ?? 0);
            $expiresAt = (int) ($state['expires_at'] ?? 0);
            if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
                // Older files used the full login window as the block duration.
                $blockedAt = (int) ($state['blocked_at'] ?? ($expiresAt - self::LOGIN_WINDOW_SECONDS));
                $expiresAt = min($expiresAt, $blockedAt + self::LOGIN_BLOCK_SECONDS);
            }
            $secondsLeft = $expiresAt - time();
            $attempts = $secondsLeft > 0 ? $attempts : 0;

            if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
                return [null, $secondsLeft];
            }

            $user = $authenticate();
            if ($user) {
                if (!ftruncate($file, 0) || !fflush($file)) {
                    throw new RuntimeException('Percobaan login tidak dapat direset.');
                }
                return [$user, 0];
            }

            $attempts++;
            $blocked = $attempts >= self::LOGIN_MAX_ATTEMPTS;
            if ($blocked) {
                $blockedAt = time();
                $expiresAt = $blockedAt + self::LOGIN_BLOCK_SECONDS;
            } elseif ($attempts === 1) {
                $expiresAt = time() + self::LOGIN_WINDOW_SECONDS;
            }
            $state = ['attempts' => $attempts, 'expires_at' => $expiresAt];
            if ($blocked) {
                $state['blocked_at'] = $blockedAt;
            }
            $updated = json_encode($state, JSON_THROW_ON_ERROR);
            if (!rewind($file) || fwrite($file, $updated) !== strlen($updated)
                || !ftruncate($file, strlen($updated)) || !fflush($file)) {
                throw new RuntimeException('Percobaan login tidak dapat disimpan.');
            }
            return [null, $blocked ? self::LOGIN_BLOCK_SECONDS : 0];
        } finally {
            fclose($file);
        }
    }

    public function loginAdmin()
    {
        header('Content-Type: application/json; charset=utf-8');

        $submittedEmail = $_POST['email'] ?? '';
        $email = is_string($submittedEmail) ? trim($submittedEmail) : '';
        $password = $_POST['password'] ?? '';
        if ($email === '' || !is_string($password) || $password === '') {
            echo json_encode(['success' => false, 'message' => 'Email dan kata sandi wajib diisi.']);
            return;
        }

        [$user, $retryAfter] = $this->checkLoginAttempts('admin', $email, function () use ($email, $password) {
            if ($email === $this->admin['email'] && password_verify($password, $this->admin['password_hash'])) {
                return [
                    'nama' => 'Admin',
                    'email' => $email,
                    'password_hash' => $this->admin['password_hash'],
                ];
            }

            $user = $this->model->findByEmail($email);
            return $user && $user['role'] === 'ADMIN' && password_verify($password, $user['password'])
                ? $user
                : null;
        });

        if ($retryAfter > 0) {
            $this->respondLoginBlocked($retryAfter);
            return;
        }
        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'Email atau kata sandi admin salah.']);
            return;
        }

        global $pdo;
        $rememberMe = new RememberMeService($pdo);
        if ($this->rememberMeRequested()) {
            $rememberMe->issue('ADMIN', $user);
        } else {
            $rememberMe->clear('ADMIN');
        }

        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['login'] = true;
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['email'] = $email;
        $_SESSION['role'] = 'ADMIN';
        if (isset($user['id_user'])) {
            $_SESSION['id_user'] = $user['id_user'];
        }

        echo json_encode([
            'success' => true,
            'message' => 'Login admin berhasil.',
            'redirect' => '/?page=admin-dashboard'
        ]);
    }


    public function registerAdmin()
    {
        header('Content-Type: application/json; charset=utf-8');

        $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
        $submittedToken = (string) ($_POST['csrf_token'] ?? '');
        if ($sessionToken === '' || $submittedToken === '' || !hash_equals($sessionToken, $submittedToken)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.']);
            return;
        }

        $hasAdminSession = ($_SESSION['login'] ?? false) === true
            && ($_SESSION['role'] ?? '') === 'ADMIN';
        if (!$hasAdminSession) {
            $adminEmail = trim($_POST['admin_email'] ?? '');
            $adminPassword = $_POST['admin_password'] ?? '';
            $isConfiguredAdmin = $adminEmail === $this->admin['email']
                && password_verify($adminPassword, $this->admin['password_hash']);
            $adminUser = $isConfiguredAdmin ? false : $this->model->findByEmail($adminEmail);
            $isRegisteredAdmin = $adminUser
                && $adminUser['role'] === 'ADMIN'
                && password_verify($adminPassword, $adminUser['password']);

            if (!$isConfiguredAdmin && !$isRegisteredAdmin) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Verifikasi gagal. Masukkan kredensial admin yang sudah aktif.']);
                return;
            }
        }

        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $password = $_POST['password'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';
        if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $noHp === '') {
            echo json_encode(['success' => false, 'message' => 'Nama, email yang valid, dan nomor HP wajib diisi.']);
            return;
        }
        if (strlen($password) < 8) {
            echo json_encode(['success' => false, 'message' => 'Kata sandi admin minimal 8 karakter.']);
            return;
        }
        if ($password !== $konfirmasi) {
            echo json_encode(['success' => false, 'message' => 'Konfirmasi kata sandi tidak sama.']);
            return;
        }
        if ($email === $this->admin['email'] || $this->model->emailExists($email)) {
            echo json_encode(['success' => false, 'message' => 'Email sudah digunakan.']);
            return;
        }

        $adminId = $this->model->createAdmin([
            'nama' => $nama,
            'email' => $email,
            'no_hp' => $noHp,
            'password' => password_hash($password, PASSWORD_DEFAULT)
        ]);

        if (!$hasAdminSession) {
            session_regenerate_id(true);
            $_SESSION = [];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['login'] = true;
            $_SESSION['id_user'] = $adminId;
            $_SESSION['nama'] = $nama;
            $_SESSION['email'] = $email;
            $_SESSION['role'] = 'ADMIN';
        }

        echo json_encode([
            'success' => true,
            'message' => 'Akun admin berhasil didaftarkan.',
            'redirect' => '/?page=admin-dashboard'
        ]);
    }


    public function register()
    {
        header('Content-Type: application/json; charset=utf-8');

        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';
        $no_hp = trim($_POST['no_hp'] ?? '');


        // Nama wajib
        if ($nama === '') {
            echo json_encode([
                'success' => false,
                'message' => 'Nama wajib diisi.'
            ]);
            return;
        }


        // Email valid
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode([
                'success' => false,
                'message' => 'Format email tidak valid.'
            ]);
            return;
        }


        // Email admin tidak boleh dipakai register
        if ($email === $this->admin['email']) {
            echo json_encode([
                'success' => false,
                'message' => 'Email sudah digunakan.'
            ]);
            return;
        }


        // Password minimal 8 karakter
        if (strlen($password) < 8) {
            echo json_encode([
                'success' => false,
                'message' => 'Kata sandi minimal 8 karakter.'
            ]);
            return;
        }


        // Konfirmasi password
        if ($password !== $konfirmasi) {
            echo json_encode([
                'success' => false,
                'message' => 'Konfirmasi password tidak sama.'
            ]);
            return;
        }


        // Nomor HP wajib
        if ($no_hp === '') {
            echo json_encode([
                'success' => false,
                'message' => 'Nomor HP wajib diisi.'
            ]);
            return;
        }


        // Cek email database
        if ($this->model->emailExists($email)) {
            echo json_encode([
                'success' => false,
                'message' => 'Email sudah terdaftar.'
            ]);
            return;
        }


        // Hash password
        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );


        // Simpan customer
        // Role CUSTOMER sudah ditentukan di UserModel
        $idUser = $this->model->createUser([
            'nama' => $nama,
            'email' => $email,
            'password' => $passwordHash,
            'no_hp' => $no_hp
        ]);


        echo json_encode([
            'success' => true,
            'message' => 'Registrasi berhasil. Silakan login.',
            'id_user' => $idUser
        ]);

        return;
    }

    // =========================================
    // LOGOUT
    // =========================================
    public function logoutCustomer()
    {
        $this->logoutRole('CUSTOMER', '/?page=customer-home');
    }

    public function logoutAdmin()
    {
        $this->logoutRole('ADMIN', '/?page=admin-login');
    }

    private function logoutRole($role, $redirect)
    {
        if (($_SESSION['login'] ?? false) !== true || ($_SESSION['role'] ?? '') !== $role) {
            header('Location: ' . $redirect);
            exit;
        }

        if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            echo 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
            return;
        }

        $rememberCookie = RememberMeService::cookieName($role);
        if (isset($_COOKIE[$rememberCookie])) {
            global $pdo;
            if (!isset($pdo)) {
                require_once __DIR__ . '/../config/database.php';
            }
            (new RememberMeService($pdo))->clear($role);
        }

        if ($role === 'CUSTOMER') {
            $anonymousSession = array_intersect_key($_SESSION, ['pending_cart' => true]);
            session_regenerate_id(true);
            $_SESSION = $anonymousSession;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['logout_notice'] = true;
        } else {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $cookie = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
            }
            session_destroy();
        }

        header('Location: ' . $redirect);
        exit;
    }

    private function rememberMeRequested(): bool
    {
        $value = $_POST['remember'] ?? null;
        return is_string($value) && in_array($value, ['1', 'on'], true);
    }
}
