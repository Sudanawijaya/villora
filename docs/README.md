# Villora · Blueprint produk dan rekayasa

Versi 1.0 · 24 Desember 2026 · Usulan desain untuk portofolio

Villora adalah sistem pengelolaan vila bagi operator yang menerima reservasi langsung. Tiga pertanyaan menentukan desainnya. Unit mana yang bisa dijual untuk tanggal tertentu? Apa yang harus disiapkan staf hari ini? Berapa pendapatan yang benar-benar berasal dari malam menginap?

## Peta dokumen

| Panduan | Keputusan yang dibahas |
| --- | --- |
| [01 · Produk dan operasi](01-product.md) | Pengguna, akses, aturan harga, pembayaran, pembatalan, pergantian tamu |
| [02 · Arsitektur dan API](02-architecture.md) | Batas layanan, transaksi, kontrak HTTP, error, integrasi |
| [03 · Data dan ERD](03-data.md) | Relasi, kunci, isolasi bisnis, kalender dan pencegahan bentrok |
| [04 · Pengalaman pengguna](04-design.md) | Navigasi, tata letak, interaksi, tampilan ponsel dan aksesibilitas |
| [05 · Kecerdasan buatan](05-ai.md) | RAG, akses data langsung, evaluasi, privasi dan pengembangan model |
| [06 · Implementasi dan pengujian](06-delivery.md) | Backlog, penerimaan, CI, rilis, pemantauan dan naskah demo |
| [07 · Belajar M1](07-belajar-m1.md) | Implementasi nyata, alur request, latihan dan pengujian |

## Sasaran rilis

**Demo inti** memperlihatkan satu reservasi lengkap. Tamu menemukan unit, memeriksa harga, menahan tanggal selama 15 menit, lalu membayar melalui simulator. Resepsionis menyelesaikan check-in dan check-out. Petugas menyiapkan unit untuk tamu berikutnya. Pemilik melihat data dari reservasi yang sama.

**Rilis portofolio** menambahkan dua fitur AI. Tamu menerima jawaban bersumber beserta harga aktual. Pemilik dapat memeriksa hitungan di balik ringkasan bisnis. Seluruh langkah inti tetap berjalan saat layanan AI mati.

**Pengembangan lanjutan** mencakup integrasi pembayaran nyata, sinkronisasi kanal penjualan, inventaris, analisis ulasan, prediksi hunian dan saran harga. Jangan membuka transaksi nyata pada versi demo.

## Contoh utama untuk desain dan pengujian

Seluruh nama dan angka berikut adalah data simulasi. Operator Aruna mengelola properti Taman Ubud. Unit Teratai menampung empat orang. Tamu mencari vila dengan kolam privat untuk 10–13 Juli 2027.

| Malam | Tarif tersimpan |
| --- | ---: |
| 10 Juli | Rp2.000.000 |
| 11 Juli | Rp2.200.000 |
| 12 Juli | Rp2.000.000 |
| **3 malam** | **Rp6.200.000** |

Tanggal 13 adalah tanggal keluar. Tamu lain boleh memesan mulai tanggal 13. Bila kamar belum bersih, sistem menahan check-in berikutnya, sementara reservasi tetap sah. Gunakan operator kedua bernama Sagara untuk membuktikan bahwa pencarian, laporan, dan AI tidak membocorkan data antarbisnis.

## Asumsi awal yang dapat diubah

- Satu bisnis menjadi satu tenant. Satu properti memiliki satu atau lebih unit. Satu reservasi menjual satu unit utuh. Penjualan per kamar dan paket beberapa unit ditunda.
- Target awal Bali, mata uang IDR, zona waktu bawaan Asia/Makassar. UI Indonesia dan Inggris. Harga demo sudah final tanpa biaya tambahan. Ketentuan operasional contoh perlu ditinjau tiap operator sebelum digunakan secara komersial.
- Tamu boleh memesan tanpa akun. Pembayaran demo lunas di muka. Tim internal masuk melalui akun dengan penugasan properti.
- Website publik dan dashboard berbagi aplikasi Laravel. Python ditambahkan saat pengembangan AI. Skala awal cukup dengan satu basis data PostgreSQL dan satu antrean pekerjaan.

## Kriteria selesai

Rilis siap didemonstrasikan bila dua permintaan serentak tidak bisa menjual unit yang sama, pemilik dapat menelusuri angka ke transaksi, staf hanya melihat tugas yang diizinkan, dan penguji bisa mengulangi demo dari basis data uji yang bersih. Catat hasil pengujian aktual terpisah dari target di dokumen ini.

[08 · Belajar M2 — pencarian, penawaran dan kalender](08-belajar-m2.md)

[09 · Belajar M3 — launcher, reservasi, pembayaran simulasi dan refund](09-belajar-m3.md)

[10 · Belajar M4 — kunjungan, tugas dan laporan pemilik](10-belajar-m4.md)

[11 · Belajar M5 — AI Concierge untuk tamu](11-belajar-m5.md)

[12 · Belajar M5.1 — Ringkasan vila dan kebijakan makanan](12-belajar-m5.1.md)

[13 · Belajar M6 — Asisten pemilik](13-belajar-m6.md)

[14 · Belajar M7 — Tur interaktif, reset dan staging](14-belajar-m7.md)

[15 · Belajar M8 — Aktivasi Gemini dan diagnosis](15-belajar-m8.md)

[16 · Belajar M9 — Portofolio dan deployment HTTPS](16-belajar-m9.md)
