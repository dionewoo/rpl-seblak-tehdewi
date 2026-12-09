# Seblak Teh Dewi — Aplikasi Web Fullstack (PHP 8 + MySQL)

Aplikasi pemesanan mandiri, antrean dapur, dan manajemen kasir/admin berbasis **PHP 8 + MySQL** siap pakai untuk **Laragon** dan **XAMPP**.

## Halaman & Portal

- **Halaman Utama** ([index.php](index.php)): Menampilkan 3 tab peran (`Pelanggan`, `Dapur`, `Kasir & Admin`) di bagian atas.
  - **Pelanggan**: Katalog menu, filter kategori & pencarian, keranjang multi-menu, pemesanan dengan slot jam real-time, pembayaran **QRIS** (gambar QRIS warung + upload bukti transfer) atau **Tunai**, lacak pesanan & cetak struk.
  - **Dapur** *(login diperlukan)*: Antrean pesanan real-time (auto-refresh 5 detik), status `Menunggu` → `Diproses` → `Siap` → `Selesai`.
  - **Kasir & Admin** *(login diperlukan)*: Verifikasi pembayaran (termasuk pratinjau bukti QRIS), CRUD penuh Menu & Add-on + upload foto, Laporan Penjualan (Harian/Mingguan/Bulanan/Custom, grafik SVG, Export CSV, Cetak), Kelola Akun Staff, dan Pengaturan Warung + Upload QRIS.
- **Tautan Khusus Pelanggan (Untuk QR Code Meja/Kasir)**: [pelanggan.php](pelanggan.php) (hanya menampilkan menu & pesanan pelanggan tanpa tab Dapur/Admin; mendukung parameter meja seperti `pelanggan.php?meja=1`).
- **Pembuat & Cetak QR Pelanggan**: [qr.php](qr.php) (khusus Admin, menghasilkan poster/stiker QR siap cetak yang mengarah ke `pelanggan.php`).
- **Tautan Langsung Portal Staff**: [staff.php](staff.php), [dapur.php](dapur.php), atau [admin.php](admin.php).
- **Struk Pesanan** ([receipt.php](receipt.php)): Halaman struk cetak untuk pelanggan & kasir.
- **Diagnostik Setup** ([setup.php](setup.php)): Pengecekan ekstensi PHP dan status koneksi MySQL.

---

## Cara Menjalankan

### Opsi 1: PHP Built-in Server + MySQL XAMPP (Tanpa Pindah Folder)
1. Nyalakan service **MySQL** di **XAMPP Control Panel** (atau Laragon).
2. Jalankan perintah berikut di folder `c:\uas-rpl`:
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000
   ```
3. Buka di browser:
   - Pelanggan: `http://localhost:8000/`
   - Portal Staff: `http://localhost:8000/staff.php`
   - Diagnostik Setup: `http://localhost:8000/setup.php`

### Opsi 2: Apache XAMPP (`http://localhost/uas-rpl/`)
1. Hubungkan folder ke `C:\xampp\htdocs\uas-rpl` (atau salin foldernya):
   ```powershell
   New-Item -ItemType Junction -Path C:\xampp\htdocs\uas-rpl -Target C:\uas-rpl
   ```
2. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
3. Buka `http://localhost/uas-rpl/` dan `http://localhost/uas-rpl/staff.php`.

---

## Konfigurasi Database & Akun Awal

- Konfigurasi koneksi berada di [config/database.php](config/database.php) (`127.0.0.1:3306`, database `seblak_teh_dewi`, user `root`, password kosong).
- Database, tabel, dan data awal otomatis dibuat dari [database/schema.sql](database/schema.sql) pada akses pertama (atau dapat diimpor manual lewat phpMyAdmin/HeidiSQL).
- **Kredensial awal** *(harap segera ganti password lewat menu **Pengaturan** atau **Kelola Staff** setelah login pertama)*:
  - **Admin / Kasir**: username `admin`, password `1234`
  - **Dapur**: username `dapur`, password `1234`
