# M2 · Dari tanggal menginap ke harga

[Indeks](README.md) · [Kode perhitungan](../app/Domain/Booking/Stay.php) · [Tes](../tests/Feature/StayTest.php)

![Halaman tamu di desktop](images/stay.jpg)

[Lihat versi ponsel](images/stay-mobile.jpg)

## Coba dari dua jendela

Di dashboard buka Aruna → Properti → Taman Ubud → Teratai Pool Villa. Pastikan properti dan kebijakan aktif, lalu tekan Terbitkan pada unit jika masih draf. **Periksa galeri dahulu.** Semua foto dan deskripsi unit terbit dapat dilihat tanpa login. Saat unit ditarik atau bisnis dinonaktifkan, akses ke URL foto juga ditolak. Gunakan data simulasi.

Di jendela privat buka [/stay/aruna-demo](http://127.0.0.1:8000/stay/aruna-demo). Pilih 10–13 Juli 2027, empat tamu dan kolam renang privat. Tanggal contoh ini berlaku sebelum tanggal masuk lewat. Ubah ke lima tamu untuk melihat efek filter kapasitas. Buka detail, pilih **Buat penawaran** dan perhatikan jam kedaluwarsa. Harga contoh mengasumsikan tarif M1 belum diubah.

## 1 · Ikuti satu permintaan

1. [Stay.tsx](../resources/js/pages/Stay.tsx) mengirim formulir GET ke /stay/{slug}/search. URL menyimpan tanggal, jumlah tamu, properti, fasilitas dan plafon harga. Fasilitas yang dipilih wajib ada semuanya. Plafon berlaku untuk seluruh masa inap jika ada tanggal, atau harga dasar per malam bila belum ada tanggal.
2. [routes/web.php](../routes/web.php) meneruskan permintaan ke [StayController::index](../app/Http/Controllers/StayController.php). Slug memilih bisnis aktif. Laravel menyaring properti dan unit terbit, kebijakan aktif, status keselamatan, rentang aktif, kapasitas dan malam terpakai. Kapasitas terkecil yang mencukupi didahulukan, lalu harga terendah.
3. [Stay::nights dan Stay::price](../app/Domain/Booking/Stay.php) menentukan malam dan menjumlahkan tarif melalui controller. Server memeriksa hari ini menurut zona waktu properti. Tanggal aktif terakhir adalah malam terakhir yang boleh dijual.
4. [Villa.tsx](../resources/js/pages/Villa.tsx) menampilkan galeri, kebijakan, kalender dan rincian. Tombol penawaran mengirim tanggal dan jumlah tamu. Server menghitung ulang dari database sehingga total kiriman browser tidak dipercaya.

## 2 · Kenapa tiga malam?

Gunakan rentang setengah terbuka. Mulai dari hari check-in, berhenti sebelum check-out.

```text
total = 0
untuk setiap tanggal dengan masuk <= tanggal < keluar:
    jika malam dialokasikan, keluarkan unit dari hasil
    harga = tarif_khusus[tanggal] jika ada, selain itu harga_dasar
    total = total + harga
```

| Malam Juli 2027 | Sumber | Rupiah |
| --- | --- | ---: |
| 10 | Dasar | 2.000.000 |
| 11 | Khusus | 2.200.000 |
| 12 | Dasar | 2.000.000 |
| 13 | Check-out | 0 |
| Total | 3 malam | 6.200.000 |

IDR disimpan dalam bilangan bulat. Tanggal 13 masih bisa menjadi malam pertama untuk tamu lain. Harga tersimpan bersama versi kebijakan, hash sesi, waktu kedaluwarsa dan rincian malam di quotes. Masa berlaku lima menit. Penawaran tidak membuat alokasi. M3 harus memeriksa ulang sesi, tenggat, harga dan ketersediaan sebelum membuat hold.

## 3 · Eksperimen blokir perawatan

Di dashboard unit, blokir mulai 11 Juli sampai tersedia lagi 12 Juli, beri alasan lalu muat ulang pencarian. Teratai hilang karena satu malam bentrok. Ubah periode menjadi 10–11 Juli. Teratai muncul kembali karena tanggal keluar tidak dihitung. Buka blokir dengan alasan selesai.

[BlockController](../app/Http/Controllers/Catalog/BlockController.php) memeriksa peran pemilik atau manajer dan cakupan properti. Dalam transaksi PostgreSQL, lockForUpdate mengunci unit, lalu server memeriksa konflik dan membuat satu baris allocations per malam. Kunci gabungan tenant_id, unit_id, stay_date mencegah dua alokasi pada malam yang sama. Pembukaan blokir menghapus hanya alokasi blokir terkait dan menyimpan riwayat di blocks. Pada M3 tambahkan reservation_id dan batasan satu sumber sebagaimana [rancangan data](03-data.md).

## Kontrak M2

Semua endpoint memakai sesi web Laravel. Kirim Accept application/json dan token CSRF untuk perubahan.

- GET /api/v1/sites/{slug}/availability?check_in=2027-07-10&check_out=2027-07-13&guests=4&amenities[]=private_pool
- POST /api/v1/quotes menerima slug, unit_id, check_in, check_out dan guests. Menghasilkan 201 dengan quote_id, nights, total_idr, currency dan expires_at.
- POST /api/v1/sites/{tenant}/units/{unit}/blocks menerima start_date, end_date dan reason. DELETE pada jalur yang sama ditambah /{block} menerima reason. Keduanya memerlukan sesi staf. Konflik memakai 409. M2 memakai prefix situs untuk membatasi bisnis secara eksplisit.
- Batas yang dipilih untuk demo adalah 1–30 malam per pencarian dan 1–366 malam per blokir. Kalender bersifat informatif, pilih tanggal melalui formulir. Bahasa ID/EN berlaku untuk navigasi dan kontrol utama. Konten operator, beberapa pesan sistem dan validasi tetap dalam bahasa asalnya.

## Latihan mandiri

Ganti tarif 11 Juli menjadi Rp2.500.000. Prediksi total sebelum membuka hasil, lalu bandingkan. Mengapa dua tamu boleh menerima penawaran untuk vila dan tanggal yang sama? Periksa tabel yang ditulis oleh metode quote dan bandingkan dengan change di BlockController. Baca test_search_and_snapshot_with_override_and_no_hold dan tambahkan satu kasus harga khusus pada tanggal keluar. Total harus tetap sama.

Jalankan php artisan test --filter=StayTest dengan PostgreSQL villora_test terpisah. Tes ini memakai data sintetis serta waktu simulasi.
