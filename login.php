<?php
require_once __DIR__ . '/config/config.php';

if (is_logged_in()) {
    redirect(is_super_admin() ? 'admin/dashboard.php' : 'toko/dashboard.php');
}

$error = null;
$username = '';

if (is_post()) {
    csrf_check();
    $username = p('username');
    $password = (string) ($_POST['password'] ?? '');
    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        $error = attempt_login($username, $password);
        if ($error === null) {
            if (is_super_admin()) {
                redirect('admin/dashboard.php');
            }
            redirect('toko/dashboard.php');
        }
    }
}

$flashes = render_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('assets/img/logo.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body class="auth-body">
<div class="login-card">
    <div class="login-hero">
        <div class="brand brand-lg" style="margin-bottom:8px">
            <img class="brand-logo" src="<?= e(url('assets/img/logo.png')) ?>" alt="Logo Aneka Buah dan Juice Salwa">
            <div>
                <div class="brand-name" style="color:#fff"><?= e(APP_NAME) ?></div>
                <div class="brand-sub" style="color:#86efac">Aneka Buah &amp; Juice Salwa</div>
            </div>
        </div>
        <div>
            <h2>Kelola toko buah Anda lebih rapi &amp; cepat.</h2>
            <p style="margin-top:10px">Super Admin mengatur seluruh toko, barang, dan stok. Admin fokus menjadi kasir dan mengajukan retur bila ada kekeliruan.</p>
        </div>
        <ul class="hero-features">
            <li><span class="hf-ico">🍎</span><span>Super Admin menginput barang ke toko yang dipilih.</span></li>
            <li><span class="hf-ico">🧾</span><span>Admin melayani transaksi kiloan maupun satuan dan memantau jumlah stok.</span></li>
            <li><span class="hf-ico">↩️</span><span>Retur/koreksi transaksi disetujui oleh Super Admin.</span></li>
            <li><span class="hf-ico">📊</span><span>Total penjualan keseluruhan maupun per toko.</span></li>
        </ul>
    </div>

    <div class="login-form">
        <div>
            <h1>Selamat datang 👋</h1>
            <p class="lead">Masuk dengan akun Super Admin atau akun Admin toko Anda.</p>

            <?= $flashes ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><span>⛔</span><div><?= e($error) ?></div></div>
            <?php endif; ?>

            <form method="post" action="">
                <?= csrf_field() ?>
                <div class="form-group mb-2">
                    <label for="username">Username</label>
                    <input class="input" type="text" id="username" name="username" value="<?= e($username) ?>"
                           placeholder="Masukkan username" autocomplete="username" required autofocus>
                </div>
                <div class="form-group mb-2">
                    <label for="password">Password</label>
                    <input class="input" type="password" id="password" name="password"
                           placeholder="••••••••" autocomplete="current-password" required>
                </div>
                <button class="btn btn-primary btn-lg btn-block" type="submit">Masuk ke Aplikasi →</button>
            </form>

        </div>
    </div>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>
