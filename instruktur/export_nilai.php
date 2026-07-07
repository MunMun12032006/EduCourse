<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');

$kursus_id = (int) ($_GET['kursus_id'] ?? 0);
$uid = $_SESSION['user_id'];

// Verifikasi kepemilikan kursus
$stmt = $pdo->prepare("SELECT * FROM kursus WHERE id = ? AND instruktur_id = ?");
$stmt->execute([$kursus_id, $uid]);
$kursus = $stmt->fetch();

if (!$kursus) {
    die("Akses ditolak atau kursus tidak ditemukan.");
}

// Ambil bobot komponen
$w_tugas = (int) $kursus['bobot_tugas'];
$w_kuis = (int) $kursus['bobot_kuis'];
$w_proyek = (int) $kursus['bobot_proyek'];

// Set header unduhan CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="rekap_nilai_' . str_replace(' ', '_', $kursus['judul']) . '.csv"');

$output = fopen('php://output', 'w');

// BOM UTF-8 agar Excel membaca karakter khusus dengan benar
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Header baris tabel
fputcsv($output, [
    'Nama Mahasiswa',
    'Email',
    'Tanggal Bergabung',
    'Progress Belajar (%)',
    'Rata-rata Tugas (' . $w_tugas . '%)',
    'Rata-rata Kuis (' . $w_kuis . '%)',
    'Rata-rata Proyek (' . $w_proyek . '%)',
    'Nilai Akhir'
]);

// Ambil seluruh siswa terdaftar
$siswa_list = $pdo->prepare("SELECT u.id, u.nama, u.email, e.enrolled_at FROM enrollments e
    JOIN users u ON e.siswa_id = u.id WHERE e.kursus_id = ? ORDER BY u.nama ASC");
$siswa_list->execute([$kursus_id]);
$students = $siswa_list->fetchAll();

foreach ($students as $s) {
    $progress = hitung_progress($pdo, $s['id'], $kursus_id);
    
    // Rata-rata Tugas
    $stmt_t = $pdo->prepare("SELECT AVG(s.nilai) as avg_val FROM submisi_tugas s 
        JOIN tugas t ON s.tugas_id = t.id 
        WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'tugas' AND s.nilai IS NOT NULL");
    $stmt_t->execute([$kursus_id, $s['id']]);
    $avg_t = $stmt_t->fetch()['avg_val'];
    $avg_t_val = $avg_t !== null ? round((float)$avg_t, 1) : '-';

    // Rata-rata Kuis
    $stmt_k = $pdo->prepare("SELECT AVG(ks.nilai) as avg_val FROM kuis_submisi ks 
        JOIN kuis k ON ks.kuis_id = k.id 
        WHERE k.kursus_id = ? AND ks.siswa_id = ?");
    $stmt_k->execute([$kursus_id, $s['id']]);
    $avg_k = $stmt_k->fetch()['avg_val'];
    $avg_k_val = $avg_k !== null ? round((float)$avg_k, 1) : '-';

    // Rata-rata Proyek
    $stmt_p = $pdo->prepare("SELECT AVG(s.nilai) as avg_val FROM submisi_tugas s 
        JOIN tugas t ON s.tugas_id = t.id 
        WHERE t.kursus_id = ? AND s.siswa_id = ? AND t.kategori = 'proyek' AND s.nilai IS NOT NULL");
    $stmt_p->execute([$kursus_id, $s['id']]);
    $avg_p = $stmt_p->fetch()['avg_val'];
    $avg_p_val = $avg_p !== null ? round((float)$avg_p, 1) : '-';

    $nilai_akhir = hitung_nilai_akhir($pdo, $s['id'], $kursus_id);
    $nilai_akhir_val = $nilai_akhir !== null ? $nilai_akhir : 'Belum dinilai';

    fputcsv($output, [
        $s['nama'],
        $s['email'],
        date('d M Y H:i', strtotime($s['enrolled_at'])),
        $progress . '%',
        $avg_t_val,
        $avg_k_val,
        $avg_p_val,
        $nilai_akhir_val
    ]);
}

fclose($output);
exit;
