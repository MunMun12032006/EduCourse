<?php
require_once __DIR__ . '/../includes/functions.php';
require_login();
$uid = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$kursus_id = (int) ($_GET['kursus_id'] ?? 0);
$siswa_id = (int) ($_GET['siswa_id'] ?? 0);

// Jika parameter siswa_id kosong dan role adalah siswa, default ke user saat ini
if ($siswa_id === 0 && $user_role === 'siswa') {
    $siswa_id = $uid;
}

// Ambil data sertifikat
$stmt = $pdo->prepare("SELECT s.*, k.judul AS kursus_judul, u.nama AS instruktur_nama, us.nama AS siswa_nama, k.instruktur_id 
    FROM sertifikat s
    JOIN kursus k ON s.kursus_id = k.id
    JOIN users u ON k.instruktur_id = u.id
    JOIN users us ON s.siswa_id = us.id
    WHERE s.kursus_id = ? AND s.siswa_id = ?");
$stmt->execute([$kursus_id, $siswa_id]);
$cert = $stmt->fetch();

if (!$cert) {
    flash('error', 'Sertifikat belum tersedia atau kriteria kelulusan belum terpenuhi.');
    if ($user_role === 'instruktur') {
        redirect("../instruktur/kursus_detail.php?id=$kursus_id");
    } else {
        redirect("kursus_detail.php?id=$kursus_id");
    }
}

// Proteksi Keamanan Akses
if ($user_role === 'siswa' && $siswa_id !== $uid) {
    flash('error', 'Anda tidak memiliki hak akses untuk melihat sertifikat ini.');
    redirect("kursus.php");
}
if ($user_role === 'instruktur' && (int)$cert['instruktur_id'] !== $uid) {
    flash('error', 'Anda tidak memiliki hak akses untuk melihat sertifikat ini.');
    redirect("../instruktur/kursus.php");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sertifikat Kelulusan — <?= e($cert['siswa_nama']) ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Playfair+Display:ital,wght@0,600;0,700;1,400&display=swap');
        
        body {
            margin: 0;
            padding: 40px 20px;
            background-color: #f1f5f9;
            font-family: 'Inter', sans-serif;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }

        .no-print-bar {
            margin-bottom: 24px;
            text-align: center;
        }

        .btn {
            display: inline-block;
            background: #1b365d;
            color: #fff;
            padding: 10px 24px;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            font-size: 0.95rem;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 6px -1px rgba(27, 54, 93, 0.2);
            transition: all 0.2s ease;
            margin: 0 8px;
        }
        .btn:hover {
            background: #0f1e36;
            transform: translateY(-1px);
        }
        .btn-outline {
            background: #ffffff;
            color: #1b365d;
            border: 1px solid #1b365d;
            box-shadow: none;
        }
        .btn-outline:hover {
            background: #f8fafc;
        }

        /* Certificate Styling */
        .cert-border {
            background-color: #ffffff;
            width: 842px;
            height: 595px;
            padding: 24px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
            position: relative;
            box-sizing: border-box;
            border-radius: 4px;
        }

        .cert-inner {
            border: 8px double #c5a880;
            height: 100%;
            padding: 30px;
            box-sizing: border-box;
            text-align: center;
            background-image: radial-gradient(circle, #fcfcf9 0%, #f7f5ef 100%);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            align-items: center;
            position: relative;
        }

        .cert-header {
            font-size: 0.85rem;
            letter-spacing: 4px;
            text-transform: uppercase;
            color: #8b7355;
            font-weight: 700;
            margin-top: 10px;
        }

        .cert-logo {
            font-size: 1.4rem;
            font-weight: 700;
            color: #1b365d;
            margin-top: 10px;
        }

        .cert-title {
            font-family: 'Playfair Display', serif;
            font-size: 2.8rem;
            font-weight: 700;
            color: #1e293b;
            margin: 10px 0;
            font-style: italic;
        }

        .cert-to {
            font-size: 1.05rem;
            color: #64748b;
            margin: 0;
        }

        .cert-name {
            font-family: 'Playfair Display', serif;
            font-size: 2.4rem;
            font-weight: 700;
            color: #8b7355;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 8px;
            margin: 10px 0;
            min-width: 320px;
            display: inline-block;
        }

        .cert-text {
            font-size: 0.98rem;
            color: #475569;
            max-width: 580px;
            line-height: 1.6;
            margin: 10px 0;
        }

        .cert-course {
            font-weight: 700;
            color: #1e293b;
            font-size: 1.15rem;
        }

        .cert-footer {
            width: 100%;
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 10px;
            padding: 0 40px;
            box-sizing: border-box;
        }

        .signature-block {
            text-align: center;
            width: 180px;
        }
        .signature-line {
            border-top: 1px solid #cbd5e1;
            margin-top: 40px;
            padding-top: 6px;
            font-size: 0.82rem;
            font-weight: 600;
            color: #334155;
        }
        
        .verify-code {
            text-align: right;
            font-size: 0.75rem;
            color: #94a3b8;
            max-width: 220px;
        }

        /* Print Media Setup */
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .no-print-bar {
                display: none;
            }
            .cert-border {
                box-shadow: none;
                padding: 0;
                margin: 0;
                width: 100%;
                height: 100%;
            }
            @page {
                size: landscape;
                margin: 0;
            }
        }
    </style>
</head>
<body>

    <div class="no-print-bar">
        <button onclick="window.print();" class="btn">Cetak / Simpan PDF</button>
        <a href="kursus_detail.php?id=<?= $kursus_id ?>" class="btn btn-outline">Kembali ke Kelas</a>
    </div>

    <!-- Halaman Sertifikat A4 Lanskap -->
    <div class="cert-border">
        <div class="cert-inner">
            <div class="cert-logo">EduCourse</div>
            <div class="cert-header">Sertifikat Kelulusan</div>
            
            <div class="cert-title">Certificate of Completion</div>
            
            <p class="cert-to">Dengan bangga mempersembahkan sertifikat ini kepada:</p>
            
            <div class="cert-name"><?= e($cert['siswa_nama']) ?></div>
            
            <p class="cert-text">
                yang telah menyelesaikan seluruh materi pembelajaran, kuis otomatis, dan tugas praktik dengan sukses, serta memenuhi semua kriteria kelulusan akademik pada mata kuliah:
                <br>
                <span class="cert-course">"<?= e($cert['kursus_judul']) ?>"</span>
            </p>

            <div class="cert-footer">
                <div class="signature-block">
                    <div style="font-family:'Playfair Display', serif; font-size:1.1rem; color:#475569; font-style:italic; line-height:1; margin-bottom:-25px;">
                        <?= e($cert['instruktur_nama']) ?>
                    </div>
                    <div class="signature-line">Instruktur Kursus</div>
                </div>
                
                <div class="verify-code">
                    <strong>Kode Verifikasi Sertifikat:</strong><br>
                    <?= e($cert['kode_sertifikat']) ?><br>
                    Diterbitkan: <?= date('d M Y', strtotime($cert['diterbitkan_at'])) ?>
                </div>
            </div>
        </div>
    </div>

</body>
</html>
