<?php
require_once __DIR__ . '/includes/functions.php';
$base_url = '';

if (is_logged_in()) {
    redirect('index.php');
}

$error = null;
$success = null;

$email = trim($_GET['email'] ?? $_POST['email'] ?? '');
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

if ($email === '' || $token === '') {
    flash('error', 'Akses tidak valid. Tautan reset password tidak lengkap.');
    redirect('forgot-password.php');
}

// Validasi token dan email di database
$stmt = $pdo->prepare("SELECT * FROM password_resets WHERE email = ? AND token = ? AND expires_at > NOW()");
$stmt->execute([$email, $token]);
$reset = $stmt->fetch();

if (!$reset) {
    $error = 'Tautan reset password tidak valid atau sudah kedaluwarsa. Silakan ajukan tautan baru.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset) {
    verify_csrf_token();
    
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if ($password === '') {
        $error = 'Password baru wajib diisi.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        // Update password user
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
        $stmt->execute([$hash, $email]);

        // Hapus token reset dari database
        $stmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
        $stmt->execute([$email]);

        flash('success', 'Password Anda berhasil disetel ulang! Silakan masuk.');
        redirect('login.php');
    }
}

$page_title = 'Atur Ulang Password';
include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="card">
        <h1 class="auth-title">Atur Ulang Password</h1>
        <p class="auth-subtitle">Masukkan kata sandi baru untuk akun Anda</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
            <p class="auth-switch">Kembali ke <a href="forgot-password.php">Lupa Password</a></p>
        <?php else: ?>
            <form method="POST" action="reset-password.php">
                <?= csrf_token_field() ?>
                <input type="hidden" name="email" value="<?= e($email) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                
                <div class="form-group">
                    <label for="password">Password Baru</label>
                    <input type="password" id="password" name="password" required autofocus>
                    <p class="form-hint">Minimal 6 karakter.</p>
                </div>
                
                <div class="form-group">
                    <label for="confirm">Konfirmasi Password Baru</label>
                    <input type="password" id="confirm" name="confirm" required>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Simpan Password Baru</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
