# M9 · Portofolio dan tur reviewer

[Indeks](README.md) · [Tur lima menit](14-belajar-m7.md) · [Sasaran rilis](06-delivery.md)

Target panduan ini adalah satu VPS Ubuntu 24.04 LTS khusus demo. Biaya server dan domain mengikuti pilihan pengelola. Staging hanya untuk contoh sintetis. Aplikasi di laptop tetap bisa dijalankan terpisah dengan start-demo.cmd.

## Cara kerja

```text
Browser -> HTTPS -> Caddy
                    |-- / dan gambar -> HTML, foto, screenshot
                    |-- /demo dan rute lain -> login reviewer -> Apache + Laravel
                                                                 |-- PostgreSQL 17
                                                                 |-- FastAPI simulator
                                         scheduler -> bersihkan ruang lama
```

Caddy menerima permintaan publik. Hanya port 80 dan 443 yang dipublikasikan oleh Compose. Caddy membuang header Authorization reviewer sebelum meneruskan permintaan. Apache membaca protokol dari proxy agar tautan HTTPS serta cookie sesi berfungsi. Database dan FastAPI hanya dapat diakses dari jaringan internal Compose. Peran dalam tur berlaku di ruang contoh masing-masing browser. Reset mengembalikan data contoh. Kredensial reviewer dipakai bersama, jadi bagikan hanya kepada penguji terbatas.

[Overlay staging](../compose.staging.yaml) menggunakan [Compose demo](../compose.demo.yaml) sebagai dasar. Nama proyek villora-staging memisahkan volume PostgreSQL dan media dari villora-tour. Data simulasi, email tanpa pengiriman keluar, antrean sinkron dan AI simulator dipertahankan. Jangan unggah .env dari laptop. Staging tidak memerlukan Gemini API key.

## 1. Siapkan server dan domain

- Siapkan VPS Ubuntu 24.04 LTS khusus demo, misalnya 2 vCPU, RAM 4 GB dan SSD 30 GB sebagai titik awal. Ukuran ini belum diuji beban.
- Buat DNS A untuk subdomain yang dipilih, misalnya demo.domainkamu.com, ke IPv4 publik VPS. Pasang AAAA hanya jika IPv6 aktif. Pastikan akses TCP 80 dan 443 terbuka, serta SSH hanya dari alamat pengelola. Biarkan port database dan aplikasi internal tertutup.
- Gunakan akun SSH dengan sudo dan autentikasi kunci. Di PowerShell Windows, ganti nama akun serta IP berikut.

```powershell
ssh ubuntu@IP_VPS
```

## 2. Pasang Docker di Ubuntu

Jalankan perintah berikut setelah masuk ke VPS. Untuk mesin yang sudah menggunakan Docker, periksa versi lebih dahulu. Gunakan Docker Compose v2.24.4 atau lebih baru dengan dukungan !reset. Hindari mengganti instalasi Docker yang dipakai aplikasi lain.

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl git openssl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
sudo tee /etc/apt/sources.list.d/docker.sources >/dev/null <<SOURCES
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: $(. /etc/os-release && echo "$VERSION_CODENAME")
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
SOURCES
sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo docker compose version
sudo docker info
```

## 3. Ambil repository privat

Buat kunci khusus pada VPS baru. Jika file villora_deploy sudah ada, gunakan kunci tersebut atau pilih nama baru tanpa menimpanya.

```bash
mkdir -p ~/.ssh
chmod 700 ~/.ssh
ssh-keygen -t ed25519 -f ~/.ssh/villora_deploy -C villora-staging
cat ~/.ssh/villora_deploy.pub
```

Di GitHub, buka Settings → Deploy keys → Add deploy key pada repository Villora. Tempel **hanya isi file .pub** dan biarkan Allow write access kosong. Periksa fingerprint SSH GitHub sebelum menyetujui host baru.

```bash
git clone -c core.sshCommand="ssh -i $HOME/.ssh/villora_deploy -o IdentitiesOnly=yes" git@github.com:Sudanawijaya/villora.git
cd villora
git log -1 --oneline
```

## 4. Inisialisasi dan jalankan

Ganti contoh domain dengan domain yang sudah diarahkan ke VPS. Gunakan kode yang sudah ditinjau sebelum menjalankan skrip dengan sudo. Jalankan init satu kali. Saat diminta, pilih password acak unik untuk akun reviewer, 16–72 karakter ASCII tanpa spasi. Simpan di pengelola kata sandi. Password tidak dicetak. Skrip membuat hash bcrypt, APP_KEY, token internal dan dua password database dalam .env.staging dengan akses terbatas.

```bash
sudo bash scripts/staging.sh init demo.domainkamu.com
sudo bash scripts/staging.sh up
sudo bash scripts/staging.sh status
```

Perintah up memeriksa konfigurasi, membangun image, menunggu layanan dan memuat ulang proxy. Sertifikat domain diterbitkan Caddy saat DNS dan jaringan siap. Jika gagal, periksa DNS dan jalankan perintah berikut di VPS. Log mentah bisa memuat informasi pribadi, jadi sensor sebelum dibagikan.

```bash
sudo bash scripts/staging.sh logs
```

## 5. Verifikasi hasil

- Buka https://demo.domainkamu.com/ di browser privat. Periksa empat pratinjau dengan lebar ponsel dan desktop.
- Buka /demo. Harus muncul permintaan login. Masukkan nama pengguna **reviewer** dan password saat init. Jangan membagikan password di README, URL atau CV.
- Klik Mulai tur. Coba alur [Taman Ubud](14-belajar-m7.md) dan reset. Coba sesi kedua di profil browser terpisah. Tutup jendela privat setelah selesai agar browser tidak menyimpan autentikasi reviewer.
- Pastikan hanya Caddy memublikasikan port. Uji tanpa kredensial dari PowerShell. Hasil berurutan semestinya 200 lalu 401.

```powershell
curl.exe -sS -o NUL -w "%{http_code}" https://demo.domainkamu.com/
curl.exe -sS -o NUL -w "%{http_code}" https://demo.domainkamu.com/demo
```

## 6. Pembaruan dan pemulihan

Di VPS, simpan hash lama dan buat snapshot terenkripsi sebelum perubahan. Untuk snapshot konsisten hentikan layanan dahulu, sertakan volume Compose, .env.staging dan data sertifikat. Simpan di luar VPS dengan akses terbatas dan uji pemulihan pada mesin terpisah. Jangan menghapus volume atau menjalankan init lagi untuk memperbarui aplikasi.

```bash
cd ~/villora
git status --short
git rev-parse HEAD
sudo bash scripts/staging.sh stop
```

Setelah snapshot, lanjutkan bila working tree bersih. Jika pull gagal, hentikan proses pembaruan, baca kesalahannya dan hidupkan kembali versi lama dengan up. Buat tur baru setelah skema berubah.

```bash
git pull --ff-only origin main && sudo bash scripts/staging.sh up
```

Untuk kembali ke kode lama yang kompatibel, ganti HASH_LAMA dengan commit yang disimpan. Perubahan skema tidak dibatalkan otomatis.

```bash
git switch --detach HASH_LAMA && sudo bash scripts/staging.sh up
```

Kembali dengan git switch main ketika versi baru siap. Pantau disk, memori, kegagalan scheduler dan sertifikat. Staging ini belum mencakup backup terjadwal, monitor eksternal, pengujian p95 atau kesiapan transaksi komersial. Gunakan pembatasan trafik pada firewall aplikasi sebelum memperluas akses.

## Referensi

[Docker Ubuntu](https://docs.docker.com/engine/install/ubuntu/) · [Compose merge](https://docs.docker.com/reference/compose-file/merge/) · [Caddy HTTPS](https://caddyserver.com/docs/automatic-https) · [GitHub deploy keys](https://docs.github.com/en/authentication/connecting-to-github-with-ssh/managing-deploy-keys) · [Fingerprint GitHub](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/githubs-ssh-key-fingerprints)
