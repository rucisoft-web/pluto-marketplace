<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get } from '@/api';
import { loadTax, session } from '../session';
import { INTERAKSI } from '../fmt';
import ProductCard from '../components/ProductCard.vue';

const route = useRoute();
const router = useRouter();
const tax = ref<any>(null);
const res = ref<any>(null);
const loading = ref(false);
const qs = computed(() => route.query as Record<string, string>);
const level = computed(() => tax.value?.levels.find((l: any) => l.code.toLowerCase() === (qs.value.jenjang || '').toLowerCase()) || null);
const grade = computed(() => level.value?.grades.find((g: any) => String(g.number) === qs.value.kelas) || null);
const subjects = computed(() => {
  if (!level.value) return [];
  const all = level.value.subjects.filter((s: any) => !grade.value || ((!s.grade_from || s.grade_from <= grade.value.number) && (!s.grade_to || s.grade_to >= grade.value.number)));
  if (level.value.code === 'SMK' && qs.value.keahlian) {
    const ids = vocDesc(qs.value.keahlian);
    return all.filter((s: any) => !s.vocational_field_id || ids.includes(s.vocational_field_id));
  }
  return all;
});
const subject = computed(() => subjects.value.find((s: any) => s.code === qs.value.mapel) || level.value?.subjects.find((s: any) => s.code === qs.value.mapel || s.aliases?.some((a: any) => a.alias_code === qs.value.mapel)) || null);
const topics = computed(() => (subject.value?.topics || []).filter((t: any) => !grade.value || !t.grade_id || t.grade_id === grade.value.id));
const programs = computed(() => (tax.value?.vocational || []).filter((v: any) => v.kind === 'program'));
const voc = computed(() => (tax.value?.vocational || []).find((v: any) => v.code === qs.value.keahlian));
function vocDesc(code: string): number[] {
  const all = tax.value?.vocational || [];
  const root = all.find((v: any) => v.code === code);
  if (!root) return [];
  const out = [root.id];
  let frontier = [root.id];
  while (frontier.length) { const next = all.filter((v: any) => frontier.includes(v.parent_id)).map((v: any) => v.id); out.push(...next); frontier = next; }
  // sertakan induk agar mapel dasar program tetap tampil
  let p = root.parent_id; while (p) { out.push(p); p = all.find((v: any) => v.id === p)?.parent_id; }
  return out;
}

function set(patch: Record<string, string | undefined>) {
  const q: Record<string, string> = { ...qs.value };
  for (const [k, v] of Object.entries(patch)) { if (v === undefined || v === '') delete q[k]; else q[k] = v; }
  delete q.page;
  router.push({ path: '/katalog', query: q });
}
function pickLevel(code?: string) { set({ jenjang: code?.toLowerCase(), kelas: undefined, mapel: undefined, topik: undefined, keahlian: undefined }); }
async function load() {
  loading.value = true;
  try { res.value = await get('catalog?' + new URLSearchParams(qs.value as any).toString()); } finally { loading.value = false; }
}
onMounted(async () => { tax.value = await loadTax(); load(); });
watch(() => route.fullPath, () => { if (route.path === '/katalog') load(); });
const anyFilter = computed(() => Object.keys(qs.value).some((k) => k !== 'urut' && k !== 'page'));
</script>

<template>
  <div class="cat-wrap">
    <aside class="filters" aria-label="Filter katalog">
      <div class="fgroup">
        <h3>Jenjang</h3>
        <div class="lvl-tabs">
          <button v-for="l in tax?.levels || []" :key="l.code" class="fchip" :class="{ on: level?.code === l.code }" @click="pickLevel(level?.code === l.code ? undefined : l.code)">{{ l.code }}<small v-if="res?.level_counts?.[l.id]"> {{ res.level_counts[l.id] }}</small></button>
        </div>
      </div>
      <div v-if="level" class="fgroup">
        <h3>Kelas</h3>
        <div class="chips">
          <button v-for="g in level.grades" :key="g.id" class="fchip" :class="{ on: grade?.id === g.id }" @click="set({ kelas: grade?.id === g.id ? undefined : String(g.number), topik: undefined })">{{ g.number }}</button>
        </div>
      </div>
      <div v-if="level?.code === 'SMK'" class="fgroup">
        <h3>Program keahlian</h3>
        <select :value="qs.keahlian || ''" @change="set({ keahlian: ($event.target as HTMLSelectElement).value, mapel: undefined, topik: undefined })">
          <option value="">Semua program</option>
          <option v-for="v in programs" :key="v.id" :value="v.code">{{ v.name }}</option>
        </select>
        <p v-if="voc" class="hint">Termasuk konsentrasi di bawah {{ voc.name }}.</p>
      </div>
      <div v-if="level" class="fgroup">
        <h3>Mata pelajaran</h3>
        <select :value="subject?.code || ''" @change="set({ mapel: ($event.target as HTMLSelectElement).value, topik: undefined })">
          <option value="">Semua mapel</option>
          <optgroup v-for="(gl, gk) in session.me?.labels.groups || {}" :key="gk" :label="gl">
            <option v-for="s in subjects.filter((x: any) => x.group === gk)" :key="s.id" :value="s.code">{{ s.name }}</option>
          </optgroup>
        </select>
      </div>
      <div v-if="subject && topics.length" class="fgroup">
        <h3>Topik</h3>
        <div class="chips">
          <button v-for="t in topics" :key="t.id" class="fchip" :class="{ on: qs.topik === t.slug }" @click="set({ topik: qs.topik === t.slug ? undefined : t.slug })">{{ t.name }}</button>
        </div>
      </div>
      <div class="fgroup">
        <h3>Harga</h3>
        <div class="chips">
          <button v-for="h in [['', 'Semua'], ['gratis', 'Gratis'], ['berbayar', 'Berbayar']]" :key="h[0]" class="fchip" :class="{ on: (qs.harga || '') === h[0] }" @click="set({ harga: h[0] })">{{ h[1] }}</button>
        </div>
      </div>
      <div class="fgroup">
        <h3>Jenis interaksi</h3>
        <select :value="qs.interaksi || ''" @change="set({ interaksi: ($event.target as HTMLSelectElement).value })">
          <option value="">Semua</option>
          <option v-for="i in INTERAKSI" :key="i" :value="i">{{ i }}</option>
        </select>
        <label class="inline gap-top"><input type="checkbox" :checked="qs.video === '1'" @change="set({ video: ($event.target as HTMLInputElement).checked ? '1' : undefined })" /> Berisi video</label>
      </div>
      <button v-if="anyFilter" class="btn sm" style="width:100%" @click="router.push('/katalog')">Hapus semua filter</button>
    </aside>

    <section>
      <nav class="crumb-path" aria-label="Jalur katalog">
        <button @click="router.push('/katalog')">Katalog</button>
        <template v-if="level"><span class="sep">›</span><button @click="pickLevel(level.code)">{{ level.code }}</button></template>
        <template v-if="grade"><span class="sep">›</span><button @click="set({ mapel: undefined, topik: undefined })">{{ grade.name }}</button></template>
        <template v-if="voc"><span class="sep">›</span><span>{{ voc.name }}</span></template>
        <template v-if="subject"><span class="sep">›</span><button @click="set({ topik: undefined })">{{ subject.name }}</button></template>
        <template v-if="qs.topik"><span class="sep">›</span><span>{{ topics.find((t: any) => t.slug === qs.topik)?.name || qs.topik }}</span></template>
      </nav>
      <div class="row between wrap">
        <h1 style="margin:0">{{ qs.q ? `Hasil untuk “${qs.q}”` : subject ? subject.name : level ? 'Materi ' + level.name : 'Katalog Pluto Media' }}</h1>
        <div class="row">
          <span class="muted small">{{ res?.total ?? '…' }} materi</span>
          <select :value="qs.urut || ''" style="width:auto" aria-label="Urutkan" @change="set({ urut: ($event.target as HTMLSelectElement).value })">
            <option value="">Terbaru</option><option value="populer">Paling banyak dipakai</option><option value="rating">Rating tertinggi</option>
            <option value="harga_naik">Harga termurah</option><option value="harga_turun">Harga termahal</option><option value="judul">Judul A–Z</option>
          </select>
        </div>
      </div>
      <p v-if="subject?.aliases?.length" class="hint">Juga dikenal sebagai: {{ subject.aliases.map((a: any) => a.alias).join(', ') }}</p>
      <div v-if="!level && !anyFilter && tax" class="lvl-cards gap-top">
        <button v-for="(l, i) in tax.levels" :key="l.code" class="lvl-card" style="border:0;cursor:pointer;text-align:left" :style="{ background: ['#E2533B', '#0A6CC2', '#6B4FBB', '#0072A8'][Number(i) % 4] }" @click="pickLevel(l.code)">
          <b>{{ l.code }}</b><span>{{ l.name }}</span><small>{{ res?.level_counts?.[l.id] || 0 }} materi</small>
        </button>
      </div>
      <div v-if="loading && !res" class="center-fill muted">Memuat katalog…</div>
      <div v-else-if="res && !res.data.length" class="empty gap-top">
        <p><b>Belum ada materi yang cocok.</b></p>
        <p>Coba hapus sebagian filter, atau cari dengan kata lain. Nama mapel lama (mis. “SBdP”, “PPKn”) juga dikenali.</p>
      </div>
      <div v-else class="grid-cards gap-top" :class="{ dim: loading }">
        <ProductCard v-for="p in res?.data || []" :key="p.id" :p="p" />
      </div>
      <div v-if="res && res.last_page > 1" class="pager">
        <button v-for="n in res.last_page" :key="n" class="btn sm" :class="{ primary: n === res.page }" @click="router.push({ query: { ...qs, page: String(n) } })">{{ n }}</button>
      </div>
    </section>
  </div>
</template>
