# 06 · Implementasi, pengujian dan rilis

[Indeks](README.md) · [Spesifikasi produk](01-product.md)

## Backlog berurutan

Setiap baris dapat dipecah menjadi beberapa pull request. Kerjakan satu alur yang dapat diuji sebelum pindah ke baris berikutnya.

| Tahap | Hasil kerja | Syarat penerimaan |
| --- | --- | --- |
| M0 · Fondasi | Laravel, Inertia React TypeScript, Tailwind, koneksi PostgreSQL, autentikasi, CI | Instalasi dari checkout bersih berhasil. Login demo, build dan uji dasar lulus. README memuat perintah aktual |
| M1 · Bisnis dan katalog | Tenant, keanggotaan, policy, properti, unit, fasilitas, foto, tarif, seed dua bisnis | Pemilik dapat menerbitkan Teratai. Pengguna bisnis lain tidak dapat mengubahnya |
| M2 · Pencarian | Filter publik, detail, quote, kalender, blokir perawatan | Tiga malam contoh bernilai Rp6.200.000. Tanggal keluar dapat dijual lagi |
| M3 · Reservasi | Hold, sesi tamu, pembayaran simulasi, pembatalan, refund simulasi, rekonsiliasi | Satu pemenang pada permintaan bersamaan. Callback terlambat tidak mengganggu tamu baru |
| M4 · Operasi | Daftar hari ini, check-in/out, tugas mobile, laporan okupansi dan kas | Demo inti selesai. Check-out menghasilkan satu tugas dan laporan dapat dihitung ulang |
| M5 · AI Concierge | FastAPI, adapter model, sumber versi aktif, alat ketersediaan dan FAQ | Pertanyaan tamu lulus uji sumber dan privasi. Gangguan AI tidak memblokir checkout |
| M6 · Asisten pemilik | Agregat laporan dan perbandingan periode, evaluasi dwibahasa | Laporan dan jawaban identik untuk fixture yang sama. Terbitkan hasil evaluasi aktual |
| M7 · Portofolio | Staging, demo sintetis, video atau screenshot, dokumentasi arsitektur dan CI | Reviewer dapat mencoba alur tamu dan staf tanpa akun produksi |

**Pull request pertama** berfokus pada M0. Buat kerangka di direktori sementara jika generator memerlukan folder kosong, lalu pindahkan file aplikasi ke akar repo sambil mempertahankan .git, docs, AGENTS.md dan isi README. Simpan lockfile dan .env.example tanpa kredensial. Tambahkan migrasi dasar, halaman masuk dan satu pengujian halaman terproteksi. Tunda FastAPI hingga ada fitur yang menggunakannya.

## Matriks pengujian prioritas

| ID | Skenario | Hasil wajib |
| --- | --- | --- |
| T01 | Cari 10–13 Juli untuk 4 orang, lalu 5 orang | Teratai cocok hanya untuk 4 atau kurang. Tiga tarif tepat |
| T02 | Booking kedua mulai tanggal 13, lalu coba mulai tanggal 12 | Yang pertama diizinkan, yang kedua bentrok |
| T03 | Dua koneksi PostgreSQL memesan unit pada malam yang sama secara bersamaan | Satu hold, satu 409, tanpa reservasi parsial |
| T04 | Manajer memblokir malam tengah saat hold masuk | Satu transaksi menang. Pihak lain menerima konflik |
| T05 | Ulang permintaan dengan key sama, lalu ubah payload | Respons pertama dipakai kembali untuk payload identik, perubahan menghasilkan 409 |
| T06 | Harga berubah setelah quote atau quote habis | Minta persetujuan harga baru sebelum menahan tanggal |
| T07 | Webhook berhasil dikirim dua kali atau disusul status pending | Satu penerimaan dana dan satu konfirmasi |
| T08 | Callback tiba persis pada tenggat atau setelah unit dijual ulang | Rekonsiliasi, reservasi baru tetap utuh |
| T09 | Tanda tangan webhook salah atau nominal kurang | Tidak ada konfirmasi. Tolak atau tandai sesuai jenis kegagalan |
| T10 | Batalkan tepat 48 jam dan 47 jam 59 menit sebelum masuk | Refund penuh pada batas pertama, nol pada yang kedua sesuai kebijakan demo |
| T11 | Ganti ID properti, ID tugas, filter ekspor dan sumber AI ke tenant lain | Akses ditolak tanpa membocorkan isi |
| T12 | Check-in ketika unit kotor dan ulangi setelah siap | Aksi pertama ditahan, aksi kedua diterima jika syarat lain terpenuhi |
| T13 | Ulang check-out dan jalankan ulang job penutupan malam | Satu tugas dan satu catatan per malam dihuni |
| T14 | Lima malam siap jual, tiga terisi. Lalu tidak ada kapasitas | 60%, lalu tanda kosong beralasan tanpa pembagian nol |
| T15 | Matikan layanan AI dan simulasi email gagal | Pencarian manual tersedia, transaksi tersimpan, email bisa dicoba ulang |
| T16 | Pengguna keyboard pada layar kecil, tema terang dan gelap | Fokus terlihat, dialog bisa ditutup, total dan tindakan tetap terbaca |

Gunakan jam simulasi untuk batas tanggal, transaksi database nyata untuk konkurensi dan gateway palsu untuk callback. Uji satu siklus check-in hingga laporan melalui browser. Pisahkan fixture padat untuk pengujian performa dari data demo presentasi.

## CI dan operasi

- Pada pull request, pasang dependency terkunci, jalankan lint PHP dan TypeScript, pemeriksaan tipe, migrasi PostgreSQL kosong, pengujian domain dan HTTP serta build frontend. Tambahkan pytest untuk FastAPI setelah M5. Gunakan layanan tiruan untuk pengujian rutin tanpa biaya API.
- Pisahkan konfigurasi lokal, CI, staging dan produksi. Simpan rahasia di pengaturan environment. Jangan masukkan file .env, dump tamu, private key atau hasil log mentah ke Git. Batasi akses data demo dan reset berkala pada lingkungan khusus demo.
- Staging menjalankan web app, worker, scheduler, PostgreSQL dan penyimpanan media. Tambahkan FastAPI pada jaringan layanan internal di M5. Jalankan migrasi kompatibel mundur sebelum berpindah versi, restart worker, lalu uji login, pencarian dan hold.
- Pantau latensi pencarian, kegagalan job, usia event pembayaran belum cocok, hold melewati tenggat dan kegagalan AI. Sasaran awal pencarian p95 di bawah 800 ms dengan 100 unit dan 20 pengguna bersamaan di staging. Catat spesifikasi mesin serta hasil aktual.
- Saat rilis gagal, kembalikan aplikasi ke build sebelumnya yang kompatibel. Jangan menghapus data reservasi. Jadwalkan backup terenkripsi dan latihan pemulihan pada database terpisah. Rekonsiliasi event pembayaran setelah gangguan sebelum membuka transaksi kembali.
- Sebelum menerima tamu nyata, tinjau kebijakan harga, pajak, pembatalan, persetujuan data, retensi dan akses staf. Validasi integrasi gateway di sandbox. Simulator hanya boleh aktif pada lingkungan demo atau uji.

## Naskah demo singkat

1. Atur jam demo ke 1 Juli 2027. Cari Teratai dan bandingkan harga dengan AI Concierge.
2. Tahan tiga malam. Coba tanggal sama dari sesi kedua untuk menunjukkan perlindungan kalender.
3. Jalankan pembayaran simulasi dan kirim ulang event yang sama. Buka detail pembayaran untuk menunjukkan satu transaksi.
4. Majukan jam demo ke hari kedatangan, check-in, lalu ke hari keberangkatan. Selesaikan check-out dan tugas kebersihan dari layar ponsel.
5. Tunjukkan laporan dengan dua unit dan satu malam perawatan. Minta AI menjelaskan okupansi 60% dan buka data sumber. Akhiri dengan mematikan AI dan tunjukkan pencarian tetap berfungsi.

## Referensi implementasi

- [PostgreSQL 17 · Constraints](https://www.postgresql.org/docs/17/ddl-constraints.html)
- [OWASP · Authorization](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)
- [OWASP · LLM Prompt Injection Prevention](https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html)
