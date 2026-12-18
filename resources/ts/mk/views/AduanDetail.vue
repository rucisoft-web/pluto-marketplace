<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get, post, put } from '@/api';
import { errMsg, toast } from '../ui';
import { tgl } from '../fmt';
import St from '../components/St.vue';
const route = useRoute();
const d = ref<any>(null);
const f = ref({ status: 'diproses', note: '', resolution: '' });
const act = ref({ action: 'tangguhkan', reason: '' });
async function load() { d.value = await get('cases/' + route.params.id); f.value.status = d.value.case.status; }
onMounted(load);
async function save() { try { await put('cases/' + route.params.id, f.value); toast('Kasus diperbarui.'); f.value.note = ''; load(); } catch (e) { toast(errMsg(e), 'err'); } }
async function moderate() {
  try { await post('products/' + d.value.case.product_id + '/moderate', { ...act.value, case_id: d.value.case.id }); toast('Tindakan diterapkan pada produk.'); act.value.reason = ''; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function rating(status: string) { try { await post('ratings/' + d.value.rating.id + '/status', { status }); toast('Ulasan diperbarui.'); load(); } catch (e) { toast(errMsg(e), 'err'); } }
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else class="grid2" style="align-items:start">
    <div>
      <router-link to="/akun/aduan" class="back">← Aduan</router-link>
      <div class="card">
        <div class="row between"><h1 style="margin:0">{{ d.case.code }}</h1><St :s="d.case.status" /></div>
        <dl class="kv gap-top">
          <dt>Jenis</dt><dd>{{ d.case.kind }}</dd>
          <dt>Materi</dt><dd><router-link v-if="d.case.product" :to="'/materi/' + d.case.product.slug">{{ d.case.product.title }}</router-link> <St v-if="d.case.product" :s="d.case.product.status" :t="d.case.product_status_label" /></dd>
          <dt>Kreator</dt><dd>{{ d.case.product?.creator?.name }}</dd>
          <dt>Pelapor</dt><dd>{{ d.case.reporter_name }} · {{ d.case.reporter_email }}</dd>
          <dt>Masuk</dt><dd>{{ tgl(d.case.created_at, true) }}</dd>
          <dt v-if="d.case.evidence_url">Bukti</dt><dd v-if="d.case.evidence_url"><a :href="d.case.evidence_url" target="_blank" rel="noopener noreferrer">{{ d.case.evidence_url }}</a></dd>
        </dl>
        <p style="white-space:pre-line" class="gap-top">{{ d.case.description }}</p>
        <div v-if="d.case.resolution" class="notice ok"><b>Penyelesaian:</b> {{ d.case.resolution }}</div>
      </div>
      <div v-if="d.rating" class="card">
        <h3 style="margin-top:0">Ulasan yang diadukan</h3>
        <p>{{ '★'.repeat(d.rating.stars) }} oleh {{ d.rating.author }} · <St :s="d.rating.status" /></p><p>{{ d.rating.body }}</p>
        <button v-if="d.rating.status === 'tayang'" class="btn sm" @click="rating('disembunyikan')">Sembunyikan ulasan</button>
        <button v-else class="btn sm" @click="rating('tayang')">Tampilkan kembali</button>
      </div>
      <div class="card">
        <h3 style="margin-top:0">Riwayat</h3>
        <div v-for="(h, i) in d.case.history || []" :key="i" class="small" style="padding:4px 0;border-bottom:1px solid #EDF1F7"><b>{{ h.by }}</b> · {{ tgl(h.t, true) }}<br />{{ h.text }}</div>
      </div>
    </div>
    <div>
      <div class="card form">
        <h3 style="margin-top:0">Tindak lanjut kasus</h3>
        <label class="field"><span>Status</span><select v-model="f.status"><option value="baru">Baru</option><option value="diproses">Diproses</option><option value="selesai">Selesai</option><option value="ditolak">Ditolak (tidak terbukti)</option></select></label>
        <label class="field"><span>Catatan</span><textarea v-model="f.note" rows="2" /></label>
        <label v-if="['selesai', 'ditolak'].includes(f.status)" class="field"><span>Penyelesaian (dikirim ke pelapor)</span><textarea v-model="f.resolution" rows="2" /></label>
        <button class="btn primary" @click="save">Simpan</button>
      </div>
      <div v-if="d.case.product" class="card form">
        <h3 style="margin-top:0">Tindakan pada produk</h3>
        <p class="hint">Tangguhkan: disembunyikan dari katalog, pembeli lama tetap bisa mengunduh. Tarik: unduhan dihentikan. Pulihkan: tayang kembali.</p>
        <select v-model="act.action"><option value="tangguhkan">Tangguhkan</option><option value="tarik">Tarik</option><option value="pulihkan">Pulihkan</option></select>
        <textarea v-model="act.reason" rows="2" placeholder="Alasan (wajib, dikirim ke kreator)" style="margin-top:6px" />
        <button class="btn warn gap-top" @click="moderate">Terapkan</button>
      </div>
    </div>
  </div>
</template>
