<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
const route = useRoute();
const zoom = ref<string | null>(null);
type Step = { t: string; p: string; img?: string; cap?: string; tips?: string[] };
type Sec = { id: string; title: string; who: string; intro: string; steps: Step[] };
const S: Sec[] = [
  { id: 'mengenal', title: 'Mengenal Pluto Marketplace', who: 'Semua', intro: 'PLUTO adalah singkatan dari Perangkat LUnak Tutorial Online. Pluto Marketplace adalah tempat guru menerbitkan Pluto Media (berkas .pluto) yang dibuat di Pluto Studio, dan tempat sekolah serta guru mencari, mencoba, membeli lisensi, lalu mengunduh materi untuk diputar offline di Pluto Player pada IFP.',
    steps: [
      { t: 'Halaman depan', p: 'Halaman depan menampilkan jenjang SD, SMP, SMA, SMK beserta jumlah materi, materi pilihan sekolah, dan cara kerja dari Studio sampai kelas.', img: 'landing', cap: 'Halaman depan Pluto Marketplace' },
      { t: 'Alur sebuah materi', p: 'Draf → Diajukan → Validasi otomatis → Dalam kurasi → (Revisi / Ditolak / Disetujui) → Tayang. Setelah tayang materi dapat Ditangguhkan, Ditarik, atau Diarsipkan. Setiap versi yang diajukan terkunci; perbaikan dibuat sebagai versi baru.' },
    ] },
  { id: 'masuk', title: 'Masuk dan akun demo', who: 'Semua', intro: 'Gunakan panel “Coba sebagai…” di halaman Masuk untuk mencoba setiap peran tanpa mengetik.',
    steps: [
      { t: 'Pilih peran, lalu akun', p: 'Klik peran (Admin, Kurator, Guru/kreator, Pembeli sekolah, Pembeli individu), lalu klik salah satu akun. Email dan kata sandi terisi otomatis; tekan “Masuk sebagai …”.', img: 'login', cap: 'Panel akun demo di halaman Masuk', tips: ['Semua akun contoh memakai kata sandi PlutoDemo2026.', 'Siti Rahmawati (SDN Harapan Bangsa) tampil di dua peran: guru kreator dan pembeli sekolah.'] },
      { t: 'Mendaftar akun baru', p: 'Pilih “Guru kreator” atau “Pembeli”. Bila Anda guru di sekolah yang sudah terdaftar, isi kode sekolah agar dapat memakai lisensi sekolah dan mengusulkan materi.' },
    ] },
  { id: 'katalog', title: 'Mencari materi di katalog', who: 'Pembeli & guru', intro: 'Katalog disusun berjenjang mengikuti Kurikulum Merdeka.',
    steps: [
      { t: 'Saring bertahap', p: 'Pilih jenjang → kelas → mata pelajaran → topik di panel kiri. Untuk SMK, pilih juga program keahlian (konsentrasi di bawahnya ikut tampil). Saring juga berdasarkan harga, jenis interaksi, dan video.', img: 'katalog', cap: 'Katalog dengan filter SD Kelas 4 Matematika' },
      { t: 'Cari dengan kata kunci', p: 'Kotak pencarian di atas mencari judul, deskripsi, topik, nama guru, dan nama mapel. Nama lama mapel (mis. “SBdP”, “PPKn”, “IPA” untuk SD) tetap dikenali sebagai alias.' },
      { t: 'Kartu materi', p: 'Setiap kartu menampilkan sampul, jenjang dan kelas, mapel/topik, nama guru, jumlah aktivitas, jenis interaksi, harga mulai, dan rating.' },
    ] },
  { id: 'coba', title: 'Mencoba materi sebelum membeli', who: 'Pembeli & guru', intro: 'Setiap materi tayang memiliki paket contoh berisi hingga 3 halaman pilihan guru, termasuk aktivitas interaktifnya.',
    steps: [
      { t: 'Halaman detail', p: 'Kotak “Coba materi interaktif” di kiri, harga dan tombol “Beli dan unduh” di kanan, serta keterangan “Hak pakai” sesuai lisensi yang dipilih.', img: 'detail', cap: 'Halaman detail materi' },
      { t: 'Coba di sini atau layar penuh', p: 'Tekan “▶ Coba di sini” untuk memainkan contoh langsung, atau “⛶ Layar penuh” untuk mencobanya seperti di IFP. Label “CONTOH” selalu tampil.', img: 'coba', cap: 'Mode Coba Materi layar penuh', tips: ['Paket lengkap tidak pernah dikirim ke browser sebelum dibeli; server hanya menyiapkan halaman contoh.'] },
    ] },
  { id: 'beli', title: 'Membeli dan membayar', who: 'Pembeli', intro: 'Pilih jenis lisensi, lalu tekan “Beli dan unduh”.',
    steps: [
      { t: 'Pilih lisensi', p: 'Lisensi Sekolah: seluruh IFP di satu sekolah (hingga 40 perangkat), dibeli oleh pengelola sekolah. Lisensi Individu: satu guru hingga 3 perangkat. Materi gratis langsung masuk Pustaka.' },
      { t: 'Bayar', p: 'Versi uji coba memakai gerbang pembayaran simulasi. Tekan “Simulasikan pembayaran berhasil”. Pada produksi halaman ini diganti gerbang pembayaran sungguhan melalui adaptor yang sama.', img: 'bayar', cap: 'Gerbang pembayaran simulasi', tips: ['Tombol “Kirim ulang notifikasi yang sama” menunjukkan bahwa notifikasi ganda tidak membuat pesanan diproses dua kali.'] },
      { t: 'Bukti pembayaran', p: 'Buka Akun → Pesanan → Detail untuk melihat bukti bayar beserta snapshot harga dan ketentuan lisensi saat membeli. Bukti dapat dicetak.' },
    ] },
  { id: 'pustaka', title: 'Pustaka, unduhan, dan memasang di IFP', who: 'Pembeli', intro: 'Semua materi yang Anda miliki, termasuk lewat lisensi sekolah, ada di Akun → Pustaka.',
    steps: [
      { t: 'Unduh .pluto', p: 'Tekan “⬇ Unduh .pluto” pada versi yang diinginkan. Tautan unduhan bersifat sementara (10 menit) dan hanya berlaku untuk akun Anda; setiap unduhan tercatat.', img: 'pustaka', cap: 'Pustaka dengan versi dan tombol unduh' },
      { t: 'Pasang di IFP', p: 'Salin berkas ke flashdisk, buka Pluto Player di browser IFP, pilih “Impor materi”, lalu pilih berkas. Materi berjalan tanpa internet.' },
      { t: 'Berkas lisensi offline', p: 'Tombol “Lisensi” mengunduh berkas .pluto-lisensi bertanda tangan digital (Ed25519) yang dapat diperiksa Player tanpa internet.' },
      { t: 'Pembaruan versi', p: 'Bila guru menerbitkan versi baru, pemilik hak mendapat notifikasi dan versi baru muncul di Pustaka tanpa membeli ulang.' },
    ] },
  { id: 'unggah', title: 'Guru: mengirim karya', who: 'Guru kreator', intro: 'Ada dua cara memasukkan Pluto Media ke Marketplace.',
    steps: [
      { t: 'Kirim dari Pluto Studio', p: 'Buat Token Studio di Akun → Profil kreator & Studio, tempel di Pluto Studio (Profil → Pluto Marketplace), lalu tekan “Kirim ke Marketplace” pada versi yang sudah diekspor. Judul, jenjang, kelas, mapel, tujuan, dan hak aset ikut terbawa.', img: 'token', cap: 'Membuat Token Studio' },
      { t: 'Unggah manual', p: 'Di Akun → Karya saya, seret berkas .pluto ke kotak unggah. Bila media_id sama dengan karya yang sudah ada, berkas menjadi versi baru karya tersebut.', img: 'karya', cap: 'Daftar karya guru' },
      { t: 'Validasi otomatis', p: 'Server memeriksa ZIP, manifest, checksum setiap berkas, ukuran, jenis berkas, path berbahaya, rasio kompresi, konten aktif, status hak aset, dan kecocokan versi Player. Temuan ditampilkan dengan penjelasan.' },
    ] },
  { id: 'lengkapi', title: 'Guru: melengkapi dan mengajukan', who: 'Guru kreator', intro: 'Buka karya, lalu lengkapi setiap tab.',
    steps: [
      { t: 'Info, klasifikasi, gambar', p: 'Isi judul, deskripsi, tujuan pembelajaran, jenjang/kelas/mapel/topik (SMK: program/konsentrasi), klasifikasi tambahan, sampul 16:9, dan tangkapan layar dengan teks alternatif.', img: 'editor', cap: 'Editor karya: tab klasifikasi' },
      { t: 'Harga, hak, pratinjau', p: 'Pilih lisensi dan harga, centang pernyataan hak, isi sumber/atribusi, lalu pilih hingga 3 halaman contoh dan tekan “Coba pratinjau” untuk memeriksanya sendiri.' },
      { t: 'Ajukan', p: 'Tab “Ajukan” menampilkan daftar yang belum lengkap. Bila semua lengkap, tekan “Ajukan ke kurasi”. Versi lalu terkunci dan masuk antrean kurator.' },
      { t: 'Revisi dan versi baru', p: 'Bila kurator meminta revisi, catatan tampil di tab Ringkasan. Perbaiki lalu ajukan ulang. Untuk memperbarui materi yang sudah tayang, tekan “Buat versi baru”; versi lama tetap tayang sampai versi baru disetujui.' },
    ] },
  { id: 'penjualan', title: 'Guru: penjualan dan pencairan', who: 'Guru kreator', intro: 'Akun → Penjualan & saldo.',
    steps: [
      { t: 'Statistik', p: 'Lihat jumlah dilihat, dicoba, diperoleh, refund, dan pendapatan per hari dan per materi.', img: 'penjualan', cap: 'Penjualan, saldo, dan buku besar' },
      { t: 'Saldo dan pencairan', p: 'Pendapatan dikurangi komisi platform dan ditahan beberapa hari sebelum dapat dicairkan. Lengkapi rekening di Profil kreator, tunggu verifikasi admin, lalu ajukan pencairan.' },
    ] },
  { id: 'sekolah', title: 'Pembeli sekolah: lisensi, IFP, dan usulan guru', who: 'Pengelola sekolah', intro: 'Akun → menu sekolah.',
    steps: [
      { t: 'Lisensi sekolah', p: 'Daftar materi berlisensi sekolah, versi, Player minimal, dan jumlah unduhan. Semua guru sekolah dapat mengunduhnya dari Pustaka masing-masing.', img: 'sekolah', cap: 'Kelola sekolah' },
      { t: 'Perangkat IFP', p: 'Catat setiap IFP (merek, sistem, versi Pluto Player). Marketplace memperingatkan bila materi membutuhkan Player lebih baru.' },
      { t: 'Usulan guru', p: 'Guru menekan “Usulkan ke sekolah” di halaman materi. Pengelola melihat usulan, membeli lisensi sekolah, atau menolak; guru mendapat notifikasi.' },
    ] },
  { id: 'kurasi', title: 'Kurator: menilai karya', who: 'Kurator', intro: 'Akun → Antrean kurasi.',
    steps: [
      { t: 'Antrean', p: 'Karya diurutkan dari yang paling lama menunggu, lengkap dengan jumlah peringatan validasi dan penanda pembaruan versi.', img: 'kurasi', cap: 'Antrean kurasi' },
      { t: 'Periksa', p: 'Buka karya, coba pratinjau contoh, dan jalankan paket penuh di lingkungan tinjauan. Perubahan dari versi tayang ditampilkan berdampingan.', img: 'kurasi-detail', cap: 'Halaman keputusan kurasi' },
      { t: 'Putuskan', p: 'Centang daftar periksa (minimal “pratinjau sudah dicoba”), tulis catatan terarah, lalu pilih Setujui & tayangkan, Minta revisi, atau Tolak. Kurator tidak dapat mengkurasi karyanya sendiri.' },
      { t: 'Aduan', p: 'Aduan hak cipta, mutu, paket rusak, atau ulasan masuk ke Akun → Aduan & moderasi. Kurator dapat menangguhkan (sembunyikan dari katalog), menarik (hentikan unduhan), atau memulihkan produk dengan alasan yang tercatat.' },
    ] },
  { id: 'admin', title: 'Admin: taksonomi, biaya, transaksi', who: 'Admin', intro: 'Menu Admin di Akun.',
    steps: [
      { t: 'Ringkasan', p: 'Materi tayang, antrean kurasi, nilai transaksi, komisi, pencairan, aduan, dan unduhan.', img: 'admin', cap: 'Ringkasan admin' },
      { t: 'Taksonomi', p: 'Kelola mapel, topik, kelas, alias, dan bidang/program/konsentrasi SMK. Mengganti nama mapel otomatis menyimpan nama lama sebagai alias.' },
      { t: 'Lisensi & biaya', p: 'Atur komisi, biaya, masa tahan saldo, minimal pencairan, dan ketentuan lisensi. Perubahan berlaku untuk pesanan berikutnya; pesanan lama memakai snapshot.' },
      { t: 'Transaksi, pencairan, audit', p: 'Periksa pesanan dan notifikasi gateway (termasuk duplikat), proses refund, transfer pencairan, serta jejak audit dan log unduhan.' },
    ] },
];
const FAQ = [
  ['Apakah materi bisa dipakai tanpa internet?', 'Ya. Setelah berkas .pluto diunduh dan diimpor ke Pluto Player, materi berjalan sepenuhnya offline.'],
  ['Mengapa Marketplace tidak mengubah isi materi?', 'Agar isi yang dikurasi sama persis dengan yang diunduh pembeli. Setiap versi disimpan dengan checksum; perbaikan dilakukan di Pluto Studio dan dikirim sebagai versi baru.'],
  ['Apa beda menangguhkan dan menarik?', 'Ditangguhkan: hilang dari katalog, pembeli lama tetap dapat mengunduh. Ditarik: unduhan dihentikan, misalnya karena pelanggaran hak cipta yang terbukti.'],
  ['Bagaimana jika pembayaran tercatat dua kali?', 'Setiap notifikasi gateway memiliki event_id unik. Notifikasi berulang dicatat sebagai duplikat dan tidak memproses pesanan lagi.'],
];
onMounted(() => { if (route.params.sec) setTimeout(() => document.getElementById(String(route.params.sec))?.scrollIntoView(), 50); });
</script>
<template>
  <div class="guide">
    <nav class="guide-toc">
      <h3>📘 Panduan</h3>
      <a v-for="(s, i) in S" :key="s.id" :href="'#' + s.id">{{ i + 1 }}. {{ s.title }}</a>
      <a href="#faq">Tanya jawab</a>
    </nav>
    <div>
      <div class="card"><h1 style="margin-top:0">Panduan Pluto Marketplace</h1><p class="lead">Panduan bergambar untuk guru, pembeli, pengelola sekolah, kurator, dan admin. <b>PLUTO</b> = <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline.</p></div>
      <section v-for="(s, i) in S" :id="s.id" :key="s.id" class="guide-sec">
        <h2><span class="gnum">{{ i + 1 }}</span>{{ s.title }} <span class="pill">{{ s.who }}</span></h2>
        <p>{{ s.intro }}</p>
        <div v-for="(st, j) in s.steps" :key="j" class="guide-step">
          <span class="gstep-n">{{ j + 1 }}</span>
          <div class="grow">
            <b>{{ st.t }}</b>
            <p>{{ st.p }}</p>
            <ul v-if="st.tips" class="tips"><li v-for="t in st.tips" :key="t">💡 {{ t }}</li></ul>
            <figure v-if="st.img" class="shot" @click="zoom = '/img/panduan/' + st.img + '.png'"><img :src="'/img/panduan/' + st.img + '.png'" :alt="st.cap" loading="lazy" /><figcaption>{{ st.cap }}</figcaption></figure>
          </div>
        </div>
      </section>
      <section id="faq" class="guide-sec">
        <h2><span class="gnum">?</span>Tanya jawab</h2>
        <details v-for="f in FAQ" :key="f[0]" style="margin:8px 0"><summary><b>{{ f[0] }}</b></summary><p>{{ f[1] }}</p></details>
      </section>
    </div>
    <div v-if="zoom" class="modal zoom" @click="zoom = null"><img :src="zoom" alt="" /></div>
  </div>
</template>
