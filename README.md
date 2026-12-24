# Villora

AI-Powered Villa Management System

Villora adalah proyek portofolio untuk reservasi langsung, operasional vila dan laporan pemilik. **M0** menyediakan autentikasi staf, halaman akun yang dilindungi, basis data PostgreSQL, build frontend dan pengujian. Katalog, transaksi serta AI masih berada dalam [blueprint](docs/README.md).

![Halaman masuk Villora pada desktop](docs/images/login.jpg)

## Tech Stack

| Bagian | Teknologi |
| --- | --- |
| Backend | PHP 8.4, Laravel 13, Inertia 3 |
| Frontend | React 19, TypeScript, Tailwind CSS 4, Vite |
| Database | PostgreSQL 17, UUID untuk akun, sesi dan cache di database |
| Pengujian | PHPUnit, Laravel Pint, ESLint, TypeScript, GitHub Actions |
| Rencana M5 | Python FastAPI untuk AI Concierge |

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

Setelah M0, tahap M1 menambahkan bisnis, keanggotaan, akses per properti dan katalog. Akun yang bisa login pada M0 belum memiliki kewenangan pengelolaan properti.

## Aset dan atribusi

Kerangka dari [Laravel 13](https://github.com/laravel/laravel/tree/13.x) menggunakan [lisensi MIT Laravel](docs/LICENSE-Laravel.md). [Foto ilustrasi vila](https://images.unsplash.com/photo-1613490493576-7fde63acd811?w=1300&q=80&fit=crop&fm=webp) berasal dari [Unsplash](https://unsplash.com/license). Font Playfair Display dan Plus Jakarta Sans dimuat secara lokal lewat Fontsource. Ikon menggunakan Lucide.
