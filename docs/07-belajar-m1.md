# Belajar M1 · Bisnis, akses, dan katalog

[Indeks blueprint](README.md) · [README instalasi](../README.md)

## 1. Pahami dulu objek bisnisnya

Aruna Hospitality memiliki properti Taman Ubud. Taman Ubud memiliki dua unit: Teratai Pool Villa dan Kamboja Garden Villa. Sagara Retreats adalah bisnis lain, bukan properti Aruna. Data contoh seluruhnya sintetis.

```mermaid
erDiagram
    USERS ||--o{ MEMBERSHIPS : bergabung
    TENANTS ||--o{ MEMBERSHIPS : memiliki
    TENANTS ||--o{ PROPERTIES : mengelola
    MEMBERSHIPS ||--o{ ASSIGNMENTS : ditugaskan
    PROPERTIES ||--o{ ASSIGNMENTS : lokasi
    PROPERTIES ||--o{ UNITS : memiliki
    UNITS ||--o{ RATES : tarif
    UNITS ||--o{ MEDIA : foto
    UNITS ||--o{ UNIT_AMENITIES : fasilitas
    AMENITIES ||--o{ UNIT_AMENITIES : jenis
    PROPERTIES ||--o{ POLICIES : versi
```

- **User** adalah akun login. Memiliki akun tidak otomatis boleh mengakses bisnis.
- **Tenant** adalah satu bisnis. Satu user dapat menjadi anggota beberapa bisnis.
- **Membership** menyimpan role user pada tenant tertentu, bukan role global.
- **Assignment** menghubungkan anggota dengan properti yang boleh dikelola.
- **Property** adalah lokasi operasional. **Unit** adalah inventaris vila yang nanti dapat dipesan.
- **Rate** menyimpan pengganti harga dasar pada tanggal tertentu. Harga disimpan sebagai integer rupiah.
- **Policy** menyimpan versi aturan; menerbitkan perubahan membuat baris baru.

Buka [migration](../database/migrations/2026_12_24_000100_create_catalog_tables.php). Foreign key menjaga hubungan tabel. Composite foreign key `(tenant_id, property_id)` memastikan sebuah unit tidak bisa terhubung ke properti tenant lain, bahkan bila ada kesalahan kode.

## 2. Alur membaca data: dari klik ke database

Contoh: pemilik memilih Aruna dan membuka menu Properti.

```mermaid
flowchart TD
    A[React: klik Properti] --> B[GET /app/aruna-demo/properties]
    B --> C[Laravel auth]
    C --> D[ResolveTenant: membership aktif]
    D --> E[Gate: catalog.view]
    E --> F[TenantAccess: query properti sesuai tenant dan assignment]
    F --> G[(PostgreSQL)]
    G --> H[Inertia props]
    H --> I[Properties.tsx menampilkan data]
```

Ikuti file ini secara berurutan:

1. [routes/web.php](../routes/web.php) memetakan HTTP method + URL ke controller. GET membaca, POST membuat atau menjalankan aksi, PATCH memperbarui, DELETE menghapus.
2. [ResolveTenant.php](../app/Http/Middleware/ResolveTenant.php) mengambil user login dari sesi. Slug URL hanya penunjuk bisnis, **bukan bukti akses**.
3. [TenantAccess.php](../app/Domain/Identity/TenantAccess.php) mencari membership aktif dan membatasi query. Pemilik mendapat semua properti dalam tenant; manajer dan resepsionis hanya properti yang ditugaskan.
4. [CatalogPolicy.php](../app/Policies/CatalogPolicy.php) dan [CatalogController.php](../app/Http/Controllers/Catalog/CatalogController.php) memeriksa hak view/edit/administer.
5. [PropertyController.php](../app/Http/Controllers/Catalog/PropertyController.php) mengambil hasil menggunakan Eloquent, memberi pagination, mengembalikan Inertia response.
6. [Properties.tsx](../resources/js/pages/Properties.tsx) menerima objek props dari Laravel. Array `properties.data` diubah menjadi kartu dengan `map()`; tidak perlu membuat endpoint REST terpisah untuk layar ini.

## 3. Alur menulis data: buat unit

Buka [Unit.tsx](../resources/js/pages/Unit.tsx), cari `UnitForm`. `useForm` menyimpan state input. Saat pengguna klik Buat unit, `f.post(url)` mengirim data. Laravel meneruskan request ke [UnitController::store](../app/Http/Controllers/Catalog/UnitController.php).

- Periksa sesi, tenant, role, dan properti.
- Validasi nama, kode unik per properti, kapasitas, harga positif, periode aktif, fasilitas.
- Buat unit dan relasi fasilitas dalam satu transaksi: jika salah satu gagal, seluruh perubahan database dibatalkan.
- Catat audit, lalu redirect ke halaman unit. Inertia menyegarkan props; error validasi kembali ke form.

Contoh sederhana membaca aturan akses (pseudocode):

```text
jika tidak punya membership aktif -> tolak
jika role bukan owner / manager -> tolak perubahan
jika properti tidak berada dalam tenant aktif -> tidak ditemukan
jika bukan owner dan tidak ditugaskan ke properti -> tidak ditemukan
jika input tidak valid -> kembalikan pesan error
simpan perubahan di dalam transaksi
```

Menghilangkan tombol di React itu UX, bukan keamanan. Pengguna masih bisa mengirim HTTP request sendiri; backend tetap wajib memeriksa hak.

## 4. Logika publikasi dan harga

Properti perlu kebijakan aktif sebelum terbit. Unit tidak dapat diterbitkan sebelum properti terbit dan memiliki kebijakan. Jika properti ditarik dari publikasi, unit yang berada di bawahnya tidak dianggap terbit secara efektif. Katalog ini belum berarti ada booking publik.

Contoh harga Teratai:

| Malam | Harga |
| --- | ---: |
| 10 Juli 2027 | Rp2.000.000 (dasar) |
| 11 Juli 2027 | Rp2.200.000 (override) |
| 12 Juli 2027 | Rp2.000.000 (dasar) |
| Total contoh | Rp6.200.000 |

Logika quote, ketersediaan, dan tanggal check-out baru dibuat pada M2. Jangan menghitung total reservasi hanya di React; server adalah sumber kebenaran transaksi.

## 5. Coba sendiri di laptop

1. Aktifkan shell Villora yang sudah diisolasi dari XAMPP. Tarik commit terbaru; jalankan `php artisan migrate` dan `php artisan villora:demo-catalog`. Jangan memakai `migrate:fresh` pada database pengembangan.
2. Masuk memakai akun M0 `demo@example.test` dan kata sandi lama. Pilih Aruna → Taman Ubud → Teratai.
3. Tekan Terbitkan. Ubah harga dasar atau tambah harga khusus tanggal lain. Refresh dan lihat data bertahan.
4. Buka Tim dan periksa penugasan Putu Demo (resepsionis). Masuk lewat jendela privat dengan akun tersebut: detail terlihat, formulir edit tidak tersedia.
5. Masuk sebagai owner Sagara dari akun demo baru. Salin URL Teratai yang tadi dibuka: harus 404. Sagara tidak boleh mendapatkan data Aruna.
6. Untuk staf tambahan lokal, jalankan `php artisan villora:staff staf@example.test "Staf Demo"` lalu tambahkan akun melalui menu Tim. Akun pada saat dibuat belum memiliki akses.
7. Jalankan `php artisan test --filter=CatalogTest` hanya pada konfigurasi PostgreSQL pengujian yang menunjuk `villora_test`. Baca [CatalogTest.php](../tests/Feature/CatalogTest.php), khususnya test cross-tenant.

Latihan tanpa AI: tambahkan sendiri fasilitas "Sarapan" pada Teratai melalui UI, lalu telusuri dari event checkbox sampai `syncAmenities`. Jelaskan kenapa larangan cross-tenant diterapkan dua kali (query aplikasi + foreign key). Setelah memahami jawabannya, coba tulis satu test untuk tarif negatif.

## 6. Batas M1

Provisioning tenant dan akun baru masih melalui perintah lokal/demo; undangan email dan onboarding produksi belum disediakan. Foto unit tersimpan privat di disk lokal dan hanya dapat dibaca lewat route terotorisasi. Belum ada galeri publik, booking, pembayaran, pengelolaan operasional, dashboard pendapatan, atau AI. Semua data simulasi dan akun demo hanya untuk pengembangan lokal.

## 7. Verifikasi implementasi

Pengujian pada PostgreSQL 17 dan PHP 8.4: 14 test, 147 assertion lulus (7 test M0 dan 7 M1). Composer validate, Pint, ESLint, TypeScript dan Vite build lulus. Migrasi dari skema M0 diuji terpisah; hash password akun lama tetap sama. Chromium menguji login, daftar properti, publikasi unit, tarif, galeri, tampilan 390 dan 1366 piksel, tema gelap, halaman tim, akses baca resepsionis dan penolakan akses tenant berbeda. Ini hasil pengujian pengembangan, bukan audit keamanan produksi. UI M1 menggunakan bahasa Indonesia; lokalisasi Inggris belum diimplementasikan.

![Katalog contoh M1](images/catalog.jpg)
