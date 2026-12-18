<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { rp } from '../fmt';
import Bars from '../components/Bars.vue';
const d = ref<any>(null);
onMounted(async () => { d.value = await get('admin/overview'); });
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else>
    <h1>Ringkasan marketplace</h1>
    <div class="stat-row">
      <div class="stat"><b>{{ d.counts.products_live }}</b><span>materi tayang</span></div>
      <router-link to="/akun/kurasi" class="stat link-card"><b>{{ d.counts.in_curation }}</b><span>dalam kurasi</span></router-link>
      <div class="stat"><b>{{ d.counts.creators }}</b><span>guru kreator</span></div>
      <div class="stat"><b>{{ d.counts.schools }}</b><span>sekolah</span></div>
      <div class="stat"><b>{{ d.counts.buyers }}</b><span>pembeli</span></div>
    </div>
    <div class="stat-row">
      <div class="stat"><b>{{ d.counts.orders_paid_30 }}</b><span>pesanan lunas 30 hari</span></div>
      <div class="stat"><b>{{ rp(d.counts.revenue_30) }}</b><span>nilai transaksi 30 hari</span></div>
      <div class="stat"><b>{{ rp(d.counts.commission_30) }}</b><span>komisi platform 30 hari</span></div>
      <router-link to="/akun/admin/pencairan" class="stat link-card"><b>{{ d.counts.payouts_pending }}</b><span>pencairan menunggu</span></router-link>
      <router-link to="/akun/aduan" class="stat link-card"><b>{{ d.counts.cases_open }}</b><span>aduan terbuka</span></router-link>
      <router-link to="/akun/admin/pengguna" class="stat link-card"><b>{{ d.counts.creators_pending }}</b><span>kreator menunggu verifikasi</span></router-link>
      <router-link to="/akun/admin/audit" class="stat link-card"><b>{{ d.counts.downloads_30 }} / {{ d.counts.downloads_denied_30 }}</b><span>unduhan berhasil / ditolak</span></router-link>
    </div>
    <div class="card"><b>Nilai transaksi harian (30 hari)</b><Bars :rows="d.series" k="revenue" :fmt="rp" /><b class="small">Jumlah pesanan lunas</b><Bars :rows="d.series" k="orders" /></div>
    <div class="card"><b>Materi tayang per jenjang</b>
      <div class="lvl-cards gap-top"><div v-for="(l, i) in d.by_level" :key="l.code" class="lvl-card" :style="{ background: ['#E2533B', '#0A6CC2', '#6B4FBB', '#0072A8'][Number(i) % 4] }"><b>{{ l.count }}</b><span>{{ l.code }}</span></div></div>
    </div>
  </div>
</template>
