<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, put } from '@/api';
import { errMsg, toast } from '../ui';
const lic = ref<any[]>([]);
const s = ref<any>(null);
const edit = ref<any>(null);
async function load() { [lic.value, s.value] = await Promise.all([get('admin/licenses'), get('admin/settings')]); s.value.paid_enabled = s.value.paid_enabled === '1' || s.value.paid_enabled === true; }
onMounted(load);
async function saveS() { try { await put('admin/settings', s.value); toast('Konfigurasi disimpan. Berlaku untuk pesanan berikutnya; pesanan lama tetap memakai snapshot.'); load(); } catch (e) { toast(errMsg(e), 'err'); } }
async function saveL() { try { await put('admin/licenses/' + edit.value.id, edit.value); toast('Lisensi disimpan.'); edit.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); } }
</script>
<template>
  <div v-if="s">
    <h1>Lisensi & biaya</h1>
    <div class="card form">
      <h3 style="margin-top:0">Konfigurasi biaya (prospektif)</h3>
      <div class="grid3">
        <label class="field"><span>Komisi platform (%)</span><input v-model.number="s.commission_percent" type="number" step="0.5" /></label>
        <label class="field"><span>Biaya pembayaran (%)</span><input v-model.number="s.payment_fee_percent" type="number" step="0.1" /></label>
        <label class="field"><span>Biaya layanan pembeli (Rp)</span><input v-model.number="s.admin_fee" type="number" /></label>
        <label class="field"><span>Masa tahan saldo (hari)</span><input v-model.number="s.hold_days" type="number" /></label>
        <label class="field"><span>Minimal pencairan (Rp)</span><input v-model.number="s.payout_minimum" type="number" /></label>
        <label class="field"><span>Batas bayar pesanan (jam)</span><input v-model.number="s.order_expiry_hours" type="number" /></label>
      </div>
      <label class="field"><span>Catatan pajak di bukti bayar</span><input v-model="s.tax_note" /></label>
      <label class="inline"><input v-model="s.paid_enabled" type="checkbox" /> Penjualan berbayar diaktifkan</label>
      <p class="small muted">Gateway: <b>{{ s.gateway }}</b> · rahasia webhook {{ s.webhook_secret_set ? 'diatur di .env' : 'diturunkan dari APP_KEY (atur PAYMENT_WEBHOOK_SECRET untuk produksi)' }}</p>
      <button class="btn primary" @click="saveS">Simpan konfigurasi</button>
    </div>
    <h2>Kebijakan lisensi</h2>
    <table class="tbl"><thead><tr><th>Lisensi</th><th>Cakupan</th><th>Batas</th><th>Tahap</th><th>Versi</th><th></th></tr></thead>
      <tbody><tr v-for="l in lic" :key="l.id" :class="{ dim: !l.active }"><td><b>{{ l.name }}</b><div class="small muted">{{ l.summary }}</div></td><td>{{ l.scope }}</td>
        <td class="small">{{ l.device_limit ? l.device_limit + ' perangkat' : '-' }}{{ l.duration_days ? ' · ' + l.duration_days + ' hari' : '' }}</td><td>{{ l.active ? 'aktif' : l.stage }}</td><td>v{{ l.version }}</td><td><button class="btn xs" @click="edit = { ...l }">Ubah</button></td></tr></tbody></table>
    <div v-if="edit" class="card form gap-top">
      <label class="field"><span>Nama</span><input v-model="edit.name" /></label>
      <label class="field"><span>Ringkasan</span><input v-model="edit.summary" /></label>
      <label class="field"><span>Ketentuan lengkap</span><textarea v-model="edit.terms" rows="5" /></label>
      <div class="grid3"><label class="field"><span>Batas perangkat</span><input v-model.number="edit.device_limit" type="number" /></label><label class="field"><span>Durasi (hari, kosong = selamanya)</span><input v-model.number="edit.duration_days" type="number" /></label><label class="field"><span>Kebijakan pembaruan</span><input v-model="edit.upgrade_policy" /></label></div>
      <label class="inline"><input v-model="edit.active" type="checkbox" /> Aktif (dapat dipilih kreator)</label>
      <p class="hint">Mengubah ketentuan menaikkan versi lisensi. Pesanan lama tetap memakai snapshot ketentuan saat dibeli.</p>
      <div class="row"><button class="btn primary" @click="saveL">Simpan</button><button class="btn" @click="edit = null">Batal</button></div>
    </div>
  </div>
</template>
