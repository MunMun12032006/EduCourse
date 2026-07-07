<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('siswa');
$base_url = '../';
$uid = $_SESSION['user_id'];

if (isset($_GET['daftar'])) {
    $kursus_id = (int) $_GET['daftar'];
    $stmt = $pdo->prepare("SELECT id FROM enrollments WHERE kursus_id=? AND siswa_id=?");
    $stmt->execute([$kursus_id, $uid]);
    if (!$stmt->fetch()) {
        $stmt = $pdo->prepare("INSERT INTO enrollments (kursus_id, siswa_id) VALUES (?, ?)");
        $stmt->execute([$kursus_id, $uid]);
        flash('success', 'Berhasil mendaftar kursus. Selamat belajar!');
    }
    redirect('kursus_detail.php?id=' . $kursus_id);
}

$semua_kursus = $pdo->prepare("SELECT k.*, u.nama AS instruktur_nama,
    (SELECT COUNT(*) FROM materi m WHERE m.kursus_id = k.id) AS jumlah_materi,
    (SELECT COUNT(*) FROM enrollments e2 WHERE e2.kursus_id = k.id) AS jumlah_siswa,
    (SELECT COUNT(*) FROM enrollments e3 WHERE e3.kursus_id = k.id AND e3.siswa_id = ?) AS sudah_daftar
    FROM kursus k JOIN users u ON k.instruktur_id = u.id
    ORDER BY sudah_daftar DESC, k.created_at DESC");
$semua_kursus->execute([$uid]);
$semua_kursus = $semua_kursus->fetchAll();

$page_title = 'Jelajahi Kursus';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-top: 50px;">
    <div>
        <h1>Jelajahi Kursus</h1>
        <p class="page-subtitle">Temukan kursus baru dan mulai belajar.</p>
    </div>
</div>

<?php if (empty($semua_kursus)): ?>
    <div class="card"><p class="empty-state">Belum ada kursus yang tersedia.</p></div>
<?php else: ?>
<div class="card-grid">
    <?php foreach ($semua_kursus as $k): ?>
    <div class="kursus-card">
        <span class="badge-instruktur">Instruktur: <?= e($k['instruktur_nama']) ?></span>
        <h3 class="mt-0"><?= e($k['judul']) ?></h3>
        <p class="desc"><?= e(mb_strimwidth($k['deskripsi'] ?? '', 0, 110, '...')) ?></p>
        <div class="footer-row">
            <span class="muted"><?= $k['jumlah_materi'] ?> materi &middot; <?= $k['jumlah_siswa'] ?> siswa</span>
        </div>
        <?php if ($k['sudah_daftar']): ?>
            <a href="kursus_detail.php?id=<?= $k['id'] ?>" class="btn btn-outline btn-sm btn-block">Lanjut Belajar</a>
        <?php else: ?>
            <a href="kursus.php?daftar=<?= $k['id'] ?>" class="btn btn-primary btn-sm btn-block">Daftar Kursus</a>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
