<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$base_url = '../';

// Ambil daftar instruktur untuk dropdown form tambah kursus
$instruktur_list = $pdo->query("SELECT id, nama FROM users WHERE role='instruktur' ORDER BY nama ASC")->fetchAll();

// --- Tambah kursus baru ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah_kursus') {
    verify_csrf_token();
    $judul = trim($_POST['judul'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $instruktur_id = (int)($_POST['instruktur_id'] ?? 0);

    if ($judul === '' || $instruktur_id === 0) {
        flash('error', 'Judul kursus dan instruktur wajib diisi.');
    } else {
        $stmt = $pdo->prepare("INSERT INTO kursus (judul, deskripsi, instruktur_id) VALUES (?, ?, ?)");
        $stmt->execute([$judul, $deskripsi, $instruktur_id]);
        flash('success', 'Kursus baru berhasil dibuat.');
    }
    redirect('kursus.php');
}

// --- Hapus kursus ---
if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];
    $token = $_GET['csrf_token'] ?? '';
    if (empty($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        flash('error', 'Aksi tidak valid.');
    } else {
        $pdo->prepare("DELETE FROM kursus WHERE id = ?")->execute([$id]);
        flash('success', 'Kursus berhasil dihapus.');
    }
    redirect('kursus.php');
}

$daftar_kursus = $pdo->query("SELECT k.*, u.nama AS instruktur_nama,
    (SELECT COUNT(*) FROM enrollments e WHERE e.kursus_id = k.id) AS jumlah_siswa,
    (SELECT COUNT(*) FROM materi m WHERE m.kursus_id = k.id) AS jumlah_materi,
    (SELECT COUNT(*) FROM tugas t WHERE t.kursus_id = k.id) AS jumlah_tugas
    FROM kursus k JOIN users u ON k.instruktur_id = u.id
    ORDER BY k.created_at DESC")->fetchAll();

$page_title = 'Kelola Kursus';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-top: 40px; margin-bottom: 28px; align-items: center;">
    <div>
        <h1 style="font-size: 1.8rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Kelola Kursus</h1>
        <p class="page-subtitle" style="margin: 4px 0 0 0; color: var(--clr-muted); font-size: 0.95rem;">Pantau dan kelola seluruh kursus yang ada di sistem.</p>
    </div>
    <button type="button" class="btn btn-primary" style="display:flex; align-items:center; gap:8px; padding: 11px 22px; border-radius:10px; font-weight:700; font-size:0.9rem; flex-shrink:0;" onclick="openAddKursusModal()">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
        Buat Kursus Baru
    </button>
</div>

<!-- Pencarian -->
<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
    <p style="font-size: 0.875rem; color: var(--clr-muted); margin: 0;">
        Menampilkan <strong style="color: var(--clr-primary-dark);"><?= count($daftar_kursus) ?></strong> kursus
    </p>
    <div style="position: relative;">
        <input type="text" id="kursus-search" onkeyup="searchKursus()" placeholder="Cari kursus atau instruktur..." style="padding: 9px 14px 9px 38px; font-size: 0.85rem; border-radius: 9px; border: 1px solid var(--clr-border); width: 280px; box-shadow: var(--shadow); transition: border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--clr-muted); pointer-events:none;"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
    </div>
</div>

<div class="detail-card" style="padding: 0; border-radius: 16px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); background: #fff; margin-bottom: 40px; overflow: hidden;">
    <?php if (empty($daftar_kursus)): ?>
        <div style="padding: 60px; text-align: center; color: var(--clr-muted);">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="opacity:0.3; margin-bottom:12px; display:block; margin-left:auto; margin-right:auto;"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>
            <p style="margin: 0; font-weight: 600;">Belum ada kursus di sistem.</p>
        </div>
    <?php else: ?>
        <table id="kursus-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 2px solid var(--clr-border);">
                    <th style="padding: 14px 20px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Judul Kursus</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Instruktur</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em; text-align: center;">Materi</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em; text-align: center;">Tugas</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em; text-align: center;">Siswa Terdaftar</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Dibuat</th>
                    <th style="padding: 14px 20px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em; text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($daftar_kursus as $k): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9; transition: background 0.13s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
                        <td style="padding: 14px 20px; max-width: 260px;">
                            <div style="font-weight: 700; color: var(--clr-primary-dark); font-size: 0.9rem; line-height: 1.4; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= e($k['judul']) ?></div>
                            <?php if (!empty($k['semester'])): ?>
                                <div style="font-size: 0.75rem; color: var(--clr-muted); margin-top: 2px;"><?= e($k['semester']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 14px 12px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <div style="width: 28px; height: 28px; border-radius: 50%; background: #eff6ff; color: var(--clr-primary); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.75rem; flex-shrink: 0;">
                                    <?= strtoupper(mb_substr($k['instruktur_nama'], 0, 1)) ?>
                                </div>
                                <span style="color: #475569; font-size: 0.875rem;"><?= e($k['instruktur_nama']) ?></span>
                            </div>
                        </td>
                        <td style="padding: 14px 12px; text-align: center;">
                            <span style="background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; font-weight:700; padding:3px 10px; border-radius:6px; font-size:0.75rem;"><?= $k['jumlah_materi'] ?></span>
                        </td>
                        <td style="padding: 14px 12px; text-align: center;">
                            <span style="background:#fff7ed; color:#c2410c; border:1px solid #fed7aa; font-weight:700; padding:3px 10px; border-radius:6px; font-size:0.75rem;"><?= $k['jumlah_tugas'] ?></span>
                        </td>
                        <td style="padding: 14px 12px; text-align: center;">
                            <span style="background:#eff6ff; color:#1e40af; border:1px solid #dbeafe; font-weight:700; padding:3px 10px; border-radius:6px; font-size:0.75rem;"><?= $k['jumlah_siswa'] ?> siswa</span>
                        </td>
                        <td style="padding: 14px 12px; color: var(--clr-muted); font-size: 0.85rem; white-space: nowrap;"><?= format_tanggal($k['created_at'], 'd M Y') ?></td>
                        <td style="padding: 14px 20px; text-align: right;">
                            <a href="kursus.php?hapus=<?= $k['id'] ?>&csrf_token=<?= e(get_csrf_token()) ?>" class="btn btn-danger btn-sm" style="padding: 5px 12px; font-size: 0.75rem; border-radius: 6px; font-weight: 700; display:inline-flex; align-items:center; gap:4px;" onclick="return confirm('Hapus kursus \'<?= e(addslashes($k['judul'])) ?>\' beserta seluruh materi dan tugasnya?\n\nAksi ini tidak dapat dibatalkan.');">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path></svg>
                                Hapus
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- ===== MODAL: Buat Kursus Baru ===== -->
<div id="addKursusModal" style="display:none; position:fixed; inset:0; background:rgba(15,30,54,0.5); backdrop-filter:blur(5px); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="width:100%; max-width:520px; background:#fff; border-radius:18px; box-shadow: 0 25px 50px rgba(0,0,0,0.2); overflow:hidden; animation: slideUp 0.25s ease;">
        <div style="background: var(--clr-primary); padding: 20px 24px; display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>
                <h3 style="margin:0; color:#fff; font-size:1.1rem; font-weight:700;">Buat Kursus Baru</h3>
            </div>
            <button type="button" onclick="closeAddKursusModal()" style="background:rgba(255,255,255,0.15); border:none; color:#fff; border-radius:8px; padding:6px 10px; cursor:pointer; font-size:1rem;" onmouseover="this.style.background='rgba(255,255,255,0.25)'" onmouseout="this.style.background='rgba(255,255,255,0.15)'">&times;</button>
        </div>
        <form method="POST" action="kursus.php" style="padding: 24px;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="tambah_kursus">

            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Judul Kursus <span style="color:var(--clr-danger)">*</span></label>
                <input type="text" name="judul" required placeholder="contoh: Pemrograman Web Dasar" style="width:100%; border-radius:9px; padding:10px 14px; border:1px solid var(--clr-border); font-size:0.9rem; box-sizing:border-box; transition:border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Instruktur Pengampu <span style="color:var(--clr-danger)">*</span></label>
                <select name="instruktur_id" required style="width:100%; border-radius:9px; padding:10px 14px; border:1px solid var(--clr-border); font-size:0.9rem; box-sizing:border-box; cursor:pointer; background:#fff;">
                    <option value="">-- Pilih Instruktur --</option>
                    <?php foreach ($instruktur_list as $instr): ?>
                        <option value="<?= $instr['id'] ?>"><?= e($instr['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (empty($instruktur_list)): ?>
                    <p style="font-size:0.75rem; color:var(--clr-danger); margin:4px 0 0;">Belum ada instruktur terdaftar. <a href="users.php" style="color:var(--clr-primary);">Tambah instruktur dulu.</a></p>
                <?php endif; ?>
            </div>

            <div class="form-group" style="margin-bottom: 24px;">
                <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Deskripsi Singkat <span style="font-weight:400; color:var(--clr-muted);">(opsional)</span></label>
                <textarea name="deskripsi" rows="3" placeholder="Deskripsi singkat tentang kursus ini..." style="width:100%; border-radius:9px; padding:10px 14px; border:1px solid var(--clr-border); font-size:0.9rem; box-sizing:border-box; resize:vertical; transition:border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'"></textarea>
            </div>

            <div style="display:flex; gap:10px; justify-content:flex-end; padding-top:8px; border-top:1px solid var(--clr-border);">
                <button type="button" class="btn btn-outline" style="border-radius:9px; font-weight:700; padding:10px 20px;" onclick="closeAddKursusModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius:9px; font-weight:700; padding:10px 24px;">Buat Kursus</button>
            </div>
        </form>
    </div>
</div>

<style>
@keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to   { opacity: 1; transform: translateY(0); }
}
</style>

<script>
function openAddKursusModal() {
    document.getElementById('addKursusModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeAddKursusModal() {
    document.getElementById('addKursusModal').style.display = 'none';
    document.body.style.overflow = '';
}
document.getElementById('addKursusModal').addEventListener('click', function(e) { if(e.target===this) closeAddKursusModal(); });

function searchKursus() {
    var filter = document.getElementById('kursus-search').value.toLowerCase();
    var rows = document.querySelectorAll('#kursus-table tbody tr');
    rows.forEach(function(row) {
        var judul = (row.cells[0]?.textContent || '').toLowerCase();
        var instr = (row.cells[1]?.textContent || '').toLowerCase();
        row.style.display = (judul.includes(filter) || instr.includes(filter)) ? '' : 'none';
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
