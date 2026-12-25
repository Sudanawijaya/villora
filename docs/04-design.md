# 04 · Pengalaman pengguna

[Indeks](README.md) · [Alur bisnis](01-product.md)

## Tiga jalur utama

| Area | Halaman dan tujuan | Aksi utama |
| --- | --- | --- |
| Publik | /stay/{slug}, /search, /units/{id} dalam situs operator | Cari berdasarkan tanggal dan tamu, cek fasilitas, lihat harga final |
| Pemesanan | /checkout/{quote}, /booking/{id} | Isi kontak, tinjau harga, bayar, unduh ringkasan dan kelola pembatalan |
| Operasional | /app/today, /app/calendar, /app/reservations | Prioritaskan kedatangan, buat reservasi dan periksa konflik |
| Petugas | /app/tasks, /app/tasks/{id} | Mulai tugas, tandai selesai atau laporkan kendala |
| Pengelola | /app/properties, /app/rates, /app/team | Terbitkan unit, atur tarif dan penugasan |
| Pemilik | /app/reports, /app/payments, /app/insights | Bandingkan periode, buka transaksi sumber dan tanyakan angka |

Pertahankan pilihan properti dan periode ketika berpindah halaman dalam bisnis yang sama. Bersihkan filter dan data cache UI saat berganti bisnis.

## Arahan visual

Di situs tamu, tombol Pesanan saya menuju riwayat milik tamu pada situs operator. Staf membuka `/login` atau `/dashboard` secara langsung. Halaman publik tidak menampilkan tautan portal staf.

Beranda memakai foto katalog tiap unit untuk galeri. Alamat dan waktu kedatangan mengikuti properti dari hasil pencarian saat ini. Tautan nama properti mempertahankan tanggal, jumlah tamu, fasilitas, dan anggaran. Tautan peta membuka Google Maps hanya saat dipilih. Foto latar memakai kembali aset proyek `public/images/stay.webp`.

Website tamu menggunakan foto vila yang nyata, ruang kosong lebar dan judul Playfair Display. Dashboard memakai Plus Jakarta Sans, angka tabular dan latar tenang agar tanggal, harga, serta status terbaca cepat. Pakai foto milik sendiri atau berlisensi dan catat asal aset.

| Token | Terang | Gelap | Penggunaan |
| --- | --- | --- | --- |
| canvas | #F8F7F3 | #101C19 | Latar |
| surface | #FFFFFF | #182B25 | Panel dan formulir |
| text | #202421 | #F3F6F1 | Teks utama |
| action | #153D35 | #A8D5C2 | Aksi utama dengan teks putih pada tema terang, hijau gelap pada tema gelap |
| accent | #C6A66B | #DCC28A | Aksen dekoratif, hindari untuk teks kecil |

Grid desktop 12 kolom, konten maksimal 1280 px, jarak berbasis 4 px, tinggi kontrol sentuh minimal 44 px. Mulai desain pada lebar 360 px. Uji juga 768 dan 1440 px. Sediakan fokus keyboard terlihat, label input permanen, teks alternatif, pengurangan animasi, dan status dengan teks serta ikon.

## Spesifikasi layar prioritas

### Pencarian dan detail

Bagian atas menampilkan nama properti, lokasi dan formulir tanggal. Di ponsel tampilkan satu kalender per layar. Bedakan malam penuh dengan tanggal yang masih bisa dipilih sebagai tanggal keluar. Urutkan hasil berdasarkan kecocokan kapasitas dan harga. Setiap kartu menampilkan kapasitas, fasilitas utama dan total seluruh malam. Simpan filter ketika pengguna kembali dari detail.

Pada detail, tampilkan galeri, fasilitas, aksesibilitas, peraturan, lokasi, waktu masuk dan pembatalan. Panel ringkasan mengikuti scroll desktop. Di ponsel, bagian bawah menampilkan total dan tombol “Lihat rincian”. Concierge tampil sebagai panel opsional yang tidak menutupi tombol pemesanan.

### Checkout

Kelompokkan kontak, rincian per malam dan persetujuan. Tampilkan “Tahan tanggal dan lanjut bayar” sebelum hold. Sesudahnya tampilkan waktu tersisa berdasarkan jam server. Saat pembayaran tertunda, gunakan “Cek status pembayaran”. Jangan tampilkan tombol bayar kedua selama upaya pertama belum jelas. Saat harga berubah, tampilkan total lama dan baru berdampingan.

### Operasional hari ini

Urutan awal adalah kedatangan yang terhambat, keberangkatan, lalu tugas hampir jatuh tempo. Baris menampilkan unit, jam, status dan tindakan yang tersedia. Jika check-in tertahan, tampilkan alasan spesifik seperti “Teratai masih dibersihkan” dan tautan ke tugas. Petugas kebersihan melihat daftar tugas mereka sendiri tanpa kontak tamu.

### Kalender reservasi

Desktop memakai baris per unit dan kolom per tanggal. Bekukan header tanggal dan nama unit. Tampilkan 7 atau 14 hari. Klik rentang untuk membuka panel detail. Bedakan ditahan, terkonfirmasi, menginap dan perawatan dengan label serta pola warna. Sediakan navigasi keyboard dan alternatif daftar harian di ponsel. Penjadwalan ulang dengan drag-and-drop masuk fase lanjutan dan selalu memerlukan tinjauan selisih harga.

### Laporan pemilik

Letakkan filter properti, periode dan zona waktu di atas metrik. Grafik okupansi memiliki tabel pembanding dan tautan ke malam sumber. Jelaskan perbedaan kas dengan pendapatan kamar melalui contoh tanggal transaksi. Panel AI menyertakan tautan ke laporan dengan filter identik.

## Kondisi yang didesain sejak awal

| Keadaan | Respons UI |
| --- | --- |
| Memuat | Kerangka sesuai ukuran konten, pertahankan filter |
| Belum ada unit | Manajer melihat “Tambah unit”, tamu melihat informasi ketersediaan |
| Tanggal bentrok | Pertahankan isian kontak, minta pilih tanggal baru |
| Hold habis | Nonaktifkan pembayaran dan tawarkan cek ulang, tanpa perpanjangan diam-diam |
| Jaringan putus | Tampilkan perubahan yang belum tersimpan dan periksa status sebelum retry |
| Akses berubah | Hapus data lama dari layar dan arahkan ke pemilihan properti |
| AI gagal | Tetap sediakan FAQ, formulir pencarian atau laporan biasa |
