<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$base_url = '../';

$total_siswa = $pdo->query("SELECT COUNT(*) c FROM users WHERE role='siswa'")->fetch()['c'];
$total_instruktur = $pdo->query("SELECT COUNT(*) c FROM users WHERE role='instruktur'")->fetch()['c'];
$total_kursus = $pdo->query("SELECT COUNT(*) c FROM kursus")->fetch()['c'];
$total_tugas = $pdo->query("SELECT COUNT(*) c FROM tugas")->fetch()['c'];

// 1. Kursus Teraktif (Berdasarkan jumlah siswa terdaftar)
$kursus_teraktif = $pdo->query("SELECT k.*, u.nama AS instruktur_nama,
    (SELECT COUNT(*) FROM enrollments e WHERE e.kursus_id = k.id) AS jumlah_siswa
    FROM kursus k JOIN users u ON k.instruktur_id = u.id
    ORDER BY jumlah_siswa DESC LIMIT 5")->fetchAll();

// 2. Analitik Kursus (Rata-rata Progress & Nilai Akhir)
$all_kursus = $pdo->query("SELECT k.*, u.nama AS instruktur_nama FROM kursus k JOIN users u ON k.instruktur_id = u.id ORDER BY k.judul ASC")->fetchAll();
$kursus_analitik = [];
foreach ($all_kursus as $k) {
    $stmt_e = $pdo->prepare("SELECT siswa_id FROM enrollments WHERE kursus_id = ?");
    $stmt_e->execute([$k['id']]);
    $students = $stmt_e->fetchAll();
    
    $total_p = 0;
    $total_g = 0;
    $cnt = count($students);
    foreach ($students as $st) {
        $total_p += hitung_progress($pdo, $st['siswa_id'], $k['id']);
        $total_g += hitung_nilai_akhir($pdo, $st['siswa_id'], $k['id']);
    }
    $avg_progress = $cnt > 0 ? round($total_p / $cnt) : 0;
    $avg_grade = $cnt > 0 ? round($total_g / $cnt, 1) : 0;
    
    $kursus_analitik[] = [
        'id' => $k['id'],
        'judul' => $k['judul'],
        'instruktur' => $k['instruktur_nama'],
        'jumlah_siswa' => $cnt,
        'avg_progress' => $avg_progress,
        'avg_grade' => $avg_grade
    ];
}

// 3. Siswa yang Stuck (Enrolled >= 7 hari, Progress < 30%)
$stmt_stuck = $pdo->query("SELECT e.siswa_id, e.kursus_id, e.enrolled_at, u.nama as siswa_nama, u.email as siswa_email, k.judul as kursus_judul 
    FROM enrollments e 
    JOIN users u ON e.siswa_id = u.id 
    JOIN kursus k ON e.kursus_id = k.id
    WHERE e.enrolled_at <= DATE_SUB(NOW(), INTERVAL 7 DAY) 
    ORDER BY e.enrolled_at ASC");
$all_enrolled_stuck = $stmt_stuck->fetchAll();
$stuck_students = [];
foreach ($all_enrolled_stuck as $es) {
    $prog = hitung_progress($pdo, $es['siswa_id'], $es['kursus_id']);
    if ($prog < 30) {
        $es['progress'] = $prog;
        $stuck_students[] = $es;
    }
}

$page_title = 'Dashboard Admin';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-top: 40px; margin-bottom: 24px;">
    <div>
        <h1 style="font-size: 1.8rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Dashboard Admin</h1>
        <p class="page-subtitle" style="margin: 4px 0 0 0; color: var(--clr-muted); font-size: 0.95rem;">Ringkasan analitik dan laporan keseluruhan sistem kursus online.</p>
    </div>
</div>

<!-- Stat Grid -->
<div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 32px;">
    <!-- Stat 1: Total Siswa -->
    <div class="stat-card" style="display: flex; flex-direction: column; justify-content: space-between; padding: 24px; border-radius: 12px; height: 140px; box-shadow: var(--shadow); border: 1px solid var(--clr-border);">
        <div style="display: flex; justify-content: space-between; align-items: start;">
            <div>
                <div class="num" style="font-size: 2rem; font-weight: 700; color: var(--clr-primary-dark); line-height: 1;"><?= $total_siswa ?></div>
                <div class="label" style="font-size: 0.85rem; color: var(--clr-muted); font-weight: 600; margin-top: 8px;">Total Siswa</div>
            </div>
            <div style="background: var(--clr-primary-light); color: var(--clr-primary); padding: 10px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
            </div>
        </div>
        <a href="users.php?role=siswa" class="stat-card-link" style="font-size: 0.85rem; font-weight: 700; color: var(--clr-primary); text-decoration: none;">Kelola Siswa &rarr;</a>
    </div>

    <!-- Stat 2: Total Instruktur -->
    <div class="stat-card" style="display: flex; flex-direction: column; justify-content: space-between; padding: 24px; border-radius: 12px; height: 140px; box-shadow: var(--shadow); border: 1px solid var(--clr-border);">
        <div style="display: flex; justify-content: space-between; align-items: start;">
            <div>
                <div class="num" style="font-size: 2rem; font-weight: 700; color: var(--clr-primary-dark); line-height: 1;"><?= $total_instruktur ?></div>
                <div class="label" style="font-size: 0.85rem; color: var(--clr-muted); font-weight: 600; margin-top: 8px;">Total Instruktur</div>
            </div>
            <div style="background: var(--clr-primary-light); color: var(--clr-primary); padding: 10px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><polyline points="17 11 19 13 23 9"></polyline></svg>
            </div>
        </div>
        <a href="users.php?role=instruktur" class="stat-card-link" style="font-size: 0.85rem; font-weight: 700; color: var(--clr-primary); text-decoration: none;">Kelola Instruktur &rarr;</a>
    </div>

    <!-- Stat 3: Total Kursus -->
    <div class="stat-card" style="display: flex; flex-direction: column; justify-content: space-between; padding: 24px; border-radius: 12px; height: 140px; box-shadow: var(--shadow); border: 1px solid var(--clr-border);">
        <div style="display: flex; justify-content: space-between; align-items: start;">
            <div>
                <div class="num" style="font-size: 2rem; font-weight: 700; color: var(--clr-primary-dark); line-height: 1;"><?= $total_kursus ?></div>
                <div class="label" style="font-size: 0.85rem; color: var(--clr-muted); font-weight: 600; margin-top: 8px;">Total Kursus</div>
            </div>
            <div style="background: var(--clr-primary-light); color: var(--clr-primary); padding: 10px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>
            </div>
        </div>
        <a href="kursus.php" class="stat-card-link" style="font-size: 0.85rem; font-weight: 700; color: var(--clr-primary); text-decoration: none;">Kelola Kursus &rarr;</a>
    </div>

    <!-- Stat 4: Total Tugas -->
    <div class="stat-card" style="display: flex; flex-direction: column; justify-content: space-between; padding: 24px; border-radius: 12px; height: 140px; box-shadow: var(--shadow); border: 1px solid var(--clr-border);">
        <div style="display: flex; justify-content: space-between; align-items: start;">
            <div>
                <div class="num" style="font-size: 2rem; font-weight: 700; color: var(--clr-primary-dark); line-height: 1;"><?= $total_tugas ?></div>
                <div class="label" style="font-size: 0.85rem; color: var(--clr-muted); font-weight: 600; margin-top: 8px;">Total Tugas</div>
            </div>
            <div style="background: var(--clr-primary-light); color: var(--clr-primary); padding: 10px; border-radius: 10px; display: flex; align-items: center; justify-content: center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
            </div>
        </div>
        <span style="font-size: 0.85rem; font-weight: 700; color: var(--clr-muted);">Statistik Sistem</span>
    </div>
</div>

<div class="dashboard-layout" style="display: grid; grid-template-columns: 2.2fr 1fr; gap: 28px; align-items: start; margin-bottom: 40px;">
    <!-- LEFT COLUMN -->
    <div style="display: flex; flex-direction: column; gap: 28px;">
        <!-- Card: Analitik Kursus -->
        <div class="detail-card" style="padding: 24px; border-radius: 16px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); background: #fff;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0 0 16px; display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-primary);"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                Rerata Progress &amp; Nilai per Kursus
            </h2>
            <?php if (empty($kursus_analitik)): ?>
                <p class="empty-state" style="padding: 20px; text-align: center; color: var(--clr-muted);">Belum ada data kursus.</p>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--clr-border); color: var(--clr-primary-dark); font-weight: 700;">
                                <th style="padding: 12px 8px;">Mata Kuliah</th>
                                <th style="padding: 12px 8px;">Instruktur</th>
                                <th style="padding: 12px 8px;">Jumlah Siswa</th>
                                <th style="padding: 12px 8px;">Rerata Progress</th>
                                <th style="padding: 12px 8px; text-align: right;">Rerata Nilai</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($kursus_analitik as $ka): ?>
                                <tr style="border-bottom: 1px solid #f1f5f9; transition: background 0.15s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
                                    <td style="padding: 12px 8px;"><strong><?= e($ka['judul']) ?></strong></td>
                                    <td style="padding: 12px 8px; color: #475569;"><?= e($ka['instruktur']) ?></td>
                                    <td style="padding: 12px 8px;"><span class="badge" style="background: var(--clr-primary-light); color: var(--clr-primary); font-weight: 600; padding: 4px 8px; border-radius: 6px; font-size: 0.75rem;"><?= $ka['jumlah_siswa'] ?> Siswa</span></td>
                                    <td style="padding: 12px 8px;">
                                        <span style="font-weight: 700; color: var(--clr-primary-dark);"><?= $ka['avg_progress'] ?>%</span>
                                        <div class="progress-track" style="margin-top: 6px; max-width: 120px; height: 6px; background: #e2e8f0; border-radius: 999px; overflow: hidden;">
                                            <div class="progress-fill" style="width: <?= $ka['avg_progress'] ?>%; height: 100%; background: var(--clr-primary); border-radius: 999px;"></div>
                                        </div>
                                    </td>
                                    <td style="padding: 12px 8px; text-align: right;"><strong style="color: var(--clr-success); font-size: 0.95rem;"><?= $ka['avg_grade'] ?></strong><span style="font-size: 0.8rem; color: var(--clr-muted);">/100</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Card: Kursus Teraktif -->
        <div class="detail-card" style="padding: 24px; border-radius: 16px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); background: #fff;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0 0 16px; display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-primary);"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path></svg>
                Kursus Teraktif (Peminat Terbanyak)
            </h2>
            <?php if (empty($kursus_teraktif)): ?>
                <p class="empty-state" style="padding: 20px; text-align: center; color: var(--clr-muted);">Belum ada data pendaftaran.</p>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
                        <thead>
                            <tr style="border-bottom: 2px solid var(--clr-border); color: var(--clr-primary-dark); font-weight: 700;">
                                <th style="padding: 12px 8px;">Mata Kuliah</th>
                                <th style="padding: 12px 8px;">Instruktur</th>
                                <th style="padding: 12px 8px; text-align: right;">Jumlah Siswa Terdaftar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($kursus_teraktif as $k): ?>
                                <tr style="border-bottom: 1px solid #f1f5f9; transition: background 0.15s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
                                    <td style="padding: 12px 8px;"><strong><?= e($k['judul']) ?></strong></td>
                                    <td style="padding: 12px 8px; color: #475569;"><?= e($k['instruktur_nama']) ?></td>
                                    <td style="padding: 12px 8px; text-align: right;"><span class="badge" style="background: #eff6ff; color: #1e40af; font-weight: 700; padding: 5px 10px; border-radius: 999px; font-size: 0.75rem; border: 1px solid #dbeafe;"><?= $k['jumlah_siswa'] ?> Siswa</span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- RIGHT COLUMN -->
    <div style="display: flex; flex-direction: column; gap: 28px;">
        <!-- Quick Actions Card -->
        <div class="detail-card" style="padding: 24px; border-radius: 16px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); background: #fff;">
            <h2 style="font-size: 1.2rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0 0 16px; display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="color: var(--clr-primary);"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
                Pintasan Aksi Cepat
            </h2>
            <div style="display: flex; flex-direction: column; gap: 12px;">
                <a href="users.php" class="btn btn-outline" style="text-align: left; padding: 12px; border-radius: 8px; font-weight: 600; display: flex; align-items: center; gap: 10px; transition: all 0.2s; font-size: 0.85rem;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><line x1="19" y1="8" x2="19" y2="14"></line><line x1="16" y1="11" x2="22" y2="11"></line></svg>
                    Kelola / Tambah Pengguna
                </a>
                <a href="kursus.php" class="btn btn-outline" style="text-align: left; padding: 12px; border-radius: 8px; font-weight: 600; display: flex; align-items: center; gap: 10px; transition: all 0.2s; font-size: 0.85rem;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path></svg>
                    Kelola / Buat Kursus Baru
                </a>
                <a href="../pengaturan_akun.php" class="btn btn-outline" style="text-align: left; padding: 12px; border-radius: 8px; font-weight: 600; display: flex; align-items: center; gap: 10px; transition: all 0.2s; font-size: 0.85rem;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                    Ubah Profil Admin
                </a>
            </div>
        </div>

        <!-- Card: Siswa Stuck -->
        <div class="detail-card" style="padding: 24px; border-radius: 16px; box-shadow: var(--shadow); border: 1px solid #fee2e2; background: #fff8f8;">
            <h2 style="font-size: 1.25rem; font-weight: 700; color: #b91c1c; margin: 0 0 8px; display: flex; align-items: center; gap: 10px;">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                Siswa Stuck
            </h2>
            <p style="font-size: 0.8rem; color: #7f1d1d; margin: 0 0 16px;">Siswa yang sudah terdaftar &gt;= 7 hari namun progress materi masih di bawah 30%.</p>
            <?php if (empty($stuck_students)): ?>
                <div style="background: #f0fdf4; border: 1px solid #bbf7d0; color: #16a54a; padding: 12px; border-radius: 8px; font-weight: 600; text-align: center; font-size: 0.85rem;">
                    Bagus! Tidak ada siswa yang stuck saat ini. 🎉
                </div>
            <?php else: ?>
                <div style="display: flex; flex-direction: column; gap: 12px;">
                    <?php foreach ($stuck_students as $ss): ?>
                        <div style="background: #fff; border: 1px solid #fca5a5; border-radius: 12px; padding: 14px; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                            <div style="font-weight: 700; color: var(--clr-primary-dark); font-size: 0.9rem;"><?= e($ss['siswa_nama']) ?></div>
                            <div style="font-size: 0.75rem; color: var(--clr-muted); margin-top: 2px;"><?= e($ss['siswa_email']) ?></div>
                            <div style="font-size: 0.8rem; font-weight: 600; color: #b91c1c; margin-top: 8px;">
                                Kelas: <?= e($ss['kursus_judul']) ?>
                            </div>
                            <div style="margin-top: 8px; display: flex; align-items: center; justify-content: space-between;">
                                <span style="font-size: 0.75rem; color: var(--clr-muted);">Bergabung: <?= format_tanggal($ss['enrolled_at'], 'd M Y') ?></span>
                                <span class="badge" style="background: #fef2f2; color: #ef4444; border: 1px solid #fee2e2; font-weight: 700; font-size: 0.75rem; padding: 3px 8px; border-radius: 6px;"><?= $ss['progress'] ?>% Progress</span>
                            </div>
                            <div class="progress-track" style="margin-top: 6px; height: 5px; background: #fee2e2; border-radius: 999px; overflow: hidden;">
                                <div class="progress-fill" style="width: <?= $ss['progress'] ?>%; height: 100%; background: #ef4444; border-radius: 999px;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
