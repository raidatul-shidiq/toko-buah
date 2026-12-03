<?php
require_once __DIR__ . '/config/config.php';

// Hapus sesi login, lalu gunakan sesi baru untuk menampilkan pesan flash.
if (is_logged_in()) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['flash'][] = ['type' => 'info', 'message' => 'Anda telah keluar. Sampai jumpa! 👋'];
redirect('login.php');
