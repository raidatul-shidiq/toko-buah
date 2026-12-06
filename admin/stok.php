<?php
/**
 * Stok Masuk per toko (Super Admin).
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
    redirect('admin/stok.php');
}
if (!$toko) {
    $pickerBase  = 'admin/stok.php';
    $pickerTitle = 'Stok Masuk — Pilih Toko';
    $pickerDesc  = 'Pilih toko yang akan dicatat pasokan buahnya.';
    $pickerCta   = 'Catat stok masuk toko ini';
    $pageTitle   = 'Stok Masuk';
    $pageSubtitle = 'Pilih toko';
    $active      = 'stok';
    require __DIR__ . '/_pilih_toko.php';
    exit;
}

$mode = 'tambah';
$errors = [];
$form = [
    'id_stok'       => '',
    'id_produk'     => '',
    'nama_buah'     => '',
    'tipe_satuan'   => '',
    'stok_sekarang' => '0',
    'jumlah'        => '',
    'harga_beli'    => '',
    'tanggal'       => date('Y-m-d'),
    'keterangan'    => '',
];

if (is_post()) {
    csrf_check();
    $aksi = p('aksi');
    if ($aksi === 'simpan') {
        $idProduk  = to_int(p('id_produk'));
        $jumlah    = to_decimal(p('jumlah'));
        $hargaBeli = max(0, to_decimal(p('harga_beli')));
        $tanggal   = p('tanggal') ?: date('Y-m-d');
        $ket       = p('keterangan');
        $form = array_merge($form, [
            'id_produk'  => (string) $idProduk,
            'jumlah'     => p('jumlah'),
            'harga_beli' => p('harga_beli'),
            'tanggal'    => $tanggal,
            'keterangan' => $ket,
        ]);

        $hasil = tambah_stok($pdo, $idToko, $idProduk, $jumlah, $hargaBeli, $tanggal, $ket, (int) $user['id_user']);
        if ($hasil['ok']) {
            $produk = $hasil['produk'];
            flash('success', 'Stok "' . $produk['nama_buah'] . '" di ' . $toko['nama_toko'] . ' bertambah ' . fmt_qty($jumlah) . ' ' . $produk['tipe_satuan'] . '.');
            redirect('admin/stok.php?toko=' . $idToko);
        }
        $errors[] = $hasil['error'];
    } elseif ($aksi === 'ubah') {
        $idStok    = to_int(p('id_stok'));
        $jumlah    = to_decimal(p('jumlah'));
        $hargaBeli = max(0, to_decimal(p('harga_beli')));
        $tanggal   = p('tanggal') ?: date('Y-m-d');
        $ket       = p('keterangan');

        $hasil = ubah_stok_masuk($pdo, $idToko, $idStok, $jumlah, $hargaBeli, $tanggal, $ket);
        if ($hasil['ok']) {
            $produk  = $hasil['produk'];
            $selisih = $hasil['selisih'];
            $tanda   = $selisih > 0 ? '+' : '';
            flash('success', 'Catatan stok "' . $produk['nama_buah'] . '" diperbarui (penyesuaian stok: ' . $tanda . fmt_qty($selisih) . ' ' . $produk['tipe_satuan'] . ').');
            redirect('admin/stok.php?toko=' . $idToko);
        }

        $errors[] = $hasil['error'];
        $editRow = q_row(
            $pdo,
            'SELECT s.id_stok, s.id_produk, p.nama_buah, p.tipe_satuan, p.stok
             FROM tb_stok_masuk s
             JOIN tb_produk p ON p.id_produk = s.id_produk
             WHERE s.id_stok = ? AND s.id_toko = ? AND p.is_parsel = 0',
            [$idStok, $idToko]
        );
        if ($editRow) {
            $mode = 'edit';
            $form = [
                'id_stok'       => (string) $editRow['id_stok'],
                'id_produk'     => (string) $editRow['id_produk'],
                'nama_buah'     => $editRow['nama_buah'],
                'tipe_satuan'   => $editRow['tipe_satuan'],
                'stok_sekarang' => (string) $editRow['stok'],
                'jumlah'        => p('jumlah'),
                'harga_beli'    => p('harga_beli'),
                'tanggal'       => $tanggal,
                'keterangan'    => $ket,
            ];
        }
    }
} elseif (g('edit') !== '') {
    $editRow = q_row(
        $pdo,
        'SELECT s.*, p.nama_buah, p.tipe_satuan, p.stok
         FROM tb_stok_masuk s
         JOIN tb_produk p ON p.id_produk = s.id_produk
         WHERE s.id_stok = ? AND s.id_toko = ? AND p.is_parsel = 0',
        [to_int(g('edit')), $idToko]
    );
    if ($editRow) {
        $mode = 'edit';
        $jmlVal = rtrim(rtrim(number_format((float) $editRow['jumlah'], 3, '.', ''), '0'), '.');
        $hrgVal = rtrim(rtrim(number_format((float) $editRow['harga_beli'], 2, '.', ''), '0'), '.');
        $form = [
            'id_stok'       => (string) $editRow['id_stok'],
            'id_produk'     => (string) $editRow['id_produk'],
            'nama_buah'     => $editRow['nama_buah'],
            'tipe_satuan'   => $editRow['tipe_satuan'],
            'stok_sekarang' => (string) $editRow['stok'],
            'jumlah'        => $jmlVal !== '' ? $jmlVal : '0',
            'harga_beli'    => $hrgVal !== '' ? $hrgVal : '0',
            'tanggal'       => $editRow['tanggal'],
            'keterangan'    => (string) ($editRow['keterangan'] ?? ''),
        ];
    } else {
        flash('error', 'Catatan stok masuk tidak ditemukan.');
        redirect('admin/stok.php?toko=' . $idToko);
    }
}

$produkList = q_all($pdo,
    'SELECT * FROM tb_produk WHERE id_toko = ? AND is_parsel = 0 AND aktif = 1 ORDER BY nama_buah',
    [$idToko]
);

$riwayat = q_all($pdo,
    'SELECT s.*, p.nama_buah, p.tipe_satuan, p.is_parsel, u.nama AS petugas
     FROM tb_stok_masuk s
     JOIN tb_produk p ON p.id_produk = s.id_produk
     JOIN tb_user u ON u.id_user = s.id_user
     WHERE s.id_toko = ?
     ORDER BY s.tanggal DESC, s.id_stok DESC LIMIT 40',
    [$idToko]
);

$nilaiStok = (float) q_val($pdo, 'SELECT COALESCE(SUM(stok * harga_beli),0) FROM tb_produk WHERE id_toko = ? AND is_parsel = 0', [$idToko]);
$stokRendah = (int) q_val($pdo, 'SELECT COUNT(*) FROM tb_produk WHERE id_toko = ? AND aktif = 1 AND is_parsel = 0 AND stok_minimum > 0 AND stok <= stok_minimum', [$idToko]);

$pageTitle = 'Stok Masuk';
$pageSubtitle = $toko['nama_toko'] . ' · catat pasokan buah';
$active = 'stok';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Stok Masuk — <?= e($toko['nama_toko']) ?></h1>
        <p>Catat buah yang baru datang agar stok dan HPP tetap akurat. Hanya Super Admin yang dapat menambah stok.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('admin/produk.php?toko=' . $idToko)) ?>">🍎 Input Barang</a>
        <?php if ($isSuperPage): ?>
            <a class="btn btn-outline" href="<?= e(url('admin/stok.php')) ?>">🏪 Ganti Toko</a>
        <?php endif; ?>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Nilai Stok (Modal)</div>
        <div class="stat-value"><?= e(rupiah($nilaiStok)) ?></div>
        <div class="stat-meta">Total stok × harga beli</div>
        <div class="stat-ico">📦</div>
    </div>
    <div class="stat-card accent-amber">
        <div class="stat-label">Produk Stok Menipis</div>
        <div class="stat-value"><?= $stokRendah ?></div>
        <div class="stat-meta">Perlu segera dipasok</div>
        <div class="stat-ico">⚠️</div>
    </div>
    <div class="stat-card accent-blue">
        <div class="stat-label">Pasokan Tercatat</div>
        <div class="stat-value"><?= count($riwayat) ?></div>
        <div class="stat-meta">40 catatan terakhir</div>
        <div class="stat-ico">🚚</div>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error"><span>⛔</span><div><?= e(implode(' ', $errors)) ?></div></div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-head">
        <div>
            <h2><?= $mode === 'edit' ? 'Edit Catatan Stok Masuk' : 'Form Stok Masuk' ?></h2>
            <div class="sub"><?= $mode === 'edit' ? 'Perbaiki jumlah atau detail pasokan jika terjadi salah input. Stok produk otomatis disesuaikan.' : 'Stok langsung bertambah setelah disimpan.' ?></div>
        </div>
        <?php if ($mode === 'edit'): ?>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/stok.php?toko=' . $idToko)) ?>">✕ Batal</a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if ($mode === 'tambah' && !$produkList): ?>
            <div class="alert alert-warning"><span>⚠️</span><div>Belum ada barang aktif di toko ini. <a href="<?= e(url('admin/produk.php?toko=' . $idToko . '&aksi=tambah')) ?>">Input barang terlebih dahulu</a>.</div></div>
        <?php endif; ?>
        <form method="post" action="<?= e(url('admin/stok.php?toko=' . $idToko)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="<?= $mode === 'edit' ? 'ubah' : 'simpan' ?>">
            <input type="hidden" name="id_toko" value="<?= (int) $idToko ?>">
            <?php if ($mode === 'edit'): ?>
                <input type="hidden" name="id_stok" value="<?= (int) $form['id_stok'] ?>">
            <?php endif; ?>
            <div class="form-grid three">
                <div class="form-group" style="grid-column: span 2">
                    <label>Produk <span class="req">*</span></label>
                    <?php if ($mode === 'edit'): ?>
                        <input class="input" type="text" value="<?= e($form['nama_buah']) ?> — stok kini <?= e(fmt_qty($form['stok_sekarang'])) ?> <?= e($form['tipe_satuan']) ?>" disabled>
                    <?php else: ?>
                        <select class="input" name="id_produk" id="produkSelect" required>
                            <option value="">— Pilih produk —</option>
                            <?php foreach ($produkList as $pr): ?>
                                <option value="<?= (int) $pr['id_produk'] ?>" <?= (string) $pr['id_produk'] === $form['id_produk'] ? 'selected' : '' ?>
                                        data-harga="<?= e($pr['harga_beli']) ?>"
                                        data-satuan="<?= e($pr['tipe_satuan']) ?>"
                                        data-stok="<?= e($pr['stok']) ?>">
                                    <?= e($pr['nama_buah']) ?> — stok <?= e(fmt_qty($pr['stok'])) ?> <?= e($pr['tipe_satuan']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Jumlah Masuk <span class="req">*</span></label>
                    <input class="input" type="number" step="any" min="0.001" name="jumlah" value="<?= e($form['jumlah']) ?>" required>
                    <div class="form-hint" id="satuanHint">
                        <?= $mode === 'edit'
                            ? 'Satuan: ' . e($form['tipe_satuan']) . ' · stok disesuaikan otomatis.'
                            : 'Satuan mengikuti produk.' ?>
                    </div>
                </div>
                <div class="form-group">
                    <label>Harga Beli / Satuan (Rp)</label>
                    <input class="input" type="number" step="any" min="0" name="harga_beli" id="hargaBeli" value="<?= e($form['harga_beli']) ?>">
                    <div class="form-hint"><?= $mode === 'edit' ? 'Kosongkan / 0 untuk mempertahankan harga beli catatan ini.' : 'Kosongkan untuk memakai harga beli terakhir.' ?></div>
                </div>
                <div class="form-group">
                    <label>Tanggal Masuk</label>
                    <input class="input" type="date" name="tanggal" value="<?= e($form['tanggal']) ?>">
                </div>
                <div class="form-group full">
                    <label>Keterangan</label>
                    <input class="input" type="text" name="keterangan" value="<?= e($form['keterangan']) ?>" placeholder="cth. Kiriman dari Pasar Induk, supplier Budi">
                </div>
            </div>
            <div class="form-actions">
                <?php if ($mode === 'edit'): ?>
                    <button class="btn btn-primary" type="submit">Simpan Perubahan</button>
                    <a class="btn btn-outline" href="<?= e(url('admin/stok.php?toko=' . $idToko)) ?>">Batal</a>
                <?php else: ?>
                    <button class="btn btn-primary" type="submit" <?= !$produkList ? 'disabled' : '' ?>>＋ Simpan Stok Masuk</button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Riwayat Stok Masuk — <?= e($toko['nama_toko']) ?></h2>
            <div class="sub">40 catatan terakhir</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$riwayat): ?>
            <div class="empty"><span class="empty-ico">🚚</span>Belum ada catatan stok masuk.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead><tr><th>Tanggal</th><th>Produk</th><th class="num">Jumlah</th><th class="num">Harga Beli</th><th class="num">Nilai</th><th>Petugas</th><th>Keterangan</th><th class="num">Aksi</th></tr></thead>
                    <tbody>
                    <?php foreach ($riwayat as $r): ?>
                        <tr>
                            <td class="small nowrap"><?= e(tanggal_id($r['tanggal'], false)) ?></td>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava"><?= emoji_buah($r['nama_buah']) ?></span>
                                    <span class="strong"><?= e($r['nama_buah']) ?></span>
                                </div>
                            </td>
                            <td class="num"><span class="badge badge-success">+<?= e(fmt_qty($r['jumlah'])) ?> <?= e($r['tipe_satuan']) ?></span></td>
                            <td class="num"><?= e(rupiah($r['harga_beli'])) ?></td>
                            <td class="num strong"><?= e(rupiah((float) $r['jumlah'] * (float) $r['harga_beli'])) ?></td>
                            <td class="small"><?= e($r['petugas']) ?></td>
                            <td class="small muted"><?= e($r['keterangan'] ?: '—') ?></td>
                            <td class="num">
                                <?php if (empty($r['is_parsel'])): ?>
                                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/stok.php?toko=' . $idToko . '&edit=' . (int) $r['id_stok'])) ?>">Edit</a>
                                <?php else: ?>
                                    <span class="muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
$extraScripts = '<script>
(function(){
  var sel = document.getElementById("produkSelect");
  var harga = document.getElementById("hargaBeli");
  var hint = document.getElementById("satuanHint");
  if (!sel) return;
  sel.addEventListener("change", function(){
    var opt = sel.options[sel.selectedIndex];
    if (!opt || !opt.value) return;
    if (harga && !harga.value) harga.value = opt.getAttribute("data-harga") || "";
    if (hint) hint.textContent = "Satuan: " + (opt.getAttribute("data-satuan") || "-") + " · stok kini " + (opt.getAttribute("data-stok") || "0");
  });
})();
</script>';
require __DIR__ . '/../includes/footer.php';
?>
