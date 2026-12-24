# 01 · Produk dan operasi

[Indeks](README.md) · [Model data](03-data.md)

## Siapa yang boleh melakukan apa

Izin mengikuti keanggotaan bisnis aktif dan cakupan properti. Tolak operasi di luar daftar. Pengguna dengan beberapa keanggotaan memilih bisnis aktif secara eksplisit.

| Peran | Akses dan tindakan | Batas |
| --- | --- | --- |
| Tamu | Cari, pesan, bayar, lihat dan batalkan pesanan sendiri melalui tautan terverifikasi | Tidak dapat melihat daftar tamu lain |
| Pemilik | Seluruh properti bisnisnya, staf, kebijakan, tarif, laporan dan persetujuan refund | Tidak dapat berpindah ke bisnis lain tanpa keanggotaan |
| Manajer | Atur properti, unit, harga, reservasi, blokir dan tugas | Tidak mengubah kepemilikan atau menyetujui refund sendiri |
| Resepsionis | Buat reservasi langsung, lihat kontak yang perlu, check-in/out, ajukan pembatalan | Tidak mengubah tarif dasar atau mencatat pembayaran berhasil |
| Housekeeping | Lihat dan selesaikan tugas kebersihan yang ditugaskan | Hanya kode unit, tenggat dan instruksi operasional |
| Teknisi | Kelola progres perbaikan yang ditugaskan, laporkan hasil | Pembukaan kembali unit perlu persetujuan manajer |
| Keuangan | Rekonsiliasi, biaya, ekspor, proses refund yang disetujui | Tidak mengubah data menginap |
| Admin platform | Kelola status bisnis dan kuota | Tanpa akses bawaan ke kontak, transaksi atau percakapan tamu |

Pada demo pertama, gunakan tamu, pemilik, resepsionis dan housekeeping. Pemilik dapat mengerjakan fungsi manajer. Tambahkan teknisi, keuangan dan admin platform saat modulnya tersedia. Akun demo selalu sintetis.

## Siklus reservasi

```mermaid
stateDiagram-v2
    [*] --> held: Kalender berhasil dikunci
    held --> confirmed: Lunas sebelum tenggat
    held --> expired: Tenggat tercapai
    held --> cancelled: Dibatalkan
    confirmed --> checked_in: Tamu tiba dan unit siap
    confirmed --> cancelled: Kebijakan mengizinkan
    confirmed --> no_show: Ketidakhadiran diverifikasi
    checked_in --> checked_out: Tamu keluar
    checked_out --> [*]
```

| Kejadian | Aturan yang wajib berlaku |
| --- | --- |
| Pencarian | Tanggal masuk minimal hari ini menurut properti. Keluar harus setelah masuk. Masa inap 1–30 malam, 1 hingga kapasitas unit. Hanya unit terbit dengan harga lengkap yang bisa dipesan. |
| Penawaran | Tarif khusus tanggal mengalahkan tarif bawaan. Simpan rincian per malam, periode, jumlah tamu, kebijakan, dan masa berlaku 5 menit. Penawaran belum memblokir kalender. |
| Penahanan | Periksa ulang harga, kapasitas dan kalender. Bila harga berubah, tampilkan penawaran baru dan minta persetujuan. Satu penawaran hanya bisa menjadi satu reservasi. Tenggat 15 menit dihitung server, tanpa perpanjangan saat halaman dimuat ulang. |
| Pembayaran | Konfirmasi hanya setelah penyedia atau simulator mengirim keberhasilan tervalidasi dengan jumlah dan mata uang yang cocok. Tombol kembali ke website tidak mengubah status. Kegagalan bayar boleh dicoba ulang sebelum tenggat. |
| Tenggat | Saat waktu server mencapai tenggat, lepas malam yang ditahan. Dana terlambat atau pembayaran ganda masuk antrean rekonsiliasi, tanpa mengembalikan reservasi lama secara otomatis. |
| Perubahan tanggal | Pada MVP, ajukan ke staf. Fase berikutnya memindahkan semua malam secara atomik setelah tamu setuju selisih biaya. Jika gagal, tanggal lama tetap utuh. |
| Pembatalan | Proposal demo memberi pengembalian penuh jika dibatalkan minimal 48 jam sebelum jam masuk, setelahnya nol. Gunakan salinan kebijakan saat memesan. Tampilkan dampak sebelum konfirmasi. Lepas malam setelah pembatalan sah. Refund berjalan terpisah. |
| Check-in | Mulai pukul 14.00 lokal pada hari masuk, sudah lunas, unit siap, identitas diperiksa staf. Kedatangan terlambat perlu dicatat sebelum penetapan no-show. |
| Tidak hadir | Resepsionis memeriksa catatan dan pemilik mengonfirmasi setelah pukul 06.00 lokal hari berikutnya. Lepas sisa alokasi. Biaya ditahan dilaporkan terpisah. |
| Check-out | Target pukul 11.00 lokal. Pastikan tidak ada tagihan terbuka. Catat waktu aktual, ubah kebersihan menjadi dirty dan buat tepat satu tugas. Keluar lebih awal tidak otomatis menjual kembali malam tersisa pada MVP. |

## Operasi harian

1. Resepsionis membuka daftar kedatangan, keberangkatan dan unit yang belum siap. Sorot unit dengan pergantian tamu hari ini.
2. Saat tamu keluar, petugas menerima tugas dengan tenggat sebelum check-in berikutnya. Urutan kebersihan adalah `dirty → cleaning → ready`. Catat pelaksana dan waktu selesai.
3. Jika AC rusak, petugas melaporkan masalah. Manajer memblokir rentang malam perbaikan melalui kalender yang sama. Jika ada tamu terdampak, tampilkan konflik, atur relokasi terlebih dahulu dan cegah check-in saat unit tidak layak.
4. Setelah teknisi selesai, manajer meninjau hasil dan menghapus blokir. Status kebersihan diperiksa tersendiri. Catat alasan dan pengguna untuk setiap perubahan.

## Angka yang dilihat pemilik

Gunakan tanggal lokal properti dan periode akhir eksklusif. Tampilkan kapasitas, blokir dan sumber angka di samping metrik.

| Metrik | Definisi |
| --- | --- |
| Okupansi aktual | Malam dihuni ÷ malam siap jual × 100%. Malam siap jual adalah kapasitas unit aktif dikurangi blokir perawatan. |
| Hunian mendatang | Malam terkonfirmasi atau sedang menginap ÷ malam siap jual mendatang. Abaikan hold. |
| Pendapatan kamar | Jumlah tarif tersimpan untuk malam yang sudah dihuni, dikurangi koreksi kamar yang dialokasikan ke malam tersebut. |
| ADR | Pendapatan kamar ÷ malam dihuni. |
| RevPAR | Pendapatan kamar ÷ malam siap jual. |
| Kas bersih pembayaran | Pembayaran sukses dikurangi refund sukses pada tanggal transaksi masing-masing. Pisahkan dana yang masih perlu direkonsiliasi. |

Penyebut nol menghasilkan tanda “—” disertai alasan. Contoh dua unit aktif selama tiga malam dengan satu malam perawatan menghasilkan lima malam siap jual. Jika Teratai terisi tiga malam dengan total Rp6.200.000, okupansi 60%, ADR sekitar Rp2.066.667 dan RevPAR Rp1.240.000. Pembayaran di muka masuk kas lebih dulu. Grafik pendapatan mengikuti malam layanan.

## Perluasan setelah demo

- **Stok** mencatat penerimaan, pemakaian per tugas dan koreksi beralasan. Peringatan muncul ketika saldo melewati batas minimum.
- **Karyawan** mencatat shift dan bentrokan penugasan. Penggajian di luar lingkup awal.
- **Ulasan** dibatasi satu per reservasi selesai. Manajer meninjau draf respons sebelum publikasi.
- **Distribusi** menyimpan ID reservasi eksternal per kanal, mendeteksi impor ganda dan mengirim konflik ke staf. Jangan menjanjikan sinkronisasi seketika tanpa dukungan kanal.
- **Keuangan** menambahkan biaya operasional, invoice bernomor unik dan laporan hasil operasi. Ekspor mengikuti filter serta hak akses pengguna.
