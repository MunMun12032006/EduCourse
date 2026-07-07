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

// Ambil semua siswa terdaftar
$siswa_stmt = $pdo->prepare("SELECT u.id, u.nama, u.email FROM enrollments e 
    JOIN users u ON e.siswa_id = u.id WHERE e.kursus_id = ? ORDER BY u.nama ASC");
$siswa_stmt->execute([$kursus_id]);
$siswa_list = $siswa_stmt->fetchAll();

// CSV Export Handler
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=rekap-nilai-kursus-' . $kursus_id . '-' . date('Ymd') . '.csv');
    $output = fopen('php://output', 'w');
    // Header CSV
    fputcsv($output, ['Nama Siswa', 'Email', 'Tugas Rata-rata', 'Proyek Rata-rata', 'Kuis Rata-rata', 'Nilai Akhir Berbobot', 'Status']);
    
    foreach ($siswa_list as $s) {
        // Hitung rata-rata tiap kategori
        $st_t = $pdo->prepare("SELECT AVG(s.nilai) as val FROM submisi_tugas s JOIN tugas t ON s.tugas_id = t.id WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'tugas' AND s.nilai IS NOT NULL");
        $st_t->execute([$kursus_id, $s['id']]);
        $avg_tugas = round($st_t->fetch()['val'] ?? 0, 1);

        $st_p = $pdo->prepare("SELECT AVG(s.nilai) as val FROM submisi_tugas s JOIN tugas t ON s.tugas_id = t.id WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'proyek' AND s.nilai IS NOT NULL");
        $st_p->execute([$kursus_id, $s['id']]);
        $avg_proyek = round($st_p->fetch()['val'] ?? 0, 1);

        $st_k = $pdo->prepare("SELECT AVG(ks.nilai) as val FROM kuis_submisi ks JOIN kuis k ON ks.kuis_id = k.id WHERE k.kursus_id = ? AND ks.siswa_id = ?");
        $st_k->execute([$kursus_id, $s['id']]);
        $avg_kuis = round($st_k->fetch()['val'] ?? 0, 1);

        $nilai_akhir = hitung_nilai_akhir($pdo, $s['id'], $kursus_id);
        $progress = hitung_progress($pdo, $s['id'], $kursus_id);
        $status = ($progress === 100 && $nilai_akhir >= ($kursus['nilai_kelulusan'] ?? 70)) ? 'LULUS' : 'BELUM LULUS';

        fputcsv($output, [$s['nama'], $s['email'], $avg_tugas, $avg_proyek, $avg_kuis, $nilai_akhir, $status]);
    }
    fclose($output);
    exit;
}

// Hitung data untuk Grafik Distribusi Nilai (SVG)
$bins = [
    'A (85-100)' => 0,
    'B (70-84)' => 0,
    'C (50-69)' => 0,
    'D/E (0-49)' => 0
];
$recap_grades = [];

foreach ($siswa_list as $s) {
    // Rata-rata per kategori
    $st_t = $pdo->prepare("SELECT AVG(s.nilai) as val FROM submisi_tugas s JOIN tugas t ON s.tugas_id = t.id WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'tugas' AND s.nilai IS NOT NULL");
    $st_t->execute([$kursus_id, $s['id']]);
    $avg_t = round($st_t->fetch()['val'] ?? 0, 1);

    $st_p = $pdo->prepare("SELECT AVG(s.nilai) as val FROM submisi_tugas s JOIN tugas t ON s.tugas_id = t.id WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'proyek' AND s.nilai IS NOT NULL");
    $st_p->execute([$kursus_id, $s['id']]);
    $avg_p = round($st_p->fetch()['val'] ?? 0, 1);

    $st_k = $pdo->prepare("SELECT AVG(ks.nilai) as val FROM kuis_submisi ks JOIN kuis k ON ks.kuis_id = k.id WHERE k.kursus_id = ? AND ks.siswa_id = ?");
    $st_k->execute([$kursus_id, $s['id']]);
    $avg_k = round($st_k->fetch()['val'] ?? 0, 1);

    $nilai_akhir = hitung_nilai_akhir($pdo, $s['id'], $kursus_id);
    $progress = hitung_progress($pdo, $s['id'], $kursus_id);

    $recap_grades[] = [
        'nama' => $s['nama'],
        'email' => $s['email'],
        'tugas' => $avg_t,
        'proyek' => $avg_p,
        'kuis' => $avg_k,
        'nilai_akhir' => $nilai_akhir,
        'progress' => $progress
    ];

    if ($nilai_akhir >= 85) {
        $bins['A (85-100)']++;
    } elseif ($nilai_akhir >= 70) {
        $bins['B (70-84)']++;
    } elseif ($nilai_akhir >= 50) {
        $bins['C (50-69)']++;
    } else {
        $bins['D/E (0-49)']++;
    }
}

$max_bin_count = max(array_values($bins));
$max_bin_count = $max_bin_count > 0 ? $max_bin_count : 1;

$page_title = 'Rekap Nilai Siswa';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Rekap Nilai Akhir &mdash; <?= e($kursus['judul']) ?></h1>
        <p class="page-subtitle">Visualisasi distribusi nilai akhir dan pengelolaan nilai akademik siswa.</p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="kursus_detail.php?id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali</a>
        <a href="rekap_nilai.php?kursus_id=<?= $kursus_id ?>&export=csv" class="btn btn-primary btn-sm">💾 Ekspor CSV</a>
    </div>
</div>

<!-- Visualisasi Grafik Distribusi Nilai (SVG) -->
<div class="card">
    <h3 class="mt-0" style="margin-bottom:18px;">📊 Grafik Distribusi Nilai Akhir</h3>
    
    <?php if (empty($siswa_list)): ?>
        <p class="empty-state">Belum ada siswa terdaftar untuk menampilkan grafik.</p>
    <?php else: ?>
        <div style="max-width:600px; margin:0 auto; padding:10px 0;">
            <!-- Render SVG Barchart Premium -->
            <svg viewBox="0 0 500 240" width="100%" height="auto" style="overflow:visible; font-family:inherit;">
                <!-- Grid Lines -->
                <line x1="100" y1="20" x2="460" y2="20" stroke="#f1f5f9" stroke-width="1" />
                <line x1="100" y1="70" x2="460" y2="70" stroke="#f1f5f9" stroke-width="1" />
                <line x1="100" y1="120" x2="460" y2="120" stroke="#f1f5f9" stroke-width="1" />
                <line x1="100" y1="170" x2="460" y2="170" stroke="#f1f5f9" stroke-width="1" />

                <!-- Bar A -->
                <?php 
                $bar_a_w = ($bins['A (85-100)'] / $max_bin_count) * 320;
                $bar_b_w = ($bins['B (70-84)'] / $max_bin_count) * 320;
                $bar_c_w = ($bins['C (50-69)'] / $max_bin_count) * 320;
                $bar_d_w = ($bins['D/E (0-49)'] / $max_bin_count) * 320;
                ?>
                
                <!-- Bins Text Labels -->
                <text x="15" y="45" font-size="12" fill="#475569" font-weight="600">A (85 - 100)</text>
                <rect x="100" y="30" width="<?= max(5, $bar_a_w) ?>" height="24" rx="4" fill="#10b981" />
                <text x="<?= 110 + $bar_a_w ?>" y="46" font-size="12" font-weight="700" fill="#0f766e"><?= $bins['A (85-100)'] ?> Siswa</text>
                
                <!-- Bar B -->
                <text x="15" y="95" font-size="12" fill="#475569" font-weight="600">B (70 - 84)</text>
                <rect x="100" y="80" width="<?= max(5, $bar_b_w) ?>" height="24" rx="4" fill="#3b82f6" />
                <text x="<?= 110 + $bar_b_w ?>" y="96" font-size="12" font-weight="700" fill="#1d4ed8"><?= $bins['B (70-84)'] ?> Siswa</text>

                <!-- Bar C -->
                <text x="15" y="145" font-size="12" fill="#475569" font-weight="600">C (50 - 69)</text>
                <rect x="100" y="130" width="<?= max(5, $bar_c_w) ?>" height="24" rx="4" fill="#f59e0b" />
                <text x="<?= 110 + $bar_c_w ?>" y="146" font-size="12" font-weight="700" fill="#b45309"><?= $bins['C (50-69)'] ?> Siswa</text>

                <!-- Bar D/E -->
                <text x="15" y="195" font-size="12" fill="#475569" font-weight="600">D/E (0 - 49)</text>
                <rect x="100" y="180" width="<?= max(5, $bar_d_w) ?>" height="24" rx="4" fill="#ef4444" />
                <text x="<?= 110 + $bar_d_w ?>" y="196" font-size="12" font-weight="700" fill="#b91c1c"><?= $bins['D/E (0-49)'] ?> Siswa</text>

                <!-- Base Line -->
                <line x1="100" y1="20" x2="100" y2="220" stroke="#cbd5e1" stroke-width="2" />
            </svg>
        </div>
    <?php endif; ?>
</div>

<!-- Tabel Rekapitulasi Nilai Siswa -->
<div class="section-title-row"><h2 class="mt-0">👥 Rekapitulasi Evaluasi Siswa</h2></div>
<div class="card">
    <?php if (empty($recap_grades)): ?>
        <p class="empty-state">Belum ada siswa terdaftar di kursus ini.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Nama</th><th>Email</th><th>Rerata Tugas</th><th>Rerata Proyek</th><th>Rerata Kuis</th><th>Nilai Akhir</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($recap_grades as $rg): 
                    $l_min = (int) ($kursus['nilai_kelulusan'] ?? 70);
                    $lulus = ($rg['progress'] === 100 && $rg['nilai_akhir'] >= $l_min);
                ?>
                    <tr>
                        <td><strong><?= e($rg['nama']) ?></strong></td>
                        <td><?= e($rg['email']) ?></td>
                        <td><?= $rg['tugas'] ?>/100</td>
                        <td><?= $rg['proyek'] ?>/100</td>
                        <td><?= $rg['kuis'] ?>/100</td>
                        <td><strong style="color:var(--clr-primary); font-size:1.05rem;"><?= $rg['nilai_akhir'] ?>/100</strong></td>
                        <td>
                            <?php if ($lulus): ?>
                                <span class="badge badge-done">Lulus</span>
                            <?php elseif ($rg['progress'] === 100): ?>
                                <span class="badge badge-pending" style="background:#fef2f2; color:#b91c1c;">Gagal (Lulus Kriteria >= <?= $l_min ?>)</span>
                            <?php else: ?>
                                <span class="badge badge-pending">Belajar (<?= $rg['progress'] ?>%)</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
