<?php

class RememberMeService
{
    private const LIFETIME_SECONDS = 604800;
    private const TABLE = 'public.remember_me_tokens';

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public static function cookieName(string $role): string
    {
        if (!in_array($role, ['CUSTOMER', 'ADMIN'], true)) {
            throw new InvalidArgumentException('Role sesi tidak valid.');
        }

        return 'GRIYASPREI_REMEMBER_' . $role;
    }

    public function issue(string $role, array $account): void
    {
        $cookieName = self::cookieName($role);
        $idUser = isset($account['id_user']) ? (int) $account['id_user'] : null;
        $email = $account['email'] ?? null;
        $name = $account['nama'] ?? null;
        $passwordHash = $account['password'] ?? $account['password_hash'] ?? null;

        if (
            ($role === 'CUSTOMER' && (!$idUser || $idUser < 1))
            || ($idUser === null && $role !== 'ADMIN')
            || !is_string($email) || $email === ''
            || !is_string($name) || $name === ''
            || !is_string($passwordHash) || $passwordHash === ''
        ) {
            throw new UnexpectedValueException('Data akun tidak lengkap untuk mengingat sesi.');
        }

        $this->clear($role);
        $this->pdo->exec(
            'DELETE FROM ' . self::TABLE . ' WHERE expires_at <= CURRENT_TIMESTAMP'
        );

        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $expiresAt = time() + self::LIFETIME_SECONDS;
        $statement = $this->pdo->prepare(
            'INSERT INTO ' . self::TABLE . ' (
                id_user,
                role,
                account_email,
                account_name,
                selector,
                validator_hash,
                credential_fingerprint,
                expires_at
            ) VALUES (
                :id_user,
                CAST(:role AS public.role_user),
                :account_email,
                :account_name,
                :selector,
                :validator_hash,
                :credential_fingerprint,
                :expires_at
            )'
        );
        $statement->execute([
            ':id_user' => $idUser,
            ':role' => $role,
            ':account_email' => $email,
            ':account_name' => $name,
            ':selector' => $selector,
            ':validator_hash' => hash('sha256', $validator),
            ':credential_fingerprint' => hash('sha256', $passwordHash),
            ':expires_at' => gmdate('Y-m-d H:i:sP', $expiresAt),
        ]);

        $this->setCookie($cookieName, $selector . ':' . $validator, $expiresAt);
    }

    public function clear(string $role): void
    {
        $cookieName = self::cookieName($role);
        $cookieValue = $_COOKIE[$cookieName] ?? null;

        if (is_string($cookieValue) && preg_match('/^([a-f0-9]{32}):[a-f0-9]{64}$/D', $cookieValue, $matches)) {
            $statement = $this->pdo->prepare(
                'DELETE FROM ' . self::TABLE . '
                 WHERE selector = :selector AND role = CAST(:role AS public.role_user)'
            );
            $statement->execute([
                ':selector' => $matches[1],
                ':role' => $role,
            ]);
        }

        $this->expireCookie($cookieName);
    }

    public function restore(string $role): bool
    {
        $cookieName = self::cookieName($role);
        $cookieValue = $_COOKIE[$cookieName] ?? null;
        if (!is_string($cookieValue) || $cookieValue === '') {
            return false;
        }
        if (!preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D', $cookieValue, $matches)) {
            $this->expireCookie($cookieName);
            return false;
        }

        [$selector, $validator] = [$matches[1], $matches[2]];
        $statement = $this->pdo->prepare(
            'SELECT id_token, id_user, account_email, account_name,
                    validator_hash, credential_fingerprint, expires_at
             FROM ' . self::TABLE . '
             WHERE selector = :selector
               AND role = CAST(:role AS public.role_user)
               AND expires_at > CURRENT_TIMESTAMP'
        );
        $statement->execute([
            ':selector' => $selector,
            ':role' => $role,
        ]);
        $token = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$token) {
            $this->deleteBySelector($selector, $role);
            $this->expireCookie($cookieName);
            return false;
        }

        $expiresAt = strtotime((string) $token['expires_at']);
        if (
            $expiresAt === false
            || $expiresAt <= time()
            || !hash_equals((string) $token['validator_hash'], hash('sha256', $validator))
        ) {
            $this->deleteBySelector($selector, $role);
            $this->expireCookie($cookieName);
            return false;
        }

        $account = $this->resolveAccount($token, $role);
        if ($account === null) {
            $this->deleteBySelector($selector, $role);
            $this->expireCookie($cookieName);
            return false;
        }

        $nextValidator = bin2hex(random_bytes(32));
        $rotate = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . '
             SET validator_hash = :next_hash, last_used_at = CURRENT_TIMESTAMP
             WHERE id_token = :id_token
               AND validator_hash = :current_hash
               AND expires_at > CURRENT_TIMESTAMP'
        );
        $rotate->execute([
            ':next_hash' => hash('sha256', $nextValidator),
            ':id_token' => $token['id_token'],
            ':current_hash' => $token['validator_hash'],
        ]);
        if ($rotate->rowCount() !== 1) {
            $this->expireCookie($cookieName);
            return false;
        }

        $this->setCookie($cookieName, $selector . ':' . $nextValidator, $expiresAt);
        $sessionData = array_intersect_key($_SESSION, array_flip([
            'cart',
            'pending_cart',
            'cart_message',
            'cart_message_type',
        ]));
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Sesi tidak dapat diperbarui saat login otomatis.');
        }
        $_SESSION = $sessionData;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['login'] = true;
        $_SESSION['nama'] = $account['nama'];
        $_SESSION['email'] = $account['email'];
        $_SESSION['role'] = $role;
        if ($account['id_user'] !== null) {
            $_SESSION['id_user'] = $account['id_user'];
        }
        if ($role === 'CUSTOMER') {
            $_SESSION['no_hp'] = $account['no_hp'];
        }

        return true;
    }

    private function resolveAccount(array $token, string $role): ?array
    {
        if ($token['id_user'] !== null) {
            $statement = $this->pdo->prepare(
                'SELECT id_user, nama, email, no_hp, role::text AS role, password
                 FROM public."user"
                 WHERE id_user = :id_user'
            );
            $statement->execute([':id_user' => $token['id_user']]);
            $account = $statement->fetch(PDO::FETCH_ASSOC);
            if (
                !$account
                || $account['role'] !== $role
                || !hash_equals(
                    (string) $token['credential_fingerprint'],
                    hash('sha256', (string) $account['password'])
                )
            ) {
                return null;
            }

            return $account;
        }

        $adminEmail = getenv('ADMIN_EMAIL') ?: '';
        $adminPasswordHash = getenv('ADMIN_PASSWORD_HASH') ?: '';
        if (
            $role !== 'ADMIN'
            || $adminEmail === ''
            || $adminPasswordHash === ''
            || !hash_equals((string) $token['account_email'], $adminEmail)
            || !hash_equals(
                (string) $token['credential_fingerprint'],
                hash('sha256', $adminPasswordHash)
            )
        ) {
            return null;
        }

        return [
            'id_user' => null,
            'nama' => (string) $token['account_name'],
            'email' => $adminEmail,
        ];
    }

    private function deleteBySelector(string $selector, string $role): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM ' . self::TABLE . '
             WHERE selector = :selector AND role = CAST(:role AS public.role_user)'
        );
        $statement->execute([
            ':selector' => $selector,
            ':role' => $role,
        ]);
    }

    private function setCookie(string $name, string $value, int $expiresAt): void
    {
        if (!setcookie($name, $value, [
            'expires' => $expiresAt,
            'path' => '/',
            'secure' => $this->requestIsSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ])) {
            throw new RuntimeException('Cookie login persisten tidak dapat disimpan.');
        }
        $_COOKIE[$name] = $value;
    }

    private function expireCookie(string $name): void
    {
        if (!setcookie($name, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $this->requestIsSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ])) {
            throw new RuntimeException('Cookie login persisten tidak dapat dihapus.');
        }
        unset($_COOKIE[$name]);
    }

    private function requestIsSecure(): bool
    {
        $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
        $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));

        return ($https !== '' && $https !== 'off' && $https !== '0')
            || $forwardedProto === 'https';
    }
}
