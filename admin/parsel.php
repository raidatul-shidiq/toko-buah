<?php
/**
 * Paket parsel per toko (Super Admin).
 */
require_once __DIR__ . '/../config/config.php';
require_super_admin();
$pdo = db();

$tokoList = toko_picker_list($pdo);
$idToko = to_int(g('toko'));
if (is_post() && $idToko <= 0) {
    $idToko = to_int(p('id_toko'));
}
$toko = $idToko > 0 ? q_row($pdo, 'SELECT * FROM tb_toko WHERE id_toko = ?', [$idToko]) : null;

if ($idToko > 0 && !$toko) {
    flash('error', 'Toko yang dipilih tidak ditemukan.');
    redirect('admin/parsel.php');
}
if (!$toko) {
    $pickerBase  = 'admin/parsel.php';
    $pickerTitle = 'Paket Parsel — Pilih Toko';
    $pickerDesc  = 'Pilih toko untuk mengatur komponen paket parselnya.';
    $pickerCta   = 'Atur parsel toko ini';
    $pageTitle   = 'Paket Parsel';
    $pageSubtitle = 'Pilih toko';
    $active      = 'parsel';
    require __DIR__ . '/_pilih_toko.php';
    exit;
}

$errors = [];

if (is_post()) {
    csrf_check();
    $aksi = p('aksi');
    $idParsel = to_int(p('id_parsel'));

    $parsel = q_row($pdo, 'SELECT * FROM tb_produk WHERE id_produk = ? AND id_toko = ? AND is_parsel = 1', [$idParsel, $idToko]);
    if (!$parsel) {
        flash('error', 'Produk parsel tidak ditemukan pada toko ini.');
        redirect('admin/parsel.php?toko=' . $idToko);
    }

    if ($aksi === 'tambah_item') {
        $idProduk = to_int(p('id_produk'));
        $jumlah = to_decimal(p('jumlah'));
        $produk = q_row($pdo, 'SELECT * FROM tb_produk WHERE id_produk = ? AND id_toko = ? AND is_parsel = 0', [$idProduk, $idToko]);

        if (!$produk) {
            $errors[] = 'Produk komponen tidak valid.';
        }
        if ($jumlah <= 0) {
            $errors[] = 'Jumlah komponen harus lebih dari 0.';
        }
        if (!$errors) {
            $stmt = $pdo->prepare(
                'INSERT INTO tb_parsel_item (id_parsel, id_produk, jumlah) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE jumlah = VALUES(jumlah)'
            );
            $stmt->execute([$idParsel, $idProduk, $jumlah]);
            flash('success', 'Komponen "' . $produk['nama_buah'] . '" disimpan (' . fmt_qty($jumlah) . ' ' . $produk['tipe_satuan'] . ' / paket).');
        } else {
            flash('error', implode(' ', $errors));
        }
        redirect('admin/parsel.php?toko=' . $idToko . '&id=' . $idParsel);
    } elseif ($aksi === 'hapus_item') {
        $idItem = to_int(p('id_item'));
        $stmt = $pdo->prepare('DELETE pi FROM tb_parsel_item pi JOIN tb_produk p ON p.id_produk = pi.id_parsel WHERE pi.id_item = ? AND pi.id_parsel = ? AND p.id_toko = ?');
        $stmt->execute([$idItem, $idParsel, $idToko]);
        flash('success', 'Komponen parsel dihapus.');
        redirect('admin/parsel.php?toko=' . $idToko . '&id=' . $idParsel);
    }
}

$parselList = q_all($pdo,
    'SELECT p.*, (SELECT COUNT(*) FROM tb_parsel_item pi WHERE pi.id_parsel = p.id_produk) AS jumlah_komponen
     FROM tb_produk p WHERE p.id_toko = ? AND p.is_parsel = 1 ORDER BY p.nama_buah',
    [$idToko]
);

$idAktif = to_int(g('id'));
$parselAktif = null;
foreach ($parselList as $pl) {
    if ($idAktif === 0 || (int) $pl['id_produk'] === $idAktif) {
        $parselAktif = $pl;
        break;
    }
}
if (!$parselAktif && $parselList) {
    $parselAktif = $parselList[0];
}

$komponen = [];
$tersedia = 0;
if ($parselAktif) {
    $komponen = q_all($pdo,
        'SELECT pi.*, p.nama_buah, p.tipe_satuan, p.stok, p.harga_beli
         FROM tb_parsel_item pi
         JOIN tb_produk p ON p.id_produk = pi.id_produk
         WHERE pi.id_parsel = ? AND p.id_toko = ?
         ORDER BY p.nama_buah',
        [(int) $parselAktif['id_produk'], $idToko]
    );
    if ($komponen) {
        $tersedia = null;
        foreach ($komponen as $k) {
            if ((float) $k['jumlah'] <= 0) {
                continue;
            }
            $bisa = (int) floor((float) $k['stok'] / (float) $k['jumlah']);
            $tersedia = $tersedia === null ? $bisa : min($tersedia, $bisa);
        }
        $tersedia = $tersedia ?? 0;
    }
}

$komponenOptions = $parselAktif
    ? q_all($pdo, 'SELECT * FROM tb_produk WHERE id_toko = ? AND is_parsel = 0 AND aktif = 1 ORDER BY nama_buah', [$idToko])
    : [];

$pageTitle = 'Paket Parsel';
$pageSubtitle = $toko['nama_toko'] . ' · bundling buah';
$active = 'parsel';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Paket Parsel — <?= e($toko['nama_toko']) ?></h1>
        <p>Setiap parsel terjual akan otomatis mengurangi stok buah komponennya.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">🍎 Input Barang</a>
        <a class="btn btn-primary" href="<?= e(url('admin/produk.php?toko=' . $idToko . '&aksi=tambah')) ?>">＋ Produk Baru</a>
    </div>
</div>

<?php if (!$parselList): ?>
    <div class="card">
        <div class="card-body">
            <div class="empty">
                <span class="empty-ico">🎁</span>
                <b>Belum ada produk parsel di toko ini.</b><br>
                Buat barang baru di menu Input Barang, lalu centang <b>"Ini paket parsel"</b>.<br>
                <a class="btn btn-primary btn-sm mt-2" href="<?= e(url('admin/produk.php?toko=' . $idToko . '&aksi=tambah')) ?>">Buat Produk Parsel</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="kategori-bar">
        <?php foreach ($parselList as $pl): ?>
            <a class="kat-chip <?= (int) $pl['id_produk'] === (int) $parselAktif['id_produk'] ? 'active' : '' ?>"
               href="<?= e(url('admin/parsel.php?toko=' . $idToko . '&id=' . $pl['id_produk'])) ?>">
                🎁 <?= e($pl['nama_buah']) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="stat-grid">
        <div class="stat-card">
            <div class="stat-label">Harga Jual Parsel</div>
            <div class="stat-value"><?= e(rupiah($parselAktif['harga_jual'])) ?></div>
            <div class="stat-meta"><?= e($parselAktif['nama_buah']) ?></div>
            <div class="stat-ico">🎁</div>
        </div>
        <div class="stat-card accent-blue">
            <div class="stat-label">Komponen</div>
            <div class="stat-value"><?= count($komponen) ?></div>
            <div class="stat-meta">Jenis buah dalam paket</div>
            <div class="stat-ico">🧺</div>
        </div>
        <div class="stat-card <?= $komponen && $tersedia === 0 ? 'accent-red' : '' ?>">
            <div class="stat-label">Bisa Dirakit</div>
            <div class="stat-value"><?= $komponen ? $tersedia : '—' ?></div>
            <div class="stat-meta">Berdasarkan stok komponen saat ini</div>
            <div class="stat-ico">📦</div>
        </div>
    </div>

    <div class="grid-2" style="grid-template-columns: 1.35fr 1fr">
        <div class="card" style="margin-top:0">
            <div class="card-head">
                <div>
                    <h2>Komponen <?= e($parselAktif['nama_buah']) ?></h2>
                    <div class="sub">Jumlah di bawah adalah kebutuhan per 1 paket parsel.</div>
                </div>
            </div>
            <div class="card-body tight">
                <?php if (!$komponen): ?>
                    <div class="empty"><span class="empty-ico">🧺</span>Belum ada komponen. Tambahkan buah di form sebelah.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="tbl">
                            <thead><tr><th>Buah Komponen</th><th class="num">Per Paket</th><th class="num">Stok Kini</th><th class="num">Aksi</th></tr></thead>
                            <tbody>
                            <?php foreach ($komponen as $k): ?>
                                <?php $bisa = (float) $k['jumlah'] > 0 ? (int) floor((float) $k['stok'] / (float) $k['jumlah']) : 0; ?>
                                <tr>
                                    <td>
                                        <div class="tbl-title">
                                            <span class="produk-ava"><?= emoji_buah($k['nama_buah']) ?></span>
                                            <div>
                                                <div class="strong"><?= e($k['nama_buah']) ?></div>
                                                <div class="small muted"><?= e(rupiah($k['harga_beli'])) ?> / <?= e($k['tipe_satuan']) ?> (modal)</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="num strong"><?= e(fmt_qty($k['jumlah'])) ?> <?= e($k['tipe_satuan']) ?></td>
                                    <td class="num">
                                        <span class="badge <?= $bisa > 0 ? 'badge-success' : 'badge-danger' ?>"><?= e(fmt_qty($k['stok'])) ?> <?= e($k['tipe_satuan']) ?></span>
                                        <div class="small muted">cukup <?= $bisa ?> paket</div>
                                    </td>
                                    <td class="num">
                                        <form method="post" action="<?= e(url('admin/parsel.php?toko=' . $idToko)) ?>" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="hapus_item">
                                            <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
                                            <input type="hidden" name="id_parsel" value="<?= (int) $parselAktif['id_produk'] ?>">
                                            <input type="hidden" name="id_item" value="<?= (int) $k['id_item'] ?>">
                                            <button class="btn btn-ghost btn-sm" type="submit" data-confirm="Hapus komponen <?= e($k['nama_buah']) ?>?">Hapus</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="card-foot">
                <div class="small muted">💡 Tips: gunakan tombol <b>Komponen</b> pada daftar barang parsel untuk kembali ke halaman ini.</div>
            </div>
        </div>

        <div class="card" style="margin-top:0">
            <div class="card-head">
                <div>
                    <h2>Tambah / Ubah Komponen</h2>
                    <div class="sub">Menambahkan buah yang sama akan memperbarui jumlahnya.</div>
                </div>
            </div>
            <div class="card-body">
                <?php if (!$komponenOptions): ?>
                    <div class="alert alert-warning"><span>⚠️</span><div>Belum ada barang non-parsel yang aktif. Input barang terlebih dahulu.</div></div>
                    <a class="btn btn-outline btn-block" href="<?= e(url('admin/produk.php?toko=' . $idToko . '&aksi=tambah')) ?>">＋ Input Barang</a>
                <?php else: ?>
                    <form method="post" action="<?= e(url('admin/parsel.php?toko=' . $idToko)) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="aksi" value="tambah_item">
                        <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
                        <input type="hidden" name="id_parsel" value="<?= (int) $parselAktif['id_produk'] ?>">
                        <div class="form-group mb-2">
                            <label>Buah Komponen</label>
                            <select class="input" name="id_produk" required>
                                <option value="">— Pilih buah —</option>
                                <?php foreach ($komponenOptions as $opt): ?>
                                    <option value="<?= (int) $opt['id_produk'] ?>">
                                        <?= e($opt['nama_buah']) ?> (stok <?= e(fmt_qty($opt['stok'])) ?> <?= e($opt['tipe_satuan']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group mb-2">
                            <label>Jumlah per Paket</label>
                            <input class="input" type="number" step="any" min="0.001" name="jumlah" value="1" required>
                            <div class="form-hint">Contoh: 2 untuk 2 kg apel per paket.</div>
                        </div>
                        <button class="btn btn-primary btn-block" type="submit">Simpan Komponen</button>
                    </form>
                <?php endif; ?>

                <div class="alert alert-info mt-2" style="margin-bottom:0">
                    <span>ℹ️</span>
                    <div>Stok parsel tidak disimpan terpisah. Saat kasir menjual parsel, stok tiap komponen dikurangi otomatis sesuai jumlah di tabel.</div>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
