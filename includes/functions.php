<?php
// ---------------------------------------------------------
// Konfigurasi Session
// Timeout: 10 menit tidak ada aktivitas
// Cookie: hilang saat browser ditutup (lifetime = 0)
// ---------------------------------------------------------
define('SESSION_TIMEOUT', 600); // 10 menit dalam detik

ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
ini_set('session.cookie_lifetime', 0);   // Hilang saat browser ditutup
ini_set('session.use_strict_mode', 1);   // Tolak session ID yang tidak dikenal
ini_set('session.cookie_httponly', 1);   // Cegah akses JS ke cookie session
ini_set('session.cookie_samesite', 'Lax');

session_start();

date_default_timezone_set('Asia/Makassar');
require_once __DIR__ . '/../config/database.php';

// ---------------------------------------------------------
// Deteksi BASE_URL secara otomatis (misal: /lms atau /)
// ---------------------------------------------------------
if (!defined('BASE_URL')) {
    // Cari folder root project ini dari path file ini
    // __DIR__ = .../htdocs/lms/includes → naik 1 level = .../htdocs/lms
    $doc_root  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/');
    $proj_root = rtrim(str_replace('\\', '/', realpath(__DIR__ . '/..')), '/');
    $base      = str_replace($doc_root, '', $proj_root);
    define('BASE_URL', $base); // contoh: "/lms" atau ""
}

// ---------------------------------------------------------
// Remember Me — auto-login via cookie jika sesi kosong
// ---------------------------------------------------------
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_token'])) {
    $raw_token = $_COOKIE['remember_token'];
    $hashed    = hash('sha256', $raw_token);
    $stmt = $pdo->prepare("SELECT rt.user_id, u.nama, u.email, u.role
        FROM remember_tokens rt JOIN users u ON u.id = rt.user_id
        WHERE rt.token = ? AND rt.expires_at > NOW()");
    $stmt->execute([$hashed]);
    $auto = $stmt->fetch();
    if ($auto) {
        $_SESSION['user_id']    = $auto['user_id'];
        $_SESSION['user_nama']  = $auto['nama'];
        $_SESSION['user_email'] = $auto['email'];
        $_SESSION['user_role']  = $auto['role'];
        // Perpanjang cookie & token 30 hari lagi
        $new_token  = bin2hex(random_bytes(32));
        $new_hashed = hash('sha256', $new_token);
        $expires_db = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 30);
        $pdo->prepare("UPDATE remember_tokens SET token = ?, expires_at = ? WHERE token = ?")
            ->execute([$new_hashed, $expires_db, $hashed]);
        setcookie('remember_token', $new_token, time() + 60 * 60 * 24 * 30, '/', '', false, true);
    } else {
        // Token tidak valid / kadaluarsa — hapus cookie
        setcookie('remember_token', '', time() - 3600, '/', '', false, true);
    }
}

// ---------------------------------------------------------
// Helper umum
// ---------------------------------------------------------
function e($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect($path) {
    header("Location: $path");
    exit;
}

function is_logged_in() {
    if (!isset($_SESSION['user_id'])) return false;

    // Jika last_activity belum pernah di-set, inisialisasi sekarang
    if (!isset($_SESSION['last_activity'])) {
        $_SESSION['last_activity'] = time();
        return true;
    }

    // Cek apakah sesi sudah timeout
    if ((time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        return false;
    }

    // Perbarui timestamp aktivitas terakhir
    $_SESSION['last_activity'] = time();
    return true;
}

function current_user() {
    if (!is_logged_in()) return null;
    return [
        'id'    => $_SESSION['user_id'],
        'nama'  => $_SESSION['user_nama'],
        'email' => $_SESSION['user_email'],
        'role'  => $_SESSION['user_role'],
    ];
}

function require_login() {
    if (!is_logged_in()) {
        // Gunakan ?expired=1 agar notif tampil di halaman login
        // tanpa bergantung pada session (yang sudah di-destroy)
        redirect(BASE_URL . '/login.php?expired=1');
    }
}

// ---------------------------------------------------------
// Remember Me Helpers
// ---------------------------------------------------------
function set_remember_token($pdo, $user_id) {
    $token  = bin2hex(random_bytes(32));
    $hashed = hash('sha256', $token);
    $expires_db = date('Y-m-d H:i:s', time() + 60 * 60 * 24 * 30);
    // Hapus token lama milik user ini dulu
    $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?")->execute([$user_id]);
    $pdo->prepare("INSERT INTO remember_tokens (user_id, token, expires_at) VALUES (?, ?, ?)")  
        ->execute([$user_id, $hashed, $expires_db]);
    setcookie('remember_token', $token, time() + 60 * 60 * 24 * 30, '/', '', false, true);
}

function clear_remember_token($pdo, $user_id) {
    $pdo->prepare("DELETE FROM remember_tokens WHERE user_id = ?")->execute([$user_id]);
    setcookie('remember_token', '', time() - 3600, '/', '', false, true);
}

function require_role($roles) {
    require_login();
    $roles = is_array($roles) ? $roles : [$roles];
    if (!in_array($_SESSION['user_role'], $roles)) {
        redirect('/index.php');
    }
}

function flash($key, $message = null) {
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return;
    }
    if (!empty($_SESSION['flash'][$key])) {
        $msg = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $msg;
    }
    return null;
}

function format_tanggal($tanggal, $format = 'd M Y, H:i') {
    if (!$tanggal) return '-';
    return date($format, strtotime($tanggal));
}

// ---------------------------------------------------------
// Hitung progress belajar siswa dalam sebuah kursus
// ---------------------------------------------------------
function hitung_progress($pdo, $siswa_id, $kursus_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM materi WHERE kursus_id = ?");
    $stmt->execute([$kursus_id]);
    $total = (int) $stmt->fetch()['total'];

    if ($total === 0) return 0;

    $stmt = $pdo->prepare("SELECT COUNT(*) as selesai FROM materi_selesai ms
        JOIN materi m ON ms.materi_id = m.id
        WHERE ms.siswa_id = ? AND m.kursus_id = ?");
    $stmt->execute([$siswa_id, $kursus_id]);
    $selesai = (int) $stmt->fetch()['selesai'];

    return round(($selesai / $total) * 100);
}

// ---------------------------------------------------------
// Proteksi CSRF
// ---------------------------------------------------------
function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_token_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(get_csrf_token()) . '">';
}

function verify_csrf_token() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            die('CSRF token validation failed.');
        }
    }
}

// ---------------------------------------------------------
// Login Rate Limiting & Lockout
// ---------------------------------------------------------
function record_login_attempt($pdo, $email) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address, email) VALUES (?, ?)");
    $stmt->execute([$ip, $email]);
}

function clear_login_attempts($pdo, $email) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE email = ? OR ip_address = ?");
    $stmt->execute([$email, $ip]);
}

function is_login_locked_out($pdo, $email) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    // 5 percubaan gagal dalam 15 minit terakhir
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM login_attempts WHERE (email = ? OR ip_address = ?) AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    $stmt->execute([$email, $ip]);
    $count = (int) $stmt->fetch()['total'];
    return $count >= 5;
}

// ---------------------------------------------------------
// Notifikasi In-App
// ---------------------------------------------------------
function buat_notifikasi($pdo, $user_id, $pesan, $link = null) {
    $stmt = $pdo->prepare("INSERT INTO notifikasi (user_id, pesan, link) VALUES (?, ?, ?)");
    $stmt->execute([$user_id, $pesan, $link]);
}

function hitung_jumlah_notifikasi_baru($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM notifikasi WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    return (int) $stmt->fetch()['total'];
}

// ---------------------------------------------------------
// Hitung Nilai Akhir Berbobot per Kursus
// ---------------------------------------------------------
function hitung_nilai_akhir($pdo, $siswa_id, $kursus_id) {
    // Ambil bobot kursus
    $stmt = $pdo->prepare("SELECT bobot_tugas, bobot_kuis, bobot_proyek FROM kursus WHERE id = ?");
    $stmt->execute([$kursus_id]);
    $kursus = $stmt->fetch();
    if (!$kursus) return null;

    $w_tugas = (int) $kursus['bobot_tugas'];
    $w_kuis = (int) $kursus['bobot_kuis'];
    $w_proyek = (int) $kursus['bobot_proyek'];

    // 1. Rata-rata Tugas (menganggap yang belum dikerjakan/belum dinilai bernilai 0)
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM tugas WHERE kursus_id = ? AND kategori = 'tugas'");
    $stmt->execute([$kursus_id]);
    $total_tugas = (int) $stmt->fetch()['cnt'];

    if ($total_tugas > 0) {
        $stmt = $pdo->prepare("SELECT SUM(IFNULL(s.nilai, 0)) as total_val FROM tugas t 
            LEFT JOIN submisi_tugas s ON s.tugas_id = t.id AND s.siswa_id = ?
            WHERE t.kursus_id = ? AND t.kategori = 'tugas'");
        $stmt->execute([$siswa_id, $kursus_id]);
        $sum_tugas = (float) $stmt->fetch()['total_val'];
        $avg_tugas = $sum_tugas / $total_tugas;
    } else {
        $avg_tugas = null;
    }

    // 2. Rata-rata Proyek (menganggap yang belum dikerjakan/belum dinilai bernilai 0)
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM tugas WHERE kursus_id = ? AND kategori = 'proyek'");
    $stmt->execute([$kursus_id]);
    $total_proyek = (int) $stmt->fetch()['cnt'];

    if ($total_proyek > 0) {
        $stmt = $pdo->prepare("SELECT SUM(IFNULL(s.nilai, 0)) as total_val FROM tugas t 
            LEFT JOIN submisi_tugas s ON s.tugas_id = t.id AND s.siswa_id = ?
            WHERE t.kursus_id = ? AND t.kategori = 'proyek'");
        $stmt->execute([$siswa_id, $kursus_id]);
        $sum_proyek = (float) $stmt->fetch()['total_val'];
        $avg_proyek = $sum_proyek / $total_proyek;
    } else {
        $avg_proyek = null;
    }

    // 3. Rata-rata Kuis (menganggap yang belum dikerjakan bernilai 0)
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM kuis WHERE kursus_id = ?");
    $stmt->execute([$kursus_id]);
    $total_kuis = (int) $stmt->fetch()['cnt'];

    if ($total_kuis > 0) {
        $stmt = $pdo->prepare("SELECT SUM(IFNULL(ks.nilai, 0)) as total_val FROM kuis k 
            LEFT JOIN kuis_submisi ks ON ks.kuis_id = k.id AND ks.siswa_id = ?
            WHERE k.kursus_id = ?");
        $stmt->execute([$siswa_id, $kursus_id]);
        $sum_kuis = (float) $stmt->fetch()['total_val'];
        $avg_kuis = $sum_kuis / $total_kuis;
    } else {
        $avg_kuis = null;
    }

    // Jika belum ada komponen terisi sama sekali
    if ($avg_tugas === null && $avg_proyek === null && $avg_kuis === null) {
        return null;
    }

    $total_bobot_aktif = 0;
    $total_skor = 0;

    if ($avg_tugas !== null) {
        $total_bobot_aktif += $w_tugas;
        $total_skor += (float)$avg_tugas * $w_tugas;
    }
    if ($avg_proyek !== null) {
        $total_bobot_aktif += $w_proyek;
        $total_skor += (float)$avg_proyek * $w_proyek;
    }
    if ($avg_kuis !== null) {
        $total_bobot_aktif += $w_kuis;
        $total_skor += (float)$avg_kuis * $w_kuis;
    }

    if ($total_bobot_aktif === 0) return 0;
    return round($total_skor / $total_bobot_aktif, 1);
}

// ---------------------------------------------------------
// Cek apakah seluruh tugas & kuis sudah dikerjakan
// ---------------------------------------------------------
function apakah_tugas_selesai($pdo, $siswa_id, $kursus_id) {
    // Total tugas
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM tugas WHERE kursus_id = ?");
    $stmt->execute([$kursus_id]);
    $total_tugas = (int) $stmt->fetch()['cnt'];

    // Total kuis
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM kuis WHERE kursus_id = ?");
    $stmt->execute([$kursus_id]);
    $total_kuis = (int) $stmt->fetch()['cnt'];

    $total_wajib = $total_tugas + $total_kuis;
    if ($total_wajib === 0) return true;

    // Submisi tugas
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM submisi_tugas s 
        JOIN tugas t ON s.tugas_id = t.id 
        WHERE t.kursus_id = ? AND s.siswa_id = ?");
    $stmt->execute([$kursus_id, $siswa_id]);
    $done_tugas = (int) $stmt->fetch()['cnt'];

    // Submisi kuis
    $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM kuis_submisi ks 
        JOIN kuis k ON ks.kuis_id = k.id 
        WHERE k.kursus_id = ? AND ks.siswa_id = ?");
    $stmt->execute([$kursus_id, $siswa_id]);
    $done_kuis = (int) $stmt->fetch()['cnt'];

    return ($done_tugas + $done_kuis) >= $total_wajib;
}
