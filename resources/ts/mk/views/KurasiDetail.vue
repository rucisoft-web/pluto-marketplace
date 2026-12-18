<script setup lang="ts">
import { computed, onMounted, ref, shallowRef } from 'vue';
import { useRoute } from 'vue-router';
import { get, post } from '@/api';
import PlayerShell from '@/renderer/PlayerShell.vue';
import { confirmBox, errMsg, toast } from '../ui';
import { rp, size, tgl } from '../fmt';
import St from '../components/St.vue';
import Findings from '../components/Findings.vue';

const route = useRoute();
const d = ref<any>(null);
const play = shallowRef<any>(null);
const busy = ref(false);
const ck = ref<Record<string, boolean>>({});
const reason = ref('');
const mod = ref({ action: 'tangguhkan', reason: '' });
const CHECK = [
  ['pratinjau_diuji', 'Pratinjau contoh sudah dicoba dan berfungsi'],
  ['paket_dijalankan', 'Paket penuh sudah dijalankan di lingkungan tinjauan'],
  ['kurikulum_sesuai', 'Klasifikasi jenjang/kelas/mapel/topik sesuai isi'],
  ['isi_akurat', 'Isi materi akurat dan sesuai tujuan pembelajaran'],
  ['hak_jelas', 'Hak cipta & atribusi aset jelas'],
  ['deskripsi_jujur', 'Deskripsi, gambar, dan harga tidak menyesatkan'],
  ['aksesibilitas', 'Keterbacaan & aksesibilitas memadai untuk IFP'],
];
async function load() { d.value = await get('curation/' + route.params.id); }
onMounted(load);
const v = computed(() => d.value?.version);
async function openPlay(full: boolean) {
  busy.value = true;
  try {
    const data = await get('curation/' + v.value.id + (full ? '/full' : '/preview'));
    play.value = { ...data, full, resolve: (r: string | null | undefined) => (r ? data.assets[r] ?? null : null) };
    ck.value[full ? 'paket_dijalankan' : 'pratinjau_diuji'] = true;
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
async function decide(decision: string) {
  const label: Record<string, string> = { setujui: 'Setujui & tayangkan', revisi: 'Minta revisi', tolak: 'Tolak' };
  if (!(await confirmBox(label[decision] + '?', decision === 'setujui' ? 'Versi ini langsung tayang di katalog dan pembeli lama mendapat pembaruan sesuai lisensi.' : 'Catatan Anda dikirim ke guru.', label[decision], decision === 'tolak'))) return;
  busy.value = true;
  try { await post('reviews/' + v.value.id + '/decision', { decision, reason: reason.value, checklist: ck.value }); toast('Keputusan tersimpan.'); reason.value = ''; await load(); }
  catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
async function moderate() {
  try { await post('products/' + d.value.product.id + '/moderate', mod.value); toast('Status produk diperbarui.'); mod.value.reason = ''; await load(); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else>
    <router-link to="/akun/kurasi" class="back">← Antrean kurasi</router-link>
    <div class="proj-head">
      <div>
        <h1 style="margin:0">{{ v.title }} <span class="pill">v{{ v.label }}</span></h1>
        <div class="small muted">{{ v.level?.code }} · {{ v.grade?.name }} · {{ v.subject?.name }}<template v-if="v.topic"> / {{ v.topic.name }}</template><template v-if="v.vocational"> · {{ v.vocational.name }}</template></div>
        <div class="row small" style="margin-top:6px">Versi: <St :s="v.status" :t="v.status_label" /> Produk: <St :s="d.product.status" :t="d.product.status_label" /><span v-if="d.product.published_version">· tayang v{{ d.product.published_version }}</span></div>
      </div>
      <div class="row wrap">
        <button class="btn" :disabled="busy" @click="openPlay(false)">▶ Coba pratinjau</button>
        <button class="btn primary" :disabled="busy" @click="openPlay(true)">🧪 Jalankan paket penuh</button>
      </div>
    </div>

    <div class="grid2 gap-top" style="align-items:start">
      <div>
        <div class="card">
          <h3 style="margin-top:0">Guru</h3>
          <dl class="kv"><dt>Nama</dt><dd>{{ d.creator.name }} · {{ d.creator.email }}</dd><dt>Sekolah</dt><dd>{{ d.creator.school || d.creator.affiliation || '-' }}</dd>
            <dt>Verifikasi</dt><dd><St :s="d.creator.verification || 'belum'" /></dd><dt>Karya tayang lain</dt><dd>{{ d.creator.other_products }}</dd></dl>
        </div>
        <div class="card"><h3 style="margin-top:0">Validasi otomatis</h3><Findings :v="v.validation" /></div>
        <div v-if="d.diff.length" class="card">
          <h3 style="margin-top:0">Perubahan dari versi tayang</h3>
          <table class="tbl"><thead><tr><th>Bidang</th><th>Lama</th><th>Baru</th></tr></thead><tbody><tr v-for="x in d.diff" :key="x.field"><td>{{ x.field }}</td><td class="small">{{ x.old }}</td><td class="small">{{ x.new }}</td></tr></tbody></table>
          <p v-if="v.changelog" class="small"><b>Catatan perubahan:</b> {{ v.changelog }}</p>
        </div>
        <div class="card">
          <h3 style="margin-top:0">Info katalog</h3>
          <p><b>{{ v.short_description }}</b></p>
          <p class="small" style="white-space:pre-line">{{ v.description }}</p>
          <b class="small">Tujuan</b><ol class="small"><li v-for="(o, i) in v.objectives" :key="i">{{ typeof o === 'string' ? o : o.text }}</li></ol>
          <dl class="kv small">
            <dt>Harga</dt><dd>{{ v.prices.map((x: any) => x.license.name + ' ' + (x.amount ? rp(x.amount) : 'gratis')).join(' · ') }}</dd>
            <dt>Paket</dt><dd>{{ size(v.package?.size) }} · {{ v.page_count }} hlm · {{ v.activity_count }} aktivitas · {{ v.video_count }} video · Player ≥ {{ v.min_player_version }}</dd>
            <dt>Hak</dt><dd>{{ v.rights_declared ? '✅ dinyatakan' : '❌ belum' }} · {{ v.rights_note }}</dd>
            <dt>Sumber</dt><dd>{{ (v.sources || []).map((s: any) => typeof s === 'string' ? s : s.title || s.name).join('; ') || '-' }}</dd>
            <dt>Halaman contoh</dt><dd>{{ (v.preview_pages || []).join(', ') }} <St v-if="v.preview" :s="v.preview.status" /></dd>
          </dl>
          <div class="gallery gap-top"><img v-for="im in v.images" :key="im.id" :src="im.url" :alt="im.alt_text" /></div>
        </div>
      </div>
      <div>
        <div v-if="v.status === 'kurasi'" class="card" style="border-color:var(--teal)">
          <h3 style="margin-top:0">Keputusan kurasi</h3>
          <div class="check-list"><label v-for="c in CHECK" :key="c[0]"><input v-model="ck[c[0]]" type="checkbox" /> <span>{{ c[1] }}</span></label></div>
          <label class="field gap-top"><span>Catatan untuk guru (wajib untuk revisi/tolak)</span><textarea v-model="reason" rows="4" placeholder="Tuliskan perbaikan yang terarah, mis. halaman 4: kunci jawaban soal 3 keliru." /></label>
          <div class="row wrap">
            <button class="btn teal" :disabled="busy" @click="decide('setujui')">✅ Setujui & tayangkan</button>
            <button class="btn warn" :disabled="busy" @click="decide('revisi')">✏️ Minta revisi</button>
            <button class="btn danger" :disabled="busy" @click="decide('tolak')">Tolak</button>
          </div>
        </div>
        <div class="card">
          <h3 style="margin-top:0">Isi paket ({{ v.page_count }} halaman)</h3>
          <div class="page-list"><div v-for="(pg, i) in v.page_index" :key="pg.id"><span class="no">{{ Number(i) + 1 }}</span><span class="grow">{{ pg.title }}<span v-if="pg.activities?.length" class="muted small"> · {{ pg.activities.join(', ') }}</span></span><span v-if="(v.preview_pages || []).includes(pg.id)" class="pill ok">contoh</span></div></div>
        </div>
        <div v-if="['tayang', 'ditangguhkan', 'ditarik'].includes(d.product.status)" class="card">
          <h3 style="margin-top:0">Tindakan pasca tayang</h3>
          <div class="row"><select v-model="mod.action" style="width:auto"><option value="tangguhkan">Tangguhkan</option><option value="tarik">Tarik (hentikan unduhan)</option><option value="pulihkan">Pulihkan</option></select></div>
          <textarea v-model="mod.reason" rows="2" placeholder="Alasan (dikirim ke guru & tercatat)" style="margin-top:6px" />
          <button class="btn sm gap-top" @click="moderate">Terapkan</button>
        </div>
        <div class="card">
          <h3 style="margin-top:0">Riwayat keputusan produk</h3>
          <div v-for="r in d.history" :key="r.id" class="version"><div class="grow"><b>{{ r.decision_label }}</b> <span class="pill">v{{ r.version_label }}</span> <span class="small muted">{{ r.actor }} · {{ tgl(r.created_at, true) }}</span><div v-if="r.reason" class="small">{{ r.reason }}</div></div></div>
          <template v-if="d.cases.length"><h3>Aduan terkait</h3><div v-for="c in d.cases" :key="c.id" class="row small"><router-link :to="'/akun/aduan/' + c.id">{{ c.code }}</router-link> {{ c.kind }} <St :s="c.status" /></div></template>
        </div>
      </div>
    </div>
    <div v-if="play" class="preview-overlay">
      <div class="vp-bar"><button class="btn ghost-light sm" @click="play = null">← Tutup</button><b>{{ play.title }}</b><span class="badge" :style="play.full ? 'background:#D64545;color:#fff' : 'background:#FDB913;color:#0A3F7A'">{{ play.full ? 'LINGKUNGAN TINJAUAN · PAKET PENUH' : 'PRATINJAU CONTOH' }}</span></div>
      <PlayerShell :title="play.title" :pages="play.pages" :resolve="play.resolve" closable @close="play = null" />
    </div>
  </div>
</template>
