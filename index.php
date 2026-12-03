<?php
require_once __DIR__ . '/config/config.php';

if (is_logged_in()) {
    redirect(is_super_admin() ? 'admin/dashboard.php' : 'toko/dashboard.php');
}
redirect('login.php');
