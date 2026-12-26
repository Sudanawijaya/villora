# M5.1 · Ringkasan vila dan kebijakan makanan

[Indeks](README.md) · [Setup dan pengujian M5](11-belajar-m5.md)

Di halaman tamu, pilih properti lalu buka Villora Concierge. Coba empat pertanyaan berikut dalam satu percakapan.

1. “Ada private pool untuk empat orang?” menyimpan kapasitas dan fasilitas yang diminta.
2. “Apa saja informasi yang ada pada villa ini?” menampilkan ringkasan kapasitas, fasilitas, jam masuk dan keluar. Pada halaman detail, hasil terbatas pada unit itu. Pada daftar, ringkasan mencakup maksimal lima unit publik sesuai filter. Ringkasan tidak menjamin ketersediaan tanggal tertentu.
3. “Jika saya bawa makanan dari luar bisa?” mencari FAQ publik dan aturan rumah yang relevan. Jika belum ada, Concierge meminta konfirmasi pengelola. Keterangan dapur hanya membuktikan adanya fasilitas tersebut.
4. “10 sampai 13 Juli 2027 berapa?” memakai kembali jumlah tamu dan fasilitas. Laravel memeriksa kalender dan tarif saat pertanyaan diterima.

Untuk menerbitkan jawaban resmi, buka **Properti → Kelola FAQ Concierge** pada properti yang tepat. Buat FAQ berjudul “Makanan dari luar” dan isi dengan ketentuan yang disetujui pengelola. Untuk bahasa Inggris, terbitkan versi “Outside food” secara terpisah.

## Kontrak

Endpoint `POST /api/v1/concierge/messages` menerima parameter yang sama dengan M5. [Question](../app/Domain/Concierge/Question.php) mengenali intent baru `overview`. [PublicGuide](../app/Domain/Concierge/PublicGuide.php) menyusun ringkasan dari katalog terbit. Respons ringkasan berisi `message`, `model` sesuai penyedia jawaban, `units=[]` dan sumber katalog jika tersedia. Pertanyaan makanan memakai `intent=faq`. Jika hanya ada bukti fasilitas dapur, sumber katalog merujuk pada fasilitas itu saja.

Sejak M8, jawaban katalog juga melewati penyedia AI bila aktif. FastAPI dan Gemini hanya memilih kutipan dari sumber yang tersedia. Pesan mentah dan riwayat tamu tidak dikirim ke model. Jalankan [tes Concierge](../tests/Feature/ConciergeTest.php) hanya di PostgreSQL `villora_test` sesuai panduan M5.
