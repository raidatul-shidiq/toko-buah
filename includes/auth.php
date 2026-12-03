<?php

/**
 * Helper autentikasi & otorisasi berbasis session.
 */

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_super_admin(): bool
{
    return (current_user()['role'] ?? '') === 'super_admin';
}

function user_toko_id(): ?int
{
    $user = current_user();
    return isset($user['id_toko']) && $user['id_toko'] !== null ? (int) $user['id_toko'] : null;
}

/**
 * Coba login. Mengembalikan pesan error, atau null jika berhasil.
 */
function attempt_login(string $username, string $password): ?string
{
    $stmt = db()->prepare(
        'SELECT u.*, t.nama_toko, t.status AS status_toko
         FROM tb_user u
         LEFT JOIN tb_toko t ON t.id_toko = u.id_toko
         WHERE u.username = ? LIMIT 1'
    );
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        return 'Username atau password salah.';
    }
    if ($user['status'] !== 'aktif') {
        return 'Akun Anda sedang nonaktif. Hubungi admin.';
    }
    if ($user['role'] !== 'super_admin') {
        if (empty($user['id_toko'])) {
            return 'Akun Admin belum terhubung dengan toko. Hubungi Super Admin.';
        }
        if (($user['status_toko'] ?? '') !== 'aktif') {
            return 'Toko Anda sedang nonaktif. Hubungi Super Admin.';
        }
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id_user'   => (int) $user['id_user'],
        'id_toko'   => $user['id_toko'] !== null ? (int) $user['id_toko'] : null,
        'nama'      => $user['nama'],
        'username'  => $user['username'],
        'role'      => $user['role'],
        'nama_toko' => $user['nama_toko'] ?? null,
    ];
    return null;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Silakan login terlebih dahulu.'];
        redirect('login.php');
    }
    return $user;
}

/**
 * Wajib login dan memiliki salah satu role.
 */
function require_role(array $roles): array
{
    $user = require_login();
    // Sesi lama dengan role yang sudah tidak ada (admin_toko / kasir / toko): paksa login ulang.
    if (!in_array($user['role'], ['super_admin', 'admin'], true)) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['type' => 'warning', 'message' => 'Sesi tidak valid. Silakan login ulang.'];
        redirect('login.php');
    }
    if (!in_array($user['role'], $roles, true)) {
        flash('error', 'Anda tidak memiliki akses ke halaman tersebut.');
        redirect($user['role'] === 'super_admin' ? 'admin/dashboard.php' : 'toko/dashboard.php');
    }
    return $user;
}

/**
 * Wajib login sebagai Admin (kasir toko).
 */
function require_toko(): array
{
    $user = require_role(['admin']);
    if (empty($user['id_toko'])) {
        // Keluarkan sesi dulu agar login.php tidak mengalihkan balik (loop).
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['type' => 'error', 'message' => 'Akun Anda belum terhubung dengan toko. Hubungi Super Admin.'];
        redirect('login.php');
    }
    return $user;
}

function require_super_admin(): array
{
    return require_role(['super_admin']);
}

/**
 * Ambil data toko dari database (di-cache per request).
 */
function current_toko(): ?array
{
    static $cache = null;
    $id = user_toko_id();
    if ($id === null) {
        return null;
    }
    if ($cache === null) {
        $stmt = db()->prepare('SELECT * FROM tb_toko WHERE id_toko = ? LIMIT 1');
        $stmt->execute([$id]);
        $cache = $stmt->fetch() ?: null;
    }
    return $cache;
}

/**
 * Sinkronkan nama toko di session setelah pengaturan diubah.
 */
function refresh_session_toko(): void
{
    $id = user_toko_id();
    if ($id === null) {
        return;
    }
    $stmt = db()->prepare('SELECT nama_toko FROM tb_toko WHERE id_toko = ? LIMIT 1');
    $stmt->execute([$id]);
    $nama = $stmt->fetchColumn();
    if ($nama !== false && isset($_SESSION['user'])) {
        $_SESSION['user']['nama_toko'] = $nama;
    }
}
