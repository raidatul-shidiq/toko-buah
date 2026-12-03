<?php
require_once __DIR__ . '/../config/config.php';
$user = require_toko();
$pdo = db();
$idToko = (int) $user['id_toko'];
$toko = current_toko();

$omzetHariKotor = (float) q_val($pdo, 'SELECT COALESCE(SUM(total_bayar),0) FROM tb_penjualan WHERE id_toko = ? AND DATE(tanggal_transaksi) = CURDATE()', [$idToko]);
$returHariIni  = (float) q_val($pdo, "SELECT COALESCE(SUM(nominal),0) FROM tb_retur WHERE id_toko = ? AND status = 'disetujui' AND DATE(COALESCE(diproses_at, created_at)) = CURDATE()", [$idToko]);
$omzetHariIni  = max(0, $omzetHariKotor - $returHariIni);
$returPending  = (int) q_val($pdo, "SELECT COUNT(*) FROM tb_retur WHERE id_toko = ? AND status = 'menunggu'", [$idToko]);
$trxHariIni   = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_penjualan WHERE id_toko = ? AND DATE(tanggal_transaksi) = CURDATE()', [$idToko]);
$itemHariIni  = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_detail_penjualan d JOIN tb_penjualan p ON p.id_penjualan = d.id_penjualan WHERE p.id_toko = ? AND DATE(p.tanggal_transaksi) = CURDATE()', [$idToko]);
$totalProduk  = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND aktif = 1', [$idToko]);
$stokMenipis  = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND aktif = 1 AND is_parsel = 0 AND stok_minimum > 0 AND stok <= stok_minimum', [$idToko]);

$stokRendah = q_all($pdo,
    'SELECT p.*, k.nama_kategori FROM tb_produk p
     LEFT JOIN tb_kategori k ON k.id_kategori = p.id_kategori
     WHERE p.id_toko = ? AND p.aktif = 1 AND p.is_parsel = 0 AND p.stok_minimum > 0 AND p.stok <= p.stok_minimum
     ORDER BY (p.stok - p.stok_minimum) ASC, p.nama_buah ASC LIMIT 6',
    [$idToko]
);
$stokLama = q_all($pdo,
    'SELECT p.*, DATEDIFF(CURDATE(), p.tanggal_masuk) AS umur_hari
     FROM tb_produk p
     WHERE p.id_toko = ? AND p.aktif = 1 AND p.is_parsel = 0 AND p.stok > 0
       AND p.tanggal_masuk IS NOT NULL AND p.tanggal_masuk <= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
     ORDER BY p.tanggal_masuk ASC LIMIT 6',
    [$idToko]
);
$transaksi = q_all($pdo,
    'SELECT p.*, u.nama AS kasir FROM tb_penjualan p JOIN tb_user u ON u.id_user = p.id_kasir
     WHERE p.id_toko = ? ORDER BY p.tanggal_transaksi DESC, p.id_penjualan DESC LIMIT 7',
    [$idToko]
);
$terlaris = q_all($pdo,
    'SELECT d.nama_produk, d.tipe_satuan, SUM(d.jumlah) AS total_qty, SUM(d.subtotal) AS total_omzet
     FROM tb_detail_penjualan d
     JOIN tb_penjualan p ON p.id_penjualan = d.id_penjualan
     WHERE p.id_toko = ? AND DATE_FORMAT(p.tanggal_transaksi, "%Y-%m") = DATE_FORMAT(CURDATE(), "%Y-%m")
     GROUP BY d.id_produk, d.nama_produk, d.tipe_satuan
     ORDER BY total_omzet DESC LIMIT 5',
    [$idToko]
);

$pageTitle = 'Dashboard';
$pageSubtitle = 'Ringkasan operasional hari ini';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Halo, <?= e(explode(' ', $user['nama'])[0]) ?> 👋</h1>
        <p>Berikut ringkasan <?= e($toko['nama_toko'] ?? 'toko Anda') ?> hari ini, <?= e(tanggal_id(date('Y-m-d H:i:s'))) ?>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('toko/stok.php')) ?>">📦 Stok</a>
        <a class="btn btn-outline" href="<?= e(url('kasir/retur.php')) ?>">↩️ Retur</a>
        <a class="btn btn-primary" href="<?= e(url('kasir/pos.php')) ?>">🧾 Buka Kasir</a>
    </div>
</div>

<?php if ($returPending > 0): ?>
    <div class="retur-note">
        <span class="rn-ico">⏳</span>
        <div><b><?= $returPending ?> pengajuan retur</b> Anda masih menunggu persetujuan Super Admin. <a href="<?= e(url('kasir/retur.php')) ?>">Lihat status →</a></div>
    </div>
<?php endif; ?>

<?php if ($toko && happy_hour_aktif($toko)): ?>
    <div class="happy-banner">
        <span class="hb-ico">🌙</span>
        <div>
            <b>Happy Hour aktif!</b> Diskon <?= e(fmt_qty($toko['happy_hour_diskon'])) ?>% otomatis diterapkan pada transaksi
            (<?= e(substr($toko['happy_hour_mulai'], 0, 5)) ?>–<?= e(substr($toko['happy_hour_selesai'], 0, 5)) ?>).
        </div>
    </div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Penjualan Hari Ini</div>
        <div class="stat-value"><?= e(rupiah($omzetHariIni)) ?></div>
        <div class="stat-meta"><?= $trxHariIni ?> transaksi · kotor <?= e(rupiah($omzetHariKotor)) ?></div>
        <div class="stat-ico">💰</div>
    </div>
    <div class="stat-card accent-blue">
        <div class="stat-label">Item Terjual</div>
        <div class="stat-value"><?= $itemHariIni ?></div>
        <div class="stat-meta">Baris item hari ini</div>
        <div class="stat-ico">🍎</div>
    </div>
    <div class="stat-card accent-red">
        <div class="stat-label">Transaksi Hari Ini</div>
        <div class="stat-value"><?= $trxHariIni ?></div>
        <div class="stat-meta">Struk tersimpan otomatis</div>
        <div class="stat-ico">🧾</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="stat-label">Stok Menipis</div>
        <div class="stat-value"><?= $stokMenipis ?></div>
        <div class="stat-meta">dari <?= $totalProduk ?> produk aktif</div>
        <div class="stat-ico">⚠️</div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-head">
            <div>
                <h2>⚠️ Stok Menipis</h2>
                <div class="sub">Produk yang perlu segera dipasok · hubungi Super Admin</div>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('toko/stok.php')) ?>">Semua stok →</a>
        </div>
        <div class="card-body tight">
            <?php if (!$stokRendah): ?>
                <div class="empty"><span class="empty-ico">✅</span>Semua stok dalam kondisi aman.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead><tr><th>Produk</th><th class="num">Stok</th><th class="num">Minimum</th></tr></thead>
                        <tbody>
                        <?php foreach ($stokRendah as $pr): ?>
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
                                <td class="num"><span class="badge badge-danger"><?= e(fmt_qty($pr['stok'])) ?> <?= e($pr['tipe_satuan']) ?></span></td>
                                <td class="num muted"><?= e(fmt_qty($pr['stok_minimum'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <h2>🕒 Perlu Sortir (FIFO)</h2>
                <div class="sub">Stok sudah lebih dari 7 hari di toko</div>
            </div>
            <span class="badge badge-muted">Waste dicatat Super Admin</span>
        </div>
        <div class="card-body tight">
            <?php if (!$stokLama): ?>
                <div class="empty"><span class="empty-ico">🍃</span>Tidak ada stok lama. Rotasi berjalan baik.</div>
            <?php else: ?>
                <ul class="list-clean" style="padding:6px 18px">
                    <?php foreach ($stokLama as $pr): ?>
                        <li>
                            <span class="produk-ava"><?= emoji_buah($pr['nama_buah']) ?></span>
                            <div class="li-body">
                                <div class="li-title"><?= e($pr['nama_buah']) ?></div>
                                <div class="li-sub">Masuk <?= e(tanggal_id($pr['tanggal_masuk'], false)) ?> · <?= (int) $pr['umur_hari'] ?> hari</div>
                            </div>
                            <div class="li-val"><?= e(fmt_qty($pr['stok'])) ?> <?= e($pr['tipe_satuan']) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid-2 mt-2">
    <div class="card" style="margin-top:0">
        <div class="card-head">
            <div>
                <h2>Transaksi Terbaru</h2>
                <div class="sub">7 transaksi terakhir</div>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('kasir/retur.php')) ?>">Retur / Koreksi →</a>
        </div>
        <div class="card-body tight">
            <?php if (!$transaksi): ?>
                <div class="empty"><span class="empty-ico">🧾</span>Belum ada transaksi hari ini.<br><a class="btn btn-primary btn-sm mt-2" href="<?= e(url('kasir/pos.php')) ?>">Mulai transaksi</a></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead><tr><th>Faktur</th><th>Waktu</th><th>Metode</th><th class="num">Total</th></tr></thead>
                        <tbody>
                        <?php foreach ($transaksi as $trx): ?>
                            <tr>
                                <td><a href="<?= e(url('kasir/struk.php?id=' . $trx['id_penjualan'])) ?>"><code><?= e($trx['no_faktur']) ?></code></a></td>
                                <td class="small"><?= e(tanggal_id($trx['tanggal_transaksi'])) ?></td>
                                <td><span class="badge badge-info"><?= e($trx['metode_pembayaran']) ?></span></td>
                                <td class="num strong"><?= e(rupiah($trx['total_bayar'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card" style="margin-top:0">
        <div class="card-head">
            <div>
                <h2>🏆 Terlaris Bulan Ini</h2>
                <div class="sub">Berdasarkan omzet</div>
            </div>
        </div>
        <div class="card-body">
            <?php if (!$terlaris): ?>
                <div class="empty"><span class="empty-ico">🏆</span>Belum ada penjualan bulan ini.</div>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($terlaris as $i => $pr): ?>
                        <li>
                            <span class="badge <?= $i === 0 ? 'badge-warning' : 'badge-muted' ?>" style="min-width:26px;justify-content:center">#<?= $i + 1 ?></span>
                            <div class="li-body">
                                <div class="li-title"><?= e($pr['nama_produk']) ?></div>
                                <div class="li-sub"><?= e(fmt_qty($pr['total_qty'])) ?> <?= e($pr['tipe_satuan']) ?> terjual</div>
                            </div>
                            <div class="li-val"><?= e(rupiah($pr['total_omzet'])) ?></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
