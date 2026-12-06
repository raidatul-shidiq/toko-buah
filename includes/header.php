<?php
/**
 * Layout header + sidebar.
 * Variabel opsional: $pageTitle, $pageSubtitle, $active, $bodyClass
 */
$layoutUser = current_user();
if (!$layoutUser) {
    redirect('login.php');
}
$pageTitle    = $pageTitle ?? APP_NAME;
$pageSubtitle = $pageSubtitle ?? '';
$active       = $active ?? '';
$bodyClass    = $bodyClass ?? '';
$isSuper      = $layoutUser['role'] === 'super_admin';
$namaToko     = $layoutUser['nama_toko'] ?? ($isSuper ? 'Pusat Kendali' : 'Toko');
$initial      = strtoupper(substr($layoutUser['nama'] !== '' ? $layoutUser['nama'] : 'U', 0, 1));

// Jumlah permintaan retur yang masih menunggu persetujuan (untuk badge sidebar).
$pendingRetur = 0;
try {
    if ($isSuper) {
        $pendingRetur = (int) q_val(db(), "SELECT COUNT(*) FROM tb_retur WHERE status = 'menunggu'");
    } elseif (!empty($layoutUser['id_toko'])) {
        $pendingRetur = (int) q_val(db(), "SELECT COUNT(*) FROM tb_retur WHERE status = 'menunggu' AND id_toko = ?", [(int) $layoutUser['id_toko']]);
    }
} catch (Throwable $ex) {
    // Tabel retur belum ada (instalasi lama) — badge cukup diabaikan.
}

$storeNav = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => '🏠', 'url' => 'toko/dashboard.php', 'roles' => ['admin']],
    ['key' => 'pos',       'label' => 'Kasir (POS)', 'icon' => '🧾', 'url' => 'kasir/pos.php',  'roles' => ['admin']],
    ['key' => 'stok',      'label' => 'Stok Barang', 'icon' => '📦', 'url' => 'toko/stok.php', 'roles' => ['admin']],
    ['key' => 'retur',     'label' => 'Retur / Koreksi', 'icon' => '↩️', 'url' => 'kasir/retur.php', 'roles' => ['admin'], 'badge' => $pendingRetur],
    ['key' => 'pengaturan','label' => 'Akun Saya', 'icon' => '🔐', 'url' => 'toko/pengaturan.php', 'roles' => ['admin']],
];

$adminNav = [
    ['key' => 'dashboard', 'label' => 'Dashboard Pusat', 'icon' => '📈', 'url' => 'admin/dashboard.php', 'roles' => ['super_admin']],
    ['key' => 'toko',      'label' => 'Data Toko', 'icon' => '🏪', 'url' => 'admin/toko.php', 'roles' => ['super_admin']],
    ['key' => 'barang',    'label' => 'Input Barang', 'icon' => '🍎', 'url' => 'admin/produk.php', 'roles' => ['super_admin']],
    ['key' => 'stok',      'label' => 'Stok Masuk', 'icon' => '📥', 'url' => 'admin/stok.php', 'roles' => ['super_admin']],
    ['key' => 'waste',     'label' => 'Waste / Sortir', 'icon' => '🗑️', 'url' => 'admin/waste.php', 'roles' => ['super_admin']],
    ['key' => 'kategori',  'label' => 'Kategori', 'icon' => '🏷️', 'url' => 'admin/kategori.php', 'roles' => ['super_admin']],
    ['key' => 'parsel',    'label' => 'Paket Parsel', 'icon' => '🎁', 'url' => 'admin/parsel.php', 'roles' => ['super_admin']],
    ['key' => 'penjualan', 'label' => 'Total Penjualan', 'icon' => '💰', 'url' => 'admin/penjualan.php', 'roles' => ['super_admin']],
    ['key' => 'retur',     'label' => 'Persetujuan Retur', 'icon' => '↩️', 'url' => 'admin/retur.php', 'roles' => ['super_admin'], 'badge' => $pendingRetur],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#14532d">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('assets/img/logo.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(url('assets/img/logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= (int) (@filemtime(APP_ROOT . '/assets/css/app.css') ?: 1) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="sidebar-brand" href="<?= e(url($isSuper ? 'admin/dashboard.php' : 'toko/dashboard.php')) ?>">
            <img class="brand-logo" src="<?= e(url('assets/img/logo.png')) ?>" alt="Logo Aneka Buah dan Juice Salwa">
            <span>
                <span class="brand-name"><?= e(APP_NAME) ?></span>
                <span class="brand-sub">Aneka Buah Salwa</span>
            </span>
        </a>

        <div class="sidebar-store">
            <?= $isSuper ? '🏪' : '📍' ?>
            <b><?= e($namaToko) ?></b>
            <?= $isSuper ? 'Super Admin' : 'Admin (Kasir)' ?>
        </div>

        <nav class="sidebar-nav">
            <?php if ($isSuper): ?>
                <div class="nav-label">Administrasi Pusat</div>
                <?php foreach ($adminNav as $item): ?>
                    <a class="nav-item <?= $active === $item['key'] ? 'active' : '' ?>" href="<?= e(url($item['url'])) ?>">
                        <span class="nav-ico"><?= $item['icon'] ?></span> <?= e($item['label']) ?>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="nav-badge"><?= (int) $item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="nav-label">Admin · Kasir</div>
                <?php foreach ($storeNav as $item): ?>
                    <?php if (!in_array($layoutUser['role'], $item['roles'], true)) continue; ?>
                    <a class="nav-item <?= $active === $item['key'] ? 'active' : '' ?>" href="<?= e(url($item['url'])) ?>">
                        <span class="nav-ico"><?= $item['icon'] ?></span> <?= e($item['label']) ?>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="nav-badge"><?= (int) $item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <div class="nav-note">
                    🍎 Barang &amp; stok diatur Super Admin. Ada kesalahan transaksi? Ajukan retur ke Super Admin.
                </div>
            <?php endif; ?>
        </nav>

        <div class="sidebar-foot">
            <div>v1.1 · <?= date('Y') ?></div>
            <div>Aneka Buah dan Juice Salwa 🍊</div>
        </div>
    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <div class="app-body">
        <header class="topbar">
            <button class="topbar-toggle" id="sidebarToggle" type="button" aria-label="Buka menu">☰</button>
            <div>
                <div class="topbar-title"><?= e($pageTitle) ?></div>
                <div class="topbar-sub"><?= e($pageSubtitle !== '' ? $pageSubtitle : date('l, j F Y')) ?></div>
            </div>
            <div class="topbar-user">
                <div class="user-chip">
                    <div class="avatar"><?= e($initial) ?></div>
                    <div>
                        <div class="user-name"><?= e($layoutUser['nama']) ?></div>
                        <div class="user-role"><?= e(role_label($layoutUser['role'])) ?></div>
                    </div>
                </div>
                <a class="logout-link" href="<?= e(url('logout.php')) ?>" data-confirm="Keluar dari aplikasi?">
                    ⏻ <span>Keluar</span>
                </a>
            </div>
        </header>

        <main class="content">
            <?= render_flash() ?>
