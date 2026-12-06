<?php
require_once __DIR__ . '/../config/config.php';
require_super_admin();

$pdo = db();

$totalToko   = (int) $pdo->query("SELECT COUNT(*) FROM tb_toko")->fetchColumn();
$tokoAktif   = (int) $pdo->query("SELECT COUNT(*) FROM tb_toko WHERE status = 'aktif'")->fetchColumn();
$totalUser   = (int) $pdo->query("SELECT COUNT(*) FROM tb_user WHERE role <> 'super_admin'")->fetchColumn();
$trxHariIni  = (int) $pdo->query("SELECT COUNT(*) FROM tb_penjualan WHERE DATE(tanggal_transaksi) = CURDATE()")->fetchColumn();

$omzetHariKotor = (float) $pdo->query("SELECT COALESCE(SUM(total_bayar),0) FROM tb_penjualan WHERE DATE(tanggal_transaksi) = CURDATE()")->fetchColumn();
$returHari      = (float) $pdo->query("SELECT COALESCE(SUM(nominal),0) FROM tb_retur WHERE status = 'disetujui' AND DATE(COALESCE(diproses_at, created_at)) = CURDATE()")->fetchColumn();
$omzetHariIni   = max(0, $omzetHariKotor - $returHari);

$omzetBulanKotor = (float) $pdo->query("SELECT COALESCE(SUM(total_bayar),0) FROM tb_penjualan WHERE DATE_FORMAT(tanggal_transaksi, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
$returBulan      = (float) $pdo->query("SELECT COALESCE(SUM(nominal),0) FROM tb_retur WHERE status = 'disetujui' AND DATE_FORMAT(COALESCE(diproses_at, created_at), '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")->fetchColumn();
$omzetBulan      = max(0, $omzetBulanKotor - $returBulan);

$returPending = (int) $pdo->query("SELECT COUNT(*) FROM tb_retur WHERE status = 'menunggu'")->fetchColumn();
$stokMenipis  = (int) $pdo->query("SELECT COUNT(*) FROM tb_produk WHERE aktif = 1 AND is_parsel = 0 AND stok_minimum > 0 AND stok <= stok_minimum")->fetchColumn();

$tokoList = $pdo->query(
    "SELECT t.*,
        (SELECT COUNT(*) FROM tb_penjualan p WHERE p.id_toko = t.id_toko AND DATE(p.tanggal_transaksi) = CURDATE()) AS trx_hari_ini,
        (SELECT COALESCE(SUM(p.total_bayar),0) FROM tb_penjualan p WHERE p.id_toko = t.id_toko AND DATE(p.tanggal_transaksi) = CURDATE()) AS omzet_hari_ini,
        (SELECT COALESCE(SUM(r.nominal),0) FROM tb_retur r WHERE r.id_toko = t.id_toko AND r.status = 'disetujui' AND DATE(COALESCE(r.diproses_at, r.created_at)) = CURDATE()) AS retur_hari_ini,
        (SELECT COALESCE(SUM(p.total_bayar),0) FROM tb_penjualan p WHERE p.id_toko = t.id_toko AND DATE_FORMAT(p.tanggal_transaksi, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')) AS omzet_bulan,
        (SELECT COALESCE(SUM(r.nominal),0) FROM tb_retur r WHERE r.id_toko = t.id_toko AND r.status = 'disetujui' AND DATE_FORMAT(COALESCE(r.diproses_at, r.created_at), '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')) AS retur_bulan,
        (SELECT COUNT(*) FROM tb_user u WHERE u.id_toko = t.id_toko) AS jumlah_user,
        (SELECT COUNT(*) FROM tb_produk pr WHERE pr.id_toko = t.id_toko AND pr.aktif = 1) AS jumlah_produk,
        (SELECT u.username FROM tb_user u WHERE u.id_toko = t.id_toko AND u.role = 'admin' ORDER BY u.id_user LIMIT 1) AS admin_username
     FROM tb_toko t
     ORDER BY omzet_bulan DESC, t.nama_toko ASC"
)->fetchAll();

$maxOmzetBulan = 0.0;
foreach ($tokoList as $tItem) {
    $bersihItem = max(0, (float) $tItem['omzet_bulan'] - (float) $tItem['retur_bulan']);
    if ($bersihItem > $maxOmzetBulan) {
        $maxOmzetBulan = $bersihItem;
    }
}

$transaksiTerbaru = $pdo->query(
    "SELECT p.no_faktur, p.tanggal_transaksi, p.total_bayar, p.metode_pembayaran, t.nama_toko, u.nama AS kasir
     FROM tb_penjualan p
     JOIN tb_toko t ON t.id_toko = p.id_toko
     JOIN tb_user u ON u.id_user = p.id_kasir
     ORDER BY p.tanggal_transaksi DESC, p.id_penjualan DESC
     LIMIT 8"
)->fetchAll();

$returTerbaru = $pdo->query(
    "SELECT r.*, t.nama_toko, u.nama AS pemohon
     FROM tb_retur r
     JOIN tb_toko t ON t.id_toko = r.id_toko
     JOIN tb_user u ON u.id_user = r.id_pemohon
     WHERE r.status = 'menunggu'
     ORDER BY r.created_at ASC
     LIMIT 5"
)->fetchAll();

$pageTitle = 'Dashboard Pusat';
$pageSubtitle = 'Ringkasan seluruh toko buah yang terdaftar';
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
            <span>Pusat Kendali Multi-Toko · <?= e(tanggal_id(date('Y-m-d'), false)) ?></span>
        </div>
        <h1>Dashboard Pusat</h1>
        <p>
            <b><?= $tokoAktif ?> dari <?= $totalToko ?> toko</b> aktif beroperasi ·
            <b><?= $trxHariIni ?> transaksi</b> tercatat hari ini<?php if ($stokMenipis > 0): ?> ·
            <span class="dash-warn-pill">⚠️ <?= $stokMenipis ?> produk stok menipis</span><?php endif; ?>.
        </p>
    </div>
    <div class="dash-hero-actions">
        <a class="btn dash-btn-ghost" href="<?= e(url('admin/penjualan.php')) ?>">💰 Laporan Penjualan</a>
        <a class="btn dash-btn-ghost" href="<?= e(url('admin/stok.php')) ?>">📥 Stok Masuk</a>
        <a class="btn dash-btn-light" href="<?= e(url('admin/produk.php')) ?>">＋ Input Barang</a>
    </div>
</section>

<?php if ($returPending > 0): ?>
    <div class="retur-note dash-alert-banner">
        <span class="rn-ico">↩️</span>
        <div class="dash-alert-text">
            <b><?= $returPending ?> permintaan retur</b> menunggu persetujuan Super Admin. Admin toko tidak dapat memproses retur sendiri.
        </div>
        <a class="btn btn-warning btn-sm" href="<?= e(url('admin/retur.php?status=menunggu')) ?>">Tinjau Retur →</a>
    </div>
<?php endif; ?>

<div class="stat-grid dash-stat-grid">
    <div class="stat-card dash-stat">
        <div class="dash-stat-top">
            <span class="stat-label">Jaringan Toko</span>
            <span class="dash-stat-ico ico-green" aria-hidden="true">🏪</span>
        </div>
        <div class="stat-value"><?= $totalToko ?> <span class="dash-stat-unit">Cabang</span></div>
        <div class="stat-meta"><?= $tokoAktif ?> aktif · <?= $totalUser ?> akun pengelola</div>
    </div>
    <div class="stat-card dash-stat accent-amber">
        <div class="dash-stat-top">
            <span class="stat-label">Penjualan Hari Ini</span>
            <span class="dash-stat-ico ico-amber" aria-hidden="true">💰</span>
        </div>
        <div class="stat-value"><?= e(rupiah($omzetHariIni)) ?></div>
        <div class="stat-meta"><?= $trxHariIni ?> trx · kotor <?= e(rupiah($omzetHariKotor)) ?> · retur <?= e(rupiah($returHari)) ?></div>
    </div>
    <div class="stat-card dash-stat accent-blue">
        <div class="dash-stat-top">
            <span class="stat-label">Penjualan Bulan Ini</span>
            <span class="dash-stat-ico ico-blue" aria-hidden="true">📈</span>
        </div>
        <div class="stat-value"><?= e(rupiah($omzetBulan)) ?></div>
        <div class="stat-meta">Kotor <?= e(rupiah($omzetBulanKotor)) ?> · retur <?= e(rupiah($returBulan)) ?></div>
    </div>
    <div class="stat-card dash-stat accent-red">
        <div class="dash-stat-top">
            <span class="stat-label">Perlu Perhatian</span>
            <span class="dash-stat-ico ico-red" aria-hidden="true">🔔</span>
        </div>
        <div class="stat-value"><?= $returPending ?> <span class="dash-stat-unit">Retur</span></div>
        <div class="stat-meta"><?= $stokMenipis ?> produk stok menipis di semua toko</div>
    </div>
</div>

<div class="card dash-card">
    <div class="card-head">
        <div>
            <h2>Performa Cabang Toko</h2>
            <div class="sub">Peringkat omzet bersih bulan berjalan beserta perbandingan kontribusi cabang</div>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= e(url('admin/toko.php')) ?>">Kelola Semua Toko →</a>
    </div>
    <div class="card-body tight">
        <?php if (!$tokoList): ?>
            <div class="empty">
                <span class="empty-ico">🏪</span>
                Belum ada toko terdaftar.<br>
                <a class="btn btn-primary btn-sm mt-2" href="<?= e(url('admin/toko.php?aksi=tambah')) ?>">Tambah toko pertama</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl dash-tbl">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Cabang Toko</th>
                        <th>Admin</th>
                        <th class="num">Produk</th>
                        <th class="num">Trx Hari Ini</th>
                        <th class="num">Bersih Hari Ini</th>
                        <th class="num">Retur Bulan Ini</th>
                        <th class="num">Bersih Bulan Ini</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php $rank = 1; foreach ($tokoList as $t): ?>
                        <?php
                        $bersihHari  = max(0, (float) $t['omzet_hari_ini'] - (float) $t['retur_hari_ini']);
                        $bersihBulan = max(0, (float) $t['omzet_bulan'] - (float) $t['retur_bulan']);
                        $pctBar      = $maxOmzetBulan > 0 ? min(100, round(($bersihBulan / $maxOmzetBulan) * 100)) : 0;
                        ?>
                        <tr>
                            <td class="nowrap">
                                <span class="dash-rank <?= $rank <= 3 && $bersihBulan > 0 ? 'top-' . $rank : '' ?>"><?= $rank ?></span>
                            </td>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava dash-store-ava">🏪</span>
                                    <div>
                                        <div class="strong"><?= e($t['nama_toko']) ?></div>
                                        <div class="small muted"><?= e($t['alamat'] ?: 'Alamat belum diisi') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($t['admin_username']): ?>
                                    <code><?= e($t['admin_username']) ?></code>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= (int) $t['jumlah_produk'] ?></td>
                            <td class="num"><?= (int) $t['trx_hari_ini'] ?></td>
                            <td class="num"><?= e(rupiah($bersihHari)) ?></td>
                            <td class="num"><?= (float) $t['retur_bulan'] > 0 ? '<span class="dash-neg">− ' . e(rupiah($t['retur_bulan'])) . '</span>' : '<span class="muted">—</span>' ?></td>
                            <td class="num">
                                <div class="strong"><?= e(rupiah($bersihBulan)) ?></div>
                                <div class="dash-bar-wrap" title="<?= $pctBar ?>% dibanding cabang tertinggi">
                                    <div class="progress dash-progress"><span style="width: <?= $pctBar ?>%"></span></div>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= $t['status'] === 'aktif' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $t['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                        </tr>
                        <?php $rank++; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div class="card-foot">
        <div class="small muted">Penjualan bersih = total transaksi − nominal retur yang telah disetujui Super Admin.</div>
    </div>
</div>

<div class="dash-split">
    <div class="card dash-card">
        <div class="card-head">
            <div>
                <h2>Transaksi Terbaru</h2>
                <div class="sub">8 transaksi terakhir di seluruh cabang</div>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('admin/penjualan.php')) ?>">Semua Penjualan →</a>
        </div>
        <div class="card-body tight">
            <?php if (!$transaksiTerbaru): ?>
                <div class="empty"><span class="empty-ico">🧾</span>Belum ada transaksi.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl dash-tbl">
                        <thead>
                        <tr>
                            <th>Faktur</th>
                            <th>Cabang &amp; Kasir</th>
                            <th>Waktu</th>
                            <th>Metode</th>
                            <th class="num">Total</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($transaksiTerbaru as $trx): ?>
                            <tr>
                                <td><code><?= e($trx['no_faktur']) ?></code></td>
                                <td>
                                    <div class="strong"><?= e($trx['nama_toko']) ?></div>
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
                    <h2>Antrean Persetujuan Retur</h2>
                    <div class="sub">Pengajuan dari kasir cabang</div>
                </div>
                <a class="btn btn-outline btn-sm" href="<?= e(url('admin/retur.php?status=menunggu')) ?>">Lihat Semua →</a>
            </div>
            <div class="card-body">
                <?php if (!$returTerbaru): ?>
                    <div class="dash-ok-state">
                        <span class="dash-ok-ico">✅</span>
                        <div>
                            <div class="strong">Semua retur sudah tertangani</div>
                            <div class="small muted">Tidak ada pengajuan koreksi yang menunggu keputusan Anda.</div>
                        </div>
                    </div>
                <?php else: ?>
                    <ul class="list-clean dash-retur-list">
                        <?php foreach ($returTerbaru as $r): ?>
                            <li>
                                <div class="li-body">
                                    <div class="li-title"><?= e($r['nama_produk']) ?> <span class="badge badge-warning"><?= e(fmt_qty($r['jumlah'])) ?> <?= e($r['tipe_satuan']) ?></span></div>
                                    <div class="li-sub"><?= e($r['nama_toko']) ?> · <?= e($r['pemohon']) ?> · <?= e(tanggal_id($r['created_at'])) ?></div>
                                    <div class="small muted" style="margin-top:2px">Alasan: <?= e($r['alasan']) ?></div>
                                </div>
                                <div style="text-align:right">
                                    <div class="li-val"><?= e(rupiah($r['nominal'])) ?></div>
                                    <a class="btn btn-warning btn-sm mt-1" href="<?= e(url('admin/retur.php?status=menunggu')) ?>">Proses</a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="card dash-card">
            <div class="card-head">
                <div>
                    <h2>Akses Cepat Pusat</h2>
                    <div class="sub">Pintasan manajemen toko &amp; stok</div>
                </div>
            </div>
            <div class="card-body">
                <div class="dash-quick-grid">
                    <a class="dash-quick-item" href="<?= e(url('admin/toko.php')) ?>">
                        <span class="dq-ico">🏪</span>
                        <span>Kelola Toko</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('admin/produk.php')) ?>">
                        <span class="dq-ico">🍎</span>
                        <span>Input Barang</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('admin/stok.php')) ?>">
                        <span class="dq-ico">📥</span>
                        <span>Stok Masuk</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('admin/waste.php')) ?>">
                        <span class="dq-ico">🗑️</span>
                        <span>Waste / Sortir</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('admin/parsel.php')) ?>">
                        <span class="dq-ico">🎁</span>
                        <span>Paket Parsel</span>
                    </a>
                    <a class="dash-quick-item" href="<?= e(url('admin/kategori.php')) ?>">
                        <span class="dq-ico">🏷️</span>
                        <span>Kategori</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
