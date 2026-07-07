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

// POST: Tambah sesi presensi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah_sesi') {
    verify_csrf_token();
    $judul = trim($_POST['judul'] ?? '');
    $materi_id = (int) ($_POST['materi_id'] ?? 0);
    $materi_id = $materi_id > 0 ? $materi_id : null;
    $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
    $waktu_mulai = $_POST['waktu_mulai'] ?? '';
    $waktu_selesai = $_POST['waktu_selesai'] ?? '';

    if ($judul === '' || $waktu_mulai === '' || $waktu_selesai === '') {
        flash('error', 'Semua kolom wajib diisi.');
    } else {
        $stmt = $pdo->prepare("INSERT INTO presensi_sesi (kursus_id, materi_id, judul, tanggal, waktu_mulai, waktu_selesai) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$kursus_id, $materi_id, $judul, $tanggal, $waktu_mulai, $waktu_selesai]);
        
        // Notifikasi ke seluruh siswa
        $stmt_enroll = $pdo->prepare("SELECT siswa_id FROM enrollments WHERE kursus_id = ?");
        $stmt_enroll->execute([$kursus_id]);
        $students = $stmt_enroll->fetchAll();
        foreach ($students as $st) {
            buat_notifikasi($pdo, $st['siswa_id'], "Sesi presensi '" . $judul . "' telah dibuka hari ini!", "siswa/kursus_detail.php?id=" . $kursus_id);
        }

        flash('success', 'Sesi presensi berhasil dibuka.');
    }
    redirect("presensi.php?kursus_id=$kursus_id");
}

// POST: Update kehadiran siswa oleh instruktur
$detail_sesi_id = (int) ($_GET['detail_sesi'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_kehadiran' && $detail_sesi_id > 0) {
    verify_csrf_token();
    $siswa_id = (int) $_POST['siswa_id'];
    $status = trim($_POST['status'] ?? 'Hadir');
    $keterangan = trim($_POST['keterangan'] ?? '');

    // Cek record lama
    $stmt_chk = $pdo->prepare("SELECT id FROM presensi_siswa WHERE sesi_id = ? AND siswa_id = ?");
    $stmt_chk->execute([$detail_sesi_id, $siswa_id]);
    $existing = $stmt_chk->fetch();

    if ($existing) {
        if ($status === 'Alpa') {
            // Delete presence record to represent Alpa
            $stmt_del = $pdo->prepare("DELETE FROM presensi_siswa WHERE id = ?");
            $stmt_del->execute([$existing['id']]);
        } else {
            $stmt_upd = $pdo->prepare("UPDATE presensi_siswa SET status = ?, keterangan = ? WHERE id = ?");
            $stmt_upd->execute([$status, $keterangan, $existing['id']]);
        }
    } else {
        if ($status !== 'Alpa') {
            $stmt_ins = $pdo->prepare("INSERT INTO presensi_siswa (sesi_id, siswa_id, status, keterangan, waktu_hadir) VALUES (?, ?, ?, ?, NOW())");
            $stmt_ins->execute([$detail_sesi_id, $siswa_id, $status, $keterangan]);
        }
    }
    flash('success', 'Kehadiran siswa berhasil diperbarui.');
    redirect("presensi.php?kursus_id=$kursus_id&detail_sesi=$detail_sesi_id");
}

// GET: Hapus sesi presensi
if (isset($_GET['hapus'])) {
    $sesi_id = (int) $_GET['hapus'];
    $stmt = $pdo->prepare("DELETE FROM presensi_sesi WHERE id = ? AND kursus_id = ?");
    $stmt->execute([$sesi_id, $kursus_id]);
    flash('success', 'Sesi presensi berhasil dihapus.');
    redirect("presensi.php?kursus_id=$kursus_id");
}

// Ambil list materi untuk dropdown
$stmt_materi = $pdo->prepare("SELECT id, judul, urutan FROM materi WHERE kursus_id = ? ORDER BY urutan ASC");
$stmt_materi->execute([$kursus_id]);
$materi_list = $stmt_materi->fetchAll();

// Ambil semua sesi
$stmt_sesi = $pdo->prepare("SELECT ps.*, m.judul AS materi_judul, m.urutan AS materi_urutan,
    (SELECT COUNT(*) FROM presensi_siswa psi WHERE psi.sesi_id = ps.id) AS jumlah_hadir
    FROM presensi_sesi ps 
    LEFT JOIN materi m ON ps.materi_id = m.id
    WHERE ps.kursus_id = ? ORDER BY ps.tanggal DESC, ps.waktu_mulai DESC");
$stmt_sesi->execute([$kursus_id]);
$sesi_list = $stmt_sesi->fetchAll();

// Ambil recap kehadiran per siswa dengan detail Hadir, Sakit, Izin, Alpa
$stmt_recap = $pdo->prepare("SELECT u.nama, u.email,
    (SELECT COUNT(*) FROM presensi_siswa psi 
     JOIN presensi_sesi pss ON psi.sesi_id = pss.id 
     WHERE psi.siswa_id = u.id AND pss.kursus_id = ? AND psi.status = 'Hadir') AS total_hadir,
    (SELECT COUNT(*) FROM presensi_siswa psi 
     JOIN presensi_sesi pss ON psi.sesi_id = pss.id 
     WHERE psi.siswa_id = u.id AND pss.kursus_id = ? AND psi.status = 'Sakit') AS total_sakit,
    (SELECT COUNT(*) FROM presensi_siswa psi 
     JOIN presensi_sesi pss ON psi.sesi_id = pss.id 
     WHERE psi.siswa_id = u.id AND pss.kursus_id = ? AND psi.status = 'Izin') AS total_izin,
    (SELECT COUNT(*) FROM presensi_sesi pss WHERE pss.kursus_id = ?) AS total_sesi
    FROM enrollments e
    JOIN users u ON e.siswa_id = u.id
    WHERE e.kursus_id = ?
    ORDER BY u.nama ASC");
$stmt_recap->execute([$kursus_id, $kursus_id, $kursus_id, $kursus_id, $kursus_id]);
$recap_list = $stmt_recap->fetchAll();

// Ambil detail sesi untuk kelola kehadiran
$students_presence = [];
$detail_sesi = null;
if ($detail_sesi_id > 0) {
    $stmt_ds = $pdo->prepare("SELECT * FROM presensi_sesi WHERE id = ? AND kursus_id = ?");
    $stmt_ds->execute([$detail_sesi_id, $kursus_id]);
    $detail_sesi = $stmt_ds->fetch();
    if ($detail_sesi) {
        $stmt_st = $pdo->prepare("SELECT u.id, u.nama, u.email,
            (SELECT status FROM presensi_siswa psi WHERE psi.sesi_id = ? AND psi.siswa_id = u.id) as status_hadir,
            (SELECT keterangan FROM presensi_siswa psi WHERE psi.sesi_id = ? AND psi.siswa_id = u.id) as keterangan_hadir
            FROM enrollments e JOIN users u ON e.siswa_id = u.id
            WHERE e.kursus_id = ? ORDER BY u.nama ASC");
        $stmt_st->execute([$detail_sesi_id, $detail_sesi_id, $kursus_id]);
        $students_presence = $stmt_st->fetchAll();
    }
}

$page_title = 'Kelola Presensi';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Presensi Live &mdash; <?= e($kursus['judul']) ?></h1>
        <p class="page-subtitle">Buka sesi presensi live dan pantau kehadiran siswa.</p>
    </div>
    <a href="kursus_detail.php?id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Kursus</a>
</div>

<div class="card-grid" style="grid-template-columns: 1fr 2fr; gap:20px; align-items:start;">
    <!-- Form Buka Sesi -->
    <div class="card">
        <h3 class="mt-0" style="margin-bottom:12px;">Buka Sesi Presensi Baru</h3>
        <form method="POST" action="presensi.php?kursus_id=<?= $kursus_id ?>">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="tambah_sesi">
            
            <div class="form-group">
                <label>Judul Sesi</label>
                <input type="text" name="judul" placeholder="contoh: Sesi Pertemuan Live 1" required>
            </div>
            
            <div class="form-group">
                <label>Hubungkan ke Pertemuan (Materi)</label>
                <select name="materi_id" required style="padding: 10px 14px; font-size: 0.88rem; border-radius: 8px; width: 100%; border: 1px solid var(--clr-border);">
                    <option value="0">-- Pilih Pertemuan / Materi --</option>
                    <?php foreach ($materi_list as $m): ?>
                        <option value="<?= $m['id'] ?>">Pertemuan <?= $m['urutan'] ?>: <?= e($m['judul']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>Tanggal</label>
                <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required>
            </div>

            <div class="card-grid" style="grid-template-columns: 1fr 1fr; gap:10px;">
                <div class="form-group">
                    <label>Waktu Mulai</label>
                    <input type="time" name="waktu_mulai" required>
                </div>
                <div class="form-group">
                    <label>Waktu Selesai</label>
                    <input type="time" name="waktu_selesai" required>
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary btn-block" style="margin-top: 15px;">Buka Sesi Presensi</button>
        </form>
    </div>

    <!-- Daftar Sesi & Jumlah Hadir -->
    <div class="card">
        <h3 class="mt-0" style="margin-bottom:12px;">Daftar Sesi Presensi</h3>
        <?php if (empty($sesi_list)): ?>
            <p class="empty-state" style="padding:20px 0;">Belum ada sesi presensi yang dibuat.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Sesi / Pertemuan</th><th>Tanggal</th><th>Jam Aktif</th><th>Hadir</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($sesi_list as $sl): ?>
                        <tr>
                            <td>
                                <strong><?= e($sl['judul']) ?></strong>
                                <?php if (!empty($sl['materi_judul'])): ?>
                                    <br><small class="muted" style="font-size:0.75rem;">Materi: Pertemuan <?= $sl['materi_urutan'] ?> &mdash; <?= e($sl['materi_judul']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= format_tanggal($sl['tanggal'], 'd M Y') ?></td>
                            <td><?= e($sl['waktu_mulai']) ?> - <?= e($sl['waktu_selesai']) ?></td>
                            <td>
                                <a href="presensi.php?kursus_id=<?= $kursus_id ?>&detail_sesi=<?= $sl['id'] ?>" class="badge badge-done" style="text-decoration:none; cursor:pointer;" title="Kelola Kehadiran"><?= $sl['jumlah_hadir'] ?> siswa</a>
                            </td>
                            <td style="display:flex; gap:6px;">
                                <a href="presensi.php?kursus_id=<?= $kursus_id ?>&detail_sesi=<?= $sl['id'] ?>" class="btn btn-outline btn-sm">Kelola</a>
                                <a href="presensi.php?kursus_id=<?= $kursus_id ?>&hapus=<?= $sl['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus sesi ini beserta datanya?');">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- PANEL KELOLA KEHADIRAN DETIL (Jika sesi dipilih) -->
<?php if ($detail_sesi_id > 0 && $detail_sesi): ?>
    <div class="section-title-row" style="margin-top: 40px;">
        <h2 class="mt-0">Pengelolaan Kehadiran: <?= e($detail_sesi['judul']) ?></h2>
    </div>
    <div class="card">
        <?php if (empty($students_presence)): ?>
            <p class="empty-state">Belum ada siswa yang terdaftar di kelas ini.</p>
        <?php else: ?>
            <table style="width: 100%;">
                <thead>
                    <tr>
                        <th style="text-align: left; padding: 10px;">Siswa</th>
                        <th style="text-align: left; padding: 10px;">Status Saat Ini</th>
                        <th style="text-align: left; padding: 10px;">Keterangan</th>
                        <th style="text-align: left; padding: 10px;">Ubah Kehadiran</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students_presence as $sp): 
                        $status = $sp['status_hadir'] ?? 'Alpa';
                    ?>
                        <tr style="border-bottom: 1px solid var(--clr-border);">
                            <td style="padding: 10px;">
                                <strong><?= e($sp['nama']) ?></strong><br>
                                <small class="muted"><?= e($sp['email']) ?></small>
                            </td>
                            <td style="padding: 10px;">
                                <?php if ($status === 'Hadir'): ?>
                                    <span class="badge badge-done">Hadir</span>
                                <?php elseif ($status === 'Sakit'): ?>
                                    <span class="badge" style="background:#fff3e0; color:#e65100; border:1px solid #ffe0b2;">Sakit</span>
                                <?php elseif ($status === 'Izin'): ?>
                                    <span class="badge" style="background:#e3f2fd; color:#0d47a1; border:1px solid #bbdefb;">Izin</span>
                                <?php else: ?>
                                    <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ffcdd2;">Alpa / Absen</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 10px; font-size: 0.85rem; color: var(--clr-muted);"><?= e($sp['keterangan_hadir'] ?: '-') ?></td>
                            <td style="padding: 10px;">
                                <form method="POST" action="presensi.php?kursus_id=<?= $kursus_id ?>&detail_sesi=<?= $detail_sesi_id ?>" style="display:inline-flex; gap:8px; align-items:center;">
                                    <?= csrf_token_field() ?>
                                    <input type="hidden" name="action" value="update_kehadiran">
                                    <input type="hidden" name="siswa_id" value="<?= $sp['id'] ?>">
                                    <select name="status" style="padding: 4px 8px; font-size: 0.82rem; border-radius: 6px; border:1px solid var(--clr-border); font-weight:600;">
                                        <option value="Hadir" <?= $status === 'Hadir' ? 'selected' : '' ?>>Hadir</option>
                                        <option value="Sakit" <?= $status === 'Sakit' ? 'selected' : '' ?>>Sakit</option>
                                        <option value="Izin" <?= $status === 'Izin' ? 'selected' : '' ?>>Izin</option>
                                        <option value="Alpa" <?= $status === 'Alpa' ? 'selected' : '' ?>>Alpa (Absen)</option>
                                    </select>
                                    <input type="text" name="keterangan" value="<?= e($sp['keterangan_hadir'] ?? '') ?>" placeholder="Catatan/Alasan" style="padding: 4px 8px; font-size: 0.82rem; width:120px; border-radius: 6px; border:1px solid var(--clr-border);">
                                    <button type="submit" class="btn btn-primary btn-sm" style="padding: 4px 10px; font-size:0.8rem; border-radius:6px;">Update</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Rekap Kehadiran Siswa -->
<div class="section-title-row" style="margin-top: 40px;"><h2 class="mt-0">Rekap Persentase Kehadiran Siswa</h2></div>
<div class="card">
    <?php if (empty($recap_list)): ?>
        <p class="empty-state">Belum ada siswa terdaftar.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>Nama</th><th>Email</th><th>Rincian Kehadiran</th><th>Persentase</th></tr></thead>
            <tbody>
                <?php foreach ($recap_list as $rl): 
                    $hadir = (int) $rl['total_hadir'];
                    $sakit = (int) $rl['total_sakit'];
                    $izin = (int) $rl['total_izin'];
                    $total = (int) $rl['total_sesi'];
                    $alpa = $total - ($hadir + $sakit + $izin);
                    $pct = $total > 0 ? round(($hadir / $total) * 100) : 100;
                ?>
                    <tr>
                        <td><strong><?= e($rl['nama']) ?></strong></td>
                        <td><?= e($rl['email']) ?></td>
                        <td>
                            <span class="badge badge-done" style="font-size:0.7rem; padding: 2px 6px;">H: <?= $hadir ?></span>
                            <span class="badge" style="background:#fff3e0; color:#e65100; border:1px solid #ffe0b2; font-size:0.7rem; padding: 2px 6px;">S: <?= $sakit ?></span>
                            <span class="badge" style="background:#e3f2fd; color:#0d47a1; border:1px solid #bbdefb; font-size:0.7rem; padding: 2px 6px;">I: <?= $izin ?></span>
                            <span class="badge" style="background:#ffebee; color:#c62828; border:1px solid #ffcdd2; font-size:0.7rem; padding: 2px 6px;">A: <?= $alpa ?></span>
                            <span style="font-size: 0.8rem; margin-left: 4px; color: var(--clr-muted);">dari <?= $total ?> sesi</span>
                        </td>
                        <td>
                            <strong><?= $pct ?>%</strong>
                            <div class="progress-track" style="margin-top:4px; max-width:120px;"><div class="progress-fill" style="width:<?= $pct ?>%;"></div></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
