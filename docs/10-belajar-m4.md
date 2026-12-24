# M4 · Dari kedatangan ke laporan pemilik

[Indeks](README.md) · [Launcher Windows](09-belajar-m3.md) · [Tes yang dapat dibaca sebagai contoh](../tests/Feature/OperationsTest.php)

## Upgrade dari M3 di Windows

Hentikan launcher dengan Ctrl+C. Di PowerShell pada folder Villora, jalankan perintah berikut.

```powershell
git pull --ff-only origin main
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" status
```

Jika PostgreSQL khusus Villora belum berjalan, jalankan perintah berikut. Laravel dan Vite memang belum perlu aktif.

```powershell
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" start
```

Buka shell yang memakai PHP khusus Villora.

```powershell
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" shell
```

Di jendela CMD tersebut, periksa versi PHP minimal 8.4.1. Lanjutkan jika versi benar dan database lokal adalah villora di port 5433.

```cmd
php -v
php artisan migrate
start-villora.cmd
```

Migrasi menambah kolom dan tabel tugas. Hindari migrate:fresh karena menghapus data. Setelah upgrade cukup buka launcher seperti biasa. Launcher memeriksa tabel tasks dan menjalankan villora:tick. Tanpa launcher, jalankan php artisan schedule:work agar malam tetap ditutup otomatis.

## Coba sendiri

1. Masuk sebagai pemilik Aruna Hospitality. Buka **Kalender** dan pilih Taman Ubud. Pilih kode unit untuk melihat pengaturan blokir atau pilih reservasi untuk melihat rinciannya.
2. Untuk latihan langsung tanpa menunggu tamu, pilih **Tugas → Laporkan kerusakan** pada unit demo yang kosong. Unit akan tertahan dari penjualan dan check-in. Pilih **Mulai tugas → Selesaikan → Setujui hasil**. Jika ada beberapa kerusakan, semuanya harus disetujui sebelum unit dilepas. Blokir rentang tanggal tetap diatur terpisah oleh pengelola. Periksa konflik tamu dahulu.
3. Untuk mencoba kunjungan, gunakan pesanan terkonfirmasi dengan tanggal masuk hari ini dari simulator M3. Setelah jam masuk lokal, buka **Hari ini**, cocokkan identitas dan pilih **Check-in**. Aplikasi menyimpan siapa yang memeriksa tanpa menyimpan gambar identitas. Catat keterlambatan jika perlu. Hanya pemilik yang dapat mengonfirmasi ketidakhadiran mulai 06.00 lokal keesokan harinya setelah memeriksa catatan.
4. Pilih **Check-out** setelah tamu keluar. Unit menjadi kotor. Dari **Tugas**, pemilik atau manajer dapat menugaskan petugas housekeeping untuk properti itu. Tenggat awal dua jam atau 15 menit sebelum kedatangan berikutnya, mana yang lebih awal. Petugas melihat kode unit dan instruksi tanpa kontak tamu. Jangan tulis data pribadi di instruksi.
5. Buka **Laporan**. Untuk melihat tiga malam tanggal 10, 11 dan 12 Juli, pilih mulai 10 Juli dan akhir 13 Juli. Tanggal akhir tidak dihitung. Periode maksimal 366 malam.

## Ikuti satu klik sampai database

[Operations.tsx](../resources/js/pages/Operations.tsx) mengirim permintaan ke [rute Laravel](../routes/web.php). [OperationsController](../app/Http/Controllers/Catalog/OperationsController.php) memeriksa keanggotaan, properti dan isian. [Visits](../app/Domain/Operations/Visits.php) mengunci unit dan reservasi dalam transaksi. Jika salah satu operasi gagal, seluruh perubahan transaksi dibatalkan.

Misalnya dua staf menekan check-out bersamaan. Permintaan kedua menunggu kunci. Saat mendapat giliran, status sudah checked_out sehingga tidak perlu membuat tugas lagi. [PostgreSQL](../database/migrations/2026_12_25_000400_create_operations.php) juga membatasi satu tugas kebersihan per reservasi. Ini contoh **idempotensi**. Untuk tugas, setiap perubahan menaikkan version. Tab lama menerima HTTP 409 agar tidak menimpa pekerjaan rekan.

**Kontrak internal** memakai awalan `/app/{tenant}` dengan sesi dan CSRF. GET today, calendar, tasks dan reports menerima property. Kalender memakai from dan span 7 atau 14. Laporan memakai from dan to. POST reservations/{id}/check-in menerima identity, check-out memeriksa pembayaran, late menerima note, no-show menerima absence_verified dan note. POST units/{unit}/repair menerima instructions. PATCH tasks/{id} menerima version dan action berupa assign (dengan member), start, finish atau review.

## Kenapa uang masuk berbeda dari pendapatan?

Tamu membayar Rp6.200.000 pada 1 Juli untuk menginap 10–13 Juli. Kas bertambah pada 1 Juli. Pendapatan mengikuti malam yang telah dihuni. Job berkala mencatat malam sebelum tanggal lokal hari ini yang belum tercatat. Kedatangan setelah tengah malam sebelum jam keluar dihitung pada malam sebelumnya dalam rentang pesanan. Check-out juga menutup malam yang terlewat. Jika tamu keluar pada 11 Juli, hanya malam 10 Juli yang dihuni. Sisa tanggal tetap terkunci. Biaya tidak hadir ditampilkan terpisah dari pendapatan kamar.

Untuk masa inap penuh, dua unit aktif selama tiga malam menghasilkan enam malam kapasitas. Kurangi satu malam perawatan sehingga tersedia lima malam. [Report.php](../app/Domain/Operations/Report.php) menghitung hasil berikut.

| Ukuran | Perhitungan | Hasil |
| --- | --- | --- |
| Okupansi | 3 ÷ 5 × 100% | 60% |
| ADR atau pendapatan rata-rata per malam dihuni | Rp6.200.000 ÷ 3 | Rp2.066.667 |
| RevPAR atau pendapatan per malam siap jual | Rp6.200.000 ÷ 5 | Rp1.240.000 |

Jika pembaginya nol, hasilnya ditampilkan sebagai tanda pisah. Dana yang masih diperiksa dipisahkan dari kas. Pembayaran dan refund masih simulasi.

**Latihan** — Bila satu malam perawatan dibuka kembali sebelum masa inap, berapa okupansinya? Tiga malam terisi dari enam malam siap jual menghasilkan 50%. ADR tetap sama karena jumlah malam dihuni dan pendapatan tidak berubah.

Untuk menjalankan simulasi waktu terisolasi tanpa menunggu tiga hari, gunakan database PostgreSQL khusus villora_test sesuai panduan pengujian proyek dan jalankan `php artisan test --filter=OperationsTest`. Pengujian memperbarui skema database tes. Jangan arahkan ke data kerja.
