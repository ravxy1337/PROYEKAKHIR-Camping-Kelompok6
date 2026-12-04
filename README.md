# RimbaCamp

Sistem Informasi Penyewaan Alat Camping Berbasis Web untuk tugas Praktikum Pemrograman Berbasis Web Lanjut (PBWL).

## Deskripsi Aplikasi

**RimbaCamp** adalah aplikasi web penyewaan perlengkapan camping yang menghubungkan tiga peran pengguna dalam satu alur operasional:

- **Pelanggan**: menelusuri katalog alat, menjalankan simulasi stok dan estimasi biaya berdasarkan rentang tanggal, mengisi keranjang lintas kategori, melakukan checkout (DP 50% atau Lunas 100%) dengan verifikasi NIK 16 digit dan unggah KTP, serta memantau status sewa secara langsung.
- **Petugas**: memverifikasi pesanan masuk (bukti transfer, foto KTP, dan data NIK), menyetujui atau menolak pesanan dengan alasan, melayani serah terima dan pelunasan sisa DP di toko, mencetak struk, mencatat pengembalian beserta denda kerusakan/keterlambatan, serta menginput pesanan langsung di toko (walk-in).
- **Admin**: mengelola data master (kategori, alat, paket sewa, metode pembayaran, pengguna internal & pelanggan), memantau statistik dan grafik dashboard, melunasi catatan denda, serta memfilter, mencetak, dan mengekspor laporan transaksi ke Excel.

### Teknologi Utama

- Laravel 13 (PHP >= 8.3)
- Tailwind CSS 4 & Vite 8
- Alpine.js
- PostgreSQL / MySQL
- PhpSpreadsheet (ekspor laporan Excel)

### Anggota Kelompok

| Nama | Area Pengerjaan |
| :--- | :--- |
| Rava Aji Utomo | Dashboard Admin |
| Reva Tanjani | Halaman Utama Publik dan Area Pelanggan |
| Hawwin Farrel Rakasyah | Dashboard Petugas |

---

## Link Hosting Aplikasi

- **URL Produksi (Vercel)**: https://rimbacamp-l9hb.vercel.app/
- Konfigurasi deploy Vercel dan runtime PHP sudah tersedia di file `vercel.json` serta `api/index.php`.

---

## Petunjuk Instalasi dan Konfigurasi

### Prasyarat

- PHP >= 8.3 dengan ekstensi `gd`, `zip`, `mbstring`, `xml`, dan driver database (`pdo_pgsql` atau `pdo_mysql`)
- Composer
- Node.js dan NPM
- Database PostgreSQL atau MySQL

### Langkah Instalasi

1. Clone repository dan masuk ke folder proyek:
   ```bash
   git clone https://github.com/ravxy1337/campingku.git
   cd campingku
   ```

2. Instal dependensi PHP dan JavaScript:
   ```bash
   composer install
   npm install
   ```

3. Salin file konfigurasi environment dan buat key aplikasi:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. Sesuaikan pengaturan database dan URL pada file `.env`:
   ```env
   APP_URL=http://localhost:8000

   DB_CONNECTION=pgsql
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_DATABASE=postgres
   DB_USERNAME=postgres
   DB_PASSWORD=

   # Opsional: endpoint API verifikasi NIK
   CEK_NIK_URL=https://parse1337.vercel.app/api/nik/parse
   ```
   Jika memakai MySQL lokal, ubah `DB_CONNECTION=mysql` dan `DB_PORT=3306` sesuai kredensial database Anda.

5. Jalankan migrasi, seeder data awal, dan tautan storage:
   ```bash
   php artisan migrate --seed
   php artisan storage:link
   ```

6. Build aset frontend lalu jalankan server lokal:
   ```bash
   npm run build
   php artisan serve
   ```
   Buka aplikasi di browser melalui `http://localhost:8000`.

### Akun Bawaan (Hasil Seeder)

| Peran | Email | Kata Sandi |
| :--- | :--- | :--- |
| Admin | `admin@gmail.com` | `password` |
| Petugas | `petugas@gmail.com` | `password` |
| Pelanggan | `pelanggan@gmail.com` | `password` |

---

## Alur Penggunaan Aplikasi

### 1. Alur Pelanggan

1. Buka beranda katalog, pilih kategori atau cari alat, lalu buka halaman detail alat untuk mengecek ketersediaan stok pada tanggal sewa dan tanggal kembali.
2. Tambahkan satu atau beberapa alat dari berbagai kategori ke keranjang sewa.
3. Daftar akun baru menggunakan email `@gmail.com` lalu masuk ke sistem.
4. Pada halaman checkout, pilih metode pembayaran aktif, pilih skema bayar (DP 50% atau Lunas 100%), unggah bukti transfer, isi NIK 16 digit lalu klik **Cek NIK**, unggah foto KTP, setujui ketentuan sewa, dan kirim pesanan.
5. Pantau progres pesanan dan status jaminan KTP di menu **Sewa Saya**.

### 2. Alur Petugas

1. Masuk ke dashboard petugas untuk melihat antrean pesanan yang berstatus **Menunggu ACC**.
2. Buka halaman detail verifikasi untuk memeriksa bukti pembayaran, foto KTP, dan data NIK pelanggan, lalu klik **ACC Pesanan** atau **Tolak Pesanan** (disertai alasan penolakan).
3. Saat pelanggan datang mengambil alat di toko, terima KTP fisik asli, klik **Serah Terima di Toko**, catat pelunasan sisa pembayaran jika menggunakan DP, dan cetak struk transaksi.
4. Saat alat dikembalikan, periksa kondisi kelengkapan, tentukan persentase kerusakan atau keterlambatan bila ada, catat status denda, lalu konfirmasi pengembalian agar status menjadi **Selesai** dan KTP dikembalikan.
5. Untuk pelanggan yang datang langsung tanpa pesan online, gunakan menu **Input Pesanan Offline** (walk-in).

### 3. Alur Admin

1. Masuk ke dashboard admin untuk memantau ringkasan KPI, grafik transaksi, serta daftar pelanggan terdaftar.
2. Kelola data master melalui menu **Kategori**, **Alat Camping**, **Paket Sewa**, **Metode Pembayaran**, dan **Manajemen Pengguna**.
3. Kelola catatan denda pada menu **Kelola Denda** untuk menandai pelunasan denda pelanggan.
4. Buka menu **Laporan Transaksi** untuk memfilter transaksi berdasarkan rentang tanggal atau status, mencetak laporan, maupun mengekspor data ke file Excel.
