# Panduan Instalasi Pluto Marketplace di cPanel (pluto-edukasi.com)

**PLUTO** = **P**erangkat **LU**nak **T**utorial **O**nline

Pluto Marketplace adalah tempat guru membagikan atau menjual Pluto Media (.pluto) hasil Pluto Studio, dan tempat guru, sekolah, serta pembeli individu mendapatkannya dengan lisensi yang jelas.

Paket ini sudah siap pakai: folder `vendor/` (PHP) dan `public/build/` (Vue + TypeScript yang sudah dikompilasi) sudah disertakan. **Server tidak perlu Node.js, npm, maupun Composer.**

Contoh di panduan ini memakai alamat `market.pluto-edukasi.com`. Ganti bila Anda memakai alamat lain.

---


> **Baru di v1.1:** setiap halaman kini memuat tautan ke situs induk **Pluto Edukasi** (https://pluto-edukasi.com) di header dan footer. Alamatnya diatur lewat `PLUTO_EDUKASI_URL` di `.env`; bila baris ini tidak ada, otomatis memakai https://pluto-edukasi.com. Setelah mengubahnya, jalankan `php artisan config:cache`. Tidak ada migrasi database untuk perubahan ini.

## 1. Kebutuhan server

| Kebutuhan | Keterangan |
|---|---|
| PHP | **8.3 atau lebih baru** (atur di cPanel › *MultiPHP Manager* / *Select PHP Version*) |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `fileinfo`, `zip`, `curl`, `dom`, `gd`, **`sodium`** (untuk tanda tangan berkas lisensi) |
| Database | MySQL 5.7+ atau MariaDB 10.3+ |
| Akses | Terminal cPanel (atau SSH) |

Cek versi PHP dan ekstensi sodium di Terminal cPanel:

```bash
php -v
php -m | grep -i -E "sodium|zip"
```

Bila yang muncul bukan 8.3, gunakan jalur PHP lengkap, misalnya `/opt/cpanel/ea-php83/root/usr/bin/php`. Ganti `php` di semua perintah di bawah dengan jalur itu. Bila `sodium` tidak muncul, aktifkan di *Select PHP Version › Extensions*.

---

## 2. Buat subdomain

1. cPanel › **Domains** (atau *Subdomains*) › **Create A New Domain**.
2. Domain: `market.pluto-edukasi.com`.
3. **Document Root**: `pluto-marketplace/public` (hapus centang *Share document root* bila ada).
4. Simpan, lalu aktifkan HTTPS di cPanel › **SSL/TLS Status** › *Run AutoSSL*.

> Document root **harus** folder `public`. Folder lain (termasuk `.env` dan `storage`) tidak boleh dapat dibuka dari browser.

---

## 3. Unggah dan ekstrak

1. cPanel › **File Manager** › buka folder home (`/home/AKUNCPANEL`).
2. Unggah `pluto-marketplace-v1.2.zip`.
3. Di **Terminal** cPanel:

```bash
cd ~
unzip -q pluto-marketplace-v1.2.zip
ls pluto-marketplace
```

Hasilnya folder `~/pluto-marketplace` berisi `app`, `public`, `vendor`, dan lainnya.

---

## 4. Buat database

1. cPanel › **MySQL® Database Wizard**.
2. Nama database, misalnya `plutomk` (menjadi `AKUNCPANEL_plutomk`).
3. Buat user database, misalnya `plutomk`, dengan kata sandi kuat. Catat kata sandinya.
4. Beri user itu **ALL PRIVILEGES** pada database tadi.

---

## 5. Atur `.env`

```bash
cd ~/pluto-marketplace
cp .env.example .env
nano .env
```

Ubah minimal baris berikut:

```ini
APP_URL=https://market.pluto-edukasi.com
# Tautan ke situs induk Pluto Edukasi (tampil di header & footer)
PLUTO_EDUKASI_URL=https://pluto-edukasi.com

DB_DATABASE=AKUNCPANEL_plutomk
DB_USERNAME=AKUNCPANEL_plutomk
DB_PASSWORD=kata-sandi-database

# Alamat Pluto Studio & Player
PLUTO_STUDIO_URL=https://studio.pluto-edukasi.com
PLUTO_PLAYER_URL=https://studio.pluto-edukasi.com/player

# Rahasia tanda tangan webhook pembayaran: isi teks acak panjang
PAYMENT_WEBHOOK_SECRET=
```

Simpan dengan `Ctrl+O`, `Enter`, lalu `Ctrl+X`.

Buat kunci aplikasi dan rahasia webhook:

```bash
php artisan key:generate --force
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Salin teks acak yang muncul ke `PAYMENT_WEBHOOK_SECRET=` di `.env`.

> **Pembayaran:** versi ini memakai `PAYMENT_GATEWAY=simulasi`. Pembeli menekan tombol **Simulasikan pembayaran berhasil** dan tidak ada uang yang berpindah. Ini cocok untuk uji coba. Gerbang pembayaran sungguhan (misalnya Midtrans/Xendit) dapat ditambahkan nanti tanpa mengubah data pesanan.

---

## 6. Izin folder

```bash
cd ~/pluto-marketplace
chmod -R 775 storage bootstrap/cache
```

---

## 7. Buat tabel dan data

### Pilihan A: dengan data contoh (dianjurkan untuk uji coba)

```bash
cd ~/pluto-marketplace
php artisan migrate --seed --force
```

Proses ini sekitar 15–30 detik. Data contoh berisi:

- 6 sekolah (SD, SMP, SMA, SMK) dengan banyak guru di tiap sekolah.
- **40 Pluto Media** yang sudah tayang atau dalam proses, termasuk **20 Pluto Media dari data contoh Pluto Studio** (dengan penulis guru yang sama).
- Taksonomi lengkap: jenjang, kelas, mata pelajaran, topik, dan bidang keahlian SMK.
- Pesanan, lisensi sekolah, unduhan, ulasan, aduan, kurasi, revisi, dan pencairan dana.

### Pilihan B: instalasi bersih (tanpa data contoh)

```bash
cd ~/pluto-marketplace
php artisan migrate --force
php artisan db:seed --class=TaxonomySeeder --force
php artisan tinker --execute="App\Models\User::create(['name'=>'Admin Marketplace','email'=>'admin@rucisoft.id','password'=>bcrypt('GANTI-KATA-SANDI'),'role'=>'admin','status'=>'aktif']);"
```

Ganti email dan kata sandi admin sesuai kebutuhan. Setelah itu matikan login demo (langkah 11).

---

## 8. Optimasi produksi

```bash
cd ~/pluto-marketplace
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Jalankan ulang ketiga perintah ini setiap kali `.env` diubah.

---

## 9. Batas ukuran unggahan

Paket .pluto bisa berukuran ratusan MB. Di cPanel › **MultiPHP INI Editor**, pilih domain `market.pluto-edukasi.com` lalu atur:

| Pengaturan | Nilai |
|---|---|
| `upload_max_filesize` | `1024M` |
| `post_max_size` | `1100M` |
| `max_execution_time` | `300` |
| `memory_limit` | `512M` |

Batas di aplikasi diatur dengan `MARKETPLACE_PACKAGE_MAX_MB` di `.env` (bawaan 1024).

---

## 10. Cron (dianjurkan)

cPanel › **Cron Jobs** › tambahkan, setiap menit (`* * * * *`):

```bash
cd ~/pluto-marketplace && php artisan schedule:run >> /dev/null 2>&1
```

Cron ini menandai pesanan yang lewat batas bayar sebagai kedaluwarsa dan menjalankan antrean bila `QUEUE_CONNECTION=database`.

---

## 11. Uji coba

Buka `https://market.pluto-edukasi.com`. Halaman depan menampilkan katalog per jenjang dan materi unggulan.

Di halaman **Masuk** ada panel **Coba sebagai…**: pilih peran, pilih akun, lalu email dan kata sandi terisi otomatis. Tekan **Masuk**.

### Akun contoh (bila memakai Pilihan A)

Semua akun memakai kata sandi **`PlutoDemo2026`**.

| Peran | Email | Yang bisa dicoba |
|---|---|---|
| Admin marketplace | `admin@pluto-demo.id` | Ringkasan, taksonomi, pengguna, sekolah, produk, transaksi, pencairan, lisensi, audit |
| Kurator | `kurator@pluto-demo.id` | Antrean kurasi, uji pratinjau, setujui/revisi/tolak, aduan |
| Kurator 2 | `kurator2@pluto-demo.id` | Sama seperti kurator |
| Guru kreator (SD) | `rina.kartika@sdnharapan.sch.id` | Karya saya (Mengenal Pecahan), penjualan, token Studio |
| Guru kreator (SMK) | `ni.ariani@smkkarya.sch.id` | Karya bidang keahlian SMK |
| Pengelola sekolah | `siti.rahmawati@sdnharapan.sch.id` | Lisensi sekolah, perangkat IFP, usulan guru |
| Pembeli individu | `bayu.firmansyah@pluto-demo.id` | Pustaka, pesanan, unduh, ulasan |
| Pembeli individu | `anisa.rahma@pluto-demo.id` | Pembeli lain |

Guru lain ada di tiap sekolah (format email `nama.depan@domain-sekolah`). Kode bergabung sekolah contoh: `HARAPAN1`, `CENDEKIA`, `TUNASNUS`, `CAHAYA07`, `BINA2026`, `KARYA011`.

### Alur yang dianjurkan untuk dicoba

1. **Pembeli** (Bayu): buka Katalog, pilih materi, tekan **▶ Coba di sini** untuk memutar halaman contoh, lalu **Beli**. Di halaman pembayaran tekan **✅ Simulasikan pembayaran berhasil**. Materi masuk ke **Pustaka** dan dapat diunduh sebagai .pluto beserta berkas lisensinya.
2. **Guru** (Rina): buka **Karya saya**, unggah .pluto (atau kirim dari Studio), lengkapi info katalog, harga, dan gambar, pilih halaman contoh, lalu **Ajukan ke kurasi**.
3. **Kurator**: buka **Kurasi**, uji pratinjau, isi daftar periksa, lalu **Setujui**. Materi langsung tayang.
4. **Admin**: lihat transaksi, komisi, dan pencairan dana guru.

### Matikan login demo setelah uji coba

Di `.env` ubah:

```ini
PLUTO_DEMO_LOGIN=false
```

lalu jalankan `php artisan config:cache`. Ganti juga kata sandi akun contoh yang tetap dipakai, atau mulai ulang dengan Pilihan B.

---

## 12. Menghubungkan Pluto Studio

Dengan sambungan ini, guru menekan **🛒 Kirim ke Marketplace** di Pluto Studio dan berkas .pluto versi yang sudah disetujui langsung masuk sebagai draf di **Karya saya**. Bila materi yang sama sudah ada, kiriman menjadi **versi baru** dari karya tersebut, sehingga pembeli lama otomatis mendapat pembaruan.

1. Perbarui Pluto Studio ke **v1.1** (lihat `PANDUAN-INSTALASI.md` di paket Studio, bagian *Memperbarui* dan *Menghubungkan ke Pluto Marketplace*).
2. Di `.env` Studio isi `PLUTO_MARKETPLACE_URL=https://market.pluto-edukasi.com`, lalu `php artisan config:cache` di folder Studio.
3. Setiap guru, sekali saja:
   - Di Marketplace: **Akun › Profil kreator & Studio › Buat token**, salin token `plmk_…` (token hanya tampil sekali).
   - Di Studio: **Profil › Pluto Marketplace**, tempel token, **Hubungkan**.

Data contoh kedua aplikasi sudah saling cocok. Contohnya, "Mengenal Pecahan" milik Rina Kartika yang dikirim dari Studio akan masuk sebagai versi baru karya yang sama di Marketplace.

---

## 13. Cadangan penting

Simpan cadangan berkala dari:

| Yang dicadangkan | Cara |
|---|---|
| Database | cPanel › **Backup** › *Download a MySQL Database Backup* |
| Paket, gambar, pratinjau | folder `~/pluto-marketplace/storage/app` |
| **Kunci tanda tangan lisensi** | `~/pluto-marketplace/storage/app/private/keys/license-ed25519.key` |
| Konfigurasi | `~/pluto-marketplace/.env` |

> Kunci lisensi dibuat otomatis saat lisensi pertama diterbitkan. Bila kunci ini hilang, berkas lisensi yang sudah diunduh pembeli tidak dapat diverifikasi lagi. Jangan menghapusnya.

---

## 14. Memperbarui instalasi yang sudah ada

Data pengguna, karya, pesanan, dan unggahan tetap aman. Zip tidak berisi `.env` dan isi `storage/`.

```bash
cd ~
unzip -oq pluto-marketplace-vX.Y.zip -d ~/mk-baru
cd ~/pluto-marketplace
php artisan down
cp -a ~/mk-baru/pluto-marketplace/. ~/pluto-marketplace/
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
rm -rf ~/mk-baru
```

### Ke Pluto Marketplace v1.2: tema dan logo seragam

Ikuti langkah pembaruan di atas dengan `pluto-marketplace-v1.2.zip`. Versi ini menyeragamkan tampilan dengan seluruh ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru dengan titik emas, warna navy `#0A3F7A`, biru `#0A6CC2`, biru muda `#009DDC`, dan emas `#FDB913`. Logo di header, favicon, dan ikon aplikasi (192/512 px) memakai berkas `public/pluto-icon.svg` yang sama di kelima aplikasi. Data dan pengaturan tidak berubah.

Setelah memperbarui, jalankan `php artisan view:cache`. Bila browser masih menampilkan logo atau warna lama, muat ulang paksa (Ctrl+F5).


Untuk **mengulang data contoh dari awal** (semua data dihapus):

```bash
cd ~/pluto-marketplace
php artisan migrate:fresh --seed --force
```

---

## Mengatasi masalah

| Gejala | Solusi |
|---|---|
| Error 500 | Lihat `storage/logs/laravel-*.log`. Periksa izin `storage` dan `bootstrap/cache`, lalu jalankan `php artisan config:clear`. |
| Halaman putih atau CSS hilang | Pastikan document root mengarah ke `pluto-marketplace/public` dan folder `public/build` ikut terunggah. |
| "419 Page Expired" saat masuk | `APP_URL` harus sama persis dengan alamat yang dibuka (https). Jalankan `php artisan config:cache`. |
| Unggah paket gagal | Naikkan `upload_max_filesize` dan `post_max_size` (langkah 9). |
| "Call to undefined function sodium_…" | Aktifkan ekstensi `sodium` di *Select PHP Version › Extensions*. |
| Tautan unduh "tidak sah atau kedaluwarsa" | Tautan berlaku 10 menit dan hanya untuk akun yang memintanya. Minta tautan baru dari Pustaka. |
| Studio: "Marketplace tidak dapat dihubungi" | Periksa `PLUTO_MARKETPLACE_URL` di `.env` Studio (https, tanpa garis miring di akhir), lalu `php artisan config:cache`. |
| Studio: "Token tidak dikenali" | Buat token baru di Marketplace (token lama otomatis tidak berlaku), lalu hubungkan ulang di Profil Studio. |
| `php artisan` memakai PHP versi lama | Pakai jalur PHP 8.3 lengkap (lihat langkah 1). |

---

Pluto Marketplace · Ekosistem Pluto Edukasi (Perangkat LUnak Tutorial Online) · powered by rucisoft.id
