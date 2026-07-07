<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

$kursus_id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM kursus WHERE id = ? AND instruktur_id = ?");
$stmt->execute([$kursus_id, $uid]);
$kursus = $stmt->fetch();

if (!$kursus) {
    flash('error', 'Kursus tidak ditemukan.');
    redirect('kursus.php');
}

// Hapus pengumuman
if (isset($_GET['hapus_pengumuman'])) {
    $p_id = (int) $_GET['hapus_pengumuman'];
    $stmt = $pdo->prepare("DELETE FROM pengumuman WHERE id = ? AND kursus_id = ?");
    $stmt->execute([$p_id, $kursus_id]);
    flash('success', 'Pengumuman berhasil dihapus.');
    redirect("kursus_detail.php?id=$kursus_id&tab=pengumuman");
}

// POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';
    
    // Update Pengaturan Akademik & Bobot
    if ($action === 'update_settings') {
        $kode = trim($_POST['kode_matkul'] ?? '');
        $sem = trim($_POST['semester'] ?? '');
        $b_t = (int) ($_POST['bobot_tugas'] ?? 40);
        $b_k = (int) ($_POST['bobot_kuis'] ?? 30);
        $b_p = (int) ($_POST['bobot_proyek'] ?? 30);
        $n_l = (int) ($_POST['nilai_kelulusan'] ?? 70);
        
        if ($b_t + $b_k + $b_p !== 100) {
            flash('error', 'Total bobot nilai Tugas + Kuis + Proyek harus tepat 100%!');
            redirect("kursus_detail.php?id=$kursus_id&tab=pengaturan");
        } else {
            $stmt = $pdo->prepare("UPDATE kursus SET kode_matkul=?, semester=?, bobot_tugas=?, bobot_kuis=?, bobot_proyek=?, nilai_kelulusan=? WHERE id=? AND instruktur_id=?");
            $stmt->execute([$kode !== '' ? $kode : null, $sem !== '' ? $sem : null, $b_t, $b_k, $b_p, $n_l, $kursus_id, $uid]);
            flash('success', 'Pengaturan akademik kursus berhasil diperbarui.');
            redirect("kursus_detail.php?id=$kursus_id&tab=pengaturan");
        }
    }

    // Tambah Pengumuman
    if ($action === 'tambah_pengumuman') {
        $judul = trim($_POST['judul'] ?? '');
        $konten = trim($_POST['konten'] ?? '');
        
        if ($judul === '' || $konten === '') {
            flash('error', 'Judul dan konten pengumuman wajib diisi.');
            redirect("kursus_detail.php?id=$kursus_id&tab=pengumuman");
        } else {
            $stmt = $pdo->prepare("INSERT INTO pengumuman (kursus_id, judul, konten) VALUES (?, ?, ?)");
            $stmt->execute([$kursus_id, $judul, $konten]);
            
            // Kirim notifikasi ke siswa terdaftar
            $stmt_enroll = $pdo->prepare("SELECT siswa_id FROM enrollments WHERE kursus_id = ?");
            $stmt_enroll->execute([$kursus_id]);
            $enrolled = $stmt_enroll->fetchAll();
            foreach ($enrolled as $st) {
                buat_notifikasi($pdo, $st['siswa_id'], "Pengumuman Baru: " . $judul . " di " . $kursus['judul'], "siswa/kursus_detail.php?id=" . $kursus_id);
            }
            
            flash('success', 'Pengumuman berhasil diterbitkan.');
            redirect("kursus_detail.php?id=$kursus_id&tab=pengumuman");
        }
    }

    // Diskusi / Komentar Forum (untuk Instruktur)
    if ($action === 'tambah_komentar') {
        $komentar = trim($_POST['komentar'] ?? '');
        $materi_id = !empty($_POST['materi_id']) ? (int) $_POST['materi_id'] : null;
        $tugas_id = !empty($_POST['tugas_id']) ? (int) $_POST['tugas_id'] : null;
        $parent_id = !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null;

        if ($komentar !== '') {
            $stmt = $pdo->prepare("INSERT INTO diskusi (kursus_id, materi_id, tugas_id, user_id, parent_id, komentar) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$kursus_id, $materi_id, $tugas_id, $uid, $parent_id, $komentar]);
            
            // Jika ini balasan, beri notifikasi ke penulis komentar utama
            if ($parent_id) {
                $stmt_parent = $pdo->prepare("SELECT user_id FROM diskusi WHERE id = ?");
                $stmt_parent->execute([$parent_id]);
                $p_uid = $stmt_parent->fetch()['user_id'] ?? 0;
                if ($p_uid && $p_uid != $uid) {
                    buat_notifikasi($pdo, $p_uid, "Instruktur " . $_SESSION['user_nama'] . " membalas komentar Anda di " . $kursus['judul'], "siswa/kursus_detail.php?id=" . $kursus_id);
                }
            }

            flash('success', 'Komentar Anda berhasil diterbitkan.');
            redirect("kursus_detail.php?id=$kursus_id&tab=forum");
        } else {
            flash('error', 'Komentar tidak boleh kosong.');
            redirect("kursus_detail.php?id=$kursus_id&tab=forum");
        }
    }
}

$materi_list = $pdo->prepare("SELECT * FROM materi WHERE kursus_id = ? ORDER BY urutan ASC, id ASC");
$materi_list->execute([$kursus_id]);
$materi_list = $materi_list->fetchAll();

$tugas_list = $pdo->prepare("SELECT t.*,
    (SELECT COUNT(*) FROM submisi_tugas s WHERE s.tugas_id = t.id) AS jumlah_submisi,
    (SELECT COUNT(*) FROM submisi_tugas s WHERE s.tugas_id = t.id AND s.nilai IS NULL) AS belum_dinilai
    FROM tugas t WHERE t.kursus_id = ? ORDER BY t.created_at DESC");
$tugas_list->execute([$kursus_id]);
$tugas_list = $tugas_list->fetchAll();

$siswa_list = $pdo->prepare("SELECT u.id, u.nama, u.email, e.enrolled_at FROM enrollments e
    JOIN users u ON e.siswa_id = u.id WHERE e.kursus_id = ? ORDER BY u.nama ASC");
$siswa_list->execute([$kursus_id]);
$siswa_list = $siswa_list->fetchAll();

$stmt_kuis = $pdo->prepare("SELECT k.*, 
    (SELECT COUNT(*) FROM kuis_soal ks WHERE ks.kuis_id = k.id) AS jumlah_soal,
    (SELECT COUNT(*) FROM kuis_submisi ksub WHERE ksub.kuis_id = k.id) AS jumlah_siswa_mengerjakan
    FROM kuis k WHERE k.kursus_id = ? ORDER BY k.created_at DESC");
$stmt_kuis->execute([$kursus_id]);
$kuis_list = $stmt_kuis->fetchAll();

$stmt_pr = $pdo->prepare("SELECT ps.*, 
    (SELECT COUNT(*) FROM presensi_siswa psi WHERE psi.sesi_id = ps.id) AS jumlah_hadir
    FROM presensi_sesi ps WHERE ps.kursus_id = ? ORDER BY ps.tanggal DESC, ps.waktu_mulai DESC");
$stmt_pr->execute([$kursus_id]);
$presensi_list_tab = $stmt_pr->fetchAll();

$stmt_p = $pdo->prepare("SELECT * FROM pengumuman WHERE kursus_id = ? ORDER BY created_at DESC");
$stmt_p->execute([$kursus_id]);
$pengumuman_list = $stmt_p->fetchAll();

$diskusi_list = $pdo->prepare("SELECT d.*, u.nama as user_nama, u.role as user_role,
    m.judul as materi_judul, t.judul as tugas_judul
    FROM diskusi d 
    JOIN users u ON d.user_id = u.id 
    LEFT JOIN materi m ON d.materi_id = m.id
    LEFT JOIN tugas t ON d.tugas_id = t.id
    WHERE d.kursus_id = ? AND d.parent_id IS NULL
    ORDER BY d.created_at DESC");
$diskusi_list->execute([$kursus_id]);
$diskusi_list = $diskusi_list->fetchAll();

$page_title = $kursus['judul'];
include __DIR__ . '/../includes/header.php';
?>

<style>
/* Modern styling for Course detail */
.manage-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 28px;
    margin-top: 24px;
}
@media (max-width: 992px) {
    .manage-grid {
        grid-template-columns: 1fr;
        gap: 20px;
    }
}

.detail-card {
    height: auto !important;
    background: var(--clr-card);
    border-radius: 16px;
    box-shadow: var(--shadow);
    padding: 24px !important;
    margin-bottom: 24px;
    border: 1px solid var(--clr-border);
}

.manage-title {
    font-size: 1.15rem;
    font-weight: 700;
    color: var(--clr-primary-dark);
    margin-top: 0;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Stat row */
.course-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.c-stat-box {
    background: #f8fafc;
    border: 1px solid var(--clr-border);
    border-radius: 12px;
    padding: 16px;
    text-align: center;
}
.c-stat-box .num {
    font-size: 1.6rem;
    font-weight: 800;
    color: var(--clr-primary);
}
.c-stat-box .label {
    font-size: 0.8rem;
    color: var(--clr-muted);
    font-weight: 600;
    margin-top: 2px;
}

/* Action items list */
.action-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 12px;
}
.action-card {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: 12px;
    text-decoration: none;
    color: inherit;
    transition: all 0.2s;
}
.action-card:hover {
    transform: translateX(4px);
    border-color: var(--clr-primary);
    box-shadow: var(--shadow);
    text-decoration: none;
}
.action-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: var(--clr-primary-light);
    color: var(--clr-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    font-size: 1.2rem;
}
.action-info {
    flex-grow: 1;
}
.action-name {
    font-weight: 700;
    font-size: 0.92rem;
    color: var(--clr-primary-dark);
}
.action-desc {
    font-size: 0.78rem;
    color: var(--clr-muted);
    margin-top: 1px;
}

/* Items lists */
.item-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 16px;
    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: 10px;
    margin-bottom: 10px;
}
.item-row:last-child {
    margin-bottom: 0;
}

.table-premium {
    width: 100%;
    border-collapse: collapse;
}
.table-premium th {
    color: var(--clr-muted);
    font-weight: 600;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 12px 14px;
    border-bottom: 1px solid var(--clr-border);
    text-align: left;
}
.table-premium td {
    padding: 14px 12px;
    border-bottom: 1px solid var(--clr-border);
    font-size: 0.88rem;
    vertical-align: middle;
    color: var(--clr-text);
}
.table-premium tr:last-child td {
    border-bottom: none;
}

.badge-status {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 0.72rem;
    font-weight: 600;
}
.badge-status.waiting {
    background: #fff8e1;
    color: #b78103;
}
.badge-status.done {
    background: #e8f5e9;
    color: #1b5e20;
}
.badge-status.category {
    background: #eff6ff;
    color: #1e40af;
}

/* Discussion styling */
.discuss-item {
    border-bottom: 1px solid var(--clr-border);
    padding-bottom: 16px;
    margin-bottom: 16px;
}
.discuss-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
    margin-bottom: 0;
}
.discuss-avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--clr-primary-light);
    color: var(--clr-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.9rem;
}
</style>

<!-- ===== COURSE HEADER SECTION ===== -->
<div style="margin-top: 40px; margin-bottom: 10px;">
    <a href="kursus.php" style="font-size: 0.88rem; color: var(--clr-primary); font-weight: 600; display: inline-flex; align-items: center; gap: 6px; margin-bottom: 12px;">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
        Kembali ke Daftar Kursus
    </a>
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap;">
        <div>
            <h1 style="font-size: 1.65rem; font-weight: 800; color: var(--clr-primary-dark); margin: 0; line-height: 1.25;"><?= e($kursus['judul']) ?></h1>
            <p style="font-size: 0.95rem; color: var(--clr-muted); margin: 6px 0 0 0; max-width: 750px;"><?= e($kursus['deskripsi']) ?></p>
            <div style="margin-top: 14px; display: flex; gap: 8px; flex-wrap: wrap;">
                <?php if (!empty($kursus['kode_matkul'])): ?>
                    <span style="font-size:0.75rem; font-weight:700; background:var(--clr-primary-light); color:var(--clr-primary); padding:4px 10px; border-radius:6px; border:1px solid #dbeafe;">KODE: <?= e($kursus['kode_matkul']) ?></span>
                <?php endif; ?>
                <?php if (!empty($kursus['semester'])): ?>
                    <span style="font-size:0.75rem; font-weight:700; background:#f0fdf4; color:#166534; padding:4px 10px; border-radius:6px; border:1px solid #dcfce7;">SEMESTER: <?= e($kursus['semester']) ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ===== MAIN TWO-COLUMN DASHBOARD GRID ===== -->
<!-- Tab Navigation Bar -->
<div style="display: flex; gap: 8px; border-bottom: 2px solid #e2e8f0; margin: 28px 0 24px; padding-bottom: 0; overflow-x: auto; white-space: nowrap; scrollbar-width: none;">
    <?php 
    $tabs = [
        'materi' => 'Materi',
        'tugas' => 'Tugas & Proyek',
        'kuis' => 'Kuis',
        'presensi' => 'Presensi',
        'siswa' => 'Daftar Siswa',
        'nilai' => 'Gradebook & Nilai',
        'pengumuman' => 'Pengumuman',
        'forum' => 'Forum Diskusi',
        'pengaturan' => 'Pengaturan'
    ];
    $current_tab = trim($_GET['tab'] ?? 'materi');
    if (!array_key_exists($current_tab, $tabs)) {
        $current_tab = 'materi';
    }
    foreach ($tabs as $key => $label):
        $is_active = ($current_tab === $key);
        $color = $is_active ? '#0f172a' : '#64748b';
        $border_bottom = $is_active ? '3px solid #0f172a' : '3px solid transparent';
        $font_weight = $is_active ? '700' : '500';
        $bg = $is_active ? '#f1f5f9' : 'transparent';
    ?>
        <a href="?id=<?= $kursus_id ?>&tab=<?= $key ?>" style="padding: 10px 18px; text-decoration: none; color: <?= $color ?>; font-weight: <?= $font_weight ?>; border-bottom: <?= $border_bottom ?>; background: <?= $bg ?>; border-top-left-radius: 8px; border-top-right-radius: 8px; transition: all 0.15s ease-in-out; font-size: 0.9rem; letter-spacing: 0.01em;"><?= $label ?></a>
    <?php endforeach; ?>
</div>

<div class="tab-content-area" style="width: 100%;">

    <!-- TAB: MATERI -->
    <?php if ($current_tab === 'materi'): ?>
        <div class="detail-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h3 style="margin:0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Daftar Materi Pembelajaran</h3>
                <a href="materi.php?kursus_id=<?= $kursus_id ?>" class="btn btn-primary btn-sm">+ Kelola Materi</a>
            </div>
            <?php if (empty($materi_list)): ?>
                <div style="text-align:center; padding: 40px 20px; color:var(--clr-muted);">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color:#cbd5e1; margin-bottom:12px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                    <p style="margin:0; font-size:0.95rem; font-weight:600;">Belum ada materi pembelajaran</p>
                    <span style="font-size:0.85rem;">Klik tombol "Kelola Materi" untuk menambahkan materi baru.</span>
                </div>
            <?php else: ?>
                <div>
                    <?php foreach ($materi_list as $m): ?>
                    <div class="item-row" style="margin-bottom:12px; padding:16px;">
                        <div style="flex-grow:1; min-width:0; padding-right:16px;">
                            <strong style="color: var(--clr-primary-dark); font-size: 0.98rem;"><?= $m['urutan'] ?>. <?= e($m['judul']) ?></strong>
                            <div style="margin-top: 6px; font-size: 0.88rem; color: var(--clr-muted); line-height:1.4;"><?= e($m['konten']) ?></div>
                            <?php if (!empty($m['file_path']) || !empty($m['tautan'])): ?>
                                <div style="margin-top: 10px; display:flex; gap:12px; font-size:0.8rem;">
                                    <?php if (!empty($m['file_path'])): ?>
                                        <span style="background: #f1f5f9; color: #475569; padding: 3px 8px; border-radius: 4px; font-weight: 600;">📁 File: <?= e(basename($m['file_path'])) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($m['tautan'])): ?>
                                        <span style="background: #e0f2fe; color: #0369a1; padding: 3px 8px; border-radius: 4px; font-weight: 600;">🔗 Link: <?= e($m['tautan']) ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <a href="materi.php?kursus_id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">Edit</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    <!-- TAB: TUGAS -->
    <?php elseif ($current_tab === 'tugas'): ?>
        <div class="detail-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h3 style="margin:0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Daftar Tugas &amp; Proyek</h3>
                <a href="tugas.php?kursus_id=<?= $kursus_id ?>" class="btn btn-primary btn-sm">+ Kelola Tugas</a>
            </div>
            <?php if (empty($tugas_list)): ?>
                <div style="text-align:center; padding: 40px 20px; color:var(--clr-muted);">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color:#cbd5e1; margin-bottom:12px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                    <p style="margin:0; font-size:0.95rem; font-weight:600;">Belum ada tugas atau proyek</p>
                    <span style="font-size:0.85rem;">Klik tombol "Kelola Tugas" untuk menambahkan tugas baru.</span>
                </div>
            <?php else: ?>
                <table class="table-premium">
                    <thead>
                        <tr>
                            <th>Tugas / Proyek</th>
                            <th>Kategori</th>
                            <th>Tenggat Waktu</th>
                            <th style="text-align: center;">Submisi</th>
                            <th style="text-align: center;">Status Penilaian</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tugas_list as $t): ?>
                            <tr>
                                <td>
                                    <strong style="color: var(--clr-primary-dark); font-size:0.95rem;"><?= e($t['judul']) ?></strong>
                                    <div style="font-size:0.8rem; color:var(--clr-muted); margin-top:2px;"><?= e(mb_strimwidth($t['deskripsi'] ?? '', 0, 80, '...')) ?></div>
                                </td>
                                <td><span class="badge-status category"><?= e(ucfirst($t['kategori'])) ?></span></td>
                                <td style="font-size: 0.85rem; color: var(--clr-muted);"><?= format_tanggal($t['deadline']) ?></td>
                                <td style="text-align: center; font-weight: 600;"><?= $t['jumlah_submisi'] ?></td>
                                <td style="text-align: center;">
                                    <?php if ($t['belum_dinilai'] > 0): ?>
                                        <span class="badge-status waiting"><?= $t['belum_dinilai'] ?> Menunggu</span>
                                    <?php else: ?>
                                        <span class="badge-status done">Selesai</span>
                                    <?php endif; ?>
                                </td>
                                <td><a href="submisi.php?tugas_id=<?= $t['id'] ?>" class="btn btn-outline btn-sm">Lihat Submisi</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <!-- TAB: KUIS -->
    <?php elseif ($current_tab === 'kuis'): ?>
        <div class="detail-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h3 style="margin:0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Kelola Kuis Pilihan Ganda</h3>
                <a href="kuis.php?kursus_id=<?= $kursus_id ?>" class="btn btn-primary btn-sm">+ Kelola Kuis</a>
            </div>
            <?php if (empty($kuis_list)): ?>
                <div style="text-align:center; padding: 40px 20px; color:var(--clr-muted);">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color:#cbd5e1; margin-bottom:12px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                    <p style="margin:0; font-size:0.95rem; font-weight:600;">Belum ada kuis pilihan ganda</p>
                    <span style="font-size:0.85rem;">Klik tombol "Kelola Kuis" untuk merilis kuis baru.</span>
                </div>
            <?php else: ?>
                <table class="table-premium">
                    <thead>
                        <tr>
                            <th>Kuis</th>
                            <th style="text-align: center;">Jumlah Pertanyaan</th>
                            <th style="text-align: center;">Siswa Mengerjakan</th>
                            <th>Tanggal Dibuat</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($kuis_list as $k): ?>
                            <tr>
                                <td><strong style="color: var(--clr-primary-dark); font-size:0.95rem;"><?= e($k['judul']) ?></strong></td>
                                <td style="text-align: center; font-weight: 600;"><?= $k['jumlah_soal'] ?> soal</td>
                                <td style="text-align: center; font-weight: 600;"><?= $k['jumlah_siswa_mengerjakan'] ?> siswa</td>
                                <td style="font-size: 0.85rem; color: var(--clr-muted);"><?= format_tanggal($k['created_at'], 'd M Y') ?></td>
                                <td><a href="kuis.php?kursus_id=<?= $kursus_id ?>&kelola_soal=<?= $k['id'] ?>" class="btn btn-outline btn-sm">Kelola Soal</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <!-- TAB: PRESENSI -->
    <?php elseif ($current_tab === 'presensi'): ?>
        <div class="detail-card">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h3 style="margin:0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Sesi Presensi Live &amp; Absensi Kehadiran</h3>
                <a href="presensi.php?kursus_id=<?= $kursus_id ?>" class="btn btn-primary btn-sm">+ Kelola Sesi</a>
            </div>
            <?php if (empty($presensi_list_tab)): ?>
                <div style="text-align:center; padding: 40px 20px; color:var(--clr-muted);">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color:#cbd5e1; margin-bottom:12px;"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                    <p style="margin:0; font-size:0.95rem; font-weight:600;">Belum ada sesi presensi live</p>
                    <span style="font-size:0.85rem;">Klik tombol "Kelola Sesi" untuk membuka sesi absensi kehadiran baru.</span>
                </div>
            <?php else: ?>
                <table class="table-premium">
                    <thead>
                        <tr>
                            <th>Nama Sesi / Pertemuan</th>
                            <th>Tanggal</th>
                            <th>Jam Aktif</th>
                            <th style="text-align: center;">Jumlah Hadir</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($presensi_list_tab as $pr): ?>
                            <tr>
                                <td><strong style="color: var(--clr-primary-dark); font-size:0.95rem;"><?= e($pr['judul']) ?></strong></td>
                                <td style="font-size:0.85rem; color:var(--clr-muted);"><?= format_tanggal($pr['tanggal'], 'd M Y') ?></td>
                                <td style="font-size:0.85rem; color:var(--clr-muted);"><?= e($pr['waktu_mulai']) ?> - <?= e($pr['waktu_selesai']) ?></td>
                                <td style="text-align: center;">
                                    <span class="badge badge-done"><?= $pr['jumlah_hadir'] ?> siswa</span>
                                </td>
                                <td>
                                    <a href="presensi.php?kursus_id=<?= $kursus_id ?>&detail_sesi=<?= $pr['id'] ?>" class="btn btn-outline btn-sm">Kelola Kehadiran</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <!-- TAB: SISWA -->
    <?php elseif ($current_tab === 'siswa'): ?>
        <div class="detail-card">
            <h3 style="margin:0 0 16px 0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Daftar Siswa Terdaftar</h3>
            <?php if (empty($siswa_list)): ?>
                <p class="empty-state">Belum ada siswa yang mendaftar.</p>
            <?php else: ?>
                <table class="table-premium">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th>Tanggal Bergabung</th>
                            <th>Progres Belajar</th>
                            <th>Status Akademik</th>
                            <th>Profil Detil</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $s): 
                            $progress = hitung_progress($pdo, $s['id'], $kursus_id);
                            $nilai_akhir = hitung_nilai_akhir($pdo, $s['id'], $kursus_id);
                            
                            $stmt_cert = $pdo->prepare("SELECT kode_sertifikat FROM sertifikat WHERE kursus_id = ? AND siswa_id = ?");
                            $stmt_cert->execute([$kursus_id, $s['id']]);
                            $cert = $stmt_cert->fetch();
                        ?>
                            <tr>
                                <td>
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <div style="width:32px; height:32px; border-radius:50%; background:#f1f5f9; color:var(--clr-primary); font-weight:700; display:flex; align-items:center; justify-content:center; font-size:0.85rem; border:1px solid var(--clr-border);"><?= strtoupper(substr($s['nama'],0,1)) ?></div>
                                        <div>
                                            <a href="siswa_detail.php?kursus_id=<?= $kursus_id ?>&siswa_id=<?= $s['id'] ?>" style="font-weight:700; color:var(--clr-primary); text-decoration:none;"><?= e($s['nama']) ?></a>
                                            <span style="font-size:0.75rem; color:var(--clr-muted); display:block;"><?= e($s['email']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td style="font-size: 0.85rem; color: var(--clr-muted);"><?= format_tanggal($s['enrolled_at'], 'd M Y') ?></td>
                                <td style="min-width: 150px;">
                                    <div style="display:flex; align-items:center; gap:8px;">
                                        <div class="progress-track" style="flex-grow:1; height:6px; background:#e2e8f0; border-radius:999px; overflow:hidden;">
                                            <div class="progress-fill" style="width: <?= $progress ?>%; height:100%; background:var(--clr-primary); border-radius:999px;"></div>
                                        </div>
                                        <span style="font-size:0.78rem; font-weight:600; color:var(--clr-muted);"><?= $progress ?>%</span>
                                    </div>
                                </td>
                                <td>
                                    <?php if ($nilai_akhir !== null): ?>
                                        <?php if ($nilai_akhir >= ($kursus['nilai_kelulusan'] ?? 70)): ?>
                                            <span class="badge badge-done" style="font-size:0.7rem;">Lulus (&ge;<?= $kursus['nilai_kelulusan'] ?>)</span>
                                            <?php if ($cert): ?>
                                                <div style="margin-top: 5px;">
                                                    <a href="../siswa/sertifikat.php?kursus_id=<?= $kursus_id ?>&siswa_id=<?= $s['id'] ?>" target="_blank" style="font-size:0.75rem; font-weight:600; color:var(--clr-primary); text-decoration:underline;">Lihat Sertifikat</a>
                                                </div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ffcdd2; font-size:0.7rem;">Kurang</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-pending" style="font-size:0.7rem;">Belum Dinilai</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="siswa_detail.php?kursus_id=<?= $kursus_id ?>&siswa_id=<?= $s['id'] ?>" class="btn btn-outline btn-sm">Lihat Detail &rarr;</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

    <!-- TAB: NILAI & GRADEBOOK -->
    <?php elseif ($current_tab === 'nilai'): ?>
        <div class="detail-card">
            <h3 style="margin:0 0 16px 0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Gradebook &amp; Laporan Nilai Siswa</h3>
            
            <div style="display:flex; justify-content:space-between; align-items:center; gap: 16px; margin-bottom: 20px; flex-wrap:wrap;">
                <div style="display:flex; gap:10px; align-items:center; flex-grow:1;">
                    <input type="text" id="siswa-search" placeholder="Cari nama atau email siswa..." style="max-width:280px; padding: 8px 12px; border-radius: 6px; border: 1px solid var(--clr-border); font-size:0.9rem;">
                    <select id="siswa-sort" style="padding: 8px 12px; border-radius: 6px; border: 1px solid var(--clr-border); font-size:0.9rem; font-weight:600; color:var(--clr-primary-dark);">
                        <option value="nama">Urutkan: Nama (A-Z)</option>
                        <option value="progress">Urutkan: Progress Tertinggi</option>
                        <option value="nilai">Urutkan: Nilai Akhir Tertinggi</option>
                    </select>
                </div>
                <a href="export_nilai.php?kursus_id=<?= $kursus_id ?>" class="btn btn-outline" style="border-radius: 8px; font-weight:600; font-size:0.88rem; display:inline-flex; align-items:center; gap:6px;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                    Ekspor Nilai (CSV)
                </a>
            </div>

            <?php if (empty($siswa_list)): ?>
                <p class="empty-state">Belum ada siswa terdaftar.</p>
            <?php else: ?>
                <table class="table-premium" style="width: 100%;">
                    <thead>
                        <tr>
                            <th>Siswa</th>
                            <th style="text-align: center;">Progress (%)</th>
                            <th style="text-align: center;">Tugas (<?= $kursus['bobot_tugas'] ?>%)</th>
                            <th style="text-align: center;">Kuis (<?= $kursus['bobot_kuis'] ?>%)</th>
                            <th style="text-align: center;">Proyek (<?= $kursus['bobot_proyek'] ?>%)</th>
                            <th style="text-align: center;">Nilai Akhir</th>
                        </tr>
                    </thead>
                    <tbody id="siswa-tbody">
                        <?php foreach ($siswa_list as $s): 
                            $progress = hitung_progress($pdo, $s['id'], $kursus_id);
                            
                            // Hitung rata-rata Tugas
                            $stmt_t = $pdo->prepare("SELECT AVG(s.nilai) as avg_val FROM submisi_tugas s 
                                JOIN tugas t ON s.tugas_id = t.id 
                                WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'tugas' AND s.nilai IS NOT NULL");
                            $stmt_t->execute([$kursus_id, $s['id']]);
                            $avg_t = $stmt_t->fetch()['avg_val'];
                            $avg_t_text = $avg_t !== null ? round((float)$avg_t, 1) : '-';

                            // Hitung rata-rata Kuis
                            $stmt_k = $pdo->prepare("SELECT AVG(ks.nilai) as avg_val FROM kuis_submisi ks 
                                JOIN kuis k ON ks.kuis_id = k.id 
                                WHERE k.kursus_id = ? AND ks.siswa_id = ?");
                            $stmt_k->execute([$kursus_id, $s['id']]);
                            $avg_k = $stmt_k->fetch()['avg_val'];
                            $avg_k_text = $avg_k !== null ? round((float)$avg_k, 1) : '-';

                            // Hitung rata-rata Proyek
                            $stmt_p = $pdo->prepare("SELECT AVG(s.nilai) as avg_val FROM submisi_tugas s 
                                JOIN tugas t ON s.tugas_id = t.id 
                                WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'proyek' AND s.nilai IS NOT NULL");
                            $stmt_p->execute([$kursus_id, $s['id']]);
                            $avg_p = $stmt_p->fetch()['avg_val'];
                            $avg_p_text = $avg_p !== null ? round((float)$avg_p, 1) : '-';

                            $nilai_akhir = hitung_nilai_akhir($pdo, $s['id'], $kursus_id);
                            $nilai_akhir_val = $nilai_akhir !== null ? $nilai_akhir : -1;
                        ?>
                            <tr class="siswa-row" data-nama="<?= e($s['nama']) ?>" data-email="<?= e($s['email']) ?>" data-progress="<?= $progress ?>" data-nilai="<?= $nilai_akhir_val ?>">
                                <td>
                                    <strong style="color: var(--clr-primary-dark);"><a href="siswa_detail.php?kursus_id=<?= $kursus_id ?>&siswa_id=<?= $s['id'] ?>" style="text-decoration:none; color:var(--clr-primary);"><?= e($s['nama']) ?></a></strong>
                                    <span style="font-size:0.75rem; color:var(--clr-muted); display:block;"><?= e($s['email']) ?></span>
                                </td>
                                <td style="text-align: center; font-weight: 600;"><?= $progress ?>%</td>
                                <td style="text-align: center; font-weight: 600; color: var(--clr-text);"><?= $avg_t_text ?></td>
                                <td style="text-align: center; font-weight: 600; color: var(--clr-text);"><?= $avg_k_text ?></td>
                                <td style="text-align: center; font-weight: 600; color: var(--clr-text);"><?= $avg_p_text ?></td>
                                <td style="text-align: center; font-weight: 700;">
                                    <?php if ($nilai_akhir !== null): ?>
                                        <span class="badge badge-done" style="font-size: 0.85rem; font-weight: 700;"><?= $nilai_akhir ?> / 100</span>
                                    <?php else: ?>
                                        <span class="badge badge-pending" style="font-size: 0.8rem; font-weight: 700;">Belum dinilai</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <script>
        document.getElementById('siswa-search').addEventListener('keyup', function() {
            var query = this.value.toLowerCase();
            var rows = document.querySelectorAll('.siswa-row');
            rows.forEach(function(row) {
                var name = row.getAttribute('data-nama').toLowerCase();
                var email = row.getAttribute('data-email').toLowerCase();
                if (name.includes(query) || email.includes(query)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        document.getElementById('siswa-sort').addEventListener('change', function() {
            var sortBy = this.value;
            var tbody = document.getElementById('siswa-tbody');
            var rows = Array.from(tbody.querySelectorAll('.siswa-row'));
            
            rows.sort(function(a, b) {
                if (sortBy === 'nama') {
                    return a.getAttribute('data-nama').localeCompare(b.getAttribute('data-nama'));
                } else if (sortBy === 'progress') {
                    return parseInt(b.getAttribute('data-progress')) - parseInt(a.getAttribute('data-progress'));
                } else if (sortBy === 'nilai') {
                    return parseFloat(b.getAttribute('data-nilai')) - parseFloat(a.getAttribute('data-nilai'));
                }
                return 0;
            });
            
            tbody.innerHTML = '';
            rows.forEach(function(row) {
                tbody.appendChild(row);
            });
        });
        </script>

    <!-- TAB: PENGUMUMAN -->
    <?php elseif ($current_tab === 'pengumuman'): ?>
        <div class="card-grid" style="grid-template-columns: 2fr 1fr; gap:20px; align-items:start;">
            <!-- Riwayat Pengumuman -->
            <div class="detail-card">
                <h3 style="margin:0 0 16px 0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Riwayat Pengumuman Terbit</h3>
                <?php if (empty($pengumuman_list)): ?>
                    <p class="empty-state">Belum ada pengumuman yang dikirim ke kelas ini.</p>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:16px;">
                        <?php foreach ($pengumuman_list as $p): ?>
                            <div style="padding:16px; border:1px solid var(--clr-border); border-radius:10px; background:#fff;">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                    <strong style="color:var(--clr-primary-dark); font-size:1.05rem;"><?= e($p['judul']) ?></strong>
                                    <a href="kursus_detail.php?id=<?= $kursus_id ?>&hapus_pengumuman=<?= $p['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus pengumuman ini?');">Hapus</a>
                                </div>
                                <span style="font-size:0.75rem; color:var(--clr-muted); display:block; margin-bottom:8px;">Dikirim pada: <?= format_tanggal($p['created_at']) ?></span>
                                <p style="margin:0; font-size:0.92rem; color:var(--clr-text); line-height:1.5;"><?= nl2br(e($p['konten'])) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Buat Pengumuman Baru -->
            <div class="detail-card">
                <h3 style="margin:0 0 12px 0; font-size:1.1rem; font-weight:700; color:var(--clr-primary-dark);">Terbitkan Pengumuman</h3>
                <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>">
                    <?= csrf_token_field() ?>
                    <input type="hidden" name="action" value="tambah_pengumuman">
                    <div class="form-group" style="margin-bottom:12px;">
                        <label style="font-size:0.78rem; font-weight:600;">Judul Pengumuman</label>
                        <input type="text" name="judul" placeholder="contoh: Perubahan Jam Kuliah Besok" required style="padding:8px 12px; font-size:0.88rem; border-radius:6px;">
                    </div>
                    <div class="form-group" style="margin-bottom:16px;">
                        <label style="font-size:0.78rem; font-weight:600;">Konten Pengumuman</label>
                        <textarea name="konten" rows="5" placeholder="Tulis isi pengumuman secara rinci..." required style="padding:8px 12px; font-size:0.88rem; border-radius:6px;"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block" style="border-radius:6px; font-weight:600; padding:10px;">Kirim Pengumuman &rarr;</button>
                </form>
            </div>
        </div>

    <!-- TAB: FORUM DISKUSI -->
    <?php elseif ($current_tab === 'forum'): ?>
        <div class="detail-card">
            <h3 style="margin:0 0 16px 0; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Forum Diskusi Kelas</h3>
            
            <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>" style="margin-bottom: 24px; background:#f8fafc; border:1px solid var(--clr-border); padding:16px; border-radius:12px;">
                <?= csrf_token_field() ?>
                <input type="hidden" name="action" value="tambah_komentar">
                <div class="form-group" style="margin-bottom: 12px;">
                    <label style="font-weight:600; font-size:0.85rem; margin-bottom:6px; display:block;">Mulai Diskusi Baru / Bagikan Pertanyaan</label>
                    <textarea name="komentar" rows="3" placeholder="Tulis pesan diskusi di sini..." required style="border-radius:8px; padding:10px; width:100%;"></textarea>
                </div>
                <div class="card-grid" style="grid-template-columns: 1fr 1fr auto; gap:12px; align-items:end;">
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="font-size:0.75rem; font-weight:600; display:block; margin-bottom:4px;">Kaitkan ke Materi (opsional)</label>
                        <select name="materi_id" style="border-radius:6px; padding:8px; width:100%;">
                            <option value="">-- Tanpa Materi --</option>
                            <?php foreach ($materi_list as $m): ?>
                                <option value="<?= $m['id'] ?>"><?= e($m['judul']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="margin-bottom:0;">
                        <label style="font-size:0.75rem; font-weight:600; display:block; margin-bottom:4px;">Kaitkan ke Tugas (opsional)</label>
                        <select name="tugas_id" style="border-radius:6px; padding:8px; width:100%;">
                            <option value="">-- Tanpa Tugas --</option>
                            <?php foreach ($tugas_list as $t): ?>
                                <option value="<?= $t['id'] ?>"><?= e($t['judul']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" style="padding: 9px 24px; border-radius:8px; font-weight:600; font-size:0.88rem; height:38px;">Kirim</button>
                </div>
            </form>

            <?php if (empty($diskusi_list)): ?>
                <p class="empty-state" style="text-align:center; color:var(--clr-muted); padding:10px 0;">Belum ada topik diskusi yang dimulai.</p>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:16px;">
                    <?php foreach ($diskusi_list as $d): ?>
                        <div class="discuss-item" style="border-bottom:1px solid var(--clr-border); padding-bottom:16px; margin-bottom:16px;">
                            <div style="display:flex; justify-content:space-between; align-items:start;">
                                <div style="display:flex; align-items:center; gap:10px;">
                                    <div class="discuss-avatar" style="width:34px; height:34px; border-radius:50%; background:var(--clr-primary-light); color:var(--clr-primary); display:flex; align-items:center; justify-content:center; font-weight:700; font-size:0.9rem;"><?= strtoupper(substr($d['user_nama'], 0, 1)) ?></div>
                                    <div>
                                        <strong><?= e($d['user_nama']) ?></strong>
                                        <span style="font-size: 0.65rem; background: <?= $d['user_role'] === 'instruktur' ? '#eff6ff' : '#f1f5f9' ?>; color: <?= $d['user_role'] === 'instruktur' ? '#1e40af' : '#475569' ?>; padding: 1px 6px; border-radius: 4px; font-weight: 600; margin-left: 4px;"><?= ucfirst(e($d['user_role'])) ?></span>
                                        <div class="muted" style="font-size:0.75rem; margin-top: 1px; color:var(--clr-muted);"><?= format_tanggal($d['created_at']) ?></div>
                                    </div>
                                </div>
                                <?php if ($d['materi_judul'] || $d['tugas_judul']): ?>
                                    <span class="muted" style="font-size:0.72rem; background:#f1f5f9; padding:2px 8px; border-radius:4px; font-weight:600;">
                                        Konteks: <?= e($d['materi_judul'] ?? $d['tugas_judul']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <p style="margin:8px 0 8px 44px; font-size:0.9rem; line-height: 1.5; color: var(--clr-text);"><?= e($d['komentar']) ?></p>

                            <details style="margin: 4px 0 8px 44px;">
                                <summary style="font-size:0.78rem; color:var(--clr-primary); cursor:pointer; font-weight:600;">Balas Komentar</summary>
                                <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>&tab=forum" style="margin-top:8px; display:flex; gap:8px;">
                                    <?= csrf_token_field() ?>
                                    <input type="hidden" name="action" value="tambah_komentar">
                                    <input type="hidden" name="parent_id" value="<?= $d['id'] ?>">
                                    <input type="text" name="komentar" placeholder="Tulis balasan Anda..." required style="padding:6px 12px; border-radius:6px; font-size:0.85rem; flex-grow:1; border:1px solid var(--clr-border);">
                                    <button type="submit" class="btn btn-primary btn-sm" style="border-radius:6px; padding:6px 14px; font-size:0.8rem;">Kirim</button>
                                </form>
                            </details>

                            <?php 
                            $replies_stmt = $pdo->prepare("SELECT d.*, u.nama as user_nama, u.role as user_role
                                FROM diskusi d JOIN users u ON d.user_id = u.id
                                WHERE d.parent_id = ? ORDER BY d.created_at ASC");
                            $replies_stmt->execute([$d['id']]);
                            $replies = $replies_stmt->fetchAll();
                            if (!empty($replies)):
                            ?>
                                <div style="margin-left: 44px; padding-left: 12px; border-left: 2px solid var(--clr-border); display:flex; flex-direction:column; gap:10px; margin-top:10px; background:#f8fafc; padding:10px 14px; border-radius:8px;">
                                    <?php foreach ($replies as $r): ?>
                                        <div>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <strong style="font-size:0.85rem;"><?= e($r['user_nama']) ?></strong>
                                                <span style="font-size: 0.6rem; background: <?= $r['user_role'] === 'instruktur' ? '#eff6ff' : '#f1f5f9' ?>; color: <?= $r['user_role'] === 'instruktur' ? '#1e40af' : '#475569' ?>; padding: 1px 4px; border-radius: 4px; font-weight: 600;"><?= ucfirst(e($r['user_role'])) ?></span>
                                                <span class="muted" style="font-size:0.7rem; color:var(--clr-muted);"><?= format_tanggal($r['created_at']) ?></span>
                                            </div>
                                            <p style="margin:4px 0 0 0; font-size:0.85rem; color: var(--clr-text); line-height: 1.4;"><?= e($r['komentar']) ?></p>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    <!-- TAB: PENGATURAN KELAS & BOBOT -->
    <?php elseif ($current_tab === 'pengaturan'): ?>
        <div class="card" style="max-width: 600px; margin: 0 auto; padding: 30px; border-radius:16px;">
            <div class="manage-title" style="margin-bottom: 20px;">
                <span style="font-size:1.3rem; font-weight:700; color: var(--clr-primary-dark);">Pengaturan &amp; Bobot Nilai</span>
            </div>
            
            <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>&tab=pengaturan" id="settings-form">
                <?= csrf_token_field() ?>
                <input type="hidden" name="action" value="update_settings">
            
                <div class="form-group" style="margin-bottom:16px;">
                    <label style="font-size:0.85rem; font-weight:600; display:block; margin-bottom:6px;">Semester / TA</label>
                    <input type="text" name="semester" value="<?= e($kursus['semester'] ?? '') ?>" placeholder="contoh: Ganjil 2026/2027" style="padding: 10px 14px; font-size: 0.9rem; border-radius: 8px; width: 100%;">
                </div>
                
                <div style="border-top: 1px solid var(--clr-border); margin: 20px 0; padding-top: 16px;">
                    <span style="font-size:0.9rem; font-weight:700; color:var(--clr-primary-dark); display:block; margin-bottom:12px;">📊 Bobot Nilai Akhir (Harus Berjumlah Tepat 100%)</span>
                    
                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:16px; margin-bottom:16px;">
                        <div class="form-group">
                            <label style="font-size:0.8rem; font-weight:600; color:var(--clr-muted)">Tugas (%)</label>
                            <input type="number" id="bobot_tugas" name="bobot_tugas" value="<?= (int)$kursus['bobot_tugas'] ?>" min="0" max="100" required style="padding: 10px; font-size: 0.9rem; border-radius: 8px; width: 100%;">
                        </div>
                        <div class="form-group">
                            <label style="font-size:0.8rem; font-weight:600; color:var(--clr-muted)">Kuis (%)</label>
                            <input type="number" id="bobot_kuis" name="bobot_kuis" value="<?= (int)$kursus['bobot_kuis'] ?>" min="0" max="100" required style="padding: 10px; font-size: 0.9rem; border-radius: 8px; width: 100%;">
                        </div>
                        <div class="form-group">
                            <label style="font-size:0.8rem; font-weight:600; color:var(--clr-muted)">Proyek (%)</label>
                            <input type="number" id="bobot_proyek" name="bobot_proyek" value="<?= (int)$kursus['bobot_proyek'] ?>" min="0" max="100" required style="padding: 10px; font-size: 0.9rem; border-radius: 8px; width: 100%;">
                        </div>
                        <div class="form-group">
                            <label style="font-size:0.8rem; font-weight:600; color:var(--clr-muted)">Min Lulus (Skor)</label>
                            <input type="number" name="nilai_kelulusan" value="<?= (int)($kursus['nilai_kelulusan'] ?? 70) ?>" min="0" max="100" required style="padding: 10px; font-size: 0.9rem; border-radius: 8px; width: 100%;">
                        </div>
                    </div>
                </div>
                
                <div id="validation-alert" style="display:none; padding: 12px; background: #ffebee; border: 1px solid #ffcdd2; color: #c62828; border-radius: 8px; margin-bottom: 16px; font-size:0.85rem; font-weight:600;">
                    ⚠️ Peringatan: Total bobot Tugas + Kuis + Proyek saat ini <span id="current-total">0</span>%. Harus tepat 100%!
                </div>
                
                <button type="submit" class="btn btn-primary btn-block" style="border-radius:8px; font-weight:600; padding:12px; font-size:0.92rem;">Simpan Pengaturan Kelas &rarr;</button>
            </form>
        </div>

        <script>
        document.getElementById('settings-form').addEventListener('submit', function(e) {
            var tugas = parseInt(document.getElementById('bobot_tugas').value) || 0;
            var kuis = parseInt(document.getElementById('bobot_kuis').value) || 0;
            var proyek = parseInt(document.getElementById('bobot_proyek').value) || 0;
            var total = tugas + kuis + proyek;

            if (total !== 100) {
                e.preventDefault();
                var alertBox = document.getElementById('validation-alert');
                document.getElementById('current-total').innerText = total;
                alertBox.style.display = 'block';
                alertBox.scrollIntoView({ behavior: 'smooth' });
            }
        });
        </script>
    <?php endif; ?>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
