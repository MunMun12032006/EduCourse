-- =========================================================
-- LMS Update Migrations SQL
-- =========================================================

USE lms_kursus;

-- 1. Tambah kolom baru di tabel kursus
ALTER TABLE kursus ADD COLUMN IF NOT EXISTS kode_matkul VARCHAR(20) DEFAULT NULL AFTER judul;
ALTER TABLE kursus ADD COLUMN IF NOT EXISTS semester VARCHAR(50) DEFAULT NULL AFTER kode_matkul;
ALTER TABLE kursus ADD COLUMN IF NOT EXISTS bobot_tugas INT DEFAULT 40 AFTER semester;
ALTER TABLE kursus ADD COLUMN IF NOT EXISTS bobot_kuis INT DEFAULT 30 AFTER bobot_tugas;
ALTER TABLE kursus ADD COLUMN IF NOT EXISTS bobot_proyek INT DEFAULT 30 AFTER bobot_kuis;
ALTER TABLE kursus ADD COLUMN IF NOT EXISTS nilai_kelulusan INT DEFAULT 70 AFTER bobot_proyek;

-- 2. Tambah kolom baru di tabel tugas
ALTER TABLE tugas ADD COLUMN IF NOT EXISTS kategori ENUM('tugas', 'proyek') DEFAULT 'tugas' AFTER deskripsi;

-- 3. Tabel password_resets
CREATE TABLE IF NOT EXISTS password_resets (
    email VARCHAR(150) NOT NULL,
    token VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    KEY idx_email_token (email, token)
) ENGINE=InnoDB;

-- 4. Tabel login_attempts
CREATE TABLE IF NOT EXISTS login_attempts (
    ip_address VARCHAR(45) NOT NULL,
    email VARCHAR(150) NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 5. Tabel pengumuman
CREATE TABLE IF NOT EXISTS pengumuman (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kursus_id INT NOT NULL,
    judul VARCHAR(150) NOT NULL,
    konten TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kursus_id) REFERENCES kursus(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Tabel diskusi
CREATE TABLE IF NOT EXISTS diskusi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kursus_id INT NOT NULL,
    materi_id INT DEFAULT NULL,
    tugas_id INT DEFAULT NULL,
    user_id INT NOT NULL,
    parent_id INT DEFAULT NULL,
    komentar TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kursus_id) REFERENCES kursus(id) ON DELETE CASCADE,
    FOREIGN KEY (materi_id) REFERENCES materi(id) ON DELETE CASCADE,
    FOREIGN KEY (tugas_id) REFERENCES tugas(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parent_id) REFERENCES diskusi(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. Tabel notifikasi
CREATE TABLE IF NOT EXISTS notifikasi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    pesan TEXT NOT NULL,
    link VARCHAR(255) DEFAULT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 8. Tabel presensi_sesi
CREATE TABLE IF NOT EXISTS presensi_sesi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kursus_id INT NOT NULL,
    judul VARCHAR(150) NOT NULL,
    tanggal DATE NOT NULL,
    waktu_mulai TIME NOT NULL,
    waktu_selesai TIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kursus_id) REFERENCES kursus(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 9. Tabel presensi_siswa
CREATE TABLE IF NOT EXISTS presensi_siswa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sesi_id INT NOT NULL,
    siswa_id INT NOT NULL,
    waktu_hadir TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unik_presensi (sesi_id, siswa_id),
    FOREIGN KEY (sesi_id) REFERENCES presensi_sesi(id) ON DELETE CASCADE,
    FOREIGN KEY (siswa_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 10. Tabel kuis
CREATE TABLE IF NOT EXISTS kuis (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kursus_id INT NOT NULL,
    judul VARCHAR(150) NOT NULL,
    deskripsi TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kursus_id) REFERENCES kursus(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 11. Tabel kuis_soal
CREATE TABLE IF NOT EXISTS kuis_soal (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kuis_id INT NOT NULL,
    pertanyaan TEXT NOT NULL,
    opsi_a VARCHAR(255) NOT NULL,
    opsi_b VARCHAR(255) NOT NULL,
    opsi_c VARCHAR(255) NOT NULL,
    opsi_d VARCHAR(255) NOT NULL,
    kunci CHAR(1) NOT NULL,
    FOREIGN KEY (kuis_id) REFERENCES kuis(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 12. Tabel kuis_submisi
CREATE TABLE IF NOT EXISTS kuis_submisi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kuis_id INT NOT NULL,
    siswa_id INT NOT NULL,
    nilai INT NOT NULL,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unik_kuis_submisi (kuis_id, siswa_id),
    FOREIGN KEY (kuis_id) REFERENCES kuis(id) ON DELETE CASCADE,
    FOREIGN KEY (siswa_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 13. Tabel sertifikat
CREATE TABLE IF NOT EXISTS sertifikat (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kursus_id INT NOT NULL,
    siswa_id INT NOT NULL,
    kode_sertifikat VARCHAR(50) NOT NULL UNIQUE,
    diterbitkan_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unik_sertifikat (kursus_id, siswa_id),
    FOREIGN KEY (kursus_id) REFERENCES kursus(id) ON DELETE CASCADE,
    FOREIGN KEY (siswa_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
