<?php

// =====================================================================
// Helper bersama untuk sesi, otorisasi, CSRF, dan pembacaan input.
// Dimuat global dari public/index.php sehingga tersedia di controller
// maupun view tanpa perlu require_once berulang.
// =====================================================================

function ensure_session_started(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function is_admin_session(): bool
{
    return ($_SESSION['login'] ?? false) === true
        && ($_SESSION['role'] ?? '') === 'ADMIN';
}

function is_customer_session(): bool
{
    return ($_SESSION['login'] ?? false) === true
        && ($_SESSION['role'] ?? '') === 'CUSTOMER';
}

/** Gate untuk view admin: arahkan ke halaman login bila bukan admin. */
function require_admin_view(): void
{
    ensure_session_started();
    if (!is_admin_session()) {
        header('Location: /?page=admin-login');
        exit;
    }
}

/** Guard sesi + role admin + method POST untuk aksi tulis admin. */
function require_admin_post(): void
{
    ensure_session_started();
    if (!is_admin_session()) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
    require_post_method();
}

/** Pastikan request memakai method POST, selain itu hentikan dengan 405. */
function require_post_method(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Metode request tidak diizinkan.');
    }
}

/** Cocokkan token CSRF dari form dengan token sesi (konstan-waktu). */
function csrf_token_matches(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && $_SESSION['csrf_token'] !== ''
        && hash_equals($_SESSION['csrf_token'], $token);
}

/** ID user yang sedang login (admin atau customer), null bila tidak ada. */
function current_user_id(): ?int
{
    $id = read_int($_SESSION['id_user'] ?? null);
    return $id !== null && $id > 0 ? $id : null;
}

/** Baca nilai sebagai integer; kembalikan null bila bukan angka yang valid. */
function read_int($value): ?int
{
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $integer = filter_var($value, FILTER_VALIDATE_INT);
    return $integer === false ? null : $integer;
}
