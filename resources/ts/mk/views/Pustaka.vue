<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { errMsg, toast } from '../ui';
import { size, taxLine, tgl } from '../fmt';
import { session } from '../session';
import St from '../components/St.vue';

const rows = ref<any[] | null>(null);
const busy = ref('');
onMounted(async () => { rows.value = await get('me/entitlements'); });
async function download(v: any) {
  busy.value = 'v' + v.id;
  try {
    const r = await get('media/' + v.id + '/download');
    const a = document.createElement('a'); a.href = r.url; a.download = r.filename; document.body.appendChild(a); a.click(); a.remove();
    toast('Unduhan dimulai. Tautan berlaku ' + r.expires_minutes + ' menit.');
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = ''; }
}
function license(v: any) { window.location.href = '/api/media/' + v.id + '/license'; }
</script>
<template>
  <div>
    <h1>Pustaka & unduhan</h1>
    <p class="muted">Semua materi yang Anda miliki, termasuk melalui lisensi sekolah. Unduh berkas <b>.pluto</b>, lalu impor ke <a :href="session.me?.settings.player_url" target="_blank" rel="noopener">Pluto Player</a> di IFP (lewat flashdisk atau langsung).</p>
    <details class="card small"><summary><b>Cara memasang di IFP</b></summary>
      <ol><li>Klik <b>Unduh .pluto</b> pada versi terbaru.</li><li>Salin berkas ke flashdisk, colokkan ke IFP.</li><li>Buka Pluto Player di browser IFP → <b>Impor materi</b> → pilih berkas.</li><li>Opsional: unduh <b>berkas lisensi</b> (.pluto-lisensi) agar Player dapat memeriksa hak pakai secara offline.</li></ol>
    </details>
    <div v-if="!rows" class="muted">Memuat…</div>
    <div v-else-if="!rows.length" class="empty">Belum ada materi. <router-link to="/katalog">Jelajahi katalog</router-link> dan dapatkan materi gratis atau berbayar.</div>
    <div v-for="e in rows || []" :key="e.code" class="card" :class="{ dim: !e.active }">
      <div class="row wrap" style="align-items:flex-start">
        <img v-if="e.product.cover" :src="e.product.cover" alt="" style="width:170px;aspect-ratio:16/9;object-fit:cover;border-radius:10px" />
        <div class="grow">
          <router-link :to="'/materi/' + e.product.slug"><b style="font-size:17px">{{ e.product.title }}</b></router-link>
          <div class="small muted">{{ taxLine(e.product) }} · oleh {{ e.product.creator.name }}</div>
          <div class="row wrap small" style="margin-top:6px">
            <St :s="e.status" :t="e.active ? 'Aktif' : e.status" /><span class="pill">{{ e.license }}</span><span class="pill">{{ e.via }}</span>
            <span v-if="e.device_limit" class="pill">≤ {{ e.device_limit }} perangkat</span><span class="muted">sejak {{ tgl(e.starts_at) }}</span>
            <span v-if="e.last_download" class="muted">· terakhir diunduh {{ tgl(e.last_download) }}</span>
          </div>
          <div v-if="e.revoke_reason" class="notice err small">{{ e.revoke_reason }}</div>
          <div v-if="e.product_status === 'ditangguhkan'" class="notice warn small">Materi sedang ditangguhkan dari katalog; hak unduh Anda tetap berlaku.</div>
          <div v-if="e.product_status === 'ditarik'" class="notice err small">Materi ditarik dari Marketplace sehingga unduhan dihentikan.</div>
        </div>
      </div>
      <table v-if="e.active" class="tbl gap-top">
        <thead><tr><th>Versi</th><th>Terbit</th><th>Ukuran</th><th>Player</th><th>Catatan</th><th></th></tr></thead>
        <tbody>
          <tr v-for="v in e.versions" :key="v.id">
            <td><b>v{{ v.label }}</b> <span v-if="v.latest" class="pill ok">terbaru</span><span v-if="v.label === e.purchased_version" class="pill">dibeli</span></td>
            <td>{{ tgl(v.published_at) }}</td><td>{{ size(v.size) }}</td><td>≥ {{ v.min_player_version }}</td><td class="small">{{ v.changelog || '-' }}</td>
            <td class="nowrap"><button class="btn primary sm" :disabled="busy === 'v' + v.id" @click="download(v)">⬇ Unduh .pluto</button> <button class="btn sm" @click="license(v)">Lisensi</button></td>
          </tr>
        </tbody>
      </table>
      <router-link v-if="e.can_rate" :to="'/materi/' + e.product.slug + '#ulasan'" class="link small">★ Beri ulasan</router-link>
    </div>
  </div>
</template>
