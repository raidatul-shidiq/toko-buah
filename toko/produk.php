<?php
/**
 * Halaman lama input produk toko.
 * Sejak v1.1, input barang hanya dilakukan Super Admin dan WAJIB memilih toko.
 * Kasir tidak dapat menginput barang.
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (!is_super_admin()) {
    flash('error', 'Input barang hanya dapat dilakukan oleh Super Admin. Hubungi Super Admin untuk menambah barang.');
    redirect('toko/dashboard.php');
}

redirect('admin/produk.php');
