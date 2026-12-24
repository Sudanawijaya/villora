# M3 · Mengapa dua tamu tidak bisa menjual malam yang sama?

[Indeks](README.md) · [Checkout desktop](images/checkout.jpg) · [Checkout ponsel](images/checkout-mobile.jpg)

## Menjalankan Villora di Windows

Untuk laptop yang sudah memakai instalasi M2 terisolasi di %LOCALAPPDATA%\Villora, tutup server Laravel dan Vite lama dengan Ctrl+C pada masing-masing terminal. Pertahankan database lama. Dari PowerShell di folder proyek jalankan perintah berikut sekali saat upgrade.

```powershell
git pull --ff-only origin main
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" status
```

Jika pg_ctl menunjukkan PostgreSQL belum aktif, jalankan perintah berikut. Status HTTP yang gagal saat server web dimatikan adalah normal.

```powershell
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" start
```

Aktifkan shell agar perintah php memakai PHP khusus Villora.

```powershell
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" shell
```

Di shell CMD yang terbuka jalankan perintah berikut satu per satu. Pastikan php -v menunjukkan 8.4.1 atau lebih baru. Migrasi hanya perlu dilakukan sekali. Jangan memakai migrate:fresh pada database kerja.

```cmd
php -v
php artisan migrate
start-villora.cmd
```

Selanjutnya cukup klik dua kali **start-villora.cmd** di folder proyek. Launcher memeriksa PHP lokal, PostgreSQL 17 di 127.0.0.1 port 5433, database villora, dependensi M2 dan tabel M3. Jika PostgreSQL berhenti, launcher mencoba menjalankan cluster khusus ini. Launcher membuka Laravel di 8000, Vite di 5173 dan browser sesudah keduanya merespons. Vite menyajikan aset development sehingga build statis terpisah tidak diperlukan. Launcher tidak menginstal dependensi, memigrasikan data, mengubah PATH global atau menghentikan proses milik aplikasi lain.

Biarkan jendela tetap aktif. Tekan Ctrl+C di jendela launcher untuk mengakhiri server yang ia mulai. PostgreSQL dibiarkan berjalan. Penutupan paksa bisa meninggalkan proses. Jika port terpakai, periksa terminal lama dan log web.err atau vite.err di folder lokal Villora. Jangan menjalankan dua launcher sekaligus. Jika kebijakan Windows membatasi skrip PowerShell, gunakan prosedur terminal manual M2 dan jalankan php artisan schedule:work pada shell tambahan. Jangan mengubah kebijakan komputer global.

## Coba satu siklus reservasi

1. Buka [Aruna](http://127.0.0.1:8000/stay/aruna-demo) di jendela privat. Pastikan Teratai sudah terbit dari dashboard M1.
2. Cari tanggal 10–13 Juli 2027, 4 tamu. Jika tanggal sudah lewat, pilih tiga malam mendatang. Tarif fixture asli adalah Rp6.200.000. Pilih **Buat penawaran**, lalu **Lanjut ke pemesanan**.
3. Masukkan data fiktif, misalnya Ayu Demo dan ayu@example.test. Setujui kebijakan dan tahan tanggal. Buka pencarian yang sama di browser lain. Teratai seharusnya hilang dari hasil.
4. Coba QRIS → Simulasikan gagal. Selama tenggat belum terlewati, pilih E-Wallet → Simulasikan berhasil. Tidak ada dana nyata, nomor rekening, QR pembayaran sungguhan atau layanan eksternal.
5. Buka Pesanan saya di sesi tamu yang sama. Buka [dashboard Aruna](http://127.0.0.1:8000/app/aruna-demo/reservations) pada browser pemilik yang terpisah. Cocokkan kode dan status.
6. Batalkan dari sesi tamu. Periksa estimasi refund sebelum menyetujui. Untuk pembatalan dengan refund, owner menyetujui lalu finance yang ditugaskan atau owner memproses simulasi. Kalender sudah terbuka sejak pembatalan sah.

## Baca kode dari satu klik

[Villa.tsx](../resources/js/pages/Villa.tsx) membawa ID penawaran ke [Booking.tsx](../resources/js/pages/Booking.tsx). Form mengirim kontak, persetujuan dan versi kebijakan. [ReservationController](../app/Http/Controllers/ReservationController.php) memeriksa sesi, memvalidasi input dan memanggil [Reservations::hold](../app/Domain/Booking/Reservations.php). Laravel menghitung lagi harga dan ketersediaan dari PostgreSQL. Jika tarif atau kebijakan berubah, pengguna mendapat penawaran baru yang harus ditinjau lagi.

| Tahap | Yang disimpan | Dampak terhadap kalender |
| --- | --- | --- |
| Quote | Harga tiap malam, kebijakan, masa berlaku 5 menit | Tetap terbuka |
| Held | Reservasi, tamu, riwayat malam dan alokasi, tenggat 15 menit | Tertutup untuk unit dan malam itu |
| Confirmed | Keberhasilan pembayaran tervalidasi | Tetap tertutup |
| Expired atau cancelled | Perubahan status, audit dan notifikasi | Hanya alokasi pesanan tersebut yang dilepas |

### Transaksi dan penguncian

Bayangkan Ayu dan Made melihat Teratai bersamaan. Keduanya bisa memperoleh quote. Saat Ayu menahan tanggal, server mengunci properti untuk konsistensi kebijakan, kemudian unit dengan lockForUpdate. Made menunggu. Setelah transaksi Ayu selesai, pengecekan Made menemukan malam yang sudah diambil. HTTP 409 memberi tahu browser bahwa pilihannya bentrok. Jika salah satu insert gagal, seluruh transaksi dibatalkan.

Buka [migration M3](../database/migrations/2026_12_24_000300_create_reservations.php). Kunci (tenant_id, unit_id, stay_date) dari M2 membatasi satu alokasi per malam. CHECK one_source memastikan tiap alokasi terhubung tepat ke satu blokir atau satu reservasi. Tanggal 13 tidak dihitung sebagai malam untuk kunjungan 10–13 Juli. stay_nights tetap menyimpan riwayat harga setelah alokasi dilepas.

### Idempotensi dan pembayaran terlambat

Bila koneksi putus setelah klik, browser bisa mengirim ulang permintaan dengan Idempotency-Key yang sama. Metode once menyimpan hasil per sesi dan operasi serta memeriksa hash input. Input sama mendapatkan hasil awal, sedangkan perubahan isi dengan kunci yang sama menghasilkan 409. Batas unik quote_id juga mencegah satu penawaran dipakai dua kali.

[Simulator](../app/Domain/Booking/Simulator.php) memeriksa aksi simulasi bertanda tangan, sesi, referensi pembayaran, nominal, mata uang dan status. Event yang sama dideduplikasi. Pembayaran sukses setelah tenggat masuk filter **Perlu rekonsiliasi**. Pemilik atau finance meninjau dan mencatat hasil simulasi tanpa mengubah alokasi tamu berikutnya.

### Waktu dan pembatalan

Waktu check-in lokal dikonversi ke UTC saat transaksi. Untuk check-in 10 Juli pukul 14.00 WITA, batas refund penuh adalah 8 Juli pukul 14.00 WITA. Satu detik setelah batas itu, refund bernilai nol. Ini aturan demo tetap 48 jam. Teks kebijakan bebas yang diubah pemilik tidak otomatis menjadi rumus baru. Server memeriksa ulang estimasi saat pembatalan.

### Notifikasi dan akses

[Notifications](../app/Domain/Booking/Notifications.php) memproses outbox terpisah dari transaksi. Launcher memanggil villora:tick sekitar setiap 15 detik. Scheduler manual menjalankannya per menit. Tenggat dipastikan ulang saat akses dan pembayaran. Setelah lima percobaan gagal, hitungan untuk peninjauan muncul di terminal. Perintah php artisan villora:tick juga dapat dijalankan manual.

Launcher memakai mailer log. Tautan akses demo ada di storage/logs/laravel.log, dengan APP_URL yang harus sesuai alamat server. Perlakukan log sebagai data privat. Tautan sekali pakai berlaku 30 menit dan memberikan akses satu jam untuk reservasi terkait. Kode booking saja tidak memberi akses. Masuk atau keluar akun bisa mengganti sesi, sehingga gunakan jendela terpisah untuk staf.

## Kontrak dan batas

- POST /api/v1/reservations menerima quote_id, guest dengan name dan email serta phone opsional, consent dan accepted_policy_version numerik.
- GET /api/v1/reservations/{id} memerlukan sesi tamu terkait. POST pada subjalur payments menerima method. Subjalur cancel menerima reason, confirm dan expected_refund.
- POST /api/v1/webhooks/payments/simulator/{payment} hanya untuk simulasi lokal atau testing dengan URL relatif bertanda tangan dan CSRF sesi. Integrasi provider produksi belum tersedia.
- Staf memakai /app/{tenant}/reservations untuk daftar dan detail. Pemilik dan manajer dapat membatalkan. Resepsionis hanya membaca pada tahap ini. Finance tidak melihat kontak. Check-in/out dan laporan termasuk M4.
- Aksi pembuatan, pembayaran, pembatalan, peninjauan dan refund memakai Idempotency-Key serta CSRF. Riwayat tamu dibatasi 100 pesanan per bisnis dalam sesi. Halaman transaksi baru menggunakan bahasa Indonesia.
- Pengujian launcher terbatas pada parsing PowerShell di Linux. Validasi PID, pembukaan browser, port dan penghentian proses masih perlu dicoba di Windows.

## Latihan

Baca [ReservationTest](../tests/Feature/ReservationTest.php). Sebelum menjalankan tes, prediksi apa yang terjadi bila callback pembayaran A tiba saat B sudah memegang malam yang sama. Periksa kondisi di Simulator::receive dan Reservations::release. Jalankan php artisan test --filter=ReservationTest dengan database villora_test khusus pengujian. Tambahkan satu pengujian untuk booking yang dimulai tepat di tanggal keluar pesanan sebelumnya.
