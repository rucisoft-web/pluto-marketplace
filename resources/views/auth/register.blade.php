@extends('layouts.site')
@section('title', 'Daftar')
@section('body_class', 'auth')
@section('content')
<main class="auth-wrap">
  <form method="post" action="/daftar" class="auth-card">
    @csrf
    <h1>Daftar di Pluto Marketplace</h1>
    <p class="acro-sm">PLUTO · <b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline</p>
    @if ($errors->any())<div class="notice err">{{ $errors->first() }}</div>@endif
    <div class="kind-pick">
      <label><input type="radio" name="kind" value="guru" {{ old('kind', 'guru') === 'guru' ? 'checked' : '' }}> <span><b>🎨 Guru kreator</b><small>Menerbitkan Pluto Media, juga bisa membeli</small></span></label>
      <label><input type="radio" name="kind" value="pembeli" {{ old('kind') === 'pembeli' ? 'checked' : '' }}> <span><b>🛒 Pembeli</b><small>Mencari, membeli, dan mengunduh materi</small></span></label>
    </div>
    <label>Nama lengkap<input name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name"></label>
    <label>Email<input type="email" name="email" value="{{ old('email') }}" required autocomplete="email"></label>
    <div class="two">
      <label>Kata sandi (min. 8)<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <label>Ulangi kata sandi<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password"></label>
    </div>
    <label>Kode sekolah (opsional)<input name="join_code" value="{{ old('join_code') }}" maxlength="16" style="text-transform:uppercase;letter-spacing:2px" placeholder="Contoh: HARAPAN1"></label>
    <p class="muted small">Isi kode sekolah bila Anda guru di sekolah yang sudah terdaftar, agar dapat memakai lisensi sekolah dan mengusulkan materi ke pengelola sekolah.</p>
    <button class="btn primary block">Daftar</button>
    <p class="muted small">Sudah punya akun? <a href="/masuk">Masuk</a></p>
  </form>
</main>
@endsection
