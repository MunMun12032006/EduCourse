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

$kuis_id = (int) ($_GET['soal'] ?? 0);
$edit_kuis_id = (int) ($_GET['edit_kuis'] ?? 0);

// 1. TAMBAH KUIS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah_kuis') {
    verify_csrf_token();
    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    
    if ($judul === '') {
        flash('error', 'Judul kuis wajib diisi.');
    } else {
        $stmt = $pdo->prepare("INSERT INTO kuis (kursus_id, judul, deskripsi) VALUES (?, ?, ?)");
        $stmt->execute([$kursus_id, $judul, $deskripsi]);
        flash('success', 'Kuis berhasil dibuat. Silakan tambahkan soal.');
    }
    redirect("kuis.php?kursus_id=$kursus_id");
}

// 2. TAMBAH SOAL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah_soal') {
    verify_csrf_token();
    $pertanyaan = trim($_POST['pertanyaan'] ?? '');
    $a = trim($_POST['opsi_a'] ?? '');
    $b = trim($_POST['opsi_b'] ?? '');
    $c = trim($_POST['opsi_c'] ?? '');
    $d = trim($_POST['opsi_d'] ?? '');
    $kunci = strtoupper(trim($_POST['kunci'] ?? 'A'));

    if ($pertanyaan === '' || $a === '' || $b === '' || $c === '' || $d === '') {
        flash('error', 'Semua kolom pertanyaan dan opsi jawaban wajib diisi.');
    } else {
        $stmt = $pdo->prepare("INSERT INTO kuis_soal (kuis_id, pertanyaan, opsi_a, opsi_b, opsi_c, opsi_d, kunci) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$kuis_id, $pertanyaan, $a, $b, $c, $d, $kunci]);
        flash('success', 'Pertanyaan kuis berhasil ditambahkan.');
    }
    redirect("kuis.php?kursus_id=$kursus_id&soal=$kuis_id");
}

// 3. HAPUS KUIS
if (isset($_GET['hapus_kuis'])) {
    $hk_id = (int) $_GET['hapus_kuis'];
    $stmt = $pdo->prepare("DELETE FROM kuis WHERE id = ? AND kursus_id = ?");
    $stmt->execute([$hk_id, $kursus_id]);
    flash('success', 'Kuis berhasil dihapus.');
    redirect("kuis.php?kursus_id=$kursus_id");
}

// 4. HAPUS SOAL
if (isset($_GET['hapus_soal'])) {
    $hs_id = (int) $_GET['hapus_soal'];
    $stmt = $pdo->prepare("DELETE FROM kuis_soal WHERE id = ? AND kuis_id = ?");
    $stmt->execute([$hs_id, $kuis_id]);
    flash('success', 'Soal berhasil dihapus.');
    redirect("kuis.php?kursus_id=$kursus_id&soal=$kuis_id");
}

// Render Hasil Kuis jika diminta
$hasil_kuis_id = (int) ($_GET['hasil_kuis'] ?? 0);
if ($hasil_kuis_id > 0) {
    $stmt_k = $pdo->prepare("SELECT * FROM kuis WHERE id = ? AND kursus_id = ?");
    $stmt_k->execute([$hasil_kuis_id, $kursus_id]);
    $kuis = $stmt_k->fetch();
    
    if (!$kuis) {
        flash('error', 'Kuis tidak ditemukan.');
        redirect("kuis.php?kursus_id=$kursus_id");
    }

    $stmt_att = $pdo->prepare("SELECT ks.*, u.nama AS siswa_nama, u.email AS siswa_email
        FROM kuis_submisi ks JOIN users u ON ks.siswa_id = u.id
        WHERE ks.kuis_id = ? ORDER BY ks.submitted_at DESC");
    $stmt_att->execute([$hasil_kuis_id]);
    $attempts = $stmt_att->fetchAll();

    $page_title = 'Hasil Kuis — ' . $kuis['judul'];
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="page-head" style="margin-top: 50px;">
        <div>
            <h1 style="font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Hasil Kuis &mdash; <?= e($kuis['judul']) ?></h1>
            <p class="page-subtitle" style="margin-top: 2px;">Daftar siswa yang telah menyelesaikan kuis ini.</p>
        </div>
        <a href="kuis.php?kursus_id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali</a>
    </div>

    <div class="card" style="border-radius: 12px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); padding: 24px; height: auto;">
        <h3 class="mt-0" style="font-size: 1.1rem; font-weight: 700; color: var(--clr-primary-dark); margin-bottom: 16px;">Hasil Pengerjaan Siswa</h3>
        <?php if (empty($attempts)): ?>
            <p class="empty-state">Belum ada siswa yang mengerjakan kuis ini.</p>
        <?php else: ?>
            <table class="table-premium" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="border-bottom: 1px solid var(--clr-border);">
                        <th style="text-align: left; padding: 10px 12px; font-weight:600; font-size:0.8rem; color:var(--clr-muted); text-transform:uppercase;">Siswa</th>
                        <th style="text-align: left; padding: 10px 12px; font-weight:600; font-size:0.8rem; color:var(--clr-muted); text-transform:uppercase;">Email</th>
                        <th style="text-align: left; padding: 10px 12px; font-weight:600; font-size:0.8rem; color:var(--clr-muted); text-transform:uppercase;">Waktu Pengerjaan</th>
                        <th style="text-align: center; padding: 10px 12px; font-weight:600; font-size:0.8rem; color:var(--clr-muted); text-transform:uppercase; width: 120px;">Skor / Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attempts as $a): ?>
                        <tr style="border-bottom: 1px solid var(--clr-border);">
                            <td style="padding: 12px; font-weight: 600; color: var(--clr-primary-dark); font-size: 0.88rem;"><?= e($a['siswa_nama']) ?></td>
                            <td style="padding: 12px; color: var(--clr-muted); font-size: 0.88rem;"><?= e($a['siswa_email']) ?></td>
                            <td style="padding: 12px; color: var(--clr-muted); font-size: 0.88rem;"><?= format_tanggal($a['submitted_at']) ?></td>
                            <td style="padding: 12px; text-align: center; font-weight: 700; font-size: 1rem; color: var(--clr-primary);"><?= $a['nilai'] ?> / 100</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Render Kelola Soal jika Kuis dipilih
if ($kuis_id > 0) {
    $stmt_k = $pdo->prepare("SELECT * FROM kuis WHERE id = ? AND kursus_id = ?");
    $stmt_k->execute([$kuis_id, $kursus_id]);
    $kuis = $stmt_k->fetch();
    
    if (!$kuis) {
        flash('error', 'Kuis tidak ditemukan.');
        redirect("kuis.php?kursus_id=$kursus_id");
    }

    $stmt_s = $pdo->prepare("SELECT * FROM kuis_soal WHERE kuis_id = ? ORDER BY id ASC");
    $stmt_s->execute([$kuis_id]);
    $soal_list = $stmt_s->fetchAll();

    $page_title = 'Kelola Pertanyaan Kuis';
    include __DIR__ . '/../includes/header.php';
    ?>
    <div class="page-head">
        <div>
            <h1>Pertanyaan Kuis &mdash; <?= e($kuis['judul']) ?></h1>
            <p class="page-subtitle">Kelola daftar pertanyaan pilihan ganda untuk kuis ini.</p>
        </div>
        <a href="kuis.php?kursus_id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Daftar Kuis</a>
    </div>

    <div class="card-grid" style="grid-template-columns: 1fr 2fr; gap:20px; align-items:start;">
        <!-- Form Tambah Soal -->
        <div class="card">
            <h3 class="mt-0" style="margin-bottom:12px;">Tambah Soal Baru</h3>
            <form method="POST" action="kuis.php?kursus_id=<?= $kursus_id ?>&soal=<?= $kuis_id ?>">
                <?= csrf_token_field() ?>
                <input type="hidden" name="action" value="tambah_soal">
                
                <div class="form-group">
                    <label>Pertanyaan</label>
                    <textarea name="pertanyaan" rows="3" required placeholder="Tulis soal pertanyaan kuis di sini..."></textarea>
                </div>
                
                <div class="form-group">
                    <label>Pilihan A</label>
                    <input type="text" name="opsi_a" required>
                </div>
                <div class="form-group">
                    <label>Pilihan B</label>
                    <input type="text" name="opsi_b" required>
                </div>
                <div class="form-group">
                    <label>Pilihan C</label>
                    <input type="text" name="opsi_c" required>
                </div>
                <div class="form-group">
                    <label>Pilihan D</label>
                    <input type="text" name="opsi_d" required>
                </div>

                <div class="form-group">
                    <label>Kunci Jawaban Benar</label>
                    <select name="kunci" required>
                        <option value="A">A</option>
                        <option value="B">B</option>
                        <option value="C">C</option>
                        <option value="D">D</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block">Tambah Pertanyaan</button>
            </form>
        </div>

        <!-- Daftar Pertanyaan PG -->
        <div class="card">
            <h3 class="mt-0" style="margin-bottom:12px;">Daftar Pertanyaan</h3>
            <?php if (empty($soal_list)): ?>
                <p class="empty-state" style="padding:20px 0;">Belum ada pertanyaan. Silakan tambahkan soal terlebih dahulu.</p>
            <?php else: ?>
                <?php $no = 1; foreach ($soal_list as $sl): ?>
                    <div style="border-bottom:1px solid var(--clr-border); padding-bottom:12px; margin-bottom:12px;">
                        <div style="display:flex; justify-content:space-between; align-items:start;">
                            <strong style="font-size:1.05rem;"><?= $no++ ?>. <?= nl2br(e($sl['pertanyaan'])) ?></strong>
                            <a href="kuis.php?kursus_id=<?= $kursus_id ?>&soal=<?= $kuis_id ?>&hapus_soal=<?= $sl['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus pertanyaan ini?');">Hapus</a>
                        </div>
                        <ul style="list-style-type:none; padding-left:0; margin:10px 0 0 0; font-size:0.92rem;">
                            <li><span style="font-weight:600; color:<?= $sl['kunci'] === 'A' ? 'var(--clr-success)' : 'inherit' ?>;">A. <?= e($sl['opsi_a']) ?></span></li>
                            <li><span style="font-weight:600; color:<?= $sl['kunci'] === 'B' ? 'var(--clr-success)' : 'inherit' ?>;">B. <?= e($sl['opsi_b']) ?></span></li>
                            <li><span style="font-weight:600; color:<?= $sl['kunci'] === 'C' ? 'var(--clr-success)' : 'inherit' ?>;">C. <?= e($sl['opsi_c']) ?></span></li>
                            <li><span style="font-weight:600; color:<?= $sl['kunci'] === 'D' ? 'var(--clr-success)' : 'inherit' ?>;">D. <?= e($sl['opsi_d']) ?></span></li>
                        </ul>
                        <p style="margin:8px 0 0 0; font-size:0.85rem; color:var(--clr-success); font-weight:600;">Kunci Jawaban: <?= e($sl['kunci']) ?></p>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Render Daftar Kuis Utama
$stmt_kuis = $pdo->prepare("SELECT k.*, 
    (SELECT COUNT(*) FROM kuis_soal ks WHERE ks.kuis_id = k.id) AS jumlah_soal,
    (SELECT COUNT(*) FROM kuis_submisi ksb WHERE ksb.kuis_id = k.id) AS jumlah_mengerjakan
    FROM kuis k WHERE k.kursus_id = ? ORDER BY k.created_at DESC");
$stmt_kuis->execute([$kursus_id]);
$kuis_list = $stmt_kuis->fetchAll();

$page_title = 'Kelola Kuis Kursus';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Kuis Otomatis &mdash; <?= e($kursus['judul']) ?></h1>
        <p class="page-subtitle">Buat kuis pilihan ganda yang dinilai secara otomatis oleh sistem.</p>
    </div>
    <a href="kursus_detail.php?id=<?= $kursus_id ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Kursus</a>
</div>

<div class="card-grid" style="grid-template-columns: 1fr 2fr; gap:20px; align-items:start;">
    <!-- Form Tambah Kuis -->
    <div class="card">
        <h3 class="mt-0" style="margin-bottom:12px;">Buat Kuis Baru</h3>
        <form method="POST" action="kuis.php?kursus_id=<?= $kursus_id ?>">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="tambah_kuis">
            
            <div class="form-group">
                <label>Judul Kuis</label>
                <input type="text" name="judul" placeholder="contoh: Kuis Dasar PHP" required>
            </div>
            
            <div class="form-group">
                <label>Deskripsi / Instruksi</label>
                <textarea name="deskripsi" rows="3" placeholder="contoh: Kuis ini terdiri dari 10 soal..." required></textarea>
            </div>
            
            <button type="submit" class="btn btn-primary btn-block">Buat Kuis</button>
        </form>
    </div>

    <!-- Daftar Kuis -->
    <div class="card">
        <h3 class="mt-0" style="margin-bottom:12px;">Daftar Kuis</h3>
        <?php if (empty($kuis_list)): ?>
            <p class="empty-state" style="padding:20px 0;">Belum ada kuis yang dibuat.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Judul</th><th>Jumlah Soal</th><th>Siswa Mengerjakan</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($kuis_list as $kl): ?>
                        <tr>
                            <td><strong><?= e($kl['judul']) ?></strong><br><small class="muted"><?= e($kl['deskripsi']) ?></small></td>
                            <td><span class="badge badge-admin"><?= $kl['jumlah_soal'] ?> Soal</span></td>
                            <td><a href="kuis.php?kursus_id=<?= $kursus_id ?>&hasil_kuis=<?= $kl['id'] ?>" class="badge badge-done" style="text-decoration:none; cursor:pointer;" title="Lihat hasil kuis"><?= $kl['jumlah_mengerjakan'] ?> siswa</a></td>
                            <td style="display:flex; gap:8px;">
                                <a href="kuis.php?kursus_id=<?= $kursus_id ?>&soal=<?= $kl['id'] ?>" class="btn btn-primary btn-sm">Kelola Soal</a>
                                <a href="kuis.php?kursus_id=<?= $kursus_id ?>&hapus_kuis=<?= $kl['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus kuis ini beserta semua datanya?');">Hapus</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
