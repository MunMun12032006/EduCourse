<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('instruktur');
$base_url = '../';
$uid = $_SESSION['user_id'];

// --- Stat counters ---
$stmt = $pdo->prepare("SELECT COUNT(*) c FROM kursus WHERE instruktur_id = ?");
$stmt->execute([$uid]);
$total_kursus = $stmt->fetch()['c'];

$stmt = $pdo->prepare("SELECT COUNT(DISTINCT e.siswa_id) c FROM enrollments e
    JOIN kursus k ON e.kursus_id = k.id WHERE k.instruktur_id = ?");
$stmt->execute([$uid]);
$total_siswa = $stmt->fetch()['c'];

$stmt = $pdo->prepare("SELECT COUNT(*) c FROM submisi_tugas s
    JOIN tugas t ON s.tugas_id = t.id JOIN kursus k ON t.kursus_id = k.id
    WHERE k.instruktur_id = ? AND s.nilai IS NULL");
$stmt->execute([$uid]);
$menunggu_nilai = $stmt->fetch()['c'];

// Total Kuis Aktif
$stmt = $pdo->prepare("SELECT COUNT(*) c FROM kuis k JOIN kursus k2 ON k.kursus_id = k2.id WHERE k2.instruktur_id = ?");
$stmt->execute([$uid]);
$total_kuis = $stmt->fetch()['c'];

// Rata-rata Kehadiran Seluruh Siswa
$stmt = $pdo->prepare("SELECT COUNT(*) c FROM presensi_sesi WHERE kursus_id IN (SELECT id FROM kursus WHERE instruktur_id = ?)");
$stmt->execute([$uid]);
$total_sesi_dosen = $stmt->fetch()['c'];

if ($total_sesi_dosen > 0) {
    // Total enrollment records * total sessions
    $stmt = $pdo->prepare("SELECT COUNT(*) c FROM enrollments e WHERE e.kursus_id IN (SELECT id FROM kursus WHERE instruktur_id = ?)");
    $stmt->execute([$uid]);
    $total_possible_presences = (int)$stmt->fetch()['c'] * $total_sesi_dosen;

    if ($total_possible_presences > 0) {
        $stmt = $pdo->prepare("SELECT COUNT(*) c FROM presensi_siswa psi 
            JOIN presensi_sesi ps ON psi.sesi_id = ps.id
            JOIN kursus k ON ps.kursus_id = k.id
            WHERE k.instruktur_id = ? AND psi.status = 'Hadir'");
        $stmt->execute([$uid]);
        $total_hadir_dosen = $stmt->fetch()['c'];
        $avg_kehadiran_kelas = round(($total_hadir_dosen / $total_possible_presences) * 100);
    } else {
        $avg_kehadiran_kelas = 100;
    }
} else {
    $avg_kehadiran_kelas = 100;
}

// --- Kursus list ---
$stmt = $pdo->prepare("SELECT k.*,
    (SELECT COUNT(*) FROM enrollments e WHERE e.kursus_id = k.id) AS jumlah_siswa,
    (SELECT COUNT(*) FROM materi m WHERE m.kursus_id = k.id) AS jumlah_materi,
    (SELECT COUNT(*) FROM tugas t WHERE t.kursus_id = k.id) AS jumlah_tugas
    FROM kursus k WHERE k.instruktur_id = ? ORDER BY k.created_at DESC");
$stmt->execute([$uid]);
$kursus_saya = $stmt->fetchAll();

// --- Tugas menunggu penilaian (limit 5 untuk ringkasan dashboard) ---
$stmt = $pdo->prepare("SELECT s.*, t.judul AS tugas_judul, t.kategori, k.judul AS kursus_judul,
    u.nama AS siswa_nama, s.submitted_at, k.id AS kursus_id
    FROM submisi_tugas s
    JOIN tugas t ON s.tugas_id = t.id
    JOIN kursus k ON t.kursus_id = k.id
    JOIN users u ON s.siswa_id = u.id
    WHERE k.instruktur_id = ? AND s.nilai IS NULL
    ORDER BY s.submitted_at DESC LIMIT 5");
$stmt->execute([$uid]);
$tugas_menunggu = $stmt->fetchAll();

$page_title = 'Dashboard Instruktur';
include __DIR__ . '/../includes/header.php';
?>

<style>
/* ---- Consistent layout with siswa dashboard ---- */
.instruktur-kursus-card {
    background: var(--clr-card);
    border: 1px solid var(--clr-border);
    border-radius: 14px;
    padding: 22px 22px 18px;
    box-shadow: var(--shadow);
    display: flex;
    flex-direction: column;
    gap: 10px;
    transition: transform 0.18s, box-shadow 0.18s;
    position: relative;
    overflow: hidden;
}
.instruktur-kursus-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: linear-gradient(90deg, var(--clr-primary), #3b82f6);
}
.instruktur-kursus-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 24px rgba(15,30,54,0.09);
}
.instruktur-kursus-title {
    font-size: 1rem;
    font-weight: 700;
    color: var(--clr-primary-dark);
    line-height: 1.4;
    margin: 0;
}
.instruktur-kursus-desc {
    font-size: 0.88rem;
    color: var(--clr-muted);
    line-height: 1.5;
    margin: 0;
    flex-grow: 1;
}
.instruktur-kursus-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 2px;
}
.meta-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 0.78rem;
    font-weight: 600;
    color: var(--clr-muted);
    background: #f1f5f9;
    border-radius: 6px;
    padding: 3px 9px;
}
.meta-chip svg { flex-shrink: 0; }

/* --- Pending task items --- */
.agenda-instruktur-panel {
    background: var(--clr-card);
    border: 1px solid var(--clr-border);
    border-radius: 16px;
    box-shadow: var(--shadow);
    overflow: hidden;
}
.agenda-instruktur-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 18px 22px 14px;
    border-bottom: 1px solid var(--clr-border);
}
.agenda-instruktur-header h3 {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--clr-primary-dark);
}
.pending-task-item {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 22px;
    border-bottom: 1px solid var(--clr-border);
    text-decoration: none;
    color: inherit;
    transition: background 0.15s;
}
.pending-task-item:last-child { border-bottom: none; }
.pending-task-item:hover { background: #f8fafc; text-decoration: none; }

.pending-task-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #eff6ff;
    color: var(--clr-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 0.95rem;
    flex-shrink: 0;
}
.pending-task-info { flex-grow: 1; min-width: 0; }
.pending-task-name {
    font-weight: 600;
    font-size: 0.9rem;
    color: var(--clr-primary-dark);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.pending-task-sub {
    font-size: 0.78rem;
    color: var(--clr-muted);
    margin-top: 2px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.pending-task-badge {
    display: inline-block;
    padding: 3px 9px;
    border-radius: 6px;
    font-size: 0.72rem;
    font-weight: 700;
    background: #fff8e1;
    color: #b45309;
    flex-shrink: 0;
}
.pending-empty {
    text-align: center;
    padding: 40px 20px;
    color: var(--clr-muted);
    font-size: 0.92rem;
}
.pending-task-list {
    max-height: 380px;
    overflow-y: auto;
}
.pending-task-list::-webkit-scrollbar {
    width: 6px;
}
.pending-task-list::-webkit-scrollbar-track {
    background: transparent;
}
.pending-task-list::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 3px;
}
.pending-task-list::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}
</style>

<!-- ===== PAGE HEAD ===== -->
<div class="page-head" style="margin-top: 50px;">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin-bottom: 8px;">Halo, <?= e($_SESSION['user_nama']) ?> 👋</h1>
        <p class="page-subtitle" style="margin-top: 1px; font-size: 1.1rem; color: var(--clr-muted);">Berikut ringkasan aktivitas kursus yang kamu ajar.</p>
    </div>
</div>

<!-- ===== STAT CARDS ===== -->
<div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));">
    <div class="stat-card">
        <div>
            <div class="num"><?= $total_kursus ?></div>
            <div class="label">Kursus Aktif</div>
        </div>
        <a href="kursus.php" class="stat-card-link">Kelola semua &rarr;</a>
    </div>
    <div class="stat-card">
        <div>
            <div class="num"><?= $total_siswa ?></div>
            <div class="label">Total Siswa Terdaftar</div>
        </div>
        <a href="kursus.php" class="stat-card-link">Lihat kursus &rarr;</a>
    </div>
    <div class="stat-card" style="<?= $menunggu_nilai > 0 ? 'border-left: 3px solid #f59e0b;' : '' ?>">
        <div>
            <div class="num" style="<?= $menunggu_nilai > 0 ? 'color:#b45309;' : '' ?>"><?= $menunggu_nilai ?></div>
            <div class="label">Tugas Menunggu Dinilai</div>
        </div>
        <a href="perlu_dinilai.php" class="stat-card-link">Nilai sekarang &rarr;</a>
    </div>
</div>

<!-- ===== KURSUS SAYA ===== -->
<div class="section-title-row" style="display: flex; align-items: center; justify-content: space-between; margin: 30px 0 14px;">
    <h2 class="mt-0" style="font-size: 1.3rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Kursus Saya</h2>
    <a href="kursus.php" class="stat-card-link" style="margin-top: 0; font-size: 0.9rem;">Kelola semua &rarr;</a>
</div>

<?php if (empty($kursus_saya)): ?>
    <div class="calendar-card" style="padding: 40px; text-align: center;">
        <p class="empty-state">Kamu belum membuat kursus. <a href="kursus.php">Buat sekarang</a>.</p>
    </div>
<?php else: ?>
    <div class="card-grid">
        <?php foreach ($kursus_saya as $k): ?>
        <div class="instruktur-kursus-card">
            <p class="instruktur-kursus-title"><?= e($k['judul']) ?></p>
            <p class="instruktur-kursus-desc"><?= e(mb_strimwidth($k['deskripsi'] ?? '—', 0, 110, '...')) ?></p>
            <div class="instruktur-kursus-meta">
                <!-- Siswa -->
                <span class="meta-chip">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <?= $k['jumlah_siswa'] ?> siswa
                </span>
                <!-- Materi -->
                <span class="meta-chip">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                    <?= $k['jumlah_materi'] ?> materi
                </span>
                <!-- Tugas -->
                <span class="meta-chip">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <?= $k['jumlah_tugas'] ?> tugas
                </span>
            </div>
            <div style="display:flex; gap:8px; margin-top: 4px;">
                <a href="kursus_detail.php?id=<?= $k['id'] ?>" class="btn btn-primary btn-sm btn-block" style="flex:1; text-align:center; border-radius:8px; padding: 8px 12px; font-size: 0.88rem;">Kelola Kursus</a>

            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- ===== TUGAS MENUNGGU PENILAIAN (RINGKASAN) ===== -->
<div id="tugas-section" class="section-title-row" style="display: flex; align-items: center; justify-content: space-between; margin: 36px 0 14px;">
    <h2 class="mt-0" style="font-size: 1.3rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">
        Tugas Menunggu Penilaian
        <?php if ($menunggu_nilai > 0): ?>
            <span style="display:inline-block; margin-left:8px; background:#ef4444; color:#fff; font-size:0.72rem; font-weight:700; border-radius:999px; padding: 2px 8px; vertical-align: middle;"><?= $menunggu_nilai ?></span>
        <?php endif; ?>
    </h2>
    <a href="perlu_dinilai.php" class="stat-card-link" style="margin-top: 0; font-size: 0.9rem;">Lihat Semua &rarr;</a>
</div>

<div class="agenda-instruktur-panel" style="margin-bottom: 40px;">
    <?php if (empty($tugas_menunggu)): ?>
        <div class="pending-empty">
            <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color: #cbd5e1; margin-bottom: 10px; display: block; margin-left: auto; margin-right: auto;"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            Semua tugas sudah dinilai. Kerja bagus!
        </div>
    <?php else: ?>
        <div class="pending-task-list">
            <?php foreach ($tugas_menunggu as $t): ?>
                <a href="perlu_dinilai.php?open_submisi_id=<?= $t['id'] ?>" class="pending-task-item">
                    <div class="pending-task-avatar">
                        <?= strtoupper(mb_substr($t['siswa_nama'], 0, 1)) ?>
                    </div>
                    <div class="pending-task-info">
                        <div class="pending-task-name"><?= e($t['siswa_nama']) ?> — <?= e($t['tugas_judul']) ?></div>
                        <div class="pending-task-sub">
                            <?= e($t['kursus_judul']) ?> &middot; Dikumpulkan: <?= date('d M Y, H:i', strtotime($t['submitted_at'])) ?>
                        </div>
                    </div>
                    <span class="pending-task-badge"><?= ucfirst(e($t['kategori'] ?? 'tugas')) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

