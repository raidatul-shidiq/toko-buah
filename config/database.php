<?php

/**
 * Koneksi database menggunakan PDO (singleton).
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        migrate_two_roles_schema($pdo);
    }
    return $pdo;
}

/**
 * Migrasi otomatis (non-destruktif): memastikan hanya ada 2 role,
 * yaitu super_admin dan admin. Role lama (admin_toko, kasir, toko) diubah
 * menjadi admin. Tidak ada akun maupun transaksi yang dihapus.
 */
function migrate_two_roles_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    try {
        if (!$pdo->query("SHOW TABLES LIKE 'tb_user'")->fetchColumn()) {
            return;
        }

        $col = $pdo->query("SHOW COLUMNS FROM tb_user LIKE 'role'")->fetch(PDO::FETCH_ASSOC);
        $type = strtolower((string) ($col['Type'] ?? ''));
        if ($type === "enum('super_admin','admin')") {
            return; // sudah final
        }

        // 1. Perluas ENUM sementara supaya semua nilai lama tetap valid.
        $pdo->exec("ALTER TABLE tb_user MODIFY COLUMN role ENUM('super_admin','admin_toko','kasir','toko','admin') NOT NULL DEFAULT 'admin'");
        // 2. Semua role non-super-admin menjadi admin.
        $pdo->exec("UPDATE tb_user SET role = 'admin' WHERE role IN ('admin_toko','kasir','toko')");
        // 3. Persempit ENUM menjadi 2 role.
        $pdo->exec("ALTER TABLE tb_user MODIFY COLUMN role ENUM('super_admin','admin') NOT NULL DEFAULT 'admin'");
    } catch (Throwable $e) {
        // Jangan hentikan aplikasi bila ada kendala permission DDL.
    }
}

/**
 * Koneksi ke server MySQL tanpa memilih database (untuk installer).
 */
function db_server(): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}
