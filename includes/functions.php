<?php

/**
 * Kumpulan helper umum aplikasi.
 */

function url(string $path = ''): string
{
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function p(string $key, $default = ''): string
{
    return trim((string) ($_POST[$key] ?? $default));
}

function g(string $key, $default = ''): string
{
    return trim((string) ($_GET[$key] ?? $default));
}

function to_decimal($value): float
{
    if (is_int($value) || is_float($value)) {
        return (float) $value;
    }
    $s = trim((string) $value);
    if ($s === '') {
        return 0.0;
    }
    $s = str_replace(['Rp', 'rp', ' '], '', $s);
    if (strpos($s, ',') !== false) {
        // Format Indonesia: 1.234,56
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    return (float) $s;
}

function to_int($value): int
{
    return (int) round(to_decimal($value));
}

function rupiah($value): string
{
    return 'Rp ' . number_format(round((float) $value), 0, ',', '.');
}

function fmt_qty($value): string
{
    $s = number_format((float) $value, 3, ',', '.');
    $s = rtrim(rtrim($s, '0'), ',');
    return $s === '' ? '0' : $s;
}

function satuan_label(string $satuan): string
{
    $map = ['kg' => 'kg', 'pcs' => 'pcs', 'pack' => 'pack'];
    return $map[$satuan] ?? $satuan;
}

function role_label(string $role): string
{
    $map = [
        'super_admin' => 'Super Admin',
        'admin' => 'Admin',
    ];
    return $map[$role] ?? $role;
}

/**
 * Status permintaan retur + kelas badge yang sesuai.
 */
function retur_status_label(string $status): string
{
    $map = [
        'menunggu' => 'Menunggu Super Admin',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
    ];
    return $map[$status] ?? $status;
}

function retur_status_class(string $status): string
{
    $map = [
        'menunggu' => 'badge-warning',
        'disetujui' => 'badge-success',
        'ditolak' => 'badge-danger',
    ];
    return $map[$status] ?? 'badge-muted';
}

/**
 * Daftar toko lengkap untuk pemilih toko di area Super Admin.
 */
function toko_picker_list(PDO $pdo): array
{
    return q_all(
        $pdo,
        'SELECT t.*,
            (SELECT COUNT(*) FROM tb_produk p WHERE p.id_toko = t.id_toko AND p.aktif = 1) AS jumlah_produk,
            (SELECT COUNT(*) FROM tb_user u WHERE u.id_toko = t.id_toko) AS jumlah_user,
            (SELECT COALESCE(SUM(pj.total_bayar),0) FROM tb_penjualan pj
                WHERE pj.id_toko = t.id_toko
                  AND DATE_FORMAT(pj.tanggal_transaksi, "%Y-%m") = DATE_FORMAT(CURDATE(), "%Y-%m")) AS omzet_bulan
         FROM tb_toko t
         ORDER BY t.nama_toko ASC'
    );
}

function emoji_buah(string $nama): string
{
    $n = strtolower($nama);
    $map = [
        'apel' => '🍎',
        'jeruk' => '🍊',
        'pisang' => '🍌',
        'anggur' => '🍇',
        'semangka' => '🍉',
        'stroberi' => '🍓',
        'strawber' => '🍓',
        'mangga' => '🥭',
        'nanas' => '🍍',
        'alpukat' => '🥑',
        'kelapa' => '🥥',
        'melon' => '🍈',
        'pir' => '🍐',
        'lemon' => '🍋',
        'tomat' => '🍅',
        'kiwi' => '🥝',
        'delima' => '🍎',
        'salak' => '🍏',
        'rambutan' => '🍒',
        'duku' => '🍈',
        'parsel' => '🎁',
        'paket' => '🎁',
        'potong' => '🍽️',
    ];
    foreach ($map as $key => $emoji) {
        if (strpos($n, $key) !== false) {
            return $emoji;
        }
    }
    return '🍏';
}

/* ===================== QUERY HELPERS ===================== */

function q_val(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

function q_row(PDO $pdo, string $sql, array $params = []): ?array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

function q_all(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/* ===================== STOK ===================== */

/**
 * Tambah stok masuk untuk satu produk (non-parsel) di satu toko.
 * Mengembalikan ['ok' => bool, 'error' => ?string, 'produk' => ?array].
 * Dipakai oleh halaman Super Admin dan Admin toko agar logikanya sama.
 */
function tambah_stok(PDO $pdo, int $idToko, int $idProduk, float $jumlah, float $hargaBeli, string $tanggal, string $keterangan, int $idUser): array
{
    if ($idProduk <= 0) {
        return ['ok' => false, 'error' => 'Pilih produk terlebih dahulu.', 'produk' => null];
    }
    if ($jumlah <= 0) {
        return ['ok' => false, 'error' => 'Jumlah stok masuk harus lebih dari 0.', 'produk' => null];
    }
    $dt = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
        $tanggal = date('Y-m-d');
    }
    if (strlen($keterangan) > 255) {
        $keterangan = substr($keterangan, 0, 255);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM tb_produk WHERE id_produk = ? AND id_toko = ? AND is_parsel = 0 FOR UPDATE');
        $stmt->execute([$idProduk, $idToko]);
        $produk = $stmt->fetch();
        if (!$produk) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Produk tidak valid (produk parsel tidak memiliki stok sendiri).', 'produk' => null];
        }
        if ($hargaBeli <= 0) {
            $hargaBeli = (float) $produk['harga_beli'];
        }
        $tglMasuk = $produk['tanggal_masuk'] ? min($produk['tanggal_masuk'], $tanggal) : $tanggal;

        $upd = $pdo->prepare('UPDATE tb_produk SET stok = stok + ?, harga_beli = ?, tanggal_masuk = ? WHERE id_produk = ? AND id_toko = ?');
        $upd->execute([number_format($jumlah, 3, '.', ''), number_format($hargaBeli, 2, '.', ''), $tglMasuk, $idProduk, $idToko]);

        $ins = $pdo->prepare(
            'INSERT INTO tb_stok_masuk (id_toko, id_produk, jumlah, harga_beli, tanggal, keterangan, id_user)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([$idToko, $idProduk, number_format($jumlah, 3, '.', ''), number_format($hargaBeli, 2, '.', ''), $tanggal, $keterangan !== '' ? $keterangan : null, $idUser]);
        $pdo->commit();
        return ['ok' => true, 'error' => null, 'produk' => $produk];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Gagal menambah stok: ' . $ex->getMessage(), 'produk' => null];
    }
}

/**
 * Ubah catatan stok masuk yang sudah ada dan sesuaikan stok produk secara atomik.
 * Mengembalikan ['ok' => bool, 'error' => ?string, 'produk' => ?array, 'selisih' => float].
 */
function ubah_stok_masuk(PDO $pdo, int $idToko, int $idStok, float $jumlahBaru, float $hargaBeliBaru, string $tanggal, string $keterangan): array
{
    if ($idStok <= 0) {
        return ['ok' => false, 'error' => 'Data stok masuk tidak valid.', 'produk' => null, 'selisih' => 0.0];
    }
    if ($jumlahBaru <= 0) {
        return ['ok' => false, 'error' => 'Jumlah stok masuk harus lebih dari 0.', 'produk' => null, 'selisih' => 0.0];
    }
    if ($hargaBeliBaru < 0) {
        return ['ok' => false, 'error' => 'Harga beli tidak boleh negatif.', 'produk' => null, 'selisih' => 0.0];
    }
    $dt = DateTime::createFromFormat('Y-m-d', $tanggal);
    if (!$dt || $dt->format('Y-m-d') !== $tanggal) {
        $tanggal = date('Y-m-d');
    }
    if (strlen($keterangan) > 255) {
        $keterangan = substr($keterangan, 0, 255);
    }

    try {
        $pdo->beginTransaction();

        $stmtStok = $pdo->prepare('SELECT * FROM tb_stok_masuk WHERE id_stok = ? AND id_toko = ? FOR UPDATE');
        $stmtStok->execute([$idStok, $idToko]);
        $stokLama = $stmtStok->fetch();
        if (!$stokLama) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Catatan stok masuk tidak ditemukan pada toko ini.', 'produk' => null, 'selisih' => 0.0];
        }

        $idProduk = (int) $stokLama['id_produk'];
        $stmtProd = $pdo->prepare('SELECT * FROM tb_produk WHERE id_produk = ? AND id_toko = ? AND is_parsel = 0 FOR UPDATE');
        $stmtProd->execute([$idProduk, $idToko]);
        $produk = $stmtProd->fetch();
        if (!$produk) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Produk tidak ditemukan atau merupakan paket parsel.', 'produk' => null, 'selisih' => 0.0];
        }

        $jumlahLama  = (float) $stokLama['jumlah'];
        $selisih     = round($jumlahBaru - $jumlahLama, 3);
        $stokSesudah = round((float) $produk['stok'] + $selisih, 3);
        if ($stokSesudah < 0) {
            $pdo->rollBack();
            return [
                'ok'      => false,
                'error'   => 'Jumlah baru terlalu kecil. Stok saat ini (' . fmt_qty($produk['stok']) . ' ' . $produk['tipe_satuan'] . ') tidak mencukupi untuk dikurangi ' . fmt_qty(abs($selisih)) . ' ' . $produk['tipe_satuan'] . '.',
                'produk'  => null,
                'selisih' => 0.0,
            ];
        }

        $hargaSimpan = $hargaBeliBaru > 0 ? $hargaBeliBaru : (float) $stokLama['harga_beli'];

        // Perbarui stok produk; jika ini catatan stok masuk terbaru, sinkronkan harga beli juga.
        $latestId = (int) q_val($pdo, 'SELECT MAX(id_stok) FROM tb_stok_masuk WHERE id_produk = ? AND id_toko = ?', [$idProduk, $idToko]);
        if ($latestId === $idStok && $hargaBeliBaru > 0) {
            $upd = $pdo->prepare('UPDATE tb_produk SET stok = ?, harga_beli = ? WHERE id_produk = ? AND id_toko = ?');
            $upd->execute([number_format($stokSesudah, 3, '.', ''), number_format($hargaSimpan, 2, '.', ''), $idProduk, $idToko]);
        } else {
            $upd = $pdo->prepare('UPDATE tb_produk SET stok = ? WHERE id_produk = ? AND id_toko = ?');
            $upd->execute([number_format($stokSesudah, 3, '.', ''), $idProduk, $idToko]);
        }

        $updStok = $pdo->prepare(
            'UPDATE tb_stok_masuk SET jumlah = ?, harga_beli = ?, tanggal = ?, keterangan = ? WHERE id_stok = ? AND id_toko = ?'
        );
        $updStok->execute([
            number_format($jumlahBaru, 3, '.', ''),
            number_format($hargaSimpan, 2, '.', ''),
            $tanggal,
            $keterangan !== '' ? $keterangan : null,
            $idStok,
            $idToko,
        ]);

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'produk' => $produk, 'selisih' => $selisih];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Gagal memperbarui stok masuk: ' . $ex->getMessage(), 'produk' => null, 'selisih' => 0.0];
    }
}

/* ===================== FLASH MESSAGE ===================== */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function render_flash(): string
{
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $type = in_array($f['type'], ['success', 'error', 'warning', 'info'], true) ? $f['type'] : 'info';
        $icon = ['success' => '✅', 'error' => '⛔', 'warning' => '⚠️', 'info' => 'ℹ️'][$type];
        $html .= '<div class="alert alert-' . $type . '"><span>' . $icon . '</span><div>' . e($f['message']) . '</div></div>';
    }
    unset($_SESSION['flash']);
    return '<div class="flash-source">' . $html . '</div>';
}

/* ===================== CSRF ===================== */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_check(bool $json = false): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', (string) $token)) {
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(419);
            echo json_encode(['ok' => false, 'error' => 'Token keamanan tidak valid. Muat ulang halaman.']);
            exit;
        }
        http_response_code(419);
        exit('Sesi keamanan tidak valid. Silakan kembali dan muat ulang halaman.');
    }
}

/* ===================== TANGGAL ===================== */

function tanggal_id(?string $datetime, bool $withTime = true): string
{
    if (!$datetime) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }
    $out = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($withTime) {
        $out .= ' ' . date('H:i', $ts);
    }
    return $out;
}

/**
 * Apakah happy hour toko sedang aktif saat ini?
 */
function happy_hour_aktif(array $toko): bool
{
    if (empty($toko['happy_hour_aktif']) || (float) ($toko['happy_hour_diskon'] ?? 0) <= 0) {
        return false;
    }
    $now = date('H:i:s');
    $start = $toko['happy_hour_mulai'] ?: '18:00:00';
    $end = $toko['happy_hour_selesai'] ?: '21:00:00';
    if ($start <= $end) {
        return $now >= $start && $now <= $end;
    }
    // Rentang melewati tengah malam.
    return $now >= $start || $now <= $end;
}
