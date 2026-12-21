# HotelKu - Sistem Informasi Hotel untuk Resepsionis

Aplikasi web untuk mengelola kamar, tamu, reservasi, dan pembayaran hotel. Dibuat untuk tugas mata kuliah Basis Data
(database relasional, ERD, CRUD, SQL, transaksi) dengan desain mengikuti tiga screenshot acuan (login, dashboard, reservasi baru).

**Teknologi:** PHP 8.1+ (PDO, session), MySQL/MariaDB, HTML/CSS/JavaScript murni, font Poppins.
Tanpa framework dan tanpa Node.js/Python, sehingga cocok untuk XAMPP dan hosting gratis.

> **Catatan ruang lingkup.** Proyek ini mengikuti konsep **HotelKu** (sistem internal resepsionis), bukan situs pemesanan
> publik NESTORA HOTEL dari master prompt awal. Fitur Nestora yang tidak ada di sini: beranda publik, pencarian multi-hotel,
> registrasi tamu, favorit, ulasan, promo, dan panel foto-slot. Pembayaran di sini adalah **pencatatan status** oleh resepsionis
> (QRIS, Tunai, Transfer Bank, Kartu Debit); tidak ada integrasi bank atau payment gateway.
> Data dalam database adalah **data demo**.

## Fitur

| Halaman | Fungsi |
|---------|--------|
| Masuk | Login, hash password, pembatasan percobaan (5 gagal = tunggu 60 detik), regenerasi session |
| Dashboard | Total kamar, tersedia, terisi, pembayaran pending; status kamar; 5 reservasi terbaru |
| Data Kamar | Tambah, ubah, hapus (admin), status Perawatan; status Terisi dihitung otomatis |
| Tipe Kamar (admin) | Kelola tipe, harga per malam, kapasitas |
| Data Tamu | CRUD tamu, pencarian, kode otomatis T-01, T-02, ... |
| Reservasi | Reservasi baru, cek bentrok tanggal, check-out, pembatalan, filter, cetak bukti |
| Pembayaran | Daftar, tandai Lunas/Gagal, ringkasan total diterima dan menunggu |
| Bukti Reservasi | Halaman cetak (Ctrl+P / simpan PDF) |
| Ganti Password | Wajib dilakukan untuk akun demo |

**Aturan bisnis penting**
- Reservasi bentrok pada kamar yang sama ditolak; check-out di hari yang sama dengan check-in orang lain diperbolehkan.
- Pemesanan memakai transaksi + `SELECT ... FOR UPDATE` untuk mencegah double booking.
- Check-out hanya bisa jika pembayaran Lunas. Pembatalan: Lunas menjadi Refund, Pending menjadi Gagal.
- Total harga dihitung di server dari harga tipe kamar x jumlah malam, lalu disimpan sebagai snapshot.

## Akun demo

| Peran | Username | Password awal |
|-------|----------|---------------|
| Resepsionis | `resepsionis` | `resepsionis123` |
| Admin | `admin` | `admin12345` |

**Wajib diganti** lewat menu *Ganti password* sebelum aplikasi diakses orang lain. Admin dapat menghapus data dan mengelola tipe kamar;
resepsionis tidak.

## Mulai cepat (XAMPP)
1. Salin folder ini ke `C:\xampp\htdocs\hotelku`.
2. Start Apache dan MySQL, buka phpMyAdmin, **Import** `database/hotelku.sql`.
3. Buka http://localhost/hotelku/ dan login.

Rincian: [docs/PANDUAN_XAMPP.md](docs/PANDUAN_XAMPP.md). Hosting online: [docs/PANDUAN_HOSTING.md](docs/PANDUAN_HOSTING.md).

## Struktur folder

```
hotelku/
├── index.php, login.php, logout.php, password.php
├── dashboard.php, rooms.php, room-types.php, guests.php
├── reservations.php, reservation-new.php, payments.php, receipt.php
├── config/        app.php, database.php, env.local.php, env.hosting.example.php  (dilindungi .htaccess)
├── includes/      bootstrap, db (PDO), helpers, auth, layout                       (dilindungi .htaccess)
├── assets/        css/app.css, js/app.js
├── database/      hotelku.sql, hotelku_hosting.sql, queries_contoh.sql             (dilindungi .htaccess)
├── docs/          ERD.png/.svg/.md, PANDUAN_XAMPP, PANDUAN_HOSTING, PENGUJIAN, PANDUAN_ADMIN
└── tests/         e2e.py  (hanya untuk komputer lokal, jangan diunggah ke hosting)
```

## Database (db_hotelku)
6 tabel: `users`, `guests`, `room_types`, `rooms`, `reservations`, `payments`, lengkap dengan PK, FK, UNIQUE, CHECK, dan index.
Relasi: guests 1-N reservations, rooms 1-N reservations, users 1-N reservations, room_types 1-N rooms, reservations 1-1 payments.
Normalisasi sampai 3NF. Gambar dan penjelasan relasi: [docs/ERD.md](docs/ERD.md). Contoh JOIN, agregasi, VIEW, UPDATE, DELETE,
dan transaksi: `database/queries_contoh.sql`.

## Keamanan yang diterapkan
- `password_hash()` / `password_verify()`; hash otomatis diperbarui bila algoritma berubah.
- Semua query memakai **prepared statements PDO** (emulasi dimatikan).
- Output di-escape dengan `htmlspecialchars` (anti-XSS); token **CSRF** pada semua form POST termasuk logout.
- Cookie session `HttpOnly`, `SameSite=Lax`, `Secure` saat HTTPS; ID session diganti saat login.
- Kontrol akses berbasis peran (admin vs resepsionis) di sisi server.
- Konfigurasi database terpisah (lokal vs hosting) dan folder `config/`, `includes/`, `database/` diblokir lewat `.htaccess`.

## Batasan yang perlu Anda ketahui
- Belum dipublikasikan ke internet; link publik baru ada setelah Anda mengikuti panduan hosting.
- Sudah diuji di PHP 8.3 + MariaDB 10.11 dan Chrome. Belum diuji di InfinityFree sungguhan.
- Kolom `.htaccess` hanya bekerja di server Apache/LiteSpeed; periksa langkah verifikasi 403 di panduan hosting.
- Tanpa pengelolaan akun pengguna lewat antarmuka (akun tambahan dibuat lewat phpMyAdmin, lihat PANDUAN_ADMIN).
