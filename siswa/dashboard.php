<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('siswa');
$base_url = '../';
$uid = $_SESSION['user_id'];

$kursus_saya = $pdo->prepare("SELECT k.*, u.nama AS instruktur_nama,
    (SELECT COUNT(*) FROM materi m WHERE m.kursus_id = k.id) AS jumlah_materi
    FROM enrollments e JOIN kursus k ON e.kursus_id = k.id
    JOIN users u ON k.instruktur_id = u.id
    WHERE e.siswa_id = ? ORDER BY e.enrolled_at DESC");
$kursus_saya->execute([$uid]);
$kursus_saya = $kursus_saya->fetchAll();

$tugas_mendatang = $pdo->prepare("SELECT t.*, k.judul AS kursus_judul,
    (SELECT COUNT(*) FROM submisi_tugas s WHERE s.tugas_id = t.id AND s.siswa_id = ?) AS sudah_kumpul
    FROM tugas t JOIN kursus k ON t.kursus_id = k.id
    JOIN enrollments e ON e.kursus_id = k.id AND e.siswa_id = ?
    WHERE t.deadline IS NULL OR t.deadline >= NOW()
    ORDER BY t.deadline ASC LIMIT 5");
$tugas_mendatang->execute([$uid, $uid]);
$tugas_mendatang = $tugas_mendatang->fetchAll();

$total_progress = 0;
$jumlah_kursus_dihitung = 0;
foreach ($kursus_saya as $k) {
    $total_progress += hitung_progress($pdo, $uid, $k['id']);
    $jumlah_kursus_dihitung++;
}
$rata_progress = $jumlah_kursus_dihitung > 0 ? round($total_progress / $jumlah_kursus_dihitung) : 0;

// active quizzes for student
$stmt_q_active = $pdo->prepare("SELECT COUNT(*) c FROM kuis k 
    JOIN enrollments e ON k.kursus_id = e.kursus_id 
    WHERE e.siswa_id = ?");
$stmt_q_active->execute([$uid]);
$total_kuis_aktif = $stmt_q_active->fetch()['c'];

// average quiz score
$stmt_q_avg = $pdo->prepare("SELECT AVG(nilai) avg_val FROM kuis_submisi WHERE siswa_id = ?");
$stmt_q_avg->execute([$uid]);
$avg_kuis_score = $stmt_q_avg->fetch()['avg_val'];
$avg_kuis_score = $avg_kuis_score !== null ? round((float)$avg_kuis_score) : 0;

// average attendance
$stmt_total_pres = $pdo->prepare("SELECT COUNT(*) c FROM presensi_sesi ps 
    JOIN enrollments e ON ps.kursus_id = e.kursus_id 
    WHERE e.siswa_id = ?");
$stmt_total_pres->execute([$uid]);
$total_presensi_sesi = $stmt_total_pres->fetch()['c'];

$stmt_attended = $pdo->prepare("SELECT COUNT(*) c FROM presensi_siswa psi 
    JOIN presensi_sesi ps ON psi.sesi_id = ps.id
    WHERE psi.siswa_id = ? AND psi.status = 'Hadir'");
$stmt_attended->execute([$uid]);
$total_hadir_siswa = $stmt_attended->fetch()['c'];

$persentase_kehadiran = $total_presensi_sesi > 0 ? round(($total_hadir_siswa / $total_presensi_sesi) * 100) : 100;

// --- Calendar parameters and logic ---
$current_month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$current_year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

// Adjust months overflow/underflow
if ($current_month < 1) {
    $current_month = 12;
    $current_year--;
} elseif ($current_month > 12) {
    $current_month = 1;
    $current_year++;
}

// Calculate first day and total days in month
$first_day_timestamp = mktime(0, 0, 0, $current_month, 1, $current_year);
$days_in_month = (int)date('t', $first_day_timestamp);
$start_day_of_week = (int)date('N', $first_day_timestamp); // 1 = Mon, 7 = Sun

// Indonesian month names
$month_names = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
];
$current_month_name = $month_names[$current_month];

// Fetch all task deadlines for the selected month and year
$start_date_str = sprintf('%04d-%02d-01 00:00:00', $current_year, $current_month);
$end_date_str = sprintf('%04d-%02d-%02d 23:59:59', $current_year, $current_month, $days_in_month);

$stmt_calendar_tasks = $pdo->prepare("SELECT t.*, k.judul AS kursus_judul,
    (SELECT COUNT(*) FROM submisi_tugas s WHERE s.tugas_id = t.id AND s.siswa_id = ?) AS sudah_kumpul
    FROM tugas t JOIN kursus k ON t.kursus_id = k.id
    JOIN enrollments e ON e.kursus_id = k.id AND e.siswa_id = ?
    WHERE t.deadline >= ? AND t.deadline <= ?
    ORDER BY t.deadline ASC");
$stmt_calendar_tasks->execute([$uid, $uid, $start_date_str, $end_date_str]);
$calendar_tasks = $stmt_calendar_tasks->fetchAll();

// Group tasks by day
$tasks_by_day = [];
foreach ($calendar_tasks as $t) {
    if ($t['deadline']) {
        $day_num = (int)date('j', strtotime($t['deadline']));
        $tasks_by_day[$day_num][] = $t;
    }
}

// Build calendar cells
$calendar_cells = [];

// Leading blank cells (or previous month placeholder)
for ($i = 1; $i < $start_day_of_week; $i++) {
    $calendar_cells[] = [
        'day' => '',
        'other_month' => true,
        'has_tasks' => false,
        'tasks' => []
    ];
}

// Current month cells
for ($day = 1; $day <= $days_in_month; $day++) {
    $has_tasks = isset($tasks_by_day[$day]);
    $calendar_cells[] = [
        'day' => $day,
        'other_month' => false,
        'has_tasks' => $has_tasks,
        'tasks' => $has_tasks ? $tasks_by_day[$day] : []
    ];
}

// Trailing blank cells
while (count($calendar_cells) % 7 !== 0) {
    $calendar_cells[] = [
        'day' => '',
        'other_month' => true,
        'has_tasks' => false,
        'tasks' => []
    ];
}

$page_title = 'Dashboard Siswa';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-top: 50px;">
    <div>
        <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin-bottom: 8px;">Halo, <?= e($_SESSION['user_nama']) ?> 👏</h1>
        <p class="page-subtitle" style="margin-top: 1px; font-size: 1.1rem; color: var(--clr-muted);">Semangat belajar hari ini <?= e($_SESSION['user_nama']) ?>!</p>
    </div>
</div>

<div class="stat-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));">
    <!-- Stat 1: Kursus Diikuti -->
    <div class="stat-card">
        <div>
            <div class="num"><?= count($kursus_saya) ?></div>
            <div class="label">Kursus Diikuti</div>
        </div>
        <a href="kursus.php" class="stat-card-link">Lihat semua &rarr;</a>
    </div>

    <!-- Stat 2: Rata-rata Progress -->
    <div class="stat-card">
        <div>
            <div class="num"><?= $rata_progress ?>%</div>
            <div class="label">Rata-rata Progress</div>
        </div>
        <a href="kursus.php" class="stat-card-link">Lihat detail &rarr;</a>
    </div>

    <!-- Stat 3: Tugas Mendatang -->
    <div class="stat-card">
        <div>
            <div class="num"><?= count($tugas_mendatang) ?></div>
            <div class="label">Tugas Mendatang</div>
        </div>
        <a href="#calendar-section" class="stat-card-link">Lihat semua &rarr;</a>
    </div>
</div>

<div class="section-title-row" style="display: flex; align-items: center; justify-content: space-between; margin: 30px 0 14px;">
    <h2 class="mt-0" style="font-size: 1.3rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Kursus Saya</h2>
    <a href="kursus.php" class="stat-card-link" style="margin-top: 0; font-size: 0.9rem;">Lihat semua kursus &rarr;</a>
</div>

<?php if (empty($kursus_saya)): ?>
    <div class="calendar-card" style="padding: 40px; text-align: center;"><p class="empty-state">Kamu belum mengikuti kursus apapun. <a href="kursus.php">Jelajahi kursus</a> sekarang.</p></div>
<?php else: ?>
<div class="card-grid">
    <?php foreach ($kursus_saya as $k): $progress = hitung_progress($pdo, $uid, $k['id']); ?>
    <div class="kursus-card">
        <span class="badge-instruktur">Instruktur: <?= e($k['instruktur_nama']) ?></span>
        <h3><?= e($k['judul']) ?></h3>
        <div>
            <div class="progress-label"><?= $progress ?>% selesai &middot; <?= $k['jumlah_materi'] ?> materi</div>
            <div class="progress-track"><div class="progress-fill" style="width:<?= $progress ?>%;"></div></div>
        </div>
        <a href="kursus_detail.php?id=<?= $k['id'] ?>" class="btn-primary">Lanjut Belajar</a>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Bottom Calendar & Agenda Section (Single card) -->
<div id="calendar-section" class="calendar-card">
    <div class="calendar-layout">
        <!-- Calendar Grid Column (Left) -->
        <div class="calendar-grid-container">
            <div class="calendar-header-row">
                <h3>Kalender</h3>
                <div class="calendar-controls">
                    <a href="?month=<?= $current_month - 1 ?>&year=<?= $current_year ?>#calendar-section" class="calendar-nav-btn">&larr;</a>
                    <span class="calendar-month-year"><?= $current_month_name ?> <?= $current_year ?></span>
                    <a href="?month=<?= $current_month + 1 ?>&year=<?= $current_year ?>#calendar-section" class="calendar-nav-btn">&rarr;</a>
                </div>
            </div>
            
            <div class="calendar-weekdays">
                <div class="calendar-weekday">Sen</div>
                <div class="calendar-weekday">Sel</div>
                <div class="calendar-weekday">Rab</div>
                <div class="calendar-weekday">Kam</div>
                <div class="calendar-weekday">Jum</div>
                <div class="calendar-weekday">Sab</div>
                <div class="calendar-weekday">Min</div>
            </div>
            
            <div class="calendar-days">
                <?php foreach ($calendar_cells as $cell): ?>
                    <?php 
                    $classes = ['calendar-day'];
                    if ($cell['other_month']) {
                        $classes[] = 'other-month';
                    }
                    if (!$cell['other_month'] && $cell['day'] === (int)date('j') && $current_month === (int)date('n') && $current_year === (int)date('Y')) {
                        $classes[] = 'today';
                    }

                    // Per-task dot colors
                    $dot_colors = [];

                    if ($cell['has_tasks']) {
                        $any_incomplete = false;
                        $any_proyek = false;

                        foreach ($cell['tasks'] as $t) {
                            $is_done  = (int)$t['sudah_kumpul'] > 0;
                            $is_proj  = !empty($t['kategori']) && $t['kategori'] === 'proyek';

                            if ($is_done) {
                                $dot_colors[] = 'green';
                            } elseif ($is_proj) {
                                $dot_colors[] = 'purple';
                                $any_incomplete = true;
                                $any_proyek = true;
                            } else {
                                $dot_colors[] = 'red';
                                $any_incomplete = true;
                            }
                        }

                        // Background highlight: green only if ALL done, else red/purple
                        if (!$any_incomplete) {
                            $classes[] = 'highlight-completed';
                        } elseif ($any_proyek) {
                            $classes[] = 'highlight-deadline-proyek';
                        } else {
                            $classes[] = 'highlight-deadline';
                        }
                    }
                    ?>
                    <div class="<?= implode(' ', $classes) ?>">
                        <?= $cell['day'] ?>

                        <?php if (!empty($dot_colors)): ?>
                            <span class="calendar-dots">
                                <?php foreach ($dot_colors as $dc): ?>
                                    <span class="calendar-day-dot <?= $dc ?>"></span>
                                <?php endforeach; ?>
                            </span>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Calendar Legend -->
            <div class="calendar-legend">
                <div class="legend-item">
                    <span class="legend-dot red"></span>
                    <span>Tugas / Deadline</span>
                </div>
                <div class="legend-item">
                    <span class="legend-dot blue-circle"></span>
                    <span>Hari Ini</span>
                </div>
                <div class="legend-item">
                    <span class="legend-dot green"></span>
                    <span>Selesai</span>
                </div>
            </div>
        </div>
        
        <!-- Agenda List Column (Right) -->
        <div class="calendar-agenda-panel">
            <div class="agenda-header-row">
                <h3>Agenda Mendatang</h3>
            </div>
            
            <div class="agenda-list">
                <?php if (empty($calendar_tasks)): ?>
                    <div class="agenda-empty">
                        Tidak ada agenda di bulan ini.
                    </div>
                <?php else: ?>
                    <?php foreach ($calendar_tasks as $t): 
                        $is_task_completed = (int)$t['sudah_kumpul'] > 0;
                        $t_class = $is_task_completed ? 'green' : (isset($t['kategori']) && $t['kategori'] === 'proyek' ? 'purple' : 'red');
                    ?>
                        <a href="kursus_detail.php?id=<?= $t['kursus_id'] ?>" class="agenda-item <?= $t_class ?>">
                            <div class="agenda-item-content">
                                <h4 class="agenda-item-title"><?= e($t['judul']) ?></h4>
                                <div class="agenda-item-meta">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                    <span>Deadline: <?= date('d M Y, H:i', strtotime($t['deadline'])) ?></span>
                                </div>
                            </div>
                            <?php if ($is_task_completed): ?>
                                <span class="agenda-badge-status">Selesai</span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
// Smooth scroll to calendar section after month navigation
(function() {
    if (window.location.hash === '#calendar-section') {
        var el = document.getElementById('calendar-section');
        if (el) {
            setTimeout(function() {
                el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }, 80);
        }
    }
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
