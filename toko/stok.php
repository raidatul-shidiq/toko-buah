<?php
/**
 * Stok toko (hanya lihat) untuk Admin.
 * Penambahan/pengurangan stok dilakukan Super Admin (Stok Masuk & Waste).
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (is_super_admin()) {
    redirect('admin/stok.php');
}

$user = require_toko();
$pdo = db();
$idToko = (int) $user['id_toko'];
$toko = current_toko();

$cari   = trim(g('q'));
$filter = g('status');
if (!in_array($filter, ['', 'menipis', 'habis'], true)) {
    $filter = '';
}

$sql = 'SELECT p.*, k.nama_kategori FROM tb_produk p
        LEFT JOIN tb_kategori k ON k.id_kategori = p.id_kategori
        WHERE p.id_toko = ? AND p.aktif = 1 AND p.is_parsel = 0';
$params = [$idToko];
if ($cari !== '') {
    $sql .= ' AND (p.nama_buah LIKE ? OR p.kode_barcode LIKE ?)';
    $like = '%' . $cari . '%';
    $params[] = $like;
    $params[] = $like;
}
if ($filter === 'habis') {
    $sql .= ' AND p.stok <= 0';
} elseif ($filter === 'menipis') {
    $sql .= ' AND p.stok > 0 AND p.stok_minimum > 0 AND p.stok <= p.stok_minimum';
}
$sql .= ' ORDER BY p.nama_buah ASC';
$produkList = q_all($pdo, $sql, $params);

$totalProduk = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND aktif = 1 AND is_parsel = 0', [$idToko]);
$totalMenipis = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND aktif = 1 AND is_parsel = 0 AND stok > 0 AND stok_minimum > 0 AND stok <= stok_minimum', [$idToko]);
$totalHabis = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND aktif = 1 AND is_parsel = 0 AND stok <= 0', [$idToko]);

$pageTitle = 'Stok Barang';
$pageSubtitle = 'Jumlah stok ' . ($toko['nama_toko'] ?? 'toko Anda') . ' (hanya lihat)';
$active = 'stok';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Stok Barang</h1>
        <p>Pantau jumlah stok buah di <?= e($toko['nama_toko'] ?? 'toko Anda') ?>. Penambahan atau koreksi stok hanya dilakukan oleh Super Admin.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('kasir/pos.php')) ?>">🧾 Buka Kasir</a>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Produk Aktif</div>
        <div class="stat-value"><?= $totalProduk ?></div>
        <div class="stat-meta">Tidak termasuk paket parsel</div>
        <div class="stat-ico">🍎</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="stat-label">Stok Menipis</div>
        <div class="stat-value"><?= $totalMenipis ?></div>
        <div class="stat-meta">Sudah di bawah batas minimum</div>
        <div class="stat-ico">⚠️</div>
    </div>
    <div class="stat-card accent-red">
        <div class="stat-label">Stok Habis</div>
        <div class="stat-value"><?= $totalHabis ?></div>
        <div class="stat-meta">Hubungi Super Admin untuk pasokan</div>
        <div class="stat-ico">⛔</div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Daftar Stok</h2>
            <div class="sub"><?= count($produkList) ?> produk ditampilkan</div>
        </div>
        <form method="get" action="<?= e(url('toko/stok.php')) ?>" class="btn-row">
            <input class="input" type="search" name="q" value="<?= e($cari) ?>" placeholder="Cari nama / barcode">
            <select class="input" name="status">
                <option value="">Semua status</option>
                <option value="menipis" <?= $filter === 'menipis' ? 'selected' : '' ?>>Menipis</option>
                <option value="habis" <?= $filter === 'habis' ? 'selected' : '' ?>>Habis</option>
            </select>
            <button class="btn btn-outline" type="submit">Cari</button>
        </form>
    </div>
    <div class="card-body tight">
        <?php if (!$produkList): ?>
            <div class="empty"><span class="empty-ico">📦</span>Tidak ada produk yang cocok.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Produk</th>
                        <th>Barcode</th>
                        <th class="num">Stok</th>
                        <th class="num">Minimum</th>
                        <th>Status</th>
                        <th>Tgl Masuk</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($produkList as $pr):
                        $stok = (float) $pr['stok'];
                        $min  = (float) $pr['stok_minimum'];
                        if ($stok <= 0) {
                            $badge = ['badge-danger', 'Habis'];
                        } elseif ($min > 0 && $stok <= $min) {
                            $badge = ['badge-warning', 'Menipis'];
                        } else {
                            $badge = ['badge-success', 'Aman'];
                        }
                    ?>
                        <tr>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava"><?= emoji_buah($pr['nama_buah']) ?></span>
                                    <div>
                                        <div class="strong"><?= e($pr['nama_buah']) ?></div>
                                        <div class="small muted"><?= e($pr['nama_kategori'] ?: 'Tanpa kategori') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><code><?= e($pr['kode_barcode']) ?></code></td>
                            <td class="num strong"><?= e(fmt_qty($pr['stok'])) ?> <?= e($pr['tipe_satuan']) ?></td>
                            <td class="num muted"><?= $min > 0 ? e(fmt_qty($pr['stok_minimum'])) : '—' ?></td>
                            <td><span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span></td>
                            <td class="small muted"><?= $pr['tanggal_masuk'] ? e(tanggal_id($pr['tanggal_masuk'], false)) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
