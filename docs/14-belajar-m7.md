# Tur Taman Ubud

[Desktop](images/tour.jpg) · [Ponsel](images/tour-mobile.jpg) · [Blueprint](06-delivery.md)
Untuk menggunakan Gemini asli dalam tur, baca [panduan M8](15-belajar-m8.md).

## Mulai di Windows

Di folder Villora jalankan `git pull --ff-only origin main`. Buka Docker Desktop dengan Linux containers dan Compose v2, kemudian klik dua kali **start-demo.cmd**. Saat pertama kali dijalankan, Docker mengunduh image dan membangun layanan. Buka http://127.0.0.1:8888/demo dan klik **Mulai tur**. Untuk berhenti jalankan `.\start-demo.cmd -Stop` di PowerShell. Launcher biasa tetap di port 8000.

Launcher demo membuat empat rahasia acak di `.env.tour` yang diabaikan Git. Simpan berkas tersebut selama volume database masih dipakai. Jangan mengunggahnya. Tidak perlu mengubah PHP, XAMPP, .env lokal atau PostgreSQL Windows.

## Latihan lima menit

1. Mulai pada 1 Juli 2027. Pilih **Housekeeping**, mulai dan selesaikan tugas Teratai agar kamar siap. Klik **Ganti peran** di atas halaman.
2. Sebagai **Tamu**, cari Teratai untuk 10–13 Juli. Total tiga malam adalah Rp2 juta + Rp2,2 juta + Rp2 juta. Isi Nia Demo dan nia@example.test, setujui kebijakan, lalu bayar lewat simulasi sukses. Coba cari ulang tanggal sama di tab kedua browser yang sama. Teratai sudah terisi. Jendela privat mendapat inventaris terpisah.
3. Kembali ke tur dan maju ke 10 Juli. Sebagai **Resepsionis**, buka kedatangan Teratai, konfirmasi pemeriksaan identitas fiktif dan catat check-in. Maju ke 13 Juli, kembali sebagai resepsionis dan catat check-out. Satu tugas baru muncul. Sebagai pemilik, buka Tugas dan tugaskan Wayan. Selesaikan sebagai Housekeeping.
4. Sebagai **Pemilik**, tanyakan “Kenapa okupansi berubah?” untuk 28 Juni–1 Juli. Dua unit × tiga malam memberi enam malam kapasitas. Satu malam perawatan menyisakan lima malam siap jual. Tiga malam dihuni menghasilkan 3 ÷ 5 × 100 = 60%. Ubah filter menjadi 10–13 Juli untuk melihat kunjungan tadi. Tanggal akhir selalu eksklusif.
5. Putuskan layanan AI di panel tur. Coba pencarian dan laporan lagi. Laravel tetap menghitung harga dan angka laporan. Klik **Reset demo** lalu konfirmasi. Cek tanggal kembali ke 1 Juli dan tugas awal muncul lagi.

## Mengapa reset tidak mengubah sesi orang lain?

Browser menyimpan cookie sesi. Server menyimpan peran, selisih jam dan nama skema acak. Satu skema PostgreSQL adalah kumpulan tabel tersendiri. Dua tab berbagi sesi dan peran, dua profil browser terpisah punya tabel berbeda.

- [DemoSession](../app/Http/Middleware/DemoSession.php) memeriksa lingkungan demo dan database villora_demo. Kunci PostgreSQL mengurutkan permintaan dalam satu ruang. Search path mengarahkan query ke skema sesi. Peran hanya berlaku untuk permintaan itu. Jam server fisik tetap berjalan seperti biasa.
- [Scenario](../app/Domain/Demo/Scenario.php) memakai logika reservasi, pembayaran simulasi dan kunjungan yang sama dengan aplikasi. Laravel melepas hold kedaluwarsa dan menutup malam pada permintaan berikutnya. Tanggal demo melompat, durasi hold tetap mengikuti detik nyata selama satu tahap.
- [Sandbox](../app/Domain/Demo/Sandbox.php) membuat tabel baru dan mengisi contoh sebelum menghapus skema lama dalam satu transaksi. Jika gagal, PostgreSQL membatalkan perubahan. Foto terpisah per ruang dan dibersihkan setelah transaksi. Reset mengganti sesi serta token CSRF. Muat ulang tab lama.
- [DemoController](../app/Http/Controllers/DemoController.php) hanya menerima daftar peran dan tahap tanggal yang ditentukan. Pengunjung dapat mencoba peran pemilik di ruang sintetis mereka. Jangan pernah memasukkan data asli.

## Staging terbatas

[Compose](../compose.demo.yaml) menghubungkan Apache/PHP, PostgreSQL 17, FastAPI simulator internal dan scheduler. Media dan sesi ada di volume storage. Antrean dijalankan sinkron untuk tur ini. Tidak ada email keluar atau pembayaran nyata. Scheduler memeriksa ruang berumur dua jam setiap sepuluh menit. Jalankan `docker compose --env-file .env.tour -f compose.demo.yaml ps` untuk melihat status. Untuk memeriksa scheduler gunakan `docker compose --env-file .env.tour -f compose.demo.yaml logs scheduler`.

Port 8888 hanya terikat pada loopback. Untuk presentasi jarak jauh gunakan host khusus demo dengan akses terbatas, HTTPS, pembatasan trafik dan kuota penyimpanan. Gunakan rahasia staging tersendiri. Periksa konfigurasi proxy, URL dan cookie aman sebelum membagikan akses. Untuk memperbarui demo, bangun ulang dengan launcher dan mulai ruang baru agar tabel mengikuti migrasi terbaru. Jangan mengarahkan launcher utama ke database ini.

## Pengujian

Jalankan `python scripts/test-demo.py` saat tur aktif. Skrip HTTP membuat dua sesi baru, menguji pembayaran berulang, kunjungan, laporan, fallback lokal dan isolasi reset. Gunakan hanya terhadap instance demo lokal. GitHub Actions juga memeriksa PHP, frontend dan FastAPI. Pengujian fungsi ini belum mengukur p95 pada beban staging atau kualitas Gemini.
