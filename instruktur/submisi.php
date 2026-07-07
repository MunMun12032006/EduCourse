<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

$tugas_id = (int) ($_GET['tugas_id'] ?? 0);
$stmt = $pdo->prepare("SELECT t.*, k.judul AS kursus_judul, k.id AS kursus_id FROM tugas t
    JOIN kursus k ON t.kursus_id = k.id WHERE t.id = ? AND k.instruktur_id = ?");
$stmt->execute([$tugas_id, $uid]);
$tugas = $stmt->fetch();
if (!$tugas) {
    flash('error', 'Tugas tidak ditemukan.');
    redirect('kursus.php');
}

$submisi_list = $pdo->prepare("SELECT s.*, u.nama AS siswa_nama, u.email AS siswa_email
    FROM submisi_tugas s JOIN users u ON s.siswa_id = u.id
    WHERE s.tugas_id = ? ORDER BY s.submitted_at DESC");
$submisi_list->execute([$tugas_id]);
$submisi_list = $submisi_list->fetchAll();
$total_submisi = count($submisi_list);

// Tentukan indeks aktif
$req_submisi_id = isset($_GET['submisi_id']) ? (int)$_GET['submisi_id'] : 0;
$current_index = 0;
if ($req_submisi_id > 0) {
    foreach ($submisi_list as $idx => $item) {
        if ((int)$item['id'] === $req_submisi_id) {
            $current_index = $idx;
            break;
        }
    }
} else {
    $current_index = isset($_GET['index']) ? (int)$_GET['index'] : 0;
}

if ($current_index < 0) $current_index = 0;
if ($total_submisi > 0 && $current_index >= $total_submisi) {
    $current_index = $total_submisi - 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'nilai') {
    verify_csrf_token();
    $submisi_id = (int) $_POST['submisi_id'];
    $nilai = (int) $_POST['nilai'];
    $nilai = max(0, min(100, $nilai));
    $feedback = trim($_POST['feedback'] ?? '');
    $post_index = (int) ($_POST['index'] ?? 0);
    
    // Ambil siswa_id untuk notifikasi
    $stmt_siswa = $pdo->prepare("SELECT siswa_id FROM submisi_tugas WHERE id = ?");
    $stmt_siswa->execute([$submisi_id]);
    $siswa_id = $stmt_siswa->fetch()['siswa_id'] ?? 0;
    
    $stmt = $pdo->prepare("UPDATE submisi_tugas SET nilai=?, feedback=?, dinilai_at=NOW() WHERE id=? AND tugas_id=?");
    $stmt->execute([$nilai, $feedback, $submisi_id, $tugas_id]);
    
    if ($siswa_id) {
        buat_notifikasi($pdo, $siswa_id, "Tugas '" . $tugas['judul'] . "' telah dinilai: " . $nilai, "siswa/kursus_detail.php?id=" . $tugas['kursus_id']);
    }
    
    flash('success', 'Nilai berhasil disimpan.');
    redirect("submisi.php?tugas_id=$tugas_id&index=$post_index");
}

$page_title = 'Nilai Tugas';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1><?= e($tugas['judul']) ?></h1>
        <p class="page-subtitle">Kursus: <?= e($tugas['kursus_judul']) ?> &middot; Deadline: <?= format_tanggal($tugas['deadline']) ?></p>
    </div>
    <a href="kursus_detail.php?id=<?= $tugas['kursus_id'] ?>&tab=tugas" class="btn btn-outline btn-sm">&larr; Kembali</a>
</div>

<?php if (empty($submisi_list)): ?>
    <div class="card" style="border-radius: 12px; text-align: center; padding: 40px 20px;"><p class="empty-state">Belum ada siswa yang mengumpulkan tugas ini.</p></div>
<?php else: 
    $s = $submisi_list[$current_index];
?>
<!-- Navigation controls -->
<div style="display: flex; justify-content: space-between; align-items: center; background: #fff; padding: 14px 20px; border-radius: 12px; margin-bottom: 20px; border: 1px solid var(--clr-border); box-shadow: var(--shadow); gap: 16px; flex-wrap: wrap;">
    <div style="display: flex; align-items: center; gap: 10px;">
        <span style="font-size: 0.9rem; font-weight: 700; color: var(--clr-primary-dark);">Pilih Siswa:</span>
        <select onchange="window.location.href='?tugas_id=<?= $tugas_id ?>&index=' + this.value" style="padding: 6px 12px; border-radius: 6px; border: 1px solid var(--clr-border); font-size: 0.85rem; font-weight: 600; color: var(--clr-primary-dark); cursor: pointer;">
            <?php foreach ($submisi_list as $idx => $item): ?>
                <option value="<?= $idx ?>" <?= $idx === $current_index ? 'selected' : '' ?>><?= ($idx+1) ?>. <?= e($item['siswa_nama']) ?> (<?= $item['nilai'] !== null ? 'Skor: ' . $item['nilai'] : 'Belum dinilai' ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div style="display: flex; gap: 8px;">
        <a href="?tugas_id=<?= $tugas_id ?>&index=<?= $current_index - 1 ?>" class="btn btn-outline btn-sm" style="padding: 8px 16px; font-weight: 700; border-radius: 6px; <?= $current_index <= 0 ? 'pointer-events: none; opacity: 0.5;' : '' ?>">&larr; Sebelum</a>
        <a href="?tugas_id=<?= $tugas_id ?>&index=<?= $current_index + 1 ?>" class="btn btn-outline btn-sm" style="padding: 8px 16px; font-weight: 700; border-radius: 6px; <?= $current_index >= $total_submisi - 1 ? 'pointer-events: none; opacity: 0.5;' : '' ?>">Sesudah &rarr;</a>
    </div>
</div>

<div class="card" style="border-radius: 16px; padding: 30px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); height: auto;">
    <div class="page-head" style="margin-bottom:18px; border-bottom: 1px solid var(--clr-border); padding-bottom: 14px;">
        <div>
            <h3 class="mt-0" style="font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark); margin-bottom: 4px;"><?= e($s['siswa_nama']) ?></h3>
            <p class="muted" style="margin: 0; font-size: 0.85rem; color: var(--clr-muted);"><?= e($s['siswa_email']) ?> &middot; Dikumpulkan: <?= date('d M Y, H:i', strtotime($s['submitted_at'])) ?></p>
        </div>
        <div>
            <?php if ($s['nilai'] !== null): ?>
                <span class="badge badge-done" style="font-size: 0.85rem; padding: 4px 10px; font-weight: 700;">Nilai: <?= $s['nilai'] ?></span>
            <?php else: ?>
                <span class="badge badge-pending" style="font-size: 0.85rem; padding: 4px 10px; font-weight: 700;">Belum dinilai</span>
            <?php endif; ?>
        </div>
    </div>
    
    <div style="margin-bottom: 20px;">
        <label style="font-weight: 700; font-size: 0.9rem; color: var(--clr-primary-dark); display: block; margin-bottom: 8px;">Jawaban Siswa:</label>
        <div style="white-space:pre-wrap; background:#f8fafc; padding:16px; border-radius:10px; border: 1px solid var(--clr-border); line-height: 1.5; font-size: 0.95rem; color: var(--clr-text);"><?= e($s['jawaban']) ?></div>
    </div>

    <?php if (!empty($s['file_path'])): ?>
        <div style="margin-bottom: 24px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 14px 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
            <div>
                <strong style="font-size:0.85rem; color:#15803d; display:block;">File Lampiran Tugas</strong>
                <span style="font-size:0.78rem; color:#166534;"><?= e(basename($s['file_path'])) ?></span>
            </div>
            <a href="../<?= e($s['file_path']) ?>" class="btn btn-primary btn-sm" style="border-radius: 6px; padding: 8px 14px; font-weight: 600;" download>Unduh File</a>
        </div>
    <?php endif; ?>

    <form method="POST" action="submisi.php?tugas_id=<?= $tugas_id ?>" style="border-top: 1px solid var(--clr-border); padding-top: 20px;">
        <?= csrf_token_field() ?>
        <input type="hidden" name="action" value="nilai">
        <input type="hidden" name="submisi_id" value="<?= $s['id'] ?>">
        <input type="hidden" name="index" value="<?= $current_index ?>">
        
        <div style="display: grid; grid-template-columns: 140px 1fr auto; gap: 16px; align-items: end;">
            <div class="form-group" style="margin-bottom:0;">
                <label style="font-weight: 700; font-size: 0.85rem; display:block; margin-bottom:6px;">Nilai (0-100)</label>
                <input type="number" name="nilai" min="0" max="100" value="<?= e($s['nilai'] ?? '') ?>" required style="border-radius: 8px; padding: 10px 14px;">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label style="font-weight: 700; font-size: 0.85rem; display:block; margin-bottom:6px;">Feedback Catatan</label>
                <input type="text" name="feedback" value="<?= e($s['feedback'] ?? '') ?>" placeholder="Tulis catatan atau saran perbaikan untuk siswa..." style="border-radius: 8px; padding: 10px 14px;">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <button type="submit" class="btn btn-primary" style="border-radius: 8px; padding: 10px 24px; font-weight: 700;">Simpan Nilai</button>
            </div>
        </div>
    </form>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
