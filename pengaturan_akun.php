<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$base_url = '';
$user = current_user();
$uid = $user['id'];

$error_profile = null;
$success_profile = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_profile') {
        $nama = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        
        if ($nama === '' || $email === '') {
            $error_profile = 'Nama dan email wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_profile = 'Format email tidak valid.';
        } else {
            // Cek apakah email sudah terpakai pengguna lain
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $uid]);
            if ($stmt->fetch()) {
                $error_profile = 'Email sudah digunakan oleh akun lain.';
            } else {
                $stmt = $pdo->prepare("UPDATE users SET nama = ?, email = ? WHERE id = ?");
                $stmt->execute([$nama, $email, $uid]);
                
                // Update session
                $_SESSION['user_nama'] = $nama;
                $_SESSION['user_email'] = $email;
                $success_profile = 'Profil berhasil diperbarui.';
                // Refresh user info
                $user = current_user();
            }
        }
    }
}

$page_title = 'Pengaturan Akun';
include __DIR__ . '/includes/header.php';
?>

<div class="page-head" style="margin-top: 40px; margin-bottom: 24px;">
    <div>
        <h1 style="font-size: 1.8rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Pengaturan Akun</h1>
        <p class="page-subtitle" style="margin: 4px 0 0 0; color: var(--clr-muted); font-size: 0.95rem;">Kelola informasi profil Anda</p>
    </div>
</div>

<div style="max-width: 600px; margin: 0 auto 40px;">
    <!-- CARD: UPDATE PROFILE -->
    <div class="detail-card">
        <h2 class="manage-title" style="font-size:1.25rem; font-weight:700; color:var(--clr-primary-dark); display:flex; align-items:center; gap:10px; margin: 0 0 20px 0; border-bottom: 1px solid var(--clr-border); padding-bottom: 12px;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-primary);"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
            Profil Pengguna
        </h2>
        
        <?php if ($error_profile): ?>
            <div class="alert alert-error" style="margin-bottom: 16px;"><?= e($error_profile) ?></div>
        <?php endif; ?>
        <?php if ($success_profile): ?>
            <div class="alert alert-success" style="margin-bottom: 16px;"><?= e($success_profile) ?></div>
        <?php endif; ?>
        
        <form method="POST" action="pengaturan_akun.php">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="update_profile">
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label for="nama" style="font-weight:600; font-size:0.9rem; color:var(--clr-primary-dark); margin-bottom:6px; display: block;">Nama Lengkap</label>
                <input type="text" id="nama" name="nama" value="<?= e($user['nama']) ?>" required style="border-radius: 8px; width: 100%; box-sizing: border-box;">
            </div>
            
            <div class="form-group" style="margin-bottom: 24px;">
                <label for="email" style="font-weight:600; font-size:0.9rem; color:var(--clr-primary-dark); margin-bottom:6px; display: block;">Email</label>
                <input type="email" id="email" name="email" value="<?= e($user['email']) ?>" required style="border-radius: 8px; width: 100%; box-sizing: border-box;">
            </div>
            
            <button type="submit" class="btn btn-primary" style="border-radius: 8px; font-weight:700; padding: 10px 20px; width: 100%;">Simpan Perubahan</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
