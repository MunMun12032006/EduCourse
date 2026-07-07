<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('siswa');
$base_url = '../';
$uid = $_SESSION['user_id'];

$kursus_id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT k.*, u.nama AS instruktur_nama FROM kursus k
    JOIN users u ON k.instruktur_id = u.id WHERE k.id = ?");
$stmt->execute([$kursus_id]);
$kursus = $stmt->fetch();
if (!$kursus) {
    flash('error', 'Kursus tidak ditemukan.');
    redirect('kursus.php');
}

$is_instruktur_owner = ($_SESSION['user_role'] === 'instruktur' && (int)($kursus['instruktur_id'] ?? 0) === (int)$uid);

if (!$is_instruktur_owner) {
    $stmt = $pdo->prepare("SELECT id FROM enrollments WHERE kursus_id=? AND siswa_id=?");
    $stmt->execute([$kursus_id, $uid]);
    if (!$stmt->fetch()) {
        flash('error', 'Kamu belum terdaftar di kursus ini. Silakan daftar terlebih dahulu.');
        redirect('kursus.php');
    }
}

// Tandai materi selesai
if (isset($_GET['selesai'])) {
    $materi_id = (int) $_GET['selesai'];
    
    // Verifikasi prasyarat berurutan terlebih dahulu!
    // Ambil materi sebelum materi ini
    $stmt_prev = $pdo->prepare("SELECT id FROM materi WHERE kursus_id = ? AND urutan < (SELECT urutan FROM materi WHERE id = ?) ORDER BY urutan DESC, id DESC LIMIT 1");
    $stmt_prev->execute([$kursus_id, $materi_id]);
    $prev_materi = $stmt_prev->fetch();
    
    $allowed_complete = true;
    if ($prev_materi) {
        $stmt_check = $pdo->prepare("SELECT id FROM materi_selesai WHERE materi_id = ? AND siswa_id = ?");
        $stmt_check->execute([$prev_materi['id'], $uid]);
        if (!$stmt_check->fetch()) {
            $allowed_complete = false;
        }
    }
    
    if (!$allowed_complete) {
        flash('error', 'Materi ini terkunci. Anda harus menyelesaikan materi sebelumnya.');
    } else {
        $cek = $pdo->prepare("SELECT id FROM materi WHERE id=? AND kursus_id=?");
        $cek->execute([$materi_id, $kursus_id]);
        if ($cek->fetch()) {
            $stmt = $pdo->prepare("INSERT IGNORE INTO materi_selesai (materi_id, siswa_id) VALUES (?, ?)");
            $stmt->execute([$materi_id, $uid]);
            flash('success', 'Materi ditandai selesai.');
        }
    }
    redirect("kursus_detail.php?id=$kursus_id");
}

// Handler POST dengan CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $action = $_POST['action'] ?? '';

    // Kumpulkan tugas
    if ($action === 'kumpul_tugas') {
        $tugas_id = (int) $_POST['tugas_id'];
        $jawaban = trim($_POST['jawaban'] ?? '');
        
        $cek = $pdo->prepare("SELECT id, judul, deadline FROM tugas WHERE id=? AND kursus_id=?");
        $cek->execute([$tugas_id, $kursus_id]);
        $tugas_info = $cek->fetch();
        
        if ($tugas_info) {
            // Cek jika batas tenggat waktu tugas telah lewat
            if (!empty($tugas_info['deadline']) && strtotime($tugas_info['deadline']) < time()) {
                flash('error', 'Batas waktu pengumpulan tugas ini telah terlewati. Anda tidak dapat mengubah atau mengumpulkan tugas lagi.');
                redirect("kursus_detail.php?id=$kursus_id&task_id=$tugas_id");
            }
            $file_path = null;
            // Handle file upload
            if (isset($_FILES['submisi_file']) && $_FILES['submisi_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = __DIR__ . '/../uploads/submisi/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                $file_name = time() . '_' . basename($_FILES['submisi_file']['name']);
                $target_path = $upload_dir . $file_name;
                $allowed_exts = ['pdf', 'zip', 'rar', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'txt'];
                $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed_exts)) {
                    if (move_uploaded_file($_FILES['submisi_file']['tmp_name'], $target_path)) {
                        $file_path = 'uploads/submisi/' . $file_name;
                    }
                }
            }
            
            // Ambil file path lama jika tidak upload file baru
            $stmt_old = $pdo->prepare("SELECT file_path FROM submisi_tugas WHERE tugas_id = ? AND siswa_id = ?");
            $stmt_old->execute([$tugas_id, $uid]);
            $old_sub = $stmt_old->fetch();
            if ($file_path === null && $old_sub) {
                $file_path = $old_sub['file_path'];
            }

            $stmt = $pdo->prepare("INSERT INTO submisi_tugas (tugas_id, siswa_id, jawaban, file_path) VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE jawaban = VALUES(jawaban), file_path = VALUES(file_path), submitted_at = NOW(), nilai = NULL, feedback = NULL, dinilai_at = NULL");
            $stmt->execute([$tugas_id, $uid, $jawaban, $file_path]);
            
            // Beri notifikasi ke instruktur
            buat_notifikasi($pdo, $kursus['instruktur_id'], "Siswa " . $_SESSION['user_nama'] . " mengumpulkan tugas: " . $tugas_info['judul'], "instruktur/submisi.php?tugas_id=" . $tugas_id);

            flash('success', 'Tugas berhasil dikumpulkan.');
        } else {
            flash('error', 'Tugas tidak valid.');
        }
        redirect("kursus_detail.php?id=$kursus_id&task_id=$tugas_id");
    }

    // Diskusi / Komentar Forum
    if ($action === 'tambah_komentar') {
        $komentar = trim($_POST['komentar'] ?? '');
        $materi_id = !empty($_POST['materi_id']) ? (int) $_POST['materi_id'] : null;
        $tugas_id = !empty($_POST['tugas_id']) ? (int) $_POST['tugas_id'] : null;
        $parent_id = !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null;

        if ($komentar !== '') {
            $stmt = $pdo->prepare("INSERT INTO diskusi (kursus_id, materi_id, tugas_id, user_id, parent_id, komentar) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$kursus_id, $materi_id, $tugas_id, $uid, $parent_id, $komentar]);
            
            // Notifikasi ke instruktur
            buat_notifikasi($pdo, $kursus['instruktur_id'], "Ada komentar diskusi baru dari " . $_SESSION['user_nama'] . " di kursus " . $kursus['judul'], "siswa/kursus_detail.php?id=" . $kursus_id);
            
            // Jika ini balasan, beri notifikasi ke penulis komentar utama
            if ($parent_id) {
                $stmt_parent = $pdo->prepare("SELECT user_id FROM diskusi WHERE id = ?");
                $stmt_parent->execute([$parent_id]);
                $p_uid = $stmt_parent->fetch()['user_id'] ?? 0;
                if ($p_uid && $p_uid != $uid) {
                    buat_notifikasi($pdo, $p_uid, $_SESSION['user_nama'] . " membalas komentar Anda di " . $kursus['judul'], "siswa/kursus_detail.php?id=" . $kursus_id);
                }
            }

            flash('success', 'Komentar ditambahkan ke forum.');
        } else {
            flash('error', 'Komentar tidak boleh kosong.');
        }
        redirect("kursus_detail.php?id=$kursus_id");
    }

    // Presensi Sesi Live
    if ($action === 'presensi') {
        $sesi_id = (int) $_POST['sesi_id'];
        $status = trim($_POST['status'] ?? 'Hadir');
        $keterangan = trim($_POST['keterangan'] ?? '');
        
        // Cek keaktifan sesi
        $stmt_sesi = $pdo->prepare("SELECT * FROM presensi_sesi WHERE id = ? AND kursus_id = ? AND tanggal = CURDATE()");
        $stmt_sesi->execute([$sesi_id, $kursus_id]);
        $sesi = $stmt_sesi->fetch();
        
        if ($sesi) {
            $now_time = date('H:i:s');
            if ($now_time >= $sesi['waktu_mulai'] && $now_time <= $sesi['waktu_selesai']) {
                $stmt = $pdo->prepare("INSERT IGNORE INTO presensi_siswa (sesi_id, siswa_id, status, keterangan, waktu_hadir) VALUES (?, ?, ?, ?, NOW())");
                $stmt->execute([$sesi_id, $uid, $status, $keterangan]);
                flash('success', 'Kehadiran Anda berhasil dicatat.');
            } else {
                flash('error', 'Waktu presensi untuk sesi ini telah berakhir atau belum dimulai.');
            }
        } else {
            flash('error', 'Sesi presensi tidak ditemukan.');
        }
        redirect("kursus_detail.php?id=$kursus_id");
    }
}

$materi_list = $pdo->prepare("SELECT m.*,
    (SELECT COUNT(*) FROM materi_selesai ms WHERE ms.materi_id = m.id AND ms.siswa_id = ?) AS selesai
    FROM materi m WHERE m.kursus_id = ? ORDER BY m.urutan ASC, m.id ASC");
$materi_list->execute([$uid, $kursus_id]);
$materi_list = $materi_list->fetchAll();
$total_materi = count($materi_list);
$materi_selesai_count = count(array_filter($materi_list, function($m) { return $m['selesai'] > 0; }));

$tugas_list = $pdo->prepare("SELECT t.*, s.jawaban AS jawaban_saya, s.file_path as file_jawaban, s.nilai, s.feedback, s.submitted_at
    FROM tugas t LEFT JOIN submisi_tugas s ON s.tugas_id = t.id AND s.siswa_id = ?
    WHERE t.kursus_id = ? ORDER BY t.created_at DESC");
$tugas_list->execute([$uid, $kursus_id]);
$tugas_list = $tugas_list->fetchAll();
// 2. Fetch Kuis
$kuis_list = $pdo->prepare("SELECT k.*, ks.nilai, ks.submitted_at 
    FROM kuis k LEFT JOIN kuis_submisi ks ON ks.kuis_id = k.id AND ks.siswa_id = ? 
    WHERE k.kursus_id = ? ORDER BY k.created_at DESC");
$kuis_list->execute([$uid, $kursus_id]);
$kuis_list = $kuis_list->fetchAll();

// 3. Fetch Sesi Presensi Aktif Hari Ini
$presensi_list = $pdo->prepare("SELECT ps.*, 
    (SELECT COUNT(*) FROM presensi_siswa psi WHERE psi.sesi_id = ps.id AND psi.siswa_id = ?) as sudah_hadir
    FROM presensi_sesi ps WHERE ps.kursus_id = ? AND ps.tanggal = CURDATE() ORDER BY ps.waktu_mulai ASC");
$presensi_list->execute([$uid, $kursus_id]);
$presensi_list = $presensi_list->fetchAll();

$progress = hitung_progress($pdo, $uid, $kursus_id);

// --- TUGAS STATS COUNTERS ---
$tugas_belum_dikumpul = 0;
$tugas_menunggu_penilaian = 0;
$tugas_sudah_dinilai = 0;
foreach ($tugas_list as $t) {
    $has_sub = !empty($t['jawaban_saya']) || !empty($t['file_jawaban']);
    $is_grd = $t['nilai'] !== null;
    if ($is_grd) {
        $tugas_sudah_dinilai++;
    } elseif ($has_sub) {
        $tugas_menunggu_penilaian++;
    } else {
        $tugas_belum_dikumpul++;
    }
}

// --- UPCOMING DEADLINES ---
$upcoming_deadlines = [];
foreach ($tugas_list as $t) {
    if (!empty($t['deadline']) && strtotime($t['deadline']) > time()) {
        $has_sub = !empty($t['jawaban_saya']) || !empty($t['file_jawaban']);
        if (!$has_sub) {
            $upcoming_deadlines[] = [
                'tipe' => 'Tugas',
                'judul' => $t['judul'],
                'deadline' => $t['deadline'],
                'url' => "?id=$kursus_id&tab=tugas&task_id=" . $t['id']
            ];
        }
    }
}
foreach ($kuis_list as $k) {
    if (!empty($k['deadline']) && strtotime($k['deadline']) > time()) {
        $has_sub = ($k['nilai'] !== null);
        if (!$has_sub) {
            $upcoming_deadlines[] = [
                'tipe' => 'Kuis',
                'judul' => $k['judul'],
                'deadline' => $k['deadline'],
                'url' => "kuis.php?id=" . $k['id']
            ];
        }
    }
}
usort($upcoming_deadlines, function($a, $b) {
    return strtotime($a['deadline']) <=> strtotime($b['deadline']);
});
$upcoming_deadlines = array_slice($upcoming_deadlines, 0, 3);

// --- FETCH ALL ATTENDANCE LOGS ---
$rekap_presensi = $pdo->prepare("SELECT ps.*, m.judul AS materi_judul, p.status, p.keterangan, p.waktu_hadir
    FROM presensi_sesi ps
    LEFT JOIN materi m ON ps.materi_id = m.id
    LEFT JOIN presensi_siswa p ON p.sesi_id = ps.id AND p.siswa_id = ?
    WHERE ps.kursus_id = ?
    ORDER BY ps.tanggal DESC, ps.waktu_mulai DESC");
$rekap_presensi->execute([$uid, $kursus_id]);
$rekap_presensi = $rekap_presensi->fetchAll();

// --- HELPER FUNCTION FILE CLEANING ---
function get_file_details($filepath) {
    if (empty($filepath)) return null;
    $basename = basename($filepath);
    $clean_name = preg_replace('/^\d{10}_/', '', $basename);
    $ext = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
    
    switch ($ext) {
        case 'pdf':
            $icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#ef4444; flex-shrink:0;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>';
            break;
        case 'zip':
        case 'rar':
        case 'tar':
        case '7z':
            $icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#d97706; flex-shrink:0;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="8"></line></svg>';
            break;
        case 'doc':
        case 'docx':
            $icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#2563eb; flex-shrink:0;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>';
            break;
        case 'mp4':
        case 'webm':
        case 'ogg':
        case 'mov':
            $icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#10b981; flex-shrink:0;"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>';
            break;
        default:
            $icon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#64748b; flex-shrink:0;"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path></svg>';
    }
    
    return [
        'name' => $clean_name,
        'ext' => $ext,
        'icon' => $icon,
        'is_video' => in_array($ext, ['mp4', 'webm', 'ogg', 'mov'])
    ];
}

// 1. Fetch Pengumuman (Disabled per request)
$pengumuman_list = [];



// 4. Fetch Diskusi Utama (parent_id IS NULL)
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

// 5. Cek Sertifikat Kelulusan
$sertifikat_tersedia = false;
$sertifikat_code = "";
$nilai_akhir = hitung_nilai_akhir($pdo, $uid, $kursus_id);
$nilai_kelulusan = 70; // default 70
$stmt_lulus = $pdo->prepare("SELECT nilai_kelulusan FROM kursus WHERE id = ?");
$stmt_lulus->execute([$kursus_id]);
$k_lulus = $stmt_lulus->fetch();
if ($k_lulus) {
    $nilai_kelulusan = (int) $k_lulus['nilai_kelulusan'];
}

if (apakah_tugas_selesai($pdo, $uid, $kursus_id) && $nilai_akhir !== null && $nilai_akhir >= $nilai_kelulusan) {
    // Check if exists
    $stmt_cert = $pdo->prepare("SELECT kode_sertifikat FROM sertifikat WHERE kursus_id = ? AND siswa_id = ?");
    $stmt_cert->execute([$kursus_id, $uid]);
    $cert = $stmt_cert->fetch();
    
    if ($cert) {
        $sertifikat_tersedia = true;
        $sertifikat_code = $cert['kode_sertifikat'];
    } else {
        // Generate new
        $sertifikat_code = "CERT-" . $kursus_id . "-" . $uid . "-" . strtoupper(substr(uniqid(), 8));
        $stmt_gen = $pdo->prepare("INSERT IGNORE INTO sertifikat (kursus_id, siswa_id, kode_sertifikat) VALUES (?, ?, ?)");
        $stmt_gen->execute([$kursus_id, $uid, $sertifikat_code]);
        $sertifikat_tersedia = true;
    }
}

// Determine course difficulty level dynamically
$tingkat = 'Menengah';
$judul_lower = strtolower($kursus['judul']);
if (strpos($judul_lower, 'dasar') !== false || strpos($judul_lower, 'pemula') !== false || strpos($judul_lower, 'dasar-dasar') !== false) {
    $tingkat = 'Pemula';
} elseif (strpos($judul_lower, 'lanjut') !== false || strpos($judul_lower, 'mahir') !== false || strpos($judul_lower, 'advanced') !== false) {
    $tingkat = 'Mahir';
}

// Determine course category dynamically
$kategori = 'Umum';
if (strpos($judul_lower, 'php') !== false || strpos($judul_lower, 'html') !== false || strpos($judul_lower, 'css') !== false || strpos($judul_lower, 'python') !== false || strpos($judul_lower, 'pemrograman') !== false || strpos($judul_lower, 'data science') !== false || strpos($judul_lower, 'ui/ux') !== false || strpos($judul_lower, 'web') !== false) {
    $kategori = 'Pemrograman';
} elseif (strpos($judul_lower, 'inggris') !== false || strpos($judul_lower, 'english') !== false) {
    $kategori = 'Bahasa';
} elseif (strpos($judul_lower, 'marketing') !== false || strpos($judul_lower, 'bisnis') !== false || strpos($judul_lower, 'proyek') !== false || strpos($judul_lower, 'agile') !== false || strpos($judul_lower, 'scrum') !== false) {
    $kategori = 'Bisnis & Manajemen';
}

// Find the first active (incomplete and unlocked) material
$active_incomplete_materi = null;
$prev_done = true;
foreach ($materi_list as $m) {
    $locked = !$prev_done;
    if (!$m['selesai'] && !$locked) {
        $active_incomplete_materi = $m;
        break;
    }
    $prev_done = ($m['selesai'] > 0);
}

$page_title = $kursus['judul'];
include __DIR__ . '/../includes/header.php';
?>

<style>
/* Reset fixed heights from global styles */
.detail-card {
    height: auto !important;
    background: var(--clr-card);
    border-radius: 16px;
    box-shadow: var(--shadow);
    padding: 28px !important;
    margin-bottom: 24px;
    border: 1px solid var(--clr-border);
}

/* Accordion Webkit Marker Reset & Visuals */
details.materi-accordion summary::-webkit-details-marker {
    display: none;
}
details.materi-accordion[open] .accordion-arrow {
    transform: rotate(180deg);
}
details.materi-accordion:hover {
    border-color: var(--clr-primary) !important;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
}

/* Grids and Columns Layout */
.course-header-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 30px;
    gap: 30px;
}
.course-header-left {
    flex-grow: 1;
}
.course-header-right {
    width: 380px;
    flex-shrink: 0;
}
.detail-grid-mid {
    display: grid;
    grid-template-columns: 1.6fr 1fr;
    gap: 28px;
    margin-bottom: 28px;
    align-items: start;
}
.detail-grid-bottom {
    display: grid;
    grid-template-columns: 1fr 1.3fr;
    gap: 28px;
    margin-bottom: 28px;
    align-items: start;
}

@media (max-width: 992px) {
    .course-header-row {
        flex-direction: column;
        gap: 20px;
    }
    .course-header-right {
        width: 100%;
    }
    .detail-grid-mid, .detail-grid-bottom {
        grid-template-columns: 1fr;
        gap: 20px;
    }
}

/* Materi List Styling */
.materi-list-container {
    display: flex;
    flex-direction: column;
    gap: 14px;
    margin-top: 20px;
}
.materi-item-row {
    display: flex;
    align-items: flex-start;
    padding: 18px 20px;
    background: #ffffff;
    border: 1px solid var(--clr-border);
    border-radius: 12px;
    transition: all 0.2s ease;
    gap: 16px;
}
.materi-item-row.active {
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(15, 30, 54, 0.03);
}
.materi-item-row.locked {
    background: #f8fafc;
    opacity: 0.75;
}
.materi-icon-wrapper {
    width: 38px;
    height: 38px;
    border-radius: 8px;
    background: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--clr-muted);
    flex-shrink: 0;
    margin-top: 2px;
}
.materi-content-area {
    flex-grow: 1;
}
.materi-title-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}
.materi-title-text {
    font-weight: 600;
    font-size: 1rem;
    color: var(--clr-text);
    margin: 0;
}
.materi-desc-text {
    font-size: 0.9rem;
    color: var(--clr-muted);
    margin-top: 6px;
    line-height: 1.5;
}
.materi-badge-locked {
    background: #fffbeb;
    color: #d97706;
    font-size: 0.75rem;
    font-weight: 600;
    padding: 3px 8px;
    border-radius: 4px;
}
.materi-status-text-red {
    color: var(--clr-danger);
    font-size: 0.82rem;
    margin-left: 10px;
    font-weight: 500;
}
.materi-status-area {
    flex-shrink: 0;
    align-self: center;
}
.circle-check {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: #e6f4ea;
    color: #137333;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.85rem;
    border: 1px solid #c2e7cd;
}

/* Tugas List Styling */
.tugas-list-container {
    display: flex;
    flex-direction: column;
    gap: 14px;
    margin-top: 20px;
}
.tugas-item-card {
    background: #ffffff;
    border: 1px solid var(--clr-border);
    border-radius: 12px;
    padding: 18px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    position: relative;
    overflow: hidden;
    border-left: 4px solid var(--clr-border);
}
.tugas-item-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(15, 30, 54, 0.05);
    border-color: var(--clr-primary);
}
.tugas-item-card.completed {
    border-left-color: var(--clr-success);
}
.tugas-item-card.pending {
    border-left-color: #d97706; /* orange */
}
.tugas-item-card.new {
    border-left-color: var(--clr-danger); /* crimson */
}
.tugas-header-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.tugas-title {
    font-weight: 600;
    font-size: 0.98rem;
    color: var(--clr-text);
    margin: 0;
}
.tugas-badge-category {
    background: #f1f5f9;
    color: var(--clr-muted);
    font-size: 0.72rem;
    font-weight: 600;
    padding: 2px 6px;
    border-radius: 4px;
}
.tugas-deadline {
    font-size: 0.85rem;
    color: var(--clr-muted);
    margin: 0;
}
.tugas-footer-row {
    display: flex;
    justify-content: flex-end;
    margin-top: 4px;
}
.tugas-badge-status {
    font-size: 0.78rem;
    padding: 3px 8px;
    border-radius: 4px;
    font-weight: 600;
}
.tugas-badge-status.belum-kumpul {
    background: #fff8e1;
    color: #b78103;
}
.tugas-badge-status.menunggu {
    background: #e3f2fd;
    color: #0d47a1;
}
.tugas-badge-status.selesai {
    background: #e8f5e9;
    color: #1b5e20;
}

/* Modal Overlay Styles */
.task-modal {
    position: fixed;
    z-index: 2000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(15, 30, 54, 0.4);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    opacity: 0;
    transition: opacity 0.25s ease;
    pointer-events: none;
}
.task-modal.active {
    opacity: 1;
    pointer-events: auto;
}
.task-modal-content {
    background-color: #ffffff;
    padding: 32px;
    border-radius: 16px;
    width: 100%;
    max-width: 620px;
    box-shadow: 0 20px 50px rgba(15, 30, 54, 0.15);
    position: relative;
    transform: scale(0.95);
    transition: transform 0.25s ease;
    max-height: 90vh;
    overflow-y: auto;
}
.task-modal.active .task-modal-content {
    transform: scale(1);
}
.close-modal {
    position: absolute;
    top: 18px;
    right: 22px;
    font-size: 28px;
    font-weight: bold;
    color: var(--clr-muted);
    cursor: pointer;
    transition: color 0.2s;
    line-height: 1;
}
.close-modal:hover {
    color: var(--clr-primary-dark);
}

/* Ringkasan & Instruktur Panel */
.ringkasan-container {
    display: grid;
    grid-template-columns: 1.1fr 0.9fr;
    gap: 40px;
    margin-top: 15px;
}
@media (max-width: 768px) {
    .ringkasan-container {
        grid-template-columns: 1fr;
        gap: 25px;
    }
}
.instruktur-profile {
    display: flex;
    align-items: flex-start;
    gap: 18px;
}
.instruktur-avatar {
    width: 54px;
    height: 54px;
    border-radius: 50%;
    background: #f1f5f9;
    color: var(--clr-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1.4rem;
    border: 1px solid var(--clr-border);
    flex-shrink: 0;
}
.instruktur-info {
    flex-grow: 1;
}
.instruktur-name {
    font-weight: 600;
    font-size: 1.05rem;
    color: var(--clr-text);
    margin: 0;
}
.instruktur-role {
    font-size: 0.85rem;
    color: var(--clr-muted);
    margin-top: 1px;
}
.instruktur-bio {
    font-size: 0.9rem;
    color: var(--clr-muted);
    margin-top: 10px;
    line-height: 1.5;
}
.kursus-info-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.kursus-info-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px dashed var(--clr-border);
}
.kursus-info-item:last-child {
    border-bottom: none;
}
.kursus-info-label {
    font-size: 0.9rem;
    color: var(--clr-muted);
    display: flex;
    align-items: center;
    gap: 10px;
}
.kursus-info-value {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--clr-text);
}
</style>

<!-- COURSE HEADER SECTION -->
<div class="course-header-row" style="margin-top: 50px;">
    <div class="course-header-left">
        <a href="kursus.php" class="btn btn-outline btn-sm" style="margin-bottom: 18px; background: #ffffff; border: 1px solid var(--clr-border); border-radius: 8px;">&larr; Kembali</a>
        <h1 style="margin: 0; font-size: 2.1rem; font-weight: 700; color: var(--clr-primary-dark);"><?= e($kursus['judul']) ?></h1>
        <p class="page-subtitle" style="margin: 6px 0 0 0; font-size: 1rem; color: var(--clr-muted);">Instruktur: <?= e($kursus['instruktur_nama']) ?></p>
    </div>
</div>

<!-- SPECIAL NOTIFICATION CARDS (Graduation, Announcements, Sessions) -->
<?php if ($sertifikat_tersedia): ?>
    <div class="detail-card" style="border: 2px solid var(--clr-success); background: #f0fdf4; margin-bottom: 24px;">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
            <div>
                <h3 style="margin:0 0 4px 0; color:var(--clr-success); font-size: 1.25rem; font-weight:700;">Selamat! Anda Lulus Kursus Ini</h3>
                <p style="margin:0; font-size:0.9rem; color:var(--clr-muted);">Nilai akhir Anda: <strong><?= $nilai_akhir ?></strong> (Kriteria kelulusan: >= <?= $nilai_kelulusan ?>). Tautan sertifikat resmi Anda sudah terbit.</p>
            </div>
            <a href="sertifikat.php?kursus_id=<?= $kursus_id ?>" class="btn btn-primary" target="_blank">Lihat &amp; Cetak Sertifikat</a>
        </div>
    </div>
<?php endif; ?>

<!-- Tab Navigation Bar -->
<div style="display: flex; gap: 8px; border-bottom: 2px solid #e2e8f0; margin: 28px 0 24px; padding-bottom: 0; overflow-x: auto; white-space: nowrap; scrollbar-width: none;">
    <?php 
    $tabs = [
        'ringkasan' => 'Ringkasan',
        'materi' => 'Materi',
        'tugas' => 'Tugas & Proyek',
        'kuis' => 'Kuis',
        'presensi' => 'Presensi',
        'forum' => 'Forum Diskusi'
    ];
    $current_tab = trim($_GET['tab'] ?? 'ringkasan');
    if (!array_key_exists($current_tab, $tabs)) {
        $current_tab = 'ringkasan';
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

<!-- ===== TAB CONTENT ===== -->
<?php if ($current_tab === 'ringkasan'): ?>
    <div class="detail-grid-mid">
        <!-- Kolom Kiri: Info & Instruktur -->
        <div>
            <!-- Tentang Kursus -->
            <div class="detail-card">
                <h3 style="margin-top:0; margin-bottom:16px; font-size:1.25rem; font-weight:700; color:var(--clr-primary-dark);">Tentang Mata Kuliah</h3>
                <p style="font-size:0.95rem; color:var(--clr-text); line-height:1.6; margin-bottom:20px;"><?= e($kursus['deskripsi'] ?? 'Belum ada deskripsi untuk kursus ini.') ?></p>
                
                <h4 style="margin: 0 0 14px 0; font-size: 1rem; color: var(--clr-primary-dark); font-weight: 600;">Informasi Kelas</h4>
                <div class="kursus-info-list">
                    <div class="kursus-info-item">
                        <div class="kursus-info-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--clr-muted);"><path d="M2 20h20M5 17h3M9 13h3M13 9h3M17 5h3"></path></svg>
                            <span>Tingkat Kesulitan</span>
                        </div>
                        <div class="kursus-info-value"><?= $tingkat ?></div>
                    </div>
                    <div class="kursus-info-item">
                        <div class="kursus-info-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--clr-muted);"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
                            <span>Kategori</span>
                        </div>
                        <div class="kursus-info-value"><?= $kategori ?></div>
                    </div>
                    <div class="kursus-info-item">
                        <div class="kursus-info-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-muted);"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            <span>Kode Mata Kuliah</span>
                        </div>
                        <div class="kursus-info-value"><?= e($kursus['kode_matkul'] ?? '—') ?></div>
                    </div>
                    <div class="kursus-info-item">
                        <div class="kursus-info-label">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-muted);"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            <span>Semester</span>
                        </div>
                        <div class="kursus-info-value"><?= e($kursus['semester'] ?? '—') ?></div>
                    </div>
                </div>
            </div>

            <!-- Profil Instruktur -->
            <div class="detail-card">
                <h3 style="margin-top:0; margin-bottom:16px; font-size:1.2rem; font-weight:700; color:var(--clr-primary-dark);">Pengajar</h3>
                <div class="instruktur-profile" style="display:flex; align-items:center; gap:16px;">
                    <div class="instruktur-avatar" style="width:48px; height:48px; border-radius:50%; background:#eff6ff; color:var(--clr-primary); font-weight:800; display:flex; align-items:center; justify-content:center; font-size:1.15rem; border:1px solid #dbeafe;">
                        <?= strtoupper(substr($kursus['instruktur_nama'] ?? 'I', 0, 1)) ?>
                    </div>
                    <div class="instruktur-info">
                        <h4 class="instruktur-name" style="margin:0; font-size:1.05rem; font-weight:700; color:var(--clr-primary-dark);"><?= e($kursus['instruktur_nama']) ?></h4>
                        <div class="instruktur-role" style="font-size:0.8rem; color:var(--clr-muted); font-weight:600; margin-top:2px;">Dosen Pengampu</div>
                    </div>
                </div>
                <p style="font-size:0.88rem; color:var(--clr-muted); margin-top:12px; line-height:1.5;">Pengajar berpengalaman di bidang pengembangan web dan pemrograman kursus "<?= e($kursus['judul']) ?>".</p>
            </div>
        </div>

        <!-- Kolom Kanan: Stats & Deadlines -->
        <div>
            <!-- Progress Belajar -->
            <div class="detail-card">
                <strong style="font-size: 1.05rem; display: block; margin-bottom: 10px; color: var(--clr-primary-dark);">Progress Belajar</strong>
                <div class="progress-track" style="margin-top:8px; height: 8px;"><div class="progress-fill" style="width:<?= $progress ?>%;"></div></div>
                <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 12px;">
                    <div class="progress-label" style="margin: 0; font-size: 0.85rem; color: var(--clr-muted); font-weight: 500;">
                        <?= $progress ?>% materi selesai &middot; <?= $materi_selesai_count ?>/<?= $total_materi ?>
                    </div>
                </div>
            </div>

            <!-- Nilai Akhir / Sementara -->
            <div class="detail-card" style="text-align: center; padding: 22px !important;">
                <strong style="font-size: 0.95rem; display: block; margin-bottom: 8px; color: var(--clr-muted); font-weight:600; text-transform:uppercase;">Nilai Akhir Sementara</strong>
                <div style="font-size: 2.2rem; font-weight: 800; color: var(--clr-primary-dark); margin-bottom: 6px;">
                    <?= $nilai_akhir !== null ? $nilai_akhir . ' <span style="font-size:1.1rem; font-weight:600; color:var(--clr-muted);">/ 100</span>' : '<span style="font-size:1.5rem; color:var(--clr-muted); font-weight:600;">Belum Dinilai</span>' ?>
                </div>
                <span class="badge" style="background:#eff6ff; color:var(--clr-primary); border:1px solid #bfdbfe; font-size:0.75rem; font-weight:700; padding:3px 10px; border-radius:999px;">Kelulusan &ge; <?= $nilai_kelulusan ?></span>
            </div>

            <!-- Statistik Tugas -->
            <div class="detail-card">
                <strong style="font-size: 1.05rem; display: block; margin-bottom: 12px; color: var(--clr-primary-dark);">Statistik Tugas &amp; Proyek</strong>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <div style="display:flex; justify-content:space-between; font-size:0.88rem;">
                        <span style="color:var(--clr-muted); font-weight:500;">Belum Dikumpulkan</span>
                        <span style="font-weight:700; color:#64748b; background:#f1f5f9; padding:2px 8px; border-radius:6px;"><?= $tugas_belum_dikumpul ?></span>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:0.88rem;">
                        <span style="color:var(--clr-muted); font-weight:500;">Menunggu Penilaian</span>
                        <span style="font-weight:700; color:#b45309; background:#fff8e1; padding:2px 8px; border-radius:6px;"><?= $tugas_menunggu_penilaian ?></span>
                    </div>
                    <div style="display:flex; justify-content:space-between; font-size:0.88rem;">
                        <span style="color:var(--clr-muted); font-weight:500;">Sudah Dinilai</span>
                        <span style="font-weight:700; color:#166534; background:#f0fdf4; padding:2px 8px; border-radius:6px;"><?= $tugas_sudah_dinilai ?></span>
                    </div>
                </div>
            </div>

            <!-- Deadline Terdekat -->
            <div class="detail-card">
                <strong style="font-size: 1.05rem; display: block; margin-bottom: 12px; color: var(--clr-primary-dark);">Deadline Terdekat</strong>
                <?php if (empty($upcoming_deadlines)): ?>
                    <p style="font-size: 0.85rem; color: var(--clr-muted); margin: 0; text-align: center;">Tidak ada tugas/kuis dalam waktu dekat.</p>
                <?php else: ?>
                    <div style="display:flex; flex-direction:column; gap:12px;">
                        <?php foreach ($upcoming_deadlines as $ud): ?>
                            <a href="<?= $ud['url'] ?>" style="text-decoration:none; display:block; padding:10px 12px; border:1px solid var(--clr-border); border-radius:8px; background:#fff; transition:border-color 0.15s;" onmouseover="this.style.borderColor='var(--clr-primary)'" onmouseout="this.style.borderColor='var(--clr-border)'">
                                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                    <span style="font-size:0.7rem; font-weight:700; background:#fef2f2; color:#b91c1c; padding:1px 6px; border-radius:4px;"><?= $ud['tipe'] ?></span>
                                    <span style="font-size:0.75rem; color:var(--clr-muted); font-weight:500;"><?= date('d M, H:i', strtotime($ud['deadline'])) ?></span>
                                </div>
                                <strong style="font-size:0.85rem; color:var(--clr-primary-dark); display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($ud['judul']) ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php elseif ($current_tab === 'materi'): ?>
    <div class="detail-card">
        <h2 class="mt-0" style="margin-bottom: 8px; font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Materi Perkuliahan</h2>
        <p class="muted" style="margin: 0 0 20px 0; font-size: 0.9rem; color: var(--clr-muted);">Pelajari materi perkuliahan secara berurutan untuk memahami konsep dengan baik.</p>
        
        <?php if (empty($materi_list)): ?>
            <p class="empty-state" style="text-align: center; color: var(--clr-muted); font-size: 0.95rem; padding: 20px 0;">Instruktur belum menambahkan materi.</p>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:12px;">
                <?php 
                $prev_done = true;
                $first_active_found = false;
                foreach ($materi_list as $idx => $m): 
                    $locked = !$prev_done;
                    
                    // Logika auto-expand accordion:
                    // 1. Jika terkunci -> collapse
                    // 2. Jika sudah selesai -> collapse
                    // 3. Jika belum selesai dan tidak terkunci, dan merupakan materi aktif pertama -> expand
                    $is_expanded = false;
                    if (!$locked && !$m['selesai'] && !$first_active_found) {
                        $is_expanded = true;
                        $first_active_found = true;
                    }
                ?>
                <details class="materi-accordion" style="background:#fff; border: 1px solid var(--clr-border); border-radius: 12px; overflow:hidden;" <?= $is_expanded ? 'open' : '' ?>>
                    <summary style="display:flex; justify-content:space-between; align-items:center; padding: 16px 20px; font-weight: 700; cursor:pointer; list-style:none; color: var(--clr-primary-dark); font-size: 0.95rem; outline: none; user-select: none;">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <span style="width: 24px; height: 24px; border-radius: 50%; background: #eff6ff; color: var(--clr-primary); font-size: 0.8rem; font-weight: 700; display:flex; align-items:center; justify-content:center;"><?= $m['urutan'] ?></span>
                            <span><?= e($m['judul']) ?></span>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <?php if ($locked): ?>
                                <span style="color:#ef4444; font-size:0.72rem; background:#fee2e2; border:1px solid #fecaca; border-radius:6px; padding:2px 8px; font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg> Terkunci
                                </span>
                            <?php elseif ($m['selesai']): ?>
                                <span style="color:#15803d; font-size:0.72rem; background:#dcfce7; border:1px solid #bbf7d0; border-radius:6px; padding:2px 8px; font-weight:700; display:inline-flex; align-items:center; gap:4px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" style="flex-shrink:0;"><polyline points="20 6 9 17 4 12"></polyline></svg> Selesai
                                </span>
                            <?php else: ?>
                                <span style="color:var(--clr-primary); font-size:0.72rem; background:#eff6ff; border:1px solid #bfdbfe; border-radius:6px; padding:2px 8px; font-weight:700;">Aktif Belajar</span>
                            <?php endif; ?>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="transition: transform 0.2s; color: var(--clr-muted);" class="accordion-arrow"><polyline points="6 9 12 15 18 9"></polyline></svg>
                        </div>
                    </summary>
                    
                    <div style="padding: 20px 24px; border-top: 1px solid var(--clr-border); background:#fafafa;">
                        <?php if ($locked): ?>
                            <p style="font-size:0.9rem; color:var(--clr-danger); font-weight:600; margin:0;">Materi ini terkunci. Anda harus menyelesaikan materi sebelumnya untuk membuka konten.</p>
                        <?php else: ?>
                            <div style="font-size: 0.92rem; color: var(--clr-text); line-height: 1.6; white-space: pre-wrap;"><?= nl2br(e($m['konten'])) ?></div>
                            
                            <!-- Lampiran materi & File player -->
                            <?php if (!empty($m['file_path']) || !empty($m['tautan'])): ?>
                                <div style="margin-top: 16px; border-top: 1px dashed var(--clr-border); padding-top: 14px; display:flex; flex-direction:column; gap:10px;">
                                    <?php if (!empty($m['tautan'])): ?>
                                        <div style="background: #fff; border: 1px solid var(--clr-border); border-radius: 8px; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:var(--clr-primary);"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                                <span style="font-size:0.88rem; font-weight:600; color:var(--clr-primary-dark);">Tautan Referensi Eksternal</span>
                                            </div>
                                            <a href="<?= e($m['tautan']) ?>" target="_blank" class="btn btn-outline btn-sm" style="font-size:0.8rem; padding: 6px 12px; border-radius:6px; text-decoration:none;">Buka Tautan</a>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <?php 
                                    if (!empty($m['file_path'])): 
                                        $file_det = get_file_details($m['file_path']); 
                                        if ($file_det):
                                    ?>
                                        <div style="background: #fff; border: 1px solid var(--clr-border); border-radius: 8px; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap:wrap;">
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <?= $file_det['icon'] ?>
                                                <span style="font-size:0.88rem; font-weight:600; color:var(--clr-primary-dark);"><?= e($file_det['name']) ?></span>
                                            </div>
                                            <a href="../<?= e($m['file_path']) ?>" download class="btn btn-outline btn-sm" style="font-size:0.8rem; padding: 6px 12px; border-radius:6px; display:inline-flex; align-items:center; gap:6px; text-decoration:none;">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                                Unduh File
                                            </a>
                                        </div>
                                        
                                        <?php if ($file_det['is_video']): ?>
                                            <div style="margin-top: 8px; border-radius: 8px; overflow: hidden; border: 1px solid var(--clr-border); background:#000;">
                                                <video controls style="width: 100%; display: block; max-height:360px;">
                                                    <source src="../<?= e($m['file_path']) ?>" type="video/<?= $file_det['ext'] === 'mov' ? 'mp4' : $file_det['ext'] ?>">
                                                    Browser Anda tidak mendukung tag video HTML5.
                                                </video>
                                            </div>
                                        <?php endif; ?>
                                    <?php 
                                        endif;
                                    endif; 
                                    ?>
                                </div>
                            <?php endif; ?>

                            <!-- Sesi Presensi Sesi Live (jika ada hari ini) -->
                            <?php 
                            $stmt_presensi = $pdo->prepare("SELECT * FROM presensi_sesi WHERE materi_id = ? AND tanggal = CURDATE()");
                            $stmt_presensi->execute([$m['id']]);
                            $sesi_presensi = $stmt_presensi->fetch();
                            
                            if ($sesi_presensi):
                                $stmt_status = $pdo->prepare("SELECT * FROM presensi_siswa WHERE sesi_id = ? AND siswa_id = ?");
                                $stmt_status->execute([$sesi_presensi['id'], $uid]);
                                $hadir_record = $stmt_status->fetch();
                                
                                $now_time = date('H:i:s');
                                $is_active_time = ($now_time >= $sesi_presensi['waktu_mulai'] && $now_time <= $sesi_presensi['waktu_selesai']);
                            ?>
                                <div style="margin-top: 16px; padding: 14px; background: #fff; border: 1px solid var(--clr-border); border-radius: 8px; font-size: 0.85rem; box-shadow: var(--shadow);">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 6px; flex-wrap:wrap; gap:8px;">
                                        <strong style="color: var(--clr-primary-dark); font-weight:700; font-size:0.9rem; display:inline-flex; align-items:center; gap:6px;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color:var(--clr-primary);"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            Sesi Presensi Kehadiran
                                        </strong>
                                        <span style="font-size:0.75rem; color:var(--clr-muted); font-weight:600; background:#f1f5f9; padding:2px 8px; border-radius:4px;">Jam Aktif: <?= e(substr($sesi_presensi['waktu_mulai'],0,5)) ?> - <?= e(substr($sesi_presensi['waktu_selesai'],0,5)) ?></span>
                                    </div>
                                    
                                    <?php if ($hadir_record): ?>
                                        <div style="display:inline-flex; align-items:center; gap:6px; font-weight:700; color:var(--clr-success); margin-top:4px;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            Status: Kehadiran tercatat sebagai "<?= e($hadir_record['status']) ?>"
                                            <?php if (!empty($hadir_record['keterangan'])): ?>
                                                <span style="font-weight:normal; font-size:0.78rem; color:var(--clr-muted);"> (<?= e($hadir_record['keterangan']) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <?php if ($is_active_time): ?>
                                            <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>" style="display:flex; gap:8px; align-items:center; margin-top:10px; flex-wrap:wrap;">
                                                <?= csrf_token_field() ?>
                                                <input type="hidden" name="action" value="presensi">
                                                <input type="hidden" name="sesi_id" value="<?= $sesi_presensi['id'] ?>">
                                                
                                                <select name="status" required style="padding: 6px 12px; font-size: 0.8rem; border-radius: 6px; border:1px solid var(--clr-border); font-weight:600; color:var(--clr-primary-dark); cursor:pointer;">
                                                    <option value="Hadir">Hadir</option>
                                                    <option value="Izin">Izin</option>
                                                    <option value="Sakit">Sakit</option>
                                                </select>
                                                
                                                <input type="text" name="keterangan" placeholder="Catatan/Alasan (opsional)" style="padding: 6px 12px; font-size: 0.8rem; border-radius: 6px; border:1px solid var(--clr-border); flex-grow:1; min-width: 120px;">
                                                
                                                <button type="submit" class="btn btn-primary btn-sm" style="padding: 6px 14px; font-size: 0.8rem; border-radius:6px; font-weight:700;">Kirim Kehadiran</button>
                                            </form>
                                        <?php else: ?>
                                            <span style="color:var(--clr-danger); font-weight:700; font-size:0.8rem; display:inline-flex; align-items:center; gap:4px; margin-top:4px;">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                                                Absensi saat ini ditutup / sudah berakhir.
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Tombol Tandai Selesai Materi -->
                            <div style="margin-top:20px; display:flex; justify-content:flex-end;">
                                <?php if ($m['selesai']): ?>
                                    <span style="font-size:0.85rem; color:var(--clr-success); font-weight:600; display:inline-flex; align-items:center; gap:6px;">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg> Materi Telah Diselesaikan
                                    </span>
                                <?php else: ?>
                                    <a href="kursus_detail.php?id=<?= $kursus_id ?>&selesai=<?= $m['id'] ?>" class="btn btn-primary btn-sm" style="border-radius: 6px; font-weight:700;">Tandai Selesai &amp; Lanjutkan</a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </details>
                <?php 
                    $prev_done = ($m['selesai'] > 0);
                endforeach; 
                ?>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($current_tab === 'tugas'): ?>
    <div class="detail-card">
        <h2 class="mt-0" style="margin-bottom: 8px; font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Tugas &amp; Proyek Kursus</h2>
        <p class="muted" style="margin: 0 0 20px 0; font-size: 0.9rem; color: var(--clr-muted);">Kumpulkan pekerjaan Anda tepat waktu sebelum tenggat waktu berakhir.</p>
        
        <div class="tugas-list-container" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap:16px;">
            <?php if (empty($tugas_list)): ?>
                <div style="grid-column: 1/-1; text-align: center; color: var(--clr-muted); font-size: 0.95rem; padding: 40px 0;">Belum ada tugas untuk kursus ini.</div>
            <?php else: ?>
                <?php foreach ($tugas_list as $t): 
                    $has_submitted = !empty($t['jawaban_saya']) || !empty($t['file_jawaban']);
                    $is_graded = $t['nilai'] !== null;
                    
                    $card_class = '';
                    $status_style = '';
                    $status_text = '';
                    
                    if ($is_graded) {
                        $card_class = 'completed';
                        $status_style = 'background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0;';
                        $status_text = 'Sudah Dinilai (' . $t['nilai'] . '/100)';
                    } elseif ($has_submitted) {
                        $card_class = 'pending';
                        $status_style = 'background: #fff8e1; color: #b45309; border: 1px solid #fde68a;';
                        $status_text = 'Menunggu Penilaian';
                    } else {
                        $card_class = 'new';
                        $status_style = 'background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;';
                        $status_text = 'Belum Dikumpulkan';
                    }
                ?>
                <div class="tugas-item-card <?= $card_class ?>" onclick="openTaskModal(<?= $t['id'] ?>)" style="cursor:pointer; display:flex; flex-direction:column; justify-content:space-between; min-height:140px; padding:18px; border-radius:12px; box-shadow:var(--shadow); background:#fff; border: 1px solid var(--clr-border);">
                    <div>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                            <span class="badge" style="background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe; font-size:0.7rem; font-weight:700; padding:2px 8px; border-radius:4px; text-transform:uppercase;"><?= e($t['kategori']) ?></span>
                            <?php if (!empty($t['deadline']) && strtotime($t['deadline']) < time() && !$has_submitted): ?>
                                <span style="font-size:0.7rem; background:#fee2e2; color:#b91c1c; font-weight:700; padding:2px 8px; border-radius:4px;">Terlewat</span>
                            <?php endif; ?>
                        </div>
                        <h4 style="margin: 0 0 6px 0; font-size:0.95rem; font-weight:700; color:var(--clr-primary-dark); line-height:1.4;"><?= e($t['judul']) ?></h4>
                        <p style="margin: 0; font-size:0.78rem; color:var(--clr-muted); font-weight:500;">Deadline: <?= format_tanggal($t['deadline']) ?></p>
                    </div>
                    <div style="margin-top:14px; display:flex; justify-content:space-between; align-items:center;">
                        <span style="font-size:0.75rem; font-weight:700; padding:3px 10px; border-radius:6px; <?= $status_style ?>"><?= $status_text ?></span>
                        <span style="font-size:0.78rem; font-weight:600; color:var(--clr-primary);">Detail &rarr;</span>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($current_tab === 'kuis'): ?>
    <div class="detail-card">
        <h2 class="mt-0" style="margin-bottom: 8px; font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Kuis Evaluasi</h2>
        <p class="muted" style="margin: 0 0 20px 0; font-size: 0.9rem; color: var(--clr-muted);">Evaluasi pemahaman materi Anda dengan kuis otomatis.</p>
        
        <?php if (empty($kuis_list)): ?>
            <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 40px 0; text-align: center; color: var(--clr-muted);">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="color: #cbd5e1; margin-bottom: 10px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                <p class="empty-state" style="margin: 0; font-size: 0.95rem;">Belum ada kuis untuk kursus ini.</p>
            </div>
        <?php else: ?>
            <div style="display: flex; flex-direction: column; gap: 14px;">
                <?php foreach ($kuis_list as $k): ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; padding: 18px; border: 1px solid var(--clr-border); border-radius: 12px; background:#fff; box-shadow:var(--shadow); flex-wrap:wrap; gap:12px;">
                        <div style="flex-grow: 1; min-width: 200px;">
                            <h4 style="margin:0 0 4px 0; font-size: 1rem; font-weight: 700; color: var(--clr-primary-dark);"><?= e($k['judul']) ?></h4>
                            <p style="margin:0; font-size:0.85rem; color:var(--clr-muted); line-height:1.4;"><?= e($k['deskripsi']) ?></p>
                            <?php if (!empty($k['deadline'])): ?>
                                <span style="font-size:0.75rem; color:var(--clr-muted); font-weight:500; display:block; margin-top:4px;">Deadline: <?= format_tanggal($k['deadline']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div style="flex-shrink: 0; display:flex; align-items:center; gap:10px;">
                            <?php if ($k['nilai'] !== null): ?>
                                <span style="font-size:0.8rem; padding:4px 10px; border-radius:6px; font-weight:700; background:#f0fdf4; color:#166534; border:1px solid #bbf7d0;">Skor: <?= $k['nilai'] ?>/100</span>
                                <a href="kuis.php?id=<?= $k['id'] ?>" class="btn btn-outline btn-sm" style="border-radius: 6px; padding:6px 12px; font-weight:700; font-size:0.8rem;">Review Jawaban</a>
                            <?php else: ?>
                                <?php if (!empty($k['deadline']) && strtotime($k['deadline']) < time()): ?>
                                    <span style="font-size:0.8rem; padding:4px 10px; border-radius:6px; font-weight:700; background:#fef2f2; color:#b91c1c; border:1px solid #fee2e2;">Kuis Berakhir</span>
                                <?php else: ?>
                                    <a href="kuis.php?id=<?= $k['id'] ?>" class="btn btn-primary btn-sm" style="border-radius: 6px; padding:6px 14px; font-weight:700; font-size:0.8rem;">Kerjakan Kuis</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($current_tab === 'presensi'): ?>
    <div class="detail-card">
        <h2 class="mt-0" style="margin-bottom: 8px; font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Rekapitulasi Kehadiran</h2>
        <p class="muted" style="margin: 0 0 20px 0; font-size: 0.9rem; color: var(--clr-muted);">Pantau absensi kehadiran perkuliahan Anda secara berkala.</p>
        
        <!-- Sesi Aktif Hari Ini -->
        <?php if (!empty($presensi_list)): ?>
            <div style="background:#eff6ff; border:1px solid #bfdbfe; border-radius:12px; padding:18px; margin-bottom:24px;">
                <h3 style="margin:0 0 8px 0; font-size:1rem; font-weight:700; color:#1e40af; display:flex; align-items:center; gap:6px;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    Sesi Presensi Aktif Hari Ini
                </h3>
                <?php foreach ($presensi_list as $ps): 
                    $stmt_st = $pdo->prepare("SELECT * FROM presensi_siswa WHERE sesi_id = ? AND siswa_id = ?");
                    $stmt_st->execute([$ps['id'], $uid]);
                    $record = $stmt_st->fetch();
                    
                    $now_t = date('H:i:s');
                    $active_t = ($now_t >= $ps['waktu_mulai'] && $now_t <= $ps['waktu_selesai']);
                ?>
                    <div style="background:#fff; border:1px solid #dbeafe; border-radius:8px; padding:14px; margin-top:10px;">
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                            <div>
                                <strong style="font-size:0.9rem; color:var(--clr-primary-dark);">Sesi untuk materi hari ini</strong>
                                <span style="font-size:0.75rem; color:var(--clr-muted); font-weight:600; background:#f1f5f9; padding:2px 8px; border-radius:4px; margin-left:8px;">Jam: <?= substr($ps['waktu_mulai'],0,5) ?> - <?= substr($ps['waktu_selesai'],0,5) ?></span>
                            </div>
                            <div>
                                <?php if ($record): ?>
                                    <span style="color:#15803d; font-weight:700; font-size:0.85rem; display:inline-flex; align-items:center; gap:4px;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                        Tercatat: <?= e($record['status']) ?>
                                    </span>
                                <?php else: ?>
                                    <?php if ($active_t): ?>
                                        <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>&tab=presensi" style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                            <?= csrf_token_field() ?>
                                            <input type="hidden" name="action" value="presensi">
                                            <input type="hidden" name="sesi_id" value="<?= $ps['id'] ?>">
                                            
                                            <select name="status" required style="padding: 6px 12px; font-size: 0.8rem; border-radius: 6px; border:1px solid var(--clr-border); font-weight:600; color:var(--clr-primary-dark); cursor:pointer;">
                                                <option value="Hadir">Hadir</option>
                                                <option value="Izin">Izin</option>
                                                <option value="Sakit">Sakit</option>
                                            </select>
                                            
                                            <input type="text" name="keterangan" placeholder="Keterangan (opsional)" style="padding: 6px 12px; font-size: 0.8rem; border-radius: 6px; border:1px solid var(--clr-border); width: 140px;">
                                            
                                            <button type="submit" class="btn btn-primary btn-sm" style="padding: 6px 14px; font-size: 0.8rem; border-radius:6px; font-weight:700;">Absen Sekarang</button>
                                        </form>
                                    <?php else: ?>
                                        <span style="color:var(--clr-danger); font-weight:700; font-size:0.8rem;">Sesi Absensi Ditutup</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Rekap Histori Presensi -->
        <table class="table-premium" style="width: 100%;">
            <thead>
                <tr>
                    <th style="width:25%;">Tanggal Sesi</th>
                    <th style="width:20%;">Waktu Sesi</th>
                    <th style="width:30%;">Materi Terkait</th>
                    <th style="width:25%; text-align:center;">Status Kehadiran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekap_presensi)): ?>
                    <tr>
                        <td colspan="4" style="text-align:center; color:var(--clr-muted); padding:30px 0;">Belum ada sesi absensi yang dibuat oleh pengajar.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rekap_presensi as $rp): ?>
                    <tr>
                        <td style="font-weight:600; color:var(--clr-primary-dark);"><?= date('d M Y', strtotime($rp['tanggal'])) ?></td>
                        <td style="font-size:0.82rem; color:var(--clr-muted);"><?= substr($rp['waktu_mulai'],0,5) ?> - <?= substr($rp['waktu_selesai'],0,5) ?></td>
                        <td>
                            <span style="font-weight:500; color:var(--clr-text);"><?= e($rp['materi_judul'] ?? 'Sesi Umum') ?></span>
                        </td>
                        <td style="text-align:center;">
                            <?php if ($rp['status'] === 'Hadir'): ?>
                                <span class="badge" style="background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7; font-size:0.75rem; padding:3px 9px; border-radius:6px; font-weight:700;">Hadir</span>
                            <?php elseif ($rp['status'] === 'Izin'): ?>
                                <span class="badge" style="background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; font-size:0.75rem; padding:3px 9px; border-radius:6px; font-weight:700;">Izin</span>
                            <?php elseif ($rp['status'] === 'Sakit'): ?>
                                <span class="badge" style="background:#fff8e1; color:#b45309; border:1px solid #fde68a; font-size:0.75rem; padding:3px 9px; border-radius:6px; font-weight:700;">Sakit</span>
                            <?php elseif ($rp['status'] === 'Tidak Hadir' || $rp['status'] === 'Alpa'): ?>
                                <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ef9a9a; font-size:0.75rem; padding:3px 9px; border-radius:6px; font-weight:700;">Tidak Hadir</span>
                            <?php else: ?>
                                <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ef9a9a; font-size:0.75rem; padding:3px 9px; border-radius:6px; font-weight:700;">Alpa</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($current_tab === 'forum'): ?>
    <div class="detail-card">
        <h2 class="mt-0" style="margin-bottom: 8px; font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Forum Diskusi Kelas</h2>
        <p class="muted" style="margin: 0 0 20px 0; font-size: 0.9rem; color: var(--clr-muted);">Diskusikan materi kuliah atau tanyakan kesulitan Anda di sini.</p>
        
        <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>&tab=forum" style="margin-bottom: 30px; background:#f8fafc; border:1px solid var(--clr-border); padding:20px; border-radius:12px;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="tambah_komentar">
            
            <div class="form-group" style="margin-bottom: 12px;">
                <label style="font-weight: 700; font-size: 0.88rem; color: var(--clr-primary-dark); display:block; margin-bottom:6px;">Mulai Diskusi Baru</label>
                <textarea name="komentar" rows="3" placeholder="Tulis pertanyaan atau pendapat baru di sini secara sopan..." required style="font-size: 0.92rem; border-radius: 8px; background:#fff;"></textarea>
            </div>
            
            <div style="display: grid; grid-template-columns: 1fr 1fr auto; gap:12px; align-items:end;">
                <div class="form-group" style="margin-bottom:0;">
                    <label style="font-weight: 600; font-size: 0.8rem; color: var(--clr-muted); margin-bottom: 4px;">Kaitkan ke Materi (opsional)</label>
                    <select name="materi_id" style="font-size: 0.85rem; padding: 8px 12px; border-radius: 6px; background:#fff; cursor:pointer;">
                        <option value="">-- Tanpa Materi --</option>
                        <?php foreach ($materi_list as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= e($m['judul']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label style="font-weight: 600; font-size: 0.8rem; color: var(--clr-muted); margin-bottom: 4px;">Kaitkan ke Tugas (opsional)</label>
                    <select name="tugas_id" style="font-size: 0.85rem; padding: 8px 12px; border-radius: 6px; background:#fff; cursor:pointer;">
                        <option value="">-- Tanpa Tugas --</option>
                        <?php foreach ($tugas_list as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= e($t['judul']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" style="padding: 9px 18px; border-radius: 6px; font-size: 0.88rem; font-weight: 600; background: var(--clr-primary-dark);">Kirim Komentar</button>
            </div>
        </form>

        <!-- List Diskusi/Komentar -->
        <?php if (empty($diskusi_list)): ?>
            <p class="empty-state" style="text-align: center; color: var(--clr-muted); font-size: 0.9rem; margin-top: 20px;">Belum ada diskusi di kelas ini. Jadilah yang pertama berkomentar!</p>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:20px;">
                <?php foreach ($diskusi_list as $d): ?>
                    <div style="border-bottom: 1px solid var(--clr-border); padding-bottom: 20px; margin-bottom:4px;">
                        <!-- Header Komentar Utama -->
                        <div style="display:flex; justify-content:space-between; align-items:start; flex-wrap:wrap; gap:8px;">
                            <div>
                                <strong style="font-size:0.95rem; color: var(--clr-primary-dark);"><?= e($d['user_nama']) ?></strong> 
                                <span class="badge badge-<?= $d['user_role'] ?>" style="font-size:0.65rem; padding:2px 6px; border-radius:4px; margin-left:6px;"><?= e($d['user_role']) ?></span>
                                <span class="muted" style="font-size:0.78rem; margin-left:8px; color: var(--clr-muted);"><?= format_tanggal($d['created_at']) ?></span>
                            </div>
                            <?php if ($d['materi_judul'] || $d['tugas_judul']): ?>
                                <span class="muted" style="font-size:0.75rem; background:#f1f5f9; padding:2px 8px; border-radius:4px; color: var(--clr-muted); font-weight:600;">
                                    Konteks: <?= e($d['materi_judul'] ?? $d['tugas_judul']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <p style="margin:10px 0; font-size: 0.92rem; white-space:pre-wrap; color: var(--clr-text); line-height:1.6;"><?= e($d['komentar']) ?></p>

                        <!-- Form Balas Komentar -->
                        <details style="margin: 8px 0 12px 14px;">
                            <summary style="font-size:0.82rem; color:var(--clr-primary); cursor:pointer; font-weight:600; outline:none; user-select:none;">Balas komentar</summary>
                            <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>&tab=forum" style="margin-top:8px;">
                                <?= csrf_token_field() ?>
                                <input type="hidden" name="action" value="tambah_komentar">
                                <input type="hidden" name="parent_id" value="<?= $d['id'] ?>">
                                <div class="form-group" style="margin-bottom:8px; display:flex; gap:8px;">
                                    <input type="text" name="komentar" placeholder="Tulis balasan Anda secara sopan..." required style="padding:8px 12px; font-size: 0.88rem; border-radius: 6px; flex-grow:1;">
                                    <button type="submit" class="btn btn-primary btn-sm" style="border-radius: 6px; font-weight:700;">Kirim</button>
                                </div>
                            </form>
                        </details>

                        <!-- Balasan Hierarkis -->
                        <?php 
                        $replies_stmt = $pdo->prepare("SELECT d.*, u.nama as user_nama, u.role as user_role
                            FROM diskusi d JOIN users u ON d.user_id = u.id
                            WHERE d.parent_id = ? ORDER BY d.created_at ASC");
                        $replies_stmt->execute([$d['id']]);
                        $replies = $replies_stmt->fetchAll();
                        
                        if (!empty($replies)):
                        ?>
                            <div style="margin-left: 20px; padding-left: 16px; border-left: 2px solid #cbd5e1; display:flex; flex-direction:column; gap:12px; margin-top:12px;">
                                <?php foreach ($replies as $r): ?>
                                    <div style="background:#f8fafc; padding:12px 16px; border-radius:8px; border:1px solid #e2e8f0;">
                                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
                                            <div>
                                                <strong style="font-size:0.88rem; color: var(--clr-primary-dark);"><?= e($r['user_nama']) ?></strong>
                                                <span class="badge badge-<?= $r['user_role'] ?>" style="font-size:0.6rem; padding:1px 4px; border-radius:4px; margin-left:6px;"><?= e($r['user_role']) ?></span>
                                                <span class="muted" style="font-size:0.72rem; margin-left:6px; color: var(--clr-muted);"><?= format_tanggal($r['created_at']) ?></span>
                                            </div>
                                        </div>
                                        <p style="margin:6px 0 0 0; font-size:0.88rem; white-space:pre-wrap; color: var(--clr-text); line-height:1.5;"><?= e($r['komentar']) ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- TASK SUBMISSION MODALS -->
<?php foreach ($tugas_list as $t): ?>
<div id="task-modal-<?= $t['id'] ?>" class="task-modal">
    <div class="task-modal-content">
        <span class="close-modal" onclick="closeTaskModal(<?= $t['id'] ?>)">&times;</span>
        
        <div style="margin-bottom: 22px;">
            <span class="badge badge-admin" style="font-size:0.75rem; padding: 4px 8px; border-radius: 4px;"><?= e(ucfirst($t['kategori'])) ?></span>
            <h2 style="margin: 12px 0 6px 0; color: var(--clr-primary-dark); font-size: 1.45rem; font-weight: 700;"><?= e($t['judul']) ?></h2>
            <p class="muted" style="margin: 0; font-size: 0.88rem; color: var(--clr-muted);">Deadline: <?= format_tanggal($t['deadline']) ?></p>
        </div>
        
        <div style="background: #f8fafc; padding: 18px; border-radius: 10px; margin-bottom: 22px; border: 1px solid var(--clr-border);">
            <strong style="display: block; margin-bottom: 8px; font-size: 0.92rem; color: var(--clr-primary-dark);">Deskripsi Tugas:</strong>
            <div style="font-size: 0.92rem; color: var(--clr-text); line-height: 1.6; white-space: pre-wrap;"><?= e($t['deskripsi']) ?></div>
        </div>

        <?php if ($t['nilai'] !== null): ?>
            <div class="alert alert-success" style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; padding: 14px; border-radius: 8px; margin-bottom: 22px; font-size: 0.92rem;">
                <strong style="font-size: 1.02rem; display: block; margin-bottom: 4px;">Nilai Anda: <?= $t['nilai'] ?> / 100</strong>
                <?php if ($t['feedback']): ?>
                    <div style="margin-top: 6px; font-size: 0.88rem; border-top: 1px solid rgba(22, 101, 52, 0.15); padding-top: 6px;">
                        <strong>Feedback:</strong> <?= e($t['feedback']) ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($t['feedback']): ?>
            <div class="alert alert-info" style="background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; padding: 14px; border-radius: 8px; margin-bottom: 22px; font-size: 0.92rem;">
                <strong>Feedback Instruktur:</strong> <?= e($t['feedback']) ?>
            </div>
        <?php endif; ?>

        <?php 
        $deadline_passed = (!empty($t['deadline']) && strtotime($t['deadline']) < time());
        if ($deadline_passed): 
        ?>
            <div class="alert alert-error" style="background:#fef2f2; border:1px solid #fee2e2; color:#b91c1c; padding:14px; border-radius:8px; margin-bottom:22px; font-size:0.92rem; font-weight:600;">
                Batas waktu pengumpulan tugas ini telah terlewati (Deadline: <?= format_tanggal($t['deadline']) ?>). Anda tidak dapat mengubah jawaban atau mengunggah file baru.
            </div>
            
            <?php if ($t['jawaban_saya']): ?>
                <div style="background: #f8fafc; padding: 18px; border-radius: 10px; margin-bottom: 22px; border: 1px solid var(--clr-border);">
                    <strong style="display: block; margin-bottom: 8px; font-size: 0.92rem; color: var(--clr-primary-dark);">Jawaban Teks Anda:</strong>
                    <div style="font-size: 0.92rem; color: var(--clr-text); line-height: 1.6; white-space: pre-wrap;"><?= e($t['jawaban_saya']) ?></div>
                </div>
            <?php endif; ?>
            
            <?php if ($t['file_jawaban']): ?>
                <div style="background: #f8fafc; padding: 18px; border-radius: 10px; margin-bottom: 22px; border: 1px solid var(--clr-border);">
                    <strong style="display: block; margin-bottom: 8px; font-size: 0.92rem; color: var(--clr-primary-dark);">File Terlampir Anda:</strong>
                    <a href="../<?= e($t['file_jawaban']) ?>" target="_blank" style="font-weight:600; text-decoration:underline; color: var(--clr-primary);"><?= basename($t['file_jawaban']) ?></a>
                </div>
            <?php endif; ?>
            
            <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                <button type="button" class="btn btn-outline" style="border-radius: 8px; border-color: var(--clr-border); color: var(--clr-text);" onclick="closeTaskModal(<?= $t['id'] ?>)">Tutup</button>
            </div>
        <?php else: ?>
            <form method="POST" action="kursus_detail.php?id=<?= $kursus_id ?>&task_id=<?= $t['id'] ?>" enctype="multipart/form-data">
                <?= csrf_token_field() ?>
                <input type="hidden" name="action" value="kumpul_tugas">
                <input type="hidden" name="tugas_id" value="<?= $t['id'] ?>">
                
                <div class="form-group" style="margin-bottom: 16px;">
                    <label style="font-weight: 600; font-size: 0.9rem; color: var(--clr-primary-dark); margin-bottom: 6px;"><?= ($t['jawaban_saya'] || $t['file_jawaban']) ? 'Perbarui Jawaban Teks' : 'Jawaban Teks Kamu' ?></label>
                    <textarea name="jawaban" rows="4" placeholder="Tulis jawaban tugas di sini..." style="font-family: inherit; font-size: 0.92rem; border-radius: 8px;" required><?= e($t['jawaban_saya'] ?? '') ?></textarea>
                </div>
                
                <div class="form-group" style="margin-bottom: 24px;">
                    <label style="font-weight: 600; font-size: 0.9rem; color: var(--clr-primary-dark); margin-bottom: 6px;">Unggah File Lampiran Jawaban <span class="muted" style="font-weight: 400; color: var(--clr-muted);">(PDF, ZIP, Gambar - opsional)</span></label>
                    <input type="file" name="submisi_file" style="font-size: 0.9rem; border-radius: 8px;">
                    <?php if ($t['file_jawaban']): ?>
                        <p style="font-size:0.85rem; color:var(--clr-muted); margin-top:8px;">
                            File terlampir: <a href="../<?= e($t['file_jawaban']) ?>" target="_blank" style="font-weight:600; text-decoration:underline; color: var(--clr-primary);"><?= basename($t['file_jawaban']) ?></a>
                        </p>
                    <?php endif; ?>
                </div>
                
                <div style="display: flex; gap: 12px; justify-content: flex-end; margin-top: 20px;">
                    <button type="button" class="btn btn-outline" style="border-radius: 8px; border-color: var(--clr-border); color: var(--clr-text);" onclick="closeTaskModal(<?= $t['id'] ?>)">Batal</button>
                    <button type="submit" class="btn btn-primary" style="border-radius: 8px;"><?= ($t['jawaban_saya'] || $t['file_jawaban']) ? 'Kumpulkan Ulang' : 'Kumpulkan Tugas' ?></button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<!-- JAVASCRIPT CONTROLLERS -->
<script>
function openTaskModal(taskId) {
    var modal = document.getElementById('task-modal-' + taskId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

function closeTaskModal(taskId) {
    var modal = document.getElementById('task-modal-' + taskId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

// Close modal when clicking outside the content area
window.addEventListener('click', function(event) {
    if (event.target.classList.contains('task-modal')) {
        event.target.classList.remove('active');
        document.body.style.overflow = '';
    }
});

// Automatically open modal if task_id is present in the URL on load
window.addEventListener('DOMContentLoaded', function() {
    var urlParams = new URLSearchParams(window.location.search);
    var taskId = urlParams.get('task_id');
    if (taskId) {
        openTaskModal(taskId);
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
