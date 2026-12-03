<?php
/**
 * Partial: pemilih toko untuk halaman Super Admin.
 * Variabel yang harus tersedia:
 * - $tokoList    : hasil toko_picker_list($pdo)
 * - $pickerBase  : URL tujuan, mis. 'admin/produk.php'
 * - $pickerTitle : judul halaman
 * - $pickerDesc  : deskripsi singkat
 * - $pickerCta   : teks tombol pada kartu toko
 * - $pageTitle, $pageSubtitle, $active
 */
$pickerTitle = $pickerTitle ?? 'Pilih Toko';
$pickerDesc  = $pickerDesc ?? 'Pilih toko terlebih dahulu.';
$pickerCta   = $pickerCta ?? 'Pilih toko ini';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
    <div>
        <h1><?= e($pickerTitle) ?></h1>
        <p><?= e($pickerDesc) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/dashboard.php')) ?>">← Dashboard Pusat</a>
        <a class="btn btn-primary" href="<?= e(url('admin/toko.php?aksi=tambah')) ?>">＋ Tambah Toko</a>
    </div>
</div>

<div class="retur-note">
    <span class="rn-ico">🏪</span>
    <div><b>Pilih toko dulu.</b> Seluruh data barang, stok, dan harga akan disimpan khusus untuk toko yang Anda pilih.</div>
</div>

<?php if (!$tokoList): ?>
    <div class="card">
        <div class="card-body">
            <div class="empty">
                <span class="empty-ico">🏪</span>
                Belum ada toko terdaftar.<br>
                <a class="btn btn-primary btn-sm mt-2" href="<?= e(url('admin/toko.php?aksi=tambah')) ?>">Tambah toko pertama</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="toko-picker">
        <?php foreach ($tokoList as $t): ?>
            <a class="toko-pick-card" href="<?= e(url($pickerBase . '?toko=' . (int) $t['id_toko'])) ?>">
                <div class="toko-pick-head">
                    <img class="toko-pick-logo" src="<?= e(url('assets/img/logo.png')) ?>" alt="">
                    <div>
                        <div class="toko-pick-name"><?= e($t['nama_toko']) ?></div>
                        <div class="toko-pick-meta">
                            <?= $t['status'] === 'aktif' ? '● Aktif' : '○ Nonaktif' ?>
                            <?= $t['alamat'] ? ' · ' . e($t['alamat']) : '' ?>
                        </div>
                    </div>
                </div>
                <div class="toko-pick-stats">
                    <span><b><?= (int) $t['jumlah_produk'] ?></b> produk</span>
                    <span><b><?= (int) $t['jumlah_user'] ?></b> pengguna</span>
                    <span>Omzet bulan ini <b><?= e(rupiah($t['omzet_bulan'])) ?></b></span>
                </div>
                <span class="toko-pick-go"><?= e($pickerCta) ?> →</span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
