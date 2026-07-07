<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Tambah Kursus Baru
    if ($action === 'tambah') {
        verify_csrf_token();
        $judul = trim($_POST['judul'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        if ($judul === '') {
            flash('error', 'Judul kursus wajib diisi.');
        } else {
            $stmt = $pdo->prepare("INSERT INTO kursus (judul, deskripsi, instruktur_id, is_archived) VALUES (?, ?, ?, 0)");
            $stmt->execute([$judul, $deskripsi, $uid]);
            flash('success', 'Kursus baru berhasil dibuat.');
        }
    }

    // Duplikat Kursus
    if ($action === 'duplikat') {
        verify_csrf_token();
        $source_id = (int) $_POST['source_id'];
        $judul = trim($_POST['judul'] ?? '');
        $kode_matkul = trim($_POST['kode_matkul'] ?? '');
        $semester = trim($_POST['semester'] ?? '');

        if ($judul === '') {
            flash('error', 'Judul kursus baru wajib diisi.');
        } else {
            // Fetch source course
            $stmt = $pdo->prepare("SELECT * FROM kursus WHERE id = ? AND instruktur_id = ?");
            $stmt->execute([$source_id, $uid]);
            $source = $stmt->fetch();

            if ($source) {
                // 1. Insert new course row
                $stmt = $pdo->prepare("INSERT INTO kursus (judul, kode_matkul, semester, bobot_tugas, bobot_kuis, bobot_proyek, nilai_kelulusan, deskripsi, instruktur_id, thumbnail, is_archived) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
                $stmt->execute([
                    $judul, 
                    $kode_matkul !== '' ? $kode_matkul : null, 
                    $semester !== '' ? $semester : null, 
                    $source['bobot_tugas'], 
                    $source['bobot_kuis'], 
                    $source['bobot_proyek'], 
                    $source['nilai_kelulusan'], 
                    $source['deskripsi'], 
                    $uid, 
                    $source['thumbnail']
                ]);
                $new_course_id = $pdo->lastInsertId();

                // 2. Clone materials (materi)
                $stmt_mat = $pdo->prepare("SELECT * FROM materi WHERE kursus_id = ? ORDER BY urutan ASC");
                $stmt_mat->execute([$source_id]);
                $materials = $stmt_mat->fetchAll();
                foreach ($materials as $m) {
                    $stmt_ins = $pdo->prepare("INSERT INTO materi (kursus_id, judul, konten, file_path, tautan, urutan) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt_ins->execute([$new_course_id, $m['judul'], $m['konten'], $m['file_path'], $m['tautan'], $m['urutan']]);
                }

                // 3. Clone tasks (tugas)
                $stmt_tgs = $pdo->prepare("SELECT * FROM tugas WHERE kursus_id = ?");
                $stmt_tgs->execute([$source_id]);
                $tasks = $stmt_tgs->fetchAll();
                foreach ($tasks as $t) {
                    $stmt_ins = $pdo->prepare("INSERT INTO tugas (kursus_id, judul, deskripsi, deadline, kategori) VALUES (?, ?, ?, ?, ?)");
                    $stmt_ins->execute([$new_course_id, $t['judul'], $t['deskripsi'], $t['deadline'], $t['kategori']]);
                }

                // 4. Clone quizzes (kuis) & quiz questions (kuis_soal)
                $stmt_qz = $pdo->prepare("SELECT * FROM kuis WHERE kursus_id = ?");
                $stmt_qz->execute([$source_id]);
                $quizzes = $stmt_qz->fetchAll();
                foreach ($quizzes as $q) {
                    $stmt_ins = $pdo->prepare("INSERT INTO kuis (kursus_id, judul, created_at) VALUES (?, ?, NOW())");
                    $stmt_ins->execute([$new_course_id, $q['judul']]);
                    $new_quiz_id = $pdo->lastInsertId();

                    // Clone quiz questions
                    $stmt_soal = $pdo->prepare("SELECT * FROM kuis_soal WHERE kuis_id = ?");
                    $stmt_soal->execute([$q['id']]);
                    $soals = $stmt_soal->fetchAll();
                    foreach ($soals as $s) {
                        $stmt_ins_soal = $pdo->prepare("INSERT INTO kuis_soal (kuis_id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, jawaban_benar) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $stmt_ins_soal->execute([$new_quiz_id, $s['pertanyaan'], $s['opsi_a'], $s['opsi_b'], $s['opsi_c'], $s['opsi_d'], $s['jawaban_benar']]);
                    }
                }

                flash('success', 'Kursus berhasil diduplikasi ke kelas baru.');
            } else {
                flash('error', 'Kursus sumber tidak ditemukan.');
            }
        }
        redirect('kursus.php');
    }
}

// GET hapus kursus
if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];
    $stmt = $pdo->prepare("DELETE FROM kursus WHERE id = ? AND instruktur_id = ?");
    $stmt->execute([$id, $uid]);
    flash('success', 'Kursus berhasil dihapus.');
    redirect('kursus.php');
}

// Ambil list Kursus
$stmt = $pdo->prepare("SELECT k.*,
    (SELECT COUNT(*) FROM enrollments e WHERE e.kursus_id = k.id) AS jumlah_siswa,
    (SELECT COUNT(*) FROM materi m WHERE m.kursus_id = k.id) AS jumlah_materi,
    (SELECT COUNT(*) FROM tugas t WHERE t.kursus_id = k.id) AS jumlah_tugas
    FROM kursus k WHERE k.instruktur_id = ? ORDER BY k.created_at DESC");
$stmt->execute([$uid]);
$daftar = $stmt->fetchAll();

$page_title = 'Kursus Saya';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-top: 50px; display: flex; justify-content: space-between; align-items: center; gap: 16px;">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Kursus Saya</h1>
        <p class="page-subtitle" style="margin-top: 2px;">Daftar kelas dan program pelatihan yang Anda kelola.</p>
    </div>
    <button onclick="openCreateModal()" class="btn btn-primary" style="border-radius: 8px;">+ Kursus Baru</button>
</div>

<!-- Modal Buat Kursus Baru -->
<div id="create-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.5); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 20px;">
    <div style="background: #fff; max-width: 500px; width: 100%; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04); overflow: hidden; border: 1px solid var(--clr-border);">
        <div style="padding: 18px 24px; border-bottom: 1px solid var(--clr-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--clr-primary-dark);">Buat Kursus Baru</h3>
            <button onclick="closeCreateModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--clr-muted); line-height: 1;">&times;</button>
        </div>
        <form method="POST" action="kursus.php" style="padding: 24px; margin: 0;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="tambah">
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">Judul Kursus / Kelas</label>
                <input type="text" name="judul" placeholder="Contoh: Pemrograman Web dengan PHP" required style="border-radius: 8px; padding: 10px 14px; width: 100%;">
            </div>
            <div class="form-group" style="margin-bottom: 20px;">
                <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">Deskripsi Singkat</label>
                <textarea name="deskripsi" placeholder="Jelaskan secara ringkas materi dan tujuan pembelajaran kursus..." rows="4" style="border-radius: 8px; padding: 10px 14px; resize: vertical; width: 100%; font-family: inherit;"></textarea>
            </div>
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeCreateModal()" class="btn btn-outline" style="border-radius: 8px; padding: 10px 18px; font-weight: 600;">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius: 8px; padding: 10px 18px; font-weight: 600;">Buat Kursus</button>
            </div>
        </form>
    </div>
</div>

<?php if (empty($daftar)): ?>
    <div class="card" style="border-radius: 12px; text-align: center; padding: 40px 20px;">
        <p class="empty-state">Belum ada kursus yang dibuat.</p>
    </div>
<?php else: ?>
<div class="card-grid" style="grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap:24px; margin-top: 24px;">
    <?php foreach ($daftar as $k): ?>
    <div class="kursus-card" style="border-radius: 16px; border: 1px solid #e2e8f0; border-top: 4px solid #2563eb; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.04); padding: 24px; background:#fff; display:flex; flex-direction:column; justify-content:space-between; min-height: 270px;">
        <div>
            <h3 style="font-size: 1.25rem; font-weight: 700; color: #0f172a; line-height: 1.4; margin: 0 0 10px 0;"><?= e($k['judul']) ?></h3>
            <p style="font-size: 0.9rem; color: #64748b; line-height: 1.6; margin: 0 0 20px 0;"><?= e(mb_strimwidth($k['deskripsi'] ?? '-', 0, 120, '...')) ?></p>
            
            <!-- Badges -->
            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 24px;">
                <span style="display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; color: #475569; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; font-weight: 600;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: #64748b;"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    <?= $k['jumlah_siswa'] ?> siswa
                </span>
                <span style="display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; color: #475569; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; font-weight: 600;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: #64748b;"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                    <?= $k['jumlah_materi'] ?> materi
                </span>
                <span style="display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; color: #475569; padding: 6px 12px; border-radius: 8px; font-size: 0.8rem; font-weight: 600;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: #64748b;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                    <?= $k['jumlah_tugas'] ?> tugas
                </span>
            </div>
        </div>
        
        <!-- Actions (Kelola + Hapus) -->
        <div style="display: flex; gap: 10px; width: 100%;">
            <a href="kursus_detail.php?id=<?= $k['id'] ?>" class="btn" style="flex-grow: 1; text-align: center; border-radius: 8px; font-size: 0.95rem; font-weight: 700; padding: 12px 0; background: #1c355e; color: #ffffff; border: none; display: flex; align-items: center; justify-content: center; cursor: pointer; text-decoration: none; transition: background 0.2s;" onmouseover="this.style.background='#142644'" onmouseout="this.style.background='#1c355e'">Kelola Kursus</a>
            <a href="kursus.php?hapus=<?= $k['id'] ?>" class="btn btn-outline" style="border-radius: 8px; padding: 12px 14px; border: 1.5px solid #ef4444; color: #ef4444; background: transparent; display: flex; align-items: center; justify-content: center; transition: all 0.2s;" onclick="return confirm('Hapus kursus ini beserta seluruh materi, tugas, kuis, dan data siswa terkait?');" onmouseover="this.style.background='#fee2e2'" onmouseout="this.style.background='transparent'">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
            </a>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Modal Duplikat Kursus -->
<div id="duplicate-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.5); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 20px;">
    <div style="background: #fff; max-width: 500px; width: 100%; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); overflow: hidden; border: 1px solid var(--clr-border);">
        <div style="padding: 18px 24px; border-bottom: 1px solid var(--clr-border); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--clr-primary-dark);">Duplikat Struktur Kursus</h3>
            <button onclick="closeDuplicateModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: var(--clr-muted); line-height: 1;">&times;</button>
        </div>
        <form method="POST" action="kursus.php" style="padding: 24px; margin: 0;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="duplikat">
            <input type="hidden" name="source_id" id="duplicate-source-id" value="">
            
            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">Judul Kursus / Kelas Baru</label>
                <input type="text" name="judul" id="duplicate-judul" required style="border-radius: 8px; padding: 10px 14px; width: 100%;">
            </div>
            
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:12px; margin-bottom: 20px;">
                <div class="form-group">
                    <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">Kode MK Baru</label>
                    <input type="text" name="kode_matkul" placeholder="Contoh: IF302" style="border-radius: 8px; padding: 10px 14px; width: 100%;">
                </div>
                <div class="form-group">
                    <label style="font-weight: 600; font-size: 0.88rem; display: block; margin-bottom: 6px;">Semester / TA Baru</label>
                    <input type="text" name="semester" placeholder="Contoh: Genap 2026/2027" style="border-radius: 8px; padding: 10px 14px; width: 100%;">
                </div>
            </div>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end;">
                <button type="button" onclick="closeDuplicateModal()" class="btn btn-outline" style="border-radius: 8px; padding: 10px 18px; font-weight: 600;">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius: 8px; padding: 10px 18px; font-weight: 600;">Duplikat Sekarang</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCreateModal() {
    document.getElementById('create-modal').style.display = 'flex';
}
function closeCreateModal() {
    document.getElementById('create-modal').style.display = 'none';
}
function openDuplicateModal(sourceId, sourceTitle) {
    document.getElementById('duplicate-source-id').value = sourceId;
    document.getElementById('duplicate-judul').value = sourceTitle + " (Copy)";
    document.getElementById('duplicate-modal').style.display = 'flex';
}
function closeDuplicateModal() {
    document.getElementById('duplicate-modal').style.display = 'none';
}
// Close if clicked outside the modal content box
window.onclick = function(event) {
    var modal = document.getElementById('create-modal');
    var dupModal = document.getElementById('duplicate-modal');
    if (event.target == modal) {
        modal.style.display = "none";
    }
    if (event.target == dupModal) {
        dupModal.style.display = "none";
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
