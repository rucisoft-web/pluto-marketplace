@extends('layouts.site')
@section('title', 'Materi interaktif IFP dari guru, untuk sekolah')
@php
use App\Models\Product;
use App\Models\EducationLevel;
use App\Services\Present;
$live = fn () => Product::where('status', 'tayang')->whereNotNull('published_version_id')->with(['level', 'grade', 'subject', 'topic', 'vocational', 'creator.creatorProfile', 'published']);
$stats = [
  'materi' => Product::where('status', 'tayang')->count(),
  'guru' => Product::where('status', 'tayang')->distinct('creator_id')->count('creator_id'),
  'sekolah' => \App\Models\School::count(),
  'gratis' => Product::where('status', 'tayang')->where('is_free', true)->count(),
];
$levels = EducationLevel::where('active', true)->orderBy('sort')->get()->map(fn ($l) => ['code' => $l->code, 'name' => $l->name, 'n' => Product::where('status', 'tayang')->where('education_level_id', $l->id)->count()]);
$featured = $live()->orderByDesc('acquisitions')->limit(8)->get()->map(fn ($p) => Present::card($p));
$rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
$colors = ['SD' => '#E2533B', 'SMP' => '#0A6CC2', 'SMA' => '#6B4FBB', 'SMK' => '#0072A8'];
@endphp
@section('content')
<section class="hero">
  <div class="hero-in">
    <div>
      <span class="eyebrow">Ekosistem Pluto Edukasi · SD · SMP · SMA · SMK</span>
      <h1>Materi interaktif IFP <em>karya guru Indonesia</em>, siap dipakai di kelas tanpa internet</h1>
      <p class="acro"><b>PLUTO</b> = <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
      <p>Pluto Marketplace adalah tempat guru menerbitkan Pluto Media dari Pluto Studio, dan tempat sekolah mencari, mencoba, membeli lisensi, lalu mengunduh berkas <b>.pluto</b> untuk diputar di Pluto Player.</p>
      <div class="cta">
        <a href="/katalog" class="btn gold lg">Jelajahi katalog</a>
        <a href="/masuk" class="btn ghost lg">Coba akun demo</a>
      </div>
      <ul class="hero-points">
        <li>✅ Coba materi sebelum membeli</li>
        <li>✅ Dikurasi sebelum tayang</li>
        <li>✅ Lisensi sekolah untuk semua IFP</li>
      </ul>
    </div>
    <div class="hero-art">
      <div class="ifp">
        <div class="ifp-screen">
          <div class="ifp-title">Coba Materi</div>
          <div class="ifp-pie"></div>
          <div class="ifp-chips"><span>½</span><span>¾</span><span>¼</span></div>
          <div class="ifp-btn">Periksa</div>
        </div>
        <div class="ifp-stand"></div>
      </div>
      <div class="flash">🛒 {{ $stats['materi'] }} materi tayang</div>
    </div>
  </div>
</section>

<section class="sec">
  <div class="sec-in">
    <span class="eyebrow dark">Katalog per jenjang</span>
    <h2>Cari dari jenjang, kelas, lalu mata pelajaran</h2>
    <p class="sec-lead">Struktur katalog mengikuti Kurikulum Merdeka: SD (Kelas 1–6), SMP (7–9), SMA (10–12), dan SMK (10–12/13) lengkap dengan bidang, program, dan konsentrasi keahlian.</p>
    <div class="lvl-grid">
      @foreach ($levels as $l)
        <a class="lvl" href="/katalog?jenjang={{ strtolower($l['code']) }}" style="background: {{ $colors[$l['code']] ?? '#0A3F7A' }}">
          <b>{{ $l['code'] }}</b><span>{{ $l['name'] }}</span><small>{{ $l['n'] }} materi</small>
        </a>
      @endforeach
    </div>
    <div class="stat-band">
      <div><b>{{ $stats['materi'] }}</b><span>materi tayang</span></div>
      <div><b>{{ $stats['guru'] }}</b><span>guru kreator</span></div>
      <div><b>{{ $stats['sekolah'] }}</b><span>sekolah terdaftar</span></div>
      <div><b>{{ $stats['gratis'] }}</b><span>materi gratis</span></div>
    </div>
  </div>
</section>

@if ($featured->count())
<section class="sec alt">
  <div class="sec-in">
    <span class="eyebrow dark">Paling banyak dipakai</span>
    <h2>Materi pilihan sekolah</h2>
    <div class="feat-grid">
      @foreach ($featured as $c)
        <a class="feat" href="/materi/{{ $c['slug'] }}">
          <div class="cv" style="background-image:url('{{ $c['cover'] }}')"><span>{{ $c['level']['code'] ?? '' }}</span></div>
          <div class="in">
            <b>{{ $c['title'] }}</b>
            <small>{{ $c['grade']['name'] ?? '' }} · {{ $c['subject']['name'] ?? '' }}</small>
            <small>oleh {{ $c['creator']['name'] }}</small>
            <em class="{{ $c['is_free'] ? 'free' : '' }}">{{ $c['is_free'] ? 'Gratis' : 'Mulai '.$rp($c['price_min']) }}</em>
          </div>
        </a>
      @endforeach
    </div>
    <p style="text-align:center;margin-top:22px"><a href="/katalog" class="btn primary lg">Lihat semua materi</a></p>
  </div>
</section>
@endif

<section class="sec" id="cara">
  <div class="sec-in">
    <span class="eyebrow dark">Cara kerja</span>
    <h2>Dari Pluto Studio ke kelas, lewat Marketplace</h2>
    <div class="flowline">
      <div><span>1</span>Guru menyusun di Pluto Studio</div><i>→</i>
      <div><span>2</span>Kirim ke Marketplace</div><i>→</i>
      <div><span>3</span>Validasi otomatis &amp; kurasi</div><i>→</i>
      <div><span>4</span>Tayang di katalog</div><i>→</i>
      <div><span>5</span>Sekolah coba, beli, unduh</div><i>→</i>
      <div><span>6</span>Diputar offline di Pluto Player</div>
    </div>
    <div class="principle"><b>Prinsip:</b> Marketplace tidak mengubah isi materi. Setiap versi yang diajukan bersifat tetap; perbaikan dibuat sebagai versi baru dan dikurasi ulang. Pembeli lama otomatis mendapat pembaruan sesuai kebijakan lisensi.</div>
  </div>
</section>

<section class="sec alt" id="guru">
  <div class="sec-in">
    <span class="eyebrow dark">Untuk guru kreator</span>
    <h2>Terbitkan materi Anda dan dapatkan penghasilan</h2>
    <div class="sol-grid">
      <div class="sol"><div class="sol-ic">🚀</div><h3>Kirim langsung dari Studio</h3><p>Tombol <b>Kirim ke Marketplace</b> di Pluto Studio mengirim berkas .pluto bersama metadata kurikulumnya. Bisa juga unggah berkas .pluto manual.</p></div>
      <div class="sol"><div class="sol-ic">🔍</div><h3>Validasi otomatis</h3><p>Struktur paket, checksum, jenis berkas, ukuran, path aman, status hak aset, dan versi Player diperiksa sebelum kurator melihat.</p></div>
      <div class="sol"><div class="sol-ic">🎁</div><h3>Pratinjau contoh</h3><p>Pilih sampai 3 halaman contoh yang bisa dicoba calon pembeli. Paket lengkap tidak pernah terbuka sebelum dibeli.</p></div>
      <div class="sol"><div class="sol-ic">💰</div><h3>Penjualan &amp; pencairan</h3><p>Pantau dilihat, dicoba, dibeli, refund, komisi, saldo tertahan, dan ajukan pencairan ke rekening Anda.</p></div>
    </div>
  </div>
</section>

<section class="sec" id="sekolah">
  <div class="sec-in">
    <span class="eyebrow dark">Untuk sekolah &amp; pembeli</span>
    <h2>Lisensi yang jelas, berkas yang bisa dipakai offline</h2>
    <div class="roles">
      <div><b>🔎 Coba dulu</b><span>Mainkan halaman contoh langsung di browser, termasuk aktivitas interaktifnya.</span></div>
      <div><b>🏫 Lisensi sekolah</b><span>Satu kali beli untuk seluruh IFP di satu sekolah (hingga 40 perangkat).</span></div>
      <div><b>👤 Lisensi individu</b><span>Untuk guru perorangan, hingga 3 perangkat.</span></div>
      <div><b>⬇️ Pustaka</b><span>Unduh .pluto dan berkas lisensi offline bertanda tangan kapan saja.</span></div>
      <div><b>📋 Daftar kebutuhan</b><span>Guru mengusulkan materi; pengelola sekolah memutuskan pembelian.</span></div>
      <div><b>🖥️ Data perangkat</b><span>Catat IFP sekolah; Marketplace memperingatkan bila versi Player kurang.</span></div>
    </div>
  </div>
</section>

<section class="cta-band">
  <h2>Siap mencoba?</h2>
  <p>Masuk dengan akun demo: pilih peran admin, kurator, guru, pembeli sekolah, atau pembeli individu. Email dan kata sandi terisi otomatis.</p>
  <div class="cta"><a href="/masuk" class="btn gold lg">Coba sebagai…</a><a href="/panduan" class="btn ghost lg">Baca panduan</a></div>
</section>
@endsection
