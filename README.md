# Bank Tracker (Tracker Mutasi Bank)

Aplikasi berbasis web untuk mengelola dan melacak riwayat mutasi dari beberapa bank di Indonesia (BCA, BSI, Maybank, CIMB Niaga) secara mandiri dan aman.

## Fitur Utama

- **Multi-Bank Support**: Mendukung pengelolaan mutasi untuk bank BCA, BSI (Bank Syariah Indonesia), Maybank, dan CIMB Niaga.
- **Statement Parser (PDF)**: Mengimpor data transaksi secara otomatis dengan mengunggah file pernyataan/mutasi rekening berformat PDF (menggunakan parser PDF).
- **Manajemen Mutasi**: 
  - Pencarian, penyaringan (filter), dan pengurutan data transaksi.
  - Fitur edit massal (*bulk edit*) untuk mengubah tipe transaksi atau nominal.
  - Hapus data transaksi terpilih atau seluruh riwayat mutasi sekaligus.
- **Perhitungan Saldo Real-time**: Mengalkulasi saldo akhir saat ini berdasarkan konfigurasi saldo awal dan akumulasi nominal debet/kredit yang tercatat.
- **Ekspor Data**: Mengekspor daftar mutasi transaksi ke dalam format file CSV.
- **Keamanan & Multi-User**:
  - Sistem login berbasis sesi (*session-based authentication*).
  - Pembatasan hak akses (*role-based authorization*) seperti Admin.
  - Fitur otomatis keluar jika tidak ada aktivitas selama 15 menit (*session timeout*).

## Kebutuhan Sistem

Sebelum menjalankan aplikasi ini, pastikan sistem Anda telah memenuhi persyaratan berikut:

- **PHP**: Versi 8.0 atau yang lebih baru.
- **Database**: MySQL / MariaDB.
- **Composer**: Untuk instalasi dependensi PHP.
- **Web Server**: Laragon, XAMPP, atau Apache/Nginx standalone.

---

## Cara Instalasi & Konfigurasi

### 1. Clone Repository
Unduh kode sumber aplikasi ini dari GitHub:
```bash
git clone <URL_REPOSITORY_ANDA>
cd bca
```

### 2. Install Dependensi PHP
Aplikasi ini menggunakan pustaka `smalot/pdfparser` untuk membaca isi file PDF mutasi bank. Jalankan perintah berikut untuk menginstalnya:
```bash
composer install
```

### 3. Setup Database
1. Buat database baru di MySQL dengan nama `bca_tracker`.
2. Impor struktur tabel dari berkas `bca_tracker.sql` yang berada di direktori utama proyek:
   ```bash
   mysql -u root -p bca_tracker < bca_tracker.sql
   ```
   *Atau gunakan tools GUI seperti phpMyAdmin, DBeaver, atau HeidiSQL untuk mengimpor file `bca_tracker.sql`.*

### 4. Tambahkan User Default (Admin)
Karena sistem pendaftaran user memerlukan akses admin, Anda perlu menambahkan user pertama (administrator) secara manual ke dalam database. Jalankan query SQL berikut di database Anda:

```sql
INSERT INTO `users` (`username`, `password`, `role`) 
VALUES ('admin', '$2y$10$tMh3.eWfHj/7Rsw.a27N9OFm4GgeT.zG35rW.V2b1m2gXJjSre1g.', 'admin');
```
> **Catatan**: Query di atas membuat user dengan username: **`admin`** dan password: **`admin123`** (menggunakan enkripsi `PASSWORD_DEFAULT` PHP).

### 5. Konfigurasi Koneksi Database
Buka berkas `config.php` dan sesuaikan kredensial koneksi database dengan server lokal Anda:
```php
$host = 'localhost';
$db   = 'bca_tracker';
$user = 'root'; // Username database Anda
$pass = '';     // Password database Anda
```

### 6. Jalankan Aplikasi
- **Laragon/XAMPP**: Pindahkan folder proyek ke direktori `www` (Laragon) atau `htdocs` (XAMPP), lalu akses lewat browser: `http://localhost/bca`.
- **PHP Built-in Server**: Jalankan perintah berikut di terminal pada folder proyek:
  ```bash
  php -S localhost:8000
  ```
  Lalu buka [http://localhost:8000](http://localhost:8000) di browser Anda.

---

## Lisensi
Proyek ini dibuat untuk penggunaan internal dan bersifat sumber terbuka (open-source).
