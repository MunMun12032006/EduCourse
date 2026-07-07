<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

// --- Handle Grading POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'nilai_submisi') {
    verify_csrf_token();
    
    $submisi_id = (int)$_POST['submisi_id'];
    $nilai = (int)$_POST['nilai'];
    $nilai = max(0, min(100, $nilai));
    $feedback = trim($_POST['feedback'] ?? '');
    
    // Validasi submisi milik instruktur
    $stmt_sub = $pdo->prepare("SELECT s.*, t.judul AS tugas_judul, t.kursus_id, k.judul AS kursus_judul
        FROM submisi_tugas s
        JOIN tugas t ON s.tugas_id = t.id
        JOIN kursus k ON t.kursus_id = k.id
        WHERE s.id = ? AND k.instruktur_id = ?");
    $stmt_sub->execute([$submisi_id, $uid]);
    $sub_info = $stmt_sub->fetch();
    
    if ($sub_info) {
        $stmt_update = $pdo->prepare("UPDATE submisi_tugas SET nilai = ?, feedback = ?, dinilai_at = NOW() WHERE id = ?");
        $stmt_update->execute([$nilai, $feedback, $submisi_id]);
        
        buat_notifikasi($pdo, $sub_info['siswa_id'], "Tugas '" . $sub_info['tugas_judul'] . "' telah dinilai: " . $nilai, "siswa/kursus_detail.php?id=" . $sub_info['kursus_id']);
        
        flash('success', 'Nilai dan masukan berhasil disimpan.');
    } else {
        flash('error', 'Submisi tidak ditemukan atau Anda tidak memiliki akses.');
    }
    
    // Redirect mempertahankan filter query string
    $query_params = $_GET;
    $redirect_url = 'perlu_dinilai.php';
    if (!empty($query_params)) {
        $redirect_url .= '?' . http_build_query($query_params);
    }
    redirect($redirect_url);
}

// --- Fetch Filter Options ---
$stmt_courses = $pdo->prepare("SELECT id, judul FROM kursus WHERE instruktur_id = ? ORDER BY judul ASC");
$stmt_courses->execute([$uid]);
$instructor_courses = $stmt_courses->fetchAll();

// --- Build SQL Query for Pending Submissions ---
$sql = "SELECT s.*, t.judul AS tugas_judul, t.deskripsi AS tugas_deskripsi, t.kategori, t.deadline, k.judul AS kursus_judul,
    u.nama AS siswa_nama, u.email AS siswa_email, k.id AS kursus_id
    FROM submisi_tugas s
    JOIN tugas t ON s.tugas_id = t.id
    JOIN kursus k ON t.kursus_id = k.id
    JOIN users u ON s.siswa_id = u.id
    WHERE k.instruktur_id = ? AND s.nilai IS NULL";

$params = [$uid];

// Filter Kursus
$course_filter = isset($_GET['kursus_id']) ? (int)$_GET['kursus_id'] : 0;
if ($course_filter > 0) {
    $sql .= " AND k.id = ?";
    $params[] = $course_filter;
}

// Filter Kategori
$category_filter = isset($_GET['kategori']) ? trim($_GET['kategori']) : '';
if ($category_filter !== '') {
    $sql .= " AND t.kategori = ?";
    $params[] = $category_filter;
}

// Sorting
$sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'asc';
if ($sort === 'desc') {
    $sql .= " ORDER BY s.submitted_at DESC";
} else {
    $sql .= " ORDER BY s.submitted_at ASC"; // Default: Oldest First
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pending_submissions = $stmt->fetchAll();

// Cek parameter untuk auto-open modal penilaian
$open_submisi_json = 'null';
$open_submisi_id = isset($_GET['open_submisi_id']) ? (int)$_GET['open_submisi_id'] : 0;
if ($open_submisi_id > 0) {
    $stmt_open = $pdo->prepare("SELECT s.*, t.judul AS tugas_judul, t.deskripsi AS tugas_deskripsi, t.kategori, t.deadline, k.judul AS kursus_judul,
        u.nama AS siswa_nama, u.email AS siswa_email, k.id AS kursus_id
        FROM submisi_tugas s
        JOIN tugas t ON s.tugas_id = t.id
        JOIN kursus k ON t.kursus_id = k.id
        JOIN users u ON s.siswa_id = u.id
        WHERE k.instruktur_id = ? AND s.nilai IS NULL AND s.id = ?");
    $stmt_open->execute([$uid, $open_submisi_id]);
    $open_sub = $stmt_open->fetch();
    if ($open_sub) {
        $open_submisi_json = json_encode($open_sub, JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}

$page_title = 'Perlu Dinilai';
include __DIR__ . '/../includes/header.php';
?>

<style>
.filter-card {
    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 24px;
    box-shadow: var(--shadow);
}
.filter-form {
    display: flex;
    gap: 16px;
    align-items: flex-end;
    flex-wrap: wrap;
}
.filter-form .form-group {
    margin-bottom: 0;
    flex: 1;
    min-width: 180px;
}
.filter-form label {
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--clr-muted);
    margin-bottom: 6px;
    display: block;
}
.filter-form select {
    padding: 8px 12px;
    font-size: 0.88rem;
    border-radius: 6px;
    border: 1px solid var(--clr-border);
    width: 100%;
    color: var(--clr-primary-dark);
    font-weight: 500;
}
.submisi-table-card {
    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: 16px;
    box-shadow: var(--shadow);
    overflow: hidden;
}
.submisi-table {
    width: 100%;
    border-collapse: collapse;
}
.submisi-table th {
    background: #f8fafc;
    color: var(--clr-muted);
    font-size: 0.8rem;
    font-weight: 700;
    text-transform: uppercase;
    padding: 14px 20px;
    border-bottom: 1px solid var(--clr-border);
    text-align: left;
}
.submisi-table td {
    padding: 16px 20px;
    border-bottom: 1px solid var(--clr-border);
    font-size: 0.9rem;
    color: var(--clr-text);
    vertical-align: middle;
}
.submisi-table tr:last-child td {
    border-bottom: none;
}
.submisi-table tr:hover {
    background: #f8fafc;
}
.badge-kategori {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 6px;
}
.badge-kategori.tugas {
    background: #eff6ff;
    color: #1d4ed8;
}
.badge-kategori.proyek {
    background: #f0fdf4;
    color: #15803d;
}

/* Modal Penilaian */
.grade-modal {
    display: none;
    position: fixed;
    top: 0; left: 0; width: 100%; height: 100%;
    background: rgba(15, 23, 42, 0.4);
    backdrop-filter: blur(4px);
    z-index: 9999;
    justify-content: center;
    align-items: center;
    padding: 20px;
}
.grade-modal.active {
    display: flex;
}
.grade-modal-content {
    background: #fff;
    max-width: 600px;
    width: 100%;
    border-radius: 16px;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04);
    overflow: hidden;
    border: 1px solid var(--clr-border);
    display: flex;
    flex-direction: column;
}
.grade-modal-header {
    padding: 18px 24px;
    border-bottom: 1px solid var(--clr-border);
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.grade-modal-header h3 {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--clr-primary-dark);
}
.close-grade-modal {
    background: none;
    border: none;
    font-size: 1.5rem;
    cursor: pointer;
    color: var(--clr-muted);
    line-height: 1;
}
.grade-modal-body {
    padding: 24px;
    max-height: 70vh;
    overflow-y: auto;
}
.info-section {
    background: #f8fafc;
    border: 1px solid var(--clr-border);
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 20px;
}
.info-title {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--clr-muted);
    text-transform: uppercase;
    margin-bottom: 4px;
}
.info-value {
    font-size: 0.92rem;
    color: var(--clr-primary-dark);
    font-weight: 500;
}
.answer-box {
    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: 8px;
    padding: 14px 16px;
    font-size: 0.92rem;
    color: var(--clr-text);
    line-height: 1.6;
    white-space: pre-wrap;
    margin-top: 8px;
    font-family: inherit;
}
</style>

<!-- ===== PAGE HEAD ===== -->
<div class="page-head" style="margin-top: 50px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Workspace Evaluasi: Perlu Dinilai</h1>
        <p class="page-subtitle" style="margin-top: 2px;">Daftar seluruh jawaban tugas &amp; proyek siswa yang menunggu penilaian Anda.</p>
    </div>
</div>

<!-- ===== FILTER BAR ===== -->
<div class="filter-card">
    <form method="GET" action="perlu_dinilai.php" class="filter-form">
        <!-- Filter Kursus -->
        <div class="form-group">
            <label for="filter-kursus">Mata Kuliah / Kursus</label>
            <select name="kursus_id" id="filter-kursus" onchange="this.form.submit()">
                <option value="">-- Semua Kursus --</option>
                <?php foreach ($instructor_courses as $c): ?>
                    <option value="<?= $c['id'] ?>" <?= $course_filter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['judul']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- Filter Kategori -->
        <div class="form-group">
            <label for="filter-kategori">Jenis Submisi</label>
            <select name="kategori" id="filter-kategori" onchange="this.form.submit()">
                <option value="">-- Semua Jenis --</option>
                <option value="tugas" <?= $category_filter === 'tugas' ? 'selected' : '' ?>>Tugas</option>
                <option value="proyek" <?= $category_filter === 'proyek' ? 'selected' : '' ?>>Proyek</option>
            </select>
        </div>

        <!-- Sorting -->
        <div class="form-group">
            <label for="filter-sort">Urutan Waktu</label>
            <select name="sort" id="filter-sort" onchange="this.form.submit()">
                <option value="asc" <?= $sort === 'asc' ? 'selected' : '' ?>>Koleksi Terlama Dulu</option>
                <option value="desc" <?= $sort === 'desc' ? 'selected' : '' ?>>Koleksi Terbaru Dulu</option>
            </select>
        </div>

        <!-- Reset Button -->
        <div style="flex: 0; min-width: auto;">
            <a href="perlu_dinilai.php" class="btn btn-outline" style="border-radius: 6px; padding: 9px 16px; font-size: 0.88rem; font-weight: 600; white-space: nowrap; border-color: var(--clr-border);">Reset Filter</a>
        </div>
    </form>
</div>

<!-- ===== TABLE LIST ===== -->
<div class="submisi-table-card">
    <?php if (empty($pending_submissions)): ?>
        <div style="text-align: center; padding: 60px 20px; color: var(--clr-muted);">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color: #cbd5e1; margin-bottom: 12px; display: block; margin-left: auto; margin-right: auto;"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
            <p style="font-size: 1rem; font-weight: 600; margin: 0 0 4px 0;">Luar Biasa!</p>
            <p style="font-size: 0.88rem; margin: 0;">Tidak ada tugas menunggu penilaian pada filter ini.</p>
        </div>
    <?php else: ?>
        <table class="submisi-table">
            <thead>
                <tr>
                    <th style="width: 25%;">Siswa</th>
                    <th style="width: 25%;">Kursus</th>
                    <th style="width: 25%;">Nama Tugas</th>
                    <th style="width: 15%;">Waktu Kirim</th>
                    <th style="width: 10%; text-align: center;">Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pending_submissions as $s): ?>
                <tr>
                    <td>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 32px; height: 32px; border-radius: 50%; background: #eff6ff; color: #2563eb; font-weight: 700; font-size: 0.85rem; display: flex; align-items: center; justify-content: center; border: 1px solid #dbeafe;"><?= strtoupper(substr($s['siswa_nama'], 0, 1)) ?></div>
                            <div>
                                <strong style="color: var(--clr-primary-dark); font-size: 0.92rem; display: block;"><?= e($s['siswa_nama']) ?></strong>
                                <span style="font-size: 0.78rem; color: var(--clr-muted);"><?= e($s['siswa_email']) ?></span>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span style="font-weight: 600; color: var(--clr-primary-dark);"><?= e($s['kursus_judul']) ?></span>
                    </td>
                    <td>
                        <div style="display: flex; flex-direction: column; gap: 4px; align-items: flex-start;">
                            <span style="font-weight: 600; color: var(--clr-primary-dark);"><?= e($s['tugas_judul']) ?></span>
                            <span class="badge-kategori <?= e($s['kategori']) ?>"><?= ucfirst(e($s['kategori'])) ?></span>
                        </div>
                    </td>
                    <td>
                        <span style="font-size: 0.82rem; font-weight: 500; color: var(--clr-muted);"><?= date('d M Y, H:i', strtotime($s['submitted_at'])) ?></span>
                    </td>
                    <td style="text-align: center;">
                        <button type="button" onclick='triggerGradingModal(<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="btn btn-primary btn-sm" style="border-radius: 6px; padding: 6px 16px; font-size: 0.82rem; font-weight: 700;">Nilai</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- ===== MODAL FORM PENILAIAN ===== -->
<div id="evaluation-grade-modal" class="grade-modal">
    <div class="grade-modal-content">
        <div class="grade-modal-header">
            <h3 id="modal-header-title">Penilaian Submisi</h3>
            <button onclick="dismissGradingModal()" class="close-grade-modal">&times;</button>
        </div>
        <form method="POST" action="perlu_dinilai.php?<?= http_build_query($_GET) ?>" style="margin: 0;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="nilai_submisi">
            <input type="hidden" name="submisi_id" id="modal-submisi-id" value="">

            <div class="grade-modal-body">
                <!-- Info Section -->
                <div class="info-section">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div>
                            <div class="info-title">Nama Siswa</div>
                            <div class="info-value" id="modal-info-siswa">Siswa</div>
                        </div>
                        <div>
                            <div class="info-title">Mata Kuliah</div>
                            <div class="info-value" id="modal-info-kursus">Kursus</div>
                        </div>
                    </div>
                    <div style="margin-top: 12px; border-top: 1px dashed var(--clr-border); padding-top: 12px;">
                        <div class="info-title">Judul Tugas</div>
                        <div class="info-value" id="modal-info-tugas">Tugas</div>
                    </div>
                </div>

                <!-- Deskripsi Tugas -->
                <div style="margin-bottom: 20px;">
                    <strong style="font-size: 0.88rem; color: var(--clr-primary-dark); display: block; margin-bottom: 4px;">Instruksi Tugas:</strong>
                    <div id="modal-task-instructions" style="font-size: 0.85rem; color: var(--clr-muted); line-height: 1.5; white-space: pre-wrap; background: #fafafa; border: 1px solid var(--clr-border); border-radius: 6px; padding: 10px 12px; max-height: 100px; overflow-y: auto;">-</div>
                </div>

                <!-- Jawaban Siswa -->
                <div style="margin-bottom: 20px;">
                    <strong style="font-size: 0.88rem; color: var(--clr-primary-dark); display: block;">Jawaban Teks Siswa:</strong>
                    <div class="answer-box" id="modal-student-answer">-</div>
                </div>

                <!-- Attachment File -->
                <div id="modal-file-attachment-container" style="margin-bottom: 24px; display: none; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 12px 16px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                        <div>
                            <strong style="font-size: 0.85rem; color: #1e40af; display: block; margin-bottom: 2px;">File Lampiran Jawaban:</strong>
                            <span id="modal-filename-display" style="font-size: 0.8rem; color: #1e3a8a; font-family: monospace;">-</span>
                        </div>
                        <a id="modal-download-link" href="#" download class="btn btn-primary btn-sm" style="border-radius: 6px; background: #2563eb; font-size: 0.8rem; padding: 6px 12px; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;">
                            <!-- Download Icon SVG -->
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            Unduh File
                        </a>
                    </div>
                </div>

                <!-- Form Inputs -->
                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="grade-input" style="font-weight: 700; font-size: 0.88rem; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Nilai Skor (0 - 100)</label>
                    <input type="number" name="nilai" id="grade-input" min="0" max="100" required placeholder="Contoh: 85" style="border-radius: 8px; padding: 10px 14px; font-size: 0.9rem; font-weight: 600; width: 120px;">
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="feedback-input" style="font-weight: 700; font-size: 0.88rem; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Umpan Balik / Masukan Pengajar</label>
                    <textarea name="feedback" id="feedback-input" rows="4" placeholder="Tulis masukan konstruktif untuk memotivasi atau membimbing siswa..." style="border-radius: 8px; padding: 10px 14px; font-size: 0.9rem; resize: vertical; font-family: inherit;"></textarea>
                </div>
            </div>

            <div style="padding: 16px 24px; border-top: 1px solid var(--clr-border); display: flex; gap: 12px; justify-content: flex-end; background: #fafafa;">
                <button type="button" onclick="dismissGradingModal()" class="btn btn-outline" style="border-radius: 8px; padding: 10px 18px; font-weight: 600; font-size: 0.88rem;">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius: 8px; padding: 10px 18px; font-weight: 600; font-size: 0.88rem;">Simpan Nilai</button>
            </div>
        </form>
    </div>
</div>

<script>
function triggerGradingModal(submisi) {
    document.getElementById('modal-submisi-id').value = submisi.id;
    document.getElementById('modal-info-siswa').innerText = submisi.siswa_nama;
    document.getElementById('modal-info-kursus').innerText = submisi.kursus_judul;
    document.getElementById('modal-info-tugas').innerText = submisi.tugas_judul + ' (' + (submisi.kategori.charAt(0).toUpperCase() + submisi.kategori.slice(1)) + ')';
    document.getElementById('modal-task-instructions').innerText = submisi.tugas_deskripsi || '—';
    document.getElementById('modal-student-answer').innerText = submisi.jawaban || '(Siswa tidak menulis jawaban teks)';
    
    // Handler file attachment
    var container = document.getElementById('modal-file-attachment-container');
    if (submisi.file_path) {
        container.style.display = 'block';
        var filename = submisi.file_path.split('/').pop();
        document.getElementById('modal-filename-display').innerText = filename;
        document.getElementById('modal-download-link').href = '../' + submisi.file_path;
    } else {
        container.style.display = 'none';
    }
    
    // Reset inputs
    document.getElementById('grade-input').value = '';
    document.getElementById('feedback-input').value = '';
    
    // Open Modal
    var modal = document.getElementById('evaluation-grade-modal');
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function dismissGradingModal() {
    var modal = document.getElementById('evaluation-grade-modal');
    modal.classList.remove('active');
    document.body.style.overflow = '';
}

// Close modal when clicking outside content area
window.addEventListener('click', function(e) {
    var modal = document.getElementById('evaluation-grade-modal');
    if (e.target === modal) {
        dismissGradingModal();
    }
});

// Auto-open modal jika dipicu dari dashboard
window.addEventListener('DOMContentLoaded', function() {
    var openSub = <?= $open_submisi_json ?>;
    if (openSub) {
        triggerGradingModal(openSub);
    }
});
</script>

<?php
include __DIR__ . '/../includes/footer.php';
?>
