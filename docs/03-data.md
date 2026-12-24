# 03 · Model data dan ERD

[Indeks](README.md) · [Aturan operasi](01-product.md)

Diagram menunjukkan relasi inti yang akan dimigrasikan. Atribut berikut adalah kontrak logis. Kolom waktu audit, indeks pendukung dan foreign key lintas tenant dijelaskan terpisah.

## Bisnis, akses dan katalog

```mermaid
erDiagram
    USERS ||--o{ MEMBERSHIPS : joins
    TENANTS ||--o{ MEMBERSHIPS : grants
    MEMBERSHIPS ||--o{ ASSIGNMENTS : receives
    PROPERTIES ||--o{ ASSIGNMENTS : scopes
    TENANTS ||--o{ PROPERTIES : owns
    PROPERTIES ||--o{ UNITS : contains
    UNITS ||--o{ RATES : overrides
    UNITS ||--o{ UNIT_AMENITIES : offers
    AMENITIES ||--o{ UNIT_AMENITIES : describes
    UNITS ||--o{ MEDIA : shows
```

| Tabel | Kolom pokok dan aturan |
| --- | --- |
| users | id, email_normalized unik, password_hash, verified_at, status |
| tenants | id, name, slug unik publik, status, currency |
| memberships | tenant_id, user_id, role, status. Unik per pasangan tenant dan pengguna pada MVP |
| assignments | membership_id, property_id unik berpasangan. Pemilik mencakup seluruh properti miliknya |
| properties | name, slug, timezone, check_in_time, check_out_time, address, publication_status |
| units | property_id, code, name, max_guests, base_rate_idr, cleaning_status, active_from, active_until, published_at, safety_hold. Kode unik per properti |
| rates | unit_id, stay_date, amount_idr positif. Satu tarif khusus per unit per malam |
| amenities, unit_amenities, media | Kamus fasilitas, pasangan unit dan fasilitas, objek foto berisi unit_id, object_key, alt dan sort_order |
| policies | property_id, version, effective_at, cancellation_terms, house_rules. Versi terbit tidak ditimpa |

## Reservasi dan operasi

```mermaid
erDiagram
    UNITS ||--o{ QUOTES : priced
    QUOTES ||--o| RESERVATIONS : accepted
    GUESTS ||--o{ RESERVATIONS : books
    RESERVATIONS ||--|{ STAY_NIGHTS : priced
    RESERVATIONS o|--o{ ALLOCATIONS : reserves
    BLOCKS o|--o{ ALLOCATIONS : closes
    UNITS ||--o{ ALLOCATIONS : calendar
    RESERVATIONS ||--o{ PAYMENTS : attempts
    PAYMENTS ||--o{ REFUNDS : returns
    PAYMENTS o|--o{ PAYMENT_EVENTS : receives
    UNITS ||--o{ TASKS : needs
    RESERVATIONS o|--o{ TASKS : triggers
```

| Tabel | Kolom pokok dan aturan |
| --- | --- |
| guests | name, email, phone opsional, locale. Data dipisah per bisnis |
| quotes | unit_id, check_in, check_out, guests_count, nightly_rates, total_idr, policy_id, expires_at, session_hash |
| reservations | quote_id unik, guest_id, unit_id, code unik per bisnis, check_in, check_out, guests_count, status, total_idr, policy_snapshot, expires_at, checked_in_at, checked_out_at, version |
| stay_nights | reservation_id, stay_date, price_idr, adjustment_idr, occupied_at. Unik per reservasi dan tanggal. Tetap tersimpan setelah pembatalan |
| blocks | unit_id, start_date, end_date, reason, created_by, released_at |
| allocations | unit_id, stay_date, reservation_id atau block_id. Hanya menyimpan hak penggunaan kalender yang berlaku |
| payments | reservation_id, provider, merchant_ref unik, provider_ref, amount_idr, currency, status, paid_at, reconciliation_status |
| payment_events | provider, event_id unik per penyedia, payment_id opsional, payload_hash, received_at, disposition. Simpan event tak cocok untuk rekonsiliasi |
| refunds | payment_id, request_key unik, amount_idr, reason, approved_by, status, settled_at. Total sukses dan tertunda tidak melebihi dana diterima |
| tasks | unit_id, reservation_id opsional, kind, assigned_membership_id, status, due_at, completed_at, version. Satu tugas turnover per reservasi |
| audit_events | actor, action, entity_type, entity_id, safe_changes, occurred_at, request_id. Tanpa payload pribadi mentah |
| outbox, idempotency_keys | event_key, body minimum, attempts, next_attempt_at, sent_at. Tabel kedua menyimpan scope, key, request_hash, result_ref dan expires_at |

## Jaminan konsistensi

Semua tabel milik bisnis menyimpan tenant_id. Kunci rujukan majemuk seperti (tenant_id, unit_id) mengarah ke (tenant_id, id) yang unik pada induk. Terapkan pola sama untuk penugasan, tamu dan reservasi. Tabel global seperti users dan kamus fasilitas tidak menyimpan data operasional tenant. Gunakan UUID, timestamp UTC dan tanggal inap lokal. Nilai IDR berupa bilangan bulat 64-bit. Simpan riwayat transaksi walau unit diarsipkan.

Contoh batasan PostgreSQL untuk kalender setelah tabel induk beserta kunci uniknya dibuat

```sql
ALTER TABLE allocations
  ADD CONSTRAINT one_unit_per_night UNIQUE (tenant_id, unit_id, stay_date),
  ADD CONSTRAINT one_source CHECK (
    (reservation_id IS NULL) <> (block_id IS NULL)
  );
```

Ketiga kolom kunci kalender wajib NOT NULL. Gunakan FK majemuk (tenant_id, unit_id, reservation_id) serta (tenant_id, unit_id, block_id) untuk memastikan unit yang dialokasikan sama dengan induknya.

1. Validasi tanggal keluar lebih besar daripada tanggal masuk. Bentuk satu baris setiap malam dalam rentang [masuk, keluar).
2. Semua penulis kalender mengunci baris unit lalu reservasi terkait dalam urutan konsisten. Untuk banyak unit, urutkan ID lebih dahulu.
3. Periksa ulang tanggal aktif, status jual, tarif, kapasitas dan tenggat. Simpan reservasi, stay_nights, semua allocations, audit serta outbox dalam satu transaksi.
4. Jika satu malam bentrok, rollback semua baris permintaan dan kembalikan 409. Transaksi berikutnya boleh mencoba tanggal lain. Jangan menimpa alokasi.
5. Saat batal, kedaluwarsa atau blokir dicabut, lepaskan alokasi sumber yang tepat dalam transaksi perubahan status. Saat konfirmasi, pertahankan baris yang sama. Catat histori blokir agar laporan lama dapat dihitung ulang.
6. Tutup malam dengan job per properti yang dapat dijalankan ulang berdasarkan waktu aktual menginap. Check-out memproses malam terlewat sebelum menutup reservasi. Hindari menghitung malam yang sama dua kali.

Indeks awal mengikuti permintaan utama. Gunakan (tenant_id, status, expires_at) untuk hold, (tenant_id, unit_id, check_in) untuk kedatangan, (tenant_id, assigned_membership_id, status, due_at) untuk tugas dan (tenant_id, paid_at) untuk arus kas. Tinjau rencana query sebelum menambah indeks lain.

## Ekstensi berikutnya

| Area | Relasi yang ditambahkan |
| --- | --- |
| Akses tamu | guest_links ke reservations dengan token_hash, expires_at, used_at |
| AI | documents ke document_versions ke chunks, ai_runs ke ai_citations. Simpan tenant, properti, bahasa, audiens, tanggal berlaku dan versi embedding |
| Inventaris | items ke stock_movements berisi jumlah bertanda, referensi tugas, alasan dan pelaksana |
| Laporan | expenses dan invoices terhubung properti, invoice_lines menyimpan rincian beku |
| Tim dan ulasan | shifts ke memberships dan properties, reviews ke reservations dengan reservation_id unik |
| Kanal | channel_mappings ke units, external_bookings unik per tenant, kanal dan ID eksternal |

Buat guest_links bersama checkout tanpa akun. Tambahkan tabel lain bersama fitur pemiliknya. Uji migrasi pada basis data kosong dan salinan data demo sebelum rilis.
