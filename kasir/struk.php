<?php
require_once __DIR__ . '/../config/config.php';
$user = require_login();

$id = to_int(g('id'));
if ($id <= 0) {
    flash('error', 'Nomor transaksi tidak valid.');
    redirect(is_super_admin() ? 'admin/dashboard.php' : 'kasir/pos.php');
}

$pdo = db();
if (is_super_admin()) {
    $trx = q_row($pdo,
        'SELECT p.*, u.nama AS kasir FROM tb_penjualan p JOIN tb_user u ON u.id_user = p.id_kasir WHERE p.id_penjualan = ?',
        [$id]
    );
} else {
    $idToko = user_toko_id();
    $trx = q_row($pdo,
        'SELECT p.*, u.nama AS kasir FROM tb_penjualan p JOIN tb_user u ON u.id_user = p.id_kasir
         WHERE p.id_penjualan = ? AND p.id_toko = ?',
        [$id, $idToko]
    );
}

if (!$trx) {
    flash('error', 'Transaksi tidak ditemukan.');
    redirect(is_super_admin() ? 'admin/dashboard.php' : 'kasir/pos.php');
}

$toko = q_row($pdo, 'SELECT * FROM tb_toko WHERE id_toko = ?', [$trx['id_toko']]);
$detail = q_all($pdo, 'SELECT * FROM tb_detail_penjualan WHERE id_penjualan = ? ORDER BY id_detail', [$id]);
$returDisetujui = q_all($pdo,
    "SELECT * FROM tb_retur WHERE id_penjualan = ? AND status = 'disetujui' ORDER BY id_retur",
    [$id]
);
$totalRetur = 0.0;
foreach ($returDisetujui as $r) {
    $totalRetur += (float) $r['nominal'];
}

$pageTitle = 'Struk ' . $trx['no_faktur'];
$pageSubtitle = 'Bukti pembayaran pelanggan';
$active = 'pos';
require __DIR__ . '/../includes/header.php';
?>

<div class="receipt-page">
    <div class="receipt-actions no-print">
        <button class="btn btn-primary" type="button" onclick="window.print()">🖨️ Cetak Struk</button>
        <?php if (!is_super_admin()): ?>
            <a class="btn btn-outline" href="<?= e(url('kasir/pos.php')) ?>">＋ Transaksi Baru</a>
            <a class="btn btn-outline" href="<?= e(url('kasir/retur.php?penjualan=' . (int) $trx['id_penjualan'])) ?>">↩️ Ajukan Retur</a>
            <a class="btn btn-ghost" href="<?= e(url('toko/dashboard.php')) ?>">🏠 Dashboard</a>
        <?php else: ?>
            <a class="btn btn-outline" href="<?= e(url('admin/dashboard.php')) ?>">← Dashboard</a>
        <?php endif; ?>
    </div>

    <div class="receipt-paper">
        <img class="receipt-logo" src="<?= e(url('assets/img/logo.png')) ?>" alt="Logo Aneka Buah dan Juice Salwa">
        <h2><?= e($toko['nama_toko'] ?? APP_NAME) ?></h2>
        <div class="r-sub">
            <?= e($toko['alamat'] ?? '') ?><?= !empty($toko['alamat']) && !empty($toko['telepon']) ? '<br>' : '' ?>
            <?= !empty($toko['telepon']) ? 'Telp. ' . e($toko['telepon']) : '' ?>
        </div>

        <div class="receipt-divider"></div>

        <div class="receipt-meta"><span>No. Faktur</span><span><?= e($trx['no_faktur']) ?></span></div>
        <div class="receipt-meta"><span>Tanggal</span><span><?= e(date('d/m/Y H:i', strtotime($trx['tanggal_transaksi']))) ?></span></div>
        <div class="receipt-meta"><span>Kasir</span><span><?= e($trx['kasir']) ?></span></div>
        <div class="receipt-meta"><span>Pembayaran</span><span><?= e($trx['metode_pembayaran']) ?></span></div>

        <div class="receipt-divider"></div>

        <table class="receipt-items">
            <tbody>
            <?php foreach ($detail as $d): ?>
                <tr>
                    <td colspan="2" class="ri-name"><?= e($d['nama_produk']) ?></td>
                </tr>
                <tr>
                    <td class="ri-detail">
                        <?= e(fmt_qty($d['jumlah'])) ?> <?= e($d['tipe_satuan']) ?> × <?= e(rupiah($d['harga_satuan'])) ?>
                        <?php if ($d['is_potong']): ?>
                            <br>+ Jasa potong/kupas <?= e(rupiah($d['biaya_potong'])) ?>
                        <?php endif; ?>
                    </td>
                    <td class="ri-sub"><?= e(rupiah($d['subtotal'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <div class="receipt-divider"></div>

        <div class="receipt-total"><span>Subtotal</span><span><?= e(rupiah($trx['subtotal'])) ?></span></div>
        <?php if ((float) $trx['diskon'] > 0): ?>
            <div class="receipt-total"><span>Diskon</span><span>− <?= e(rupiah($trx['diskon'])) ?></span></div>
        <?php endif; ?>
        <div class="receipt-total grand"><span>TOTAL</span><span><?= e(rupiah($trx['total_bayar'])) ?></span></div>
        <div class="receipt-total"><span>Bayar (<?= e($trx['metode_pembayaran']) ?>)</span><span><?= e(rupiah($trx['bayar'])) ?></span></div>
        <div class="receipt-total"><span>Kembalian</span><span><?= e(rupiah($trx['kembalian'])) ?></span></div>

        <?php if ($returDisetujui): ?>
            <div class="receipt-divider"></div>
            <div class="receipt-meta"><span>Retur disetujui</span><span></span></div>
            <?php foreach ($returDisetujui as $r): ?>
                <div class="receipt-total">
                    <span><?= e($r['nama_produk']) ?> (<?= e(fmt_qty($r['jumlah'])) ?> <?= e($r['tipe_satuan']) ?>)</span>
                    <span>− <?= e(rupiah($r['nominal'])) ?></span>
                </div>
            <?php endforeach; ?>
            <div class="receipt-total grand"><span>TOTAL BERSIH</span><span><?= e(rupiah(max(0, (float) $trx['total_bayar'] - $totalRetur))) ?></span></div>
        <?php endif; ?>

        <?php if (!empty($trx['keterangan'])): ?>
            <div class="receipt-divider"></div>
            <div class="receipt-meta"><span>Catatan</span><span><?= e($trx['keterangan']) ?></span></div>
        <?php endif; ?>

        <div class="receipt-divider"></div>

        <div class="receipt-foot">
            Terima kasih telah berbelanja 🙏<br>
            Buah segar, pelanggan senang 🍉<br>
            — <?= e(APP_NAME) ?> —
        </div>
    </div>

    <div class="receipt-actions no-print">
        <div class="small muted">Simpan struk ini sebagai bukti pembayaran yang sah.</div>
    </div>
</div>

<?php if (g('print') === '1'): ?>
    <script>window.addEventListener("load", function () { window.print(); });</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
