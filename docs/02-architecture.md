# 02 · Arsitektur dan API

[Indeks](README.md) · [Kontrak data](03-data.md) · [Rencana uji](06-delivery.md)

## Keputusan teknis

Gunakan monolit modular Laravel 13 dan PHP 8.4 untuk menjaga transaksi kalender, reservasi dan tagihan di satu tempat. Frontend React, TypeScript, Inertia dan Tailwind menggunakan sesi aplikasi yang sama. Pilih PostgreSQL 17 untuk transaksi dan pelaporan. Awali dengan antrean database. Tambahkan Redis ketika beban antrean atau cache membutuhkannya.

```mermaid
flowchart TD
    Guest[Website tamu] --> App[Laravel dan Inertia]
    Staff[Operasional dan pemilik] --> App
    App --> DB[(PostgreSQL)]
    App --> Pay[Adapter pembayaran]
    Pay -->|Webhook| App
    DB -->|Outbox| Worker[Queue worker]
    Worker --> Notify[Email dan notifikasi]
    App -->|Konteks terbatas| AI[FastAPI]
    AI --> Model[LLM dan embedding]
    App --> Files[Penyimpanan media]
```

| Modul Laravel | Data yang dikelola | Tanggung jawab |
| --- | --- | --- |
| Identity | Akun, bisnis, penugasan | Konteks tenant dan policy |
| Catalog | Properti, unit, fasilitas, foto, tarif | Penerbitan dan penawaran harga |
| Booking | Reservasi, malam, blokir | Satu pintu perubahan kalender |
| Billing | Pembayaran, refund, event penyedia | Validasi, pencocokan dan rekonsiliasi |
| Operations | Tugas, kerusakan, kebersihan | Pergantian tamu dan kesiapan unit |
| Reporting | Proyeksi malam dan agregasi | Metrik yang dapat ditelusuri |
| Intelligence | Dokumen, izin alat, evaluasi | Mengatur konteks dan memvalidasi hasil AI |

Struktur yang disarankan ketika implementasi dimulai

```text
app/Domain/{Identity,Catalog,Booking,Billing,Operations,Reporting,Intelligence}/
app/Http/{Controllers,Requests}/
app/Policies/
resources/js/{pages,layouts,components,features,lib}/
database/{migrations,factories,seeders}/
services/ai/{app,tests}/
tests/{Unit,Feature,Browser}/
```

Controller menerima input tervalidasi dan memanggil action domain. Policy memeriksa akses sebelum action. UI dan API berbagi action yang sama. Simpan gateway, jam server dan penyedia AI di balik antarmuka yang dapat diganti saat pengujian.

## Satu permintaan reservasi

```mermaid
sequenceDiagram
    participant T as Tamu
    participant L as Laravel
    participant D as PostgreSQL
    participant P as Pembayaran
    T->>L: Kirim quote dan kunci idempotensi
    L->>D: Transaksi, kunci unit dan cek ulang
    alt Malam bentrok
      D-->>L: Rollback
      L-->>T: 409 dan pilihan tanggal lain
    else Tersedia
      D-->>L: Commit hold beserta seluruh malam
      L-->>T: Kode dan tenggat
      T->>L: Mulai pembayaran
      L->>P: Buat sesi memakai referensi unik
      P->>L: Event pembayaran
      L->>D: Kunci, cocokkan, simpan hasil dan outbox
      L-->>P: Akui sesudah commit
      T->>L: Muat status terbaru
      L-->>T: Konfirmasi atau status rekonsiliasi
    end
```

Jangan menunggu gateway dalam transaksi database. Simpan percobaan bayar lebih dulu. Saat gateway timeout, telusuri referensi yang sama sebelum membuat percobaan lain. Job kedaluwarsa memindai hold setiap menit. Saat ada permintaan baru, bereskan hold kedaluwarsa pada unit itu dalam transaksi yang sama sehingga kalender tidak bergantung pada ketepatan scheduler.

## Kontrak HTTP yang direncanakan

Halaman Inertia menggunakan URL web. Endpoint JSON berikut menggunakan awalan `/api/v1` dan nama field snake_case. ID eksternal berupa UUID. Resolusi slug publik mengarah ke satu bisnis. Server menentukan tenant dari sesi terotorisasi atau konteks publik, lalu memvalidasi setiap relasi.

| Metode dan jalur | Akses dan input utama | Respons sukses |
| --- | --- | --- |
| GET /sites/{slug}/availability | Publik, check_in, check_out, guests, amenities[] | 200 unit, harga, mata uang |
| POST /quotes | Publik, unit_id dan rincian pencarian | 201 quote_id, nights, total_idr, expires_at |
| POST /reservations | Pemegang quote, kontak minimum, persetujuan | 201 kode, held, tenggat |
| GET /reservations/{id} | Sesi tamu terverifikasi atau staf berizin | 200 ringkasan dan aksi tersedia |
| POST /reservations/{id}/payments | Pemesan, metode | 201 referensi dan URL pembayaran |
| POST /webhooks/payments/{provider} | Penyedia tervalidasi | 200 event tersimpan atau duplikat dikenali |
| POST /reservations/{id}/cancel | Tamu sah atau staf, alasan dan konfirmasi | 200 status serta estimasi refund |
| POST /reservations/{id}/check-in atau /check-out | Staf properti | 200 status kunjungan dan unit |
| GET /properties/{id}/calendar | Staf berizin, from, to | 200 baris unit dan rentang |
| POST /units/{id}/blocks | Manajer, rentang dan alasan | 201 blokir |
| PATCH /tasks/{id} | Pelaksana atau manajer, status dan version | 200 tugas terkini |
| GET /reports/occupancy | Pemilik atau manajer, properti dan periode | 200 pembilang, penyebut, rincian |
| POST /concierge/messages | Tamu, pertanyaan dan bahasa | 200 jawaban, sumber, pilihan unit |
| POST /insights/messages | Pemilik, pertanyaan dan filter | 200 jawaban serta data pendukung |

### Contoh permintaan hold

Kirim `POST /api/v1/reservations` dengan header `Idempotency-Key: demo-hold-001`. Contoh input memakai data fiktif.

```json
{
  "quote_id": "bc539de8-5336-46bc-9487-031c6ea3c07d",
  "guest": {"name": "Ayu Demo", "email": "ayu@example.test"},
  "accepted_policy_version": "demo-v1"
}
```

```json
{
  "id": "09a5b22f-0d9d-4d6b-8c71-d9d68e919d27",
  "code": "VLR-7KQ2",
  "status": "held",
  "total_idr": 6200000,
  "currency": "IDR",
  "expires_at": "2027-07-01T02:15:00Z"
}
```

Kode singkat hanya untuk referensi. Untuk tamu tanpa akun, tukarkan token acak sekali pakai dari email menjadi sesi terbatas satu reservasi. Simpan hash dan masa berlaku token. Jangan jadikan kode reservasi satu-satunya bukti akses.

### Aturan kegagalan

- Gunakan kunci idempotensi pada pembuatan hold, pembayaran, pembatalan dan refund. Simpan identitas pemanggil, operasi, hash input dan hasil. Permintaan sama mengembalikan hasil semula. Kunci sama dengan isi berbeda menghasilkan 409. Tangani permintaan yang masih diproses tanpa menjalankan ulang.
- Bentuk error standar `{"error":{"code":"UNIT_UNAVAILABLE","message":"Tanggal sudah terisi.","request_id":"demo-42"}}`. Gunakan 422 untuk input, 401 untuk sesi kosong, 403 untuk tindakan terlarang, 404 untuk objek di luar cakupan, 409 untuk konflik, 410 untuk quote kedaluwarsa dan 429 untuk pembatasan permintaan.
- Validasi autentisitas webhook sesuai spesifikasi penyedia sebelum memperbarui status. Cocokkan referensi, nominal, mata uang dan urutan status. Jangan menurunkan pembayaran sukses menjadi pending. Catat kejadian yang tidak cocok untuk peninjauan.
- Outbox ditulis dalam transaksi bisnis. Pekerja mengirim notifikasi dengan kunci deduplikasi, mencatat retry bertahap dan mengalihkan kegagalan berulang ke daftar pemeriksaan staf. Email gagal tidak membatalkan pesanan.
