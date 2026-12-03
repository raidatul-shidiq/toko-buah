<?php
/**
 * Halaman lama kategori toko.
 * Sejak v1.1, kategori dikelola Super Admin per toko.
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (!is_super_admin()) {
    flash('error', 'Kategori barang hanya dapat dikelola oleh Super Admin.');
    redirect('toko/dashboard.php');
}

redirect('admin/kategori.php');
