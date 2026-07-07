<?php
// =========================================================
// Konfigurasi koneksi database
// Sesuaikan DB_USER dan DB_PASS dengan pengaturan XAMPP/phpMyAdmin kamu.
// Default XAMPP biasanya: user = root, password = (kosong)
// =========================================================

define('DB_HOST', 'localhost');
define('DB_NAME', 'lms_kursus');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Koneksi database gagal. Pastikan database "lms_kursus" sudah diimpor lewat phpMyAdmin dan pengaturan di config/database.php sudah benar. Detail: ' . $e->getMessage());
}
