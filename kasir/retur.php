<?php
/**
 * Pengajuan retur / koreksi transaksi oleh kasir.
 *
 * Kasir HANYA dapat mengajukan. Persetujuan, pengembalian stok, dan penyesuaian
 * penjualan dilakukan Super Admin melalui admin/retur.php.
 */
require_once __DIR__ . '/../config/config.php';
$user = require_toko();
$pdo = db();
$idToko = (int) $user['id_toko'];
$toko = current_toko();

if (!$toko) {
    flash('error', 'Data toko tidak ditemukan.');
    redirect('toko/dashboard.php');
}

if (is_post()) {
    csrf_check();
    if (p('aksi') === 'ajukan') {
        $idPenjualan = to_int(p('id_penjualan'));
        $idDetail    = to_int(p('id_detail'));
        $jumlah      = to_decimal(p('jumlah'));
        $alasan      = p('alasan');

        try {
            if ($jumlah <= 0) {
                throw new RuntimeException('Jumlah yang diretur harus lebih dari 0.');
            }
            if ($alasan === '') {
                throw new RuntimeException('Alasan retur wajib diisi (mis. salah input berat).');
            }
            if (strlen($alasan) > 255) {
                $alasan = substr($alasan, 0, 255);
            }

            $pdo->beginTransaction();
            $sale = q_row($pdo,
                'SELECT * FROM tb_penjualan WHERE id_penjualan = ? AND id_toko = ? FOR UPDATE',
                [$idPenjualan, $idToko]
            );
            if (!$sale) {
                throw new RuntimeException('Transaksi tidak ditemukan pada toko ini.');
            }
            $detail = q_row($pdo, 'SELECT * FROM tb_detail_penjualan WHERE id_detail = ? AND id_penjualan = ?', [$idDetail, $idPenjualan]);
            if (!$detail) {
                throw new RuntimeException('Rincian barang pada transaksi tidak ditemukan.');
            }

            $sudah = (float) q_val($pdo,
                "SELECT COALESCE(SUM(jumlah),0) FROM tb_retur
                 WHERE id_detail = ? AND status IN ('menunggu','disetujui')",
                [$idDetail]
            );
            $sisa = (float) $detail['jumlah'] - $sudah;
            if ($jumlah > $sisa + 0.0001) {
                throw new RuntimeException('Jumlah retur melebihi sisa yang bisa diretur (' . fmt_qty(max(0, $sisa)) . ' ' . $detail['tipe_satuan'] . ').');
            }

            // Nilai retur mengikuti porsi subtotal item setelah diskon transaksi.
            $rasio = (float) $sale['subtotal'] > 0 ? ((float) $sale['total_bayar'] / (float) $sale['subtotal']) : 1.0;
            $nilaiKotor = ((float) $detail['subtotal'] / max(0.001, (float) $detail['jumlah'])) * $jumlah;
            $nominal = round(max(0, $nilaiKotor * $rasio), 2);

            $ins = $pdo->prepare(
                'INSERT INTO tb_retur
                 (id_toko, id_penjualan, id_detail, id_produk, nama_produk, tipe_satuan, jumlah, nominal, alasan, status, id_pemohon)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $idToko, $idPenjualan, $idDetail, (int) $detail['id_produk'],
                $detail['nama_produk'], $detail['tipe_satuan'], $jumlah, $nominal,
                $alasan, 'menunggu', (int) $user['id_user'],
            ]);
            $pdo->commit();
            flash('success', 'Permintaan retur dikirim ke Super Admin. Stok dan penjualan belum berubah sampai disetujui.');
            redirect('kasir/retur.php?penjualan=' . $idPenjualan);
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', $ex->getMessage());
            redirect('kasir/retur.php?penjualan=' . $idPenjualan);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', 'Gagal mengajukan retur: ' . $ex->getMessage());
            redirect('kasir/retur.php');
        }
    }
}

$idPenjualanAktif = to_int(g('penjualan'));
$penjualanAktif = null;
$detailAktif = [];
if ($idPenjualanAktif > 0) {
    $penjualanAktif = q_row($pdo,
        'SELECT p.*, u.nama AS kasir FROM tb_penjualan p JOIN tb_user u ON u.id_user = p.id_kasir
         WHERE p.id_penjualan = ? AND p.id_toko = ?',
        [$idPenjualanAktif, $idToko]
    );
    if ($penjualanAktif) {
        $detailAktif = q_all($pdo,
            "SELECT d.*,
                COALESCE((SELECT SUM(r.jumlah) FROM tb_retur r
                          WHERE r.id_detail = d.id_detail AND r.status IN ('menunggu','disetujui')),0) AS sudah_retur
             FROM tb_detail_penjualan d
             WHERE d.id_penjualan = ?
             ORDER BY d.id_detail",
            [$idPenjualanAktif]
        );
    }
}

$penjualanList = q_all($pdo,
    "SELECT p.*, u.nama AS kasir,
        (SELECT COUNT(*) FROM tb_detail_penjualan d WHERE d.id_penjualan = p.id_penjualan) AS jumlah_item,
        (SELECT COUNT(*) FROM tb_retur r WHERE r.id_penjualan = p.id_penjualan) AS jumlah_retur
     FROM tb_penjualan p
     JOIN tb_user u ON u.id_user = p.id_kasir
     WHERE p.id_toko = ?
     ORDER BY p.tanggal_transaksi DESC, p.id_penjualan DESC LIMIT 60",
    [$idToko]
);

$riwayat = q_all($pdo,
    'SELECT r.*, pj.no_faktur, admin.nama AS admin_nama
     FROM tb_retur r
     JOIN tb_penjualan pj ON pj.id_penjualan = r.id_penjualan
     LEFT JOIN tb_user admin ON admin.id_user = r.id_admin
     WHERE r.id_toko = ?
     ORDER BY r.created_at DESC LIMIT 60',
    [$idToko]
);

$ringkas = q_row($pdo,
    "SELECT
        SUM(status = 'menunggu') AS menunggu,
        SUM(status = 'disetujui') AS disetujui,
        SUM(status = 'ditolak') AS ditolak
     FROM tb_retur WHERE id_toko = ?",
    [$idToko]
) ?: ['menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0];

$pageTitle = 'Retur / Koreksi';
$pageSubtitle = 'Ajukan retur transaksi, tunggu persetujuan Super Admin';
$active = 'retur';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Retur / Koreksi Transaksi</h1>
        <p><?= e($toko['nama_toko']) ?> · pengajuan retur diteruskan ke Super Admin, Admin tidak dapat memproses sendiri.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('kasir/pos.php')) ?>">🧾 Kasir</a>
        <a class="btn btn-outline" href="<?= e(url('toko/dashboard.php')) ?>">🏠 Dashboard</a>
    </div>
</div>

<div class="retur-note">
    <span class="rn-ico">⚠️</span>
    <div>
        <b>Penting:</b> jika salah input jumlah/berat (misalnya pelanggan pesan 3 kg tetapi kasir memasukkan 2 kg),
        kasir <b>tidak boleh langsung retur</b>. Ajukan retur di halaman ini, lalu Super Admin yang menyetujui.
        Setelah disetujui, stok dikembalikan dan total penjualan toko otomatis disesuaikan.
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card accent-amber">
        <div class="stat-label">Menunggu Super Admin</div>
        <div class="stat-value"><?= (int) $ringkas['menunggu'] ?></div>
        <div class="stat-meta">Belum disetujui</div>
        <div class="stat-ico">⏳</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Disetujui</div>
        <div class="stat-value"><?= (int) $ringkas['disetujui'] ?></div>
        <div class="stat-meta">Stok sudah dikembalikan</div>
        <div class="stat-ico">✅</div>
    </div>
    <div class="stat-card accent-red">
        <div class="stat-label">Ditolak</div>
        <div class="stat-value"><?= (int) $ringkas['ditolak'] ?></div>
        <div class="stat-meta">Tidak ada perubahan</div>
        <div class="stat-ico">⛔</div>
    </div>
</div>

<?php if ($penjualanAktif): ?>
    <div class="card mb-3">
        <div class="card-head">
            <div>
                <h2>Ajukan Retur — <?= e($penjualanAktif['no_faktur']) ?></h2>
                <div class="sub">
                    <?= e(tanggal_id($penjualanAktif['tanggal_transaksi'])) ?> · kasir <?= e($penjualanAktif['kasir']) ?>
                    · total <?= e(rupiah($penjualanAktif['total_bayar'])) ?>
                </div>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('kasir/retur.php')) ?>">✕ Tutup</a>
        </div>
        <div class="card-body tight">
            <?php if (!$detailAktif): ?>
                <div class="empty"><span class="empty-ico">🧾</span>Tidak ada rincian barang pada transaksi ini.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead>
                        <tr>
                            <th>Barang</th>
                            <th class="num">Jumlah Dibeli</th>
                            <th class="num">Sudah Diajukan/Disetujui</th>
                            <th class="num">Sisa Bisa Diretur</th>
                            <th class="num">Ajukan Retur</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($detailAktif as $d): ?>
                            <?php $sisa = max(0, (float) $d['jumlah'] - (float) $d['sudah_retur']); ?>
                            <tr>
                                <td>
                                    <div class="tbl-title">
                                        <span class="produk-ava"><?= emoji_buah($d['nama_produk']) ?></span>
                                        <div>
                                            <div class="strong"><?= e($d['nama_produk']) ?></div>
                                            <div class="small muted"><?= e(rupiah($d['harga_satuan'])) ?> / <?= e($d['tipe_satuan']) ?> · subtotal <?= e(rupiah($d['subtotal'])) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="num"><?= e(fmt_qty($d['jumlah'])) ?> <?= e($d['tipe_satuan']) ?></td>
                                <td class="num"><?= e(fmt_qty($d['sudah_retur'])) ?> <?= e($d['tipe_satuan']) ?></td>
                                <td class="num">
                                    <span class="badge <?= $sisa > 0 ? 'badge-success' : 'badge-muted' ?>">
                                        <?= e(fmt_qty($sisa)) ?> <?= e($d['tipe_satuan']) ?>
                                    </span>
                                </td>
                                <td class="num">
                                    <?php if ($sisa > 0): ?>
                                        <form method="post" action="<?= e(url('kasir/retur.php')) ?>" class="flex" style="gap:6px;justify-content:flex-end">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="ajukan">
                                            <input type="hidden" name="id_penjualan" value="<?= (int) $penjualanAktif['id_penjualan'] ?>">
                                            <input type="hidden" name="id_detail" value="<?= (int) $d['id_detail'] ?>">
                                            <input class="input" type="number" name="jumlah" step="<?= $d['tipe_satuan'] === 'kg' ? '0.001' : '1' ?>" min="<?= $d['tipe_satuan'] === 'kg' ? '0.001' : '1' ?>" max="<?= e($sisa) ?>" value="<?= e($sisa) ?>" required style="width:90px;padding:6px 8px;font-size:12px">
                                            <input class="input" type="text" name="alasan" placeholder="Alasan, mis. salah input berat" required style="min-width:170px;padding:6px 8px;font-size:12px">
                                            <button class="btn btn-warning btn-sm" type="submit" data-confirm="Kirim permintaan retur ke Super Admin?">Ajukan</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">Sudah diajukan semua</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-foot">
            <div class="small muted">Pengajuan belum mengubah stok maupun total penjualan. Perubahan hanya terjadi setelah Super Admin menyetujui.</div>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Pilih Transaksi</h2>
            <div class="sub">60 transaksi terakhir di toko ini</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$penjualanList): ?>
            <div class="empty"><span class="empty-ico">🧾</span>Belum ada transaksi.<br><a class="btn btn-primary btn-sm mt-2" href="<?= e(url('kasir/pos.php')) ?>">Buka Kasir</a></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Faktur</th><th>Waktu</th><th>Kasir</th><th class="num">Item</th><th class="num">Total</th><th class="num">Retur</th><th class="num">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($penjualanList as $trx): ?>
                        <tr>
                            <td><code><?= e($trx['no_faktur']) ?></code></td>
                            <td class="small nowrap"><?= e(tanggal_id($trx['tanggal_transaksi'])) ?></td>
                            <td class="small"><?= e($trx['kasir']) ?></td>
                            <td class="num"><?= (int) $trx['jumlah_item'] ?></td>
                            <td class="num strong"><?= e(rupiah($trx['total_bayar'])) ?></td>
                            <td class="num"><?= (int) $trx['jumlah_retur'] > 0 ? '<span class="badge badge-warning">' . (int) $trx['jumlah_retur'] . '</span>' : '<span class="muted">—</span>' ?></td>
                            <td class="num">
                                <a class="btn btn-outline btn-sm" href="<?= e(url('kasir/retur.php?penjualan=' . $trx['id_penjualan'])) ?>">Pilih / Retur</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card mt-2">
    <div class="card-head">
        <div>
            <h2>Riwayat Pengajuan Retur</h2>
            <div class="sub">60 pengajuan terakhir</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$riwayat): ?>
            <div class="empty"><span class="empty-ico">↩️</span>Belum ada pengajuan retur.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Waktu</th><th>Faktur</th><th>Barang</th><th class="num">Jumlah</th><th class="num">Nilai</th><th>Alasan</th><th>Status</th><th>Catatan Super Admin</th></tr></thead>
                    <tbody>
                    <?php foreach ($riwayat as $r): ?>
                        <tr>
                            <td class="small nowrap"><?= e(tanggal_id($r['created_at'])) ?></td>
                            <td class="small"><code><?= e($r['no_faktur']) ?></code></td>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava"><?= emoji_buah($r['nama_produk']) ?></span>
                                    <span class="strong"><?= e($r['nama_produk']) ?></span>
                                </div>
                            </td>
                            <td class="num"><?= e(fmt_qty($r['jumlah'])) ?> <?= e($r['tipe_satuan']) ?></td>
                            <td class="num"><?= e(rupiah($r['nominal'])) ?></td>
                            <td class="small"><?= e($r['alasan']) ?></td>
                            <td><span class="badge <?= e(retur_status_class($r['status'])) ?>"><?= e(retur_status_label($r['status'])) ?></span></td>
                            <td class="small muted">
                                <?= e($r['catatan_admin'] ?: '—') ?>
                                <?php if ($r['diproses_at']): ?><div><?= e(tanggal_id($r['diproses_at'], false)) ?><?= $r['admin_nama'] ? ' · ' . e($r['admin_nama']) : '' ?></div><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
