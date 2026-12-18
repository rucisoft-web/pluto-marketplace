<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Pluto Marketplace') · Pluto Edukasi</title>
  <meta name="description" content="Pluto Marketplace: tempat guru menerbitkan, dan sekolah menemukan, materi interaktif Pluto Media untuk Interactive Flat Panel (IFP). SD, SMP, SMA, SMK.">
  <link rel="icon" type="image/png" href="/favicon.png">
  @vite('resources/css/site.css')
</head>
<body class="@yield('body_class')">
  <header class="site-top">
    <a href="/" class="brand"><img src="/pluto-icon.svg" alt="" width="34" height="34"><span class="brand-txt">PLUTO MARKETPLACE<small>Perangkat LUnak Tutorial Online</small></span></a>
    <nav>
      <a href="/katalog">Katalog</a>
      <a href="/#cara">Cara kerja</a>
      <a href="/#guru">Untuk guru</a>
      <a href="/#sekolah">Untuk sekolah</a>
      <a href="/panduan">Panduan</a>
      <a href="{{ config('app.pluto_edukasi_url') }}" rel="noopener">Pluto Edukasi ↗</a>
    </nav>
    <div class="spacer"></div>
    @auth
      <a href="/akun" class="btn teal">Akun saya</a>
    @else
      <a href="/masuk" class="btn ghost">Masuk</a>
      <a href="/daftar" class="btn teal">Daftar</a>
    @endauth
  </header>
  @yield('content')
  <footer class="site-foot">
    <div><b><a href="{{ config('app.pluto_edukasi_url') }}" rel="noopener">Pluto Edukasi</a></b> (Perangkat LUnak Tutorial Online) · Pluto Studio · Pluto Media · Pluto Marketplace · Pluto Player</div>
    <div>powered by <a href="https://rucisoft.id" rel="noopener">rucisoft.id</a></div>
  </footer>
</body>
</html>
