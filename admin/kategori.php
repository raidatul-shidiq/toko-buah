<?php
/**
 * Kategori barang per toko (Super Admin).
 */
require_once __DIR__ . '/../config/config.php';
$isSuperPage = true;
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
    redirect('admin/kategori.php');
}
if (!$toko) {
    $pickerBase  = 'admin/kategori.php';
    $pickerTitle = 'Kategori — Pilih Toko';
    $pickerDesc  = 'Pilih toko untuk mengelola kategori barangnya.';
    $pickerCta   = 'Kelola kategori toko ini';
    $pageTitle   = 'Kategori';
    $pageSubtitle = 'Pilih toko';
    $active      = 'kategori';
    require __DIR__ . '/_pilih_toko.php';
    exit;
}

$mode = 'list';
$errors = [];
$form = ['id_kategori' => '', 'nama_kategori' => ''];

if (is_post()) {
    csrf_check();
    $aksi = p('aksi');

    if ($aksi === 'simpan') {
        $id = to_int(p('id_kategori'));
        $nama = p('nama_kategori');
        $form = ['id_kategori' => (string) $id, 'nama_kategori' => $nama];

        if ($nama === '') {
            $errors[] = 'Nama kategori wajib diisi.';
        }
        if (!$errors) {
            $cek = $pdo->prepare('SELECT COUNT(*) FROM tb_kategori WHERE id_toko = ? AND nama_kategori = ? AND id_kategori <> ?');
            $cek->execute([$idToko, $nama, $id]);
            if ((int) $cek->fetchColumn() > 0) {
                $errors[] = 'Kategori dengan nama tersebut sudah ada.';
            }
        }
        if ($id > 0) {
            $cekKat = q_row($pdo, 'SELECT id_kategori FROM tb_kategori WHERE id_kategori = ? AND id_toko = ?', [$id, $idToko]);
            if (!$cekKat) {
                $errors[] = 'Kategori tidak ditemukan pada toko ini.';
            }
        }
        if (!$errors) {
            if ($id > 0) {
                $stmt = $pdo->prepare('UPDATE tb_kategori SET nama_kategori = ? WHERE id_kategori = ? AND id_toko = ?');
                $stmt->execute([$nama, $id, $idToko]);
                flash('success', 'Kategori berhasil diperbarui.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO tb_kategori (id_toko, nama_kategori) VALUES (?, ?)');
                $stmt->execute([$idToko, $nama]);
                flash('success', 'Kategori "' . $nama . '" berhasil ditambahkan.');
            }
            redirect('admin/kategori.php?toko=' . $idToko);
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
    } elseif ($aksi === 'hapus') {
        $id = to_int(p('id_kategori'));
        $stmt = $pdo->prepare('DELETE FROM tb_kategori WHERE id_kategori = ? AND id_toko = ?');
        $stmt->execute([$id, $idToko]);
        flash('success', 'Kategori dihapus. Produk terkait menjadi tanpa kategori.');
        redirect('admin/kategori.php?toko=' . $idToko);
    }
}

if (!is_post()) {
    if (g('aksi') === 'tambah') {
        $mode = 'tambah';
    } elseif (g('edit') !== '') {
        $row = q_row($pdo, 'SELECT * FROM tb_kategori WHERE id_kategori = ? AND id_toko = ?', [to_int(g('edit')), $idToko]);
        if ($row) {
            $mode = 'edit';
            $form = ['id_kategori' => (string) $row['id_kategori'], 'nama_kategori' => $row['nama_kategori']];
        }
    }
}

$kategori = q_all($pdo,
    'SELECT k.*, (SELECT COUNT(*) FROM tb_produk p WHERE p.id_kategori = k.id_kategori) AS jumlah_produk
     FROM tb_kategori k WHERE k.id_toko = ? ORDER BY k.nama_kategori ASC',
    [$idToko]
);

$pageTitle = 'Kategori';
$pageSubtitle = $toko['nama_toko'] . ' · kelompokkan barang';
$active = 'kategori';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Kategori — <?= e($toko['nama_toko']) ?></h1>
        <p>Kategori memudahkan pencarian barang pada layar kasir.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">🍎 Input Barang</a>
        <a class="btn btn-primary" href="<?= e(url('admin/kategori.php?toko=' . $idToko . '&aksi=tambah')) ?>">＋ Tambah Kategori</a>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error"><span>⛔</span><div><?= e(implode(' ', $errors)) ?></div></div>
<?php endif; ?>

<?php if ($mode === 'tambah' || $mode === 'edit'): ?>
    <div class="card mb-3">
        <div class="card-head">
            <h2><?= $mode === 'edit' ? 'Edit Kategori' : 'Tambah Kategori' ?></h2>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/kategori.php?toko=' . $idToko)) ?>">✕ Tutup</a>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('admin/kategori.php?toko=' . $idToko)) ?>" class="flex" style="max-width:520px">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
                <input type="hidden" name="id_kategori" value="<?= e($form['id_kategori']) ?>">
                <div class="form-group grow" style="margin:0">
                    <label>Nama Kategori <span class="req">*</span></label>
                    <input class="input" type="text" name="nama_kategori" value="<?= e($form['nama_kategori']) ?>" placeholder="cth. Buah Lokal" required autofocus>
                </div>
                <button class="btn btn-primary" type="submit" style="margin-top:22px">Simpan</button>
                <a class="btn btn-outline" href="<?= e(url('admin/kategori.php?toko=' . $idToko)) ?>" style="margin-top:22px">Batal</a>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Daftar Kategori — <?= e($toko['nama_toko']) ?></h2>
            <div class="sub"><?= count($kategori) ?> kategori</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$kategori): ?>
            <div class="empty"><span class="empty-ico">🏷️</span>Belum ada kategori. Tambahkan kategori pertama.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Kategori</th><th class="num">Produk</th><th class="num">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($kategori as $kat): ?>
                        <tr>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava">🏷️</span>
                                    <div class="strong"><?= e($kat['nama_kategori']) ?></div>
                                </div>
                            </td>
                            <td class="num"><?= (int) $kat['jumlah_produk'] ?></td>
                            <td class="num">
                                <div class="btn-row">
                                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/kategori.php?toko=' . $idToko . '&edit=' . $kat['id_kategori'])) ?>">Edit</a>
                                    <form method="post" action="<?= e(url('admin/kategori.php?toko=' . $idToko)) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
                                        <input type="hidden" name="id_kategori" value="<?= (int) $kat['id_kategori'] ?>">
                                        <button class="btn btn-ghost btn-sm" type="submit"
                                            data-confirm="Hapus kategori <?= e($kat['nama_kategori']) ?>? Produk terkait tidak dihapus.">Hapus</button>
                                    </form>
                                </div>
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
