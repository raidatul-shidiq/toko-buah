<?php
/**
 * Persetujuan retur / koreksi transaksi (Super Admin).
 *
 * Admin (kasir) hanya dapat MENGAJUKAN retur. Halaman ini adalah satu-satunya tempat
 * retur dapat disetujui, stok dikembalikan, dan penjualan bersih disesuaikan.
 */
require_once __DIR__ . '/../config/config.php';
$user = require_super_admin();
$pdo = db();

$statusFilter = g('status');
if (!in_array($statusFilter, ['menunggu', 'disetujui', 'ditolak'], true)) {
    $statusFilter = '';
}
$tokoFilter = to_int(g('toko'));

if (is_post()) {
    csrf_check();
    if (p('aksi') === 'proses') {
        $idRetur = to_int(p('id_retur'));
        $keputusan = p('keputusan');
        $catatan = p('catatan_admin');
        if (strlen($catatan) > 255) {
            $catatan = substr($catatan, 0, 255);
        }

        if (!in_array($keputusan, ['setuju', 'tolak'], true)) {
            flash('error', 'Keputusan retur tidak valid.');
            redirect('admin/retur.php');
        }

        try {
            $pdo->beginTransaction();
            $retur = q_row($pdo,
                'SELECT r.*, p.is_parsel, p.nama_buah AS produk_nama
                 FROM tb_retur r
                 JOIN tb_produk p ON p.id_produk = r.id_produk
                 WHERE r.id_retur = ? FOR UPDATE',
                [$idRetur]
            );
            if (!$retur) {
                throw new RuntimeException('Permintaan retur tidak ditemukan.');
            }
            if ($retur['status'] !== 'menunggu') {
                throw new RuntimeException('Retur ini sudah diproses sebelumnya.');
            }

            if ($keputusan === 'setuju') {
                $detail = q_row($pdo, 'SELECT * FROM tb_detail_penjualan WHERE id_detail = ? FOR UPDATE', [(int) $retur['id_detail']]);
                if (!$detail) {
                    throw new RuntimeException('Rincian transaksi retur tidak ditemukan.');
                }
                $sudahRetur = (float) q_val($pdo,
                    "SELECT COALESCE(SUM(jumlah),0) FROM tb_retur
                     WHERE id_detail = ? AND status = 'disetujui' AND id_retur <> ?",
                    [(int) $retur['id_detail'], $idRetur]
                );
                if ($sudahRetur + (float) $retur['jumlah'] > (float) $detail['jumlah'] + 0.0001) {
                    throw new RuntimeException('Jumlah retur melebihi jumlah item yang dijual. Sisa yang bisa diretur: ' .
                        fmt_qty(max(0, (float) $detail['jumlah'] - $sudahRetur)) . ' ' . $detail['tipe_satuan'] . '.');
                }

                // Kembalikan stok ke toko asal (parsel dikembalikan ke komponennya).
                if ((int) $retur['is_parsel'] === 1) {
                    $komponen = q_all($pdo,
                        'SELECT pi.id_produk, pi.jumlah FROM tb_parsel_item pi
                         JOIN tb_produk p ON p.id_produk = pi.id_parsel
                         WHERE pi.id_parsel = ? AND p.id_toko = ?',
                        [(int) $retur['id_produk'], (int) $retur['id_toko']]
                    );
                    if (!$komponen) {
                        throw new RuntimeException('Komponen parsel tidak ditemukan, stok tidak dapat dikembalikan.');
                    }
                    $upd = $pdo->prepare('UPDATE tb_produk SET stok = stok + ? WHERE id_produk = ? AND id_toko = ?');
                    foreach ($komponen as $kom) {
                        $upd->execute([
                            (float) $retur['jumlah'] * (float) $kom['jumlah'],
                            (int) $kom['id_produk'],
                            (int) $retur['id_toko'],
                        ]);
                    }
                } else {
                    $upd = $pdo->prepare('UPDATE tb_produk SET stok = stok + ? WHERE id_produk = ? AND id_toko = ?');
                    $upd->execute([(float) $retur['jumlah'], (int) $retur['id_produk'], (int) $retur['id_toko']]);
                }

                $stmt = $pdo->prepare(
                    "UPDATE tb_retur SET status = 'disetujui', id_admin = ?, catatan_admin = ?, diproses_at = NOW()
                     WHERE id_retur = ? AND status = 'menunggu'"
                );
                $stmt->execute([$user['id_user'], $catatan !== '' ? $catatan : null, $idRetur]);
                $pdo->commit();
                flash('success', 'Retur ' . $retur['nama_produk'] . ' sejumlah ' . fmt_qty($retur['jumlah']) . ' ' . $retur['tipe_satuan'] . ' disetujui. Stok sudah dikembalikan dan total penjualan disesuaikan.');
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE tb_retur SET status = 'ditolak', id_admin = ?, catatan_admin = ?, diproses_at = NOW()
                     WHERE id_retur = ? AND status = 'menunggu'"
                );
                $stmt->execute([$user['id_user'], $catatan !== '' ? $catatan : null, $idRetur]);
                $pdo->commit();
                flash('success', 'Permintaan retur ditolak. Stok dan penjualan tidak berubah.');
            }
            redirect('admin/retur.php');
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', $ex->getMessage());
            redirect('admin/retur.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', 'Gagal memproses retur: ' . $ex->getMessage());
            redirect('admin/retur.php');
        }
    }
}

$where = ['1 = 1'];
$params = [];
if ($statusFilter !== '') {
    $where[] = 'r.status = ?';
    $params[] = $statusFilter;
}
if ($tokoFilter > 0) {
    $where[] = 'r.id_toko = ?';
    $params[] = $tokoFilter;
}

$returList = q_all($pdo,
    "SELECT r.*, t.nama_toko, pj.no_faktur, pj.tanggal_transaksi,
            u.nama AS pemohon, admin.nama AS admin_nama,
            d.harga_satuan, d.biaya_potong
     FROM tb_retur r
     JOIN tb_toko t ON t.id_toko = r.id_toko
     JOIN tb_penjualan pj ON pj.id_penjualan = r.id_penjualan
     JOIN tb_detail_penjualan d ON d.id_detail = r.id_detail
     JOIN tb_user u ON u.id_user = r.id_pemohon
     LEFT JOIN tb_user admin ON admin.id_user = r.id_admin
     WHERE " . implode(' AND ', $where) . "
     ORDER BY FIELD(r.status, 'menunggu', 'disetujui', 'ditolak'), r.created_at DESC
     LIMIT 200",
    $params
);

$ringkas = q_row($pdo,
    "SELECT
        SUM(status = 'menunggu') AS menunggu,
        SUM(status = 'disetujui') AS disetujui,
        SUM(status = 'ditolak') AS ditolak,
        COALESCE(SUM(CASE WHEN status = 'disetujui' THEN nominal ELSE 0 END),0) AS nominal_setuju
     FROM tb_retur"
) ?: ['menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0, 'nominal_setuju' => 0];

$tokoList = q_all($pdo, 'SELECT id_toko, nama_toko FROM tb_toko ORDER BY nama_toko');

$pageTitle = 'Persetujuan Retur';
$pageSubtitle = 'Admin mengajukan, Super Admin memutuskan';
$active = 'retur';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Persetujuan Retur</h1>
        <p>Admin tidak dapat langsung membatalkan atau mengoreksi transaksi. Semua retur harus disetujui di halaman ini.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/penjualan.php')) ?>">💰 Total Penjualan</a>
    </div>
</div>

<div class="retur-note">
    <span class="rn-ico">↩️</span>
    <div>
        <b>Alur retur:</b> Admin mengajukan retur (mis. salah input 2 kg padahal pesanan 3 kg) → Super Admin memeriksa →
        jika <b>disetujui</b>, stok dikembalikan dan penjualan bersih otomatis dikurangi. Jika <b>ditolak</b>, tidak ada perubahan stok maupun penjualan.
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card accent-amber">
        <div class="stat-label">Menunggu Persetujuan</div>
        <div class="stat-value"><?= (int) $ringkas['menunggu'] ?></div>
        <div class="stat-meta">Perlu keputusan Super Admin</div>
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
        <div class="stat-meta">Tidak mengubah data</div>
        <div class="stat-ico">⛔</div>
    </div>
    <div class="stat-card accent-blue">
        <div class="stat-label">Nilai Retur Disetujui</div>
        <div class="stat-value"><?= e(rupiah($ringkas['nominal_setuju'])) ?></div>
        <div class="stat-meta">Pengurang total penjualan</div>
        <div class="stat-ico">💸</div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Daftar Permintaan Retur</h2>
            <div class="sub"><?= count($returList) ?> permintaan ditampilkan</div>
        </div>
        <form method="get" action="<?= e(url('admin/retur.php')) ?>" class="filter-bar">
            <div class="form-group">
                <select class="input" name="status">
                    <option value="">Semua status</option>
                    <option value="menunggu" <?= $statusFilter === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= $statusFilter === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="ditolak" <?= $statusFilter === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                </select>
            </div>
            <div class="form-group">
                <select class="input" name="toko">
                    <option value="0">Semua toko</option>
                    <?php foreach ($tokoList as $t): ?>
                        <option value="<?= (int) $t['id_toko'] ?>" <?= $tokoFilter === (int) $t['id_toko'] ? 'selected' : '' ?>><?= e($t['nama_toko']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-outline" type="submit">Filter</button>
            <?php if ($statusFilter !== '' || $tokoFilter > 0): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/retur.php')) ?>">Reset</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body tight">
        <?php if (!$returList): ?>
            <div class="empty"><span class="empty-ico">↩️</span>Tidak ada permintaan retur.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Toko / Faktur</th>
                        <th>Barang</th>
                        <th class="num">Jumlah</th>
                        <th class="num">Nilai Retur</th>
                        <th>Alasan</th>
                        <th>Pemohon</th>
                        <th>Status</th>
                        <th class="num">Keputusan</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($returList as $r): ?>
                        <tr>
                            <td class="small nowrap"><?= e(tanggal_id($r['created_at'])) ?></td>
                            <td>
                                <div class="strong"><?= e($r['nama_toko']) ?></div>
                                <div class="small muted"><code><?= e($r['no_faktur']) ?></code></div>
                            </td>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava"><?= emoji_buah($r['nama_produk']) ?></span>
                                    <div>
                                        <div class="strong"><?= e($r['nama_produk']) ?></div>
                                        <div class="small muted"><?= e(rupiah($r['harga_satuan'])) ?> / <?= e($r['tipe_satuan']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="num"><span class="badge badge-warning"><?= e(fmt_qty($r['jumlah'])) ?> <?= e($r['tipe_satuan']) ?></span></td>
                            <td class="num strong"><?= e(rupiah($r['nominal'])) ?></td>
                            <td class="small" style="max-width:200px"><?= e($r['alasan']) ?></td>
                            <td class="small"><?= e($r['pemohon']) ?></td>
                            <td>
                                <span class="badge <?= e(retur_status_class($r['status'])) ?>"><?= e(retur_status_label($r['status'])) ?></span>
                                <?php if ($r['diproses_at']): ?>
                                    <div class="small muted"><?= e(tanggal_id($r['diproses_at'], false)) ?><?= $r['admin_nama'] ? ' · ' . e($r['admin_nama']) : '' ?></div>
                                <?php endif; ?>
                                <?php if ($r['catatan_admin']): ?>
                                    <div class="small muted">Catatan: <?= e($r['catatan_admin']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="num">
                                <?php if ($r['status'] === 'menunggu'): ?>
                                    <form method="post" action="<?= e(url('admin/retur.php')) ?>" class="flex" style="gap:6px;justify-content:flex-end">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="proses">
                                        <input type="hidden" name="id_retur" value="<?= (int) $r['id_retur'] ?>">
                                        <input class="input" type="text" name="catatan_admin" placeholder="Catatan (opsional)" style="min-width:130px;padding:6px 8px;font-size:12px">
                                        <button class="btn btn-success btn-sm" type="submit" name="keputusan" value="setuju"
                                            data-confirm="Setujui retur ini? Stok akan dikembalikan dan penjualan bersih berkurang.">Setujui</button>
                                        <button class="btn btn-danger btn-sm" type="submit" name="keputusan" value="tolak"
                                            data-confirm="Tolak permintaan retur ini?">Tolak</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted">—</span>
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
        <div class="small muted">ℹ️ Menyetujui retur mengembalikan stok barang (termasuk komponen parsel) dan mengurangi total penjualan bersih toko terkait.</div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
