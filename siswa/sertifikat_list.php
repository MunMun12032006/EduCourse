<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('siswa');
$base_url = '../';
$uid = $_SESSION['user_id'];

// Ambil semua sertifikat milik siswa ini
$stmt = $pdo->prepare("SELECT s.*, k.judul AS kursus_judul, u.nama AS instruktur_nama
    FROM sertifikat s
    JOIN kursus k ON s.kursus_id = k.id
    JOIN users u ON k.instruktur_id = u.id
    WHERE s.siswa_id = ?
    ORDER BY s.diterbitkan_at DESC");
$stmt->execute([$uid]);
$sertifikat_list = $stmt->fetchAll();

$page_title = 'Sertifikat Saya';
include __DIR__ . '/../includes/header.php';
?>

<style>
.sertifikat-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 24px;
    margin-top: 10px;
}
.sertifikat-card {    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: 16px;
    padding: 28px 24px 22px;
    box-shadow: var(--shadow);
    display: flex;
    flex-direction: column;
    gap: 12px;
    transition: box-shadow 0.2s, transform 0.2s;
    position: relative;
    overflow: hidden;
}
.sertifikat-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 4px;
    background: linear-gradient(90deg, var(--clr-primary), var(--clr-success));
    border-radius: 16px 16px 0 0;
}
.sertifikat-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 24px rgba(15, 30, 54, 0.08);
}
.sertifikat-icon {
    width: 52px;
    height: 52px;
    border-radius: 12px;
    background: #f0fdf4;
    color: var(--clr-success);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.sertifikat-kursus {
    font-size: 1.05rem;
    font-weight: 700;
    color: var(--clr-primary-dark);
    line-height: 1.4;
}
.sertifikat-instruktur {
    font-size: 0.85rem;
    color: var(--clr-muted);
}
.sertifikat-kode {
    font-size: 0.78rem;
    color: var(--clr-muted);
    background: #f8fafc;
    border: 1px solid var(--clr-border);
    border-radius: 6px;
    padding: 6px 10px;
    font-family: monospace;
    word-break: break-all;
}
.sertifikat-tanggal {
    font-size: 0.82rem;
    color: var(--clr-muted);
}
.sertifikat-actions {
    display: flex;
    gap: 10px;
    margin-top: 4px;
}
</style>

<div class="page-head" style="margin-top: 50px; margin-bottom: 22px; display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
    <div>
        <h1 style="margin: 0; font-size: 1.5rem; font-weight: 700; color: var(--clr-primary-dark);">Sertifikat Saya</h1>
        <p class="page-subtitle" style="margin: 6px 0 0 0; font-size: 1rem; color: var(--clr-muted);">Sertifikat kelulusan yang berhasil kamu raih dari setiap kursus.</p>
    </div>
</div>

<?php if (empty($sertifikat_list)): ?>
    <div style="background: #fff; border: 1px solid var(--clr-border); border-radius: 16px; padding: 60px 20px; text-align: center; box-shadow: var(--shadow);">
        <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" style="color: #cbd5e1; margin-bottom: 16px;">
            <polyline points="8 9 8 2 16 2 16 9"></polyline>
            <path d="M2.2 9H21.8a1 1 0 0 1 .99 1.1L21 19a2 2 0 0 1-2 1.9H5A2 2 0 0 1 3 19L1.21 10.1A1 1 0 0 1 2.2 9z"></path>
            <path d="M8 9c0 3.31 1.79 6 4 6s4-2.69 4-6"></path>
            <line x1="12" y1="20" x2="12" y2="23"></line>
            <line x1="8" y1="23" x2="16" y2="23"></line>
        </svg>
        <p style="font-size: 1rem; color: var(--clr-muted); margin: 0 0 8px 0; font-weight: 600;">Belum ada sertifikat</p>
        <p style="font-size: 0.9rem; color: var(--clr-muted); margin: 0 0 20px 0;">Selesaikan semua tugas kursus dan capai nilai kelulusan untuk mendapatkan sertifikat.</p>
        <a href="kursus.php" class="btn btn-primary" style="border-radius: 8px; padding: 10px 22px;">Jelajahi Kursus</a>
    </div>
<?php else: ?>
    <div class="sertifikat-grid">
        <?php foreach ($sertifikat_list as $s): ?>
        <div class="sertifikat-card">
            <div class="sertifikat-icon">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="6"></circle>
                    <path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"></path>
                </svg>
            </div>
            <div>
                <div class="sertifikat-kursus"><?= e($s['kursus_judul']) ?></div>
                <div class="sertifikat-instruktur">Instruktur: <?= e($s['instruktur_nama']) ?></div>
            </div>
            <div class="sertifikat-kode"><?= e($s['kode_sertifikat']) ?></div>
            <div class="sertifikat-tanggal">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline;vertical-align:middle;margin-right:4px;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                Diterbitkan: <?= date('d M Y', strtotime($s['diterbitkan_at'])) ?>
            </div>
            <div class="sertifikat-actions">
                <a href="sertifikat.php?kursus_id=<?= $s['kursus_id'] ?>" target="_blank" class="btn btn-primary btn-sm" style="border-radius: 8px; flex: 1; text-align: center; padding: 9px 12px; font-size: 0.88rem;">
                    Lihat &amp; Cetak
                </a>
                <a href="kursus_detail.php?id=<?= $s['kursus_id'] ?>" class="btn btn-outline btn-sm" style="border-radius: 8px; flex: 1; text-align: center; padding: 9px 12px; font-size: 0.88rem;">
                    Kembali ke Kelas
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
