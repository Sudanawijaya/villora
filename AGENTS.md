# Panduan kontribusi Villora

Baca [blueprint](docs/README.md) dan bagian terkait sebelum mengubah perilaku aplikasi. Dokumen menjelaskan target. Periksa file dan dependensi yang benar-benar ada sebelum menjalankan perintah.

- Pertahankan nama domain, tabel, kolom dan kode dalam bahasa Inggris. Gunakan bahasa Indonesia untuk panduan proyek dan pisahkan teks UI yang diterjemahkan.
- Gunakan Laravel untuk otorisasi, harga, kalender dan pembayaran. FastAPI menerima konteks terbatas untuk AI. Jangan memberi model akses bebas ke database atau kemampuan mengubah transaksi.
- Sertakan cakupan tenant dan properti dalam query, job, cache, ekspor dan pencarian AI. Tambahkan pengujian akses lintas bisnis untuk fitur yang membaca data privat.
- Hitung malam dari tanggal masuk inklusif sampai keluar eksklusif di zona properti. Gunakan IDR bilangan bulat dan timestamp UTC. Semua penulis kalender memakai transaksi dan batas unik malam yang sama.
- Pertahankan file pengguna yang tidak terkait perubahan. Jangan commit rahasia, data tamu asli atau dump database. Gunakan fixture sintetis dan kredensial uji.
- Uji perilaku yang diubah dengan perintah yang tersedia di proyek. Gunakan PostgreSQL saat menguji konkurensi. Laporkan hasil dan pemeriksaan yang belum dapat dijalankan. Jangan mengklaim hasil simulasi sebagai hasil produksi.
- Perbarui dokumentasi bersama perubahan kontrak. Untuk perubahan dokumentasi saja, cek tautan relatif, contoh JSON dan keterkaitan istilah antardokumen.
