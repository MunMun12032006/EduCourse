<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('siswa');
$base_url = '../';
$uid = $_SESSION['user_id'];

$kuis_id = (int) ($_GET['id'] ?? 0);

// Ambil data kuis dan kursus
$stmt = $pdo->prepare("SELECT k.*, c.judul as kursus_judul, c.id as kursus_id FROM kuis k 
    JOIN kursus c ON k.kursus_id = c.id WHERE k.id = ?");
$stmt->execute([$kuis_id]);
$kuis = $stmt->fetch();

if (!$kuis) {
    flash('error', 'Kuis tidak ditemukan.');
    redirect('dashboard.php');
}

// Cek apakah siswa terdaftar di kursus ini
$stmt_enroll = $pdo->prepare("SELECT id FROM enrollments WHERE kursus_id = ? AND siswa_id = ?");
$stmt_enroll->execute([$kuis['kursus_id'], $uid]);
if (!$stmt_enroll->fetch()) {
    flash('error', 'Anda belum terdaftar di kursus ini.');
    redirect('dashboard.php');
}

// Cek apakah kuis sudah dikerjakan
$stmt_check = $pdo->prepare("SELECT * FROM kuis_submisi WHERE kuis_id = ? AND siswa_id = ?");
$stmt_check->execute([$kuis_id, $uid]);
$submisi = $stmt_check->fetch();

// Ambil pertanyaan kuis
$stmt_q = $pdo->prepare("SELECT * FROM kuis_soal WHERE kuis_id = ? ORDER BY id ASC");
$stmt_q->execute([$kuis_id]);
$soal_list = $stmt_q->fetchAll();

// POST: Proses Jawaban Kuis (Auto-grading)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$submisi) {
    verify_csrf_token();
    
    if (empty($soal_list)) {
        flash('error', 'Kuis ini belum memiliki soal.');
        redirect("kursus_detail.php?id=" . $kuis['kursus_id']);
    }

    $jawaban_user = $_POST['jawaban'] ?? [];
    $jumlah_benar = 0;
    $total_soal = count($soal_list);

    foreach ($soal_list as $sl) {
        $q_id = $sl['id'];
        $user_ans = strtoupper(trim($jawaban_user[$q_id] ?? ''));
        $correct_ans = strtoupper(trim($sl['kunci']));

        if ($user_ans === $correct_ans) {
            $jumlah_benar++;
        }
    }

    $nilai = round(($jumlah_benar / $total_soal) * 100);

    // Simpan submisi kuis beserta detail jawaban
    $jawaban_siswa_json = json_encode($jawaban_user);
    $stmt_insert = $pdo->prepare("INSERT INTO kuis_submisi (kuis_id, siswa_id, nilai, jawaban_siswa) VALUES (?, ?, ?, ?)");
    $stmt_insert->execute([$kuis_id, $uid, $nilai, $jawaban_siswa_json]);

    flash('success', "Kuis berhasil dikerjakan! Skor Anda: $nilai/100");
    redirect("kursus_detail.php?id=" . $kuis['kursus_id']);
}

$page_title = $kuis['judul'];
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <h1>Pengerjaan Kuis &mdash; <?= e($kuis['judul']) ?></h1>
        <p class="page-subtitle">Kursus: <?= e($kuis['kursus_judul']) ?></p>
    </div>
    <a href="kursus_detail.php?id=<?= $kuis['kursus_id'] ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Kelas</a>
</div>

<div class="card">
    <h2 class="mt-0">Instruksi Kuis</h2>
    <p><?= nl2br(e($kuis['deskripsi'])) ?></p>
    
    <?php if ($submisi): ?>
        <div class="alert alert-success" style="margin-top: 15px;">
            <h3>Skor Anda: <?= $submisi['nilai'] ?>/100</h3>
            <p>Anda sudah mengerjakan kuis ini pada <?= format_tanggal($submisi['submitted_at']) ?>. Hasil pengerjaan ini tidak dapat diulang.</p>
        </div>

        <h3 style="margin-top: 30px; margin-bottom: 15px; color: var(--clr-primary-dark); font-weight: 700;">Kunci Jawaban &amp; Hasil Pembahasan</h3>
        <?php 
        $user_choices = json_decode($submisi['jawaban_siswa'] ?? '{}', true);
        $no = 1; 
        foreach ($soal_list as $sl): 
            $user_ans = strtoupper(trim($user_choices[$sl['id']] ?? ''));
            $is_user_correct = ($user_ans === strtoupper(trim($sl['kunci'])));
            $border_color = $is_user_correct ? 'var(--clr-success)' : 'var(--clr-danger)';
            if (empty($user_ans)) $border_color = 'var(--clr-border)'; // Backwards compatibility
        ?>
            <div class="card" style="margin-bottom: 16px; border-left: 4px solid <?= $border_color ?>; height: auto; padding: 25px 30px;">
                <div style="display:flex; justify-content:space-between; align-items:center;">
                    <strong>Pertanyaan <?= $no++ ?>:</strong>
                    <?php if (!empty($user_ans)): ?>
                        <?php if ($is_user_correct): ?>
                            <span class="badge badge-done" style="background:#e8f5e9; color:#2e7d32; border:1px solid #a5d6a7; padding:4px 10px; font-size:0.75rem; border-radius:6px; font-weight:700;">Benar</span>
                        <?php else: ?>
                            <span class="badge badge-pending" style="background:#ffebee; color:#c62828; border:1px solid #ef9a9a; padding:4px 10px; font-size:0.75rem; border-radius:6px; font-weight:700;">Salah</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <p style="font-size:1.05rem; margin-top:6px; font-weight: 600; color: var(--clr-primary-dark);"><?= nl2br(e($sl['pertanyaan'])) ?></p>
                
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:14px;">
                    <?php 
                    $opts = ['A' => $sl['opsi_a'], 'B' => $sl['opsi_b'], 'C' => $sl['opsi_c'], 'D' => $sl['opsi_d']];
                    foreach ($opts as $key => $val):
                        $is_user_choice = ($user_ans === $key);
                        $is_correct = (strtoupper(trim($sl['kunci'])) === $key);
                        
                        $bg = 'transparent';
                        $border = '#e2e8f0';
                        $label = '';
                        $weight = 'normal';
                        
                        if ($is_correct) {
                            $bg = '#e8f5e9';
                            $border = '#c8e6c9';
                            $label = ' <span style="color:#2e7d32; font-weight:600; margin-left:6px;">✓ (Kunci Jawaban)</span>';
                            $weight = '600';
                        }
                        
                        if ($is_user_choice) {
                            $weight = '700';
                            if ($is_correct) {
                                $bg = '#e8f5e9';
                                $border = '#4caf50';
                                $label .= ' <span style="color:#1b5e20; margin-left:6px; font-weight:700;">[Jawaban Anda]</span>';
                            } else {
                                $bg = '#ffebee';
                                $border = '#ef9a9a';
                                $label .= ' <span style="color:#b71c1c; margin-left:6px; font-weight:700;">✗ [Jawaban Anda]</span>';
                            }
                        }
                    ?>
                        <div style="padding: 10px 14px; border-radius: 8px; border: 1px solid <?= $border ?>; background: <?= $bg ?>; font-size: 0.92rem; font-weight: <?= $weight ?>;">
                            <strong><?= $key ?>.</strong> <?= e($val) ?> <?= $label ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php if (!$submisi): ?>
    <form method="POST" action="kuis.php?id=<?= $kuis_id ?>">
        <?= csrf_token_field() ?>
        
        <?php $no = 1; foreach ($soal_list as $sl): ?>
            <div class="card" style="margin-bottom: 16px;">
                <strong>Pertanyaan <?= $no++ ?>:</strong>
                <p style="font-size:1.05rem; margin-top:6px;"><?= nl2br(e($sl['pertanyaan'])) ?></p>
                
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:14px;">
                    <label style="font-weight:normal; display:flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="radio" name="jawaban[<?= $sl['id'] ?>]" value="A" required style="width:auto; margin:0;">
                        <span><strong>A.</strong> <?= e($sl['opsi_a']) ?></span>
                    </label>
                    <label style="font-weight:normal; display:flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="radio" name="jawaban[<?= $sl['id'] ?>]" value="B" style="width:auto; margin:0;">
                        <span><strong>B.</strong> <?= e($sl['opsi_b']) ?></span>
                    </label>
                    <label style="font-weight:normal; display:flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="radio" name="jawaban[<?= $sl['id'] ?>]" value="C" style="width:auto; margin:0;">
                        <span><strong>C.</strong> <?= e($sl['opsi_c']) ?></span>
                    </label>
                    <label style="font-weight:normal; display:flex; align-items:center; gap:8px; cursor:pointer;">
                        <input type="radio" name="jawaban[<?= $sl['id'] ?>]" value="D" style="width:auto; margin:0;">
                        <span><strong>D.</strong> <?= e($sl['opsi_d']) ?></span>
                    </label>
                </div>
            </div>
        <?php endforeach; ?>

        <?php if (!empty($soal_list)): ?>
            <button type="submit" class="btn btn-primary btn-block" onclick="return confirm('Kirim jawaban kuis sekarang? Tindakan ini tidak dapat diulang.');" style="margin-top:20px; padding:12px;">Kirim Jawaban Kuis</button>
        <?php else: ?>
            <div class="card"><p class="empty-state">Kuis belum memiliki soal. Silakan kembali nanti.</p></div>
        <?php endif; ?>
    </form>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
