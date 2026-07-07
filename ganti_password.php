<?php
require_once __DIR__ . '/includes/functions.php';
require_login();
$base_url = '';
$user = current_user();
$uid  = $user['id'];

$error_password   = null;
$password_changed = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();

    $old_pass     = $_POST['old_password']     ?? '';
    $new_pass     = $_POST['new_password']     ?? '';
    $confirm_pass = $_POST['confirm_password'] ?? '';

    if (empty($old_pass) || empty($new_pass) || empty($confirm_pass)) {
        $error_password = 'Semua kolom password wajib diisi.';
    } elseif (strlen($new_pass) < 6) {
        $error_password = 'Password baru minimal 6 karakter.';
    } elseif ($new_pass !== $confirm_pass) {
        $error_password = 'Konfirmasi password baru tidak cocok.';
    } else {
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $db_pass = $stmt->fetch()['password'] ?? '';

        if (!password_verify($old_pass, $db_pass)) {
            $error_password = 'Password saat ini salah.';
        } else {
            $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
                ->execute([$new_hash, $uid]);

            // Hapus remember token & hancurkan sesi — wajib login ulang
            clear_remember_token($pdo, $uid);
            session_unset();
            session_destroy();
            if (isset($_COOKIE[session_name()])) {
                setcookie(session_name(), '', time() - 3600, '/');
            }

            // Tandai berhasil — tampilkan alert + countdown
            $password_changed = true;
        }
    }
}

$page_title  = 'Ganti Password';
$hide_header = $password_changed; // Sembunyikan header saat sukses
include __DIR__ . '/includes/header.php';
?>

<?php if ($password_changed): ?>
<!-- ===== HALAMAN SUKSES ===== -->
<div style="min-height: 100vh; display: flex; align-items: center; justify-content: center; background: var(--clr-bg); padding: 20px;">
    <div style="max-width: 460px; width: 100%; background: #fff; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,0.1); padding: 48px 40px; text-align: center; border: 1px solid var(--clr-border);">

        <!-- Ikon centang hijau -->
        <div style="width: 72px; height: 72px; background: #dcfce7; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 24px;">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
        </div>

        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0 0 8px;">Password Berhasil Diubah!</h1>
        <p style="color: var(--clr-muted); font-size: 0.95rem; margin: 0 0 28px; line-height: 1.6;">
            Kata sandi Anda telah berhasil diperbarui.<br>
            Anda akan diarahkan ke halaman login dalam <strong id="countdown" style="color: var(--clr-primary);">3</strong> detik.
        </p>

        <!-- Alert sukses -->
        <div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px 18px; margin-bottom: 24px; display: flex; align-items: center; gap: 10px; text-align: left;">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2" style="flex-shrink:0;"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            <span style="font-size: 0.875rem; color: #15803d; font-weight: 500;">Sesi Anda telah diakhiri demi keamanan akun.</span>
        </div>

        <!-- Progress bar countdown -->
        <div style="background: #e2e8f0; border-radius: 999px; height: 6px; overflow: hidden; margin-bottom: 20px;">
            <div id="progress-bar" style="height: 100%; background: var(--clr-primary); border-radius: 999px; width: 100%; transition: width 1s linear;"></div>
        </div>

        <a href="login.php" class="btn btn-primary" style="display: inline-block; padding: 12px 32px; border-radius: 8px; font-weight: 700; width: 100%; text-align: center; text-decoration: none;">
            Masuk Sekarang &rarr;
        </a>
    </div>
</div>

<script>
var seconds = 3;
var bar = document.getElementById('progress-bar');
var countdown = document.getElementById('countdown');

var timer = setInterval(function() {
    seconds--;
    countdown.textContent = seconds;
    bar.style.width = ((seconds / 3) * 100) + '%';
    if (seconds <= 0) {
        clearInterval(timer);
        window.location.href = 'login.php';
    }
}, 1000);
</script>

<?php else: ?>
<!-- ===== FORM GANTI PASSWORD ===== -->
<div class="page-head" style="margin-top: 40px; margin-bottom: 24px;">
    <div>
        <h1 style="font-size: 1.8rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Ganti Password</h1>
        <p class="page-subtitle" style="margin: 4px 0 0 0; color: var(--clr-muted); font-size: 0.95rem;">Kelola keamanan kata sandi akun Anda</p>
    </div>
</div>

<div style="max-width: 600px; margin: 0 auto 40px;">
    <div class="detail-card">
        <h2 class="manage-title" style="font-size:1.25rem; font-weight:700; color:var(--clr-primary-dark); display:flex; align-items:center; gap:10px; margin: 0 0 20px 0; border-bottom: 1px solid var(--clr-border); padding-bottom: 12px;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-primary);"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
            Ubah Kata Sandi
        </h2>

        <?php if ($error_password): ?>
            <div class="alert alert-error" style="margin-bottom: 16px;"><?= e($error_password) ?></div>
        <?php endif; ?>

        <form method="POST" action="ganti_password.php">
            <?= csrf_token_field() ?>

            <div class="form-group" style="margin-bottom: 16px;">
                <label for="old_password" style="font-weight:600; font-size:0.9rem; color:var(--clr-primary-dark); margin-bottom:6px; display: block;">Password Saat Ini</label>
                <input type="password" id="old_password" name="old_password" required style="border-radius: 8px; width: 100%; box-sizing: border-box;">
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label for="new_password" style="font-weight:600; font-size:0.9rem; color:var(--clr-primary-dark); margin-bottom:6px; display: block;">Password Baru</label>
                <input type="password" id="new_password" name="new_password" required style="border-radius: 8px; width: 100%; box-sizing: border-box;">
                <p class="form-hint" style="margin-top: 4px; font-size:0.78rem; color:var(--clr-muted);">Minimal 6 karakter.</p>
            </div>

            <div class="form-group" style="margin-bottom: 24px;">
                <label for="confirm_password" style="font-weight:600; font-size:0.9rem; color:var(--clr-primary-dark); margin-bottom:6px; display: block;">Konfirmasi Password Baru</label>
                <input type="password" id="confirm_password" name="confirm_password" required style="border-radius: 8px; width: 100%; box-sizing: border-box;">
            </div>

            <button type="submit" class="btn btn-primary" style="border-radius: 8px; font-weight:700; padding: 10px 20px; width: 100%;">Ganti Password</button>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
<?php endif; ?>
