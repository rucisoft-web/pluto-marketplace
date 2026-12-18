<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { errMsg, toast } from '../ui';
const rows = ref<any[]>([]);
const f = ref<any>(null);
async function load() { rows.value = await get('admin/schools'); }
onMounted(load);
async function save() { try { f.value.id ? await put('admin/schools/' + f.value.id, f.value) : await post('admin/schools', f.value); toast('Sekolah disimpan.'); f.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); } }
</script>
<template>
  <div>
    <div class="row between"><h1>Sekolah</h1><button class="btn primary" @click="f = { name: '', npsn: '', jenjang: 'SD', city: '', province: '', verified: false, status: 'aktif' }">＋ Sekolah</button></div>
    <div v-if="f" class="card form">
      <div class="grid3">
        <label class="field"><span>Nama</span><input v-model="f.name" /></label><label class="field"><span>NPSN</span><input v-model="f.npsn" /></label>
        <label class="field"><span>Jenjang</span><select v-model="f.jenjang"><option>SD</option><option>SMP</option><option>SMA</option><option>SMK</option></select></label>
        <label class="field"><span>Kota/kabupaten</span><input v-model="f.city" /></label><label class="field"><span>Provinsi</span><input v-model="f.province" /></label>
        <label class="field"><span>Status</span><select v-model="f.status"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></label>
      </div>
      <label class="inline"><input v-model="f.verified" type="checkbox" /> Terverifikasi</label>
      <div class="row gap-top"><button class="btn primary" @click="save">Simpan</button><button class="btn" @click="f = null">Batal</button></div>
    </div>
    <table class="tbl"><thead><tr><th>Sekolah</th><th>Jenjang</th><th>Kota</th><th>Kode gabung</th><th>Anggota</th><th>IFP</th><th>Lisensi</th><th></th></tr></thead>
      <tbody><tr v-for="s in rows" :key="s.id"><td>{{ s.name }}<div class="small muted">NPSN {{ s.npsn }} {{ s.verified ? '· ✔️' : '' }}</div></td><td>{{ s.jenjang }}</td><td class="small">{{ s.city }}</td><td class="mono">{{ s.join_code }}</td>
        <td>{{ s.members_count }}</td><td>{{ s.devices_count }}</td><td>{{ s.entitlements_count }}</td><td><button class="btn xs" @click="f = { ...s }">Ubah</button></td></tr></tbody></table>
  </div>
</template>
