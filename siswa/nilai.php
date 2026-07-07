<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('siswa');
$base_url = '../';
$uid = $_SESSION['user_id'];

// Ambil kursus yang diikuti beserta nilai akhir berbobot
$stmt_c = $pdo->prepare("SELECT k.*, u.nama AS instruktur_nama FROM enrollments e 
    JOIN kursus k ON e.kursus_id = k.id 
    JOIN users u ON k.instruktur_id = u.id 
    WHERE e.siswa_id = ? ORDER BY e.enrolled_at DESC");
$stmt_c->execute([$uid]);
$courses = $stmt_c->fetchAll();

// Ambil rincian nilai tugas & proyek
$nilai_list = $pdo->prepare("SELECT s.*, t.judul AS tugas_judul, t.kategori, k.judul AS kursus_judul
    FROM submisi_tugas s
    JOIN tugas t ON s.tugas_id = t.id
    JOIN kursus k ON t.kursus_id = k.id
    WHERE s.siswa_id = ? ORDER BY s.submitted_at DESC");
$nilai_list->execute([$uid]);
$nilai_list = $nilai_list->fetchAll();

// Ambil rincian nilai kuis
$kuis_list = $pdo->prepare("SELECT ks.*, k.judul AS kuis_judul, kr.judul AS kursus_judul
    FROM kuis_submisi ks
    JOIN kuis k ON ks.kuis_id = k.id
    JOIN kursus kr ON k.kursus_id = kr.id
    WHERE ks.siswa_id = ? ORDER BY ks.submitted_at DESC");
$kuis_list->execute([$uid]);
$kuis_list = $kuis_list->fetchAll();

$page_title = 'Nilai Saya';
include __DIR__ . '/../includes/header.php';
?>

<?php
$total_nilai = 0;
$jumlah_kursus = count($courses);
$kursus_selesai = 0;
foreach ($courses as $c) {
    $progress = hitung_progress($pdo, $uid, $c['id']);
    $total_nilai += hitung_nilai_akhir($pdo, $uid, $c['id']);
    if ($progress === 100) {
        $kursus_selesai++;
    }
}
$rata_rata_nilai = $jumlah_kursus > 0 ? round($total_nilai / $jumlah_kursus, 1) : 0;
?>

<style>
/* Reset/override fixed heights from global styles */
.detail-card {
    height: auto !important;
    background: var(--clr-card);
    border-radius: 16px;
    box-shadow: var(--shadow);
    padding: 28px !important;
    margin-bottom: 24px;
    border: 1px solid var(--clr-border);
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
    width: 480px;
    flex-shrink: 0;
}

@media (max-width: 992px) {
    .course-header-row {
        flex-direction: column;
        gap: 20px;
    }
    .course-header-right {
        width: 100%;
    }
}

/* Table styling */
.nilai-table {
    width: 100%;
    border-collapse: collapse;
}
.nilai-table th {
    color: var(--clr-muted);
    font-weight: 600;
    font-size: 0.82rem;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    padding: 14px 16px;
    border-bottom: 1px solid var(--clr-border);
}
.nilai-table td {
    padding: 18px 16px;
    border-bottom: 1px solid var(--clr-border);
    vertical-align: middle;
    font-size: 0.92rem;
    color: var(--clr-text);
}
.nilai-table tr:last-child td {
    border-bottom: none;
}

.course-info-col {
    display: flex;
    align-items: center;
    gap: 16px;
}
.course-icon-box {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    background: var(--clr-primary-light);
    color: var(--clr-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

/* Badges styling */
.status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
    text-align: center;
}
.status-badge.lulus {
    background: #e8f5e9;
    color: #1b5e20;
}
.status-badge.tidak-lulus {
    background: #ffebee;
    color: #c62828;
}
.status-badge.aktif {
    background: #fff8e1;
    color: #b78103;
}

.category-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 0.72rem;
    font-weight: 600;
    background: #eff6ff;
    color: #1e40af;
}

.waiting-badge {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 0.72rem;
    font-weight: 600;
    background: #fff8e1;
    color: #b78103;
}
</style>

<!-- COURSE HEADER SECTION WITH PERFORMANCE SUMMARY -->
<div class="course-header-row" style="margin-top: 50px;">
    <div class="course-header-left">
        <h1 style="margin: 0; font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark);">Nilai &amp; Hasil Evaluasi Saya</h1>
        <p class="page-subtitle" style="margin: 6px 0 0 0; font-size: 1rem; color: var(--clr-muted);">Ringkasan nilai dan pencapaianmu di setiap kursus.</p>
    </div>
    <div class="course-header-right">
        <!-- RINGKASAN PERFORMA CARD -->
        <div class="detail-card" style="margin: 0; padding: 20px !important;">
            <strong style="font-size: 1.02rem; display: block; margin-bottom: 15px; color: var(--clr-primary-dark); font-weight: 700;">Ringkasan Performa</strong>
            <div style="display: grid; grid-template-columns: 1.2fr 1fr 1fr; gap: 15px; align-items: center; text-align: center;">
                <!-- Rata-rata Nilai Column with Circular Gauge -->
                <div style="border-right: 1px solid var(--clr-border); padding-right: 10px;">
                    <div style="position: relative; width: 80px; height: 80px; margin: 0 auto 8px; display: flex; align-items: center; justify-content: center;">
                        <!-- SVG Circle Progress -->
                        <svg width="80" height="80" viewBox="0 0 36 36" style="transform: rotate(-90deg);">
                            <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#e2e8f0" stroke-width="2.5"/>
                            <path d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="var(--clr-primary)" stroke-dasharray="<?= $rata_rata_nilai ?>, 100" stroke-width="2.5" stroke-linecap="round"/>
                        </svg>
                        <div style="position: absolute; font-size: 1.15rem; font-weight: 700; color: var(--clr-primary-dark);"><?= $rata_rata_nilai ?>%</div>
                    </div>
                    <div style="font-size: 0.78rem; color: var(--clr-muted); font-weight: 500;">Rata-rata Nilai</div>
                    <div style="font-size: 0.88rem; font-weight: 700; color: var(--clr-text); margin-top: 2px;"><?= $rata_rata_nilai ?> / 100</div>
                </div>
                
                <!-- Kursus Aktif Column -->
                <div style="border-right: 1px solid var(--clr-border); padding-right: 10px; height: 100%; display: flex; flex-direction: column; justify-content: center;">
                    <div style="color: var(--clr-primary); margin-bottom: 8px;">
                        <!-- Book Icon SVG -->
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto;"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                    </div>
                    <div style="font-size: 1.45rem; font-weight: 700; color: var(--clr-primary-dark);"><?= $jumlah_kursus ?></div>
                    <div style="font-size: 0.78rem; color: var(--clr-muted); font-weight: 500; margin-top: 4px;">Kursus Aktif</div>
                </div>

                <!-- Kursus Selesai Column -->
                <div style="height: 100%; display: flex; flex-direction: column; justify-content: center;">
                    <div style="color: #eab308; margin-bottom: 8px;">
                        <!-- Star Icon SVG -->
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                    </div>
                    <div style="font-size: 1.45rem; font-weight: 700; color: var(--clr-primary-dark);"><?= $kursus_selesai ?> / <?= $jumlah_kursus ?></div>
                    <div style="font-size: 0.78rem; color: var(--clr-muted); font-weight: 500; margin-top: 4px;">Kursus Selesai</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 1. Rekap Nilai Akhir Berbobot per Kursus -->
<div class="section-title-row"><h2 class="mt-0" style="font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Rekap Nilai Akhir Mata Kuliah</h2></div>
<div class="detail-card">
    <?php if (empty($courses)): ?>
        <p class="empty-state" style="text-align: center; color: var(--clr-muted); font-size: 0.95rem; padding: 20px 0;">Anda belum mengikuti kursus apapun.</p>
    <?php else: ?>
        <table class="nilai-table">
            <thead>
                <tr>
                    <th style="text-align: left; width: 45%;">Kursus</th>
                    <th style="text-align: left; width: 25%;">Progress</th>
                    <th style="text-align: center; width: 15%;">Nilai Akhir</th>
                    <th style="text-align: center; width: 15%;">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($courses as $c): 
                    $progress = hitung_progress($pdo, $uid, $c['id']);
                    $nilai_akhir = hitung_nilai_akhir($pdo, $uid, $c['id']);
                    $lulus_min = (int) ($c['nilai_kelulusan'] ?? 70);
                    $tugas_selesai = apakah_tugas_selesai($pdo, $uid, $c['id']);
                    $lulus = ($tugas_selesai && $nilai_akhir !== null && $nilai_akhir >= $lulus_min);
                    
                    // Choose icon dynamically based on title/category
                    $icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 18 22 12 16 6"></polyline><polyline points="8 6 2 12 8 18"></polyline></svg>'; // code icon
                    $judul_l = strtolower($c['judul']);
                    if (strpos($judul_l, 'web') !== false || strpos($judul_l, 'html') !== false || strpos($judul_l, 'design') !== false || strpos($judul_l, 'jaringan') !== false) {
                        $icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>'; // globe icon
                    } elseif (strpos($judul_l, 'manajemen') !== false || strpos($judul_l, 'agile') !== false || strpos($judul_l, 'scrum') !== false || strpos($judul_l, 'proyek') !== false || strpos($judul_l, 'marketing') !== false) {
                        $icon = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>'; // users icon
                    }
                ?>
                    <tr>
                        <td>
                            <div class="course-info-col">
                                <div class="course-icon-box">
                                    <?= $icon ?>
                                </div>
                                <div>
                                    <strong style="font-size: 0.95rem; color: var(--clr-primary-dark); display: block;"><?= e($c['judul']) ?></strong>
                                    <span style="font-size: 0.82rem; color: var(--clr-muted);">Instruktur: <?= e($c['instruktur_nama']) ?></span>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div style="width: 100%; max-width: 170px;">
                                <div style="font-size: 0.82rem; color: var(--clr-muted); margin-bottom: 4px; font-weight: 500;"><?= $progress ?>% selesai</div>
                                <div class="progress-track" style="height: 6px; background: #e2e8f0; border-radius: 999px; overflow: hidden; width: 100%;">
                                    <div class="progress-fill" style="width: <?= $progress ?>%; height: 100%; background: var(--clr-primary); border-radius: 999px;"></div>
                                </div>
                            </div>
                        </td>
                        <td style="text-align: center; font-size: 1.05rem; font-weight: 700; color: var(--clr-primary-dark);">
                            <?= $nilai_akhir ?>/100
                        </td>
                        <td style="text-align: center;">
                            <?php if ($lulus): ?>
                                <span class="status-badge lulus">Lulus</span>
                            <?php elseif ($tugas_selesai): ?>
                                <span class="status-badge tidak-lulus">Tidak Lulus</span>
                            <?php else: ?>
                                <span class="status-badge aktif">Belajar Aktif</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div style="margin-top: 20px; text-align: center; border-top: 1px solid var(--clr-border); padding-top: 15px;">
            <a href="kursus.php" style="font-size: 0.88rem; font-weight: 600; color: var(--clr-primary);">Lihat semua kursus &rarr;</a>
        </div>
    <?php endif; ?>
</div>

<!-- 2. Rincian Tugas & Proyek -->
<div class="section-title-row"><h2 class="mt-0" style="font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Rincian Nilai Tugas &amp; Proyek</h2></div>
<div class="detail-card">
    <?php if (empty($nilai_list)): ?>
        <p class="empty-state" style="text-align: center; color: var(--clr-muted); font-size: 0.95rem; padding: 20px 0;">Kamu belum mengumpulkan tugas/proyek apapun.</p>
    <?php else: ?>
        <table class="nilai-table">
            <thead>
                <tr>
                    <th style="text-align: left; width: 30%;">Tugas / Proyek</th>
                    <th style="text-align: left; width: 12%;">Kategori</th>
                    <th style="text-align: left; width: 23%;">Kursus</th>
                    <th style="text-align: left; width: 15%;">Dikumpulkan</th>
                    <th style="text-align: center; width: 10%;">Nilai</th>
                    <th style="text-align: left; width: 10%;">Feedback</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($nilai_list as $n): ?>
                    <tr>
                        <td><strong style="color: var(--clr-primary-dark);"><?= e($n['tugas_judul']) ?></strong></td>
                        <td><span class="category-badge"><?= e(ucfirst($n['kategori'])) ?></span></td>
                        <td><?= e($n['kursus_judul']) ?></td>
                        <td style="font-size: 0.85rem; color: var(--clr-muted);"><?= format_tanggal($n['submitted_at']) ?></td>
                        <td style="text-align: center;">
                            <?= $n['nilai'] !== null ? '<strong style="font-size:1.05rem;color:#166534">'.$n['nilai'].'</strong>' : '<span class="waiting-badge">Menunggu</span>' ?>
                        </td>
                        <td style="font-size: 0.85rem; color: var(--clr-muted);"><?= e($n['feedback'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <div style="margin-top: 20px; text-align: center; border-top: 1px solid var(--clr-border); padding-top: 15px;">
            <a href="kursus.php" style="font-size: 0.88rem; font-weight: 600; color: var(--clr-primary);">Lihat semua tugas & proyek &rarr;</a>
        </div>
    <?php endif; ?>
</div>

<!-- 3. Rincian Kuis Otomatis -->
<div class="section-title-row"><h2 class="mt-0" style="font-size: 1.25rem; font-weight: 700; color: var(--clr-primary-dark);">Rincian Nilai Kuis (Auto-graded)</h2></div>
<div class="detail-card">
    <?php if (empty($kuis_list)): ?>
        <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 40px 0; text-align: center; color: var(--clr-muted);">
            <!-- Document Icon SVG -->
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color: #cbd5e1; margin-bottom: 12px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
            <p class="empty-state" style="margin: 0; font-size: 0.95rem;">Kamu belum mengerjakan kuis apapun.</p>
            <span style="font-size: 0.85rem; color: var(--clr-muted); margin-top: 4px;">Kuis akan muncul di sini setelah tersedia.</span>
        </div>
    <?php else: ?>
        <table class="nilai-table">
            <thead>
                <tr>
                    <th style="text-align: left; width: 35%;">Kuis</th>
                    <th style="text-align: left; width: 35%;">Kursus</th>
                    <th style="text-align: left; width: 18%;">Waktu Pengerjaan</th>
                    <th style="text-align: center; width: 12%;">Nilai</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($kuis_list as $k): ?>
                    <tr>
                        <td><strong style="color: var(--clr-primary-dark);"><?= e($k['kuis_judul']) ?></strong></td>
                        <td><?= e($k['kursus_judul']) ?></td>
                        <td style="font-size: 0.85rem; color: var(--clr-muted);"><?= format_tanggal($k['submitted_at']) ?></td>
                        <td style="text-align: center; font-size: 1.05rem; font-weight: 700; color: #166534;"><?= $k['nilai'] ?>/100</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
