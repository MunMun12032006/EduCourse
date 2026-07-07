<?php
require_once __DIR__ . '/includes/functions.php';

if (!is_logged_in()) {
    redirect('login.php');
}

$role = $_SESSION['user_role'];
if ($role === 'admin') redirect('admin/dashboard.php');
if ($role === 'instruktur') redirect('instruktur/dashboard.php');
redirect('siswa/dashboard.php');
