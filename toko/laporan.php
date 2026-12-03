<?php
/**
 * Halaman lama laporan toko.
 * Laporan penjualan sekarang hanya tersedia untuk Super Admin (admin/penjualan.php).
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (!is_super_admin()) {
    flash('error', 'Laporan penjualan hanya dapat diakses oleh Super Admin.');
    redirect('toko/dashboard.php');
}

redirect('admin/penjualan.php');
