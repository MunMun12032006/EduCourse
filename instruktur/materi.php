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

// Tambah materi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah') {
    verify_csrf_token();
    $judul = trim($_POST['judul'] ?? '');
    $konten = trim($_POST['konten'] ?? '');
    $tautan = trim($_POST['file_path_link'] ?? '');
    $file_path = null;

    // Handle File Upload
    if (isset($_FILES['materi_file']) && $_FILES['materi_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../uploads/materi/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_name = time() . '_' . basename($_FILES['materi_file']['name']);
        $target_path = $upload_dir . $file_name;
        $allowed_exts = ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'mp4', 'webm', 'zip', 'png', 'jpg', 'jpeg'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if (in_array($ext, $allowed_exts)) {
            if (move_uploaded_file($_FILES['materi_file']['tmp_name'], $target_path)) {
                $file_path = 'uploads/materi/' . $file_name;
            }
        }
    }

    if ($judul === '') {
        flash('error', 'Judul materi wajib diisi.');
    } else {
        // Auto-sequence urutan
        $stmt_max = $pdo->prepare("SELECT COALESCE(MAX(urutan), 0) + 1 AS next_urutan FROM materi WHERE kursus_id = ?");
        $stmt_max->execute([$kursus_id]);
        $urutan = (int) $stmt_max->fetch()['next_urutan'];

        $stmt = $pdo->prepare("INSERT INTO materi (kursus_id, judul, konten, file_path, tautan, urutan) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$kursus_id, $judul, $konten, $file_path ?: null, $tautan !== '' ? $tautan : null, $urutan]);
        flash('success', 'Materi berhasil ditambahkan.');
    }
    redirect("materi.php?kursus_id=$kursus_id");
}

// Edit materi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit') {
    verify_csrf_token();
    $id = (int) $_POST['id'];
    $judul = trim($_POST['judul'] ?? '');
    $konten = trim($_POST['konten'] ?? '');
    $tautan = trim($_POST['file_path_link'] ?? '');
    
    // Ambil data lama
    $stmt = $pdo->prepare("SELECT file_path, tautan FROM materi WHERE id = ?");
    $stmt->execute([$id]);
    $old_materi = $stmt->fetch();
    $file_path = $old_materi['file_path'] ?? null;

    // Handle File Upload jika ada file baru yang diunggah
    if (isset($_FILES['materi_file']) && $_FILES['materi_file']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/../uploads/materi/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_name = time() . '_' . basename($_FILES['materi_file']['name']);
        $target_path = $upload_dir . $file_name;
        $allowed_exts = ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'mp4', 'webm', 'zip', 'png', 'jpg', 'jpeg'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if (in_array($ext, $allowed_exts)) {
            if (move_uploaded_file($_FILES['materi_file']['tmp_name'], $target_path)) {
                $file_path = 'uploads/materi/' . $file_name;
            }
        }
    }

    $stmt = $pdo->prepare("UPDATE materi SET judul=?, konten=?, file_path=?, tautan=? WHERE id=? AND kursus_id=?");
    $stmt->execute([$judul, $konten, $file_path ?: null, $tautan !== '' ? $tautan : null, $id, $kursus_id]);
    flash('success', 'Materi berhasil diperbarui.');
    redirect("materi.php?kursus_id=$kursus_id");
}

// Hapus materi
if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];
    $stmt = $pdo->prepare("DELETE FROM materi WHERE id=? AND kursus_id=?");
    $stmt->execute([$id, $kursus_id]);
    flash('success', 'Materi berhasil dihapus.');
    redirect("materi.php?kursus_id=$kursus_id");
}

$edit_materi = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM materi WHERE id=? AND kursus_id=?");
    $stmt->execute([(int) $_GET['edit'], $kursus_id]);
    $edit_materi = $stmt->fetch();
}

$materi_list = $pdo->prepare("SELECT * FROM materi WHERE kursus_id=? ORDER BY urutan ASC, id ASC");
$materi_list->execute([$kursus_id]);
$materi_list = $materi_list->fetchAll();

$page_title = 'Kelola Materi';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Materi &mdash; <?= e($kursus['judul']) ?></h1>
        <p class="page-subtitle">Tambahkan dan urutkan materi pembelajaran untuk kursus ini.</p>
    </div>
    <a href="kursus_detail.php?id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Kursus</a>
</div>

<div class="card">
    <h2 class="mt-0"><?= $edit_materi ? 'Edit Materi' : 'Tambah Materi Baru' ?></h2>
    <form method="POST" action="materi.php?kursus_id=<?= $kursus_id ?>" enctype="multipart/form-data">
        <?= csrf_token_field() ?>
        <input type="hidden" name="action" value="<?= $edit_materi ? 'edit' : 'tambah' ?>">
        <?php if ($edit_materi): ?><input type="hidden" name="id" value="<?= $edit_materi['id'] ?>"><?php endif; ?>
        
        <div class="form-group">
            <label>Judul Materi</label>
            <input type="text" name="judul" value="<?= e($edit_materi['judul'] ?? '') ?>" required>
        </div>
        
        <div class="form-group">
            <label>Isi / Ringkasan Materi</label>
            <textarea name="konten" rows="4"><?= e($edit_materi['konten'] ?? '') ?></textarea>
        </div>

        <div class="card-grid" style="grid-template-columns: 1fr 1fr; gap:16px;">
            <div class="form-group">
                <label>Upload File Materi <span class="muted">(PDF, PPT, MP4, dll)</span></label>
                <input type="file" name="materi_file">
                <?php if ($edit_materi && !empty($edit_materi['file_path'])): ?>
                    <p style="font-size:0.75rem; color:var(--clr-muted); margin:4px 0 0 0;">File saat ini: <a href="../<?= e($edit_materi['file_path']) ?>" target="_blank" style="text-decoration: underline;"><?= basename($edit_materi['file_path']) ?></a></p>
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>Tautan Materi <span class="muted">(Google Drive / YouTube Link)</span></label>
                <input type="text" name="file_path_link" value="<?= e($edit_materi['tautan'] ?? '') ?>" placeholder="https://drive.google.com/... atau https://youtube.com/...">
            </div>
        </div>
        
        <button type="submit" class="btn btn-primary" style="margin-top:15px;"><?= $edit_materi ? 'Simpan Perubahan' : 'Tambah Materi' ?></button>
        <?php if ($edit_materi): ?><a href="materi.php?kursus_id=<?= $kursus_id ?>" class="btn btn-outline" style="margin-top:15px;">Batal</a><?php endif; ?>
    </form>
</div>

<div class="section-title-row"><h2 class="mt-0">Daftar Materi</h2></div>
<div class="card">
    <?php if (empty($materi_list)): ?>
        <p class="empty-state">Belum ada materi.</p>
    <?php else: ?>
        <?php foreach ($materi_list as $m): ?>
        <div class="materi-item">
            <div>
                <strong><?= $m['urutan'] ?>. <?= e($m['judul']) ?></strong>
                <div class="konten"><?= e($m['konten']) ?></div>
            </div>
            <div style="display:flex; gap:8px; flex-shrink:0;">
                <a href="materi.php?kursus_id=<?= $kursus_id ?>&edit=<?= $m['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                <a href="materi.php?kursus_id=<?= $kursus_id ?>&hapus=<?= $m['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus materi ini?');">Hapus</a>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
