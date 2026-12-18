<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { errMsg, toast } from '../ui';
import { tgl } from '../fmt';
import St from '../components/St.vue';
const rows = ref<any[]>([]);
const schools = ref<any[]>([]);
const q = ref('');
const role = ref('');
const f = ref<any>(null);
async function load() { rows.value = await get('admin/users?' + new URLSearchParams({ q: q.value, role: role.value })); }
onMounted(async () => { load(); schools.value = await get('admin/schools'); });
async function save() {
  try { f.value.id ? await put('admin/users/' + f.value.id, f.value) : await post('admin/users', f.value); toast('Pengguna disimpan.'); f.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function verify(u: any, verification: string) { try { await put('admin/creators/' + u.id + '/verify', { verification }); toast('Status verifikasi diperbarui.'); load(); } catch (e) { toast(errMsg(e), 'err'); } }
</script>
<template>
  <div>
    <div class="row between wrap"><h1>Pengguna & kreator</h1><button class="btn primary" @click="f = { name: '', email: '', role: 'pembeli', status: 'aktif', school_id: null, school_role: null, password: '' }">＋ Pengguna</button></div>
    <div class="row wrap"><input v-model="q" class="search" placeholder="Cari nama/email" @keyup.enter="load" />
      <select v-model="role" style="width:auto" @change="load"><option value="">Semua peran</option><option value="admin">Admin</option><option value="kurator">Kurator</option><option value="guru">Guru/kreator</option><option value="sekolah">Pengelola sekolah</option><option value="pembeli">Pembeli</option></select>
      <button class="btn" @click="load">Cari</button></div>
    <div v-if="f" class="card form gap-top">
      <div class="grid3">
        <label class="field"><span>Nama</span><input v-model="f.name" /></label>
        <label class="field"><span>Email</span><input v-model="f.email" /></label>
        <label class="field"><span>Peran</span><select v-model="f.role"><option value="admin">Admin</option><option value="kurator">Kurator</option><option value="guru">Guru/kreator</option><option value="pembeli">Pembeli</option></select></label>
        <label class="field"><span>Sekolah</span><select v-model="f.school_id"><option :value="null">-</option><option v-for="s in schools" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
        <label class="field"><span>Peran di sekolah</span><select v-model="f.school_role"><option :value="null">-</option><option value="pengelola">Pengelola (pembeli sekolah)</option><option value="guru">Guru</option></select></label>
        <label class="field"><span>Status</span><select v-model="f.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
        <label class="field"><span>Kata sandi {{ f.id ? '(kosongkan bila tetap)' : '' }}</span><input v-model="f.password" type="password" autocomplete="new-password" /></label>
      </div>
      <div class="row"><button class="btn primary" @click="save">Simpan</button><button class="btn" @click="f = null">Batal</button></div>
    </div>
    <table class="tbl gap-top"><thead><tr><th>Nama</th><th>Peran</th><th>Sekolah</th><th>Kreator</th><th>Terakhir masuk</th><th></th></tr></thead>
      <tbody><tr v-for="u in rows" :key="u.id" :class="{ dim: u.status !== 'aktif' }">
        <td>{{ u.name }}<div class="small muted">{{ u.email }}</div></td><td>{{ u.role_label }}</td><td class="small">{{ u.school || '-' }}</td>
        <td class="small"><template v-if="u.creator"><St :s="u.creator.verification" /><div>{{ u.creator.bank || 'rekening belum diisi' }} {{ u.creator.account }}</div>
          <span v-if="u.creator.verification === 'menunggu'"><button class="btn xs teal" @click="verify(u, 'terverifikasi')">Verifikasi</button> <button class="btn xs" @click="verify(u, 'ditolak')">Tolak</button></span></template></td>
        <td class="small">{{ tgl(u.last_login_at) }}</td>
        <td><button class="btn xs" @click="f = { ...u, password: '' }">Ubah</button></td></tr></tbody></table>
  </div>
</template>
