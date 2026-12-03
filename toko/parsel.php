<?php
/**
 * Halaman lama paket parsel toko.
 * Sejak v1.1, paket parsel dikelola Super Admin per toko.
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (!is_super_admin()) {
    flash('error', 'Paket parsel hanya dapat dikelola oleh Super Admin.');
    redirect('toko/dashboard.php');
}

redirect('admin/parsel.php');
