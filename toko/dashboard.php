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

$maxOmzetTerlaris = 0.0;
foreach ($terlaris as $itemLar) {
    if ((float) $itemLar['total_omzet'] > $maxOmzetTerlaris) {
        $maxOmzetTerlaris = (float) $itemLar['total_omzet'];
    }
}

$pageTitle = 'Dashboard';
$pageSubtitle = 'Ringkasan operasional hari ini';
$active = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<section class="dash-hero">
    <div class="dash-hero-decor" aria-hidden="true">
        <svg viewBox="0 0 220 220" width="210" height="210" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle cx="130" cy="120" r="76" stroke="currentColor" stroke-width="1.5" stroke-dasharray="5 6"/>
            <circle cx="130" cy="120" r="52" stroke="currentColor" stroke-width="1.2"/>
            <path d="M130 68V172M78 120H182M93 83L167 157M167 83L93 157" stroke="currentColor" stroke-width="1" stroke-linecap="round"/>
        </svg>
    </div>
    <div class="dash-hero-main">
        <div class="dash-hero-badge">
            <span class="dash-dot"></span>
            <span><?= e($toko['nama_toko'] ?? 'Toko Anda') ?> · <?= e(tanggal_id(date('Y-m-d'), false)) ?></span>
        </div>
        <h1>Halo, <?= e(explode(' ', $user['nama'])[0]) ?> 👋</h1>
        <p>
            <b><?= $trxHariIni ?> transaksi</b> tercatat hari ini ·
            <b><?= $totalProduk ?> produk</b> aktif dijual<?php if ($stokMenipis > 0): ?> ·
            <span class="dash-warn-pill">⚠️ <?= $stokMenipis ?> stok menipis</span><?php endif; ?>.
        </p>
    </div>
    <div class="dash-hero-actions">
        <a class="btn dash-btn-ghost" href="<?= e(url('toko/stok.php')) ?>">📦 Cek Stok</a>
        <a class="btn dash-btn-ghost" href="<?= e(url('kasir/retur.php')) ?>">↩️ Retur / Koreksi</a>
        <a class="btn dash-btn-light" href="<?= e(url('kasir/pos.php')) ?>">🧾 Buka Kasir (POS)</a>
    </div>
</section>

<?php if ($returPending > 0): ?>
    <div class="retur-note dash-alert-banner">
        <span class="rn-ico">⏳</span>
        <div class="dash-alert-text">
            <b><?= $returPending ?> pengajuan retur</b> Anda masih menunggu persetujuan Super Admin.
        </div>
        <a class="btn btn-warning btn-sm" href="<?= e(url('kasir/retur.php')) ?>">Lihat Status →</a>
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

<div class="stat-grid dash-stat-grid">
    <div class="stat-card dash-stat">
        <div class="dash-stat-top">
            <span class="stat-label">Penjualan Hari Ini</span>
            <span class="dash-stat-ico ico-green" aria-hidden="true">💰</span>
        </div>
        <div class="stat-value"><?= e(rupiah($omzetHariIni)) ?></div>
        <div class="stat-meta"><?= $trxHariIni ?> transaksi · kotor <?= e(rupiah($omzetHariKotor)) ?></div>
    </div>
    <div class="stat-card dash-stat accent-blue">
        <div class="dash-stat-top">
            <span class="stat-label">Item Terjual</span>
            <span class="dash-stat-ico ico-blue" aria-hidden="true">🍎</span>
        </div>
        <div class="stat-value"><?= $itemHariIni ?> <span class="dash-stat-unit">Item</span></div>
        <div class="stat-meta">Baris item terjual hari ini</div>
    </div>
    <div class="stat-card dash-stat accent-amber">
        <div class="dash-stat-top">
            <span class="stat-label">Transaksi Hari Ini</span>
            <span class="dash-stat-ico ico-amber" aria-hidden="true">🧾</span>
        </div>
        <div class="stat-value"><?= $trxHariIni ?> <span class="dash-stat-unit">Nota</span></div>
        <div class="stat-meta">Struk tersimpan otomatis</div>
    </div>
    <div class="stat-card dash-stat accent-red">
        <div class="dash-stat-top">
            <span class="stat-label">Stok Menipis</span>
            <span class="dash-stat-ico ico-red" aria-hidden="true">⚠️</span>
        </div>
        <div class="stat-value"><?= $stokMenipis ?> <span class="dash-stat-unit">Produk</span></div>
        <div class="stat-meta">Dari <?= $totalProduk ?> produk aktif</div>
    </div>
</div>

<div class="grid-2">
    <div class="card dash-card">
        <div class="card-head">
            <div>
                <h2>Stok Menipis</h2>
                <div class="sub">Produk di bawah batas minimum · hubungi Super Admin</div>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('toko/stok.php')) ?>">Semua Stok →</a>
        </div>
        <div class="card-body <?= $stokRendah ? 'tight' : '' ?>">
            <?php if (!$stokRendah): ?>
                <div class="dash-ok-state">
                    <span class="dash-ok-ico">✅</span>
                    <div>
                        <div class="strong">Semua stok dalam kondisi aman</div>
                        <div class="small muted">Tidak ada produk yang menyentuh batas stok minimum.</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl dash-tbl">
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

    <div class="card dash-card">
        <div class="card-head">
            <div>
                <h2>Perlu Sortir (FIFO)</h2>
                <div class="sub">Stok yang sudah lebih dari 7 hari di toko</div>
            </div>
            <span class="badge badge-muted">Info kualitas</span>
        </div>
        <div class="card-body <?= $stokLama ? 'tight' : '' ?>">
            <?php if (!$stokLama): ?>
                <div class="dash-ok-state">
                    <span class="dash-ok-ico">🍃</span>
                    <div>
                        <div class="strong">Rotasi stok berjalan baik</div>
                        <div class="small muted">Belum ada stok buah yang melewati usia 7 hari.</div>
                    </div>
                </div>
            <?php else: ?>
                <ul class="list-clean" style="padding:8px 20px">
                    <?php foreach ($stokLama as $pr): ?>
                        <li>
                            <span class="produk-ava"><?= emoji_buah($pr['nama_buah']) ?></span>
                            <div class="li-body">
                                <div class="li-title"><?= e($pr['nama_buah']) ?></div>
                                <div class="li-sub">Masuk <?= e(tanggal_id($pr['tanggal_masuk'], false)) ?></div>
                            </div>
                            <div style="text-align:right">
                                <div class="li-val"><?= e(fmt_qty($pr['stok'])) ?> <?= e($pr['tipe_satuan']) ?></div>
                                <span class="badge badge-warning mt-1"><?= (int) $pr['umur_hari'] ?> hari</span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="dash-split">
    <div class="card dash-card">
        <div class="card-head">
            <div>
                <h2>Transaksi Terbaru</h2>
                <div class="sub">7 transaksi terakhir di toko ini (klik faktur untuk lihat struk)</div>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('kasir/retur.php')) ?>">Retur / Koreksi →</a>
        </div>
        <div class="card-body tight">
            <?php if (!$transaksi): ?>
                <div class="empty">
                    <span class="empty-ico">🧾</span>Belum ada transaksi hari ini.<br>
                    <a class="btn btn-primary btn-sm mt-2" href="<?= e(url('kasir/pos.php')) ?>">Mulai Transaksi</a>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl dash-tbl">
                        <thead><tr><th>Faktur</th><th>Waktu</th><th>Metode</th><th class="num">Total</th></tr></thead>
                        <tbody>
                        <?php foreach ($transaksi as $trx): ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('kasir/struk.php?id=' . $trx['id_penjualan'])) ?>"><code><?= e($trx['no_faktur']) ?></code></a>
                                    <div class="small muted">Kasir: <?= e($trx['kasir']) ?></div>
                                </td>
                                <td class="small nowrap"><?= e(tanggal_id($trx['tanggal_transaksi'])) ?></td>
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

    <div class="dash-side-stack">
        <div class="card dash-card">
            <div class="card-head">
                <div>
                    <h2>Terlaris Bulan Ini</h2>
                    <div class="sub">5 produk dengan omzet tertinggi</div>
                </div>
                <span class="badge badge-success">Top 5</span>
            </div>
            <div class="card-body">
                <?php if (!$terlaris): ?>
                    <div class="empty"><span class="empty-ico">🏆</span>Belum ada penjualan bulan ini.</div>
                <?php else: ?>
                    <ul class="list-clean">
                        <?php foreach ($terlaris as $i => $pr):
                            $rankNum = $i + 1;
                            $pctLar = $maxOmzetTerlaris > 0 ? min(100, round(((float) $pr['total_omzet'] / $maxOmzetTerlaris) * 100)) : 0;
                        ?>
                            <li>
                                <span class="dash-rank <?= $rankNum <= 3 ? 'top-' . $rankNum : '' ?>"><?= $rankNum ?></span>
                                <div class="li-body">
                                    <div class="li-title"><?= e($pr['nama_produk']) ?></div>
                                    <div class="li-sub"><?= e(fmt_qty($pr['total_qty'])) ?> <?= e($pr['tipe_satuan']) ?> terjual</div>
                                    <div class="progress dash-progress mt-1" style="max-width:160px"><span style="width: <?= $pctLar ?>%"></span></div>
                                </div>
                                <div class="li-val"><?= e(rupiah($pr['total_omzet'])) ?></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card dash-card">
            <div class="card-head">
                <div>
                    <h2>Akses Cepat Kasir</h2>
                    <div class="sub">Pintasan operasional toko</div>
                </div>
            </div>
            <div class="card-body">
                <div class="dash-quick-grid dash-quick-2">
                    <a class="dash-quick-item" href="<?= e(url('kasir/pos.php')) ?>">
                        <span class="dq-ico">🧾</span>
                        <span>Kasir (POS)</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('toko/stok.php')) ?>">
                        <span class="dq-ico">📦</span>
                        <span>Stok Barang</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('kasir/retur.php')) ?>">
                        <span class="dq-ico">↩️</span>
                        <span>Retur / Koreksi</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('toko/pengaturan.php')) ?>">
                        <span class="dq-ico">🔐</span>
                        <span>Akun Saya</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
