<?php
/**
 * Halaman lama waste toko.
 * Sekarang pencatatan waste (pengurang stok) hanya dilakukan Super Admin.
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (!is_super_admin()) {
    flash('error', 'Pencatatan waste hanya dapat dilakukan oleh Super Admin.');
    redirect('toko/dashboard.php');
}

redirect('admin/waste.php');
