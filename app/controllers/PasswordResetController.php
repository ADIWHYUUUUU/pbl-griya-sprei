<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/PasswordResetService.php';

class PasswordResetController
{
    private $service;
    private $prefix;

    public function __construct(bool $isAdmin = false)
    {
        global $pdo;
        $this->prefix = $isAdmin ? 'admin' : 'customer';
        $this->service = new PasswordResetService($pdo, $isAdmin ? 'ADMIN' : 'CUSTOMER');
    }

    public function requestCode()
    {
        if (!$this->csrfValid()) {
            $this->respond(['success' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman.'], 403);
            return;
        }
        $email = trim($this->post('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond(['success' => false, 'message' => 'Masukkan email yang valid.'], 422);
            return;
        }
        $flow = bin2hex(random_bytes(32));
        $userId = $this->service->requestCode($email, $this->ip(), $flow);
        $_SESSION['password_reset_user_id'] = $userId;
        $_SESSION['password_reset_flow'] = $flow;
        $this->startResendCooldown();
        unset($_SESSION['password_reset_grant']);
        $this->respond([
            'success' => true,
            'message' => 'Jika email terdaftar, kode verifikasi akan dikirim.',
            'redirect' => "/?page={$this->prefix}-password-otp",
        ]);
    }

    public function resendCode()
    {
        if (!$this->csrfValid() || !$this->hasFlow()) {
            $this->respond(['success' => false, 'message' => 'Sesi verifikasi berakhir. Silakan mulai kembali.'], 403);
            return;
        }
        $this->service->resendCode(
            (int) $_SESSION['password_reset_user_id'],
            $this->ip(),
            $_SESSION['password_reset_flow']
        );
        $this->startResendCooldown();
        $this->respond([
            'success' => true,
            'message' => 'Jika email terdaftar, kode verifikasi akan dikirim.',
            'retry_after' => PasswordResetService::RESEND_COOLDOWN_SECONDS,
        ]);
    }

    public function verifyCode()
    {
        if (!$this->csrfValid() || !$this->hasFlow()) {
            $this->respond(['success' => false, 'message' => 'Sesi verifikasi berakhir. Silakan mulai kembali.'], 403);
            return;
        }
        $grant = $this->service->verifyCode(
            (int) $_SESSION['password_reset_user_id'],
            $_SESSION['password_reset_flow'],
            $this->post('otp')
        );
        if ($grant === null) {
            $this->respond(['success' => false, 'message' => 'Kode verifikasi tidak valid atau kedaluwarsa.']);
            return;
        }
        $_SESSION['password_reset_grant'] = $grant;
        $this->respond(['success' => true, 'redirect' => "/?page={$this->prefix}-password-reset"]);
    }

    public function savePassword()
    {
        if (!$this->csrfValid()) {
            $this->respond(['success' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman.'], 403);
            return;
        }
        $password = $this->post('password');
        if (strlen($password) < 8) {
            $this->respond(['success' => false, 'message' => 'Kata sandi minimal 8 karakter.'], 422);
            return;
        }
        if ($password !== $this->post('konfirmasi_password')) {
            $this->respond(['success' => false, 'message' => 'Konfirmasi kata sandi tidak sama.'], 422);
            return;
        }
        $saved = $this->service->updatePassword(
            (int) ($_SESSION['password_reset_user_id'] ?? 0),
            $_SESSION['password_reset_grant'] ?? '',
            password_hash($password, PASSWORD_DEFAULT)
        );
        if (!$saved) {
            $this->clearFlow();
            $this->respond([
                'success' => false,
                'message' => 'Izin reset berakhir atau tidak valid. Silakan minta kode baru.',
                'redirect' => "/?page={$this->prefix}-password-forgot",
            ], 403);
            return;
        }
        $this->clearFlow();
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $message = 'Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.';
        if ($this->prefix === 'admin') {
            $_SESSION['admin_password_reset_message'] = $message;
        } else {
            $_SESSION['cart_message'] = $message;
            $_SESSION['cart_message_type'] = 'success';
        }
        $this->respond(['success' => true, 'redirect' => "/?page={$this->prefix}-login"]);
    }

    public function canVerify()
    {
        return $this->hasFlow();
    }

    public function canReset()
    {
        return $this->hasFlow() && $this->service->hasValidGrant(
            (int) $_SESSION['password_reset_user_id'],
            $_SESSION['password_reset_grant'] ?? ''
        );
    }

    private function hasFlow()
    {
        return isset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_flow'])
            && is_string($_SESSION['password_reset_flow'])
            && preg_match('/^[a-f0-9]{64}$/D', $_SESSION['password_reset_flow']) === 1;
    }

    private function csrfValid()
    {
        return csrf_token_matches();
    }

    private function post($name)
    {
        return isset($_POST[$name]) && is_string($_POST[$name]) ? $_POST[$name] : '';
    }

    private function ip()
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    private function clearFlow()
    {
        unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_flow'], $_SESSION['password_reset_grant'], $_SESSION['password_reset_resend_at']);
    }

    private function startResendCooldown(): void
    {
        $_SESSION['password_reset_resend_at'] = time() + PasswordResetService::RESEND_COOLDOWN_SECONDS;
    }

    private function respond($data, $status = 200)
    {
        http_response_code($status);
        echo json_encode($data);
    }
}
