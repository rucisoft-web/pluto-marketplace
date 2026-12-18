<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get } from '@/api';
import { since, tgl } from '../fmt';
import St from '../components/St.vue';
const router = useRouter();
const d = ref<any>(null);
onMounted(async () => { d.value = await get('curation'); });
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else>
    <h1>Antrean kurasi</h1>
    <div class="stat-row">
      <div class="stat"><b>{{ d.counts.kurasi }}</b><span>menunggu kurasi</span></div>
      <router-link to="/akun/aduan" class="stat link-card"><b>{{ d.counts.cases_open }}</b><span>aduan terbuka</span></router-link>
      <div class="stat"><b>{{ d.counts.live }}</b><span>tayang</span></div>
      <div class="stat"><b>{{ d.counts.suspended }}</b><span>ditangguhkan/ditarik</span></div>
    </div>
    <div v-if="!d.pending.length" class="empty">Tidak ada karya yang menunggu kurasi. 🎉</div>
    <table v-else class="tbl">
      <thead><tr><th>Karya</th><th>Guru</th><th>Klasifikasi</th><th>Isi</th><th>Validasi</th><th>Menunggu</th></tr></thead>
      <tbody>
        <tr v-for="r in d.pending" :key="r.id" style="cursor:pointer" @click="router.push('/akun/kurasi/' + r.id)">
          <td><b>{{ r.title }}</b> <span class="pill">v{{ r.label }}</span><span v-if="r.is_update" class="pill info">pembaruan</span><div class="small muted">{{ r.source === 'studio' ? 'dari Pluto Studio' : 'unggah manual' }}</div></td>
          <td>{{ r.creator }}<div class="small muted">{{ r.school || 'Mandiri' }}</div></td>
          <td class="small">{{ r.level }} · {{ r.grade }} · {{ r.subject }}</td>
          <td class="small">{{ r.page_count }} hlm · {{ r.activity_count }} aktivitas</td>
          <td><span v-if="r.warnings" class="pill warn">{{ r.warnings }} peringatan</span><span v-else class="pill ok">bersih</span></td>
          <td class="small" :style="{ color: r.waiting_hours > 72 ? '#9B2121' : '' }">{{ since(r.submitted_at) }}</td>
        </tr>
      </tbody>
    </table>
    <h2>Keputusan terakhir</h2>
    <table class="tbl">
      <thead><tr><th>Karya</th><th>Keputusan</th><th>Oleh</th><th>Catatan</th><th>Waktu</th></tr></thead>
      <tbody>
        <tr v-for="r in d.recent" :key="r.id + r.review_at" style="cursor:pointer" @click="router.push('/akun/kurasi/' + r.id)">
          <td>{{ r.title }} <span class="pill">v{{ r.label }}</span><div class="small muted">{{ r.creator }}</div></td>
          <td><St :s="{ setujui: 'disetujui', revisi: 'revisi', tolak: 'ditolak', validasi_gagal: 'validasi_gagal' }[r.decision as string] || r.decision" :t="r.decision_label" /></td>
          <td class="small">{{ r.actor }}</td><td class="small">{{ (r.reason || '').slice(0, 120) }}</td><td class="small">{{ tgl(r.review_at, true) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
