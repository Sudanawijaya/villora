# Villora

AI-Powered Villa Management System

Villora adalah proyek portofolio untuk reservasi langsung, operasional vila dan laporan pemilik. **M0–M9** menyediakan autentikasi staf, isolasi bisnis, peran dan penugasan properti, katalog unit, fasilitas, foto privat, tarif, versi kebijakan, pencarian tamu, kalender perawatan dan penawaran harga, reservasi, pembayaran simulasi serta refund. Operasional harian, tugas dan laporan tersedia di M4. Concierge tamu tersedia di M5 sesuai [blueprint](docs/README.md).

![Situs tamu Villora](docs/images/stay.jpg)

## M9 · Portfolio Showcase dan staging HTTPS

[Mulai deployment di VPS Ubuntu](docs/16-belajar-m9.md) · [Halaman portofolio](deploy/showcase/index.html) · [Konfigurasi staging](compose.staging.yaml)

Halaman utama menampilkan studi kasus dan empat pratinjau responsif. Tur di `/demo` menggunakan akses reviewer, data sintetis, simulator pembayaran dan simulator AI. Staging memakai volume terpisah dari tur lokal. Publikasi memerlukan server dan domain milik pengelola.

## M8 · Gemini API

Aktifkan Gemini untuk Concierge dan Asisten Pemilik dengan `start-demo.cmd -Gemini` atau `start-villora.cmd -Gemini`. Jika prompt tersembunyi gagal menerima key lengkap, salin ulang key dan gunakan `start-demo.cmd -Gemini -Clipboard`. Simulator tetap menjadi mode demo standar. [Panduan aktivasi dan cara kerja](docs/15-belajar-m8.md)

## M7 · Tur interaktif

Buka Docker Desktop lalu jalankan `start-demo.cmd` untuk mencoba empat peran di [ruang demo](http://127.0.0.1:8888/demo). [Panduan, arsitektur dan latihan](docs/14-belajar-m7.md) · [Ponsel](docs/images/tour-mobile.jpg)

![Tur Taman Ubud](docs/images/tour.jpg)

## M6 · Asisten pemilik

[Panduan perbandingan laporan](docs/13-belajar-m6.md) · [Desktop](docs/images/insights.jpg) · [Ponsel](docs/images/insights-mobile.jpg)

## M5 · AI Concierge

[Panduan Windows, pilihan Gemini dan logika pencarian](docs/11-belajar-m5.md) · [Desktop](docs/images/concierge.jpg) · [Ponsel](docs/images/concierge-mobile.jpg)

## M4 · Operasional dan laporan

[Upgrade dari M3, latihan check-in, tugas dan cara menghitung okupansi](docs/10-belajar-m4.md)

## M3 · Checkout dan launcher Windows

[Langkah upgrade dari M2, launcher dan latihan logika reservasi](docs/09-belajar-m3.md) · [Checkout desktop](docs/images/checkout.jpg) · [Versi ponsel](docs/images/checkout-mobile.jpg)

Setelah migrasi M3, pengguna Windows dengan instalasi khusus Villora dapat membuka start-villora.cmd. Launcher memeriksa port, menjalankan PostgreSQL lokal, Laravel dan Vite, kemudian membuka browser. Notifikasi tersimpan di log lokal. Gunakan data sintetis. Pembayaran dan pengembalian dana hanya simulasi.

## M2 · Situs tamu

Jika sudah memakai M1, jalankan dari shell Villora dengan PostgreSQL aktif.

```bash
git pull --ff-only origin main
php artisan migrate
npm run build
```

Buka [dashboard](http://127.0.0.1:8000/dashboard) dan tinjau foto serta deskripsi sebelum menerbitkan unit. Unit yang sudah terbit beserta galerinya kini dapat diakses publik di situs operator. Draf tidak diterbitkan otomatis. Buka [Aruna](http://127.0.0.1:8000/stay/aruna-demo) atau [Sagara](http://127.0.0.1:8000/stay/sagara-demo). Halaman utama mengarah ke Aruna jika aktif. [Panduan M2 dan latihan](docs/08-belajar-m2.md) · [Dashboard](docs/images/catalog.jpg)

[Pratinjau halaman masuk](docs/images/login.jpg)

## Tech Stack

| Bagian | Teknologi |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, Inertia 3 |
| Frontend | React 19, TypeScript, Tailwind CSS 4, Vite |
| Database | PostgreSQL 17, UUID untuk akun, sesi dan cache di database |
| Pengujian | PHPUnit, Laravel Pint, ESLint, TypeScript, GitHub Actions |
| M5 | Python FastAPI untuk AI Concierge |

## Menjalankan di laptop

Contoh menggunakan Git Bash di Windows atau Bash di Linux dan macOS. Jalankan dari folder Villora. Siapkan PHP 8.4 dengan pdo_pgsql, mbstring, curl, XML dan zip, Composer 2, Node.js 24, npm, serta PostgreSQL 17. Periksa PHP CLI dengan `php -m`. Jika ada beberapa instalasi PHP, periksa `php --ini` untuk mengetahui konfigurasi yang aktif.

### 1. Buat database satu kali

Di terminal, masuk melalui `psql -U postgres -h 127.0.0.1 -d postgres`. Gunakan peran administratif lokal yang tersedia. Jalankan hanya perintah yang diperlukan jika role atau database sudah ada.

```sql
CREATE ROLE villora LOGIN;
\password villora
CREATE DATABASE villora OWNER villora;
CREATE DATABASE villora_test OWNER villora;
\q
```

Perintah dengan garis miring terbalik hanya berlaku di psql. Di pgAdmin, buat login role dan atur kata sandinya melalui antarmuka, lalu buat dua database dengan pemilik tersebut. Gunakan database kosong khusus pengembangan. **Pengujian membuat ulang tabel di villora_test.** Jangan arahkan pengujian ke data nyata.

### 2. Instal dan atur konfigurasi

```bash
composer install
npm ci
test -f .env || cp .env.example .env
```

Buka .env, sesuaikan DB_HOST, DB_PORT, DB_USERNAME dan DB_PASSWORD dengan instalasi lokal. Pertahankan DB_CONNECTION=pgsql, DB_DATABASE=villora dan APP_ENV=local. Gunakan tanda kutip untuk nilai yang mengandung spasi atau tanda pagar. Jangan unggah .env. Jalankan `php artisan key:generate` **hanya jika APP_KEY kosong**.

### 3. Buka portal

```bash
php artisan migrate
php artisan villora:demo
php artisan villora:demo-catalog
npm run build
php artisan serve
```

Buka [portal lokal](http://127.0.0.1:8000/login). Masuk memakai `demo@example.test` dan kata sandi acak yang dicetak di terminal saat pembuatan. Perintah demo hanya berjalan di lingkungan local dan tidak menimpa akun saat diulang. Jika lupa, jalankan `php artisan villora:demo --reset` pada database demo. Pembuatan akun demo tidak diperlukan dalam CI.

Untuk mengedit UI dengan hot reload, jalankan `npm run dev` di terminal kedua selama server PHP aktif. Hentikan proses Vite saat kembali memakai build statis. Jika Vite mati mendadak dan halaman tidak memuat aset, periksa apakah public/hot tertinggal.

### 4. Verifikasi

```bash
composer validate --strict
vendor/bin/pint --test
npm run lint
npm run typecheck
npm run build
composer test
```

Buka /dashboard sebelum login untuk memeriksa pengalihan ke /login. Uji kredensial salah dan benar, muat ulang beranda lalu keluar. Akses langsung ke /dashboard harus kembali ke login. Endpoint /up tersedia untuk pemeriksaan proses aplikasi.

Jika muncul error driver, periksa pdo_pgsql pada PHP CLI. Untuk kegagalan koneksi, periksa layanan PostgreSQL dan kredensial dengan `psql -h 127.0.0.1 -U villora -d villora`. Jalankan `php artisan config:clear` setelah perubahan konfigurasi jika cache aktif.

## Pengembangan

- [Rancangan produk, ERD, dan arsitektur](docs/README.md)
- [Kriteria implementasi dan pengujian](docs/06-delivery.md)
- [Panduan kontribusi](AGENTS.md)
- [Workflow CI](.github/workflows/ci.yml)

### Upgrade dari M0 ke M1

Dari shell khusus Villora, jalankan `git pull --ff-only origin main`, `php artisan migrate`, `php artisan villora:demo-catalog` dan `npm run build` jika menggunakan aset statis. Perintah demo katalog menambah Aruna dan Sagara beserta akun contoh tanpa mengubah kata sandi owner M0. Catat kata sandi akun baru di terminal lokal; jangan unggah ke Git. Tidak perlu reset database, APP_KEY, XAMPP, atau instalasi PostgreSQL.

- [Panduan memahami logika M1](docs/07-belajar-m1.md) — relasi database, alur request, aturan akses, dan latihan mandiri.

## Aset dan atribusi

Kerangka dari [Laravel 13](https://github.com/laravel/laravel/tree/13.x) menggunakan [lisensi MIT Laravel](docs/LICENSE-Laravel.md). [Foto ilustrasi vila](https://images.unsplash.com/photo-1613490493576-7fde63acd811?w=1300&q=80&fit=crop&fm=webp) berasal dari [Unsplash](https://unsplash.com/license). Font Playfair Display dan Plus Jakarta Sans dimuat secara lokal lewat Fontsource. Ikon menggunakan Lucide.

Foto utama situs tamu merupakan [ilustrasi resort dari Unsplash](https://images.unsplash.com/photo-1566073771259-6a8506099945) dengan [lisensi Unsplash](https://unsplash.com/license). Foto ini tidak mewakili lokasi bisnis nyata.
