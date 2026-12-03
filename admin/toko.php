<?php
require_once __DIR__ . '/../config/config.php';
require_super_admin();

$pdo = db();
$mode = 'list';
$errors = [];
$form = [
    'id_toko'    => '',
    'nama_toko'  => '',
    'alamat'     => '',
    'telepon'    => '',
    'nama_admin' => '',
    'username'   => '',
    'hh_aktif'   => 0,
    'hh_mulai'   => '18:00',
    'hh_selesai' => '21:00',
    'hh_diskon'  => '0',
];
$resetToko = null;

/* ===================== AKSI POST ===================== */
if (is_post()) {
    csrf_check();
    $aksi = p('aksi');

    if ($aksi === 'simpan') {
        $idToko    = to_int(p('id_toko'));
        $namaToko  = p('nama_toko');
        $alamat    = p('alamat');
        $telepon   = p('telepon');
        $namaAdmin = p('nama_admin');
        $username  = strtolower(p('username'));
        $password  = (string) ($_POST['password'] ?? '');
        $hhAktif   = isset($_POST['happy_hour_aktif']) ? 1 : 0;
        $hhMulai   = p('happy_hour_mulai') ?: '18:00';
        $hhSelesai = p('happy_hour_selesai') ?: '21:00';
        $hhDiskon  = min(100, max(0, to_decimal(p('happy_hour_diskon'))));

        $form = [
            'id_toko'    => (string) $idToko,
            'nama_toko'  => $namaToko,
            'alamat'     => $alamat,
            'telepon'    => $telepon,
            'nama_admin' => $namaAdmin,
            'username'   => $username,
            'hh_aktif'   => $hhAktif,
            'hh_mulai'   => $hhMulai,
            'hh_selesai' => $hhSelesai,
            'hh_diskon'  => (string) $hhDiskon,
        ];

        if ($namaToko === '') {
            $errors[] = 'Nama toko wajib diisi.';
        }
        if (!preg_match('/^\d{2}:\d{2}$/', $hhMulai) || !preg_match('/^\d{2}:\d{2}$/', $hhSelesai)) {
            $errors[] = 'Format jam happy hour tidak valid.';
        }
        if ($hhAktif && $hhDiskon <= 0) {
            $errors[] = 'Diskon happy hour harus lebih dari 0% jika diaktifkan.';
        }
        if ($idToko === 0) {
            if ($namaAdmin === '') {
                $errors[] = 'Nama admin toko wajib diisi.';
            }
            if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
                $errors[] = 'Username admin minimal 3 karakter (huruf kecil, angka, titik, garis bawah, strip).';
            }
            if (strlen($password) < 6) {
                $errors[] = 'Password admin minimal 6 karakter.';
            }
            if ($username !== '') {
                $cek = $pdo->prepare('SELECT COUNT(*) FROM tb_user WHERE username = ?');
                $cek->execute([$username]);
                if ((int) $cek->fetchColumn() > 0) {
                    $errors[] = 'Username "' . $username . '" sudah dipakai.';
                }
            }
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                if ($idToko > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE tb_toko SET nama_toko = ?, alamat = ?, telepon = ?,
                            happy_hour_aktif = ?, happy_hour_mulai = ?, happy_hour_selesai = ?, happy_hour_diskon = ?
                         WHERE id_toko = ?'
                    );
                    $stmt->execute([$namaToko, $alamat, $telepon, $hhAktif, $hhMulai . ':00', $hhSelesai . ':00', $hhDiskon, $idToko]);
                    $pdo->commit();
                    flash('success', 'Data toko "' . $namaToko . '" berhasil diperbarui.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO tb_toko (nama_toko, alamat, telepon, status,
                            happy_hour_aktif, happy_hour_mulai, happy_hour_selesai, happy_hour_diskon)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$namaToko, $alamat, $telepon, 'aktif', $hhAktif, $hhMulai . ':00', $hhSelesai . ':00', $hhDiskon]);
                    $idBaru = (int) $pdo->lastInsertId();

                    $stmt = $pdo->prepare('INSERT INTO tb_user (id_toko, nama, username, password, role, status) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$idBaru, $namaAdmin, $username, password_hash($password, PASSWORD_DEFAULT), 'admin', 'aktif']);

                    // Kategori awal agar toko baru langsung siap dipakai.
                    $stmt = $pdo->prepare('INSERT INTO tb_kategori (id_toko, nama_kategori) VALUES (?, ?)');
                    foreach (['Buah Lokal', 'Buah Impor', 'Buah Potong', 'Parsel'] as $namaKategori) {
                        $stmt->execute([$idBaru, $namaKategori]);
                    }

                    $pdo->commit();
                    flash('success', 'Toko "' . $namaToko . '" berhasil dibuat. Admin dapat login dengan username "' . $username . '".');
                }
                redirect('admin/toko.php');
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Gagal menyimpan: ' . $ex->getMessage();
            }
        }
        $mode = $idToko > 0 ? 'edit' : 'tambah';
        if ($mode === 'edit') {
            $stmt = $pdo->prepare("SELECT id_user, username FROM tb_user WHERE id_toko = ? AND role = 'admin' ORDER BY id_user LIMIT 1");
            $stmt->execute([$idToko]);
            $resetToko = $stmt->fetch() ?: null;
            $resetToko['id_toko'] = $idToko;
        }
    } elseif ($aksi === 'hapus_toko') {
        $idToko = to_int(p('id_toko'));

        // Ambil data toko
        $stmtToko = $pdo->prepare('SELECT nama_toko FROM tb_toko WHERE id_toko = ?');
        $stmtToko->execute([$idToko]);
        $toko = $stmtToko->fetch();
        if (!$toko) {
            flash('error', 'Toko tidak ditemukan.');
            redirect('admin/toko.php');
        }

        // Hapus dengan urutan aman sesuai foreign key (termasuk seluruh transaksi toko)
        try {
            $pdo->beginTransaction();

            // 1. Retur transaksi toko
            $pdo->prepare('DELETE FROM tb_retur WHERE id_toko = ?')->execute([$idToko]);

            // 2. Detail penjualan toko
            $pdo->prepare('DELETE dp FROM tb_detail_penjualan dp JOIN tb_penjualan p ON p.id_penjualan = dp.id_penjualan WHERE p.id_toko = ?')->execute([$idToko]);

            // 3. Penjualan toko
            $pdo->prepare('DELETE FROM tb_penjualan WHERE id_toko = ?')->execute([$idToko]);

            // 4. Waste toko
            $pdo->prepare('DELETE FROM tb_waste_buang WHERE id_toko = ?')->execute([$idToko]);

            // 5. Stok masuk toko
            $pdo->prepare('DELETE FROM tb_stok_masuk WHERE id_toko = ?')->execute([$idToko]);

            // 6. Komponen parsel (FK ke tb_produk)
            $pdo->prepare(
                'DELETE pi FROM tb_parsel_item pi
                 JOIN tb_produk pr ON pr.id_produk = pi.id_produk
                 WHERE pr.id_toko = ?'
            )->execute([$idToko]);

            // 7. Produk
            $pdo->prepare('DELETE FROM tb_produk   WHERE id_toko = ?')->execute([$idToko]);

            // 8. Kategori
            $pdo->prepare('DELETE FROM tb_kategori WHERE id_toko = ?')->execute([$idToko]);

            // 9. User toko
            $pdo->prepare('DELETE FROM tb_user     WHERE id_toko = ?')->execute([$idToko]);

            // 10. Toko
            $pdo->prepare('DELETE FROM tb_toko     WHERE id_toko = ?')->execute([$idToko]);

            $pdo->commit();
            flash('success', 'Toko "' . $toko['nama_toko'] . '" beserta seluruh datanya berhasil dihapus.');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('error', 'Gagal menghapus toko: ' . $ex->getMessage());
        }
        redirect('admin/toko.php');
    } elseif ($aksi === 'reset_transaksi') {
        $idToko = to_int(p('id_toko'));
        $resetStok = !empty($_POST['reset_stok']);

        try {
            $pdo->beginTransaction();

            if ($idToko > 0) {
                // RESET TRANSAKSI SATU TOKO
                $stmtToko = $pdo->prepare('SELECT nama_toko FROM tb_toko WHERE id_toko = ?');
                $stmtToko->execute([$idToko]);
                $toko = $stmtToko->fetch();
                if (!$toko) {
                    throw new RuntimeException('Toko tidak ditemukan.');
                }

                // 1. Hapus retur
                $pdo->prepare('DELETE FROM tb_retur WHERE id_toko = ?')->execute([$idToko]);

                // 2. Hapus detail penjualan
                $pdo->prepare('DELETE dp FROM tb_detail_penjualan dp JOIN tb_penjualan p ON p.id_penjualan = dp.id_penjualan WHERE p.id_toko = ?')->execute([$idToko]);

                // 3. Hapus penjualan
                $pdo->prepare('DELETE FROM tb_penjualan WHERE id_toko = ?')->execute([$idToko]);

                // 4. Hapus waste
                $pdo->prepare('DELETE FROM tb_waste_buang WHERE id_toko = ?')->execute([$idToko]);

                // 5. Hapus stok masuk
                $pdo->prepare('DELETE FROM tb_stok_masuk WHERE id_toko = ?')->execute([$idToko]);

                // 6. Reset stok produk jika dipilih
                if ($resetStok) {
                    $pdo->prepare('UPDATE tb_produk SET stok = 0 WHERE id_toko = ?')->execute([$idToko]);
                }

                // Kembalikan akun admin toko ke aktif jika sebelumnya nonaktif karena ada transaksi
                $pdo->prepare("UPDATE tb_user SET status = 'aktif' WHERE id_toko = ?")->execute([$idToko]);

                $pdo->commit();
                flash('success', 'Transaksi toko "' . $toko['nama_toko'] . '" berhasil direset. Total penjualan kembali 0 seperti toko baru.' . ($resetStok ? ' Stok produk juga direset ke 0.' : ''));
            } else {
                // RESET TRANSAKSI SEMUA TOKO
                $pdo->exec('DELETE FROM tb_retur');
                $pdo->exec('DELETE FROM tb_detail_penjualan');
                $pdo->exec('DELETE FROM tb_penjualan');
                $pdo->exec('DELETE FROM tb_waste_buang');
                $pdo->exec('DELETE FROM tb_stok_masuk');

                try {
                    $pdo->exec('ALTER TABLE tb_retur AUTO_INCREMENT = 1');
                    $pdo->exec('ALTER TABLE tb_detail_penjualan AUTO_INCREMENT = 1');
                    $pdo->exec('ALTER TABLE tb_penjualan AUTO_INCREMENT = 1');
                    $pdo->exec('ALTER TABLE tb_waste_buang AUTO_INCREMENT = 1');
                    $pdo->exec('ALTER TABLE tb_stok_masuk AUTO_INCREMENT = 1');
                } catch (Throwable $e) {}

                if ($resetStok) {
                    $pdo->exec('UPDATE tb_produk SET stok = 0');
                }

                $pdo->exec("UPDATE tb_user SET status = 'aktif' WHERE status = 'nonaktif' AND role = 'admin'");

                $pdo->commit();
                flash('success', 'Seluruh total penjualan dari SEMUA toko berhasil direset ke 0 seperti sistem baru dibuat.' . ($resetStok ? ' Stok produk di semua toko direset ke 0.' : ''));
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('error', 'Gagal mereset transaksi: ' . $ex->getMessage());
        }

        $red = p('redirect') ?: 'admin/toko.php';
        redirect($red);
    } elseif ($aksi === 'toggle') {
        $idToko = to_int(p('id_toko'));
        $stmt = $pdo->prepare('SELECT nama_toko, status FROM tb_toko WHERE id_toko = ?');
        $stmt->execute([$idToko]);
        $toko = $stmt->fetch();
        if ($toko) {
            $baru = $toko['status'] === 'aktif' ? 'nonaktif' : 'aktif';
            $upd = $pdo->prepare('UPDATE tb_toko SET status = ? WHERE id_toko = ?');
            $upd->execute([$baru, $idToko]);
            flash('success', 'Status toko "' . $toko['nama_toko'] . '" diubah menjadi ' . $baru . '.');
        } else {
            flash('error', 'Toko tidak ditemukan.');
        }
        redirect('admin/toko.php');
    } elseif ($aksi === 'tambah_admin') {
        $idToko    = to_int(p('id_toko'));
        $namaAdmin = trim(p('nama_admin'));
        $username  = strtolower(trim(p('username')));
        $password  = (string) ($_POST['password'] ?? '');

        // Validasi toko
        $stmtT = $pdo->prepare('SELECT nama_toko FROM tb_toko WHERE id_toko = ?');
        $stmtT->execute([$idToko]);
        $tokoData = $stmtT->fetch();
        if (!$tokoData) {
            flash('error', 'Toko tidak ditemukan.');
            redirect('admin/toko.php');
        }

        $errAdmin = [];
        if ($namaAdmin === '') $errAdmin[] = 'Nama admin wajib diisi.';
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username))
            $errAdmin[] = 'Username minimal 3 karakter (huruf kecil, angka, titik, strip, garis bawah).';
        if (strlen($password) < 6) $errAdmin[] = 'Password minimal 6 karakter.';

        if (!$errAdmin) {
            $cekU = $pdo->prepare('SELECT COUNT(*) FROM tb_user WHERE username = ?');
            $cekU->execute([$username]);
            if ((int) $cekU->fetchColumn() > 0) $errAdmin[] = 'Username "' . $username . '" sudah dipakai.';
        }

        if ($errAdmin) {
            flash('error', implode(' ', $errAdmin));
        } else {
            $ins = $pdo->prepare('INSERT INTO tb_user (id_toko, nama, username, password, role, status) VALUES (?, ?, ?, ?, ?, ?)');
            $ins->execute([$idToko, $namaAdmin, $username, password_hash($password, PASSWORD_DEFAULT), 'admin', 'aktif']);
            flash('success', 'Admin "' . $namaAdmin . '" berhasil ditambahkan ke toko "' . $tokoData['nama_toko'] . '".');
        }
        redirect('admin/toko.php?edit=' . $idToko);

    } elseif ($aksi === 'hapus_admin') {
        $idUser = to_int(p('id_user'));
        $idToko = to_int(p('id_toko'));
        $stmt = $pdo->prepare("SELECT id_user, nama, username FROM tb_user WHERE id_user = ? AND id_toko = ? AND role = 'admin'");
        $stmt->execute([$idUser, $idToko]);
        $adm = $stmt->fetch();
        if (!$adm) {
            flash('error', 'Akun admin tidak ditemukan.');
            redirect('admin/toko.php');
        }
        // Akun yang sudah punya riwayat (transaksi, retur, waste, stok) tidak boleh dihapus
        // agar data laporan tetap utuh; akun tersebut dinonaktifkan sebagai gantinya.
        $dipakai = 0;
        foreach ([['tb_penjualan', 'id_kasir'], ['tb_retur', 'id_pemohon'], ['tb_waste_buang', 'id_user'], ['tb_stok_masuk', 'id_user']] as [$tb, $col]) {
            $c = $pdo->prepare("SELECT COUNT(*) FROM $tb WHERE $col = ?");
            $c->execute([$idUser]);
            $dipakai += (int) $c->fetchColumn();
        }
        if ($dipakai > 0) {
            $pdo->prepare("UPDATE tb_user SET status = 'nonaktif' WHERE id_user = ?")->execute([$idUser]);
            flash('warning', 'Admin "' . $adm['nama'] . '" sudah memiliki riwayat transaksi sehingga tidak bisa dihapus permanen. Akun dinonaktifkan dan tidak bisa login lagi.');
        } else {
            try {
                $pdo->prepare('DELETE FROM tb_user WHERE id_user = ?')->execute([$idUser]);
                flash('success', 'Akun admin "' . $adm['nama'] . '" berhasil dihapus.');
            } catch (Throwable $ex) {
                $pdo->prepare("UPDATE tb_user SET status = 'nonaktif' WHERE id_user = ?")->execute([$idUser]);
                flash('warning', 'Akun admin tidak bisa dihapus karena masih terkait data lain. Akun dinonaktifkan.');
            }
        }
        redirect('admin/toko.php?edit=' . $idToko);
    } elseif ($aksi === 'reset_password') {
        $idToko  = to_int(p('id_toko'));
        $pass    = (string) ($_POST['password'] ?? '');
        if (strlen($pass) < 6) {
            flash('error', 'Password baru minimal 6 karakter.');
            redirect('admin/toko.php?reset=' . $idToko);
        }
        $stmt = $pdo->prepare("SELECT id_user, nama FROM tb_user WHERE id_toko = ? AND role = 'admin' ORDER BY id_user LIMIT 1");
        $stmt->execute([$idToko]);
        $admin = $stmt->fetch();
        if (!$admin) {
            flash('error', 'Admin toko tidak ditemukan.');
            redirect('admin/toko.php');
        }
        $upd = $pdo->prepare('UPDATE tb_user SET password = ? WHERE id_user = ?');
        $upd->execute([password_hash($pass, PASSWORD_DEFAULT), $admin['id_user']]);
        flash('success', 'Password admin "' . $admin['nama'] . '" berhasil direset.');
        redirect('admin/toko.php');
    }
}

/* ===================== MODE TAMPILAN ===================== */
if (!is_post()) {
    if (isset($_GET['edit'])) {
        $idToko = to_int(g('edit'));
        $stmt = $pdo->prepare('SELECT * FROM tb_toko WHERE id_toko = ?');
        $stmt->execute([$idToko]);
        $toko = $stmt->fetch();
        if ($toko) {
            $mode = 'edit';
            $form = [
                'id_toko'    => (string) $toko['id_toko'],
                'nama_toko'  => $toko['nama_toko'],
                'alamat'     => $toko['alamat'],
                'telepon'    => $toko['telepon'],
                'nama_admin' => '',
                'username'   => '',
                'hh_aktif'   => (int) $toko['happy_hour_aktif'],
                'hh_mulai'   => substr($toko['happy_hour_mulai'], 0, 5),
                'hh_selesai' => substr($toko['happy_hour_selesai'], 0, 5),
                'hh_diskon'  => fmt_qty($toko['happy_hour_diskon']),
            ];
            $stmt = $pdo->prepare("SELECT id_user, username FROM tb_user WHERE id_toko = ? AND role = 'admin' ORDER BY id_user LIMIT 1");
            $stmt->execute([$idToko]);
            $resetToko = $stmt->fetch() ?: null;
            if ($resetToko) {
                $resetToko['id_toko'] = $idToko;
            }
        }
    } elseif (g('aksi') === 'tambah') {
        $mode = 'tambah';
    } elseif (g('reset') !== '') {
        $idToko = to_int(g('reset'));
        $stmt = $pdo->prepare('SELECT t.nama_toko, u.id_user, u.username FROM tb_toko t LEFT JOIN tb_user u ON u.id_toko = t.id_toko AND u.role = ? WHERE t.id_toko = ? ORDER BY u.id_user LIMIT 1');
        $stmt->execute(['admin', $idToko]);
        $row = $stmt->fetch();
        if ($row && $row['id_user']) {
            $mode = 'reset';
            $resetToko = $row;
            $resetToko['id_toko'] = $idToko;
        } else {
            flash('error', 'Toko atau admin toko tidak ditemukan.');
            redirect('admin/toko.php');
        }
    }
}

$tokoList = $pdo->query(
    "SELECT t.*,
        (SELECT u.username FROM tb_user u WHERE u.id_toko = t.id_toko AND u.role = 'admin' ORDER BY u.id_user LIMIT 1) AS admin_username,
        (SELECT COUNT(*) FROM tb_user u WHERE u.id_toko = t.id_toko) AS jumlah_user,
        (SELECT COUNT(*) FROM tb_produk pr WHERE pr.id_toko = t.id_toko AND pr.aktif = 1) AS jumlah_produk
     FROM tb_toko t
     ORDER BY t.created_at DESC, t.id_toko DESC"
)->fetchAll();

$pageTitle = 'Data Toko';
$pageSubtitle = 'Tambah dan kelola akun toko';
$active = 'toko';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Data Toko</h1>
        <p>Setiap toko memiliki akun Admin (kasir) sendiri dan hanya dapat melihat data tokonya. Input barang dilakukan Super Admin.</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-danger" type="button" onclick="bukaModalReset(0, 'Semua Toko')">🔄 Reset Transaksi</button>
        <a class="btn btn-outline" href="<?= e(url('admin/dashboard.php')) ?>">← Dashboard</a>
        <a class="btn btn-primary" href="<?= e(url('admin/toko.php?aksi=tambah')) ?>">＋ Tambah Toko</a>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span>⛔</span>
        <div>
            <b>Periksa kembali data berikut:</b>
            <ul style="margin:6px 0 0 18px;padding:0">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($mode === 'tambah' || $mode === 'edit'): ?>
    <div class="card mb-3">
        <div class="card-head">
            <div>
                <h2><?= $mode === 'edit' ? 'Edit Toko' : 'Tambah Toko Baru' ?></h2>
                <div class="sub"><?= $mode === 'edit' ? 'Perbarui informasi toko.' : 'Akun Admin toko akan dibuat otomatis dan bisa langsung login.' ?></div>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/toko.php')) ?>">✕ Tutup</a>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('admin/toko.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_toko" value="<?= e($form['id_toko']) ?>">

                <div class="form-grid">
                    <div class="form-group">
                        <label>Nama Toko <span class="req">*</span></label>
                        <input class="input" type="text" name="nama_toko" value="<?= e($form['nama_toko']) ?>" placeholder="cth. Toko Buah Segar" required>
                    </div>
                    <div class="form-group">
                        <label>Telepon</label>
                        <input class="input" type="text" name="telepon" value="<?= e($form['telepon']) ?>" placeholder="cth. 0812-3456-7890">
                    </div>
                    <div class="form-group full">
                        <label>Alamat</label>
                        <textarea class="input" name="alamat" placeholder="Alamat lengkap toko"><?= e($form['alamat']) ?></textarea>
                    </div>

                    <div class="form-group full">
                        <div class="section-title">🌙 Happy Hour / Clearance Sale</div>
                        <label class="check mb-2">
                            <input type="checkbox" name="happy_hour_aktif" value="1" <?= !empty($form['hh_aktif']) ? 'checked' : '' ?>>
                            Aktifkan diskon otomatis pada jam tertentu (berlaku untuk transaksi Admin di toko ini)
                        </label>
                        <div class="form-grid three">
                            <div class="form-group">
                                <label>Jam Mulai</label>
                                <input class="input" type="time" name="happy_hour_mulai" value="<?= e($form['hh_mulai']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Jam Selesai</label>
                                <input class="input" type="time" name="happy_hour_selesai" value="<?= e($form['hh_selesai']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Diskon (%)</label>
                                <input class="input" type="number" step="any" min="0" max="100" name="happy_hour_diskon" value="<?= e($form['hh_diskon']) ?>">
                            </div>
                        </div>
                    </div>

                    <?php if ($mode === 'tambah'): ?>
                        <div class="form-group">
                            <label>Nama Admin Toko <span class="req">*</span></label>
                            <input class="input" type="text" name="nama_admin" value="<?= e($form['nama_admin']) ?>" placeholder="cth. Budi Santoso" required>
                        </div>
                        <div class="form-group">
                            <label>Username Admin <span class="req">*</span></label>
                            <input class="input" type="text" name="username" value="<?= e($form['username']) ?>" placeholder="cth. tokosegar" required>
                            <div class="form-hint">Digunakan untuk login ke toko ini. Huruf kecil, tanpa spasi.</div>
                        </div>
                        <div class="form-group">
                            <label>Password Admin <span class="req">*</span></label>
                            <input class="input" type="password" name="password" placeholder="Minimal 6 karakter" required>
                            <div class="form-hint">Beri tahu password ini kepada admin toko.</div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-actions">
                    <button class="btn btn-primary" type="submit"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Buat Toko & Akun Admin' ?></button>
                    <a class="btn btn-outline" href="<?= e(url('admin/toko.php')) ?>">Batal</a>
                    <?php if ($mode === 'edit' && $resetToko): ?>
                        <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/toko.php?reset=' . $form['id_toko'])) ?>">🔑 Reset password admin (<?= e($resetToko['username']) ?>)</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php if ($mode === 'edit' && (int) $form['id_toko'] > 0):
    $stmtAdm = $pdo->prepare("SELECT id_user, nama, username, status FROM tb_user WHERE id_toko = ? AND role = 'admin' ORDER BY id_user");
    $stmtAdm->execute([(int) $form['id_toko']]);
    $adminList = $stmtAdm->fetchAll();
?>
    <div class="card mb-3">
        <div class="card-head">
            <div>
                <h2>👤 Akun Admin Toko</h2>
                <div class="sub">Kelola akun admin yang bisa login ke toko ini. Admin yang sudah punya transaksi akan dinonaktifkan, bukan dihapus.</div>
            </div>
        </div>
        <div class="card-body">

            <?php /* ── Form Tambah Admin Baru ── */ ?>
            <details id="formTambahAdmin" style="margin-bottom:16px">
                <summary style="cursor:pointer;font-weight:600;color:var(--primary,#16a34a);padding:8px 0">＋ Tambah Admin Baru</summary>
                <form method="post" action="<?= e(url('admin/toko.php')) ?>" style="margin-top:12px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="tambah_admin">
                    <input type="hidden" name="id_toko" value="<?= (int) $form['id_toko'] ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nama Admin <span class="req">*</span></label>
                            <input class="input" type="text" name="nama_admin" placeholder="cth. Siti Rahayu" required>
                        </div>
                        <div class="form-group">
                            <label>Username <span class="req">*</span></label>
                            <input class="input" type="text" name="username" placeholder="cth. sitirahayu" required>
                            <div class="form-hint">Huruf kecil, tanpa spasi, min. 3 karakter.</div>
                        </div>
                        <div class="form-group">
                            <label>Password <span class="req">*</span></label>
                            <input class="input" type="password" name="password" placeholder="Minimal 6 karakter" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit">Tambah Admin</button>
                    </div>
                </form>
            </details>

            <?php /* ── Tabel Daftar Admin ── */ ?>
            <?php if (!$adminList): ?>
                <div class="empty"><span class="empty-ico">👤</span>Belum ada akun admin di toko ini.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="tbl">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Username</th>
                                <th>Status</th>
                                <th class="num">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($adminList as $a): ?>
                            <tr>
                                <td class="strong"><?= e($a['nama']) ?></td>
                                <td><code><?= e($a['username']) ?></code></td>
                                <td><span class="badge <?= $a['status'] === 'aktif' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $a['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                </span></td>
                                <td class="num">
                                    <form method="post" action="<?= e(url('admin/toko.php')) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus_admin">
                                        <input type="hidden" name="id_toko" value="<?= (int) $form['id_toko'] ?>">
                                        <input type="hidden" name="id_user" value="<?= (int) $a['id_user'] ?>">
                                        <button class="btn btn-danger btn-sm" type="submit"
                                            data-confirm="Hapus admin &quot;<?= e($a['nama']) ?>&quot;? Jika sudah ada transaksi, akun akan dinonaktifkan.">
                                            🗑️ Hapus
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($mode === 'edit'): ?>
<script>
// Buka form tambah admin otomatis jika ada pesan error (gagal tambah admin)
document.addEventListener('DOMContentLoaded', function () {
    var alert = document.querySelector('.alert-error');
    var detail = document.getElementById('formTambahAdmin');
    if (alert && detail) detail.setAttribute('open', '');
});
</script>
<?php endif; ?>

<?php if ($mode === 'reset' && $resetToko): ?>
    <div class="card mb-3">
        <div class="card-head">
            <div>
                <h2>Reset Password Admin</h2>
                <div class="sub"><?= e($resetToko['nama_toko']) ?> · username <code><?= e($resetToko['username']) ?></code></div>
            </div>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/toko.php')) ?>">✕ Tutup</a>
        </div>
        <div class="card-body">
            <form method="post" action="<?= e(url('admin/toko.php')) ?>" style="max-width:420px">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="reset_password">
                <input type="hidden" name="id_toko" value="<?= (int) $resetToko['id_toko'] ?>">
                <div class="form-group">
                    <label>Password Baru <span class="req">*</span></label>
                    <input class="input" type="text" name="password" placeholder="Minimal 6 karakter" required>
                    <div class="form-hint">Password akan langsung aktif. Sampaikan kepada admin toko.</div>
                </div>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Simpan Password Baru</button>
                    <a class="btn btn-outline" href="<?= e(url('admin/toko.php')) ?>">Batal</a>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head">
        <div>
            <h2>Daftar Toko</h2>
            <div class="sub"><?= count($tokoList) ?> toko terdaftar</div>
        </div>
    </div>
    <div class="card-body tight">
        <?php if (!$tokoList): ?>
            <div class="empty">
                <span class="empty-ico">🏪</span>
                Belum ada toko. Tambahkan toko pertama untuk membuat akun login.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Toko</th>
                        <th>Admin</th>
                        <th class="num">Pengguna</th>
                        <th class="num">Produk</th>
                        <th>Status</th>
                        <th>Dibuat</th>
                        <th class="num">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tokoList as $t): ?>
                        <tr>
                            <td>
                                <div class="tbl-title">
                                    <span class="produk-ava">🏪</span>
                                    <div>
                                        <div class="strong"><?= e($t['nama_toko']) ?></div>
                                        <div class="small muted"><?= e($t['alamat'] ?: 'Alamat belum diisi') ?><?= $t['telepon'] ? ' · ' . e($t['telepon']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?php if ($t['admin_username']): ?>
                                    <code><?= e($t['admin_username']) ?></code>
                                <?php else: ?>
                                    <span class="muted">Belum ada admin</span>
                                <?php endif; ?>
                            </td>
                            <td class="num"><?= (int) $t['jumlah_user'] ?></td>
                            <td class="num"><?= (int) $t['jumlah_produk'] ?></td>
                            <td>
                                <span class="badge <?= $t['status'] === 'aktif' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $t['status'] === 'aktif' ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td class="small muted"><?= e(tanggal_id($t['created_at'], false)) ?></td>
                            <td class="num">
                                <div class="btn-row">
                                    <a class="btn btn-outline btn-sm" href="<?= e(url('admin/toko.php?edit=' . $t['id_toko'])) ?>">✏️ Edit</a>
                                    <a class="btn btn-ghost btn-sm" href="<?= e(url('admin/toko.php?reset=' . $t['id_toko'])) ?>">🔑</a>
                                    <button class="btn btn-outline btn-sm" type="button" onclick="bukaModalReset(<?= (int) $t['id_toko'] ?>, '<?= e(addslashes($t['nama_toko'])) ?>')" title="Reset total penjualan & transaksi toko ini ke 0">🔄 Reset Trx</button>
                                    <form method="post" action="<?= e(url('admin/toko.php')) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="toggle">
                                        <input type="hidden" name="id_toko" value="<?= (int) $t['id_toko'] ?>">
                                        <button class="btn btn-sm <?= $t['status'] === 'aktif' ? 'btn-warning' : 'btn-success' ?>" type="submit"
                                            data-confirm="<?= $t['status'] === 'aktif' ? 'Nonaktifkan toko ini? Semua pengguna toko tidak bisa login.' : 'Aktifkan kembali toko ini?' ?>">
                                            <?= $t['status'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                    <form method="post" action="<?= e(url('admin/toko.php')) ?>" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="aksi" value="hapus_toko">
                                        <input type="hidden" name="id_toko" value="<?= (int) $t['id_toko'] ?>">
                                        <button class="btn btn-danger btn-sm" type="submit"
                                            data-confirm="Hapus toko &quot;<?= e($t['nama_toko']) ?>&quot;? Semua data toko (produk, pengguna, kategori, transaksi) akan dihapus permanen. Tindakan ini TIDAK BISA dibatalkan!">
                                            🗑️ Hapus
                                        </button>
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

<!-- Modal Reset Transaksi -->
<div class="modal-backdrop" id="modalReset">
    <div class="modal" style="max-width:520px">
        <div class="modal-head">
            <div>
                <h3>🔄 Reset Riwayat Transaksi</h3>
                <div class="sub">Kosongkan total penjualan & riwayat transaksi dari awal</div>
            </div>
            <button class="modal-close" type="button" onclick="tutupModalReset()">✕</button>
        </div>
        <form method="post" action="<?= e(url('admin/toko.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="reset_transaksi">
            <input type="hidden" name="redirect" value="admin/toko.php">
            <div class="modal-body">
                <div class="alert alert-warning mb-2" style="font-size:13px">
                    <span>⚠️</span>
                    <div>
                        <b>Perhatian:</b> Tindakan ini akan <b>menghapus seluruh riwayat transaksi</b> (penjualan kasir, rincian nota, retur, pencatatan waste, dan riwayat stok masuk).
                        <br><br>Total penjualan dan statistik omzet akan <b>kembali Rp 0</b> persis seperti sistem/toko baru dibuat.
                    </div>
                </div>

                <div class="form-group mb-2">
                    <label>Pilih Toko Yang Ingin Direset <span class="req">*</span></label>
                    <select class="input" name="id_toko" id="resetIdToko" required>
                        <option value="0">🌐 SEMUA TOKO (Reset Seluruh Sistem)</option>
                        <?php foreach ($tokoList as $t): ?>
                            <option value="<?= (int) $t['id_toko'] ?>">🏪 <?= e($t['nama_toko']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group mb-2">
                    <label class="check">
                        <input type="checkbox" name="reset_stok" value="1">
                        <b>Reset juga stok semua produk menjadi 0</b>
                    </label>
                    <div class="form-hint">Jika tidak dicentang, daftar produk, kategori, harga, dan sisa stok yang ada tetap aman.</div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn btn-outline" type="button" onclick="tutupModalReset()">Batal</button>
                <button class="btn btn-danger" type="submit"
                    data-confirm="APAKAH ANDA YAKIN? Seluruh transaksi yang dipilih akan dihapus permanen dan total penjualan kembali ke 0. Tindakan ini TIDAK BISA dibatalkan!">
                    Ya, Reset Transaksi
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function bukaModalReset(idToko, namaToko) {
    var modal = document.getElementById('modalReset');
    var select = document.getElementById('resetIdToko');
    if (select && typeof idToko !== 'undefined') {
        select.value = idToko;
    }
    if (modal) {
        modal.classList.add('open');
    }
}
function tutupModalReset() {
    var modal = document.getElementById('modalReset');
    if (modal) {
        modal.classList.remove('open');
    }
}
document.addEventListener('click', function (ev) {
    var modal = document.getElementById('modalReset');
    if (modal && ev.target === modal) {
        modal.classList.remove('open');
    }
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
