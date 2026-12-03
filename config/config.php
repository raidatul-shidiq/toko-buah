<?php
/**
 * Konfigurasi aplikasi TokoBuah POS.
 * Ubah nilai DB_* sesuai server MySQL/MariaDB Anda.
 */

date_default_timezone_set('Asia/Jakarta');

// ====== KONFIGURASI DATABASE ======
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'toko_buah_pos');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

define('DB_HOST', getenv('DB_HOST') ?: 'sql308.infinityfree.com');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'if0_43506338_toko_buah_pos');
define('DB_USER', getenv('DB_USER') ?: 'if0_43506338');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'Shidiq18');
// ====== IDENTITAS APLIKASI ======
define('APP_NAME', 'TokoBuah POS');
define('APP_ROOT', dirname(__DIR__));

// Deteksi otomatis base URL (mendukung subfolder seperti /toko-buah maupun root).
$appRoot = str_replace('\\', '/', APP_ROOT);
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')) : '';
$baseUrl = '';
if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
    $baseUrl = substr($appRoot, strlen($docRoot));
}
// Bisa dipaksa lewat environment variable APP_BASE_URL, contoh: /toko-buah
$envBase = getenv('APP_BASE_URL');
if ($envBase !== false && $envBase !== '') {
    $baseUrl = $envBase;
}
define('BASE_URL', rtrim(str_replace('\\', '/', $baseUrl), '/'));

// ====== SESSION ======
if (session_status() === PHP_SESSION_NONE) {
    session_name('TOKOBUAH_SESSID');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/includes/functions.php';
require_once APP_ROOT . '/includes/auth.php';
