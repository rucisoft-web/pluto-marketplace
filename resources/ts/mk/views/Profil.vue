<script setup lang="ts">
import { ref } from 'vue';
import { put } from '@/api';
import { session } from '../session';
import { errMsg, toast } from '../ui';
const u = session.me!.user!;
const f = ref({ name: u.name, phone: u.phone || '', current_password: '', password: '', password_confirmation: '' });
async function save() {
  try { const r = await put('me', f.value); session.me!.user = r.user; toast('Profil disimpan.'); f.value.current_password = f.value.password = f.value.password_confirmation = ''; }
  catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div class="card form">
    <h1>Profil akun</h1>
    <dl class="kv"><dt>Email</dt><dd>{{ u.email }}</dd><dt>Peran</dt><dd>{{ u.role_label }}</dd><dt>Sekolah</dt><dd>{{ u.school?.name || '-' }}<template v-if="u.school_role"> ({{ u.school_role }})</template></dd></dl>
    <div class="grid2 gap-top">
      <label class="field"><span>Nama</span><input v-model="f.name" /></label>
      <label class="field"><span>Nomor telepon</span><input v-model="f.phone" /></label>
    </div>
    <h3>Ganti kata sandi</h3>
    <div class="grid3">
      <label class="field"><span>Kata sandi lama</span><input v-model="f.current_password" type="password" autocomplete="current-password" /></label>
      <label class="field"><span>Kata sandi baru</span><input v-model="f.password" type="password" autocomplete="new-password" /></label>
      <label class="field"><span>Ulangi</span><input v-model="f.password_confirmation" type="password" autocomplete="new-password" /></label>
    </div>
    <button class="btn primary" @click="save">Simpan</button>
  </div>
</template>
