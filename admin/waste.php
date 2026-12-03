<?php
/**
 * Waste / Sortir per toko (Super Admin).
 * Mengurangi stok tanpa dihitung sebagai penjualan.
 */
require_once __DIR__ . '/../config/config.php';
$user = require_super_admin();
$pdo = db();

$tokoList = toko_picker_list($pdo);
$idToko = to_int(g('toko'));
if (is_post() && $idToko <= 0) {
    $idToko = to_int(p('id_toko'));
}
$toko = $idToko > 0 ? q_row($pdo, 'SELECT * FROM tb_toko WHERE id_toko = ?', [$idToko]) : null;

if ($idToko > 0 && !$toko) {
    flash('error', 'Toko yang dipilih tidak ditemukan.');
    redirect('admin/waste.php');
}
if (!$toko) {
    $pickerBase   = 'admin/waste.php';
    $pickerTitle  = 'Waste / Sortir — Pilih Toko';
    $pickerDesc   = 'Pilih toko yang stok buahnya akan dikurangi karena busuk, susut, atau cacat.';
    $pickerCta    = 'Catat waste toko ini';
    $pageTitle    = 'Waste / Sortir';
    $pageSubtitle = 'Pilih toko';
    $active       = 'waste';
    require __DIR__ . '/_pilih_toko.php';
    exit;
}

$errors = [];
$form = ['id_produk' => '', 'jumlah' => '', 'alasan' => ''];

if (is_post()) {
    csrf_check();
    if (p('aksi') === 'simpan') {
        $idProduk = to_int(p('id_produk'));
        $jumlah   = to_decimal(p('jumlah'));
        $alasan   = p('alasan');
        $form = ['id_produk' => (string) $idProduk, 'jumlah' => (string) $jumlah, 'alasan' => $alasan];

        $produk = q_row($pdo, 'SELECT * FROM tb_produk WHERE id_produk = ? AND id_toko = ? AND is_parsel = 0', [$idProduk, $idToko]);
        if (!$produk) {
            $errors[] = 'Produk tidak valid (parsel tidak memiliki stok sendiri).';
        }
        if ($jumlah <= 0) {
            $errors[] = 'Jumlah rusak harus lebih dari 0.';
        }
        if ($alasan === '') {
            $errors[] = 'Alasan wajib diisi (mis. busuk, susut, cacat pengiriman).';
        }
        if (strlen($alasan) > 255) {
            $alasan = substr($alasan, 0, 255);
        }
        if (!$errors && $jumlah > (float) $produk['stok']) {
            $errors[] = 'Jumlah rusak melebihi stok tersedia (' . fmt_qty($produk['stok']) . ' ' . $produk['tipe_satuan'] . ').';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $upd = $pdo->prepare('UPDATE tb_produk SET stok = stok - ? WHERE id_produk = ? AND id_toko = ? AND stok >= ?');
                $upd->execute([$jumlah, $idProduk, $idToko, $jumlah]);
                if ($upd->rowCount() === 0) {
                    throw new RuntimeException('Stok tidak mencukupi (mungkin baru berubah). Muat ulang halaman.');
                }
                $ins = $pdo->prepare(
                    'INSERT INTO tb_waste_buang (id_toko, id_produk, jumlah_rusak, tanggal, alasan, id_user)
                     VALUES (?, ?, ?, NOW(), ?, ?)'
                );
                $ins->execute([$idToko, $idProduk, $jumlah, $alasan, $user['id_user']]);
                $pdo->commit();
                flash('success', 'Waste "' . $produk['nama_buah'] . '" tercatat ' . fmt_qty($jumlah) . ' ' . $produk['tipe_satuan'] . '. Stok telah dikurangi.');
                redirect('admin/waste.php?toko=' . $idToko);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Gagal mencatat waste: ' . $ex->getMessage();
            }
        }
    }
}

$produkList = q_all($pdo,
    'SELECT * FROM tb_produk WHERE id_toko = ? AND is_parsel = 0 AND aktif = 1 AND stok > 0 ORDER BY nama_buah',
    [$idToko]
);

$riwayat = q_all($pdo,
    'SELECT w.*, p.nama_buah, p.tipe_satuan, p.harga_beli, u.nama AS petugas
     FROM tb_waste_buang w
     JOIN tb_produk p ON p.id_produk = w.id_produk
     JOIN tb_user u ON u.id_user = w.id_user
     WHERE w.id_toko = ?
     ORDER BY w.tanggal DESC, w.id_waste DESC LIMIT 40',
    [$idToko]
);

$ringkas = q_row($pdo,
    'SELECT COUNT(*) AS jumlah_catatan, COALESCE(SUM(w.jumlah_rusak),0) AS total_qty,
            COALESCE(SUM(w.jumlah_rusak * p.harga_beli),0) AS total_rugi
     FROM tb_waste_buang w
     JOIN tb_produk p ON p.id_produk = w.id_produk
     WHERE w.id_toko = ? AND DATE_FORMAT(w.tanggal, "%Y-%m") = DATE_FORMAT(CURDATE(), "%Y-%m")',
    [$idToko]
) ?: ['jumlah_catatan' => 0, 'total_qty' => 0, 'total_rugi' => 0];

$pageTitle = 'Waste / Sortir';
$pageSubtitle = $toko['nama_toko'] . ' · catat buah busuk dan susut';
$active = 'waste';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Waste &amp; Sortir — <?= e($toko['nama_toko']) ?></h1>
        <p>Catat buah rusak agar stok berkurang tanpa dianggap sebagai penjualan. Hanya Super Admin yang dapat mengurangi stok.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/penjualan.php')) ?>">💰 Total Penjualan</a>
        <a class="btn btn-outline" href="<?= e(url('admin/waste.php')) ?>">🏪 Ganti Toko</a>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card accent-red">
        <div class="stat-label">Kerugian Bulan Ini</div>
        <div class="stat-value"><?= e(rupiah($ringkas['total_rugi'])) ?></div>
        <div class="stat-meta">Estimasi dari harga beli</div>
        <div class="stat-ico">💸</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="stat-label">Total Buah Terbuang</div>
        <div class="stat-value"><?= e(fmt_qty($ringkas['total_qty'])) ?></div>
        <div class="stat-meta">Campuran satuan kg/pcs/pack</div>
        <div class="stat-ico">🗑️</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Catatan Waste</div>
        <div class="stat-value"><?= (int) $ringkas['jumlah_catatan'] ?></div>
        <div class="stat-meta">Bulan berjalan</div>
        <div class="stat-ico">📝</div>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error"><span>⛔</span><div><?= e(implode(' ', $errors)) ?></div></div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-head">
        <div>
            <h2>Catat Waste Baru</h2>
            <div class="sub">Stok produk akan langsung dikurangi.</div>
        </div>
    </div>
    <div class="card-body">
        <form method="post" action="<?= e(url('admin/waste.php?toko=' . $idToko)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
            <div class="form-grid three">
                <div class="form-group" style="grid-column: span 2">
                    <label>Produk <span class="req">*</span></label>
                    <select class="input" name="id_produk" required>
                        <option value="">— Pilih produk —</option>
                        <?php foreach ($produkList as $pr): ?>
                            <option value="<?= (int) $pr['id_produk'] ?>" <?= (string) $pr['id_produk'] === $form['id_produk'] ? 'selected' : '' ?>>
                                <?= e($pr['nama_buah']) ?> — stok <?= e(fmt_qty($pr['stok'])) ?> <?= e($pr['tipe_satuan']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$produkList): ?><div class="form-hint">Semua stok kosong — tidak ada yang bisa dicatat.</div><?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Jumlah Rusak <span class="req">*</span></label>
                    <input class="input" type="number" step="any" min="0.001" name="jumlah" value="<?= e($form['jumlah']) ?>" required>
                    <div class="form-hint">Gunakan satuan produk (kg/pcs/pack).</div>
                </div>
                <div class="form-group full">
                    <label>Alasan <span class="req">*</span></label>
                    <input class="input" type="text" name="alasan" value="<?= e($form['alasan']) ?>" placeholder="cth. Busuk, susut, cacat pengiriman, terlalu matang" required>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-danger" type="submit" <?= !$produkList ? 'disabled' : '' ?>>🗑️ Simpan Catatan Waste</button>
                <span class="small muted">Tidak dihitung sebagai penjualan di laporan omzet.</span>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Riwayat Waste</h2>
            <div class="sub">40 catatan terakhir</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$riwayat): ?>
            <div class="empty"><span class="empty-ico">✅</span>Belum ada catatan waste. Pertahankan!</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Tanggal</th><th>Produk</th><th class="num">Jumlah</th><th class="num">Nilai Rugi</th><th>Alasan</th><th>Petugas</th></tr></thead>
                    <tbody>
                    <?php foreach ($riwayat as $r): ?>
                        <tr>
                            <td class="small nowrap"><?= e(tanggal_id($r['tanggal'])) ?></td>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava"><?= emoji_buah($r['nama_buah']) ?></span>
                                    <span class="strong"><?= e($r['nama_buah']) ?></span>
                                </div>
                            </td>
                            <td class="num"><span class="badge badge-danger">-<?= e(fmt_qty($r['jumlah_rusak'])) ?> <?= e($r['tipe_satuan']) ?></span></td>
                            <td class="num strong"><?= e(rupiah((float) $r['jumlah_rusak'] * (float) $r['harga_beli'])) ?></td>
                            <td class="small"><?= e($r['alasan']) ?></td>
                            <td class="small muted"><?= e($r['petugas']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
