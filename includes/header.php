<?php
require_once __DIR__ . '/functions.php';
$user = current_user();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($page_title) ? e($page_title) . ' — ' : '' ?>Kelasku LMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $base_url ?? '' ?>assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php if (empty($hide_header)): ?>
<div class="top-nav-accent-bar"></div>
<header class="topbar">
    <div class="topbar-inner">
        <div class="header-left">
            <a href="<?= $base_url ?? '' ?>index.php" class="brand"></a>
            <?php if ($user): ?>
            <nav class="topnav">
                <?php if ($user['role'] === 'admin'): ?>
                    <a href="<?= $base_url ?? '' ?>admin/dashboard.php">Dashboard</a>
                    <a href="<?= $base_url ?? '' ?>admin/users.php">Pengguna</a>
                    <a href="<?= $base_url ?? '' ?>admin/kursus.php">Kursus</a>
                <?php elseif ($user['role'] === 'instruktur'): ?>
                    <a href="<?= $base_url ?? '' ?>instruktur/dashboard.php">Dashboard</a>
                    <a href="<?= $base_url ?? '' ?>instruktur/kursus.php">Kursus Saya</a>
                    <a href="<?= $base_url ?? '' ?>instruktur/perlu_dinilai.php">Perlu Dinilai</a>
                <?php elseif ($user['role'] === 'siswa'): ?>
                    <a href="<?= $base_url ?? '' ?>siswa/dashboard.php">Dashboard</a>
                    <a href="<?= $base_url ?? '' ?>siswa/kursus.php">Jelajahi Kursus</a>
                    <a href="<?= $base_url ?? '' ?>siswa/nilai.php">Nilai Saya</a>
                    <a href="<?= $base_url ?? '' ?>siswa/sertifikat_list.php">Sertifikat</a>
                <?php endif; ?>
            </nav>
            <?php endif; ?>
        </div>
        
        <?php if ($user): ?>
        <?php 
        $notif_count = hitung_jumlah_notifikasi_baru($pdo, $user['id']);
        ?>
        <div class="header-right" style="display: flex; align-items: center; gap: 16px;">
            <!-- Bell Notification -->
            <a href="<?= $base_url ?? '' ?>siswa/notifikasi.php" class="header-icon-btn" title="Notifikasi" style="position: relative; display: flex; align-items: center; justify-content: center; width: 36px; height: 36px; color: #64748b; text-decoration: none;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                <?php if ($notif_count > 0): ?>
                    <span class="header-badge" style="position: absolute; top: -2px; right: -2px; background: #ef4444; color: #ffffff; font-size: 0.7rem; font-weight: 700; min-width: 16px; height: 16px; border-radius: 50%; display: flex; align-items: center; justify-content: center; padding: 0 4px; border: 2px solid #ffffff;"><?= $notif_count ?></span>
                <?php endif; ?>
            </a>
            
            <!-- Profile Dropdown Menu -->
            <div class="profile-dropdown-container" style="position: relative;">
                <div id="profileDropdownTrigger" style="display: flex; align-items: center; gap: 10px; cursor: pointer; user-select: none; padding: 4px 8px; border-radius: 8px; transition: background 0.15s;">
                    <div class="user-profile-avatar" style="width: 32px; height: 32px; border-radius: 50%; background: #cbd5e1; color: #334155; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.95rem; border: 2px solid #ffffff; box-shadow: 0 0 0 1px #e2e8f0;">
                        <?= strtoupper(substr(e($user['nama']), 0, 1)) ?>
                    </div>
                    <span class="user-profile-name" style="font-weight: 600; font-size: 0.92rem; color: #334155;"><?= e($user['nama']) ?></span>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="color: #64748b; margin-top:1px;"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </div>
                <div id="profileDropdownMenu" style="display: none; position: absolute; right: 0; top: 100%; margin-top: 8px; background: #ffffff; border: 1px solid var(--clr-border); border-radius: 10px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1); width: 220px; z-index: 9999; padding: 6px 0;">
                    <div style="padding: 10px 16px; border-bottom: 1px solid #f1f5f9; margin-bottom: 4px;">
                        <strong style="display: block; font-size: 0.88rem; color: var(--clr-primary-dark); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($user['nama']) ?></strong>
                        <span style="display: block; font-size: 0.72rem; color: var(--clr-muted); text-transform: uppercase; font-weight: 700; margin-top:2px; letter-spacing: 0.05em;"><?= e($user['role']) ?></span>
                    </div>
                    <a href="<?= $base_url ?? '' ?>pengaturan_akun.php" class="dropdown-item">Edit Profil</a>
                    <a href="<?= $base_url ?? '' ?>ganti_password.php" class="dropdown-item">Ganti Password</a>
                    <a href="<?= $base_url ?? '' ?>pengaturan_akun.php" class="dropdown-item">Pengaturan Akun</a>
                    <hr style="border: none; border-top: 1px solid #f1f5f9; margin: 6px 0;">
                    <a href="<?= $base_url ?? '' ?>logout.php" class="dropdown-item" style="color: #ef4444; font-weight: 600;">Keluar</a>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</header>

<style>
.dropdown-item {
    display: block;
    padding: 8px 16px;
    font-size: 0.85rem;
    color: #334155;
    text-decoration: none;
    transition: background 0.15s, color 0.15s;
}
.dropdown-item:hover {
    background: #f1f5f9;
    color: var(--clr-primary) !important;
    text-decoration: none;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var trigger = document.getElementById('profileDropdownTrigger');
    var menu = document.getElementById('profileDropdownMenu');
    if (trigger && menu) {
        trigger.addEventListener('click', function(e) {
            e.stopPropagation();
            var isOpen = menu.style.display === 'block';
            menu.style.display = isOpen ? 'none' : 'block';
        });
        document.addEventListener('click', function(e) {
            if (!trigger.contains(e.target) && !menu.contains(e.target)) {
                menu.style.display = 'none';
            }
        });
    }
});
</script>
<?php endif; ?>
<main class="container" style="margin-top: 50px;">
<?php if ($msg = flash('success')): ?>
    <div class="alert alert-success"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = flash('error')): ?>
    <div class="alert alert-error"><?= e($msg) ?></div>
<?php endif; ?>
