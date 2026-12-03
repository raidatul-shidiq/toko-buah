<?php
/**
 * Endpoint simpan transaksi kasir (AJAX JSON).
 */
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

if (!is_logged_in() || !in_array(current_user()['role'] ?? '', ['admin'], true)) {
    json_out(['ok' => false, 'error' => 'Sesi login berakhir. Silakan login ulang.'], 401);
}

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

csrf_check(true);

$user = current_user();
$idToko = (int) $user['id_toko'];
$pdo = db();

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    json_out(['ok' => false, 'error' => 'Data transaksi tidak valid.'], 400);
}

$items = $input['items'] ?? null;
if (!is_array($items) || count($items) === 0) {
    json_out(['ok' => false, 'error' => 'Keranjang kosong.'], 400);
}
if (count($items) > 200) {
    json_out(['ok' => false, 'error' => 'Terlalu banyak item dalam satu transaksi.'], 400);
}

$metodeRaw = strtolower(trim((string) ($input['metode'] ?? 'cash')));
$metodeMap = ['cash' => 'Cash', 'qris' => 'QRIS', 'transfer' => 'Transfer'];
if (!isset($metodeMap[$metodeRaw])) {
    json_out(['ok' => false, 'error' => 'Metode pembayaran tidak valid.'], 400);
}
$metode = $metodeMap[$metodeRaw];

$bayarInput = max(0, to_decimal($input['bayar'] ?? 0));
$diskonManual = max(0, to_decimal($input['diskon_manual'] ?? 0));
$keterangan = trim((string) ($input['keterangan'] ?? ''));
if (strlen($keterangan) > 255) {
    $keterangan = substr($keterangan, 0, 255);
}

try {
    $pdo->beginTransaction();

    // Kunci seluruh produk toko agar stok konsisten saat transaksi bersamaan.
    $stmt = $pdo->prepare('SELECT * FROM tb_produk WHERE id_toko = ? FOR UPDATE');
    $stmt->execute([$idToko]);
    $produkMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $produkMap[(int) $row['id_produk']] = $row;
    }

    // Komponen parsel per produk parsel.
    $stmt = $pdo->prepare(
        'SELECT pi.id_parsel, pi.id_produk, pi.jumlah
         FROM tb_parsel_item pi
         JOIN tb_produk p ON p.id_produk = pi.id_parsel
         WHERE p.id_toko = ?'
    );
    $stmt->execute([$idToko]);
    $komponenMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $komponenMap[(int) $row['id_parsel']][] = $row;
    }

    $toko = current_toko();
    $hhPercent = ($toko && happy_hour_aktif($toko)) ? (float) $toko['happy_hour_diskon'] : 0.0;

    $detail = [];
    $perluStok = [];
    $subtotal = 0.0;

    foreach ($items as $item) {
        $idProduk = (int) ($item['id_produk'] ?? 0);
        $qty = to_decimal($item['jumlah'] ?? 0);
        $isPotong = !empty($item['is_potong']) ? 1 : 0;

        if ($idProduk <= 0 || $qty <= 0) {
            throw new RuntimeException('Terdapat item dengan jumlah tidak valid.');
        }
        if (!isset($produkMap[$idProduk])) {
            throw new RuntimeException('Produk tidak ditemukan pada toko ini.');
        }
        $produk = $produkMap[$idProduk];
        if ((int) $produk['aktif'] !== 1) {
            throw new RuntimeException('Produk "' . $produk['nama_buah'] . '" sudah tidak aktif dijual.');
        }

        $harga = (float) $produk['harga_jual'];
        if ((float) $produk['harga_grosir'] > 0 && (float) $produk['min_qty_grosir'] > 0
            && $qty >= (float) $produk['min_qty_grosir']) {
            $harga = (float) $produk['harga_grosir'];
        }

        $biayaPotong = $isPotong ? (float) $produk['biaya_potong'] : 0.0;
        $dasar = $qty * $harga;

        // Kasir memasukkan nominal harga (Rp) alih-alih berat: hanya untuk barang kiloan non-parsel.
        $nominal = to_decimal($item['nominal'] ?? 0);
        if ($nominal > 0) {
            if ($produk['tipe_satuan'] !== 'kg' || (int) $produk['is_parsel'] === 1) {
                throw new RuntimeException('Input harga hanya untuk barang kiloan.');
            }
            $hargaJual = (float) $produk['harga_jual'];
            $hargaGrosir = (float) $produk['harga_grosir'] > 0 ? (float) $produk['harga_grosir'] : $hargaJual;
            $lo = min($hargaJual, $hargaGrosir);
            $hi = max($hargaJual, $hargaGrosir);
            // Toleransi kecil untuk pembulatan berat (3 desimal).
            if ($nominal < $qty * $lo - $lo * 0.01 - 1 || $nominal > $qty * $hi + $hi * 0.01 + 1) {
                throw new RuntimeException('Nominal harga "' . $produk['nama_buah'] . '" tidak sesuai dengan beratnya. Silakan input ulang.');
            }
            $dasar = $nominal;
        }
        $subtotalItem = round($dasar + $biayaPotong, 2);
        $subtotal += $subtotalItem;

        $detail[] = [
            'id_produk'    => $idProduk,
            'nama_produk'  => $produk['nama_buah'],
            'tipe_satuan'  => $produk['tipe_satuan'],
            'jumlah'       => $qty,
            'harga_satuan' => $harga,
            'is_potong'    => $isPotong,
            'biaya_potong' => $biayaPotong,
            'subtotal'     => $subtotalItem,
            'is_parsel'    => (int) $produk['is_parsel'] === 1,
        ];

        if ((int) $produk['is_parsel'] === 1) {
            $komponen = $komponenMap[$idProduk] ?? [];
            if (!$komponen) {
                throw new RuntimeException('Parsel "' . $produk['nama_buah'] . '" belum memiliki komponen.');
            }
            foreach ($komponen as $kom) {
                $idKomponen = (int) $kom['id_produk'];
                if (!isset($produkMap[$idKomponen])) {
                    throw new RuntimeException('Komponen parsel tidak ditemukan.');
                }
                $butuh = $qty * (float) $kom['jumlah'];
                $perluStok[$idKomponen] = ($perluStok[$idKomponen] ?? 0) + $butuh;
            }
        } else {
            $perluStok[$idProduk] = ($perluStok[$idProduk] ?? 0) + $qty;
        }
    }

    // Validasi stok total (termasuk komponen parsel).
    foreach ($perluStok as $idProduk => $butuh) {
        $stok = (float) ($produkMap[$idProduk]['stok'] ?? 0);
        if ($butuh > $stok + 0.000001) {
            throw new RuntimeException(
                'Stok "' . $produkMap[$idProduk]['nama_buah'] . '" tidak cukup. Dibutuhkan ' .
                fmt_qty($butuh) . ' ' . $produkMap[$idProduk]['tipe_satuan'] .
                ', tersedia ' . fmt_qty($stok) . '.'
            );
        }
    }

    $diskonHH = $hhPercent > 0 ? round($subtotal * $hhPercent / 100, 2) : 0.0;
    $diskon = min($subtotal, round($diskonHH + $diskonManual, 2));
    $total = round($subtotal - $diskon, 2);
    if ($total < 0) {
        $total = 0.0;
    }

    if ($metode === 'Cash') {
        if ($bayarInput + 0.000001 < $total) {
            throw new RuntimeException('Uang diterima kurang dari total tagihan (' . rupiah($total) . ').');
        }
        $bayar = $bayarInput;
    } else {
        $bayar = $total;
    }
    $kembalian = max(0, round($bayar - $total, 2));

    // Nomor faktur unik.
    $noFaktur = '';
    for ($i = 0; $i < 5; $i++) {
        $candidate = 'FK' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $cek = $pdo->prepare('SELECT COUNT(*) FROM tb_penjualan WHERE no_faktur = ?');
        $cek->execute([$candidate]);
        if ((int) $cek->fetchColumn() === 0) {
            $noFaktur = $candidate;
            break;
        }
    }
    if ($noFaktur === '') {
        throw new RuntimeException('Gagal membuat nomor faktur. Silakan coba lagi.');
    }

    $ins = $pdo->prepare(
        'INSERT INTO tb_penjualan
         (id_toko, no_faktur, tanggal_transaksi, subtotal, diskon, total_bayar, bayar, kembalian, metode_pembayaran, id_kasir, keterangan)
         VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $idToko, $noFaktur, $subtotal, $diskon, $total, $bayar, $kembalian,
        $metode, (int) $user['id_user'], $keterangan !== '' ? $keterangan : null,
    ]);
    $idPenjualan = (int) $pdo->lastInsertId();

    $insDetail = $pdo->prepare(
        'INSERT INTO tb_detail_penjualan
         (id_penjualan, id_produk, nama_produk, tipe_satuan, jumlah, harga_satuan, is_potong, biaya_potong, subtotal)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($detail as $d) {
        $insDetail->execute([
            $idPenjualan, $d['id_produk'], $d['nama_produk'], $d['tipe_satuan'],
            $d['jumlah'], $d['harga_satuan'], $d['is_potong'], $d['biaya_potong'], $d['subtotal'],
        ]);
    }

    // Kurangi stok (parsel tidak punya stok sendiri, hanya komponennya).
    $updStok = $pdo->prepare('UPDATE tb_produk SET stok = stok - ? WHERE id_produk = ? AND id_toko = ?');
    foreach ($perluStok as $idProduk => $butuh) {
        $updStok->execute([$butuh, $idProduk, $idToko]);
    }

    $pdo->commit();
    flash('success', 'Transaksi ' . $noFaktur . ' berhasil disimpan. Stok sudah diperbarui.');
    json_out(['ok' => true, 'id_penjualan' => $idPenjualan, 'no_faktur' => $noFaktur]);
} catch (RuntimeException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_out(['ok' => false, 'error' => $ex->getMessage()], 422);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_out(['ok' => false, 'error' => 'Terjadi kesalahan server: ' . $ex->getMessage()], 500);
}
