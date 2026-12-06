<?php
/**
 * Input Barang (Super Admin).
 * Super Admin WAJIB memilih toko sebelum menambah / mengubah produk.
 * Admin (kasir toko) tidak memiliki akses ke halaman ini.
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
    redirect('admin/produk.php');
}
if (!$toko) {
    $pickerBase = 'admin/produk.php';
    $pickerTitle = 'Input Barang — Pilih Toko';
    $pickerDesc = 'Super Admin menginputkan barang ke toko tertentu. Pilih toko yang akan diisi barangnya.';
    $pickerCta = 'Input barang ke toko ini';
    $pageTitle = 'Input Barang';
    $pageSubtitle = 'Pilih toko tujuan input barang';
    $active = 'barang';
    require __DIR__ . '/_pilih_toko.php';
    exit;
}

$mode = 'list';
$errors = [];
$form = [
    'id_produk' => '',
    'nama_buah' => '',
    'kode_barcode' => '',
    'id_kategori' => '',
    'tipe_satuan' => 'kg',
    'harga_beli' => '0',
    'harga_jual' => '0',
    'min_qty_grosir' => '0',
    'harga_grosir' => '0',
    'stok_awal' => '0',
    'stok_minimum' => '0',
    'biaya_potong' => '0',
    'tanggal_masuk' => date('Y-m-d'),
    'is_parsel' => 0,
    'aktif' => 1,
];

function barcode_unik(PDO $pdo, int $idToko, int $idProduk = 0): string
{
    do {
        $kode = 'BRG' . date('ymd') . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND kode_barcode = ? AND id_produk <> ?');
        $stmt->execute([$idToko, $kode, $idProduk]);
    } while ((int) $stmt->fetchColumn() > 0);
    return $kode;
}

if (is_post()) {
    csrf_check();
    $aksi = p('aksi');

    if ($aksi === 'simpan') {
        $id = to_int(p('id_produk'));
        $nama = p('nama_buah');
        $barcode = trim(p('kode_barcode'));
        $idKategori = to_int(p('id_kategori'));
        $tipe = p('tipe_satuan');
        $hargaBeli = max(0, to_decimal(p('harga_beli')));
        $hargaJual = max(0, to_decimal(p('harga_jual')));
        $minGrosir = max(0, to_decimal(p('min_qty_grosir')));
        $hargaGrosir = max(0, to_decimal(p('harga_grosir')));
        $stokAwal = max(0, to_decimal(p('stok_awal')));
        $stokEditRaw = p('stok');
        $stokEdit = to_decimal($stokEditRaw);
        $stokMinimum = max(0, to_decimal(p('stok_minimum')));
        $biayaPotong = max(0, to_decimal(p('biaya_potong')));
        $tanggal = p('tanggal_masuk');
        $isParsel = isset($_POST['is_parsel']) ? 1 : 0;
        $aktif = isset($_POST['aktif']) ? 1 : 0;

        $form = [
            'id_produk' => (string) $id,
            'nama_buah' => $nama,
            'kode_barcode' => $barcode,
            'id_kategori' => (string) $idKategori,
            'tipe_satuan' => $tipe,
            'harga_beli' => (string) $hargaBeli,
            'harga_jual' => (string) $hargaJual,
            'min_qty_grosir' => (string) $minGrosir,
            'harga_grosir' => (string) $hargaGrosir,
            'stok_awal' => $id > 0 && $stokEditRaw !== '' ? $stokEditRaw : (string) $stokAwal,
            'stok_minimum' => (string) $stokMinimum,
            'biaya_potong' => (string) $biayaPotong,
            'tanggal_masuk' => $tanggal,
            'is_parsel' => $isParsel,
            'aktif' => $aktif,
        ];

        if ($nama === '') {
            $errors[] = 'Nama buah wajib diisi.';
        }
        if (!in_array($tipe, ['kg', 'pcs', 'pack'], true)) {
            $errors[] = 'Tipe satuan tidak valid.';
        }
        if ($hargaJual <= 0) {
            $errors[] = 'Harga jual harus lebih dari 0.';
        }
        if ($barcode === '') {
            $barcode = barcode_unik($pdo, $idToko, $id);
            $form['kode_barcode'] = $barcode;
        }
        if (strlen($barcode) > 50) {
            $errors[] = 'Kode barcode maksimal 50 karakter.';
        }
        if ($idKategori > 0) {
            $cek = $pdo->prepare('SELECT COUNT(*) FROM tb_kategori WHERE id_kategori = ? AND id_toko = ?');
            $cek->execute([$idKategori, $idToko]);
            if ((int) $cek->fetchColumn() === 0) {
                $errors[] = 'Kategori tidak valid untuk toko ini.';
            }
        }
        if (!$errors) {
            $cek = $pdo->prepare('SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND kode_barcode = ? AND id_produk <> ?');
            $cek->execute([$idToko, $barcode, $id]);
            if ((int) $cek->fetchColumn() > 0) {
                $errors[] = 'Kode barcode sudah dipakai produk lain di toko ini.';
            }
        }
        if ($id > 0) {
            $cekProduk = q_row($pdo, 'SELECT id_produk, stok, is_parsel FROM tb_produk WHERE id_produk = ? AND id_toko = ?', [$id, $idToko]);
            if (!$cekProduk) {
                $errors[] = 'Produk tidak ditemukan pada toko ini.';
            } elseif (!$isParsel && $stokEditRaw !== '' && $stokEdit < 0) {
                $errors[] = 'Stok barang tidak boleh kurang dari 0.';
            }
        }
        if ($hargaGrosir > 0 && $minGrosir <= 0) {
            $errors[] = 'Isi minimal qty grosir jika harga grosir diaktifkan (contoh 5).';
        }
        if ($hargaGrosir > 0 && $hargaGrosir >= $hargaJual) {
            $errors[] = 'Harga grosir sebaiknya lebih murah dari harga normal.';
        }
        if ($tanggal === '') {
            $tanggal = date('Y-m-d');
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                if ($id > 0) {
                    $cur = q_row($pdo, 'SELECT stok, is_parsel FROM tb_produk WHERE id_produk = ? AND id_toko = ? FOR UPDATE', [$id, $idToko]);
                    $stokBaru = (!$isParsel && $stokEditRaw !== '')
                        ? max(0, round($stokEdit, 3))
                        : ($isParsel ? 0.0 : (float) ($cur['stok'] ?? 0));
                    $stokDiubah = !$isParsel && $cur && abs($stokBaru - (float) $cur['stok']) >= 0.0005;

                    $stmt = $pdo->prepare(
                        'UPDATE tb_produk SET
                            id_kategori = ?, kode_barcode = ?, nama_buah = ?, tipe_satuan = ?,
                            harga_beli = ?, harga_jual = ?, min_qty_grosir = ?, harga_grosir = ?,
                            stok = ?, stok_minimum = ?, biaya_potong = ?, is_parsel = ?, tanggal_masuk = ?, aktif = ?
                         WHERE id_produk = ? AND id_toko = ?'
                    );
                    $stmt->execute([
                        $idKategori ?: null,
                        $barcode,
                        $nama,
                        $tipe,
                        $hargaBeli,
                        $hargaJual,
                        $minGrosir,
                        $hargaGrosir,
                        number_format($stokBaru, 3, '.', ''),
                        $stokMinimum,
                        $biayaPotong,
                        $isParsel,
                        $tanggal,
                        $aktif,
                        $id,
                        $idToko,
                    ]);
                    $pdo->commit();
                    flash('success', 'Barang "' . $nama . '" di ' . $toko['nama_toko'] . ' berhasil diperbarui' . ($stokDiubah ? ' (stok diubah menjadi ' . fmt_qty($stokBaru) . ' ' . $tipe . ').' : '.'));
                } else {
                    $stok = ($isParsel || !$isSuperPage) ? 0 : $stokAwal;
                    $stmt = $pdo->prepare(
                        'INSERT INTO tb_produk
                         (id_toko, id_kategori, kode_barcode, nama_buah, tipe_satuan, harga_beli, harga_jual,
                          min_qty_grosir, harga_grosir, stok, stok_minimum, biaya_potong, is_parsel, tanggal_masuk, aktif)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $idToko,
                        $idKategori ?: null,
                        $barcode,
                        $nama,
                        $tipe,
                        $hargaBeli,
                        $hargaJual,
                        $minGrosir,
                        $hargaGrosir,
                        $stok,
                        $stokMinimum,
                        $biayaPotong,
                        $isParsel,
                        $tanggal,
                        $aktif,
                    ]);
                    $idBaru = (int) $pdo->lastInsertId();
                    if (!$isParsel && $isSuperPage && $stokAwal > 0) {
                        $ins = $pdo->prepare(
                            'INSERT INTO tb_stok_masuk (id_toko, id_produk, jumlah, harga_beli, tanggal, keterangan, id_user)
                             VALUES (?, ?, ?, ?, ?, ?, ?)'
                        );
                        $ins->execute([$idToko, $idBaru, $stokAwal, $hargaBeli, $tanggal, 'Stok awal barang baru (input Super Admin)', $user['id_user']]);
                    }
                    $pdo->commit();
                    flash('success', 'Barang "' . $nama . '" berhasil diinput ke ' . $toko['nama_toko'] . '.');
                }
                redirect('admin/produk.php?toko=' . $idToko);
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Gagal menyimpan barang: ' . $ex->getMessage();
            }
        }
        $mode = $id > 0 ? 'edit' : 'tambah';
        if ($errors && $id > 0 && $stokEditRaw === '') {
            $current = q_row($pdo, 'SELECT stok FROM tb_produk WHERE id_produk = ? AND id_toko = ?', [$id, $idToko]);
            if ($current) {
                $form['stok_awal'] = (string) $current['stok'];
            }
        }
    } elseif ($aksi === 'toggle') {
        $id = to_int(p('id_produk'));
        $row = q_row($pdo, 'SELECT nama_buah, aktif FROM tb_produk WHERE id_produk = ? AND id_toko = ?', [$id, $idToko]);
        if ($row) {
            $baru = $row['aktif'] ? 0 : 1;
            $stmt = $pdo->prepare('UPDATE tb_produk SET aktif = ? WHERE id_produk = ? AND id_toko = ?');
            $stmt->execute([$baru, $id, $idToko]);
            flash('success', 'Barang "' . $row['nama_buah'] . '" ' . ($baru ? 'diaktifkan' : 'dinonaktifkan') . '.');
        }
        redirect('admin/produk.php?toko=' . $idToko);
    }
}

if (!is_post()) {
    if (g('aksi') === 'tambah') {
        $mode = 'tambah';
    } elseif (g('edit') !== '') {
        $row = q_row($pdo, 'SELECT * FROM tb_produk WHERE id_produk = ? AND id_toko = ?', [to_int(g('edit')), $idToko]);
        if ($row) {
            $mode = 'edit';
            $form = [
                'id_produk' => (string) $row['id_produk'],
                'nama_buah' => $row['nama_buah'],
                'kode_barcode' => $row['kode_barcode'],
                'id_kategori' => (string) ($row['id_kategori'] ?? ''),
                'tipe_satuan' => $row['tipe_satuan'],
                'harga_beli' => (string) $row['harga_beli'],
                'harga_jual' => (string) $row['harga_jual'],
                'min_qty_grosir' => (string) $row['min_qty_grosir'],
                'harga_grosir' => (string) $row['harga_grosir'],
                'stok_awal' => (string) $row['stok'],
                'stok_minimum' => (string) $row['stok_minimum'],
                'biaya_potong' => (string) $row['biaya_potong'],
                'tanggal_masuk' => $row['tanggal_masuk'] ?: date('Y-m-d'),
                'is_parsel' => (int) $row['is_parsel'],
                'aktif' => (int) $row['aktif'],
            ];
        }
    }
}

$kategoriList = q_all($pdo, 'SELECT * FROM tb_kategori WHERE id_toko = ? ORDER BY nama_kategori', [$idToko]);

$q = g('q');
$katFilter = g('kategori');
$statusFilter = g('status');

$where = ['p.id_toko = ?'];
$params = [$idToko];
if ($q !== '') {
    $where[] = '(p.nama_buah LIKE ? OR p.kode_barcode LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($katFilter !== '') {
    $where[] = 'p.id_kategori = ?';
    $params[] = to_int($katFilter);
}
if ($statusFilter === '1' || $statusFilter === '0') {
    $where[] = 'p.aktif = ?';
    $params[] = to_int($statusFilter);
}

$produkList = q_all(
    $pdo,
    'SELECT p.*, k.nama_kategori,
        (SELECT COUNT(*) FROM tb_parsel_item pi WHERE pi.id_parsel = p.id_produk) AS jumlah_komponen
     FROM tb_produk p
     LEFT JOIN tb_kategori k ON k.id_kategori = p.id_kategori
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.aktif DESC, p.nama_buah ASC',
    $params
);

$pageTitle = 'Input Barang';
$pageSubtitle = $toko['nama_toko'] . ' · kelola barang & harga';
$active = 'barang';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Input Barang — <?= e($toko['nama_toko']) ?></h1>
        <p>Semua barang di bawah ini khusus untuk toko <b><?= e($toko['nama_toko']) ?></b>. Kasir tidak dapat menambah
            barang.</p>
    </div>
    <div class="page-actions">
        <?php if ($isSuperPage): ?>
            <a class="btn btn-outline" href="<?= e(url('admin/produk.php')) ?>">🏪 Ganti Toko</a>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?= e(url('admin/kategori.php?toko=' . $idToko)) ?>">🏷️ Kategori</a>
        <?php if ($isSuperPage): ?><a class="btn btn-outline" href="<?= e(url('admin/stok.php?toko=' . $idToko)) ?>">📥
                Stok Masuk</a><?php endif; ?>
        <a class="btn btn-primary" href="<?= e(url('admin/produk.php?toko=' . $idToko . '&aksi=tambah')) ?>">＋ Input
            Barang</a>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span>⛔</span>
        <div><b>Periksa kembali:</b>
            <ul style="margin:6px 0 0 18px;padding:0">
                <?php foreach ($errors as $err): ?>
                    <li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($mode === 'tambah' || $mode === 'edit'): ?>
    <div class="card mb-3">
        <div class="card-head">
            <div>
                <h2><?= $mode === 'edit' ? 'Edit Barang' : 'Input Barang Baru' ?></h2>
                <div class="sub">Toko tujuan: <b><?= e($toko['nama_toko']) ?></b> · harga grosir aktif otomatis saat qty
                    memenuhi ambang.</div>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">✕ Tutup</a>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
                <input type="hidden" name="id_produk" value="<?= e($form['id_produk']) ?>">

                <div class="form-grid three">
                    <div class="form-group" style="grid-column: span 2">
                        <label>Nama Buah / Barang <span class="req">*</span></label>
                        <input class="input" type="text" name="nama_buah" value="<?= e($form['nama_buah']) ?>"
                            placeholder="cth. Apel Fuji" required>
                    </div>
                    <div class="form-group">
                        <label>Kode Barcode</label>
                        <input class="input" type="text" name="kode_barcode" value="<?= e($form['kode_barcode']) ?>"
                            placeholder="Kosongkan = otomatis">
                    </div>
                    <div class="form-group">
                        <label>Kategori</label>
                        <select class="input" name="id_kategori">
                            <option value="">— Tanpa kategori —</option>
                            <?php foreach ($kategoriList as $kat): ?>
                                <option value="<?= (int) $kat['id_kategori'] ?>" <?= (string) $kat['id_kategori'] === (string) $form['id_kategori'] ? 'selected' : '' ?>>
                                    <?= e($kat['nama_kategori']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tipe Satuan <span class="req">*</span></label>
                        <select class="input" name="tipe_satuan">
                            <option value="kg" <?= $form['tipe_satuan'] === 'kg' ? 'selected' : '' ?>>Kiloan (kg)</option>
                            <option value="pcs" <?= $form['tipe_satuan'] === 'pcs' ? 'selected' : '' ?>>Satuan (pcs)</option>
                            <option value="pack" <?= $form['tipe_satuan'] === 'pack' ? 'selected' : '' ?>>Kemasan (pack)
                            </option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Harga Beli (Rp)</label>
                        <input class="input" type="number" step="any" min="0" name="harga_beli"
                            value="<?= e($form['harga_beli']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Harga Jual (Rp) <span class="req">*</span></label>
                        <input class="input" type="number" step="any" min="0" name="harga_jual"
                            value="<?= e($form['harga_jual']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Min. Qty Grosir</label>
                        <input class="input" type="number" step="any" min="0" name="min_qty_grosir"
                            value="<?= e($form['min_qty_grosir']) ?>" placeholder="cth. 5">
                        <div class="form-hint">Kosongkan / 0 = tanpa harga grosir.</div>
                    </div>
                    <div class="form-group">
                        <label>Harga Grosir (Rp)</label>
                        <input class="input" type="number" step="any" min="0" name="harga_grosir"
                            value="<?= e($form['harga_grosir']) ?>" placeholder="cth. 27000">
                    </div>
                    <div class="form-group">
                        <label>Biaya Potong / Kupas (Rp)</label>
                        <input class="input" type="number" step="any" min="0" name="biaya_potong"
                            value="<?= e($form['biaya_potong']) ?>">
                        <div class="form-hint">0 = gratis. Muncul sebagai opsi di kasir.</div>
                    </div>
                    <div class="form-group">
                        <label>Stok Minimum</label>
                        <input class="input" type="number" step="any" min="0" name="stok_minimum"
                            value="<?= e($form['stok_minimum']) ?>">
                    </div>
                    <?php if ($mode === 'tambah'): ?>
                        <?php if ($isSuperPage): ?>
                            <div class="form-group">
                                <label>Stok Awal</label>
                                <input class="input" type="number" step="any" min="0" name="stok_awal"
                                    value="<?= e($form['stok_awal']) ?>">
                                <div class="form-hint">Diabaikan untuk produk parsel.</div>
                            </div>
                        <?php else: ?>
                            <div class="form-group">
                                <label>Stok Awal</label>
                                <input class="input" type="text" value="0" disabled>
                                <div class="form-hint">Stok hanya diisi oleh Super Admin lewat menu Stok Masuk.</div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="form-group">
                            <label>Stok Saat Ini (<?= e($form['tipe_satuan']) ?>)</label>
                            <?php if ($form['is_parsel']): ?>
                                <input class="input" type="text" value="Mengikuti komponen parsel" disabled>
                                <div class="form-hint">Produk parsel tidak memiliki stok sendiri.</div>
                            <?php else:
                                $stokNumVal = rtrim(rtrim(number_format((float) $form['stok_awal'], 3, '.', ''), '0'), '.');
                                if ($stokNumVal === '') {
                                    $stokNumVal = '0';
                                }
                                ?>
                                <input class="input" type="number" step="any" min="0" name="stok" value="<?= e($stokNumVal) ?>"
                                    required>
                                <div class="form-hint">Bisa diedit langsung jika salah input stok.</div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="form-group">
                        <label>Tanggal Masuk</label>
                        <input class="input" type="date" name="tanggal_masuk" value="<?= e($form['tanggal_masuk']) ?>">
                    </div>
                    <div class="form-group full">
                        <label>Opsi</label>
                        <div class="flex" style="gap:22px">
                            <?php if ($isSuperPage): ?>
                                <label class="check"><input type="checkbox" name="is_parsel" value="1" <?= $form['is_parsel'] ? 'checked' : '' ?>> Ini paket parsel (stok dari komponen)</label>
                            <?php elseif ($form['is_parsel']): ?>
                                <input type="hidden" name="is_parsel" value="1">
                                <span class="small muted">Paket parsel (komponen diatur Super Admin)</span>
                            <?php endif; ?>
                            <label class="check"><input type="checkbox" name="aktif" value="1" <?= $form['aktif'] ? 'checked' : '' ?>> Barang aktif dijual</label>
                        </div>
                        <div class="form-hint">Produk parsel tidak memiliki stok sendiri — stok dihitung dari komponen di
                            menu Paket Parsel.</div>
                    </div>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary"
                        type="submit"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Input Barang ke ' . e($toko['nama_toko']) ?></button>
                    <a class="btn btn-outline" href="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">Batal</a>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Daftar Barang — <?= e($toko['nama_toko']) ?></h2>
            <div class="sub"><?= count($produkList) ?> barang ditampilkan</div>
        </div>
        <form method="get" action="<?= e(url('admin/produk.php')) ?>" class="filter-bar">
            <input type="hidden" name="toko" value="<?= (int) $idToko ?>">
            <div class="form-group">
                <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama / barcode">
            </div>
            <div class="form-group">
                <select class="input" name="kategori">
                    <option value="">Semua kategori</option>
                    <?php foreach ($kategoriList as $kat): ?>
                        <option value="<?= (int) $kat['id_kategori'] ?>" <?= (string) $kat['id_kategori'] === $katFilter ? 'selected' : '' ?>><?= e($kat['nama_kategori']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <select class="input" name="status">
                    <option value="">Semua status</option>
                    <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <button class="btn btn-outline" type="submit">Filter</button>
            <?php if ($q !== '' || $katFilter !== '' || $statusFilter !== ''): ?>
                <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">Reset</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body tight">
        <?php if (!$produkList): ?>
            <div class="empty">
                <span class="empty-ico">🍎</span>Belum ada barang untuk toko ini.<br>
                <a class="btn btn-primary btn-sm mt-2"
                    href="<?= e(url('admin/produk.php?toko=' . $idToko . '&aksi=tambah')) ?>">Input barang pertama</a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Kategori</th>
                            <th class="num">Harga Jual</th>
                            <th class="num">Harga Grosir</th>
                            <th class="num">Stok</th>
                            <th>Status</th>
                            <th class="num">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($produkList as $pr): ?>
                            <tr>
                                <td>
                                    <div class="tbl-title">
                                        <span class="produk-ava"><?= emoji_buah($pr['nama_buah']) ?></span>
                                        <div>
                                            <div class="strong"><?= e($pr['nama_buah']) ?></div>
                                            <div class="small muted"><code><?= e($pr['kode_barcode']) ?></code> ·
                                                <?= e(satuan_label($pr['tipe_satuan'])) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="small"><?= e($pr['nama_kategori'] ?: '—') ?></td>
                                <td class="num"><?= e(rupiah($pr['harga_jual'])) ?><?php if ($pr['biaya_potong'] > 0): ?>
                                        <div class="small muted">+ potong <?= e(rupiah($pr['biaya_potong'])) ?></div><?php endif; ?>
                                </td>
                                <td class="num">
                                    <?php if ((float) $pr['harga_grosir'] > 0): ?>
                                        <?= e(rupiah($pr['harga_grosir'])) ?>
                                        <div class="small muted">≥ <?= e(fmt_qty($pr['min_qty_grosir'])) ?>
                                            <?= e($pr['tipe_satuan']) ?></div>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="num">
                                    <?php if ($pr['is_parsel']): ?>
                                        <span class="badge badge-purple"><?= (int) $pr['jumlah_komponen'] ?> komponen</span>
                                    <?php else: ?>
                                        <?php $low = (float) $pr['stok_minimum'] > 0 && (float) $pr['stok'] <= (float) $pr['stok_minimum']; ?>
                                        <span class="badge <?= $low ? 'badge-danger' : 'badge-muted' ?>">
                                            <?= e(fmt_qty($pr['stok'])) ?>             <?= e($pr['tipe_satuan']) ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span
                                        class="badge <?= $pr['aktif'] ? 'badge-success' : 'badge-danger' ?>"><?= $pr['aktif'] ? 'Aktif' : 'Nonaktif' ?></span>
                                    <?php if ($pr['is_parsel']): ?><span class="badge badge-purple">Parsel</span><?php endif; ?>
                                </td>
                                <td class="num">
                                    <div class="btn-row">
                                        <a class="btn btn-outline btn-sm"
                                            href="<?= e(url('admin/produk.php?toko=' . $idToko . '&edit=' . $pr['id_produk'])) ?>">Edit</a>
                                        <?php if ($pr['is_parsel']): ?>
                                            <?php if ($isSuperPage): ?><a class="btn btn-ghost btn-sm"
                                                    href="<?= e(url('admin/parsel.php?toko=' . $idToko . '&id=' . $pr['id_produk'])) ?>">🎁
                                                    Komponen</a><?php endif; ?>
                                        <?php endif; ?>
                                        <form method="post" action="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>"
                                            style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="aksi" value="toggle">
                                            <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
                                            <input type="hidden" name="id_produk" value="<?= (int) $pr['id_produk'] ?>">
                                            <button class="btn btn-ghost btn-sm"
                                                type="submit"><?= $pr['aktif'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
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