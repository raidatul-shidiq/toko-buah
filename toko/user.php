<?php
/**
 * Halaman lama pengelolaan pengguna toko.
 * Akun Admin dikelola Super Admin melalui menu Data Toko.
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (!is_super_admin()) {
    flash('error', 'Pengelolaan akun hanya dapat dilakukan oleh Super Admin.');
    redirect('toko/dashboard.php');
}

redirect('admin/toko.php');
