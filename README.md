# Kelasku — Sistem Kursus Online (LMS Sederhana)

Website LMS sederhana dengan fitur inti: **Siswa, Instruktur, Materi, Tugas, Nilai, dan Progress belajar**.
Dibangun dengan PHP native (tanpa framework) + MySQL (phpMyAdmin) + CSS.

## Fitur

- **3 Role pengguna**: Admin, Instruktur, Siswa
- **Admin**: kelola semua pengguna (tambah/hapus), pantau semua kursus
- **Instruktur**: buat & kelola kursus, materi, tugas, menilai tugas siswa, lihat progress siswa
- **Siswa**: jelajahi & daftar kursus, belajar materi (tandai selesai), kumpulkan tugas, lihat nilai & progress belajar

## Cara Instalasi (XAMPP / Laragon / sejenisnya)

1. **Copy folder project**
   Salin seluruh folder `lms` ini ke folder `htdocs` (XAMPP) atau `www` (Laragon).
   Contoh: `C:\xampp\htdocs\lms`

2. **Buat database lewat phpMyAdmin**
   - Buka `http://localhost/phpmyadmin`
   - Klik tab **Import**
   - Pilih file `database.sql` yang ada di folder ini
   - Klik **Go / Kirim**
   - Database `lms_kursus` beserta tabel dan data contoh akan otomatis dibuat

3. **Sesuaikan koneksi database (jika perlu)**
   Buka file `config/database.php`. Secara default sudah diset untuk XAMPP:
   ```php
   DB_HOST = 'localhost'
   DB_NAME = 'lms_kursus'
   DB_USER = 'root'
   DB_PASS = ''
   ```
   Sesuaikan `DB_USER` dan `DB_PASS` jika pengaturan MySQL kamu berbeda.

4. **Jalankan website**
   Buka browser dan akses:
   ```
   http://localhost/lms/
   ```

## Data Dummy

Database sudah diisi dengan data contoh yang cukup ramai supaya terasa seperti sistem yang sungguhan dipakai:

- **1 admin**, **7 instruktur**, **160 siswa**
- **10 kursus** dengan berbagai tema (PHP, HTML/CSS, Python, Digital Marketing, Bahasa Inggris, Agile & Scrum, Data Science, UI/UX, Jaringan Komputer, Keamanan Siber)
- Setiap kursus memiliki **5-6 materi** dan **3 tugas**
- Setiap kursus memiliki **20-38 siswa terdaftar** (dipilih acak dari 160 siswa)
- Progress belajar tiap siswa **bervariasi acak** (ada yang baru mulai, ada yang hampir selesai, ada yang sudah 100%)
- Sebagian tugas sudah **dikumpulkan & dinilai**, sebagian **dikumpulkan tapi belum dinilai** (untuk mengetes fitur "Menunggu Dinilai" di sisi instruktur), dan sebagian **belum dikumpulkan sama sekali**

## Akun Percobaan (Demo)

| Peran      | Email               | Password        |
|------------|----------------------|------------------|
| Admin      | admin@lms.local       | admin123         |
| Instruktur | budi@lms.local        | instruktur123    |
| Siswa      | sari@lms.local         | siswa123         |

**Semua akun instruktur dan siswa dummy lainnya** memakai password seragam supaya gampang dicoba:
- Semua **instruktur dummy** (siti@lms.local, andi@lms.local, rina@lms.local, dedi@lms.local, maya@lms.local, fajar@lms.local) → password: `instruktur123`
- Semua **siswa dummy** (siswa001@lms.local sampai siswa160@lms.local, kecuali Sari yang emailnya sari@lms.local) → password: `siswa123`

Kamu bisa lihat daftar lengkap nama & email semua pengguna lewat phpMyAdmin di tabel `users`, atau lewat menu **Kelola Pengguna** saat login sebagai admin.

Siswa baru juga bisa mendaftar sendiri lewat halaman **Daftar**. Akun instruktur dan admin dibuat oleh Admin lewat menu **Kelola Pengguna**.

## Struktur Folder

```
lms/
├── admin/            -> halaman khusus admin
├── instruktur/        -> halaman khusus instruktur
├── siswa/             -> halaman khusus siswa
├── includes/          -> header, footer, fungsi bantu, autentikasi
├── config/            -> konfigurasi koneksi database
├── assets/css/        -> stylesheet
├── database.sql       -> file import untuk phpMyAdmin
├── index.php          -> halaman awal (mengarahkan sesuai role)
├── login.php
├── register.php
└── logout.php
```

## Catatan

- Password disimpan ter-enkripsi menggunakan `password_hash()` bawaan PHP (bcrypt), aman untuk pembelajaran/skripsi.
- Progress belajar dihitung otomatis berdasarkan jumlah materi yang sudah ditandai "selesai" oleh siswa dibanding total materi di kursus tersebut.
- Silakan dikembangkan lebih lanjut, misalnya menambahkan upload file materi/tugas, forum diskusi, atau sertifikat kelulusan.
