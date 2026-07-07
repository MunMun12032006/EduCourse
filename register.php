<?php
require_once __DIR__ . '/includes/functions.php';
$base_url = '';

if (is_logged_in()) {
    redirect('index.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm'] ?? '';

    if ($nama === '' || $email === '' || $password === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'Email sudah terdaftar. Silakan masuk.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, 'siswa')");
            $stmt->execute([$nama, $email, $hash]);
            flash('success', 'Pendaftaran berhasil! Silakan masuk dengan akun barumu.');
            redirect('login.php');
        }
    }
}

$page_title = 'Daftar';
include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="card">
        <h1 class="auth-title">Buat Akun Siswa</h1>
        <p class="auth-subtitle">Gratis, dan hanya perlu beberapa detik</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <?= csrf_token_field() ?>
            <div class="form-group">
                <label for="nama">Nama Lengkap</label>
                <input type="text" id="nama" name="nama" value="<?= e($_POST['nama'] ?? '') ?>" required autofocus>
            </div>
            <div class="form-group">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
                <p class="form-hint">Minimal 6 karakter.</p>
            </div>
            <div class="form-group">
                <label for="confirm">Konfirmasi Password</label>
                <input type="password" id="confirm" name="confirm" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Daftar</button>
        </form>

        <p class="auth-switch">Sudah punya akun? <a href="login.php">Masuk di sini</a></p>
        <p class="form-hint" style="text-align:center;margin-top:10px;">Ingin mendaftar sebagai instruktur? Hubungi admin agar akunmu dibuatkan.</p>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
