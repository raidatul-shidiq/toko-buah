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

<div class="page-head">
    <div>
        <h1>Dashboard Pusat</h1>
        <p>Pantau performa semua toko, input barang, dan setujui retur dari satu tempat.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/penjualan.php')) ?>">💰 Total Penjualan</a>
        <a class="btn btn-primary" href="<?= e(url('admin/produk.php')) ?>">＋ Input Barang</a>
    </div>
</div>

<?php if ($returPending > 0): ?>
    <div class="retur-note">
        <span class="rn-ico">↩️</span>
        <div>
            <b><?= $returPending ?> permintaan retur</b> menunggu persetujuan Anda. Admin tidak dapat memproses retur sendiri.
            <a href="<?= e(url('admin/retur.php?status=menunggu')) ?>">Buka persetujuan retur →</a>
        </div>
    </div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Total Toko</div>
        <div class="stat-value"><?= $totalToko ?></div>
        <div class="stat-meta"><?= $tokoAktif ?> toko aktif · <?= $totalUser ?> pengguna</div>
        <div class="stat-ico">🏪</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="stat-label">Penjualan Hari Ini</div>
        <div class="stat-value"><?= e(rupiah($omzetHariIni)) ?></div>
        <div class="stat-meta">Kotor <?= e(rupiah($omzetHariKotor)) ?> · retur <?= e(rupiah($returHari)) ?></div>
        <div class="stat-ico">💰</div>
    </div>
    <div class="stat-card accent-blue">
        <div class="stat-label">Penjualan Bulan Ini</div>
        <div class="stat-value"><?= e(rupiah($omzetBulan)) ?></div>
        <div class="stat-meta">Kotor <?= e(rupiah($omzetBulanKotor)) ?> · retur <?= e(rupiah($returBulan)) ?></div>
        <div class="stat-ico">📈</div>
    </div>
    <div class="stat-card accent-red">
        <div class="stat-label">Retur Menunggu</div>
        <div class="stat-value"><?= $returPending ?></div>
        <div class="stat-meta">Perlu keputusan Super Admin</div>
        <div class="stat-ico">↩️</div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Performa Toko</h2>
            <div class="sub">Peringkat berdasarkan penjualan bersih bulan berjalan</div>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= e(url('admin/toko.php')) ?>">Kelola Toko →</a>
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
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Toko</th>
                        <th>Admin</th>
                        <th class="num">Produk</th>
                        <th class="num">Trx Hari Ini</th>
                        <th class="num">Penjualan Hari Ini</th>
                        <th class="num">Retur Bulan Ini</th>
                        <th class="num">Penjualan Bersih Bulan Ini</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tokoList as $t): ?>
                        <?php
                        $bersihHari = max(0, (float) $t['omzet_hari_ini'] - (float) $t['retur_hari_ini']);
                        $bersihBulan = max(0, (float) $t['omzet_bulan'] - (float) $t['retur_bulan']);
                        ?>
                        <tr>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava">🏪</span>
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
                            <td class="num"><?= (float) $t['retur_bulan'] > 0 ? '− ' . e(rupiah($t['retur_bulan'])) : '—' ?></td>
                            <td class="num strong"><?= e(rupiah($bersihBulan)) ?></td>
                            <td>
                                <span class="badge <?= $t['status'] === 'aktif' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $t['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div class="card-foot">
        <div class="small muted">Penjualan bersih = total transaksi − retur yang sudah disetujui Super Admin.</div>
    </div>
</div>

<div class="card mt-2">
    <div class="card-head">
        <div>
            <h2>⏳ Retur Menunggu Persetujuan</h2>
            <div class="sub">Admin mengajukan, Anda yang memutuskan</div>
        </div>
        <a class="btn btn-outline btn-sm" href="<?= e(url('admin/retur.php?status=menunggu')) ?>">Lihat semua →</a>
    </div>
    <div class="card-body tight">
        <?php if (!$returTerbaru): ?>
            <div class="empty"><span class="empty-ico">✅</span>Tidak ada retur yang menunggu. Semua beres.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Waktu</th><th>Toko</th><th>Barang</th><th class="num">Jumlah</th><th class="num">Nilai</th><th>Alasan</th><th>Pemohon</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($returTerbaru as $r): ?>
                        <tr>
                            <td class="small nowrap"><?= e(tanggal_id($r['created_at'])) ?></td>
                            <td class="small"><?= e($r['nama_toko']) ?></td>
                            <td class="small strong"><?= e($r['nama_produk']) ?></td>
                            <td class="num"><?= e(fmt_qty($r['jumlah'])) ?> <?= e($r['tipe_satuan']) ?></td>
                            <td class="num"><?= e(rupiah($r['nominal'])) ?></td>
                            <td class="small"><?= e($r['alasan']) ?></td>
                            <td class="small"><?= e($r['pemohon']) ?></td>
                            <td class="num"><a class="btn btn-warning btn-sm" href="<?= e(url('admin/retur.php?status=menunggu')) ?>">Proses</a></td>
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
        <h2>Transaksi Terbaru (Semua Toko)</h2>
        <span class="badge badge-muted">8 terakhir</span>
    </div>
    <div class="card-body tight">
        <?php if (!$transaksiTerbaru): ?>
            <div class="empty"><span class="empty-ico">🧾</span>Belum ada transaksi.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Faktur</th>
                        <th>Toko</th>
                        <th>Admin</th>
                        <th>Waktu</th>
                        <th>Metode</th>
                        <th class="num">Total</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($transaksiTerbaru as $trx): ?>
                        <tr>
                            <td><code><?= e($trx['no_faktur']) ?></code></td>
                            <td><?= e($trx['nama_toko']) ?></td>
                            <td><?= e($trx['kasir']) ?></td>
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
