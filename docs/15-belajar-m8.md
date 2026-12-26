# M8 · Gemini API

[Indeks](README.md) · [AI Concierge](11-belajar-m5.md) · [Asisten pemilik](13-belajar-m6.md) · [Tur interaktif](14-belajar-m7.md)

M8 mengaktifkan adapter Gemini pada kedua launcher. Model bawaan `gemini-3.5-flash-lite` memakai structured output, pilihan kutipan JSON dan tingkat thinking minimal. Nama model bisa diganti saat menjalankan launcher. Lihat [daftar model](https://ai.google.dev/gemini-api/docs/models) dan [referensi REST](https://ai.google.dev/api/generate-content) Google. Ketersediaan dan biaya bergantung pada proyek Google kamu.

## Aktivasi di Windows

1. Buka [Google AI Studio](https://aistudio.google.com/api-keys). Buat API key khusus Gemini untuk proyek portofolio pribadi. Periksa kuota dan biaya di proyek Google. Jangan mengirim key melalui chat atau menyimpannya di Git, JavaScript, VITE, maupun README.
2. Buka Docker Desktop. Di PowerShell VS Code, dari folder Villora, jalankan:

```powershell
git pull --ff-only origin main
.\start-demo.cmd -Gemini
```

3. Tempel key pada prompt tersembunyi. Jika input hanya masuk satu karakter, salin ulang API key lengkap langsung dari AI Studio dan jalankan `.\start-demo.cmd -Gemini -Clipboard`. Opsi ini membaca clipboard satu kali tanpa mencetak atau menyimpan isinya. Launcher menolak input kosong, kurang dari 20 karakter, lebih dari 512 karakter, atau karakter internal yang bukan ASCII terlihat; ini pemeriksaan kelengkapan sederhana, bukan bukti autentikasi. Launcher menjalankan Docker kemudian memeriksa metadata model dan melakukan sampai dua permintaan Gemini menggunakan fixture sintetis (kebijakan tamu dan laporan pemilik). Permintaan ini dapat menggunakan kuota atau dikenai biaya. Jika berhasil terminal menampilkan `OK arrival` dan `OK owner_report` beserta model dan jumlah token. Status health sendiri hanya berarti konfigurasi layanan tersedia, bukan bukti Gemini merespons.
4. Buka http://127.0.0.1:8888/demo. Mulai tur, pilih **Tamu**, buka **Tanya Villora** di panel **Butuh bantuan?**, lalu tanya “Kapan bisa check-in?”. Kembali ke tur sebagai **Pemilik** dan tanya “Kenapa okupansi berubah?”. Pastikan layanan AI aktif. Label **Asisten AI** muncul pada jawaban dengan kutipan yang lolos pemeriksaan.
5. Jika ingin kembali ke simulator tanpa key, jalankan `.\start-demo.cmd`. Untuk menghentikan layanan gunakan `.\start-demo.cmd -Stop`. Tidak perlu menghapus volume atau mereset data. Sebelum memakai model lain, pastikan model mendukung REST generateContent serta structured output, lalu tambahkan `-Model nama-model`.

Untuk mode development biasa, hentikan launcher lama dengan Ctrl+C. Jika venv Python belum dibuat, jalankan `.\ai\setup.cmd`. Kemudian jalankan `.\start-villora.cmd -Gemini` dan buka port 8000. Tidak ada migrasi atau dependensi Python baru di M8. Mode dengan parameter Gemini meminta key lagi saat restart kecuali menggunakan opsi `-Clipboard` secara eksplisit; salin ulang key sebelum menjalankannya dan bersihkan clipboard setelah selesai. Mode lama dengan environment process tetap didukung.

Kedua launcher memakai kebijakan `RemoteSigned` pada sesi PowerShell yang mereka buka. Jika terminal menampilkan `running scripts is disabled on this system`, periksa `Get-ExecutionPolicy -List`. Kebijakan organisasi pada `MachinePolicy` atau `UserPolicy` tetap berlaku.

## Keamanan dan biaya

- Key tidak disimpan di file proyek, .env.tour, Postgres, browser atau log. Launcher mewariskannya melalui environment proses FastAPI, kemudian menghapus variabel dari proses launcher. Pada Docker, nilai tetap ada di konfigurasi container sampai dihapus/diganti; administrator Docker bisa membacanya. Jangan kirim hasil docker inspect atau docker compose config saat mode Gemini aktif. Untuk deployment publik gunakan pengelola rahasia platform dan kuota yang sesuai.
- Hanya FAQ publik yang telah dipublikasikan, kebijakan aktif, istilah yang cocok dengan sumber, deskripsi unit terbit, pilihan jawaban dari katalog, serta agregat angka laporan yang dikirim ke Google. Jangan menulis data pribadi pada FAQ publik. Penggunaan Gemini harus sesuai kebijakan data proyek Google. Gunakan data sintetis pada tur.
- Kunci dan URL Google tidak ada di React. FastAPI tidak mendapatkan kredensial PostgreSQL dan tidak memiliki alat untuk menulis data bisnis. Laravel tetap memegang otorisasi pemilik, harga dan kalender. Pemilihan sumber hanya dibatasi pada properti yang sedang diakses.
- Tidak ada retry otomatis ke Gemini. Satu permintaan provider paling lama tujuh detik, Laravel delapan detik, UI sepuluh detik. Batas ini mencakup panggilan AI saja dan bukan SLA end-to-end. Batas penggunaan dari M5/M6 tetap ada; cek Google AI Studio untuk kuota aktual. Jangan ekspos demo lokal ke publik dengan key pribadi tanpa perlindungan tambahan.

## Basic logic

1. React mengirim pertanyaan “Kapan check-in?” ke Laravel.
2. Laravel menentukan intent, mengambil kebijakan versi aktif dan menyaring sumber menurut tenant/properti. Untuk pencarian vila, Laravel langsung menghitung ketersediaan dan harga.
3. FastAPI meminta Gemini memilih satu baris dari sumber yang dikirim. Contoh respons JSON `{"source_id":"policy-demo","excerpt":"Check-in · 14:00 Asia/Makassar"}`.
4. FastAPI dan Laravel sama-sama mencocokkan ID dan kutipan dengan sumber. Jika valid, UI menampilkan label **Asisten AI**. Nama dan versi model tersedia di terminal saat verifikasi. Jika gagal karena jaringan, API key/model, kuota atau kutipan palsu, Laravel tetap mengirim sumber lokal. Tidak ada transaksi yang diproses oleh model.
5. Owner Assistant membaca dua laporan. Misalnya tiga malam dihuni dari lima malam siap jual menjadi 60% okupansi. Gemini memilih fakta pendukung paling relevan untuk dibaca lebih dahulu; angka dan seluruh fakta pendukung tetap berasal dari Laravel.

Lihat [adapter Python](../ai/main.py), [pemeriksaan koneksi](../ai/check_gemini.py), [validasi Laravel](../app/Domain/Concierge/Answer.php) dan [komponen asal jawaban](../resources/js/catalog/AnswerOrigin.tsx).

## Diagnosis

| Kode terminal | Tindakan |
| --- | --- |
| FAIL key / KEY LENGTH: 1 | Salin API key lengkap dari AI Studio dan gunakan `-Gemini -Clipboard`. Jangan kirim key ke chat. |
| credential | Periksa key aktif dan izin Gemini di AI Studio. |
| configuration | Pastikan key dan nama model benar. |
| model_request | Periksa akses model dan dukungan structured output. |
| quota | Periksa kuota dan biaya. Jangan mengulang otomatis. |
| timeout / unavailable | Periksa internet, penyedia layanan, lalu coba pada lain waktu. |
| incomplete / invalid_response / invalid_source | Respons tidak lengkap atau gagal validasi. Gunakan sumber lokal. |

`MODEL CHECK` menampilkan status HTTP dan kategori format respons (JSON/HTML/other), tanpa isi respons maupun key. Jika metadata gagal, probe tidak mengirim permintaan generasi. Jika metadata berhasil namun generasi gagal, periksa format permintaan atau kuota.

Setiap pertanyaan publik yang diizinkan memakai Gemini saat aktif. Laravel menghitung harga dan ketersediaan, lalu Gemini memilih jawaban dari pilihan yang sudah diperiksa. Jika FAQ tidak cocok, Laravel mencari kalimat relevan di deskripsi unit terbit. Jumlah kasur harus disebutkan dalam FAQ atau deskripsi. Kapasitas tamu tidak menentukan jumlah kasur. Tanpa informasi pendukung, asisten meminta klarifikasi atau menyarankan konfirmasi kepada pengelola. Permintaan data privat ditolak di Laravel. Mode offline dan kegagalan layanan memakai jawaban lokal. Untuk memverifikasi lagi gunakan launcher dengan parameter Gemini. Gunakan simulator saat demo offline.

## Hasil pengujian M8

43 tes Laravel (833 assertions) dan 19 tes FastAPI lulus pada lingkungan pengujian, memakai respons Gemini tiruan. Pemeriksaan mencakup autentikasi internal, sumber palsu, penggunaan agregat laporan, timeout, kuota, respons terpotong, serta probe sintetis. Panggilan live memerlukan key milik pengguna. Belum ada pengukuran latensi/biaya Gemini asli, dan hasil tes ini bukan evaluasi mutu live.
