<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { del, get, patch, post, put, upload } from '@/api';
import PlayerShell from '@/renderer/PlayerShell.vue';
import { loadTax, session } from '../session';
import { confirmBox, errMsg, toast } from '../ui';
import { rp, size, tgl } from '../fmt';
import St from '../components/St.vue';
import Findings from '../components/Findings.vue';

const route = useRoute();
const router = useRouter();
const d = ref<any>(null);
const tax = ref<any>(null);
const tab = ref('ringkasan');
const f = ref<any>({});
const prices = ref<Record<number, { on: boolean; amount: number }>>({});
const busy = ref(false);
const pct = ref<number | null>(null);
const prev = shallowRef<any>(null);
const img = ref({ kind: 'tangkapan', alt_text: '' });
const imgInput = ref<HTMLInputElement | null>(null);
const pkgInput = ref<HTMLInputElement | null>(null);

const v = computed(() => d.value?.versions?.[0]);
const p = computed(() => d.value?.product);
const ro = computed(() => !v.value?.editable);
const level = computed(() => tax.value?.levels.find((l: any) => l.id === f.value.education_level_id));
const subjects = computed(() => level.value?.subjects || []);
const subject = computed(() => subjects.value.find((s: any) => s.id === f.value.subject_id));
const vocs = computed(() => (tax.value?.vocational || []).filter((x: any) => x.kind !== 'bidang'));

function fill() {
  const x = v.value;
  f.value = {
    title: x.title, short_description: x.short_description, description: x.description, objectives_text: (x.objectives || []).map((o: any) => (typeof o === 'string' ? o : o.text)).join('\n'),
    duration_minutes: x.duration_minutes, language: x.language || 'id', keywords: x.keywords, changelog: x.changelog,
    education_level_id: x.education_level_id, grade_id: x.grade_id, subject_id: x.subject_id, topic_id: x.topic_id, topic_name: '', vocational_field_id: x.vocational_field_id,
    extra: (x.extra_classifications || []).map((e: any) => ({ ...e })),
    rights_declared: !!x.rights_declared, rights_note: x.rights_note, sources_text: (x.sources || []).map((s: any) => (typeof s === 'string' ? s : [s.title || s.name, s.license, s.url].filter(Boolean).join(' — '))).join('\n'), school_role: x.school_role,
    preview_pages: [...(x.preview_pages || [])], preview_note: x.preview_note,
  };
  const pr: Record<number, any> = {};
  for (const l of d.value.licenses) { const cur = x.prices.find((o: any) => o.license.id === l.id); pr[l.id] = { on: !!cur, amount: cur?.amount ?? (l.paid ? 25000 : 0) }; }
  prices.value = pr;
}
async function load() {
  d.value = await get('creator/products/' + route.params.id);
  fill();
}
onMounted(async () => { tax.value = await loadTax(); await load(); });
watch(() => f.value.education_level_id, (n, o) => { if (o !== undefined && n !== o) { f.value.grade_id = null; f.value.subject_id = null; f.value.topic_id = null; } });

async function save(fields: string[]) {
  busy.value = true;
  try {
    const body: any = {};
    for (const k of fields) {
      if (k === 'objectives') body.objectives = String(f.value.objectives_text || '').split('\n').map((s) => s.trim()).filter(Boolean);
      else if (k === 'sources') body.sources = String(f.value.sources_text || '').split('\n').map((s) => s.trim()).filter(Boolean);
      else if (k === 'extra_classifications') body.extra_classifications = f.value.extra.filter((e: any) => e.grade_id || e.subject_id);
      else body[k] = f.value[k];
    }
    const r = await patch('listings/' + v.value.id, body);
    d.value.versions[0] = r.version; fill();
    toast('Tersimpan.');
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
async function savePrices() {
  const list = Object.entries(prices.value).filter(([, x]) => x.on).map(([id, x]) => ({ license_policy_id: Number(id), amount: Number(x.amount) || 0 }));
  try { const r = await put('versions/' + v.value.id + '/prices', { prices: list }); d.value.versions[0] = r.version; fill(); toast('Harga & lisensi disimpan.'); } catch (e) { toast(errMsg(e), 'err'); }
}
async function sendImage(file?: File) {
  if (!file) return;
  if (!img.value.alt_text) { toast('Isi teks alternatif (deskripsi gambar) terlebih dahulu.', 'err'); return; }
  const fd = new FormData(); fd.append('file', file); fd.append('kind', img.value.kind); fd.append('alt_text', img.value.alt_text);
  try { const r = await upload('versions/' + v.value.id + '/images', fd); d.value.versions[0] = r.version; img.value.alt_text = ''; toast('Gambar diunggah.'); } catch (e) { toast(errMsg(e), 'err'); }
}
async function removeImage(id: number) { try { const r = await del('images/' + id); d.value.versions[0] = r.version; } catch (e) { toast(errMsg(e), 'err'); } }
async function replacePkg(file?: File) {
  if (!file) return;
  const fd = new FormData(); fd.append('file', file);
  pct.value = 0;
  try { const r = await upload('versions/' + v.value.id + '/package', fd, (x) => (pct.value = x)); d.value.versions[0] = r.version; fill(); toast(r.version.validation?.passed ? 'Paket diganti dan lolos validasi.' : 'Paket diganti; periksa temuan validasi.', r.version.validation?.passed ? 'ok' : 'info'); }
  catch (e) { toast(errMsg(e), 'err'); } finally { pct.value = null; }
}
async function tryPreview() {
  busy.value = true;
  try {
    if (!ro.value) await save(['preview_pages', 'preview_note']);
    const data = await get('versions/' + v.value.id + '/preview');
    prev.value = { ...data, resolve: (r: string | null | undefined) => (r ? data.assets[r] ?? null : null) };
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
async function submit() {
  if (!(await confirmBox('Ajukan ke kurasi?', 'Versi ' + v.value.label + ' akan dikunci (tidak bisa diubah) dan diperiksa kurator. Perbaikan selanjutnya dibuat sebagai versi baru.', 'Ajukan'))) return;
  busy.value = true;
  try { await post('submissions/' + v.value.id + '/submit'); toast('Diajukan. Kurator akan meninjau; Anda mendapat notifikasi hasilnya.'); await load(); tab.value = 'ringkasan'; }
  catch (e) { toast(errMsg(e), 'err'); await load(); } finally { busy.value = false; }
}
async function newVersion() {
  try { await post('creator/products/' + p.value.id + '/versions'); toast('Versi baru dibuat dari versi terakhir. Unggah paket baru bila isi materi berubah.'); await load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function archive(action: string) {
  if (!(await confirmBox(action === 'pulihkan' ? 'Buka arsip?' : 'Arsipkan karya?', action === 'pulihkan' ? 'Karya kembali tampil sesuai statusnya.' : 'Karya disembunyikan dari katalog. Pembeli lama tetap dapat mengunduh.', action === 'pulihkan' ? 'Buka arsip' : 'Arsipkan', action !== 'pulihkan'))) return;
  try { await post('creator/products/' + p.value.id + '/archive', { action }); await load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function destroy() {
  if (!(await confirmBox('Hapus draf?', 'Draf dan paketnya dihapus permanen.', 'Hapus', true))) return;
  try { await del('creator/products/' + p.value.id); router.push('/akun/karya'); } catch (e) { toast(errMsg(e), 'err'); }
}
function togglePage(id: string) {
  const a = f.value.preview_pages as string[];
  const i = a.indexOf(id);
  if (i >= 0) a.splice(i, 1); else if (a.length < (d.value.max_preview_pages || 3)) a.push(id); else toast('Maksimal ' + d.value.max_preview_pages + ' halaman contoh.', 'info');
}
const stepIdx = computed(() => { const s = v.value?.status; return s === 'terbit' ? 3 : s === 'disetujui' ? 2.5 : s === 'kurasi' ? 2 : 1; });
const TABS = [['ringkasan', 'Ringkasan'], ['info', 'Info katalog'], ['klasifikasi', 'Klasifikasi'], ['gambar', 'Gambar'], ['harga', 'Harga & lisensi'], ['hak', 'Hak & sumber'], ['pratinjau', 'Pratinjau'], ['ajukan', 'Ajukan']];
</script>

<template>
  <div v-if="!d || !v" class="muted">Memuat…</div>
  <div v-else>
    <router-link to="/akun/karya" class="back">← Karya saya</router-link>
    <div class="proj-head">
      <div>
        <h1 style="margin:0">{{ v.title || 'Tanpa judul' }}</h1>
        <div class="row wrap small" style="margin-top:6px">
          <span>Produk: <St :s="p.status" :t="p.status_label" /></span>
          <span>Versi kerja v{{ v.label }}: <St :s="v.status" :t="v.status_label" /></span>
          <span v-if="p.version" class="muted">Versi tayang v{{ p.version }}</span>
          <router-link v-if="p.published_version_id" :to="'/materi/' + p.slug" class="small">Lihat di katalog ↗</router-link>
        </div>
      </div>
      <div class="row wrap">
        <button v-if="ro && v.status !== 'kurasi'" class="btn primary" @click="newVersion">＋ Buat versi baru</button>
        <button v-if="p.status === 'tayang'" class="btn sm" @click="archive('arsipkan')">Arsipkan</button>
        <button v-if="p.status === 'diarsipkan'" class="btn sm" @click="archive('pulihkan')">Buka arsip</button>
        <button v-if="p.status === 'draf' && !p.published_version_id" class="btn danger sm" @click="destroy">Hapus draf</button>
      </div>
    </div>
    <div class="steps-mini">
      <span :class="{ done: stepIdx > 1, on: stepIdx === 1 }">1 · Draf & lengkapi</span>
      <span :class="{ done: v.validation?.passed && stepIdx > 1, on: v.status === 'validasi_gagal' }">2 · Validasi otomatis</span>
      <span :class="{ done: stepIdx > 2, on: stepIdx === 2 || v.status === 'revisi' }">3 · Kurasi</span>
      <span :class="{ done: stepIdx === 3, on: stepIdx === 2.5 }">4 · Tayang</span>
    </div>
    <div v-if="ro" class="notice">Versi {{ v.label }} berstatus <b>{{ v.status_label }}</b> dan terkunci. <template v-if="v.status !== 'kurasi'">Tekan <b>Buat versi baru</b> untuk memperbarui materi atau info katalog.</template></div>
    <div v-if="v.status === 'revisi' || v.status === 'validasi_gagal'" class="notice warn">Perbaiki temuan di bawah, lalu ajukan ulang dari tab <b>Ajukan</b>.</div>

    <div class="tabs"><button v-for="t in TABS" :key="t[0]" :class="{ on: tab === t[0] }" @click="tab = t[0]">{{ t[1] }}<template v-if="t[0] === 'ajukan' && v.missing?.length"> ({{ v.missing.length }})</template></button></div>

    <!-- RINGKASAN -->
    <div v-if="tab === 'ringkasan'" class="grid2" style="align-items:start">
      <div>
        <div class="card">
          <h3 style="margin-top:0">Paket .pluto</h3>
          <dl v-if="v.package" class="kv">
            <dt>Berkas</dt><dd>{{ v.package.name }} · {{ size(v.package.size) }}</dd>
            <dt>Media ID</dt><dd class="mono small">{{ v.package.media_id }}</dd>
            <dt>Versi paket</dt><dd>{{ v.package.package_version }} · skema {{ v.package.schema_version }}</dd>
            <dt>Sumber</dt><dd>{{ v.source === 'studio' ? 'Dikirim dari Pluto Studio' : 'Unggah manual' }}</dd>
            <dt>Isi</dt><dd>{{ v.page_count }} halaman · {{ v.activity_count }} aktivitas · {{ v.video_count }} video · {{ v.audio_count }} audio</dd>
            <dt>Player minimal</dt><dd>{{ v.min_player_version }}</dd>
            <dt>SHA-256</dt><dd class="mono small" style="word-break:break-all">{{ v.package.hash }}</dd>
          </dl>
          <p v-else class="muted">Belum ada paket.</p>
          <template v-if="!ro">
            <button class="btn sm" @click="pkgInput?.click()">Ganti paket .pluto</button>
            <input ref="pkgInput" type="file" accept=".pluto" hidden @change="replacePkg(($event.target as HTMLInputElement).files?.[0])" />
            <div v-if="pct !== null" class="progress gap-top"><i :style="{ width: pct + '%' }" /></div>
          </template>
        </div>
        <div class="card"><h3 style="margin-top:0">Hasil validasi otomatis</h3><Findings :v="v.validation" /><p v-if="!v.validation" class="muted">Belum divalidasi.</p></div>
      </div>
      <div>
        <div class="card">
          <h3 style="margin-top:0">Catatan kurasi & riwayat</h3>
          <p v-if="!v.reviews.length" class="muted">Belum ada catatan.</p>
          <div v-for="r in v.reviews" :key="r.id" class="version">
            <div class="grow"><b>{{ r.decision_label }}</b> <span class="muted small">· {{ r.actor }} · {{ tgl(r.created_at, true) }}</span><div v-if="r.reason" class="small" style="white-space:pre-line">{{ r.reason }}</div></div>
          </div>
        </div>
        <div class="card">
          <h3 style="margin-top:0">Semua versi</h3>
          <div v-for="x in d.versions" :key="x.id" class="version" :class="{ ok: x.status === 'terbit' }">
            <b>v{{ x.label }}</b><St :s="x.status" :t="x.status_label" /><span class="muted small">{{ x.published_at ? 'terbit ' + tgl(x.published_at) : x.submitted_at ? 'diajukan ' + tgl(x.submitted_at) : 'dibuat ' + tgl(x.created_at) }}</span>
            <div v-if="x.changelog" class="small" style="flex-basis:100%">{{ x.changelog }}</div>
          </div>
        </div>
      </div>
    </div>

    <!-- INFO -->
    <fieldset v-if="tab === 'info'" class="card form" :disabled="ro" style="border:1px solid var(--line)">
      <label class="field"><span>Judul</span><input v-model="f.title" maxlength="160" /></label>
      <label class="field"><span>Deskripsi singkat (tampil di kartu katalog, maks. 300)</span><textarea v-model="f.short_description" rows="2" maxlength="300" /></label>
      <label class="field"><span>Deskripsi lengkap</span><textarea v-model="f.description" rows="6" /></label>
      <label class="field"><span>Tujuan pembelajaran (satu per baris)</span><textarea v-model="f.objectives_text" rows="4" /></label>
      <div class="grid3">
        <label class="field"><span>Durasi (menit)</span><input v-model.number="f.duration_minutes" type="number" min="1" /></label>
        <label class="field"><span>Bahasa</span><select v-model="f.language"><option value="id">Bahasa Indonesia</option><option value="en">Bahasa Inggris</option><option value="jv">Bahasa Jawa</option><option value="su">Bahasa Sunda</option></select></label>
        <label class="field"><span>Kata kunci (pisahkan koma)</span><input v-model="f.keywords" /></label>
      </div>
      <label v-if="v.number > 1" class="field"><span>Catatan perubahan versi {{ v.label }}</span><textarea v-model="f.changelog" rows="2" placeholder="Apa yang berubah dibanding versi sebelumnya?" /></label>
      <button class="btn primary" :disabled="busy" @click="save(['title', 'short_description', 'description', 'objectives', 'duration_minutes', 'language', 'keywords', 'changelog'])">Simpan info</button>
    </fieldset>

    <!-- KLASIFIKASI -->
    <fieldset v-if="tab === 'klasifikasi'" class="card form" :disabled="ro" style="border:1px solid var(--line)">
      <p class="hint">Struktur: jenjang → kelas → mata pelajaran → topik. Untuk SMK pilih juga program/konsentrasi keahlian.</p>
      <div class="grid3">
        <label class="field"><span>Jenjang</span><select v-model="f.education_level_id"><option :value="null">Pilih…</option><option v-for="l in tax?.levels || []" :key="l.id" :value="l.id">{{ l.code }} · {{ l.name }}</option></select></label>
        <label class="field"><span>Kelas utama</span><select v-model="f.grade_id"><option :value="null">Pilih…</option><option v-for="g in level?.grades || []" :key="g.id" :value="g.id">{{ g.name }} (Fase {{ g.phase }})</option></select></label>
        <label class="field"><span>Mata pelajaran utama</span><select v-model="f.subject_id"><option :value="null">Pilih…</option>
          <optgroup v-for="(gl, gk) in session.me?.labels.groups || {}" :key="gk" :label="gl"><option v-for="s in subjects.filter((x: any) => x.group === gk)" :key="s.id" :value="s.id">{{ s.name }}</option></optgroup></select></label>
      </div>
      <div class="grid2">
        <label class="field"><span>Topik</span><select v-model="f.topic_id"><option :value="null">— pilih atau tulis baru —</option><option v-for="t in subject?.topics || []" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
        <label class="field"><span>…atau topik baru</span><input v-model="f.topic_name" placeholder="Nama topik" /></label>
      </div>
      <label v-if="level?.code === 'SMK'" class="field"><span>Program / konsentrasi keahlian</span><select v-model="f.vocational_field_id"><option :value="null">Tidak spesifik (mapel umum)</option><option v-for="x in vocs" :key="x.id" :value="x.id">{{ x.kind === 'program' ? '' : '— ' }}{{ x.name }}</option></select></label>
      <h3>Klasifikasi tambahan (opsional)</h3>
      <p class="hint">Bila materi juga cocok untuk kelas/mapel lain. Kelas dan mapel harus satu jenjang.</p>
      <div v-for="(e, i) in f.extra" :key="i" class="row">
        <select v-model="e.grade_id"><option :value="null">Kelas…</option><template v-for="l in tax?.levels || []" :key="l.id"><option v-for="g in l.grades" :key="g.id" :value="g.id">{{ l.code }} {{ g.name }}</option></template></select>
        <select v-model="e.subject_id"><option :value="null">Mapel…</option><template v-for="l in tax?.levels || []" :key="l.id"><option v-for="s in l.subjects" :key="s.id" :value="s.id">{{ l.code }} · {{ s.name }}</option></template></select>
        <button class="btn sm" @click="f.extra.splice(i, 1)">✕</button>
      </div>
      <button class="btn sm" @click="f.extra.push({ grade_id: null, subject_id: null })">＋ Tambah klasifikasi</button>
      <div class="gap-top"><button class="btn primary" :disabled="busy" @click="save(['education_level_id', 'grade_id', 'subject_id', 'topic_id', 'topic_name', 'vocational_field_id', 'extra_classifications'])">Simpan klasifikasi</button></div>
    </fieldset>

    <!-- GAMBAR -->
    <div v-if="tab === 'gambar'" class="card">
      <p class="hint">Sampul tampil di kartu katalog (16:9, disarankan 1280×720). Tangkapan layar maks. 8, masing-masing maks. {{ d.image_max_mb }} MB. Teks alternatif wajib untuk aksesibilitas.</p>
      <div class="gallery">
        <div v-for="im in v.images" :key="im.id" class="col" style="gap:4px">
          <img :src="im.url" :alt="im.alt_text" /><span class="small"><span class="pill" :class="{ ok: im.kind === 'sampul' }">{{ im.kind }}</span> {{ im.alt_text }}</span>
          <button v-if="!ro" class="link small" @click="removeImage(im.id)">Hapus</button>
        </div>
      </div>
      <div v-if="!ro" class="form sub gap-top">
        <div class="grid3">
          <label class="field"><span>Jenis</span><select v-model="img.kind"><option value="sampul">Sampul</option><option value="tangkapan">Tangkapan layar</option></select></label>
          <label class="field" style="grid-column: span 2"><span>Teks alternatif</span><input v-model="img.alt_text" placeholder="Mis. Halaman kuis pecahan dengan diagram lingkaran" /></label>
        </div>
        <button class="btn primary sm" @click="imgInput?.click()">Pilih gambar…</button>
        <input ref="imgInput" type="file" accept="image/png,image/jpeg,image/webp" hidden @change="sendImage(($event.target as HTMLInputElement).files?.[0])" />
      </div>
    </div>

    <!-- HARGA -->
    <fieldset v-if="tab === 'harga'" class="card form" :disabled="ro" style="border:1px solid var(--line)">
      <p class="hint">Pilih jenis lisensi yang ditawarkan dan harganya. Harga berlaku untuk versi ini; pembeli menyimpan snapshot harga & ketentuan saat membeli. Komisi platform dipotong dari harga jual.</p>
      <div v-for="l in d.licenses" :key="l.id" class="lic-opt" :class="{ on: prices[l.id]?.on }" style="cursor:default">
        <input v-model="prices[l.id].on" type="checkbox" />
        <span class="col grow" style="gap:2px"><b>{{ l.name }}</b><span class="small muted">{{ l.summary }}</span></span>
        <span v-if="l.paid" class="row" style="width:180px">Rp<input v-model.number="prices[l.id].amount" type="number" min="1000" step="1000" :disabled="!prices[l.id].on" /></span>
        <span v-else class="amt">Gratis</span>
      </div>
      <button class="btn primary" @click="savePrices">Simpan harga</button>
      <p v-if="v.prices.length" class="small gap-top">Saat ini: {{ v.prices.map((x: any) => x.license.name + ' ' + (x.amount ? rp(x.amount) : 'gratis')).join(' · ') }}</p>
    </fieldset>

    <!-- HAK -->
    <fieldset v-if="tab === 'hak'" class="card form" :disabled="ro" style="border:1px solid var(--line)">
      <label class="check-list"><label><input v-model="f.rights_declared" type="checkbox" /> <span>Saya menyatakan memiliki hak atau izin yang cukup atas seluruh isi, gambar, audio, dan video dalam materi ini, serta berhak menjualnya atau membagikannya melalui Pluto Marketplace.</span></label></label>
      <label class="field gap-top"><span>Catatan hak cipta</span><textarea v-model="f.rights_note" rows="3" placeholder="Mis. Semua ilustrasi buatan sendiri; foto dari Wikimedia Commons (CC BY-SA 4.0)." /></label>
      <label class="field"><span>Daftar sumber & atribusi (satu per baris)</span><textarea v-model="f.sources_text" rows="4" /></label>
      <label class="field"><span>Peran sekolah/guru lain (bila karya bersama)</span><textarea v-model="f.school_role" rows="2" /></label>
      <p v-if="v.third_party_assets?.length" class="small">Aset pihak ketiga dari manifest: {{ v.third_party_assets.length }} tercatat.</p>
      <button class="btn primary" :disabled="busy" @click="save(['rights_declared', 'rights_note', 'sources', 'school_role'])">Simpan</button>
    </fieldset>

    <!-- PRATINJAU -->
    <div v-if="tab === 'pratinjau'" class="card">
      <p class="hint">Pilih hingga {{ d.max_preview_pages }} halaman yang boleh dicoba calon pembeli. Paket contoh dibuat server dari halaman ini saja; paket lengkap tidak pernah dibuka.</p>
      <div class="page-list">
        <div v-for="(pg, i) in v.page_index" :key="pg.id" style="cursor:pointer" @click="!ro && togglePage(pg.id)">
          <input type="checkbox" :checked="f.preview_pages.includes(pg.id)" :disabled="ro" /><span class="no">{{ Number(i) + 1 }}</span>
          <span class="grow">{{ pg.title }}<span v-if="pg.activities?.length" class="muted small"> · {{ pg.activities.join(', ') }}</span></span><span class="pill">{{ pg.kind }}</span>
        </div>
      </div>
      <label class="field gap-top"><span>Catatan pratinjau (opsional)</span><input v-model="f.preview_note" :disabled="ro" placeholder="Mis. Contoh berisi pembuka dan 2 aktivitas" /></label>
      <div class="row"><button v-if="!ro" class="btn" :disabled="busy" @click="save(['preview_pages', 'preview_note'])">Simpan pilihan</button><button class="btn primary" :disabled="busy" @click="tryPreview">▶ Coba pratinjau</button></div>
      <p v-if="v.preview" class="small gap-top">Status pratinjau: <St :s="v.preview.status" /> · {{ v.preview.pages }} halaman · {{ v.preview.activity_sample }} aktivitas contoh<span v-if="v.preview.error"> · {{ v.preview.error }}</span></p>
    </div>

    <!-- AJUKAN -->
    <div v-if="tab === 'ajukan'" class="card">
      <template v-if="!ro">
        <h3 style="margin-top:0">Periksa kelengkapan</h3>
        <div v-if="v.missing.length" class="check-list"><div v-for="m in v.missing" :key="m" class="finding peringatan">⚠️ {{ m }}</div></div>
        <div v-else class="notice ok">Semua data wajib sudah lengkap.</div>
        <Findings :v="v.validation" class="gap-top" />
        <p class="small gap-top">Saat diajukan, server memvalidasi ulang paket, membuat pratinjau, lalu versi masuk antrean kurasi. Versi yang diajukan tidak dapat diubah.</p>
        <button class="btn teal lg" :disabled="busy || v.missing.length > 0" @click="submit">Ajukan ke kurasi</button>
      </template>
      <p v-else>Versi {{ v.label }} sudah {{ v.status_label.toLowerCase() }}. {{ v.status === 'kurasi' ? 'Tunggu keputusan kurator.' : 'Buat versi baru untuk perubahan berikutnya.' }}</p>
    </div>

    <div v-if="prev" class="preview-overlay">
      <div class="vp-bar"><button class="btn ghost-light sm" @click="prev = null">← Tutup</button><b>{{ prev.title }}</b><span class="badge" style="background:#FDB913;color:#0A3F7A">PRATINJAU CONTOH</span></div>
      <PlayerShell :title="prev.title" :pages="prev.pages" :resolve="prev.resolve" closable @close="prev = null" />
    </div>
  </div>
</template>
