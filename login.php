<?php
require_once __DIR__ . '/includes/functions.php';
$base_url = '';

if (is_logged_in()) {
    redirect('index.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } else {
        if (is_login_locked_out($pdo, $email)) {
            $error = 'Terlalu banyak percobaan login gagal. Akun ini/IP Anda diblokir selama 15 menit.';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                clear_login_attempts($pdo, $email);
                
                $_SESSION['user_id']    = $user['id'];
                $_SESSION['user_nama']  = $user['nama'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role']  = $user['role'];
                $_SESSION['last_activity'] = time(); // Mulai hitungan timeout

                // Remember Me — simpan cookie 30 hari
                if (!empty($_POST['remember_me'])) {
                    set_remember_token($pdo, $user['id']);
                }

                if ($user['role'] === 'admin') redirect('admin/dashboard.php');
                if ($user['role'] === 'instruktur') redirect('instruktur/dashboard.php');
                redirect('siswa/dashboard.php');
            } else {
                record_login_attempt($pdo, $email);
                $error = 'Email atau password salah.';
            }
        }
    }
}

$page_title = 'Masuk';

$hide_header = true;
$page_title = 'Login';

include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrap">
    <div class="card">
        <div class="auth-logo">
            <img src="assets/img/logo.png" alt="EduCourse">
        </div>

        <?php if (!empty($_GET['expired'])): ?>
            <div class="alert alert-error" style="display:flex; align-items:center; gap:10px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                Sesi Anda telah berakhir. Silakan masuk kembali.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>


        <form method="POST" action="login.php">
            <?= csrf_token_field() ?>
            <div class="form-group">
                <input type="email" id="email" name="email" placeholder="Email" style="font-size: 0.90rem" value="<?= e($_POST['email'] ?? '') ?>" required autofocus>
            </div>
            <div class="form-group">
                <input type="password" id="password" name="password" placeholder="Password" style="font-size: 0.90rem" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 12px;">
                <label style="display: flex; align-items: center; gap: 6px; font-size: 0.85rem; color: var(--clr-muted); cursor: pointer;">
                    <input type="checkbox" name="remember_me" id="remember_me" value="1" style="width:15px; height:15px; accent-color: var(--clr-primary); cursor:pointer;">
                    Ingat Saya
                </label>
                <a href="forgot-password.php" style="font-size: 0.85rem;">Lupa Password?</a>
            </div>
        </form>


        <!-- <div class="demo-box">
            <b>Akun demo:</b><br>
            Admin — admin@lms.local / admin123<br>
            Instruktur — budi@lms.local / instruktur123<br>
            Siswa — sari@lms.local / siswa123<br><br>
            Ada juga puluhan akun instruktur &amp; siswa dummy lain (lihat README) —
            semua instruktur pakai password <b>instruktur123</b>, semua siswa pakai password <b>siswa123</b>.
        </div> -->
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
