# M5 · Villora Concierge

[Indeks](README.md) · [Tampilan desktop](images/concierge.jpg) · [Tampilan ponsel](images/concierge-mobile.jpg)
Untuk aktivasi Gemini melalui launcher M8, baca [panduan M8](15-belajar-m8.md).

Buka situs tamu dan pilih **Villora Concierge** di bawah pencarian atau di halaman detail vila. Panel membuka ruang di dalam halaman sehingga tombol reservasi tetap bisa dijangkau.

## Upgrade Windows dari M4

Tutup launcher lama dengan Ctrl+C. Dari PowerShell di folder Villora, ambil perubahan dan periksa PostgreSQL.

```powershell
git pull --ff-only origin main
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" status
```

Jika PostgreSQL belum berjalan, jalankan perintah ini.

```powershell
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" start
```

Buka shell khusus PHP Villora.

```powershell
& "$env:LOCALAPPDATA\Villora\scripts\villora.cmd" shell
```

Di CMD tersebut, pastikan php -v minimal 8.4.1 dan koneksi lokal menggunakan villora pada 5433. Migrasi menambah dua tabel FAQ. Jangan menjalankan migrate:fresh pada data kerja.

```cmd
php -v
php artisan migrate
py -3.12 --version
```

Jika Python 3.12 tersedia, jalankan setup sekali. Skrip ini memasang dependensi di ai\.venv dalam proyek.

```cmd
ai\setup.cmd
```

Jalankan launcher. Tanpa Python, kamu tetap bisa memakai pencarian dan sumber lokal.

```cmd
start-villora.cmd
```

Buka [situs Aruna](http://127.0.0.1:8000/stay/aruna-demo) dan pastikan Teratai sudah terbit. Periksa [kesehatan FastAPI](http://127.0.0.1:8015/health) jika memakai Python. Launcher membuat token antarproses sementara. Jika 8015 sedang dipakai atau FastAPI gagal merespons, Laravel menggunakan sumber lokal. Jangan membuka port internal ini ke internet.

## Tiga mode yang terlihat oleh tamu

| Label | Apa yang bekerja |
| --- | --- |
| Katalog lokal | Laravel memproses tanggal, jumlah tamu dan fasilitas. Laravel juga menyediakan jawaban dari sumber aktif saat FastAPI tidak tersedia. |
| Simulasi | FastAPI memakai sumber teratas secara deterministik. Tidak perlu API key. |
| Gemini | Gemini memilih satu baris dari konteks publik yang cocok. FastAPI dan Laravel memeriksa kutipan. Harga dan tautan tetap dihitung oleh Laravel. |

**Gemini opsional.** Aktifkan hanya bila kamu bersedia mengirim kutipan publik ke layanan tersebut dan memahami biaya akun. Gunakan nama model Gemini yang mendukung [structured output](https://ai.google.dev/gemini-api/docs/structured-output). Dari PowerShell baru di folder proyek setelah migrasi dan setup, jalankan perintah berikut. Jangan tempel API key di chat, Git, JavaScript, atau variabel VITE.

```powershell
$env:CONCIERGE_PROVIDER = 'gemini'
$env:GEMINI_MODEL = Read-Host 'Nama model Gemini'
$secret = Read-Host 'API key Gemini' -AsSecureString
try {
    $env:GEMINI_API_KEY = [Net.NetworkCredential]::new('', $secret).Password
    .\start-villora.cmd
} finally {
    Remove-Item Env:GEMINI_API_KEY, Env:GEMINI_MODEL, Env:CONCIERGE_PROVIDER -ErrorAction SilentlyContinue
    $secret.Dispose()
}
```

Untuk pengembangan tanpa launcher, set CONCIERGE_TOKEN yang sama secara privat di lingkungan Laravel dan FastAPI. Jalankan python -m uvicorn main:app --app-dir ai --host 127.0.0.1 --port 8015 dari root memakai interpreter venv. CONCIERGE_URL Laravel secara bawaan memakai loopback port 8015. Variabel GEMINI_API_KEY, GEMINI_MODEL dan CONCIERGE_PROVIDER hanya diperlukan oleh proses Python untuk Gemini.

## Latihan lima menit

1. Di halaman daftar Aruna, pilih Taman Ubud. Tanyakan **Ada private pool untuk empat orang?** Lihat fasilitas dan permintaan tanggal. Percakapan mengingat jumlah tamu dan preferensi.
2. Lanjutkan **10 sampai 13 Juli 2027 berapa?** Pada fixture asli tanpa blokir atau pesanan lain, Teratai berharga Rp2.000.000 + Rp2.200.000 + Rp2.000.000. Tanggal 13 adalah tanggal keluar. Buka rincian harga lalu klik **Lihat vila & cek ulang**.
3. Di sesi pengelola, blokir malam 11 Juli pada unit demo kosong. Tanyakan lagi di percakapan tadi. Vila tersebut harus hilang dari hasil. Lepaskan blokir percobaan setelah selesai.
4. Coba **Bisa check-in jam 10 pagi?** Aturan mengikuti properti. Tamu perlu mengonfirmasi pengecualian. Informasi yang belum diterbitkan seperti kebijakan hewan peliharaan diarahkan ke pengelola.
5. Masuk sebagai pemilik atau manajer, pilih **Properti → Taman Ubud → Kelola FAQ Concierge**. Terbitkan FAQ berjudul *Antar jemput bandara* dengan informasi simulasi. Tanyakan **Ada antar jemput bandara?** Buka sumber, terbitkan versi berikutnya dengan judul dan bahasa sama, lalu ulangi. FAQ berbahasa Inggris diterbitkan terpisah. Kebijakan bawaan ditampilkan dalam bahasa asli.
6. Klik **Mulai ulang** untuk menghapus konteks dari tampilan dan memulai percakapan baru. Dukungan tanggal mencakup dua tanggal ISO seperti 2027-07-10 2027-07-13 dan rentang satu bulan seperti 10–13 Juli 2027. Untuk lintas bulan, gunakan dua tanggal ISO. Masukkan tahun dan jumlah tamu secara eksplisit.

## Cara membaca kode

- [React](../resources/js/catalog/Concierge.tsx) mengirim pertanyaan, bahasa dan ID percakapan. Panel menampilkan maksimal sepuluh giliran. Laravel mengingat filter pencarian selama 30 menit sejak pencarian terakhir untuk kombinasi sesi, akun, bisnis, properti, unit, bahasa dan percakapan.
- [Question.php](../app/Domain/Concierge/Question.php) memisahkan maksud pertanyaan dari parameter. Pada contoh pertama, intent adalah search, guests bernilai 4 dan features memuat private_pool. Tanggal masih kosong, sehingga aplikasi belum memberikan harga final.
- [ConciergeController.php](../app/Http/Controllers/ConciergeController.php) memvalidasi tanggal, menyaring properti dan unit yang terbit, lalu memanggil [Stay::price](../app/Domain/Booking/Stay.php). Tidak ada hold dari chat. Halaman detail mengecek harga lagi karena tamu lain bisa memesan selama percakapan.
- [Knowledge.php](../app/Domain/Concierge/Knowledge.php) menangani pencarian sumber. Dokumen terbagi menurut subjudul Markdown, maksimal 250 kata dengan overlap 20 kata. Indeks dibuat saat publikasi. Versi terbaru yang sudah mulai berlaku menggantikan versi lama. Mengarsipkan versi terbaru tidak menghidupkan kembali versi sebelumnya.
- Pencarian menggabungkan kecocokan istilah dan kemiripan kosinus dari vektor 256 dimensi berbasis kamus konsep Indonesia–Inggris dan hashing. Ini pendekatan ringan, belum memakai embedding neural. Jika ekstensi vector aktif pada waktu migrasi, PostgreSQL menghitung kemiripan. Instalasi biasa memakai JSONB dan PHP. Setelah administrator mengaktifkan pgvector atau ketika model indeks berubah, jalankan php artisan villora:index-faq.
- [FastAPI](../ai/main.py) menerima maksimal lima potongan sumber publik, kategori pertanyaan, bahasa dan istilah yang cocok. Model memilih kutipan secara ekstraktif. [Laravel](../app/Domain/Concierge/Answer.php) menolak ID sumber asing atau kutipan yang tidak sesuai. Layanan tidak menerima akses database, riwayat chat, detail pemesanan atau pesan mentah tamu. Pengelola tetap harus memeriksa isi FAQ sebelum publikasi.

## Kontrak dan pengujian

POST /api/v1/concierge/messages memakai sesi web dan CSRF. Field wajib adalah slug, property (UUID), language (id atau en), conversation (UUID) dan message (1–450 karakter). Field unit bersifat opsional. Respons berisi intent, message, model, source, units dan untuk pencarian juga dates serta checked. Batas awal 15 permintaan per menit per identitas middleware dan 60 per sesi per jam. Satu panggilan FastAPI maksimal delapan detik. Log pemilihan kutipan memuat model, versi prompt, durasi, token, ID sumber dan alasan fallback.

Jalankan php artisan test --filter=ConciergeTest hanya pada PostgreSQL villora_test. Untuk tes Python, pasang pytest==9.2.0 dalam venv lalu jalankan python -m pytest ai -q. [Tes Laravel](../tests/Feature/ConciergeTest.php) memakai data sintetis Aruna pada 1 Juli 2027. Set regresi tamu berisi 25 pertanyaan Indonesia dan 25 Inggris, meliputi 20 kebijakan, 15 pencarian, 10 penolakan dan 5 tanpa sumber. Tes tambahan memeriksa isolasi properti, FAQ internal, kedaluwarsa, versi, respons palsu dan kegagalan layanan.

Pengujian lokal dengan dan tanpa pgvector lulus 37 tes Laravel dengan 709 pemeriksaan pada masing-masing konfigurasi. Lima tes Python lulus menggunakan simulasi dan respons Gemini tiruan. Pengujian Chromium lebar 390 dan 1440 piksel mencakup publikasi FAQ, kutipan, pencarian lanjutan dan tautan detail. Windows dan panggilan Gemini berbayar belum diuji langsung. Set regresi ini belum mengukur mutu bahasa model, biaya, p95 produksi atau penilaian klaim oleh manusia. Sepuluh pertanyaan laporan pemilik termasuk cakupan M6.
