# Pluto Marketplace v1.2

> **Instalasi dari GitHub lewat Terminal cPanel:** lihat [INSTALASI-DARI-GITHUB.md](INSTALASI-DARI-GITHUB.md).

Alat penyusun bahan ajar interaktif untuk IFP (Interactive Flat Panel), bagian dari ekosistem **Pluto Edukasi** (PLUTO = Perangkat LUnak Tutorial Online). Guru menyusun materi multi-layar dengan teks, gambar, audio, video, text-to-speech bahasa Indonesia, dan aktivitas seret-lepas. Materi itu ditinjau sesama guru, lalu diekspor menjadi paket **Pluto Media (.pluto)** yang diputar offline di **Pluto Player**.

- **Instalasi cPanel:** baca [PANDUAN-INSTALASI.md](PANDUAN-INSTALASI.md)
- **Panduan pengguna:** menu *Panduan* di dalam aplikasi (dengan tangkapan layar)

## Teknologi
- Backend: Laravel 13 (PHP 8.3), MySQL/MariaDB
- Frontend: Vue 3 + TypeScript, Vite (sudah dikompilasi di `public/build`)
- AI: Claude API (`claude-opus-5-5`), kunci hanya di `.env` server

## Pengembangan (opsional, tidak perlu di server)
```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed
npm run build        # atau: npm run dev
php artisan serve
```

powered by rucisoft.id

## v1.2: tema dan logo seragam

Tema seragam ekosistem Pluto Edukasi: logo P putih di kotak gradasi biru (#2BB6EE→#0A6CC2) dengan titik emas #FDB913, palet navy #0A3F7A, biru #0A6CC2, biru muda #009DDC, emas #FDB913; berlaku sama di Pluto Edukasi, Studio, Kelas, Marketplace, dan Bimbel.
Favicon, ikon PWA (192/512), dan logo di header memakai berkas `public/pluto-icon.svg` yang sama.
