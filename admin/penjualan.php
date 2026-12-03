<?php
/**
 * Total Penjualan semua toko + rekap per toko (Super Admin).
 */
require_once __DIR__ . '/../config/config.php';
require_super_admin();
$pdo = db();

$dari   = g('dari') ?: date('Y-m-01');
$sampai = g('sampai') ?: date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari) || !strtotime($dari)) {
    $dari = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai) || !strtotime($sampai)) {
    $sampai = date('Y-m-d');
}
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

$tokoList = q_all($pdo, 'SELECT id_toko, nama_toko, status FROM tb_toko ORDER BY nama_toko');
$filterToko = to_int(g('toko'));

$where = 'DATE(p.tanggal_transaksi) BETWEEN ? AND ?';
$params = [$dari, $sampai];
if ($filterToko > 0) {
    $where .= ' AND p.id_toko = ?';
    $params[] = $filterToko;
}

$ringkasan = q_row($pdo,
    'SELECT COUNT(*) AS trx, COALESCE(SUM(p.total_bayar),0) AS omzet,
            COALESCE(SUM(p.diskon),0) AS diskon, COALESCE(AVG(p.total_bayar),0) AS rata
     FROM tb_penjualan p
     WHERE ' . $where,
    $params
);

$returWhere = "r.status = 'disetujui' AND DATE(COALESCE(r.diproses_at, r.created_at)) BETWEEN ? AND ?";
$returParams = [$dari, $sampai];
if ($filterToko > 0) {
    $returWhere .= ' AND r.id_toko = ?';
    $returParams[] = $filterToko;
}
$totalRetur = (float) q_val($pdo,
    'SELECT COALESCE(SUM(r.nominal),0) FROM tb_retur r WHERE ' . $returWhere,
    $returParams
);
$jumlahRetur = (int) q_val($pdo,
    'SELECT COUNT(*) FROM tb_retur r WHERE ' . $returWhere,
    $returParams
);

$itemRingkas = q_row($pdo,
    'SELECT COUNT(*) AS baris, COALESCE(SUM(d.jumlah),0) AS total_qty
     FROM tb_detail_penjualan d
     JOIN tb_penjualan p ON p.id_penjualan = d.id_penjualan
     WHERE ' . $where,
    $params
);

$omzetKotor = (float) $ringkasan['omzet'];
$omzetBersih = max(0, $omzetKotor - $totalRetur);

$rekapToko = q_all($pdo,
    'SELECT t.id_toko, t.nama_toko, t.status,
            COALESCE(x.trx, 0) AS trx,
            COALESCE(x.omzet, 0) AS omzet,
            COALESCE(r.retur, 0) AS retur
     FROM tb_toko t
     LEFT JOIN (
        SELECT p.id_toko, COUNT(*) AS trx, SUM(p.total_bayar) AS omzet
        FROM tb_penjualan p
        WHERE DATE(p.tanggal_transaksi) BETWEEN ? AND ?
        GROUP BY p.id_toko
     ) x ON x.id_toko = t.id_toko
     LEFT JOIN (
        SELECT rr.id_toko, SUM(rr.nominal) AS retur
        FROM tb_retur rr
        WHERE rr.status = "disetujui" AND DATE(COALESCE(rr.diproses_at, rr.created_at)) BETWEEN ? AND ?
        GROUP BY rr.id_toko
     ) r ON r.id_toko = t.id_toko
     ' . ($filterToko > 0 ? 'WHERE t.id_toko = ?' : '') . '
     ORDER BY omzet DESC, t.nama_toko ASC',
    $filterToko > 0 ? [$dari, $sampai, $dari, $sampai, $filterToko] : [$dari, $sampai, $dari, $sampai]
);

$transaksi = q_all($pdo,
    'SELECT p.*, t.nama_toko, u.nama AS kasir,
            (SELECT COUNT(*) FROM tb_detail_penjualan d WHERE d.id_penjualan = p.id_penjualan) AS jumlah_item
     FROM tb_penjualan p
     JOIN tb_toko t ON t.id_toko = p.id_toko
     JOIN tb_user u ON u.id_user = p.id_kasir
     WHERE ' . $where . '
     ORDER BY p.tanggal_transaksi DESC, p.id_penjualan DESC LIMIT 150',
    $params
);

if (g('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="total-penjualan-' . $dari . '-sd-' . $sampai . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Toko', 'Transaksi', 'Penjualan Kotor', 'Retur Disetujui', 'Penjualan Bersih', 'Status']);
    foreach ($rekapToko as $t) {
        fputcsv($out, [
            $t['nama_toko'], (int) $t['trx'], $t['omzet'], $t['retur'],
            max(0, (float) $t['omzet'] - (float) $t['retur']), $t['status'],
        ]);
    }
    fputcsv($out, ['TOTAL', (int) $ringkasan['trx'], $omzetKotor, $totalRetur, $omzetBersih, '']);
    fclose($out);
    exit;
}

$pageTitle = 'Total Penjualan';
$pageSubtitle = 'Rekap seluruh toko dan per toko';
$active = 'penjualan';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Total Penjualan</h1>
        <p>Periode <?= e(tanggal_id($dari, false)) ?> – <?= e(tanggal_id($sampai, false)) ?><?= $filterToko > 0 ? ' · hanya toko terpilih' : ' · seluruh toko' ?>.</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-danger" type="button" onclick="bukaModalReset(<?= (int)$filterToko ?>)">🔄 Reset Transaksi</button>
        <a class="btn btn-outline" href="<?= e(url('admin/penjualan.php?dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai) . '&toko=' . $filterToko . '&export=csv')) ?>">⬇️ Export CSV</a>
        <a class="btn btn-outline" href="<?= e(url('admin/dashboard.php')) ?>">← Dashboard</a>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" action="<?= e(url('admin/penjualan.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label>Dari Tanggal</label>
                <input class="input" type="date" name="dari" value="<?= e($dari) ?>">
            </div>
            <div class="form-group">
                <label>Sampai Tanggal</label>
                <input class="input" type="date" name="sampai" value="<?= e($sampai) ?>">
            </div>
            <div class="form-group">
                <label>Toko</label>
                <select class="input" name="toko">
                    <option value="0">Semua toko</option>
                    <?php foreach ($tokoList as $t): ?>
                        <option value="<?= (int) $t['id_toko'] ?>" <?= $filterToko === (int) $t['id_toko'] ? 'selected' : '' ?>><?= e($t['nama_toko']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Terapkan</button>
            <a class="btn btn-outline" href="<?= e(url('admin/penjualan.php')) ?>">Bulan Ini</a>
        </form>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Total Penjualan Bersih</div>
        <div class="stat-value"><?= e(rupiah($omzetBersih)) ?></div>
        <div class="stat-meta">Setelah dikurangi retur disetujui</div>
        <div class="stat-ico">💰</div>
    </div>
    <div class="stat-card accent-blue">
        <div class="stat-label">Penjualan Kotor</div>
        <div class="stat-value"><?= e(rupiah($omzetKotor)) ?></div>
        <div class="stat-meta"><?= (int) $ringkasan['trx'] ?> transaksi · rata-rata <?= e(rupiah($ringkasan['rata'])) ?></div>
        <div class="stat-ico">🧾</div>
    </div>
    <div class="stat-card accent-red">
        <div class="stat-label">Retur Disetujui</div>
        <div class="stat-value"><?= e(rupiah($totalRetur)) ?></div>
        <div class="stat-meta"><?= $jumlahRetur ?> permintaan retur</div>
        <div class="stat-ico">↩️</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="stat-label">Item Terjual</div>
        <div class="stat-value"><?= (int) $itemRingkas['baris'] ?></div>
        <div class="stat-meta"><?= e(fmt_qty($itemRingkas['total_qty'])) ?> total qty</div>
        <div class="stat-ico">🍎</div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Rekap Penjualan per Toko</h2>
            <div class="sub">Penjualan bersih = penjualan kotor − retur disetujui</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$rekapToko): ?>
            <div class="empty"><span class="empty-ico">🏪</span>Belum ada toko terdaftar.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Toko</th>
                        <th>Status</th>
                        <th class="num">Transaksi</th>
                        <th class="num">Penjualan Kotor</th>
                        <th class="num">Retur</th>
                        <th class="num">Penjualan Bersih</th>
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rekapToko as $t): ?>
                        <?php $bersih = max(0, (float) $t['omzet'] - (float) $t['retur']); ?>
                        <tr>
                            <td>
                                <div class="tbl-title">
                                    <img class="toko-pick-logo" style="width:30px;height:30px" src="<?= e(url('assets/img/logo.png')) ?>" alt="">
                                    <div>
                                        <div class="strong"><?= e($t['nama_toko']) ?></div>
                                        <div class="small muted">ID #<?= (int) $t['id_toko'] ?></div>
                                    </div>
                                </div>
                            </td>
                            <td><span class="badge <?= $t['status'] === 'aktif' ? 'badge-success' : 'badge-danger' ?>"><?= $t['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?></span></td>
                            <td class="num"><?= (int) $t['trx'] ?></td>
                            <td class="num"><?= e(rupiah($t['omzet'])) ?></td>
                            <td class="num"><?= (float) $t['retur'] > 0 ? '− ' . e(rupiah($t['retur'])) : '—' ?></td>
                            <td class="num strong"><?= e(rupiah($bersih)) ?></td>
                            <td class="num"><a class="btn btn-outline btn-sm" href="<?= e(url('admin/penjualan.php?dari=' . urlencode($dari) . '&sampai=' . urlencode($sampai) . '&toko=' . (int) $t['id_toko'])) ?>">Detail</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <td colspan="2">TOTAL <?= $filterToko > 0 ? 'TOKO TERPILIH' : 'SEMUA TOKO' ?></td>
                        <td class="num"><?= (int) $ringkasan['trx'] ?></td>
                        <td class="num"><?= e(rupiah($omzetKotor)) ?></td>
                        <td class="num">− <?= e(rupiah($totalRetur)) ?></td>
                        <td class="num"><?= e(rupiah($omzetBersih)) ?></td>
                        <td></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card mt-2">
    <div class="card-head">
        <div>
            <h2>Detail Transaksi</h2>
            <div class="sub"><?= count($transaksi) ?> transaksi terbaru (maks. 150)</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$transaksi): ?>
            <div class="empty"><span class="empty-ico">🧾</span>Tidak ada transaksi pada periode ini.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Faktur</th><th>Waktu</th><th>Toko</th><th>Admin</th><th class="num">Item</th><th>Metode</th><th class="num">Total</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($transaksi as $trx): ?>
                        <tr>
                            <td><code><?= e($trx['no_faktur']) ?></code></td>
                            <td class="small nowrap"><?= e(tanggal_id($trx['tanggal_transaksi'])) ?></td>
                            <td class="small"><?= e($trx['nama_toko']) ?></td>
                            <td class="small"><?= e($trx['kasir']) ?></td>
                            <td class="num"><?= (int) $trx['jumlah_item'] ?></td>
                            <td><span class="badge badge-info"><?= e($trx['metode_pembayaran']) ?></span></td>
                            <td class="num strong"><?= e(rupiah($trx['total_bayar'])) ?></td>
                            <td class="num"><a class="btn btn-outline btn-sm" href="<?= e(url('kasir/struk.php?id=' . $trx['id_penjualan'])) ?>">Struk</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <div class="card-foot">
        <div class="small muted">ℹ️ Total penjualan bersih sudah memperhitungkan retur yang disetujui Super Admin. Retur yang masih menunggu belum mengurangi total.</div>
    </div>
</div>

<!-- Modal Reset Transaksi -->
<div class="modal-backdrop" id="modalReset">
    <div class="modal" style="max-width:520px">
        <div class="modal-head">
            <div>
                <h3>🔄 Reset Riwayat Transaksi</h3>
                <div class="sub">Kosongkan total penjualan & riwayat transaksi dari awal</div>
            </div>
            <button class="modal-close" type="button" onclick="tutupModalReset()">✕</button>
        </div>
        <form method="post" action="<?= e(url('admin/toko.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="reset_transaksi">
            <input type="hidden" name="redirect" value="admin/penjualan.php">
            <div class="modal-body">
                <div class="alert alert-warning mb-2" style="font-size:13px">
                    <span>⚠️</span>
                    <div>
                        <b>Perhatian:</b> Tindakan ini akan <b>menghapus seluruh riwayat transaksi</b> (penjualan kasir, rincian nota, retur, pencatatan waste, dan riwayat stok masuk).
                        <br><br>Total penjualan dan statistik omzet akan <b>kembali Rp 0</b> persis seperti sistem/toko baru dibuat.
                    </div>
                </div>

                <div class="form-group mb-2">
                    <label>Pilih Toko Yang Ingin Direset <span class="req">*</span></label>
                    <select class="input" name="id_toko" id="resetIdToko" required>
                        <option value="0">🌐 SEMUA TOKO (Reset Seluruh Sistem)</option>
                        <?php foreach ($tokoList as $t): ?>
                            <option value="<?= (int) $t['id_toko'] ?>" <?= $filterToko === (int)$t['id_toko'] ? 'selected' : '' ?>>🏪 <?= e($t['nama_toko']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-2">
                    <label class="check">
                        <input type="checkbox" name="reset_stok" value="1">
                        <b>Reset juga stok semua produk menjadi 0</b>
                    </label>
                    <div class="form-hint">Jika tidak dicentang, daftar produk, kategori, harga, dan sisa stok yang ada tetap aman.</div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-outline" type="button" onclick="tutupModalReset()">Batal</button>
                <button class="btn btn-danger" type="submit"
                    data-confirm="APAKAH ANDA YAKIN? Seluruh transaksi yang dipilih akan dihapus permanen dan total penjualan kembali ke 0. Tindakan ini TIDAK BISA dibatalkan!">
                    Ya, Reset Transaksi
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function bukaModalReset(idToko) {
    var modal = document.getElementById('modalReset');
    var select = document.getElementById('resetIdToko');
    if (select && typeof idToko !== 'undefined' && idToko !== null) {
        select.value = idToko;
    }
    if (modal) {
        modal.classList.add('open');
    }
}
function tutupModalReset() {
    var modal = document.getElementById('modalReset');
    if (modal) {
        modal.classList.remove('open');
    }
}
document.addEventListener('click', function (ev) {
    var modal = document.getElementById('modalReset');
    if (modal && ev.target === modal) {
        modal.classList.remove('open');
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
