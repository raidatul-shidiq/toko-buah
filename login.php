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
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>?v=<?= (int) (@filemtime(APP_ROOT . '/assets/css/app.css') ?: 1) ?>">
</head>

<body class="auth-body">
<div class="auth-bg-ornament auth-bg-top" aria-hidden="true"></div>
<div class="auth-bg-ornament auth-bg-bottom" aria-hidden="true"></div>

<main class="login-card">
    <section class="login-hero">
        <div class="login-hero-decor" aria-hidden="true">
            <svg viewBox="0 0 220 220" width="240" height="240" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="135" cy="135" r="78" stroke="currentColor" stroke-width="1.5" stroke-dasharray="5 6"/>
                <circle cx="135" cy="135" r="56" stroke="currentColor" stroke-width="1.2"/>
                <path d="M135 79V191M79 135H191M95 95L175 175M175 95L95 175" stroke="currentColor" stroke-width="1" stroke-linecap="round"/>
                <path d="M36 62C58 26 102 22 114 48C84 62 58 66 36 62Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/>
            </svg>
        </div>

        <div class="login-hero-top">
            <div class="login-brand">
                <div class="login-logo-wrap">
                    <img class="brand-logo" src="<?= e(url('assets/img/logo.png')) ?>" alt="Logo Aneka Buah dan Juice Salwa">
                </div>
                <div>
                    <div class="login-brand-name"><?= e(APP_NAME) ?></div>
                    <div class="login-brand-sub">Aneka Buah &amp; Juice Salwa</div>
                </div>
            </div>

            <div class="login-pill">
                <span class="login-pill-dot"></span>
                <span>Fresh Market POS System</span>
            </div>
        </div>

        <div class="login-hero-copy">
            <h2>Kesegaran terjaga, operasional toko lebih modern.</h2>
            <p>Pantau stok buah harian, layanan kasir timbangan &amp; satuan, paket parsel, hingga laporan penjualan multi-toko dalam satu dashboard rapi.</p>
        </div>

        <ul class="hero-features">
            <li>
                <span class="hf-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 20.94c1.5 0 2.75 1.06 4 1.06 3 0 6-8 6-12.22A4.91 4.91 0 0 0 17 5c-2.22 0-4 1.44-5 2-1-.56-2.78-2-5-2a4.9 4.9 0 0 0-5 4.78C2 14 5 22 8 22c1.25 0 2.5-1.06 4-1.06Z"/>
                        <path d="M10 2c1 .5 2 2 2 5"/>
                    </svg>
                </span>
                <div>
                    <strong>Stok &amp; Produk Terpusat</strong>
                    <span>Kontrol barang masuk, waste sortir, dan harga grosir otomatis.</span>
                </div>
            </li>
            <li>
                <span class="hf-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/>
                        <path d="M8 7h8M8 11h8M8 15h5"/>
                    </svg>
                </span>
                <div>
                    <strong>Kasir Cepat &amp; Akurat</strong>
                    <span>Mendukung transaksi kiloan desimal, jasa potong, dan parsel.</span>
                </div>
            </li>
            <li>
                <span class="hf-ico" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 3v18h18"/>
                        <path d="m19 9-5 5-4-4-3 3"/>
                    </svg>
                </span>
                <div>
                    <strong>Laporan &amp; Retur Terkendali</strong>
                    <span>Rekap omzet per cabang dan persetujuan koreksi oleh Super Admin.</span>
                </div>
            </li>
        </ul>

        <div class="login-hero-foot">
            <span>🍉 Kiloan &amp; Satuan</span>
            <span>·</span>
            <span>🎁 Paket Parsel</span>
            <span>·</span>
            <span>🏪 Multi-Cabang</span>
        </div>
    </section>

    <section class="login-form">
        <div class="login-form-inner">
            <div class="login-eyebrow">Portal Masuk</div>
            <h1>Selamat Datang</h1>
            <p class="lead">Silakan masuk menggunakan akun Super Admin atau Admin toko Anda.</p>

            <?= $flashes ?>
            <?php if ($error): ?>
                <div class="alert alert-error"><span>⛔</span><div><?= e($error) ?></div></div>
            <?php endif; ?>

            <form method="post" action="" class="login-form-fields">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="username">Username</label>
                    <div class="input-icon-wrap">
                        <span class="input-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                        </span>
                        <input class="input has-ico" type="text" id="username" name="username" value="<?= e($username) ?>"
                               placeholder="Masukkan username Anda" autocomplete="username" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-icon-wrap">
                        <span class="input-ico" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect width="18" height="11" x="3" y="11" rx="2" ry="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                        </span>
                        <input class="input has-ico has-action" type="password" id="password" name="password"
                               placeholder="Masukkan password" autocomplete="current-password" required>
                        <button class="input-eye-btn" type="button" id="togglePassword" aria-label="Tampilkan password" title="Tampilkan password">
                            <svg class="eye-open" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="eye-closed" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:none">
                                <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                <line x1="2" x2="22" y1="2" y2="22"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <button class="btn btn-primary btn-lg btn-block login-submit-btn" type="submit">
                    <span>Masuk ke Aplikasi</span>
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14"/>
                        <path d="m12 5 7 7-7 7"/>
                    </svg>
                </button>
            </form>

            <div class="login-form-footer">
                <span>🌿 Aneka Buah &amp; Juice Salwa</span>
                <span>Akses khusus staf &amp; pengelola toko</span>
            </div>
        </div>
    </section>
</main>

<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= (int) (@filemtime(APP_ROOT . '/assets/js/app.js') ?: 1) ?>"></script>
<script>
(function () {
    var btn = document.getElementById("togglePassword");
    var pwd = document.getElementById("password");
    if (!btn || !pwd) return;
    var eyeOpen = btn.querySelector(".eye-open");
    var eyeClosed = btn.querySelector(".eye-closed");
    btn.addEventListener("click", function () {
        var show = pwd.type === "password";
        pwd.type = show ? "text" : "password";
        btn.setAttribute("aria-label", show ? "Sembunyikan password" : "Tampilkan password");
        btn.setAttribute("title", show ? "Sembunyikan password" : "Tampilkan password");
        if (eyeOpen) eyeOpen.style.display = show ? "none" : "";
        if (eyeClosed) eyeClosed.style.display = show ? "" : "none";
    });
})();
</script>
</body>

</html>