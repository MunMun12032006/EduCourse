<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

$kursus_id = (int) ($_GET['kursus_id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM kursus WHERE id = ? AND instruktur_id = ?");
$stmt->execute([$kursus_id, $uid]);
$kursus = $stmt->fetch();
if (!$kursus) {
    flash('error', 'Kursus tidak ditemukan.');
    redirect('kursus.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah') {
    verify_csrf_token();
    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $kategori = $_POST['kategori'] ?? 'tugas';
    $deadline = $_POST['deadline'] ?? '';
    $deadline = $deadline !== '' ? date('Y-m-d H:i:s', strtotime($deadline)) : null;
    if ($judul === '') {
        flash('error', 'Judul tugas wajib diisi.');
    } else {
        $stmt = $pdo->prepare("INSERT INTO tugas (kursus_id, judul, deskripsi, kategori, deadline) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$kursus_id, $judul, $deskripsi, $kategori, $deadline]);
        flash('success', 'Tugas berhasil ditambahkan.');
        
        // Buat notifikasi ke seluruh siswa yang terdaftar di kursus ini
        $stmt_enroll = $pdo->prepare("SELECT siswa_id FROM enrollments WHERE kursus_id = ?");
        $stmt_enroll->execute([$kursus_id]);
        $enrolled_students = $stmt_enroll->fetchAll();
        foreach ($enrolled_students as $student) {
            buat_notifikasi($pdo, $student['siswa_id'], "Tugas baru ditambahkan: " . $judul, "siswa/kursus_detail.php?id=" . $kursus_id);
        }
    }
    redirect("tugas.php?kursus_id=$kursus_id");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit') {
    verify_csrf_token();
    $id = (int) $_POST['id'];
    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $kategori = $_POST['kategori'] ?? 'tugas';
    $deadline = $_POST['deadline'] ?? '';
    $deadline = $deadline !== '' ? date('Y-m-d H:i:s', strtotime($deadline)) : null;
    $stmt = $pdo->prepare("UPDATE tugas SET judul=?, deskripsi=?, kategori=?, deadline=? WHERE id=? AND kursus_id=?");
    $stmt->execute([$judul, $deskripsi, $kategori, $deadline, $id, $kursus_id]);
    flash('success', 'Tugas berhasil diperbarui.');
    redirect("tugas.php?kursus_id=$kursus_id");
}

if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];
    $stmt = $pdo->prepare("DELETE FROM tugas WHERE id=? AND kursus_id=?");
    $stmt->execute([$id, $kursus_id]);
    flash('success', 'Tugas berhasil dihapus.');
    redirect("tugas.php?kursus_id=$kursus_id");
}

$edit_tugas = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM tugas WHERE id=? AND kursus_id=?");
    $stmt->execute([(int) $_GET['edit'], $kursus_id]);
    $edit_tugas = $stmt->fetch();
}

$tugas_list = $pdo->prepare("SELECT t.*,
    (SELECT COUNT(*) FROM submisi_tugas s WHERE s.tugas_id = t.id) AS jumlah_submisi
    FROM tugas t WHERE t.kursus_id=? ORDER BY t.created_at DESC");
$tugas_list->execute([$kursus_id]);
$tugas_list = $tugas_list->fetchAll();

$page_title = 'Kelola Tugas';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Tugas &mdash; <?= e($kursus['judul']) ?></h1>
        <p class="page-subtitle">Buat tugas dan pantau pengumpulan siswa.</p>
    </div>
    <a href="kursus_detail.php?id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Kursus</a>
</div>

<div class="card">
    <h2 class="mt-0"><?= $edit_tugas ? 'Edit Tugas' : 'Tambah Tugas Baru' ?></h2>
    <form method="POST" action="tugas.php?kursus_id=<?= $kursus_id ?>">
        <?= csrf_token_field() ?>
        <input type="hidden" name="action" value="<?= $edit_tugas ? 'edit' : 'tambah' ?>">
        <?php if ($edit_tugas): ?><input type="hidden" name="id" value="<?= $edit_tugas['id'] ?>"><?php endif; ?>
        
        <div class="form-group">
            <label>Judul Tugas</label>
            <input type="text" name="judul" value="<?= e($edit_tugas['judul'] ?? '') ?>" required>
        </div>
        
        <div class="form-group">
            <label>Kategori Tugas</label>
            <select name="kategori" required>
                <option value="tugas" <?= ($edit_tugas && $edit_tugas['kategori'] === 'tugas') ? 'selected' : '' ?>>Tugas Biasa</option>
                <option value="proyek" <?= ($edit_tugas && $edit_tugas['kategori'] === 'proyek') ? 'selected' : '' ?>>Proyek Akhir</option>
            </select>
        </div>

        <div class="form-group">
            <label>Deskripsi / Instruksi</label>
            <textarea name="deskripsi" rows="4"><?= e($edit_tugas['deskripsi'] ?? '') ?></textarea>
        </div>
        
        <div class="form-group" style="max-width:260px;">
            <label>Deadline</label>
            <input type="datetime-local" name="deadline" value="<?= $edit_tugas && $edit_tugas['deadline'] ? date('Y-m-d\TH:i', strtotime($edit_tugas['deadline'])) : '' ?>">
        </div>
        
        <button type="submit" class="btn btn-primary"><?= $edit_tugas ? 'Simpan Perubahan' : 'Tambah Tugas' ?></button>
        <?php if ($edit_tugas): ?><a href="tugas.php?kursus_id=<?= $kursus_id ?>" class="btn btn-outline">Batal</a><?php endif; ?>
    </form>
</div>

<div class="section-title-row"><h2 class="mt-0">Daftar Tugas</h2></div>
<div class="card">
    <?php if (empty($tugas_list)): ?>
        <p class="empty-state">Belum ada tugas.</p>
    <?php else: ?>
    <table>
        <thead><tr><th>Judul</th><th>Deadline</th><th>Submisi</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tugas_list as $t): ?>
            <tr>
                <td><?= e($t['judul']) ?></td>
                <td><?= format_tanggal($t['deadline']) ?></td>
                <td><?= $t['jumlah_submisi'] ?></td>
                <td style="display:flex; gap:8px;">
                    <a href="submisi.php?tugas_id=<?= $t['id'] ?>" class="btn btn-outline btn-sm">Nilai</a>
                    <a href="tugas.php?kursus_id=<?= $kursus_id ?>&edit=<?= $t['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                    <a href="tugas.php?kursus_id=<?= $kursus_id ?>&hapus=<?= $t['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus tugas ini beserta seluruh submisinya?');">Hapus</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
