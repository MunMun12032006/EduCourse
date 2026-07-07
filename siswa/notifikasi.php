<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
$base_url = '../';
$uid = $_SESSION['user_id'];

// Tandai semua notifikasi milik user ini sebagai telah dibaca
$stmt_read = $pdo->prepare("UPDATE notifikasi SET is_read = 1 WHERE user_id = ?");
$stmt_read->execute([$uid]);

// Ambil daftar notifikasi
$stmt = $pdo->prepare("SELECT * FROM notifikasi WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
$stmt->execute([$uid]);
$notif_list = $stmt->fetchAll();

$page_title = 'Notifikasi Saya';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Notifikasi Saya</h1>
        <p class="page-subtitle">Pemberitahuan aktivitas kelas, pengumuman, dan penilaian tugas Anda.</p>
    </div>
</div>

<div class="card">
    <?php if (empty($notif_list)): ?>
        <p class="empty-state">Belum ada notifikasi untuk Anda.</p>
    <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:12px;">
            <?php foreach ($notif_list as $n): ?>
                <div style="padding: 12px 16px; border: 1px solid var(--clr-border); border-radius: 8px; background: <?= $n['is_read'] ? '#ffffff' : 'var(--clr-primary-light)' ?>; display:flex; justify-content:space-between; align-items:center; gap:16px;">
                    <div>
                        <p style="margin: 0; font-size: 0.95rem;"><?= e($n['pesan']) ?></p>
                        <small class="muted"><?= format_tanggal($n['created_at']) ?></small>
                    </div>
                    <?php if (!empty($n['link'])): ?>
                        <a href="../<?= e($n['link']) ?>" class="btn btn-outline btn-sm">Buka Link</a>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
