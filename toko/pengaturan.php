<?php
/**
 * Akun Saya (Admin): hanya dapat melihat akun sendiri dan mengganti password.
 * Profil toko, happy hour, dan pengelolaan akun lain dikelola Super Admin.
 */
require_once __DIR__ . '/../config/config.php';
require_login();

if (is_super_admin()) {
    redirect('admin/dashboard.php');
}

$user = require_toko();
$pdo = db();
$toko = current_toko();

$errors = [];

if (is_post()) {
    csrf_check();
    if (p('aksi') === 'ganti_password') {
        $lama  = (string) ($_POST['password_lama'] ?? '');
        $baru  = (string) ($_POST['password_baru'] ?? '');
        $ulang = (string) ($_POST['password_ulang'] ?? '');

        $row = q_row($pdo, 'SELECT password FROM tb_user WHERE id_user = ?', [$user['id_user']]);
        if (!$row || !password_verify($lama, $row['password'])) {
            $errors[] = 'Password lama tidak cocok.';
        }
        if (strlen($baru) < 6) {
            $errors[] = 'Password baru minimal 6 karakter.';
        }
        if ($baru !== $ulang) {
            $errors[] = 'Konfirmasi password baru tidak sama.';
        }
        if (!$errors) {
            $stmt = $pdo->prepare('UPDATE tb_user SET password = ? WHERE id_user = ?');
            $stmt->execute([password_hash($baru, PASSWORD_DEFAULT), $user['id_user']]);
            flash('success', 'Password akun Anda berhasil diubah.');
            redirect('toko/pengaturan.php');
        }
    }
}

$pageTitle = 'Akun Saya';
$pageSubtitle = 'Keamanan akun';
$active = 'pengaturan';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Akun Saya</h1>
        <p>Perbarui password akun Admin Anda.</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span>⛔</span>
        <div><b>Periksa kembali:</b>
            <ul style="margin:6px 0 0 18px;padding:0">
                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="grid-2" style="grid-template-columns: 1fr">
    <div class="card" style="margin-top:0;max-width:560px">
        <div class="card-head">
            <div>
                <h2>🔐 Akun Saya</h2>
                <div class="sub"><?= e($user['nama']) ?> · <?= e(role_label($user['role'])) ?></div>
            </div>
        </div>
        <div class="card-body">
            <div class="detail-list mb-2">
                <div class="detail-row"><span class="lbl">Nama</span><span class="val"><?= e($user['nama']) ?></span></div>
                <div class="detail-row"><span class="lbl">Username</span><span class="val"><code><?= e($user['username']) ?></code></span></div>
                <div class="detail-row"><span class="lbl">Toko</span><span class="val"><?= e($toko['nama_toko'] ?? '-') ?></span></div>
            </div>

            <form method="post" action="<?= e(url('toko/pengaturan.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="ganti_password">
                <div class="form-group mb-2">
                    <label>Password Lama <span class="req">*</span></label>
                    <input class="input" type="password" name="password_lama" autocomplete="current-password" required>
                </div>
                <div class="form-group mb-2">
                    <label>Password Baru <span class="req">*</span></label>
                    <input class="input" type="password" name="password_baru" placeholder="Minimal 6 karakter" autocomplete="new-password" required>
                </div>
                <div class="form-group mb-2">
                    <label>Ulangi Password Baru <span class="req">*</span></label>
                    <input class="input" type="password" name="password_ulang" autocomplete="new-password" required>
                </div>
                <button class="btn btn-primary btn-block" type="submit">Ubah Password</button>
            </form>
            <div class="form-hint mt-2">Lupa password atau perlu ubah data toko? Hubungi Super Admin.</div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
