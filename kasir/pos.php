<?php
require_once __DIR__ . '/../config/config.php';
$user = require_toko();
$pdo = db();
$idToko = (int) $user['id_toko'];
$toko = current_toko();

if (!$toko) {
    flash('error', 'Data toko tidak ditemukan.');
    redirect('toko/dashboard.php');
}

$produkRows = q_all($pdo,
    'SELECT p.*, k.nama_kategori
     FROM tb_produk p
     LEFT JOIN tb_kategori k ON k.id_kategori = p.id_kategori
     WHERE p.id_toko = ? AND p.aktif = 1
     ORDER BY k.nama_kategori ASC, p.nama_buah ASC',
    [$idToko]
);

$komponenMap = [];
$komponenRows = q_all($pdo,
    'SELECT pi.id_parsel, pi.jumlah, pr.stok
     FROM tb_parsel_item pi
     JOIN tb_produk pr ON pr.id_produk = pi.id_produk
     WHERE pr.id_toko = ?',
    [$idToko]
);
foreach ($komponenRows as $k) {
    $komponenMap[(int) $k['id_parsel']][] = $k;
}

$produkJs = [];
foreach ($produkRows as $pr) {
    $isParsel = (int) $pr['is_parsel'] === 1;
    $avail = null;
    if ($isParsel) {
        $avail = null;
        foreach ($komponenMap[(int) $pr['id_produk']] ?? [] as $k) {
            $perPaket = (float) $k['jumlah'];
            if ($perPaket <= 0) {
                continue;
            }
            $bisa = (int) floor((float) $k['stok'] / $perPaket);
            $avail = $avail === null ? $bisa : min($avail, $bisa);
        }
        $avail = $avail ?? 0;
    }
    $produkJs[] = [
        'id'       => (int) $pr['id_produk'],
        'nama'     => $pr['nama_buah'],
        'kode'     => $pr['kode_barcode'],
        'kategori' => $pr['id_kategori'] !== null ? (int) $pr['id_kategori'] : 0,
        'nama_kat' => $pr['nama_kategori'] ?? '',
        'satuan'   => $pr['tipe_satuan'],
        'harga'    => (float) $pr['harga_jual'],
        'grosir'   => (float) $pr['harga_grosir'],
        'min'      => (float) $pr['min_qty_grosir'],
        'stok'     => (float) $pr['stok'],
        'potong'   => (float) $pr['biaya_potong'],
        'parsel'   => $isParsel,
        'avail'    => $avail,
        'emoji'    => emoji_buah($pr['nama_buah']),
    ];
}

$kategoriList = q_all($pdo, 'SELECT * FROM tb_kategori WHERE id_toko = ? ORDER BY nama_kategori', [$idToko]);

$hhPercent = happy_hour_aktif($toko) ? (float) $toko['happy_hour_diskon'] : 0.0;

$pageTitle = 'Kasir';
$pageSubtitle = 'Pilih buah, timbang, lalu bayar';
$active = 'pos';
$bodyClass = 'pos-body';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-bottom:14px">
    <div>
        <h1>Kasir</h1>
        <p><?= e($toko['nama_toko']) ?> · <?= e(tanggal_id(date('Y-m-d H:i:s'))) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('kasir/retur.php')) ?>">↩️ Retur / Koreksi</a>
        <a class="btn btn-outline" href="<?= e(url('toko/stok.php')) ?>">📦 Stok</a>
        <a class="btn btn-outline" href="<?= e(url('toko/dashboard.php')) ?>">🏠 Dashboard</a>
    </div>
</div>

<?php if ($hhPercent > 0): ?>
    <div class="happy-banner">
        <span class="hb-ico">🌙</span>
        <div><b>Happy Hour <?= e(fmt_qty($hhPercent)) ?>%</b> sedang aktif (<?= e(substr($toko['happy_hour_mulai'], 0, 5)) ?>–<?= e(substr($toko['happy_hour_selesai'], 0, 5)) ?>). Diskon otomatis diterapkan pada total belanja.</div>
    </div>
<?php endif; ?>

<div class="pos-layout">
    <div class="pos-left">
        <div class="pos-toolbar">
            <div class="pos-search">
                <span class="ico">🔍</span>
                <input class="input" type="search" id="searchInput" placeholder="Cari nama buah atau barcode…" autocomplete="off">
            </div>
            <div class="pos-scan">
                <input class="input" type="text" id="scanInput" placeholder="📷 Scan barcode + Enter" autocomplete="off">
            </div>
        </div>

        <div class="kategori-bar">
            <button type="button" class="kat-chip active" data-kat="-1">Semua</button>
            <?php foreach ($kategoriList as $kat): ?>
                <button type="button" class="kat-chip" data-kat="<?= (int) $kat['id_kategori'] ?>"><?= e($kat['nama_kategori']) ?></button>
            <?php endforeach; ?>
            <?php if (in_array(0, array_column($produkJs, 'kategori'), true)): ?>
                <button type="button" class="kat-chip" data-kat="0">Tanpa kategori</button>
            <?php endif; ?>
        </div>

        <?php if (!$produkJs): ?>
            <div class="card"><div class="empty">
                <span class="empty-ico">🍎</span>
                Belum ada barang aktif di toko ini.<br>
                <span class="small muted">Input barang hanya dapat dilakukan Super Admin.</span>
            </div></div>
        <?php else: ?>
            <div class="produk-grid" id="produkGrid">
                <?php foreach ($produkJs as $p): ?>
                    <?php
                    $maxStok = $p['parsel'] ? $p['avail'] : $p['stok'];
                    $habis = $maxStok <= 0;
                    $low = !$p['parsel'] && $p['stok'] > 0 && $p['stok'] <= 3;
                    ?>
                    <button type="button" class="produk-card <?= $habis ? 'out' : '' ?>"
                            data-id="<?= (int) $p['id'] ?>" data-kat="<?= (int) $p['kategori'] ?>"
                            <?= $habis ? 'disabled' : '' ?>>
                        <?php if ($p['parsel']): ?>
                            <span class="produk-badge">Parsel</span>
                        <?php elseif ($p['grosir'] > 0 && $p['min'] > 0): ?>
                            <span class="produk-badge grosir">Grosir</span>
                        <?php endif; ?>
                        <span class="produk-emoji"><?= $p['emoji'] ?></span>
                        <span class="produk-nama"><?= e($p['nama']) ?></span>
                        <span class="produk-harga"><?= e(rupiah($p['harga'])) ?> <span>/<?= e($p['satuan']) ?></span></span>
                        <span class="produk-stok <?= $low ? 'low' : '' ?>">
                            <?php if ($p['parsel']): ?>
                                <?= $habis ? 'Stok komponen habis' : 'Bisa ' . $p['avail'] . ' paket' ?>
                            <?php else: ?>
                                Stok <?= e(fmt_qty($p['stok'])) ?> <?= e($p['satuan']) ?>
                            <?php endif; ?>
                        </span>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="empty hidden" id="gridEmpty">
                <span class="empty-ico">🔍</span>Tidak ada produk yang cocok dengan pencarian.
            </div>
        <?php endif; ?>
    </div>

    <div class="cart-panel">
        <div class="cart-head">
            <div>
                <h3>🧺 Keranjang</h3>
                <div class="cart-count" id="cartCount">Belum ada item</div>
            </div>
            <button class="btn btn-ghost btn-sm" type="button" id="clearCart">Kosongkan</button>
        </div>
        <div class="cart-items" id="cartItems">
            <div class="cart-empty">
                <span class="ce-ico">🛒</span>
                Keranjang masih kosong.<br>Klik produk di sebelah kiri.
            </div>
        </div>
        <div class="cart-summary">
            <div class="sum-row"><span>Subtotal</span><span id="sumSubtotal">Rp 0</span></div>
            <div class="sum-row discount <?= $hhPercent > 0 ? '' : 'hidden' ?>" id="sumHHWrap">
                <span>Diskon happy hour (<?= e(fmt_qty($hhPercent)) ?>%)</span>
                <span id="sumHH">− Rp 0</span>
            </div>
            <div class="sum-row" style="align-items:center">
                <span>Diskon manual</span>
                <span style="display:flex;align-items:center;gap:4px">
                    <span class="small muted">Rp</span>
                    <input class="input" type="number" min="0" step="500" id="diskonManual" value="0"
                           style="width:100px;padding:5px 8px;text-align:right">
                </span>
            </div>
            <div class="sum-row grand"><span>Total</span><span id="sumTotal">Rp 0</span></div>
            <div class="cart-actions">
                <button class="btn btn-primary btn-lg" type="button" id="btnBayar" disabled>💵 Bayar Sekarang</button>
            </div>
            <div class="pos-note">Tekan Enter pada kolom barcode untuk menambah produk cepat.</div>
        </div>
    </div>
</div>

<!-- Modal Input Berat -->
<div class="modal-backdrop" id="qtyModal">
    <div class="modal">
        <div class="modal-head">
            <div>
                <h3 id="qtyModalTitle">Input Berat</h3>
                <div class="sub" id="qtyModalSub">Masukkan jumlah timbangan</div>
            </div>
            <button class="modal-close" type="button" data-close="qtyModal">✕</button>
        </div>
        <div class="modal-body">
            <div class="qty-mode" id="qtyMode" role="tablist" aria-label="Cara input">
                <button type="button" class="active" data-mode="berat" role="tab">⚖️ Input Berat (kg)</button>
                <button type="button" data-mode="harga" role="tab">💰 Input Harga (Rp)</button>
            </div>
            <input class="qty-big" type="number" id="qtyInput" step="any" min="0.001" inputmode="decimal" value="1">
            <div class="qty-presets" id="qtyPresets"></div>
            <div class="qty-preview" id="qtyPreview"></div>
            <div class="small muted mt-1" id="qtyHint"></div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-outline" type="button" data-close="qtyModal">Batal</button>
            <button class="btn btn-primary" type="button" id="qtyConfirm">Tambahkan</button>
        </div>
    </div>
</div>

<!-- Modal Pembayaran -->
<div class="modal-backdrop" id="payModal">
    <div class="modal">
        <div class="modal-head">
            <div>
                <h3>Pembayaran</h3>
                <div class="sub" id="payItems">0 item</div>
            </div>
            <button class="modal-close" type="button" data-close="payModal">✕</button>
        </div>
        <div class="modal-body">
            <div class="pay-total">
                <div class="pt-label">TOTAL TAGIHAN</div>
                <div class="pt-value" id="payTotal">Rp 0</div>
            </div>

            <div class="form-group mb-2">
                <label>Metode Pembayaran</label>
                <div class="pay-options">
                    <div class="pay-option">
                        <input type="radio" name="metode" id="mCash" value="Cash" checked>
                        <label for="mCash">💵 Cash</label>
                    </div>
                    <div class="pay-option">
                        <input type="radio" name="metode" id="mQris" value="QRIS">
                        <label for="mQris">📱 QRIS</label>
                    </div>
                </div>
            </div>

            <div id="cashSection">
                <div class="form-group">
                    <label>Uang Diterima (Rp)</label>
                    <input class="input" type="number" id="bayarInput" min="0" step="500" placeholder="Masukkan nominal" style="font-size:17px;font-weight:700">
                </div>
                <div class="quick-cash" id="quickCash"></div>
                <div class="kembalian-box"><span>Kembalian</span><span id="kembalian">Rp 0</span></div>
            </div>

            <div class="form-group mt-2">
                <label>Catatan (opsional)</label>
                <input class="input" type="text" id="keterangan" placeholder="cth. titip 1 kg di kantor">
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn btn-outline" type="button" data-close="payModal">Batal</button>
            <button class="btn btn-primary btn-lg" type="button" id="payConfirm">✅ Selesaikan Pembayaran</button>
        </div>
    </div>
</div>

<script>
(function () {
    "use strict";

    var PRODUK = <?= json_encode($produkJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var HH_PERCENT = <?= json_encode($hhPercent) ?>;
    var SIMPAN_URL = <?= json_encode(url('kasir/simpan.php')) ?>;
    var STRUK_URL = <?= json_encode(url('kasir/struk.php')) ?>;
    var CSRF = <?= json_encode(csrf_token()) ?>;

    var byId = new Map(PRODUK.map(function (p) { return [p.id, p]; }));
    var CART = new Map();

    var elSearch = document.getElementById("searchInput");
    var elScan = document.getElementById("scanInput");
    var elGrid = document.getElementById("produkGrid");
    var elEmpty = document.getElementById("gridEmpty");
    var elCartItems = document.getElementById("cartItems");
    var elCartCount = document.getElementById("cartCount");
    var elSubtotal = document.getElementById("sumSubtotal");
    var elHHWrap = document.getElementById("sumHHWrap");
    var elHH = document.getElementById("sumHH");
    var elDiskon = document.getElementById("diskonManual");
    var elTotal = document.getElementById("sumTotal");
    var btnBayar = document.getElementById("btnBayar");
    var btnClear = document.getElementById("clearCart");

    var qtyModal = document.getElementById("qtyModal");
    var qtyInput = document.getElementById("qtyInput");
    var qtyTitle = document.getElementById("qtyModalTitle");
    var qtySub = document.getElementById("qtyModalSub");
    var qtyHint = document.getElementById("qtyHint");
    var qtyConfirm = document.getElementById("qtyConfirm");
    var qtyProduk = null;
    var qtySisa = 0;
    var qtyModeNow = "berat";
    var qtyPreview = document.getElementById("qtyPreview");
    var qtyPresets = document.getElementById("qtyPresets");

    var payModal = document.getElementById("payModal");
    var payTotal = document.getElementById("payTotal");
    var payItems = document.getElementById("payItems");
    var bayarInput = document.getElementById("bayarInput");
    var kembalian = document.getElementById("kembalian");
    var quickCash = document.getElementById("quickCash");
    var cashSection = document.getElementById("cashSection");
    var payConfirm = document.getElementById("payConfirm");
    var keterangan = document.getElementById("keterangan");

    function rp(n) {
        return "Rp " + Math.round(Number(n) || 0).toLocaleString("id-ID");
    }
    function fq(n) {
        return (Number(n) || 0).toLocaleString("id-ID", { maximumFractionDigits: 3 });
    }
    function hargaSatuan(p, qty) {
        if (p.grosir > 0 && p.min > 0 && qty >= p.min) {
            return p.grosir;
        }
        return p.harga;
    }
    // Harga dasar (tanpa biaya potong). Jika kasir memasukkan harga (Rp), nilainya dipakai apa adanya.
    function itemBase(item) {
        if (item.nominal != null) return item.nominal;
        return item.qty * hargaSatuan(item.p, item.qty);
    }
    function itemSubtotal(item) {
        return itemBase(item) + (item.potong ? item.p.potong : 0);
    }
    // Hitung berat (kg) dari nominal rupiah, mengikuti aturan harga grosir.
    function beratDariHarga(p, nominal) {
        var q = nominal / p.harga;
        if (p.grosir > 0 && p.min > 0 && q >= p.min) {
            q = nominal / p.grosir;
        }
        return Math.round(q * 1000) / 1000;
    }
    var PRESET = {
        berat: [["0,25", 0.25], ["0,5", 0.5], ["1", 1], ["2", 2], ["5", 5]],
        harga: [["5.000", 5000], ["10.000", 10000], ["20.000", 20000], ["50.000", 50000], ["100.000", 100000]]
    };
    function maxStok(p) {
        return p.parsel ? p.avail : p.stok;
    }

    function totals() {
        var sub = 0;
        CART.forEach(function (item) { sub += itemSubtotal(item); });
        var hh = Math.round(sub * HH_PERCENT / 100);
        var maxManual = Math.max(0, sub - hh);
        var manual = parseFloat(elDiskon.value);
        if (isNaN(manual) || manual < 0) manual = 0;
        if (manual > maxManual) {
            manual = maxManual;
            elDiskon.value = maxManual;
        }
        return { sub: sub, hh: hh, manual: manual, total: Math.max(0, sub - hh - manual) };
    }

    function renderCart() {
        var html = "";
        var jumlahItem = 0;
        CART.forEach(function (item) {
            var p = item.p;
            var harga = hargaSatuan(p, item.qty);
            var subtotal = itemSubtotal(item);
            var grosirAktif = p.grosir > 0 && p.min > 0 && item.qty >= p.min;
            jumlahItem++;
            html += '<div class="cart-item" data-id="' + p.id + '">' +
                '<div class="ci-emoji">' + p.emoji + '</div>' +
                '<div class="ci-body">' +
                    '<div class="ci-name">' + escapeHtml(p.nama) + '</div>' +
                    '<div class="ci-meta">' + rp(harga) + ' / ' + p.satuan + (grosirAktif ? ' · <b>harga grosir</b>' : '') + (item.nominal != null ? ' · <b>input harga</b>' : '') + '</div>' +
                    '<div class="ci-controls">' +
                        '<div class="ci-qty">' +
                            '<button type="button" data-act="minus" data-id="' + p.id + '">−</button>' +
                            '<input class="ci-qty-input" type="number" data-id="' + p.id + '" value="' + item.qty + '" step="' + (p.satuan === 'kg' ? '0.01' : '1') + '" min="' + (p.satuan === 'kg' ? '0.01' : '1') + '">' +
                            '<button type="button" data-act="plus" data-id="' + p.id + '">+</button>' +
                        '</div>' +
                        (p.potong > 0
                            ? '<label class="ci-potong"><input type="checkbox" class="ci-potong-cb" data-id="' + p.id + '"' + (item.potong ? ' checked' : '') + '> Potong +' + rp(p.potong) + '</label>'
                            : '') +
                    '</div>' +
                '</div>' +
                '<div class="ci-right">' +
                    '<div class="ci-sub">' + rp(subtotal) + '</div>' +
                    '<button type="button" class="ci-del" data-id="' + p.id + '" title="Hapus">✕</button>' +
                '</div>' +
            '</div>';
        });
        if (!html) {
            html = '<div class="cart-empty"><span class="ce-ico">🛒</span>Keranjang masih kosong.<br>Klik produk di sebelah kiri.</div>';
        }
        elCartItems.innerHTML = html;
        elCartCount.textContent = jumlahItem === 0 ? "Belum ada item" : jumlahItem + " jenis item";

        var t = totals();
        elSubtotal.textContent = rp(t.sub);
        if (HH_PERCENT > 0) {
            elHH.textContent = "− " + rp(t.hh);
            elHHWrap.classList.toggle("hidden", t.hh <= 0);
        }
        elTotal.textContent = rp(t.total);
        btnBayar.disabled = CART.size === 0;
    }

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
        });
    }

    function addProduk(p) {
        var max = maxStok(p);
        if (max <= 0) {
            TBPopup.notify("warning", "Stok produk ini habis.");
            return;
        }
        if (p.satuan === "kg") {
            qtyProduk = p;
            qtyTitle.textContent = p.nama;
            qtySub.textContent = rp(p.harga) + " / kg" + (p.grosir > 0 ? " · grosir ≥ " + fq(p.min) + " kg: " + rp(p.grosir) : "");
            var existing = CART.get(p.id);
            var sisa = max - (existing ? existing.qty : 0);
            qtySisa = sisa;
            qtyHint.textContent = "Stok tersedia " + fq(p.stok) + " kg" + (existing ? " · sudah di keranjang " + fq(existing.qty) + " kg" : "");
            setQtyMode("berat");
            qtyModal.classList.add("open");
            setTimeout(function () { qtyInput.focus(); qtyInput.select(); }, 60);
            return;
        }
        var existingPcs = CART.get(p.id);
        var current = existingPcs ? existingPcs.qty : 0;
        if (current + 1 > max) {
            TBPopup.notify("warning", "Stok tidak cukup. " + (p.parsel ? "Paket tersedia " + max : "Sisa stok " + fq(max) + " " + p.satuan) + ".");
            return;
        }
        if (existingPcs) {
            existingPcs.qty += 1;
        } else {
            CART.set(p.id, { p: p, qty: 1, potong: false, nominal: null });
        }
        renderCart();
    }

    if (elGrid) {
        elGrid.addEventListener("click", function (ev) {
            var card = ev.target.closest(".produk-card");
            if (!card || card.disabled) return;
            var p = byId.get(Number(card.dataset.id));
            if (p) addProduk(p);
        });
    }

    function setQtyMode(mode) {
        qtyModeNow = mode;
        document.querySelectorAll("#qtyMode button").forEach(function (b) {
            b.classList.toggle("active", b.dataset.mode === mode);
        });
        qtyPresets.innerHTML = "";
        PRESET[mode].forEach(function (pr) {
            var b = document.createElement("button");
            b.type = "button";
            b.textContent = pr[0];
            b.addEventListener("click", function () {
                qtyInput.value = pr[1];
                qtyInput.focus();
                updateQtyPreview();
            });
            qtyPresets.appendChild(b);
        });
        if (mode === "berat") {
            qtyTitle.textContent = qtyProduk ? qtyProduk.nama : "Input Berat";
            qtyInput.step = "any";
            qtyInput.min = "0.001";
            qtyInput.placeholder = "Berat (kg)";
            qtyInput.value = 1;
        } else {
            qtyInput.step = "any";
            qtyInput.min = "1";
            qtyInput.placeholder = "Harga (Rp)";
            qtyInput.value = "";
        }
        updateQtyPreview();
        qtyInput.focus();
        qtyInput.select();
    }

    function bacaQtyInput() {
        var v = parseFloat(String(qtyInput.value).replace(",", "."));
        return isNaN(v) ? 0 : v;
    }

    function updateQtyPreview() {
        if (!qtyProduk) return;
        var v = bacaQtyInput();
        if (!(v > 0)) {
            qtyPreview.textContent = "";
            return;
        }
        if (qtyModeNow === "berat") {
            var q = v;
            qtyPreview.innerHTML = "= <b>" + rp(q * hargaSatuan(qtyProduk, q)) + "</b>";
        } else {
            qtyPreview.innerHTML = "= <b>" + fq(beratDariHarga(qtyProduk, v)) + " kg</b>";
        }
    }

    document.querySelectorAll("#qtyMode button").forEach(function (b) {
        b.addEventListener("click", function () { setQtyMode(b.dataset.mode); });
    });
    qtyInput.addEventListener("input", updateQtyPreview);
    qtyInput.addEventListener("keydown", function (ev) {
        if (ev.key === "Enter") {
            ev.preventDefault();
            qtyConfirm.click();
        }
    });

    qtyConfirm.addEventListener("click", function () {
        if (!qtyProduk) return;
        var v = bacaQtyInput();
        var p = qtyProduk;
        var byHarga = qtyModeNow === "harga";
        if (!(v > 0)) {
            TBPopup.notify("warning", byHarga ? "Masukkan harga yang valid." : "Masukkan berat yang valid.");
            return;
        }
        var q = byHarga ? beratDariHarga(p, v) : v;
        var nominalBaru = byHarga ? Math.round(v) : null;
        if (!(q > 0)) {
            TBPopup.notify("warning", "Harga terlalu kecil untuk produk ini.");
            return;
        }
        var existing = CART.get(p.id);
        var current = existing ? existing.qty : 0;
        var max = maxStok(p);
        if (current + q > max + 0.0001) {
            var sisaKg = Math.max(0, max - current);
            TBPopup.notify("warning", "Melebihi stok tersedia (" + fq(sisaKg) + " " + p.satuan + " lagi" +
                (byHarga ? " ≈ " + rp(sisaKg * p.harga) : "") + ").");
            return;
        }
        if (existing) {
            var gabungQty = Math.round((existing.qty + q) * 1000) / 1000;
            if (byHarga || existing.nominal != null) {
                // Salah satu diinput lewat harga: simpan total rupiahnya agar tidak bergeser.
                var baseBaru = byHarga ? nominalBaru : q * hargaSatuan(p, gabungQty);
                existing.nominal = Math.round(itemBase(existing) + baseBaru);
            }
            existing.qty = gabungQty;
        } else {
            CART.set(p.id, { p: p, qty: q, potong: false, nominal: nominalBaru });
        }
        qtyModal.classList.remove("open");
        qtyProduk = null;
        renderCart();
    });

    elCartItems.addEventListener("click", function (ev) {
        var del = ev.target.closest(".ci-del");
        if (del) {
            CART.delete(Number(del.dataset.id));
            renderCart();
            return;
        }
        var btn = ev.target.closest("[data-act]");
        if (btn) {
            var id = Number(btn.dataset.id);
            var item = CART.get(id);
            if (!item) return;
            var step = item.p.satuan === "kg" ? 0.1 : 1;
            var max = maxStok(item.p);
            var q = item.qty + (btn.dataset.act === "plus" ? step : -step);
            q = Math.round(q * 1000) / 1000;
            if (q <= 0) {
                CART.delete(id);
            } else if (q > max) {
                TBPopup.notify("warning", "Melebihi stok tersedia (" + fq(max) + " " + item.p.satuan + ").");
            } else {
                item.qty = q;
                item.nominal = null;
            }
            renderCart();
        }
    });

    elCartItems.addEventListener("change", function (ev) {
        var input = ev.target.closest(".ci-qty-input");
        if (input) {
            var id = Number(input.dataset.id);
            var item = CART.get(id);
            if (!item) return;
            var q = parseFloat(String(input.value).replace(",", "."));
            if (isNaN(q) || q <= 0) {
                CART.delete(id);
                renderCart();
                return;
            }
            if (item.p.satuan !== "kg") q = Math.round(q);
            var max = maxStok(item.p);
            if (q > max) {
                TBPopup.notify("warning", "Stok hanya " + fq(max) + " " + item.p.satuan + ".");
                q = max;
            }
            item.qty = q;
            item.nominal = null;
            renderCart();
            return;
        }
        var cb = ev.target.closest(".ci-potong-cb");
        if (cb) {
            var it = CART.get(Number(cb.dataset.id));
            if (it) {
                it.potong = cb.checked;
                renderCart();
            }
        }
    });

    elDiskon.addEventListener("input", function () { renderCart(); });

    btnClear.addEventListener("click", function () {
        if (CART.size === 0) return;
        TBPopup.confirm("Kosongkan seluruh keranjang?", function () {
            CART.clear();
            elDiskon.value = 0;
            renderCart();
        }, { okText: "Ya, kosongkan" });
    });

    // ----- Filter produk -----
    var activeKat = -1;
    function applyFilter() {
        if (!elGrid) return;
        var q = elSearch.value.toLowerCase().trim();
        var tampil = 0;
        elGrid.querySelectorAll(".produk-card").forEach(function (card) {
            var p = byId.get(Number(card.dataset.id));
            if (!p) return;
            var cocokKat = activeKat === -1 || p.kategori === activeKat;
            var cocokQ = q === "" || p.nama.toLowerCase().indexOf(q) !== -1 || p.kode.toLowerCase().indexOf(q) !== -1;
            var tampilCard = cocokKat && cocokQ;
            card.style.display = tampilCard ? "" : "none";
            if (tampilCard) tampil++;
        });
        if (elEmpty) elEmpty.classList.toggle("hidden", tampil > 0);
    }
    if (elSearch) elSearch.addEventListener("input", applyFilter);
    document.querySelectorAll(".kat-chip").forEach(function (chip) {
        chip.addEventListener("click", function () {
            document.querySelectorAll(".kat-chip").forEach(function (c) { c.classList.remove("active"); });
            chip.classList.add("active");
            activeKat = Number(chip.dataset.kat);
            applyFilter();
        });
    });

    if (elScan) {
        elScan.addEventListener("keydown", function (ev) {
            if (ev.key !== "Enter") return;
            ev.preventDefault();
            var code = elScan.value.trim().toLowerCase();
            if (code === "") return;
            var p = PRODUK.find(function (x) { return x.kode.toLowerCase() === code; });
            if (p) {
                addProduk(p);
                elScan.value = "";
            } else {
                TBPopup.notify("warning", "Barcode \"" + code + "\" tidak ditemukan.");
                elScan.select();
            }
        });
    }

    // ----- Pembayaran -----
    function openPay() {
        if (CART.size === 0) return;
        var t = totals();
        payTotal.textContent = rp(t.total);
        payItems.textContent = CART.size + " jenis item · " + rp(t.sub) + " subtotal";
        bayarInput.value = "";
        keterangan.value = "";
        payConfirm.disabled = false;
        document.getElementById("mCash").checked = true;
        cashSection.style.display = "";
        updatePay();
        buildQuickCash(t.total);
        payModal.classList.add("open");
        setTimeout(function () { bayarInput.focus(); }, 80);
    }

    function currentMetode() {
        var el = document.querySelector('input[name="metode"]:checked');
        return el ? el.value : "Cash";
    }

    function updatePay() {
        var t = totals();
        var metode = currentMetode();
        cashSection.style.display = metode === "Cash" ? "" : "none";
        payTotal.textContent = rp(t.total);
        if (metode !== "Cash") {
            kembalian.textContent = rp(0);
            return;
        }
        var bayar = parseFloat(bayarInput.value);
        if (isNaN(bayar)) bayar = 0;
        var selisih = bayar - t.total;
        kembalian.textContent = selisih < 0 ? "Kurang " + rp(Math.abs(selisih)) : rp(selisih);
        kembalian.style.color = selisih < 0 ? "#b91c1c" : "#166534";
    }

    function buildQuickCash(total) {
        quickCash.innerHTML = "";
        var nominal = [Math.ceil(total / 1000) * 1000, Math.ceil(total / 10000) * 10000, 50000, 100000, 200000];
        var unik = [];
        nominal.forEach(function (n) {
            if (n >= total && unik.indexOf(n) === -1) unik.push(n);
        });
        unik.slice(0, 5).forEach(function (n, i) {
            var b = document.createElement("button");
            b.type = "button";
            b.textContent = i === 0 && n === total ? "Uang Pas" : rp(n);
            b.addEventListener("click", function () {
                bayarInput.value = n;
                updatePay();
            });
            quickCash.appendChild(b);
        });
    }

    document.querySelectorAll('input[name="metode"]').forEach(function (r) {
        r.addEventListener("change", updatePay);
    });
    bayarInput.addEventListener("input", updatePay);

    btnBayar.addEventListener("click", openPay);

    payConfirm.addEventListener("click", function () {
        var t = totals();
        var metode = currentMetode();
        var bayar = t.total;
        if (metode === "Cash") {
            bayar = parseFloat(bayarInput.value);
            if (isNaN(bayar)) bayar = 0;
            if (bayar < t.total) {
                TBPopup.notify("error", "Uang diterima kurang dari total tagihan (" + rp(t.total) + ").");
                bayarInput.focus();
                return;
            }
        }
        var items = [];
        CART.forEach(function (it) {
            var row = { id_produk: it.p.id, jumlah: it.qty, is_potong: it.potong ? 1 : 0 };
            if (it.nominal != null) row.nominal = it.nominal;
            items.push(row);
        });
        payConfirm.disabled = true;

        fetch(SIMPAN_URL, {
            method: "POST",
            headers: { "Content-Type": "application/json", "X-CSRF-Token": CSRF },
            body: JSON.stringify({
                items: items,
                metode: metode,
                bayar: bayar,
                diskon_manual: t.manual,
                keterangan: keterangan.value
            })
        }).then(function (res) {
            return res.json().then(function (data) { return { ok: res.ok, data: data }; });
        }).then(function (r) {
            if (r.data && r.data.ok) {
                window.location.href = STRUK_URL + "?id=" + encodeURIComponent(r.data.id_penjualan);
            } else {
                payConfirm.disabled = false;
                TBPopup.notify("error", (r.data && r.data.error) || "Gagal menyimpan transaksi.");
            }
        }).catch(function () {
            payConfirm.disabled = false;
            TBPopup.notify("error", "Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.");
        });
    });

    // Modal close
    document.querySelectorAll("[data-close]").forEach(function (b) {
        b.addEventListener("click", function () {
            var m = document.getElementById(b.dataset.close);
            if (m) m.classList.remove("open");
        });
    });
    [qtyModal, payModal].forEach(function (m) {
        m.addEventListener("click", function (ev) {
            if (ev.target === m) m.classList.remove("open");
        });
    });
    document.addEventListener("keydown", function (ev) {
        if (ev.key === "Escape") {
            qtyModal.classList.remove("open");
            payModal.classList.remove("open");
            qtyProduk = null;
        }
    });

    renderCart();
    if (elScan) elScan.focus();
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
