<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get, upload } from '@/api';
import { errMsg, toast } from '../ui';
import { rp, taxLine, tgl } from '../fmt';
import { session } from '../session';
import St from '../components/St.vue';

const router = useRouter();
const rows = ref<any[] | null>(null);
const pct = ref<number | null>(null);
const over = ref(false);
const input = ref<HTMLInputElement | null>(null);
async function load() { rows.value = await get('creator/products'); }
onMounted(load);
async function send(file?: File) {
  if (!file) return;
  if (!/\.pluto$/i.test(file.name)) { toast('Pilih berkas berakhiran .pluto hasil ekspor Pluto Studio.', 'err'); return; }
  const fd = new FormData(); fd.append('file', file);
  pct.value = 0;
  try {
    const r = await upload('submissions/upload', fd, (p) => (pct.value = p));
    toast(r.version.validation?.passed ? 'Paket diterima dan lolos validasi awal. Lengkapi info katalog.' : 'Paket diterima, tetapi ada temuan validasi yang perlu diperbaiki.', r.version.validation?.passed ? 'ok' : 'info');
    router.push('/akun/karya/' + r.product_id);
  } catch (e) { toast(errMsg(e), 'err'); } finally { pct.value = null; }
}
function onDrop(e: DragEvent) { over.value = false; send(e.dataTransfer?.files?.[0]); }
</script>
<template>
  <div>
    <h1>Karya saya</h1>
    <div class="grid2">
      <div class="drop" :class="{ over }" @click="input?.click()" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="onDrop">
        <div style="font-size:40px">📦</div>
        <b>Unggah berkas .pluto</b>
        <p class="small muted">Seret berkas ke sini atau klik untuk memilih. Bila <i>media_id</i> sama dengan karya yang sudah ada, berkas menjadi versi baru karya tersebut.</p>
        <div v-if="pct !== null" class="progress"><i :style="{ width: pct + '%' }" /></div>
        <input ref="input" type="file" accept=".pluto" hidden @change="send(($event.target as HTMLInputElement).files?.[0])" />
      </div>
      <div class="card" style="margin:0">
        <b>🚀 Lebih cepat: kirim dari Pluto Studio</b>
        <p class="small">Di Pluto Studio, buka proyek → versi yang sudah diekspor → <b>Kirim ke Marketplace</b>. Metadata kurikulum, tujuan, dan hak aset ikut terbawa.</p>
        <p class="small">Perlu <b>Token Studio</b> dari <router-link to="/akun/profil-kreator">Profil kreator</router-link>.</p>
        <a :href="session.me?.settings.studio_url" target="_blank" rel="noopener" class="btn sm">Buka Pluto Studio ↗</a>
      </div>
    </div>
    <h2>Daftar karya ({{ rows?.length ?? '…' }})</h2>
    <div v-if="rows && !rows.length" class="empty">Belum ada karya. Unggah berkas .pluto pertama Anda.</div>
    <table v-if="rows?.length" class="tbl">
      <thead><tr><th>Karya</th><th>Status</th><th>Versi kerja</th><th>Harga</th><th>Dilihat / dicoba / diperoleh</th><th>Diubah</th></tr></thead>
      <tbody>
        <tr v-for="p in rows" :key="p.id" style="cursor:pointer" @click="router.push('/akun/karya/' + p.id)">
          <td><b>{{ p.latest?.title || p.title }}</b><div class="small muted">{{ taxLine(p) || 'Klasifikasi belum diisi' }}</div></td>
          <td><St :s="p.status" :t="p.status_label" /></td>
          <td><template v-if="p.latest">v{{ p.latest.label }} <St :s="p.latest.status" :t="p.latest.status_label" /></template></td>
          <td>{{ p.version ? (p.is_free ? 'Gratis' : 'mulai ' + rp(p.price_min)) : '-' }}</td>
          <td class="small">{{ p.views }} / {{ p.previews }} / {{ p.acquisitions }}</td>
          <td class="small">{{ tgl(p.updated_at) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
