<?php
require_once __DIR__ . '/includes/functions.php';

// Hapus remember token dari DB & cookie jika ada
if (is_logged_in()) {
    $uid = $_SESSION['user_id'];
    clear_remember_token($pdo, $uid);
}

// Hancurkan sesi sepenuhnya
session_unset();
session_destroy();

// Hapus cookie session dari browser
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

redirect('login.php');
