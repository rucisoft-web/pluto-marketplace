<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { del, get, post, put } from '@/api';
import { confirmBox, errMsg, toast } from '../ui';
import { rp, taxLine, tgl } from '../fmt';
import St from '../components/St.vue';

const d = ref<any>(null);
const tab = ref('lisensi');
const dev = ref<any>(null);
async function load() { d.value = await get('school'); }
onMounted(load);
function cmp(a: string, b: string) { const x = (a || '0').split('.').map(Number), y = (b || '0').split('.').map(Number); return (x[0] - y[0]) || ((x[1] || 0) - (y[1] || 0)); }
function oldFor(min: string) { return (d.value?.devices || []).filter((x: any) => x.status === 'aktif' && cmp(x.player_version, min) < 0); }
async function saveDev() {
  try { dev.value.id ? await put('school/devices/' + dev.value.id, dev.value) : await post('school/devices', dev.value); dev.value = null; toast('Perangkat disimpan.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function delDev(x: any) { if (await confirmBox('Hapus perangkat?', x.name + ' dihapus dari daftar.', 'Hapus', true)) { await del('school/devices/' + x.id); load(); } }
async function need(n: any, status: string) { try { await put('school/needs/' + n.id, { status }); load(); } catch (e) { toast(errMsg(e), 'err'); } }
async function teacher(t: any, body: any) {
  if (body.remove && !(await confirmBox('Keluarkan guru?', t.name + ' tidak lagi memakai lisensi sekolah.', 'Keluarkan', true))) return;
  try { await put('school/teachers/' + t.id, body); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else>
    <h1>{{ d.school.name }}</h1>
    <p class="muted">NPSN {{ d.school.npsn }} · {{ d.school.jenjang }} · {{ d.school.city }}, {{ d.school.province }} · {{ d.school.curriculum }}<span v-if="d.school.verified"> · ✔️ terverifikasi</span></p>
    <div class="notice small">Kode sekolah untuk pendaftaran guru: <b class="mono">{{ d.school.join_code }}</b>. Guru yang mendaftar dengan kode ini dapat memakai lisensi sekolah dan mengusulkan materi.</div>
    <div class="tabs">
      <button v-for="t in [['lisensi', 'Lisensi sekolah (' + d.licenses.length + ')'], ['perangkat', 'Perangkat IFP (' + d.devices.length + ')'], ['guru', 'Guru (' + d.teachers.length + ')'], ['usulan', 'Usulan guru (' + d.needs.filter((n: any) => n.status === 'baru').length + ')'], ['pesanan', 'Pesanan'], ['unduhan', 'Aktivitas unduh']]" :key="t[0]" :class="{ on: tab === t[0] }" @click="tab = t[0]">{{ t[1] }}</button>
    </div>

    <div v-if="tab === 'lisensi'">
      <div v-if="!d.licenses.length" class="empty">Belum ada lisensi sekolah. <router-link to="/katalog">Cari materi</router-link>.</div>
      <table v-else class="tbl"><thead><tr><th>Materi</th><th>Lisensi</th><th>Versi dibeli</th><th>Player minimal</th><th>Unduhan</th><th>Sejak</th></tr></thead>
        <tbody><tr v-for="l in d.licenses" :key="l.code"><td><router-link :to="'/materi/' + l.product.slug">{{ l.product.title }}</router-link><div class="small muted">{{ taxLine(l.product) }}</div></td>
          <td><St :s="l.status" /> {{ l.license }}<div class="small muted">≤ {{ l.device_limit || '∞' }} perangkat</div></td><td>v{{ l.version }} → v{{ l.product.version }}</td>
          <td>{{ l.min_player_version }}<div v-if="oldFor(l.min_player_version).length" class="small" style="color:#9B2121">⚠️ {{ oldFor(l.min_player_version).length }} IFP perlu update Player</div></td><td>{{ l.downloads }}</td><td class="small">{{ tgl(l.starts_at) }}</td></tr></tbody></table>
    </div>

    <div v-if="tab === 'perangkat'">
      <p class="hint">Catat IFP sekolah agar Marketplace dapat memperingatkan materi yang membutuhkan Pluto Player lebih baru (versi terbaru: {{ d.latest_player_version }}).</p>
      <table class="tbl"><thead><tr><th>Nama</th><th>Merek</th><th>Sistem</th><th>Player</th><th>Lokasi</th><th>Status</th><th></th></tr></thead>
        <tbody><tr v-for="x in d.devices" :key="x.id"><td>{{ x.name }}</td><td>{{ x.brand }}</td><td>{{ x.os }}</td>
          <td>{{ x.player_version }} <span v-if="cmp(x.player_version, d.latest_player_version) < 0" class="pill warn">perlu update</span></td><td>{{ x.location }}</td><td><St :s="x.status" /></td>
          <td class="nowrap"><button class="btn xs" @click="dev = { ...x }">Ubah</button> <button class="btn xs danger" @click="delDev(x)">Hapus</button></td></tr></tbody></table>
      <button class="btn primary gap-top" @click="dev = { name: '', brand: '', os: 'Android', player_version: d.latest_player_version, location: '', status: 'aktif' }">＋ Tambah IFP</button>
      <div v-if="dev" class="card form gap-top">
        <div class="grid3">
          <label class="field"><span>Nama</span><input v-model="dev.name" placeholder="IFP Kelas 4A" /></label>
          <label class="field"><span>Merek</span><input v-model="dev.brand" /></label>
          <label class="field"><span>Sistem</span><select v-model="dev.os"><option>Android</option><option>Windows</option><option>Linux</option><option>Lainnya</option></select></label>
          <label class="field"><span>Versi Pluto Player</span><input v-model="dev.player_version" /></label>
          <label class="field"><span>Lokasi</span><input v-model="dev.location" /></label>
          <label class="field"><span>Status</span><select v-model="dev.status"><option value="aktif">Aktif</option><option value="dipindah">Dipindah</option><option value="rusak">Rusak</option></select></label>
        </div>
        <div class="row"><button class="btn primary" @click="saveDev">Simpan</button><button class="btn" @click="dev = null">Batal</button></div>
      </div>
    </div>

    <div v-if="tab === 'guru'">
      <table class="tbl"><thead><tr><th>Nama</th><th>Peran</th><th>Karya tayang</th><th>Terakhir masuk</th><th>Status</th><th></th></tr></thead>
        <tbody><tr v-for="t in d.teachers" :key="t.id" :class="{ dim: t.status !== 'aktif' }"><td>{{ t.name }}<div class="small muted">{{ t.email }}</div></td><td>{{ t.school_role === 'pengelola' ? 'Pengelola' : 'Guru' }}{{ t.role === 'guru' ? ' · kreator' : '' }}</td>
          <td>{{ t.products }}</td><td class="small">{{ tgl(t.last_login_at) }}</td><td><St :s="t.status" /></td>
          <td class="nowrap"><template v-if="t.school_role !== 'pengelola'"><button class="btn xs" @click="teacher(t, { status: t.status === 'aktif' ? 'nonaktif' : 'aktif' })">{{ t.status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }}</button> <button class="btn xs danger" @click="teacher(t, { remove: true })">Keluarkan</button></template></td></tr></tbody></table>
    </div>

    <div v-if="tab === 'usulan'">
      <div v-if="!d.needs.length" class="empty">Belum ada usulan dari guru.</div>
      <div v-for="n in d.needs" :key="n.id" class="list-row">
        <img v-if="n.product.cover" :src="n.product.cover" alt="" style="width:120px;aspect-ratio:16/9;object-fit:cover;border-radius:8px" />
        <div class="grow"><router-link :to="'/materi/' + n.product.slug"><b>{{ n.product.title }}</b></router-link><div class="small muted">{{ taxLine(n.product) }} · {{ n.product.is_free ? 'Gratis' : 'mulai ' + rp(n.product.price_min) }}</div>
          <div class="small">Diusulkan {{ n.by }} · {{ tgl(n.created_at) }}<template v-if="n.note"> — “{{ n.note }}”</template></div></div>
        <St :s="n.status" :t="{ baru: 'Menunggu', dibeli: 'Sudah dibeli', ditolak: 'Tidak disetujui' }[n.status as string]" />
        <template v-if="n.status === 'baru'">
          <router-link v-if="!n.owned" :to="'/materi/' + n.product.slug" class="btn teal sm">Beli lisensi sekolah</router-link>
          <button v-else class="btn sm" @click="need(n, 'dibeli')">Tandai sudah dibeli</button>
          <button class="btn sm" @click="need(n, 'ditolak')">Tolak</button>
        </template>
      </div>
    </div>

    <div v-if="tab === 'pesanan'">
      <table class="tbl"><thead><tr><th>Kode</th><th>Total</th><th>Status</th><th>Dibayar</th><th></th></tr></thead>
        <tbody><tr v-for="o in d.orders" :key="o.code"><td class="mono">{{ o.code }}</td><td>{{ rp(o.total) }}</td><td><St :s="o.status" /></td><td class="small">{{ tgl(o.paid_at || o.created_at, true) }}</td><td><router-link :to="'/akun/pesanan/' + o.code" class="btn xs">Bukti</router-link></td></tr></tbody></table>
    </div>

    <div v-if="tab === 'unduhan'">
      <table class="tbl"><thead><tr><th>Waktu</th><th>Guru</th><th>Materi</th><th>Jenis</th><th>Hasil</th></tr></thead>
        <tbody><tr v-for="(x, i) in d.downloads" :key="i"><td class="small">{{ tgl(x.at, true) }}</td><td>{{ x.user }}</td><td>{{ x.product }}</td><td>{{ x.kind }}</td><td><St :s="x.result" /><div v-if="x.reason" class="small muted">{{ x.reason }}</div></td></tr></tbody></table>
    </div>
  </div>
</template>
