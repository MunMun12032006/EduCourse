<?php
require_once __DIR__ . '/includes/functions.php';
$base_url = '';

if (is_logged_in()) {
    redirect('index.php');
}

$error = null;
$success = null;
$mock_link = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    
    $email = trim($_POST['email'] ?? '');

    if ($email === '') {
        $error = 'Email wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            // Generate token
            $token = bin2hex(random_bytes(24));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Hapus token lama jika ada
            $stmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
            $stmt->execute([$email]);

            // Simpan token baru
            $stmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
            $stmt->execute([$email, $token, $expires]);

            // Simulasi pengiriman email
            $mock_link = "reset-password.php?email=" . urlencode($email) . "&token=" . urlencode($token);
            $success = "Tautan reset password berhasil dibuat!";
        } else {
            $error = 'Email tidak ditemukan di sistem kami.';
        }
    }
}

$page_title = 'Lupa Password';
include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="card">
        <h1 class="auth-title">Lupa Password</h1>
        <p class="auth-subtitle">Masukkan email terdaftar untuk menyetel ulang kata sandi Anda</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= e($success) ?><br><br>
                <strong>[SIMULASI EMAIL]</strong><br>
                Silakan klik tautan di bawah ini untuk menyetel ulang password:<br>
                <a href="<?= $mock_link ?>" class="btn btn-outline btn-sm" style="margin-top:10px; display:inline-block;">Reset Password Sekarang</a>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot-password.php">
            <?= csrf_token_field() ?>
            <div class="form-group">
                <label for="email">Email Terdaftar</label>
                <input type="email" id="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required autofocus placeholder="contoh@lms.local">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Kirim Tautan Reset</button>
        </form>

        <p class="auth-switch">Kembali ke <a href="login.php">Halaman Masuk</a></p>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
