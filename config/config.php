<?php
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);
/**
 * Konfigurasi aplikasi TokoBuah POS untuk hosting.
 */

date_default_timezone_set('Asia/Jakarta');

$envOrDefault = static function (string $key, string $default): string {
    $val = getenv($key);
    if ($val === false || trim($val) === '') {
        return $default;
    }
    return trim($val);
};

// ====== KONFIGURASI DATABASE HOSTING ======
define('DB_HOST', $envOrDefault('DB_HOST', '127.0.0.1'));
define('DB_PORT', $envOrDefault('DB_PORT', '3306'));
define('DB_NAME', $envOrDefault('DB_NAME', 'toko_buah_pos'));
define('DB_USER', $envOrDefault('DB_USER', 'root'));
define('DB_PASS', $envOrDefault('DB_PASS', ''));

define('DB_HOST', $envOrDefault('DB_HOST', 'sql204.thsite.top'));
define('DB_PORT', $envOrDefault('DB_PORT', '3306'));
define('DB_NAME', $envOrDefault('DB_NAME', 'thsi_43604727_toko_buah'));
define('DB_USER', $envOrDefault('DB_USER', 'thsi_43604727'));
define('DB_PASS', $envOrDefault('DB_PASS', 'NC&ZDLcs'));

// ====== IDENTITAS APLIKASI ======
define('APP_NAME', 'TokoBuah POS');
define('APP_ROOT', dirname(__DIR__));

// Deteksi otomatis base URL (mendukung subfolder maupun root).
$appRoot = str_replace('\\', '/', APP_ROOT);
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')) : '';
$baseUrl = '';

if ($docRoot !== '' && stripos($appRoot, $docRoot) === 0) {
    $baseUrl = substr($appRoot, strlen($docRoot));
}

$envBase = getenv('APP_BASE_URL');
if ($envBase !== false && trim($envBase) !== '') {
    $baseUrl = trim($envBase);
}

define('BASE_URL', rtrim(str_replace('\\', '/', $baseUrl), '/'));

// ====== SESSION ======
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
    );

    $cookiePath = BASE_URL !== '' ? BASE_URL : '/';

    session_name('TOKOBUAH_SESSID');
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $cookiePath,
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once APP_ROOT . '/config/database.php';
require_once APP_ROOT . '/includes/functions.php';
require_once APP_ROOT . '/includes/auth.php';