<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { del, get, post, put } from '@/api';
import { errMsg, toast } from '../ui';
import { session } from '../session';
const d = ref<any>(null);
const lv = ref<number | null>(null);
const tab = ref('mapel');
const subj = ref<any>(null);
const topic = ref<any>(null);
const alias = ref<any>(null);
const voc = ref<any>(null);
async function load() { d.value = await get('admin/taxonomy'); if (!lv.value) lv.value = d.value.levels[0]?.id; session.tax = null; }
onMounted(load);
const level = computed(() => d.value?.levels.find((l: any) => l.id === lv.value));
async function run(fn: () => Promise<any>, msg: string) { try { await fn(); toast(msg); await load(); return true; } catch (e) { toast(errMsg(e), 'err'); return false; } }
async function saveSubj() { if (await run(() => (subj.value.id ? put('admin/subjects/' + subj.value.id, subj.value) : post('admin/subjects', subj.value)), 'Mapel disimpan. Nama lama otomatis menjadi alias.')) subj.value = null; }
async function saveTopic() { if (await run(() => (topic.value.id ? put('admin/topics/' + topic.value.id, topic.value) : post('admin/topics', topic.value)), 'Topik disimpan.')) topic.value = null; }
async function saveAlias() { if (await run(() => post('admin/aliases', alias.value), 'Alias ditambahkan.')) alias.value = null; }
async function delAlias(id: number) { await run(() => del('admin/aliases/' + id), 'Alias dihapus.'); }
async function saveVoc() { if (await run(() => (voc.value.id ? put('admin/vocational/' + voc.value.id, voc.value) : post('admin/vocational', voc.value)), 'Keahlian disimpan.')) voc.value = null; }
async function toggleGrade(g: any) { await run(() => put('admin/grades/' + g.id, { ...g, education_level_id: lv.value, active: !g.active }), 'Kelas diperbarui.'); }
const vocTree = computed(() => {
  const all = d.value?.vocational || [];
  const out: any[] = [];
  const walk = (pid: number | null, depth: number) => all.filter((v: any) => v.parent_id === pid).forEach((v: any) => { out.push({ ...v, depth }); walk(v.id, depth + 1); });
  walk(null, 0);
  return out;
});
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else>
    <h1>Taksonomi kurikulum</h1>
    <p class="muted">Jenjang → kelas → mata pelajaran → topik, plus bidang/program/konsentrasi keahlian SMK. Mengganti nama mapel menyimpan nama lama sebagai alias, sehingga tautan dan pencarian lama tetap berjalan.</p>
    <div class="row wrap"><button v-for="l in d.levels" :key="l.id" class="fchip" :class="{ on: lv === l.id }" @click="lv = l.id">{{ l.code }} · {{ l.name }}</button></div>
    <div class="tabs"><button :class="{ on: tab === 'mapel' }" @click="tab = 'mapel'">Mapel & topik</button><button :class="{ on: tab === 'kelas' }" @click="tab = 'kelas'">Kelas</button><button :class="{ on: tab === 'smk' }" @click="tab = 'smk'">Keahlian SMK</button></div>

    <template v-if="tab === 'mapel' && level">
      <button class="btn primary sm" @click="subj = { education_level_id: lv, name: '', code: '', group: 'umum', active: true, keep_alias: true }">＋ Mapel</button>
      <div v-if="subj" class="card form gap-top">
        <div class="grid3">
          <label class="field"><span>Nama</span><input v-model="subj.name" /></label>
          <label class="field"><span>Kode (URL)</span><input v-model="subj.code" placeholder="otomatis dari nama" /></label>
          <label class="field"><span>Kelompok</span><select v-model="subj.group"><option v-for="(g, k) in d.groups" :key="k" :value="k">{{ g }}</option></select></label>
          <label class="field"><span>Dari kelas</span><input v-model.number="subj.grade_from" type="number" /></label>
          <label class="field"><span>Sampai kelas</span><input v-model.number="subj.grade_to" type="number" /></label>
          <label v-if="level.code === 'SMK'" class="field"><span>Keahlian</span><select v-model="subj.vocational_field_id"><option :value="null">-</option><option v-for="v in d.vocational" :key="v.id" :value="v.id">{{ v.name }}</option></select></label>
        </div>
        <label class="inline"><input v-model="subj.active" type="checkbox" /> Aktif</label> <label v-if="subj.id" class="inline"><input v-model="subj.keep_alias" type="checkbox" /> Simpan nama lama sebagai alias</label>
        <div class="row gap-top"><button class="btn primary" @click="saveSubj">Simpan</button><button class="btn" @click="subj = null">Batal</button></div>
      </div>
      <table class="tbl gap-top"><thead><tr><th>Mapel</th><th>Kelompok</th><th>Kelas</th><th>Alias</th><th>Topik</th><th>Materi</th><th></th></tr></thead>
        <tbody><tr v-for="s in level.subjects" :key="s.id" :class="{ dim: !s.active }">
          <td><b>{{ s.name }}</b><div class="small mono muted">{{ s.code }} · {{ s.taxonomy_version }}</div></td><td class="small">{{ d.groups[s.group] }}</td><td class="small">{{ s.grade_from ? s.grade_from + '–' + s.grade_to : 'semua' }}</td>
          <td class="small"><span v-for="a in s.aliases" :key="a.id" class="pill" :title="a.note">{{ a.alias }} <button class="link" style="min-height:0;padding:0" @click="delAlias(a.id)">✕</button></span>
            <button class="link small" @click="alias = { target_type: 'subject', target_id: s.id, alias: '', note: '' }">＋</button></td>
          <td class="small">{{ s.topics.map((t: any) => t.name).join(', ') }} <button class="link small" @click="topic = { subject_id: s.id, name: '', grade_id: null, active: true }">＋ topik</button></td>
          <td>{{ d.usage[s.id] || 0 }}</td><td><button class="btn xs" @click="subj = { ...s, education_level_id: lv, keep_alias: true }">Ubah</button></td></tr></tbody></table>
      <div v-if="topic" class="modal"><div class="modal-box"><h3>Topik</h3>
        <label class="field"><span>Nama topik</span><input v-model="topic.name" /></label>
        <label class="field"><span>Kelas (opsional)</span><select v-model="topic.grade_id"><option :value="null">Semua kelas</option><option v-for="g in level.grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></label>
        <label class="field"><span>Kata kunci</span><input v-model="topic.keywords" /></label>
        <div class="row end"><button class="btn" @click="topic = null">Batal</button><button class="btn primary" @click="saveTopic">Simpan</button></div></div></div>
      <div v-if="alias" class="modal"><div class="modal-box"><h3>Alias mapel</h3><p class="small">Alias dikenali di pencarian dan filter katalog (mis. “SBdP”, “PPKn”).</p>
        <label class="field"><span>Alias</span><input v-model="alias.alias" /></label><label class="field"><span>Catatan</span><input v-model="alias.note" /></label>
        <div class="row end"><button class="btn" @click="alias = null">Batal</button><button class="btn primary" @click="saveAlias">Simpan</button></div></div></div>
    </template>

    <template v-if="tab === 'kelas' && level">
      <table class="tbl"><thead><tr><th>Kelas</th><th>Fase</th><th>Status</th><th></th></tr></thead>
        <tbody><tr v-for="g in level.grades" :key="g.id" :class="{ dim: !g.active }"><td>{{ g.name }}</td><td>{{ g.phase }}</td><td>{{ g.active ? 'aktif' : 'nonaktif' }}</td><td><button class="btn xs" @click="toggleGrade(g)">{{ g.active ? 'Nonaktifkan' : 'Aktifkan' }}</button></td></tr></tbody></table>
    </template>

    <template v-if="tab === 'smk'">
      <button class="btn primary sm" @click="voc = { parent_id: null, kind: 'bidang', name: '', code: '', years: 3, active: true }">＋ Keahlian</button>
      <div v-if="voc" class="card form gap-top"><div class="grid3">
        <label class="field"><span>Jenis</span><select v-model="voc.kind"><option value="bidang">Bidang</option><option value="program">Program</option><option value="konsentrasi">Konsentrasi</option></select></label>
        <label class="field"><span>Induk</span><select v-model="voc.parent_id"><option :value="null">-</option><option v-for="v in d.vocational" :key="v.id" :value="v.id">{{ v.name }}</option></select></label>
        <label class="field"><span>Lama belajar</span><select v-model.number="voc.years"><option :value="3">3 tahun</option><option :value="4">4 tahun</option></select></label>
        <label class="field"><span>Nama</span><input v-model="voc.name" /></label><label class="field"><span>Kode</span><input v-model="voc.code" /></label></div>
        <div class="row"><button class="btn primary" @click="saveVoc">Simpan</button><button class="btn" @click="voc = null">Batal</button></div></div>
      <table class="tbl gap-top"><thead><tr><th>Nama</th><th>Jenis</th><th>Kode</th><th>Lama</th><th></th></tr></thead>
        <tbody><tr v-for="v in vocTree" :key="v.id" :class="{ dim: !v.active }"><td :style="{ paddingLeft: 12 + v.depth * 24 + 'px' }">{{ v.depth ? '└ ' : '' }}{{ v.name }}</td><td>{{ v.kind }}</td><td class="mono small">{{ v.code }}</td><td>{{ v.years }} th</td><td><button class="btn xs" @click="voc = { ...v }">Ubah</button></td></tr></tbody></table>
    </template>
  </div>
</template>
