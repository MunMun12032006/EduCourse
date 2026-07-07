<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

$kursus_id = (int) ($_GET['kursus_id'] ?? 0);
$siswa_id = (int) ($_GET['siswa_id'] ?? 0);

// Verifikasi kepemilikan kursus
$stmt = $pdo->prepare("SELECT * FROM kursus WHERE id = ? AND instruktur_id = ?");
$stmt->execute([$kursus_id, $uid]);
$kursus = $stmt->fetch();

if (!$kursus) {
    flash('error', 'Kursus tidak ditemukan.');
    redirect('kursus.php');
}

// Ambil data siswa
$stmt = $pdo->prepare("SELECT u.*, e.enrolled_at FROM enrollments e
    JOIN users u ON e.siswa_id = u.id
    WHERE e.kursus_id = ? AND e.siswa_id = ?");
$stmt->execute([$kursus_id, $siswa_id]);
$siswa = $stmt->fetch();

if (!$siswa) {
    flash('error', 'Siswa tidak ditemukan dalam kursus ini.');
    redirect("kursus_detail.php?id=$kursus_id&tab=siswa");
}

// Ambil progress & nilai akhir
$progress = hitung_progress($pdo, $siswa_id, $kursus_id);
$nilai_akhir = hitung_nilai_akhir($pdo, $siswa_id, $kursus_id);

// Ambil data sertifikat jika ada
$stmt_cert = $pdo->prepare("SELECT kode_sertifikat FROM sertifikat WHERE kursus_id = ? AND siswa_id = ?");
$stmt_cert->execute([$kursus_id, $siswa_id]);
$cert = $stmt_cert->fetch();

// Fetch logs kehadiran
$stmt_att = $pdo->prepare("SELECT pses.*, m.judul as materi_judul, m.urutan as materi_urutan,
    psi.status, psi.keterangan, psi.waktu_hadir
    FROM presensi_sesi pses
    LEFT JOIN materi m ON pses.materi_id = m.id
    LEFT JOIN presensi_siswa psi ON psi.sesi_id = pses.id AND psi.siswa_id = ?
    WHERE pses.kursus_id = ? ORDER BY pses.tanggal DESC, pses.waktu_mulai DESC");
$stmt_att->execute([$siswa_id, $kursus_id]);
$attendance_logs = $stmt_att->fetchAll();

// Fetch tugas & proyek
$stmt_tgs = $pdo->prepare("SELECT t.*, s.nilai, s.jawaban, s.file_path, s.submitted_at, s.feedback
    FROM tugas t
    LEFT JOIN submisi_tugas s ON s.tugas_id = t.id AND s.siswa_id = ?
    WHERE t.kursus_id = ? ORDER BY t.created_at DESC");
$stmt_tgs->execute([$siswa_id, $kursus_id]);
$tasks_logs = $stmt_tgs->fetchAll();

// Fetch kuis
$stmt_qz = $pdo->prepare("SELECT k.*, ks.nilai, ks.submitted_at
    FROM kuis k
    LEFT JOIN kuis_submisi ks ON ks.kuis_id = k.id AND ks.siswa_id = ?
    WHERE k.kursus_id = ? ORDER BY k.created_at DESC");
$stmt_qz->execute([$siswa_id, $kursus_id]);
$quizzes_logs = $stmt_qz->fetchAll();

$page_title = 'Profil Belajar: ' . $siswa['nama'];
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;"><?= e($siswa['nama']) ?></h1>
        <p class="page-subtitle"><?= e($siswa['email']) ?> &middot; Anggota sejak <?= format_tanggal($siswa['enrolled_at'], 'd M Y') ?></p>
    </div>
    <a href="kursus_detail.php?id=<?= $kursus_id ?>&tab=siswa" class="btn btn-outline btn-sm">&larr; Kembali ke Kelas</a>
</div>

<?php if ($cert): ?>
    <div style="background: #f0fdf4; border: 2px solid var(--clr-success); padding: 16px; border-radius: 12px; margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <div>
            <h3 style="margin: 0 0 4px 0; color: var(--clr-success); font-size: 1.15rem; font-weight: 700;">Siswa Telah Lulus &amp; Meraih Sertifikat</h3>
            <p style="margin: 0; font-size: 0.88rem; color: var(--clr-muted);">Kode Sertifikat Resmi: <strong style="font-family: monospace; font-size:0.9rem; background: #e0f2fe; padding: 2px 6px; border-radius: 4px; color: var(--clr-primary);"><?= e($cert['kode_sertifikat']) ?></strong></p>
        </div>
        <a href="../siswa/sertifikat.php?kursus_id=<?= $kursus_id ?>&siswa_id=<?= $siswa_id ?>" target="_blank" class="btn" style="padding: 10px 18px; border-radius: 8px; font-weight: 600; text-decoration: none; font-size: 0.88rem; background: var(--clr-success); border: none; color: #fff; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;">Lihat &amp; Cetak Sertifikat</a>
    </div>
<?php endif; ?>

<!-- Grid Ringkasan Siswa -->
<div class="course-stats" style="display:grid; grid-template-columns: 1fr 1fr; gap:16px; margin-bottom: 24px;">
    <div class="c-stat-box" style="background:#fff; border: 1px solid var(--clr-border); border-radius:12px; padding:20px; text-align:center;">
        <div class="num" style="font-size:2rem; font-weight:800; color:var(--clr-primary);"><?= $progress ?>%</div>
        <div class="label" style="font-size:0.85rem; color:var(--clr-muted); font-weight:600;">Progres Belajar</div>
    </div>
    <div class="c-stat-box" style="background:#fff; border: 1px solid var(--clr-border); border-radius:12px; padding:20px; text-align:center;">
        <div class="num" style="font-size:2rem; font-weight:800; color:var(--clr-primary);">
            <?= $nilai_akhir !== null ? $nilai_akhir . ' / 100' : '-' ?>
        </div>
        <div class="label" style="font-size:0.85rem; color:var(--clr-muted); font-weight:600;">Nilai Akhir Berbobot</div>
    </div>
</div>

<div class="card-grid" style="grid-template-columns: 2fr 1fr; gap:20px; align-items:start;">
    <!-- Bagian Kiri: Log Tugas & Kuis -->
    <div>
        <!-- Tugas & Proyek -->
        <div class="detail-card">
            <h3 style="margin-top:0; margin-bottom:16px; font-size:1.15rem; color:var(--clr-primary-dark);">Riwayat Pengumpulan Tugas &amp; Proyek</h3>
            <?php if (empty($tasks_logs)): ?>
                <p class="empty-state">Belum ada tugas rilis di kursus ini.</p>
            <?php else: ?>
                <table class="table-premium" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Tugas</th>
                            <th>Kategori</th>
                            <th>Status Pengumpulan</th>
                            <th>Nilai</th>
                            <th>Masukan Instruktur</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tasks_logs as $t): 
                            $submitted = $t['submitted_at'] !== null;
                            $is_late = false;
                            if ($submitted) {
                                $is_late = strtotime($t['submitted_at']) > strtotime($t['deadline']);
                            } else {
                                $is_late = time() > strtotime($t['deadline']);
                            }
                        ?>
                            <tr>
                                <td>
                                    <strong><?= e($t['judul']) ?></strong><br>
                                    <small class="muted">Tenggat: <?= format_tanggal($t['deadline']) ?></small>
                                </td>
                                <td><span class="badge-status category"><?= e(ucfirst($t['kategori'])) ?></span></td>
                                <td>
                                    <?php if ($submitted): ?>
                                        <span class="badge badge-done" style="font-size:0.7rem; padding: 2px 6px;">Dikumpul</span>
                                        <?php if ($is_late): ?>
                                            <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ffcdd2; font-size:0.65rem; padding:1px 4px;">Terlambat</span>
                                        <?php else: ?>
                                            <span class="badge" style="background:#e8f5e9; color:#2e7d32; border:1px solid #c8e6c9; font-size:0.65rem; padding:1px 4px;">Tepat Waktu</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-pending" style="font-size:0.7rem; padding: 2px 6px;">Belum Kumpul</span>
                                        <?php if ($is_late): ?>
                                            <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ffcdd2; font-size:0.65rem; padding:1px 4px;">Terlambat</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong style="font-size:0.92rem;"><?= $t['nilai'] !== null ? $t['nilai'] : '-' ?></strong>
                                </td>
                                <td style="font-size:0.8rem; color:var(--clr-muted);"><?= e($t['feedback'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- Kuis PG -->
        <div class="detail-card">
            <h3 style="margin-top:0; margin-bottom:16px; font-size:1.15rem; color:var(--clr-primary-dark);">Percobaan Kuis Pilihan Ganda</h3>
            <?php if (empty($quizzes_logs)): ?>
                <p class="empty-state">Belum ada kuis rilis di kursus ini.</p>
            <?php else: ?>
                <table class="table-premium" style="width:100%;">
                    <thead>
                        <tr>
                            <th>Kuis</th>
                            <th>Waktu Pengerjaan</th>
                            <th>Skor Kuis</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($quizzes_logs as $q): ?>
                            <tr>
                                <td><strong><?= e($q['judul']) ?></strong></td>
                                <td style="font-size:0.85rem; color:var(--clr-muted);"><?= $q['submitted_at'] ? format_tanggal($q['submitted_at']) : '-' ?></td>
                                <td>
                                    <strong style="font-size:0.95rem;"><?= $q['nilai'] !== null ? $q['nilai'] . ' / 100' : 'Belum mengerjakan' ?></strong>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Bagian Kanan: Log Kehadiran -->
    <div>
        <div class="detail-card">
            <h3 style="margin-top:0; margin-bottom:16px; font-size:1.15rem; color:var(--clr-primary-dark);">Log Kehadiran Siswa</h3>
            <?php if (empty($attendance_logs)): ?>
                <p class="empty-state">Belum ada sesi presensi dibuat.</p>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:12px;">
                    <?php foreach ($attendance_logs as $a): 
                        $status = $a['status'] ?? 'Alpa';
                    ?>
                        <div style="padding:10px 12px; border:1px solid var(--clr-border); border-radius:8px; background:#f8fafc;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                                <strong style="font-size:0.88rem; color:var(--clr-primary-dark);"><?= e($a['judul']) ?></strong>
                                <?php if ($status === 'Hadir'): ?>
                                    <span class="badge badge-done" style="font-size:0.65rem; padding: 2px 6px;">Hadir</span>
                                <?php elseif ($status === 'Sakit'): ?>
                                    <span class="badge" style="background:#fff3e0; color:#e65100; border:1px solid #ffe0b2; font-size:0.65rem; padding: 2px 6px;">Sakit</span>
                                <?php elseif ($status === 'Izin'): ?>
                                    <span class="badge" style="background:#e3f2fd; color:#0d47a1; border:1px solid #bbdefb; font-size:0.65rem; padding: 2px 6px;">Izin</span>
                                <?php else: ?>
                                    <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ffcdd2; font-size:0.65rem; padding: 2px 6px;">Alpa</span>
                                <?php endif; ?>
                            </div>
                            <span style="font-size:0.75rem; color:var(--clr-muted); display:block;">Tanggal: <?= format_tanggal($a['tanggal'], 'd M Y') ?></span>
                            <?php if (!empty($a['keterangan'])): ?>
                                <small class="muted" style="font-size:0.75rem; display:block; margin-top:2px;">Ket: "<?= e($a['keterangan']) ?>"</small>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
